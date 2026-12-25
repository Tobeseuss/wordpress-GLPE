# NEXT_MODEL_PROMPT.md — First Message for the Next AI Model

> **How to use (owner):** copy the block between the markers below and send it as the FIRST
> message to the new model. Nothing needs editing — paths and file names match the repo exactly.

--- COPY FROM HERE ---

I am the owner of the project at https://github.com/Tobeseuss/wordpress-GLPE (branch `main`).
The previous AI assistant that developed it has been replaced by you. Before you write or modify
even a single line of code, obey this sequence EXACTLY:

1. Read the file `AGENTS.md` at the repository root — it is the permanent rules file of this
   project, and its §0 "PRIME DIRECTIVE" is the highest-priority rule: **this project must remain
   permanently ready to migrate to another AI model at any moment. No change is "done" until the
   documentation (state, decisions, chat history, worklog) is updated in the same task, and every
   response must end by naming which documentation files changed.**

2. Read the complete handoff package, in this order:
   - `docs/handoff/STATE.md` — current state of the project (release/health snapshot, system map,
     finished vs in-flight work, open items, backlog, the exact next step)
   - `docs/handoff/DECISIONS.md` — every important technical/architectural decision, why it was
     made, and the alternatives that were already tried or rejected (never re-propose those)
   - `docs/handoff/CHAT_DIGEST.md` — the timeline of my requests (many quoted verbatim in Persian),
     my feedback and corrections, and my working preferences (I write Persian; fixes must be
     root-cause for the whole class of sites; releases are GitHub Releases with ZIP assets; I
     self-test on my real free host and report back)
   - `docs/handoff/RUNBOOK.md` — the dev-machine environment, the tested rebuild recipes for the
     local WordPress rig, GitHub auth recovery, and the release operations checklist
   - `docs/handoff/WORKLOG_ARCHIVE.md` — the full engineering journal (Tasks 1–33, versions
     3.3.3 → 8.1.0) when you need the deep history of any feature
   - `docs/DEVELOPMENT.md` — the canonical release checklist and dev setup (in Persian)

3. Absolute red lines (full list in `AGENTS.md` §4): never weaken the core tenet (zero-plaintext
   exchange), never let `tools/guard.sh` go red, never break PHP 7.2 compatibility, never commit
   secrets, never force-push or rewrite history, never ship rig-only files, never fake
   verification. Run the full static suite (guard + php -l + node --check + py_compile + selftest)
   before any commit.

4. **Your FIRST response must contain ONLY these three things — no code changes, no commits:**
   a) A concise report of the current state as you understand it from the package
      (version, release/health, what is finished, what is in-flight).
   b) Any contradictions, ambiguities, or drift you found between the documentation and the actual
      code/repository state (check the working tree, the version trio, CI, and the handoff claims
      against reality) — including the known `ci.yml` branch-filter oddity and the environment
      debts listed in the RUNBOOK, plus anything NEW you notice.
   c) Your proposal for the first next step, with its trade-offs, and what you need from me
      (direction, credentials, or approval) to start it.

5. I will then give you the direction (pick a backlog item, report a bug on my real host, or ask
   for a release). Until then, change nothing. When you do start working: verify with the real rig
   and the test suites per the RUNBOOK, follow the release ritual exactly, keep the worklog
   numbered-entry format, update the handoff docs in the same task, and reply to me in Persian
   (my requests are in Persian; user-facing strings and release notes stay bilingual fa/en).

--- COPY UNTIL HERE ---

## Notes for the owner (not part of the prompt)

- This prompt is self-contained: paths were verified against the repository at Task 33
  (`AGENTS.md`, `docs/handoff/{STATE,DECISIONS,CHAT_DIGEST,RUNBOOK,WORKLOG_ARCHIVE,NEXT_MODEL_PROMPT}.md`, `docs/DEVELOPMENT.md`).
- The prompt deliberately forbids code changes in the first response so the new model's first
  act is verification of the handoff against reality — the fastest way to surface doc drift.
- If the new model's environment lacks the rig/token (sandbox reset), it should say so in its
  first response and follow `docs/handoff/RUNBOOK.md` §1–§2 to rebuild before doing any
  verification that needs a live rig.
- Sensitive values (GitHub PAT, the live diag connection key, rig credentials) are intentionally
  NOT in this package; re-issue/re-share them only when needed.
