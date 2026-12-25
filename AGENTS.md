# AGENTS.md — Permanent Rules for Any AI (or Human) Working on This Repository

> This file is the constitution of the project. Read it BEFORE touching any code.
> Project: **WordPress-GLPE / GLPE Viewer** — `github.com/Tobeseuss/wordpress-GLPE`, branch `main`.
> The full handoff package for model migration lives in [`docs/handoff/`](docs/handoff/) (see `docs/handoff/NEXT_MODEL_PROMPT.md` first).

---

## 0. PRIME DIRECTIVE — HIGHEST PRIORITY, OVERRIDES EVERYTHING ELSE

**This project must remain permanently ready to be migrated to another AI model at any moment.**

Consequences, non-negotiable:

1. **No change is "done" until the documentation is updated in the same task.** Code, architecture, settings, tests — nothing is complete unless the state, the decisions, and the relevant history have been written down at the same time.
2. **After every task, the response to the user must end by naming exactly which documentation files were changed** (worklog entry, STATE.md, DECISIONS.md, CHAT_DIGEST.md, README/readme.txt, …).
3. The handoff package (`AGENTS.md`, `docs/handoff/*`) must reflect the *current* reality of the code, not the reality of some past release. If they disagree, fixing the disagreement is part of the task.
4. The project worklog (`/home/z/my-project/worklog.md` on the dev machine, archived as `docs/handoff/WORKLOG_ARCHIVE.md` in the repo) is the single continuous engineering journal. Every task gets a numbered entry (Task N: user request → work done → verification → release → next steps).

---

## 1. Project Identity

- **What it is:** a WordPress plugin (`glpe-viewer/`) that displays arbitrary web pages inside a WordPress site, hardened for **free/shared PHP hosting** (no shell, no cron, no background daemons required). It has grown into a small platform:
  - an encrypted fetch/rewrite **gateway** (zero-plaintext exchange),
  - a **Multi-Node Relay Core** (anti-censorship HTTP tunnel between WordPress installs + a bundled Python SOCKS client),
  - a **Virtual Browser** (remote-desktop-style browsing; two engines: host-side renderer "service" + pure-PHP "sandbox"),
  - **Deflect** — a peer-relay fetch transport for hosts whose provider bans the "PHP tunnel" outbound signature (v8.0.0/v8.1.0, including a no-WP-boot fast endpoint and a pure-Python node).
- **Language of the owner:** Persian (Farsi). User-facing UI strings and release notes are bilingual (fa/en). See `docs/handoff/CHAT_DIGEST.md` for the owner's preferences.
- **License:** MIT. **WordPress ≥ 5.3, PHP 7.2–8.3** (7.2 compatibility is a hard constraint).
- **Zero external dependencies** in the shipped plugin: no Composer, no npm, no CDN assets. Node (Bun) and Python are *optional runtime companions*, not build requirements.

## 2. Repository Layout

```
wordpress-GLPE/
├── AGENTS.md                  ← this file (permanent rules)
├── glpe-viewer/               ← THE PLUGIN (this folder is what gets zipped and installed)
│   ├── glpe-viewer.php        ← main plugin: bootstrap, options, dispatcher, admin UIs
│   ├── includes/              ← Engine, Codec, Cookies, Access, Dns, Hub, HubTune,
│   │                             Diag, DiagApi, Deflect, VirtualBrowser, VbSandbox,
│   │                             VbDl, ResCache, SitePacks + the three client JS surfaces
│   ├── vb/vb-service.js       ← Bun renderer service (service engine, host side)
│   ├── hub-client/            ← Python: tunnel client (client.py) + deflect node (deflect_node.py) + geo lists
│   ├── site-packs/            ← per-site recipes (duck-ai.php, youtube.php)
│   ├── hub-endpoint.php       ← standalone fast endpoint of the relay core (no WP boot)
│   ├── diag-endpoint.php      ← standalone remote-diagnostics endpoint (no WP boot)
│   ├── deflect-endpoint.php   ← standalone fast deflect node endpoint (no WP boot)
│   ├── uninstall.php, readme.txt
├── tools/                     ← selftest.php (1031 assertions/36 sections), guard.sh,
│   │                             package.sh, 5 Playwright e2e suites
├── docs/                      ← DEVELOPMENT.md (fa: setup+release), CODE_REVIEW.md, screenshots,
│   └── handoff/               ← STATE / DECISIONS / CHAT_DIGEST / RUNBOOK /
│                                NEXT_MODEL_PROMPT / WORKLOG_ARCHIVE (this package)
├── dist/                      ← local release zips (gitignored, never commit)
└── .github/workflows/ci.yml   ← CI: PHP 7.4/8.0/8.2/8.3 lint + guard + selftest + JS check
```

## 3. Commands (exact)

```bash
# --- static verification (run ALL of these before any commit) ---
bash tools/guard.sh                                   # banned-keyword guard (must print "clean")
/home/z/tools/php/php -l glpe-viewer/glpe-viewer.php  # (or any php ≥7.2) syntax, every shipped .php
node --check glpe-viewer/includes/client.js           # and vb-sandbox.js, vb-client.js, vb/vb-service.js
python3 -m py_compile glpe-viewer/hub-client/*.py     # python syntax
php tools/selftest.php                                # 1031 assertions — must be 1031/1031

# --- packaging a release ---
bash tools/package.sh 8.2.0                           # → dist/glpe-viewer-8.2.0.zip

# --- e2e (needs the rig; see docs/handoff/RUNBOOK.md) ---
node tools/e2e-deflect.js && node tools/e2e-deflect-node.js
node tools/e2e-desktop.js && node tools/e2e-mobile.js && node tools/e2e-mobile-service.js
```

There is no build step: the plugin ships as source. "Install" = copy `glpe-viewer/` into `wp-content/plugins/` or upload the zip.

## 4. Red Lines — Do NOT Do These Without Explicit Owner Permission

1. **Never weaken the Core Tenet (v5.0.0):** no website address or payload may ever travel browser↔server in readable form. Everything rides the opaque per-install token. The only documented exception: the official YouTube embed player, plus GET-form field *values* when client JS is disabled.
2. **Never let `tools/guard.sh` go red.** The words `proxy, glype, phproxy, unblock, stealth, bypass, anonym, curl_multi, browse.php, portal` (case-insensitive) must not appear anywhere under `glpe-viewer/` — in code, comments, filenames, option names, or UI strings. If a host flags a new word, add it to `PATTERN` and reword. This is what keeps the plugin alive on free hosts.
3. **Never break PHP 7.2 compatibility:** no named arguments, arrow functions, enums, `str_contains()`, `match`, constructor promotion, etc. (CI lints 7.4+ only, so 7.2 breaks are silent — check manually.)
4. **Never commit secrets.** No tokens, keys, `.env`, `*.pem`, or password files. The GitHub token lives OUTSIDE the repo (`/home/z/my-project/.github-token-backup` on the dev machine; credential helper in `~/.gitconfig`). See RUNBOOK.md.
5. **Never force-push, rewrite history, or push to `main` without full verification** (§3) and, for anything user-visible, the full release ritual (§5).
6. **Never rename shipped files/folders/classes** (rebrand surface) without asking — renames are a free-host detection issue and a compatibility issue.
7. **Never ship the rig-only mu-plugin** (`rig-test-allow.php`, which relaxes WP's SSRF checks for `*.nip.io` and non-standard ports on the LOCAL test rig only) or any rig-specific file into `glpe-viewer/`.
8. **Never fake verification.** This project's culture is live-caught truth: claims of "verified" must come from actually running things (rig, curl, browser, VLM screenshot reads). Honest limitation notes in changelogs are the norm — do not oversell.
9. **Ask before:** adding any third-party dependency, changing a wire protocol in a non-backward-compatible way, touching `git history`, or making architectural U-turns.
10. **Persian UI strings stay Persian;** release notes stay bilingual (fa/en). Do not translate user-facing text away from Persian.

## 5. Workflow — Change → Verify → Release

1. Every change is committed and pushed (`main`). Nothing stays local-only.
2. Version numbering lives in exactly three places and must move together: `glpe-viewer/glpe-viewer.php` (header `Version:` + `GLPE_VERSION`), `glpe-viewer/readme.txt` (Stable tag + changelog section), `README.md` (badge + feature bullet). Tools/selftest pins historical Stable-tag references to the *current* version — update those pins on every bump (they exist to catch forgotten bumps).
3. Every version = git tag `vX.Y.Z` + GitHub Release with the ZIP asset (API recipe in `docs/DEVELOPMENT.md`; upload endpoint is `uploads.github.com`, NOT `api.github.com`).
4. Docs-only commits do not need a version bump or release.
5. Full release checklist (verbatim, canonical): `docs/DEVELOPMENT.md` → «چک‌لیست انتشار نسخه».
6. After every task: append the worklog entry + update `docs/handoff/STATE.md` + record new user feedback in `docs/handoff/CHAT_DIGEST.md` (Prime Directive §0).

## 6. How This Repo Talks to Its Documents

| Question | Where |
|---|---|
| What is the current state, what's next? | `docs/handoff/STATE.md` |
| Why was X designed this way / what was rejected? | `docs/handoff/DECISIONS.md` |
| What did the owner ask for, in their words, over time? | `docs/handoff/CHAT_DIGEST.md` (+ Persian quotes) |
| How do I rebuild the dev rig / survive a sandbox reset / release? | `docs/handoff/RUNBOOK.md` + `docs/DEVELOPMENT.md` |
| The complete engineering journal (Tasks 1–32, v3.3.3→v8.1.0)? | `docs/handoff/WORKLOG_ARCHIVE.md` |
| What do I say as the first message of the next session? | `docs/handoff/NEXT_MODEL_PROMPT.md` |
| Old open code-review findings (P1+ roadmap)? | `docs/CODE_REVIEW.md` |

**If you are a new model taking over:** read `docs/handoff/NEXT_MODEL_PROMPT.md` and follow it exactly — including its rule that your *first* response reports state, contradictions, and a proposed first step, with zero code changes.
