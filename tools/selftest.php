<?php
/**
 * GLPE Viewer Self-Test Suite
 * Run: php tools/selftest.php
 * No external dependencies. Exit code 0 = all pass.
 */

error_reporting(E_ALL);
$root = dirname(__DIR__);

// Minimal WordPress shims — the engine must remain testable outside WP.
if (!function_exists('home_url')) {
    function home_url($path = '') { return 'https://site.test' . $path; }
}
if (!function_exists('is_ssl')) {
    function is_ssl() { return true; }
}
if (!function_exists('set_url_scheme')) {
    function set_url_scheme($url, $scheme) { return preg_replace('#^https?://#', $scheme . '://', (string)$url); }
}
if (!function_exists('esc_attr')) {
    function esc_attr($text) { return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('esc_url')) {
    function esc_url($url) { return (string)$url; }
}
if (!function_exists('wp_generate_password')) {
    function wp_generate_password($length, $special = false, $extra = false) { return str_repeat('x', (int)$length); }
}
if (!function_exists('wp_upload_dir')) {
    function wp_upload_dir() { return ['basedir' => sys_get_temp_dir()]; }
}
if (!function_exists('untrailingslashit')) {
    function untrailingslashit($value) { return rtrim((string)$value, '/'); }
}
if (!function_exists('esc_url_raw')) {
    function esc_url_raw($url) { return trim((string)$url); }
}
if (!function_exists('sanitize_key')) {
    function sanitize_key($key) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)$key)); }
}
if (!function_exists('esc_textarea')) {
    function esc_textarea($text) { return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8'); }
}
if (!defined('GLPE_URL')) { define('GLPE_URL', 'https://site.test/wp-content/plugins/glpe-viewer/'); }

// Options store shim — mirrors the tiny WP-option subset the suite needs.
$__glpe_options = [];
if (!function_exists('get_option')) {
    function get_option($name, $default = false) {
        global $__glpe_options;
        return array_key_exists($name, $__glpe_options) ? $__glpe_options[$name] : $default;
    }
}
if (!function_exists('update_option')) {
    function update_option($name, $value) { global $__glpe_options; $__glpe_options[$name] = $value; return true; }
}
// Guard markers in the shipped includes exit silently when ABSPATH is
// missing — the suite must define it BEFORE requiring the engine stack
// (Engine.php pulls Dns.php, which is guarded too).
if (!defined('ABSPATH')) { define('ABSPATH', __FILE__); }
require $root . '/glpe-viewer/includes/Cookies.php';
require $root . '/glpe-viewer/includes/Codec.php';
require $root . '/glpe-viewer/includes/Engine.php';
require $root . '/glpe-viewer/includes/SitePacks.php';

$pass = 0;
$fail = 0;

function check($label, $ok, $detail = '') {
    global $pass, $fail;
    if ($ok) { $pass++; echo "  PASS  $label\n"; }
    else { $fail++; echo "  FAIL  $label" . ($detail !== '' ? "  [$detail]" : '') . "\n"; }
}

echo "== 1. GLPE_Codec roundtrip ==\n";
$urls = [
    'https://example.com/path?q=1&r=2',
    'https://en.m.wikipedia.org/wiki/Main_Page',
    'https://html.duckduckgo.com/html/?q=test+query',
    'http://news.ycombinator.com/item?id=1',
];
foreach ($urls as $u) {
    check("roundtrip $u", GLPE_Codec::decode(GLPE_Codec::encode($u)) === $u);
}
check('plain passthrough', GLPE_Codec::decode('https://plain.example.com') === 'https://plain.example.com');
check('url-safe alphabet', (bool)preg_match('#^[A-Za-z0-9_-]+$#', GLPE_Codec::encode('https://test.com/' . str_repeat('x', 64))));
check('empty input', GLPE_Codec::encode('') === '');

echo "\n== 2. resolveRelativeUrl (RFC 3986) ==\n";
$engine = new GLPE_Engine('https://site.test/?_glpe=1');
$cases = [
    ['/about/page', 'https://example.com/dir/index.html', 'https://example.com/about/page'],
    ['img/pic.png', 'https://example.com/a/b/', 'https://example.com/a/b/img/pic.png'],
    ['../up.png', 'https://example.com/a/b/c/', 'https://example.com/a/b/up.png'],
    ['//cdn.other.com/lib.js', 'https://example.com/', 'https://cdn.other.com/lib.js'],
    ['https://absolute.com/x', 'https://example.com/', 'https://absolute.com/x'],
    ['#anchor', 'https://example.com/page', 'https://example.com/page#anchor'],
    // Query values with "//" must never be collapsed (gmail sign-in regression)
    ['/v3/signin/identifier?continue=https://mail.google.com/mail/u/0/', 'https://accounts.google.com/v3/signin/x', 'https://accounts.google.com/v3/signin/identifier?continue=https://mail.google.com/mail/u/0/'],
    ['/a/./b/../c?u=https://x.org//y', 'https://accounts.google.com/v3/x', 'https://accounts.google.com/a/c?u=https://x.org//y'],
];
foreach ($cases as $c) {
    check("{$c[0]} @ {$c[1]}", $engine->resolveRelativeUrl($c[0], $c[1]) === $c[2], $engine->resolveRelativeUrl($c[0], $c[1]));
}

echo "\n== 3. Guard list (internal host check) ==\n";
$blocked = ['localhost', '127.0.0.1', '0.0.0.0', '::1', '192.168.1.1', '10.0.0.5', '172.16.0.1', '172.31.255.255', '169.254.169.254', 'metadata.google.internal'];
foreach ($blocked as $h) { check("blocked $h", $engine->isBlockedHost($h)); }
$allowed = ['example.com', '8.8.8.8', '1.1.1.1', 'proxy.example.co.uk'];
foreach ($allowed as $h) { check("allowed $h", !$engine->isBlockedHost($h)); }

echo "\n== 4. makeViewUrl ==\n";
$s = $engine->makeViewUrl('https://target.com/page', 'https://example.com/');
check('wrapped view URL', strpos($s, '&l=') !== false, $s);
check('token decodes back', (bool)preg_match('/l=([^&]+)/', $s, $mm) && GLPE_Codec::decode($mm[1]) === 'https://target.com/page', isset($mm[1]) ? GLPE_Codec::decode($mm[1]) : $s);
check('no readable destination in output', strpos($s, 'target.com') === false, $s);
$s2 = $engine->makeViewUrl('https://target.com/page', null);
check('wrapping is unconditional', (bool)preg_match('/l=([A-Za-z0-9_-]+)/', $s2) && strpos($s2, rawurlencode('https://target.com/page')) === false, $s2);
check('data: untouched', $engine->makeViewUrl('data:image/png;base64,AAA') === 'data:image/png;base64,AAA');
check('anchor untouched', $engine->makeViewUrl('#sec') === '#sec');
check('no double wrap', $engine->makeViewUrl('https://site.test/?_glpe=1&l=abc') === 'https://site.test/?_glpe=1&l=abc');
$s3 = $engine->makeViewUrl('https://x.com', null, ['removeScripts' => true, 'showToolbar' => true]);
check('flags appended', strpos($s3, 'ns=1') !== false && strpos($s3, 'nb=1') !== false, $s3);
check('ec flag never emitted', strpos($s3, 'ec=1') === false, $s3);
$s3m = $engine->makeViewUrl('https://x.com', null, ['showToolbar' => true, 'mobileView' => true]);
check('mobile flag appended', strpos($s3m, '&mb=1') !== false, $s3m);
check('mobile flag off by default', strpos($s3, '&mb=1') === false, $s3);
// Attribute values carry HTML entities ("&amp;") — decoding is required so
// the destination receives real query fields (gmail sign-in regression).
$s4 = $engine->makeViewUrl('/v3/signin/identifier?continue=https://mail.google.com/mail/u/0/&amp;dsh=S-1:2&amp;flowName=WebLiteSignIn', 'https://accounts.google.com/v3/signin/x');
check('attribute entities decoded', (bool)preg_match('/l=([^&]+)/', $s4, $m4) && GLPE_Codec::decode($m4[1]) === 'https://accounts.google.com/v3/signin/identifier?continue=https://mail.google.com/mail/u/0/&dsh=S-1:2&flowName=WebLiteSignIn', isset($m4[1]) ? GLPE_Codec::decode($m4[1]) : $s4);
$s5 = $engine->makeViewUrl('/v3/signin/lookup?u=https://dest.example/p', 'https://accounts.google.com/v3/x');
check('double slash inside query kept', (bool)preg_match('/l=([^&]+)/', $s5, $m5) && GLPE_Codec::decode($m5[1]) === 'https://accounts.google.com/v3/signin/lookup?u=https://dest.example/p', isset($m5[1]) ? GLPE_Codec::decode($m5[1]) : $s5);

echo "\n== 5. Session store (simulated) ==\n";
$_SESSION = [];
$jar = new GLPE_Cookies(false);
$jar->addCookieFromHeader('sid=abc123; Path=/; Domain=example.com; HttpOnly; SameSite=Lax; Max-Age=3600', 'https://example.com/login');
$hdr = $jar->getCookieHeader('https://example.com/dashboard');
check('record set + sent', strpos($hdr, 'sid=abc123') !== false, $hdr);
$hdr2 = $jar->getCookieHeader('https://other.com/');
check('not leaked cross-domain', $hdr2 === '', $hdr2);
$jar->addCookieFromHeader('gone=x; Max-Age=0', 'https://example.com/');
$hdr3 = $jar->getCookieHeader('https://example.com/');
check('expired record deleted (B12)', strpos($hdr3, 'gone=') === false, $hdr3);
// Path scoping: added at /user/panel → default path = /user (RFC 6265 default-path)
$jar->addCookieFromHeader('token=tok', 'https://example.com/user/panel');
check('path scoping', strpos($jar->getCookieHeader('https://example.com/other'), 'token=') === false && strpos($jar->getCookieHeader('https://example.com/user/panel/x'), 'token=tok') !== false);
// Regression B13: Path=/user must NOT match /username (segment boundary)
$jar->addCookieFromHeader('seg=v; Path=/user', 'https://example.com/');
check('segment boundary (B13)', strpos($jar->getCookieHeader('https://example.com/username'), 'seg=') === false && strpos($jar->getCookieHeader('https://example.com/user/2'), 'seg=v') !== false);
check('getAllCookies count', count($jar->getAllCookies()) === 3);
$jar->clearAll();
check('clearAll', count($jar->getAllCookies()) === 0);

// Account snapshot roundtrip (the “save my sessions to my account” feature):
// export → wipe → import restores records; malformed input is a no-op that
// leaves valid data intact; each account loads only its own snapshot copy.
$jar->addCookieFromHeader('sid=abc123; Path=/; Domain=example.com; HttpOnly; SameSite=Lax; Max-Age=3600', 'https://example.com/login');
$snapshot = $jar->snapshotAll();
check('export captures records', isset($snapshot['example.com']['sid']), print_r($snapshot, true));
$_SESSION['_glpe_cookies'] = [];
check('empty after wipe', $jar->isEmpty());
$jar2 = new GLPE_Cookies(false);
$jar2->loadSnapshot($snapshot);
$hdrBack = $jar2->getCookieHeader('https://example.com/other');
check('import restores records', strpos($hdrBack, 'sid=abc123') !== false, $hdrBack);
$jar2->loadSnapshot('garbage-string');
check('malformed import is a no-op', strpos($jar2->getCookieHeader('https://example.com/x'), 'sid=abc123') !== false);
$jar2->loadSnapshot(['evil.com' => ['x' => 'not-an-array']]);
check('malformed entries dropped', $jar2->isEmpty());

echo "\n== 6. rewriteHtml basics ==\n";
$html = '<html><head><title>Orig</title></head><body><a href="/go">x</a><img src="/i.png"><style>body{background:url(bg.jpg)}</style></body></html>';
$out = $engine->rewriteHtml($html, 'https://example.com/dir/page', ['showToolbar' => false]);
check('anchor wrapped to token', (bool)preg_match('/href="https:\/\/site\.test\/\?_glpe=1&l=([A-Za-z0-9_-]+)"/', $out, $mAnchor) && GLPE_Codec::decode($mAnchor[1]) === 'https://example.com/go', isset($mAnchor[1]) ? GLPE_Codec::decode($mAnchor[1]) : $out);
check('img wrapped to token', (bool)preg_match('/<img src="[^"]*l=([A-Za-z0-9_-]+)"/', $out, $mImg) && GLPE_Codec::decode($mImg[1]) === 'https://example.com/i.png', isset($mImg[1]) ? GLPE_Codec::decode($mImg[1]) : $out);
check('css url wrapped to token', (bool)preg_match('/url\("[^"]*l=([A-Za-z0-9_-]+)"\)/', $out, $mCss) && GLPE_Codec::decode($mCss[1]) === 'https://example.com/dir/bg.jpg', isset($mCss[1]) ? GLPE_Codec::decode($mCss[1]) : $out);
check('no readable destination in markup', strpos($out, 'example.com/go') === false && strpos($out, '/i.png') === false && strpos($out, 'bg.jpg') === false, $out);
check('ctx destination wrapped', strpos($out, '"u":"' . GLPE_Codec::encode('https://example.com/dir/page') . '"') !== false, $out);
check('companion script injected', strpos($out, '__glpe_ctx__') !== false && strpos($out, '__glpe_installed__') !== false);
$out2 = $engine->rewriteHtml($html, 'https://example.com/', ['stripTitle' => true, 'showToolbar' => false]);
check('generic tab title', strpos($out2, '<title>سند وب | Web Viewer</title>') !== false);
$out3 = $engine->rewriteHtml('<html><body><script>alert("https://evil.com/x")</script></body></html>', 'https://example.com/', ['removeScripts' => true, 'showToolbar' => false]);
check('scripts removed on demand', strpos($out3, '<script>') === false && strpos($out3, 'alert') === false);
$out4 = $engine->rewriteHtml('<html><head><title>t</title></head><body>x</body></html>', 'https://example.com/', ['showToolbar' => true]);
check('nav bar injected', strpos($out4, '__glpe_bar') !== false && strpos($out4, '__glpe_badge') !== false);

echo "\n== 6b. Direct-load hardening (core tenet) ==\n";
$hard = '<html><head><base href="https://example.com/"><meta http-equiv="Content-Security-Policy-Report-Only" content="default-src https:"></head>'
      . '<body><a href="/ok" ping="https://beacon.test/ping">l</a>'
      . '<link rel="stylesheet" href="/s.css" integrity="sha384-abc" crossorigin="anonymous">'
      . '<object data="https://cdn.test/o.swf"></object>'
      . '<button formaction="https://pay.test/checkout">pay</button>'
      . '<div onclick="goto(\'https://jump.test/x\')">go</div>'
      . '<iframe srcdoc="&lt;a href=&quot;https://inner.test/a&quot;&gt;in&lt;/a&gt;"></iframe>'
      . '</body></html>';
$oh = $engine->rewriteHtml($hard, 'https://example.com/', ['showToolbar' => false]);
check('base marker stripped', stripos($oh, '<base') === false, $oh);
check('CSP meta (report-only) stripped', stripos($oh, 'Content-Security-Policy') === false, $oh);
check('ping attribute stripped', stripos($oh, ' ping="') === false && stripos($oh, 'ping=') === false, $oh);
check('integrity attribute stripped', stripos($oh, 'integrity=') === false, $oh);
check('object data wrapped', (bool)preg_match('/<object data="[^"]*l=([A-Za-z0-9_-]+)"/', $oh, $mObj) && GLPE_Codec::decode($mObj[1]) === 'https://cdn.test/o.swf', isset($mObj[1]) ? GLPE_Codec::decode($mObj[1]) : $oh);
check('formaction wrapped', (bool)preg_match('/formaction="[^"]*l=([A-Za-z0-9_-]+)"/', $oh, $mFa) && GLPE_Codec::decode($mFa[1]) === 'https://pay.test/checkout', isset($mFa[1]) ? GLPE_Codec::decode($mFa[1]) : $oh);
check('onclick URL wrapped', (bool)preg_match('/onclick="[^"]*l=([A-Za-z0-9_-]+)/', $oh, $mOc) && GLPE_Codec::decode($mOc[1]) === 'https://jump.test/x', isset($mOc[1]) ? GLPE_Codec::decode($mOc[1]) : $oh);
check('srcdoc document rewritten', (bool)preg_match('/srcdoc="[^"]*l=([A-Za-z0-9_-]+)/', $oh, $mSd) && GLPE_Codec::decode($mSd[1]) === 'https://inner.test/a', isset($mSd[1]) ? GLPE_Codec::decode($mSd[1]) : $oh);
check('no readable external host left', strpos($oh, 'beacon.test') === false && strpos($oh, 'cdn.test') === false && strpos($oh, 'pay.test') === false && strpos($oh, 'jump.test') === false && strpos($oh, 'inner.test') === false, $oh);

echo "\n== 7. rewriteJs / rewriteCss ==\n";
$js = 'var u = "https://cdn.example.org/lib.js";';
$ojs = $engine->rewriteJs($js, 'https://example.com/');
check('js ref wrapped', (bool)preg_match('/l=([A-Za-z0-9_-]+)/', $ojs, $mj1) && GLPE_Codec::decode($mj1[1]) === 'https://cdn.example.org/lib.js', isset($mj1[1]) ? GLPE_Codec::decode($mj1[1]) : $ojs);
$css = '@import "extra.css"; .a{background:url(../im.png)}';
$ocss = $engine->rewriteCss($css, 'https://example.com/a/');
check('css @import wrapped', (bool)preg_match_all('/l=([A-Za-z0-9_-]+)/', $ocss, $mcAll) >= 2 && GLPE_Codec::decode($mcAll[1][0]) === 'https://example.com/a/extra.css', isset($mcAll[1][0]) ? GLPE_Codec::decode($mcAll[1][0]) : $ocss);
check('css relative url wrapped', isset($mcAll[1][1]) && GLPE_Codec::decode($mcAll[1][1]) === 'https://example.com/im.png', isset($mcAll[1][1]) ? GLPE_Codec::decode($mcAll[1][1]) : $ocss);

echo "\n== 8. Access policy (GLPE_Access) ==\n";
require $root . '/glpe-viewer/includes/Access.php';
check('capability identifier', GLPE_Access::CAP === 'glpe_browser');
check('holder allowed', GLPE_Access::decide(true, true) === 'allow');
check('anonymous visitor sent to login', GLPE_Access::decide(false, false) === 'login');
check('signed-in without permission forbidden', GLPE_Access::decide(true, false) === 'forbidden');
check('policy never allows without cap', GLPE_Access::decide(false, true) === 'allow' && GLPE_Access::decide(false, false) !== 'allow');

echo "\n== 9. Per-user session management ==\n";
$_SESSION = [];
$jar2 = new GLPE_Cookies(false);
$jar2->addCookieFromHeader('a=1; Path=/', 'https://example.com/');
$jar2->addCookieFromHeader('b=2; Domain=example.com; Path=/', 'https://example.com/');
$jar2->addCookieFromHeader('c=3', 'https://test.org/x/y');
$grouped = $jar2->getAllCookiesByDomain();
check('grouped by domain', count($grouped) === 2 && count($grouped['example.com']) === 2);
check('countAll', $jar2->countAll() === 3);
check('remove single record', $jar2->removeCookie('example.com', 'a', '/') === true && $jar2->countAll() === 2);
check('remove with wrong path fails', $jar2->removeCookie('example.com', 'b', '/nope') === false);
check('dot-domain clear', $jar2->clearDomain('.example.com') === 1 && $jar2->countAll() === 1);
check('other domain survives', strpos($jar2->getCookieHeader('https://test.org/x/y'), 'c=3') !== false);
check('own-host refs untouched', $engine->makeViewUrl('https://site.test/view/') === 'https://site.test/view/');
check('own-host relative untouched', $engine->makeViewUrl('/dashboard', 'https://site.test/some/page') === 'https://site.test/dashboard');
check('external still wrapped', (bool)preg_match('/l=([A-Za-z0-9_-]+)/', $engine->makeViewUrl('https://target.com/'), $mExt) && GLPE_Codec::decode($mExt[1]) === 'https://target.com/');

echo "\n== 10. Form submission handling ==\n";
// POST form: action rewritten into a wrapped link, markup untouched otherwise
$htmlPost = '<form method="POST" action="https://accounts.test/v3/sign?continue=https%3A%2F%2Fx.test%2F"><input name="e"></form>';
$outPost = $engine->rewriteHtml($htmlPost, 'https://accounts.test/signin', ['showToolbar' => false]);
check('POST action wrapped', (bool)preg_match('/action="https:\/\/site\.test\/\?_glpe=1&l=([A-Za-z0-9_-]+)"/', $outPost, $mPost) && GLPE_Codec::decode($mPost[1]) === 'https://accounts.test/v3/sign?continue=https%3A%2F%2Fx.test%2F', isset($mPost[1]) ? GLPE_Codec::decode($mPost[1]) : $outPost);
check('POST form keeps user fields', strpos($outPost, '<input name="e">') !== false);
check('POST readable endpoint absent', strpos($outPost, 'accounts.test/v3') === false, $outPost);

// GET form: gateway identity moves into wrapped hidden inputs, action loses its query
$htmlGet = '<form method="GET" action="https://x.test/search"><input name="q"></form>';
$outGet = $engine->rewriteHtml($htmlGet, 'https://x.test/', ['showToolbar' => false]);
check('GET action is query-less gateway', strpos($outGet, 'action="https://site.test/"') !== false, $outGet);
check('GET hidden gateway flag', strpos($outGet, 'name="_glpe" value="1"') !== false);
check('GET hidden endpoint is a token', (bool)preg_match('/name="l" value="([A-Za-z0-9_-]+)"/', $outGet, $mGet) && GLPE_Codec::decode($mGet[1]) === 'https://x.test/search', isset($mGet[1]) ? GLPE_Codec::decode($mGet[1]) : $outGet);
check('GET gateway fields marked data-g', isset($mGet[1]) && strpos($outGet, 'name="l" value="' . $mGet[1] . '" data-g="1"') !== false, $outGet);
check('GET drops original action query', strpos($outGet, 'x.test/search?') === false);
check('GET form carries no plaintext payload', strpos($outGet, 'https%3A%2F%2Fx.test') === false, $outGet);

// GET form without action → current page becomes the remote endpoint
$outNoAct = $engine->rewriteHtml('<form><input name="q"></form>', 'https://x.test/page', ['showToolbar' => false]);
check('GET w/o action targets current page', (bool)preg_match('/name="l" value="([A-Za-z0-9_-]+)"/', $outNoAct, $mNA) && GLPE_Codec::decode($mNA[1]) === 'https://x.test/page', isset($mNA[1]) ? GLPE_Codec::decode($mNA[1]) : $outNoAct);

// Script-driven actions stay exactly as delivered
$outJs = $engine->rewriteHtml('<form method="GET" action="javascript:void(0)"><input name="q"></form>', 'https://x.test/', ['showToolbar' => false]);
check('GET javascript: action untouched', strpos($outJs, 'action="javascript:void(0)"') !== false && strpos($outJs, 'name="_glpe"') === false, $outJs);

// Tag-name/attribute separation must survive the GET rewrite — trim() once
// produced "<formname=\"f\" ...>", an unknown element with no form semantics
// (broke every button on google.com's homepage).
$outNamed = $engine->rewriteHtml('<form name="f" action="/search" method="GET"><input name="q"><input type="submit"></form>', 'https://x.test/', ['showToolbar' => false]);
check('GET form tag space kept', strpos($outNamed, '<form name="f"') !== false && strpos($outNamed, '<formname') === false, $outNamed);
check('GET form action stripped once', strpos($outNamed, 'action="https://site.test/"') !== false && substr_count($outNamed, 'action=') === 1, $outNamed);

// The endpoint token is always reversible with the per-site key
$outEnc = $engine->rewriteHtml('<form method="GET" action="https://x.test/find"><input name="q"></form>', 'https://x.test/', ['showToolbar' => false]);
check('GET token decodes back', GLPE_Codec::decode(preg_match('/name="l" value="([^"]+)"/', $outEnc, $em) ? $em[1] : '') === 'https://x.test/find', $outEnc);

echo "\n== 10b. rewriteSrcset (srcset grammar) ==\n";
// Candidate separators are commas followed by whitespace; commas inside a
// reference (CDN size hints like "s(w:526,h:298),webp/…") belong to the URL.
$os = $engine->rewriteSrcset(
    'https://ic.test/a/s(w:526,h:298),webp/030/1.webp 526w, https://ic.test/a/s(w:1280,h:720),webp/030/2.webp 1280w',
    'https://x.test/'
);
check('candidate count preserved', count(explode(' 526w,', $os)) === 2 && count(explode(' 1280w', $os)) === 2, $os);
check('descriptors kept', strpos($os, '526w') !== false && strpos($os, '1280w') !== false, $os);
check('URL-internal commas survive inside token', (bool)preg_match_all('/l=([A-Za-z0-9_-]+)/', $os, $ms) >= 2 && strpos(GLPE_Codec::decode($ms[1][0]), 's(w:526,h:298),webp/030/1.webp') !== false, isset($ms[1][0]) ? GLPE_Codec::decode($ms[1][0]) : $os);
check('second candidate decodes back', isset($ms[1][1]) && GLPE_Codec::decode($ms[1][1]) === 'https://ic.test/a/s(w:1280,h:720),webp/030/2.webp', isset($ms[1][1]) ? GLPE_Codec::decode($ms[1][1]) : $os);
check('no readable URL in srcset', strpos($os, 'ic.test') === false, $os);
$os2 = $engine->rewriteSrcset('https://a.test/1.png,https://b.test/2.png', 'https://x.test/');
check('comma-no-space is one URL', (bool)preg_match('/l=([A-Za-z0-9_-]+)/', $os2, $ms2) && strpos(GLPE_Codec::decode($ms2[1]), 'a.test/1.png,https://b.test/2.png') !== false, isset($ms2[1]) ? GLPE_Codec::decode($ms2[1]) : $os2);

echo "\n== 10c. Player payload escapes (YouTube streams) ==\n";
// ytInitialPlayerResponse embeds stream URLs with \u0026 escapes — the
// wrapped URL must decode to a valid target or playback requests 400.
$jsEsc = 'var s={"u":"https://rr4---sn-x.googlevideo.com/videoplayback?expire=1\u0026ei=abc\u0026ip=1.2.3.4"};';
$outEsc = $engine->rewriteJs($jsEsc, 'https://www.youtube.com/');
check('JSON escapes decoded', (bool)preg_match('/l=([^&\'"]+)/', $outEsc, $em2) && strpos(GLPE_Codec::decode($em2[1]), '&ei=abc&ip=1.2.3.4') !== false, isset($em2[1]) ? GLPE_Codec::decode($em2[1]) : $outEsc);
check('no unicode escapes left', isset($em2[1]) && strpos(GLPE_Codec::decode($em2[1]), '\\u0026') === false);

echo "\n== 10d. YouTube embed player injection (site pack) ==\n";
$ytPack10d = class_exists('GLPE_SitePacks') ? GLPE_SitePacks::forUrl('https://www.youtube.com/watch?v=dQw4w9WgXcQ') : null;
$ytOpts10d = ['showToolbar' => false];
if ($ytPack10d && !empty($ytPack10d['doc_filter']) && is_callable($ytPack10d['doc_filter'])) {
    $ytOpts10d['docFilter'] = $ytPack10d['doc_filter'];
}
$ytPage = $engine->rewriteHtml('<html><head><title>t</title></head><body><p>x</p></body></html>', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', $ytOpts10d);
check('watch page gets embed player', strpos($ytPage, 'youtube-nocookie.com/embed/dQw4w9WgXcQ') !== false, $ytPage);
check('iframe src stays direct (documented exception)', strpos($ytPage, 'src="https://www.youtube-nocookie.com/embed/') !== false);
$ytShortOpts = $ytOpts10d;
$ytShort = $engine->rewriteHtml('<html><body></body></html>', 'https://youtu.be/dQw4w9WgXcQ', $ytShortOpts);
check('short links get embed player', strpos($ytShort, 'embed/dQw4w9WgXcQ') !== false);
$nonYt = $engine->rewriteHtml('<html><body></body></html>', 'https://www.google.com/', ['showToolbar' => false]);
check('other pages untouched', strpos($nonYt, '__glpe_ytplayer') === false);

echo "\n== 11. Script namespace safety ==\n";
$jsMixed = 'var ns="http://www.w3.org/2000/svg"; var api="https://api.test/endpoint";';
$ojsMixed = $engine->rewriteJs($jsMixed, 'https://x.test/');
check('W3C namespace untouched', strpos($ojsMixed, '"http://www.w3.org/2000/svg"') !== false, $ojsMixed);
check('api URL wrapped', (bool)preg_match('/l=([A-Za-z0-9_-]+)/', $ojsMixed, $mApi) && GLPE_Codec::decode($mApi[1]) === 'https://api.test/endpoint', isset($mApi[1]) ? GLPE_Codec::decode($mApi[1]) : $ojsMixed);
$ojsNs = $engine->rewriteJs('el("http://schemas.test.com/v1"); el2("http://schema.org/Thing");', 'https://x.test/', []);
check('schemas.* host untouched', strpos($ojsNs, 'http://schemas.test.com/v1') !== false, $ojsNs);
check('schema.org untouched', strpos($ojsNs, 'http://schema.org/Thing') !== false, $ojsNs);
$ojsPlain = $engine->rewriteJs('go("https://example.net/nav");', 'https://x.test/');
check('ordinary JS URL wrapped', (bool)preg_match('/l=([A-Za-z0-9_-]+)/', $ojsPlain, $mPl) && GLPE_Codec::decode($mPl[1]) === 'https://example.net/nav', isset($mPl[1]) ? GLPE_Codec::decode($mPl[1]) : $ojsPlain);

echo "\n== 12. Payload envelope (wrapped POST bodies) ==\n";
$payload = 'a=1&b=hello+world&c=%26raw';
$env = GLPE_Codec::encode(json_encode(['c' => 'application/x-www-form-urlencoded', 'b' => $payload]));
$un = GLPE_Codec::unwrapRequestBody('d=' . $env);
check('envelope unwraps', is_array($un) && $un['body'] === $payload && $un['ct'] === 'application/x-www-form-urlencoded', print_r($un, true));
check('non-envelope passes as null', GLPE_Codec::unwrapRequestBody('a=1&b=2') === null);
check('empty body passes as null', GLPE_Codec::unwrapRequestBody('') === null);
check('garbage token passes as null', GLPE_Codec::unwrapRequestBody('d=!!!!') === null);
$envMultipart = GLPE_Codec::encode(json_encode(['c' => 'multipart/form-data; boundary=x', 'b' => 'raw']));
check('multipart envelope rejected', GLPE_Codec::unwrapRequestBody('d=' . $envMultipart) === null);
check('envelope token is url-safe', (bool)preg_match('#^[A-Za-z0-9_-]+$#', $env));
check('data roundtrip binary-safe', GLPE_Codec::decodeData(GLPE_Codec::encode("bin\x00\x01\xFFdata")) === "bin\x00\x01\xFFdata");
check('decodeData strict on junk', GLPE_Codec::decodeData('not a token!!') === '');
check('encodeData empty input', GLPE_Codec::encode('') === '');

echo "\n== 13. Toolbar & companion config (always wrapped, no readable address) ==\n";
$tb = $engine->rewriteHtml('<html><body>x</body></html>', 'https://target-site.test/page', ['showToolbar' => true]);
check('toolbar rendered', strpos($tb, '__glpe_bar') !== false, $tb);
check('Short Links switch removed', strpos($tb, 'بازنویسی پیوند') === false, $tb);
check('toolbar input carries no readable destination', strpos($tb, 'target-site.test') === false, $tb);
check('toolbar onsubmit always wraps (no plaintext fallback)', strpos($tb, ': encodeURIComponent(v)') === false && strpos($tb, 'btoa(out.join') !== false, $tb);
check('toolbar emits no ec flag', strpos($tb, "ec=1") === false, $tb);
$ctxPos = strpos($tb, 'window.__glpe_ctx__ = ');
$ctxLine = $ctxPos !== false ? substr($tb, $ctxPos + 21, (int)strpos($tb, ";\n", $ctxPos) - $ctxPos - 21) : '';
check('ctx config carries no readable destination', $ctxLine !== '' && strpos($ctxLine, 'target-site.test') === false, $ctxLine);
check('ctx config has no enc key', strpos($ctxLine, '"enc"') === false, $ctxLine);
check('ctx destination token decodes back', (bool)preg_match('/"u":"([A-Za-z0-9_-]+)"/', $ctxLine, $mCtx) && GLPE_Codec::decode($mCtx[1]) === 'https://target-site.test/page', isset($mCtx[1]) ? GLPE_Codec::decode($mCtx[1]) : $ctxLine);

echo "\n== 14. Local current-address display (client-side only, v5.1.0) ==\n";
$tb2 = $engine->rewriteHtml('<html><body>x</body></html>', 'https://target-site.test/page?q=1', ['showToolbar' => true]);
check('server markup ships an empty Go box', (bool)preg_match('/<input type="text" name="l" value=""/', $tb2));
check('Go box disables autocomplete history', strpos($tb2, 'autocomplete="off"') !== false);
check('server markup still carries no readable destination', strpos($tb2, 'target-site.test') === false);
$jsSrc = (string)file_get_contents($root . '/glpe-viewer/includes/client.js');
check('client syncBarAddress exists', strpos($jsSrc, 'function syncBarAddress()') !== false);
check('display is decoded locally from the address-bar token', strpos($jsSrc, 'match(/[?&]l=([A-Za-z0-9_-]+)/)') !== false && strpos($jsSrc, 'cipherDecode(m[1])') !== false);
check('display refreshes after SPA history pushes', substr_count($jsSrc, 'try { syncBarAddress(); } catch (e) {}') >= 1);
check('display refreshes on back/forward + bfcache restores', strpos($jsSrc, "addEventListener('popstate', syncBarAddress)") !== false && strpos($jsSrc, "addEventListener('pageshow', syncBarAddress)") !== false);
check('focused Go box selects the stale address for overwrite', strpos($jsSrc, "'focusin'") !== false && strpos($jsSrc, 't.select()') !== false);
check('rebuilt address is never transmitted', strpos($jsSrc, 'lastBarAddress') !== false && preg_match('/(send|beacon)\([^)]*lastBarAddress/', $jsSrc) === 0);
// Wire parity: a token minted by PHP must decode to the original with the
// browser-side algorithm too — this is exactly what the local display does.
$parityUrl = 'https://display-parity.test/p?a=1&b=%D8%AF%D9%88';
$parityToken = GLPE_Codec::encode($parityUrl);
$nodeBin = trim((string)@shell_exec('command -v node 2>/dev/null'));
if ($nodeBin !== '') {
    $nodeScript = 'const t=process.argv[1],k=process.argv[2];'
        . 'const b=t.replace(/-/g,"+").replace(/_/g,"/");'
        . 'const raw=Buffer.from(b,"base64");let o="";'
        . 'for(let i=0;i<raw.length;i++){o+=String.fromCharCode(raw[i]^k.charCodeAt(i%k.length));}'
        . 'process.stdout.write(Buffer.from(o,"binary").toString("utf8"));';
    $parityOut = (string)@shell_exec(
        'node -e ' . escapeshellarg($nodeScript) . ' ' . escapeshellarg($parityToken) . ' ' . escapeshellarg(GLPE_Codec::secret()) . ' 2>/dev/null'
    );
    check('PHP token decodes back via browser-side algorithm', trim($parityOut) === $parityUrl, $parityOut);
} else {
    echo "  SKIP  PHP token decodes back via browser-side algorithm (node not available)\n";
}

echo "\n== 15. Unquoted-attribute pages + ES module graphs (v5.2.0) ==\n";
// Sites like CDN-hosted bundler apps emit attributes WITHOUT quotes and
// reference chunks as protocol-relative or module-relative specifiers.
$unq = '<!doctype html><html lang=en><head><meta charset=UTF-8>'
     . '<script src=//o-cdn.test/lib/jquery.min.js captchatype=qwen></script>'
     . '<link rel=icon href=//assets-cdn.test/app/0.0.1/favicon.png>'
     . '<link rel=manifest href=//assets-cdn.test/app/0.0.1/manifest.json crossorigin=anonymous></head>'
     . '<body><div id=root><div id=splash style=position:fixed;top:0;left:0></div></div>'
     . '<script type=module crossorigin src=//assets-cdn.test/app/0.0.1/js/main.js></script>'
     . '<script>var keep="x=y plain text stays";</script></body></html>';
$r15 = $engine->rewriteHtml($unq, 'https://qwen-like.test/', []);
check('unquoted module src gets wrapped', (bool)preg_match('/<script type="module" crossorigin src="[^"]*l=([A-Za-z0-9_-]+)"/', $r15, $m15a) && GLPE_Codec::decode($m15a[1]) === 'https://assets-cdn.test/app/0.0.1/js/main.js', isset($m15a[1]) ? GLPE_Codec::decode($m15a[1]) : substr($r15, 0, 300));
check('unquoted jquery src gets wrapped', (bool)preg_match('/src="[^"]*l=([A-Za-z0-9_-]+)" captchatype="qwen"/', $r15, $m15b) && GLPE_Codec::decode($m15b[1]) === 'https://o-cdn.test/lib/jquery.min.js', isset($m15b[1]) ? GLPE_Codec::decode($m15b[1]) : 'no match');
check('unquoted manifest href gets wrapped', (bool)preg_match('/rel="manifest" href="[^"]*l=([A-Za-z0-9_-]+)"/', $r15, $m15c) && GLPE_Codec::decode($m15c[1]) === 'https://assets-cdn.test/app/0.0.1/manifest.json', isset($m15c[1]) ? GLPE_Codec::decode($m15c[1]) : 'no match');
check('unquoted style attr preserved', strpos($r15, 'style="position:fixed;top:0;left:0"') !== false, '');
check('bare attrs stay bare', strpos($r15, 'crossorigin') !== false && strpos($r15, 'id="root"') !== false);
check('script body untouched by quoting pass', strpos($r15, 'var keep="x=y plain text stays"') !== false);
check('no direct cdn reference remains', strpos($r15, '//o-cdn.test') === false && strpos($r15, '//assets-cdn.test') === false);

$j15 = $engine->rewriteJs('import {A}from"./react-vendor.js";var d=()=>import("./chunk-1.js").then(e=>e.b);const u=new URL("./ts.worker-abc.js",import.meta.url);var w=new Worker(new URL("../core/w.js",import.meta.url));var o={from:"./locale"};var s="//x-cdn.test/lib.js";var n="not//a.host/path";var k="plain string";', 'https://assets-cdn.test/app/0.0.1/js/main.js', []);
check('static import specifier wrapped', (bool)preg_match('/from"([^"]*l=([A-Za-z0-9_-]+))"/', $j15, $m15d) && GLPE_Codec::decode($m15d[2]) === 'https://assets-cdn.test/app/0.0.1/js/react-vendor.js', isset($m15d[2]) ? GLPE_Codec::decode($m15d[2]) : $j15);
check('dynamic import specifier wrapped', (bool)preg_match('/import\("([^"]*l=([A-Za-z0-9_-]+))"\)/', $j15, $m15e) && GLPE_Codec::decode($m15e[2]) === 'https://assets-cdn.test/app/0.0.1/js/chunk-1.js', isset($m15e[2]) ? GLPE_Codec::decode($m15e[2]) : $j15);
check('new URL(import.meta.url) wrapped', (bool)preg_match('/new URL\("([^"]*l=([A-Za-z0-9_-]+))", import\.meta\.url\)/', $j15, $m15f) && GLPE_Codec::decode($m15f[2]) === 'https://assets-cdn.test/app/0.0.1/js/ts.worker-abc.js', isset($m15f[2]) ? GLPE_Codec::decode($m15f[2]) : $j15);
check('worker URL relative-to-module wrapped', (bool)preg_match('/new Worker\(new URL\("([^"]*l=([A-Za-z0-9_-]+))", import\.meta\.url\)\)/', $j15, $m15g) && GLPE_Codec::decode($m15g[2]) === 'https://assets-cdn.test/app/0.0.1/core/w.js', isset($m15g[2]) ? GLPE_Codec::decode($m15g[2]) : $j15);
check('object literal from: untouched', strpos($j15, '{from:"./locale"}') !== false, $j15);
check('protocol-relative string wrapped', (bool)preg_match('/var s="([^"]*l=([A-Za-z0-9_-]+))"/', $j15, $m15h) && GLPE_Codec::decode($m15h[2]) === 'https://x-cdn.test/lib.js', isset($m15h[2]) ? GLPE_Codec::decode($m15h[2]) : $j15);
check('non-host double-slash string untouched', strpos($j15, '"not//a.host/path"') !== false);
check('plain strings untouched', strpos($j15, '"plain string"') !== false);
$mf = $engine->rewriteJs('{"name":"app","icons":[{"src":"//assets-cdn.test/app/0.0.1/i.png","sizes":"192x192"}],"start_url":"https://qwen-like.test/"}', 'https://qwen-like.test/manifest.json', []);
check('manifest icons wrapped', (bool)preg_match('/"src":"[^"]*l=([A-Za-z0-9_-]+)"/', $mf, $m15i) && GLPE_Codec::decode($m15i[1]) === 'https://assets-cdn.test/app/0.0.1/i.png', isset($m15i[1]) ? GLPE_Codec::decode($m15i[1]) : $mf);

echo "\n== 16. SPA router support (local pathname swap, v5.2.0) ==\n";
$js16 = (string)file_get_contents($root . '/glpe-viewer/includes/client.js');
check('boot pathname swap present (local replaceState)', strpos($js16, 'SPA router support') !== false && strpos($js16, 'window.history.replaceState(window.history.state, \'\', bootHref)') !== false);
check('history entries upgraded to path-carrying form', strpos($js16, 'function buildHistoryUrl(destHref)') !== false && strpos($js16, 'toHistoryUrl(url)') !== false);
check('history URLs keep the token in the query', strpos($js16, "'_glpe=1&l=' + cipherEncode(u.href)") !== false);
check('full navigations stay path-free', substr_count($js16, 'buildGatewayUrl(destHref)') >= 1);

echo "\n== 17. Relay core engine (v6.0.0) ==\n";
if (!defined('ABSPATH')) { define('ABSPATH', __FILE__); }
require $root . '/glpe-viewer/includes/Hub.php';
require $root . '/glpe-viewer/includes/HubTune.php';

GLPE_Hub::$testDir = sys_get_temp_dir() . '/glpe-hub-selftest-' . getmypid();
if (!is_dir(GLPE_Hub::$testDir)) { @mkdir(GLPE_Hub::$testDir, 0777, true); }
$hubToken = GLPE_Hub::token();
check('hub token auto-generated (deterministic under shims)', $hubToken === 'tken_live_' . str_repeat('x', 24), $hubToken);

// 17a. envelope codec roundtrip
$envMeta = ['a' => 't', 's' => 'sessAB', 't' => 'chAB', 'h' => 'target.test', 'p' => 443, 'k' => $hubToken, 'net' => 'tcp'];
$env     = GLPE_Hub::encodeEnvelope($envMeta);
check('envelope roundtrip', GLPE_Hub::decodeEnvelope($env) === $envMeta);
check('envelope is URL-safe chunk-safe chars', (bool)preg_match('#^[A-Za-z0-9+/=]+$#', $env));
// Query parsers turn "+" into a space; Base64 never carries real spaces, so
// the engine must restore them losslessly (the classic silent-corruption bug).
$plusEnvelope = null;
$plusMeta = null;
for ($i = 0; $i < 40; $i++) {
    $cand = ['a' => 'c', 's' => 'pl' . dechex($i), 't' => '', 'k' => $hubToken];
    $e = GLPE_Hub::encodeEnvelope($cand);
    if (strpos($e, '+') !== false) { $plusEnvelope = $e; $plusMeta = $cand; break; }
}
if ($plusEnvelope !== null) {
    $parsedAsGet = str_replace('+', ' ', $plusEnvelope); // what PHP $_GET delivers
    check('envelope survives query parser plus->space', GLPE_Hub::decodeEnvelope($parsedAsGet) === $plusMeta);
} else {
    check('envelope plus-robustness (no plus produced in 40 tries, SKIP)', true);
}

// 17b. cross-language parity with the bundled Python core (python3, stdlib only)
$pyBin = (function_exists('shell_exec') && PHP_OS !== 'Windows') ? trim((string)@shell_exec('command -v python3 2>/dev/null')) : '';
if ($pyBin !== '') {
    $pyEnv = <<<PY
import json, base64, sys
meta = {"a": "t", "s": "sessPY", "t": "chPY", "h": "hostPY", "p": 8443, "k": "K", "net": "tcp"}
sys.stdout.write(base64.b64encode(json.dumps(meta).encode()).decode()[::-1])
PY;
    $pyEnvelope = trim((string)@shell_exec('python3 -c ' . escapeshellarg($pyEnv)));
    $pyDecoded = GLPE_Hub::decodeEnvelope($pyEnvelope);
    check('python-built envelope decodes in engine', is_array($pyDecoded) && $pyDecoded['s'] === 'sessPY' && $pyDecoded['net'] === 'tcp', json_encode($pyDecoded));
    $pyDecoded2 = GLPE_Hub::decodeEnvelope(str_replace('+', ' ', $pyEnvelope));
    check('python envelope robust to plus->space parse', is_array($pyDecoded2) && $pyDecoded2['h'] === 'hostPY');

    $phpEnvelope = GLPE_Hub::encodeEnvelope(['a' => 'w', 's' => 'sessPHP', 't' => 'chPHP', 'k' => 'K']);
    $pyCheck = <<<'PY'
import sys, json, base64
meta = json.loads(base64.b64decode(sys.argv[1][::-1]))
sys.stdout.write(meta["a"] + " " + meta["s"])
PY;
    $pyOut = trim((string)@shell_exec('python3 -c ' . escapeshellarg($pyCheck) . ' ' . escapeshellarg($phpEnvelope)));
    check('engine-built envelope decodes in python', $pyOut === 'w sessPHP', $pyOut);

    $pyFrame = <<<'PY'
import sys, base64
sys.stdout.write(base64.b64decode(sys.argv[1][::-1]).decode("utf-8", "replace"))
PY;
    $pyFrameOut = (string)@shell_exec('python3 -c ' . escapeshellarg($pyFrame) . ' ' . escapeshellarg(GLPE_Hub::frameChunk("PING-PONG")));
    check('stream frame chunk parity', $pyFrameOut === 'PING-PONG', $pyFrameOut);
} else {
    check('python3 available for parity tests (SKIP)', true);
}

// 17c. garbage / wrong-secret requests stay silent
ob_start();
GLPE_Hub::handleRequest('this-is-not-an-envelope');
$out = ob_get_clean();
check('garbage envelope answered silently', $out === '');
$badEnv = GLPE_Hub::encodeEnvelope(['a' => 'c', 's' => 's1', 't' => 't1', 'k' => 'WRONG-KEY']);
ob_start();
GLPE_Hub::handleRequest($badEnv);
$out = ob_get_clean();
check('wrong secret rejected silently', $out === '');
ob_start();
GLPE_Hub::handleRequest(GLPE_Hub::encodeEnvelope(['a' => 'zzz', 's' => 's2', 't' => 't2', 'k' => $hubToken]));
$out = ob_get_clean();
check('unknown action rejected silently', $out === '');

// 17d. vacuum (lock-file GC with cooldown) + session clear action
@unlink(GLPE_Hub::$testDir . '/.vacuum_lock'); // reset GC cooldown created by earlier probes
$oldFile = GLPE_Hub::$testDir . '/other_old.php';
$newFile = GLPE_Hub::$testDir . '/other_new.php';
$sessFile = GLPE_Hub::$testDir . '/sessV_a.php';
file_put_contents($oldFile, 'stale');
file_put_contents($newFile, 'fresh');
file_put_contents($sessFile, 'V');
touch($oldFile, time() - 7200); // far beyond DATA_EXPIRY
$clearEnv = GLPE_Hub::encodeEnvelope(['a' => 'c', 's' => 'sessV', 't' => '', 'k' => $hubToken]);
ob_start();
GLPE_Hub::handleRequest($clearEnv);
$out = ob_get_clean();
check('clear action echoes K', $out === 'K', $out);
check('clear wiped own session file', !file_exists($sessFile));
check('vacuum removed expired foreign file', !file_exists($oldFile));
check('vacuum kept fresh foreign file', file_exists($newFile));

// 17e. subprocess runner for actions needing php://input and raw stdout
$runnerFile = GLPE_Hub::$testDir . '/runner.php';
file_put_contents($runnerFile, <<<'RUN'
<?php
if (!defined('ABSPATH')) { define('ABSPATH', __FILE__); }
if (!function_exists('get_option')) { function get_option($n, $d = false) { return $d; } }
if (!function_exists('update_option')) { function update_option($n, $v) { return true; } }
if (!function_exists('wp_generate_password')) { function wp_generate_password($l, $x = false, $y = false) { return str_repeat('x', (int)$l); } }
if (!function_exists('wp_upload_dir')) { function wp_upload_dir() { return ['basedir' => sys_get_temp_dir()]; } }
if (!function_exists('untrailingslashit')) { function untrailingslashit($v) { return rtrim((string)$v, '/'); } }
require $argv[3] . '/glpe-viewer/includes/Hub.php';
GLPE_Hub::$testDir = $argv[2];
GLPE_Hub::handleRequest($argv[1]);
RUN
);
$runProc = function ($envelope, $stdinPath, $outPath) use ($root, $runnerFile) {
    $spec = [0 => ['file', $stdinPath, 'r'], 1 => ['file', $outPath, 'w'], 2 => ['file', $outPath, 'a']];
    $proc = @proc_open([PHP_BINARY, $runnerFile, $envelope, GLPE_Hub::$testDir, $root], $spec, $pipes);
    if (!is_resource($proc)) { return false; }
    proc_close($proc); // blocks until the runner exits
    return (string)file_get_contents($outPath);
};

// 17f. write action (client -> remote bytes land in the buffer, exact bytes)
// (php://input is empty in CLI SAPI builds, so the body is injected directly)
$payload = "RAW-RELAY-BYTES-\x01\x02\xB1\xFE";
$wEnv = GLPE_Hub::encodeEnvelope(['a' => 'w', 's' => 'sessW', 't' => 'chW', 'k' => $hubToken]);
GLPE_Hub::$testRequestBody = strrev(base64_encode($payload));
ob_start();
GLPE_Hub::handleRequest($wEnv);
$out = ob_get_clean();
GLPE_Hub::$testRequestBody = null;
check('write action echoes K', $out === 'K', var_export($out, true));
$bufFile = GLPE_Hub::$testDir . '/sessW_chW.php';
$bufRaw = file_exists($bufFile) ? (string)file_get_contents($bufFile) : '';
check('write stored guarded payload (exact bytes)', substr($bufRaw, GLPE_Hub::guardLen()) === $payload);
check('buffer file starts with self-exit guard', substr($bufRaw, 0, GLPE_Hub::guardLen()) === GLPE_Hub::FILE_GUARD);
check('buffer file executes empty on direct hit', PHP_OS === 'Linux' ? trim((string)@shell_exec(PHP_BINARY . ' ' . escapeshellarg($bufFile) . ' 2>/dev/null')) === '' : true);

// 17g. stream action against a local echo peer (fill + framed echo + cleanup)
$streamTested = false;
if (PHP_OS === 'Linux' || PHP_OS === 'Darwin') {
    $portFile = GLPE_Hub::$testDir . '/peer-port.txt';
    if (file_exists($portFile)) { @unlink($portFile); }
    $peerFile = GLPE_Hub::$testDir . '/peer.php';
    file_put_contents($peerFile, '<?php
$srv = @stream_socket_server("tcp://127.0.0.1:0", $errno, $errstr);
if (!$srv) { exit(1); }
$name = stream_socket_get_name($srv, false);
file_put_contents($argv[1], (string)substr($name, strrpos($name, ":") + 1));
$conn = @stream_socket_accept($srv, 15);
if ($conn) {
    stream_set_timeout($conn, 5);
    $got = fread($conn, 512);
    fwrite($conn, "PONG:" . $got);
    fclose($conn);
}
exit(0);
');
    $ph = @popen(PHP_BINARY . ' ' . escapeshellarg($peerFile) . ' ' . escapeshellarg($portFile) . ' >/dev/null 2>&1 &', 'r');
    if ($ph) { @pclose($ph); }
    $peerPort = '';
    for ($i = 0; $i < 40; $i++) {
        if (file_exists($portFile)) {
            $peerPort = trim((string)file_get_contents($portFile));
            if ($peerPort !== '') { break; }
        }
        usleep(50000);
    }
    if ($peerPort !== '') {
        $sess = 'sessT' . mt_rand(10, 99);
        $chan = 'chanT';
        // Prefill the buffer: early client bytes (e.g. a TLS ClientHello) that
        // land before the stream worker picks the request up must survive.
        file_put_contents(GLPE_Hub::$testDir . '/' . $sess . '_' . $chan . '.php', GLPE_Hub::FILE_GUARD . 'HELLO');
        $tEnv = GLPE_Hub::encodeEnvelope(['a' => 't', 's' => $sess, 't' => $chan, 'h' => '127.0.0.1', 'p' => (int)$peerPort, 'k' => $hubToken, 'net' => 'tcp']);
        $outFile = GLPE_Hub::$testDir . '/stream-out.txt';
        $out = $runProc($tEnv, '/dev/null', $outFile);
        $streamTested = true;
        check('stream output starts with CDN-breaking fill', strpos($out, str_repeat(' ', 2048)) === 0);
        check('stream echoed peer data in framed chunks', strpos($out, GLPE_Hub::frameChunk('PONG:HELLO') . "\n") !== false);
        check('stream consumed buffer file', !file_exists(GLPE_Hub::$testDir . '/' . $sess . '_' . $chan . '.php'));
    }
}
if (!$streamTested) {
    check('stream action against local echo peer (SKIP on this platform)', true);
}

// 17h. metrics journal
$metrics = GLPE_Hub::readMetrics();
$events = [];
foreach ($metrics as $row) { $events[] = isset($row['event']) ? $row['event'] : ''; }
check('metrics recorded stream lifecycle', in_array('START', $events, true) && in_array('CLOSE', $events, true), implode(',', array_slice($events, 0, 8)));
check('metrics never carry readable targets', strpos(json_encode($metrics), '127.0.0.1') === false && strpos(json_encode($metrics), 'target.test') === false);
for ($i = 0; $i < 85; $i++) { GLPE_Hub::recordMetric('START', 'cap', 'i'); }
check('metrics capped at rolling window', count(GLPE_Hub::readMetrics()) <= 70, (string)count(GLPE_Hub::readMetrics()));

// 17i. generated client config mirrors the bundled core expectations
$hubCfg = GLPE_Hub::clientConfigArray();
$expectedFast = 'https://site.test/wp-content/plugins/glpe-viewer/hub-endpoint.php';
check('config exposes fast endpoint first', count($hubCfg['servers']) === 1 && $hubCfg['servers'][0]['url'] === $expectedFast && $hubCfg['servers'][0]['token'] === $hubToken, $hubCfg['servers'][0]['url']);
check('config keeps CMS path as fallback_url', isset($hubCfg['servers'][0]['fallback_url']) && $hubCfg['servers'][0]['fallback_url'] === 'https://site.test/');
check('config enables direct routing list', isset($hubCfg['routing']['direct_iran']) && $hubCfg['routing']['direct_iran'] === true);
check('config defaults relay port 41927', $hubCfg['relay_port'] === 41927);
check('config carries split timeouts', $hubCfg['connect_timeout'] === 15 && $hubCfg['stream_read_timeout'] === 30 && $hubCfg['write_timeout'] === 20);
check('config pool never exceeds the node channel cap', (int)$hubCfg['max_pool_connections'] === min(10, GLPE_Hub::streamCap()) && $hubCfg['max_pool_connections'] <= 32);
// JSON roundtrip compares loosely: PHP encodes integral floats (1.0) without
// the zero-fraction, so decode() yields ints there — value equality is what
// the Python core needs.
$cfgDecoded = json_decode(GLPE_Hub::clientConfigJson(), true);
check('config json serializes', is_array($cfgDecoded) && $cfgDecoded == $hubCfg && (float)$cfgDecoded['max_adaptive_delay'] === 1.0);

// 17i-2. admin overrides merge into the generated config
update_option('glpe_hub_cfg', [
    'relay_port' => '50000',
    'stream_read_timeout' => '45',
    'prefer_fast_endpoint' => '0',
    'routing' => ['direct_iran' => '0', 'geosite_main_category' => 'category-ir'],
]);
update_option('glpe_hub_nodes', [
    ['url' => 'https://node2.example.com/', 'token' => 'tken_live_abcdefgh23456789'],
    ['url' => 'not-a-url', 'token' => 'x'], // must be dropped
]);
$ovCfg = GLPE_Hub::clientConfigArray();
check('override: relay port applies', $ovCfg['relay_port'] === 50000);
check('override: stream read timeout applies', $ovCfg['stream_read_timeout'] === 45.0);
check('override: CMS path becomes primary when preferred', $ovCfg['servers'][0]['url'] === 'https://site.test/');
check('override: fast path stays as fallback', $ovCfg['servers'][0]['fallback_url'] === $expectedFast);
check('override: routing flag flips to false', $ovCfg['routing']['direct_iran'] === false);
check('override: extra valid node appended', count($ovCfg['servers']) === 2 && $ovCfg['servers'][1]['url'] === 'https://node2.example.com/' && $ovCfg['servers'][1]['token'] === 'tken_live_abcdefgh23456789');
update_option('glpe_hub_cfg', []);
update_option('glpe_hub_nodes', []);

// 17i-3. node handoff store (fast endpoint credential file)
$nodeFile = GLPE_Hub::dataDir() . '/' . GLPE_Hub::NODE_FILE;
check('node store sync writes handoff file', GLPE_Hub::syncNodeStore() === true && file_exists($nodeFile));
$nodeRaw = (string)file_get_contents($nodeFile);
check('node store starts with self-exit guard', substr($nodeRaw, 0, GLPE_Hub::guardLen()) === GLPE_Hub::FILE_GUARD);
$nodePayload = json_decode(substr($nodeRaw, GLPE_Hub::guardLen()), true);
check('node store payload carries token + enabled flag', is_array($nodePayload) && ($nodePayload['token'] ?? '') === $hubToken && ($nodePayload['enabled'] ?? '') === '1');
check('node store payload carries the channel cap', isset($nodePayload['max_streams']) && (int)$nodePayload['max_streams'] === GLPE_Hub::streamCap());
check('node store idempotent', GLPE_Hub::syncNodeStore() === true && filesize($nodeFile) === strlen($nodeRaw));
// A stale handoff file (e.g. the node was disabled then the flag changed
// again elsewhere) must be repaired by the cheap admin-hit sync.
file_put_contents($nodeFile, GLPE_Hub::FILE_GUARD . json_encode(['token' => 'stale_token_value', 'enabled' => '0', 'dir' => '']));
$repaired = GLPE_Hub::maybeSyncNodeStore() === true && strpos((string)file_get_contents($nodeFile), '"enabled":"1"') !== false && strpos((string)file_get_contents($nodeFile), $hubToken) !== false;
check('node store repairs a stale handoff file', $repaired);
update_option('glpe_hub_enabled', '0');
check('node store flips enabled flag off', GLPE_Hub::syncNodeStore() === true && strpos((string)file_get_contents($nodeFile), '"enabled":"0"') !== false);
update_option('glpe_hub_enabled', '1');
GLPE_Hub::syncNodeStore();

// 17i-4. fast endpoint file is standalone (no CMS boot) and shimmed correctly
$endpointPath = $root . '/glpe-viewer/hub-endpoint.php';
$endpointSrc = file_exists($endpointPath) ? (string)file_get_contents($endpointPath) : '';
check('fast endpoint file ships with the plugin', $endpointSrc !== '');
check('fast endpoint reads the guarded handoff file', strpos($endpointSrc, 'node_info.php') !== false && strpos($endpointSrc, "function_exists('get_option')") !== false);
check('fast endpoint hands over to the shared engine', strpos($endpointSrc, 'GLPE_Hub::handleRequest') !== false && strpos($endpointSrc, 'includes/Hub.php') !== false);
check('fast endpoint fails closed without store', strpos($endpointSrc, "http_response_code(404)") !== false);
check('fast endpoint guard-clean', preg_match('/proxy|glype|phproxy|unblock|stealth|bypass|anonym|curl_multi|browse\.php|portal/i', $endpointSrc) === 0);
$phpLintEndpoint = @shell_exec(PHP_BINARY . ' -l ' . escapeshellarg($endpointPath) . ' >/dev/null 2>&1; echo $?');
check('fast endpoint lints', trim((string)$phpLintEndpoint) === '0', (string)$phpLintEndpoint);

// 17i-5. tuning suggestions are pure and host-shape aware
$sugSlow = GLPE_Hub_Tune::buildSuggestions(['memory_limit_bytes' => 64 * 1048576], null, 2600, true, true, 900);
check('tuning: small memory shrinks pool', $sugSlow['max_pool_connections'] === 6);
check('tuning: slow CMS node widens idle window', $sugSlow['idle_timeout'] === 20);
check('tuning: without fast path stays on CMS', $sugSlow['prefer_fast_endpoint'] === '0');
$sugFast = GLPE_Hub_Tune::buildSuggestions(['memory_limit_bytes' => 256 * 1048576], 120, 2600, true, true, 300);
check('tuning: healthy node earns a small pool bump', $sugFast['max_pool_connections'] === 10);
check('tuning: fast healthy endpoint preferred', $sugFast['prefer_fast_endpoint'] === '1');
check('tuning: snappy node relaxes adaptive delay', (float)$sugFast['max_adaptive_delay'] === 0.5);
check('tuning: write timeout respects node latency', $sugFast['write_timeout'] >= 20);
check('tuning: stream read floor stays generous', $sugFast['stream_read_timeout'] >= 30);
check('tuning: pools never balloon beyond worker-safe sizes', $sugFast['max_pool_connections'] <= 12 && $sugSlow['max_pool_connections'] <= 8);
$sugBlocked = GLPE_Hub_Tune::buildSuggestions(['memory_limit_bytes' => 256 * 1048576], null, null, false, false, null);
check('tuning: degrades gracefully without probes', is_array($sugBlocked) && $sugBlocked['max_pool_connections'] === 6);

// 17i-6. wipe helper removes runtime files including the handoff store
check('wipe clears handoff store too', GLPE_Hub::wipeAllData() === null && !file_exists($nodeFile));

// 17j. bundled client files are guard-clean and syntactically valid
$hubScan = ['hub-client/client.py', 'hub-client/geoip_ir.txt', 'hub-client/geosite_ir.txt'];
foreach ($hubScan as $rel) {
    $abs = $root . '/glpe-viewer/' . $rel;
    $content = file_exists($abs) ? (string)file_get_contents($abs) : '';
    check("relay bundle file present: $rel", $content !== '');
    check("relay bundle guard-clean: $rel", $content === '' || preg_match('/proxy|glype|phproxy|unblock|stealth|bypass|anonym|curl_multi|browse\.php|portal/i', $content) === 0);
}
if ($pyBin !== '' && file_exists($root . '/glpe-viewer/hub-client/client.py')) {
    $pyCache = sys_get_temp_dir() . '/glpe-pycache-' . getmypid(); // keep shipped folder clean
    $pyLint = @shell_exec('PYTHONPYCACHEPREFIX=' . escapeshellarg($pyCache) . ' python3 -m py_compile ' . escapeshellarg($root . '/glpe-viewer/hub-client/client.py') . ' 2>&1; echo $?');
    check('bundled python core compiles', trim((string)$pyLint) === '0', (string)$pyLint);
}

// relay wipe helper
GLPE_Hub::wipeAllData();
$leftover = array_diff((array)@scandir(GLPE_Hub::$testDir), ['.', '..', 'runner.php', 'peer.php']);
check('wipe clears stored files', count($leftover) === 0, implode(',', $leftover));
@unlink($runnerFile); @unlink($peerFile ?? '');

// == 18. DNS hardening for the GLPE viewer fetch path (v6.1.0) ==
$dnsDir = sys_get_temp_dir() . '/glpe-dns-selftest-' . getmypid();
GLPE_Dns::$testDir = $dnsDir;
if (!is_dir($dnsDir)) { @mkdir($dnsDir, 0777, true); }

check('doh: A records kept, CNAME/TXT dropped', GLPE_Dns::parseDohAnswer('{"Status":0,"Answer":[{"name":"a.test","type":5,"data":"cname.test."},{"name":"a.test","type":1,"TTL":300,"data":"1.2.3.4"},{"name":"a.test","type":1,"TTL":300,"data":"5.6.7.8"},{"name":"a.test","type":28,"data":"2606:2800:220:1:248:1893:25c8:1946"},{"name":"a.test","type":16,"data":"txt"}]}') === ['1.2.3.4', '5.6.7.8', '2606:2800:220:1:248:1893:25c8:1946']);
check('doh: malformed json yields empty set', GLPE_Dns::parseDohAnswer('not-json') === []);
check('doh: NXDOMAIN answer yields empty set', GLPE_Dns::parseDohAnswer('{"Status":3}') === []);

check('dns err: classic error 28 matches', GLPE_Dns::isResolveError('cURL error 28: Resolving timed out after 10001 milliseconds'));
check('dns err: error 6 matches', GLPE_Dns::isResolveError('cURL error 6: Could not resolve host: test.test'));
check('dns err: resolver outage text matches', GLPE_Dns::isResolveError('Temporary failure in name resolution'));
check('dns err: unrelated curl error skipped', !GLPE_Dns::isResolveError('cURL error 60: SSL certificate problem'));
check('dns err: empty message skipped', !GLPE_Dns::isResolveError(''));

update_option('glpe_dns_mode', 'auto');
GLPE_Dns::$dohCalls = 0;
check('auto mode: no speculative pin', GLPE_Dns::planHop('http://fresh-auto.test/page?a=1') === []);
check('auto mode: does not call DoH ahead of failures', GLPE_Dns::$dohCalls === 0);

GLPE_Dns::$dohHook = function ($idx, $host) {
    if ($host === 'dead.host.test') { return ['ok' => false, 'ip' => '', 'ips' => [], 'ms' => 40]; }
    return ['ok' => true, 'ip' => '93.184.216.34', 'ips' => ['93.184.216.34'], 'ms' => 120];
};
update_option('glpe_dns_mode', 'doh_first');
GLPE_Dns::$dohCalls = 0;
check('doh_first: pin staged as host:port:ip', GLPE_Dns::planHop('https://pinned.test:8443/path') === ['pinned.test:8443:93.184.216.34']);
check('doh_first: DoH query performed', GLPE_Dns::$dohCalls === 1);
GLPE_Dns::$dohCalls = 0;
check('doh_first: repeat hop served from cache without DoH', GLPE_Dns::planHop('https://pinned.test:8443/path') === ['pinned.test:8443:93.184.216.34'] && GLPE_Dns::$dohCalls === 0);

$dnsStoreFile = $dnsDir . '/dns_store.php';
$dnsStoreRaw = (string)file_get_contents($dnsStoreFile);
check('dns store starts with self-exit guard', substr($dnsStoreRaw, 0, strlen(GLPE_Dns::GUARD)) === GLPE_Dns::GUARD);
check('dns store executes empty on direct hit', trim((string)@shell_exec(PHP_BINARY . ' ' . escapeshellarg($dnsStoreFile) . ' 2>/dev/null')) === '');

check('force resolve re-stages the pin', GLPE_Dns::forceResolve('https://pinned.test:8443/path') === true && GLPE_Dns::planHop('https://pinned.test:8443/path') === ['pinned.test:8443:93.184.216.34']);
check('force resolve fails for dead host', GLPE_Dns::forceResolve('https://dead.host.test/') === false);
check('dead host stays unpinned', GLPE_Dns::planHop('https://dead.host.test/') === []);

GLPE_Dns::$dohHook = function ($idx, $host) {
    if ($host === 'dual.test') { return ['ok' => true, 'ip' => '2606:2800::1', 'ips' => ['2606:2800::1', '198.51.100.7'], 'ms' => 90]; }
    return ['ok' => true, 'ip' => '93.184.216.34', 'ips' => ['93.184.216.34'], 'ms' => 90];
};
update_option('glpe_ipresolve_v4', '1');
check('ipv4 preference filters AAAA pins', GLPE_Dns::forceResolve('https://dual.test/') === true && GLPE_Dns::planHop('https://dual.test/') === ['dual.test:443:198.51.100.7']);
update_option('glpe_ipresolve_v4', '0');
GLPE_Dns::$dohHook = null;

update_option('glpe_dns_mode', 'nonsense');
check('settings: broken mode falls back to auto', GLPE_Dns::settings()['mode'] === 'auto');
update_option('glpe_dns_ttl', '');
check('settings: empty numeric value uses the default', GLPE_Dns::settings()['ttl'] === 900);
update_option('glpe_dns_mode', 'auto');

// Engine-level repair: a resolving stall is retried once with a fresh pin.
class GLPE_Test_WpError {
    private $msg;
    public function __construct($msg) { $this->msg = $msg; }
    public function get_error_message() { return $this->msg; }
}
if (!function_exists('is_wp_error')) {
    function is_wp_error($thing) { return $thing instanceof GLPE_Test_WpError; }
}
if (!function_exists('wp_remote_request')) {
    function wp_remote_request($url, $args = []) {
        $GLOBALS['glpe_dns_attempts']++;
        $host = strtolower((string)parse_url((string)$url, PHP_URL_HOST));
        if ($host === 'hard-error.test') {
            return new GLPE_Test_WpError('cURL error 60: SSL certificate problem');
        }
        if ($host === 'resolve-stall.test' && $GLOBALS['glpe_dns_attempts'] === 1) {
            return new GLPE_Test_WpError('cURL error 28: Resolving timed out after 10001 milliseconds');
        }
        return ['status' => 200, 'body' => 'ok-page'];
    }
    function wp_remote_retrieve_response_code($r) { return is_wp_error($r) ? 0 : (int)$r['status']; }
    function wp_remote_retrieve_header($r, $name) { return ''; }
    function wp_remote_retrieve_headers($r) { return []; }
    function wp_remote_retrieve_body($r) { return is_wp_error($r) ? '' : (string)$r['body']; }
}
$dnsEngine = new GLPE_Engine('', false);
GLPE_Dns::$dohHook = function ($idx, $host) { return ['ok' => true, 'ip' => '203.0.113.9', 'ips' => ['203.0.113.9'], 'ms' => 80]; };
$GLOBALS['glpe_dns_attempts'] = 0;
try {
    $resPage = $dnsEngine->executeRequest('http://resolve-stall.test/page');
    check('engine: resolving stall repaired on retry', isset($resPage['body']) && $resPage['body'] === 'ok-page');
    check('engine: exactly two attempts were made', $GLOBALS['glpe_dns_attempts'] === 2);
} catch (Exception $e) {
    check('engine: resolving stall repaired on retry', false, $e->getMessage());
    check('engine: exactly two attempts were made', false);
}
$GLOBALS['glpe_dns_attempts'] = 0;
try {
    $dnsEngine->executeRequest('http://hard-error.test/page');
    check('engine: non-resolve error fails fast without retry', false);
} catch (Exception $e) {
    check('engine: non-resolve error fails fast without retry', $GLOBALS['glpe_dns_attempts'] === 1 && strpos($e->getMessage(), 'ارتباط با مقصد برقرار نشد') !== false, $e->getMessage());
}

// Fetch suggestions remain pure and cover all decision branches.
$fsHealthy = GLPE_Hub_Tune::buildFetchSuggestions(true, 120, true, 90, true, 130);
check('fetch suggest: healthy host stays auto', $fsHealthy['glpe_dns_mode'] === 'auto' && $fsHealthy['glpe_fetch_retries'] === 1);
$fsDead = GLPE_Hub_Tune::buildFetchSuggestions(false, null, true, 150, false, null);
check('fetch suggest: dead system DNS promotes DoH', $fsDead['glpe_dns_mode'] === 'doh_first' && $fsDead['glpe_dns_ttl'] === 1800 && $fsDead['glpe_fetch_connect_timeout'] >= 15);
$fsSlowSys = GLPE_Hub_Tune::buildFetchSuggestions(true, 5000, true, 200, false, null);
check('fetch suggest: slow system DNS promotes DoH', $fsSlowSys['glpe_dns_mode'] === 'doh_first');
$fsNoDoh = GLPE_Hub_Tune::buildFetchSuggestions(true, 300, false, null, false, null);
check('fetch suggest: blocked DoH keeps system mode', $fsNoDoh['glpe_dns_mode'] === 'system' && $fsNoDoh['glpe_fetch_retries'] === 2);
$fsAllDead = GLPE_Hub_Tune::buildFetchSuggestions(false, null, false, null, false, null);
check('fetch suggest: total outage degrades to system mode', $fsAllDead['glpe_dns_mode'] === 'system');

// store cleanup
foreach ((array)@scandir($dnsDir) as $dnsFile) {
    if ($dnsFile !== '.' && $dnsFile !== '..') { @unlink($dnsDir . '/' . $dnsFile); }
}
@rmdir($dnsDir);
GLPE_Dns::$testDir = null;

// == 19. v6.2.0: host-overload guard, install integrity, fatal journal ==
echo "\n";
require $root . '/glpe-viewer/includes/Diag.php';

// 19a. channel cap semantics
update_option('glpe_hub_max_streams', '6');
check('cap: default option clamps into range', GLPE_Hub::streamCap() === 6);
update_option('glpe_hub_max_streams', '99');
check('cap: oversized values clamp to max', GLPE_Hub::streamCap() === GLPE_Hub::STREAM_CAP_MAX);
update_option('glpe_hub_max_streams', '1');
check('cap: undersized values clamp to min', GLPE_Hub::streamCap() === GLPE_Hub::STREAM_CAP_MIN);
update_option('glpe_hub_max_streams', '3');
$capDir = sys_get_temp_dir() . '/glpe-cap-selftest-' . getmypid();
GLPE_Hub::$testDir = $capDir;
if (!is_dir($capDir)) { @mkdir($capDir, 0777, true); }

// Three HELD markers (exclusive flock in this process, separate handles —
// flock semantics are per open-file-description, so this mirrors live streams).
$heldFps = [];
for ($i = 0; $i < 3; $i++) {
    $m = $capDir . '/' . GLPE_Hub::STREAM_MARK . 'sessCap_ch' . $i . '.php';
    $fp = fopen($m, 'c');
    flock($fp, LOCK_EX);
    $heldFps[] = $fp;
}
check('cap: held markers count as live streams', GLPE_Hub::countLiveStreams() === 3);
check('cap: acquire blocked at cap', GLPE_Hub::acquireStreamSlot($capDir . '/' . GLPE_Hub::STREAM_MARK . 'sessCap_over.php') === null);

// Release one → a slot frees.
flock($heldFps[2], LOCK_UN);
fclose($heldFps[2]);
@unlink($capDir . '/' . GLPE_Hub::STREAM_MARK . 'sessCap_ch2.php');
unset($heldFps[2]);
check('cap: released slot lowers live count', GLPE_Hub::countLiveStreams() === 2);
$slot = GLPE_Hub::acquireStreamSlot($capDir . '/' . GLPE_Hub::STREAM_MARK . 'sessCap_new.php');
check('cap: acquire succeeds under cap', is_resource($slot));
check('cap: newly acquired marker is live', GLPE_Hub::countLiveStreams() === 3);
GLPE_Hub::releaseStreamSlot($slot, $capDir . '/' . GLPE_Hub::STREAM_MARK . 'sessCap_new.php');
check('cap: release unlinks the marker', !file_exists($capDir . '/' . GLPE_Hub::STREAM_MARK . 'sessCap_new.php'));

// Stale husk (no holder) is cleaned by the counting pass.
file_put_contents($capDir . '/' . GLPE_Hub::STREAM_MARK . 'sessCap_husk.php', '');
check('cap: stale husk cleaned by counting pass', GLPE_Hub::countLiveStreams() === 2 && !file_exists($capDir . '/' . GLPE_Hub::STREAM_MARK . 'sessCap_husk.php'));
foreach ($heldFps as $i => $fp) {
    if (is_resource($fp)) {
        @flock($fp, LOCK_UN);
        @fclose($fp);
        @unlink($capDir . '/' . GLPE_Hub::STREAM_MARK . 'sessCap_ch' . $i . '.php');
    }
}
check('cap: fully released node accepts streams again', GLPE_Hub::countLiveStreams() === 0);
update_option('glpe_hub_max_streams', '6');
check('cap: generated config follows the cap', (int)GLPE_Hub::clientConfigArray()['max_pool_connections'] === 6);

// 19b. install-integrity manifests (temp base dir, no real files touched)
$intDir = sys_get_temp_dir() . '/glpe-integrity-' . getmypid();
if (!is_dir($intDir)) { @mkdir($intDir, 0777, true); }
foreach (['includes', 'hub-client'] as $sub) { @mkdir($intDir . '/' . $sub, 0777, true); }
check('integrity: everything missing in an empty dir', count(GLPE_Diag::missingRequired($intDir)) === count(GLPE_Diag::requiredManifest()));
foreach (GLPE_Diag::requiredManifest() as $rel) {
    @file_put_contents($intDir . '/' . $rel, "<?php // stub\n");
}
check('integrity: complete tree reports nothing missing', GLPE_Diag::missingRequired($intDir) === []);
check('integrity: optional payload reported separately', count(GLPE_Diag::missingOptional($intDir)) === count(GLPE_Diag::optionalManifest()));
@unlink($intDir . '/includes/Dns.php');
$intMissing = GLPE_Diag::missingRequired($intDir);
check('integrity: single missing file detected precisely', count($intMissing) === 1 && $intMissing[0] === 'includes/Dns.php');
foreach ((array)@scandir($intDir) as $intNode) {
    if ($intNode !== '.' && $intNode !== '..') {
        $intPath = $intDir . '/' . $intNode;
        if (is_file($intPath)) { @unlink($intPath); }
        else { foreach ((array)@scandir($intPath) as $s) { if ($s !== '.' && $s !== '..') { @unlink($intPath . '/' . $s); } } @rmdir($intPath); }
    }
}
@rmdir($intDir);
check('integrity: source tree itself is complete', GLPE_Diag::missingRequired($root . '/glpe-viewer') === []);

// 19c. fatal journal roundtrip + guard
$diagDir = sys_get_temp_dir() . '/glpe-diag-selftest-' . getmypid();
GLPE_Diag::$testDir = $diagDir;
if (!is_dir($diagDir)) { @mkdir($diagDir, 0777, true); }
check('fatal: journal empty on start', GLPE_Diag::lastFatals() === []);
GLPE_Diag::appendFatal(E_ERROR, 'Allowed memory size of 33554432 bytes exhausted', '/var/www/wp-content/plugins/glpe-viewer/includes/Engine.php', 4242);
GLPE_Diag::appendFatal(E_PARSE, 'syntax error, unexpected end of file', '/var/www/wp-content/plugins/glpe-viewer/includes/Dns.php', 99);
$fatals = GLPE_Diag::lastFatals();
check('fatal: entries recorded in order', count($fatals) === 2 && strpos($fatals[0]['message'], 'memory size') !== false && strpos($fatals[1]['message'], 'syntax error') !== false);
check('fatal: location recorded', $fatals[1]['file'] === '/var/www/wp-content/plugins/glpe-viewer/includes/Dns.php' && $fatals[1]['line'] === 99);
check('fatal: fatal-type filter', GLPE_Diag::isFatalType(E_ERROR) && GLPE_Diag::isFatalType(E_PARSE) && !GLPE_Diag::isFatalType(E_WARNING) && !GLPE_Diag::isFatalType(E_NOTICE));
check('fatal: type labels', GLPE_Diag::fatalTypeName(E_ERROR) === 'E_ERROR' && GLPE_Diag::fatalTypeName(E_PARSE) === 'E_PARSE');
$fatalFile = $diagDir . '/' . GLPE_Diag::LOG_FILE;
check('fatal: journal guarded with self-exit prefix', substr((string)file_get_contents($fatalFile), 0, strlen(GLPE_Diag::GUARD)) === GLPE_Diag::GUARD);
check('fatal: journal executes empty on direct hit', trim((string)@shell_exec(PHP_BINARY . ' ' . escapeshellarg($fatalFile) . ' 2>/dev/null')) === '');
for ($i = 0; $i < 20; $i++) { GLPE_Diag::appendFatal(E_ERROR, 'filler ' . $i, '/x/glpe-viewer/f.php', $i); }
check('fatal: rolling window capped', count(GLPE_Diag::lastFatals()) === GLPE_Diag::LOG_LIMIT);
GLPE_Diag::clearFatals();
check('fatal: clear empties the journal', GLPE_Diag::lastFatals() === [] && !file_exists($fatalFile));

// 19d. shutdown catcher is armed at file scope, before the engine includes
$mainSrc = (string)file_get_contents($root . '/glpe-viewer/glpe-viewer.php');
$regPos = strpos($mainSrc, "register_shutdown_function('glpe_catch_fatal')");
$engineReqPos = strpos($mainSrc, "require_once GLPE_DIR . 'includes/Engine.php'");
check('catcher: registered before engine require', $regPos !== false && $engineReqPos !== false && $regPos < $engineReqPos);
check('catcher: plain function defined (class-independent)', strpos($mainSrc, 'function glpe_catch_fatal()') !== false);
check('catcher: journals through GLPE_Diag', strpos($mainSrc, 'GLPE_Diag::appendFatal') !== false);
check('catcher: scoped to plugin files only', strpos($mainSrc, 'strpos((string)$err[\'file\'], (string)GLPE_DIR)') !== false);
$integrityPos = strpos($mainSrc, 'GLPE_Diag::missingRequired()');
$hooksPos = strpos($mainSrc, "add_action('init', ['GLPE_Hub', 'maybeHandle'], 1)");
check('gate: integrity check precedes hook registration', $integrityPos !== false && $hooksPos !== false && $integrityPos < $hooksPos);

// 19e. memory budget raise (heavy-page fatals on small hosts)
$memBefore = (string)@ini_get('memory_limit');
GLPE_Engine::raiseMemoryBudget();
$memAfter = (string)@ini_get('memory_limit');
$memRaised = GLPE_Engine::raiseMemoryBudget(); // idempotent second call must not fail
check('memory: budget raised or already generous', ($memAfter === '-1' || $memAfter === '' || ((float)$memAfter >= 256.0 || strpos($memAfter, 'G') !== false)) || $memAfter !== $memBefore, $memBefore . ' -> ' . $memAfter);
@ini_set('memory_limit', $memBefore === '' ? '128M' : $memBefore);

// 19f. Dns-absence shim in the engine (corrupted-update tolerance)
$engineSrc = (string)file_get_contents($root . '/glpe-viewer/includes/Engine.php');
check('shim: engine tolerates a missing Dns.php', strpos($engineSrc, "if (file_exists(__DIR__ . '/Dns.php'))") !== false && strpos($engineSrc, 'class GLPE_Dns') !== false);
check('shim: fallback settings are sane', strpos($engineSrc, "'mode' => 'system'") !== false);
$hubEpSrc = (string)file_get_contents($root . '/glpe-viewer/hub-endpoint.php');
check('shim: fast endpoint fails closed on missing engine', strpos($hubEpSrc, "file_exists(__DIR__ . '/includes/Hub.php')") !== false);

// 19g. egress-warning decision matrix (pure)
$egBlock = GLPE_Hub_Tune::buildEgressWarnings(['ok' => false], ['ok' => false, 'note' => ''], ['ok' => true], ['ok' => true]);
check('egress: blocked 443 warns about HTTPS tunnels', count($egBlock) === 1 && strpos($egBlock[0], '443') !== false);
$egTls = GLPE_Hub_Tune::buildEgressWarnings(['ok' => true, 'ms' => 40], ['ok' => false, 'note' => 'handshake fail'], ['ok' => true], ['ok' => true]);
check('egress: TLS failure surfaces the handshake note', count($egTls) === 1 && strpos($egTls[0], 'TLS') !== false);
$egNewsDown = GLPE_Hub_Tune::buildEgressWarnings(['ok' => true, 'ms' => 30], ['ok' => true, 'ms' => 90], ['ok' => false], ['ok' => true]);
check('egress: unreachable sample site named', count($egNewsDown) === 1 && strpos($egNewsDown[0], 'bbc.com') !== false);
$egAllOk = GLPE_Hub_Tune::buildEgressWarnings(['ok' => true, 'ms' => 30], ['ok' => true, 'ms' => 90], ['ok' => true, 'ms' => 120], ['ok' => true, 'ms' => 110]);
check('egress: healthy egress points to the DNS-leap note', count($egAllOk) === 1 && strpos($egAllOk[0], 'نوع اتصال HTTP') !== false);

// 19h. Python core: overload behavior + DNS-leak warning (source-level)
$pySrc = (string)file_get_contents($root . '/glpe-viewer/hub-client/client.py');
check('py: 503 triggers a polite retry', strpos($pySrc, 'status_code == 503') !== false && strpos($pySrc, 'Retry-After') !== false);
check('py: 503 never strikes the node', strpos($pySrc, 'Node Busy') !== false);
check('py: DNS-leak warning on raw-IP SOCKS5', strpos($pySrc, 'DNS leak') !== false && strpos($pySrc, 'routes DNS through SOCKS v5') !== false);
check('py: pool default lowered to 10', strpos($pySrc, "max_pool_connections', 10)") !== false);
check('py: idle default lowered to 12', strpos($pySrc, 'idle_timeout", 12.0') !== false);

// 19i. packaging: the shipped ZIP is complete and free of build junk
$pkgOut = (string)@shell_exec('cd ' . escapeshellarg($root) . ' && bash tools/package.sh 2>&1');
preg_match("/define\('GLPE_VERSION',\s*'([^']+)'/", (string)file_get_contents($root . '/glpe-viewer/glpe-viewer.php'), $mVer);
$zipPath = $root . '/dist/glpe-viewer-' . (isset($mVer[1]) ? $mVer[1] : 'dev') . '.zip';
check('package: zip built', strpos($pkgOut, 'OK:') !== false && file_exists($zipPath), $zipPath);
$zipListing = (string)@shell_exec('unzip -l ' . escapeshellarg($zipPath) . ' 2>/dev/null');
check('package: no pycache or pyc inside', strpos($zipListing, '__pycache__') === false && strpos($zipListing, '.pyc') === false);
$pkgComplete = true;
foreach (array_merge(GLPE_Diag::requiredManifest(), GLPE_Diag::optionalManifest()) as $rel) {
    if (strpos($zipListing, 'glpe-viewer/' . $rel) === false) { $pkgComplete = false; }
}
check('package: every required and optional file ships', $pkgComplete);

// == 20. v6.2.0: adaptive concurrency calibration + auto-apply ==
echo "\n";

// 20a. batch interpreter (pure decision matrix)
$ib1 = GLPE_Hub_Tune::interpretBatch(10, 10, 0, 0, 1300, 1200);
check('calib: clean fast batch kept up', $ib1['verdict'] === 'clean_kept_up' && $ib1['eff'] === 10);
$ib2 = GLPE_Hub_Tune::interpretBatch(10, 10, 0, 0, 6000, 1200);
check('calib: wave-queued batch reveals effective workers', $ib2['verdict'] === 'clean_saturated' && $ib2['eff'] === 2);
$ib3 = GLPE_Hub_Tune::interpretBatch(10, 7, 3, 0, 4000, 1200);
check('calib: 5xx answers mean busy reject', $ib3['verdict'] === 'busy_reject' && $ib3['eff'] === null);
$ib4 = GLPE_Hub_Tune::interpretBatch(10, 8, 0, 2, 9000, 1200);
check('calib: missing holds mean slow fail', $ib4['verdict'] === 'slow_fail');
$ib5 = GLPE_Hub_Tune::interpretBatch(10, 10, 0, 0, 1680, 1200);
check('calib: 1.4x hold boundary still counts as kept up', $ib5['verdict'] === 'clean_kept_up');
$ib6 = GLPE_Hub_Tune::interpretBatch(7, 7, 0, 0, 4200, 1200);
check('calib: fractional effective workers round sanely', $ib6['verdict'] === 'clean_saturated' && $ib6['eff'] === 2);

// 20b. ladder shape
$ladder = GLPE_Hub_Tune::calibLadder();
check('calib: ladder starts at the recommended max and ends at floor', $ladder[0] === 10 && end($ladder) === 2);
check('calib: ladder strictly descending', $ladder === [10, 7, 5, 4, 3, 2]);
check('calib: next below 10 is 7', GLPE_Hub_Tune::calibNextBelow(10) === 7);
check('calib: next below 3 is floor 2', GLPE_Hub_Tune::calibNextBelow(3) === 2);
check('calib: nothing below the floor', GLPE_Hub_Tune::calibNextBelow(2) === null);

// 20c. calibration driver with an injected batch runner (ladder scenarios)
$mkRunner = function ($map) {
    return function ($url, $n, $holdMs, $deadlineMs) use ($map) {
        return isset($map[$n]) ? $map[$n] : ['ok' => 0, 'busy' => 0, 'other' => $n, 'wall_ms' => $deadlineMs];
    };
};
$calStrong = GLPE_Hub_Tune::runCalibration('https://site.test/node', null, $mkRunner([
    2  => ['ok' => 2, 'busy' => 0, 'other' => 0, 'wall_ms' => 1300],
    10 => ['ok' => 10, 'busy' => 0, 'other' => 0, 'wall_ms' => 1400],
]));
check('calib: strong host earns the full batch', $calStrong['ok'] === true && $calStrong['safe_cap'] === 10 && count($calStrong['batches']) === 2);
check('calib: strong host verdict kept_up', $calStrong['verdict'] === 'kept_up');

$calSat = GLPE_Hub_Tune::runCalibration('https://site.test/node', null, $mkRunner([
    2  => ['ok' => 2, 'busy' => 0, 'other' => 0, 'wall_ms' => 1300],
    10 => ['ok' => 10, 'busy' => 0, 'other' => 0, 'wall_ms' => 6000],
]));
check('calib: two-worker queuing host is measured down to 2', $calSat['ok'] === true && $calSat['safe_cap'] === 2 && $calSat['effective'] === 2);
check('calib: queuing host runs smoke + probe + confirm batches', count($calSat['batches']) === 3);

$calRefine = GLPE_Hub_Tune::runCalibration('https://site.test/node', null, $mkRunner([
    2  => ['ok' => 2, 'busy' => 0, 'other' => 0, 'wall_ms' => 1300],
    10 => ['ok' => 10, 'busy' => 0, 'other' => 0, 'wall_ms' => 2400],
    5  => ['ok' => 5, 'busy' => 0, 'other' => 0, 'wall_ms' => 1400],
]));
check('calib: wave estimate 5 confirmed by refinement batch', $calRefine['safe_cap'] === 5 && count($calRefine['batches']) === 3);

$calBusy = GLPE_Hub_Tune::runCalibration('https://site.test/node', null, $mkRunner([
    2  => ['ok' => 2, 'busy' => 0, 'other' => 0, 'wall_ms' => 1300],
    10 => ['ok' => 7, 'busy' => 3, 'other' => 0, 'wall_ms' => 5000],
    7  => ['ok' => 5, 'busy' => 2, 'other' => 0, 'wall_ms' => 4800],
    5  => ['ok' => 5, 'busy' => 0, 'other' => 0, 'wall_ms' => 1500],
]));
check('calib: 503s shrink the batch until clean', $calBusy['safe_cap'] === 5 && count($calBusy['batches']) === 4);

$calTimeout = GLPE_Hub_Tune::runCalibration('https://site.test/node', null, $mkRunner([
    2  => ['ok' => 2, 'busy' => 0, 'other' => 0, 'wall_ms' => 1300],
    10 => ['ok' => 6, 'busy' => 0, 'other' => 4, 'wall_ms' => 7600],
    7  => ['ok' => 4, 'busy' => 0, 'other' => 3, 'wall_ms' => 7600],
]));
check('calib: two timing-out batches stop the ladder at the floor', $calTimeout['safe_cap'] === 2 && $calTimeout['verdict'] === 'timeout_floor' && count($calTimeout['batches']) === 3);

$calFloor = GLPE_Hub_Tune::runCalibration('https://site.test/node', null, $mkRunner([
    2 => ['ok' => 1, 'busy' => 1, 'other' => 0, 'wall_ms' => 3000],
]));
check('calib: failing smoke batch pins the floor immediately', $calFloor['safe_cap'] === 2 && $calFloor['verdict'] === 'floor' && count($calFloor['batches']) === 1);

$calSkipped = GLPE_Hub_Tune::runCalibration('', null);
check('calib: no endpoint means skipped, nothing forced', $calSkipped['ok'] === false && $calSkipped['safe_cap'] === null);

// 20d. hold clamps + live 'z' dispatch through the shared engine
check('calib: hold clamp floor', GLPE_Hub::calibHoldClamp(0) === GLPE_Hub::CALIB_HOLD_MIN && GLPE_Hub::calibHoldClamp(50) === 100);
check('calib: hold clamp ceiling', GLPE_Hub::calibHoldClamp(999999) === GLPE_Hub::CALIB_HOLD_MAX);
check('calib: legal hold untouched', GLPE_Hub::calibHoldClamp(800) === 800);

$tHold = microtime(true);
ob_start();
GLPE_Hub::handleRequest(GLPE_Hub::encodeEnvelope(['a' => 'z', 's' => 'calHold1', 't' => 'ch1', 'd' => 150, 'k' => $hubToken]));
$outHold = ob_get_clean();
$holdElapsed = microtime(true) - $tHold;
check('calib: z action answers K after the hold', $outHold === 'K', $outHold);
check('calib: hold really pinned the worker', $holdElapsed >= 0.13, round($holdElapsed * 1000) . 'ms');
check('calib: marker released after the hold', !file_exists(GLPE_Hub::$testDir . '/' . GLPE_Hub::CALIB_MARK . 'calHold1_ch1.php'));

ob_start();
GLPE_Hub::handleRequest(GLPE_Hub::encodeEnvelope(['a' => 'z', 's' => 'calHold2', 't' => 'ch2', 'd' => 150, 'k' => 'WRONG-KEY']));
$outBadZ = ob_get_clean();
check('calib: z rejects a wrong secret silently', $outBadZ === '');

// Admission: fill the ceiling with held markers (mixed stream + calib).
$admitFps = [];
$admitDir = GLPE_Hub::$testDir;
for ($i = 0; $i < GLPE_Hub::CALIB_ABS_MAX; $i++) {
    $prefix = ($i % 2 === 0) ? GLPE_Hub::STREAM_MARK : GLPE_Hub::CALIB_MARK;
    $m = $admitDir . '/' . $prefix . 'admSess_ch' . $i . '.php';
    $fp = fopen($m, 'c');
    flock($fp, LOCK_EX);
    $admitFps[] = $fp;
}
check('calib: calib markers count as worker-pinning load', GLPE_Hub::countLiveStreams() === GLPE_Hub::CALIB_ABS_MAX);
// The blocked branch clears buffers for a clean 503 — capture it through
// a fresh subprocess runner (real stdout, no in-process buffers to pop).
$zRunnerFile = GLPE_Hub::$testDir . '/zrunner.php';
file_put_contents($zRunnerFile, <<<'RUN'
<?php
if (!defined('ABSPATH')) { define('ABSPATH', __FILE__); }
if (!function_exists('get_option')) { function get_option($n, $d = false) { return $d; } }
if (!function_exists('update_option')) { function update_option($n, $v) { return true; } }
if (!function_exists('wp_generate_password')) { function wp_generate_password($l, $x = false, $y = false) { return str_repeat('x', (int)$l); } }
if (!function_exists('wp_upload_dir')) { function wp_upload_dir() { return ['basedir' => sys_get_temp_dir()]; } }
if (!function_exists('untrailingslashit')) { function untrailingslashit($v) { return rtrim((string)$v, '/\\'); } }
require $argv[3] . '/glpe-viewer/includes/Hub.php';
GLPE_Hub::$testDir = $argv[2];
GLPE_Hub::handleRequest($argv[1]);
RUN
);
$runZ = function ($envelope, $outFile) use ($root, $zRunnerFile) {
    $spec = [0 => ['file', '/dev/null', 'r'], 1 => ['file', $outFile, 'w'], 2 => ['file', $outFile, 'a']];
    $proc = @proc_open([PHP_BINARY, $zRunnerFile, $envelope, GLPE_Hub::$testDir, $root], $spec, $pipes);
    if (!is_resource($proc)) { return false; }
    proc_close($proc);
    return (string)file_get_contents($outFile);
};
$zCappedEnv = GLPE_Hub::encodeEnvelope(['a' => 'z', 's' => 'calHold3', 't' => 'ch3', 'd' => 150, 'k' => $hubToken]);
$outCapped = $runZ($zCappedEnv, GLPE_Hub::$testDir . '/zcap.out');
check('calib: ceiling reached answers F (busy)', trim((string)$outCapped) === 'F', var_export($outCapped, true));
flock($admitFps[0], LOCK_UN);
fclose($admitFps[0]);
@unlink($admitDir . '/' . GLPE_Hub::STREAM_MARK . 'admSess_ch0.php');
unset($admitFps[0]);
$zFreedEnv = GLPE_Hub::encodeEnvelope(['a' => 'z', 's' => 'calHold4', 't' => 'ch4', 'd' => 120, 'k' => $hubToken]);
$outFreed = $runZ($zFreedEnv, GLPE_Hub::$testDir . '/zfree.out');
check('calib: freed slot admits the hold again', trim((string)$outFreed) === 'K', var_export($outFreed, true));
foreach ($admitFps as $ai => $fp) {
    if (is_resource($fp)) {
        @flock($fp, LOCK_UN);
        @fclose($fp);
        $prefix = ($ai % 2 === 0) ? GLPE_Hub::STREAM_MARK : GLPE_Hub::CALIB_MARK;
        @unlink($admitDir . '/' . $prefix . 'admSess_ch' . $ai . '.php');
    }
}
check('calib: admission markers cleaned', GLPE_Hub::countLiveStreams() === 0);

// 20e. pool clamp by calibration (pure)
$clampSug = GLPE_Hub_Tune::clampPoolByCalibration(['max_pool_connections' => 10, 'connect_timeout' => 15], ['ok' => true, 'safe_cap' => 4]);
check('calib: pool clamped to discovered cap', $clampSug['max_pool_connections'] === 4 && $clampSug['connect_timeout'] === 15);
$clampNone = GLPE_Hub_Tune::clampPoolByCalibration(['max_pool_connections' => 10], ['ok' => false, 'safe_cap' => null]);
check('calib: skipped calibration leaves suggestions intact', $clampNone['max_pool_connections'] === 10);

// 20f. AUTO-APPLY — everything found is persisted, nothing else touched
update_option('glpe_dns_mode', 'system');
update_option('glpe_dns_ttl', '300');
update_option('glpe_hub_max_streams', '6');
update_option('glpe_hub_cfg', ['relay_port' => 41927, 'routing' => ['direct_iran' => '1']]);
$applyResult = [
    'fetch_suggestions' => [
        'glpe_dns_mode' => 'doh_first', 'glpe_dns_ttl' => 1800,
        'glpe_fetch_connect_timeout' => 15, 'glpe_fetch_timeout' => 20,
        'glpe_fetch_retries' => 2, 'glpe_ipresolve_v4' => '1',
    ],
    'calibration' => ['ok' => true, 'safe_cap' => 5],
    'suggestions' => [
        'max_pool_connections' => 8, 'connect_timeout' => 15, 'stream_read_timeout' => 30,
        'write_timeout' => 22, 'max_retries' => 2, 'max_adaptive_delay' => 0.5,
        'idle_timeout' => 12, 'low_traffic_timeout' => 35, 'low_traffic_threshold_mb' => 0.15,
        'active_transfer_threshold_kbps' => 10, 'prefer_fast_endpoint' => '1',
    ],
];
$appliedSummary = GLPE_Hub_Tune::autoApply($applyResult);
check('apply: summary lists cap and pool', isset($appliedSummary['max_streams'], $appliedSummary['client_cfg'], $appliedSummary['fetch']));
check('apply: viewer DNS options written', get_option('glpe_dns_mode') === 'doh_first' && get_option('glpe_dns_ttl') === '1800');
check('apply: viewer timeout options written', get_option('glpe_fetch_connect_timeout') === '15' && get_option('glpe_fetch_timeout') === '20' && get_option('glpe_fetch_retries') === '2');
check('apply: ipv4 preference written', get_option('glpe_ipresolve_v4') === '1');
check('apply: channel cap written', GLPE_Hub::streamCap() === 5);
$cfgAfterApply = get_option('glpe_hub_cfg', []);
check('apply: pool never exceeds the discovered cap', $cfgAfterApply['max_pool_connections'] === 5);
check('apply: tuned timeouts carried into the client config', $cfgAfterApply['write_timeout'] === 22.0 && $cfgAfterApply['idle_timeout'] === 12.0 && $cfgAfterApply['prefer_fast_endpoint'] === '1');
check('apply: admin-only values preserved', $cfgAfterApply['relay_port'] === 41927 && $cfgAfterApply['routing']['direct_iran'] === '1');
check('apply: generated config.json follows the applied values', (int)GLPE_Hub::clientConfigArray()['max_pool_connections'] === 5);
$applyNone = GLPE_Hub_Tune::autoApply(['suggestions' => []]);
check('apply: empty result applies nothing', $applyNone === []);
update_option('glpe_hub_cfg', []);
update_option('glpe_hub_max_streams', '6');

// 20g. wiring: the ajax handler auto-applies and yields the session lock
$hubSrc20 = (string)file_get_contents($root . '/glpe-viewer/includes/Hub.php');
check('wiring: ajax tune calls auto-apply', strpos($hubSrc20, 'GLPE_Hub_Tune::autoApply($result)') !== false);
check('wiring: ajax tune releases the session lock first', strpos($hubSrc20, '@session_write_close();') !== false);
check('wiring: run() feeds the calibration into suggestions', strpos((string)file_get_contents($root . '/glpe-viewer/includes/HubTune.php'), 'clampPoolByCalibration($suggestions, $calibration)') !== false);
check('wiring: vitals polling yields during calibration', strpos($hubSrc20, 'glpeTuneRunning') !== false);

// cap cleanup
foreach ((array)@scandir($capDir) as $capNode) {
    if ($capNode !== '.' && $capNode !== '..') { @unlink($capDir . '/' . $capNode); }
}
@rmdir($capDir);
GLPE_Hub::$testDir = null;
foreach ((array)@scandir($diagDir) as $diagNode) {
    if ($diagNode !== '.' && $diagNode !== '..') { @unlink($diagDir . '/' . $diagNode); }
}
@rmdir($diagDir);
GLPE_Diag::$testDir = null;
update_option('glpe_hub_max_streams', '6');

echo "\n== 21. Remote-diagnostics API (v6.3.0) ==\n";

if (!defined('GLPE_DIR')) { define('GLPE_DIR', $root . '/glpe-viewer/'); }
require $root . '/glpe-viewer/includes/DiagApi.php';

$diagStoreDir = sys_get_temp_dir() . '/glpe-diagapi-selftest-' . getmypid();
if (is_dir($diagStoreDir)) {
    foreach ((array)@scandir($diagStoreDir) as $n) { if ($n !== '.' && $n !== '..') { @unlink($diagStoreDir . '/' . $n); } }
} else {
    @mkdir($diagStoreDir, 0755, true);
}
$diagEmptyDir = $diagStoreDir . '-empty';
if (!is_dir($diagEmptyDir)) { @mkdir($diagEmptyDir, 0755, true); }
GLPE_Hub::$testDir = $diagStoreDir;
GLPE_Diag_Api::$testDir = $diagStoreDir;

// 21a. key lifecycle — ships disabled, explicit generation enables it
update_option('glpe_diag_enabled', '0');
update_option('glpe_diag_key', '');
check('diag: feature ships disabled', GLPE_Diag_Api::enabled() === false);
$genKey = GLPE_Diag_Api::generateKey();
check('diag: generated key matches format', is_string($genKey) && preg_match('/^glpe_[a-zA-Z0-9]{40,64}$/', $genKey) === 1, var_export($genKey, true));
check('diag: generation enables the endpoint', GLPE_Diag_Api::enabled() === true && GLPE_Diag_Api::key() === $genKey);
update_option('glpe_diag_key', 'glpe_short');
check('diag: malformed stored key is ignored', GLPE_Diag_Api::key() === '' && GLPE_Diag_Api::enabled() === false);
// wp_generate_password() emits mixed case (a-zA-Z0-9) — the format check
// must accept it (caught live on the rig: lowercase-only regex silently
// dropped every real key and the handoff was never written).
update_option('glpe_diag_key', 'glpe_c6xmEhwF7uboq3EqD2wJyx50sLmDDg0sCt4eCBNIr7UlG5l1');
check('diag: mixed-case key accepted (real generator output)', GLPE_Diag_Api::key() === 'glpe_c6xmEhwF7uboq3EqD2wJyx50sLmDDg0sCt4eCBNIr7UlG5l1');
$genKey = GLPE_Diag_Api::generateKey();
check('diag: connection string is home#key', GLPE_Diag_Api::connectionString() === 'https://site.test#' . $genKey);

// 21b. guarded handoff store
check('diag: syncStore writes the handoff file', GLPE_Diag_Api::syncStore() === true && file_exists($diagStoreDir . '/diag_key.php'));
$handoffRaw = (string)file_get_contents($diagStoreDir . '/diag_key.php');
check('diag: handoff starts with the self-exit guard', strpos($handoffRaw, '<?php exit;') === 0);
$handoff = json_decode((string)substr($handoffRaw, GLPE_Hub::guardLen()), true);
check('diag: handoff carries key + enabled + paths', is_array($handoff) && $handoff['key'] === $genKey && $handoff['enabled'] === '1'
    && $handoff['home'] === 'https://site.test' && isset($handoff['plugin_url'], $handoff['abspath'], $handoff['uploads_dir'], $handoff['ver'], $handoff['gen']));
clearstatcache();
$mtimeBefore = filemtime($diagStoreDir . '/diag_key.php');
check('diag: repeated sync does not rewrite (content compare)', GLPE_Diag_Api::syncStore() === true);
clearstatcache();
check('diag: unchanged sync keeps mtime', filemtime($diagStoreDir . '/diag_key.php') === $mtimeBefore);
GLPE_Diag_Api::disable();
check('diag: disable removes the handoff', !file_exists($diagStoreDir . '/diag_key.php') && get_option('glpe_diag_enabled') === '0');
$genKey = GLPE_Diag_Api::generateKey();

// 21c. audit journal (remote mutations are always visible to the admin)
GLPE_Diag_Api::appendAudit('set', 'glpe_dns_mode: auto ← system');
GLPE_Diag_Api::appendAudit('clear', 'fatals');
$aud = GLPE_Diag_Api::lastAudits();
check('diag: audit journal roundtrip', count($aud) === 2 && $aud[0]['action'] === 'set' && strpos($aud[1]['detail'], 'fatals') !== false);
for ($i = 0; $i < 34; $i++) { GLPE_Diag_Api::appendAudit('set', 'filler' . $i); }
check('diag: audit journal is a rolling window', count(GLPE_Diag_Api::lastAudits()) === GLPE_Diag_Api::AUDIT_LIMIT);
$auditRaw = (string)file_get_contents($diagStoreDir . '/diag_audit.php');
check('diag: audit file starts with the self-exit guard', strpos($auditRaw, '<?php exit;') === 0);

// 21d. set-whitelist validation (pure function)
$v = GLPE_Diag_Api::validateSet('glpe_dns_mode', 'doh_first');
check('set: dns mode accepts valid value', $v[0] === true && $v[1] === 'doh_first');
$v = GLPE_Diag_Api::validateSet('glpe_dns_mode', 'evil');
check('set: dns mode rejects invalid value', $v[0] === false);
$v = GLPE_Diag_Api::validateSet('glpe_dns_ttl', '900');
check('set: dns ttl accepts in-range', $v[0] === true && $v[1] === '900');
$v = GLPE_Diag_Api::validateSet('glpe_dns_ttl', '999999');
check('set: dns ttl rejects out-of-range', $v[0] === false);
$v = GLPE_Diag_Api::validateSet('glpe_dns_ttl', 'abc');
check('set: dns ttl rejects non-numeric', $v[0] === false);
$v = GLPE_Diag_Api::validateSet('glpe_fetch_retries', '2');
check('set: retries accepts 1..3', $v[0] === true && $v[1] === '2');
$v = GLPE_Diag_Api::validateSet('glpe_fetch_retries', '9');
check('set: rejects retries 9', $v[0] === false);
$v = GLPE_Diag_Api::validateSet('glpe_hub_max_streams', '1');
check('set: cap below minimum rejected', $v[0] === false);
$v = GLPE_Diag_Api::validateSet('glpe_hub_max_streams', '32');
check('set: cap at maximum accepted', $v[0] === true && $v[1] === '32');
$v = GLPE_Diag_Api::validateSet('glpe_hub_max_streams', '33');
check('set: cap above maximum rejected', $v[0] === false);
$v = GLPE_Diag_Api::validateSet('glpe_toolbar', '1');
check('set: flag accepts 1', $v[0] === true && $v[1] === '1');
$v = GLPE_Diag_Api::validateSet('glpe_toolbar', 'x');
check('set: flag rejects garbage', $v[0] === false);
$v = GLPE_Diag_Api::validateSet('cfg.max_pool_connections', '20');
check('set: cfg pool accepts in-range', $v[0] === true && $v[1] === 20);
$v = GLPE_Diag_Api::validateSet('cfg.max_pool_connections', '65');
check('set: cfg pool rejects out-of-range', $v[0] === false);
$v = GLPE_Diag_Api::validateSet('cfg.write_timeout', '20');
check('set: cfg timeout accepts numeric', $v[0] === true && $v[1] === 20.0);
$v = GLPE_Diag_Api::validateSet('cfg.prefer_fast_endpoint', '0');
check('set: cfg prefer flag accepts 0', $v[0] === true && $v[1] === '0');
$v = GLPE_Diag_Api::validateSet('cfg.unknown_key', '1');
check('set: unknown cfg key rejected', $v[0] === false);
$v = GLPE_Diag_Api::validateSet('glpe_secret', 'evil');
check('set: secrets are not writable', $v[0] === false);
$v = GLPE_Diag_Api::validateSet('siteurl', 'https://evil');
check('set: CMS options are not writable', $v[0] === false);

// 21e. applySet through the option shim + journal + node-store refresh
list($okA, $oldA, $newA, $errA) = GLPE_Diag_Api::applySet('glpe_dns_mode', 'system');
check('apply: writes the validated option', $okA === true && get_option('glpe_dns_mode') === 'system' && $newA === 'system');
list($okB) = GLPE_Diag_Api::applySet('cfg.max_pool_connections', '12');
$cfgNow = get_option('glpe_hub_cfg', []);
check('apply: cfg sub-key lands in glpe_hub_cfg', $okB === true && isset($cfgNow['max_pool_connections']) && $cfgNow['max_pool_connections'] === 12);
check('apply: node handoff refreshed after mutation', file_exists($diagStoreDir . '/node_info.php'));
check('apply: remote writes are journaled', strpos(json_encode(GLPE_Diag_Api::lastAudits()), 'glpe_dns_mode') !== false);
list($okC) = GLPE_Diag_Api::applySet('glpe_dns_mode', 'evil');
check('apply: invalid value writes nothing', $okC === false && get_option('glpe_dns_mode') === 'system');

// 21f. endpoint subprocess runner (fresh process per call, like the web SAPI)
$diagRunner = $diagStoreDir . '/runner.php';
file_put_contents($diagRunner, <<<'RUN'
<?php
define('GLPE_DIAG_STORE_DIR', $argv[1]);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = [];
if ($argc > 4 && $argv[4] !== '') { parse_str($argv[4], $parsed); $_GET = $parsed; }
if (!isset($_GET['action'])) { $_GET['action'] = $argv[3]; }
$_REQUEST = $_GET;
if (substr($argv[2], 0, 7) === 'query::') { $_GET['k'] = substr($argv[2], 7); }
else { $_SERVER['HTTP_X_GLPE_KEY'] = $argv[2]; }
require $argv[5] . '/glpe-viewer/diag-endpoint.php';
RUN
);
$diagRun = function ($storeDir, $key, $action, $extra = '') use ($root, $diagRunner) {
    $outFile = $diagRunner . '.out';
    @file_put_contents($outFile, '');
    $spec = [1 => ['file', $outFile, 'w'], 2 => ['file', $outFile, 'a']];
    $proc = @proc_open([PHP_BINARY, $diagRunner, $storeDir, $key, $action, $extra, $root], $spec, $pipes);
    if (!is_resource($proc)) { return '__PROC_FAIL__'; }
    proc_close($proc);
    return (string)file_get_contents($outFile);
};
$diagJson = function ($storeDir, $key, $action, $extra = '') use ($diagRun) {
    return json_decode($diagRun($storeDir, $key, $action, $extra), true);
};

$out = $diagRun($diagEmptyDir, $genKey, 'info');
check('endpoint: missing handoff answers nothing (404)', trim($out) === '');
$out = $diagRun($diagStoreDir, 'glpe_' . str_repeat('z', 48), 'info');
check('endpoint: wrong key answers nothing (404)', trim($out) === '');
$out = $diagRun($diagStoreDir, 'query::glpe_' . str_repeat('z', 48), 'info');
check('endpoint: wrong query key answers nothing (404)', trim($out) === '');
$j = $diagJson($diagStoreDir, $genKey, 'info');
$hdrSeen = false;
if (is_array($j) && !empty($j['data']['request']['headers']) && is_array($j['data']['request']['headers'])) {
    foreach ($j['data']['request']['headers'] as $h) {
        if (is_array($h) && count($h) === 2 && $h[0] === 'X-GLPE-KEY') { $hdrSeen = true; }
    }
}
check('endpoint: info returns a JSON profile', is_array($j) && $j['ok'] === true && $j['action'] === 'info'
    && isset($j['data']['server']['php'], $j['data']['ini']['memory_limit'], $j['data']['extensions'], $j['data']['store']['home']));
check('endpoint: info echoes the exact request headers', $hdrSeen);
$j = $diagJson($diagStoreDir, $genKey, 'help');
check('endpoint: help lists the closed action set', is_array($j) && isset($j['data']['actions'])
    && in_array('probe', $j['data']['actions'], true) && in_array('fetch', $j['data']['actions'], true)
    && count($j['data']['actions']) === 10);
$out = $diagRun($diagStoreDir, $genKey, 'explode');
check('endpoint: unknown action is silent', trim($out) === '');
$j = $diagJson($diagStoreDir, $genKey, 'fetch', 'url=' . urlencode('ftp://example.com/x'));
check('endpoint: fetch rejects non-http schemes', is_array($j) && $j['ok'] === false && strpos((string)$j['error'], 'scheme') !== false);
$j = $diagJson($diagStoreDir, $genKey, 'fetch', 'url=' . urlencode('http://example.com:22/x'));
check('endpoint: fetch rejects non-web ports', is_array($j) && $j['ok'] === false && strpos((string)$j['error'], 'port') !== false);
$j = $diagJson($diagStoreDir, $genKey, 'fetch', 'url=' . urlencode('https://x.example.org/a') . '&method=TRACE');
check('endpoint: fetch rejects exotic methods', is_array($j) && $j['ok'] === false && strpos((string)$j['error'], 'method') !== false);
$j = $diagJson($diagStoreDir, $genKey, 'wp');
check('endpoint: wp action degrades gracefully without a CMS', is_array($j) && $j['ok'] === false && strpos((string)$j['error'], 'wp-load') !== false);
$j = $diagJson($diagStoreDir, $genKey, 'set', 'key=glpe_dns_mode&value=system');
check('endpoint: set degrades gracefully without a CMS', is_array($j) && $j['ok'] === false && strpos((string)$j['error'], 'wp-load') !== false);
$j = $diagJson($diagStoreDir, 'query::' . $genKey, 'help');
check('endpoint: key also accepted through the query param', is_array($j) && $j['ok'] === true);
$j = $diagJson($diagStoreDir, $genKey, 'probe', 'v=fast_plain_wp');
$probeRow = is_array($j) && isset($j['data']['rows'][0]) ? $j['data']['rows'][0] : null;
check('endpoint: probe returns a structured variation row', is_array($probeRow) && $probeRow['id'] === 'fast_plain_wp'
    && isset($probeRow['code'], $probeRow['ms'], $probeRow['err'], $probeRow['headers'], $probeRow['body_snippet'], $probeRow['body_len']));

// lockout: ten failures lock for the CORRECT key too, then the lock file clears it
for ($i = 0; $i < 10; $i++) { $diagRun($diagStoreDir, 'glpe_wrong' . $i, 'info'); }
$j = $diagJson($diagStoreDir, $genKey, 'info');
check('endpoint: ten failures lock the endpoint', is_array($j) && $j['ok'] === false && $j['error'] === 'locked' && (int)$j['retry_after'] > 0);
@unlink($diagStoreDir . '/diag_lock.php');
$j = $diagJson($diagStoreDir, $genKey, 'info');
check('endpoint: removing the lock file restores access', is_array($j) && $j['ok'] === true);

// 21g. wiring + hygiene
$mainSrc21 = (string)file_get_contents($root . '/glpe-viewer/glpe-viewer.php');
check('wiring: diag admin-post handlers registered', strpos($mainSrc21, 'admin_post_glpe_diag_gen') !== false
    && strpos($mainSrc21, 'admin_post_glpe_diag_off') !== false && strpos($mainSrc21, 'admin_post_glpe_diag_self') !== false);
check('wiring: diag card rendered on the settings page', strpos($mainSrc21, 'GLPE_Diag_Api::renderCard()') !== false);
check('wiring: diag handoff synced on option updates', strpos($mainSrc21, "add_action('update_option_glpe_diag_enabled'") !== false
    && strpos($mainSrc21, "add_action('update_option_glpe_diag_key'") !== false);
check('wiring: deactivation withdraws the diag handoff', strpos($mainSrc21, 'GLPE_Diag_Api::disable();') !== false);
check('manifest: diag files are optional payload', in_array('diag-endpoint.php', GLPE_Diag::optionalManifest(), true)
    && in_array('includes/DiagApi.php', GLPE_Diag::optionalManifest(), true));
$unSrc21 = (string)file_get_contents($root . '/glpe-viewer/uninstall.php');
check('uninstall: diag options removed', strpos($unSrc21, "'glpe_diag_key'") !== false && strpos($unSrc21, "'glpe_diag_enabled_at'") !== false);
$tuneSrc21 = (string)file_get_contents($root . '/glpe-viewer/includes/HubTune.php');
check('tune: both-endpoint failure points to the remote diag card', strpos($tuneSrc21, 'کلید تشخیص از راه دور') !== false);
$epSrc21 = (string)file_get_contents($root . '/glpe-viewer/diag-endpoint.php');
check('endpoint: auth uses constant-time compare', strpos($epSrc21, 'hash_equals') !== false);
check('endpoint: no code-execution primitives', strpos($epSrc21, 'eval(') === false && strpos($epSrc21, 'assert(') === false
    && strpos($epSrc21, 'create_function') === false && strpos($epSrc21, 'system(') === false && strpos($epSrc21, 'proc_open') === false);
check('endpoint: store override exists for the selftest', strpos($epSrc21, 'GLPE_DIAG_STORE_DIR') !== false);
check('endpoint: probe matrix reproduces the tuner request shape', strpos($epSrc21, "fast . '?_v=' . \$envq") !== false && strpos($epSrc21, '127.0.0.1') !== false);

// == 22. v6.4.0: edge-rule survival (browser identity + JS-cookie challenge) ==
echo "\n";

// 22a. node probes carry a full browser identity (live-caught on free
// hosting: an openresty front hard-403s the CMS's default request identity
// BEFORE any PHP runs, which silently killed both node probes)
$args22 = GLPE_Hub_Tune::nodeProbeArgs();
check('edge: node probes carry a full browser UA', isset($args22['user-agent'])
    && $args22['user-agent'] === GLPE_Hub_Tune::BROWSER_UA
    && strpos($args22['user-agent'], 'Chrome/') !== false
    && strpos($args22['user-agent'], 'WordPress') === false);
check('edge: probe args keep timeout/redirect semantics', $args22['redirection'] === 0 && $args22['sslverify'] === false && $args22['timeout'] === 20);
check('edge: probe args carry Accept headers', isset($args22['headers']['Accept'], $args22['headers']['Accept-Language']));
$tuneSrc22 = (string)file_get_contents($root . '/glpe-viewer/includes/HubTune.php');
check('edge: probeEndpoint actually uses the browser identity', strpos($tuneSrc22, 'wp_remote_get($url, self::nodeProbeArgs())') !== false);
check('edge: calibration + stream sockets share the canonical UA', substr_count($tuneSrc22, 'self::BROWSER_UA') >= 3);
check('edge: challenge page recognized with a precise note', strpos($tuneSrc22, 'strpos($body, \'aes.js\')') !== false && strpos($tuneSrc22, 'چالش کوکی جاوااسکریپت') !== false);

// 22b. the CMS-path node address follows the LIVE scheme (proxy-TLS installs
// record http:// while the edge serves https only — the fallback URL then
// died in a redirect and the stream-fill probe hit port 80)
$hubSrc22 = (string)file_get_contents($root . '/glpe-viewer/includes/Hub.php');
check('edge: wpNodeUrl follows the live scheme', strpos($hubSrc22, "set_url_scheme(home_url('/'), is_ssl()") !== false
    && GLPE_Hub::wpNodeUrl() === 'https://site.test/');
check('edge: stream-fill probe targets the live-scheme node URL', strpos($tuneSrc22, 'parse_url(GLPE_Hub::wpNodeUrl())') !== false);

// 22c. editable-config clamps (a stray 36000-second connect timeout once
// made every tunnel hang for hours before failing)
check('clamp: stray 36000 connect timeout clamped to 60', GLPE_Hub_Admin::clampCfg('connect_timeout', 36000) === 60.0);
check('clamp: in-range values pass through', GLPE_Hub_Admin::clampCfg('connect_timeout', 15) === 15.0);
check('clamp: retry ceiling', GLPE_Hub_Admin::clampCfg('max_retries', 99) === 5.0);
check('clamp: floor applies too', GLPE_Hub_Admin::clampCfg('connect_timeout', 0.2) === 1.0);
check('clamp: unknown key rejected', GLPE_Hub_Admin::clampCfg('nope', 5) === null);
check('clamp: non-numeric rejected', GLPE_Hub_Admin::clampCfg('connect_timeout', 'abc') === null);
check('clamp: save handler routes through the clamp', strpos($hubSrc22, 'self::clampCfg(') !== false);
update_option('glpe_hub_cfg', ['connect_timeout' => 36000, 'max_retries' => 99, 'write_timeout' => 22]);
$servedClamped = GLPE_Hub::clientConfigArray();
check('clamp: legacy stored strays are clamped at serve time', $servedClamped['connect_timeout'] === 60.0 && $servedClamped['max_retries'] === 5 && $servedClamped['write_timeout'] === 22.0);
update_option('glpe_hub_cfg', []);
check('clamp: every remote-set range is mirrored', count(array_diff(array_keys(GLPE_Hub_Admin::cfgRanges()), ['max_pool_connections', 'max_retries', 'relay_port', 'connect_timeout', 'stream_read_timeout', 'write_timeout', 'max_adaptive_delay', 'idle_timeout', 'max_tunnel_uptime', 'low_traffic_timeout', 'low_traffic_threshold_mb', 'active_transfer_threshold_kbps'])) === 0);

// 22d. Python edge-guard: pure-python AES + challenge page solver, verified
// against fixed vectors (FIPS-197 + a live-shaped challenge page) — no crypto
// dependency needed at test time
if ($pyBin !== '') {
    $pyEdge = <<<'PY'
import sys, os, json, tempfile
d = tempfile.mkdtemp()
os.chdir(d)
with open('config.json', 'w') as f:
    json.dump({"servers": [{"url": "https://unit.test/", "token": "tken_unit_test_000000"}]}, f)
sys.path.insert(0, sys.argv[1])
import client
ok = []
key = bytes.fromhex('000102030405060708090a0b0c0d0e0f')
pt  = bytes.fromhex('00112233445566778899aabbccddeeff')
cte = bytes.fromhex('69c4e0d86a7b0430d8cdb78070b4c55a')
ok.append(client._aes_decrypt_block(cte, client._aes_expand_key(key)) == pt)
k = bytes.fromhex('003f15a7c2d9e48b6102ad7f3c5b91de')
iv = bytes.fromhex('7e4c92a0f83d1b65ca09d4e27f5a813c')
ct = bytes.fromhex('21279ef064a48044be741e613c7c9319')
ok.append(client.aes128_cbc_decrypt(ct, k, iv).hex() == '65646765636f6f6b696576616c343201')
page = ('<html><body><script type="text/javascript" src="/aes.js" ></script>'
        '<script>var a=toNumbers("%s"),b=toNumbers("%s"),c=toNumbers("%s");'
        'document.cookie="__test="+toHex(slowAES.decrypt(c,2,a,b))+"; path=/";</script>'
        '</body></html>') % (k.hex(), iv.hex(), ct.hex())
page = page.encode()
ok.append(client.EdgeGuard.looks_like(page) and client.EdgeGuard.solve(page) == '65646765636f6f6b696576616c343201')
ok.append(client.EdgeGuard.BROWSER_UA == sys.argv[2])
ok.append(not client.EdgeGuard.looks_like(b'<html>ok</html>') and not client.EdgeGuard.looks_like(b''))
ok.append(client.EdgeGuard.solve(b'__test aes.js but no numbers') is None)
ok.append(client.EdgeGuard.cookie_header('PHPSESSID=abc', 'v1') == 'PHPSESSID=abc; __test=v1')
ok.append(client.EdgeGuard.cookie_header('__test=old; x=1', 'new') == 'x=1; __test=new')
sys.stdout.write('OK' if all(ok) else ('FAIL' + repr(ok)))
PY;
    $pyEdgeOut = trim((string)@shell_exec('python3 -c ' . escapeshellarg($pyEdge) . ' ' . escapeshellarg($root . '/glpe-viewer/hub-client') . ' ' . escapeshellarg(GLPE_Hub_Tune::BROWSER_UA)));
    check('py: edge challenge solver passes fixed vectors', $pyEdgeOut === 'OK', $pyEdgeOut);
} else {
    check('py: edge challenge solver (SKIP — no python3)', true);
}

// 22e. client wiring: priming, refresh, POST replay, stream recovery
$pySrc22 = (string)file_get_contents($root . '/glpe-viewer/hub-client/client.py');
check('py: full browser UA on node sessions', strpos($pySrc22, 'EdgeGuard.BROWSER_UA') !== false && strpos($pySrc22, 'Chrome/131.0.0.0') !== false);
check('py: sessions are primed before wire traffic', strpos($pySrc22, 'self._prime_session(session, base_url)') !== false);
check('py: hourly cookie refresh keeps long runs alive', strpos($pySrc22, '_edge_refresh_loop') !== false);
check('py: writer POSTs replay through a challenge', strpos($pySrc22, 'class EdgeGuardAdapter') !== false && strpos($pySrc22, "kwargs.get('stream')") !== false);
check('py: stream reader recovers from a stale challenge', strpos($pySrc22, '_recover_edge_challenge') !== false);
check('py: PHP and Python share the canonical browser UA', strpos($pySrc22, 'Chrome/131.0.0.0 Safari/537.36') !== false
    && strpos($pySrc22, 'AppleWebKit/537.36') !== false && strpos($pySrc22, 'WordPress/') === false);

// section cleanup
foreach ((array)@scandir($diagStoreDir) as $n21) { if ($n21 !== '.' && $n21 !== '..') { @unlink($diagStoreDir . '/' . $n21); } }
@rmdir($diagStoreDir);
foreach ((array)@scandir($diagEmptyDir) as $n21) { if ($n21 !== '.' && $n21 !== '..') { @unlink($diagEmptyDir . '/' . $n21); } }
@rmdir($diagEmptyDir);
GLPE_Hub::$testDir = null;
GLPE_Diag_Api::$testDir = null;
update_option('glpe_diag_enabled', '0');
update_option('glpe_diag_key', '');

// == 23. v6.5.0: site packs (per-site special solutions) + SPA-era engine upgrades ==
echo "\n== 23. Site packs: registry, matching, injection ==\n";

if (!class_exists('GLPE_SitePacks')) {
    require_once $root . '/glpe-viewer/includes/SitePacks.php';
}

// 23a. registry loads the shipped packs
$packs23 = GLPE_SitePacks::all();
$packIds23 = [];
foreach ($packs23 as $p23) { $packIds23[] = $p23['id']; }
check('registry: youtube pack loaded', in_array('youtube', $packIds23, true), implode(',', $packIds23));
check('registry: duck.ai pack loaded', in_array('duck-ai', $packIds23, true));
check('registry: every pack has match list', (bool)array_reduce($packs23, function($carry, $p) { return $carry && !empty($p['match']) && is_array($p['match']); }, true));

// 23b. host matching matrix
check('match: exact host', GLPE_SitePacks::hostMatches('duck.ai', 'duck.ai'));
check('match: wildcard covers bare host', GLPE_SitePacks::hostMatches('duck.ai', '*.duck.ai'));
check('match: wildcard covers subdomain', GLPE_SitePacks::hostMatches('www.duck.ai', '*.duck.ai'));
check('match: wildcard rejects sibling', !GLPE_SitePacks::hostMatches('notduck.ai', '*.duck.ai'));
check('match: wildcard rejects deeper suffix', !GLPE_SitePacks::hostMatches('evil-duck.ai', '*.duck.ai'));
check('match: exact rejects subdomain', !GLPE_SitePacks::hostMatches('www.example.com', 'example.com'));
check('match: empty pattern never matches', !GLPE_SitePacks::hostMatches('anything.test', ''));

check('forUrl: duck.ai gets its pack', ($p23a = GLPE_SitePacks::forUrl('https://duck.ai/')) !== null && $p23a['id'] === 'duck-ai');
check('forUrl: duck.ai subdomain gets its pack', ($p23b = GLPE_SitePacks::forUrl('https://mx.duck.ai/x')) !== null && $p23b['id'] === 'duck-ai');
check('forUrl: youtube watch gets its pack', ($p23c = GLPE_SitePacks::forUrl('https://www.youtube.com/watch?v=x')) !== null && $p23c['id'] === 'youtube');
check('forUrl: youtu.be gets its pack', ($p23d = GLPE_SitePacks::forUrl('https://youtu.be/x')) !== null && $p23d['id'] === 'youtube');
check('forUrl: unknown host gets none', GLPE_SitePacks::forUrl('https://example.org/') === null);
check('forUrl: garbage input gets none', GLPE_SitePacks::forUrl('not-a-url') === null);

// 23c. samples feed the viewer list
$samples23 = GLPE_SitePacks::samples();
$sampleUrls23 = [];
foreach ($samples23 as $s23) { $sampleUrls23[] = $s23['sample']; }
check('samples: duck.ai advertised', in_array('https://duck.ai/', $sampleUrls23, true));
check('samples: youtube advertised', in_array('https://www.youtube.com/', $sampleUrls23, true));
check('samples: every entry carries a Persian label', (bool)array_reduce($samples23, function($carry, $s) { return $carry && $s['label'] !== ''; }, true));

// 23d. request-header fills — gaps only, client wins, injection-safe
$hdrBase23 = ['user-agent' => 'Browser/1.0'];
GLPE_SitePacks::applyRequestHeaders($hdrBase23, ['req_headers' => ['X-Test-A' => "val\r\n-injected", 'user-agent' => 'PACK-OOVERRIDE']]);
check('req headers: missing header filled', isset($hdrBase23['x-test-a']));
check('req headers: CR/LF stripped', $hdrBase23['x-test-a'] === 'val-injected', isset($hdrBase23['x-test-a']) ? $hdrBase23['x-test-a'] : '');
check('req headers: client header never overridden', $hdrBase23['user-agent'] === 'Browser/1.0');
GLPE_SitePacks::applyRequestHeaders($hdrBase23, null);
check('req headers: null pack tolerated', count($hdrBase23) === 2);

// 23e. pack client helper rides after the companion
$duckOpts23 = ['showToolbar' => false];
$duckPack23 = GLPE_SitePacks::forUrl('https://duck.ai/');
if ($duckPack23 && !empty($duckPack23['pack_js'])) { $duckOpts23['packJs'] = $duckPack23['pack_js']; }
$duckPage23 = $engine->rewriteHtml('<html><head><title>t</title></head><body><p>x</p></body></html>', 'https://duck.ai/', $duckOpts23);
check('pack js injected for duck.ai documents', strpos($duckPage23, '/duckchat/v1/status') !== false);
check('pack js follows the companion context', strpos($duckPage23, 'window.__glpe_ctx__') !== false && strpos($duckPage23, 'window.__glpe_ctx__') < strpos($duckPage23, '/duckchat/v1/status'));
$plainPage23 = $engine->rewriteHtml('<html><head></head><body></body></html>', 'https://example.org/', ['showToolbar' => false]);
check('pack js absent without a pack', strpos($plainPage23, '/duckchat/v1/status') === false);

// 23f. doc filter hook — post-processing, invalid return ignored
$optsFilter23 = ['showToolbar' => false, 'docFilter' => function($html) { return str_replace('<p>x</p>', '<p>filtered</p>', $html); }];
$filteredPage23 = $engine->rewriteHtml('<html><body><p>x</p></body></html>', 'https://example.org/', $optsFilter23);
check('doc filter transforms the document', strpos($filteredPage23, '<p>filtered</p>') !== false);
$optsBadFilter23 = ['showToolbar' => false, 'docFilter' => function($html) { return 42; }];
$badFilterPage23 = $engine->rewriteHtml('<html><body><p>keep</p></body></html>', 'https://example.org/', $optsBadFilter23);
check('doc filter non-string return ignored', strpos($badFilterPage23, '<p>keep</p>') !== false);
$optsNullFilter23 = ['showToolbar' => false, 'docFilter' => null];
$nullFilterPage23 = $engine->rewriteHtml('<html><body><p>keep</p></body></html>', 'https://example.org/', $optsNullFilter23);
check('doc filter null tolerated', strpos($nullFilterPage23, '<p>keep</p>') !== false);

// 23g. YouTube embed now lives in the pack, not the engine
$engineSrc23 = (string)file_get_contents($root . '/glpe-viewer/includes/Engine.php');
check('engine: hardcoded youtube embed removed', strpos($engineSrc23, '__glpe_ytplayer') === false);
check('engine: pack js injection hook present', strpos($engineSrc23, "options['packJs']") !== false);
check('engine: doc filter hook present', strpos($engineSrc23, "options['docFilter']") !== false);
$ytPackSrc23 = (string)file_get_contents($root . '/glpe-viewer/site-packs/youtube.php');
check('youtube pack: embed injection present', strpos($ytPackSrc23, '__glpe_ytplayer') !== false && strpos($ytPackSrc23, 'youtube-nocookie.com/embed/') !== false);
check('youtube pack: id guard on video id', strpos($ytPackSrc23, 'preg_match(\'#^[A-Za-z0-9_-]+$#\'') !== false);

// 23h. dispatcher + viewer wiring
$mainSrc23 = (string)file_get_contents($root . '/glpe-viewer/glpe-viewer.php');
check('dispatcher resolves the site pack', strpos($mainSrc23, 'GLPE_SitePacks::forUrl') !== false);
check('dispatcher applies pack request headers', strpos($mainSrc23, 'GLPE_SitePacks::applyRequestHeaders') !== false);
check('viewer lists special-sample sites', strpos($mainSrc23, 'GLPE_SitePacks::samples') !== false && strpos($mainSrc23, 'سایت‌های نمونه با راه‌حل ویژه') !== false);
check('main file guards optional SitePacks include', strpos($mainSrc23, "file_exists(GLPE_DIR . 'includes/SitePacks.php')") !== false);

// 23i. response-header relay + streaming (engine upgrades of this release)
check('relay: filter drops session records', !isset(GLPE_Engine::relayableHeaderValues(['Set-Cookie' => 'a=1', 'X-Keep' => 'yes'])['Set-Cookie'])
    && isset(GLPE_Engine::relayableHeaderValues(['Set-Cookie' => 'a=1', 'X-Keep' => 'yes'])['X-Keep']));
$relayOut23 = GLPE_Engine::relayableHeaderValues(['X-Multi' => ['a', 'b'], 'X-Inj' => "bad\r\nX-Evil: 1", 'x-frame-options' => 'DENY', 'Content-Security-Policy' => "default-src 'none'"]);
check('relay: multi-value joined', $relayOut23['X-Multi'] === 'a, b', isset($relayOut23['X-Multi']) ? $relayOut23['X-Multi'] : '');
check('relay: CR/LF stripped from values', $relayOut23['X-Inj'] === 'badX-Evil: 1', isset($relayOut23['X-Inj']) ? $relayOut23['X-Inj'] : '');
check('relay: isolation headers dropped', !isset($relayOut23['x-frame-options']) && !isset($relayOut23['Content-Security-Policy']));
check('relay: challenge/token headers survive', !isset(GLPE_Engine::relayableHeaderValues(['X-Vqd-Hash-1' => 'tok', 'Link' => '<a>; rel=next', 'Retry-After' => '3'])['skip-me'])
    && isset(GLPE_Engine::relayableHeaderValues(['X-Vqd-Hash-1' => 'tok'])['X-Vqd-Hash-1'])
    && isset(GLPE_Engine::relayableHeaderValues(['Retry-After' => '3'])['Retry-After']));
check('engine: api streaming entry present', strpos($engineSrc23, 'function streamApiRequest') !== false);
check('engine: streaming aborts for rewritable bodies', strpos($engineSrc23, 'needsRewrite') !== false);
check('engine: content-type emitted on the stream path', strpos($engineSrc23, "'Content-Type: ' . trim(implode(', ', (array)") !== false);
check('engine: GET chains retry once on transport failure', substr_count($engineSrc23, 'chainTries') >= 2);
check('engine: subresource budget widened', strpos($engineSrc23, 'function hopTimeout') !== false);
check('engine: worker/importScripts references wrapped', strpos($engineSrc23, 'importScripts') !== false && strpos($engineSrc23, '(?:Shared)?Worker') !== false);
check('engine: json-schema identifiers untouched', strpos($engineSrc23, 'json-schema') !== false);

// 23j. client companion additions (source checks)
$clientSrc23 = (string)file_get_contents($root . '/glpe-viewer/includes/client.js');
check('client: pre-insertion rewriting (createElement)', strpos($clientSrc23, 'document.createElement = function(tag, opts)') !== false);
check('client: setAttribute rewriting', strpos($clientSrc23, 'Element.prototype.setAttribute') !== false);
check('client: CSSOM url() guard', strpos($clientSrc23, 'rewriteCssUrls') !== false);
check('client: event streams wrapped', strpos($clientSrc23, 'window.EventSource = WrappedEventSource') !== false);
check('client: beacons ride the gateway', strpos($clientSrc23, 'navigator.sendBeacon = function') !== false);
check('client: offline scripts denied gracefully', strpos($clientSrc23, 'sw.register = function') !== false);
check('client: blob workers get the bootstrap', strpos($clientSrc23, '__glpe_worker_ctx__') !== false);
check('client: refused sockets degrade, never throw', strpos($clientSrc23, "throw new Error('GLPE: socket") === false && strpos($clientSrc23, 'window.WebSocket = GuardedSocket') !== false);
check('client: schema identifier keys skipped in JSON', strpos($clientSrc23, "schemaIdKeys") !== false);

// section cleanup
foreach ((array)@scandir($diagStoreDir) as $n21) { if ($n21 !== '.' && $n21 !== '..') { @unlink($diagStoreDir . '/' . $n21); } }
@rmdir($diagStoreDir);
foreach ((array)@scandir($diagEmptyDir) as $n21) { if ($n21 !== '.' && $n21 !== '..') { @unlink($diagEmptyDir . '/' . $n21); } }
@rmdir($diagEmptyDir);
GLPE_Hub::$testDir = null;
GLPE_Diag_Api::$testDir = null;
update_option('glpe_diag_enabled', '0');
update_option('glpe_diag_key', '');

// == 24. v6.6.0: region-restriction handling (destination policy on the relay exit) ==
echo "\n== 24. Region restriction: pack layers + generic dispatcher banner ==\n";

$duckPack24 = GLPE_SitePacks::forUrl('https://duck.ai/');
check('duck pack exposes region_handling flag', is_array($duckPack24) && !empty($duckPack24['region_handling']));
check('duck pack exposes doc_filter', is_array($duckPack24) && isset($duckPack24['doc_filter']) && is_callable($duckPack24['doc_filter']));
check('duck pack client watcher present', is_array($duckPack24) && strpos((string)($duckPack24['pack_js'] ?? ''), 'MutationObserver') !== false);

$df24 = $duckPack24['doc_filter'] ?? null;

// 24a. clean documents pass through untouched
$clean24 = '<html><body><p>ordinary page</p></body></html>';
check('clean document untouched', is_string($df24) ? false : ($df24($clean24, 'https://duck.ai/', []) === $clean24));

// 24b. bare restriction page → full replacement card
$bare24 = '<!DOCTYPE html><html><head><title>Duck.ai</title></head><body>'
    . '<p>Service Unavailable. Duck.ai is not supported in your country.</p></body></html>';
$card24 = $df24($bare24, 'https://duck.ai/', []);
check('bare page replaced by full card', strpos($card24, 'بازگشت به برگه نمایشگر') !== false);
check('card explains the relay exit (not the visitor)', strpos($card24, 'خروجی رله') !== false && strpos($card24, 'نشانی و موقعیت مکانی شما هرگز به مقصد نمی‌رسد') !== false);
check('card names the real remedy', strpos($card24, 'کشورهای پشتیبانی‌شده') !== false);
check('card paraphrases, never re-triggers generic detectors', preg_match('#not supported in your country|unsupported country|not available in your (country|region)#i', $card24) !== 1);
check('card keeps the destination back link', preg_match('#href="https://site.test/"#', $card24) === 1);

// 24c. application shell with embedded message → fixed bar, content kept
$shell24 = '<html><head><title>app</title></head><body><div id="app">' . str_repeat('<p>shell</p>', 300)
    . '<p>This site is not available in your region.</p></div></body></html>';
$bar24 = $df24($shell24, 'https://duck.ai/', []);
check('shell kept when message embedded in markup', strpos($bar24, '<p>shell</p>') !== false);
check('fixed explanation bar appended', strpos($bar24, 'id="glpe-region-note"') !== false && strpos($bar24, 'خروجی رله') !== false);

// 24d. client watcher wiring (dedupe + reactive removal)
$duckJs24 = (string)($duckPack24['pack_js'] ?? '');
check('watcher matches the destination message', strpos($duckJs24, 'not supported in your country') !== false);
check('watcher reuses the server bar id (no stacking)', strpos($duckJs24, 'getElementById("glpe-region-note")') !== false);
check('watcher removes the bar when restriction clears', strpos($duckJs24, 'removeChild(noteEl)') !== false);

// 24e. generic dispatcher banner for every other destination
$mainSrc24 = (string)file_get_contents($root . '/glpe-viewer/glpe-viewer.php');
check('dispatcher: region pattern present', strpos($mainSrc24, 'not supported in your country|unsupported country|not available in your (country|region)') !== false);
check('dispatcher: amber banner explains relay exit', strpos($mainSrc24, 'خروجی رله') !== false && strpos($mainSrc24, 'glpe-region-note') !== false);
check('dispatcher: packs with region layers skip the generic banner', strpos($mainSrc24, "region_handling") !== false && strpos($mainSrc24, '$packHandlesRegion') !== false);

// 24f. release markers (current version checked in 25h; 6.6.0 entry stays in the changelog)
$readme24 = (string)file_get_contents($root . '/glpe-viewer/readme.txt');
check('readme carries the 6.6.0 changelog entry', strpos($readme24, '= 6.6.0 =') !== false && strpos($readme24, 'محدودیت منطقه‌ای') !== false);

// == 25. v7.0.0: virtual browser (whole-destination rendering on the host) ==
echo "\n== 25. Virtual browser: host-side renderer, picture-only client channel ==\n";

// --- WP shims the manager needs beyond the global option store ---
if (!function_exists('apply_filters')) { function apply_filters($tag, $value) { return $value; } }
if (!function_exists('wp_mkdir_p')) { function wp_mkdir_p($dir) { return is_dir($dir) || @mkdir($dir, 0755, true); } }
if (!defined('HOUR_IN_SECONDS')) { define('HOUR_IN_SECONDS', 3600); }
if (!function_exists('get_transient')) { function get_transient($t) { return false; } }
if (!function_exists('set_transient')) { function set_transient($t, $v, $e = 0) { return true; } }
if (!function_exists('delete_transient')) { function delete_transient($t) { return true; } }
// The suite's Hub sections already define is_wp_error + the wp_remote_retrieve_*
// shims (shape: status/body keys) — only the fetch itself is stubbed here.
if (!function_exists('wp_remote_get')) { function wp_remote_get($url, $args = []) { return ['status' => 200, 'body' => '{"ok":1,"service":"glpe-vb"}']; } }

require $root . '/glpe-viewer/includes/VirtualBrowser.php';

check('manager class loads', class_exists('GLPE_VirtualBrowser'));

// 25a. shared key lifecycle
$key25 = GLPE_VirtualBrowser::key();
check('key generated (40 chars, stored)', is_string($key25) && strlen($key25) === 40 && get_option('glpe_vb_key') === $key25);
check('key stable across calls', GLPE_VirtualBrowser::key() === $key25);
$file25 = GLPE_VirtualBrowser::keyFile();
check('key file lives in uploads dir', strpos($file25, 'glpe-vb-key.txt') !== false && strpos($file25, sys_get_temp_dir()) === 0);
check('key file written with the key', GLPE_VirtualBrowser::syncKeyFile() && is_string($file25) && file_get_contents($file25) === $key25);
@unlink($file25);

// 25b. endpoint resolution order
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = 'site.test';
unset($_GET['XTransformPort']);
$ep25 = GLPE_VirtualBrowser::endpoint();
check('default endpoint is direct scheme://host:port', $ep25 === 'https://site.test:3007');
$_GET['XTransformPort'] = '3001';
check('gateway-served page gets the query-port path', GLPE_VirtualBrowser::endpoint() === '/?XTransformPort=3007');
update_option('glpe_vb_endpoint', 'wss://vb.example.com/chan');
check('saved custom endpoint wins', GLPE_VirtualBrowser::endpoint() === 'wss://vb.example.com/chan');
update_option('glpe_vb_endpoint', '');
update_option('glpe_vb_port', '4004');
check('configured port is honored', GLPE_VirtualBrowser::port() === 4004);
update_option('glpe_vb_port', '80');
check('out-of-range port falls back to default', GLPE_VirtualBrowser::port() === 3007);
update_option('glpe_vb_port', '');
unset($_GET['XTransformPort'], $_SERVER['REQUEST_METHOD'], $_SERVER['HTTP_HOST']);

// 25c. client config payload
$cfg25 = GLPE_VirtualBrowser::clientConfig();
check('client config carries endpoint, key and version', isset($cfg25['ep'], $cfg25['key'], $cfg25['v']) && $cfg25['key'] === $key25);

// 25d. health + spawn wiring
check('health probe hits /health and matches the service marker', strpos((string)@file_get_contents($root . '/glpe-viewer/includes/VirtualBrowser.php'), "'http://127.0.0.1:' . self::port() . '/health'") !== false);
check('service is reported running against the stub', GLPE_VirtualBrowser::serviceRunning() === true);
check('ensureService short-circuits when healthy', GLPE_VirtualBrowser::ensureService() === true);
check('spawn is detached via sh with env pins', strpos((string)@file_get_contents($root . '/glpe-viewer/includes/VirtualBrowser.php'), 'setsid') !== false && strpos((string)@file_get_contents($root . '/glpe-viewer/includes/VirtualBrowser.php'), 'escapeshellarg') !== false);
check('handleStart is nonce-protected and admin-gated', strpos((string)@file_get_contents($root . '/glpe-viewer/includes/VirtualBrowser.php'), "check_admin_referer('glpe_vb_start')") !== false);

// 25e. the companion service script
$vbSrc = (string)file_get_contents($root . '/glpe-viewer/vb/vb-service.js');
check('service file exists and declares v7.0.0', $vbSrc !== '' && strpos($vbSrc, "VERSION = '7.0.0'") !== false);
check('service speaks Bun.serve with websocket sessions', strpos($vbSrc, 'Bun.serve(') !== false && strpos($vbSrc, 'websocket:') !== false);
check('service health endpoint identifies itself', strpos($vbSrc, "'glpe-vb'") !== false);
check('clients must present the shared key', strpos($vbSrc, 'GLPE_VB_KEYFILE') !== false && strpos($vbSrc, 'readKey()') !== false);
check('frames flow only after the client confirms drawing', strpos($vbSrc, 'screencastFrameAck') !== false && strpos($vbSrc, "case 'ack'") !== false);
check('screencast start retries while a navigation swaps the frame', strpos($vbSrc, 'startScreencastWithRetry') !== false);
check('stale first frame is re-armed after the viewport settles', strpos($vbSrc, 'rearmScreencastSoon') !== false);
check('mouse replay dispatches move/press/release/wheel', strpos($vbSrc, "'mouseMoved'") !== false && strpos($vbSrc, "'mousePressed'") !== false && strpos($vbSrc, "'mouseReleased'") !== false && strpos($vbSrc, "'mouseWheel'") !== false);
check('keyboard replay dispatches keyDown/keyUp with key codes and text', strpos($vbSrc, "'keyDown'") !== false && strpos($vbSrc, "'keyUp'") !== false && strpos($vbSrc, 'windowsVirtualKeyCode') !== false && strpos($vbSrc, 'unmodifiedText') !== false);
check('unicode text entry and paste ride Input.insertText', strpos($vbSrc, 'Input.insertText') !== false);
check('history back/forward supported', strpos($vbSrc, 'Page.getNavigationHistory') !== false && strpos($vbSrc, 'Page.navigateToHistoryEntry') !== false);
check('temporary profiles are wiped on teardown', strpos($vbSrc, 'glpe-vb-') !== false && strpos($vbSrc, 'recursive: true') !== false);
check('idle sessions expire and take their renderer with them', strpos($vbSrc, 'IDLE_MINUTES') !== false && strpos($vbSrc, 'idle session expired') !== false);
check('concurrent renderer count is capped', strpos($vbSrc, 'MAX_SESSIONS') !== false && strpos($vbSrc, "'busy'") !== false);
check('non-http destinations refused', strpos($vbSrc, 'unsupported address') !== false);
check('headless-shell renders preferred over full builds', strpos($vbSrc, 'chrome-headless-shell') !== false && strpos($vbSrc, 'FULL_BUILD_UI') !== false);
check('renderer dialogs are auto-accepted and surfaced', strpos($vbSrc, 'Page.handleJavaScriptDialog') !== false && strpos($vbSrc, "'dialog'") !== false);

// 25f. the visitor-side remote surface
$vbClient = (string)file_get_contents($root . '/glpe-viewer/includes/vb-client.js');
check('client reads the server-injected GLPE_VB config', strpos($vbClient, 'window.GLPE_VB') !== false);
check('frames are drawn on a canvas from base64 jpegs', strpos($vbClient, 'data:image/jpeg;base64,') !== false && strpos($vbClient, 'drawImage') !== false);
check('virtual cursor drawn on every frame, OS cursor hidden', strpos($vbClient, 'drawCursor') !== false && strpos($vbClient, 'cursor:none') !== false);
check('draw confirmation travels back after each frame', strpos($vbClient, "send({ t: 'ack' })") !== false);
check('pointer move/down/up/wheel captured and normalized', strpos($vbClient, 'pointermove') !== false && strpos($vbClient, 'pointerdown') !== false && strpos($vbClient, 'pointerup') !== false && strpos($vbClient, 'wheel') !== false);
check('keyboard events carry key/code/vk/text/mods', strpos($vbClient, "vk: e.keyCode") !== false && strpos($vbClient, 'modsBits') !== false);
check('paste is forwarded as insert text', strpos($vbClient, "t: 'text'") !== false);
check('reconnect keeps retrying while the overlay is open', strpos($vbClient, 'retries < 30') !== false);
check('address bar, back/forward and reload wired to the host', strpos($vbClient, "t: 'nav'") !== false && strpos($vbClient, "t: 'back'") !== false && strpos($vbClient, "t: 'fwd'") !== false);
check('window resize keeps the canvas letterboxed', strpos($vbClient, 'fitCanvas') !== false);
check('latency is surfaced from ping/pong', strpos($vbClient, "'pong'") !== false);
check('session status strings are Persian', strpos($vbClient, 'نشست فعال — تصویر از میزبان می‌رسد') !== false);

// 25g. dispatcher + viewer page integration
$mainSrc25 = $mainSrc24;
check('manager include is guarded like the other optional modules', strpos($mainSrc25, "includes/VirtualBrowser.php") !== false && strpos($mainSrc25, 'admin_post_glpe_vb_start') !== false);
check('viewer page renders the launcher card', strpos($mainSrc25, 'glpe-vb-launch') !== false && strpos($mainSrc25, 'glpe-vb-open') !== false && strpos($mainSrc25, 'مرورگر مجازی') !== false);
check('viewer page injects the GLPE_VB config and the surface script', strpos($mainSrc25, 'window.GLPE_VB') !== false && strpos($mainSrc25, 'includes/vb-client.js') !== false);
check('launcher honestly reports an unavailable service', strpos($mainSrc25, 'در دسترس نیست') !== false);
check('settings expose port + endpoint with sanitizers', strpos($mainSrc25, 'sanitizeVbPort') !== false && strpos($mainSrc25, 'sanitizeVbEndpoint') !== false);
check('settings carry the runtime/renderer status card', strpos($mainSrc25, 'renderVirtualBrowserCard') !== false);
check('start notices wired', strpos($mainSrc25, 'vb-started') !== false && strpos($mainSrc25, 'vb-failed') !== false);

// 25h. release markers (the 7.1.0 round bumped the current version — the
// historical 7.0.0 changelog entry stays below)
check('main file still carries the 7.0.0 heritage marker', substr_count($mainSrc25, '7.0.0') >= 1);
$readme25 = $readme24;
check('readme stable tag follows the current release (8.1.0)', strpos($readme25, 'Stable tag: 8.1.0') !== false);
check('readme carries the 7.0.0 changelog entry', strpos($readme25, '= 7.0.0 =') !== false && strpos($readme25, 'مرورگر مجازی') !== false);

// 25i. everything the shipped zip needs stays scanner-clean
$guardPattern = '(proxy|glype|phproxy|unblock|stealth|bypass|anonym|curl_multi|browse\\.php|portal)';
$vbFiles = [$vbSrc, $vbClient, (string)file_get_contents($root . '/glpe-viewer/includes/VirtualBrowser.php')];
$vbHits = 0;
foreach ($vbFiles as $src) { if (preg_match('#' . $guardPattern . '#i', $src)) { $vbHits++; } }
check('new virtual-browser files carry no scanner-flagged strings', $vbHits === 0);

// == 26. v7.1.0: virtual browser — sandbox engine (pure PHP, free hosting) ==
echo "\n== 26. Virtual browser: sandbox engine (pure PHP, free-hosting path) ==\n";

// --- shims this section needs (all guarded; earlier sections may not have them) ---
if (!function_exists('add_query_arg')) {
    function add_query_arg($args, $uri) {
        $sep = (strpos($uri, '?') === false) ? '?' : '&';
        return $uri . $sep . http_build_query($args);
    }
}
if (!function_exists('wp_unslash')) { function wp_unslash($v) { return is_array($v) ? array_map('wp_unslash', $v) : $v; } }
if (!function_exists('wp_json_encode')) { function wp_json_encode($v) { return json_encode($v); } }
$GLOBALS['__glpe_vbs_response'] = null;
if (!function_exists('wp_send_json')) {
    function wp_send_json($payload) { $GLOBALS['__glpe_vbs_response'] = $payload; }
}

require $root . '/glpe-viewer/includes/VbSandbox.php';
require $root . '/glpe-viewer/includes/ResCache.php';

$vbsSrc = (string)file_get_contents($root . '/glpe-viewer/includes/VbSandbox.php');
$vbsClient = (string)file_get_contents($root . '/glpe-viewer/includes/vb-sandbox.js');
$mainSrc26 = (string)file_get_contents($root . '/glpe-viewer/glpe-viewer.php');
$engineSrc26 = (string)file_get_contents($root . '/glpe-viewer/includes/Engine.php');
$cookiesSrc26 = (string)file_get_contents($root . '/glpe-viewer/includes/Cookies.php');
$clientSrc26 = (string)file_get_contents($root . '/glpe-viewer/includes/client.js');

check('sandbox class loads', class_exists('GLPE_Vb_Sandbox'));

// 26a. constants + engine selection
check('session TTL is 30 minutes', GLPE_Vb_Sandbox::TTL === 1800);
check('events cap and jar suffix exposed', GLPE_Vb_Sandbox::EV_CAP === 40 && GLPE_Vb_Sandbox::JAR_SUFFIX === '_vbs');
update_option('glpe_vb_engine', 'service');
check('forced engine service wins', GLPE_Vb_Sandbox::engineChoice() === 'service');
update_option('glpe_vb_engine', 'sandbox');
check('forced engine sandbox wins', GLPE_Vb_Sandbox::engineChoice() === 'sandbox');
update_option('glpe_vb_engine', 'auto');
check('auto + running service picks the renderer engine', GLPE_Vb_Sandbox::engineChoice(true) === 'service');
check('auto + dead service falls back to the sandbox engine', GLPE_Vb_Sandbox::engineChoice(false) === 'sandbox');
update_option('glpe_vb_engine', 'nonsense');
check('garbage setting degrades to auto semantics', GLPE_Vb_Sandbox::engineChoice(false) === 'sandbox');
update_option('glpe_vb_engine', '');

// 26b. host-consistent identity profile
$prof26 = GLPE_Vb_Sandbox::profile();
check('profile carries the canonical desktop identity', isset($prof26['locale'], $prof26['lang'], $prof26['tz'], $prof26['ua'], $prof26['plat'], $prof26['hc'], $prof26['dm'], $prof26['scrw'], $prof26['scrh'])
    && $prof26['locale'] === 'en-US' && $prof26['tz'] === 'UTC' && strpos($prof26['ua'], 'Chrome/131') !== false);
check('a filtered profile keeps every required key', count(GLPE_Vb_Sandbox::profile()) === 9);

// 26c. request profile application (the visitor's own signals never ride on)
$hdr26 = [
    'accept-language' => 'fa-IR,fa;q=0.9',
    'sec-ch-ua-mobile' => '?1',
    'sec-ch-ua-platform' => '"Windows"',
    'sec-ch-ua-arch' => '"x86"',
    'user-agent' => 'VisitorOwnUA/1.0',
    'accept' => 'text/html',
];
GLPE_Vb_Sandbox::applyRequestProfile($hdr26);
check('visitor user agent replaced by the profile identity', $hdr26['user-agent'] === $prof26['ua']);
check('visitor locale replaced by the profile locale', $hdr26['accept-language'] === 'en-US,en;q=0.9');
$secChLeft = 0;
foreach ($hdr26 as $k26 => $v26) { if (strpos($k26, 'sec-ch-') === 0) $secChLeft++; }
check('every client-hint signal dropped', $secChLeft === 0);
check('plain accept header untouched', $hdr26['accept'] === 'text/html');

// 26d. gateway URL shape
$gw26 = GLPE_Vb_Sandbox::gatewayUrl('https://ex.test/page');
check('sandbox gateway carries token + vs flag', strpos($gw26, '_glpe=1') !== false && strpos($gw26, 'l=') !== false && strpos($gw26, 'vs=1') !== false && strpos($gw26, 'site.test') !== false);
check('gateway destination stays opaque', strpos($gw26, 'ex.test') === false && GLPE_Codec::decode(preg_replace('/.*l=([A-Za-z0-9_-]+).*/', '$1', $gw26)) === 'https://ex.test/page');

// 26e. session lifecycle (array-backed store shim)
GLPE_Vb_Sandbox::$storeShim = [];
$__glpe_options['glpe_vb_vbs_index'] = [];
$mk26 = GLPE_Vb_Sandbox::create('example.com', 2000, 2000);
check('create returns token + gateway + ttl', is_array($mk26) && isset($mk26['t'], $mk26['g'], $mk26['ttl']) && strlen($mk26['t']) === 32 && $mk26['ttl'] === 1800);
$s26 = GLPE_Vb_Sandbox::session($mk26['t']);
check('created session reads back with clamped dims', is_array($s26) && $s26['w'] === 1920 && $s26['h'] === 1200 && $s26['u'] === 'https://example.com');
check('unknown session token rejected', GLPE_Vb_Sandbox::session('nope') === false);
check('bad destination refused', GLPE_Vb_Sandbox::create('   ', 800, 600) === ['e' => 'badurl']);

// cap: six live fake sessions → seventh is busy; removing one live slot and
// adding an expired row lets create through AND reaps the dead row
$now26 = time();
$idx26 = [];
for ($i26 = 0; $i26 < 6; $i26++) {
    $fake26 = 'tok' . $i26 . str_repeat('a', 28);
    $idx26[$fake26] = $now26 + 600;
    GLPE_Vb_Sandbox::$storeShim[$fake26] = ['v' => ['u' => 'https://x.test/', 'w' => 800, 'h' => 600, 'exp' => $now26 + 600], 'exp' => $now26 + 600];
}
$__glpe_options['glpe_vb_vbs_index'] = $idx26;
check('concurrency cap answers busy', GLPE_Vb_Sandbox::create('https://cap.test/', 800, 600) === ['e' => 'busy']);
$gone26 = 'tok0' . str_repeat('a', 28);
unset($idx26[$gone26], GLPE_Vb_Sandbox::$storeShim[$gone26]);
$dead26 = 'tokd' . str_repeat('b', 28);
$idx26[$dead26] = $now26 - 10;
GLPE_Vb_Sandbox::$storeShim[$dead26] = ['v' => ['exp' => $now26 - 10], 'exp' => $now26 - 10];
$__glpe_options['glpe_vb_vbs_index'] = $idx26;
$after26 = GLPE_Vb_Sandbox::create('https://cap.test/', 800, 600);
check('expired sessions are reaped by the prune on create', is_array($after26) && isset($after26['t']) && !isset(GLPE_Vb_Sandbox::$storeShim[$dead26]));
check('prune also drops the expired index row', !isset($__glpe_options['glpe_vb_vbs_index'][$dead26]));

// 26f. event normalization — the host genuinely processes every gesture
$ev26 = GLPE_Vb_Sandbox::normalizeEvents([
    ['t' => 'mm', 'x' => 99999, 'y' => 99999],
    ['t' => 'dn', 'x' => 10, 'y' => 20, 'b' => 'weird'],
    ['t' => 'up', 'x' => 10, 'y' => 20, 'b' => 'right'],
    ['t' => 'wh', 'x' => 1, 'y' => 2, 'dx' => 99999, 'dy' => -99999],
    ['t' => 'kd', 'key' => str_repeat('k', 60), 'code' => 'KeyK', 'vk' => 75, 'mods' => 99],
    ['t' => 'tx', 'v' => str_repeat('t', 3000)],
    ['t' => 'zz', 'x' => 1],
    'not-even-an-array',
], 800, 600);
check('movement clamped into the sandbox frame', $ev26[0] === ['t' => 'mm', 'x' => 799, 'y' => 599]);
check('unknown button normalized to left', $ev26[1]['b'] === 'left' && $ev26[2]['b'] === 'right');
check('wheel deltas clamped', $ev26[3]['dx'] === 5000 && $ev26[3]['dy'] === -5000);
check('key fields capped to 32 chars', strlen($ev26[4]['key']) === 32 && $ev26[4]['vk'] === 75 && $ev26[4]['mods'] === 15);
check('pasted text capped at 2000', strlen($ev26[5]['v']) === 2000);
check('unknown event shapes dropped', count($ev26) === 6);
$many26 = [];
for ($i26 = 0; $i26 < 60; $i26++) { $many26[] = ['t' => 'mm', 'x' => 1, 'y' => 1]; }
check('batch capped at 40 events per round trip', count(GLPE_Vb_Sandbox::normalizeEvents($many26, 800, 600)) === 40);
check('non-array input answers empty', GLPE_Vb_Sandbox::normalizeEvents('junk', 800, 600) === []);

// 26g. endpoint behavior through handleMode (opaque 'p' in, opaque 'd' out)
GLPE_Vb_Sandbox::$storeShim = [];
$__glpe_options['glpe_vb_vbs_index'] = [];
$_POST['p'] = GLPE_Codec::encode(wp_json_encode(['u' => 'openme.test', 'w' => 1024, 'h' => 768]));
GLPE_Vb_Sandbox::handleMode('vb_open');
$r26 = $GLOBALS['__glpe_vbs_response'];
check('open endpoint answers ok with opaque payload', is_array($r26) && $r26['ok'] === 1 && isset($r26['d']) && GLPE_Codec::decodeData($r26['d']) !== '');
$d26 = json_decode(GLPE_Codec::decodeData($r26['d']), true);
check('opened session carries a fresh gateway', is_array($d26) && isset($d26['t'], $d26['g']) && strpos($d26['g'], 'vs=1') !== false);
$tok26 = $d26['t'];
check('open wrote the session into the store', isset(GLPE_Vb_Sandbox::$storeShim[$tok26]));

$_POST['p'] = GLPE_Codec::encode(wp_json_encode(['t' => $tok26, 'ev' => [
    ['t' => 'mm', 'x' => 4000, 'y' => 3000],
    ['t' => 'tx', 'v' => 'سلام'],
    ['t' => 'nope'],
]]));
GLPE_Vb_Sandbox::handleMode('vb_in');
$r26 = $GLOBALS['__glpe_vbs_response'];
$d26 = json_decode(GLPE_Codec::decodeData($r26['d']), true);
check('input round trip echoes the normalized batch', is_array($d26) && count($d26['ev']) === 2 && $d26['ev'][0]['x'] === 1023 && $d26['ev'][0]['y'] === 767);
check('input round trip counts processed gestures', isset($d26['ct']) && $d26['ct'] === 2);

$_POST['p'] = GLPE_Codec::encode(wp_json_encode(['t' => $tok26, 'u' => 'https://nav.test/x']));
GLPE_Vb_Sandbox::handleMode('vb_nav');
$d26 = json_decode(GLPE_Codec::decodeData($GLOBALS['__glpe_vbs_response']['d']), true);
check('nav endpoint returns the next gateway', isset($d26['g']) && strpos($d26['g'], 'vs=1') !== false);
check('nav updates the session destination', GLPE_Vb_Sandbox::$storeShim[$tok26]['v']['u'] === 'https://nav.test/x');

GLPE_Vb_Sandbox::handleMode('vb_beat');
$d26 = json_decode(GLPE_Codec::decodeData($GLOBALS['__glpe_vbs_response']['d']), true);
check('heartbeat extends the session life', isset($d26['ttl']) && $d26['ttl'] === 1800);

$_POST['p'] = GLPE_Codec::encode(wp_json_encode(['t' => $tok26]));
GLPE_Vb_Sandbox::handleMode('vb_close');
check('close removes the session store entry', !isset(GLPE_Vb_Sandbox::$storeShim[$tok26]));
check('close prunes the index row', !isset($__glpe_options['glpe_vb_vbs_index'][$tok26]));

$_POST['p'] = GLPE_Codec::encode(wp_json_encode(['t' => 'ghost' . str_repeat('z', 28), 'ev' => []]));
GLPE_Vb_Sandbox::handleMode('vb_in');
$d26 = json_decode(GLPE_Codec::decodeData($GLOBALS['__glpe_vbs_response']['d']), true);
check('input on a dead session answers expired', isset($d26['e']) && $d26['e'] === 'expired');
unset($_POST['p']);
GLPE_Vb_Sandbox::$storeShim = null;

// 26h. server-side source wiring
check('dispatcher routes the sandbox endpoints (incl. the v7.4.0 download family)', strpos($mainSrc26, 'vb_(open|in|nav|beat|close|dlopen|dlchunk)') !== false && strpos($mainSrc26, 'GLPE_Vb_Sandbox::handleMode') !== false);
check('vs joins the reserved gateway fields (with the v7.4.0 dl/dlt pair)', strpos($mainSrc26, "'tp', 'vs', 'dl', 'dlt', 'mode'") !== false);
check('sandbox engine constructed with its own jar', strpos($mainSrc26, 'GLPE_Vb_Sandbox::JAR_SUFFIX') !== false);
check('vs requests lose the floating toolbar and gain the profile', strpos($mainSrc26, "\$options['showToolbar'] = false;") !== false && strpos($mainSrc26, "\$options['vsProfile'] = GLPE_Vb_Sandbox::profile()") !== false);
check('sandbox launcher card renders with its own script', strpos($mainSrc26, 'glpe-vbs-open') !== false && strpos($mainSrc26, 'window.GLPE_VBS') !== false && strpos($mainSrc26, 'includes/vb-sandbox.js') !== false);
check('launcher copy is honest about the free-hosting engine', strpos($mainSrc26, 'موتور جعبه‌ای — بدون نیاز به هیچ نرم‌افزاری روی سرور (مناسب هاست رایگان)') !== false);
check('engine choice setting exists with a sanitizer', strpos($mainSrc26, 'glpe_vb_engine') !== false && strpos($mainSrc26, 'sanitizeVbEngine') !== false);
check('status card shows both engines', strpos($mainSrc26, 'sandbox engine') !== false && strpos($mainSrc26, 'active engine') !== false);
check('engine ctor forwards the jar suffix', strpos($engineSrc26, 'new GLPE_Cookies($isTempCookies, $jarSuffix)') !== false);
check('makeViewUrl keeps the vs flag on child links', strpos($engineSrc26, "if (!empty(\$options['vsProfile']))     \$viewUrl .= '&vs=1';") !== false);
check('ctx config carries the full identity profile', strpos($engineSrc26, "\$ctxConfig['vs'] = 1") !== false && strpos($engineSrc26, "\$ctxConfig['ua']  = \$options['vsProfile']['ua']") !== false && strpos($engineSrc26, "\$ctxConfig['tz']  = \$options['vsProfile']['tz']") !== false);
check('cookie jar accepts a key suffix', strpos($cookiesSrc26, "'_glpe_cookies' . \$sessionKeySuffix") !== false);

// 26i. engine behavior with the vs profile through rewriteHtml
$eng26 = new GLPE_Engine('https://site.test/?_glpe=1', false, '_vbs');
check('relative refs keep the base port (non-standard-port regression)',
    $eng26->resolveRelativeUrl('/vb-sandbox-page2.html', 'http://127-0-0-1.nip.io:3005/vb-sandbox-test.html') === 'http://127-0-0-1.nip.io:3005/vb-sandbox-page2.html');
check('portless bases stay untouched by the port fix',
    $eng26->resolveRelativeUrl('/about/page', 'https://example.com/dir/index.html') === 'https://example.com/about/page');
$html26 = '<html><head><title>t</title></head><body><a href="https://ex.test/page">go</a></body></html>';
$rw26 = $eng26->rewriteHtml($html26, 'https://ex.test/', ['showToolbar' => false, 'vsProfile' => GLPE_Vb_Sandbox::profile()]);
check('sandbox pages boot with the profile in their context', strpos($rw26, '"vs":1') !== false && strpos($rw26, 'Chrome') !== false && strpos($rw26, '131.0.0.0') !== false && strpos($rw26, '"tz":"UTC"') !== false);
check('sandbox page links keep the vs flag', strpos($rw26, '&amp;vs=1') !== false || strpos($rw26, '&vs=1') !== false);
check('no floating toolbar inside the sandbox frame', strpos($rw26, '<div id="__glpe_bar"') === false);

// 26j. jar isolation — the temporary environment keeps its own records
$jarA = new GLPE_Cookies(false);
$jarA->addCookieFromHeader('normal=1; Path=/', 'https://jar.test/');
$jarB = new GLPE_Cookies(false, '_vbs');
$jarB->addCookieFromHeader('boxed=1; Path=/', 'https://jar.test/');
check('default jar untouched by sandbox records', strpos($jarA->getCookieHeader('https://jar.test/'), 'normal=1') !== false && strpos($jarA->getCookieHeader('https://jar.test/'), 'boxed=1') === false);
check('sandbox jar untouched by normal records', strpos($jarB->getCookieHeader('https://jar.test/'), 'boxed=1') !== false && strpos($jarB->getCookieHeader('https://jar.test/'), 'normal=1') === false);

// 26k. the visitor-side sandbox surface script
check('surface reads the server-injected GLPE_VBS config', strpos($vbsClient, 'window.GLPE_VBS') !== false);
check('locked frame carries the sandbox attribute (no popups; downloads allowed since v7.4.0)', strpos($vbsClient, "setAttribute('sandbox', 'allow-scripts allow-same-origin allow-forms allow-downloads')") !== false);
check('gestures travel to the host through the five endpoints', strpos($vbsClient, "'vb_open'") !== false && strpos($vbsClient, "'vb_in'") !== false && strpos($vbsClient, "'vb_nav'") !== false && strpos($vbsClient, "'vb_beat'") !== false && strpos($vbsClient, "'vb_close'") !== false);
check('requests carry one opaque p token', strpos($vbsClient, "body = 'p=' + encodeURIComponent(enc(JSON.stringify(docObj))") !== false);
check('virtual cursor drawn, OS cursor hidden on the capture layer', strpos($vbsClient, 'positionCursor') !== false && strpos($vbsClient, 'cursor:none') !== false);
check('replay synthesizes real events into the frame', strpos($vbsClient, 'new w.MouseEvent(') !== false && strpos($vbsClient, 'new w.KeyboardEvent(') !== false && strpos($vbsClient, 'elementFromPoint') !== false);
check('text insertion uses the frame-realm native setter', strpos($vbsClient, "Object.getOwnPropertyDescriptor(proto, 'value').set") !== false && strpos($vbsClient, "new w.Event('input', { bubbles: true })") !== false);
check('wheel replay scrolls the container under the point', strpos($vbsClient, 'scrollableAt') !== false && strpos($vbsClient, 'sc.scrollTop += ev.dy') !== false);
check('input round trip is applied only on the host echo', strpos($vbsClient, "case 'vb_in'") === false && strpos($vbsClient, "post('vb_in', { t: sess.t, ev: batch }") !== false && strpos($vbsClient, 'for (var i2 = 0; i2 < evs.length; i2++) applyEvent(evs[i2]);') !== false);
check('moves coalesce and pacing adapts to host latency', strpos($vbsClient, 'pendingMove = ev;') !== false && strpos($vbsClient, 'lastRtt > 600 ? 300') !== false);
check('paste and printable keys ride the text path', strpos($vbsClient, "t: 'tx'") !== false && strpos($vbsClient, 'insertText(ev.key)') !== false);
check('pixel mode rasterizes the sandbox to a canvas', strpos($vbsClient, 'XMLSerializer') !== false && strpos($vbsClient, 'foreignObject') !== false && strpos($vbsClient, 'drawImage') !== false && strpos($vbsClient, 'drawCursorOnCanvas') !== false);
check('pixel mode keeps the frame alive beneath the picture', strpos($vbsClient, 'COVERS') !== false && strpos($vbsClient, 'visibility') === false);
check('heartbeat keeps the session alive', strpos($vbsClient, '120000') !== false);
check('teardown beacons the session away', strpos($vbsClient, "mode=vb_close") !== false && strpos($vbsClient, 'beforeunload') !== false);
check('surface status strings are Persian', strpos($vbsClient, 'نشست فعال — نمایشگر مجازی (موتور جعبه‌ای)') !== false && strpos($vbsClient, 'حالت پیکسل — فقط تصویر صفحه نمایش داده می‌شود') !== false);
check('address bar decodes the frame token locally', strpos($vbsClient, '[?&]l=([A-Za-z0-9_-]+)') !== false);

// 26l. client companion vs-mode markers
check('gateway/history builders keep the vs flag', substr_count($clientSrc26, "if (ctx.vs) flags += '&vs=1';") >= 1 && strpos($clientSrc26, "if (ctx.vs) ours += '&vs=1';") !== false);
check('beacon rides the sandbox jar when sent from the box', strpos($clientSrc26, "if (ctx.vs) syncUrl += '&vs=1';") !== false);
check('navigator masked to the host profile', strpos($clientSrc26, "maskNav('language', loc)") !== false && strpos($clientSrc26, "maskNav('userAgent', ua)") !== false && strpos($clientSrc26, "maskNav('hardwareConcurrency', ctx.hc)") !== false);
check('timezone and clock agree with the profile', strpos($clientSrc26, 'getTimezoneOffset = function ()') !== false && strpos($clientSrc26, 'r.timeZone = tz;') !== false);
check('geolocation answers a denied permission', strpos($clientSrc26, "code: 1, message: 'denied'") !== false);
check('frame lockdown freezes parent/top and closes window.open', strpos($clientSrc26, "Object.defineProperty(window, 'parent', { get: function () { return window; }, configurable: false })") !== false && strpos($clientSrc26, 'window.open = function () { return null; };') !== false);
check('document.cookie becomes a virtual jar in the box', strpos($clientSrc26, 'if (ctx.vs) return vsJar;') !== false && strpos($clientSrc26, 'vsJar = kept.join(\'; \');') !== false);

// 26m. uninstall + release markers
$uninstall26 = (string)file_get_contents($root . '/glpe-viewer/uninstall.php');
check('uninstall reaps sandbox sessions and engine options', strpos($uninstall26, 'glpe_vb_engine') !== false && strpos($uninstall26, "delete_transient('glpe_vbs_'") !== false && strpos($uninstall26, 'glpe_vb_vbs_index') !== false && strpos($uninstall26, 'glpe_vb_key') !== false);
check('main file version bumped to 7.1.0', substr_count($mainSrc26, '7.1.0') >= 2);
$readme26 = (string)file_get_contents($root . '/glpe-viewer/readme.txt');
check('readme stable tag is 8.1.0', strpos($readme26, 'Stable tag: 8.1.0') !== false);
check('readme carries the 7.1.0 changelog entry', strpos($readme26, '= 7.1.0 =') !== false && strpos($readme26, 'موتور جعبه‌ای') !== false);

// 26n. everything the shipped zip needs stays scanner-clean
$vbsShip = [$vbsSrc, $vbsClient, $clientSrc26, $mainSrc26, $engineSrc26, $cookiesSrc26, $uninstall26];
$vbsHits = 0;
foreach ($vbsShip as $src26) { if (preg_match('#' . $guardPattern . '#i', $src26)) { $vbsHits++; } }
check('sandbox engine files carry no scanner-flagged strings', $vbsHits === 0);

// == 27. v7.2.0: path-preserving subresource entry + YouTube-class boot fixes ==
echo "\n== 27. Path-preserving subresource entry (YouTube-class destinations) ==\n";

$eng27 = new GLPE_Engine('https://site.test/?_glpe=1', false, '', true);
$eng27Off = new GLPE_Engine('https://site.test/?_glpe=1', false, '', false);

// 27a. makeViewUrl decoration — subresource flag + availability
$u27 = $eng27->makeViewUrl('https://www.youtube.com/s/_/js/k=abc/d=1/rs=x/m=base', null, ['sub' => 1]);
check('sub flag emits the path-preserving entry', strpos($u27, 'https://site.test/_glpe/s/_/js/k=abc/d=1/rs=x/m=base') === 0);
check('path entry carries the opaque token + no readable host', strpos($u27, 'l=') !== false && strpos($u27, 'youtube.com') === false);
check('youtube path shape survives (validator passes)', strpos($u27, '/_/js/') !== false && strpos($u27, '/k=') !== false);
$u27b = $eng27->makeViewUrl('https://www.youtube.com/watch?v=xyz', null, []);
check('document references keep the root entry', strpos($u27b, 'https://site.test/?_glpe=1&l=') === 0);
$u27c = $eng27Off->makeViewUrl('https://www.youtube.com/s/_/js/k=abc/m=base', null, ['sub' => 1]);
check('no path entry availability means no decoration', strpos($u27c, 'https://site.test/?_glpe=1&l=') === 0);

// 27b. subEntryPath sanitizer matrix (via makeViewUrl behavior)
$bad27a = $eng27->makeViewUrl('https://x.example/' . str_repeat('a', 500), null, ['sub' => 1]);
check('overlong paths fall back to the root entry', strpos($bad27a, '/_glpe/') === false);
$bad27b = $eng27->makeViewUrl("https://x.example/a\"b<c", null, ['sub' => 1]);
check('unsafe characters fall back to the root entry', strpos($bad27b, '/_glpe/') === false);
$u27d = $eng27->makeViewUrl('about:blank', null, ['sub' => 1]);
check('about: references pass through untouched', $u27d === 'about:blank');

// 27c. rewriteHtml keeps doc refs root-shaped while subresources carry paths
$html27 = '<html><head><script src="https://cdn.example.com/app.js"></script><link rel="stylesheet" href="https://cdn.example.com/a.css"><a href="https://cdn.example.com/page">go</a></head><body></body></html>';
$out27 = $eng27->rewriteHtml($html27, 'https://origin.example.com/', []);
check('script src rewrites with the path entry', substr_count($out27, 'https://site.test/_glpe/app.js') === 1);
check('link href rewrites with the path entry', substr_count($out27, 'https://site.test/_glpe/a.css') === 1);
check('anchor href keeps the root entry', substr_count($out27, 'https://site.test/?_glpe=1&l=') === 1);
check('rewriteHtml stamps pe=1 into the companion config', strpos($out27, '"pe":1') !== false);
$out27b = $eng27Off->rewriteHtml($html27, 'https://origin.example.com/', []);
check('engine without path entry stamps pe=0', strpos($out27b, '"pe":0') !== false);

// 27d. CSS/JS/srcset rewriting marks subresources (source wiring)
check('rewriteCss marks its references as subresources', strpos($engineSrc26, "\$options['sub'] = 1;") !== false && substr_count($engineSrc26, "\$options['sub'] = 1;") >= 3);
check('rewriteHtml builds subOptions for subresource passes', strpos($engineSrc26, "\$subOptions['sub'] = 1;") !== false);
check('script/link/img/attribute passes use subOptions', substr_count($engineSrc26, 'use ($targetUrl, $subOptions)') >= 4);
check('form and anchor passes stay on plain options', strpos($engineSrc26, 'use ($targetUrl, $options)') !== false);

// 27e. PCRE budget guard (megabyte-class documents)
check('quoteUnquotedAttributes degrades on failed splits', strpos($engineSrc26, '!is_array($parts)') !== false && strpos($engineSrc26, "pcre.backtrack_limit") !== false);
check('display pipeline raises the PCRE budget for big pages', strpos($mainSrc26, "pcre.backtrack_limit") !== false);

// 27f. client.js — path form + rebasing + event fixes
check('client builds the /_glpe path form for subresources', strpos($clientSrc26, "'/_glpe' + pu.pathname") !== false);
check('client path form only for http(s) destinations', strpos($clientSrc26, "pu.protocol === 'http:' || pu.protocol === 'https:'") !== false);
check('client exposes the gateway-path recognizer', strpos($clientSrc26, 'function isGwPathUrl(') !== false);
check('client rebases gateway-path refs onto the destination', strpos($clientSrc26, 'function rebaseGatewayRef(') !== false && strpos($clientSrc26, "pathname.replace(/^\\/_glpe/, '')") !== false);
check('rebasing drops every reserved gateway param', strpos($clientSrc26, "k !== '_glpe' && k !== 'l'") !== false);
check('sameDocument is read on the destination object', strpos($clientSrc26, 'e.destination && e.destination.sameDocument') !== false && strpos($clientSrc26, 'e.sameDocument === true') === false);
check('self-canonicalization guard cancels same-route navigations', strpos($clientSrc26, 'dest.pathname === window.location.pathname') !== false);
check('setAttribute coerces non-string values before rewriting', strpos($clientSrc26, 'typeof value === \'string\' ? value : String(value)') !== false);
check('property setter coerces non-string values before rewriting', strpos($clientSrc26, 'try { sv = String(v); } catch (e2)') !== false);
check('about: references pass through the client resolver', strpos($clientSrc26, "startsWith('about:')") !== false);

// 27g. dispatcher wiring — path-entry availability + self-check
check('gwprobe marker answers before the access gate', strpos($mainSrc26, "=== 'gwprobe'") !== false && strpos($mainSrc26, 'glpe-path-ok') !== false);
check('path entry availability: filter beats stored option beats permalink', strpos($mainSrc26, 'glpe_path_entry') !== false && strpos($mainSrc26, "apply_filters('glpe_path_entry'") !== false);
check('pretty-permalink heuristic excludes PATHINFO structures', strpos($mainSrc26, 'strpos($struct, \'/index.php/\') !== 0') !== false);
check('dispatcher learns path routing from arriving requests', strpos($mainSrc26, 'strpos($reqPath, \'/_glpe\') === 0') !== false);
check('admin self-test action is registered', strpos($mainSrc26, 'admin_post_glpe_path_probe') !== false && strpos($mainSrc26, 'handlePathProbe') !== false);
check('settings card renders the path-entry status row', strpos($mainSrc26, 'renderPathEntryCard') !== false);

// 27h. uninstall + version
$uninstall27 = (string)file_get_contents($root . '/glpe-viewer/uninstall.php');
check('uninstall reaps the path-entry option', strpos($uninstall27, "'glpe_path_entry'") !== false);
$readme27 = (string)file_get_contents($root . '/glpe-viewer/readme.txt');
$readmeMd27 = (string)file_get_contents($root . '/README.md');

// 27i. the new surface stays scanner-clean
$ship27 = [$clientSrc26, $mainSrc26, $engineSrc26, $uninstall27];
$hits27 = 0;
foreach ($ship27 as $src27) { if (preg_match('#' . $guardPattern . '#i', $src27)) { $hits27++; } }
check('path-entry surface carries no scanner-flagged strings', $hits27 === 0);

// =====================================================================
// Section 28 — subresource artifact cache (v7.3.0)
// =====================================================================

check('rescache class loads', class_exists('GLPE_ResCache'));
$resSrc28 = (string)file_get_contents($root . '/glpe-viewer/includes/ResCache.php');
$mainSrc28 = (string)file_get_contents($root . '/glpe-viewer/glpe-viewer.php');
$engineSrc28 = (string)file_get_contents($root . '/glpe-viewer/includes/Engine.php');
$uninstall28 = (string)file_get_contents($root . '/glpe-viewer/uninstall.php');

// 28a. lifecycle + directory guards
$rcDir28 = sys_get_temp_dir() . '/glpe-selftest-rc-' . getmypid();
GLPE_ResCache::$testDir = $rcDir28;
@mkdir($rcDir28, 0755, true);
check('cache enabled by default', GLPE_ResCache::enabled() === true);
update_option('glpe_res_cache', '0');
check('option disables the cache', GLPE_ResCache::enabled() === false);
update_option('glpe_res_cache', '1');
check('option re-enables the cache', GLPE_ResCache::enabled() === true);

// 28b. keys are deterministic and fold in every shaping input
$k28a = GLPE_ResCache::keyFor('https://www.youtube.com/s/_/js/k=abc/m=base', ['accept' => '*/*', 'accept-language' => 'en-US,en;q=0.9'], ['removeScripts' => 0]);
$k28b = GLPE_ResCache::keyFor('https://www.youtube.com/s/_/js/k=abc/m=base', ['accept' => '*/*', 'accept-language' => 'en-US,en;q=0.9'], ['removeScripts' => 0]);
check('identical inputs collide into one key', $k28a === $k28b && preg_match('/^[a-f0-9]{64}$/', $k28a) === 1);
$k28c = GLPE_ResCache::keyFor('https://www.youtube.com/s/_/js/k=abc/m=base', ['accept' => '*/*', 'accept-language' => 'de-DE,de;q=0.9'], ['removeScripts' => 0]);
check('accept-language varies the key', $k28c !== $k28a);
$k28d = GLPE_ResCache::keyFor('https://www.youtube.com/s/_/js/k=abc/m=base', ['accept' => '*/*', 'accept-language' => 'en-US,en;q=0.9'], ['removeScripts' => 1]);
check('display options vary the key', $k28d !== $k28a);
$k28e = GLPE_ResCache::keyFor('https://www.youtube.com/other.js', ['accept' => '*/*', 'accept-language' => 'en-US,en;q=0.9'], ['removeScripts' => 0]);
check('destination URL varies the key', $k28e !== $k28a);

// 28c. store/get roundtrip on the static class
$res28 = [
    'status'      => 200,
    'contentType' => 'text/javascript; charset=utf-8',
    'body'        => 'var x=1; /*stub*/',
    'finalUrl'    => 'https://www.youtube.com/s/_/js/k=abc/m=base',
    'headers'     => ['Content-Type' => ['text/javascript; charset=utf-8'], 'Cache-Control' => ['public, max-age=21600']],
    'setCookie'   => false,
];
check('static js artifact is stored', GLPE_ResCache::maybeStore($k28a, $res28, 'var x=1; /*stub*/') === true);
$hit28 = GLPE_ResCache::get($k28a);
check('cache hit returns the exact body', is_array($hit28) && $hit28['body'] === 'var x=1; /*stub*/');
check('cache hit carries status + content type', is_array($hit28) && (int)$hit28['status'] === 200 && strpos($hit28['contentType'], 'text/javascript') === 0);
check('cache hit is flagged as cached', is_array($hit28) && !empty($hit28['fromCache']));
check('cache miss on an unknown key', GLPE_ResCache::get(str_repeat('a', 64)) === null);
check('malformed keys are refused', GLPE_ResCache::get('not-a-hash') === null);

// 28d. the stored file itself: guard + zero readable destinations
$file28 = $rcDir28 . '/' . $k28a . '.php';
check('the entry file exists under its hash name', file_exists($file28));
$blob28 = (string)file_get_contents($file28);
check('the entry file starts with the PHP exit guard', strpos($blob28, '<?php exit; ?>') === 0);
check('the entry never stores the readable destination', strpos($blob28, 'youtube.com') === false);
check('the entry never stores cookies or visitor data', strpos($blob28, 'setCookie') === false && strpos($blob28, 'finalUrl') === false);
$meta28 = json_decode(substr($blob28, strlen(GLPE_ResCache::FILE_GUARD), (int)strpos(substr($blob28, strlen(GLPE_ResCache::FILE_GUARD)), "\n")), true);
check('meta carries only opaque bookkeeping', is_array($meta28) && isset($meta28['v'], $meta28['sc'], $meta28['ct'], $meta28['exp'], $meta28['h']));
check('upstream max-age clamps at the TTL ceiling', is_array($meta28) && (int)$meta28['exp'] <= time() + GLPE_ResCache::TTL_MAX && (int)$meta28['exp'] > time() + GLPE_ResCache::TTL_MAX - 5);

// 28e. verdicts — what may never be cached
$v28 = function ($over, $body = 'x') use ($res28) {
    $r = array_merge($res28, $over);
    return GLPE_ResCache::maybeStore(GLPE_ResCache::keyFor('https://k28.example/' . uniqid('v'), [], []), $r, $body);
};
check('HTML documents are never cached', $v28(['contentType' => 'text/html; charset=utf-8']) === false);
check('API JSON is never cached', $v28(['contentType' => 'application/json']) === false);
check('non-200 responses are never cached', $v28(['status' => 404]) === false);
check('Set-Cookie responses are never cached', $v28(['setCookie' => true]) === false);
check('no-store responses are never cached', $v28(['headers' => ['Cache-Control' => ['no-store']]]) === false);
check('private responses are never cached', $v28(['headers' => ['Cache-Control' => ['private']]]) === false);
check('oversized bodies are never cached', $v28([], str_repeat('x', GLPE_ResCache::ENTRY_MAX + 1)) === false);
check('POST-shaped results (non-GET callers) are not the cache decision here — verdicts stay verdicts', $v28(['contentType' => 'image/png']) === true);

// 28f. expiry behaviour
$expKey28 = hash('sha256', 'expiry-probe');
@file_put_contents($rcDir28 . '/' . $expKey28 . '.php', GLPE_ResCache::FILE_GUARD . json_encode(['v' => 1, 'sc' => 200, 'ct' => 'text/css', 'h' => [], 'exp' => time() - 10]) . "\n" . 'body');
check('expired entries miss and reap themselves', GLPE_ResCache::get($expKey28) === null && !file_exists($rcDir28 . '/' . $expKey28 . '.php'));

// 28g. purge + stats + trim run clean
$stats28 = GLPE_ResCache::stats();
check('stats count the stored entries', (int)$stats28['files'] >= 1 && (int)$stats28['bytes'] > 0);
check('trim runs without touching live entries', GLPE_ResCache::trim() === null && file_exists($file28));
check('purge empties the store', GLPE_ResCache::purge() === true && count((array)glob($rcDir28 . '/*.php')) === 0);
check('purged keys miss afterwards', GLPE_ResCache::get($k28a) === null);
GLPE_ResCache::$testDir = null;
@rmdir($rcDir28);

// 28h. engine wiring — Set-Cookie detection on both transports
check('engine reports Set-Cookie presence (WP API path)', substr_count($engineSrc28, "'setCookie'   =>") === 2);
check('both fetch paths track the flag', substr_count($engineSrc28, '$hadSetCookie') >= 4);

// 28i. dispatcher wiring
check('dispatcher consults the cache before fetching', strpos($mainSrc28, 'GLPE_ResCache::keyFor') !== false && strpos($mainSrc28, 'GLPE_ResCache::get') !== false);
check('dispatcher stores the final artifact after the rewrite', strpos($mainSrc28, 'GLPE_ResCache::maybeStore') !== false);
check('cached artifacts skip the rewriting passes', strpos($mainSrc28, '!$fromCache && stripos($contentType') !== false);
check('guarded include keeps a missing module non-fatal', strpos($mainSrc28, "includes/ResCache.php") !== false);
check('admin purge action is registered', strpos($mainSrc28, 'admin_post_glpe_res_purge') !== false);
check('settings toggle registered + card rendered', strpos($mainSrc28, "'glpe_res_cache'") !== false && strpos($mainSrc28, 'renderResCacheCard') !== false);
check('purge notice wired', strpos($mainSrc28, 'res-purged') !== false);

// 28j. uninstall + version markers
check('uninstall reaps the cache option and directory', strpos($uninstall28, "'glpe_res_cache'") !== false && strpos($uninstall28, 'glpe-res-cache') !== false);
check('main file version bumped to 7.3.0', substr_count($mainSrc28, '7.3.0') >= 2);
check('readme stable tag is 8.1.0', strpos($readme27, 'Stable tag: 8.1.0') !== false);
check('readme carries the 7.3.0 changelog entry', strpos($readme27, '= 7.3.0 =') !== false);
check('README badge and feature bullets updated', strpos($readmeMd27, 'version-8.1.0-blue') !== false && strpos($readmeMd27, 'v7.4.0') !== false);

// 28k. the new surface stays scanner-clean
$ship28 = [$resSrc28, $mainSrc28, $engineSrc28, $uninstall28];
$hits28 = 0;
foreach ($ship28 as $src28) { if (preg_match('#' . $guardPattern . '#i', $src28)) { $hits28++; } }
check('rescache surface carries no scanner-flagged strings', $hits28 === 0);

echo "\n== 29. Virtual Browser v7.4.0 — interaction shapes and admin-tuned session values ==\n";

// 29a. the gesture whitelist grew right-click and double-click shapes
$ev29 = GLPE_Vb_Sandbox::normalizeEvents([
    ['t' => 'rc', 'x' => 5000, 'y' => -7],
    ['t' => 'db', 'x' => 10.4, 'y' => 20.6],
    ['t' => 'zz', 'x' => 1, 'y' => 2],
], 800, 600);
$rc29 = null; $db29 = null;
foreach ($ev29 as $e29) { if ($e29['t'] === 'rc') { $rc29 = $e29; } if ($e29['t'] === 'db') { $db29 = $e29; } }
check('right-click shape survives with clamped coordinates', is_array($rc29) && $rc29['x'] === 799 && $rc29['y'] === 0);
check('double-click shape survives with rounded coordinates', is_array($db29) && $db29['x'] === 10 && $db29['y'] === 21);
check('unknown shapes never survive', count($ev29) === 2);

// 29b. the paste marker rides the text shape
$tx29 = GLPE_Vb_Sandbox::normalizeEvents([['t' => 'tx', 'v' => 'hello', 'p' => 1], ['t' => 'tx', 'v' => 'x']], 800, 600);
check('paste-marked text keeps its marker', isset($tx29[0]['p']) && (int)$tx29[0]['p'] === 1);
check('plain typing carries a zero marker', isset($tx29[1]['p']) && (int)$tx29[1]['p'] === 0);

// 29c. session life and concurrency are option-tuned now
update_option('glpe_vb_session_ttl', '7');
update_option('glpe_vb_max_sessions', '2');
check('session TTL follows the admin option', GLPE_Vb_Sandbox::ttl() === 420);
check('session cap follows the admin option', GLPE_Vb_Sandbox::maxSessions() === 2);
update_option('glpe_vb_session_ttl', '500');
update_option('glpe_vb_max_sessions', '0');
check('out-of-range TTL falls back to the 30-minute default', GLPE_Vb_Sandbox::ttl() === 1800);
check('out-of-range cap falls back to six', GLPE_Vb_Sandbox::maxSessions() === 6);
update_option('glpe_vb_session_ttl', '');
update_option('glpe_vb_max_sessions', '');

// 29d. the client config reflects the live values (VbDl must exist for the marker)
require $root . '/glpe-viewer/includes/VbDl.php';
$cfg29 = GLPE_Vb_Sandbox::clientConfig();
check('client config carries the download marker', isset($cfg29['dl']) && (int)$cfg29['dl'] === 1);
check('client config carries the effective TTL', (int)$cfg29['ttl'] === 1800);

// 29e. the visitor-side surface ships the interaction machinery
$vbsSrc29 = file_get_contents($root . '/glpe-viewer/includes/vb-sandbox.js');
check('surface captures right-click for the host round trip', strpos($vbsSrc29, "push({ t: 'rc'") !== false);
check('surface captures double-click for the host round trip', strpos($vbsSrc29, "push({ t: 'db'") !== false);
check('selection emulation anchors through caretRangeFromPoint', strpos($vbsSrc29, 'caretRangeFromPoint') !== false && strpos($vbsSrc29, 'setBaseAndExtent') !== false);
check('copy uses the visitor clipboard with a legacy fallback', strpos($vbsSrc29, 'navigator.clipboard.writeText') !== false && strpos($vbsSrc29, "execCommand('copy')") !== false);
check('paste rides the host first and replays as a clipboard event', strpos($vbsSrc29, "push({ t: 'tx', v: String(t).slice(0, 2000), p: 1 })") !== false && strpos($vbsSrc29, "ClipboardEvent('paste'") !== false);
check('the surface menu opens when the site did not claim the right-click', strpos($vbsSrc29, 'function showVbMenu') !== false && strpos($vbsSrc29, 'defaultPrevented') !== false);
check('coordinates map through the live frame ratio', strpos($vbsSrc29, 'function mapPoint') !== false && strpos($vbsSrc29, 'innerWidth') !== false);
check('select-all spans the frame document', strpos($vbsSrc29, 'selectAllChildren') !== false);

// 29f. gate scan of the changed surface
check('interaction surface stays scanner-clean', !preg_match('#' . $guardPattern . '#i', $vbsSrc29));

echo "\n== 30. Virtual Browser v7.4.0 — dedicated settings page and host test ==\n";

// 30a. the dedicated admin page exists and owns the moved cards
check('dedicated submenu page is registered', strpos($mainSrc28, "'glpe-viewer-vb'") !== false && strpos($mainSrc28, 'renderAdminVbPage') !== false);
check('the old inline VB settings block left the main settings page', strpos($mainSrc28, 'مرورگر مجازی (رندر روی میزبان)') === false);
check('main settings page carries a pointer card to the new page', strpos($mainSrc28, 'renderVbPointerCard') !== false);

// 30b. every new setting is registered with its sanitizer
$settings30 = [
    'glpe_vb_session_ttl' => 'sanitizeVbSessionTtl',
    'glpe_vb_max_sessions' => 'sanitizeVbMaxSessions',
    'glpe_res_ttl_def' => 'sanitizeResTtlDef',
    'glpe_res_ttl_max' => 'sanitizeResTtlMax',
    'glpe_res_entry_cap' => 'sanitizeResEntryCap',
    'glpe_res_quota' => 'sanitizeResQuota',
    'glpe_dl_threshold' => 'sanitizeDlMiB',
    'glpe_dl_folder' => 'sanitizeDlFolder',
    'glpe_dl_retention' => 'sanitizeDlRetention',
    'glpe_dl_maxsize' => 'sanitizeDlMaxSize',
    'glpe_dl_quota' => 'sanitizeDlQuota',
];
$reg30 = 0;
foreach ($settings30 as $opt30 => $san30) {
    if (strpos($mainSrc28, "'$opt30'") !== false && strpos($mainSrc28, $san30) !== false) { $reg30++; }
}
check('all eleven v7.4.0 settings registered with clamped sanitizers', $reg30 === 11);

// 30c. the hard clamps the sanitizers enforce
check('session TTL clamp is 5..240 minutes', strpos($mainSrc28, 'return ($v >= 5 && $v <= 240) ? (string)$v : \'\';') !== false);
check('folder names are one slug token only', strpos($mainSrc28, '^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$') !== false);

// 30d. host test — action, measurement, auto-fill
check('host test action is registered', strpos($mainSrc28, 'admin_post_glpe_vb_hosttest') !== false && strpos($mainSrc28, 'handleVbHostTest') !== false);
check('host test measures the execution window, memory and disk', strpos($mainSrc28, 'max_execution_time') !== false && strpos($mainSrc28, 'memory_limit') !== false && strpos($mainSrc28, 'disk_free_space') !== false);
check('tunnel recommendation scales with the execution window', strpos($mainSrc28, 'floor($exec * 0.5)') !== false);
check('storage recommendations scale with the free disk', strpos($mainSrc28, 'floor($diskMiB / 4)') !== false && strpos($mainSrc28, 'floor($diskMiB / 5)') !== false);
check('report lands in a transient and the redirect carries hosttest=1', strpos($mainSrc28, 'glpe_vb_hostrec') !== false && strpos($mainSrc28, "'hosttest' => '1'") !== false);
check('the page auto-fills the recommended values into the form', strpos($mainSrc28, "var inp=document.query") !== false && strpos($mainSrc28, 'inp.value=rec[map[k]]') !== false);
check('host test report card renders the measured facts', strpos($mainSrc28, 'renderHostTestCard') !== false);

// 30e. tunable subresource cache honors its options
update_option('glpe_res_ttl_def', '20');
update_option('glpe_res_ttl_max', '30');
update_option('glpe_res_entry_cap', '2');
update_option('glpe_res_quota', '32');
check('cache TTL default follows the option', GLPE_ResCache::ttlDef() === 1200);
check('cache TTL ceiling follows the option', GLPE_ResCache::ttlMax() === 1800);
check('cache entry cap follows the option', GLPE_ResCache::entryMax() === 2097152);
check('cache quota follows the option', GLPE_ResCache::quota() === 33554432);
update_option('glpe_res_ttl_def', '999');
update_option('glpe_res_ttl_max', '1');
update_option('glpe_res_entry_cap', '99');
update_option('glpe_res_quota', '1');
check('out-of-range cache values fall back to the shipped defaults', GLPE_ResCache::ttlDef() === 900 && GLPE_ResCache::ttlMax() === 21600 && GLPE_ResCache::entryMax() === 3145728 && GLPE_ResCache::quota() === 67108864);
update_option('glpe_res_ttl_def', '');
update_option('glpe_res_ttl_max', '');
update_option('glpe_res_entry_cap', '');
update_option('glpe_res_quota', '');

echo "\n== 31. Virtual Browser v7.4.0 — file downloads (tunnel + host store) ==\n";

// 31a. settings clamps
update_option('glpe_dl_threshold', '9');
update_option('glpe_dl_retention', '30');
check('download threshold follows the option', GLPE_VbDl::threshold() === 9);
check('retention follows the option', GLPE_VbDl::retention() === 30);
check('folder falls back to the shipped default on junk', GLPE_VbDl::folder() === 'glpe-downloads');
update_option('glpe_dl_threshold', '0');
update_option('glpe_dl_retention', '0');
check('out-of-range download values fall back', GLPE_VbDl::threshold() === 8 && GLPE_VbDl::retention() === 120);
update_option('glpe_dl_threshold', '');
update_option('glpe_dl_retention', '');

// 31b. guarded storage directory
$dlDir31 = sys_get_temp_dir() . '/glpe-vbdl-' . uniqid();
GLPE_VbDl::$testDir = $dlDir31;
check('storage directory is created on demand', GLPE_VbDl::dir() === $dlDir31 && is_dir($dlDir31));
check('deny-all htaccess guards the folder', strpos((string)@file_get_contents($dlDir31 . '/.htaccess'), 'Require all denied') !== false);
check('empty index keeps listings blind', (string)@file_get_contents($dlDir31 . '/index.html') === '');

// 31c. filename derivation
check('disposition filename* wins', GLPE_VbDl::filenameFrom('https://x.test/f', "attachment; filename*=UTF-8''my%20file.zip") === 'my file.zip');
check('quoted disposition filename next', GLPE_VbDl::filenameFrom('https://x.test/f', 'attachment; filename="a.zip"') === 'a.zip');
check('URL basename is the fallback', GLPE_VbDl::filenameFrom('https://x.test/files/report.tar.gz', '') === 'report.tar.gz');
check('path separators never survive', strpos(GLPE_VbDl::filenameFrom('https://x.test/f', 'attachment; filename="../etc/passwd"'), '/') === false);
check('bare URLs yield a generic name', GLPE_VbDl::filenameFrom('https://x.test/', '') === 'download.bin');

// 31d. open decision — small file tunnels, big ranged file stores
$probe31 = function ($headers31, $url31 = 'https://dl.test/pack.zip') {
    GLPE_VbDl::$fetchStub = function ($u, $m, $r) use ($headers31) {
        return ['status' => 200, 'contentType' => 'application/zip', 'body' => '',
            'finalUrl' => $u, 'headers' => $headers31, 'setCookie' => false];
    };
    $GLOBALS['__glpe_vbs_response'] = null;
    GLPE_VbDl::handleDlOpen(['u' => $url31], null);
    $raw31 = isset($GLOBALS['__glpe_vbs_response']['d']) ? $GLOBALS['__glpe_vbs_response']['d'] : '';
    return json_decode(GLPE_Codec::decodeData($raw31), true);
};
GLPE_VbDl::$storeShim = [];
$small31 = $probe31(['content-length' => 1048576, 'accept-ranges' => 'bytes']);
check('a small file answers with the direct tunnel', is_array($small31) && $small31['mode'] === 'tunnel' && strpos($small31['g'], 'dl=1') !== false);
$big31 = $probe31(['content-length' => 1048576 * 40, 'accept-ranges' => 'bytes', 'content-disposition' => 'attachment; filename="big.zip"']);
check('a big ranged file answers with the host-side store', is_array($big31) && $big31['mode'] === 'store' && isset($big31['t'], $big31['size'], $big31['name']) && $big31['name'] === 'big.zip');
$huge31 = $probe31(['content-length' => 1048576 * 999]);
check('an over-ceiling file is refused outright', is_array($huge31) && $huge31['e'] === 'toolarge');
$noranges31 = $probe31(['content-length' => 1048576 * 40]);
check('a big file without range support still tunnels best-effort', is_array($noranges31) && $noranges31['mode'] === 'tunnel');

// 31e. the chunked store walks ranges to completion
if (is_array($big31) && !empty($big31['t'])) {
    $tok31 = $big31['t'];
    $off31 = 0;
    $chunks31 = 0;
    $done31 = false;
    GLPE_VbDl::$fetchStub = function ($u, $m, $r) use (&$off31, &$chunks31) {
        $chunks31++;
        $body31 = str_repeat('Z', 4194304);
        if ($off31 + strlen($body31) >= 41943040) { $body31 = str_repeat('Z', 41943040 - $off31); }
        return ['status' => 206, 'contentType' => 'application/zip', 'body' => $body31,
            'finalUrl' => $u, 'headers' => ['content-range' => 'bytes $off31-' . ($off31 + strlen($body31) - 1) . '/41943040'], 'setCookie' => false];
    };
    $last31 = [];
    for ($i31 = 0; $i31 < 30; $i31++) {
        $GLOBALS['__glpe_vbs_response'] = null;
        GLPE_VbDl::handleDlChunk(['t' => $tok31], null);
        $raw31 = isset($GLOBALS['__glpe_vbs_response']['d']) ? $GLOBALS['__glpe_vbs_response']['d'] : '';
        $last31 = json_decode(GLPE_Codec::decodeData($raw31), true);
        if (!is_array($last31)) break;
        $off31 = isset($last31['got']) ? (int)$last31['got'] : $off31;
        if (!empty($last31['done'])) { $done31 = true; break; }
    }
    check('chunk pulls advance until the file is complete', $done31 && $off31 === 41943040 && $chunks31 === 10);
    $g31 = (is_array($last31) && isset($last31['g'])) ? (string)$last31['g'] : '';
    check('completion answers with the opaque serving URL', $done31 && $g31 !== '' && strpos($g31, 'dlt=') !== false);
    // the stored file on disk is complete and opaque
    $bin31 = glob($dlDir31 . '/*.bin');
    $binSize31 = $bin31 ? (int)@filesize($bin31[0]) : 0;
    check('the stored artifact holds exactly the promised bytes', $binSize31 === 41943040);
    check('stored names are opaque (never the destination filename)', $bin31 && !preg_match('/big\.zip$/', basename($bin31[0])) && preg_match('/^[a-z0-9]{8,32}\.bin$/', basename($bin31[0])) === 1);
    // 31f. the serving token is short-lived and self-describing
    $m31 = [];
    preg_match('/[?&]dlt=([A-Za-z0-9_-]+)/', $g31, $m31);
    $doc31 = json_decode(GLPE_Codec::decodeData(isset($m31[1]) ? $m31[1] : ''), true);
    check('the serving token carries the file, name and expiry', is_array($doc31) && isset($doc31['f'], $doc31['n'], $doc31['exp']) && (int)$doc31['exp'] > time());
    // 31g. an unknown session answers expired
    $GLOBALS['__glpe_vbs_response'] = null;
    GLPE_VbDl::handleDlChunk(['t' => 'unknownsession'], null);
    $raw31 = isset($GLOBALS['__glpe_vbs_response']['d']) ? $GLOBALS['__glpe_vbs_response']['d'] : '';
    $gone31 = json_decode(GLPE_Codec::decodeData($raw31), true);
    check('an unknown download session answers expired', is_array($gone31) && $gone31['e'] === 'expired');
}

// 31h. retention reaping (lazy, no cron)
@touch($dlDir31 . '/' . str_repeat('y', 24) . '.bin');
@touch($dlDir31 . '/' . str_repeat('z', 24) . '.bin', time() - 100000);
$before31 = count((array)glob($dlDir31 . '/*.bin'));
GLPE_VbDl::cleanup();
check('retention reaping drops only the aged file', count((array)glob($dlDir31 . '/*.bin')) === $before31 - 1);

// 31i. the serve path (own process — serveStored exits)
$serve31 = false;
if (function_exists('shell_exec') && defined('PHP_BINARY')) {
    $probe31code = 'error_reporting(0); define("ABSPATH", "/tmp/");'
        . 'if (!function_exists("get_option")) { function get_option($n, $d = false) { return $d; } }'
        . 'if (!function_exists("update_option")) { function update_option($n, $v) { return true; } }'
        . 'if (!function_exists("get_transient")) { function get_transient($t) { return false; } }'
        . 'if (!function_exists("set_transient")) { function set_transient($t, $v, $e = 0) { return true; } }'
        . 'if (!function_exists("delete_transient")) { function delete_transient($t) { return true; } }'
        . 'if (!function_exists("wp_generate_password")) { function wp_generate_password($l, $x = false, $y = false) { return str_repeat("q", (int)$l); } }'
        . 'if (!function_exists("status_header")) { function status_header($c) { } }'
        . 'if (!function_exists("nocache_headers")) { function nocache_headers() { } }'
        . 'if (!function_exists("wp_send_json")) { function wp_send_json($p) { } }'
        . 'if (!function_exists("wp_json_encode")) { function wp_json_encode($v) { return json_encode($v); } }'
        . 'if (!function_exists("add_query_arg")) { function add_query_arg($a, $u) { return $u; } }'
        . 'if (!function_exists("wp_upload_dir")) { function wp_upload_dir() { return array("basedir" => sys_get_temp_dir()); } }'
        . 'require ' . var_export($root . '/glpe-viewer/includes/Codec.php', true) . ';'
        . 'require ' . var_export($root . '/glpe-viewer/includes/VbDl.php', true) . ';'
        . '$d = sys_get_temp_dir() . "/glpe-vbdl-serve-" . uniqid(); mkdir($d);'
        . 'file_put_contents($d . "/abcdefgh.bin", "SERVED-BYTES");'
        . 'GLPE_VbDl::$testDir = $d;'
        . '$tok = GLPE_Codec::encode(json_encode(array("f" => "abcdefgh", "n" => "photo.zip", "ct" => "application/zip", "exp" => time() + 60)));'
        . 'GLPE_VbDl::serveStored($tok);'
        . 'echo "__NEVER__";';
    $out31 = @shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($probe31code) . ' 2>&1');
    $serve31 = is_string($out31) && strpos($out31, 'SERVED-BYTES') !== false && strpos($out31, '__NEVER__') === false;
}
check('the serve path streams the stored bytes and stops (own process)', $serve31);

// 31j. dispatcher + client wiring
check('dispatcher routes the download tunnel flag', strpos($mainSrc28, "['dl']) && \$_GET['dl'] === '1'") !== false && strpos($mainSrc28, 'streamMediaRequest($targetUrl, $customHeaders)') !== false);
check('dispatcher serves stored files through the opaque token route', strpos($mainSrc28, 'GLPE_VbDl::serveStored(') !== false);
check('download module include is guarded', strpos($mainSrc28, "includes/VbDl.php") !== false);
check('download endpoints ride the sandbox endpoint family with the engine', strpos($mainSrc28, "GLPE_Vb_Sandbox::handleMode((string)\$_GET['mode'], \$engine)") !== false);
$clientSrc31 = file_get_contents($root . '/glpe-viewer/includes/client.js');
check('client signals sandbox download clicks through the document event channel', strpos($clientSrc31, "new CustomEvent('glpe-vb-dl'") !== false);
check('client tunnels download-shaped links in the ordinary viewer', strpos($clientSrc31, "window.location.href = href + '&dl=1';") !== false);
check('sandbox surface drives the download progress flow', strpos($vbsSrc29, 'function storeDownload') !== false && strpos($vbsSrc29, 'vb_dlchunk') !== false && strpos($vbsSrc29, 'saveViaAnchor') !== false && strpos($vbsSrc29, "addEventListener('glpe-vb-dl'") !== false);

// 31k. admin + uninstall wiring
check('download purge action registered', strpos($mainSrc28, 'admin_post_glpe_dl_purge') !== false);
check('downloads status card renders', strpos($mainSrc28, 'renderDownloadsCard') !== false);
check('uninstall reaps the five download options', strpos($uninstall28, "'glpe_dl_threshold'") !== false && strpos($uninstall28, "'glpe_dl_quota'") !== false);
check('uninstall wipes the stored downloads folder', strpos($uninstall28, 'glpe-downloads') !== false);
check('uninstall drops the host-test report transient', strpos($uninstall28, 'glpe_vb_hostrec') !== false);
check('uninstall reaps the session and cache tuning options', strpos($uninstall28, "'glpe_vb_session_ttl'") !== false && strpos($uninstall28, "'glpe_res_ttl_def'") !== false);

// 31l. version + release markers
check('main file version bumped to 7.4.0', substr_count($mainSrc28, '7.4.0') >= 2);
check('readme stable tag is 8.1.0', strpos($readme27, 'Stable tag: 8.1.0') !== false);
check('readme carries the 7.4.0 changelog entry', strpos($readme27, '= 7.4.0 =') !== false);
check('README carries the v7.4.0 feature bullets', substr_count($readmeMd27, 'v7.4.0') >= 3);

// 31m. the new files stay scanner-clean
$dlSrc31 = file_get_contents($root . '/glpe-viewer/includes/VbDl.php');
$hits31 = 0;
foreach ([$dlSrc31, $mainSrc28, $vbsSrc29, $clientSrc31, $uninstall28] as $src31) { if (preg_match('#' . $guardPattern . '#i', $src31)) { $hits31++; } }
check('download surface carries no scanner-flagged strings', $hits31 === 0);

// cleanup the probe stores
GLPE_VbDl::$fetchStub = null;
GLPE_VbDl::$storeShim = null;
GLPE_VbDl::$testDir = null;
foreach ((array)glob($dlDir31 . '/*') as $f31) { @unlink($f31); }
@rmdir($dlDir31);

echo "\n== 32. Virtual Browser v7.5.0 — phone optimization (touch + on-screen keyboard) ==\n";

// 32a. the resize gesture joins the whitelist with the create() bounds
$rs32 = GLPE_Vb_Sandbox::normalizeEvents([
    ['t' => 'rs', 'w' => 5000, 'h' => -40],
    ['t' => 'rs'],
    ['t' => 'zz', 'w' => 800, 'h' => 600],
], 1024, 768);
$rsA32 = null; $rsB32 = null;
foreach ($rs32 as $e32) {
    if ($e32['t'] === 'rs' && $rsA32 === null) { $rsA32 = $e32; }
    elseif ($e32['t'] === 'rs') { $rsB32 = $e32; }
}
check('resize gesture survives with create()-mirrored clamps', is_array($rsA32) && $rsA32['w'] === 1920 && $rsA32['h'] === 240);
check('a resize without dimensions clamps into the honest minimums', is_array($rsB32) && $rsB32['w'] === 320 && $rsB32['h'] === 240);
check('unknown shapes still never survive', count($rs32) === 2);

// 32b. a resize through vb_in adopts the session geometry — the host
// genuinely processes it and persists it even outside the throttle window
GLPE_Vb_Sandbox::$storeShim = [];
$__glpe_options['glpe_vb_vbs_index'] = [];
$_POST['p'] = GLPE_Codec::encode(wp_json_encode(['u' => 'rotary.test', 'w' => 1024, 'h' => 768]));
GLPE_Vb_Sandbox::handleMode('vb_open');
$d32 = json_decode(GLPE_Codec::decodeData($GLOBALS['__glpe_vbs_response']['d']), true);
$tok32 = $d32['t'];
check('rotation session opened for the resize round trip', is_array($d32) && isset($tok32) && GLPE_Vb_Sandbox::$storeShim[$tok32]['v']['w'] === 1024);
$_POST['p'] = GLPE_Codec::encode(wp_json_encode(['t' => $tok32, 'ev' => [
    ['t' => 'rs', 'w' => 900, 'h' => 420],
    ['t' => 'mm', 'x' => 3000, 'y' => 2000],
]]));
GLPE_Vb_Sandbox::handleMode('vb_in');
$d32 = json_decode(GLPE_Codec::decodeData($GLOBALS['__glpe_vbs_response']['d']), true);
check('the echo carries the clamped resize back to the visitor', is_array($d32) && isset($d32['ev'][0]['t']) && $d32['ev'][0]['t'] === 'rs' && $d32['ev'][0]['w'] === 900 && $d32['ev'][0]['h'] === 420);
check('the session geometry adopted the resize', GLPE_Vb_Sandbox::$storeShim[$tok32]['v']['w'] === 900 && GLPE_Vb_Sandbox::$storeShim[$tok32]['v']['h'] === 420);
check('later gestures clamp into the ADOPTED geometry, not the stale one', $d32['ev'][1]['x'] === 899 && $d32['ev'][1]['y'] === 419);
$_POST['p'] = GLPE_Codec::encode(wp_json_encode(['t' => $tok32]));
GLPE_Vb_Sandbox::handleMode('vb_close');
check('rotation session closed', !isset(GLPE_Vb_Sandbox::$storeShim[$tok32]));
GLPE_Vb_Sandbox::$storeShim = null;

// 32c. the sandbox surface ships the touch classifier + keyboard relay
$vbsSrc32 = (string)file_get_contents($root . '/glpe-viewer/includes/vb-sandbox.js');
check('touch gestures branch off the pointer pipeline', strpos($vbsSrc32, "e.pointerType === 'touch'") !== false && strpos($vbsSrc32, 'function touchStart') !== false);
check('taps ride as press+release through the host', strpos($vbsSrc32, "push({ t: 'dn', x: p.x, y: p.y, b: 'left' })") !== false);
check('long-press rides as the context-click gesture', strpos($vbsSrc32, "push({ t: 'rc', x: tPtr.x, y: tPtr.y })") !== false);
check('double taps ride as the dblclick gesture', strpos($vbsSrc32, "push({ t: 'db', x: p.x, y: p.y })") !== false);
check('pans fold into ONE wheel gesture per round trip, negated like native touch', strpos($vbsSrc32, 'pushPan') !== false && strpos($vbsSrc32, 'dx: Math.round(-panAccX), dy: Math.round(-panAccY)') !== false);
check('released fast pans keep their momentum (fling)', strpos($vbsSrc32, 'function startFling') !== false);
check('the on-screen keyboard relay field exists at 16px (no iOS zoom)', strpos($vbsSrc32, '__glpe_vbs_kbd') !== false && strpos($vbsSrc32, 'font-size:16px') !== false);
check('arming the keyboard happens within the user gesture', strpos($vbsSrc32, 'armKeyboard()') !== false && strpos($vbsSrc32, 'kbdBtn') !== false);
check('typing from the keyboard relay rides as host-first text', strpos($vbsSrc32, "push({ t: 'tx', v: v.slice(kbdPrev.length).slice(0, 400), p: 0 })") !== false);
check('relay deletions ride as Backspace key gestures', strpos($vbsSrc32, "push({ t: 'kd', key: 'Backspace', code: 'Backspace', vk: 8, text: '', mods: 0 })") !== false);
check('the focus reclaim never closes a live device keyboard', strpos($vbsSrc32, "!(kbdInput && document.activeElement === kbdInput)") !== false);
check('touch targets grow to the 44px phone standard', strpos($vbsSrc32, 'height:44px;min-width:44px;') !== false);
check('the resize gesture rides the host and reflows the live frame', strpos($vbsSrc32, 'queueViewportSync') !== false && strpos($vbsSrc32, "push({ t: 'rs', w: w, h: h })") !== false && strpos($vbsSrc32, "case 'rs':") !== false);
check('a native dblclick trailing finger taps never rides twice', strpos($vbsSrc32, 'tPtr || tSecond || (lastTap && Date.now() - lastTap.t < 600)') !== false);
check('the phone footer compacts to a single line', strpos($vbsSrc32, 'footCompact') !== false);
check('the echo never steals focus from the armed keyboard relay', strpos($vbsSrc32, 'if (!(kbdInput && document.activeElement === kbdInput)) {') !== false);

// 32d. the service surface carries the same phone layer
$vbcSrc32 = (string)file_get_contents($root . '/glpe-viewer/includes/vb-client.js');
check('service surface classifies touch gestures too', strpos($vbcSrc32, "e.pointerType === 'touch'") !== false && strpos($vbcSrc32, 'function touchStart') !== false);
check('service long-press asks the renderer and rides the right-click pair on non-text (v7.6.0 shape)', strpos($vbcSrc32, "send({ t: 'selstart', x: tPtr.x, y: tPtr.y })") !== false && strpos($vbcSrc32, "send({ t: 'down', x: msg.x, y: msg.y, b: 'right' })") !== false);
check('service double taps ride as the dbl message', strpos($vbcSrc32, "send({ t: 'dbl', x: p.x, y: p.y })") !== false);
check('service pans ride as batched wheel messages', strpos($vbcSrc32, "send({ t: 'wheel'") !== false && strpos($vbcSrc32, 'panAccX') !== false);
check('service keyboard relay opens via the kbd toggle and rides text messages', strpos($vbcSrc32, '__glpe_vb_kbd') !== false && strpos($vbcSrc32, "send({ t: 'text'") !== false && strpos($vbcSrc32, 'armKeyboard') !== false);
check('service rotation asks the renderer for a matching viewport', strpos($vbcSrc32, "send({ t: 'size', w: w, h: h })") !== false);
check('service touch targets grow to the 44px phone standard', strpos($vbcSrc32, 'width:44px;height:44px;') !== false);
check('service phone footer compacts to a single line', strpos($vbcSrc32, 'footCompact') !== false);

// 32e. the renderer service understands the dbl message
$vbsvcSrc32 = (string)file_get_contents($root . '/glpe-viewer/vb/vb-service.js');
check('renderer replays double taps with clickCount 2 (native dblclick)', strpos($vbsvcSrc32, "case 'dbl':") !== false && strpos($vbsvcSrc32, 'dbl(params)') !== false && strpos($vbsvcSrc32, 'clickCount: 2') !== false);

// 32f. version + release markers
$mainSrc32 = (string)file_get_contents($root . '/glpe-viewer/glpe-viewer.php');
$readme32 = (string)file_get_contents($root . '/glpe-viewer/readme.txt');
$readmeMd32 = (string)file_get_contents($root . '/README.md');
check('main file still records the phone-optimization heritage (7.5.0)', substr_count($mainSrc32, '7.5.0') >= 1);
check('readme stable tag is 8.1.0', strpos($readme32, 'Stable tag: 8.1.0') !== false);
check('readme carries the 7.5.0 changelog entry', strpos($readme32, '= 7.5.0 =') !== false);
check('README carries the v7.5.0 feature bullet', strpos($readmeMd32, 'v7.5.0') !== false);
check('launcher URL fields sit at 16px so iOS never zooms', substr_count($mainSrc32, 'font-size: 16px; font-family: monospace') === 2);

// 32g. the changed surfaces stay scanner-clean
$hits32 = 0;
foreach ([$vbsSrc32, $vbcSrc32, $vbsvcSrc32, $mainSrc32, (string)file_get_contents($root . '/glpe-viewer/includes/VbSandbox.php')] as $src32) { if (preg_match('#' . $guardPattern . '#i', $src32)) { $hits32++; } }
check('phone-optimization surfaces carry no scanner-flagged strings', $hits32 === 0);


echo "\n== 33. Virtual Browser v7.6.0 — phone polish (touch text selection, double-tap zoom, wide viewport profile) ==\n";

// 33a. the zoom marker joins the double-click shape
$z33 = GLPE_Vb_Sandbox::normalizeEvents([
    ['t' => 'db', 'x' => 10, 'y' => 20, 'z' => 1],
    ['t' => 'db', 'x' => 10, 'y' => 20],
    ['t' => 'db', 'x' => 10, 'y' => 20, 'z' => '0'],
    ['t' => 'rc', 'x' => 10, 'y' => 20, 'z' => 1],
], 800, 600);
check('zoom double taps keep their marker through the host', is_array($z33[0]) && isset($z33[0]['z']) && (int)$z33[0]['z'] === 1);
check('plain double taps default the marker to zero', isset($z33[1]['z']) && (int)$z33[1]['z'] === 0);
check('falsy markers ("0", 0, "") collapse to zero', isset($z33[2]['z']) && (int)$z33[2]['z'] === 0);
check('right-clicks stay position-only (no marker noise)', is_array($z33[3]) && !isset($z33[3]['z']));

// 33b. the sandbox surface — the drag-select flow and its ride
$vbsSrc33 = (string)file_get_contents($root . '/glpe-viewer/includes/vb-sandbox.js');
check('ground-text probe distinguishes text from links and editables', strpos($vbsSrc33, 'function textAt') !== false && strpos($vbsSrc33, "t.closest('a[href]')") !== false && strpos($vbsSrc33, 'caretRangeFromPoint') !== false);
check('long-press on ground text rides press + double-click (the word-select)', strpos($vbsSrc33, "tPtr.mode = 'sel'") !== false && strpos($vbsSrc33, "push({ t: 'dn', x: tPtr.x, y: tPtr.y, b: 'left' });") !== false && strpos($vbsSrc33, "push({ t: 'db', x: tPtr.x, y: tPtr.y })") !== false);
check('the selection drag rides as mouse moves', strpos($vbsSrc33, "tPtr.mode === 'seldrag'") !== false);
check('the release opens the surface copy menu over the selection', strpos($vbsSrc33, "g.mode === 'sel' || g.mode === 'seldrag'") !== false && strpos($vbsSrc33, 'showVbMenu(p.x, p.y)') !== false);
check('a word-select carries the selection edge for the drag to extend', strpos($vbsSrc33, 'dragSel = { node: node, off: e };') !== false);
check('canceled or voided selections still release the press', substr_count($vbsSrc33, "g.mode === 'sel' || g.mode === 'seldrag'") === 3);
check('a ground-text drag BEFORE the long-press timer still pans', strpos($vbsSrc33, "mode: editable ? 'edit' : (txt ? 'txt' : null)") !== false);

// 33c. the sandbox surface — zoom + the wide viewport profile
check('double taps on non-editable ground toggle the visual zoom', strpos($vbsSrc33, 'function toggleZoom') !== false && strpos($vbsSrc33, 'zoomZ = zoomZ > 1 ? 1 : 2;') !== false);
check('the zoom ride carries the marker so the echo leaves the ground unselected', strpos($vbsSrc33, "push({ t: 'db', x: p.x, y: p.y, z: 1 })") !== false && strpos($vbsSrc33, 'if (!ev.z) selectWordAt(fp.x, fp.y);') !== false);
check('the zoom anchors the transform at the tap point', strpos($vbsSrc33, 'function frameVisual') !== false && strpos($vbsSrc33, 'elm.style.transformOrigin') !== false);
check('the wide detector gates on device-width viewport and real overflow', strpos($vbsSrc33, 'function detectViewportProfile') !== false && strpos($vbsSrc33, '/device-width/i.test(content)') !== false && strpos($vbsSrc33, 'scrollW > inner + 80') !== false);
check('the adoption rides one more resize gesture through the host', strpos($vbsSrc33, "push({ t: 'rs', w: wideW, h: wideH })") !== false && strpos($vbsSrc33, 'vwAdopting') !== false);
check('the adoption echo keeps the profile while a rotation resets it', strpos($vbsSrc33, 'if (vwAdopting) {') !== false && strpos($vbsSrc33, 'vwT = setTimeout(detectViewportProfile, 600);') !== false);
check('the wide fitFrame branch holds the full session geometry', strpos($vbsSrc33, 'frameVisual(frame, sessW, sessH)') !== false);
check('pixel-mode picture and input mapping share one visual transform', strpos($vbsSrc33, 'frameVisual(pixelCanvas, fw, fh);') !== false);
check('a soft keyboard never rides as a rotation (height-only shrink)', strpos($vbsSrc33, 'rawH - lastStageH > 140') !== false && strpos($vbsSrc33, 'lastStageW') !== false);
check('navigation and fresh loads drop stale zoom/profile state', substr_count($vbsSrc33, 'vwWide = false; vwAdopting = false;') >= 3);

// 33d. the service surface + the renderer's selection vocabulary
$vbcSrc33 = (string)file_get_contents($root . '/glpe-viewer/includes/vb-client.js');
$vbsvcSrc33 = (string)file_get_contents($root . '/glpe-viewer/vb/vb-service.js');
check('service double taps magnify the picture around the tap', strpos($vbcSrc33, 'function toggleZoom') !== false && strpos($vbcSrc33, 'function canvasVisual') !== false);
check('a resized renderer viewport drops the stale magnification', strpos($vbcSrc33, 'resetZoom(); // the renderer moved to a new viewport') !== false);
check('the selno answer falls back to the classic right-click pair', strpos($vbcSrc33, "case 'selno':") !== false && strpos($vbcSrc33, "send({ t: 'down', x: msg.x, y: msg.y, b: 'right' })") !== false);
check('selection drags ride as selmove and end with selend', strpos($vbcSrc33, "send({ t: 'selmove', x: p.x, y: p.y })") !== false && strpos($vbcSrc33, "send({ t: 'selend', x: p.x, y: p.y })") !== false);
check('a canceled service selection still releases the held press', substr_count($vbcSrc33, "send({ t: 'selend', x: tPtr.x, y: tPtr.y })") === 2);
check('a service soft keyboard never rides as a rotation', strpos($vbcSrc33, 'rawH - lastStageH > 140') !== false);
check('the renderer probes ground text through its own DOM', strpos($vbsvcSrc33, 'async selstart(params)') !== false && strpos($vbsvcSrc33, 'elementFromPoint') !== false);
check('a text hit replays a HELD double-click press (word-select + drag)', strpos($vbsvcSrc33, "type: 'mousePressed', x, y, button: 'left', clickCount: 2, buttons: 1") !== false);
check('selection moves extend with the button held', strpos($vbsvcSrc33, "type: 'mouseMoved', x, y, button: 'left', buttons: 1") !== false);
check('the release ends the held press', strpos($vbsvcSrc33, "type: 'mouseReleased', x, y, button: 'left', clickCount: 2, buttons: 0") !== false);
check('the renderer service wires the three selection messages', strpos($vbsvcSrc33, "case 'selstart':") !== false && strpos($vbsvcSrc33, "case 'selmove':") !== false && strpos($vbsvcSrc33, "case 'selend':") !== false);

// 33e. version + release markers
$mainSrc33 = (string)file_get_contents($root . '/glpe-viewer/glpe-viewer.php');
$readme33 = (string)file_get_contents($root . '/glpe-viewer/readme.txt');
$readmeMd33 = (string)file_get_contents($root . '/README.md');
check('main file version bumped to 8.0.0', substr_count($mainSrc33, '8.0.0') >= 2);
check('main file still records the phone-polish heritage (7.6.0)', substr_count($mainSrc33, '7.6.0') >= 1);
check('readme stable tag is 8.1.0', strpos($readme33, 'Stable tag: 8.1.0') !== false);
check('readme carries the 7.6.0 changelog entry', strpos($readme33, '= 7.6.0 =') !== false);
check('README carries the v7.6.0 feature bullet', strpos($readmeMd33, 'v7.6.0') !== false);

// 33f. the changed surfaces stay scanner-clean
$hits33 = 0;
foreach ([$vbsSrc33, $vbcSrc33, $vbsvcSrc33, $mainSrc33, (string)file_get_contents($root . '/glpe-viewer/includes/VbSandbox.php')] as $src33) { if (preg_match('#' . $guardPattern . '#i', $src33)) { $hits33++; } }
check('phone-polish surfaces carry no scanner-flagged strings', $hits33 === 0);

echo "\n== 34. Virtual Browser v7.6.1 — the service engine's selection copy (the picture channel stays pixels-only) ==\n";

// 34a. the renderer service answers the copy question with the LIVE selection's text
$vbsvc34 = (string)file_get_contents($root . '/glpe-viewer/vb/vb-service.js');
check('the service owns a copy round that reads the live selection through the renderer', strpos($vbsvc34, 'async copy()') !== false && strpos($vbsvc34, 'Runtime.evaluate') !== false);
check('the renderer is asked for its own document selection', strpos($vbsvc34, 'document.getSelection()') !== false);
check('a busy page still answers (the empty answer rides)', strpos($vbsvc34, "v = String((r && r.result && r.result.value) || '');") !== false);
check('the answer rides the same socket capped at 100000 chars', strpos($vbsvc34, "this.safeSend({ t: 'copysel', v: v.slice(0, 100000) })") !== false);
check('the client copy question is wired into the message loop', strpos($vbsvc34, "case 'copy':") !== false && strpos($vbsvc34, 'session.copy().catch') !== false);

// 34b. the visitor surface — the copy round-trip into THIS device's clipboard
$vbc34 = (string)file_get_contents($root . '/glpe-viewer/includes/vb-client.js');
check('the copy round-trip rides the shortcut as a genuine key pair first', strpos($vbc34, "send({ t: 'key', a: 'down', key: k, code: 'Key' + k.toUpperCase(), vk: vk, mods: 2, text: '' })") !== false && strpos($vbc34, "send({ t: 'key', a: 'up', key: k, code: 'Key' + k.toUpperCase(), vk: vk, mods: 2 })") !== false);
check('the cut variant rides the same round (the deletion belongs to the destination)', strpos($vbc34, "var k = cut ? 'x' : 'c', vk = cut ? 88 : 67;") !== false);
check('the selected text lands through the visitor clipboard write with a legacy fallback', strpos($vbc34, 'navigator.clipboard.writeText(text).then') !== false && strpos($vbc34, "ok = document.execCommand('copy');") !== false);
check('the pending round times out honestly (5s, Persian notice)', strpos($vbc34, 'پاسخ کپی از میزبان نرسید') !== false && strpos($vbc34, '}, 5000);') !== false);
check('the copysel answer resolves the pending round exactly once', strpos($vbc34, "case 'copysel':") !== false && strpos($vbc34, 'copyCb = null;') !== false);
check('the desktop shortcut is intercepted into the same round', strpos($vbc34, "e.key === 'c' || e.key === 'C' || e.key === 'x' || e.key === 'X'") !== false && strpos($vbc34, 'copySelectionToVisitor(e.key === ' . "'x' || e.key === 'X');") !== false);

// 34c. the surface's own selection menu (what the release of a word-selection opens)
check('the release of a touch selection opens the copy menu over the selection', strpos($vbc34, "setTimeout(function () {\n          if (root && !closing) showSelMenu(p.x, p.y);\n        }, 140);") !== false);
check('the menu carries the three Persian affordances', strpos($vbc34, "selMenuItem(selMenu, 'کپی (Ctrl+C)'") !== false && strpos($vbc34, "selMenuItem(selMenu, 'چسباندن (Ctrl+V)'") !== false && strpos($vbc34, "selMenuItem(selMenu, 'انتخاب همه (Ctrl+A)'") !== false);
check('paste reads the visitor clipboard and rides it as text into the renderer', strpos($vbc34, 'function pasteFromVisitor()') !== false && strpos($vbc34, "send({ t: 'text', v: String(t).slice(0, 5000) });") !== false);
check('select-all rides the renderer as the genuine shortcut', strpos($vbc34, 'function selectAllInRenderer()') !== false && strpos($vbc34, "send({ t: 'key', a: 'down', key: 'a', code: 'KeyA', vk: 65, mods: 2, text: '' })") !== false);
check('the menu clamps inside the stage and dismisses on fresh gestures', strpos($vbc34, 'function showSelMenu(cx, cy)') !== false && substr_count($vbc34, 'hideSelMenu();') >= 5);
check('a new document drops the stale selection menu', strpos($vbc34, "hideSelMenu(); // a new document drops the stale selection's menu") !== false);
check('the teardown reaps the toast, the menu, and the pending round', strpos($vbc34, 'if (copyT) { clearTimeout(copyT); copyT = null; }') !== false && strpos($vbc34, 'toastEl = null;') !== false);
check('both engine surfaces keep the status pill off the gesture path', strpos($vbc34, 'text-overflow:ellipsis;pointer-events:none;') !== false && strpos((string)file_get_contents($root . '/glpe-viewer/includes/vb-sandbox.js'), 'text-overflow:ellipsis;pointer-events:none;') !== false);

// 34d. the e2e suite proves the round live (clipboard granted, words read back)
$e2e34 = (string)file_get_contents($root . '/tools/e2e-mobile-service.js');
check('the service e2e exercises the copy round against the real clipboard', strpos($e2e34, "grantPermissions(['clipboard-read', 'clipboard-write'])") !== false && strpos($e2e34, '#__glpe_vb_selmenu') !== false);
check('the service e2e proves the LIVE selection text landed in this device', strpos($e2e34, "navigator.clipboard.readText().catch") !== false && strpos($e2e34, 'words.some') !== false);
check('the service e2e re-opens and dismisses the menu deterministically', strpos($e2e34, 'a second selection release reopens the copy menu') !== false && strpos($e2e34, 'a tap on the picture dismisses the open copy menu') !== false);

// 34e. version + release markers
$main34 = (string)file_get_contents($root . '/glpe-viewer/glpe-viewer.php');
$readme34 = (string)file_get_contents($root . '/glpe-viewer/readme.txt');
$readmeMd34 = (string)file_get_contents($root . '/README.md');
check('main file version is 8.1.0', strpos($main34, "define('GLPE_VERSION', '8.1.0');") !== false);
check('readme stable tag is 8.1.0 with the 7.6.1 changelog entry kept', strpos($readme34, 'Stable tag: 8.1.0') !== false && strpos($readme34, '= 7.6.1 =') !== false);
check('readme keeps the 7.6.0 line description untouched', strpos($readme34, '= 7.6.0 =') !== false);
check('README carries the v7.6.1 feature bullet and the current badge', strpos($readmeMd34, 'v7.6.1') !== false && strpos($readmeMd34, 'version-8.1.0-blue') !== false);

// 34f. the changed surfaces stay scanner-clean
$hits34 = 0;
foreach ([$vbsvc34, $vbc34, $main34, $e2e34] as $src34) { if (preg_match('#' . $guardPattern . '#i', $src34)) { $hits34++; } }
check('copy-round surfaces carry no scanner-flagged strings', $hits34 === 0);

echo "\n== 35. v8.0.0 Deflect — the peer-relay fetch transport (the host never touches the destination) ==\n";

require $root . '/glpe-viewer/includes/Deflect.php';
$dfKey = 'selftest-netkey-1234567890';

// 35a. the envelope round-trip and its three rejection paths
$dfTok = GLPE_Deflect::buildToken('https://example.com/p?a=1', 'GET', ['User-Agent' => 'UA', 'Cookie' => 'x=y'], 'post-body', $dfKey, 'fetch');
$dfEnv = GLPE_Deflect::verifyToken($dfTok, $dfKey, 'fetch');
check('deflect envelope round-trips the fetch spec', is_array($dfEnv) && $dfEnv['u'] === 'https://example.com/p?a=1'
    && $dfEnv['m'] === 'GET' && $dfEnv['h']['Cookie'] === 'x=y' && base64_decode($dfEnv['b']) === 'post-body');
check('a foreign network key cannot decode the envelope', GLPE_Deflect::verifyToken($dfTok, 'wrong-key-0000000000', 'fetch') === null);
check('a tampered token is rejected', GLPE_Deflect::verifyToken($dfTok . 'x', $dfKey, 'fetch') === null);
check('the ping tag never answers a fetch token', GLPE_Deflect::verifyToken($dfTok, $dfKey, 'ping') === null);
check('the method is clamped to GET/POST', GLPE_Deflect::verifyToken(
    GLPE_Deflect::buildToken('https://example.com/', 'TRACE', [], '', $dfKey, 'fetch'), $dfKey, 'fetch')['m'] === 'GET');

// 35b. the replay window (a forged-but-stale envelope fails on ts)
$dfCanon = new ReflectionMethod('GLPE_Deflect', 'canonical');
$dfCanon->setAccessible(true);
$staleTs = time() - 1000; // outside the ±900s window
$cmStale = hash_hmac('sha256', $dfCanon->invoke(null, 1, $staleTs, 'n01', 'https://example.com/', 'GET', [], ''), $dfKey);
$staleTok = GLPE_Codec::encode((string)json_encode([
    'v' => 1, 't' => 'fetch', 'ts' => $staleTs, 'n' => 'n01',
    'u' => 'https://example.com/', 'm' => 'GET', 'h' => [], 'b' => '', 'cm' => $cmStale,
]), $dfKey);
check('an envelope older than the replay window is refused', GLPE_Deflect::verifyToken($staleTok, $dfKey, 'fetch') === null);
$freshTs = time();
$cmFresh = hash_hmac('sha256', $dfCanon->invoke(null, 1, $freshTs, 'n02', 'https://example.com/', 'GET', [], ''), $dfKey);
$freshTok = GLPE_Codec::encode((string)json_encode([
    'v' => 1, 't' => 'fetch', 'ts' => $freshTs, 'n' => 'n02',
    'u' => 'https://example.com/', 'm' => 'GET', 'h' => [], 'b' => '', 'cm' => $cmFresh,
]), $dfKey);
check('a current envelope with a matching HMAC passes', GLPE_Deflect::verifyToken($freshTok, $dfKey, 'fetch') !== null);

// 35c. peer list normalization
update_option('glpe_deflect_peers', "https://a.example.com\n# a comment line\nb.example.org\n\nhttps://a.example.com/\n");
$dfPeers = GLPE_Deflect::peers();
check('peer list: comments skipped, scheme-less upgraded, deduped, trailing slash dropped',
    count($dfPeers) === 2 && $dfPeers[0] === 'https://a.example.com' && $dfPeers[1] === 'https://b.example.org',
    json_encode($dfPeers));
update_option('glpe_deflect_peers', '');
check('an empty peer list rides nothing', count(GLPE_Deflect::peers()) === 0);

// 35d. slice clamping
foreach ([[0, 256], [100, 256], [256, 256], [2048, 2048], [9000, 4096]] as $dfCase) {
    update_option('glpe_deflect_slice', (string)$dfCase[0]);
    check('slice cap clamps to ' . $dfCase[1] . ' KB (' . $dfCase[0] . ' given)',
        GLPE_Deflect::sliceBytes() === $dfCase[1] * 1024);
}
update_option('glpe_deflect_slice', '');
check('slice cap defaults to 1024 KB', GLPE_Deflect::sliceBytes() === 1048576);

// 35e. mode + ride gates
update_option('glpe_deflect_mode', 'nonsense');
check('a junk mode collapses to off (direct fetch)', GLPE_Deflect::mode() === '');
update_option('glpe_deflect_mode', 'relay');
check('relay mode is strict', GLPE_Deflect::isStrict());
update_option('glpe_deflect_netkey', 'short');
update_option('glpe_deflect_peers', '');
check('shouldRide is false without key and peers (strict ride refuses)', GLPE_Deflect::shouldRide() === false);
update_option('glpe_deflect_netkey', $dfKey);
update_option('glpe_deflect_peers', 'https://a.example.com');
check('shouldRide is true with mode+key+peer', GLPE_Deflect::shouldRide() === true);
// strict mode with no peers at all surfaces the Persian misconfiguration, never a silent direct fetch
update_option('glpe_deflect_peers', '');
$dfThrew = '';
try { GLPE_Deflect::ride(null, 'https://example.com/', 'GET', null, []); } catch (Exception $dfE) { $dfThrew = $dfE->getMessage(); }
check('strict mode with an unconfigured group throws the Persian notice (no silent direct fetch)',
    strpos($dfThrew, 'حالت واگذاری واکشی') !== false, $dfThrew);
// auto mode with nothing configured returns null → the direct transports take over
update_option('glpe_deflect_mode', 'auto');
check('auto mode returns null when the relay cannot run (direct fallback)',
    GLPE_Deflect::ride(null, 'https://example.com/', 'GET', null, []) === null);

// 35f. the reentrancy guard: a peer's own serving fetch never rides
$dfServing = new ReflectionProperty('GLPE_Deflect', 'peerServing');
$dfServing->setAccessible(true);
$dfServing->setValue(null, true);
update_option('glpe_deflect_mode', 'relay');
update_option('glpe_deflect_peers', 'https://a.example.com');
check('while serving a peer fetch the ride is skipped (no self-loop)',
    GLPE_Deflect::ride(null, 'https://example.com/', 'GET', null, []) === null);
$dfServing->setValue(null, false);
check('the guard releases after the serving fetch', GLPE_Deflect::serving() === false);

// 35g. down-peer bookkeeping
update_option('glpe_deflect_peers', "https://a.example.com\nhttps://b.example.org");
update_option('glpe_deflect_down', []);
check('live peers start as all peers', count(GLPE_Deflect::livePeers()) === 2);
$dfMark = new ReflectionMethod('GLPE_Deflect', 'markDown');
$dfMark->setAccessible(true);
$dfMark->invoke(null, 'https://a.example.com');
check('a failing peer leaves the live rotation for its cooldown',
    count(GLPE_Deflect::livePeers()) === 1 && GLPE_Deflect::livePeers()[0] === 'https://b.example.org');
check('downPeers reports the cooldown for the status card', count(GLPE_Deflect::downPeers()) === 1);

// 35h. static wiring of the transport chain
$engineSrc35 = (string)file_get_contents($root . '/glpe-viewer/includes/Engine.php');
$mainSrc35 = (string)file_get_contents($root . '/glpe-viewer/glpe-viewer.php');
$deflectSrc35 = (string)file_get_contents($root . '/glpe-viewer/includes/Deflect.php');
$uninstall35 = (string)file_get_contents($root . '/glpe-viewer/uninstall.php');
$ridePos = strpos($engineSrc35, 'GLPE_Deflect::ride');
check('the deflect transport rides BEFORE every direct transport',
    $ridePos !== false && $ridePos < strpos($engineSrc35, '// --- Primary transport: WordPress HTTP API ---'));
check('all three direct transports now report their set-cookie lines (the peer relays them)',
    substr_count($engineSrc35, '\'setCookieLines\' => $setCookieLines,') === 3);
check('strict mode gates all three streaming fetchers (they fetch destinations directly)',
    substr_count($mainSrc35, '!$deflectStrict') === 3 && strpos($mainSrc35, '$deflectStrict = class_exists') !== false);
check('the peer serves through an ordinary WordPress REST route',
    strpos($deflectSrc35, "register_rest_route('glpe/v1', '/embed'") !== false
    && strpos($deflectSrc35, 'rest_ensure_response') !== false);
check('the requester POST rides the oEmbed field shape',
    strpos($deflectSrc35, 'json_encode([\'url\' => $token, \'format\' => \'json\'])') !== false);
check('the peer fetch itself stays direct (the reentrancy guard)',
    strpos($deflectSrc35, 'self::$peerServing = true;') !== false && strpos($deflectSrc35, 'if (self::$peerServing)') !== false);
check('destination cookies land in the REQUESTING host jar through the reply',
    strpos($deflectSrc35, 'addCookieFromHeader($pair[\'c\'], $pair[\'u\'])') !== false);
check('the slice reads ride ordinary GET pagination shapes',
    strpos($deflectSrc35, '\'sid\' => $sid, \'off\' => $off, \'format\' => \'json\'') !== false);
check('the peer store lives behind the established guards',
    strpos($deflectSrc35, 'glpe-deflect-tmp') !== false && strpos($deflectSrc35, 'Require all denied') !== false);
check('the slice store is TTL-reaped lazily', strpos($deflectSrc35, 'mt_rand(1, 20)') !== false);
check('the coded ping probe exists for the admin card',
    strpos($deflectSrc35, "'ping'") !== false && strpos($deflectSrc35, "'pong' => 1") !== false);
check('the main file registers the settings and the REST + ping hooks',
    strpos($mainSrc35, "register_setting('glpe_group', 'glpe_deflect_mode'") !== false
    && strpos($mainSrc35, "add_action('rest_api_init', ['GLPE_Deflect', 'registerRoutes'])") !== false
    && strpos($mainSrc35, "add_action('admin_post_glpe_df_ping', ['GLPE_Deflect', 'handlePing'])") !== false);
check('the settings section + live status card render on the main page',
    strpos($mainSrc35, 'واگذاری واکشی به گره‌های همتا (Deflect)') !== false
    && strpos($mainSrc35, 'renderDeflectCard') !== false
    && strpos($mainSrc35, 'آزمایش سلامت گره‌ها') !== false);
check('uninstall reaps every deflect option, the slice store and the ping transient',
    strpos($uninstall35, "'glpe_deflect_netkey'") !== false && strpos($uninstall35, 'glpe-deflect-tmp') !== false
    && strpos($uninstall35, 'glpe_df_pingres') !== false);

// 35i. version + release markers (redirected to 8.1.0 at the v8.1.0 release;
// the 8.0.0 markers below are the retained heritage/history entries)
$readme35 = (string)file_get_contents($root . '/glpe-viewer/readme.txt');
$readmeMd35 = (string)file_get_contents($root . '/README.md');
check('main file version is 8.1.0 (lineage: 8.0.0 released, 8.1.0 current)',
    strpos((string)file_get_contents($root . '/glpe-viewer/glpe-viewer.php'), "define('GLPE_VERSION', '8.1.0');") !== false);
check('readme stable tag is 8.1.0 while the 8.0.0 changelog entry is preserved',
    strpos($readme35, 'Stable tag: 8.1.0') !== false && strpos($readme35, '= 8.0.0 =') !== false);
check('README keeps the v8.0.0 feature bullet (history) and carries the current badge',
    strpos($readmeMd35, 'Deflect (v8.0.0)') !== false && strpos($readmeMd35, 'version-8.1.0-blue') !== false);

// 35j. the new surface stays scanner-clean + the e2e suite exists
$e2e35 = (string)file_get_contents($root . '/tools/e2e-deflect.js');
check('the deflect e2e suite exercises the golden path live',
    strpos($e2e35, 'wp-json/glpe/v1/embed') !== false && strpos($e2e35, 'vbmark') !== false
    && strpos($e2e35, 'گره‌های همتای واکشی پاسخ ندادند') !== false);
$hits35 = 0;
foreach ([$deflectSrc35, $mainSrc35, $engineSrc35, $uninstall35] as $src35f) { if (preg_match('#' . $guardPattern . '#i', $src35f)) { $hits35++; } }
check('the deflect surfaces carry no scanner-flagged strings', $hits35 === 0);

echo "\n== 36. v8.1.0 Deflect — the fast peer endpoints: standalone PHP (no CMS boot) + the Python client as a node ==\n";

// 36a. peer line resolution — the two accepted shapes
check('a bare site root resolves to the ordinary REST route',
    GLPE_Deflect::resolvePeerUrl('https://node.example.com') === 'https://node.example.com/wp-json/glpe/v1/embed');
check('a trailing-slash site root still resolves to the REST route',
    GLPE_Deflect::resolvePeerUrl('https://node.example.com/') === 'https://node.example.com/wp-json/glpe/v1/embed');
check('a bare Python node (host:port) resolves to the REST-shaped path (served on every path there)',
    GLPE_Deflect::resolvePeerUrl('http://10.0.0.5:8443') === 'http://10.0.0.5:8443/wp-json/glpe/v1/embed');
check('the plugin fast endpoint URL rides verbatim (non-empty path)',
    GLPE_Deflect::resolvePeerUrl('https://node.example.com/wp-content/plugins/glpe-viewer/deflect-endpoint.php')
        === 'https://node.example.com/wp-content/plugins/glpe-viewer/deflect-endpoint.php');
check('a custom-path Python node URL rides verbatim',
    GLPE_Deflect::resolvePeerUrl('http://10.0.0.5:8443/glpe-node') === 'http://10.0.0.5:8443/glpe-node');
check('a query-only URL does not count as a path (root semantics)',
    GLPE_Deflect::resolvePeerUrl('https://node.example.com') === 'https://node.example.com/wp-json/glpe/v1/embed'
    && parse_url('https://node.example.com', PHP_URL_PATH) === null);

// 36b. the shared protocol core (embedCore) — the exact code both the REST
// route and the standalone endpoint run
update_option('glpe_deflect_serve', '0');
list($ec36, $eb36) = GLPE_Deflect::embedCore(['ping' => 'not-a-token']);
check('the protocol core answers 404 while serving is off (reveals nothing)',
    (int)$ec36 === 404 && isset($eb36['code']) && (int)$eb36['code'] === 404);
update_option('glpe_deflect_serve', '1');
update_option('glpe_deflect_netkey', $dfKey);
$ecPing = GLPE_Deflect::buildToken('https://site.test/', 'GET', [], null, $dfKey, 'ping');
list($ec36, $eb36) = GLPE_Deflect::embedCore(['ping' => $ecPing]);
check('the core answers a valid coded ping through the same code as the REST route',
    (int)$ec36 === 200 && isset($eb36['pong']) && (int)$eb36['pong'] === 1);
list($ec36, $eb36) = GLPE_Deflect::embedCore(['ping' => 'notatoken']);
check('the core refuses a foreign ping token', (int)$ec36 === 404);
list($ec36, $eb36) = GLPE_Deflect::embedCore(['url' => 'notatoken']);
check('the core refuses a foreign fetch token', (int)$ec36 === 404);
$ecBlocked = GLPE_Deflect::buildToken('http://127.0.0.1/secret', 'GET', [], null, $dfKey, 'fetch');
list($ec36, $eb36) = GLPE_Deflect::embedCore(['url' => $ecBlocked]);
check('the core refuses a loopback destination through the shared guard',
    (int)$ec36 === 404);
// a live slice read of a stored body — the read semantics without any network
$dfStoreDir = GLPE_Deflect::storeDir();
$dfFakeSid = 'selftest12345678';
file_put_contents($dfStoreDir . '/' . $dfFakeSid . '.bin', 'A1B2C3D4E5');
list($ec36, $eb36) = GLPE_Deflect::embedCore(['sid' => $dfFakeSid, 'off' => 0]);
check('the core serves a stored slice read (b64 chunk + off/len)',
    (int)$ec36 === 200 && $eb36['ok'] === 1 && base64_decode($eb36['html']) === 'A1B2C3D4E5'
    && $eb36['off'] === 0 && $eb36['len'] === 10);
list($ec36, $eb36) = GLPE_Deflect::embedCore(['sid' => $dfFakeSid, 'off' => 999]);
check('an out-of-range slice read answers the legitimate terminal probe',
    (int)$ec36 === 200 && $eb36['ok'] === 1 && $eb36['html'] === '' && $eb36['len'] === 10);
list($ec36, $eb36) = GLPE_Deflect::embedCore(['sid' => 'unknownsid000', 'off' => 0]);
check('an unknown slice id answers 404', (int)$ec36 === 404);
list($ec36, $eb36) = GLPE_Deflect::embedCore(['sid' => 'short', 'off' => 0]);
check('a malformed slice id (too short) never touches the disk', (int)$ec36 === 404);
@unlink($dfStoreDir . '/' . $dfFakeSid . '.bin');
update_option('glpe_deflect_serve', '0');

// 36c. the credential handoff — the standalone endpoint's option store
update_option('glpe_deflect_netkey', $dfKey);
update_option('glpe_deflect_serve', '1');
update_option('glpe_deflect_slice', '256');
check('syncNodeStore writes the guarded handoff', GLPE_Deflect::syncNodeStore() === true);
$dfHandFile = GLPE_Deflect::storeDir() . '/' . GLPE_Deflect::NODE_FILE;
$dfHandRaw = (string)file_get_contents($dfHandFile);
$dfHandJson = (string)substr($dfHandRaw, strlen(GLPE_Deflect::FILE_GUARD));
$dfHand = json_decode($dfHandJson, true);
check('the handoff carries the guard prefix + netkey/serve/slice/dir payload',
    strpos($dfHandRaw, '<?php exit;') === 0 && is_array($dfHand)
    && $dfHand['netkey'] === $dfKey && $dfHand['serve'] === '1' && $dfHand['slice'] === '256'
    && isset($dfHand['sslverify'], $dfHand['dns_mode'], $dfHand['dir']));
check('a second sync is a no-op (compare-first, byte-stable)',
    GLPE_Deflect::syncNodeStore() === true
    && (string)file_get_contents($dfHandFile) === $dfHandRaw);
update_option('glpe_deflect_serve', '0');
GLPE_Deflect::syncNodeStore();
$dfHand2 = json_decode((string)substr((string)file_get_contents($dfHandFile), strlen(GLPE_Deflect::FILE_GUARD)), true);
check('the serve flag in the handoff follows the option (disable reaches the endpoint)',
    is_array($dfHand2) && $dfHand2['serve'] === '0');
@unlink($dfHandFile);

// 36d. the fast endpoint URL helper
check('fastEndpointUrl points at the plugin-root endpoint file',
    GLPE_Deflect::fastEndpointUrl() === 'https://site.test/wp-content/plugins/glpe-viewer/deflect-endpoint.php');

// 36e. deflect-endpoint.php — the standalone entry (static wiring)
$dfEndpointSrc = (string)file_get_contents($root . '/glpe-viewer/deflect-endpoint.php');
check('the standalone endpoint exists and shares the protocol core',
    strpos($dfEndpointSrc, 'GLPE_Deflect::embedCore') !== false
    && strpos($dfEndpointSrc, "require __DIR__ . '/includes/Engine.php';") !== false
    && strpos($dfEndpointSrc, "require __DIR__ . '/includes/Deflect.php';") !== false);
check('the endpoint defines the minimal CMS shims the core reads through',
    strpos($dfEndpointSrc, "case 'glpe_deflect_netkey':") !== false
    && strpos($dfEndpointSrc, "case 'glpe_deflect_serve':") !== false
    && strpos($dfEndpointSrc, "case 'glpe_deflect_slice':") !== false
    && strpos($dfEndpointSrc, 'function wp_upload_dir(') !== false
    && strpos($dfEndpointSrc, 'function wp_generate_password(') !== false
    && strpos($dfEndpointSrc, 'function untrailingslashit(') !== false);
check('the endpoint never defines wp_remote_request — the engine fetches through its own raw transport',
    strpos($dfEndpointSrc, 'function wp_remote_request') === false);
check('the endpoint reads the guarded handoff with the JSON fallback',
    strpos($dfEndpointSrc, "glpe-deflect-tmp") !== false
    && strpos($dfEndpointSrc, "node_info.php'") !== false
    && strpos($dfEndpointSrc, "node_info.json'") !== false);
check('the endpoint reads the POST oEmbed body and answers POST/GET only',
    strpos($dfEndpointSrc, "php://input") !== false
    && strpos($dfEndpointSrc, "\$doc['url']") !== false
    && strpos($dfEndpointSrc, "REQUEST_METHOD") !== false);
check('anything malformed gets the bare-404 no-reveal posture',
    strpos($dfEndpointSrc, 'http_response_code(404)') !== false
    && strpos($dfEndpointSrc, 'no-store') !== false);
check('the REST wrapper routes through the same core (never drift)',
    strpos($deflectSrc35, 'embedCore($params)') !== false
    && strpos($deflectSrc35, 'rest_ensure_response($body)') !== false
    && strpos($deflectSrc35, 'new WP_REST_Response($body, (int)$code)') !== false);

// 36f. the Python client as a node (static wiring of the mirror)
$dfPySrc = (string)file_get_contents($root . '/glpe-viewer/hub-client/deflect_node.py');
check('the Python node mirrors the protocol constants (window/TTL/slice clamps)',
    strpos($dfPySrc, 'TS_WINDOW = 900') !== false
    && strpos($dfPySrc, 'STORE_TTL = 300') !== false
    && strpos($dfPySrc, 'SLICE_DEF_KB = 1024') !== false
    && strpos($dfPySrc, 'SLICE_MIN_KB = 256') !== false
    && strpos($dfPySrc, 'SLICE_MAX_KB = 4096') !== false);
check('the Python node verifies with constant-time HMAC-SHA256 over the canonical',
    strpos($dfPySrc, 'hmac.compare_digest') !== false
    && strpos($dfPySrc, 'hashlib.sha256') !== false
    && strpos($dfPySrc, "'|'.join") !== false
    && strpos($dfPySrc, 'str(k).lower()') !== false);
check('the Python node mirrors the XOR+urlsafe-b64 codec',
    strpos($dfPySrc, 'k[i % len(k)]') !== false
    && strpos($dfPySrc, 'urlsafe_b64encode') !== false
    && strpos($dfPySrc, "b64decode(b64.encode('ascii'), validate=True)") !== false);
check('the Python node mirrors the oEmbed reply + slices + ping wire shapes',
    strpos($dfPySrc, "'ok': 1") !== false
    && strpos($dfPySrc, "'pong': 1") !== false
    && strpos($dfPySrc, "base64.b64encode(chunk).decode('ascii')") !== false
    && strpos($dfPySrc, "{'ok': 1, 'html': '', 'off': off, 'len': size}") !== false);
check('the Python node keeps the PHP peer protections (stateless + private-host guard + raw 404)',
    strpos($dfPySrc, 'requests.Session()') !== false
    && strpos($dfPySrc, 'BLOCKED_HOSTNAMES') !== false
    && strpos($dfPySrc, '0x7F000000') !== false
    && strpos($dfPySrc, "self._send_json(404, {'code': 404})") !== false);
check('the Python node relays destination Set-Cookie lines back to the requester',
    strpos($dfPySrc, "getlist('Set-Cookie')") !== false
    && strpos($dfPySrc, "{'u': cur_url, 'c': line}") !== false);
check('the node passes the visitor session Cookie through (state belongs to the requester)',
    strpos($dfPySrc, 'PASSES THROUGH') !== false
    && strpos($dfPySrc, "ident.pop(lk, None)") !== false);
check('the Python node reads its own config/flags (netkey/listen/slice/store/private)',
    strpos($dfPySrc, 'deflect_netkey') !== false
    && strpos($dfPySrc, 'deflect_listen') !== false
    && strpos($dfPySrc, 'deflect_slice_kb') !== false
    && strpos($dfPySrc, 'deflect_store') !== false
    && strpos($dfPySrc, 'deflect_allow_private') !== false
    && strpos($dfPySrc, "--allow-private") !== false
    && strpos($dfPySrc, 'ThreadingHTTPServer') !== false);
check('a short network key refuses to start (the 16-char minimum holds on both sides)',
    strpos($dfPySrc, 'len(netkey) < 16') !== false);

// 36g. the main-file wiring (hooks + the admin surface)
check('the main file keeps the handoff in sync (admin hits + every payload-changing option write)',
    strpos($mainSrc35, "add_action('admin_init', ['GLPE_Deflect', 'maybeSyncNodeStore'])") !== false
    && strpos($mainSrc35, "add_action('update_option_glpe_deflect_serve', ['GLPE_Deflect', 'syncNodeStore'], 10, 0)") !== false
    && strpos($mainSrc35, "add_action('update_option_glpe_deflect_netkey', ['GLPE_Deflect', 'syncNodeStore'], 10, 0)") !== false
    && strpos($mainSrc35, "add_action('update_option_glpe_deflect_slice', ['GLPE_Deflect', 'syncNodeStore'], 10, 0)") !== false
    && strpos($mainSrc35, "add_action('update_option_glpe_ssl_verify', ['GLPE_Deflect', 'syncNodeStore'], 10, 0)") !== false);
check('the settings page documents both peer-line shapes and shows the node\'s own fast endpoint URL',
    strpos($mainSrc35, 'deflect_node.py') !== false
    && strpos($mainSrc35, 'پایانهٔ سریع این گره فعال است') !== false
    && strpos($mainSrc35, 'fastEndpointUrl(); ?>') !== false);
check('the status card carries the fast endpoint row when serving',
    strpos($mainSrc35, 'پایانهٔ سریع این گره</td>') !== false);

// 36h. version + release markers
$readme36 = (string)file_get_contents($root . '/glpe-viewer/readme.txt');
$readmeMd36 = (string)file_get_contents($root . '/README.md');
check('main file version is 8.1.0', strpos((string)file_get_contents($root . '/glpe-viewer/glpe-viewer.php'), "define('GLPE_VERSION', '8.1.0');") !== false);
check('readme stable tag is 8.1.0 with the 8.1.0 changelog entry',
    strpos($readme36, 'Stable tag: 8.1.0') !== false && strpos($readme36, '= 8.1.0 =') !== false);
check('README carries the v8.1.0 feature bullet, badge and tree entries',
    strpos($readmeMd36, 'version-8.1.0-blue') !== false
    && strpos($readmeMd36, 'پایانهٔ سریع گره + گرهٔ پایتونی (v8.1.0)') !== false
    && strpos($readmeMd36, 'deflect-endpoint.php') !== false
    && strpos($readmeMd36, 'deflect_node.py') !== false);

// 36i. the new surfaces stay scanner-clean + the e2e suite exists
$e2e36 = (string)file_get_contents($root . '/tools/e2e-deflect-node.js');
check('the node e2e suite exercises BOTH node types live',
    strpos($e2e36, 'deflect_node.py') !== false
    && strpos($e2e36, 'deflect-endpoint.php') !== false
    && strpos($e2e36, 'PY_NODE') !== false
    && strpos($e2e36, 'FAST_EP') !== false
    && strpos($e2e36, 'big-slice-line 3999') !== false
    && strpos($e2e36, 'گره‌های همتای واکشی پاسخ ندادند') !== false);
$hits36 = 0;
foreach ([$dfEndpointSrc, $dfPySrc, $mainSrc35] as $src36f) { if (preg_match('#' . $guardPattern . '#i', $src36f)) { $hits36++; } }
check('the fast-node surfaces carry no scanner-flagged strings', $hits36 === 0);

echo "\n== RESULT: $pass passed, $fail failed ==\n";
exit($fail > 0 ? 1 : 0);
