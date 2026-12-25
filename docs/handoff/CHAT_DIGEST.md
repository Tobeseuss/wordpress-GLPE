# CHAT_DIGEST.md — Conversation Digest & Owner Profile

> A condensed, structured digest of the project's chat history (Tasks 1–33).
> The owner's requests are preserved verbatim in Persian where the original words matter;
> sensitive values (tokens, keys, the connection key) are omitted even where a session saw them.
> The complete engineering journal with full detail per task is `WORKLOG_ARCHIVE.md`.

## 0. Owner profile & communication preferences

- **Language:** Persian. Requests arrive in Persian; the assistant replies in Persian; code comments/release notes/changelogs are bilingual (fa/en) — the shipped plugin's UI strings are Persian.
- **Working style:** reports symptoms from THEIR real free host (InfinityFree; openresty edge; e.g. `aakavortex.freedev.app`) and expects root-cause engineering, live verification, and honest limitation notes. Explicitly said once: «بگذار خودم تست بگیرم» — "let me test it myself" (self-testing on their host is part of the loop).
- **Values:** novel, never-done-before solutions when standard ones fail (v8.0.0 framing); fixing the whole CLASS of sites, not one site; no overselling — limitations get documented, not hidden.
- **Decision pattern:** gives a direction, sometimes mid-course corrections (e.g. the tenet's display refinement), then asks for a release («نسخه جدید را منتشر کن»). Releases are expected as GitHub Releases with ZIP assets.
- **Access reality:** the dev sandbox hard-resets periodically (wipes the test rig, PHP binary, credential files; the repo, worklog and token backup under `/home/z/my-project/` survive — RUNBOOK.md §1). The owner has re-provided the GitHub PAT after full wipes; the current recovery chain is the backup file + credential helper.

## 1. Chronological digest (user request → outcome → version)

| # | Owner's request (condensed; Persian where canonical) | Outcome / version |
|---|---|---|
| 1 | Import the original plugin (cloud-portal v3.3.3 zip) into a new public GitHub repo; review the code; set up a dev environment. | Repo created; 13 review findings (B1–B13); CookieJar B12/B13 fixed; selftest 47; CI live. |
| 2 | Persist the GitHub token across env resets; remove ALL detection surface that gets free hosts to flag/suspend; publish ZIP releases. | **v4.0.0** — full rebrand to GLPE, WP HTTP API transport, guard.sh in CI, token outside repo. |
| 3 | Define a «مرورگر GLPE» access level — only permitted users or admins may use the viewer. | **v4.1.0** — `glpe_browser` capability + management UI. |
| 4 | Three bugs: settings not applied; toolbar home link proxied; no per-user cookie management. | **v4.2.0** — checkbox persistence + own-host guard + sessions page. |
| 5 | gmail.com sign-in form broken (Next acts as if the form were empty). | **v4.3.0** — five root causes in the fetch/rewrite pipeline fixed (redirect hops, identity headers, GET-form reconstruction). |
| 6 | «هنوز خراب است» — still broken; actually RUN it end-to-end in a real WP install. | **v4.3.1** — real rig built; form.action named-control shadowing + entity/dot-segment URL corruption fixed live. |
| 7 | Four reports: defaults "ignored", toolbar toggles dead, youtube empty, xhamster thumbnails broken. | **v4.4.0** — inline-scope `URL` shadowing, preg `$N` mangling, srcset comma grammar; escapes & YouTube SPA limits documented. |
| 8 | «یوتیوب را درست کن» — fix YouTube. | **v4.5.0** — SPA compatibility layer (Navigation API, prototype history, same-origin re-anchoring). |
| 9 | «هیچ دکمه‌ای کار نمی‌کند» — no buttons work on google.com. | **v4.6.0** — GET-form tag reconstruction (`trim()` had glued `<form` to attributes). |
| 10 | Auto button: save MY browser sessions/cookies into MY account (strict per-user isolation). | **v4.7.0** — per-account jar snapshots + auto-restore + login/logout isolation. |
| 11 | Fix YouTube video + ads playback; test only YouTube-class sites. | **v4.8.0** — `\uXXXX` stream decode, chunked media streaming, official embed player swap (SABR/PoToken documented). |
| 12 | Telegram/captcha/players don't work — diagnose and document. | **v4.9.0** — verified compatibility table (structural limits honestly mapped). |
| 13 | Buttons STILL dead (again google.com). | **v4.9.1** — live proof buttons work (6/6 searches); intermittent Google captcha wall now labeled as destination-side. |
| 14 | Mobile-view toggle on both forms. | **v4.10.0** — `mb` flag with consistent mobile identity. |
| 15 | «اصل تغییرناپذیر» — CORE TENET: no address/content may ever travel browser↔server readable; disable short links; encode everything. | **v5.0.0** — zero-plaintext everywhere (envelope, hardening, tests). |
| 16 | (feedback) The toolbar no longer shows the browsed address. | Confirmed intended; swept all display surfaces. |
| 17 | (refinement) Showing the address in the user's OWN browser is fine — never readable on the WIRE. Restore it client-side. | **v5.1.0** — client-side reconstruction from the token; never transmitted. |
| 18 | coder.qwen.ai does not load — fix the CLASS. | **v5.2.0** — unquoted attributes, ES-module graphs, SPA router support. |
| 19 | «یک بخش دیگر ایجاد کن» — integrate the Multi-Node HTTP Tunnel (owner's own project, zip + 6 engineering lessons provided) as a major version. | **v6.0.0** — Relay Core integrated + hardened (plus-corruption, init race, zombie keepalive). |
| 20 | «Resolving timed out» stalls; apply host-tuning to the browser fetch; dedicated relay page; editable config. | **v6.1.0** — DNS cache + DoH; host evaluation; fast `hub-endpoint.php`. |
| 21 | Adaptive batch calibration for 503s; findings auto-saved EVERYWHERE without a save button (after 3 regression reports incl. client overload + BBC/IranIntl failures). | **v6.2.0** — `z`-action ladder + `autoApply`; overload guard; site diagnostics. |
| 22 | Tune shows BOTH paths 403 on my host — build a remote-diagnostics API keyed by site address + access key so the assistant can connect directly. | **v6.3.0** — diag API (closed whitelist, audit, standalone endpoint). |
| 23 | Handed over the live connection key: connect, find the root cause, fix, release. | **v6.4.0** — live diagnosis (openresty UA block + AES edge challenge + http:// + stray timeout); EdgeGuard in Python. |
| 24 | duck.ai broken — fix; «بگذار خودم تست بگیرم»; add per-site plugin mechanism + sample-sites section. | **v6.5.0** — response headers relay, SSE streaming, pre-insertion rewriting, Site Packs mechanism. |
| 25 | duck.ai says "not supported in your country" — read as location leak. | **v6.6.0** — honest region messaging (visitor location never travels; exit-region judged). |
| 26 | «مرورگر مجازی» — NEW FEATURE: everything processed ONLY on the host; remote-desktop-style interaction. | **v7.0.0** — service engine (Bun + Chromium, pixel channel, input round-trip). |
| 27 | Now assume a REAL free host with NO server access — build the virtual browser for exactly that. | **v7.1.0** — sandbox engine (pure PHP; locked frame; host-echoed input; honest disclosure). |
| 28 | «در مرورگر مجازی youtube.com لود نشد» — youtube did not load in the virtual browser. | **v7.2.0** — path-preserving `/_glpe/` subresource entry (module-manager validator satisfied). |
| 29 | (continuation) Cut the ~60-request storm cost on serialized hosts. | **v7.3.0** — subresource artifact cache (guarded, safe-class-only). |
| 30 | (1) selection/copy/paste/right-click in the virtual browser; (2) configurable VB settings + host test + own admin page; (3) two-path file downloads. | **v7.4.0** — all three (interaction layer; dedicated page + host test; tunnel/store downloads). |
| 31 | «مرورگر مجازی جهت کار با گوشی همراه، صفحه تاچ و کیبورد آن بهینه نشده است» — touch + keyboard not phone-optimized. | **v7.5.0** — touch classifier + on-screen keyboard + 44px/16px (both engines). |
| 32 | «ادامه بده» — continue with the phone-polish candidates. | **v7.6.0** — touch drag-select, double-tap 2× zoom, wide viewport profile, keyboard resize guard. |
| 33 | «کپیِ انتخاب در موتور سرویس (تصویری) را هم تکمیل کن» + «نسخه جدید را منتشر کن». | **v7.6.1** — service-engine selection copy round (copy/copysel through the socket). |
| 34 | «هاست من ... به دلیل تونل php مسدود شد، تمام کد ها را ریفکتور کن و از روش های جایگزین ... کاری کن که تا به حال انجام نشده باشد» — account suspended over the PHP-tunnel signature; refactor with never-before-seen methods, possibly the Multi-Node Relay style. | **v8.0.0** — Deflect peer-relay fetch transport (oEmbed-camouflaged REST rides, HMAC + slices, strict/auto, default OFF). |
| 35 | «پایانهٔ سریع گره (بدون بوت کامل WP)، کلاینت Python به‌عنوان گره را عملیاتی کن» — fast node endpoint without full WP boot; operationalize the Python client as a node. | **v8.1.0** — `deflect-endpoint.php` (no CMS boot) + `deflect_node.py` full peer; both peer-line shapes; five e2e suites green. |
| 36 | (current) Assume access to this assistant ends soon; prepare a complete, brand-independent handoff package for the next AI model and publish it on GitHub. | **Task 33** — this package (AGENTS.md + docs/handoff/*), branch `chore/ai-handoff`, merged to `main`. |

*(Table task numbering follows the worklog Task IDs; the early rows merge multiple short exchanges.)*

## 2. Key user feedback & corrections (learn these, do not repeat the mistakes)

1. **Tenet display refinement (v5.0.0→v5.1.0):** the owner corrected the assistant's over-strict reading — local display is fine; only the WIRE must stay encoded. When in doubt about a tenet edge, ASK rather than guess.
2. **"Nothing works" reports twice turned out to be destination-side walls** (Google captcha intermittence) — the fix was honest LABELING, not code. The owner accepted documented external limits every time they were explained honestly.
3. **Self-testing:** after v6.5.0 the owner explicitly took over on-host testing («بگذار خودم تست بگیرم») — deliver, then let them verify on the real host.
4. **The v6.2.0 calibration request followed THREE regression reports** (viewer fatal page, client-induced 503 overload, BBC/IranIntl failing) — the owner wants regressions swept in the SAME release that ships the feature, not queued.
5. **Sandbox resets are frequent** (≥5 full rebuilds across the history). The owner does not complain; the expectation is that the assistant rebuilds and continues. Keep the RUNBOOK current so rebuilds stay cheap.
6. **The live connection key** the owner handed over (v6.3.0/v6.4.0) was used ONLY for diagnosis; it is NOT archived here (sanitized by design).
7. **Naming sensitivity:** the owner's host once flagged a helper filename; renaming fixed it (commit `cf1a85e`). File/keyword surface is a live constraint, not paranoia.

## 3. Recurring conversational pattern (how to serve this owner well)

1. Owner reports symptom (Persian) → assistant reproduces in the rig, root-causes (usually multiple stacked causes), fixes the CLASS, adds selftest section + e2e assertions.
2. Owner asks to release → version trio bump + full suite + package + tag + Release with bilingual notes + ZIP asset; CI checked.
3. Owner self-tests on their real host → next round of feedback (or approval).
4. Every round ends with the worklog entry + "Next (awaiting the user)" section — that section IS the pending-conversation queue; when the owner returns, start there.
