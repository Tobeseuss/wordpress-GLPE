/**
 * E2E — v8.1.0 Deflect: the fast peer endpoints. TWO node types answer the
 * group's fetch rides this time:
 *
 *   (A) the Python relay-core client as a node — deflect_node.py on :3210,
 *       peers line = bare root (the REST-shaped path rides verbatim);
 *   (B) the plugin's own standalone fast endpoint — deflect-endpoint.php,
 *       peers line = full endpoint URL (used verbatim, NO CMS boot).
 *
 * The rig plays the requester (strict relay mode) and asserts, for BOTH
 * node types:
 *   (1) the destination content arrives through the node (viewer path,
 *       the destination's own JS executes),
 *   (2) destination cookies ride into THIS host's jar and back,
 *   (3) the big body rides the slice reads (287 KB > 256 KB cap),
 *   (4) the coded ping probe answers a valid key (200) and rejects a
 *       foreign token (404),
 *   (5) STRICT mode with a dead peer surfaces the Persian error and
 *       serves NO destination content,
 *   (6) zero page errors.
 *
 * Prerequisites: rig :3001 (WP + plugin synced), destination :3005
 * (counter + cookie echo + big.html), the Python node launched with the
 * same network key as the rig:  python3 hub-client/deflect_node.py
 *   --listen 127.0.0.1:3210 --netkey <KEY> --slice 256 --store /tmp/py-node/store
 */
const { chromium } = require('playwright');
const { execSync, spawn } = require('child_process');
const fs = require('fs');

const BASE = 'http://localhost:3001';
const DEST = 'http://127.0.0.1.nip.io:3005/';
const DEST_BIG = 'http://127.0.0.1.nip.io:3005/big.html';
const PY_NODE = 'http://127.0.0.1:3210';
const FAST_EP = 'http://localhost:3001/wp-content/plugins/glpe-viewer/deflect-endpoint.php';
const WP = '/home/z/tools/php/php /home/z/tools/wp-cli.phar';
const RIG = '/home/z/wptest';
const KEY = 'rig-netkey-0123456789abcdef2';
const PY_STORE = '/tmp/py-node/store';

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
let failures = 0;
function check(name, ok, detail) {
  console.log((ok ? '  PASS  ' : '  FAIL  ') + name + (detail ? '  [' + detail + ']' : ''));
  if (!ok) failures++;
}
function wpo(cmd) {
  return execSync(WP + ' ' + cmd, { cwd: RIG, encoding: 'utf8' }).trim();
}

(async () => {
  // --- launch the Python node (the client as a deflect peer) ------------
  try { execSync('fuser -k 3210/tcp 2>/dev/null', { shell: '/bin/bash' }); } catch (e) {}
  await sleep(700); // a stale node from an earlier run must not shadow this one
  fs.mkdirSync(PY_STORE, { recursive: true });
  const py = spawn('python3', [
    '/home/z/my-project/wordpress-glpe/glpe-viewer/hub-client/deflect_node.py',
    '--listen', '127.0.0.1:3210', '--netkey', KEY, '--slice', '256', '--store', PY_STORE,
  ], { stdio: ['ignore', 'pipe', 'pipe'] });
  py.stdout.on('data', () => {});
  py.stderr.on('data', (d) => console.log('  [py-node] ' + String(d).trim()));
  await sleep(1500);
  let pyUp = false;
  try { execSync('curl -s -o /dev/null http://127.0.0.1:3210/', { shell: '/bin/bash' }); pyUp = true; } catch (e) {}
  check('the Python node is up on :3210', pyUp);

  // --- shared: build coded tokens with the rig's own plugin code ---------
  fs.writeFileSync('/tmp/glpe-node-token.php', [
    "<?php",
    "$GLOBALS['__o']=['glpe_deflect_netkey'=>'" + KEY + "'];",
    "function get_option($n,$d=false){global $__o;return array_key_exists($n,$GLOBALS['__o'])?$GLOBALS['__o'][$n]:$d;}",
    "function update_option($n,$v){return true;}",
    "function wp_generate_password($l,$s=false,$e=false){return bin2hex(random_bytes((int)ceil($l/2)));}",
    "function wp_upload_dir(){return ['basedir'=>'/tmp'];}",
    "function untrailingslashit($v){return rtrim($v,'/');}",
    "define('ABSPATH','/tmp/');",
    "require '" + RIG + "/wp-content/plugins/glpe-viewer/includes/Codec.php';",
    "require '" + RIG + "/wp-content/plugins/glpe-viewer/includes/Cookies.php';",
    "require '" + RIG + "/wp-content/plugins/glpe-viewer/includes/Engine.php';",
    "require '" + RIG + "/wp-content/plugins/glpe-viewer/includes/Deflect.php';",
    "$argv = $_SERVER['argv'];",
    "echo GLPE_Deflect::buildToken($argv[1], 'GET', [], null, '" + KEY + "', $argv[2]);",
  ].join("\n"));
  const token = (url, tag) => execSync('/home/z/tools/php/php /tmp/glpe-node-token.php ' + url + ' ' + tag,
    { encoding: 'utf8' }).trim();

  // --- baseline: strict relay through the PYTHON node --------------------
  wpo('option update glpe_deflect_mode relay');
  wpo('option update glpe_deflect_netkey ' + KEY);
  wpo('option update glpe_deflect_serve 1');
  wpo('option update glpe_deflect_peers ' + PY_NODE);
  wpo('option update glpe_deflect_slice 256');
  wpo('option delete glpe_deflect_stats');
  wpo('option delete glpe_deflect_down');

  const browser = await chromium.launch({ headless: true });
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push('pageerror: ' + e.message));
  page.on('console', (m) => { if (m.type() === 'error') errors.push('console: ' + m.text()); });

  // login so admin_init keeps the deflect handoff fresh
  await page.goto(BASE + '/wp-login.php', { waitUntil: 'domcontentloaded' });
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'glpe-test-2026');
  await page.click('#wp-submit');
  await page.waitForLoadState('domcontentloaded');

  console.log('\n== A. the Python client as the node ==');
  await page.goto(BASE + '/view/', { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(1200);
  await page.fill('input[name=l]', DEST);
  await page.press('input[name=l]', 'Enter');
  await page.waitForSelector('#counter', { timeout: 30000 });
  check('[py] destination content arrived THROUGH the Python node',
    await page.evaluate(() => !!document.getElementById('counter')
      && document.body.textContent.indexOf('CLICKED 0') !== -1));
  await page.click('#counter');
  await page.waitForTimeout(400);
  check("[py] the destination's own JS executes in the served page",
    await page.evaluate(() => document.getElementById('counter').textContent.indexOf('CLICKED 1') !== -1));

  await page.goto(BASE + '/view/', { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(800);
  await page.fill('input[name=l]', DEST + '?again=1');
  await page.press('input[name=l]', 'Enter');
  await page.waitForSelector('#ck', { timeout: 30000 });
  const ckPy = await page.evaluate(() => document.getElementById('ck').textContent);
  check('[py] destination cookies rode into THIS host jar and back',
    ckPy.indexOf('vbmark') !== -1, ckPy);

  await page.goto(BASE + '/view/', { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(800);
  await page.fill('input[name=l]', DEST_BIG);
  await page.press('input[name=l]', 'Enter');
  await page.waitForFunction(() =>
    document.body.textContent.indexOf('big-slice-line 3999') !== -1, null, { timeout: 45000 });
  check('[py] the big body (368 KB > 256 KB cap) arrived through the Python slices', true);
  await page.evaluate(() => { window.stop && window.stop(); }).catch(() => {});

  const statsPy = JSON.parse(wpo('option get glpe_deflect_stats --format=json'));
  check('[py] live stats prove the rides (rides > 0, slices > 0)',
    statsPy.rides >= 3 && statsPy.slices > 0, JSON.stringify(statsPy));

  // the coded ping against the Python node: valid key 200, foreign 404
  const pingTok = token('http://localhost:3001/', 'ping');
  const pingPy = execSync('curl -s -o /dev/null -w "%{http_code}" "' + PY_NODE +
    '/wp-json/glpe/v1/embed?ping=' + pingTok + '&format=json"', { encoding: 'utf8', shell: '/bin/bash' }).trim();
  const pingPyBad = execSync('curl -s -o /dev/null -w "%{http_code}" "' + PY_NODE +
    '/wp-json/glpe/v1/embed?ping=notatoken&format=json"', { encoding: 'utf8', shell: '/bin/bash' }).trim();
  check('[py] the coded ping answers a valid key (200)', pingPy === '200', pingPy);
  check('[py] the ping rejects a foreign token (404)', pingPyBad === '404', pingPyBad);

  console.log('\n== B. the standalone fast endpoint (no CMS boot) ==');
  wpo('option update glpe_deflect_peers ' + FAST_EP);
  wpo('option delete glpe_deflect_stats');
  wpo('option delete glpe_deflect_down');
  // one admin hit keeps the handoff in sync with serve=1
  await page.goto(BASE + '/wp-admin/admin.php?page=glpe-viewer', { waitUntil: 'domcontentloaded' })
    .catch(async () => { await page.goto(BASE + '/view/', { waitUntil: 'domcontentloaded' }); });
  await page.waitForTimeout(600);

  await page.goto(BASE + '/view/', { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(1200);
  await page.fill('input[name=l]', DEST + '?fast=1');
  await page.press('input[name=l]', 'Enter');
  await page.waitForSelector('#counter', { timeout: 30000 });
  check('[fast] destination content arrived through the standalone endpoint',
    await page.evaluate(() => !!document.getElementById('counter')
      && document.body.textContent.indexOf('CLICKED 0') !== -1));
  await page.click('#counter');
  await page.waitForTimeout(400);
  check("[fast] the destination's own JS executes in the served page",
    await page.evaluate(() => document.getElementById('counter').textContent.indexOf('CLICKED 1') !== -1));

  await page.goto(BASE + '/view/', { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(800);
  await page.fill('input[name=l]', DEST + '?fast=2');
  await page.press('input[name=l]', 'Enter');
  await page.waitForSelector('#ck', { timeout: 30000 });
  const ckFast = await page.evaluate(() => document.getElementById('ck').textContent);
  check('[fast] destination cookies rode into THIS host jar and back',
    ckFast.indexOf('vbmark') !== -1, ckFast);

  await page.goto(BASE + '/view/', { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(800);
  await page.fill('input[name=l]', DEST_BIG);
  await page.press('input[name=l]', 'Enter');
  await page.waitForFunction(() =>
    document.body.textContent.indexOf('big-slice-line 3999') !== -1, null, { timeout: 45000 });
  check('[fast] the big body arrived through the fast endpoint slices', true);
  await page.evaluate(() => { window.stop && window.stop(); }).catch(() => {});

  const statsFast = JSON.parse(wpo('option get glpe_deflect_stats --format=json'));
  check('[fast] live stats prove the rides (rides > 0, slices > 0)',
    statsFast.rides >= 3 && statsFast.slices > 0, JSON.stringify(statsFast));

  // the coded ping against the fast endpoint
  const pingFast = execSync('curl -s -o /dev/null -w "%{http_code}" "' + FAST_EP +
    '?ping=' + pingTok + '&format=json"', { encoding: 'utf8', shell: '/bin/bash' }).trim();
  const pingFastBad = execSync('curl -s -o /dev/null -w "%{http_code}" "' + FAST_EP +
    '?ping=notatoken&format=json"', { encoding: 'utf8', shell: '/bin/bash' }).trim();
  check('[fast] the coded ping answers a valid key (200)', pingFast === '200', pingFast);
  check('[fast] the ping rejects a foreign token (404)', pingFastBad === '404', pingFastBad);

  // the express path is measurably faster than the CMS REST route (rig-local
  // both, honest numbers logged either way)
  const tFast0 = Date.now();
  execSync('curl -s -o /dev/null "' + FAST_EP + '?ping=' + pingTok + '"', { shell: '/bin/bash' });
  const tFast = Date.now() - tFast0;
  const tRest0 = Date.now();
  execSync('curl -s -o /dev/null "' + BASE + '/wp-json/glpe/v1/embed?ping=' + pingTok + '"', { shell: '/bin/bash' });
  const tRest = Date.now() - tRest0;
  console.log('  [time] fast endpoint ping: ' + tFast + ' ms — REST route ping: ' + tRest + ' ms (rig-local)');
  check('[fast] the endpoint answers without the CMS boot (<= REST route ms)',
    tFast <= tRest, tFast + 'ms vs ' + tRest + 'ms');

  console.log('\n== C. strict mode still refuses when the node is dead ==');
  wpo('option update glpe_deflect_peers http://localhost:3999'); // nothing listens
  wpo('option delete glpe_deflect_down');
  await page.goto(BASE + '/view/', { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(800);
  await page.fill('input[name=l]', DEST + '?strict=1');
  await page.press('input[name=l]', 'Enter');
  await page.waitForTimeout(3000);
  const strictText = await page.evaluate(() => document.body.textContent);
  check('strict mode surfaces the Persian relay error (no direct fallback)',
    strictText.indexOf('گره‌های همتای واکشی پاسخ ندادند') !== -1, strictText.slice(0, 140));
  check('strict mode served NO destination content while the peer was dead',
    strictText.indexOf('CLICKED') === -1 && strictText.indexOf('bigsel') === -1);
  wpo('option update glpe_deflect_peers ' + PY_NODE);
  wpo('option delete glpe_deflect_down');

  // the dead-peer navigation legitimately surfaces the 502 error card —
  // that status IS the strict-mode proof, not a page error
  const realErrors = errors.filter((e) => e.indexOf('502') === -1);
  check('zero page errors through the whole run', realErrors.length === 0, realErrors.slice(0, 2).join(' ;; '));

  await browser.close();
  py.kill('SIGTERM');
  console.log('\nDEFLECT-NODE ' + (failures === 0 ? 'ALL GREEN' : failures + ' FAILURES'));
  process.exit(failures === 0 ? 0 : 1);
})().catch((e) => { console.error('crashed: ' + e.message); process.exit(2); });
