# AGENTS.md — Shrang Laravel Development Rules

This repository is the active Shrang Laravel application.

All assistants, Codex sessions, Claude sessions, and manual development must follow the repository governance indexed at:

`docs/GOVERNANCE_INDEX.md`

## Required reading before work

Before selecting or performing work, read:

1. `docs/GOVERNANCE_INDEX.md`
2. `docs/SHRANG_DEVELOPMENT_CONSTITUTION_V3_1.md`
3. `docs/SHRANG_DEVELOPMENT_CONSTITUTION.md` for preserved v2.2 incident/safety history
4. For Admin work, `docs/SHRANG_ADMIN_IMPROVEMENT_SUB_CONSTITUTION.md`
5. The newest applicable entries in `docs/registers/`
6. The current task prompt from Ajmal
7. The relevant files for the specific task

Historical WordPress Shrang documents are context only. They do not override the current Laravel repo.

`docs/SHRANG_DEVELOPMENT_CONSTITUTION_V3_DRAFT.md` is retained owner-supplied draft/audit input. It is not canonical and must not override the adopted v3.1 Constitution.

`docs/SHRANG_DEVELOPMENT_CONSTITUTION_V3.md` is the historical v3.0 predecessor. `docs/SHRANG_DEVELOPMENT_CONSTITUTION_V3_1_DRAFT.md` is retained owner input, not canonical. Admin Improvement remains subordinate and COMPLETE / OWNER ACCEPTED / DONE / PROTECTED.

Current verified LIVE/Git evidence and the newest applicable living-register entries control current project status. Do not use historical checkpoint prose inside a Constitution or older register row to regress later verified state.

Product work follows the v3.1 Gate order, one Gate/package at a time. Do not jump Gates except for the Constitution's emergency conditions. A Product Gate closes only when every requirement is evidenced DONE / PROTECTED or explicitly OWNER-AMENDED; package completion and POSTPONED status do not close a Gate.

The centralized test-safety barrier must remain enforced: tests require `SHRANG_TEST_ENVIRONMENT=isolated` and SQLite `:memory:`; MySQL and `shrang_staging` are denied. Never clear production config cache as a testing shortcut.

## Current product status language

Do not call Shrang “beta” unless Ajmal explicitly asks for historical context.

Use:

“active/finalizing product”

## Work rules

- Work one task at a time.
- Do not mix unrelated changes.
- Do not use `git add .`.
- Do not commit without Ajmal’s explicit approval.
- Do not print secrets, `.env` values, API keys, tokens, private keys, webhook secrets, credential paths, provider response bodies, prompts, full lyrics, or base64 media.
- Do not run AI generation, payment actions, migrations, destructive commands, queue jobs, or database writes unless explicitly approved.
- Do not repeat existing features as “new.” Classify work as:
  - EXISTS — keep/test/protect
  - EXISTS BUT BROKEN/RISKY — fix
  - EXISTS BUT INCOMPLETE — complete
  - MISSING — add
  - POSTPONE — later

## Priority order

Shrang development prioritizes:

1. security
2. payments and credits
3. queue/job reliability
4. media privacy and storage lifecycle
5. cost/provider/quota control
6. admin control and moderation
7. core user flow completion
8. Pashto/Dari/Farsi/RTL quality
9. tests and deployment readiness
10. design polish only when it blocks usability

## Stop conditions

Stop and ask Ajmal if:

- unexpected files are modified
- the task touches payment, credits, security, privacy, or data deletion unexpectedly
- secrets might be exposed
- a command may mutate production data
- assumptions conflict with current code
- a task cannot be mapped to the Constitution gates
- unrelated dirty files are present

## Permanent Shrang worktree policy — TMP-CAPACITY-01

- No new Shrang Git worktree may be created under `/tmp`. Use `/home/shrang/worktrees/<package-id>` (private root, shrang:shrang, 0700).
- Record each worktree's purpose, branch, starting commit, and protection state in the package evidence.
- After successful merge/deployment/package closure, preserve needed evidence privately under `/home/shrang/worktree-evidence`, then use proper `git worktree remove <exact-path>`.
- Never force-remove a dirty worktree or treat age alone as proof of disposability. Inspect ignored/untracked evidence and active-process references before retirement; stop for unknown or potentially credential-bearing items.
- Retained historical worktrees and the G1-02 candidate remain protected until separately released. Exact retained paths are recorded in the 2026-09-07 TMP-CAPACITY-01 Operations entry and `/etc/tmpfiles.d/shrang-protect.conf`.
- Keep OS automatic cleanup enabled; preserve the global 10-day `/tmp` rule. No blanket deletion, competing tmpwatch cron, or aggressive worktree aging policy.
- Capacity detection exists, but actionable notification delivery/cadence and 80/90/emergency monitoring remain OPEN under G9-07/G9-11. This policy does not close monitoring or authorize deployment.
