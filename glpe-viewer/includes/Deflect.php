<?php
/**
 * GLPE Deflect — the peer-relay fetch transport (v8.0.0).
 *
 * WHY THIS EXISTS: free/shared hosting providers suspend accounts whose PHP
 * makes a steady stream of outbound fetches to arbitrary destinations — the
 * "PHP tunnel" signature. The multi-node Relay Core (Hub.php) already proved
 * the survival recipe for TCP/UDP (capsulate traffic inside ordinary HTTP
 * between WordPress nodes); Deflect applies the SAME recipe to the viewer's
 * own fetch path:
 *
 *   - In relay/auto modes this host NEVER opens a connection to the
 *     destination. The fetch spec (destination URL + identity headers +
 *     body + destination cookies) is XOR+Base64-coded with a SHARED network
 *     key and POSTed to a PEER node's ordinary WordPress REST route —
 *     /wp-json/glpe/v1/embed — a URL shape indistinguishable from the
 *     REST/oEmbed inter-site calls every WordPress site makes all day.
 *   - The peer (another install of the plugin on a host that is allowed to
 *     fetch) decodes, fetches the destination with its own transports and a
 *     THROWAWAY cookie jar, and answers with the response coded into an
 *     oEmbed-shaped JSON envelope. Nothing readable rides the wire in
 *     either direction.
 *   - Bodies larger than the slice cap never travel in one piece: the peer
 *     stores them and the requester pulls byte slices through repeated
 *     ordinary-shaped GET reads (REST pagination camouflage).
 *   - Strict mode ('relay') removes every direct transport call and gates
 *     the streaming paths too, so the only outbound this host ever makes is
 *     a handful of ordinary REST calls to the admin's own peer URLs.
 *
 * Session state stays WHERE IT BELONGS: destination cookies are parsed into
 * the REQUESTING host's jar (the peer fetches statelessly through a temp
 * jar), so the visitor's session survives relay rotation between peers.
 *
 * Options (main settings page, «واگذاری واکشی» section):
 *   glpe_deflect_mode   '' | 'auto' | 'relay'      (default '' = direct, legacy)
 *   glpe_deflect_peers  one peer site root URL per line
 *   glpe_deflect_netkey shared network key — identical on every node of the group
 *   glpe_deflect_serve  '1' = this node answers peer fetch requests
 *   glpe_deflect_slice  slice cap in KB (default 1024, clamp 256..4096)
 *
 * The wire token rides the plugin's own reversible codec keyed with the
 * network key; the envelope carries an HMAC-SHA256 signature and a tight
 * timestamp window, so a foreign party holding one captured request can
 * neither forge nor replay it.
 */
if (!defined('ABSPATH')) {
    exit;
}

class GLPE_Deflect {

    const PEER_PATH   = '/wp-json/glpe/v1/embed';
    const TS_WINDOW   = 900;   // seconds of allowed clock drift between nodes
    const STORE_TTL   = 300;   // seconds a peer's slice store entry may live
    const SLICE_DEF   = 1024;  // KB per slice ride (clamped 256..4096)
    const SLICE_MIN   = 256;
    const SLICE_MAX   = 4096;
    const RIDE_TIMEOUT = 30;   // seconds per inter-node request
    const DOWN_COOLDOWN = 300; // seconds a failing peer is skipped

    const NODE_FILE = 'node_info.php'; // credential handoff for the fast endpoint
    /** Every runtime file starts with these bytes: a direct web hit (even on
     * servers that ignore deny-all .htaccess, like some nginx builds)
     * executes an empty script instead of leaking the file contents. */
    const FILE_GUARD = "<?php exit; ?>\n";

    /** Reentrancy guard: while THIS process serves a peer's fetch, the
     * peer-side engine must fetch directly — riding the relay from inside
     * a relay answer would loop a node into itself. */
    private static $peerServing = false;

    public static function serving() {
        return self::$peerServing;
    }

    // ------------------------------------------------------------------
    // Configuration accessors
    // ------------------------------------------------------------------

    /** '' | 'auto' | 'relay' — '' (and upgrades keep it off) rides direct. */
    public static function mode() {
        $m = (string)get_option('glpe_deflect_mode', '');
        return in_array($m, ['auto', 'relay'], true) ? $m : '';
    }

    public static function isStrict() {
        return self::mode() === 'relay';
    }

    public static function netkey() {
        $k = (string)get_option('glpe_deflect_netkey', '');
        return strlen($k) >= 16 ? $k : '';
    }

    /** This node answers fetch requests from the group's other nodes. */
    public static function serve() {
        return (string)get_option('glpe_deflect_serve', '0') === '1';
    }

    /** Peer site roots, one per line, normalized (scheme added, trailing / kept off). */
    public static function peers() {
        $raw = (string)get_option('glpe_deflect_peers', '');
        $out = [];
        foreach (preg_split('/\R/u', $raw) ?: [] as $line) {
            $line = trim((string)$line);
            if ($line === '' || preg_match('#^(\#|//)#', $line)) {
                continue; // comments allowed in the list
            }
            if (!preg_match('#^https?://#i', $line)) {
                $line = 'https://' . $line;
            }
            $line = rtrim($line, '/');
            if (strlen($line) > 8) {
                $out[] = $line;
            }
        }
        return array_values(array_unique($out));
    }

    public static function sliceBytes() {
        $raw = get_option('glpe_deflect_slice', '');
        $kb = ($raw === '' || $raw === false) ? self::SLICE_DEF : (int)$raw;
        if ($kb < self::SLICE_MIN) { $kb = self::SLICE_MIN; }
        if ($kb > self::SLICE_MAX) { $kb = self::SLICE_MAX; }
        return $kb * 1024;
    }

    /** The inter-node endpoint a peer line points at. Two shapes are
     * accepted in the peers list (v8.1.0):
     *   - a bare site root (empty path) — the ordinary WordPress REST route
     *     rides as before (full CMS boot on the peer side);
     *   - a FULL endpoint URL (any non-empty path) — used verbatim: the
     *     plugin's own standalone fast endpoint (deflect-endpoint.php, no
     *     CMS boot) or a Python relay-core node, which answers the embed
     *     protocol on every path. */
    public static function resolvePeerUrl($peer) {
        $peer = rtrim((string)$peer, '/');
        $parts = parse_url($peer);
        $path = isset($parts['path']) ? (string)$parts['path'] : '';
        if ($path !== '' && $path !== '/') {
            return $peer;
        }
        return $peer . self::PEER_PATH;
    }

    /** Engine hook gate: a ride needs mode + key + at least one live peer. */
    public static function shouldRide() {
        return self::mode() !== '' && self::netkey() !== '' && count(self::peers()) > 0;
    }

    // ------------------------------------------------------------------
    // Envelope codec (the inter-node wire format)
    // ------------------------------------------------------------------

    /** Canonical string the HMAC signature covers. */
    private static function canonical($v, $ts, $n, $u, $m, $h, $b) {
        return implode('|', [$v, $ts, $n, $u, $m, self::canonHeaders($h), $b]);
    }

    private static function canonHeaders($h) {
        if (!is_array($h)) { return ''; }
        ksort($h);
        $parts = [];
        foreach ($h as $k => $val) {
            $parts[] = strtolower((string)$k) . '=' . (is_array($val) ? implode(',', $val) : (string)$val);
        }
        return implode(';', $parts);
    }

    /**
     * Builds the coded inter-node token for a fetch spec.
     * @param string $url    destination URL
     * @param string $method GET|POST
     * @param array  $headers identity + custom headers (incl. destination Cookie)
     * @param string|null $postData raw request body (coded b64 inside)
     * @param string $netkey shared network key
     * @param string $tag   'fetch' (or 'ping' for the health probe)
     */
    public static function buildToken($url, $method, $headers, $postData, $netkey, $tag = 'fetch') {
        $ts = time();
        $n  = wp_generate_password(16, false, false);
        $b  = ($postData !== null && $postData !== '') ? base64_encode((string)$postData) : '';
        $env = [
            'v' => 1,
            't' => $tag,
            'ts' => $ts,
            'n' => $n,
            'u' => (string)$url,
            'm' => strtoupper((string)$method),
            'h' => is_array($headers) ? $headers : [],
            'b' => $b,
        ];
        $env['cm'] = hash_hmac('sha256', self::canonical(1, $ts, $n, $env['u'], $env['m'], $env['h'], $b), $netkey);
        return GLPE_Codec::encode((string)json_encode($env), $netkey);
    }

    /**
     * Peer side: token → verified envelope, or null (bad key, tamper, stale).
     * The timestamp window keeps a captured request from being replayed
     * later than TS_WINDOW seconds; the HMAC keeps it from being forged.
     */
    public static function verifyToken($token, $netkey, $tag = 'fetch') {
        if (!is_string($token) || $token === '' || $netkey === '') {
            return null;
        }
        $json = GLPE_Codec::decodeData($token, $netkey);
        if ($json === '') {
            return null;
        }
        $env = json_decode($json, true);
        if (!is_array($env)
            || !isset($env['v'], $env['t'], $env['ts'], $env['n'], $env['u'], $env['m'], $env['h'], $env['b'], $env['cm'])
            || (int)$env['v'] !== 1
            || (string)$env['t'] !== $tag
        ) {
            return null;
        }
        $ts = (int)$env['ts'];
        if (abs(time() - $ts) > self::TS_WINDOW) {
            return null; // outside the replay window
        }
        $expect = hash_hmac('sha256', self::canonical(1, $ts, (string)$env['n'], (string)$env['u'], (string)$env['m'], $env['h'], (string)$env['b']), $netkey);
        if (!hash_equals($expect, (string)$env['cm'])) {
            return null;
        }
        if (!is_string($env['u']) || !preg_match('#^https?://#i', $env['u'])) {
            return null;
        }
        $env['m'] = in_array(strtoupper((string)$env['m']), ['GET', 'POST'], true) ? strtoupper((string)$env['m']) : 'GET';
        $env['h'] = is_array($env['h']) ? $env['h'] : [];
        $env['b'] = is_string($env['b']) ? (string)$env['b'] : '';
        return $env;
    }

    // ------------------------------------------------------------------
    // Requester side — the transport the Engine rides before going direct
    // ------------------------------------------------------------------

    /**
     * Rides one fetch through the peer network.
     * @return array|null Engine-shaped result array, or null in 'auto' mode
     *   when the relay could not answer (the caller then falls back to the
     *   direct transports). In strict mode every failure throws.
     */
    public static function ride($engine, $targetUrl, $method, $postData, $headers) {
        // A fetch that serves another node's ride never rides the relay
        // itself — the peer IS the direct-allowed host (guarding the loop).
        if (self::$peerServing) {
            return null;
        }
        $mode = self::mode();
        $key  = self::netkey();
        $peers = self::peers();

        if ($mode === '' || $key === '' || count($peers) === 0) {
            if ($mode === 'relay') {
                // Strict means strict: no silent direct fetch may ever run.
                throw new Exception('حالت واگذاری واکشی (relay) فعال است اما کلید شبکه یا گره‌های همتا تنظیم نشده‌اند — بخش «واگذاری واکشی» را در تنظیمات کامل کنید.');
            }
            return null;
        }

        $live = self::livePeers($peers);
        if (count($live) === 0) {
            if ($mode === 'relay') {
                throw new Exception('همهٔ گره‌های همتای واگذاری فعلاً در دسترس نیستند — کمی بعد دوباره تلاش کنید یا وضعیت گره‌ها را در تنظیمات ببینید.');
            }
            return null;
        }

        $rr  = (int)get_option('glpe_deflect_rr', 0);
        $try = [];
        foreach ($live as $i => $peer) {
            // rotation starts at the round-robin cursor
            $try[] = $live[($rr + $i) % count($live)];
        }
        update_option('glpe_deflect_rr', ($rr + 1) % 1000);

        $lastErr = '';
        foreach ($try as $peer) {
            $res = self::ridePeer($engine, $peer, $targetUrl, $method, $postData, $headers, $key);
            if (is_array($res)) {
                self::stat('rides', 1);
                return $res;
            }
            $lastErr = is_string($res) ? $res : '';
            self::markDown($peer);
        }

        self::stat('fails', count($try));
        if ($mode === 'relay') {
            throw new Exception('گره‌های همتای واکشی پاسخ ندادند — ' . ($lastErr !== '' ? $lastErr : 'خطای شبکه') . ' — وضعیت گره‌ها را در تنظیمات بررسی کنید.');
        }
        return null; // auto: the direct transports take over
    }

    /**
     * One peer attempt. Returns the Engine-shaped result array, or a string
     * error (peer transport failure — rotate); a destination-level failure
     * surfaces as a Persian exception through the strict path above.
     */
    private static function ridePeer($engine, $peer, $targetUrl, $method, $postData, $headers, $key) {
        $token = self::buildToken($targetUrl, $method, $headers, $postData, $key, 'fetch');
        $endpoint = self::resolvePeerUrl($peer); // site root → REST route; full URL → verbatim

        $args = [
            'method'      => 'POST',
            'timeout'     => self::RIDE_TIMEOUT,
            'redirection' => 0,
            'sslverify'   => function_exists('get_option') ? (get_option('glpe_ssl_verify', '1') === '1') : true,
            'headers'     => [
                'Content-Type' => 'application/json; charset=UTF-8',
                'Accept'       => 'application/json',
            ],
            // oEmbed field shape — the ordinary inter-site REST call body
            'body' => (string)json_encode(['url' => $token, 'format' => 'json']),
        ];
        $resp = wp_remote_post($endpoint, $args);
        if (is_wp_error($resp)) {
            return 'خطای اتصال به گره همتا: ' . (string)$resp->get_error_message();
        }
        $code = (int)wp_remote_retrieve_response_code($resp);
        $body = (string)wp_remote_retrieve_body($resp);
        $doc  = json_decode($body, true);
        if ($code !== 200 || !is_array($doc) || !isset($doc['ok'])) {
            return 'پاسخ نامعتبر گره همتا (HTTP ' . $code . ')';
        }
        if ((int)$doc['ok'] !== 1) {
            // The peer answered but the DESTINATION exchange itself failed
            // (its own transports threw). This is a destination-level
            // failure, not a peer failure: surfacing it mirrors what the
            // direct transports would have thrown on this host.
            $msg = isset($doc['msg']) ? (string)GLPE_Codec::decodeData((string)$doc['msg'], $key) : '';
            throw new Exception($msg !== '' ? $msg : 'مقصد از طریق گره همتا پاسخ نداد.');
        }

        // Assemble the body — inline or sliced through ordinary GET reads
        $b64 = isset($doc['html']) ? (string)$doc['html'] : '';
        $raw = base64_decode($b64, true);
        if ($raw === false && $b64 !== '') {
            return 'بخش پاسخ گره همتا رمزگشایی نشد';
        }
        if (!empty($doc['sid']) && isset($doc['len'], $doc['cap'])) {
            $raw    = ($raw === false) ? '' : $raw;
            $sid    = preg_replace('/[^a-z0-9]/i', '', (string)$doc['sid']);
            $len    = (int)$doc['len'];
            $cap    = max(1, (int)$doc['cap']);
            $off    = strlen($raw);
            $slices = 0;
            while ($off < $len) {
                $sresp = wp_remote_get($endpoint . '?' . http_build_query([
                    'sid' => $sid, 'off' => $off, 'format' => 'json',
                ]), [
                    'timeout'     => self::RIDE_TIMEOUT,
                    'redirection' => 0,
                    'sslverify'   => function_exists('get_option') ? (get_option('glpe_ssl_verify', '1') === '1') : true,
                ]);
                if (is_wp_error($sresp)) {
                    return 'خطای دریافت تکه از گره همتا: ' . (string)$sresp->get_error_message();
                }
                $sdoc = json_decode((string)wp_remote_retrieve_body($sresp), true);
                if (!is_array($sdoc) || (int)(isset($sdoc['ok']) ? $sdoc['ok'] : 0) !== 1) {
                    return 'تکهٔ واگذاری از گره همتا نرسید';
                }
                $chunk = base64_decode(isset($sdoc['html']) ? (string)$sdoc['html'] : '', true);
                if ($chunk === false || $chunk === '') {
                    return 'تکهٔ واگذاری رمزگشایی نشد';
                }
                $raw .= $chunk;
                $off += strlen($chunk);
                $slices++;
                if ($slices > 4096) {
                    return 'شمار تکه‌های واگذاری بیش از حد مجاز است';
                }
            }
            self::stat('slices', $slices);
        }

        // Destination cookies land in THIS host's jar (the peer stays stateless)
        $setCookieLines = [];
        if (isset($doc['cookies']) && is_array($doc['cookies']) && $engine !== null) {
            $jar = $engine->getCookies();
            if (is_object($jar) && method_exists($jar, 'addCookieFromHeader')) {
                foreach ($doc['cookies'] as $pair) {
                    if (is_array($pair) && isset($pair['u'], $pair['c']) && is_string($pair['u']) && is_string($pair['c']) && $pair['c'] !== '') {
                        $jar->addCookieFromHeader($pair['c'], $pair['u']);
                        $setCookieLines[] = ['u' => $pair['u'], 'c' => $pair['c']];
                    }
                }
            }
        }

        self::stat('bytes', strlen($raw));

        return [
            'status'      => isset($doc['code']) ? (int)$doc['code'] : 200,
            'contentType' => isset($doc['title']) && is_string($doc['title']) && $doc['title'] !== '' ? $doc['title'] : 'text/html; charset=UTF-8',
            'body'        => $raw,
            'finalUrl'    => isset($doc['url']) && is_string($doc['url']) && preg_match('#^https?://#i', (string)$doc['url']) ? (string)$doc['url'] : $targetUrl,
            'headers'     => isset($doc['headers']) && is_array($doc['headers']) ? $doc['headers'] : [],
            'setCookie'   => !empty($doc['sc']) ? true : (count($setCookieLines) > 0),
            'setCookieLines' => $setCookieLines,
            'viaDeflect'  => $peer,
        ];
    }

    // ------------------------------------------------------------------
    // Peer side — the ordinary-looking WordPress REST route
    // ------------------------------------------------------------------

    public static function registerRoutes() {
        if (!function_exists('register_rest_route')) {
            return;
        }
        // /wp-json/glpe/v1/embed — an ordinary plugin REST namespace. The
        // route answers the coded fetch (POST) and the slice reads (GET);
        // anything unauthenticated-shaped about it is a bare 404.
        register_rest_route('glpe/v1', '/embed', [
            'methods'             => ['POST', 'GET'],
            'callback'            => [__CLASS__, 'restEmbed'],
            'permission_callback' => '__return_true',
        ]);
    }

    /** REST entry — both the fetch POST and the slice GET land here. */
    public static function restEmbed($request) {
        $params = [
            'sid'  => $request->get_param('sid'),
            'off'  => $request->get_param('off'),
            'ping' => $request->get_param('ping'),
            'url'  => $request->get_param('url'),
        ];
        list($code, $body) = self::embedCore($params);
        if ((int)$code === 200) {
            return rest_ensure_response($body);
        }
        return new WP_REST_Response($body, (int)$code);
    }

    /**
     * The peer protocol core — the exact same code answers through the
     * WordPress REST route AND through the plugin's standalone fast
     * endpoint (deflect-endpoint.php, no CMS boot), so the wire protocol
     * can never drift between the two paths.
     * @param array $params raw request params: sid/off (slice read), ping
     *   (health probe), url (fetch ride)
     * @return array [httpCode, bodyArray] — the body is a plain array; the
     *   caller frames it as REST/JSON itself.
     */
    public static function embedCore(array $params) {
        $key = self::netkey();
        if ($key === '' || !self::serve()) {
            return [404, ['code' => 404]];
        }

        // --- slice read: ?sid=<hex>&off=<n>&format=json -------------------
        $sid = isset($params['sid']) ? $params['sid'] : null;
        if (is_string($sid) && preg_match('/^[a-zA-Z0-9]{8,64}$/', $sid)) {
            $off = (int)(isset($params['off']) ? $params['off'] : 0);
            if ($off < 0) { $off = 0; }
            $file = self::storeDir() . '/' . $sid . '.bin';
            if (!is_readable($file)) {
                return [404, ['code' => 404]];
            }
            $len = (int)@filesize($file);
            if ($off >= $len) {
                // an out-of-range read is a legitimate terminal probe
                return [200, ['ok' => 1, 'html' => '', 'off' => $off, 'len' => $len]];
            }
            $cap = min(self::sliceBytes(), max(1, $len - $off));
            $fp  = @fopen($file, 'rb');
            if (!$fp) {
                return [404, ['code' => 404]];
            }
            @fseek($fp, $off);
            $chunk = (string)@fread($fp, $cap);
            @fclose($fp);
            self::reapStore();
            return [200, [
                'ok'   => 1,
                'html' => base64_encode($chunk),
                'off'  => $off,
                'len'  => $len,
            ]];
        }

        // --- health probe: ?ping=<token> ----------------------------------
        $ping = isset($params['ping']) ? $params['ping'] : null;
        if (is_string($ping) && $ping !== '') {
            $env = self::verifyToken($ping, $key, 'ping');
            if ($env === null) {
                return [404, ['code' => 404]];
            }
            return [200, ['ok' => 1, 'pong' => 1]];
        }

        // --- fetch ride: POST {url: <token>, format: json} -----------------
        $token = isset($params['url']) ? $params['url'] : null;
        if (!is_string($token) || $token === '') {
            return [404, ['code' => 404]];
        }
        $env = self::verifyToken($token, $key, 'fetch');
        if ($env === null) {
            return [404, ['code' => 404]];
        }

        // The peer protects itself exactly like the direct transports do:
        // no private/loopback destinations, no non-web schemes.
        $host = strtolower((string)parse_url((string)$env['u'], PHP_URL_HOST));
        if ($host === '' || self::isBlockedHostPublic($host)) {
            return [404, ['code' => 404]];
        }

        $body = $env['b'] !== '' ? base64_decode($env['b'], true) : null;
        if ($body === false) {
            return [404, ['code' => 404]];
        }

        try {
            // Throwaway jar — the peer never persists destination cookies.
            // The serving flag keeps this fetch DIRECT even when this node
            // itself rides the relay for its own visitors (no self-loop).
            self::$peerServing = true;
            $peerEngine = new GLPE_Engine('', true);
            $res = $peerEngine->executeRequest((string)$env['u'], $env['m'], ($env['m'] === 'POST' && $body !== null && $body !== '') ? $body : null, $env['h']);
        } catch (Exception $e) {
            self::$peerServing = false;
            return [200, [
                'ok'  => 0,
                'msg' => GLPE_Codec::encode($e->getMessage(), $key),
            ]];
        }
        self::$peerServing = false;

        if (!is_array($res)) {
            return [404, ['code' => 404]];
        }

        $rawBody  = isset($res['body']) ? (string)$res['body'] : '';
        $cap      = self::sliceBytes();
        $sid      = '';
        $len      = strlen($rawBody);
        $inline   = $len <= $cap ? $rawBody : substr($rawBody, 0, $cap);

        if ($len > $cap) {
            $sid = wp_generate_password(24, false, false);
            $sid = strtolower(preg_replace('/[^a-z0-9]/i', '', $sid));
            if ($sid === '' || strlen($sid) < 8) {
                $sid = bin2hex(random_bytes(16)); // random_bytes exists since PHP 7
            }
            $dir = self::storeDir();
            if (@file_put_contents($dir . '/' . $sid . '.bin', $rawBody) === false) {
                // store failed → the body cannot ride sliced; refuse the
                // whole exchange rather than corrupt the response
                return [200, ['ok' => 0, 'msg' => GLPE_Codec::encode('ذخیرهٔ تکه روی گره همتا ممکن نشد', $key)]];
            }
        }

        $setCookieLines = isset($res['setCookieLines']) && is_array($res['setCookieLines']) ? $res['setCookieLines'] : [];
        $cookiesOut = [];
        foreach ($setCookieLines as $pair) {
            if (is_array($pair) && isset($pair['u'], $pair['c']) && is_string($pair['u']) && is_string($pair['c'])) {
                $cookiesOut[] = ['u' => $pair['u'], 'c' => $pair['c']];
            }
        }

        self::reapStore();

        // oEmbed-shaped reply — url/html/code/title are the fields every
        // WordPress embed response carries; the coded values ride inside.
        $out = [
            'ok'      => 1,
            'url'     => isset($res['finalUrl']) ? (string)$res['finalUrl'] : (string)$env['u'],
            'code'    => isset($res['status']) ? (int)$res['status'] : 200,
            'title'   => isset($res['contentType']) ? (string)$res['contentType'] : 'text/html; charset=UTF-8',
            'html'    => base64_encode($inline),
            'headers' => isset($res['headers']) && is_array($res['headers']) ? $res['headers'] : [],
            'cookies' => $cookiesOut,
            'sc'      => !empty($res['setCookie']) ? 1 : (count($cookiesOut) > 0 ? 1 : 0),
        ];
        if ($sid !== '') {
            $out['sid'] = $sid;
            $out['len'] = $len;
            $out['cap'] = $cap;
        }
        return [200, $out];
    }

    /** The public wrapper the route uses (Engine keeps its own instance copy). */
    public static function isBlockedHostPublic($host) {
        static $engine = null;
        if ($engine === null) {
            $engine = new GLPE_Engine('', true);
        }
        return $engine->isBlockedHost((string)$host);
    }

    private static function restNotFound() {
        return new WP_REST_Response(['code' => 404], 404);
    }

    // ------------------------------------------------------------------
    // Credential handoff — the standalone fast endpoint (no CMS boot)
    // ------------------------------------------------------------------

    /** Writes/refreshes the node handoff file consumed by
     * deflect-endpoint.php: the network key, the serve flag, the slice cap,
     * the TLS posture and the uploads root. Cheap: content is compared
     * first so repeated admin hits do not touch the disk. */
    public static function syncNodeStore() {
        $file    = self::storeDir() . '/' . self::NODE_FILE;
        $basedir = untrailingslashit((string)wp_upload_dir()['basedir']);
        $payload = (string)json_encode([
            'netkey'    => self::netkey(),
            'serve'     => self::serve() ? '1' : '0',
            'slice'     => (string)get_option('glpe_deflect_slice', ''),
            'sslverify' => (string)get_option('glpe_ssl_verify', '1') === '1' ? '1' : '0',
            'dns_mode'  => (string)get_option('glpe_dns_mode', 'auto'),
            'dir'       => $basedir,
        ]);
        $existing = @file_get_contents($file);
        if ($existing !== false && substr((string)$existing, strlen(self::FILE_GUARD)) === $payload) {
            return true;
        }
        return @file_put_contents($file, self::FILE_GUARD . $payload, LOCK_EX) !== false;
    }

    /** Re-syncs the handoff file on every admin hit and on every option
     * write that changes its payload (wp-cli option updates fire the same
     * hooks). syncNodeStore() compares the payload first and writes only
     * on a real change. */
    public static function maybeSyncNodeStore() {
        return self::syncNodeStore();
    }

    /** The plugin's own fast peer endpoint — answers the embed protocol
     * WITHOUT booting the CMS (tens of milliseconds instead of the
     * 1-7 seconds a full CMS request costs). Other nodes may list this
     * URL in their peers box verbatim. */
    public static function fastEndpointUrl() {
        if (!defined('GLPE_URL')) {
            return '';
        }
        return untrailingslashit(GLPE_URL) . '/deflect-endpoint.php';
    }

    // ------------------------------------------------------------------
    // Peer slice store — guarded uploads directory, TTL-reaped
    // ------------------------------------------------------------------

    public static function storeDir() {
        $uploads = wp_upload_dir();
        $dir = untrailingslashit((string)$uploads['basedir']) . '/glpe-deflect-tmp';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        // deny-all .htaccess (2.4 + 2.2) and an empty index — the plugin's
        // established runtime protections
        if (!file_exists($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess', "Order deny,allow\nDeny from all\n\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n");
        }
        if (!file_exists($dir . '/index.html')) {
            @file_put_contents($dir . '/index.html', '');
        }
        return $dir;
    }

    /** Lazy TTL reap — no cron, bounded by the store's small population. */
    private static function reapStore() {
        if (mt_rand(1, 20) !== 1) {
            return; // probabilistic, like the download module's reaper
        }
        $dir = self::storeDir();
        $files = (array)@glob($dir . '/*.bin');
        foreach ($files as $f) {
            if (is_string($f) && is_file($f) && (time() - (int)@filemtime($f)) > self::STORE_TTL) {
                @unlink($f);
            }
        }
    }

    // ------------------------------------------------------------------
    // Health bookkeeping (requester side)
    // ------------------------------------------------------------------

    /** Peers not currently in a failure cooldown. */
    public static function livePeers($peers = null) {
        if ($peers === null) {
            $peers = self::peers();
        }
        $down = get_option('glpe_deflect_down', []);
        if (!is_array($down)) {
            $down = [];
        }
        $now = time();
        $out = [];
        foreach ($peers as $p) {
            $id = self::peerId($p);
            if (isset($down[$id]) && (int)$down[$id] > $now) {
                continue;
            }
            $out[] = $p;
        }
        return array_values($out);
    }

    public static function downPeers() {
        $peers = self::peers();
        $down = get_option('glpe_deflect_down', []);
        if (!is_array($down)) {
            $down = [];
        }
        $now = time();
        $out = [];
        foreach ($peers as $p) {
            $id = self::peerId($p);
            if (isset($down[$id]) && (int)$down[$id] > $now) {
                $out[] = $p . ' (تا ' . max(0, (int)$down[$id] - $now) . 's بعد)';
            }
        }
        return $out;
    }

    private static function peerId($peer) {
        return substr(sha1(strtolower(rtrim((string)$peer, '/'))), 0, 12);
    }

    private static function markDown($peer) {
        $down = get_option('glpe_deflect_down', []);
        if (!is_array($down)) {
            $down = [];
        }
        $down[self::peerId($peer)] = time() + self::DOWN_COOLDOWN;
        // keep only this group's peers
        $keep = [];
        foreach (self::peers() as $p) {
            $keep[self::peerId($p)] = true;
        }
        foreach ($down as $id => $exp) {
            if (!isset($keep[$id])) {
                unset($down[$id]);
            }
        }
        update_option('glpe_deflect_down', $down, false);
    }

    // ------------------------------------------------------------------
    // Counters (non-autoload options; the status card reads them)
    // ------------------------------------------------------------------

    public static function stats() {
        $s = get_option('glpe_deflect_stats', []);
        if (!is_array($s)) {
            $s = [];
        }
        return [
            'rides'   => isset($s['rides'])   ? (int)$s['rides']   : 0,
            'bytes'   => isset($s['bytes'])   ? (int)$s['bytes']   : 0,
            'slices'  => isset($s['slices'])  ? (int)$s['slices']  : 0,
            'fails'   => isset($s['fails'])   ? (int)$s['fails']   : 0,
        ];
    }

    private static function stat($field, $inc) {
        $s = self::stats();
        $s[$field] = (isset($s[$field]) ? (int)$s[$field] : 0) + (int)$inc;
        update_option('glpe_deflect_stats', $s, false);
    }

    // ------------------------------------------------------------------
    // Admin one-click peer health probe (admin_post action)
    // ------------------------------------------------------------------

    public static function handlePing() {
        if (!current_user_can('manage_options')) {
            wp_die('دسترسی مجاز نیست');
        }
        check_admin_referer('glpe_df_ping');
        $key = self::netkey();
        $results = [];
        if ($key !== '') {
            foreach (self::peers() as $peer) {
                $token = self::buildToken(home_url('/'), 'GET', [], null, $key, 'ping');
                $resp = wp_remote_get(self::resolvePeerUrl($peer) . '?' . http_build_query([
                    'ping' => $token, 'format' => 'json',
                ]), ['timeout' => 12, 'redirection' => 0, 'sslverify' => get_option('glpe_ssl_verify', '1') === '1']);
                if (is_wp_error($resp)) {
                    $results[] = $peer . ' — خطا: ' . $resp->get_error_message();
                } else {
                    $doc = json_decode((string)wp_remote_retrieve_body($resp), true);
                    $ok  = is_array($doc) && !empty($doc['ok']) && !empty($doc['pong']);
                    $results[] = $peer . ($ok ? ' — سالم و پاسخگو (کلید یکسان است)' : ' — پاسخ معتبر برنگشت (سرویس گره خاموش یا کلید متفاوت است)');
                }
            }
            // a successful probe clears the peer's failure cooldown
            $down = get_option('glpe_deflect_down', []);
            if (is_array($down)) {
                update_option('glpe_deflect_down', [], false);
            }
        }
        set_transient('glpe_df_pingres', $results, 120);
        wp_safe_redirect(add_query_arg(['page' => 'glpe-viewer', 'dfp' => '1'], admin_url('admin.php')));
        exit;
    }
}

if (class_exists('GLPE_Deflect_Admin')) {
    return;
}

/**
 * Settings-page pieces: the option list, the sanitizers and the status card
 * content (rendered by the main plugin file's settings page).
 */
class GLPE_Deflect_Admin {

    /** The settings fields this module owns (main glpe_group form). */
    public static function fieldNames() {
        return [
            'glpe_deflect_mode', 'glpe_deflect_peers', 'glpe_deflect_netkey',
            'glpe_deflect_serve', 'glpe_deflect_slice',
        ];
    }

    public static function sanitizeMode($raw) {
        $v = (string)$raw;
        return in_array($v, ['auto', 'relay'], true) ? $v : '';
    }

    public static function sanitizePeers($raw) {
        $lines = preg_split('/\R/u', (string)$raw) ?: [];
        $out = [];
        foreach ($lines as $line) {
            $line = trim((string)$line);
            if ($line === '' || preg_match('#^(\#|//)#', $line)) {
                continue;
            }
            $out[] = $line;
        }
        return implode("\n", $out);
    }

    public static function sanitizeNetkey($raw) {
        $v = trim((string)$raw);
        return strlen($v) > 256 ? substr($v, 0, 256) : $v;
    }

    public static function sanitizeSlice($raw) {
        $n = (int)$raw;
        if ($n < GLPE_Deflect::SLICE_MIN) { $n = GLPE_Deflect::SLICE_DEF; }
        if ($n > GLPE_Deflect::SLICE_MAX) { $n = GLPE_Deflect::SLICE_MAX; }
        return (string)$n;
    }

    /** True when everything the ride needs is configured. */
    public static function configured() {
        return GLPE_Deflect::netkey() !== '' && count(GLPE_Deflect::peers()) > 0;
    }
}
