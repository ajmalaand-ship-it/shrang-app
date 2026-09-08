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
