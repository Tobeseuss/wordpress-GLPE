<?php
/**
 * GLPE Deflect — standalone fast peer endpoint.
 *
 * This file is the express entry of the deflect node: it answers the same
 * embed protocol the WordPress REST route (/wp-json/glpe/v1/embed) answers
 * — the coded fetch ride, the slice reads and the health ping — WITHOUT
 * booting the CMS. On a typical host the whole exchange completes in tens
 * of milliseconds instead of the 1-7 seconds a full CMS request costs.
 *
 * The peers box on OTHER nodes of the group accepts this URL verbatim (a
 * peer line with a non-empty path is used as-is), so a fetch-allowed host
 * can carry the group's fetches at express speed while staying a perfectly
 * ordinary plugin install.
 *
 * Request flow:
 *   1. Locate the node handoff file (uploads/glpe-deflect-tmp/node_info.php)
 *      written and kept in sync by the plugin. It carries the network key,
 *      the serve flag, the slice cap, the TLS posture and the uploads root
 *      (self-exit guarded).
 *   2. Define the minimal runtime shims the shared protocol core reads
 *      through CMS functions. wp_remote_request is deliberately NOT
 *      defined: the engine then fetches through its own raw cURL transport
 *      — the exact code the CMS path uses when the WP HTTP API is absent.
 *   3. Hand the params to the shared protocol core (GLPE_Deflect::
 *      embedCore) — the exact same code the REST route runs, so the wire
 *      protocol can never drift between the two paths.
 *
 * If anything is missing (handoff file absent, serving disabled, malformed
 * envelope, wrong method) the endpoint answers a bare 404 and reveals
 * nothing — the same posture the CMS route takes.
 */

// Locate the uploads root from this file's position:
// wp-content/plugins/glpe-viewer/deflect-endpoint.php → wp-content/uploads
$glpeNodeDir = dirname(__DIR__, 2) . '/uploads/glpe-deflect-tmp';

// Read the guarded handoff file (first line is a self-exit tag, payload is JSON).
$glpeNodeStore = null;
foreach ([$glpeNodeDir . '/node_info.php', $glpeNodeDir . '/node_info.json'] as $glpeNodeFile) {
    if (is_readable($glpeNodeFile)) {
        $glpeRaw = (string)file_get_contents($glpeNodeFile);
        $glpeRaw = preg_replace('/^<\?php[^;]*;[^\n]*\n?/', '', $glpeRaw, 1);
        $glpeNodeStore = json_decode((string)$glpeRaw, true);
        if (is_array($glpeNodeStore)) {
            break;
        }
        $glpeNodeStore = null;
    }
}
if (!is_array($glpeNodeStore) || empty($glpeNodeStore['serve'])) {
    http_response_code(404);
    header('Cache-Control: no-store, max-age=0');
    exit;
}

// Only the two shapes the inter-node protocol speaks.
$glpeMethod = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string)$_SERVER['REQUEST_METHOD']) : 'GET';
if ($glpeMethod !== 'POST' && $glpeMethod !== 'GET') {
    http_response_code(404);
    header('Cache-Control: no-store, max-age=0');
    exit;
}

// Minimal runtime shims — only defined when the CMS is NOT already running
// (a direct hit), so including this file from WP context stays harmless.
if (!function_exists('get_option')) {
    function get_option($name, $default = false) {
        global $glpeNodeStore;
        switch ((string)$name) {
            case 'glpe_deflect_netkey':
                return isset($glpeNodeStore['netkey']) && is_string($glpeNodeStore['netkey']) ? $glpeNodeStore['netkey'] : '';
            case 'glpe_deflect_serve':
                return !empty($glpeNodeStore['serve']) ? '1' : '0';
            case 'glpe_deflect_slice':
                return isset($glpeNodeStore['slice']) && is_string($glpeNodeStore['slice']) ? $glpeNodeStore['slice'] : '';
            case 'glpe_ssl_verify':
                return (isset($glpeNodeStore['sslverify']) && $glpeNodeStore['sslverify'] === '0') ? '0' : '1';
            case 'glpe_dns_mode':
                return isset($glpeNodeStore['dns_mode']) && is_string($glpeNodeStore['dns_mode']) ? $glpeNodeStore['dns_mode'] : 'auto';
        }
        // Everything else (deflect MODE included) stays at its default: the
        // fast endpoint serves — it never rides the relay itself, and the
        // engine's reentrancy guard doubles as the belt under that.
        return $default;
    }
}
if (!function_exists('wp_upload_dir')) {
    function wp_upload_dir() {
        global $glpeNodeStore;
        $basedir = isset($glpeNodeStore['dir']) && is_string($glpeNodeStore['dir']) && $glpeNodeStore['dir'] !== ''
            ? $glpeNodeStore['dir']
            : dirname(__DIR__, 2) . '/uploads';
        return ['basedir' => $basedir, 'error' => false];
    }
}
if (!function_exists('untrailingslashit')) {
    function untrailingslashit($value) {
        return rtrim((string)$value, '/\\');
    }
}
if (!function_exists('update_option')) {
    function update_option($name, $value) {
        return false; // the fast endpoint never writes CMS options
    }
}
if (!function_exists('wp_generate_password')) {
    function wp_generate_password($length, $special = false, $extra = false) {
        // hex is a valid subset of the alphanumeric alphabet the callers expect
        $n = (int)$length;
        if ($n < 1) { $n = 16; }
        return substr(bin2hex(random_bytes((int)ceil($n / 2))), 0, $n);
    }
}
if (!function_exists('sanitize_key')) {
    function sanitize_key($key) {
        return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)$key));
    }
}
if (!function_exists('wp_json_encode')) {
    function wp_json_encode($data, $flags = 0) {
        $json = json_encode($data, $flags);
        return $json === false ? '' : (string)$json;
    }
}
if (!function_exists('esc_attr')) {
    function esc_attr($text) {
        return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('home_url')) {
    function home_url($path = '/') {
        // Defensive only — the peer core never builds view links.
        $host = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : 'localhost';
        return 'http://' . $host . '/' . ltrim((string)$path, '/');
    }
}
if (!function_exists('add_query_arg')) {
    function add_query_arg($args, $url = '') {
        return (string)$url; // defensive — not used by the peer core
    }
}
if (!function_exists('glpeNodeAbort')) {
    function glpeNodeAbort() {
        http_response_code(404);
        header('Cache-Control: no-store, max-age=0');
        exit;
    }
}

// The protocol core refuses to run without the CMS context marker; this
// endpoint IS the context, so it declares it itself.
if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}

// A partially extracted update must never fatal here — fail closed instead.
if (!file_exists(__DIR__ . '/includes/Engine.php') || !file_exists(__DIR__ . '/includes/Deflect.php')) {
    glpeNodeAbort();
}
require __DIR__ . '/includes/Codec.php';
require __DIR__ . '/includes/Cookies.php';
if (!class_exists('GLPE_Dns') && file_exists(__DIR__ . '/includes/Dns.php')) {
    require __DIR__ . '/includes/Dns.php';
}
require __DIR__ . '/includes/Engine.php';
require __DIR__ . '/includes/Deflect.php';

// ---- collect the request params the protocol core reads -------------------
$params = [
    'sid'  => isset($_GET['sid']) ? $_GET['sid'] : null,
    'off'  => isset($_GET['off']) ? $_GET['off'] : 0,
    'ping' => isset($_GET['ping']) ? $_GET['ping'] : null,
    'url'  => null,
];
if ($glpeMethod === 'POST') {
    $rawBody = (string)file_get_contents('php://input');
    $doc = $rawBody !== '' ? json_decode($rawBody, true) : null;
    if (is_array($doc) && isset($doc['url']) && is_string($doc['url'])) {
        $params['url'] = $doc['url'];
    } elseif (isset($_POST['url']) && is_string($_POST['url'])) {
        $params['url'] = $_POST['url']; // tolerant of form-shaped riders
    }
}

// ---- the shared protocol core (identical code to the REST route) ----------
list($glpeCode, $glpeBody) = GLPE_Deflect::embedCore($params);

http_response_code((int)$glpeCode);
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, max-age=0');
echo (string)json_encode($glpeBody);
exit;
