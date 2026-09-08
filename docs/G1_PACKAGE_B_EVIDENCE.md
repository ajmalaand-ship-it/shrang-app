# Gate 1 Package B — work in progress

Baseline/main: 2315796ef1995be5324abdfa83eb3803695d6491, main clean.
Durable candidate: /home/shrang/worktrees/g1-package-b, branch g1-package-b.
Purpose: G1-04 runtime standard, G1-05 sessions, remaining G1-06 upload safeguards and technical G1-08 evidence. PROTECTED until deployment and evidence closure.
Canonical authority: Development Constitution v3.1; existing-first, working means protect, one Gate/package, owner policy decisions not guessed. G1-03/G1-07 excluded. No migration or content backfill.

Initial host evidence: FPM8.5.9 UID1006/GID1007, Redis cache; media/temp root0:0 mode0700; other inspected runtime roots correctly owned1006:1007. Root scheduler uses PHP8.3 every minute. Effective web limits110M upload/120M post/256M memory; cached session secure null, HttpOnly true, SameSite lax,120min,host-only,path/. No server mutation yet. All checked services active.

## Tested candidate and recovery point

Focused63 tests/372 assertions PASS. Combined271 tests/2500 assertions PASS: all Auth/Media, central safety, webhook signatures, diagnostic prevention, failure presentation and rate-limit presentation. The sole excluded obsolete Admin wording assertion is already registered2026-09-03 (expects `Retry unavailable`, accepted UI says `Retry not available`); initial broader run reproduced it. Admin source/test remains untouched. Test-harness environment and filesystem mock corrections are complete. Isolated Apache boundary151 assertions PASS.

Isolation: APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, SQLite :memory:, DB_URL empty, no LIVE .env/config in candidate, env-i synthetic key, array mail/cache/session and unshare --net, fake HTTP/queue boundaries. The session policy test reads only a config array while temporarily simulating the production environment, then restores testing before any framework operation. No production application bootstrap/DB connection in tests.

Required backup ran once2026-09-08T06:36:36Z–06:37:38Z, PASS; manifest2315796ef1995be5324abdfa83eb3803695d6491; independently verified database/media checksums PASS;27-table disposable restore PASS10s; media verification PASS. Protected checkpoint `/home/shrang/backups/current/pre_g1_package_b_20260908T063930Z`. Initial independent verifier filename typo corrected without rerunning backup. No LIVE restore.

Effective initial HTTPS session flags already safe; HTTP/www301 HTTPS-apex; allowlisted read-only settings audit confirms200MiB video and supported formats. No account/SSH policy decision inferred. Proposed exact corrections and rollback standard are in SHRANG_RUNTIME_STANDARD.md. Final deployment/technical closure evidence follows only after execution. G1-14 and owner-accepted Google/title statuses remain protected.

Final review isolated the upload throttle prefix from unrelated endpoint budgets, covered by an additional assertion. One overlapping pair of worktree test runs interfered with their shared fake-storage fixtures; both terminated and final focused/combined runs were executed sequentially. Only isolated fixture paths were involved; no LIVE test or content access. Final counts above refer to serial passing runs.
