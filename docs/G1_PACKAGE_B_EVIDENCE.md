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


## 2026-09-08 — Gate 1 Package B deployed technical closure

**G1-04, G1-05, G1-06 and G1-08: DONE / PROTECTED within their Gate-1 technical requirements. Gate 1 remains OPEN.** Latest controlling evidence supersedes earlier OPEN/PARTIAL rows without deleting them. G1-03 account-deletion/retention policy and G1-07 SSH/root-access policy remain OPEN / OWNER DECISION REQUIRED for Package C. No Package C or Gate-2 implementation started. G1-14 remains DONE / PROTECTED; G1-02/G1-12/G1-13 remain DONE / OWNER ACCEPTED / PROTECTED. Gate0 closed and Admin protected.

| Requirement | Verified result |
|---|---|
| G1-04 | Empty media/temp root corrected0:0/0700 to1006:1007/0700; existing root cron now runs the same PHP8.3 scheduler every minute through runuser shrang. Natural process3930494 observed all real/effective/saved UID1006/GID1007. FPM1006:1007 PHP8.5.9 and worker1006:1007 PHP8.3 unchanged. Runtime standard and exact permissions documented. |
| G1-05 | Production Secure default explicit; cached-config comparison shows only session.secure changed null→true. Cookie name, driver, lifetime, path/domain, HttpOnly and SameSite unchanged. Effective HTTPS flags, forwarded-header handling and HTTP/www redirects PASS. No unnecessary TrustProxies or Google/session product redesign. |
| G1-06 | Configured200MiB video limit now matches scoped PHP200M upload/201M POST and existing localized hint. Cover5MiB and supported formats retained;40MP image security ceiling, existing15s ffprobe timeout, distinct upload-only10/minute user throttle and120s shared Redis processing lease. Final primary authority remains existing row-lock transaction. Contention, two replacements, rollback and failed-delete audit visibility proved in isolation. |
| G1-08 | Technical dependencies above closed; debugfalse, sanitized diagnostics, webhook signatures, media authorization, active/verified access, auth/Google throttling, subject-based identity, reset/email-change privacy, title/lyric privacy, HTTPS and executable-upload protection remain evidenced. G1-03/G1-07 stay distinct owner-policy requirements. |

Runtime standard: SHRANG_RUNTIME_STANDARD.md. Exact tested application deployment5d5508e0342fcd4c53d69e3341e5bb66c6e928cf, ff-only from2315796ef1995be5324abdfa83eb3803695d6491 at2026-09-08T06:46:00Z. Main was clean and unchanged before deployment. This later entry is governance-only; no second application deployment.

Focused63 tests/372 assertions PASS; combined271 tests/2500 assertions PASS; isolated Apache151 assertions PASS. The already-recorded obsolete Admin wording assertion is the only deliberate exclusion from the expanded combined set; Admin is not changed or reopened. Tests serialized after an overlapping fake-storage run was discarded. Mandatory testing sentinel, SQLite :memory:, no LIVE .env/config and unshare network isolation held throughout. Deterministic contention is not represented as a real parallel MySQL stress test.

Backup ran ONCE, PASS;2026-09-08T06:37:38Z manifest exact predeployment2315796ef1995be5324abdfa83eb3803695d6491; independent DB/media checksum PASS;27-table disposable restore PASS10s; media verification PASS. Private recovery checkpoint pre_g1_package_b_20260908T063930Z retained. No LIVE restore/migration.

Only Shrang cPanel per-vhost user directives changed through supported LangPHP API: php.ini/.user.ini and matching .htaccess limit values. cPanel also relocated one byte-identical PHP8.5 handler block; normalized review proves no other rule change. Cron syntax and Apache syntax PASS; global Apache/vhost configuration hash unchanged. No service reload/restart needed. Required config/route/view caches rebuilt as1006:1007; no config-clear testing shortcut. Private FPM confirms compiled source freshness,200M/201M limits,256M memory, Securetrue and debugfalse.26 safe HTTP checks PASS;8 services active; RedisPONG. Guest Account/Studio/verification/Google-confirmation routes protected; nonexistent Player/media404 and fileless upload419 are healthy boundary checks, not real-user media acceptance. Hidden/private content access remains proven by isolated media tests, not real-content inspection. Normal cover/video browser acceptance remains for owner; no OWNER ACCEPTED claim invented.

**Gate-4 mapping, not Gate-4 implementation:** automatic orphan repair/retention and broader generation/visibility/delete concurrency remain in existing G4-01/G4-04/G4-05/G4-07; failed-delete detection is covered by the existing read-only media:audit and fixed upload_cleanup_failed diagnostic. No second cleanup subsystem or vague duplicate G1-06 dependency. G4-11's exact physical temp-root mismatch is corrected by this G1-04 evidence; Gate4 as a whole remains NOT STARTED. No persistent issue ID removed or new issue invented.

Owner rule preserved: core/established Shrang behavior must not change as a side effect without plain-language explanation and explicit owner approval. Package B changes only authorized technical safeguards; account deletion, SSH/firewall, Google/title behavior, payments/credits, generation/jobs/providers, Admin/moderation/translations are untouched.

Safety: LIVE application DB/user/content writes by implementation/probes NONE; migrations NONE; provider/Google/Stripe calls NONE; no real uploads, forced scheduler execution, jobs, account actions or media cleanup. Approved backup uses its disposable restore DB; isolated tests use synthetic SQLite/files; ordinary HTTP session/log/cache effects and normal pre-existing cron activity are distinct. Private evidence root `/home/shrang/worktree-evidence/G1-PACKAGE-B` retained. Candidate `/home/shrang/worktrees/g1-package-b`, branchg1-package-b, baseline2315796 remains PROTECTED: clean tracked state/no active process references, but ignored diagnostic logs and test artifacts retained pending private retirement review. No force removal or unrelated worktree cleanup.

STOP: next boundary is Package C owner decisions only—G1-03 financial/audit/media retention and deletion/in-flight handling; G1-07 root/password/key-access and recovery policy. Do not begin either or Gate2 in this package.
