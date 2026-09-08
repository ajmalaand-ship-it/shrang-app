# G1-03 — account deletion implementation and deployment review

## Authority, baseline and boundary

Canonical v3.1 sections 2 (owner authority), 3 (existing-first, working means protect, persistent issues), 5 (evidenced Gate closure), 6 Gate 1 and 8 (Gate order) govern this package. The preserved v2.2 safety history and centralized test barrier remain binding. Owner explicitly approved account/content/media removal, minimized financial/security evidence, active-operation blockers, recoverable failure and unchanged current-password authentication. This permits necessary financial FK and transaction changes within G1-03; it does not start Gate 2.

Baseline/main: `ef79acc9f5aa65ca05eef31bd998a55258146346`, branch main, clean; baseline services active. Durable worktree `/home/shrang/worktrees/g1-03-account-deletion`, branch `g1-03-account-deletion`, exact baseline above, **PROTECTED** until separately approved deployment/retirement. Real-host root ownership is the already verified 1006:1007; sandbox overflow ownership is not a regression. No LIVE schema, data, media, cache, service or configuration mutation performed.

**G1-03: IMPLEMENTED / TESTED / AWAITING LIVE DEPLOYMENT; NOT DONE. Gate 1 OPEN.** This candidate is not deployed or owner browser accepted. G1-07 is **OWNER-AMENDED / DEFERRED DURING ACTIVE DEVELOPMENT**, because the owner requires current SSH/root password access for development; NOT DONE. No SSH change. G1-04/05/06 (Gate-1 scope)/08/14 remain DONE / PROTECTED; G1-02/12/13 remain DONE / OWNER ACCEPTED / PROTECTED. Admin protected; Gate 2 not started.

## Existing root problems and negative controls

The baseline AccountController validates current_password, deletes clip media incrementally, then logs out/deletes the user without an encompassing recovery boundary or active-work check. Original user FKs cascade through payment_orders, credit_transactions and credit_reservations. No deletion-specific minimization covers audit/provider/moderation/webhook history.

Synthetic negative controls execute the exact controller and MediaStorageService source from baseline `git show`, under renamed test-only classes, plus the original migration sequence: (1) user cascade deletes financial history; (2) a second file-delete failure leaves the first file removed while the user remains; (3) an active pending generation does not block baseline deletion. These are expected insecure baseline outcomes asserted by passing negative-control tests, never LIVE actions.

## Retention matrix

| Entity | Classification | Exact handling and reason |
|---|---|---|
| users | DELETE; BLOCK WHILE ACTIVE | Lock/reload; temporary deletion_started_at and inactive state; remove user row after staging. Current-password boundary retained. |
| social_identities / operational Google subject | DELETE | Existing user cascade removes identity; no provider payload/token or replacement identity retained. A later new registration remains existing behavior, not a revival policy. |
| clips, lyrics, prompts, generation_jobs | DELETE; BLOCK WHILE ACTIVE | User cascades remove all product payloads. Jobs outside done/failed/cancelled and clips outside draft/ready/failed block, including unknown states. Retry transition into pending/running requires user lock. |
| media_assets, legacy cover keys, owned managed clip/job leftovers | DELETE | Validated local paths staged with same-filesystem rename; final purge required for success. Shared cross-account reference or unsafe path fails before intent. |
| reels | DELETE; BLOCK WHILE ACTIVE | Clip cascade; pending/processing blocks. |
| clip_likes / clip_stats / clip_features | DELETE for owned product; RETAIN MINIMIZED for others | Clip/user cascades remove owned engagement. Another owner's feature survives removal of its administrator: featured_by becomes nullable SET NULL. |
| payment_orders and embedded refund/dispute evidence | RETAIN MINIMIZED; BLOCK WHILE ACTIVE | Nullable user_id, random deleted_account_reference; preserve immutable amounts/currency/status/times/package snapshot/provider payment/refund IDs. Remove stripe_response and freeform refund_reason. Pending/unknown orders and unresolved refund/dispute/manual-review states block. |
| credit_transactions | RETAIN MINIMIZED | Nullable user_id plus same reference; preserve amount/type/order/reference identifiers. Keep recognized fixed accounting reason codes; replace arbitrary personal notes with account_history. |
| credit_reservations | RETAIN MINIMIZED; BLOCK WHILE ACTIVE | Held/unknown state blocks even if expiry time passed. Committed/released/expired rows keep amount/status/timing/job UUID correlation with nullable user_id and same reference. No retained job payload. |
| credit_packages / purchase snapshots | RETAIN | Shared non-personal catalog and immutable purchase terms remain; no user profile copy. |
| Stripe webhook_events | RETAIN MINIMIZED; BLOCK WHILE ACTIVE | Related unprocessed events block. Related processed payloads retain only event/provider IDs, type, amount/currency/status/times and necessary refund/order correlation. Drop customer/metadata/freeform fields and error text. Future order-linked callbacks are minimized at insertion after deletion. |
| Non-financial provider webhook_events | DELETE related rows; BLOCK if unresolved | Remove matching personal/job events; no raw prompt/lyrics/provider payload retained for this account. Unrelated events untouched. |
| audit_logs | RETAIN MINIMIZED | Preserve action, actor type/system source, time and necessary financial target. Null deleted actor, IP, user-agent and before; after contains only pseudonymous reference. Personal target IDs replaced with deleted_account/reference. Matching includes user/email/clip/job/media/social/financial IDs, not only user targets. |
| ai_usage_logs | RETAIN MINIMIZED | Null user_id/generation_job_id/error_code; keep provider/capability/status/cost/timing for operational accounting, no content fields. |
| clip_reports | DELETE owned/reporter rows; RETAIN MINIMIZED other reports | Remove reports on owned clips or by deleted reporter. For other reports acted on by deleted administrator, null that link and freeform details/notes. Necessary minimized audit events survive separately. |
| admin_settings / language_hints | RETAIN MINIMIZED | Shared configuration/catalog unchanged; unlink updated_by/created_by/reviewed_by and clear deleted reviewer's freeform review note. No Admin feature redesign. |
| password_reset_tokens / legacy password_resets | DELETE matching email | Remove existing reset evidence when table exists; deleted user cannot be revived by reset/verification links. |
| sessions / Google confirmation cache | DELETE attributable state | Remove matching DB sessions and current JSON file sessions; remove associated confirmation cache keys. Serialize session persistence with user lock so stale sessions cannot recreate deleted-user personal session state. Session tokens may be invalidated on recovery, requiring login again. |
| jobs / Redis ready, delayed, reserved | BLOCK WHILE ACTIVE | Read-only atomic queue snapshot; no queue mutation. A matching UUID/email, unsupported backend, unavailable queue or snapshot over 1000 entries fails closed. Existing configured queues plus ai-generation/default/notifications inspected. |
| failed_jobs | DELETE attributable payloads | Remove only matching failed command/exception rows containing this account's identifiers; unrelated failed jobs untouched. |
| job_batches / general cache infrastructure | RETAIN existing non-personal infrastructure | Current flows have no account-specific batch payload requiring a new deletion subsystem. Ordinary unrelated cache entries unchanged; targeted confirmation state handled above. |
| account_deletions (new) | RETAIN MINIMIZED recovery/accounting evidence | Random UUID reference; temporary private path/checksum manifest only while unresolved. Completed record has null user_id, state/times/failure code and closing credit balance only. Aborted record clears manifest and user link. |
| Existing backups / sanitized operational file logs | Existing approved operational retention | Not online user content; no new backup retention period or broad log rewrite. Existing diagnostic sanitization remains protected. This package does not promise removal of already approved recovery backups or externally delivered copies. |

No new unresolved owner retention decision identified. Private staging is a recoverable operation, not an optional timed retention window: purge synchronously; if failure prevents completion, retain only what recovery needs until intervention. No success claim while purge is pending.

## Schema and lifecycle

Migration: `database/migrations/2026_09_08_080000_support_safe_account_deletion.php`.

Controlled forward changes: nullable users.deletion_started_at; nullable financial user_id and SET NULL FKs on the three financial tables; nullable indexed random UUID deleted_account_reference; nullable clip_features.featured_by SET NULL; new account_deletions journal. Existing financial values survive forward migration. No historical anonymization/backfill. It is not purely additive DDL because existing FK actions/nullability change; it performs no destructive row migration.

1. Lock/reload user and fail closed on factual active states, unresolved refund intent, webhook or queue evidence.
2. Construct path-checked/checksummed file manifest. Commit durable intent, inactive account and private clip visibility before moving any file.
3. Serialize journal phase; rename files into private `.account-deletions/<random UUID>/` on the same filesystem. No public staging URL, no copy preserving an accessible original. Unexpected cross-filesystem/shared/path conditions stop safely.
4. Lock journal/user again and recheck blockers. Minimize evidence, detach financial FKs, delete personal rows, commit journal db_committed atomically.
5. Purge staged files and targeted confirmation state; only then mark complete and clear manifest. Logout/session invalidation follows existing current-password request flow.
6. Before DB commit, failure attempts reverse rename and restores account/clip visibility; inability to restore leaves inactive/private restore_required with a fixed diagnostic and durable manifest. After DB commit, purge failure is purge_required and returns no successful-deletion claim; retry is forward-only and idempotent.

`account:deletion-recover` with no options is read-only status evidence. Exact operation plus `--restore` is permitted only precommit; `--finish` only completes committed purge. No automatic timed purge or broad cleanup subsystem. Existing read-only `media:audit` reports pending deletion count. Recovery mutation requires separately authorized operational execution; none run LIVE here.

Account-level locks guard generation/clip/payment/media/social creation, generation retry into active status, reservation/manual-credit entry, upload storage, visibility changes and media deletion. Refund request intent is committed before the existing provider call; order locks serialize webhook insertion/minimization and refund/dispute transitions. Late signed refunds/disputes retain ledger truth against the pseudonymous account without requiring or recreating a user. Deadlocks propagate/retry through existing transaction boundaries; no external provider call occurs in deletion.

## Test evidence and limits

Final source after formatting: focused **38 tests / 238 assertions / 0 failures / 0 errors**, finished `2026-09-08T08:36:46.135532Z`; combined **350 tests / 3103 assertions / 0 failures / 0 errors**, finished `2026-09-08T08:37:03.645368Z`.

Private retained evidence `/home/shrang/worktree-evidence/G1-03-ACCOUNT-DELETION/`: focused.log, combined.log, tested-source.json (SHA-256 per application/bootstrap/database/resource/test file). Logs include exact argument array, UTC start/end and exit 0. Tests run serially. Candidate commit must be verified against this source manifest before acceptance; governance-only additions do not change tested code.

Runner: `unshare --net env -i`, APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, DB_URL empty, unavailable test-only APP_CONFIG_CACHE, synthetic key, array cache/session/mail, sync queue. Worktree has no .env or config cache. Central test barrier enforced; HTTP stray requests denied, notifications/queues faked. No real email/provider/Google/Stripe or LIVE DB. Synthetic fixtures only.

Combined arguments: AccountDeletionTest; all Feature/Auth, Media, Credits, Payments; AdminPaymentReadOnlyTest; TestEnvironmentSafetyIntegrationTest; Unit/TestEnvironmentSafetyTest; SensitiveDiagnosticSourcePreventionTest; FailurePresentationTest; FailurePresentationRateLimitTest. Same pre-existing obsolete Admin wording assertion excluded by the documented Package-B negative filter; no new test exclusion. Protected Google, verification/reset/throttling, lyrics/title, upload/executable/media authorization, financial idempotency/refund and session tests pass.

Intermediate findings are preserved honestly: the first 334-test combined candidate failed GoogleLegacyConfirmationTest::test_cache_failure_fails_closed and WebhookSignatureTest::test_duplicate_key_race_returns_success_without_duplicate_dispatch. New session cache access and unnecessarily wrapping unrelated webhook inserts caused those failures; fixed in code, protected tests unchanged. A subsequently added upload test needed the existing synthetic WebP fixture because GD is absent. Final retained runs above occur after those corrections and formatting.

Migration forward preservation, FK rejection/SET NULL and rollback refusal are tested in SQLite using original migration sequence, excluding only the pre-existing MySQL-only uploaded-video enum expansion. Deterministic interleavings, lock guards and repeated requests are proved; this is **not** a real concurrent MariaDB stress test or production DDL execution. MySQL syntax/constraint preview and runtime cutover checks remain mandatory deployment steps. No LIVE deletion or browser acceptance is claimed.

## Bounded deployment plan — NOT EXECUTED

1. Owner approves this exact candidate and plan. Recheck main equals baseline, clean, candidate descendant, source hashes equal final tests; stop on drift. Inspect service health and any unresolved deletion operations. Keep other worktrees protected.
2. Run `/usr/local/sbin/shrang-backup` once immediately before mutation; require PASS, DB checksum PASS, disposable restore PASS, media verification PASS and manifest HEAD equal actual predeployment main. Stop on any failure.
3. Prevent account-deletion requests during schema/code cutover, including POST method override, and drain already accepted requests. Use a temporary **Shrang-only** early Apache rule for exact `/account` non-GET/HEAD/OPTIONS methods returning503, through the existing persistent cPanel userdata mechanism. Validate `httpd -t`, graceful activation and unrelated-vhost hashes. This briefly pauses Account mutations, not login/media/webhooks or all sites. Review/remove the exact guard after freshness checks; no such server change is performed by this package.
4. Preview only the named migration with the deployed Laravel/MySQL schema; verify current FK names, UUID definitions, tables and backup. MariaDB DDL is not transactional across this whole migration: preserve preview and per-step evidence. Apply the named migration only, with approved application identity and exact candidate migration source. No unrelated pending migrations or content backfill.
5. Verify existing financial counts/amounts/snapshots unchanged, financial user_id nullable/SET NULL, indexed reference columns, journal schema and clip feature FK. If partial DDL fails, keep deletion guard enabled and inspect/forward-complete exact missing DDL; do not blindly rerun or roll back destructive cascades.
6. Fast-forward main only to exact tested feature commit. Refresh only affected view/route/runtime caches as shrang; no config-clear shortcut. The new session middleware and command must be active before enabling deletion.
7. Verify web PHP source freshness. **Gracefully refresh/drain the Shrang worker** because GenerationJob, CreditService, MediaStorageService and webhook/financial classes are worker-loaded; old worker code must not remain eligible to bypass deletion locks. Preserve queues; no MariaDB/Redis restart. Verify scheduler and PHP identities/runtime modes.
8. Run non-mutating homepage/login/Account/Google-confirmation/verification/reset/Discover/Player/upload/private-media boundary checks; services and unrelated vhost checks. No real provider call, real upload/account deletion or financial action. Remove temporary Account mutation guard only after new schema/web/worker evidence passes.
9. Designated synthetic account deletion browser acceptance only with explicit owner authorization; never choose a real customer account. Confirm account/content/media disappearance and minimized financial correlation without exposing private content.
10. Record deployment and owner acceptance append-only; only then consider G1-03 DONE / PROTECTED and separately review Gate-1 closure. G1-07 remains owner-amended/deferred, not DONE.
11. Recovery: before DB deletion, inspect journal and explicitly restore staged files/account. After DB commit, finish purge; never recreate personal rows from minimized history. Routine rollback must **retain additive financial schema and evidence**: disable Account mutations and forward-fix compatible code. Migration down refuses before any DDL once retained financial/null-user/deletion evidence exists. A full backup restore is an exceptional separately approved disaster-recovery decision, never routine rollback that overwrites later money truth.

## Scope and safety

Feature source includes deletion service/media/evidence/queue/write helpers, recovery command/journal model/migration/test; bounded hooks in existing Account, session, media, generation/social/payment models, credits/refund handling, media:audit, and Account warning. No provider protocol/product pricing/title/Google linking/upload policy redesign. Exact staged file list and commit are Git evidence.

LIVE DB/user/financial/media writes NONE; real account deletion NONE; LIVE migration NONE; deployment NONE; cache/server/SSH/firewall changes NONE; provider/Google/Stripe/email calls NONE. Isolated SQLite rows, synthetic fake-disk fixtures, feature files and private test evidence are expected implementation writes. Main remains clean at baseline. Stop for owner-approved bounded G1-03 deployment; do not begin Gate 2.


## 2026-09-08 — authorized LIVE deployment, acceptance pending

**G1-03 DEPLOYED / TECHNICALLY VERIFIED / OWNER ACCEPTANCE REQUIRED. NOT DONE / PROTECTED. Gate 1 remains OPEN.** Owner authorized this bounded deployment of exact application commit `39f088c08c66a77a68db6c149623142dfb618691`. G1-07 remains OWNER-AMENDED / DEFERRED DURING ACTIVE DEVELOPMENT, not DONE. All previously accepted Google/title and protected security/upload/Admin work remains protected. Gate 2 not started. This deployment entry supersedes the candidate-only status above without removing history.

### Baseline and backup

Main branch main, clean at `ef79acc9f5aa65ca05eef31bd998a55258146346`; feature branch/worktree g1-03-account-deletion clean at `39f088c08c66a77a68db6c149623142dfb618691`. Direct ancestry verified; 34-file diff limited to approved deletion/retention/locking/recovery/schema/tests/governance. Final retained passing-run source hashes matched candidate and later deployed bytes. No implementation test rerun needed. Six initial critical services active; final eight services active. Root/home 4% used, /tmp 75% used with968MiB free and39% inode usage; no cleanup.

Fresh `/usr/local/sbin/shrang-backup` ran ONCE and passed. Manifest `2026-09-08T08:50:44Z`, HEAD `ef79acc9f5aa65ca05eef31bd998a55258146346` equals actual predeployment main. Independent DB checksum PASS, media checksum PASS, disposable restore PASS (11 seconds), catastrophic-loss guard PASS and media verification PASS. Dated hardlink checkpoint `/home/shrang/backups/current/pre_g1_03_deploy_20260908T085045Z` preserved through deployment. No LIVE restore or PITR.

### Exact migration and business-data preservation

Only `database/migrations/2026_09_08_080000_support_safe_account_deletion.php` was previewed via main Artisan with `migrate --pretend --force --no-interaction --realpath --path=/home/shrang/worktrees/g1-03-account-deletion/database/migrations/2026_09_08_080000_support_safe_account_deletion.php`, run as shrang/PHP8.5.9. Reviewed22 SQL statements: intended column/FK/index changes and account_deletions creation only; no DELETE, TRUNCATE, DROP TABLE/COLUMN, content UPDATE or backfill. The helper initially expected24 statements and stopped before any migration execution; corrected to the actual reviewed22 without any candidate code change.

The identical command without `--pretend` succeeded; migration ledger batch15, verified at `2026-09-08T09:05:03.105645+00:00`. users.deletion_started_at nullable; payment_orders/credit_transactions/credit_reservations user_id nullable with SET NULL, indexed nullable deleted_account_reference; clip_features.featured_by nullable SET NULL; account_deletions primary UUID, nullable unique user FK SET NULL, state/manifest/failure/timestamps verified. No unrelated migration ran. These are controlled schema/FK changes, not destructive historical row changes.

| Table | Before | After migration / final | Original-row SHA-256 fingerprint |
|---|---:|---:|---|
| users | 838 | 838 | UNCHANGED |
| payment_orders | 13 | 13 | UNCHANGED |
| credit_transactions | 51 | 51 | UNCHANGED |
| credit_reservations | 101 | 101 | UNCHANGED |
| social_identities | 11 | 11 | UNCHANGED |
| clips | 543 | 543 | UNCHANGED |
| media_assets | 362 | 362 | UNCHANGED |
| generation_jobs | 779 | 779 | UNCHANGED |
| clip_features | 30 | 30 | UNCHANGED |

Fingerprints compare all original columns through SQL-generated row hashes without emitting personal rows, prompts/lyrics, emails or financial payloads. Final repeat at `2026-09-08T09:18:39.964119+00:00` matched. All413 monitored public/private/temp media files had unchanged path/inode/size/mtime/mode metadata. No personal file was read into output or deleted. Journal count0: **no account-deletion operation was performed**. Authorized schema DDL and one migration-ledger record are the only intentional LIVE database writes by this deployment; business rows remained unchanged.

### Cutover and runtime

Temporary Shrang-only cPanel userdata includes `g1-03-cutover.conf` in existing HTTP/HTTPS Shrang include directories returned native503 for non-GET/HEAD/OPTIONS requests under `/account`. This covered profile/preferences/password and POST method override as well as deletion; no DELETE request was submitted. Guard start `2026-09-08T08:54:20.477567+00:00`, removal `2026-09-08T09:16:51.316233+00:00` (about22m31s). Homepage remained200 and Account GET remained guest-protected302. Prior Apache children were allowed to exit naturally before migration; one long-lived pre-reload child delayed the drain check. No forced process termination.

Both installation and removal passed `httpd -t` and used supported cPanel `restartsrv_httpd --graceful`. Exact temporary files removed after validation. Global Apache/vhost configuration SHA-256 remained unchanged; no permanent Apache or unrelated-site rule change. No claim of exhaustive browser testing of other sites.

Main fast-forwarded only to approved application commit `39f088c08c66a77a68db6c149623142dfb618691`; deployment verification timestamp `2026-09-08T09:07:57.804684+00:00`. `view:cache` rebuilt as1006:1007. Config cache unchanged byte-for-byte; no config clearing/rebuild. Route definitions/cache unchanged; seven relevant routes verified through read-only route:list, including DELETE account→AccountController@destroy. New session middleware/classes resolve through existing autoload/bootstrap.

Private existing FastCGI auto-prepend/exit method verified PHP8.5.9/fpm-fcgi UID1006/GID1007 and matching source/opcode timestamps for14 checked deletion/session/media/financial/model classes, without booting Laravel or invoking DB/actions. Debugfalse and Secure cookie true preserved. No FPM restart was required.

Worker-loaded GenerationJob/CreditService/MediaStorageService/webhook classes require freshness: issued Laravel `queue:restart` as shrang/PHP8.3, allowing current work to finish and existing systemd Restart=always to replace PID2543571 with PID3968366, UID1006/GID1007. No queue job submitted, removed or forced; restart timestamp is the expected Redis cache write. No MariaDB/Redis restart. Runtime roots retain1006:1007 and existing safe modes. Natural cron CMD/CMDEND at host05:18:01 confirms unchanged scheduler entry executes Artisan through runuser shrang; no manual scheduler execution.

### Non-destructive LIVE validation

18 GET checks PASS: homepage/login200; Account, create, credits, Studio, verification notice and Google confirmation/callback guest boundaries302; forgot/reset pages200; Discover200; nonexistent Player and valid-media URLs404; prohibited media suffix403. Login response preserves Secure/HttpOnly/SameSite=Lax, with cookie values suppressed. Route metadata confirms generation/payment/Google/cover/video/deletion endpoints remain registered. No outbound Google redirect followed, callback exchange, payment action, generation, upload or final Delete Account request.

All8 services active (Apache, PHP82/83/85 FPM, worker, Redis, MariaDB, cron); Redis PONG. Source hashes match the passing38/238 focused and350/3103 combined tests. LIVE checks prove route/health boundaries, not actual user deletion or owner browser acceptance. Private timestamped evidence under `/home/shrang/worktree-evidence/G1-03-DEPLOY`; candidate/test evidence remains separately protected.

### Recovery and owner acceptance boundary

Retain financial schema on application failure; never routinely restore destructive cascades. Candidate migration down refuses once retained/deletion evidence exists. Prefer bounded forward fix with Account mutation guard if needed. Full backup/PITR remains separately authorized emergency recovery. No recovery mutation performed.

Owner browser steps now: (1) log in normally and open Account; (2) confirm the existing Delete Account location and permanent-content/minimized-financial/active-work warning; (3) stop before submitting deletion on any real account. (4) If an end-to-end LIVE test is wanted, explicitly designate/authorize a disposable synthetic account first; then verify successful deletion removes its login/Google identity/content/media, preserves only minimized financial evidence, and old sessions/reset links cannot revive it. No existing real account is selected or authorized by this deployment. Owner may report browser observations before deciding whether to authorize that disposable test.

Safety: real account/user/payment/refund/credit/clip/media/social changes NONE, provider/Google/Stripe/email calls NONE, SSH/firewall changes NONE, unrelated migrations/Gate2 work NONE. Expected writes: authorized schema/ledger, Git/governance, view cache, temporary Apache guard, graceful worker restart signal, private evidence, disposable backup verification and ordinary anonymous HTTP session/log/rate-limit effects. Main application content remains exact tested source; subsequent commit is governance-only deployment evidence. G1-03 NOT DONE, owner acceptance required, Gate1 OPEN. STOP.
