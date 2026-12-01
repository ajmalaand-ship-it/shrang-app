# Signup bonus protection — 2026-11-30

Later owner Google-flow decision and permanent user-step preservation rule are implemented in [the follow-up report](GOOGLE_SIGNIN_OWNER_FLOW_2026_11_30.md), including an item-by-item audit of the inventory below. The follow-up controls current Google behavior; evidence below preserves the original completion checkpoint.

Input/current HEAD: `7d67b38112dac1372247edfc18155d649403dc4f`. Package `G5-SIGNUP-BONUS-01`, owner-approved onboarding amendment in current Gate 5. Gate remains OPEN. IMPLEMENTED / PUBLISHED / OWNER REVIEW PENDING; no commit/push.

## Result and existing-first scope

Existing signup, signed email verification, Google evidence/identity linking, Turnstile, registration throttles, Create verification middleware, CreditService, AdminSettingsService, owner-alert monitor/cooldown and Admin dashboard are reused. Bonus timing was EXISTS BUT INCOMPLETE; retained normalized-inbox history, rolling IP grants, spike signal, controls and blocked count were MISSING and expressly owner-approved. No parallel authentication, payment, credit or monitoring system.

Password signup now starts at zero credits with pending bonus eligibility and a keyed signup-IP hash. Valid signed verification grants through SignupBonusService. Verified Google evidence grants immediately for a new Google account. An existing linked Google subject verifies a local address only if its current verified provider address matches that address; same-email collisions still require the existing independent confirmation. That confirmation also invokes the grant service. New account registration does not fail simply because its eventual bonus is blocked. Unverified accounts retain the existing Create restriction and see “Verify your email to get your 20 free credits.” (amount uses existing pricing setting).

Email normalization lowercases; gmail.com/googlemail.com share gmail.com, remove dots and the plus suffix. Only HMAC-SHA256 inbox hashes enter the new retained inbox table; no raw email/IP or user foreign key enters retained anti-abuse tables. IPs use a separate purpose-bound HMAC of their packed canonical representation, are hidden in User serialization, and are captured from the existing request IP at signup. The existing Apache RemoteIPHeader CF-Connecting-IP / Cloudflare trusted-proxy list supplies production IPs; application code does not trust arbitrary forwarded headers. Hashing uses the existing application key; preserve that hashing key when planning key rotation, because normalized raw inboxes cannot be recovered from retained hashes.

A durable singleton DB row serializes inbox claims and rolling IP counts across processes; the user row protects eligibility. One transaction includes the existing CreditService balance/ledger adjustment, inbox claim, decision and terminal status. Repeated verification cannot re-award. Rollback on ledger failure and repeat idempotency are tested. Cross-process MySQL lock contention was reviewed in code; tests deliberately use only SQLite memory and do not claim a production concurrency exercise. Inactive/deleting accounts cannot receive credits. Shared IP grants default to three in (now-24h, now], count grants only, and survive account deletion. Missing usable signup IP denies only the bonus. Blocked inboxes are marked handled as well: re-registration or waiting does not retry a prior blocked decision. Existing balances/reservations/history are not repriced or changed.

Admin Settings adds audited integer controls `signup_bonus_ip_limit` (3) and `signup_bonus_alert_floor` (50), range 0..1000000. Dashboard adds “Bonus blocked · last 24 hours” covering email/IP denials once per handled account, excluding legacy/pending/disabled outcomes. The existing owner monitor receives one signup_bonus signal and reuses its six-hour cooldown. Until seven elapsed days of collection, alert on grants strictly greater than the floor; thereafter threshold = max(editable floor, 3 × previous seven complete UTC days' total / 7), including zero days and excluding today's spike from the daily baseline.

## Recovery, migration and LIVE checks

Owner explicitly approved backup before migrations. Normal installed backup completed 2026-11-30 23:01:53 UTC: database restore verification PASS and media verification PASS, with prior backup retained until validation. Private log: `/tmp/signup-bonus-backup.log`, copied into package evidence.

Only additive migration `2026_11_30_100000_add_signup_bonus_protection.php` applied as shrang/PHP8.5. It adds state/inbox/decision tables plus users' bonus status/IP hash, seeds existing normalized inbox hashes in chunks, and defaults accounts to legacy. Explicit registration paths opt new users into pending. Pre/post full existing-user balance comparison: 1,986 balances identical; ledger row count unchanged; 1,986 legacy accounts handled; 1,982 unique normalized hashes. No historical credit grant/revocation or external call. No tests connected to MySQL. No new worktree; the baseline is a read-only Git source archive under `/tmp/shrang-signup-bonus-baseline`, with prepended App/Tests autoload overrides, isolated application base and a reflection source assertion.

LIVE direct Admin controller/view rendering PASS with a database before-execute write-denial guard: blocked card and both controls present, effective defaults 3/50. This is read-only rendering, not a live signup or real Google OAuth test. The first harness attempt lacked the middleware-provided errors bag; supplying that bag fixed the harness. Compiled Blade views refreshed as shrang; no config-cache clear, queue restart, real provider/payment action, live test signup, live bonus grant or alert email was performed.

Rollback: set the existing free_tier_bonus pricing value to zero or IP limit to zero through Admin to stop future grants. Keep all additive tables/columns and retained hashes/history. Migration down intentionally refuses history deletion. Do not reverse existing ledger credits or restore a database merely to roll back UI/code. For a bounded source rollback restore the exact package paths from reviewed HEAD while preserving schema/history, and refresh views. No automatic destructive down migration.

## Removed/replaced blocks reviewed

- RegisterController: removed duplicate bonus-setting lookup and immediate starting balance; replaced with zero balance and atomic pending/signup-IP initialization. WelcomeMail now receives zero for new unverified signup. Replaced immediate-credit success copy with verification copy. Replaced raw exception-message logging with a fixed safe welcome-mail failure message; removed the now-unused AdminSettingsService import.
- GoogleController: removed duplicate bonus-setting lookup/immediate balance and unused import; new account starts at zero, is locally verified from validated Google evidence, then uses the shared grant service. Replaced the linked-identity short return with address-matching verification/grant handling. Removed the new-Google-account verification-email/verification-notice branch because validated Google email now counts as verified; existing provider-subject validation and independent account confirmation remain. Replaced generic welcome copy with outcome guidance.
- EmailVerificationController: replaced standalone mark/event with a transaction and consistent state/user locks plus the shared grant; already-verified pending accounts can recover, while normal replay retains the prior login response. Legacy guest/authenticated success messages remain; new outcomes use bonus guidance.
- GoogleConfirmationController: extended its success flow with the shared grant and outcome guidance after the existing independent confirmation. No proof/code/rate-limit/session logic removed.
- Welcome email: replaced the unconditional awarded-credit paragraph with conditional wording for pending new signup while preserving old queued positive-credit receipt amounts.
- Privacy page: replaced the absolute “all associated data” deletion sentence with accurate account/clip deletion and disclosure of retained keyed inbox/network hashes and bonus decision counts/dates. No deletion workflow changed.
- OwnerAlertMonitor: extended its existing label map by one entry; no cooldown or delivery block removed. OwnerFailureSignals, Admin settings/dashboard and verification view contain additive extensions only.
- Tests: replaced immediate-award expectations with zero-before-verification and one grant afterward; replaced new-Google-unverified/notification expectations with verified/granted behavior. Shared schema adds the actual bonus migration; Google test fixture adds existing ledger/reservation migrations needed by the new award and existing nav. Verification restoration's custom schema adds the actual bonus migration. Admin navigation/dashboard's custom schema adds that same migration; its bounded-query allowance changes 7→8 for exactly the additional indexed count, preserving all no-hydration assertions. No unrelated test body or product block deleted.

No file deletions, unexpected removed blocks, player/Create inline-script rewrites, unrelated feature changes or Git staging/commit. `resources/css/backups/` untouched. Owner-authorized `.git/info/exclude` adds its local-only exclusion, and AGENTS.md records that this known folder must not trigger dirty-work confirmation.

## Verification

All tests enforce SHRANG_TEST_ENVIRONMENT=isolated, SQLite :memory:, null/separate logging and fake transport. Final affected suite: **422 tests / 5,649 assertions PASS**, spanning the new rule tests, signup/Google/verification, owner alerts, pricing, Admin (excluding independently baseline-failing ModerationWorkflowTest), Credits, Billing and Generation. Focused final set: **127 tests / 1,634 assertions PASS**. Ten dedicated bonus-rule tests cover wait-before-verification, signed-link replay, normalization/deletion, rolling window/boundary and retained IP counts, configurable limits, missing IP, legacy preservation, adaptive alert math, Admin audit/counts, four actual signup→verification flows with spoofed forwarding headers, and atomic ledger-failure rollback. Existing owner-alert integration proves the bonus spike uses the same six-hour cooldown.

Broader exploratory run found eight auth fixture failures (missing credit_reservations) and two moderation fixture failures (missing studio.visibility route and missing warning). All ten independently reproduce on a correctly isolated unchanged HEAD source archive. These are excluded from the green affected-suite claim and were not repaired as unrelated product work. The expanded run also identified this package's custom Admin fixture missing the new schema; that fixture was corrected and its existing performance assertions pass. Initial new-test helper/key/metadata setup errors were fixed; none remain. PHP lint and git diff whitespace review PASS; no unexpected removals.


Final `scripts/smoke.sh`: **57 PASS lines / zero FAIL / 260 PHP assertions**, both390/1440. All smoke transports fake, zero production test-data changes or real external HTTP. Final changed/new PHP/Blade lint24 files PASS; git diff --check PASS.

Exact smoke PASS list:

```text
PASS 390: login
PASS 390: Create v2 full flow + submit
PASS 390: progress ready + automatic Studio open
PASS 390: Studio play/time/duration/pause
PASS 390: Download MP3
PASS 390: Copy Link
PASS 390: Open Player
PASS 390: logged-out /s/{token} playback
PASS 390: regenerate audio → progress → ready
PASS 390: cover → progress → candidate; Use new / Keep old / history; playback
PASS 390: reel button → progress → ready
PASS 390: background music → progress → ready
PASS 390: My Clips lists created song
PASS 390: Discover
PASS 390: Credits page
PASS 390: checkout start (fake Stripe; no charge)
PASS 390: Account save + reload
PASS 390: logout
PASS 390: public player playback
PASS 390: Admin login
PASS 390: Admin dashboard
PASS 390: Admin jobs
PASS 390: Admin clips
PASS 390: Admin settings
PASS 390: Admin pricing/audits; live package counts; stale quote/credit dialog; signup bonus; restore
PASS 390: all pages HTTP 200 and zero JS/console errors
PASS 1440: login
PASS 1440: Create v2 full flow + submit
PASS 1440: progress ready + automatic Studio open
PASS 1440: Studio play/time/duration/pause
PASS 1440: Download MP3
PASS 1440: Copy Link
PASS 1440: Open Player
PASS 1440: logged-out /s/{token} playback
PASS 1440: regenerate audio → progress → ready
PASS 1440: cover → progress → candidate; Use new / Keep old / history; playback
PASS 1440: reel button → progress → ready
PASS 1440: background music → progress → ready
PASS 1440: My Clips lists created song
PASS 1440: Discover
PASS 1440: Credits page
PASS 1440: checkout start (fake Stripe; no charge)
PASS 1440: Account save + reload
PASS 1440: logout
PASS 1440: public player playback
PASS 1440: Admin login
PASS 1440: Admin dashboard
PASS 1440: Admin jobs
PASS 1440: Admin clips
PASS 1440: Admin settings
PASS 1440: Admin pricing/audits; live package counts; stale quote/credit dialog; signup bonus; restore
PASS 1440: all pages HTTP 200 and zero JS/console errors
PASS PHP: login/logout; product pages; Account persistence; Admin authorization/routes
PASS PHP: normal generation/billing workers with fake AI; fake checkout only; zero paid orders/external HTTP
PASS PHP: approved action pricing; length-based regeneration; frozen reservations; deletion-safe daily reel cap; pricing audits; live package math; new signup bonus and unchanged existing balances
PASS PHP assertions: 260
PASS CORE SMOKE — 390/1440; isolated SQLite :memory:; no production writes, paid AI or real payment
```

Private final smoke artifacts: `/tmp/shrang-core-smoke.MZ845A`, copied into `/home/shrang/experiments/signup-bonus-protection-20261130/final-smoke/`.
