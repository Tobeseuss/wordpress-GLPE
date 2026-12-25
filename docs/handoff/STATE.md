# STATE.md — Point-in-Time Project State

> Snapshot taken at the **AI handoff package** task (Task 33). Canonical for: **v8.1.0**.
> Update this file at the end of every task (see AGENTS.md §0). Facts here were verified
> against the repository and GitHub's API on the snapshot date.

## 1. Release & Health Snapshot

| Item | Value |
|---|---|
| Version | **8.1.0** |
| HEAD commit | `78ba0f2` (main) |
| Tag / GitHub Release | `v8.1.0`, Release published with ZIP asset (305,567 B) |
| CI | 5/5 checks green on `78ba0f2` (PHP 7.4/8.0/8.2/8.3 + JS; API-verified) |
| selftest | **1031/1031** assertions, 36 sections |
| guard.sh | clean — 33 files scanned |
| Working tree | clean of content changes; only cosmetic file-mode drift existed (reverted at Task 33) |
| Version pins | header/readme/README all at 8.1.0; 7 historical stable-tag pins in selftest redirected to 8.1.0 |

Open oddity (cosmetic, non-blocking): `.github/workflows/ci.yml` contains `branches: ain]`
(corrupted `[main]`, present since v4.6.0). GitHub nevertheless runs CI on every push to
`main` (verified via API through v8.1.0). Normalize to `[main]` at the next convenient
release — do NOT break CI while fixing it; check the run list afterwards.

## 2. System Map (what ships, file by file)

All paths relative to repo root. Line counts as of v8.1.0.

### Core gateway (the original plugin line)
| File | Role |
|---|---|
| `glpe-viewer/glpe-viewer.php` (2711) | Bootstrap, option registry, access gates, request dispatcher (`?_glpe=1&l=<token>` + modes), settings pages (main / relay core / virtual browser), admin cards & notices, uninstall hooks |
| `includes/Engine.php` (1696) | Fetch pipeline: 3 direct transports (WP HTTP API → raw cURL → streams) + **deflect transport riding first**; manual redirect hops with per-hop identity & cookie capture; HTML/CSS/JS rewriters (unquoted-attr normalizer, GET/POST form reconstruction, path-preserving subresource entry `/_glpe/…`, media/app streaming); response-header relay skip-list |
| `includes/Codec.php` (128) | XOR+URL-safe-Base64 per-install codec (`glpe_secret`); strict decode; POST `d=` envelope |
| `includes/Cookies.php` (277) | RFC 6265 jar (B12/B13 fixed), per-account jar snapshots, per-domain session mgmt UI |
| `includes/Access.php` (130) | `glpe_browser` capability policy (roles + per-user) |
| `includes/client.js` (1312) | In-page hooks: fetch/XHR/websocket-guard/beacon wraps, History + Navigation-API re-anchoring, pre-insertion rewriting (createElement/setAttribute shadowing), CSSOM url guard, SPA router support, `&vs=1` sandbox mode |
| `uninstall.php` (199) | Canonical inventory of every `glpe_*` option + runtime dir wipe |

### Networking hardening
| File | Role |
|---|---|
| `includes/Dns.php` (498) | Persistent resolve cache + DoH fallback (endpoints pinned by IP), curl resolve-pin staging |
| `includes/Diag.php` (176) | Install-integrity manifest, guarded fatal journal, readable Persian error pages |
| `includes/DiagApi.php` (443) + `diag-endpoint.php` (861) | Remote-diagnostics API: closed whitelist of writable options, key lifecycle, audit journal; standalone endpoint answers with zero WP boot, fails closed (bare 404) |

### Multi-Node Relay Core (v6.x line)
| File | Role |
|---|---|
| `includes/Hub.php` (1832) | Tunnel engine (`_v` wire: c/w/t actions) + hub admin (token lifecycle, vitals, client bundle/ZIP, config form) |
| `includes/HubTune.php` (976) | Host evaluation probes, adaptive concurrency calibration (`z` hold action, ladder driver, `autoApply` with NO save button) |
| `hub-endpoint.php` (131) | Standalone fast endpoint of the tunnel (no WP boot; guarded `node_info.php` handoff) |
| `hub-client/client.py` (1083) | Bundled Python tunnel client: SOCKS5/HTTP :41927, round-robin failover, geo lists, dual watchdogs, EdgeGuard (pure-Python AES-128-CBC challenge solver) |
| `hub-client/{geosite,geoip}_ir.txt` | Geo lists for direct-routing inside Iran |

### Deflect — peer-relay fetch transport (v8.x line)
| File | Role |
|---|---|
| `includes/Deflect.php` (859) | Shared `embedCore` protocol (coded ride via REST `wp-json/glpe/v1/embed` in oEmbed shape, HMAC-SHA256 ±900s replay window, slice store with TTL, coded ping); peers list (bare root OR full endpoint URL), down-cooldown rotation, node-store sync |
| `deflect-endpoint.php` (193) | Standalone deflect node endpoint — no WP boot, raw-cURL transport under minimal shims (deliberately no `wp_remote_request`) |
| `hub-client/deflect_node.py` (559) | Pure-Python deflect node (stdlib HTTP server on every path, requests as the only dep; stateless Session, Set-Cookie relay, slices, ping) |

### Virtual Browser (v7.x line)
| File | Role |
|---|---|
| `includes/VirtualBrowser.php` (289) | Engine selection (auto/service/sandbox), key file, port/endpoint options, service lifecycle |
| `vb/vb-service.js` (741) | **Service engine** (Bun, zero deps): per-session throwaway Chromium via CDP; screencast frames out, input events in, `copy/copysel` selection round; session cap + idle sweeper |
| `includes/vb-client.js` (1012) | Visitor surface for the service engine: canvas picture channel, pointer/wheel/keyboard, touch classifier, copy/paste menu, letterbox, reconnect |
| `includes/VbSandbox.php` (579) + `includes/vb-sandbox.js` (1984) | **Sandbox engine** (pure PHP + client JS, for hosts with no server access): locked sandbox frame, host-echoed input vocabulary, pixel mode, touch gestures, drag-select, 2× zoom, wide-profile |
| `includes/VbDl.php` (667) | Two-path downloads: direct tunnel stream vs host-side store with opaque serving tokens, retention/quota |
| `includes/ResCache.php` (405) | Subresource artifact cache (cached-class verdicts only; guarded files; TTL from origin) |

### Site recipes & tooling
| File | Role |
|---|---|
| `includes/SitePacks.php` (145) + `site-packs/{duck-ai,youtube}.php` | Per-site plugin mechanism: `match/req_headers/pack_js/doc_filter` recipes, shown in the «سایت‌های نمونه» UI |
| `tools/selftest.php` (3071) | 1031 assertions / 36 sections; includes version-pin redirects and endpoint runners (subprocess) |
| `tools/guard.sh`, `tools/package.sh` | Banned-keyword guard (CI gate) / release zip builder |
| `tools/e2e-{deflect,deflect-node,desktop,mobile,mobile-service}.js` | 5 Playwright suites for the local rig |

## 3. Status by Layer

- **Frontend (visitor side):** complete and shipped — three client surfaces (`client.js` in-page hooks; `vb-client.js` service overlay; `vb-sandbox.js` sandbox overlay). No pending UI work. Persian strings throughout.
- **Backend (PHP):** complete at v8.1.0. Dispatcher order: access gate → mode handling → decode → flags → deflect ride → transports → rewrite relay. All runtime data dirs guarded (`deny-all .htaccess` + `index.html` + `<?php exit; ?>` prefix on files where relevant).
- **Python clients:** both shipped and rig-proven — tunnel client (with EdgeGuard) and deflect node. `requests` is the only third-party dependency of the Python node; tunnel client is stdlib+requests.
- **Database:** no custom tables — WordPress options only (`glpe_*`; canonical list = `uninstall.php` + `register_setting` calls). Test rig uses SQLite via wp-sqlite-db drop-in. (This is a WordPress plugin repo; the sandbox's Next.js/Prisma stack is unrelated to this project.)
- **Deploy:** GitHub Releases with ZIP assets (manual upload per release). No auto-update channel beyond that.

## 4. Finished vs In-Flight

**Finished (latest line):** v8.1.0 — fast node endpoint (no WP boot) + Python client as a deflect node; both node shapes (bare root REST route / full endpoint URL) verified in the rig; interop proven both directions (PHP↔Python).

**In-flight / half-finished:** **none.** The only working-tree drift at handoff time was executable-bit changes on 3 files (no content) — reverted during Task 33 (precedent: Task 26 reverted the same class of drift).

**Known open items:**
1. `ci.yml` branch-filter corruption (`ain]`) — cosmetic; CI still runs (API-verified). Fix at next release.
2. Machine-environment debt: local rig + static PHP binary have been wiped by the sandbox reset again (see RUNBOOK §1 for the current machine state and the rebuild recipe). Nothing in the repo is affected.
3. Documented product limitations (honest, by design — do not "fix" silently): WebSocket-centric apps cannot ride an HTTP PHP gateway; captchas verify real clients; YouTube watch playback rides the official embed; intermittent YouTube "shell variant" needs overlay reload; service engine needs Bun + renderer on the host; deflect strict mode without peers refuses to fetch.

**Backlog (future candidates, owner has NOT yet picked any):**
- Per-destination peer routing policies (deflect)
- Inbound gateway URLs reshaped to REST-style paths (access-log cosmetology)
- Timing jitter between deflect slice reads
- Fast-endpoint variant of the hub's `node_info` for diag
- Stepped zoom (3×/4× cycles) in the virtual browser
- Watch-page deep support in the sandbox engine
- Per-destination download whitelists; resumable store downloads
- Deferred from v6.6.0: chained egress gateway for region-restricted sites (needs secret re-linking design)

**Exactly the next step:** nothing is pre-authorized. Await the owner's direction; the natural continuation is a small maintenance release (normalize `ci.yml`, optionally re-run the full suite after rebuilding the rig) or one of the backlog items above if the owner picks one.

## 5. Verification Assets Cheat-Sheet

- selftest section map (36): codec/rewrites (1–16 legacy line) → hub/tune/calib (17–22) → diag (21–22) → site-packs/streaming (23) → region (24) → VB service/sandbox (25–26) → path-entry (27) → rescache (28) → VB settings/downloads (29–31) → phone (32–33) → copy round (34) → deflect (35) → fast node + python node (36).
- e2e suites need the rig (RUNBOOK) and, for the deflect suites, `PHP_CLI_SERVER_WORKERS≥4` env + the Python node launched on :3210 by the suite itself.
- Screenshots (VLM-verified evidence) live in `docs/*.png`.

## 6. Cross-Reference

Decision log: `DECISIONS.md` · conversation digest: `CHAT_DIGEST.md` · environment/recovery: `RUNBOOK.md` · full journal: `WORKLOG_ARCHIVE.md` · rules: `/AGENTS.md`.
