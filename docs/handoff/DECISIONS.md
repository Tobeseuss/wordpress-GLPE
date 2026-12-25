# DECISIONS.md — Technical & Architectural Decision Log

> Rationale for every significant choice, plus the options that were tried or rejected —
> so the next model does not re-propose them. Ordered chronologically (v3.3.3 → v8.1.0).
> "Rejected/deferred" items at the bottom are explicit no-go zones unless the owner reopens them.

## D1. Rebrand + transport indistinguishability (v4.0.0)
**Decision:** full rebrand to GLPE (`cloud-portal` → `glpe-viewer`, classes `GLPE_*`, options `glpe_*`, params `?_glpe=1&l=…`) and moved ALL outbound fetching to `wp_remote_request()` (WordPress HTTP API), cURL/streams as fallbacks only.
**Why:** free hosts suspend accounts over proxy-signature scanners; WP-core-identical traffic is indistinguishable from theme/plugin update traffic.
**Enforcement:** `tools/guard.sh` scans the whole plugin folder for banned words in CI; violations block release. A file-renaming ("jar snapshot helpers") was once needed because a hosting-scanner keyword matched a helper name.
**Rejected:** keeping any of the original naming/param surface (kills installs); raw cURL as primary (too recognizable).

## D2. Per-install codec key (v4.0.0)
**Decision:** `glpe_secret` = random 32-alnum per install, generated at activation; JS/PHP byte-safe parity (UTF-8 URL parity verified both directions).
**Rejected:** the original hardcoded XOR key (one leak breaks all installs — old finding B4).

## D3. Zero-plaintext exchange tenet (v5.0.0) — THE CORE TENET
**Decision (owner decree, refined in v5.1.0):** no destination address or payload ever travels browser↔server readable. Implementation: unconditional token wrapping (option removed from UI), GET forms merge destination+fields into ONE token, POST urlencoded bodies ride the `d=` envelope, direct-load hardening (base/ping/integrity stripped, srcdoc depth-guarded, WebSocket external-origin rejected), readable current-address shown ONLY as a client-side reconstruction from the existing token (never transmitted).
**Rejected:** optional "Short Links" plaintext mode (removed entirely — nothing is "optional" about a tenet); server-rendered address display (v5.0.0 removed it; v5.1.0 restored it client-side after the owner's clarification).
**Do not** re-introduce any readable-destination wire exchange, including "just for the toolbar" or "just for debugging".

## D4. Live-diagnosis rig doctrine (since v4.3.1)
**Decision:** every user-reported bug is reproduced in a REAL WordPress + real browser rig before fixing; fixes are verified live; "verified" claims always name the mechanism (rig/curl/browser/VLM screenshot).
**Why:** repeatedly caught latent real bugs the static suite missed (form.action named-control shadowing, GET-form tag gluing, preg $N mangling, lowercase-only key regex that passed 425 local tests while dead on real hosts, fast-endpoint cap shim defaulting the wrong cap...).
**Ops:** sandbox resets recur; the rig rebuild recipe + survival list live in RUNBOOK.md.

## D5. Fix the CLASS, not the site (since v4.5/v5.2)
**Decision:** root-cause fixes for classes of sites (SPA navigation APIs, unquoted attributes, ES-module graphs, srcset grammar, comma-URLs), then per-site recipes only through the generic Site Packs mechanism (v6.5.0) — `site-packs/*.php` with `match/req_headers/pack_js/doc_filter`, first-match wins.
**Rejected:** hardcoded site-specific code inside the engine (the original YouTube hardcode in `rewriteHtml` was extracted into `site-packs/youtube.php`).

## D6. Multi-Node Relay Core integration (v6.0.0)
**Decision:** integrate the owner's standalone anti-censorship tunnel into the plugin: every WP install running the plugin is a node; wire protocol `_v` = reverse(base64(JSON envelope)); actions c/w/t; bundled Python client with SOCKS5/HTTP :41927.
**Improvements shipped over the original design:** plus-sign corruption fix (" "↔"+" lossless restore + full URL-quoting), initial-data race fix (never truncate the buf at stream start — TLS ClientHello bytes were being destroyed), silent-tunnel keepalive (2s empty SSE lines free zombie workers), data dir hardened with deny-all .htaccess + guard prefixes.
**Rejected:** byte-identical port of the original (its documented Lesson-4 deadlock would DoS 1–2-worker free hosts).

## D7. Standalone express endpoints doctrine (hub v6.1.0 → diag v6.3.0 → deflect v8.1.0)
**Decision:** performance-critical answering paths live in standalone PHP files (plugin root, NOT routed through WP): `hub-endpoint.php`, `diag-endpoint.php`, `deflect-endpoint.php`. All read a guarded handoff file (`uploads/.../node_info.php` = `<?php exit; ?>` + JSON) synced from options on admin hits + relevant `update_option_*` hooks; all fail closed (bare 404, reveal nothing) when anything is missing/wrong.
**Why:** WP boot costs 1–7s on shared hosting; the standalone path answers in tens of ms. The wire protocol is shared code (`GLPE_Deflect::embedCore`) so REST route and standalone endpoint can NEVER drift — this is a hard rule for any future endpoint.
**Rejected:** duplicating protocol logic in the endpoint (drift risk); defining `wp_remote_request` in the endpoint's shims (it must fetch via its own raw-cURL so the fast path is honest).

## D8. DNS hardening (v6.1.0)
**Decision:** persistent host→IP cache + DoH fallback (Cloudflare/Google endpoints PINNED BY IP so a dead system resolver cannot break DoH itself), resolve-error classifier, one transparent fresh-DoH-pinned retry on resolve-type failures.
**Why:** free-host resolvers stall ("cURL error 28: Resolving timed out").

## D9. Adaptive concurrency calibration + auto-apply (v6.2.0)
**Decision:** wire action `z` (calibration hold) + ladder driver (smoke batch 2, batches 10→2 descending on 503, one refinement wave) → `autoApply` writes viewer fetch/DNS options + channel cap + client config WITHOUT any save button; session lock released before calibration.
**Rejected:** asking the admin to click save (owner explicitly wanted fully automatic persistence); trusting the standalone endpoint's `get_option` shim for the cap (live-caught: the shim returned the default and over-admitted channels — the cap now travels in the handoff file).

## D10. Remote diagnostics API (v6.3.0)
**Decision:** off-by-default card generating a connection key (`home_url # glpe_<48>`); closed whitelist of what remote `set` may write (viewer flags, DNS/fetch options, cap, hub_cfg sub-keys — secrets and CMS options are NOT writable); audit journal; standalone endpoint with failure lockout (10 fails/10min → 30-min lock).
**Proven:** live diagnosis of the owner's real InfinityFree host (openresty UA block + JS AES challenge + http:// scheme + stray 36000s timeout) led to v6.4.0 fixes — the whole loop ran through the diag API from the assistant side.

## D11. Edge challenge solver in the Python client (v6.4.0)
**Decision:** pure-Python AES-128-CBC (tables generated at import, verified against FIPS-197 + 200 random pycryptodome vectors + the live challenge) baked into `client.py` (EdgeGuard); sessions prime via one cheap GET; hourly refresh; POST replay once on challenge.
**Why:** the free host's edge gates every external address with a JS challenge the Python client cannot execute.
**Rejected:** running a JS engine in the client; asking the user to solve challenges.

## D12. Region-restriction honesty (v6.6.0)
**Decision:** detection + bilingual explanation (relay-exit semantics: the visitor's location never travels; the EXIT host's region is judged) + real remedies; ONE notice per page; paraphrase rule (cards never quote trigger phrases so detectors cannot stack).
**Rejected:** egress-chaining through a second install in a supported region (deferred — needs per-site WP2-secret re-linking design; a deliberate scope decision by the owner).

## D13. Virtual Browser — two engines (v7.0.0 + v7.1.0)
**Decision:** `service` engine (Bun + throwaway Chromium on the host; visitor gets JPEG frames + input channel; 100% server-side paint — the honest ideal) AND `sandbox` engine (pure PHP + client JS for free hosts with NO server access: 100% of network I/O and every input gesture still ride the host; page renders in a locked frame with host-consistent identity; pixel mode available). Engine selector: auto|service|sandbox.
**Honesty rule (do not quietly break):** the sandbox engine's launcher/footer/release notes disclose that painting happens in the visitor's locked frame — the 100% server-side path is the service engine, one setting away.
**Live-caught gotchas worth knowing:** CDP screencast must be restarted with retry; chrome-headless-shell preferred over full Chromium (capture-surface parity); first frame needs a re-arm; focus must be reclaimed after echo batches (else keystrokes bypass the host round-trip).

## D14. Path-preserving subresource entry `/_glpe/…` (v7.2.0)
**Decision:** subresource URLs carry the destination's own PATH under the reserved `/_glpe/` namespace (host+query stay tokenized); document-level links keep the opaque root entry; passive learning + admin self-test decide availability.
**Why:** sites like YouTube validate script URL path shapes (`/_/js/` + `/k=`); opaque root entries failed the check and the app never booted.
**Rejected:** exposing destination paths in navigation URLs (address-bar privacy rule).

## D15. Subresource artifact cache (v7.3.0)
**Decision:** cache ONLY the safe class (GET + 200 + no Set-Cookie + static content-type + origin not no-store/private), TTL clamped from origin's max-age, per-entry cap 3 MiB, quota 64 MiB LRU; entries are guarded files with NO destination URL inside; key = SHA-256 over exact fetch+rewrite inputs (identity profile included so sandbox visitors share entries).
**Rejected:** caching HTML/API/cookie-bearing responses (personalization risk).

## D16. Two-path downloads (v7.4.0)
**Decision:** small files stream (chunked, nothing buffered in PHP); big files fetch ranged chunks into a guarded host store and serve via short-lived opaque tokens carrying the original filename; retention/quota reaped lazily + probabilistically (no cron — free hosts have none).
**Rejected:** background jobs/cron of any kind (free-host constraint applies everywhere).

## D17. Phone optimization = host-first vocabulary (v7.5.0/v7.6.0/v7.6.1)
**Decision:** gestures are classified client-side but ALWAYS ride the encrypted host round-trip and only the host's echo applies them (tap/long-press/drag-select/dbl-zoom/rotation/wide-profile); the service engine mirrors the same vocabulary via CDP (held clickCount-2 press for word-select etc.); selection copy on the picture channel rides the `copy/copysel` socket round (pixels stay pixels; text must come back through the socket).
**Rejected:** any client-side shortcut that skips the host round-trip (architecture invariant of the virtual browser).

## D18. Deflect — peer-relay fetch transport (v8.0.0) — response to the account suspension
**Decision (owner's framing: "do something never done before"):** in relay mode the host NEVER touches the destination directly; the coded fetch spec rides an ordinary WordPress REST route (`/wp-json/glpe/v1/embed`) with an oEmbed field shape to a PEER node; HMAC-SHA256 over canonical spec + ±900s replay window; peer fetches with a THROWAWAY jar (stateless peer — destination cookies merge back into the REQUESTER's jar per hop); bodies > slice cap stored by the peer and pulled via repeated ordinary GET reads; strict mode never falls back; auto mode falls back to direct; **default after upgrade: OFF** (existing installs keep their exact behavior).
**Why:** the provider's abuse signature is "PHP tunnel" = continuous outbound fetches to arbitrary destinations; ordinary REST calls between two WordPress sites look like normal inter-site traffic (oEmbed/Jetpack/webhook-shaped).
**Rejected:** re-using the v6 tunnel wire for viewer fetches (different threat model); making strict the default (silent behavior change for existing installs); big single-POST bodies (slice reads look like ordinary paginated reads).

## D19. Fast node endpoint + Python node (v8.1.0)
**Decision:** the answering side needs neither WP boot nor PHP: `deflect-endpoint.php` answers the SAME embed protocol via the shared `embedCore` (shims + raw-cURL transport; handoff file carries netkey/serve/slice/TLS posture; `wp_remote_request` deliberately undefined); `hub-client/deflect_node.py` is a stdlib HTTP server implementing the protocol byte-mirrored (codec, HMAC + compare_digest, replay window, hop guards, stateless Session with the visitor's Cookie passing through, Set-Cookie pairs relayed, slices TTL-reaped, oEmbed replies, bare 404s). Peers list accepts BOTH line shapes: bare site root (REST route, unchanged) or a full endpoint URL (verbatim — the fast endpoint or a Python node).
**Interop rule:** the visitor's destination Cookie passes THROUGH the envelope (stateless node) — session state stays on the requester. Do not "fix" this by persisting cookies on the node; it was a live-caught interop bug in the first draft and the doctrine is deliberate.

## D20. Release & documentation discipline (always)
- Version trio moves together (main file header + `GLPE_VERSION`, readme.txt Stable tag + changelog, README.md badge/bullet); selftest pins historical stable-tag references to the current version to catch forgotten bumps; readme changelog sections keep the RELEASED text of past versions verbatim (v7.6.0/7.6.1 incident taught this).
- Every release: full static suite + relevant e2e suites + tag + GitHub Release (bilingual notes) + ZIP asset via `uploads.github.com` (NOT api.github.com — it 404s).
- Every task: worklog entry + handoff docs updated (AGENTS.md §0).

## Explicitly rejected / deferred (do not re-propose without owner sign-off)
| Item | Status | Reason |
|---|---|---|
| WebSocket bridging through the PHP gateway | Rejected (structural) | PHP cannot hold upstream sockets across requests; apps with WS fallbacks degrade gracefully |
| Making captchas work through a proxy | Rejected (structural) | challenges verify the real client by design |
| YouTube SABR/PoToken stream unlocking | Rejected (structural) | YouTube's anti-proxy stack; official embed player is the shipped answer |
| DOMDocument-based HTML rewriter | Deferred (P2) | regex pipeline is battle-tested live; a rewrite risks regressions across all fixed site classes |
| i18n translation of the plugin | Deferred (P3) | owner's audience is Persian; bilingual release notes suffice |
| HMAC signing of the l= token itself | Deferred (P2, CODE_REVIEW B6) | per-install random key + strict decode already shipped; revisit only if a threat model demands it |
| Egress chaining for region-restricted sites | Deferred | needs WP2-secret re-linking design (D12) |
| `session_write_close` for asset requests | Partially done (tuner path); rest deferred | low observable impact on the rig |
| Auto-enabling deflect on upgrade | Rejected | strict mode refuses to fetch when unconfigured; silent behavior change forbidden |
| Cron/background jobs for cache/download reaping | Rejected | free hosts have neither; lazy + probabilistic reaping is the pattern |
