/**
 * E2E — v8.0.0 Deflect: the peer-relay fetch transport.
 *
 * The rig plays BOTH sides of the relay (self-peer): the gateway's fetch
 * rides the coded POST to /wp-json/glpe/v1/embed and the very same site
 * serves it (the reentrancy guard keeps the peer-side fetch direct). The
 * assertions prove the whole architecture:
 *
 *   (1) the destination content arrives through the relay (viewer path),
 *   (2) the live counters prove rides/bytes/slices actually happened,
 *   (3) a big body rides the slice reads (REST-pagination camouflage),
 *   (4) destination cookies ride the relay and back into THIS host's jar,
 *   (5) STRICT mode never falls back to a direct fetch — a dead peer
 *       surfaces the Persian error, not a fetched page,
 *   (6) the coded ping probe answers a valid key and rejects a bad one.
 */
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const fs = require('fs');

const BASE = 'http://localhost:3001';
const DEST = 'http://127.0.0.1.nip.io:3005/';
const DEST_BIG = 'http://127.0.0.1.nip.io:3005/big.html';
const WP = '/home/z/tools/php/php /home/z/tools/wp-cli.phar';
const RIG = '/home/z/wptest';
const KEY = 'rig-netkey-0123456789abcdef';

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
  // --- baseline: deflect relay + self-peer + slice cap at 256 KB ----------
  wpo('option update glpe_deflect_mode relay');
  wpo('option update glpe_deflect_netkey ' + KEY);
  wpo('option update glpe_deflect_serve 1');
  wpo('option update glpe_deflect_peers http://localhost:3001');
  wpo('option update glpe_deflect_slice 256');
  wpo('option delete glpe_deflect_stats');
  wpo('option delete glpe_deflect_down');

  const browser = await chromium.launch({ headless: true });
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push('pageerror: ' + e.message));
  page.on('console', (m) => { if (m.type() === 'error') errors.push('console: ' + m.text()); });

  // --- login + viewer form ------------------------------------------------
  await page.goto(BASE + '/wp-login.php', { waitUntil: 'domcontentloaded' });
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'glpe-test-2026');
  await page.click('#wp-submit');
  await page.waitForLoadState('domcontentloaded');
  await page.goto(BASE + '/view/', { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(1200);

  // --- (1)+(4) destination content + cookie round through the relay -------
  await page.fill('input[name=l]', DEST);
  await page.press('input[name=l]', 'Enter');
  await page.waitForSelector('#counter', { timeout: 30000 });
  check('destination content arrived THROUGH the relay (rewritten page served)',
    await page.evaluate(() => !!document.getElementById('counter')
      && document.body.textContent.indexOf('CLICKED 0') !== -1));
  await page.waitForTimeout(600);

  // click the destination's own button — its JS must run in the served page
  await page.click('#counter');
  await page.waitForTimeout(400);
  check("the destination's own JS executes in the deflected page",
    await page.evaluate(() => document.getElementById('counter').textContent.indexOf('CLICKED 1') !== -1));

  // cookie round: the first ride stored the destination's cookie in THIS
  // host's jar; the second ride must carry it back (the #ck echo shows it)
  await page.goto(BASE + '/view/', { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(800);
  await page.fill('input[name=l]', DEST + '?again=1');
  await page.press('input[name=l]', 'Enter');
  await page.waitForSelector('#ck', { timeout: 30000 });
  const ckText = await page.evaluate(() => document.getElementById('ck').textContent);
  check('destination cookies rode the relay into THIS host\'s jar and back',
    ckText.indexOf('vbmark') !== -1, ckText);

  // --- (2) the counters prove the rides actually happened -----------------
  const stats = JSON.parse(wpo('option get glpe_deflect_stats --format=json'));
  check('live stats prove the rides happened (rides > 0)', stats.rides >= 2, JSON.stringify(stats));
  check('live stats prove the bytes rode (bytes > 0)', stats.bytes > 0, stats.bytes + ' B');

  // --- (3) the big body rides the slice reads ------------------------------
  const b0 = JSON.parse(wpo('option get glpe_deflect_stats --format=json'));
  await page.goto(BASE + '/view/', { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(800);
  await page.fill('input[name=l]', DEST_BIG);
  await page.press('input[name=l]', 'Enter');
  await page.waitForFunction(() =>
    document.body.textContent.indexOf('big-slice-line 3999') !== -1, null, { timeout: 45000 });
  check('the big body (287 KB > 256 KB cap) fully arrived through the slices', true);
  const b1 = JSON.parse(wpo('option get glpe_deflect_stats --format=json'));
  check('the slice reads are counted (slices > 0)', b1.slices - b0.slices > 0,
    'slices ' + b0.slices + ' → ' + b1.slices);
  await page.evaluate(() => { window.stop && window.stop(); }).catch(() => {});

  // --- (5) STRICT: a dead peer surfaces the error, never a direct fetch ----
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
  wpo('option update glpe_deflect_peers http://localhost:3001');
  wpo('option delete glpe_deflect_down');

  // --- (6) the coded ping probe: valid key answers, bad key 404s -----------
  fs.writeFileSync('/tmp/glpe-build-ping.php', [
    "<?php",
    "define('ABSPATH','/tmp/');",
    "$GLOBALS['__o']=['glpe_deflect_netkey'=>'" + KEY + "'];",
    "function get_option($n,$d=false){global $__o;return array_key_exists($n,$__o)?$__o[$n]:$d;}",
    "function update_option($n,$v){return true;}",
    "function wp_generate_password($l,$s=false,$e=false){return bin2hex(random_bytes(8));}",
    "function wp_upload_dir(){return ['basedir'=>'/tmp'];}",
    "function untrailingslashit($v){return rtrim($v,'/');}",
    "require '" + RIG + "/wp-content/plugins/glpe-viewer/includes/Codec.php';",
    "require '" + RIG + "/wp-content/plugins/glpe-viewer/includes/Cookies.php';",
    "require '" + RIG + "/wp-content/plugins/glpe-viewer/includes/Engine.php';",
    "require '" + RIG + "/wp-content/plugins/glpe-viewer/includes/Deflect.php';",
    "echo GLPE_Deflect::buildToken('http://localhost:3001/','GET',[],null,'" + KEY + "','ping');"
  ].join("\n"));
  const pingTok = execSync('/home/z/tools/php/php /tmp/glpe-build-ping.php', { encoding: 'utf8' }).trim();
  const pingOk = execSync('curl -s -o /dev/null -w "%{http_code}" "' + BASE +
    '/wp-json/glpe/v1/embed?ping=' + pingTok + '&format=json"', { encoding: 'utf8', shell: '/bin/bash' }).trim();
  const pingBad = execSync('curl -s -o /dev/null -w "%{http_code}" "' + BASE +
    '/wp-json/glpe/v1/embed?ping=notatoken&format=json"', { encoding: 'utf8', shell: '/bin/bash' }).trim();
  check('the coded ping probe answers a valid key (200)', pingOk === '200', pingOk);
  check('the ping probe rejects a foreign token (404)', pingBad === '404', pingBad);

  // the dead-peer navigation legitimately surfaces the 502 error card —
  // that status IS the strict-mode proof, not a page error
  const realErrors = errors.filter((e) => e.indexOf('502') === -1);
  check('zero page errors through the deflect run', realErrors.length === 0, realErrors.slice(0, 2).join(' ;; '));

  await browser.close();
  console.log('\nDEFLECT ' + (failures === 0 ? 'ALL GREEN' : failures + ' FAILURES'));
  process.exit(failures === 0 ? 0 : 1);
})().catch((e) => { console.error('crashed: ' + e.message); process.exit(2); });
