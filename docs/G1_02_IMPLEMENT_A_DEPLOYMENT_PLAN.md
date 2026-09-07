# G1-02 integrated candidate — deployment approval packet

Status: **NOT EXECUTED. Owner approval required for every LIVE deployment action below.**

Integration baseline / current pre-deployment main: `f63c5b5be47042c0612e9f6258ef2e33dd5c808f`.

Source provenance: tested feature `e4ac3b684a516587f6369da7f609d6ff0422b673`, original shared base `999bcf69dd7ea73a238dc8d4db91fff72e6e2a13`. Current main and original feature diverged; direct old-feature fast-forward is prohibited. TMP-CAPACITY-01 resolved the capacity blocker; its policy/history and OPEN monitoring requirement remain preserved.
Integration branch/worktree: `g1-02-deploy-integration` / `/home/shrang/worktrees/g1-02-deploy-integration`, PROTECTED pending deployment/closure. Original feature worktree remains protected and is not the deployment source.
Candidate: the atomic integration commit containing this revised packet; resolve with `git rev-parse g1-02-deploy-integration` and pin the full hash in the deployment authorization. Do not deploy an unreviewed later branch tip.
Migration: `database/migrations/2026_09_05_120000_create_social_identities_table.php`.

## Approved implementation, pending deployment

One additive `social_identities` table: UUID PK/user FK; provider; opaque subject (MySQL VARBINARY(255), SQLite binary declaration); linked_at; created_at/updated_at; unique(provider, provider_subject); unique(user_id, provider); cascading operational identity deletion. No backfill, provider tokens, provider payloads, email/photo snapshots, speculative revoked_at or last_authenticated_at. Existing-user/provider lookups are supported by the two composite indexes. UUID parent type follows existing users schema.

Guest Google login validates a nonempty string subject and syntactically valid email with raw `email_verified === true`. Strings/numbers/missing/false values are rejected. Lookup is by provider/subject; local email never follows provider changes. Existing-email collision requires normal Shrang sign-in/recovery and explicit linking, with no login or duplicate. New user and identity commit together. Existing signup defaults/random non-null password are retained. Shrang local verification remains independent; existing EmailVerificationPolicy::maySignIn and access middleware apply. No identity transfer/merge.

Account linking: authenticated/active and existing verification policy; POST current-password confirmation, session regeneration, five-minute intent bound to user/session/state; separate stateful callback. Session pull plus cache atomic-add consumption protects replay, including restored/concurrent session copies; cache failure rejects. Start throttle 5/minute and callback 10/minute, by framework authenticated-user signature with separate prefixes. Existing guest Google 10/minute per endpoint and password 5 failed attempts/minute unchanged. Provider email may differ from local email, even match another local account: authenticated user plus provider subject controls linking. Same subject/user is idempotent; conflicts reject. One bounded after-commit log event includes internal user/identity IDs only, never subject, email, tokens or password. No self-service unlink/relink.

Legacy users are not identifiable/backfilled. They must sign in normally, then connect. An authenticated user without a known password is instructed to sign out and use Forgot Password; guest-only recovery routes are not repurposed. No promise of recovery without independent account access is made.

## Required approval/preflight

1. Owner approves this exact integration commit, brief maintenance window, bounded additive migration and post-deployment validation. No deployment authorization is inferred from implementation approval.
2. Verify main remains at the integration baseline with clean index/worktree, the pinned integration commit descends from it, and changed-file allowlist is unchanged. Confirm all 14 implementation files equal e4ac3b6 and the integrated regression passed. If main moved, STOP for reviewed integration/retesting and new approval; do not deploy the old feature or silently overwrite governance.
3. Reconfirm runtime identity (`shrang` according to protected operational evidence), PHP binary/version, application path and effective database **without printing credentials/config dumps**. Confirm users UUID type/collation, schema/table absence, migration repository state, and both intended unique indexes/FK definitions. Record only schema metadata/aggregate counts. A pre-existing unexpected identity table/partial migration requires STOP, not destructive retry.
4. Read-only cached configuration during implementation showed file sessions, Redis default cache, config cache and route cache enabled. Reconfirm those facts at deployment. Confirm Redis supports shared atomic add; do not flush it. Reconfirm web PHP OPcache invalidation policy; if changed source would remain stale, STOP for a separately bounded web-runtime reload plan. No unconditional worker restart or server reload is authorized.
5. **OWNER-CONFIRMED EXTERNAL CONFIGURATION:** Ajmal confirms **`https://shrang.com/account/google/callback`** added, with **`https://shrang.com/auth/google/callback`** retained. Local feature route/redirect configuration matches. No external Google call or independent verification occurred; browser/OAuth acceptance remains pending. No additional scope/secret/client change authorized.
6. Run and verify a fresh pre-deployment backup using `/usr/local/sbin/shrang-backup` under its existing runbook. Require successful candidate disposable restore, checksums, PASS manifest, correct source database, current pre-deployment main Git evidence and binlog coordinates; retain the approved recovery point through deployment. See `docs/SHRANG_BACKUP_RECOVERY_RUNBOOK.md`. Do not print dump contents, credentials, sensitive manifest fields or user records. STOP on backup failure. No routine backup/restore was run in this implementation package.
7. Review the exact migration file and SQL preview. No unrelated pending migrations may run. `down()` drops only the new table but is **not** the normal production rollback plan.

## Exact deployment order — only after approval

Run application CLI commands from `/home/shrang/laravel-app` as the verified application runtime user. The commands below are a plan, not instructions already executed. Use the verified PHP binary. Do not load a feature-worktree .env or test configuration into LIVE commands.

1. Enter the approved maintenance window, without a bypass secret:

   ```sh
   runuser -u shrang -- php artisan down --retry=60
   ```

2. From pre-deployment main, preview only the additive migration from the reviewed durable integration worktree:

   ```sh
   runuser -u shrang -- php artisan migrate --pretend --realpath --path=/home/shrang/worktrees/g1-02-deploy-integration/database/migrations/2026_09_05_120000_create_social_identities_table.php --force
   ```

   Inspect output for only the new table, constraints and migration bookkeeping. Existing migration-repository presence must have been verified first. Then run the exact migration:

   ```sh
   runuser -u shrang -- php artisan migrate --realpath --path=/home/shrang/worktrees/g1-02-deploy-integration/database/migrations/2026_09_05_120000_create_social_identities_table.php --force
   ```

   This executes additive schema **before code deployment**, using existing LIVE configuration and the standalone reviewed migration. It performs no backfill. Verify table definition, empty row count, constraints and migration record read-only. Any error: STOP, inspect partial DDL; do not automatically drop/re-run.

3. Fast-forward main to the pinned reviewed integration commit. Set APPROVED_INTEGRATION_COMMIT to the full owner-approved tested integration hash and verify it before execution:

   ```sh
   git merge --ff-only "$APPROVED_INTEGRATION_COMMIT"
   ```

   Immediately verify final HEAD equals the approved full hash and tracked worktree is clean. No individual file copying, reset-hard, cherry-pick of a partial package or database rollback.

4. Rebuild only affected generated caches as the runtime user:

   ```sh
   runuser -u shrang -- php artisan route:cache
   runuser -u shrang -- php artisan view:cache
   ```

   Config is unchanged: **no config:clear, config:cache, cache:clear or optimize:clear**. No Composer install/autoload rebuild is needed: existing PSR-4 app autoloading resolves the new classes. If actual installed autoload mode contradicts this, STOP and explicitly resolve before exposure. No queue:restart: no worker job/notification execution code changed; new identity logic executes in HTTP requests. Existing queue/scheduler operation is not manipulated.

5. Verify route listing and schema read-only before leaving maintenance. Ensure guest routes retain original throttles; link start is POST/auth/current-password controller/5-minute intent/5-per-minute throttle; callback auth/10-per-minute; no unlink route. Verify public assets/templates compile and route cache includes the new callback. Inspect logs using bounded, sanitized summaries, not raw payload dumps.
6. Once technical checks pass:

   ```sh
   runuser -u shrang -- php artisan up
   ```

   If any check fails, keep maintenance and follow rollback below. Do not expose partially deployed code.

## Post-deployment evidence and closure

- Anonymous GET login/Forgot Password/public-page probes; no POST to reset/signup/provider paths without separate bounded approval. Confirm unauthenticated link start/callback cannot create identities, Account page reaches approved controls for an authorized test session, and no new server errors. No load/brute-force attempts against LIVE.
- Reconfirm deployed commit, caches, migration, FK/index definitions and aggregate identity counts. No user/email/subject/token output. No automated test suite against LIVE.
- Run the documented isolated auth/privacy/safety regression command against the exact deployed source snapshot in a separate environment, not LIVE MySQL.
- Real browser/OAuth acceptance requires explicit approval for a designated synthetic account, Google calls and any real test mail/account writes. Validate first explicit link, same-subject login, local email preservation and normal recovery using that bounded account only. This integration package authorizes NONE of those LIVE actions. Console configuration is owner-confirmed; real browser/OAuth behavior remains unproven until separately authorized acceptance.
- Only after deployment and acceptance evidence update canonical/register G1-02 status toward DONE / PROTECTED in a separately approved closure commit. G1-03 and other Gate-1 issues stay OPEN; no Gate 2 work.

## Rollback / database implications

Prefer a bounded forward correction. Under failure, enter/retain maintenance before changing code.

- Before fast-forward: leave baseline code unchanged; preserve the additive table/migration record. Inspect and document any partial DDL. No destructive automatic rollback.
- After fast-forward: if code reversal is required, while in maintenance use an explicit revert of the pinned integration commit (review/commit authorization in the deployment package), then rebuild affected route/view caches. Do **not** reopen traffic under the old Google controller: it restores unsafe email auto-login. Remain in maintenance until a separately approved fail-closed Google mitigation or forward fix is deployed and tested.
- Retain social_identities and its migration record even if code is reverted. Dropping it would destroy new durable identity bindings and could lock users out or permit unsafe reassignment. No automatic `migrate:rollback`, table deletion, backfill or identity reattachment by email.
- New user/link rows created after deployment are real state; reverting Git does not undo them. Preserve them, audit aggregate impact, and require explicit owner approval for any data repair. Full database restore/PITR is emergency recovery only, requiring independently validated recovery boundaries; it is not routine rollback for this additive change.
- No worker restart by default. Any verified web OPcache reload prerequisite must be explicitly approved before action; do not restart unrelated services.

## Validation and integration evidence

Original pinned feature evidence: GoogleIdentityLinkingTest 36 tests / 534 assertions PASS. Combined auth + PublicLyricsPrivacyTest + centralized environment safety suites: **109 tests / 1565 assertions PASS**, zero failures/errors. Baseline controller negative control: existing-email collision incorrectly logs in/redirects to create, 1 test / 6 assertions / 1 expected failure. SQLite tests exercise the real migration/FKs/uniqueness and transaction failure paths; MySQL VARBINARY generation was inspected in installed Laravel grammar. No real MySQL migration or concurrent production load test is claimed.

Integrated current-main evidence: **109 tests / 1565 assertions PASS**, PHP 8.3.33 / PHPUnit 12.5.26, zero failures/errors. Same four required suite paths rerun with a cleared environment, mandatory isolated SQLite :memory: sentinel, array cache/session/mail, mocked queues/provider boundaries and separate network namespace. Test TMPDIR stays within the durable worktree. No LIVE migration or deployment. All fourteen implementation files byte-identical to pinned feature; documentation reconciliation only.

Current backup manifest observed in prior preflight references an older HEAD and is not accepted as fresh deployment evidence. Run /usr/local/sbin/shrang-backup only after separate deployment approval, verify database/media checksums, disposable restore/extraction, PASS manifest and exact pre-deployment main HEAD, and retain that recovery point.

After successful deployment, bounded validation and owner acceptance, append closure evidence. Only after explicit release remove old /tmp/shrang-g1-02-implement-a using proper Git worktree removal; never force a dirty tree. Retire the integration worktree only after its own merge/deployment/closure and evidence preservation.

## Reviewed changed-file allowlist

- `app/Http/Controllers/AccountController.php`
- `app/Http/Controllers/Auth/GoogleController.php`
- `app/Http/Controllers/Auth/GoogleLinkController.php`
- `app/Models/User.php`
- `app/Models/SocialIdentity.php`
- `app/Services/GoogleIdentityService.php`
- `database/migrations/2026_09_05_120000_create_social_identities_table.php`
- `resources/views/pages/account/index.blade.php`
- `routes/web.php`
- `tests/Feature/Auth/ActiveAccountEnforcementTest.php`
- `tests/Feature/Auth/EmailVerificationRestorationTest.php`
- `tests/Feature/Auth/GoogleAuthThrottlingTest.php`
- `tests/Feature/Auth/GoogleIdentityLinkingTest.php`
- `tests/Support/BuildsIsolatedMediaSchema.php`
- `docs/SHRANG_DEVELOPMENT_CONSTITUTION_V3_1.md`
- `docs/G1_02_IMPLEMENT_A_DEPLOYMENT_PLAN.md`
- `docs/registers/DECISION_REGISTER.md`
- `docs/registers/DEFECT_AND_RISK_REGISTER.md`
- `docs/registers/OPERATIONS_REGISTER.md`
- `docs/registers/PRODUCT_COMPLETION_REGISTER.md`
- `docs/registers/TEST_EVIDENCE_REGISTER.md`


## 2026-09-07 — G1-12 correction deployment supplement

This supplement governs ONLY the owner-authorized legacy email-confirmation correction from main e2c1b9b0bcfd4bc509497d470be1602ad84c5888 in protected durable worktree /home/shrang/worktrees/g1-02-legacy-google-confirmation. The earlier additive migration was already deployed; **no migration is needed or authorized for this correction**. Preserve the existing social_identities schema/data/ledger. Canonical section 27 records the owner policy amendment and 133 tests / 1829 assertions passing on the integrated correction.

Before deployment verify clean tested candidate and unchanged main/schema/services; run existing /usr/local/sbin/shrang-backup once and require manifest PASS with exact current pre-deployment main HEAD, DB/media checksum verification, disposable restore/guards and media extraction PASS. Protect the recovery checkpoint. Use a brief bounded maintenance window for ff-only code plus required route/view cache rebuild as shrang with PHP 8.5. Verify actual Shrang FPM OPcache timestamp behavior/code freshness; no reload if unnecessary, no worker restart or config/global cache clear. Reopen only after technical checks; verify normal TLS homepage/login, protected confirmation/Account routes, metadata/middleware, unchanged identity/schema/user counts and runtime/Redis/scheduler health without real OAuth or mail. If checks fail, stay fail-closed for correction; no unsafe email-only login rollback, identity backfill or routine DB restore/migration rollback.

After technical deployment append actual evidence and set both G1-12/G1-02 DEPLOYED / TECHNICALLY VERIFIED / OWNER BROWSER ACCEPTANCE REQUIRED. Owner must test the legacy account: Google Login, code delivered to current Shrang email, code confirmation returns the same account, subsequent subject login, single error display and Add Google Login wording. No DONE / PROTECTED until acceptance; Gate 1 OPEN, Gate 2 NOT STARTED. No worktree release in this package.
