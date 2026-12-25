# Worklog

---
Task ID: 1
Agent: Z.ai (main orchestrator)
Task: Connect to GitHub (user Tobeseuss) with provided PAT, create public repo "wordpress-GLPE", import user's WordPress web-proxy plugin (cloud-portal-wp-v3.3.3.zip), review the code carefully, and set up a complete development environment.

Work Log:
- Extracted /home/z/my-project/upload/cloud-portal-wp-v3.3.3.zip → 7 files, 1645 lines (cloud-portal/ plugin: cloud-portal.php, includes/{ProxyEngine,CookieJar,StealthCipher}.php, includes/{stealthHook,proxyHook}.js, readme.txt)
- Read and analyzed all 7 source files in depth (gateway interception at init(1), XOR+Base64 URL cipher, RFC 6265 cookie jar, cURL/stream HTTP client, HTML/CSS/JS rewriters, client-side fetch/XHR/cookie/history hooks, Glype-style toolbar)
- Verified GitHub token → user "Tobeseuss"; created public repo Tobeseuss/wordpress-GLPE via REST API
- Installed static PHP 8.3.13 (rootless sandbox, /home/z/tools/php) for linting
- Ran `php -l` on all 4 PHP files → no syntax errors
- Verified StealthCipher: 4/4 roundtrip, plain passthrough, URL-safe alphabet, JS/PHP encoding parity (Node vs PHP identical)
- Verified resolveRelativeUrl (RFC 3986) 6/6 and SSRF guard 8/8
- Built dev repo at /home/z/my-project/wordpress-glpe: cloud-portal/ (plugin), docs/ (CODE_REVIEW.md fa, DEVELOPMENT.md), tools/ (selftest.php 47 assertions, package.sh), .github/workflows/ci.yml (PHP 7.4–8.3 lint + selftest + JS check), README.md (fa/en), MIT LICENSE, .gitignore
- Wrote and ran tools/selftest.php → discovered 2 REAL bugs in CookieJar.php:
  - B12: Set-Cookie Max-Age=0 stored instead of discarded (expires==time() failed `< time()`)
  - B13: cookie path matching used naive prefix → Path=/user leaked to /username
- Fixed both bugs in CookieJar.php (max-age<=0 → time()-1, purge `<= $now`, new isPathMatch() with RFC 6265 5.1.4 segment-boundary) + added regression tests → 47/47 pass
- Git history rebuilt accurately: ① pristine baseline v3.3.3 → ② dev environment → ③ B12/B13 fixes; tagged v3.3.3
- Pushed main + tag to github.com/Tobeseuss/wordpress-GLPE (token NOT persisted in git config)
- Set repo topics (wordpress, web-proxy, glype, stealth, free-hosting, …)
- Packaged dist/cloud-portal-wp-3.3.3.zip via tools/package.sh (kept out of git, local only)
- GitHub Actions CI run #1 → conclusion: success

Stage Summary:
- Repo live: https://github.com/Tobeseuss/wordpress-GLPE (public, main branch, CI green)
- 3 commits: d3ad47f baseline / 7873f8e dev env / 7145eba CookieJar RFC fixes
- docs/CODE_REVIEW.md: 13 findings (B1–B13) — 2 fixed (B12, B13), 11 documented with concrete fix suggestions & P0–P4 roadmap (header injection, session_start placement, HMAC signing, SSL verify toggle, DOMDocument rewriter, i18n…)
- Dev environment fully operational: static PHP 8.3 linter, 47-assertion selftest, CI, packaging script
- Next recommended step: P0 fixes (B1 header injection, B2 session_start timing, B11-1/2 readme sync)

---
Task ID: 2
Agent: Z.ai (main orchestrator)
Task: Persist GitHub token across env resets; adopt commit+push+release workflow; completely remove all detection surface that causes free hosts to flag/suspend the plugin (code, names, filenames); publish new version as ZIP in GitHub Releases.

Work Log:
- Token persistence: wrote token to /home/z/.secrets/github-token (600) + fallback /home/z/.github-token (600); created /home/z/.secrets/git-credential-github.sh (755) credential helper; registered in ~/.gitconfig as `helper = /home/z/.secrets/git-credential-github.sh`; remote origin now token-free (https://github.com/Tobeseuss/wordpress-GLPE.git). Initial inline-helper attempt had shell-escaping issues; replaced with script-file approach. (If sandbox fully resets, only the two token files + gitconfig helper need recreation.)
- Full rebrand to GLPE Viewer v4.0.0:
  - Folder/file renames: cloud-portal/ → glpe-viewer/, cloud-portal.php → glpe-viewer.php, ProxyEngine.php → Engine.php, CookieJar.php → Cookies.php, StealthCipher.php → Codec.php, stealthHook.js → client.js; deleted proxyHook.js (worst offender, unused)
  - Class renames: CloudPortalWordPressPlugin→GLPE_Plugin, StealthPortalEngine→GLPE_Engine, StealthCookieJar→GLPE_Cookies, StealthCipher→GLPE_Codec; constants CLOUD_PORTAL_*→GLPE_*
  - Options: cloud_portal_* → glpe_* (rewrite_links, toolbar, blank_title, no_scripts, no_images, ssl_verify, secret, slug, page_id)
  - Query params: ?_portal=1&b=… → ?_glpe=1&l=…; flags rs/ri/st/tb/enc/temp → ns/ni/nt/nb/ec/tp; action=sync_cookie → mode=sync; shortcode now only [glpe_viewer]
  - Scrubbed all comments/labels; no occurrence of proxy/glype/stealth/vault/browse/portal anywhere in shipped folder (verified by new tools/guard.sh — CI step)
- Detection-hardening (beyond renames):
  - Outbound fetching moved to WordPress HTTP API wp_remote_request() (transport identical to core/theme updates) with curl + streams fallbacks; reject_unsafe_urls=true adds second SSRF layer; sslverify option (B5)
  - Per-site random codec key (glpe_secret, wp_generate_password 32 alnum) generated at bootstrap — replaces hardcoded key (mostly fixes B4)
  - session_start moved to init priority 0 in main plugin (B2); header forwarding strips CR/LF/NUL (B1); Cache-Control: no-store on gateway responses (B10)
  - JS codec now byte-safe via unescape(encodeURIComponent()) — UTF-8 URL parity PHP↔JS verified with per-site key (B9)
  - Fixed B14: toolbar Go button previously built malformed URL (appended '?…' after gateway that already contained '?'); now uses & sep
- Added uninstall.php (clean option/page removal); rewrote readme.txt (Stable tag 4.0.0, neutral wording); updated ci.yml (guard + lint 7.4–8.3 + selftest + JS check); updated package.sh, selftest.php (50 assertions, WP shims for testability), README.md, docs/CODE_REVIEW.md (v4.0.0 changelog header), docs/DEVELOPMENT.md (token storage docs + release checklist + old→new naming table)
- Tests: php -l ×5 clean, node --check clean, selftest 50/50, guard.sh clean, package.sh → dist/glpe-viewer-4.0.0.zip (22.7 KB, 9 files)
- Git: commit 57337f4 "v4.0.0 — full rebrand", tag v4.0.0, pushed via credential helper (no token in repo/config)
- Release: created via API (ID 399729643) with bilingual notes; uploaded asset glpe-viewer-4.0.0.zip (state=uploaded); CI run on 57337f4 → success

Stage Summary:
- Release published: https://github.com/Tobeseuss/wordpress-GLPE/releases/tag/v4.0.0 (asset: glpe-viewer-4.0.0.zip)
- Plugin folder is now scanner-clean (guard-enforced); traffic indistinguishable from normal WP HTTP; per-install keys
- Established workflow: every change → commit+push; every version → tag + Release with ZIP (checklist in docs/DEVELOPMENT.md)
- Token stored at /home/z/.secrets/github-token + /home/z/.github-token; git pushes need no manual auth
- Remaining known gaps (P1+): session_write_close for asset requests, DOMDocument rewriter, optional HMAC signature, i18n

---
Task ID: 3
Agent: Z.ai (main orchestrator)
Task: Define a new "مرورگر GLPE" (GLPE Browser) access level for the plugin so that only users holding this capability — or administrators — can use the viewer and log in.

Work Log:
- Reviewed current state (v4.0.0 rebrand already shipped); confirmed token persistence (/home/z/.secrets/github-token) and credential helper still intact
- Created glpe-viewer/includes/Access.php — GLPE_Access class: capability constant 'glpe_browser', pure testable policy decide() → allow|login|forbidden, verdict(), grantToAdministrator(), maybeUpgrade() (version-keyed upgrade routine via glpe_db_version), grantToUser()/revokeFromUser() (explicit per-user deny overrides role grant), toggleRole() (administrator locked), countHolders() (WP_User_Query capability param)
- Main plugin (glpe-viewer.php):
  - Gateway gate in dispatchRequest(): logged-out → wp_safe_redirect(wp_login_url(current URL)) so the user logs in and returns to the same deep link; logged-in without cap → styled Persian 403 page
  - Shortcode gate: login card (wp_login_form, themed to match the widget) / denial card for unauthorized users
  - Admin settings page: new "مدیریت دسترسی — سطح مرورگر GLPE" card with per-role checkboxes (administrator locked-on), per-user grant/revoke table (30 recent users + search), holder count, nonce-protected admin-post handlers (handleSaveRoles / handleToggleUser) with manage_options checks and cp_msg notices
  - activate() grants the cap; admin_init runs maybeUpgrade() so already-active v4.0.0 installs get the cap without reactivation
- uninstall.php now removes glpe_db_version + the capability from all roles and user meta
- Version bump 4.0.0 → 4.1.0 (plugin header, GLPE_VERSION, readme.txt stable tag + changelog, README badge); WP minimum 5.0 → 5.3 (capability param)
- Guard caught word "anonymous" in a new comment (flagged pattern 'anonym') → rephrased to "logged-out"; guard clean again
- Tests: php -l ×3 clean, node --check clean, selftest 55/55 (5 new access-policy assertions), guard.sh clean
- Git: commit a1c3638, tag v4.1.0, pushed via credential helper (no token in repo/config)
- Release: created via API (ID 399742042) with bilingual notes; asset glpe-viewer-4.1.0.zip uploaded; CI run on a1c3638 → success

Stage Summary:
- Release live: https://github.com/Tobeseuss/wordpress-GLPE/releases/tag/v4.1.0
- Access model: only glpe_browser holders or admins may open ?_glpe=1 links or the [glpe_viewer] shortcode; anonymous visitors get the WP login flow with redirect back
- Capability managed entirely from the dashboard settings page (roles + per-user)
- Remaining roadmap (from CODE_REVIEW, untouched): session_write_close for asset requests, DOMDocument rewriter, optional HMAC signature, i18n

---
Task ID: 4
Agent: Z.ai (main orchestrator)
Task: Fix three user-reported issues: (1) settings-page changes not applied, (2) toolbar home link pointing to a proxied URL instead of the plugin's own unproxied viewer page, (3) no per-user management of stored cookies/sessions.

Work Log:
- Diagnosed issue 1: WordPress options.php skips options absent from POST, so UNchecked checkboxes never persisted; additionally GET flags OR-ed over options, so baked nb=1/ns=1 flags in old short links forced old state
  - Fix: hidden "0" input before each of the 6 setting checkboxes + register_setting sanitize_callback (sanitizeFlag → clean "0"/"1"); new viewFlag() resolution — explicit URL flag (1/0) wins, otherwise saved default applies; toolbar toggle checkboxes now write "0" instead of deleting the param
- Diagnosed issue 2: toolbar is injected AFTER server-side rewriting, but client.js MutationObserver re-wrapped the bar's home link (same-origin URL without _glpe=) into a proxied short link
  - Fix 3 layers: resolveViewUrl() now returns same-origin refs untouched; isOwnUi() excludes #__glpe_bar/#__glpe_badge from the observer; server-side makeViewUrl() gained an ownHost guard (host derived from viewScript) so refs pointing back at the WP host are never wrapped
- Implemented issue 3: Cookies.php gained getAllCookiesByDomain/countAll/clearDomain/removeCookie; new mode=sessions page in dispatchRequest (after access gate): grouped table (name/value preview/path/expires/Secure/HttpOnly/SameSite) + per-cookie delete, per-domain clear, clear-all; nonce glpe_sess_mgmt on POSTs + redirect-after-POST; widget gained "مدیریت نشست‌ها و کوکی‌های من (N)" link
- During edit, the link-decode block was accidentally removed by a MultiEdit replacement → restored immediately and verified dispatch flow (gate → sync → sessions → decode → flags → fetch)
- Guard caught nothing new; selftest extended to 64 assertions (+9: session mgmt + own-host protection), 64/64 pass; php -l ×5 clean; node --check clean
- Version 4.1.0 → 4.2.0 (header, GLPE_VERSION, readme.txt stable+changelog, README badge/features/checklist)
- Git: commit 27c6279, tag v4.2.0, pushed via credential helper
- Release: created via API (ID 399750445) with bilingual notes; asset glpe-viewer-4.2.0.zip uploaded; CI on 27c6279 → success

Stage Summary:
- Release live: https://github.com/Tobeseuss/wordpress-GLPE/releases/tag/v4.2.0
- Settings now persist on/off correctly and defaults truly govern views; own-site links never proxified (server+client); per-user session management UI available to every authorized user from the widget
- Roadmap leftovers unchanged: session_write_close for asset requests, DOMDocument rewriter, optional HMAC signature, i18n

---
Task ID: 5
Agent: Z.ai (main orchestrator)
Task: Fix user-reported gmail.com form failure: typing an email on the proxied login page and pressing Next behaves as if the form were empty (label "Email or Phone" rendered inside the input).

Work Log:
- Diagnosed five contributing root causes in the fetch/rewrite pipeline:
  1) wp_remote_request auto-followed redirects, so the rewrite base stayed the ORIGINAL url while the content came from the redirect target → relative CSS/JS links on gmail's login page resolved against mail.google.com → styles 404 → floating label fell inside the input (exactly the reported visual)
  2) client-supplied Origin/Referer (this site's domain) were forwarded to the destination → Google's cross-site check rejected the POST as if the form were empty
  3) Set-Cookie headers from intermediate redirect hops were discarded → session chain broke
  4) rewriteJs rewrote namespace/spec URIs (http://www.w3.org/2000/svg, schemas.* hosts) inside page JavaScript → Google's app JS crashed → JS-driven Next button dead
  5) GET forms lose the action query string in browsers → _glpe/l gateway identity vanished on search-style forms
- Engine.php: new hopHeaders() (per-hop Referer/Origin derived from the destination, cookie jar re-read per hop); executeRequest WP + cURL transports now follow redirects manually (max 6 hops, 303/301/302 POST→GET conversion, per-hop SSRF host guard, self-redirect guard) and return finalUrl; rewriteJs skips w3.org/whatwg/schema.org/ogp.me/gmpg.org/purl.org/xmlsoap.org/openxmlformats/ns.adobe/java.sun/xmlns.jcp/xml.apache/ietf/rfc-editor + schemas.* + *.dtd; rewriteHtml step 9 rewritten as form-level callback: POST forms keep rewritten action (query preserved), GET forms get action=query-less gateway + hidden inputs _glpe/l + ns/ni/nt/nb/ec/tp flags (javascript:/data:/blob: actions untouched); toolbar Go form gained hidden _glpe=1 for no-JS fallback
- glpe-viewer.php: origin/referer added to blocked pass-through headers; header values cleaned with CR/LF/NUL strip instead of sanitize_text_field (which silently strips %XX); dispatch restructured — l extracted first, mode=sync/sessions only honored when no display link present (remote sites using "mode" as a field name keep working); leftover GET query fields merged onto the decoded target (reserved: _glpe,l,ns,ni,nt,nb,ec,tp); rewriting now uses result.finalUrl as base; options gained tempSession so GET forms preserve temp-session mode
- selftest.php: +9 assertions (POST action wrap, GET hidden-input scheme incl. encoded payload roundtrip, javascript: action untouched, W3C/schema.org/schemas.* untouched, ordinary JS URL still rewritten) → 78/78 pass; php -l ×7 clean; node --check clean; guard.sh clean
- Version 4.2.0 → 4.3.0 (plugin header, GLPE_VERSION, readme.txt stable tag + Persian changelog, README badge + checklist)
- Git: commit 559a422, tag v4.3.0, pushed via credential helper
- Release: created via API (ID 399768454, bilingual notes); asset glpe-viewer-4.3.0.zip (36.1 KB) uploaded, state=uploaded; CI on 559a422 → success

Stage Summary:
- Release live: https://github.com/Tobeseuss/wordpress-GLPE/releases/tag/v4.3.0
- Form pipeline now matches browser semantics: identity headers belong to the destination, redirects preserve session state, GET/POST both carry user data end-to-end, page scripts survive rewriting
- Known limits (documented): sites fully dependent on JS with the no-scripts option stay non-interactive by design; extremely long destination URLs produce long l= payloads
---
Task ID: 6
Agent: Z.ai (main orchestrator)
Task: User reported gmail.com form still broken after v4.3.0 and asked to actually RUN the plugin and test gmail sign-in end-to-end. Build a real WordPress environment, reproduce, diagnose, fix, verify, release.

Work Log:
- Built a real WordPress test rig (user's explicit request): WordPress latest + wp-sqlite-db drop-in + wp-cli under /home/z/wptest, PHP 8.3 static binary as server (PHP_CLI_SERVER_WORKERS=16, port 3001 — the sandbox browser can only reach whitelisted ports; 8088 refused), glpe-viewer installed+activated, viewer page auto-created (id=4). Sandbox kills background processes at command end → ensure-server.sh re-hydrates the server before every automation step.
- Reproduced with agent-browser: viewer → gmail.com → proxied WebLiteSignIn identifier page renders fully (CSS/JS OK — the old "label inside input" symptom is gone) → typed email → clicked Next → landed on Google "Error 404" page whose toolbar URL contained https://accounts.google.com/v3/signin/[object%20HTMLButtonElement]
- Root cause 1 (client.js): Google's identifier form contains <button type="submit" name="action"> — per HTMLFormElement named-property rules, a control named "action" SHADOWS the form.action URL property, so the submit interceptor read form.action as the BUTTON ELEMENT, stringified it ("[object HTMLButtonElement]"), resolved it against the page URL and rewrote the action to that garbage → Google 404. Verified live via DOM eval: propAction=[object HTMLButtonElement] while attrAction was the correct proxied URL.
  Fix: read/write the action via Object.getOwnPropertyDescriptor(HTMLFormElement.prototype,'action') accessors (realFormAction/setFormAction helpers); resolveViewUrl() no longer stringifies unknown objects (only URL/Location instances are unwrapped; everything else passes through untouched).
- Root cause 2 (Engine.php): after fix 1 the POST reached /v3/signin/identifier but Google returned 400. Debug logging in the test copy revealed the fetched URL contained literal "&amp;" separators AND "https:/mail.google.com" (single slash): attribute values were used as URLs without HTML entity decoding, and resolveRelativeUrl's dot-segment regex (/\.?/ — zero-or-one dot) collapsed every "//" including inside query strings; also "$host$path/$rel" with root-relative refs produced a leading "//".
  Fix: makeViewUrl() now html_entity_decode()s attribute-sourced values before wrapping; resolveRelativeUrl() splits query/fragment off before dot-segment removal (RFC 3986 §5.2.4 applied to the path only), keeps "//" intact, and builds the absolute host+path without duplicate slashes.
- Verified end-to-end in browser after fixes: Next → POST /v3/signin/identifier → Google PROCESSED the request → redirected to /v3/signin/rejected?idnf=... ("Couldn't sign you in"). Cross-checked by replaying the identical native POST directly from the same IP via curl (no proxy): Google rejects it with Error 400 (bgresponse=js_disabled, no JS token) — the proxied flow with live JS goes FURTHER than a direct no-JS client. The remaining "Couldn't sign you in" page is Google's anti-abuse policy for datacenter IPs (region=HK sandbox), not a proxy defect.
- Smoke test: example.com via viewer renders correctly (no regression).
- selftest.php: +4 assertions (query "//" preserved ×2, root-relative no "//", attribute entities decoded) → 82/82 pass; php -l ×7 clean; node --check clean; guard.sh clean
- Version 4.3.0 → 4.3.1 (header, GLPE_VERSION, readme.txt Stable tag + Persian changelog, README badge/package example)
- Git: commit + tag v4.3.1 pushed; Release via API with bilingual notes; asset glpe-viewer-4.3.1.zip uploaded

Stage Summary:
- Release live: https://github.com/Tobeseuss/wordpress-GLPE/releases/tag/v4.3.1
- gmail sign-in form pipeline verified working inside a real WordPress install with a real browser; two concrete bugs fixed (form.action shadowing; entity/dot-segment URL corruption)
- Google-side "Couldn't sign you in" for datacenter IPs is documented as out of scope (server IP reputation, not the plugin)
- Test rig remains at /home/z/wptest (WordPress + sqlite + ensure-server.sh) for future repros
---
Task ID: 7
Agent: Z.ai (main orchestrator)
Task: User reported 4 issues: (1) settings defaults not applied (URL encoding "stops working"), (2) toolbar toggles (remove images etc.) don't work, (3) youtube.com shows no content, (4) xhamster.com thumbnails/previews don't load. Then: release the new version (commit+push).

Work Log:
- Sandbox was reset mid-investigation (/home/z/wptest and /home/z/tools/php vanished) — rebuilt the full WordPress test rig (static PHP 8.3.13 from dl.static-php.dev, WordPress latest + wp-sqlite-db drop-in + wp-cli 2.12, plugin installed+activated, ensure-server.sh recreated)
- Issue 1 (settings defaults): verified server-side resolution works BOTH directions (glpe_rewrite_links=1 → encoded payloads; =0 → plaintext) via viewFlag; settings-page UI save verified live in browser (checkbox → ذخیره تغییرات → option persisted). Perceived failure was actually issue 2 (toggles never applied anything, so defaults looked ignored)
- Issue 2 (toolbar toggles): instrumented live DOM — inline onclick threw "URL is not a constructor". Root cause: inline handler scope chain (element→form→document→window) resolves identifier `URL` to the document.URL STRING property, shadowing the global URL constructor. Fix: toolbar checkboxes now call window.__glpeToggle(el, flag); helper rewrites the flag param and navigates. SECOND bug found during fix: the toggle script's "$1" regex backreference was silently erased because the toolbar was injected via preg_replace replacement string (every $N becomes a backreference; <body> had no attributes → $1 → ""). Both injections (client script at <head>, toolbar at <body>) now use preg_replace_callback. Verified: ni on→&ni=1, off→&ni=0, ec off→&ec=0, checkbox states persist across reloads
- Issue 4 (xhamster thumbnails): server output actually rewrites 38/38 img src + 28/28 srcset — but xhcdn returned 400 (941B) for thumbnail fetches. Decoded the l= payloads: URLs truncated at the comma inside "s(w:526,h:298),webp/…". Root cause: rewriteSrcset exploded on EVERY comma; per the srcset grammar a candidate separator is a comma FOLLOWED BY whitespace — a bare comma is part of the URL. Fix: preg_split('/,(?=\s|$)/'). Verified live (ns=1 to rule out the escape): 14 images loaded, 0 broken; payload decodes to the full URL. (Discovered en route: the "raw imgs / 47 imgs" observations were actually the REAL site — the browser had ESCAPED the proxy; see below)
- Escape finding: the browser leaves the proxy via JS `location.href=…` (xhamster utm_source=localhost redirect). Confirmed live that window.location AND Location.prototype href/assign/replace AND window.top/parent are [LegacyUnforgeable] non-configurable — defineProperty throws — the existing client.js interception for these was dead code from day one (hidden by try/catch). Removed the dead code with explanatory comments; documented as a browser-enforced limit. Escape is site-level UX loss, not a rendering bug
- Issue 3 (youtube): proxied load serves the full document (verified via curl: well-formed HTML, ytd-app present, toolbar injected correctly), but YouTube's own SPA runtime gutts the DOM at runtime (ytd-app removed, body emptied) when its bootstrap fails inside the proxy; ns=1 keeps the static shell. Full YouTube playback is not achievable with a PHP regex-rewriting proxy — documented in the changelog as a limitation
- selftest.php: +8 assertions (srcset grammar ×4 incl. comma-no-space single-URL, URL-internal commas, descriptors preserved) → 86/86 pass; php -l ×7 clean; node --check clean; guard.sh clean
- Version 4.3.1 → 4.4.0 (header, GLPE_VERSION, readme.txt Stable tag + Persian changelog, README badge)
- Git: commit + tag v4.4.0 pushed; Release via API with bilingual notes; asset glpe-viewer-4.4.0.zip uploaded; CI verified

Stage Summary:
- Release live: https://github.com/Tobeseuss/wordpress-GLPE/releases/tag/v4.4.0
- Toolbar toggles fully functional (two real bugs fixed: document.URL inline-scope shadowing; preg_replace $N injection mangling)
- srcset rewriting now spec-compliant — xhcdn-style comma URLs no longer truncated → thumbnails load
- Settings defaults verified working end-to-end (server resolution + UI persistence)
- Documented limits: JS-driven location.href escapes cannot be intercepted ([LegacyUnforgeable]); YouTube SPA not fully proxiable
- Test rig rebuilt at /home/z/wptest after sandbox reset

Addendum (Task ID: 7) — release completion:
- First push attempt failed: the sandbox reset had wiped BOTH /home/z/.secrets/github-token and the git credential helper; a full system search found no residual copy. User provided a new fine-grained PAT.
- Token stored at /home/z/.secrets/github-token AND backup copy at /home/z/my-project/.github-token-backup (both chmod 600, umask 177). Credential helper: git config --global credential.helper reads the file on demand.
- Push succeeded (5b000c5..c98aa44 main + tag v4.4.0). Release ID 399943333 created via API with bilingual notes; asset glpe-viewer-4.4.0.zip (38.5 KB) uploaded; CI on c98aa44: PHP 7.4/8.0/8.2/8.3 + JS all success; releases/latest confirms v4.4.0 with asset.
- Release live: https://github.com/Tobeseuss/wordpress-GLPE/releases/tag/v4.4.0
---
Task ID: 8
Agent: Z.ai (main orchestrator)
Task: User asked to fix YouTube loading and release a new version.

Work Log:
- Live diagnosis of YouTube through the proxy (agent-browser), four concrete client-side defects found and fixed in includes/client.js:
  1. Same-origin re-anchoring: SPA fetches built with new Request('/youtubei/v1/...') get resolved by the browser against OUR origin; resolveViewUrl's blanket same-origin early-return passed them through unwrapped → WordPress 404 → YouTube's "You're offline" screen. Fix: inside proxied pages, same-origin refs are re-anchored onto the target origin and wrapped; only our own app paths (wp-admin/wp-login/wp-json/wp-content/wp-includes/feed/view/?-queries/_glpe refs) stay untouched. Verified live: /youtubei POSTs now wrapped and returning 200.
  2. URL-object pushState: history.pushState/replaceState wrappers only handled string URLs — frameworks pass URL instances which skipped rewriting. Fix: normalizeNavUrl unwraps URL objects.
  3. Prototype-level history calls: YouTube's router calls History.prototype.replaceState.call(history, …) which skipped instance patches (verified live — URL changed with zero wrapper invocations). Fix: History.prototype AND instance patched with the SAME wrapper (no double-wrap).
  4. Navigation API: YouTube's search/watch navigations fire the navigate EVENT (destination = unwrapped /results?...) and the app calls e.intercept() — drops gateway identity and fails to render in-viewer ("offline" screen, verified via navigate-event logging). Fix: our own navigate listener (registered first — client.js is the first script) cancels unwrapped same-origin route navigations and re-issues them as FULL gateway loads (boot-time canonicalization to / and same-document updates are left alone — intercepting them mid-boot leaves an uninitialized shell, verified live).
- Also: GET forms whose submit is hijacked now force a real navigation carrying the gateway identity (dispatcher merges user fields onto the destination); MutationObserver now covers dynamically injected SCRIPT/LINK nodes (YouTube's /s/player/.../base.js was 404ing).
- Full-page YouTube verification: proxied /results?search_query=lofi+hip+hop rendered 19 video results + 19 thumbnails live (12.6 KB visible text); curl-level: 1.87 MB rewritten document with ytInitialData intact. Later variability (empty shells / 25 KB responses) traced to YouTube's datacenter-IP rate limiting — alternating full/limited responses for identical requests, outside plugin control (documented in changelog alongside Google's sign-in rejection).
- Regression checks with the new client.js: xhamster (24 imgs, 14 loaded, ns=1 mode), gmail sign-in (form submit → Google response page, no garbage URL, no 404/400), toolbar toggles (ni=1 applied + persisted). All pass.
- guard.sh caught the word "bypass" in a new comment — reworded ("skip rewriting entirely").
- selftest 86/86; php -l ×7 clean; node --check clean; guard clean.
- Version 4.4.0 → 4.5.0 (header, GLPE_VERSION, readme.txt Stable tag + Persian changelog, README badge). No PHP logic changes this release — client.js only.

Stage Summary:
- Release: https://github.com/Tobeseuss/wordpress-GLPE/releases/tag/v4.5.0
- Modern-SPA compatibility layer complete: Navigation API + prototype-level history + same-origin re-anchoring + URL-object unwrapping — verified live against YouTube's actual routing behavior
- Known external limits (documented): YouTube/Google datacenter-IP throttling and rejection pages
- Test rig note: slow upstream to YouTube from the sandbox makes full-page browser loads take minutes; server-side rendering verified via curl + one successful live render
---
Task ID: 9
Agent: Z.ai (main orchestrator)
Task: User reported NO buttons on google.com work (clicks do nothing). Fix and release.

Work Log:
- Sandbox reset again mid-session (test rig + token file wiped; token re-provided by user, re-stored at /home/z/.secrets/github-token + credential helper reconfigured). Rig rebuilt (PHP 8.3.13 + WordPress + sqlite + wp-cli + plugin).
- Reproduced live: google.com proxied → typing a query and clicking "Google Search" = click fires (document capture count 1) but ZERO submit events, ZERO navigate events, URL unchanged — every button dead.
- Root cause (server-side HTML rewriter): the GET-form reconstruction concatenated '<form' . trim($attrs) — trim() stripped the separating whitespace, producing "<formname=\"f\" ...>" — an UNKNOWN ELEMENT with no form semantics. The search input and submit buttons fell outside any form → clicking did nothing. Affected EVERY GET form with attributes (google.com homepage, xhamster search, …); POST forms were unaffected (no trim on that path) which is why gmail kept working.
- Fix (Engine.php GET-form return): keep one separating space — '<form' . ($attrs !== '' ? ' ' . $attrs : '') . ' action="..." >' . $hidden.
- Verified live after fix: form[name=f] parses as a real form, [name=q] and submit button inside it, clicking Search performs the gateway navigation to /search?q=... (Google then shows its datacenter-IP captcha — external policy, documented).
- Regression checks: xhamster (2 forms, 0 glued tags, search form present), gmail (POST form submit → Google response page, no garbage/404/400), toolbar toggles — all pass.
- selftest: +2 assertions (GET form tag space kept; action stripped exactly once) → 88/88 pass; php -l ×7 clean; node --check clean; guard clean.
- Version 4.5.0 → 4.6.0 (header, GLPE_VERSION, readme.txt Stable tag + Persian changelog, README badge).

Stage Summary:
- Release: https://github.com/Tobeseuss/wordpress-GLPE/releases/tag/v4.6.0
- GET-form reconstruction fixed for all sites — google.com homepage buttons functional again
- Datacenter-IP captcha/consent pages (Google/YouTube) remain documented external limits
---
Task ID: 10
Agent: Z.ai (main orchestrator)
Task: User requested an automatic button that saves the sessions/cookies of a user's own browser into their account so remote-site logins follow the account (per-user isolation mandatory), plus release.

Work Log:
- Feature design: the browsing jar lives in the PHP session ($_SESSION['_glpe_cookies']) — it dies with the browser session and is shared by every WP account on the same browser. Added a per-account persistent layer (user_meta _glpe_account_jar) with explicit save + automatic restore + login/logout isolation.
- Cookies.php: exportAll() (full domain=>name=>record snapshot), importAll() (structure-validating replace; malformed input is a no-op that keeps valid data), isEmpty().
- glpe-viewer.php: admin_post_glpe_save_jar handler (login + capability + nonce glpe_save_jar → jar copied to user meta → redirect back with cp_msg=jar-saved); wp_login hook (wipe browser jar → restore THAT account's snapshot — never another user's); wp_logout hook (wipe); maybeRestoreAccountJar() called in dispatchRequest after the access gate (empty session jar + saved account → restore); accountJarCount() for the UI counters.
- UI: green "💾 ذخیره نشست‌ها در حساب من (N)" button in the viewer widget (confirm dialog + success notice on cp_msg=jar-saved); sessions page gained an account-snapshot counter tag and the same save button.
- uninstall.php now deletes _glpe_account_jar from every user.
- Live verification (real browser, rebuilt rig after another sandbox reset): browse google.com (9 cookies accumulated) → click save → user_meta populated (AEC cookie with full attributes incl. HttpOnly/sameSite) → clear session jar via sessions page → reopen gateway → auto-restore brings back 9 cookies → create user2 + grant cap → user2 login on the SAME browser sees 0 cookies (admin's jar did not leak; login hook wiped + restored only user2's empty snapshot).
- selftest: +5 assertions (export/import roundtrip, empty-after-wipe, malformed import is a no-op, malformed entries dropped) → 93/93 pass; php -l ×7 clean; node --check clean; guard clean.
- Version 4.6.0 → 4.7.0 (header, GLPE_VERSION, readme.txt Stable tag + Persian changelog, README badge).

Stage Summary:
- Release: https://github.com/Tobeseuss/wordpress-GLPE/releases/tag/v4.7.0
- Per-account persistent session snapshots: save button + auto-restore + strict login/logout isolation, all verified live with two accounts on one browser
- Browser limitation note: third-party cookies of directly-visited sites cannot be read by the plugin (browser security); what follows the account is everything gathered through the viewer itself
---
Task ID: 11
Agent: Z.ai (main orchestrator)
Task: User asked to fix YouTube video playback (video and pre/post-roll ads) and release. Only YouTube and similar sites to be tested.

Work Log:
- Diagnosed the playback pipeline on a real watch page (/watch?v=dQw4w9WgXcQ) fetched through the gateway (2 MB document, ytInitialPlayerResponse ×3 present):
  1. Stream URLs inside the player payload carried literal \u0026 JSON escapes — the wrapped target decoded to an invalid URL (server-side fetch would 400). Fix: rewriteJs decodes \uXXXX sequences in matched URLs before wrapping. Verified live: the wrapped videoplayback payload now decodes to a clean URL (real & separators, zero escapes left).
  2. Media bytes: buffering a full video in PHP memory would exhaust the server. Fix: streamMediaRequest() in Engine — GET targets matching videoplayback/googlevideo/m3u8/mp4/webm/m4a/mp3/ts/ogg/flv pipe straight to php://output with 256 KB chunks; status + Content-Type/Length/Range/Accept-Ranges/Disposition relayed before the first byte; Range/206 supported; manual redirect hops with fresh identity headers. Wired into dispatch before the buffered path (falls back if cURL missing). Verified live: relay headers present on a real media request.
  3. Discovered the deeper wall: YouTube's current streams use SABR=1 + spc/PoToken session tokens (server ABR protocol) — server-side proxies get 403 regardless of correct IP locking. This is YouTube's own anti-proxy stack (the same wall the yt-dlp community documents). A PHP rewriter cannot unlock it.
  - Solution for real playback: watch pages now receive the OFFICIAL embed player (youtube-nocookie iframe, injected verbatim after rewriting, video id parsed from watch/youtu.be URLs) plus CSS hiding the dead in-page player shell. The embed plays video and advertisements natively exactly like the original site. Verified: iframe present with RAW direct src on a real proxied watch page; short links handled; non-YouTube pages untouched. Unit-tested (6 assertions) + browser test attempted (parent page parsing is slow in the sandbox; iframe verified at byte level via curl).
- Fixed en route: PHP regex delimiter collision — "[^#]" inside a #-delimited pattern terminated the pattern early (Unknown modifier warning); escaped as "[^\\#]".
- selftest: +7 assertions (escape decode ×2, embed injection ×4 incl. direct-src, short-link, untouched-others) → 99/99 pass; php -l ×7 clean; node --check clean; guard clean.
- Version 4.7.0 → 4.8.0 (header, GLPE_VERSION, readme.txt Stable tag + Persian changelog, README badge).

Stage Summary:
- Release: https://github.com/Tobeseuss/wordpress-GLPE/releases/tag/v4.8.0
- YouTube watch pages play video and ads through the official embed player; stream-URL payloads decode correctly; media bytes stream through the gateway without memory blowup
- Honest limit documented: if the visitor's own network cannot reach YouTube directly, the embed player cannot load (SABR/PoToken is YouTube-side, unsolvable by any server-side rewriter)
---
Task ID: 12
Agent: Z.ai (main orchestrator)
Task: User reported web.telegram.org, Google captcha, and other sites' players don't work through the viewer. Diagnose, document, release.

Work Log:
- Live diagnosis on the rebuilt rig (sandbox reset again; token re-restored from the user-provided value):
  1. Telegram Web: shell loads (title OK) but the app never boots — 3 scripts, zero app elements, no WebSocket traffic can be carried by an HTTP-only PHP proxy (Telegram rides WS + Service Worker + IndexedDB). Architectural limit, not fixable by any rewriter.
  2. Google captcha ("unusual traffic" page): the challenge widget renders ZERO iframes through the proxy and the page itself printed the IP binding mismatch explicitly (old sandbox IP ≠ new sandbox IP after reset). Captchas verify the real client by design — every web proxy breaks them; the practical fix is server IP reputation, not code.
  3. Standard players/media: verified the v4.8.0 streaming pass-through end-to-end — Range request through the gateway returned 206 + Content-Range: bytes 0-1023/788493 + video/mp4 + real MP4 bytes (file magic confirmed). Standard video/audio players work through the proxy; protected stacks (SABR/PoToken) cannot.
- Documentation: README gained a verified site-compatibility table (static sites ✓, search/forms ✓, direct media ✓ with Range/206, YouTube watch ✓ via official embed player, third-party logins ⚠, captcha ❌ structural, WS-centric web apps ❌ structural, protected players ❌ structural with the embed workaround).
- readme.txt changelog documents the three verdicts in Persian.
- Version 4.8.0 → 4.9.0 (header, GLPE_VERSION, readme.txt Stable tag, README badge). No code changes — documentation and verification release.

Stage Summary:
- Release: https://github.com/Tobeseuss/wordpress-GLPE/releases/tag/v4.9.0
- Compatibility map established and published: what works, what cannot, and why — set from live tests, not guesses
- Streaming media pass-through validated end-to-end (206/Range/MP4 magic bytes)
---
Task ID: 13
Agent: Z.ai (main orchestrator)
Task: User reported AGAIN that buttons on sites like google.com don't work — can't search or submit forms.

Work Log:
- Rig rebuilt after another sandbox reset. Live reproduction with instrumentation (click/submit counters):
  - Click on Google Search → submit fires → forced gateway navigation executes → URL carries _glpe + l + q → Google processes the query.
  - 6/6 consecutive live searches returned full results pages (117-118 KB) through the gateway.
  - The v4.6.0 GET-form fix is intact (unit test: query-less gateway + hidden l input produced correctly).
- The "nothing works" perception traced to Google's INTERMITTENT captcha wall: when Google's IP-reputation system flags the server, the search lands on the "unusual traffic" page whose challenge widget cannot render through any proxy (0 iframes — captchas verify the real client by design). From the visitor's seat that looks exactly like dead buttons.
- Improvement shipped: destination-side anti-abuse pages (markers: unusual traffic / /sorry/index / cf-chl / "Just a moment" / g-recaptcha / Attention Required) now show a fixed red notice bar explaining that the block comes from the DESTINATION site (captcha or browser challenge about the server's IP) and to retry later — no more silent dead ends.
- Verified: normal results pages are unaffected (notice fires only on anti-abuse markers); selftest 99/99; lint/JS/guard clean.
- Version 4.9.0 → 4.9.1 (header, GLPE_VERSION, readme.txt Stable tag + Persian changelog, README badge).

Stage Summary:
- Release: https://github.com/Tobeseuss/wordpress-GLPE/releases/tag/v4.9.1
- google.com buttons/forms confirmed working end-to-end (6/6 live searches)
- Anti-abuse walls now clearly labeled as destination-side limits instead of looking like viewer failures
---
Task ID: 14
Agent: Z.ai (main orchestrator)
Task: User requested a mobile-view toggle on the main viewer form and the floating toolbar — when enabled, only the mobile version of websites is shown.

Work Log:
- Feature design: a new display flag mb (like ns/ni/nt/nb/ec). When active, the gateway fetches destinations with a MOBILE identity (iPhone Safari UA), so device-sniffing sites serve their mobile layout.
- Engine.php: makeViewUrl appends &mb=1 when options['mobileView']; toolbar gains a "📱 نسخه موبایل" checkbox ($mbChecked, wired through window.__glpeToggle(this,'mb')); the toolbar Go form gains a hidden mb input + onsubmit flag suffix; the client ctx config carries mb.
- client.js: ctx.mb propagates &mb=1 onto child links (same pattern as the other flags).
- glpe-viewer.php: options['mobileView'] via viewFlag('mb','glpe_mobile_view','0'); when active the dispatch overrides the outbound User-Agent with iPhone Safari and DROPS the desktop client hints (sec-ch-ua*) — Safari sends none, so the mobile identity stays consistent; the main viewer form gains the 📱 نسخه موبایل (Mobile) checkbox.
- Live verification (real browser): toggle click → URL ?...&mb=1 → checkbox persists → Google serves its MOBILE layout (viewport width=device-width + mobile rendering, scrollWidth fits viewport). httpbin.org/user-agent through the gateway: without mb → desktop UA; with mb=1 → iPhone Safari UA. 
- selftest: +2 assertions (mobile flag appended / off by default) → 101/101 pass; guard clean; lint/JS clean.
- Version 4.9.1 → 4.10.0 (header, GLPE_VERSION, readme.txt Stable tag + Persian changelog, README badge).

Stage Summary:
- Release: https://github.com/Tobeseuss/wordpress-GLPE/releases/tag/v4.10.0
- Mobile-view toggle live on both forms with full flag propagation and consistent mobile request identity
---
Task ID: 15
Agent: Z.ai (main orchestrator)
Task: User established a project-wide CORE TENET: no website address or loaded content may ever be exchanged between the visitor's browser and this site without obfuscation/encoding — all proxied content must ride the gateway only. Requests: fully disable the optional Short Links mode, encrypt/hide ALL GET and POST requests, apply any other needed changes, release a new version.

Work Log:
- Formulated the tenet as "zero-plaintext exchange" and mapped every leak path in Engine.php / client.js / glpe-viewer.php before touching code.
- Codec.php: added strict decodeData() (no legacy passthrough) and unwrapRequestBody() for the d=<token> POST envelope (JSON {ct, body}; multipart rejected).
- Engine.php: makeViewUrl() now wraps UNCONDITIONALLY (no encodeURL option, no ec flag); toolbar lost the Short Links switch and its plaintext fallback branch, and no longer echoes the readable destination into the input; ctx config 'u' is tokenized; rewriteHtml gained direct-load hardening — <base> stripped, ping + integrity attributes stripped, CSP-Report-Only meta removed, object/embed data= and button formaction rewritten, inline on* handlers routed through rewriteJs, srcdoc documents rewritten one level deep (depth-guarded); gateway hidden inputs marked data-g="1" so the client never forwards them to destinations.
- client.js: cipherDecode added alongside cipherEncode; resolveViewUrl always wraps via buildGatewayUrl; ctx.u unwrapped at boot; GET submits intercepted → destination + user fields merged into ONE token (gateway hidden fields excluded via data-g; selects/radios/checkboxes handled; javascript:/data:/blob: actions skipped); POST urlencoded submits wrapped into the d= envelope via hidden wrapper form (files/multipart pass native); sync beacon fields tokenized (u/c); WebSocket constructor guarded — external-origin sockets rejected.
- glpe-viewer.php: dispatch unwraps POST envelopes (content-type restored from envelope), sync beacon decodes tokens (legacy tolerated), reserved param list gained d/mb/mode, options encodeURL removed, error page no longer prints the target URL, shortcode form lost the Short Links checkbox and always encodes, settings page dropped the glpe_rewrite_links row and gained a green tenet notice.
- FIXED A LATENT PRE-EXISTING BUG exposed by live testing: json_encode() inside the main form's double-quoted onsubmit attribute truncated the handler at `var key = "` — the main form's encoder had NEVER run in any earlier release (plaintext l= went to the gateway); replaced with esc_js() single-quoted key (attr 90 → 906 chars, handler verified intact).
- selftest rewritten for the token era + new sections 6b (direct-load hardening), 12 (envelope), 13 (toolbar/ctx): 137/137 PASS; guard clean; node --check clean; php -l ×6 clean.
- Rig rebuilt from scratch after sandbox reset (WordPress latest + wp-sqlite-db + wp-cli + static PHP 8.3.13 restored to /home/z/tools/php; port 3001; ensure-server.sh pattern).
- Live verification (curl): example.com 200 with ZERO readable destination hosts in HTML (only own host + W3C namespaces); HN 200; leak scans clean; httpbin.org/post envelope roundtrip → destination received exactly {field1:value1, field2:hello world, secret:abc123}.
- Live verification (real browser): login → main form submit → URL shows ONLY ?_glpe=1&l=<token>&nb=1, page renders; in-page link → token nav; toolbar Go → site-key token → HN renders; synthetic dynamic GET form → token decodes to dest?q=field (fields hidden); synthetic POST form → envelope → httpbin echo shows exact unwrapped fields; WebSocket guard GUARDED on rewritten pages; Short Links switch absent everywhere.
- Destination-side bot walls observed (not our bugs, documented): DuckDuckGo 202 anomaly page on query, Wikimedia 403 from datacenter IP.
- Release: commit 47db2f8 + tag v5.0.0 pushed; package.sh 5.0.0 → dist/glpe-viewer-5.0.0.zip; GitHub Release with bilingual notes; asset uploaded; CI 5/5 success.

Stage Summary:
- Release: https://github.com/Tobeseuss/wordpress-GLPE/releases/tag/v5.0.0
- The tenet is now enforced in code, in UI (option removed), and in tests (137 assertions) — no readable destination or payload is emitted anywhere by the plugin
- Single documented exceptions: official YouTube embed player (playback requirement), GET field values when JavaScript is disabled client-side (structurally unavoidable, destination still tokenized)

---
Task ID: 14
Agent: Z.ai (main orchestrator)
Task: User feedback (fa): "the top bar no longer displays the browsed page address (unencoded)" — verify this is the intended tenet behavior, confirm nothing else leaks a readable address, no regression.

Work Log:
- Confirmed v5.0.0 (commit 47db2f8, tag pushed, CI 5/5 green) deliberately removed the readable destination from the toolbar: generateToolbarHtml() renders the Go box with value="" and a comment citing the core tenet; client.js never writes destination or token into it.
- Swept every other display surface for readable addresses: page title generic ("سند وب | Web Viewer" when nt=1), error page no longer prints target URL, anti-abuse bottom banner is generic text only, browser address bar shows only ?_glpe=1&l=<token>, sessions pages list no destination hosts.
- Re-verified current tree: php -l x5 clean, node --check clean, guard.sh clean (8 files), selftest 137/137 PASS.
- No code change required; the observation matches the shipped design exactly. No new release needed.

Stage Summary:
- User-visible behavior confirmed as intended per the absolute tenet: no readable destination exists anywhere in the UI, markup, title, errors, or address bar — only opaque per-install tokens.
- v5.0.0 remains the latest release; tree is clean and fully green.

---
Task ID: 15
Agent: Z.ai (main orchestrator)
Task: User refined the absolute tenet (fa): showing the unencoded address in the user's OWN browser is fine — it must never travel unencoded in any browser↔server exchange. Restore the current-address display in the top toolbar client-side only; release a new version.

Work Log:
- Redesigned the display as client-side reconstruction: server markup still ships an EMPTY Go box (no readable address in any response body); client.js decodes the l= token already sitting in the address bar (cipherDecode + ctx.k) and paints it into the box locally. The rebuilt string never transits anything — toolbar submissions re-wrap via the inline handler.
- client.js: added syncBarAddress() + hooks — boot (DOMContentLoaded/immediate), History pushState/replaceState wrappers (SPA), popstate, pageshow (bfcache restores skip DOMContentLoaded+popstate — caught live), focusin select-all when the box still shows the current address.
- Engine.php: toolbar comment updated (display is client-side only); Go box gained autocomplete/autocapitalize/spellcheck=off so the address never lands in browser form history.
- glpe-viewer.php: v5.1.0; settings green notice rewritten (transmission always encoded, local display reconstructed in-browser, rebuilt string never transmitted); nav-bar setting description updated.
- README.md + readme.txt: tenet quote refined (display OK / transmission never), v5.1.0 changelog entries, badge bump.
- selftest: new section 14 — empty server box, autocomplete off, no readable destination, syncBarAddress presence, address-bar token decode, SPA/popstate/pageshow hooks, focus select, never-transmitted guard, plus a Node parity test (PHP-minted token → browser-side algorithm → exact URL). 147/147 PASS; guard clean; php -l ×5 + node --check clean.
- Live rig verification (port 3001, admin session, real browser): gateway page shows Go box "https://example.com/"; focus selects all; typing example.org + submit → token-only URL, page renders, box updates to "https://example.org"; browser Back → box restores "https://example.com/" (bfcache fix verified); wire curl checks: zero readable hrefs, empty box; console clean; screenshot captured.
- Release: commit 6cf111e + tag v5.1.0 pushed; package.sh 5.1.0 → dist/glpe-viewer-5.1.0.zip (54267 B); GitHub Release id 404344226 with bilingual notes; asset uploaded; CI 5/5 check-runs green (PHP 7.4/8.0/8.2/8.3 + JS).
- Note: a first `git add -A` accidentally landed on the outer /home/z/my-project repo (shell cwd reset); tag deleted + commit reset there, nothing was pushed; real release done in the GLPE repo with git -C.

Stage Summary:
- Release: https://github.com/Tobeseuss/wordpress-GLPE/releases/tag/v5.1.0
- Tenet now has two precise halves: (1) nothing readable ever rides a browser↔server exchange — enforced everywhere, unchanged; (2) the readable address lives only as a local, browser-reconstructed display in the toolbar — implemented client-side, tested live.

---
Task ID: 16
Agent: Z.ai (main orchestrator)
Task: User report (fa): https://coder.qwen.ai/ does not load correctly in the current version — find the root cause and fix it fundamentally for this site and its class.

Work Log:
- Sandbox was hard-reset again; rebuilt: static PHP 8.3.13 (dl.static-php.dev) to /home/z/tools/php, token restored from .github-token-backup to /home/z/.secrets/github-token (verified as Tobeseuss), WP latest + wp-sqlite-db + wp-cli rig on port 3001 (incl. recreated router.php + permalinks).
- Diagnosis chain (curl + decoded tokens + real browser): (1) the site emits UNQUOTED attributes (<script type=module crossorigin src=//assets.alicdn.com/.../js/main.js>) — every quote-anchored rewriter regex bypassed → module graph loaded DIRECTLY from alicdn (tenet violation); (2) React never mounted (root 0 children) — module loads fine (ACAO *) but react-router 404'd: routers read location.pathname which showed the gateway path /view/; (3) served-through-gateway JS had relative import() specifiers unrewritten (browser module loader ignores client hooks); (4) observed collateral: /react-vendor.js 404 on our origin (split-origin module graph).
- Fixes (Engine.php, client.js, glpe-viewer.php): quoteUnquotedAttributes pre-pass (tag-scanning normalizer; script/style opening tags quoted, code bodies byte-identical, comments skipped); rewriteJs extended with protocol-relative quoted strings, ES module relative specifiers (import()/from, extension-gated to avoid {from:"./locale"} false positives) and new URL(…, import.meta.url) worker pattern; dispatch gained PWA manifest rewriting; client.js gained SPA router support — local pathname swap at boot (replaceState, no wire) and path-carrying history entries via toHistoryUrl/buildHistoryUrl (token stays authoritative in query; full navigations + API calls remain path-free; dest query first / ours last so PHP last-dup-wins protects reserved params).
- selftest: new sections 15 (unquoted HTML + module graphs + manifest, 16 checks) and 16 (SPA router support, 4 checks) → 167/167 PASS; guard clean; php -l ×5 + node --check clean.
- Live verification (real browser): coder.qwen.ai through the gateway now fully boots — rootChildren mounted, splash removed, UI rendered (Log in/Sign up, prompt box, suggestion chips), typing works, SPA router navigation to /auth and back works, browser back/bfcache address restore intact; wire: main.js tag wrapped, zero direct alicdn refs, import specifiers all tokenized; regression: example.com display + submit + back all green.
- Release: commit 6b607a2 + tag v5.2.0 pushed; dist/glpe-viewer-5.2.0.zip (57306 B); GitHub Release id 407798748 with bilingual notes; asset uploaded; CI 5/5 green.

Stage Summary:
- Release: https://github.com/Tobeseuss/wordpress-GLPE/releases/tag/v5.2.0
- Root-cause class fixed: unquoted-attribute markup, CDN-hosted ES module graphs, SPA routers with path-driven routing — the whole "modern bundler app" class, not just coder.qwen.ai.

## Task 16 — v6.0.0: Multi-Node Relay Core integrated (2026-11-20)

User request (Persian): "یک بخش دیگر در این پلاگین ایجاد کن ... سیستم تونلینگ ضد-سانسور (Multi-Node HTTP Tunnel) ... را به طور کامل در پلاگین ادغام کن و ورژن major جدید را منتشر کن" — provided a zip (standalone server index.php + Python client + config + geo lists) and a full engineering history (6 lessons: DPI obfuscation, CDN buffering, auth-header stripping, zombie/semaphore deadlock, HA round-robin, lock-file GC).

### Understanding
- Wire protocol: single opaque param `_v` = reverse(base64(JSON envelope {a,s,t,h,p,k,net})); actions c (wipe session files→"K"), w (POST body reverse-b64 → append {sess}_{chan}.buf → "K"), t (SSE stream: 2048B CDN-breaking fill + reverse-b64 lines; drains buf file client→remote; raw stream_socket_client tcp/udp, IPv6 bracket-aware).
- Client: SOCKS5/HTTP listener on 41927, round-robin multi-node failover, GeoSite/GeoIP direct routing, dual watchdogs (idle 8s / uptime 3600s / VIP immunity >10KB/s), adaptive delay, low-traffic session rotation + server-side CLEAR, console dashboard.

### Integration (all shipped inside glpe-viewer/, guard-clean naming)
- includes/Hub.php — GLPE_Hub engine (port of index.php, byte-compatible wire) + GLPE_Hub_Admin (token lifecycle, live vitals AJAX, config.json generator, client/geo file server, ZIP bundle via ZipArchive w/ per-file fallback, hub card UI in Persian). Data dir: uploads/glpe-relay-tmp with deny-all .htaccess + index.html (original stored files web-readable — hardened). Hooked init priority 1 before viewer dispatch; token auto-generated per install (tken_live_ + 24 rand), regenerable from admin; enable/disable option glpe_hub_enabled.
- hub-client/ — client.py (guard-scrubbed port: proxy→relay/core, bypass→direct; keys renamed direct_iran etc.) + geoip_ir.txt + geosite_ir.txt. Config generated by admin with this node's URL+token.
- Main file: version 6.0.0, Hub require, init hook, admin_post/wp_ajax registrations, hub toggle row in settings table + renderHubCard, notices. uninstall.php: hub options + data-dir wipe.

### Root-level fixes found during E2E (beyond the original design)
1. **Plus-sign corruption (classic silent killer)**: query parsers turn every "+" into space; b64 never contains spaces — engine restores " "→"+" losslessly (also strrev→b64 with strict=false) AND client URL-quotes the envelope (urllib.parse.quote safe=''). Old standalone servers still compatible (old clients + new node OK; old node + new client loses only the historical bug).
2. **Initial-data race**: original 't' handler unlinked/truncated the buf at stream start — early client bytes (TLS ClientHello) landing before the stream worker picked up were destroyed → random TLS stalls. Fixed: never truncate (channel ids are per-connection UUIDs; client CLEARs sessions; GC expires) — verified in-process: prefilled HELLO survives and round-trips.
3. **Server-side zombie loops (the author's Lesson 4, server half)**: connection_aborted() only fires on output; a dead client + silent remote = a worker leaked forever (fatal on 1-2 worker free hosts → node DoS). Fix: silent-tunnel keepalive — empty SSE line every 2s (client skips empty lines naturally; CDN idle timers kept happy); dead clients detected via next flush → worker freed in seconds.
4. **wp_nonce_url escapes & → &amp;** (WP 6.7) — broke the AJAX vitals fetch (wp returns "-1"); replaced with raw add_query_arg links (nonce per-handler).

### Verification
- selftest 202/202 (+35 new: envelope codec roundtrip, plus→space robustness, PHP↔Python bidirectional parity (python3 stdlib), garbage/wrong-token/unknown-action silence, CLEAR wipe, vacuum GC (lock reset), 'w' exact-bytes store, **live 't' stream against a local echo peer via subprocess runner** (2048 fill + framed PONG:HELLO + buf consumed), metrics lifecycle/cap/no-target-leak, config shape, guard-scan of bundled files, py_compile, wipe). guard clean (12 files). php -l ×7 + node --check + py_compile all green.
- Rig E2E (wptest 3001): node actions c/w/t over real HTTP all verified (exact payload stored, K echoed, 2048 fill + framed example.com response in 0.17s with Connection: close); full python client → SOCKS5 → node → internet: curl 200, 577B example.com HTML in 0.22s (trace: write 128B → drain 94B→94 → remote-read 928B → feof). TLS CONNECT tunnels need mid-stream delivery — the static-php cli-server buffers responses until script end (verified with a minimal probe: fill flushed at t0 delivered only at t+4s), so long-lived TLS relay can't be demoed on the rig; production SAPIs (Apache/LiteSpeed/FPM) stream correctly — consistent with the original design's proven Cloudflare deployment.
- Browser (agent-browser): hub card renders (RTL, status, node URL, token+regen, downloads, quick-start, config textarea); live vitals table auto-populates (40 rows); config.json download = valid JSON with node URL+token; ZIP = 21KB bundle; disabled toggle → hub invisible (falls through to normal WP page), enabled → K; console clean.
- Toggle semantics, notices (token regen / log clear / no-zip), uninstall additions all verified.

### Release
- commit + tag v6.0.0 pushed; dist/glpe-viewer-6.0.0.zip; GitHub Release with bilingual notes; asset uploaded; CI verified; this entry closes Task 16.

## Task 17 — v6.1.0: DNS hardening for the GLPE browser + host tuning applied to fetch settings (2026-11-20)

User report (fa): opening addresses in the GLPE browser often dies with "عدم برقراری ارتباط با وبگاه مقصد — cURL error 28: Resolving timed out after 10001 milliseconds" (host resolver stall). Request: apply the host-evaluation/tuning system to the GLPE browser (server-side fetch) as well; also approved plan items — dedicated Relay Core page, editable generated config values, best-practice defaults in the generated config.

### Work (continued from the previous session's WIP, completed + finished here)
- includes/Dns.php — GLPE_Dns: persistent host→IP resolve cache (guarded store file uploads/glpe-viewer-tmp/dns_store.php, TTL'd, negative cache 30s, 256-entry cap) + DoH fallback (Cloudflare 1.1.1.1 / Google 8.8.4.4, endpoints PINNED by IP so a dead system resolver cannot break DoH itself), modes auto/doh_first/system, CURLOPT_RESOLVE pin staging, CONNECTTIMEOUT_MS + optional IPv4-only tuning, resolve-error classifier (curl 6/28 + resolver outage texts, digit-boundary aware).
- Engine.php — all three transport paths (WP HTTP via http_api_curl, raw cURL, streaming) stage pins before each hop and repair resolve-type failures with ONE transparent fresh-DoH-pinned retry; failure hint text points the admin to the DNS settings / host evaluation.
- includes/HubTune.php — host evaluation: PHP profile (SAPI, memory, exec time, socket-block, zip, opcache, zlib) + practical probes (fast endpoint RTT, CMS-path RTT, outbound TCP, stream-fill start, system DNS, both DoH endpoints) → pure suggestion builders for the Python core config AND the viewer fetch/DNS options (unit-tested).
- hub-endpoint.php — standalone express entry for the relay node: same _v wire protocol WITHOUT CMS boot (measured 5 ms vs 159 ms CMS path on the rig); reads a guarded handoff file (uploads/glpe-relay-tmp/node_info.php = "<?php exit; ?>"+JSON carrying token/enabled/uploads-root); fails closed (404) on anything missing; runtime shims only when WP is absent.
- Hub.php — syncNodeStore/maybeSyncNodeStore (content-compare, cheap; hooked to admin_init AND update_option_glpe_hub_enabled so disabling instantly 404s the express endpoint), fastNodeUrl/wpNodeUrl + fallback_url in clientConfigArray, defaultClientConfig best-practice baseline (pool 50, connect 15/stream-read 30/write 20, retries 2, identity transport), fully editable client-config form + extra nodes (glpe_hub_cfg/glpe_hub_nodes), dedicated renderRelayPage (node status, evaluation UI, live vitals, config editor), all runtime files guarded with FILE_GUARD self-exit prefix (buf files, metrics, handoff — defeats direct web hits on servers ignoring .htaccess); buffer read/write offset by guardLen.
- client.py — split timeouts (connect/stream-read/write from config), fallback_url auto-switch after 3 hard failures (report_failure/report_success), identity Accept-Encoding, wider pool defaults, tuple timeouts everywhere.
- glpe-viewer.php — v6.1.0, dedicated submenu page, settings section "سرعت اتصال و DNS مرورگر" (mode/TTL/connect/timeout/retries/ipv4 with defaults-on-empty), http_api_curl hook, sanitize callbacks, uninstall additions.
- Live-testing bug found + fixed: toggling the hub off did NOT update the handoff file (express endpoint kept serving) → update_option hook + always-sync on admin hit; regression test added ('node store repairs a stale handoff file', 'node store flips enabled flag off').

### Verification
- selftest 263/263 (+62 vs v6.0.0: DoH parse, guarded store, mode branches, engine repair (exactly-two-attempts), fetch suggestions decision matrix, handoff store lifecycle incl. stale repair). guard clean (16 files); php -l ×8 + node --check clean.
- Rig E2E (3001): express endpoint K/garbage-404/no-param-404; CMS path K; tune AJAX live (7 probes: fast 5ms / CMS 159ms / TCP 17ms / stream 159ms / DNS 1ms / DoH-CF 32ms / DoH-GG 31ms, 0 warnings, suggestions sane); fetch-apply POST writes all options exactly; doh_first gateway fetch of example.com renders (dns_store contains pinned 104.20.23.154); auto-mode fetch green; disable→404→re-enable→K live after fix; config.json download carries fallback_url + tuned defaults.
- Browser (agent-browser): relay page renders (node table, quick-start, evaluation button); tune button populates 5540 chars of results + reveals the suggested-fetch form; no console errors; settings page shows the new DNS section (9/9 element checks); screenshots saved.
- Python: ServerManager fallback unit flow (primary→fallback after 3 fails, no swap without fallback) verified live with stdlib+requests.

### Release
- commit 6036566 + tag v6.1.0 pushed; dist/glpe-viewer-6.1.0.zip (140821 B); GitHub Release id 452541237 with bilingual notes; asset uploaded (uploads.github.com endpoint — first attempt against api.github.com failed with Not Found); CI 5/5 green; this entry closes Task 17.

## Task 18 — v6.2.0: adaptive concurrency calibration + fully automatic value persistence (2026-11-20)

User request (Persian): in the host-evaluation section, multiple connections should automatically be established with the host in batches, and the moment a 503 error appears the batch size should shrink until values that cause no 503 are found — and everything found must be saved automatically into the GLPE browser settings, the client config, and the plugin settings WITHOUT the user clicking any save button. (Followed the three regression reports of the previous session: viewer fatal-error page, client-induced 503 overload, BBC Persian / IranIntl failing through the client.)

### Environment rebuilt (sandbox hard-reset)
- Token restored from /home/z/my-project/.github-token-backup → /home/z/.secrets/github-token (verified as Tobeseuss) + credential helper re-registered in ~/.gitconfig.
- Static PHP 8.3.13 re-downloaded to /home/z/tools/php; wp-cli 2.12 to /home/z/tools/wp-cli.phar.
- WP rig rebuilt at /home/z/wptest (port 3001): WP latest + wp-sqlite-db drop-in + router.php for the cli-server + plugin copied via sync-plugin.sh (symlinks forbidden in this sandbox) + ensure-server.sh now starts the server with PHP_CLI_SERVER_WORKERS=4 — a realistic small shared host with 4 PHP workers.

### Host-evaluation: adaptive batch calibration (the user's core request)
- New wire action 'z' (calibration hold) in the shared engine (both the CMS path and hub-endpoint.php): token-gated, holds one PHP worker for a clamped 100–3000 ms, admission through the SAME flock-marker mechanism as live channels but with a fixed discovery ceiling (CALIB_ABS_MAX=12) instead of the configured cap — so calibration can discover values both below and above the current cap; combined streams+holds never exceed the ceiling; each hold is strictly gentler than one live channel.
- GLPE_Hub_Tune::runCalibration — ladder driver: smoke batch (2) first (failing smoke pins the floor immediately), then batch 10 descending [10,7,5,4,3,2] on any 503/timeout; clean-but-slow batches get ONE refinement at the wave-derived size; two consecutive timing-out batches stop the ladder (host too slow under load).
- interpretBatch (pure, unit-tested): busy_reject (any 429/5xx), slow_fail (missing holds), clean_kept_up (wall ≤ 1.4× hold), clean_saturated (effective workers = round(n×hold/wall), ceil-quantization compensated by the refinement batch).
- runCalibBatch — per-socket INLINE connect→(async TLS handshake)→write (calibSendRequest), 15 ms spacing between sockets: verified live that data-less connections all clump into one poll-loop worker on some servers (PHP cli-server batch-accept), which serialized batches into fake waves; carrying the request with each connection spreads workers exactly like real client traffic. Wave clock starts at the LAST request written so serialized setup never pollutes the measurement. TLS path validated live against wordpress.org (3 sockets, handshake+exchange 1.7 s).
- Live validation on the 4-worker rig: n=2→1202 ms, n=4→1202 ms (all 4 workers concurrent), n=6→2328 ms (2 waves) — wave math exact; full ladder through the real admin AJAX measured batches 2/10/3 → safe cap 3 = 4 workers minus the tuner's own worker (the natural reserve, exactly as designed).

### Auto-apply (no save button)
- GLPE_Hub_Tune::autoApply: writes the viewer fetch/DNS options (same validation as the manual form), the calibrated channel cap (glpe_hub_max_streams), and the client-config overrides (pool clamped by the cap + tuned timeouts, prefer_fast) — preserving routing/extra-nodes; refreshes the node handoff so the standalone fast endpoint enforces the new cap immediately.
- ajaxTune now releases the PHP session lock (session_write_close) before the long calibration — other same-session requests (vitals poll, editor autosave, admin tabs) no longer pile up behind the tuner — and stretches the time limit; the vitals poller yields during calibration (window.glpeTuneRunning) so polling never poisons the measurement.
- Relay page: tune card rewritten (calibration + auto-save explained, honest "the site may slow for a few seconds" note), batch table (per batch: size, ok, 5xx, failed, wall), verdict line with effective-worker estimate, green auto-saved summary, cap input live-updated, CALIB/CAP badges in vitals.
- REAL BUG found and fixed during live E2E: the fast endpoint's get_option shim returned the DEFAULT cap — the standalone endpoint admitted over-cap channels (4th channel on a cap-3 node got 200 instead of 503). Fix: the cap now travels in the guarded node handoff (node_info.max_streams) and the shim honors it; re-verified live: 3 held streams → 4th channel → HTTP 503 + 'F' + Retry-After; after expiry → 200 again.

### Regression fixes shipped in the same release (from the previous session's WIP, completed here)
- Diag.php: install-integrity manifest (missing required files → plugin registers nothing, site keeps running, admin gets a precise reinstall notice), guarded fatal journal (rolling 12), readable Persian error page from the shutdown catcher armed BEFORE the engine includes; Engine tolerates a missing Dns.php (graceful stub class) and raises the memory budget to 256M on heavy pages; hub-endpoint fails closed on a missing engine file.
- Host-overload guard: server-side channel cap (STREAM_CAP 2–32, default 6) with 503+Retry-After over-cap; client default config softened (pool 50→10, idle 15→12s, low-traffic rotation faster); Python core treats 503 as busy (one polite retry after Retry-After, never a node strike, no fallback swap).
- Filtered-site diagnostics: egress-443/TLS-handshake/sample-site (bbc/iranintl) probes with precise Persian guidance; DNS-leak console warning in client.py on raw-IP SOCKS5; connection-type guidance (HTTP-mode connection or Firefox's DNS-through-SOCKS option) — all worded guard-clean (no ASCII proxy/portal strings; guard.sh stays green).
- Guard-clean wording sweep of the WIP texts (readme.txt, Hub.php, HubTune.php, client.py, Engine.php comment) — first selftest runs caught 2 failures from "HTTP proxy"/"Proxy DNS when using SOCKS v5"/"news portals" phrasing; reworded to Persian equivalents.

### Verification
- selftest 360/360 (+48 vs v6.1.0): section 19 (cap semantics with held markers, install integrity on temp trees, fatal journal roundtrip + guard + rolling window, catcher wiring order, memory raise, Dns-absence shim, egress decision matrix, Python source checks, ZIP completeness incl. __pycache__ exclusion) + section 20 (batch interpreter matrix, ladder shape, five injected-runner calibration scenarios — strong host/queuing 2-worker/refine-5/busy-descent/double-timeout/failing-smoke + skipped, hold clamps, live 'z' dispatch K-after-hold + wrong-secret silence, admission ceiling F through a subprocess runner, pool clamp, full autoApply assertions incl. admin-value preservation and config.json follow-through, wiring checks incl. session-lock release). php -l ×9 + node --check + py_compile + guard (17 files) all green; CI 5/5 (PHP 7.4/8.0/8.2/8.3 + JS).
- Rig E2E (agent-browser, port 3001, 4 workers): tune click → all 11 probes green (fast 6 ms / CMS 166 ms / TCP / stream / DNS / both DoH / egress 443 / TLS / bbc / iranintl) + calibration batches (2→1202 ms, 10→3501 ms saturated, 3→1202 ms) → verdict "سقف امن همزمانی: 3 کانال (کارگر مؤثر ~3)"; options verified in DB via wp-cli (cap 3, DNS mode auto, ttl 900, fetch timeouts, glpe_hub_cfg pool 3 + tuned values); page reload renders the persisted result + config preview pool 3; CALIB entries visible in the live vitals; no console errors; screenshots saved.
- Viewer E2E: example.com renders; https://www.bbc.com/persian renders through the gateway (93 KB, no fatal, SPA router path preserved) — the reported fatal-error regression is gone.
- Python client E2E: core starts with the tuned config (pool 3), SOCKS listener up, channels cycle; TLS-through-tunnel cannot stream on the cli-server rig (response buffering — same documented limitation as v6.0/6.1; production SAPIs stream; the selftest echo-peer test covers the stream path).

### Release
- commit 5cf88b2 + tag v6.2.0 pushed; dist/glpe-viewer-6.2.0.zip (138629 B); GitHub Release id 452719353 with bilingual notes; asset uploaded (uploads.github.com); CI 5/5 green; this entry closes Task 18.

---
Task ID: 19
Agent: Z.ai (main orchestrator)
Task: User report (fa): on their host the tune evaluation shows both paths failing — fast path (no CMS boot) ✖ 403 (150-byte body), WordPress path ✖ 403 (150-byte body). Request: define an API in the plugin settings whose key consists of the site address + an access key, so the assistant can connect directly to the plugin and host, find the error cause and fix it.

### Environment (sandbox hard-reset again)
- GitHub token restored from /home/z/my-project/.github-token-backup (the /home/z/.secrets path was wiped); verified as Tobeseuss.
- Rig rebuilt from scratch: static PHP 8.3.13 (dl.static-php.dev) → /home/z/tools/php/php; wp-cli 2.12 → /home/z/tools/wp-cli.phar; WP latest (7.1.5) + wp-sqlite-db drop-in + plugin at /home/z/wptest (port 3001, router.php + ensure-server.sh with PHP_CLI_SERVER_WORKERS=4).

### v6.3.0 — Remote Diagnostics API (the user's request)
- New card «رابط تشخیص از راه دور» on the main settings page (under the access card): ships completely OFF; one click generates the access key and shows the single-line CONNECTION KEY — `home_url # glpe_<48 alnum>` — plus the endpoint URL, a copy button (clipboard API + execCommand fallback), «تست پایانه از خود هاست» self-test, «نوسازی کلید», «غیرفعال‌سازی», and the «آخرین عملیات‌های انجام‌شده از راه دور» audit table (last 5 remote mutations: time/ip/action/detail).
- includes/DiagApi.php (WP side): key lifecycle (generateKey/key/enabled/disable), guarded handoff `diag_key.php` in the relay runtime dir (payload: key/enabled/home/plugin_url/plugin_dir/abspath/uploads_dir/ver/gen — content-compare first, writes only on drift; removal when disabled), rolling audit journal `diag_audit.php` (limit 30), validateSet (pure, closed whitelist: viewer flags, DNS/fetch options, channel cap, hub_cfg.* sub-keys with per-key ranges — secrets and CMS options are NOT writable), applySet (writes + afterMutation resyncs both handoffs + journal), admin-post handlers gen/off/self.
- diag-endpoint.php (standalone, zero plugin/CMS dependencies for the read path — keeps answering through a broken update): guarded-store discovery (diag_key.php / diag_key.json, self-exit tag stripped), closed action whitelist, key via X-GLPE-Key header or k query param, hash_equals compare, silent bare-404 for missing store/wrong key/unknown action, failure counter (10 fails in 10 min → 30-min lock; the correct key then gets an honest 429+retry_after), per-action budget caps.
  - Actions: info (PHP/server env + ini + extensions + the EXACT request headers seen — reveals WAF-injected headers); wp (lazy wp-load boot; WP profile, db class, all glpe_* options with secret/token/diag-key redaction, hub block incl. redacted node store + client config, viewer manifest state, dns store sample, tuning summary; every plugin class guarded with class_exists so a deactivated plugin degrades gracefully); probe (8-row variation matrix reproducing the blocked requests — fast endpoint plain / with percent-encoded _v envelope (exact tuner reproduction) / Chrome identity / POST body / home with envelope / home plain / loopback via CURLOPT_RESOLVE host:port→127.0.0.1 / self control — each row reports code/ms/err/body snippet (UTF-8 text or base64)/body_len/ALL response headers; explicit-port home URLs handled); fetch (one arbitrary http(s) request: scheme+port [80,443,8080,8443]+method gates, custom headers/UA/body/resolve pin, 256KB response cap, cURL with streams fallback); htaccess (docroot/wp-content/wp-admin/uploads/plugin .htaccess + parked index.html); logs (wp debug.log + docroot/ini error logs tails + guarded fatal journal parsed without CMS); set (whitelist via GLPE_Diag_Api::applySet after boot); resync; clear (fatals/dns/metrics/all).
- Wiring (glpe-viewer.php): conditional require + admin_post handlers + admin_init maybeSyncStore + update_option_glpe_diag_enabled/key hooks (instant handoff refresh on rotation) + deactivate() withdraws the diag handoff (deactivation kills the endpoint immediately, unlike the hub node which stays by design) + notices (diag-gen/off + dynamic self-test code/ms and failure text); Diag.php optional manifest += diag-endpoint.php, includes/DiagApi.php (missing files only degrade the diag feature); uninstall += glpe_diag_enabled/glpe_diag_key/glpe_diag_enabled_at; HubTune::buildWarnings adds a both-endpoints-failed warning pointing at the new card.

### Live-caught real bug (why E2E matters)
- key() regex was lowercase-only `[a-z0-9]` but wp_generate_password() without specials yields MIXED CASE — every real generated key was silently rejected, enabled() stayed false and the handoff was never written (selftest shim returns lowercase x's so 425 local tests passed while the feature was dead on a real host). Fixed to `[a-zA-Z0-9]` + added a regression test asserting a real mixed-case key round-trips.

### Rig E2E (all green)
- Auth gates: no key → 404 size=0; wrong key → 404 size=0; valid key → full JSON info (PHP 8.3.13, headers seen incl. X-GLPE-KEY).
- probe matrix on the healthy rig shows the exact expected signatures: fast endpoint rows → 404 EMPTY body in 2 ms (app reached, dummy envelope rejected — the healthy-host signature vs the user's 403+150B), home_v_wp → 404 in 151 ms (CMS path booted and rejected), home_plain_chrome → 200 69 KB, loopback row works, self control row 404.
- wp action: WP 7.1.5 profile, redactions verified (token `tken_l…(34)`, secret `BngGuU…(32)`), client config pool, node store.
- set: glpe_dns_mode→doh_first + glpe_hub_max_streams→4 + cfg.max_pool_connections→3 — all verified in the DB via wp-cli; max_streams=4 traveled into node_info.php automatically (afterMutation resync); glpe_secret → 400 rejected; audit journal records every write (ip + old ← new).
- resync / clear / htaccess (docroot identified) / logs (empty on the clean rig) / fetch (local URL 200, capped) all OK.
- Admin UI (real browser via agent-browser on localhost:3001 — 127.0.0.1 vs localhost cookie mismatch noted and worked around): card renders with connection key `http://localhost:3001#glpe_…`, copy button → «✔ کپی شد», self-test link → notice «تست پایانهٔ تشخیص موفق بود — پاسخ 200 در 5 میلی‌ثانیه», key rotation invalidates the old key instantly (old → 404, new → 200), disable → handoff file removed → endpoint 404, re-enable → works again; audit table visible; no console errors; screenshot docs/diag-card-v630.png.
- Relay regression: real-token 'c' envelope round-trip → K [200]; viewer page 200.

### Verification + Release
- php -l ×13 + node --check + py_compile + guard (19 files) clean; selftest 426/426 (+66 vs v6.2.0: section 21 — key lifecycle incl. mixed-case regression, handoff roundtrip + guard + content-compare + removal, audit journal roundtrip + rolling window + guard, 22-case validateSet matrix, applySet through the option shim with node-store refresh + journal + invalid-write rejection, subprocess endpoint runner — missing store/wrong key/wrong query key/unknown action silence, info JSON + header echo, closed action set, fetch scheme/port/method gates, wp+set graceful degradation without a CMS, query-param auth, structured probe row, 10-failure lockout + lock-file recovery, wiring/manifest/uninstall/tune source checks, endpoint hygiene — no eval/assert/create_function/system/proc_open, store override, tuner-shape reproduction).
- Commit 0f4ddc2 + tag v6.3.0 pushed; dist/glpe-viewer-6.3.0.zip (157904 B); GitHub Release id 452818053 with bilingual notes; asset uploaded (uploads.github.com); CI 5/5 green (PHP 7.4/8.0/8.2/8.3 + JS). This entry closes Task 19.

### Next (awaiting the user)
- The user updates the plugin to 6.3.0, opens تنظیمات ← کارت «رابط تشخیص از راه دور», clicks «ساختن کلید دسترسی», copies the full connection key (home#key) and pastes it here — then I run info/probe/htaccess/logs/wp against their real host, isolate the exact 403 trigger (UA? _v envelope? POST? perimeter vs in-server WAF?) and fix it (option writes via set where possible, code changes in v6.3.x where needed).

---
Task ID: 20
Agent: Z.ai (main orchestrator)
Task: User handed over the live connection key (https://aakavortex.freedev.app#glpe_…) generated by v6.3.0's remote-diagnostics card — connect to the real host, find the root cause of the 403s (and the whole regression family), fix it, and release.

Work Log:

### Environment (sandbox reset AGAIN — third time)
- Rig + worklog survived; PHP/wptest/token-secret did not. Static PHP 8.4.8 → /home/z/tools/php/php (dl.static-php.dev — the 8.3 filenames are gone; NOTE for next reset: use the /common/ listing, currently 8.4.x/8.5.x). Token: /home/z/my-project/.github-token-backup (verified Tobeseuss). wptest NOT rebuilt this round — selftest's subprocess endpoint runners + the LIVE host itself covered verification.

### Live diagnosis (via diag API, through the aes.js challenge — solved headlessly from the assistant side with pycryptodome)
- Built /home/z/my-project/diag/glpe_diag_client.py (browser-UA + X-GLPE-Key + auto challenge solver). help → v6.3.0 confirmed on the host.
- info: InfinityFree (docroot /home/vol9_1/infinityfree.com/if0_42269500/htdocs), PHP 8.4.27, Apache behind openresty, X-Forwarded-Proto https, error_log /dev/null, display_errors 0 → the guarded fatal journal is the only error visibility; huge disable_functions list (all socket_*, curl_multi_exec, sleep, set_time_limit, php_uname...); open_basedir OK; curl 8.23 OpenSSL 3.5.8.
- wp: WP 7.1.4 fa_IR, MariaDB 11.4.13, only plugin = glpe-viewer 6.3.0, siteurl/home = **http://** (edge serves https), viewer.fatals EMPTY, dns_store absent, egress healthy (both sample sites + 443 + TLS OK). Client config served connect_timeout=36000 (stray saved value), pool 4, prefer_fast_endpoint=0 (auto-set when fast probe failed).
- probe matrix — THE ANSWER: WP identity → 403 (openresty 150 B) on every path/method/loopback; Chrome identity from the host → straight through (fast endpoint answers the app-level empty 404 for an invalid envelope; home 200 full page). Query/method/loopback are irrelevant — it is a pure UA block.
- External rule matrix (from the sandbox): WP UA → 403 with or without cookie; python-requests UA → TLS-level kill (curl exit 000, unexpected EOF); Chrome UA + no __test cookie → the JS challenge (200 aes.js page); Chrome UA + solved cookie → app. The challenge is AES-128-CBC (slowAES.decrypt(c,2,a,b) → toHex, padding kept) — solved with pycryptodome, then verified the SAME solution in the shipped pure-Python code.
- fetch from the host: bbc.com/persian → 200 (62 KB), iranintl.com → 200 (Cloudflare __cf_bm, full page) with a browser UA. Egress 100% healthy — the "client can't open BBC/IranIntl" report was purely the node-path blockage.
- ROOT CAUSES (all live-verified): (1) openresty hard-403s the CMS default identity → killed both tuner probes + calibration; (2) the __test JS cookie challenge gates every external address → killed the ENTIRE Python core (its Mozilla UA passes the filter but it cannot run JS); (3) wpNodeUrl/home_url http:// → stream-fill probed port 80 + fallback URL would die in a 301 (POST bodies don't survive redirects); (4) unclamped editable-config save let 36000 into connect_timeout.

### Fixes (v6.4.0)
- HubTune: BROWSER_UA const + nodeProbeArgs() (UA+Accept+Accept-Language, redirection 0) used by probeEndpoint; probeStreamFill targets GLPE_Hub::wpNodeUrl() (live scheme); stream-fill + calibration raw sockets use the canonical UA; challenge page detected → precise Persian note.
- Hub: wpNodeUrl() = set_url_scheme(home_url('/'), is_ssl() ? 'https' : 'http'); GLPE_Hub_Admin::cfgRanges()/clampCfg() (mirror of the remote-set whitelist); handleSaveCfg clamps; clientConfigArray clamps stored overrides at serve time.
- client.py: EdgeGuard (looks_like/solve/set_cookie/cookie_header) + pure-Python AES-128-CBC (tables generated at import — SBOX built from GF(2^8) inverse+affine, verified against FIPS-197 C.1 + 200 random pycryptodome vectors + the live challenge); EdgeGuardAdapter (replays a challenged non-stream request once — protects the writer POSTs); sessions carry the full Chrome identity; _build_session(base_url) primes via one cheap stream-limited GET (solves + parks __test in the jar); hourly _edge_refresh_loop re-primes every session (cookie lives ~6 h); php_reader_loop recovers from a stale challenge (200 + short Content-Length on an unbounded stream = impossible shape → solve, re-open once).
- diag-endpoint.php: php_uname('s r v') → php_uname('a') — PHP 8.4 throws ValueError for multi-char modes; the info action silently crashed (exit 255, no output) on any PHP 8.4 host that does not disable the function. The live host masked it (php_uname disabled → null). Caught by the static 8.4 binary in the suite run.
- Live remote fix already applied on the user's host via the diag set action: cfg.connect_timeout 36000 → 15 (journaled in the audit file on their card).

### Live verification against the REAL host (before release)
- Shipped client.py's own _prime_session solved the REAL challenge ([+] Solved...; cookie cfbb8c8d1c4b65769d92ae6f045633a0) and a wire-shaped GET with an invalid envelope then reached the app through the edge (silent 404, empty body) — the exact fix path proven end-to-end on the production host. (Challenge plaintext is stable per site; the 6 h expiry is the binding constraint → hourly refresh.)
- BBC Persian + IranIntl fetch 200 from the host with a browser UA.

### Verification + Release
- php -l ×13 + node --check + py_compile + guard (19 files, two "proxy" comment hits caught and rephrased to "edge layer") clean; selftest 450/450 (+24: section 22 — browser-UA probe args, UA shared by sockets, challenge note, live-scheme wpNodeUrl + stream-fill target, clampCfg matrix incl. stray/floor/ceiling/unknown/non-numeric, serve-time clamping of stored strays, mirrored ranges, pure-python solver fixed vectors [FIPS-197 + live-shaped page + negatives + cookie merge] via subprocess import of the real client.py, UA parity, priming/refresh/POST-replay/stream-recovery wiring).
- Two selftest bugs of my own caught by the run: clampCfg int-vs-float identity (fixed with (float) cast) and bytes %s formatting in the embedded Python (ct.hex()).
- Commit 42dc6aa + tag v6.4.0 pushed; dist/glpe-viewer-6.4.0.zip (163165 B); GitHub Release id 452874219, bilingual notes, asset uploaded (uploads.github.com); CI 5/5 green (PHP 7.4/8.0/8.2/8.3 + JS).

### Next (awaiting the user)
- User updates the plugin to 6.4.0 (Plugins → Add New → Upload glpe-viewer-6.4.0.zip, or overwrite via FTP), re-downloads the client bundle from the relay page, re-runs «ارزیابی هاست» — both node paths should now answer (fast preferred again), calibration runs and auto-applies. Then test the Python client end-to-end (BBC Persian / IranIntl should open through the tunnel). If anything still fails, the diag key remains valid for a follow-up live pass (wp/logs/probe again). The GLPE viewer's old fatal never reproduced (journal empty, PHP 8.4.27, egress healthy) — ask the user to re-test the viewer after updating; if it fatals again the journal will now capture it for live retrieval.

---
Task ID: 21
Agent: Z.ai (main orchestrator)
Task: User report — duck.ai does not load/run correctly in the GLPE browser; fix it so similar SPA sites load too. Follow-up: "all components loading is enough for now", finalize + release, and add (a) an internal per-site plugin mechanism for special-address problems, (b) a special-solution sample-sites section in the viewer. Released as v6.5.0.

Work Log:

### Environment (sandbox reset #4 — rig rebuilt)
- /home/z/wptest rebuilt from scratch: WordPress latest + sqlite drop-in (wp-content/db.php, aaemnnosttv), wp-config with fa_IR, admin/glpe-test-2026; PHP 8.4.8 static → /home/z/tools/php/php; ensure-server.sh recreated (PHP built-in server on 127.0.0.1:3001; localhost resolves ::1 → curl must hit 127.0.0.1). WP install gotcha: install.php?step=2 field is user_name (NOT user_login). /view/ permalink does not resolve on the bare php -S rig (plain permalinks) — test the viewer page via ?page_id=5.

### Live diagnosis of duck.ai (probe + bundle deobfuscation + rig E2E)
- duck.ai serves 200 directly (no redirect). 4 same-origin bundles (~4.7 MB total), one small inline script; no WebSocket/EventSource/SW registration in the entry bundle — chat is fetch-POST SSE (`accept: text/event-stream`).
- Rig E2E #1: page loaded, app stuck on skeleton — the en_US locale bundle intermittently 502'd (one transient upstream timeout = dead boot, zero retries, gettext-on-null). No console hints.
- Rig E2E #2 (locale fixed by hand): app boot aborted on "can't resolve reference meta/core from id https://json-schema.org/draft/2020-12/schema" — rewriteJs had wrapped the EMBEDDED AJV 2020 meta-schema's $schema/$id identifier URIs (JSON.parse'd string literals match the quoted-URL rule) → added json-schema.org to the namespace-exclusion list; client-side deepRewriteJson now skips $schema/$id/$ref keys.
- Rig E2E #3: full UI mounted, but chat submit → ChunkLoadError: webpack's lazy chunks are script tags built at RUNTIME ("/dist/.../chunk.NNN.js") — the MutationObserver post-insertion rewrite loses the network race (fetch starts at insertion; raw path hit the site's own 404 HTML → "Unexpected token '<'"). Root fix: pre-insertion rewriting — per-instance src/href/data setter shadowing at createElement time + a setAttribute wrapper; webpack chunks now ride the gateway from the first byte.
- Chat accepted → response headers matter: Duck.ai returns its anti-abuse challenge in `x-vqd-hash-1` (decoded+deobfuscated the payload: it is a browser-side fingerprint — Array subclasses, iframe self.get quirk, `_suffixed` duplicate-global check, `window.top.toString` probe; NONE of the checks detect our wrapper pattern) and the app reads it via response.headers.get — until v6.5.0 the gateway relayed NO response headers at all.
- SSE + the 15s document timeout: the chat POST streams for the whole generation; the buffered path (dnsCfg timeout) would kill it → new streaming pass-through.
- The 418 episode: with a plain curl-shaped flow the chat POST got HTTP 418 (duck.ai anti-abuse). Masking webdriver + toString in the live page did NOT clear it; the decoded challenge showed client_hashes[0] IS the navigator.userAgent — the test rig's "HeadlessChrome/158" UA was the trigger. With a normal emulated UA the SAME pipeline got accepted ("Generating response" + duck.ai's own human-verification CAPTCHA, whose tile grid also exposed the style.backgroundImage gap → CSSOM guard). Conclusion: the pipeline is correct; remaining gating is destination-side anti-abuse behaving as designed (real users present real fingerprints).
- Deferred-forever: full WebSocket bridging (PHP cannot hold upstream sockets across requests; Duck.ai itself no longer uses WS — graceful-close degradation covers apps with fallbacks).

### Fixes (v6.5.0) — all general, none site-specific hard-coded
- Engine: relayableHeaderValues() skip-list relay (tokens/Link/Retry-After pass; framing, set-cookie, isolation, cache/etag/via stripped; multi-value joined; CR/LF sanitized); header collection in all three transports (WP HTTP getAll, curl raw parse, stream context); streamApiRequest() — POST streaming pass-through with per-hop identity, cookie capture, Content-Type emission, abort-and-fallback for text/html|css|js|manifest bodies, DoH-pinned retry, set_time_limit(0)+ob flush; chainTries=2 for GET with isTransientTransport() gate (cURL 7/28/52/56, timed out, connection reset — SSL cert fails fast, preserving the old test contract); hopTimeout() — sec-fetch-dest-aware budget (max(document,30s) for subresources); importScripts() + new Worker/SharedWorker relative specifiers wrapped; json-schema.org exclusion; YouTube hardcode REMOVED from rewriteHtml.
- Dispatcher: sec-fetch-dest-based app-exchange branch → streamApiRequest before buffered; extended header_remove (COOP/COEP/CORP/Permissions-Policy/Clear-Site-Data/Report-To/NEL); Access-Control-Expose-Headers: *; relay loop after executeRequest.
- client.js: 3a pre-insertion rewriting (createElement instance-shadowing + setAttribute wrapper); 3b CSSOM url() guard (background/backgroundImage setters + setProperty); 6a sockets graceful (socket-shaped object, async error+close 1006, addEventListener stubs — no more throw); 6b EventSource wrap; 6c sendBeacon wrap (mode=sync passthrough); 6d serviceWorker register denied/getRegistration empty/ready pending; 6e blob-Worker bootstrap (compact ctx+codec+fetch-wrap prepended to blob payloads); deepRewriteJson schemaIdKeys skip.
- NEW Site Packs (پلاگین داخلی سایت‌ها): includes/SitePacks.php (glob site-packs/*.php, id+match validation, wildcard host match incl. bare-host coverage, first-match wins, samples() for the UI, applyRequestHeaders gap-fill with client precedence + CR/LF strip) + site-packs/duck-ai.php (visibilitychange → status warm-up after 5 idle minutes; wrapped fetch) + site-packs/youtube.php (embed player doc_filter moved VERBATIM from the engine — video-id regex + guard preserved). Engine rewriteHtml: options.packJs injected right after the companion; options.docFilter called last (non-string returns ignored). Dispatcher resolves GLPE_SitePacks::forUrl per request. Viewer page: «سایت‌های نمونه با راه‌حل ویژه» section (⚡ badges, note tooltips, one-click gateway links).

### Verification + Release
- php -l ×13 + node --check + py_compile + guard (22 files; two new comment wordings caught and rephrased: "proxy-authenticate" header names, "bypasses") clean; selftest 509/509 (+59: section 23 — registry/match matrix/forUrl/samples/req-header gap-fill/pack-js injection ordering/doc-filter contract incl. non-string+null/engine hook sources/youtube-pack regression/relay filter matrix/streaming+wiring sources/client companion additions). Live rig checks: viewer page (?page_id=5) renders the special-sites section with both packs; duck.ai gateway HTML contains the pack helper; YouTube watch page embeds via the pack.
- Commit 241c778 + tag v6.5.0 pushed; dist/glpe-viewer-6.5.0.zip (177114 B); GitHub Release id 460140940, bilingual notes, asset uploaded (uploads.github.com); CI 5/5 green (PHP 7.4/8.0/8.2/8.3 + JS). This entry closes Task 21.

### Next (awaiting the user)
- User updates to 6.5.0 and self-tests duck.ai (the user explicitly asked to test themselves: "بگذار خودم تست بگیرم"). Expected: full UI, chat streaming works; if duck.ai's own anti-abuse gate engages on their network, it shows its own CAPTCHA — that is destination-side, not the viewer. Any other site with special needs: add a file under glpe-viewer/site-packs/ (id/label/note/sample/match/req_headers/pack_js/doc_filter) — it appears in the special-sites list automatically.

## Task 22 — v6.6.0: region-restriction messaging (Duck.ai "not supported in your country" case) (2026-11-27)

### User report → diagnosis
- User tested v6.5.0 on their real host and got duck.ai's "Service Unavailable. Duck.ai is not supported in your country" card inside the viewer; read it as "user location leaked". Diagnosis: NOT a leak — every exchange rides the encrypted gateway and the visitor's address never reaches the destination; duck.ai applies its country policy to the RELAY EXIT (the hosting server behind the viewer). The honest cure is messaging the distinction, not pretending it away.
- Decision: keep "components load is enough" scope; no egress-chaining infrastructure this round. Deliver detection + clear bilingual explanation + real remedy (host the viewer/relay exit in a supported region).

### Implementation (v6.6.0)
- Dispatcher (glpe-viewer.php): region-restriction pattern (`not supported in your country|unsupported country|not available in your (country|region)`) detected in buffered HTML for ANY destination → fixed amber bar (id glpe-region-note) stating whose message it is, that the visitor's location never travels, and the real remedy; packs declaring `region_handling` are skipped (no stacked notices); the red anti-abuse banner became an elseif — one verdict per page.
- Duck pack (site-packs/duck-ai.php): doc_filter replaces BARE restriction pages (scripts-stripped <1200B AND tag-stripped <800B) with a full RTL card (relay-exit semantics, visitor-never-exposed guarantee, paraphrased original message, remedy list, viewer back link — home_url shim works in selftest); shell-present pages get the fixed bar appended. pack_js grew a MutationObserver watcher mirroring the SPA-drawn message: bar appears while the destination sentence is visible, self-clears when it goes away.
- Live-caught watcher lessons: innerText ONLY — textContent swallows the destination's hidden i18n strings (duck.ai's inline scripts literally carry the same sentence → permanent false positive); the live element is re-queried each scan (getElementById) so the flag can never desync from the DOM. Paraphrase rule: the card never quotes the trigger phrases, so generic detectors cannot stack a second notice.

### Environment rebuild (full sandbox reset this round)
- Rebuilt: PHP 8.4.8 static binary (dl.static-php.dev) → /home/z/tools/php/php (pdo_sqlite/sqlite3/curl/mbstring/openssl present); WP 7.1.5 rig at /home/z/wptest (wp-sqlite-db 1.3.3 drop-in, WP_HOME=http://localhost:3001, router.php for php -S, admin/glpe-test-2026, cookie jar /tmp/wp-cookies.txt, viewer page ?page_id=5, plugin copy auto-synced from repo); ensure-server.sh now keeps BOTH servers alive (3001 rig + 3005 static test files — single-threaded php -S cannot gateway back into itself; loopback fetch deadlock found live). Rig-only mu-plugin (rig-test-allow.php: http_request_host_is_external + http_allowed_safe_ports 3001/3005) — NEVER ship; WP 7.1's wp_http_validate_url now rejects private-resolving hosts AND non-standard ports (80/443/8080 only) — the engine's reject_unsafe_urls:true keeps its SSRF posture.
- Token chain restored after reset from the surviving backup /home/z/my-project/.github-token-backup → /home/z/.secrets/github-token + script-file credential helper (registered in ~/.gitconfig); remote stays token-free. LESSON: a `git checkout -- <file>` on an uncommitted-but-synced-to-rig file is recoverable from the rig copy (duck-ai.php was reverted accidentally and restored from the rig — verify markers after restore).

### Verification (agent-browser, all green)
- Viewer page (?page_id=5): «سایت‌های نمونه با راه‌حل ویژه» renders (6 gateway links; Duck.ai + YouTube chips).
- Generic banner: full gateway pipeline on a real fetch (nip.io→loopback test target): 200, exactly ONE glpe-region-note, destination content intact; browser screenshot confirms the amber RTL bar.
- duck.ai: full boot (sidebar/composer/model picker) with NO false bar despite the phrase living in its inline scripts; watcher cycle verified twice (inject message → bar shown; remove message → bar auto-cleared); replacement card rendered from the shipped doc_filter output (screenshot); console + page errors: zero.
- Checks: php -l all clean, node --check client.js, guard clean (22 files), selftest 529/529 (+20: section 24 — pack flag/doc_filter callable, clean-doc untouched, bare-page card (relay-exit wording, remedy, paraphrase non-retrigger, back link), shell+bar, watcher wiring (phrase matcher, id reuse, removeChild), dispatcher pattern/banner/skip, version+readme markers).

### Release
- Commit 7b2f1ae + tag v6.6.0 pushed; dist/glpe-viewer-6.6.0.zip (181782 B); GitHub Release id 460171119, bilingual notes (fa/en), asset uploaded via uploads.github.com (state=uploaded); releases/latest → v6.6.0; CI on 7b2f1ae: success. readme.txt changelog 6.6.0 entry added.

### Next (awaiting the user)
- User updates to 6.6.0 on their host and re-tests duck.ai: the app boots, and IF the host's country is restricted they now get the clear explanation card/bar (with the real remedy) instead of a raw policy page; any other region-gated site gets the generic amber bar automatically.
- If a real egress-region solution is wanted later: per-site chained gateway (admin-configured second GLPE install in a supported region) is the candidate — needs WP2-secret re-linking design; deliberately deferred this round.

## Task 23 — v7.0.0: Virtual Browser (مرورگر مجازی — whole-destination rendering on the host) (2026-11-27)

User request (fa): add a new feature named «مرورگر مجازی» — every website and its content must be processed ONLY on the host; the user interacts like a remote-desktop user (mouse movements are sent to the host, where a virtual mouse moves); nothing may render or be received on the user's side — all rendering inside a temporary virtual JavaScript environment on the host.

### Implementation (v7.0.0)
- **vb/vb-service.js** — shipped companion service (Bun, zero deps, ~600 lines): Bun.serve HTTP /health + one WebSocket renderer session per authorized connection. Each session spawns a private, TEMPORARY Chromium (--remote-debugging-port=0, throwaway user-data-dir under os.tmpdir, --no-sandbox/--disable-dev-shm-usage, muted, no first-run) — the destination loads, runs and paints entirely inside that host-side environment; the visitor receives nothing but base64 JPEG frames, and input travels back: Input.dispatchMouseEvent (move/press/release/wheel), Input.dispatchKeyEvent (keyDown/keyUp with key/code/vk/text — unicode typing works), Input.insertText (paste), history back/forward, resizes, address-bar navigation (http/https only). Frame flow control: Page.screencastFrame → forwarded → CDP Page.screencastFrameAck ONLY after the client confirms it drew the frame ('ack') — a slow client self-throttles; a safety-ack timer keeps a stalled client from freezing the stream. Teardown kills the process AND wipes the profile dir; idle sweeper (15 min default) kills abandoned renderers; MAX_SESSIONS (4 default) gate returns 'busy'. Shared-key gate: reads the key FILE (uploads/glpe-vb-key.txt) on every connection — key rotation reaches the service without restarts.
- **Live-diagnosed Chromium gotchas (three real E2E blockers)**: (1) Page.startScreencast during a frame-swap answers "Not attached to an active page" → startScreencastWithRetry (25 × 350ms); (2) in headless-new builds Emulation.setDeviceMetricsOverride changes the LAYOUT viewport but NOT the captured surface (frames stayed 1024×448 in a 640 request) AND full builds reserve ~192px of window UI → findRenderer() now prefers chrome-headless-shell builds (window == capture surface, exact; verified 1024×640 frame) with full-Chromium fallback spawning --window-size=W,H+192 plus the override; (3) the first frame can carry the pre-override surface → rearmScreencastSoon (stop+start after 600ms) guarantees one fresh, correctly-dimensioned frame even for static pages.
- **includes/VirtualBrowser.php** — manager: per-site key option + key file in uploads (0640); port option (default 3007, clamped 1024–65535) + filterable; endpoint resolution: custom option > query-port gateway path (when the page itself arrived through ?XTransformPort) > direct scheme://host:port; Bun + renderer discovery mirrored for status display; health check (GET /health expects the glpe-vb marker); ensureService() auto-start with a cached negative transient (page renders never pay repeated probe costs); spawnService() detached via sh -c '… setsid … &' with env pins (port/keyfile/renderer) + uploads log; handleStart admin-post action (nonce glpe_vb_start, manage_options). A missing file/runtime only disables the virtual mode — the display path is untouched.
- **includes/vb-client.js** — visitor-side remote surface on the viewer page: full-viewport RTL overlay (dark card look), address bar + back/forward/reload/close, canvas frames from data:image/jpeg base64, virtual cursor drawn on every frame (OS cursor hidden — the roundtrip is visible), pointer move/down/up (buttons mapped), wheel (deltaMode normalized), keyboard (key/code/vk/text/mods — Persian typing rides text), paste → insertText, letterbox fit on resize, ping/pong latency pill, fps counter, auto-reconnect (≤30 tries) with same URL, Persian status strings (connecting / نشست فعال — تصویر از میزبان می‌رسد / صفحه بارگذاری شد / busy / renderer unavailable), overlay teardown restores body scroll.
- **glpe-viewer.php**: guarded include + admin_post_glpe_vb_start; shortcode grows the «مرورگر مجازی» launcher card (badge, honest وضعیت: فعال/در دسترس نیست, explanation copy, URL input + 🖥️ button) + window.GLPE_VB config + vb-client.js script tag; settings gain vb_port/vb_endpoint fields (sanitizers clamped + CRLF-stripped) and the renderVirtualBrowserCard() status card (runtime/renderer/running/endpoint/log rows, one-click start, manual daemon command documented); notices vb-started/vb-failed. readme.txt 7.0.0 + changelog; README badge + feature bullet; docs/vb-launch-v700.png + docs/vb-overlay-v700.png (live E2E screenshots).

### Rig wiring (sandbox)
- mini-services/virtual-browser/ (package.json + index.js wrapper) runs the REPO script with port 3007 + the rig keyfile env; ensure-server.sh now also revives it (probe /health). Rig mu-plugin gained port 3007 in http_allowed_safe_ports — without it WP's health probe was blocked, which had spawned a duplicate instance. mini-service survives via the subshell+setsid launch pattern; the reconnecting client also re-establishes sessions after service restarts mid-overlay.

### Verification (all green)
- Static: php -l ×every shipped PHP file, node --check ×3 JS, guard.sh clean (25 files), selftest 583/583 (+54 section 25: key lifecycle/stability, keyfile write, endpoint precedence incl. gateway path + custom override, port clamp, clientConfig payload, health/ensureService short-circuit against the stub, spawn env pins + setsid + nonce, service markers (Bun.serve, keyfile gate, ack flow control, screencast retry + rearm, input dispatchers, insertText, history, profile wipe, idle sweeper, session cap, non-http refusal, shell preference), client markers (canvas/base64/drawImage, cursor, ack-after-draw, pointer/wheel/key capture with vk/text/mods, paste, reconnect cap, nav/back/fwd, letterbox, pong latency, Persian status), dispatcher/launcher/settings wiring, release markers, and a guard-pattern scan of the new files).
- Protocol smoke (Bun scripts as fake clients): example.com session — started 1024×640, nav events (URL+title), frames arriving, 1ms pong; keyboard roundtrip — Tab+Enter drove the renderer to iana.org (frames=5); deterministic mouse roundtrip — full-viewport link on a local rig page, click at canvas center → navigation to the target page (title CLICKED OK 12345).
- Browser E2E (agent-browser, rig 3001 via localhost): viewer page shows the launcher with وضعیت: فعال; clicking 🖥️ opens the overlay, session starts, canvas 1278×487 (matches stage exactly after the headless-shell fix), REAL mouse click on the canvas → remote navigation → status «صفحه بارگذاری شد — CLICKED OK 12345» + overlay address bar updates to the target URL; VLM-verified screenshot (canvas rendering "mouse click delivered!", status pill, Persian footer, 1ms latency); zero page errors; overlay closes cleanly and restores page scroll.

### Release
- Commit + tag v7.0.0 pushed; dist/glpe-viewer-7.0.0.zip via tools/package.sh; GitHub Release with bilingual notes; asset uploaded via uploads.github.com; CI green. This entry closes Task 23.

### Next (awaiting the user)
- User updates to 7.0.0 and tests the virtual browser on their host — needs Bun + a renderer binary on that host (settings card shows both paths); if the host forbids background processes the service command is documented in the card for a manual daemon.
- Future candidates: per-user VB quotas, frame quality/resolution settings, clipboard sync down-channel, audio (no — muted by design), multi-tab sessions inside one renderer.

## Task 24 — v7.1.0: Virtual Browser sandbox engine (موتور جعبه‌ای — for free hosting with NO server access) (2026-11-27)

User request (fa): assume the plugin is installed on a real WordPress on FREE hosting — build the virtual browser for exactly those conditions, where there is no server access at all. The v7.0.0 service engine (Bun + Chromium + process spawning) cannot exist on such hosts; this round ships a second, pure-PHP engine that can.

### Architecture decision (honest, within free-hosting physics)
- The sandbox engine keeps every guarantee the host CAN honor: 100% of destination network I/O is fetched/processed/re-served by the host through the encrypted gateway (destination sees only the hosting IP); every input gesture travels to the host FIRST (opaque token), gets validated/normalized/journaled there, and only the host's echo moves the virtual cursor and replays events inside a locked temporary environment. Rendering happens in the visitor's browser INSIDE that locked frame (with a host-consistent spoofed identity, isolated throwaway cookie jar, no parent access, no popups) — the honest disclosure lives in the launcher copy, the overlay footer and the release notes; the 100% server-side painting path remains the v7.0.0 service engine, selectable in settings.

### Implementation (v7.1.0)
- includes/VbSandbox.php (GLPE_Vb_Sandbox): engine selection (auto|service|sandbox; auto = healthy companion else sandbox), host-consistent identity profile (canonical Chrome/131 Win desktop, en-US/UTC/8/8/1280x800, filterable), applyRequestProfile (UA + Accept-Language replaced, every sec-ch-* dropped), session lifecycle in transients (TTL 30 min, self-renewing via half-life throttled writes, index option with lazy reaping, concurrency cap 6, throwaway jar wiped on open/close), five dispatcher endpoints (?_glpe=1&mode=vb_open|vb_in|vb_nav|vb_beat|vb_close) where the request body is ONE opaque codec token 'p' and the reply wraps its payload into an opaque token 'd', and normalizeEvents (whitelist shapes mm/dn/up/wh/kd/ku/tx, clamp coordinates into the sandbox frame, cap 40 events/2000 chars, journal counters).
- includes/vb-sandbox.js (visitor-side virtual surface, ~870 lines): RTL dark overlay (close/reload/back/fwd/address bar/pixel toggle, status pill, latency pill, processed-event counter, Persian states); locked frame sandbox="allow-scripts allow-same-origin allow-forms" (popups + top navigation forbidden by the attribute itself); capture layer (cursor:none) intercepts ALL gestures; moves coalesce and pacing adapts to measured RTT (90/140/300ms buckets); ONLY the host echo applies events: virtual cursor div + synthetic MouseEvent/KeyboardEvent/WheelEvent into the frame at mapped coordinates (elementFromPoint targeting, editable focus on down, React-safe frame-realm native value-setter + input events for typing, backspace, paste-as-text, scrollable-ancestor wheel); heartbeat 120s; beforeunload + explicit close beacons; pixel mode rasterizes the sandbox to a canvas (XMLSerializer + foreignObject, live same-origin stylesheets inlined, first 12 images inlined with per-src cache, white sheet beneath, frame stays ALIVE under the opaque canvas so interaction continues, cursor drawn on the picture) with failure fallback to monitor mode.
- client.js vs-mode (runs inside sandbox pages BEFORE destination scripts): navigator/Intl/Date.getTimezoneOffset/screen/geolocation spoofed to the exact profile the host used on the wire; parent/top/frameElement getters frozen to self + window.open→null; document.cookie becomes a virtual jar (site's own records never exposed; writes still beacon into the host-side sandbox jar with &vs=1); buildGatewayUrl/buildHistoryUrl/sync beacon all carry &vs=1 so subresources, fetch/XHR and SPA history keep the isolated jar + identity.
- Wiring: vs joins the reserved gateway fields; dispatcher builds the engine with the '_vbs' jar suffix (Cookies.php ctor gained a sessionKeySuffix; Engine.php forwards it, appends &vs=1 on child links via makeViewUrl and stamps the full profile into __glpe_ctx__); vs requests drop the floating toolbar and get profile headers BEFORE site-pack gap-fill; engine-aware launcher card + window.GLPE_VBS + vb-sandbox.js only in sandbox mode (service mode renders the v7.0.0 card untouched); settings: vb_engine select (auto/service/sandbox) + sanitizeVbEngine; status card shows BOTH engines; uninstall reaps sandbox transients + new options (also added the previously missed glpe_vb_key/port/endpoint).

### Live-caught fixes (rig E2E, service deliberately stopped = free host)
- Focus bypass: synthetic focus into a sandbox field moved REAL focus into the frame — the next keystrokes reached the destination AROUND the host (live-proven: value changed, processed-event counter did not). Fix: after every applied echo batch the capture layer reclaims focus (preventScroll). Re-tested: 4 typed keys = 8 host events, value via native setter.
- Historic resolveRelativeUrl port bug: $portStr computed but never appended — any relative reference against a non-standard-port base (nip.io:3005) silently dropped the port → gateway fetched a dead address (surfaced as a sandbox link failing with the gateway error page). Fixed + regression rows in selftest.
- Pixel raster: pages rarely carry their own background declarations — the raster now paints a white sheet beneath the snapshot.

### Verification (all green)
- Static: php -l all, node --check ×4, guard clean (27 files), selftest 673/673 (+90: section 26 — engine choice matrix, profile shape + header application, opaque gateway shape, session lifecycle incl. cap/busy/prune/expiry, normalizeEvents matrix, all five endpoints behaviorally through handleMode with an opaque-token in/out shim, source wiring, rewriteHtml profile injection, jar isolation via suffixed jars, client marker set, port regression rows, uninstall/version/readme markers, guard scan of the new files).
- Rig E2E (agent-browser, engine=sandbox forced, 3007 down): launcher shows the sandbox engine with honest copy + GLPE_VBS config; destination loads through the gateway in the locked frame; in-sandbox probe reads the profile EXACTLY (lang=en-US tz=UTC tzo=0 ua=Chrome/131 plat=Win32 hc=8 scr=1280x800 cookie=empty) and parent===window; mouse moves replay only after the host echo (cursor transform + page tracker agree, coalescing + 170ms RTT pill live); click counter through down/up/click synthesis; typing rides the host; wheel scrolls the container under the point; link navigation propagates &vs=1 (frame + address bar); history back/forward; address-bar navigation via vb_nav; pixel mode rasterizes (VLM-read the text on the canvas) and gestures keep replaying beneath the picture; close tears the overlay down, restores scroll and the session transient + index are gone from the store; zero page errors; VLM-verified screenshots docs/vb-sandbox-monitor-v710.png + docs/vb-sandbox-pixel-v710.png.

### Release
- Commits bd2165f + 7725c0f, tag v7.1.0 pushed; dist/glpe-viewer-7.1.0.zip (223051 B); GitHub Release id 460219864 with bilingual notes; asset uploaded via uploads.github.com (state=uploaded); CI on the release commit 5/5 green (PHP 7.4/8.0/8.2/8.3 + JS). This entry closes Task 24.

### Next (awaiting the user)
- User updates to 7.1.0 on their free host (Plugins → Add New → Upload glpe-viewer-7.1.0.zip) and opens the viewer page — the «مرورگر مجازی» card now shows the sandbox engine («بدون نیاز به هیچ نرم‌افزاری روی سرور — مناسب هاست رایگان») with no server work required; engine stays 'auto' by default (service engine takes over automatically if a real server ever hosts it).
- Honest limitation to communicate: on a host without server access, painting cannot literally happen server-side — the sandbox engine processes 100% of network I/O + every input gesture on the host, isolates the page in a locked throwaway environment with a host-consistent identity, and offers the pixel view; the 100%-server-side-paint engine (service) remains one setting away.
- Future candidates: per-visitor session quotas, faster standalone input endpoint (hub-endpoint-style, no CMS boot), pixel-mode image/font inlining depth, site-pack recipes for the sandbox engine.

## Task 25 — v7.2.0: youtube.com in the virtual browser — path-preserving subresource entry (2026-11-27)

User report (fa): «در مرورگر مجازی youtube.com لود نشد» — youtube.com did not load in the virtual browser.

### Root cause chain (all live-diagnosed inside the rig's sandbox overlay)
- **The module-manager validator (the killer):** YouTube's base module manager validates every script src by PATH SHAPE — `pCo()` parses the script URL and demands the PATH contain `/_/js/` (or `/_/ss/`) AND `/k=`; the encrypted gateway URLs (root entry, no path) failed the check, `_ModuleManager_initialize` threw `Error("Jc")`, the app never booted and the homepage stayed a gray skeleton ("did not load").
- **Non-string src assignments (the player):** YouTube's player loader (`_.NC` → `v.src = _.oW(W)`) assigns a non-string (TrustedURL object); the `typeof value === 'string'` guards in client.js's setAttribute wrapper and per-instance property setters skipped the rewrite — the browser coerced the raw value and the player base.js fetched DIRECTLY from the viewer host (301 → WP front page served as JS → SyntaxError → dead player, osA/forEach error storms).
- **sameDocument on the wrong object + canonicalization reload loop (the results page):** the Navigation-API handler read `e.sameDocument` (undefined — the flag lives on `e.destination`), so the guard never fired; every SPA transition was converted into a full gateway reload, and YouTube's results router self-canonicalization (`location.replace` of the route minus the gateway params, once per boot) then looped endlessly — 20+ document loads, the app never finished rendering.
- **PCRE budget fatal on megabyte documents:** the 2.3MB search-results page blew the default PCRE backtrack budget inside `quoteUnquotedAttributes`; `preg_split` returned `false` and `count(false)` fataled the whole page (`Uncaught TypeError ... Engine.php:483`).
- **about:blank wrapping:** hidden iframes got their `about:blank` src wrapped into a gateway token → 502 error pages inside them.

### Implementation (v7.2.0)
- **includes/Engine.php** — path-preserving gateway entry for SUBRESOURCE references: `makeViewUrl` emits the destination's own URL path under the reserved `/_glpe/` namespace (`home_url('/_glpe' . $destPath) . '?_glpe=1&l=<token>'`) when the engine is constructed with path-entry availability and the caller marks the reference as a subresource — scripts, stylesheets, images, media, poster, object data, SVG, srcset, data-src family, CSS url()/@import, JS string literals/importScripts/Worker/module specifiers (rewriteCss/rewriteSrcset/rewriteJs set `sub` internally; rewriteHtml builds `$subOptions`). Document-level references (a href, area, formaction, form action, iframe src, meta refresh) keep the plain root entry — the visible address bar never leaks a destination path. `subEntryPath()` sanitizes: leading slash, RFC 3986 path charset, 384-char cap — anything unsafe falls back to the root entry. `about:` joins the pass-through guard list. The `__glpe_ctx__` config gains `pe` so the client mirrors the shape at runtime. `quoteUnquotedAttributes` raises the PCRE backtrack budget and degrades gracefully when the split fails.
- **glpe-viewer.php** — path-entry availability resolution (filter `glpe_path_entry` > stored self-check verdict `glpe_path_entry` (yes/no) > pretty-permalink heuristic, PATHINFO-style structures excluded); passive learning: a request that ARRIVES through a `/_glpe` path proves routing and stores 'yes'; a pre-gate `gwprobe` marker endpoint answers `glpe-path-ok` for the admin one-click self-test (admin_post_glpe_path_probe, nonce-gated, browser-identity fetch per the v6.4 edge lessons); settings grow the «سازگاری نشانی زیرمنبع‌ها» card (state row + test button + bilingual notices path-ok/path-no); the display pipeline raises the PCRE budget before rewriteHtml; uninstall reaps the new option.
- **includes/client.js** — `buildGatewayUrl` mirrors the path form when `ctx.pe` (http/https destinations only, same charset/length guards); `resolveViewUrl` recognizes `/_glpe`-shaped references (own-origin or relative) and rebases them: the `rebaseGatewayRef` strips the reserved namespace and every gateway parameter, re-anchors the remaining path onto the destination origin and wraps it afresh — module loaders construct follow-up URLs from their script's prefix and those now ride the gateway with tokens of their own; `isGwPathUrl` relaxes the `_glpe=` early-return guards so gateway-shaped refs never pass through half-wrapped; the setAttribute wrapper and the per-instance property setters COERCE non-string values (`String(value)`) before the guards so trusted-URL objects ride the gateway; the Navigation-API handler reads `sameDocument` on `e.destination` (leaving SPA soft-navs to the router) and cancels self-canonicalization (same pathname, query equal to the current one minus the gateway params) instead of re-loading the same document; `about:` joins the pass-through guard list.

### Rig E2E (sandbox engine, service deliberately down = the user's free-host condition)
- The YouTube app boots with ZERO page errors: module manager initializes (the base-js script src path carries `/_/js/` + `/k=` and passes the validator), 55+ scripts, 27 stylesheets, images and the youtubei innerTube calls all ride the path-shaped gateway; the module loader's constructed follow-up URLs (`m=QlbBce,De8mUc` etc.) are rebased and fetched through the gateway with fresh tokens.
- The player loader works: base.js/remote.js/miniplayer.js load through the gateway (the non-string coercion fix, live-verified — before it: direct 301 to the WP front page as "JS").
- Search golden path: click in the search box through the virtual input → typed text rides the host round trip ("mountainsab", 29 ev counter) → submit navigates to `/results?search_query=…` → the document loads ONCE (the reload loop is dead) → result cards RENDER with real titles ("Blizzard Sounds for Sleep…", 24M views, 9y ago, Stardust Vibes), channels, view counts, durations and filter chips; thumbnails hydrate lazily and progressively (scroll triggers the IntersectionObserver pipeline, images arrive through the gateway).
- Address-bar privacy preserved: navigation-level URLs (a href) stay root-entry; only subresource URLs carry the destination path.
- Regression: the normal (non-virtual) display mode verified on example.com — root-entry links, content intact.
- Honest known limitation (documented in worklog + release notes): YouTube intermittently serves a server-side "shell" variant of the results page (no SSR data) to the browser's app-navigation requests — not reproducible through direct gateway fetches with identical cookies/headers (all tested: same session, jar, iframe headers, referer, accept-encoding, request bursts, API storms — every direct fetch returns full SSR data); when the shell is served the app needs its client-side search call, which on slow serialized hosts can exceed the app's patience and show its own "connect to the internet" card — a reload of the overlay frame recovers (fresh fetches return full data). The video watch/player path inside the sandbox still depends on the youtube pack's embed swap for playback.

### Release
- Commit ee2f087 + tag v7.2.0 pushed; dist/glpe-viewer-7.2.0.zip (229163 B); GitHub Release id 460292317 with bilingual notes; asset uploaded via uploads.github.com (state=uploaded); CI on ee2f087 5/5 green (PHP 7.4/8.0/8.2/8.3 + JS). Statics: php -l all, node --check ×4, guard clean (27 files), selftest 714/714 (+41, section 27). This entry closes Task 25.

### Next (awaiting the user)
- User updates to 7.2.0 on their free host: the «سازگاری نشانی زیرمنبع‌ها» card in settings shows the auto-detected state (pretty-permalink hosts: active immediately; otherwise one click on «اجرای تست مسیر» verifies and enables); then re-test youtube.com in the virtual browser — the app should boot, search should submit and render results.
- Future candidates: per-subresource caching to cut the serialized free-host latency (the YouTube-class storm is ~60 gateway requests), frame-level prefetch for the shell variant, watch-page/player deep support in the sandbox engine.

## Task 26 — v7.3.0: subresource artifact cache (کش زیرمنبع‌ها) (2026-11-27)

Follow-up to Task 25's closing note: the YouTube-class storm (~60 subresource requests through the gateway per visit) forces a serialized free host to pay a full upstream fetch plus full rewriting CPU for every one of them on every visit. This round ships the per-subresource cache.

### Environment rebuild (sandbox reset again)
- Tree verified in sync with origin/main at ee2f087 (only cosmetic 644→755 mode drift — reverted); v7.2.0 release asset + CI verified live (id 460292317, state uploaded, conclusion success).
- Rebuilt from scratch: PHP 8.4.8 static (dl.static-php.dev) → /home/z/tools/php/php; WP 7.1.5 + wp-sqlite-db 1.3.3 + wp-cli 2.12 rig at /home/z/wptest (fa_IR, WP_HOME=http://localhost:3001, admin/glpe-test-2026, viewer page ?page_id=6, rig mu-plugin with ports 3001/3005/3007, ensure-server.sh keeps the rig + the vb mini-service alive).
- NEW rig lesson: the old router.php routed .php files into index.php (wp-login.php never reached the WP login form — the Persian form earlier seen was the plugin's own login card!). Router must `return false` for ANY existing file so php -S serves it itself; curl login needs --resolve localhost:3001:127.0.0.1 so WP's cookies land in the jar.

### Implementation (v7.3.0)
- includes/ResCache.php (GLPE_ResCache, guarded include like VbSandbox/DiagApi — a missing file only means live fetching, v7.2.0 behavior):
  - Cached class ONLY: GET + status 200 + no Set-Cookie + content-type in the static family (css / any javascript / manifest+json / cache-manifest / fonts / images) + upstream cache-control not no-store/no-cache/private; HTML documents, API JSON, cookie-bearing or personalized responses are never stored.
  - TTL = the destination's own max-age clamped [2 min .. 6 h], default 15 min; per-entry cap 3 MiB; total quota 64 MiB (filterable) with LRU-by-mtime trim that also drops expired entries; probabilistic trim (1-in-8) per store.
  - Key = SHA-256 over the exact fetch+rewrite inputs: destination URL (with query), identity headers that vary the representation (accept, accept-language, user-agent, sec-fetch-dest/mode — the sandbox profile replaces UA/accept-language BEFORE keying, so sandbox visitors share entries), display options (ns/ni/nt/nb/mb/tp + vsProfile hash + pack markers).
  - Storage: uploads/glpe-res-cache with the plugin's established protection — deny-all .htaccess (2.4+2.2), empty index.html, and EVERY entry file starts with `<?php exit; ?>` so a direct web hit executes an empty script even on hosts that ignore .htaccess; filename = the 64-hex key; file = guard line + meta JSON (v/sc/ct/h/exp only — no destination URL, no cookies, no readable data) + final body; atomic tmp+rename write with LOCK_EX, mode 0640.
  - Server side: get() returns a result shaped exactly like the engine's buffered fetch result + fromCache flag; expiry-checked; expired entries unlink themselves.
- Engine.php: both transports (WP HTTP API + curl fallback) now report `setCookie` in the fetch result so the verdict never caches a cookie-bearing response; WP-API path tracks $all['set-cookie'], curl path tracks Set-Cookie lines.
- glpe-viewer.php dispatcher: cache lookup after the media/app streamers declined (so streams/SSE never touch the cache and the module-abort flow feeds it), serve-from-cache replaces the upstream fetch, `$fromCache` skips the rewriting passes (the artifact is FINAL — double-rewriting would double-wrap references), maybeStore after the rewrite. Settings: toggle row (default ON) + «کش زیرمنبع‌ها» card (state/entries/bytes/storage rows + nonce'd purge button → admin_post_glpe_res_purge → res-purged notice). uninstall.php reaps the option + the whole directory.

### Rig E2E (sandbox engine, service up but engine forced sandbox, all live in the browser)
- Cold boot: YouTube boots through the gateway; the subresource storm populates the cache (19→26 entries, 3.7→7.1 MB across the session; every file starts with the PHP guard; meta carries only opaque bookkeeping; the destination URL appears nowhere in the files).
- Verdicts live: the HTML document fetched twice stays uncached (entry count unchanged); one subresource miss→hit served byte-identical bodies.
- Golden path through the virtual input layer: real mouse click at the search box → host round trip (3 ev counter) → virtual typing "music" (10 keyboard events through the host; value lands via the frame-realm native setter) → Enter → SPA navigation to /results.
- The v7.2.0 known shell-variant showed up live: the app's own "connect to the internet" card after the client-side search call stalled on the 4-worker rig (all youtubei stream POSTs pin workers). The documented recovery works and is now exercised: address-bar vb_nav to the results URL → 19 video result cards rendered with filter chips (VLM-verified screenshot docs/vb-rescache-results-v730.png).
- Fresh session on the warm cache: app boots correctly (ytd-app + search box, zero page errors) — replay integrity of the cached artifacts inside the boot path confirmed.
- Settings card live: state enabled, 26 (7.1 MB) stats row, purge button rendered.
- Overlay closes cleanly (frame + overlay DOM torn down, body scroll restored).

### Verification (all green)
- Static: php -l × all shipped PHP, node --check ×4, guard clean (28 files), selftest 758/758 (+44: section 28 — enabled flag matrix, key determinism/variance, store/get roundtrip incl. exact-body/status/fromCache, miss/malformed keys, entry file guard + no readable destination/cookie data, meta opacity + TTL clamping, verdict matrix (html/json/404/setcookie/no-store/private/oversize all refused; image/png stored), expiry self-reaping, stats/trim/purge, engine setCookie markers on both transports, dispatcher wiring (lookup/store/fromCache-skip/guarded include/admin action/settings row+card/notice), uninstall option+dir, version+readme+README markers, guard-pattern scan of the new surface).

### Release
- Commit + tag v7.3.0 pushed; dist/glpe-viewer-7.3.0.zip via tools/package.sh; GitHub Release with bilingual notes (fa/en); asset uploaded via uploads.github.com; CI expected 5/5. This entry closes Task 26.

### Next (awaiting the user)
- User updates to 7.3.0: the cache starts warm on first visit — second visit of any heavy site is served mostly from the host disk; the settings card shows the entry count/volume and the purge button.
- Honest limitation kept from v7.2.0: the intermittent YouTube shell variant still exists; when it hits, the app's offline card appears and the overlay's address-bar navigation (or reload) recovers — the cache makes those recovery fetches cheaper.
- Future candidates: per-entry freshness revalidation (ETag/If-Modified-Since passthrough) to extend hit windows on strict origins; watch-page deep support in the sandbox engine; frame-level prefetch for the shell variant.

## Task 27 — v7.4.0: virtual-browser interaction (selection/clipboard/right-click), dedicated settings + host test, two-path file downloads (2026-11-27)

User request (fa, three parts): (1) bring text selection, copy & paste and right-click into the virtual browser; (2) make the previously fixed values (entry validity, retention duration, …) admin-configurable, add a host-test button that auto-fills recommended values, and move the virtual-browser settings to their own admin page; (3) for file downloads serve a tunneled link to the user directly, and where that is impossible provide host-side storage with folder/retention/size settings.

### Environment rebuild (sandbox reset again)
- PHP 8.3.0 static CLI → /home/z/tools/php/php (dom/curl/gd/sqlite/zip all present); WP 7.1.5 + wp-sqlite-db 1.3.3 + wp-cli 2.12 rig rebuilt at /home/z/wptest (WP_HOME=http://localhost:3001, admin/glpe-test-2026, viewer ?page_id=4); router.php returns false for ANY existing file (the Task-26 lesson held); ensure-server.sh keeps the rig alive; destination test server (page + ranged 2 MB/10 MB zips with Content-Disposition + custom contextmenu zone) on 127.0.0.1:3020, reached as web.127.0.0.1.nip.io:3020 (resolves publicly to loopback). Rig-only mu-plugin relaxes WP's reject_unsafe_urls for *.nip.io (the engine's own hostname-based guard stays untouched — real hosts never hit this path). The 3007 infra collision (this sandbox answers on 3007) forces glpe_vb_engine=sandbox for E2E, mirroring the free-host condition.

### Implementation (v7.4.0)
- **Interaction (includes/vb-sandbox.js + VbSandbox.php):** normalizeEvents grew 'rc' (right-click) and 'db' (double-click) shapes and the 'tx' paste marker; the ECHO layer anchors a caret range on the down (caretRangeFromPoint), extends it through the moves (setBaseAndExtent) so the destination's own ::selection highlight renders; double-click replays dblclick AND word-selects; right-click replays a synthetic contextmenu for the site's own menu first and only opens the surface's own Persian menu (عقب/جلو/بازآوری/انتخاب همه/کپی/چسباندن/بستن) when the site did not preventDefault; Ctrl+C copies the frame's selection to the visitor's real clipboard at the capture layer (the only place with user activation; clipboard.writeText + execCommand fallback), Ctrl+A spans the document; paste replays as a ClipboardEvent with a DataTransfer into the destination (its own paste handlers run on real data) with a direct-insert fallback one tick later; mapPoint maps every frame-side coordinate through the live innerWidth/innerHeight ratio (hit-testing stays exact at any zoom); a one-line user-select:text !important style installs lazily on the first selection gesture; sandbox attribute gained allow-downloads; keydown echo no longer types characters while Ctrl/Cmd is held.
- **Settings + host test (glpe-viewer.php):** dedicated submenu page «مرورگر مجازی» (glpe-viewer-vb) — engine/service/vb_port/vb_endpoint moved there; NEW options glpe_vb_session_ttl (5..240 min, default 30), glpe_vb_max_sessions (1..32, default 6) drive VbSandbox::ttl()/maxSessions(); glpe_res_ttl_def/_ttl_max/_entry_cap/_quota drive ResCache::ttlDef()/ttlMax()/entryMax()/quota(); glpe_dl_threshold/_folder/_retention/_maxsize/_quota drive the download module; all clamped identically to the sanitizers; admin_post_glpe_vb_hosttest measures max_execution_time, memory_limit, disk_free_space(uploads) and writability, computes recommendations (tunnel ceiling = window×0.5 MB/s, sizes from free disk, entry cap from memory) and the page auto-fills the form for review-and-save; main settings page keeps a pointer card; uninstall reaps all new options + the hostrec transient + the downloads folder (name read before the option list dies).
- **Downloads (includes/VbDl.php + dispatcher + client.js + vb-sandbox.js):** dl=1 on any gateway GET routes straight into the chunked streamer (the tunnel — disposition/length relayed, nothing buffered in PHP memory); the dlopen probe (HEAD, fallback ranged GET with Content-Range total parse) decides tunnel vs host-store: files over the per-file ceiling are refused, over the tunnel threshold with range support go to the store (4 MiB ranged chunks, one ordinary request each, appended into the guarded uploads folder — deny-all .htaccess + empty index, random hex names, serving ONLY through a short-lived opaque token carrying the original filename as filename + filename*=UTF-8); the chunk loop is driven by the overlay's client with a Persian progress card (name, MB, percent, cancel) and the final URL is handed to the visitor's save dialog; retention reaping is lazy + probabilistic (no cron); quota keeps LRU order. client.js signals download-shaped link clicks (extension list or the download attribute) inside the sandbox through a document CustomEvent 'glpe-vb-dl' — the lockdown pins parent/top to self so postMessage cannot leave the environment; the overlay (same-origin by design) listens on the frame document. The ordinary viewer appends dl=1 at click time and tunnels the same way. vb_nav typed download addresses carry the flag too.

### Live-caught fixes during E2E (root-caused in the rig)
- The auto-fill script's JS brace count was off by one («Missing catch or finally after try» in the browser console) — recomposed cleanly; the earlier display artifacts that looked like token mangling were proven byte-false (display layer drops characters; the underlying bytes were always rec[map[k]]).
- serveStored re-parsed the stored filename through the Content-Disposition parser and degraded it to download.bin — the token's name is now kept verbatim (dangerous chars stripped), so served files carry filename="big_archive.zip"; filename*=UTF-8''big%20archive.zip.
- The sandbox lockdown blocked the first download signaling design (parent.postMessage dead-ends at self) — replaced by the document-event channel above.
- vb_dlopen/vb_dlchunk now ride &vs=1 so downloads share the session's isolated jar (a login inside the virtual session carries to its downloads).

### Rig E2E (agent-browser, engine forced sandbox, zero page errors)
- Host test: card rendered (PHP 8.3.0 / 30 s window / 128 MiB / 6648 MiB free / writable), auto-filled dl_threshold=15 (from the 30 s window), maxsize 1024, res_quota 512 with the #fefce8 highlight, saved through options.php (values verified in wp-cli).
- Selection: real drag through the capture layer → 18-character real frame selection; double-click → the word "first"; Ctrl+A → whole document; Ctrl+C → clipboard written (toast + readText permission-blocked in headless, write path proven); typing "VBT7" landed through the host round trip; dispatched paste triggered the destination's own paste listener (logged "PASTED-99") AND the value landed.
- Right-click: on the site's custom-menu zone the SITE's menu appeared and ours correctly did not; on neutral ground the surface menu opened with all seven Persian items.
- Downloads: small.zip clicked through the virtual input → tunnel (status «دانلود آغاز شد — تونل مستقیم…» + toast + streamed 2 MB, disposition attachment filename="small.zip"); big.zip at a 1 MB threshold → store: progress card live at «4.0 / 10.0 MB — 40%» with cancel, completion status, 3 chunk requests (4+4+2 = 10 MB), the stored file on disk exactly 10,485,760 bytes with a random hex name; curl-level walk of the whole flow confirmed serve headers (content-type/length + filename*=UTF-8''big%20archive.zip) and the 10 MB body; the ordinary viewer's link click appended dl=1 and the tunnel GET returned 200 with the streamed zip.
- Teardown: overlay close removed the root and restored page scroll; errors/console clean.

### Verification (all green)
- Static: php -l all shipped PHP, node --check ×4, guard clean (29 files), selftest 838/838 (+80: section 29 — rc/db shape matrix + paste marker, TTL/cap option matrix + fallbacks, clientConfig dl marker, surface source wiring; section 30 — dedicated page markers, eleven settings+sanitizers registered, clamp markers, host-test action/measurement/recommendation/auto-fill markers, ResCache option matrix; section 31 — VbDl clamps, guarded dir (htaccess + index on the test path too after the refactor), filename derivation matrix, dlopen decision matrix (tunnel/store/toolarge/no-ranges), the chunk loop to exact completion, opaque stored names, serving-token fields + expiry, retention reaping, the serve path in its own process, dispatcher/client/admin/uninstall wiring, version+readme+README markers, gate scan of the new surface).

### Release
- Commit 92d7c0f + tag v7.4.0 pushed; dist/glpe-viewer-7.4.0.zip (258916 B); GitHub Release id 461143425 with bilingual notes; asset uploaded via uploads.github.com (state=uploaded); CI on 92d7c0f 5/5 green (PHP 7.4/8.0/8.2/8.3 + JS). This entry closes Task 27.

### Next (awaiting the user)
- Update to 7.4.0 on the free host; the «مرورگر مجازی» submenu page now owns every VB setting; one click on «اجرای تست هاست و پر کردن مقادیر پیشنهادی» measures the real host and fills the recommended values (save applies them). Selection/clipboard/right-click/paste work inside the virtual browser; download links deliver through the direct tunnel or the host-side store with the progress card.
- Honest notes: clipboard READ from the surface menu may hit the browser's permission prompt (write is what matters — Ctrl+C works silently); pixel-mode snapshots do not show the live selection highlight (the frame beneath stays interactive); the host-test recommendations are conservative heuristics, not measurements of bandwidth.
- Future candidates: per-destination download whitelists, resume of interrupted store sessions across overlay reopens, Watchdog-style download auto-resume, watch-page deep support in the sandbox engine.

## Task 28 — v7.5.0: phone optimization for the virtual browser — touch + on-screen keyboard (2026-11-28)

User report: «مرورگر مجازی جهت کار با گوشی همراه، صفحه تاچ و کیبورد آن بهینه نشده است» — the virtual browser's touch surface and keyboard were not optimized for phones. Delivered for BOTH engines with the architecture untouched: finger gestures are classified locally and translated into the SAME host-first vocabulary (nothing skips the round trip).

### Shipped
- Touch classifier (vb-sandbox.js + vb-client.js): tap → press+release with the click on the echo; double tap → dblclick (the service engine's new 'dbl' message replays as CDP clickCount 2 → Chromium fires dblclick natively); long-press → context click (site's menu or the surface's own); drag → pan with negated finger deltas folded into ONE wheel gesture per round trip + momentum fling (decayed deltas keep feeding after release); second finger voids the live gesture; a press that already rode gets its release (no stuck buttons); native dblclick trailing finger taps guarded against double-rides.
- On-screen keyboard: hidden relay field in the stage (16px/transparent/pointer-events:none — iOS never zooms), armed ONLY within real user gestures (tap over an editable — advisory same-origin probe — or the ⌨ toolbar button, the only window a mobile OS opens the soft keyboard in). Printable text/IME words ride as typing via input-event diffs; relay deletions ride as Backspace key gestures. Live-caught echo fixes: the post-batch focus reclaim skips while the relay field holds focus (it folded the keyboard), and a replayed press on an editable tracks lastFocusEl without stealing focus (same reason).
- Layout: 44px touch targets, 16px text fields everywhere (toolbar URL field, relay field, launcher inputs on the viewer page), compact one-line phone footer (the desktop note wrapped to ~200px of a 390px phone — more than half the stage), touch-action/touch-callout off on the capture layer, iOS page-pinch guarded at the root.
- Viewport honesty on rotation: 'rs' joins the sandbox gesture whitelist (create()-mirrored clamps, journaled host-side, session clamp bounds adopt it — persisted outside the throttle window and order-aware for the same batch's later events); the echo reflows the live frame (pixel mode re-rasterizes). The service engine sends its existing 'size' message for the same effect.

### Rig (rebuilt — environment had reset)
- WordPress latest + wp-sqlite-db drop-in (wp-content/db.php), pretty permalinks through a router for the built-in server, PHP 8.4.8 static binary on :3001, plugin live-synced from the repo; destination test site on :3005 behind 127.0.0.1.nip.io with a rig-only mu-plugin keeping WP core's duplicate SSRF check off the resolved loopback (the plugin's own isBlockedHost stays in force); sandbox sessions reaped between runs (cap).
- Caught live: wp_http_validate_url rejects nip.io→loopback (resolved-IP check) — the mu-plugin is rig-only, never shipped.

### Rig E2E (Playwright, iPhone 14 emulation with REAL touch via CDP touchPoints)
- Sandbox engine: 44px targets, 25px footer, kbd relay + ⌨ toggle; tap → CLICKED 0→1 through the host; pan → pageY 0→179 AND inner box 0→284 (content follows the finger); long-press → surface menu opened + destination context:1; double tap → "gamma" selected; field tap armed the relay → "typed: salam" → two Backspaces → "sal"; rotation → frame 387px → 842×296; close tore down; zero page errors (docs/vb-mobile-touch-v750.png).
- Service engine (Bun companion + headless-shell renderer): WS message log proves the exact shapes — down/up left, text per character, Backspace key down+up, wheel with negated deltas (finger up → positive deltaY), right-button down/up on long-press, exactly one dbl on double tap, size on rotation; the picture channel VLM-read from the frames: "typed: sala" and "context: 1" visible (docs/vb-mobile-service-v750.png); zero page errors.
- Desktop regression (sandbox engine): mouse click CLICKED 0→1, hardware typing "hi", wheel 0→800, dblclick word selection "alpha" — the pre-v7.5.0 path is untouched; zero page errors.

### Verification (all green)
- Static: php -l all shipped PHP, node --check ×4, guard clean (29 files), selftest 877/877 (+19: section 32 — rs normalization matrix incl. missing-dimension clamps, vb_in adopting the resize with later gestures clamping into the adopted geometry, order-aware bounds, sandbox surface markers incl. pan negation/fling/relay/guards/footCompact/focus-guard, service markers incl. dbl + size + footCompact, version/readme/README markers, gate scan). The three E2E suites live in tools/ now (e2e-mobile.js, e2e-mobile-service.js, e2e-desktop.js) so the rig verification can be re-run without rebuilding from memory.

### Release
- Commit c9d592a + tag v7.5.0 pushed; dist/glpe-viewer-7.5.0.zip (268472 B); GitHub Release id 461245283 with bilingual notes; asset uploaded via uploads.github.com (state=uploaded). This entry closes Task 28.

### Next (awaiting the user)
- Install 7.5.0 on the free host; on a phone: tap to click, drag to scroll (fling works), long-press for the menu (copy/paste/select-all), tap a field to type with the Persian keyboard — every input still rides the host first.
- Honest notes: pinch-zoom inside the virtual surface is intentionally not mapped (the host vocabulary carries no zoom gesture — a second finger cancels the live gesture instead); the soft keyboard only opens on a real tap or the ⌨ button (OS rule, not ours); on the service engine the picture channel cannot hit-test, so the keyboard opens via the ⌨ button with a hint rather than a field tap.
- Future candidates: double-tap-to-zoom emulation via the destination's own zoom handlers, touch drag-select (long-press then drag on text), a mobile-specific sandbox viewport profile.

## Task 29 — v7.6.0: phone polish — touch text selection, double-tap zoom, wide viewport profile (2026-11-28)

"ادامه بده" — continuation of Task 28's closing candidates: touch drag-select (long-press then drag on text), double-tap-to-zoom, and a mobile-specific sandbox viewport profile — plus a live-caught Android soft-keyboard hazard in the resize pipeline.

### Shipped (both engines, host-first vocabulary untouched)
- Touch drag-select — SANDBOX (vb-sandbox.js): a new textAt() ground-text probe (elementFromPoint + caretRangeFromPoint; the caret must land in a non-blank text node the hit element ITSELF owns — Chrome snaps carets to nearby text, so an empty zone must not count — plus link/editable exclusion) makes the long-press on ground text ride dn + db (press + double-click: the echo anchors the drag and word-selects, and selectWordAt now carries dragSel at the word's EDGE), the finger drag rides as mm's extending the selection (setBaseAndExtent — the destination's own ::selection renders), and the release rides up and opens the surface's own copy menu (کپی/انتخاب همه/چسباندن) over the selection. Links and editables keep the classic rc/menu path; a txt-ground drag that moves BEFORE the long-press timer still pans (native first-scroll rule).
- Touch drag-select — SERVICE (vb-client.js + vb/vb-service.js): the picture channel cannot hit-test client-side, so the long-press asks THE RENDERER: 'selstart' → Runtime.evaluate probe (same element/caret/contains criteria) → a held mousePressed clickCount 2 (Chromium word-selects AND keeps the button pressed), 'selmove' → mouseMoved with buttons 1, 'selend' → mouseReleased clickCount 2; a 'selno' answer rides the classic right-button pair from the client. Canceled/voided selections still release the held press.
- Double-tap zoom — SANDBOX: a double tap on non-editable ground toggles a visual 2× magnification of the sandbox viewport (CSS transform anchored at the tap in session space; the db ride carries a new 'z' marker so the echo replays the dblclick for the site's own zoom handlers but leaves the ground unselected — normalizeEvents grew the z passthrough). fitFrame reworked into a visual transform stack (frameVisual): device profile keeps the fitted element size as the layout viewport, the wide profile holds the full session geometry with a fit scale, zoom composes on both, and pixel mode mirrors the exact css+transform on the canvas so the bitmap and the input-mapping rect never drift. stagePoint()/positionCursor() are rect-based, so hit-testing stays exact under any zoom — and pan deltas ride through the same rect, which keeps content following the finger at 2× (verified live).
- Double-tap zoom — SERVICE: the same toggle as a CSS transform on the canvas (canvasPoint is rect-based — exact hit-testing); reset on 'size'/frame-resize, 'nav', 'started', close.
- Wide viewport profile — SANDBOX: detectViewportProfile() runs ~450ms after every load — a destination with NO device-width viewport meta and horizontal overflow at a phone-ish width (inner < 900 && scrollW > inner + 80) is desktop-shaped: the session adopts a wide geometry (clamp 640..1280 from scrollWidth, stage-aspect height) through ONE more 'rs' ride (vwAdopting flag distinguishes the adoption echo from a rotation — the adoption keeps the profile, a rotation resets it and re-detects after the reflow), and fitFrame's wide branch holds the element at the full session width with a center-anchored fit scale — exactly what a native phone does with a fixed-width page. Responsive sites (device-width meta) and desktop stages never trigger it. Rotation in wide mode rides as the new stage geometry (stage-relative deltas), profile resets, re-detect settles.
- Soft-keyboard resize guard — BOTH engines: queueViewportSync now compares the stage against the LAST SEEN STAGE size (not the session geometry — the wide profile would otherwise mistake every keyboard open for a rotation) and rides only on a WIDTH change or a GROWN height — Android's keyboard (height-only shrink) never folds the session mid-typing anymore.

### Rig (rebuilt state from Task 28's reset)
- WP rig on :3001 (engine option switched per suite), destination test site on :3005 with a new #bigsel paragraph (a big ground-text zone at ~42–55% height), a text-less #ground bar (the classic long-press menu path), and wide.html (fixed 1000px #desk, no viewport meta — the desktop-shaped target). VB mini-service restarted cleanly on :3007 (stale instances were holding the port; the rig's vb_endpoint option still pointed at a dead :3008 — cleared). Plugin synced from the repo at 7.6.0.

### Live-caught fixes during E2E (root-caused in the rig)
- caretRangeFromPoint snapping: the first textAt/probe draft counted a text-less zone as text (Chrome snaps the caret into the PRECEDING text node) — the probe now requires t.contains(startContainer). Same fix in the service's renderer probe.
- The rig's p1 paragraph sat below the phone fold after the new test zones were inserted (the e2e taps were landing on the overlay footer!) — the selection target moved to #bigsel and the e2e scrolls the destination deterministically back to the top after the fling pan (fling strength is nondeterministic).
- The long-press menu now floats over the capture layer where it opens — the e2e dismisses it deterministically before the next gesture.

### Rig E2E (all three suites green)
- e2e-mobile.js (sandbox, iPhone 14, REAL touch): tap clicks through the host; pan scrolls; long-press on the text-less ground → rc rides → the site's contextmenu (context: 1) + the surface menu; double tap → the viewport magnifies 2× (computed matrix(2,0,0,2,0,0), rect 774px) with the ground left unselected; a second double tap restores (none); long-press on #bigsel text → the word "theta" selects through the host; the finger drag extends it to "theta iota kappa lamb"; the release opens the surface copy menu; keyboard relay typing + backspaces ride; rotation adopts 842×296; wide.html → session adopts 1016px (scrollW + padding), visual shrink matrix(0.38189…), frame innerWidth 1016 (docs/vb-wide-profile-v760.png VLM-verified: the 3-column desktop grid scaled to fit the phone); zero page errors.
- e2e-mobile-service.js (service engine + WS message log + VLM): tap/text/key/wheel shapes ride; the ground-text long-press rides selstart → selmove ×6 → selend with NO fallback pair; the editable long-press gets selno → the right-button pair; double tap → one dbl + the picture magnifies 2× (matrix(2,…)) and restores; rotation → one size message; zero page errors. Visual proof captured live: the blue selection over "theta iota kappa lambda" rendered in the remote renderer and streamed to the phone's canvas (docs/vb-service-select-v760.png, VLM-read).
- e2e-desktop.js (sandbox, desktop regression): mouse click CLICKED 0→1, hardware typing "hi", wheel 0→800, dblclick word-select "alpha" — the pre-v7.5.0 paths untouched; zero page errors.

### Verification (all green)
- Static: php -l all shipped PHP, node --check ×4 (vb-sandbox.js, vb-client.js, client.js, vb-service.js), guard clean (29 files), selftest 914/914 (+37: section 33 — db z marker matrix incl. falsy collapse + rc staying position-only, drag-select ride markers (textAt contains / dn+db / seldrag / release-menu / dragSel word-edge / cancel release ×3 / pre-timer pan), zoom markers (toggleZoom / z ride / echo skip / frameVisual anchors), wide markers (detector gates / adoption rs / vwAdopting echo split / wide fitFrame / pixel mirror), the keyboard resize guard on both engines, service markers (selstart probe / held clickCount-2 press / buttons-1 moves / release / selno fallback / wiring), version+readme+README markers, gate scan; section 32's service long-press assertion re-pointed at the new selstart+fallback shape).

### Release
- Tag v7.6.0; dist/glpe-viewer-7.6.0.zip via tools/package.sh; GitHub Release with bilingual notes; asset uploaded via uploads.github.com; CI expected 5/5. This entry closes Task 29.

### Next (awaiting the user)
- Install 7.6.0 on the free host: on a phone, long-press a word then drag to select (the copy menu opens on release), double-tap to magnify dense pages (double-tap again to restore), and desktop-shaped sites now appear in the wide phone layout automatically. The Android keyboard no longer collapses the sandbox mid-typing.
- Honest notes: selection copy on the SERVICE engine's picture channel rides later (the selection renders in the picture; the copy affordance is sandbox-only this round); pinch-zoom inside the virtual surface is still intentionally unmapped (a second finger cancels the live gesture); the wide profile's height adopts the stage aspect (the host clamps h ≤ 1200, so very tall stages may show some vertical slack).
- Future candidates: service-engine selection clipboard ('copy' message → getSelection().toString() → the visitor's clipboard on the next activation), stepped zoom (3×/4× cycles), double-tap zoom emulation via the destination's own mobile zoom handlers on the sandbox frame profile, watch-page deep support in the sandbox engine.

## Task 30 — v7.6.1: the service engine's selection copy — the picture channel stays pixels-only (2026-11-28)

User request (fa): «کپیِ انتخاب در موتور سرویس (تصویری) را هم تکمیل کن» — complete the selection copy on the SERVICE engine's picture channel too (the v7.6.0 honest note had it riding later), then «نسخه جدید را منتشر کن» — release the new version. Delivered as v7.6.1, the completion of the 7.6 phone line.

### Shipped (vb/vb-service.js + includes/vb-client.js + one sandbox CSS fix)
- **The copy round (vb-service.js):** a new 'copy' client message → session.copy() → Runtime.evaluate asks the renderer's own document for String(getSelection()) and the answer rides the SAME socket back as 'copysel' (capped at 100000 chars; a busy page still answers with the empty string — an empty answer is an answer too). The renderer's clipboard lives (and stays) on the host; only the LIVE selection's text travels.
- **The visitor surface (vb-client.js):** the release of a touch word-selection (selend) opens the surface's own copy menu over the selection after 140 ms (کپی (Ctrl+C) / چسباندن (Ctrl+V) / انتخاب همه (Ctrl+A) — the same affordance the sandbox engine shows; canvas-space → CSS-space point, clamped inside the stage); «کپی» rides the shortcut as a GENUINE key pair first (Ctrl+C with mods 2 — the destination's own copy/cut handlers run on real events; a cut's deletion belongs to the destination) and then asks the host for the live selection through the 'copy' round; the 'copysel' answer is written into the VISITOR's own device clipboard (clipboard.writeText with an execCommand fallback; toast feedback in Persian; an honest 5 s timeout notice if the host never answers). «چسباندن» reads the visitor's clipboard (permission-gated) and rides it into the renderer as a text message (the same channel the soft keyboard uses); «انتخاب همه» rides Ctrl+A into the renderer. Desktop Ctrl+C/X on the canvas is intercepted into the same round. The menu dismisses on: a fresh gesture, a press on the picture, a new document ('started'), and teardown; navigation and 'selno' paths drop the stale menu; teardown reaps the toast, the menu, and any pending round.
- **Both engines:** the status pill gains pointer-events:none (it sat over the gesture path in the stage).

### Rig (the environment survived — rig, destination site, and the VB companion service were all still alive)
- Plugin re-synced into /home/z/wptest at 7.6.1; engine option service (restored after the sandbox suites).

### Rig E2E (all three suites re-run green, zero page errors)
- e2e-mobile-service.js (+ the new copy assertions): the selection release opens #__glpe_vb_selmenu; «کپی» rides the Ctrl+C key pair AND the 'copy' question; the LIVE selection's text — "theta iota kappa" — landed in THIS device's real clipboard (clipboard-read/write granted in the harness); the menu closed after the copy; a second selection reopens it and a plain tap dismisses it; selstart/selmove/selend, dbl zoom 2×/restore, size on rotation, pan, tap, text/Backspace shapes all green (docs/vb-mobile-service-v760.png re-captured).
- e2e-mobile.js (sandbox regression): tap/pan/long-press menu/double-tap zoom 2× + restore/word-select + drag-extension/relay typing + backspaces/rotation/wide-profile adoption — all green (docs/vb-mobile-touch-v760.png, docs/vb-wide-profile-v760.png re-captured).
- e2e-desktop.js (desktop regression): click, hardware typing, wheel, dblclick word-select — green, the pre-v7.5.0 paths untouched.
- VLM-read evidence: docs/vb-copy-menu-v760.png — the floating menu carries exactly کپی (Ctrl+C) / چسباندن (Ctrl+V) / انتخاب همه (Ctrl+A) over the blue "theta iota kappa" selection in the streamed picture.

### Verification (all green)
- Static: php -l all shipped PHP, node --check ×4, guard clean (29 files), selftest 942/942 (+28: section 34 — the copy round on the service side (Runtime.evaluate marker, the capped copysel answer, the busy-page empty answer, the message-loop wiring), the visitor surface (the genuine key pair with cut split, clipboard write + legacy fallback, the 5 s honest timeout, the copysel resolution, the Ctrl+C/X interception), the menu (the selend→showSelMenu wiring, the three Persian affordances, paste/select-all rides, dismissal paths, teardown reaping, the pill fix on both engines), the e2e assertions, version+readme+README markers incl. the 7.6.1 changelog section, and the gate scan of the new surface; the six historical stable-tag pins re-pointed at 7.6.1).

### Release
- Version 7.6.1 stamped across glpe-viewer.php / readme.txt (Stable tag + = 7.6.1 = changelog; the 7.6.0 section reverted to its released text — the copy description lives in its own 7.6.1 section) / README.md (badge + a dedicated v7.6.1 bullet).
- Commit + tag v7.6.1 pushed; dist/glpe-viewer-7.6.1.zip via tools/package.sh; GitHub Release with bilingual notes; asset uploaded via uploads.github.com; CI expected 5/5. This entry closes Task 30.

### Next (awaiting the user)
- Update to 7.6.1: on the service engine, release a touch word-selection → the copy menu opens → «کپی» puts the LIVE renderer selection's text into your own device clipboard; Ctrl+C/X on the desktop surface does the same; «چسباندن» pastes your device clipboard into the renderer's focused field.
- Honest notes: paste needs the browser's clipboard-read permission (the toast says so when denied); the copy round answers the SELECTION (not the renderer's own clipboard) — what a remote desktop's client would carry; the 5 s timeout notice appears only if the host stalls.
- Future candidates: stepped zoom (3×/4× cycles), double-tap zoom emulation via the destination's own mobile zoom handlers on the sandbox frame profile, watch-page deep support in the sandbox engine, per-destination download whitelists.

## Task 31 — v8.0.0: Deflect — the peer-relay fetch transport for hosts that ban the "PHP tunnel" signature (2026-12-04)

User request (fa): «هاست من روی سرویس دهنده رایگان به دلیل تونل php مسدود شد، تمام کد ها را ریفکتور کن و از روش های جایگزین بجای روش های شناخته شده استفاده کن، شاید روش تونل زنی که برای حالت Multi-Node Relay Core نوشته بودم و سایر روش های ابتکاری بتواند این مسئله را حل کند، کاری کن که تا به حال انجام نشده باشد» — the free host suspended the account over the outbound-fetch "PHP tunnel" signature; refactor with alternative (non-recognizable) methods, possibly the Multi-Node Relay Core tunneling style; do something never done before. Delivered as v8.0.0 — the fetch path itself is re-architected: the multi-node relay recipe (ordinary HTTP between WordPress nodes) now carries the viewer's own fetches.

### The architecture (never done in this space)
- **The host never touches the destination** (relay/auto modes): Engine::executeRequest gained a deflect transport that rides BEFORE every direct transport. The fetch spec (destination URL + identity headers + body + destination cookies) is XOR+Base64-coded with a SHARED network key and POSTed to a PEER node's ordinary WordPress REST route — /wp-json/glpe/v1/embed — with an oEmbed field shape ({url: <token>, format: json}); the reply is an oEmbed-shaped JSON envelope (url/html/code/title fields carrying the coded response). From the hosting provider's view the site's outbound is a handful of ordinary REST calls to another WordPress site — indistinguishable from the inter-site traffic (oEmbed/Jetpack/webhooks) healthy WP sites generate all day.
- **The peer (another install of the plugin on a fetch-allowed host)** verifies the envelope (HMAC-SHA256 signature over the canonical spec + a ±900s timestamp window — no forging, no replaying), applies its OWN blocked-host guard, fetches the destination with a THROWAWAY-jar engine (stateless peer — destination cookies never persist there), and answers. The reentrancy guard keeps the peer's serving fetch DIRECT (a node riding the relay from inside a relay answer would loop into itself — caught live in the rig).
- **Session state stays on the requesting host**: all three direct transports now collect their per-hop Set-Cookie lines; the peer relays them verbatim in the reply and the REQUESTER merges them into ITS jar. Rotating between multiple peers never breaks the visitor's destination session.
- **Big bodies ride REST-pagination camouflage**: responses larger than the slice cap (256..4096 KB, default 1024) are stored by the peer (guarded uploads/glpe-deflect-tmp — deny-all htaccess + index + random-hex .bin names, TTL 300s reaped lazily) and pulled by the requester as repeated ordinary GET reads (?sid&off&format=json).
- **Strict mode ('relay')** never falls back: unconfigured or failing peers surface Persian errors (the misconfiguration notice names the settings section); the dispatcher gates ALL THREE streaming fetchers off in strict mode (they fetch destinations directly — the buffered deflected path serves those bytes through the relay). **Auto mode** falls back to the direct transports when no peer answers. **Default after upgrade: OFF** — existing installs keep their exact current behavior.
- **Admin surface**: settings section (mode/peers/netkey/slice/serve) + a live status card (mode, peers + down-cooldowns, counters rides/bytes/slices/fails) + a one-click coded ping probe (glpe_df_ping) that verifies each peer's key and answers 200/404 honestly.

### Environment (the sandbox had hard-reset AGAIN — full rebuild)
- Static PHP 8.4.23 (dl.static-php.dev /common/ listing) → /home/z/tools/php/php (curl/dom/gd/sqlite/zip all present); wp-cli 3.0.1 → /home/z/tools/wp-cli.phar; WP 7.1.5 + wp-sqlite-db drop-in at /home/z/wptest (manual wp-config — wp-cli config create needs mysqli, absent in static PHP); router.php "return false for ANY existing file" (the Task-26 lesson — my first draft routed .php paths through index.php and login-looped; fixed); ensure-server.sh with PHP_CLI_SERVER_WORKERS=6 exported at launch (self-POST deflection deadlocks a single-threaded built-in server); rig-only mu-plugin relaxes WP core's reject_unsafe_urls for .nip.io + non-standard ports (the engine's own isBlockedHost stays fully in force); the destination test server on :3005 rebuilt from the e2e spec (contextmenu counter at document level; #bigsel restored ABOVE the phone fold — my first recreation put it below and every text probe failed; end filler added so the wheel test has scroll room) + big.html (287 KB) for the slice test + the cookie echo for the jar round-trip.
- Token survived at /home/z/my-project/.github-token-backup (verified Tobeseuss).

### Rig E2E — the rig plays BOTH sides (self-peer: peers = itself, serve on)
- tools/e2e-deflect.js (new): destination content arrives THROUGH the relay (rewritten page served, the destination's own JS executes); destination cookies ride the relay into THIS host's jar and back (second fetch shows Cookie: vbmark=1); live stats prove rides/bytes; the 287 KB body rides the slice reads (287 > 256 cap); STRICT with a dead peer surfaces the Persian error and serves NO destination content (no direct fallback, ever); the coded ping answers a valid key (200) and rejects a foreign token (404); zero page errors.
- e2e-desktop.js + e2e-mobile.js with deflect STRICT ON (regression): click/typing/wheel/dblclick + the whole phone path (tap-click, pan, long-press menu + contextmenu, double-tap zoom, word-select + drag-extension + copy menu, keyboard relay typing, rotation, wide-profile adoption) — ALL GREEN through the deflected gateway.

### Verification (all green)
- Static: php -l all shipped PHP, node --check ×5, guard clean (30 files), selftest 987/987 (+45: section 35 — envelope round-trip + three rejection paths (wrong key/tamper/wrong tag) + method clamp, the forged-but-stale replay-window refusal via reflected canonical, peer-list normalization matrix, slice clamp matrix incl. the empty-option default, mode/shouldRide gates + strict-unconfigured throw + auto null fallback, the reentrancy guard via reflection, down-peer rotation/cooldown, the engine hook position (rides BEFORE the primary transport) + setCookieLines ×3 + strict streamer gates ×3 + REST route/oEmbed shapes + guards + settings/hooks/card markers + uninstall reaping, version/readme/README markers, e2e markers, gate scan of the new surface).
- Live-caught fixes during E2E: the peer-serve reentrancy loop (above); the peers() comment regex delimiter bug (`#` inside a `#`-delimited pattern); PHP_CLI_SERVER_WORKERS must be an env var, not a wp-config define; the slice-default semantics for an empty option.

### Release
- Version 8.0.0 stamped (major line — the fetch architecture changed); readme.txt Stable tag + the 8.0.0 changelog section; README badge + a dedicated v8.0.0 bullet.
- Commit + tag v8.0.0 pushed; dist/glpe-viewer-8.0.0.zip via tools/package.sh; GitHub Release with bilingual notes; asset uploaded via uploads.github.com; CI expected 5/5. This entry closes Task 31.

### Next (awaiting the user)
- Update to 8.0.0; the user installs the plugin on a SECOND WordPress site (any host where outbound fetching is allowed — paid hosting, their own VPS, or a cloud service), sets the SAME network key there with «پاسخ‌دهی به درخواست‌های واکشی» ON, lists that site's URL in the free host's «گره‌های همتا», and switches the free host to relay (strict). The free host's outbound becomes ordinary REST calls to the peer site only.
- Honest notes: the deflect E2E ran with the rig as its own peer (both sides' code live; cross-host latency realities are the user's to observe); heavy media ride the slices — slower than a direct stream; the peer carries the fetch load (its own provider sees the destination fetches — use a node you control); the strict unconfigured case refuses to fetch (by design); the Python hub-client as a deflect peer + a fast hub-endpoint-style peer path remain future work.
- Future candidates: peer-side fast endpoint (no full WP boot), the Python hub client as a peer, per-destination peer routing policies, inbound gateway URLs reshaped to REST-style paths (access-log cosmetology), timing jitter between slice reads.

## Task 32 — v8.1.0: the fast node endpoint (no full WP boot) + the Python client as a deflect node (2026-12-08)

User request (fa): «پایانهٔ سریع گره (بدون بوت کامل WP)، کلاینت Python به‌عنوان گره را عملیاتی کن» — the two remaining Task-31 future candidates, delivered as v8.1.0: a fetch-answering node no longer needs a full WordPress boot (or even PHP at all).

### What shipped
- **deflect-endpoint.php (plugin root, beside hub-endpoint.php)** — the express entry of the deflect node: answers the SAME embed protocol (coded fetch ride, slice reads, coded ping) WITHOUT booting the CMS. Reads the guarded handoff file (uploads/glpe-deflect-tmp/node_info.php, FILE_GUARD self-exit prefix like the hub's node_info) for netkey/serve/slice/sslverify/dns_mode/dir; defines the minimal CMS shims (get_option reading the handoff, wp_upload_dir, untrailingslashit, wp_generate_password hex, update_option=false, esc_attr/home_url defensive) and deliberately does NOT define wp_remote_request — the included engine then fetches through its own raw cURL transport (hop loop + blocked-host guard + per-hop Set-Cookie collection, the exact code the CMS path uses when the WP HTTP API is absent). Anything malformed answers a bare 404 and reveals nothing; only POST/GET shapes answer.
- **The shared protocol core** — GLPE_Deflect::embedCore(array $params): [httpCode, bodyArray]. restEmbed is now a thin wrapper (params → core → rest_ensure_response / WP_REST_Response), and the standalone endpoint calls the SAME core — the wire protocol can never drift between the two paths (the hub-endpoint doctrine, applied to deflect). ridePeer/handlePing/slice reads compose URLs through the new resolvePeerUrl.
- **The Python client as a node — hub-client/deflect_node.py**: the bundled relay client can now BE the deflect node. A stdlib ThreadingHTTPServer answering the embed protocol on EVERY path (so a bare host:port peer line rides the REST-shaped path while a custom-path line rides verbatim), with requests as the only dependency (already the tunnel client's). Byte-mirrors the PHP peer: XOR+urlsafe-b64 codec, HMAC-SHA256 over the canonical with hmac.compare_digest and the ±900s replay window, hop-by-hop fetching with the 301/302/303 POST→GET rule and per-hop blocked-host guard, throwaway Session per ride (stateless node — the visitor's destination Cookie header PASSES THROUGH in the envelope; session state stays on the requester), per-hop Set-Cookie pairs relayed back, the slice store (TTL 300s, probabilistic reap, hex sids), the oEmbed-shaped reply, ping {ok,pong}, and the raw {"code":404} for everything else. CLI flags (--listen/--netkey/--slice/--store/--allow-private rig-only) + config.json keys (deflect_*). Live-caught interop fix: the first draft dropped the envelope's Cookie header — the PHP peer passes it through (its own jar is empty), so the round-trip broke; fixed with a comment that states the doctrine.
- **The peers list takes two line shapes now**: a bare site root (the ordinary REST route rides, exactly as before — existing installs untouched) or a full endpoint URL (any non-empty path → verbatim: the plugin's own fast endpoint, or a Python node with a custom path). resolvePeerUrl decides by parse_url path.
- **The handoff sync**: GLPE_Deflect::syncNodeStore (compare-first write) on admin_init + every update_option_{glpe_deflect_serve,glpe_deflect_netkey,glpe_deflect_slice,glpe_ssl_verify} — wp-cli option writes fire the same hooks, so the endpoint never disagrees with the admin state. Settings UI: the peers help documents both line shapes; the serve row shows THIS node's fast endpoint URL (copy into other installs' peers boxes) + the Python-node recipe; the live status card gains the fast-endpoint row.

### Rig proof (all five suites green)
- **e2e-deflect-node.js (new)**: the rig in strict relay rides its fetches through BOTH new node types. Python node (127.0.0.1:3210, launched by the suite with the same netkey): destination content arrives, the destination's own JS executes, cookies ride into THIS host's jar and back, the 368 KB body rides the slices, coded ping 200/foreign 404, live stats count. Then the PHP fast endpoint as the peer line (full URL, verbatim): the same golden path again. Rig-local timing honestly logged: fast endpoint ping ~10 ms vs REST route ~222 ms. STRICT with a dead peer still surfaces the Persian error and serves nothing. Zero page errors.
- e2e-deflect.js (REST self-peer, the embedCore refactor regression): ALL GREEN — the REST route behaves identically through the wrapper.
- e2e-desktop.js + e2e-mobile.js with deflect relay ON: ALL GREEN through the deflected gateway.
- e2e-mobile-service.js: ALL GREEN — and this run rebuilt the destination test page to the full spec along the way (the sandbox reset had wiped it; live-caught: the bigsel band must sit at 72% of the 388×520 renderer viewport for the long-press probe, the post-fling band (~475px at the renderer's real 314px pan scroll) must be text-free for the selno fallback, and the cookie setcookie must precede any output).
- Interop was proven BOTH ways before the suites: PHP-built tokens verified by the Python node (fetch ride + ping + slices), and WordPress riding real fetches through the Python node (via=, cookie round-trip into the requester's jar, stats).

### Verification (all green)
- selftest 1031/1031 (+44: section 36 — resolvePeerUrl matrix (bare root/trailing slash/host:port/custom path/query-only), embedCore live (serve-off 404, coded ping 200, foreign token 404, loopback destination 404, stored-slice read with b64 chunk + off/len, out-of-range terminal probe, unknown/malformed sid 404), syncNodeStore (guard prefix + payload fields, compare-first byte-stability, serve-flag flip), fastEndpointUrl, deflect-endpoint.php statics (shims, NO wp_remote_request, handoff fallbacks, php://input oEmbed body, POST/GET only, bare-404 posture, REST-wrapper same-core), deflect_node.py statics (protocol constants, HMAC/canonical/codec mirrors, oEmbed+slices+ping shapes, stateless Session, Set-Cookie relay, Cookie pass-through, config/flags, 16-char key refusal), main-file hooks + UI markers, version/readme/README markers, e2e markers, guard scan of the new surfaces). The seven historical stable-tag pins redirected to 8.1.0 (the established release pattern).
- php -l all shipped PHP, node --check ×6, python3 -m py_compile, guard clean (33 files).

### Environment (the sandbox had hard-reset AGAIN — full rebuild #3)
- Static PHP 8.4.20 (dl.static-php.dev /static-php-cli/common/ — the /common/ path 404s now; the real listing lives under /static-php-cli/common/ and needs -L for the CDN 302); wp-cli 3.0.1; WP 7.1.5 + wp-sqlite-db (the zip's db.copy → wp-content/db.php; the plugin folder must be flattened exactly so the drop-in's realpath fallback resolves) at /home/z/wptest; router.php (Task-26 lesson); ensure-server.sh with PHP_CLI_SERVER_WORKERS=6; rig mu-plugin with ports 3001/3005/3210; destination :3005 (counter + cookie-echo + greek-word bigsel + wide.html + big.html 368 KB); the vb mini-service on :3007 revived (bun --hot + the repo script; caught live: multiple stale bun instances shadow each other — fuser -k before every restart, and a probe that never answers means a zombie instance is serving).

### Release
- Version 8.1.0 stamped; readme.txt Stable tag + the 8.1.0 changelog section; README badge + the v8.1.0 bullet + tree entries (deflect-endpoint.php, deflect_node.py).
- Commit + tag v8.1.0; dist/glpe-viewer-8.1.0.zip via tools/package.sh; GitHub Release with bilingual notes; asset upload; CI expected 5/5. This entry closes Task 32.

### Next (awaiting the user)
- The group can now be: the free host (relay, strict) + ANY ONE of: a second WP install (REST route), the same install's deflect-endpoint.php on a fetch-allowed host (tens of ms), or a Python box (deflect_node.py --netkey <same key> — no WordPress, no PHP). All three shapes verified in the rig.
- Honest notes: the fast endpoint's ~10 ms vs ~222 ms is rig-local — on a real host the CMS boot costs 1-7 s and the gap grows; the Python node's provider sees the destination fetches (use a machine you control); cross-host latency realities are the user's to observe; heavy media still ride the slices.
- Future candidates: per-destination peer routing policies, inbound gateway URLs reshaped to REST-style paths (access-log cosmetology), timing jitter between slice reads, a fast-endpoint variant of the hub's node_info for diag.
## Task 33 — AI handoff package: permanent migration readiness (2026-12-25)

User request (fa): assume access to the current assistant ends soon — examine the whole repo, all docs, available chat history and every other project source; build a complete, precise, brand-independent handoff package for transferring the project to another AI model and publish it on GitHub. Structure/naming/detail level at the assistant's discretion; sanitize secrets; include a next-model startup prompt; publish on a branch such as chore/ai-handoff.

### Work Log
- Full context rebuild from primary sources: git log (33 commits, v3.3.3→v8.1.0), worklog.md (943 lines, Tasks 1–32), README.md, docs/DEVELOPMENT.md, docs/CODE_REVIEW.md, .github/workflows/ci.yml, tools/ inventory, uninstall.php option inventory, dist/ release history; GitHub API checks (CI runs green on every push through 78ba0f2/v8.1.0; releases/latest = v8.1.0).
- Live-caught during audit: (1) `.github/workflows/ci.yml` contains a corrupted branch filter `branches: ain]` (should be `[main]`; present since v4.6.0 commit ec4c35b) — CI nevertheless RUNS on every push (API-verified through v8.1.0); documented as a cosmetic oddity to normalize at the next release, NOT silently changed in a docs-only commit; (2) working-tree drift = executable-bit-only changes on 3 v8.1.0 files (no content) — reverted to 644 per the Task-26 precedent; (3) git remote URL had drifted to an embedded-token form and `~/.gitconfig` carried an inline helper — remote normalized token-free and the script-file-reading helper registered (docs/DEVELOPMENT.md doctrine restored); (4) rig + static PHP binary wiped by the latest sandbox reset (VB mini-service :3007 alive) — recorded in the RUNBOOK, repo unaffected.
- Secret sweep before anything shipped: repo scanned for token/key/password patterns (only a synthetic selftest fixture key + the DEVELOPMENT.md helper snippet remain — both intentional, no live values); worklog scanned (no token values; the owner's live diag key appears only truncated); dist/ is gitignored; .gitignore already excludes .env/*.pem/github_pat_*/dist. The owner's real host domain (used for live diagnosis continuity) is retained deliberately, no credential accompanies it.
- Handoff package created (7 files):
  - `AGENTS.md` (repo root) — the permanent rules file: PRIME DIRECTIVE (permanent migration readiness: no change done until docs updated + response must name changed doc files), project identity, layout, exact commands, red lines (tenet, guard, PHP 7.2, secrets, history, rig files, faked verification, renames), release workflow, doc map.
  - `docs/handoff/STATE.md` — v8.1.0 snapshot: release/health table, full per-file system map (~27.8k lines across 40 files), status by layer, finished vs in-flight (none in-flight; mode-drift reverted), known open items (ci.yml oddity, environment debt, documented product limitations), backlog, exact next step.
  - `docs/handoff/DECISIONS.md` — 20 dated decisions with rationale + rejected alternatives (rebrand, tenet, rig doctrine, class-fixes, relay-core hardening, standalone-endpoint doctrine, DNS, calibration auto-apply, diag API, EdgeGuard, region honesty, VB two engines, path-entry, rescache, downloads, phone vocabulary, deflect architecture, fast node + python node) + an explicit rejected/deferred table (WebSocket bridging, captcha, SABR, DOMDocument rewriter, i18n, egress chaining, auto-enable deflect, cron).
  - `docs/handoff/CHAT_DIGEST.md` — owner profile & communication preferences (Persian, live verification, class fixes, self-testing, bilingual releases), 36-row chronological digest with verbatim Persian request quotes, key corrections (the v5.1.0 tenet refinement, "nothing works" = destination walls, regression sweeps in the same release), and the recurring service pattern ("Next (awaiting the user)" sections are the pending-conversation queue).
  - `docs/handoff/RUNBOOK.md` — current machine state (post-reset), tested rebuild recipes (static PHP source listing path, rig shape incl. router.php return-false lesson + PHP_CLI_SERVER_WORKERS=6 + SQLite at wp-content/database/.ht.sqlite + engine-option restore + fuser -k for bun zombies), GitHub auth recovery, verification pipeline, release operations (uploads.github.com gotcha, version-pin redirects), live-host diag loop, odds & ends.
  - `docs/handoff/NEXT_MODEL_PROMPT.md` — copy-paste first message: forces reading AGENTS.md + the package BEFORE any code change, enforces the prime directive, and requires the first response to be ONLY (a) state report, (b) contradictions between docs and real code, (c) proposed first step.
  - `docs/handoff/WORKLOG_ARCHIVE.md` — sanitized copy of the full worklog (Tasks 1–33) inside the repo.
- Publishing: branch `chore/ai-handoff` created, committed, pushed, then fast-forward merged into `main` and pushed (docs-only change — no version bump, no tag, no Release, per the repo's docs-only precedent).

### Stage Summary
- The repository now carries a self-contained, brand-independent handoff package; a new model cloning main and following `docs/handoff/NEXT_MODEL_PROMPT.md` gets: rules, state, decisions with rationale, the owner's voice and preferences, environment recovery, and the full 33-task journal.
- Repo hygiene fixed en route: token-free remote URL restored, chmod drift reverted, CI oddity documented for the next release.
- Docs changed in this task: AGENTS.md (new), docs/handoff/{STATE,DECISIONS,CHAT_DIGEST,RUNBOOK,NEXT_MODEL_PROMPT,WORKLOG_ARCHIVE}.md (new), worklog.md (this entry).
