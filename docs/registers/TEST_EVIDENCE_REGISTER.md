# Test Evidence Register

## 2026-09-04 — v3.0 governance reconciliation and post-QA correction evidence

- This Step 0B package changed governance only. No application test was run because application/runtime testing was prohibited; no database or LIVE runtime was accessed.
- The 2026-09-03 result remains exact historical evidence: 280 tests / 2,266 assertions, 279 passed and one failure. Under v3.0 it is not a zero-failure Gate 9 closure result.
- Later owner real-user testing exposed real defects after that QA entry. Therefore the earlier COMPLETE / PASSED conclusion is superseded as current readiness, while its passing evidence remains protected.
- Post-QA technical correction commits are `2e3b7a5` (Studio regeneration credit/completion feedback), `c64c053` (Studio regeneration credit dialog), `590f2f0` (Create insufficient-credit safety), `96aa3f0` (Create form eligibility gating), and `9cece45` (Create credit-dialog scope interaction).
- The supplied Correction 1A technical report for `9cece45` recorded 43 focused tests / 328 assertions with isolated SQLite `:memory:` conditions. This governance entry records that prior evidence; it does not rerun or broaden it. Ajmal's real-browser acceptance of the exact Create interaction remains required.
- Existing markup/contract coverage did not prevent a real JavaScript scope defect. Gate 9 therefore requires browser-level critical-JavaScript coverage and runtime-user permission smoke in addition to zero required automated failures.
- Completed Admin, verification, finance/refund/package, and moderation/reporting test evidence remains DONE / PROTECTED. Product Gates 0–9 remain OPEN.

## 2026-09-03 — Final end-to-end Product QA evidence

- Bounded isolated product regression: 280 tests / 2,266 assertions; 279 passed; one failure. Isolation used `APP_ENV=testing`, `SHRANG_TEST_ENVIRONMENT=isolated`, SQLite `:memory:`, empty `DB_URL`, temporary disabled config cache, fake/local side-effect boundaries, and no LIVE MySQL test connection.
- The sole failure was classified TEST DEFECT: an obsolete assertion expects `Retry unavailable`, while the accepted disabled Admin control says `Retry not available`. Authoritative retry-safety tests passed; no unsafe retry capability was exposed.
- Covered/protected evidence included authentication and active accounts; verification and protected APIs/media; reservations, grants, package snapshots, webhook/refund/dispute idempotency, and insufficient credits; AI mode routing, generation lifecycle/status/failure; public/private/moderation media and downloads/range delivery; Studio, Cover, Reel, My Clips, Player, Pashto/RTL, and lightweight accepted Admin regression.
- LIVE read-only evidence passed for public/protected route health, public Player metadata, audio/reel Range delivery, cover delivery, operational services/queues, backup/PITR, and aggregate integrity. No unintended LIVE write occurred during Final QA validation.
- Exact stale-Reel post-reconciliation evidence passed: job terminal failed; completed timestamp present; reservation released; balance/spendable 0→0; no ledger entry, debit, credit, retry, provider call, or Reel output; global aggregates changed only as expected. Verified pre/post recovery points passed.
- Exact pending-payment evidence passed: configured LIVE Stripe account retrieval found 10/10 objects; two PaymentIntents unpaid/zero received; eight Checkout Sessions expired/unpaid; successful 0; ambiguous 0; missing grants 0; customer-money blockers 0; Stripe writes and LIVE DB writes 0.
- Owner manual evidence: Ajmal reported one real LIVE Song generation succeeded, credits behaved correctly before/after, playback succeeded, audible output was acceptable, and expected user flow/result behavior was correct. This completes the provider/audio/listening evidence not honestly provable with fakes.
- Final result: **Final end-to-end Product QA COMPLETE / PASSED; technical blockers 0; remaining owner manual QA checks 0.** Overall final product owner acceptance is not recorded by this evidence entry.

## 2026-09-02 — ADMIN-FINAL accepted evidence and final Admin program status

- Technical ADMIN-FINAL evidence accepted: commit `5bb5bee23de2ec1084667bbe8968b473de66eba4`; distinct safe future `provider_rate_limited`; ambiguous failures remain `provider_unavailable`; no historical row reclassification or raw diagnostic restoration; shared truthful Dashboard/AI Usage Rate Limits (429) definition with reviewed LIVE value `0`; bounded allowlisted Audit target/context and change evidence without raw JSON, private prompts/lyrics, provider responses, or secrets; bounded/N+1-safe rendering; 135 tests / 1,466 assertions PASS; all 15 major Admin pages rendered; technical blockers `0`.
- Final owner-UI evidence accepted: commit `565821e3322680ab4d2bf30dfd7ad24363dc98f4`; six existing AI Usage metrics use compact informational cards; no new metric or clickable action; Audit Target / Context and Change are visually separated; no controller/query/business logic, migration, or LIVE write; 15 focused tests / 211 assertions PASS.
- Sequence: both technical packages completed while owner acceptance remained pending. Ajmal subsequently stated: “ADMIN-FINAL approved.” ADMIN-FINAL and the overall Admin Improvement program are now **COMPLETE / OWNER ACCEPTED / CLOSED**.
- No test was rerun for this documentation-only acceptance record. No application/LIVE change or DB/schema/content/financial write occurred. Final end-to-end product QA is **NOT STARTED**.

## 2026-09-02 — ADMIN-FINAL owner-UI density correction evidence

- Exact application commit: `565821e`.
- Inspection: Dashboard already used compact informational cards. AI Usage alone had multiple existing top-level metrics rendered through classes absent from the served Admin stylesheet. Jobs, Users, Clips, Payments, Credit Packages, Moderation, Settings, Discover, and Language Hints had no matching oversized multi-metric block and were unchanged.
- Isolated validation: PASS — 15 tests / 211 assertions across `AdminOperationsTest`, `AdminFinalAuditEvidenceTest`, and `AdminTableLayoutTest`, with `APP_ENV=testing`, `SHRANG_TEST_ENVIRONMENT=isolated`, `DB_CONNECTION=sqlite`, and `DB_DATABASE=:memory:`. External provider/payment credentials were blank and temporary cache paths were used.
- Preserved AI Usage evidence: all six existing metric labels/values, Provider Activity — Last 7 Days, usage-record table, filters, links, pagination, safe failures, and bounded queries remain. Six informational cards render; none has button semantics, click handlers, or invented navigation.
- Preserved Audit evidence: Actor, Action, Target / Context, Change, IP, Time, safe structured evidence, 50-row bound/query behavior, and pagination remain. Presenter/controller/data logic is unchanged.
- LIVE read-only validation: both changed pages rendered; six metrics and six compact cards were present; Provider Activity and usage records remained; Audit spacing hook, headings, evidence, and pagination were present; mutating SQL `0`. Homepage/login returned `200`; guest Admin checks returned protected `302` redirects.
- Side effects: no migration, database/LIVE write, controller/query/business-logic change, financial/moderation/settings/provider/generation action, view-config cache clear, or worker restart. Blade view cache only was rebuilt.

## 2026-09-02 — ADMIN-MOD moderation/reporting evidence and owner acceptance

- Exact application commit: `147e087c0fe441481816a9aba149976cd20c8172`.
- Isolation proof: `APP_ENV=testing`, `SHRANG_TEST_ENVIRONMENT=isolated`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:` with array cache/session, sync queue, and null logging; no LIVE MySQL test connection, provider call, email, payment/credit action, or LIVE media write.
- Focused and affected regression result: PASS — 61 tests / 578 assertions. Coverage includes the one migration; authenticated eligible intake; self/private/non-ready/hidden/nonexistent refusal; server-derived reporter identity; exact reason allowlist and bounded Other details; unique open-report dedupe; 10/hour throttle; Admin authorization/navigation/queue; missing target/reporter rendering; idempotent review/dismiss/hide/restore; atomic rollback on audit failure; public Player/play/like/unlike/download refusal; owner republish refusal; original visibility and resolution evidence preservation; active-account enforcement; Admin Clips/User investigation; private-media delivery/download authorization; and media storage lifecycle.
- LIVE evidence: migration recorded; all 530 existing clips remained present with zero moderation-hidden rows; public/private/public-ready and Discover counts were unchanged; clip-state digest matched exactly; report count remained zero; Admin Moderation and eligible report UI rendered; homepage/login passed; worker active and queues empty.
- Real moderation actions during deployment: zero. No real report, hide, restore, content deletion, ban/unban, payment/credit mutation, provider call, or other content write occurred.
- Owner decision: after desktop review of the deployed Moderation page, Ajmal stated “its ok, go ahead”. Final status: **ADMIN-MOD COMPLETE / OWNER ACCEPTED / CLOSED**.

## 2026-09-02 — ADMIN-FIN-3B acceptance and final ADMIN-FIN closure evidence

- Accepted implementation: `5dfb623b07e7fb3541048918e0eb81e355ae3a32` (`payments: snapshot purchased package terms`).
- Schema/deployment: exactly one forward-only PaymentOrder migration added nullable `purchased_credits` and `package_name_snapshot`; LIVE migration PASS; no backfill; all 12 pre-existing orders remained NULL; worker restart and queue/HTTP/Admin health PASS.
- Behavior: Checkout Session and Payment Intent persist authoritative server-side package credits/name before Stripe dispatch; webhook grants from `PaymentOrder.purchased_credits`; later package credit/name/deactivation/price changes do not alter purchased entitlement or new-order history; legacy NULL-snapshot initial fulfillment fails closed with zero guessed grants.
- Isolated validation: PASS — 53 tests / 574 assertions with `APP_ENV=testing`, `SHRANG_TEST_ENVIRONMENT=isolated`, SQLite `:memory:`, and mocked/fake provider behavior. ADMIN-FIN-2 Full Refund and Gate 2 refund/dispute regressions remained passing.
- LIVE invariants: payment orders `12→12`; credit transactions `33→33`; aggregate user credits `20,090→20,090`; webhooks `7→7`; refunded `2→2`; package digest unchanged. ADMIN-FIN-1, ADMIN-FIN-2, and Gate 2 refund/dispute behavior were unchanged.
- Owner decision: Ajmal stated “ADMIN-FIN-3B approved”. ADMIN-FIN-3B final status: **COMPLETE / OWNER ACCEPTED / CLOSED**.
- Parent phase: ADMIN-FIN-1, ADMIN-FIN-2, ADMIN-FIN-3A, and ADMIN-FIN-3B are closed. `ADMIN-FIN — Financial-control safety`: **COMPLETE / OWNER ACCEPTED / CLOSED**. No ADMIN-FIN-4 or other financial package is opened.
- Continuation: `ADMIN-MOD — Moderation/reporting` is **NOT STARTED**.

## 2026-09-02 — ADMIN-FIN-3A final acceptance evidence

- Accepted implementation: `37be6226757109ca20e561c36f282b632c365a77` (`admin: harden credit package controls`).
- Isolated validation: PASS — 30 tests / 310 assertions with `SHRANG_TEST_ENVIRONMENT=isolated` and SQLite `:memory:`; no real Stripe calls and no LIVE package or financial writes.
- Covered behavior: exact string/integer USD cents conversion; signed-INT price/credit technical bounds; USD-only packages; inactive-package refusal in both checkout paths; explicit idempotent Activate/Deactivate; same-render Create replay protection with intentionally similar packages allowed from separate forms; package-specific acting-Admin and before/after audit evidence; atomic package/audit writes; material-change confirmations; non-editable obsolete Stripe Price ID; preserved existing Stripe Price IDs; and used-package delete protection.
- Protected boundaries: no foreign-key migration; ADMIN-FIN-1, ADMIN-FIN-2, and Gate 2 webhook/refund accounting unchanged; purchase snapshots not implemented; no historical reconstruction or inferred backfill.
- Owner decision: Ajmal stated “ADMIN-FIN-3A approved”. Final status: **COMPLETE / OWNER ACCEPTED / CLOSED**.
- Continuation: `ADMIN-FIN-3B — immutable purchase snapshots` is **NOT STARTED / MIGRATION NOT AUTHORIZED**.

## 2026-09-01 — ADMIN-FIN-2 safe Admin Full Refund evidence

- Exact implementation commit: `15dba618f76628376078d2ac6574aa7260f7fa9f`.
- Isolation proof: `APP_ENV=testing`, `SHRANG_TEST_ENVIRONMENT=isolated`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`; Stripe credentials blank, Admin dispatch mocked, and no provider network call.
- Focused/affected validation: PASS — 34 tests / 277 assertions covering Admin/non-Admin access; exactly one eligible Full Refund control; reason trimming and 5–1000 bounds; strict paid/linkage/refund/dispute eligibility; no owner amount input; one server-controlled deterministic Stripe idempotency key; repeated, double-submit, timeout/retry, and concurrent-equivalent duplicate safety at the mocked provider boundary; truthful requested/failed Admin audits; zero direct payment, dispute, balance, credit-ledger, or `manualAdjust()` mutation; legacy payload refusal; signed-webhook authenticity; confirmed full-refund reversal exactly once; duplicate webhook idempotency; partial manual review; and dispute regressions.
- Legacy-removal proof: one Admin refund POST route and one `Refund::create` dispatch; no executable partial amount, manual refund/dispute/status correction, payment credit-adjustment field, `CreditService::manualAdjust()` coupling, direct Admin payment truth update, duplicate route, or parallel legacy form.
- Protected accounting: `AdjustPurchasedCreditsAction` and `ProcessWebhookJob` were unchanged; the verified Stripe webhook remains final refund/dispute truth and Gate 2 purchased-credit reconciliation authority.
- LIVE invariants: payment orders `12→12`; credit transactions `33→33`; total user-credit balance `20,062→20,062`; webhook events `7→7`; refunded `2→2`; manual-review, partial-refund, and dispute aggregates `0→0`. Homepage/login returned `200`, guest Admin access remained protected, historical refund detail rendered, and mutating SQL was zero. LIVE had no currently paid/eligible order; no refund POST was submitted.
- Side-effect boundary: no migration, real Stripe call, LIVE refund/payment/credit/balance/ledger write, service restart, application change during governance closure, or historical evidence rewrite.
- Owner decision: Ajmal stated “ADMIN-FIN-2 approved.” Final status: **COMPLETE / OWNER ACCEPTED / CLOSED**. Full Refund only is accepted; partial refunds remain POSTPONED pending an explicit proportional-credit/refund policy. `ADMIN-FIN-3 — Credit Package safety` is NOT STARTED.

## 2026-09-01 — ADMIN-FIN-1 manual user credit adjustment evidence

- Exact implementation commit: `76654f493a508cc0e3a7e1f1737c0fdddc5394f8`.
- Isolation proof: `APP_ENV=testing`, `SHRANG_TEST_ENVIRONMENT=isolated`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`; Stripe/provider credentials blank and no external call.
- Focused/affected validation: PASS — 20 tests / 211 assertions covering Admin/inactive/non-Admin access; Add/Deduct; 1 and 10,000 boundaries; invalid zero/negative/excessive/malformed amounts and action; blank/whitespace/short/long reasons; actor/target/before/after/signed amount/manual classification/ledger linkage; same-token exactly-once behavior; different-token second adjustment; audit-failure rollback; bounded complete history; and existing CreditService/payment-credit idempotency regressions.
- Durable idempotency: the one-time UUID is the credit ledger primary key; uniqueness is database enforced, and balance, ledger, linked structured audit, and token consumption share one locked transaction.
- LIVE invariants: credit transactions `33→33`; total user-credit balance `20,062→20,062`; manual-adjustment audits `0→0`; total audits `120→120`. Admin rendering/authorization and public health passed without submitting a form.
- Side-effect boundary: no migration, LIVE financial adjustment/write, payment/refund or Credit Package change, Stripe/provider call, or service restart.
- Owner decision: Ajmal stated “ADMIN-FIN-1 approved.” Final status: **COMPLETE / OWNER ACCEPTED / CLOSED**.

## 2026-09-01 — ADMIN-5 final Settings and AI-mode evidence

- Implementation commits: initial ADMIN-5 `de17273ee74a22191bb471db7766a536f385a2b8`; final invalid-mode fail-closed correction `4d9489f1f5a33d54fd8d972a425cb946dd9a6535`.
- Isolation proof: `APP_ENV=testing`, `SHRANG_TEST_ENVIRONMENT=isolated`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`; HTTP/provider behavior was faked and no provider network call occurred.
- Final focused validation: PASS — 40 tests / 261 assertions covering active-key allowlists, typed numeric/boolean/upload-format validation, verification and AI confirmation behavior, canonical free-tier fallback, every supported Song/Bed mode mapping, independent Song/Bed persistence and consumption, missing-setting defaults, PromptService duration semantics, and unsupported stored Song/Bed rejection before HTTP dispatch.
- LIVE non-mutating validation: Song `dev_pro_60` and Bed `dev_pro_180` remained supported and unchanged; Settings and AI Settings rendered healthy; homepage/login `200`; worker active after one required restart; queues `0/0/0`.
- Side-effect boundary: no migration, LIVE settings/database write, invalid LIVE fixture, provider call, payment/credit, user, media, verification, or configuration change.
- Owner decision: Ajmal stated “ADMIN-5 approved.” Final status: **COMPLETE / OWNER ACCEPTED / CLOSED**. Historical pending/audit evidence remains preserved.

## 2026-09-01 — Refund/dispute accounting reconciliation evidence

- Exact commit: `3cdeccadea3e7f4374ae0c641f82c85dc323ce9b` (`payments: reconcile refund and dispute accounting`).
- Isolation proof: `APP_ENV=testing`, `SHRANG_TEST_ENVIRONMENT=isolated`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`; no LIVE MySQL test connection and no Stripe network call.
- Focused/affected validation: PASS — 32 tests / 139 assertions covering purchased-credit success, full refund, dispute open/loss/win, exact restoration, duplicate/equivalent-event idempotency, missing-linkage refusal, conflicting refund/dispute sequences, unrelated user/order isolation, signed webhook authenticity, existing payment success, and reserve→generate→charge/release regression behavior.
- Partial-refund policy: unsupported partial/indeterminate refunds remain manual review with no invented proportional-credit mutation.
- LIVE non-mutating validation: worker active after one required long-lived-code restart; queues `0/0/0`; webhook route present; homepage/login `200`; `payment_orders` 12→12, `credit_transactions` 33→33, `credit_reservations` 83→83, and `webhook_events` 7→7.
- Side-effect boundary: no migration, real refund/dispute/payment, webhook replay, LIVE credit or database write, historical financial repair, provider call, user/media/verification effect, or configuration change. No remaining Critical payment-lifecycle blocker was identified within this package.

## 2026-09-01 — Diagnostic source-prevention evidence

- Exact commit: `e0c294fbe2b6839c3a56ab8eb6e8cb63c90a9c15`.
- Isolation proof: `APP_ENV=testing`, `SHRANG_TEST_ENVIRONMENT=isolated`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`; no LIVE database test connection.
- Focused/affected validation: PASS — 33 tests / 190 assertions covering private prompt/provider-body/token/path/support/exception sentinels, bounded GenerationJob/AI Usage/Webhook error persistence, allowlisted provider metadata, provider and support logging, AIUsageTracker fallback, webhook signature/idempotency, Lyria classifications, generation lifecycle, and preserved Admin/Studio failure presentation.
- Deployment health: worker active after one required long-lived-code restart; queues `0/0/0`; homepage `200`; protected Create `302`; clean worktree.
- Side-effect boundary: no migration, LIVE DB write, historical-row change, log deletion, provider call, payment/credit action, user/media/verification effect, configuration/cache operation, or user-visible behavior change. Webhook payload persistence and historical retention/cleanup remain unchanged and POSTPONED.

## 2026-08-31 — Gate 0 governance source reconciliation evidence

- Preflight: exact clean `main` HEAD `145c1ccc020d67dc2cc4db1f3024a9253a85ec35`.
- Prior state: the only repository Development Constitution identified itself as v1.0; no Admin Sub-Constitution or governance index existed; `AGENTS.md` did not require Admin governance or newest-register current-state reconciliation.
- Reconciled state: canonical Development Constitution identifies v2.2; canonical Admin Improvement Sub-Constitution identifies v1.3 and is explicitly subordinate; the governance index and `AGENTS.md` require current evidence/register precedence and preserve central isolated-test safety.
- Historical checkpoint protection: v2.2/v1.3 backup, Admin, verification, and recovery snapshots remain historical. Current evidence still controls backup/PITR closure; ADMIN-1/2 owner-accepted completion; ADMIN-3/4 owner-accepted closure; LIVE verification activation; and credential-drift stale/closed status.
- Validation: documentation/diff inspection and `git diff --check`; no application tests required.
- Side effects: no application/runtime code, LIVE database, settings, verification, email, provider, payment/credit, user, media, configuration/cache, service, backup, or infrastructure action.

## 2026-08-31 — Deployment credential-source drift read-only re-audit

- Historical trigger preserved: the 2026-08-23 Gate 4 LIVE checkpoint recorded that cached Laravel database configuration authenticated while raw `.env` database credentials did not. This was valid evidence at that checkpoint and was not rewritten.
- Current source comparison: PASS — every explicitly supplied affected `.env` database key matched the current cached Laravel database configuration. No secret value, secret-derived hash/fingerprint, prefix, suffix, or length was emitted.
- Independent authentication: PASS — current cached configuration and current `.env`-derived configuration each authenticated using only `SELECT 1`; LIVE database writes were zero.
- Source/precedence: `config/database.php` uses normal Laravel environment-to-config mapping; no direct runtime database `env()` use outside configuration code, DB process-environment override, worker systemd `EnvironmentFile`, literal worker-unit DB override, or identified Apache DB override was found.
- Runtime/health: CLI/current cache MATCH; LIVE homepage HTTP 200; active long-lived worker started after the current cache was created and had zero observed DB-authentication failures; Redis `default`, `ai-generation`, and `notifications` queues were 0/0/0. A future normal config-cache rebuild would not change effective database configuration on current evidence.
- Side effects: no `.env`, credential, configuration, cache, code, infrastructure, service, database, provider, payment/credit, queue, email, user, or media mutation; no restart and no credential rotation.
- Final classification: **D — NO CURRENT DRIFT / HISTORICAL REGISTER ITEM STALE / CLOSED**. No credential/configuration correction, rotation, config-cache rebuild, or worker restart is required.

## 2026-08-30 — Post-verification success-confirmation correction evidence

- Correction commit: `a4c60297f031bc683dc4c790201e0c56954fc77b` (`auth: confirm successful email verification`). Root cause was the authenticated Login→Dashboard intermediate redirect consuming the transient success flash.
- The existing session success flash and Dashboard notice are reused. A matching authenticated user now redirects directly to Dashboard and sees “Email verified successfully. Your account is now verified.” exactly once; a subsequent ordinary Dashboard request does not show stale success.
- Focused regression set: PASS — 37 tests / 256 assertions across `EmailVerificationRestorationTest`, `EmailVerificationAccessBoundaryTest`, `MediaDeliveryAuthorizationTest`, and `MediaPrivacyDownloadTest`.
- Isolation: `APP_ENV=testing`, `SHRANG_TEST_ENVIRONMENT=isolated`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, empty `DB_URL`, and central fail-closed safety guard active.
- Guest callback still redirects to Login with existing feedback and no auto-login. Invalid/expired links do not show success. Already-verified behavior remains safe/idempotent. Signed URLs, recipient binding, master policy, generation restrictions, and authenticated media/API verification enforcement remain PASS.
- Performance/side effects: no query merely to display the flash, persistent success state, N+1, migration, email, provider/payment/credit/media effect, or verification-policy activation.
- LIVE non-mutating validation with master OFF: Homepage 200, Login 200, verified Admin Dashboard 200, ordinary Dashboard false/stale verification success absent, verification-policy rows 0, and mutating SQL 0. Settings/user writes were 0.
- Final classification: EXISTS BUT INCOMPLETE → FIXED / CLOSED. The known access-isolation MUST-FIX and success-confirmation SHOULD-FIX items are closed; rollout readiness and activation remain separate and are not authorized by this evidence.

## 2026-08-30 — Verification access-isolation correction evidence

- Correction commit: `c934c570f5682756084e804e45aefceaed4838af` (`security: enforce verification on authenticated access`). Existing `EnsureEmailVerificationAccess` and `EmailVerificationPolicy` are reused; no parallel verification architecture was added.
- Focused isolated suites: PASS — 36 tests / 235 assertions across `EmailVerificationAccessBoundaryTest`, `EmailVerificationRestorationTest`, `MediaDeliveryAuthorizationTest`, and `MediaPrivacyDownloadTest`; `APP_ENV=testing`, `SHRANG_TEST_ENVIRONMENT=isolated`, SQLite `:memory:`, and zero LIVE MySQL test connections.
- Master OFF: existing API/media access and public/private authorization remain preserved. Master ON in isolation: verified authorized private media, clip status, job status, and download pass; unverified authenticated private direct media and all three APIs are blocked. Cross-user and guest private access remain blocked; legitimate public media remains available.
- Blocked API response is HTTP 403 JSON `email_verification_required`; browser/private-media blocking retains the existing verification notice/redirect semantics.
- LIVE master-OFF read-only regression: Homepage 200, Login 200, verified Admin private media 200, clip-status 200, job-status 200, download 200, guest public media 200, verification-policy rows 0, and mutating SQL 0. No master-ON LIVE test occurred.
- Side effects: no migration, LIVE DB/settings/user write, verification activation, email, provider call, payment/credit effect, or media mutation. The specific access-isolation blocker is FIXED / CLOSED; master remains OFF and activation is NOT authorized.
- The successful-verification confirmation UX issue remains separately OPEN / SHOULD FIX BEFORE ACTIVATION. This evidence does not declare verification fully ready and does not replace the prior NOT READY checkpoint.

## 2026-08-30 — Real email-verification/link acceptance evidence

- Phase A preflight: exactly one intended active Admin account, initially unverified; effective verification master, strict restriction, and generation restriction OFF; verification-policy rows 0. Existing notification was recipient-bound, queued, Shrang-branded, free of visible Laravel branding, and used an expiring signed `https://shrang.com` URL.
- Exactly one real `sendEmailVerificationNotification()` invocation was accepted through the normal application path. Queue state was `0→1→0`; failed jobs remained `0→0`; direct observed DB mutations were 0. No retry, resend, policy/settings change, provider call, generation, payment/credit action, media mutation, or other-account action occurred.
- Owner acceptance: Gmail delivery succeeded; Ajmal clicked Verify Email Address exactly once and the browser reached the normal Shrang dashboard.
- Read-only Phase B proof: the same active Admin account is VERIFIED; `email_verified_at=2026-08-30T04:19:49+00:00`. No manual timestamp write or bypass occurred.
- Policy proof after click: verification master and dependent restrictions remain OFF; verification-policy rows remain absent/0. Account verification is not global activation.
- Final classification: REAL EMAIL-VERIFICATION / SIGNED-LINK ACCEPTANCE — PASS / ACCEPTED / CLOSED. The owner did not notice an explicit success confirmation after redirect; this is recorded separately as a low-severity usability observation and does not invalidate functional acceptance.

## 2026-08-30 — ADMIN-4 post-incident, correction, and acceptance evidence

- Original ADMIN-4 implementation: `f77abfa058fe3faa322964e724b1371ab588451d`.
- Post-incident revalidation: PASS — `tests/Feature/Admin/AdminOperationsTest.php`, 8 tests / 94 assertions; centralized guard resolved SQLite `:memory:` with zero LIVE MySQL test connections and zero LIVE mutations.
- Jobs: EXISTS / PROTECTED — status/provider/type filters, bounded Job ID/clip search, query-string preservation, 30-row pagination, 4 SELECTs, no N+1 or raw error leakage; retry/requeue/cancel mutations absent and retry fail-closed.
- AI Usage: EXISTS / PROTECTED — Total Errors includes timeout; unknown cost is Not recorded; provider/capability/status/date filters, 30-row pagination, 7 SELECTs, bounded aggregates, no N+1, and stored seven-day success/error/timeout/429 summary pass; unsupported model/cost/quota/account-health/reputation claims are absent.
- Jobs owner correction: `f11885328aeffa87e138674a80dd1ba92b57f494`. Owner-facing Job / Clip, Generation Type, Song / Bed Music, Completed, Finished, Failure Reason, Action, Retry not available, incomplete-original-details explanation, sanitized reasons, and `Generation failed — detailed cause not recorded.` Correction PASS — 4 tests / 60 assertions, SQLite `:memory:`, 4 queries before/after, 30 rows, no N+1, migration, DB write, LIVE mutation, or provider/payment/credit/user/media/email effect.
- AI Usage owner correction: `31abd69a053d707a5fe2b93bb994936cff83b942`. Owner-facing total/error/cost/response-time and today/week labels; Provider Activity — Last 7 Days with Successful/Errors/Timeouts/Rate Limits (429); Provider / Capability, Response Time / Output Length, Failure Reason, and Date / Time. Cost remains Not recorded where unknown; `$0.00`, raw failures, and unsupported quota/provider-health/model claims remain absent. Correction PASS — 8 tests / 127 assertions, SQLite `:memory:`, 7 queries before/after, 30 rows, no N+1, migration, DB write, LIVE mutation, or provider/payment/credit/user/media/email effect.
- Owner desktop acceptance received: “ADMIN-4 approved.” Final status: COMPLETE / OWNER ACCEPTED / CLOSED. No new destructive power was added; no later phase was started.

## 2026-08-30 — ADMIN-3 post-incident and correction evidence

- Post-incident revalidation of `9de9385`: PASS — 6 focused tests / 87 assertions; centralized guard resolved `APP_ENV=testing`, sentinel `isolated`, SQLite `:memory:`, and zero LIVE MySQL test connections. LIVE read-only validation measured a 2-query/30-row Users index with zero Clip hydration and an 8-query User Detail hydrating 15 Clips with ten-row Jobs/credit transaction/reservation/payment bounds; no per-row failure diagnostics, N+1, or LIVE mutation.
- Owner review initially withheld acceptance because verification state was not directly visible in the Users table. Approved correction `8e83268116636ca6e67a3b42a892d9c2f4ca3d22` adds exactly one Verification column using already-selected `users.email_verified_at`.
- Correction: PASS — 6 focused tests / 91 assertions on isolated SQLite `:memory:` with zero LIVE MySQL test connections. LIVE read-only render retained search, both status filters, both verification filters, clip/failed counts, 30-row pagination, 2 queries, zero Clip hydration, and zero mutations. No migration, user/account change, verification activation/email, or payment/credit/provider/media effect.
- Owner desktop acceptance received: “ADMIN-3 approved.” Final status: COMPLETE / OWNER ACCEPTED / CLOSED. Existing ban/unban and credit adjustment are preserved; ADMIN-4 was not changed or accepted.

## 2026-08-30 — Backup/PITR operational evidence

- Repository source matches installed LIVE artifacts byte-for-byte for `/usr/local/sbin/shrang-backup`, `/etc/cron.d/shrang-backup`, and `/etc/my.cnf.d/shrang-binlog.cnf`; backup script syntax check passes.
- Verified DB candidate: 236,645,194-byte compressed dump; SHA-256 PASS; 12-second dump; isolated 10-second restore; 25 tables and exact important counts matched; disposable verification DB removed.
- Verified media candidate: 1,164,366,856-byte archive; SHA-256 and extraction PASS; 390 files and 1,173,320,683 source bytes matched; one current archive retained without deletion synchronization.
- Replacement proof: prior verified DB/media set remained through candidate verification and was replaced only after PASS. Catastrophic-loss guards and non-zero failure visibility are installed; historical incident evidence remains outside scheduled rotation.
- PITR proof: MariaDB ROW binlogging ON at `/var/lib/mysql/shrang-bin`, 72-hour automatic expiration, `sync_binlog=1`; harmless create/insert appeared in binlog evidence using only a hard-name-guarded disposable database, which was removed. LIVE `shrang_staging` received zero test writes.
- Schedule: `17 */6 * * *`. No Laravel tests, migration, provider call, business-row mutation, credit/payment change, user/account effect, email, media deletion, or server reconfiguration occurred during Git/governance closure. Off-server backup remains unconfigured and separate.

## 2026-08-28 — Guest verification callback and Shrang transactional email evidence

- Exact application commit: `436c679`; isolated SQLite `:memory:`, temporary Laravel caches, array cache/session, sync queue, fake mail/notifications, and null logging.
- Focused auth/email suite: PASS — 12 tests / 147 assertions. Complete repository suite: PASS — 179 tests / 1,209 assertions. Config, route, and Blade caches build; `git diff --check` passes; no migration.
- Guest signed link verifies only the ID/email-hash-bound account, respects one-hour expiry/signature, updates once, remains idempotent, does not authenticate, and redirects to Login with the approved success message. Invalid, expired, and mismatched links fail safely at Login.
- Welcome remains queued with existing credit/content behavior; verification remains queued; password reset retains the existing broker token, expiry, synchronous notification behavior, and completed reset flow. All three render the shared Shrang layout, correct action URL/button, Shrang identity/signoff, and no visible Laravel branding.
- LIVE no-send validation: guest callback route, synthetic LIVE-domain signature, all three rendered templates, master OFF, unchanged users/verification count, and mutating SQL 0 PASS. Homepage/Login/Register/Forgot Password `200`; invalid unsigned verification path redirects `302` to Login. No real mail, provider, generation, credit, or payment action.

## 2026-08-28 — One real verification-email acceptance attempt

- Owner authorized exactly one real verification notification for one explicitly identified owner-controlled Admin account. Preflight: account matched exactly once, active, initially unverified; master verification OFF; queue empty; retained failed jobs 1.
- Exactly one normal `sendEmailVerificationNotification()` invocation was queued. The default queue drained, but retained failed jobs increased 1→2. Sanitized binding evidence confirms the failed job was `SendQueuedNotifications`, contained `VerifyEmail`, and targeted only the approved account.
- Delivery: FAIL. The long-running worker raised `RouteNotFoundException` for `verification.verify`; therefore no real link was delivered or opened, and `email_verified_at` remained null. No retry, resend, worker restart, direct verification, or second email was performed under this authorization.
- Integrity: master remained OFF; verified-user count remained 0; GenerationJobs 723, CreditTransactions 23, PaymentOrders 11, and AI Usage rows 255 remained unchanged. Provider, generation, credit, and payment activity from the test was zero. Real acceptance remains failed/not complete; enforcement activation is not safe. Bulk outreach, incentives, and ADMIN-4 remain deferred.

## 2026-08-28 — Existing email verification restoration evidence

- Exact application commit: `db6a283`; isolated SQLite `:memory:`, temporary Laravel caches, array cache/session, sync queue, fake mail/notifications/HTTP/bus, and null logging.
- Focused suite: PASS — 10 tests / 109 assertions. Complete repository suite: PASS — 177 tests / 1,171 assertions. Config, route, and Blade caches build; `git diff --check` passes; no migration.
- Registration preserves the current signup balance and queued Welcome email. With master ON in isolation it also queues the Laravel-compatible verification notification and enters the verification-only notice; master OFF preserves current access.
- Signed link: correct user/email binding, one-hour expiry, invalid/expired/wrong-user refusal, one-time persistence, and already-verified idempotency PASS. Resend and six-per-minute throttle PASS.
- Strict isolation: unverified access restriction and transition login PASS. Song, Bed, AI Cover, Reel, and regeneration each redirect before validation/controller mutation; GenerationJob, reservation, transaction, balance, bus, and HTTP-provider effects remain zero.
- LIVE read-only technical validation: master OFF; verification setting rows 0; queued notification contract and signed `shrang.com` URL PASS; all five routes gated; Admin/notice controls render; protected counts unchanged; mutating SQL 0. HTTPS homepage/Login/Register `200`; Account/Create/Admin Settings/Admin Users unauthenticated `302` as expected. Emails/provider/credit/payment mutations 0.

## 2026-08-27 — ADMIN-3 Users investigation LIVE evidence

- Exact isolated application commit: `9de9385`; SQLite `:memory:`, temporary Laravel caches, array cache/session, sync queue, null logging.
- Focused ADMIN-3 suite: PASS — 6 tests / 87 assertions. Broader affected Admin/Language Hints/CreditService suite: PASS — 32 tests / 377 assertions.
- Index: search and all original columns/actions preserved; Active/Inactive and Verified/Unverified filters, clip count, failed count, and filter-preserving pagination pass. A 31-user fixture remains 2 queries and hydrates zero Clip models.
- Detail: current account/verification/stored and spendable balance, 15-row Clip pagination, ten-row bounded Jobs/transactions/reservations/payments, truthful empty states, and existing-route links pass. Existing ban/unban and credit-adjustment behavior pass unchanged in isolation; read-only detail adds no mutation.
- Performance: previous largest-account behavior was 3 controller/render queries and 128 Clip models (108 unnecessary count hydration plus 20 recent); LIVE ADMIN-3 is 8 constant queries and 15 displayed Clip models, with zero count-only hydration and no N+1.
- LIVE existing-record validation: largest account remains 108 Clips; index/detail data, filters, counts, histories, links, existing control forms, query bounds, and authorization gates PASS; protected counts unchanged and mutating SQL zero. Dashboard, Clips, Jobs, AI Usage, Payments, Language Hints, homepage, Create, My Clips, and public player smoke PASS. OWNER DESKTOP ACCEPTANCE PENDING.

## 2026-08-27 — ADMIN-2 desktop width correction LIVE evidence

- Exact isolated application commit: `671c66a`; SQLite `:memory:`, temporary Laravel caches, array cache/session, sync queue, null logging.
- Focused ADMIN-1/2 width + Clips + Dashboard set: PASS — 13 tests / 197 assertions. Broader affected Admin/Language Hints set: PASS — 23 tests / 272 assertions.
- Structural regression: all six approved pages use the shared table-list hook; generic page cap removed only inside that hook; card-body horizontal overflow retained; Dashboard and public page views excluded.
- LIVE authenticated rendering: Clips, Users, Jobs, AI Usage, Payments, and Audit Log each render the shared hook and existing table. Clips columns/filters/actions and Users View action remain present; zero mutating SQL observed.
- Existing ADMIN-2 Clips validator remains PASS at 5 queries for 30 rows, zero diagnostic queries, unchanged protected counts, and zero mutations. Dashboard/public smoke PASS. OWNER DESKTOP ACCEPTANCE PENDING.

## 2026-08-27 — My Clips regression correction LIVE evidence

- Root cause C (both): `8b09fd9` added a failed-card reason paragraph and eager-loaded jobs plus per-card AI Usage/billing presentation queries.
- Before/after isolated measurement for three failed cards: 13→6 total queries; failure-diagnostic queries 7→0. Exact pre-`8b09fd9` Dashboard controller/view content restored.
- Focused suite: PASS — 15 tests / 102 assertions. Broader affected suite: PASS — 40 / 240. SQLite `:memory:`, isolated caches/media, array cache/session, sync queue, safe logging; provider/dispatch/credit/payment effects zero.
- Existing-record LIVE validation: My Clips controller loaded with 6 queries/zero diagnostic queries; failed reason body absent; Failed/Ready/Processing and Studio navigation preserved. Studio sanitized reason/billing and Admin disabled Retry remain PASS.
- HTTPS smoke: homepage `200`, Create/My Clips/ready Studio/failed Studio `302`, public player `200`. OWNER MOBILE/DESKTOP ACCEPTANCE PENDING.

## 2026-08-27 — Failed-state presentation LIVE evidence

- Owner scope: only sanitized existing-evidence reasons, removal of raw normal-user errors, financially neutral/proven-release wording, and non-actionable unsafe Admin Retry presentation.
- Isolated focused and affected suite: PASS — 38 tests / 227 assertions using SQLite `:memory:`, isolated temporary caches, array cache/session, sync queue, safe logging, and isolated media roots. Provider calls, queue dispatch, and LIVE database access were zero.
- Exact application commit: `8b09fd9`. `git diff --check` and scoped Pint PASS; no migration.
- Existing-record LIVE read-only validation: PASS for specific sanitized cause, generic terminal, legacy unknown, proven release, historical billing unknown, raw binding removal, preserved Studio actions, and non-actionable Admin Retry.
- HTTPS smoke: homepage `200`, Create `302`, My Clips `302`, ready Studio `302`, public player `200`. OWNER BROWSER ACCEPTANCE PENDING.
- Integrity: historical rows, billing, credits, payments, providers, queues, lifecycle states, and media unchanged.

## 2026-08-27 — LIVE single legacy zero-media clip correction

- Backup: PASS — fresh 321,000,175-byte mode-`0600` dump with clean completion marker.
- Exact precondition: PASS — sanitized case `4450ceee86a9` uniquely matched public/ready, one Song/done job, zero MediaAssets, empty provider audio payload/no URL, no expected physical audio, and zero reservation/debit/AI usage rows.
- Apply: PASS — exactly one clip row changed ready→failed using guarded status/visibility predicates; no failure-reason field was invented.
- Integrity: PASS — GenerationJob, credits metadata, reservations, ledger, user balances, payments, AI usage, MediaAssets/files, visibility/title/user data, and Redis retained exact evidence. Provider calls 0; dispatches 0.
- Counts/UI: ready 144→143 and failed 317→318. Ready dashboard membership false; Failed membership true; former public player `404` with no audio URL; Studio remains authorization-protected. Owner authenticated browser acceptance remains pending.

## 2026-08-27 — LIVE detached-generation cleanup and Admin Retry safety

- Backup: PASS — fresh 320,987,806-byte mode-`0600` dump with clean completion marker.
- Retry fix: exact isolated commit `484174a`; unsafe Song/Bed and constructor-incompatible Cover/Reel requests fail closed before mutation or dispatch. Focused suite PASS 5 tests / 49 assertions; relevant generation/billing suite PASS 22 / 257. SQLite `:memory:`, isolated temporary caches, array cache/session, sync queue, empty provider/payment credentials.
- Revalidation: PASS — exact mode-`0600` manifest held 135 pending attempts=0 (116 Song, 19 Bed) and 46 running attempts=3 (28 Song, 18 Bed). Every row was over one hour, linked to a processing clip, absent from Redis ready/reserved/delayed work, debit/charge-free, and without valid expected durable output.
- Apply: PASS — Batch A 135/135 and Batch B 46/46 succeeded with zero skips/failures through existing terminal lifecycle handling. Exactly 46 held reservations became released; 181 jobs and 181 processing clips became failed.
- Integrity: PASS — debits added 0; credit balances, payments, MediaAssets, AI usage, ready clips, and Redis retained exact before/after evidence. Provider calls 0; dispatches 0; media mutations 0.
- Runtime: homepage `200`; authenticated Create/My Clips entry points correctly redirect guests; public ready audio HEAD/GET `200` and Range `206`. Database truth now has pending 0, running 0, processing clips 0, and processing accounts 0. Owner authenticated browser acceptance remains pending.
- Root-cause boundary: 16 failed-queue terminal mismatches proven; 30 exhausted jobs lacked retained failed-queue evidence; the 135 never-started rows cannot distinguish dispatch loss from queue-state loss.

## 2026-08-26 — LIVE Pashto Pronunciation Foundation Promotion

- Backup: PASS — fresh pre-promotion dump `shrang_live_pre_pashto_pronunciation_20260826T235157Z.sql`, 321,163,366 bytes, mode `0600`, clean completion footer.
- Exact Git promotion: fast-forward `4214851` → `9df5949`; application commits `66968ff`, `6f756c5`, `db4639f` plus three pronunciation-only evidence commits. All later STAGING provider/recovery/probe/media commits were excluded intentionally.
- Migrations: PASS — `2026_08_24_000000_harden_pashto_pronunciation_processing`, `2026_08_24_000100_classify_existing_pashto_character_hints`, and `2026_08_24_010000_add_governance_to_language_hints` completed normally.
- Data invariant: PASS — Pashto rules 10 before/10 after; active 10; approved 0; review-required 10; replacements 0; reviewed 0; duplicate targets 0.
- Focused isolated suite: PASS — 42 tests / 193 assertions across pronunciation, admin governance, generation lifecycle/validation, prompts, and fake Lyria parsing. No real provider call.
- Privacy-safe diagnostic: PASS — automatic mode produced unchanged input/output hashes, no matched rule IDs, and 10/0/0/0 rules/duplicates/conflicts/invalid; no text persisted.
- HTTP/admin: PASS — homepage `200`; Create guest reached login; unauthenticated admin reached login; authenticated active admin received `200` at `/admin/language-hints`. Worker and `crond` active after cache refresh/restart signal.

Date: 2026-08-20
Source of truth: `/home/shrang/laravel-app`

## 2026-08-24 — Gate 4 deterministic exception LIVE apply evidence

- Promotion: exact tested chain `aa0704a` → `2429f86` fast-forwarded LIVE; no migrations were present or run; no cache/worker refresh was required.
- Rollback: fresh 316,672,713-byte mode-`0600` DB dump verified complete; fresh 3,310,080-byte mode-`0600` bounded archive verified the two physical shared-cover sources covering four rows.
- Pre-apply: protected manifest mode `0600`; 12 deterministic rows, comprising 4 shared-cover and 8 metadata-only rows; 3 missing songs and 8 orphans excluded; dry-run 12/12 PASS.
- Apply: attempted 12, succeeded 12, skipped 0, failed 0.
- Post-audit: 323 total, 320 correct, 0 public→private, 0 private→public, 3 missing, 0 mismatches, 0 shared-key ambiguity, 0 destination conflicts, 0 manual review, 8 orphans, 1 privacy/storage mismatch attributable to an excluded missing row.
- Cover validation: four distinct verified private keys/files; owner render PASS; guest `404` PASS; safe private cache PASS; old public sources absent; public metadata-corrected cover render/cache PASS; all eight file checksums remained unchanged.
- Regression: private audio owner Range `206`, private guest `404`, and public audio playback PASS.
- Integrity: Clips, unselected MediaAssets, all 3 missing rows, all 8 orphan files, unrelated managed files, protected credit/payment/provider/job tables, and queues retained exact before/after fingerprints. Provider calls, generation dispatches, credit changes, and payment changes were zero.

## 2026-08-24 — Gate 4 exception repair evidence

- LIVE read-only classification: 4 shared-cover rows = 2 same-clip physical-key groups; 3 missing songs; 8 size-only cover mismatches = 7 physical keys; 8 unrelated managed orphans. Deduplicated underlying problem count: 20.
- Backup correlation: the only verified public-media archive contains none of the missing-song basenames and contains an exact current-content match for every mismatched cover. No older verified media archive exists.
- Cross-correlation: 0 orphans match missing songs; 0 match mismatch-recorded identity; 0 reference a current/legacy key; 0 shared-cover groups explain a mismatch.
- Focused isolated suite: 13 tests, 46 assertions PASS. Coverage includes shared reference/separate-key preservation, dry-run zero writes, idempotency, ambiguity refusal, checksum-proven missing restore, unrecoverable refusal, metadata-only correction, real-content refusal, recoverable/temporary/unknown orphan classifications.
- Broader isolated media suite: 41 tests, 146 assertions PASS.
- STAGING synthetic functional validation: shared dry-run/apply, both independent private copies, owner cover render, guest `404`, metadata dry-run/apply, checksum-proven restore, Range `206`, unknown-orphan preservation, and complete fixture cleanup all PASS.
- Tooling commit: `aa0704a`. Actions are explicit-ID and dry-run by default; `--apply` is mandatory for mutation; ambiguous cases are refused; destination content is verified; shared sources are preserved; output is sanitized; no provider/queue/credit/payment path exists.
- LIVE exceptions and files remained unchanged. The 105 migration was not repeated.

## 2026-08-24 — Gate 4 approved 105-item LIVE migration evidence

- Pre-apply stricter rebuild: `clean_candidates=105`; shared/duplicate-key holds 4; metadata mismatch 0; destination conflict 0; manual review 0; manifest mode `0600`.
- Explicit manifest dry-run: 105/105 required public→private movement.
- Apply: attempted 105; succeeded 105; skipped 0; failed 0; verified migrated bytes 237,555,844.
- Post-apply dry-run: 323 total; 308 already correct; 4 public→private; 0 private→public; 3 missing; 8 DB/file mismatches; 0 destination conflicts; 0 duplicate-primary conflicts; 0 manual review; 8 orphans; 5 privacy/storage mismatches.
- Migrated samples for song, bed, cover, reel, and uploaded video each passed owner delivery/rendering, guest `404`, safe private caching, unchanged `allow_download`, private destination/public-source absence, and MIME validation. Audio/video Range checks returned `206`.
- Clips, unselected MediaAssets, protected credit/payment/provider/job tables, unrelated managed files, and queue fingerprints were unchanged. Provider, generation, payment, and credit actions were zero.
- The 4 shared-key covers, 3 missing songs, 8 mismatches, and 8 orphans remain untouched. Evidence closes physical migration only for the approved deterministic 105-item set.

## 2026-08-23 — Gate 4 LIVE code promotion and reconciliation dry-run

- Backups: PASS — DB `shrang_live_pre_gate4_20260824T023848Z.sql` (316,659,483 bytes), public media `shrang_live_pre_gate4_public_media_20260824T023848Z.tar` (1,098,424,320 bytes), and empty private-media baseline `shrang_live_pre_gate4_private_media_20260824T023848Z.tar` (10,240 bytes because no managed private directory existed); all mode `0600` and integrity-verified.
- Promotion/migration: PASS — clean linear fast-forward `0add293` → `05924a8` → `c1acfad`; only `2026_08_23_000000_harden_media_asset_lifecycle` was pending and it ran normally as batch 10.
- Runtime: PASS — relevant config/views refreshed, active DB and Gate 4 disks revalidated, only `shrang-worker.service` restarted and active; cron active; homepage `200`, Create `302`, parameterized Studio `302`.
- Media delivery: PASS — private guest `404`, public guest `200`, public Range `206` with correct `Content-Range`, public cache policy active, unknown media `404`.
- LIVE reconciliation default dry-run: 323 scanned; 203 already correct; 109 public→private; 0 private→public; 3 missing; 8 DB/file mismatch; 0 destination conflict; 0 duplicate/conflicting; 0 manual review. Privacy/storage mismatch 110. Read-only orphan audit: 8 managed files without rows.
- Type totals: song audio 135 (61 correct, 71 public→private, 3 missing); bed audio 8 (1 correct, 7 public→private); covers 86 (60 correct, 18 public→private, 8 mismatch); reels 86 (75 correct, 11 public→private); uploaded video 8 (6 correct, 2 public→private). Uploaded audio 0.
- Safety proof: PASS — database, managed-file, and queue fingerprints identical before/after. File moves 0; deletes 0; MediaAsset/Clip writes 0; provider calls 0; credit/payment changes 0; queue dispatches 0. `--apply` was not used.
- Boundary: LIVE code is active; actual media migration is not complete and remains separately approval-gated.

## 2026-08-23 — Gate 4 media/storage lifecycle staging evidence

- Application commit: `05924a8`.
- Isolation: PASS — SQLite `:memory:`, array cache/session, sync queue, test-only app key, fake disks rooted under `/tmp`, `/tmp` config/routes/view cache paths, and PHPUnit result caching disabled. Schema helpers abort outside SQLite memory. No LIVE or real staging media was reachable from automated tests.
- Focused/affected matrix: PASS — 46 tests / 330 assertions for private guest/owner/wrong-owner, public delivery, Range/Content-Range, cache headers, download policy, traversal/unknown/non-ready blocking, lifecycle migration, both visibility moves, dry-run/apply/idempotency, missing/conflicting source safety, shared/deletion behavior, orphan reporting, temp cleanup, and generation billing regressions.
- Full isolated suite: PASS — 95 tests / 540 assertions.
- Staging migration: PASS — fresh 36,459-byte `0600` backup with clean footer, then only `2026_08_23_000000_harden_media_asset_lifecycle` ran normally as batch 3. Configuration cache alone was refreshed.
- Synthetic functional validation: PASS — private owner `200/206`, guest `404`; public `200/206`; cover and reel public delivery; `allow_download` deny/allow; private→public and public→private verified physical moves; anonymous access revoked; clip deletion removed controlled rows/files; orphan report made zero changes; temp cleanup removed only the old temp fixture and preserved ready media.
- Cleanup: PASS — synthetic users 0, synthetic clips 0, fixture files removed. Provider/AI calls 0; payment/credit actions 0; LIVE writes 0.
- Real STAGING dry-run: 0 MediaAsset rows scanned; read-only audit found 7 files under managed paths with no MediaAsset row. No file was moved or deleted.

## 2026-08-23 — Gate 2 refunds, disputes, and historical classification

- Isolation: PASS — SQLite `:memory:`, empty `DB_URL`, `/tmp` config/routes cache paths, array cache/session, sync queue, and empty Stripe/Lyria/Gemini/other provider credentials were resolved before PHPUnit.
- Stripe/payment tests: PASS — 21 tests / 65 assertions: one grant, duplicate grant protection, full refund, duplicate refund, `refund.updated`, partial manual-review flag, refund-before-grant block, dispute open/duplicate/loss/duplicate/win restore, pending/failed, and invalid/unverified webhook protection.
- Core generation billing regression: PASS — 9 tests / 71 assertions for Song/Bed/Cover/Reel lifecycle and five classifier patterns.
- Staging functional validation: PASS — rollback-contained `shrang_stage2` purchase/duplicate/refund/duplicate/dispute/pending/failed checks; provider calls 0, Stripe calls 0, committed synthetic rows 0.
- LIVE read-only five-case audit: 5/5 classified. Each is failed job + failed clip, metadata 10/10, reservation absent, debit absent, payment evidence absent, durable media absent. All are category 5 (historical truth cannot be reconstructed); no LIVE writes.
- Historical credit tables: pre-repair completeness remains UNKNOWN. No historical entries were fabricated.

## 2026-08-23 — LIVE Gate 2 accounting deployment verification

- Backup: PASS — 304,897,232 bytes, mode `0600`, clean completion footer.
- Promotion: PASS — normal fast-forward from `a49d1c7` to exact tested staging HEAD `e3ce057`; application commit `3663b26` preserved unchanged.
- Migration/cache: no migration files, no migration run; no config/route/view changes, so no Laravel cache refresh required.
- Runtime: PASS — only `shrang-worker.service` restarted and active/running; cron active/running; homepage `200`; Create and parameterized Studio `302`.
- Billing verification: PASS — credit reservation/transaction tables present; Cover cost 3; Reel cost 5; Song/Bed/Cover/Reel share durable-output completion; audit command registered; duplicate/debit guards deployed.
- Safety: real provider calls 0; Stripe calls 0; user-credit/payment mutations 0; five historical LIVE cases not inspected or changed.

## 2026-08-23 — Gate 2 credits, billing, and generation accounting

- Test isolation: PASS — explicit temporary Laravel cache paths; in-memory SQLite; sync queue; array cache/session; empty Lyria, Gemini, Vertex, and Stripe credentials. No staging/LIVE database, production Redis, or provider access was possible in automated tests.
- Focused regression package: PASS — 32 tests / 195 assertions covering Song/Bed/Cover/Reel success policy, failure, retry retention, duplicate completion, reservation/commit/release idempotency, durable-media gate, job metadata agreement, signed/invalid/duplicate Stripe events, duplicate payment processing, pending/failed payments, package/order validation, and all five billing-risk classifications.
- Staging functional validation: PASS in `shrang_stage2` inside one rolled-back transaction. Song 10: 100→90; Bed 5: 100→95; Cover 3: 100→97; Reel 5: 100→95. Each success had one committed reservation, one debit, matching job reserved/charged metadata, and durable media before commit. Each terminal failure released once with zero debit. Duplicate completion did not recharge.
- Cleanup: PASS — synthetic staging users 0 and fake validation files 0 after rollback/finally cleanup.
- Stripe: existing signature rejection preserved; completed grant and distinct duplicate events/jobs grant once with one traceable credit ledger row; pending/failed and invalid package/order terms grant zero.
- Provider/payment boundary: real provider calls 0; real Stripe calls 0; no email, migration, LIVE write, media deletion, or production Redis action.
- Refund/dispute handling remains OPEN/INCOMPLETE: an admin refund path exists, but explicit end-to-end refund credit policy and dispute automation are not complete.

## 2026-08-23 — Gate 3 monitor-policy correction verification

- Cause: PASS — prior cleanup selected active jobs by `created_at <= now()-7 days`; the first monitor implementation used pending 30m and running 15/35m thresholds as its stale definition.
- Original 88 classification: 83 created before cleanup and 5 afterward; all 88 predated prevention activation; pending 88; processing clips 88; durable output 0; billing-risk indicator 0; proven synthetic/test 0; corresponding Redis work 0; genuinely over seven days 0.
- Staging tests: PASS — 14 tests / 192 assertions across lifecycle prevention, monitor, Song durable validation, stale dry-run, and credit idempotency. Staging runtime returned stale 0 / attention 0.
- Exact correction: staging commit `8940efc` promoted unchanged to LIVE; only configuration cache refreshed; no migration or worker restart.
- LIVE verification: PASS — seven-day stale count 0. Attention count became 89 because one additional pre-activation record crossed the short attention threshold; all 89 predate prevention activation and none is over seven days.
- Writes: no generation, clip, credit, payment, media, queue, or provider mutation; therefore no new database backup was required.
- Conclusion: monitor bug/mismatch fixed; no new post-prevention lifecycle defect proven; Gate 3 operational job-staleness work COMPLETE under the established seven-day policy.

## 2026-08-23 — LIVE Gate 3 prevention deployment verification

- Promotion and backup: PASS — clean fast-forward `4912d18` to exact tested `6fcc007`; fresh 304,897,009-byte backup has mode `0600` and a clean completion footer; no migration.
- Activation: PASS — only configuration cache refreshed and only `shrang-worker.service` restarted; worker and cron are active/running.
- Registration/health: PASS — `generation:monitor-stale` is registered and scheduled every 5 minutes; Redis `default`, `ai-generation`, and `notifications` are 0/0/0; homepage `200`; Create and parameterized Studio `302`.
- Read-only monitor execution: command PASS, acceptance count FAIL — 88 threshold-stale active jobs (76 pending Song, 12 pending Bed Music), rather than the expected 0. No job, queue, credit, payment, media, retry, dispatch, or provider action was performed.
- Scope conclusion: Song/Bed/Reel prevention is active LIVE, but operational job-staleness work is not complete until the 88-job discrepancy is separately audited. The prior approved old TEST backlog cleanup remains recorded; it was not repeated.
- Separate risks remain unchanged: five billing-risk cases and historical credit-row uncertainty OPEN; Pashto Lyria false-positive POSTPONED.

## 2026-08-23 — Gate 3 lifecycle prevention staging evidence

- Regression-first evidence: 5 prevention tests initially produced 2 failures and 3 errors for missing callbacks/service/monitor, Bed false success without audio, and premature terminalization of retryable provider failure.
- Focused final result: PASS — 14 tests / 189 assertions across lifecycle prevention, read-only monitor, Song durable validation, stale dry-run zero-write proof, and credit idempotency.
- Synthetic `shrang_stage2` result: PASS inside rollback-only transaction — Song, Bed, and Reel cases detected by monitor; 3 jobs terminalized; 2 processing clips failed; ready Reel clip preserved; 2 held reservations released once; provider calls 0; all synthetic state rolled back.
- Scheduler/command registration: PASS — `generation:monitor-stale` scheduled every 5 minutes; existing dry-run command preserved.
- Full repository suite: 49 passed / 327 assertions; the documented unrelated baseline remains 1 homepage schema-bootstrap failure and 7 SQLite errors from the MySQL-only uploaded-video enum migration.
- No migration, real provider call, paid smoke, production record change, Redis mutation, media deletion, or LIVE deployment occurred.
- Scoped prevention is ready for Ajmal staging review; Gate 3 overall remains OPEN for admin retry/recovery UX and accepted production alert delivery.

## 2026-08-23 — LIVE remaining stale TEST state reconciliation

- Fresh safety backup: PASS — 302,894,724 bytes, mode `0600`, clean completion footer.
- Exact precondition: PASS — exactly 85 pending/running jobs older than 7 days.
- Media decision: no remaining job had valid expected durable output; 85 jobs marked `failed`, 0 marked `done`.
- Clip policy: 73 processing clips marked `failed`; 8 failed clips, 3 draft clips, and 1 ready clip remained unchanged.
- Postcondition: PASS — stale pending/running count is 0; only the exact stale job set and processing-clip set changed.
- Protected state: PASS — credit balances, reservation/ledger rows, `credits_charged`, payment orders, and media rows unchanged; Redis queues remained 0/0/0; provider calls and queue dispatches 0.
- Normal Create Song regression: PASS — isolated `GenerateSongJobValidationTest` plus `CreditServiceTest`, 6 tests / 51 assertions; no paid provider smoke.
- The 5 billing-risk cases and historical credit-row uncertainty remain OPEN separately. Gate 3 prevention/monitoring work remains OPEN.

## 2026-08-23 — LIVE stale Reel state-only reconciliation evidence

- Owner approval: explicit for exactly 2 stale running Reel/FFmpeg jobs with ready clip and verified durable reel media.
- Immediate revalidation: PASS — 2/2 matched all invariants; maximum 2 enforced.
- Transaction result: PASS — exactly 2 jobs changed to `done` with `progress_pct=100` and `completed_at`; no other generation jobs changed.
- Clip/media: PASS — both jobs reference one shared clip that remained `ready`; media records were unchanged; both physical reels remained present, positive-size, and ffprobe-valid.
- Billing/payment: PASS — reservation/debit rows remained absent, credit balances and payment orders were unchanged, and `credits_charged` remained zero.
- Queue/provider: PASS — Redis `default`, `ai-generation`, and `notifications` remained 0/0/0; provider calls 0; no retry or dispatch occurred.
- Remaining stale pending/running jobs: 85. Gate 3 remains OPEN; no next reconciliation group was processed.

## 2026-08-23 — LIVE guarded credit-table repair verification

- Fresh immediate pre-repair backup: PASS — 302,891,764 bytes, mode `0600`, clean completion footer.
- Promotion: PASS — normal fast-forward from `4c28aed` to exact tested staging HEAD `5748bf6`.
- Pre-migration status: PASS — the guarded repair was the only pending migration.
- Migration: PASS — normal Laravel migration ran only `2026_08_22_000000_repair_missing_credit_tables`, recorded as batch 9.
- Schema: PASS — both credit tables exist and each has 0 rows; no historical rows were restored or fabricated.
- Runtime: PASS — maintenance off, production worker active, homepage `200`, Create `302`, parameterized Studio `302`.
- Gate 3 reconciliation was not run; only its missing-schema blocker was removed.

## 2026-08-22 — Credit-table recovery and backup evidence

- Staging recovery: PASS. `credit_reservations` and `credit_transactions` were restored in `shrang_stage2`; staging worker active.
- Focused validation: PASS — 5 tests, 112 assertions. The existing isolated test-cache safeguard was used and remains required.
- Known dump: `/home/shrang/backups/laravel_db_20260531.sql`, completed cleanly on 2026-05-31 03:20:26.
- Safe metadata-only dump audit: `credit_reservations` present with 0 rows; `credit_transactions` present with 0 rows. No rows or private data were printed.
- Bounded on-disk backup/catalog check established no newer usable Laravel database backup.
- LIVE read-only schema check: both tables absent. LIVE remained unchanged.
- Repair classification: **C**. The May 31 snapshot is too old to establish the state immediately before the August 2026 schema loss.
- Next action: locate or obtain a sufficiently recent pre-loss backup or point-in-time snapshot. Do not infer or synthesize historical rows, and do not perform LIVE schema/data repair without separate approval.

## 2026-08-22 — Guarded credit-table repair migration

- Application commit: `09b75e7`.
- Migration behavior: each credit table is independently guarded; existing tables and rows are untouched; missing tables are created from the original intended definitions; rollback performs no destructive action.
- Isolated migration tests: PASS — 4 tests / 39 assertions covering both-present, both-missing, each one-missing direction, exact columns, primary indexes, foreign keys, and preservation of existing rows.
- Staging migration: PASS on verified `shrang_stage2`; recorded as batch 2. Both existing credit tables remained present and aggregate row counts remained 0/0.
- Focused credit lifecycle and Gate 3 dry-run: PASS — 5 tests / 112 assertions.
- Combined final focused validation: PASS — 9 tests / 151 assertions, in-memory SQLite with isolated `/tmp` cache paths.
- LIVE historical credit-row state remains UNKNOWN. This repair is schema-only and will not fabricate historical rows.
- Before any LIVE migration: take a fresh LIVE backup and obtain Ajmal's explicit approval. LIVE was not touched by this task.

## 2026-08-20 — Staging baseline and post-auth smoke

- Baseline: `https://staging.shrang.com`, `/home/shrang/staging-app`, commit `9238bd2`.
- Apache/TLS: active cPanel `httpd.service`; syntax OK; valid certificate; no Basic Auth `401`; valid Basic credentials reached Laravel; `/.well-known/` bypassed Basic Auth and returned ordinary probe `404`.
- Laravel: homepage `200`; login GET `200`; synthetic login POST `302`; Create `200`; Studio `200`; session persisted.
- Media: public audio `200`; private guest `404`; private owner `200`; Range `206` with correct `Content-Range`.
- Operations: staging worker, cron, and Apache active; isolated Redis DB 14 queues empty; staging cron targets only `/home/shrang/staging-app`.
- Caches: staging config/routes/views rebuilt and cached; debug remained off. Production site and worker remained active.
- Preserved without repetition: Lyria English PASS; Lyria Pashto PASS; Gemini 3.1 Flash Image cover PASS; FFmpeg/ffprobe reel PASS.
- No provider, payment, migration, queue-dispatch, credit, or production-data action occurred during final smoke.
- Plaintext credentials and temporary staging harnesses were securely removed; only the required out-of-repository Apache password database remains.

Open evidence: isolated SQLite still has MySQL/SQLite migration incompatibility and homepage/schema-bootstrap failures. Synthetic staging credit testing still reserves/releases correctly while commit rolls back because the ledger insert appears not to populate required `created_at`. Neither defect was changed or closed.

## 2026-08-19 — Active Lyria 3 Pro hardening

- Tests-first evidence: the new prompt/provider suite initially failed on untrimmed and multiline Creative direction, invisible/control characters, ignored `promptFeedback`, and accepted empty/malformed base64.
- Focused isolated result: 14 tests passed, 81 assertions across prompt structure, both inline-data spellings, provider block categories, empty/malformed audio, non-audio bytes, job/clip/media invariants, reservation release, no debit, and unchanged lyrics.
- Full isolated suite: 31 passed; 3 failures and 7 errors remain in the already-open combined-suite harness areas (authentication/example bootstrap and missing webhook schema), unrelated to this change.
- Controlled provider validation on active `lyria-3-pro-preview` / Developer `generateContent` v1beta: English 200/1 candidate/MP3 1,350,230 bytes/56.006s; Pashto 200/1 candidate/MP3 1,442,390 bytes/59.846s; Urdu 200/1 candidate/MP3 1,371,546 bytes/56.895s. All had `STOP`, no top-level block reason, `audio/mpeg`, and passed ffprobe.
- Three paid generation calls were made with synthetic content; no private prompts, lyrics, bodies, base64, or application records were retained.

## 2026-08-20 — Lyria historical Pashto false-positive escalation evidence

- Request-side investigation is complete; no further prompt-wording experiments are authorized or warranted.
- Exact complete legitimate historical Pashto folk input remains blocked before generation on `lyria-3-pro-preview`: Developer API returns HTTP 200, zero candidates, and `PROHIBITED_CONTENT`; Vertex Interactions returns an equivalent HTTP-success empty output.
- Ordinary Pashto and controlled English/Pashto/Urdu generation succeed; martial/narrative Pashto, the historical title token, a compact title token, and some nearby original-line controls generated audio.
- Minimum unstable interactions were isolated to a historical-person entity combined with a Pashto vocative or historical title. Precise truthful clarification unblocked each pair in isolation, but a combined pair-specific glossary did not unblock the exact complete input.
- Canonical `[Verse]`/`[Chorus]`, default configuration, `AUDIO+TEXT`, Interactions, multipart input, Arabic/Latin script, English semantics, diacritics, spacing, repetition, and generic/precise historical glossaries did not provide an exact-complete-input solution.
- Representative evidence IDs: final combined clarification block `B5mGas3tGuKPjMcP5f7HsA8`; Vertex exact-original empty output `5YyGariNNq-UsbwP_rDUgAE`; Developer complete input plus precise entity clarification block `5oyGar-BIb3g_uMP26H78Ac`; isolated historical-name clarification success `54yGauXiBZHTjMcPnfjBoA4`; vocative/name block `FJaGarjmDKKM_PUP7erG8Ak`; title/name block `FJaGatL5KoDU_uMPjoqd4AI`; clarified vocative/name success `3JaGaoDVOtWu_uMP0uelwQo`; clarified title/name success `AZeGauSBFv6X1MkPw8vA6AU`.
- No full lyrics, prompts, provider bodies, base64, credentials, project identifiers, user identities, or private URLs are recorded here. Exact reproduction material may be supplied privately to Google support on request.
- Result: OPEN Lyria compatibility risk; next action is Google engineering/support false-positive escalation.

| Work item | Commit | Gate | Classification | Evidence / command scope | Result | Closure status | Remaining related risk / next action |
|---|---|---|---|---|---|---|---|
| Constitution governance files | `f32c217` | Gate 0 | EXISTS BUT INCOMPLETE — complete | Commit/file inspection | Files present; runtime testing not applicable | CLOSED (scoped) | Keep registers current |
| Gemini cover provider/job migration | `9fef988` | Gates 2, 5 | EXISTS BUT BROKEN/RISKY — fix | Commit/file inspection | Historical runtime test result not captured in this repair task | CLOSED (scoped), evidence gap recorded | Preserve future provider validation results and add quota monitoring |
| Cover provider metadata | `0e5879e` | Gates 2, 5 | EXISTS BUT INCOMPLETE — complete | Commit/file inspection | Historical runtime test result not captured in this repair task | CLOSED (scoped), evidence gap recorded | Add metadata/cost/retention tests when policy is defined |
| Stripe webhook verification | `751c088` | Gates 1, 2 | EXISTS BUT BROKEN/RISKY — fix | `tests/Feature/Payments/WebhookSignatureTest.php` committed with controller/job enforcement | Regression coverage exists; exact historical count not reconstructed here | CLOSED (scoped) | Legacy-row reconciliation and pending orders remain open |
| Download permission enforcement | `9b12ce3` | Gates 4, 5 | EXISTS BUT BROKEN/RISKY — fix | Isolated temporary config-cache path; SQLite `:memory:`; `MediaPrivacyDownloadTest` | PASS — 6 tests, 15 assertions; five PHP syntax checks and diff checks passed | CLOSED (scoped) | Durable private URLs and storage split remain open |
| Full isolated suite during download task | No commit | Gate 9 | EXISTS BUT BROKEN/RISKY — fix | SQLite `:memory:` with temporary config-cache path | NOT GREEN — 15 tests: 7 passed, 1 failed, 7 errors | OPEN | MySQL-only migration SQL and ExampleTest schema setup require a separate harness repair |
| Production cache/config/routes/views refresh | Environment/operations change; no commit | Gates 1, 9 | EXISTS BUT BROKEN/RISKY — fix | `optimize:clear`, `config:cache`, `route:cache`, `view:cache`, queue restart signal | Commands completed successfully; worktree remained clean | CLOSED (scoped) | Does not validate storage mapping or queue job state |

No tests were run during this register-repair task.

## 2026-08-17 — Private Media Delivery/Storage Planning

This was a read-only planning task; no tests were run in this task. Existing `MediaPrivacyDownloadTest` must remain passing.

Required future tests before implementation:

- Private asset stable URL is never returned.
- Guest/non-owner cannot play or download private assets.
- Owner can play private assets.
- Public playback works when download is disabled.
- `allow_download=false` blocks downloads.
- Public-to-private revokes old access.
- Dry-run reconciliation performs no writes/deletes.

## 2026-08-17 — Private Media Direct URL Revocation

No tests were run for this documentation-only decision-recording task. Required tests before implementation or migration:

- Public-to-private transition revokes old direct URL access.
- Old known URL cannot access private asset.
- Owner can still play private media through authorized delivery.
- Guest/non-owner cannot access private media.
- Rollback behavior is tested before migration.

## 2026-08-17 — Confirmed Private Media Direct-Link Exposure

Read-only unauthenticated behavior check:

- Recent private media direct link: HTTP 200.
- Recent public media direct link: HTTP 200.
- `public/storage` symlink resolvable: no.
- Result: CONFIRMED DEFECT — private media is publicly reachable by direct link; durable private-media delivery remains OPEN and Gate 4 remains open.
- Required next test: add a failing regression test proving a private direct link cannot be accessed without authorization before applying the smallest safe fix.

## 2026-08-17 — Authorized Media Delivery Route Added

- Commit: `bb0e87a Add authorized media delivery route`.
- `MediaDeliveryAuthorizationTest`: PASS — 7 tests, 15 assertions.
- `MediaPrivacyDownloadTest`: PASS — 6 tests, 15 assertions.
- Temporary route-cache validation confirmed GET/HEAD `/storage/{path}` resolves to `MediaDeliveryController@show`.
- Scope: Laravel authorization target only. Live exposure remains OPEN until Apache/cPanel rewrites `/storage` requests to Laravel.
- `public/storage`, existing media, and storage migration were untouched.

## 2026-08-17 — Live Storage Rewrite Verified

- Cached GET/HEAD `storage/{path}` route: `MediaDeliveryController@show`.
- Active Apache rewrite sends GET/HEAD for `audio`, `covers`, `reels`, and `uploaded-videos` through Laravel.
- Unauthenticated private `song_audio`: HTTP 404.
- Public `song_audio`: HTTP 200.
- Rollback backup: `/home/shrang/public_html/.htaccess.rollback-20260817-private-media`.
- Rollback needed: no.
- Conclusion: confirmed private direct-link exposure is mitigated for tested prefixes. Gate 4 remains OPEN for full private/public storage separation; migration/reconciliation of existing assets; inventory and dry-run cleanup; CDN/cache/backup/retention planning; broader asset-type coverage if needed.

## 2026-08-17 — Active Account Enforcement Completed

- Commit: `e7d2532 Enforce active account status`.
- `ActiveAccountEnforcementTest`: PASS — 5 tests, 19 assertions.
- Password login now requires an active account; existing inactive authenticated sessions are logged out and invalidated; active users continue to work.
- Google OAuth inactive-user behavior was preserved.
- `MediaPrivacyDownloadTest`: PASS.
- `MediaDeliveryAuthorizationTest`: PASS.
- The scoped Gate 1 active-account enforcement item is CLOSED.
- The unrelated full-suite SQLite/MySQL migration harness issue remains OPEN.

## 2026-08-18 — Stale Jobs/Clips Age-Bucket Audit

- Scope: confirmed read-only operational evidence; no application-code test was required for this documentation-only task.
- Generation jobs: 97 pending, 3 running, 300 done, 70 failed, 470 total.
- Pending types: 92 `GenerateSongJob`; 5 `GenerateBedMusicJob`. Running types: 3 `GenerateReelJob`.
- Pending ages: 1 at 1–6h; 9 at 6–24h; 3 at 1–3d; 18 at 3–7d; 66 over 7d. Running over 7d: 3.
- Clips: 5 draft, 86 processing, 116 ready, 50 failed, 257 total.
- Processing ages: 1 at 1–6h; 9 at 6–24h; 3 at 1–3d; 18 at 3–7d; 55 over 7d.
- Redis queue sizes: `default` 0; `ai-generation` 0; `notifications` 0.
- Failed queue: 8 entries, all `App\Jobs\GenerateSongJob`, failed 2026-08-17.
- Result: CONFIRMED OPEN RISK. This evidence does not close Gate 3 or authorize reconciliation.
- Mutation boundary verified for this task: no statuses, clips, queues, jobs, credits, media, payments, or database rows were changed.

## 2026-08-19 — Read-Only Stale-Job Correlation Audit

- Method: inspected current migrations, models, generation jobs, billing services, and actual production column lists; then executed a syntax-checked aggregate audit inside `SET TRANSACTION READ ONLY` plus an explicit rollback.
- Query scope: 69 pending/running generation jobs older than 7 days, their clip relationships, expected media metadata, reservations, job-referenced credit transactions, 55 processing clips older than 7 days, current failed-job metadata, and Redis `LLEN` only.
- Durable-media proxy: expected asset type, non-temporary, non-empty storage reference, and positive recorded file size. No path, URL, payload body, lyrics, prompt, provider response, or user data was printed.
- Pending: 66 total — 62 song and 4 bed; provider `lyria`; clip states 55 processing, 3 draft, 8 failed; durable expected media 0.
- Running: 3 total — all reel/provider `ffmpeg`; all clips ready; 2 have durable expected reel evidence at clip level and 1 does not.
- Stale processing clips: 55; all 55 have exactly one stale pending job; none lacks active application work and none has multiple active jobs.
- Billing evidence: 3 committed/charged with matching debit; 3 declared reserved with no reservation/debit; 3 released and uncharged; 2 released but declared charged without debit; 58 zero/no billing records. Unresolved billing semantics: 61 jobs; direct billing-risk flags: 8.
- Categories overlap: safe terminal failure 0; maybe recoverable 55; needs manual review 69; billing-risk 8; media-exists-but-status-stale 2; orphan job 0.
- Failed evidence changed since the prior snapshot: current database failed total 1 (`GenerateReelJob`, 2026-08-18), correlated 0/unmatched 1; Redis failed list 0. The prior 8 song failures were unavailable and no cause was inferred.
- Redis queue lengths remained `default` 0, `ai-generation` 0, and `notifications` 0.
- Result: PASS — the audit command remained read-only and emitted sanitized aggregates. No application-state write, dispatch, retry, provider call, migration, deletion, payment action, or credit action occurred.

## 2026-08-19 — Private Studio Player Session Regression

- Duration aggregate: before `ef58c65`, 118 ready song assets had NULL duration and none had positive duration; after it, 2 of 2 had positive duration and none had NULL/zero duration.
- Real Create Song lifecycle: request 302 to Studio; reservation held for 17; Redis queue depth changed 0 to 1; one worker attempt; one successful Lyria call; job done/100; clip ready; reservation committed.
- Durable output: 1,399,761-byte ffprobe-valid MP3; actual duration 58.07 seconds; stored duration 58 seconds.
- Pre-fix browser reproduction: authenticated Studio 200 and audio element present; private media request 404; metadata never became ready; `0:00 / 0:00` remained.
- Post-fix browser proof: private media 206; duration 58.07; ready state 4; no media error; rendered `0:00 / 0:58`; playback advanced; no console errors.
- Authenticated delivery: full GET 200 with 1,399,761 bytes; Range 206 with 1,024 bytes and valid `Content-Range`.
- Polling: HTTP 200, job `done`, progress 100; duration is not a polling field and is not the player display source.
- Automated validation: 17 focused generation/media tests passed with 69 assertions; PHP syntax and `git diff --check` passed.
- Provider accounting boundary: one provider call was recorded; provider cost was not recorded by the existing usage tracker.

## 2026-08-21 — Create Select Styling Regression

- Application commit: `a386e56` changed only `resources/css/shrang.css` and `public/css/shrang.css`.
- Exact fix: added the WebKit appearance reset alongside the existing unprefixed reset; the existing Shrang background, border, text, focus, and custom-chevron rules were preserved.
- Browser evidence against the tested CSS: Language, Music Style, and another shared select rendered with appearance `none`, branded brown background, readable light text, custom chevron, and orange focus border; selection changes worked.
- Responsive evidence: desktop and 375px mobile checks passed without horizontal overflow; an RTL document-direction check preserved readable values and control width.
- Live evidence: `https://shrang.com/css/shrang.css` and production `public/css/shrang.css` had identical SHA-256 hashes after promotion. The existing synthetic browser credential was no longer valid, so no authenticated live form submission or provider call was attempted.
- Automated evidence: 7 focused Laravel tests passed with 21 assertions; `git diff --check` passed. The Vite build is not part of this direct CSS delivery path; an attempted build exposed the pre-existing Node/Vite `node:util.styleText` incompatibility.
- Result: PASS for the scoped regression and exact-asset live promotion.

## 2026-08-24 — Pashto Pronunciation Architecture Evidence

- Dictionary audit: 10 existing Pashto rules; duplicates 0; conflicts 0; invalid 0; retained 10; requiring Ajmal linguistic/source review 10. No replacement mappings were guessed.
- Focused pronunciation/provider/generation suite: 37 tests, 271 assertions, PASS.
- Full isolated repository suite: 122 tests, 631 assertions, PASS, using explicit temporary config/routes/events/services/packages caches and SQLite `:memory:`.
- Rollback-only STAGING functional fixture: PASS for exact original preservation, automatic derivation, manual selection, non-Pashto bypass, provider-prompt representation, prompt-section separation, zero dispatch/provider action, and fixture cleanup.
- STAGING migration backup: non-zero 36,615-byte mode-0600 database dump; both reviewed migrations applied successfully. No real provider call, generation dispatch, credit/payment action, or LIVE access occurred.

## 2026-08-21 — AI Usage Timestamp Fix and Staging Smoke

- Exact database reproduction: MySQL error 1364 on required `ai_usage_logs.created_at`; staging columns matched the current migration.
- Regression-first evidence: isolated test failed with zero usage rows before the fix and passed after `created_at` became mass assignable.
- Focused automated result: 10 tests passed with 75 assertions across generation validation, credit idempotency, and Lyria provider parsing.
- Fake-provider full lifecycle: job done, usage rows 1, ready media assets 1, debit transactions 1; synthetic records and file cleaned.
- Real staging lifecycle: one neutral synthetic request reserved 10 credits and the staging worker attempted once; Lyria returned `no_audio`; job/clip failed safely, reservation released, balance restored, debit 0, media 0. No retry or second real provider call was made.
- Result: database defect PASS/CLOSED; final real staging smoke FAIL at provider no-audio result.
- Production and legacy `shrang_staging` were untouched.

## 2026-08-21 — Gate 3 Dry-Run Reconciliation Evidence

- Application commit: `b02338c`.
- Focused automated result: PASS — 3 tests, 101 assertions.
- Coverage: pending/processing/no media; pending/failed; pending/draft; running reel/ready/durable media; running reel/no output; held, released, committed/debited, billing-risk, inconsistent, unresolved, and orphan evidence.
- Zero-write proof: SQL listener observed no mutating statement during the command; before/after snapshots matched for users, clips, generation jobs, media assets, reservations, credit transactions, and payment orders; media-file listing matched; queue fake recorded no dispatch.
- Real staging-schema exercise: PASS — 9 synthetic jobs in `shrang_stage2`, command exit 0, all six classifications present, zero mutating statements, unchanged synthetic state hash, zero provider calls, and transaction rollback.
- Repository-wide suite: 40 tests passed; the existing SQLite harness remained non-green with one homepage assertion failure caused by absent schema and seven payment-suite errors caused by a MySQL-only `ALTER TABLE ... MODIFY` migration. These failures are outside this change; the focused Gate 3 suite is green.
- Boundary: no real stale staging record or live record was inspected or changed; no migration, retry, dispatch, Redis operation, credit/payment action, media deletion, or provider call occurred.

## 2026-08-24 — Pashto Pronunciation Knowledge Base Evidence

- Application commits: `6f756c5`, `db4639f`.
- Focused pronunciation/admin/generation/prompt suite: PASS — 38 tests, 169 assertions.
- Full isolated suite: PASS — 131 tests, 662 assertions, with explicit temporary config/routes/events/services/packages caches, SQLite `:memory:`, array cache/session, sync queue, local filesystem, and null logging.
- STAGING migration: `2026_08_24_010000_add_governance_to_language_hints` applied as batch 6. Post-migration invariant: 10 Pashto rules retained, 0 approved, 10 review-required, 0 replacements, 0 sources.
- Recovery evidence: standard dump attempts failed because `.env` credentials differed from cached runtime credentials; no secret was printed. A Laravel-runtime row snapshot was created instead: 8,942 bytes, mode 0600, under `/tmp`; rollback migration plus this snapshot is the scoped recovery path.
- Rollback-only STAGING synthetic lifecycle: PASS — draft ignored, approved matching rule applied, provider guidance separate, unrelated text ignored, inactive ignored, review-reset ignored, manual mode preserved original, and fixture count restored.
- Activation: route and Blade caches rebuilt; 10 admin Language Hints routes registered; staging queue restart signal broadcast. No generation dispatch, provider call, credit/payment action, or LIVE access occurred.

## 2026-08-27 — Simple Pronunciation Workflow and LIVE Validation

- Exact tested application commit: `403876a8a26c1d360fc48a016ca513c3628190ae`, developed in an ephemeral worktree from LIVE `0d13e154fd41aa0b89b6cf9c15e10cba3afa9472`.
- Focused isolated suite: PASS — 44 tests, 207 assertions. Full isolated suite: PASS — 133 tests, 676 assertions. SQLite `:memory:`, temporary caches, array cache/session, sync queue, isolated filesystem, and no provider/payment calls were used.
- Coverage includes immediate manual-hint reuse, optional source, inactive/edit behavior, duplicate prevention, existing `لمر` reuse, final-r guidance, empty Singing Version, unchanged originals, non-Pashto bypass, read-only preview, and retained audit metadata.
- LIVE backup: `/home/shrang/backups/shrang_live_pre_simple_pronunciation_20260827T002650Z.sql`, 320,982,024 bytes, mode 0600, clean completion. No migration was required.
- LIVE read-only preparation and authenticated HTTPS admin GET: PASS. Real Lyria calls: 0.

## 2026-08-27 — LIVE Private-Media Ownership Repair Evidence

- Runtime identity: cPanel PHP-FPM pool `shrang.com` user/group `shrang:shrang`; `shrang-worker.service` user/group `shrang:shrang`; application tree owner/group `shrang:shrang`.
- Pre-fix: required parent plus 5 private-tree directories were `root:root` 0700; all 109 private files were `root:root` 0600. The newest affected file dated to the root-run Aug-24 migration; a newer normal application-created public file was `shrang:shrang`, proving an operational artifact rather than application generation behavior.
- Restricted rollback manifest: `/home/shrang/backups/shrang_private_media_permissions_pre_fix_20260827T040500Z.manifest`, mode 0600, non-zero, containing ownership/mode and per-file checksum evidence.
- Correction: ownership only changed to `shrang:shrang`; 5/5 directories and 109/109 files correct; parent correct; directory/file modes remain 0700/0600; every media checksum unchanged.
- Real HTTPS: Studio 200; owner private MP3 GET 200 (`audio/mpeg`, non-zero); Range 206 with `bytes 0-1023/...`; allowed attachment download 200; private cache policy `private, no-store, no-cache, must-revalidate`; guest media 404; private player 404.
- No database row, media byte, provider, queue, credit, payment, configuration, cache, or service change occurred.

## 2026-08-27 — ADMIN-1 isolated and LIVE evidence

- Exact isolated application commit: `7ab5790`; SQLite `:memory:`, temporary Laravel caches, array cache/session, sync queue, isolated filesystem, null logging.
- Focused ADMIN-1 suite: PASS — 5 tests / 72 assertions. Broader affected Admin/Dashboard/Language Hints suite: PASS — 17 tests / 160 assertions.
- Navigation: all 11 existing sidebar destinations present exactly once; eight approved groups and three approved renames rendered; non-admin access remained forbidden.
- Dashboard: existing totals preserved; Ready/Failed/Processing, bounded recent failures, Lyria last success, seven-day provider errors/429 evidence, and explicit manual-review/disputed payment count verified. Missing evidence renders honest zero/unavailable state; raw error/provider/private content is not bound.
- Performance: current LIVE baseline 7 controller queries; ADMIN-1 isolated and LIVE 7 queries. Clip/user/payment populations are aggregate-only; recent failures hydrate at most 5 GenerationJob rows; no N+1 or large hydration introduced.
- LIVE protected table counts matched before/after validation; mutating queries, provider calls, queue dispatches, financial changes, and media changes were zero.

## 2026-08-27 — ADMIN-2 isolated and LIVE evidence

- Exact isolated application commit: `56c4897`; SQLite `:memory:`, temporary Laravel caches, array cache/session, sync queue, isolated filesystem, null logging.
- Focused Admin Clips suite: PASS — 5 tests / 80 assertions. Broader affected Admin/Dashboard/Language Hints suite: PASS — 22 tests / 242 assertions.
- Route/auth/safety: exactly one GET/HEAD `admin.clips.index` route; admin allowed, non-admin forbidden; no clip mutation route or destructive control added.
- Data/filter/link evidence: title and user/email search; allowlisted status, visibility, and Song/Bed filters; 30-row pagination with retained query string; eager User/ready-primary MediaAsset/latest GenerationJob evidence; owner-policy Studio links, public-Ready Player links, and Jobs/User links verified.
- Performance: 5 queries for both 5-row and 105-row isolated populations and 5 queries for a 30-row LIVE page; zero per-row AI Usage, credit, billing, or failure-presenter queries. Failure reason was deliberately deferred.
- LIVE page total was 492 clips in the approved Ready/Failed/Processing states; media readiness agreed with an independent aggregate read; protected table counts and mutating-query count remained unchanged/zero.

## 2026-09-05 — Gate 0D v3.1 adoption / superseding current status

Source: owner’s Gate 0D instruction and unchanged owner V3_1_DRAFT recording Gate 0C on 2026-09-04; v3.0 adoption HEAD `157274047e906ab4b892390eb273da5762834e2d`. No Gate 0C LIVE inspection was repeated. Snapshot counts are historical inspection facts, not current live counts. Unknown cost, HTTP-500 attribution, effective server policy and possible lyrics publication exposure remain unknown/unproven where stated.

Canonical authority: [v3.1](../SHRANG_DEVELOPMENT_CONSTITUTION_V3_1.md). [Preservation audit](../GATE_0D_V3_1_PRESERVATION_AUDIT.md) records all 75 original IDs/texts, 92 final IDs and every draft mapping/correction. Prior entries below/above remain unchanged; this newer dated entry supersedes only current-status conclusions.

Gate 0: **CLOSED WITH EVIDENCE** in this atomic commit; G0-01–G0-04 **DONE / PROTECTED**. Gates 1–9: **OPEN**. Final Product Owner Acceptance: **NOT RECORDED**. Admin Improvement: **COMPLETE / OWNER ACCEPTED / DONE / PROTECTED**, reopened **NO**, including ADMIN-3, ADMIN-4, ADMIN-5, ADMIN-FIN, ADMIN-MOD, ADMIN-FINAL, email verification, finance/refund/package protections and moderation/reporting. Prior completed corrections and Bed Music remain protected. Correction 1A acceptance remains OPEN; Correction 1B NOT STARTED.

No application code/tests, DB writes, LIVE data changes, provider/Stripe calls, migrations, cleanup, queue/worker/cache/scheduler/server changes. Validation is governance-only. Source keys: S0: v3.0, 2026-09-04; S1: owner Gate 0C record, 2026-09-04; S2: Gate 0D owner instruction, 2026-09-05. Closure commit denotes this atomic Gate 0D commit; unfinished-item closure remains NOT RECORDED.

Application tests: NOT RUN (explicitly prohibited). Prior 279/280 QA result is not a zero-failure closure. Document validation checks every original requirement text, every mapped draft row, all 92 issue records in main/Product/Defect, original register prefix preservation, unchanged v3.0/draft bytes and governance-only diff.

| ID | Gate | Priority | Status | Factual problem / evidence detail | Required action / preserved requirement | Source | Owner decision | Closure evidence / commit |
|---|---:|---|---|---|---|---|---|---|
| G0-01 | 0 | Critical | DONE / PROTECTED | 2026-09-04 superseding entries at 157274047e906ab4b892390eb273da5762834e2d preserve the earlier QA evidence and supersede readiness; reaffirmed by this packet. | Supersede premature Gate/Final-QA conclusions append-only. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | This atomic Gate 0D commit; see closure packet |
| G0-02 | 0 | High | DONE / PROTECTED | Canonical v3.1, GOVERNANCE_INDEX and AGENTS adopted in this atomic Gate 0D commit; v3.0 and both drafts preserved. | Adopt this corrected canonical v3 and update governance authority references. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | This atomic Gate 0D commit; see closure packet |
| G0-03 | 0 | High | DONE / PROTECTED | Owner confirms Gate 0C factual LIVE baseline COMPLETE; September 4 owner draft sections 6, 9 and 15 preserve findings and unknowns. Starting Git baseline rechecked in Gate 0D; no new LIVE inspection. | Separately verify a current factual baseline: HEAD, schema/counts, settings, provider registry, services, and open corrections. Governance adoption does not authorize LIVE reads. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | This atomic Gate 0D commit; see closure packet |
| G0-04 | 0 | High | DONE / PROTECTED | All 75 v3.0 requirements retain original IDs/text; all draft rows mapped; all 92 final persistent IDs have main-document and register records. Original v1.0 Gate requirements at f32c217 checked against retained Gate requirements/protected scope. | Produce complete v1.0-to-v3 requirement traceability across all living registers. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | This atomic Gate 0D commit; see closure packet |
| G1-01 | 1 | Critical | OPEN | Prove login throttling and active/banned enforcement across password login, Google login and active sessions. Login throttling is factually absent on the current login path. | Prove login throttling and active/banned enforcement across password login, Google login, and active sessions. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G1-02 | 1 | High | OPEN | Complete or prove Google provider identity storage and safe account-linking policy. Google authentication has no stored provider ID and uses email-based linking; formal safe-linking policy is absent. | Complete or prove Google provider identity storage and safe account-linking policy. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G1-03 | 1 | Critical | OPEN | Complete account deletion semantics, including physical media and privacy-safe handling of related records/evidence. | Complete account-deletion semantics, physical media cleanup, and privacy-safe retention of financial/audit evidence. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G1-04 | 1 | High | OPEN | Formalize Laravel runtime ownership/permission deployment standard and verify request/worker write paths under real runtime identities. Gate 0C media_temp runtime mismatch is also tracked in G4-11; earlier bounded ownership repairs remain protected. | Formalize Laravel request/worker runtime identities, ownership/permissions, and every required write path. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G1-05 | 1 | High | OPEN | Secure-session cookie is not explicitly true and no dedicated TrustProxies configuration was found; verify production proxy/cookie safety. | Prove secure-cookie, trusted-proxy, HTTPS, and session/cookie runtime configuration. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G1-06 | 1 | High | OPEN | Verify safety of any currently enabled upload path (type/MIME/size/storage/authorization/moderation); keep unapproved audio/browser recording disabled. | Classify every enabled upload path for type, MIME, size, storage, authorization, moderation, and failure safety. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G1-07 | 1 | High | OPEN | Review server access hardening after repeated failed root SSH login attempts: root policy, key-based access, firewall/cPHulk/fail2ban-equivalent controls, logging. Fail2ban unit is installed/enabled but inactive; effective SSH/root/password policy remains UNKNOWN pending separately authorized server inspection. | Record operational server-access evidence—root policy, key access, firewall/cPHulk/fail2ban-equivalent controls, and logging—without assuming present configuration. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G1-08 | 1 | High | OPEN | Original requirement remains unclosed; no later closure evidence is recorded. | Re-prove production debug disabled, sanitized error/log handling, secret non-disclosure, active webhook enforcement, private-storage policy, and upload-safety requirements before Gate closure; preserve already completed safeguards rather than rebuilding them. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G1-09 | 1 | Critical | VERIFY | Player lyric rendering and OG description may not honor `lyrics_public`; treat as a high-priority privacy/publication verification, not a proven leak until tested. | Verify the recorded finding and resolve safely in its assigned Gate; supply closure evidence before closure. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G2-01 | 2 | High | OPEN | Both `/credits/buy` and `/credits/checkout` remain executable purchase paths and require later unified payment-flow reconciliation. | Reconcile current `/credits/checkout` and `/credits/buy` behavior with the original unified Stripe/payment-flow requirement; consolidate or obtain an explicit amendment. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G2-02 | 2 | Critical | OPEN | Record trustworthy provider cost/estimate metadata per call where available; Admin currently shows 'Not recorded'. All 273 AI usage rows lack provider cost; the current $50 daily spend cap therefore records spend as zero and is not effectively protecting actual provider spend. | Record trustworthy provider cost/estimate metadata per call; unknown remains Not recorded/Unknown. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G2-03 | 2 | High | OPEN | Verify spend caps/daily cost controls and repeated-click protection across all paid entry points. Gate 0C: the recorded $50 daily spend cap is ineffective for actual provider spend while provider cost is NULL in all 273 usage rows; unknown cost is not zero actual spend. | Prove spend caps remain effective when cost metadata is unavailable; cover user, daily, global, and provider controls as required. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G2-04 | 2 | Critical | OPEN | Complete provider quota/capacity/concurrency/rate-limit controls and operational thresholds; do not invent external quota values. | Establish evidence-based provider quota, capacity, concurrency, 429, and operational thresholds without inventing external values. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G2-05 | 2 | High | OPEN | Produce one formal closure matrix proving reserve -> generate -> durable output -> charge/release for Song, Bed, Cover, Reel, Upload and Regeneration. | Produce one reserve → generate → durable output → charge/release matrix for Song, Bed, Cover, Reel, Upload if enabled, and regeneration. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G2-06 | 2 | High | OPEN | Original requirement remains unclosed; no later closure evidence is recorded. | Prove repeated-click/idempotency protection across every paid entry point. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G2-07 | 2 | High | OPEN | Original requirement remains unclosed; no later closure evidence is recorded. | Record the owner-approved timezone for time-based caps. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G2-08 | 2 | High | OPEN | Define/automate safe lifecycle for future abandoned/expired pending payment orders; the 10 historical unpaid rows are maintenance only. | Define safe automated lifecycle for future abandoned/expired payment orders; historical unpaid rows remain protected evidence pending separate cleanup authority. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G2-09 | 2 | High | OPEN | Stripe webhook lifecycle/monitoring needs interpretation: verified received rows exist without complete processed-state monitoring; do not infer payment loss from aggregate state alone. | Provide payment/webhook/refund/dispute monitoring and actionable alarms. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G3-01 | 3 | Critical | OPEN | Automatic stale-job/processing-clip reconciliation at scale: scheduled, Redis-aware, bounded/indexed, type-aware, idempotent, no manual per-user cleanup. | Implement scheduled, Redis-aware, bounded/indexed, type-aware, idempotent automatic stale-job and processing-clip reconciliation; no manual per-user cleanup architecture. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G3-02 | 3 | Critical | OPEN | Resolve original typed Retry requirement: implement safe type-aware retry preserving original parameters/billing, or record explicit owner amendment that Retry remains unavailable. | Implement safe typed Retry preserving original parameters, type, billing, and idempotency, or obtain explicit OWNER-AMENDED status. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G3-03 | 3 | Critical | OPEN | Queue/worker/scheduler monitoring and alarms from real Redis/backend state, including stale reconciliation and failed-job attention. Gate 0C: actionable stale/queue alarms absent. | Monitor and alarm on Redis, queues, workers, scheduler, stale jobs, and failed jobs using real backend evidence. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G3-04 | 3 | High | OPEN | Ensure truthful user-visible job states across pending, processing, ready, failed, retrying/canceled if supported, and stale. | Define cancellation/recovery policy and truthful user-visible pending, processing, ready, failed, stale, retrying, or canceled states where supported. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G3-05 | 3 | High | OPEN | Original requirement remains unclosed; no later closure evidence is recorded. | Define failed-job retention, correlation, sanitized evidence, and attention policy. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G3-06 | 3 | High | OPEN | Prove queue/stale monitoring queries and cleanup batches remain scalable for very large user/job volumes (target thinking: 300,000 users). | Prove reconciliation and monitoring scale through bounded queries/batches for large user/job populations. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G3-07 | 3 | High | OPEN | Gate 0C: exactly 3 pending Song jobs + 3 processing Clips at inspection; HTTP-500 attribution UNKNOWN. This supersedes the historical NEEDS FACTUAL VALIDATION count wording and does not establish causation. Resolve through general automatic reconciliation only. | Prior owner/audit evidence reported three 500-created pending Song jobs with processing Clips. Treat the count and current state as **NEEDS FACTUAL VALIDATION**; after scalable automation exists, reconcile verified records through that mechanism rather than special-casing users. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G3-08 | 3 | Critical | OPEN | Existing `generation:monitor-stale` reports/logs attention/stale candidates but performs no automatic job/Clip reconciliation and no reservation release. | Verify the recorded finding and resolve safely in its assigned Gate; supply closure evidence before closure. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G3-09 | 3 | Critical | OPEN | Stale monitoring is not Redis-aware, loads active jobs with unbounded `get()`, is not batched/indexed for scale, and is not proven safe for very large usage. | Verify the recorded finding and resolve safely in its assigned Gate; supply closure evidence before closure. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G4-01 | 4 | Critical | OPEN | Run dry-run media reconciliation for orphan, superseded, dangling and database-missing files before any deletion. | Dry-run reconcile orphan, superseded, dangling, database-missing, and account-deletion media before deletion. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G4-02 | 4 | High | OPEN | Define retention policy for retired/superseded audio, covers and reels; coordinate with previous-audio version feature before deleting retained audio. | Decide retention for retired/superseded audio, covers, reels, logs, and provider metadata; coordinate audio retention with Correction 1B. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G4-03 | 4 | Critical | OPEN | Integrate account deletion with physical media cleanup while preserving required financial/audit evidence. | Integrate account deletion with physical media cleanup while preserving required financial/audit evidence. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G4-04 | 4 | High | OPEN | Verify storage write/durable output before DB success and credit charge for every generated/uploaded asset type. | Prove durable storage before ready/success and charge for every generated or enabled uploaded asset. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G4-05 | 4 | High | OPEN | Revalidate public/private transitions and old-URL revocation for all asset types, downloads and embeds. | Revalidate public/private transitions and old-URL revocation across playback, downloads, shares, and embeds. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G4-06 | 4 | High | OPEN | Decide disposition of incident-era durable media/partial-evidence files that were intentionally not reattached. | Decide incident-era durable or partial-evidence media disposition without inferred deletion. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G4-07 | 4 | High | OPEN | Implement bounded cleanup/retention operations with dry-run, counts, rollback evidence and no broad destructive scan. | Implement bounded cleanup/reconciliation with dry-run counts, exact targets, recovery/rollback evidence, and no broad scan. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G4-08 | 4 | High | OPEN | Original requirement remains unclosed; no later closure evidence is recorded. | Verify application/runtime storage mappings for every asset type. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G4-09 | 4 | High | OPEN | Original requirement remains unclosed; no later closure evidence is recorded. | Decide object-storage/CDN strategy and timing for scale; mark unknown facts OPEN. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G4-10 | 4 | Critical | OPEN | Read-only media audit found 3 database rows missing files, 24 managed files without database rows, and 1 privacy/storage mismatch. | Verify the recorded finding and resolve safely in its assigned Gate; supply closure evidence before closure. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G4-11 | 4 | Critical | OPEN | `storage/app/media/temp` is root:root mode 0700 while request/worker runtime identity is shrang:shrang. | Verify the recorded finding and resolve safely in its assigned Gate; supply closure evidence before closure. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G4-12 | 4 | Critical | OPEN | `public/storage` points to the historical staging storage path and requires dedicated safe validation/correction. | Verify the recorded finding and resolve safely in its assigned Gate; supply closure evidence before closure. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G4-13 | 4 | High | OPEN | `storage/app/public` and main public subdirectories are owned by nobody:nobody rather than the documented runtime identity; validate before correction. | Verify the recorded finding and resolve safely in its assigned Gate; supply closure evidence before closure. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G5-01 | 5 | High | OPEN | Original requirement remains unclosed; no later closure evidence is recorded. | Record each post-Final-QA owner correction as a separate package with exact commit, scope, tests, deployment, and acceptance state; do not bundle unrelated fixes under one label. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G5-02 | 5 | Critical | OPEN | Finish owner acceptance of Correction 1A across Song and Bed: pre-form credit guidance, no 500, real Get More Credits flow, sufficient-credit form entry, regeneration success/failure notices. | Obtain owner real-browser acceptance for current Correction 1A at `9cece45`: the existing Create handler calls the existing credit dialog for insufficient Song/Bed while sufficient users enter existing forms. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G5-03 | 5 | High | OPEN | Correction 1B: expose already-retained previous audio versions for owner preview and safe selection; keep exactly one primary, no regeneration charge for selecting an existing version. | Correction 1B—previous retained audio preview and safe selection—is **NOT STARTED**. Preserve one primary asset and do not charge regeneration credits for selecting an existing version. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G5-04 | 5 | High | OPEN | Formal acceptance matrix for result guidance, Studio media protection during regeneration, My Clips audio/cover/reel/public state accuracy, download/share availability. | Complete the Song/Bed/Cover/Reel/Studio/My Clips/Player matrix for sufficient/insufficient credits, success, failure, stale state, media protection, download/share, visibility, and result guidance. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G5-05 | 5 | High | OPEN | Complete user-facing provider outage, quota/capacity, insufficient-credit, failed and stale-state messages across Create/Studio/My Clips/Player. | Complete truthful user-facing failed, stale, quota, and capacity presentation. Gate 8 owns provider-wide outage/status and receipt completion; Gate 5 consumes that behavior. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G5-06 | 5 | High | OPEN | Repeat one owner end-to-end walkthrough only after all Gate-5 corrections are complete; record acceptance evidence. | Perform and record the final Gate-5 owner walkthrough only after all Gate-5 corrections close. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G6-01 | 6 | High | OPEN | Owner decision/amendment: original requirement says audited hide/restore/delete; current moderation intentionally has hide/restore but no Admin hard-delete. Record the final release rule explicitly. | Implement original audited delete behavior or record an explicit OWNER-AMENDED hide/restore-only release policy. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G6-02 | 6 | Medium | OPEN | Protect completed reporting queue, duplicate protection, throttling, hide/restore and moderator evidence; do not rebuild. | Verify blocked/hidden content is excluded from Discover and all public delivery/share surfaces. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G6-03 | 6 | High | OPEN | Original requirement remains unclosed; no later closure evidence is recorded. | Verify and record the public self-publishing limitation/policy until moderation requirements are satisfied. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G6-04 | 6 | Decision | OPEN | Prompt-abuse/banned-word filtering is a PENDING OWNER DECISION unless governing source evidence proves it is a current-release requirement. Do not invent the requirement. | Prompt-abuse/banned-word filtering is **PENDING OWNER DECISION** as a possible current-release requirement. It is not classified as an original v1.0 requirement without source evidence. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G7-01 | 7 | Critical | OPEN | Build/complete one Laravel localization architecture for the app; move hard-coded user-facing strings into translation files instead of page-by-page duplication. Gate 0C: hard-coded strings remain. | Complete one Laravel localization architecture and extract hard-coded user-facing strings. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G7-02 | 7 | Critical | OPEN | Owner decision: exact launch interface locales. At minimum complete all currently exposed locales; never show a locale selector for an incomplete translation. | Obtain owner decision on launch interface locales; complete every exposed locale and never offer an incomplete selector choice. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G7-03 | 7 | Critical | OPEN | Public Urdu, Arabic and Hindi interface selections currently fall back to English because the actual interface allowlist is only en/ps/fa. | Correct the current mismatch where public selectors expose languages beyond proven `en`/`ps`/`fa` interface support and some selections fall back to English. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G7-04 | 7 | Critical | OPEN | Complete full app translation for launch locales across Home, Create, Song/Bed forms, Studio, My Clips, Player, Discover, Credits/Pricing, Account/Auth, verification/reset, Support/FAQ, system notices, errors and dialogs. | Translate Home, Create/Song/Bed, Studio, My Clips, Player, Discover, Credits/Pricing, Account/Auth, verification/reset, Support/FAQ, notices, errors, dialogs, and approved legal-page surfaces. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G7-05 | 7 | High | OPEN | Keep interface locale separate from content-generation language; preserve Pashto, Dari Afghanistan and Farsi Iran as distinct generation choices. | Keep interface locale separate from generation language and preserve distinct Pashto, Dari Afghanistan, and Farsi Iran generation choices. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G7-06 | 7 | Critical | OPEN | Localize transactional emails and ensure RTL email rendering for supported RTL interface locales. Transactional email templates/classes are currently English/hard-coded and are not localized. | Localize transactional emails and validate RTL email rendering. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G7-07 | 7 | Critical | OPEN | RTL acceptance matrix across Create, Studio, My Clips, Player, Discover, emails, notices/dialogs, Admin content/messages and reel overlays. Gate 0C: full RTL acceptance matrix absent. | Complete RTL acceptance across pages, dialogs, errors, emails, Admin content/messages, and Reel/title/lyric overlays. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G7-08 | 7 | High | OPEN | Reel/title/lyric overlays must use proper RTL shaping/rendering; do not rely on broken direct FFmpeg text for Pashto/Dari/Urdu. | Use proper RTL shaping/rendering for overlays; do not rely on broken direct FFmpeg text rendering. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G7-09 | 7 | High | OPEN | Audit legacy locale codes/selectors (fa, fa_af, fa_ir and any Urdu/Arabic/Hindi interface options) and either complete or remove them from public interface choices. | Reconcile legacy `fa`, `fa_af`, and `fa_ir` codes and any Urdu/Arabic/Hindi interface choices. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G7-10 | 7 | High | OPEN | Pashto pronunciation/dictionary remains an active quality package; define the final owner-approved provenance/dialect/native-review rule or formally amend the older requirement. | Protect the simplified pronunciation workflow: manual Admin save is owner approval and source/dialect are optional in normal workflow. Formally record the departure from older provenance/native-review wording as OWNER-AMENDED before Gate closure. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G7-11 | 7 | High | OPEN | Original requirement remains unclosed; no later closure evidence is recorded. | Continue Pashto pronunciation/dictionary refinement as active quality work without rewriting canonical original lyrics. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G8-01 | 8 | High | OPEN | Provider outage/status notices driven by truthful internal/provider evidence; no invented health or quota meters. | Complete truthful provider outage/status notices driven by verified evidence; do not invent health, quota, or availability. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G8-02 | 8 | High | OPEN | Generation receipt/history showing credits reserved/charged/released and safe provider/model metadata after telemetry is trustworthy. | Complete generation receipts/history for credits reserved, charged, or released plus safe provider/model metadata after telemetry is trustworthy. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G8-03 | 8 | Medium | OPEN | Verify whether existing Studio/media cards satisfy the original unified media/dashboard requirement; improve existing structure only if incomplete. | Verify whether existing Studio/media cards satisfy the original unified media/dashboard requirement; improve existing structure only if evidence shows a gap. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G8-04 | 8 | High | OPEN | Original requirement remains unclosed; no later closure evidence is recorded. | Complete My Clips search and selectable sorting while protecting existing filters and pagination. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G8-05 | 8 | Decision | OPEN | Reel thumbnail extraction is not implemented; current Player OG uses cover art. Classify whether a separate Reel-thumbnail requirement is needed for the current release. | Classify and complete or explicitly amend the original Reel-thumbnail requirement. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G8-06 | 8 | Decision | OPEN | Explicitly owner-amend/postpone user audio upload activation and browser recording until safety/storage/credit/moderation dependencies are ready. | Obtain explicit owner amendments if user audio upload and browser recording remain disabled/outside the current release. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G8-07 | 8 | Decision | OPEN | Explicitly keep subscriptions, automatic provider failover, longer/high-volume generation, public API/mobile clients, automated social publishing, and premium/full AI video out of the current release unless owner reopens them. | Record PENDING owner decisions for subscriptions, automatic provider failover, longer/high-volume generation, public API/mobile clients, automated social publishing, and premium/full AI video. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G8-08 | 8 | High | OPEN | Current default cover-provider label says Stability while active cover engine is Gemini 3.1; reconcile provider registry/config labeling without inventing runtime facts. | Verify the recorded finding and resolve safely in its assigned Gate; supply closure evidence before closure. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G9-01 | 9 | Critical | OPEN | Required automated regression suite must finish with zero required failures; fix the obsolete Retry wording assertion instead of shipping a known red test. | Required automated regression must finish with zero required failures; correct the prior obsolete Retry wording assertion. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G9-02 | 9 | Critical | OPEN | Add/define browser-level interaction coverage for critical JS flows and runtime-user permission smoke; owner testing found defects markup-only tests missed. Gate 0C: browser interaction coverage gap remains. | Add browser-level coverage for critical JavaScript interactions and runtime-user permission smoke/coverage. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G9-03 | 9 | Critical | OPEN | Run final end-to-end automated + manual matrix only after Gates 0-8 close; previous Final-QA closure is superseded by later owner-discovered defects. | Run the final automated/manual matrix only after Gates 0–8 close; later owner defects supersede the earlier current-readiness conclusion. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G9-04 | 9 | High | OPEN | Dedicated SEO closure: titles, descriptions, canonicals, robots, sitemap, index/noindex, duplicate/stale URLs, OG/Twitter previews, public/private/moderated clip behavior. Gate 0C: SEO/publication gaps remain; possible lyrics_public behavior is VERIFY under G1-09, not a proven leak. | Audit titles, descriptions, canonicals, robots, sitemap, index/noindex, duplicate/stale URLs, OG/Twitter metadata, and public/private/moderated clip behavior. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G9-05 | 9 | High | OPEN | Final responsive/mobile/desktop usability pass on real browser widths, including RTL and primary actions; avoid aesthetic redesign. | Complete real-browser responsive/mobile/desktop and RTL acceptance for primary actions. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G9-06 | 9 | Critical | OPEN | Complete deployment/rollback runbook: preflight, migration review, cache plan, runtime ownership, queue restart rule, scheduler, storage mapping, health checks and rollback steps. Gate 0C: complete deployment/rollback runbook missing. | Complete deployment/rollback runbook covering preflight, migration review, cache plan, runtime ownership, worker-restart rule, scheduler, storage mapping, health checks, and rollback. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G9-07 | 9 | Critical | OPEN | Final operational monitoring/alarm closure: backup failure, worker/Redis, stale jobs, failed jobs, provider 429/quota, disk/storage, database, scheduler. | Close monitoring/alarms for backup, payment/webhooks, workers, Redis, queues, stale/failed jobs, provider 429/quota/capacity, disk/storage, database, and scheduler. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G9-08 | 9 | High | OPEN | Final verified backup/PITR restoration test and explicit owner decision on off-server backup layer. | Prove storage mappings and complete final backup/PITR restoration evidence; obtain owner decision on off-server backup. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G9-09 | 9 | High | OPEN | Final real transactional-email acceptance for verification/reset and any launch-critical email after localization changes. | Complete final real transactional-email acceptance after localization changes. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G9-10 | 9 | Critical | OPEN | Final owner product acceptance only after every Gate requirement is DONE or explicitly OWNER-AMENDED for the current release and registers are committed. | Record final owner product acceptance only after every requirement is DONE or OWNER-AMENDED and closure registers are committed. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G9-11 | 9 | Critical | OPEN | Actionable alarms are largely absent for worker/Redis, stale/failed jobs, provider limits/outages, payment/webhooks, disk/storage, database and scheduler. | Verify the recorded finding and resolve safely in its assigned Gate; supply closure evidence before closure. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G9-12 | 9 | High | OPEN | Authenticated `/dashboard` route is declared twice; record and correct later as a bounded route-quality issue. | Verify the recorded finding and resolve safely in its assigned Gate; supply closure evidence before closure. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G9-13 | 9 | High | OPEN | Current backup/restore is healthy, but the latest verified manifest recorded an earlier Git HEAD than the current app HEAD; final launch backup evidence must be refreshed at closure time. Final backup evidence must correspond to the final launch HEAD; this governance commit does not refresh backup evidence. | Verify the recorded finding and resolve safely in its assigned Gate; supply closure evidence before closure. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| M-01 | 2 | Maintenance | POSTPONE | Historical 10 unpaid/expired Pending payment rows: Historical cleanup only; Stripe proved no money received. Do not treat as customer-money blocker. | Retain separate bounded maintenance/decision scope; no cleanup or expansion authorization. | S1 + preserved register history | PENDING if action/policy needed; no new owner decision | NOT RECORDED |
| M-02 | 4 | Maintenance | POSTPONE | Historical sensitive logs/provider-response retention: Unsafe new writes were prevented; historical cleanup/retention architecture remains a separate bounded maintenance package. | Retain separate bounded maintenance/decision scope; no cleanup or expansion authorization. | S1 + preserved register history | PENDING if action/policy needed; no new owner decision | NOT RECORDED |
| M-03 | 2 | Maintenance | POSTPONE | Partial refunds: Postponed until explicit proportional-credit policy exists. | Retain separate bounded maintenance/decision scope; no cleanup or expansion authorization. | S1 + preserved register history | PENDING if action/policy needed; no new owner decision | NOT RECORDED |
| M-04 | 9 | Maintenance | POSTPONE | Off-server backup layer: Separate owner decision; local verified backup/PITR is protected. | Retain separate bounded maintenance/decision scope; no cleanup or expansion authorization. | S1 + preserved register history | PENDING if action/policy needed; no new owner decision | NOT RECORDED |
| M-05 | 2 | Maintenance | POSTPONE | Provider-preview maturity / future provider modes: Do not expand without owner approval and provider registry evidence. | Retain separate bounded maintenance/decision scope; no cleanup or expansion authorization. | S1 + preserved register history | PENDING if action/policy needed; no new owner decision | NOT RECORDED |
| M-06 | 7 | Maintenance | POSTPONE | Ongoing Pashto pronunciation refinement: Continue after Gate-7 structural localization/RTL work; not a substitute for translation closure. | Retain separate bounded maintenance/decision scope; no cleanup or expansion authorization. | S1 + preserved register history | PENDING if action/policy needed; no new owner decision | NOT RECORDED |

Next: G1-RO-01 — read-only privacy/account/runtime verification: lyrics_public in Player visible lyrics and OG/meta description; login throttling; Google provider-ID/safe-linking structure; session/cookie/HTTPS/trusted-proxy safety; runtime ownership/write paths and effective server-security evidence. NOT STARTED; requires its own bounded read-only execution package. No Gate-1 verification occurs in Gate 0D.

Whitespace review: the unchanged owner draft retains exactly three intentional Markdown hard-break lines (4–6). Default Git whitespace check reports those source-preservation exceptions; authored files pass. No draft whitespace was rewritten.


## 2026-09-05 — G1-FIX-01 isolated privacy regression evidence

G1-09 progression: historical VERIFY → G1-RO-01 VERIFIED DEFECT → G1-FIX-01 DONE / PROTECTED. Closure commit: this atomic G1-FIX-01 commit, based on `6b1dbaddb4c2e78d2de19392b422bd74c15c85a3`; canonical v3.1 section 18 describes scope and evidence limits. Earlier evidence remains unchanged.

- New `tests/Feature/Media/PublicLyricsPrivacyTest.php`: **8 tests / 92 assertions passed**. Hidden lyrics absent from complete Player, Discover and home HTML, including title/alt/share labels and OG/Twitter metadata; explicit/blank titles; no-audio case; opt-in lyrics; public playback; private/moderated exclusion and sitemap; owner Studio/My Clips; owner-only status JSON.
- Selected suite: PublicLyricsPrivacyTest + MediaDeliveryAuthorizationTest + MediaPrivacyDownloadTest + ModerationWorkflowTest: **33 tests / 253 assertions passed**, zero failures/errors.
- `php vendor/bin/pint --test app/Models/Clip.php tests/Feature/Media/PublicLyricsPrivacyTest.php`: passed.
- Pre-fix regression attempt reproduced four privacy failures. Two fixture errors were corrected by explicitly setting synthetic users active; no application auth changes.
- Isolation: `/tmp/shrang-g1-fix-01`, copied dependencies only, no .env/config cache from LIVE. `env -i`, APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, DB_URL empty, APP_CONFIG_CACHE=/tmp/shrang-phpunit-config-cache-disabled.php (nonexistent), synthetic APP_KEY, array session/cache/mail, temporary isolated media disks. Existing central bootstrap/application/connection safety guards enforced; new suite calls assertIsolatedTestDatabase, prohibits stray HTTP and fakes queues. No provider/Stripe credentials or LIVE DB access.
- No application code outside Clip/public templates changed. No billing/jobs/providers/media-storage/Admin changes, migrations, real-content reads/writes, queue/worker/cache/server operations or ownership changes. Test cache/view files are confined to isolation.
- G1-10 is **High / OPEN / UNFINISHED**, recorded in canonical v3.1 and Product/Defect registers from G1-RO-01 profile-email inspection. No G1-10 implementation or regression closure is claimed.

Gate 1 remains OPEN; G1-01–G1-08 unchanged/OPEN, Admin protected, final product owner acceptance NOT RECORDED. Full product QA and external social-cache invalidation are not claimed. Next recommendation only: G1-01 / G1-FIX-02; NOT STARTED.


## 2026-09-05 — G1-FIX-02 password throttling and account-status regressions

G1-01 password portion proved; full issue **PARTIAL / OPEN**. Exact tests: `tests/Feature/Auth/PasswordLoginThrottlingTest.php` 8 tests / 224 assertions PASS; `tests/Feature/Auth` 32 tests / 449 assertions PASS, zero failures/errors. Includes existing ActiveAccountEnforcementTest, EmailVerificationAccessBoundaryTest and EmailVerificationRestorationTest. New evidence: five normal failures then throttling, generic active/inactive/absent response, expiry, successful reset, normalized email key, account/IP separation, preserved inactive rejection, synthetic active login then database deactivation and next protected request logout/session+token invalidation, success session regeneration/intended redirect, real CSRF enforcement in test, limiter exception rejection. Existing verification transition/settings and mocked inactive Google callback pass. Google endpoint throttling NOT proved/implemented; full G1-01 closure NOT RECORDED.

Negative control: exact baseline LoginController fails first new throttle test (1 test / 27 assertions / 1 expected failure); fixed controller restored and new suite passes. Initial test setup failures were synthetic encryption-key length and middleware-resolution expectations; corrected in fixtures only. PHP Pint check and git diff --check PASS.

Reproduction environment: ephemeral `/tmp/shrang-g1-fix-02` at baseline `9a66273ba90781bc5a8c357ca4bfb6e9c2367387`, copied installed vendor dependencies, no LIVE .env/config cache. Launch `php vendor/bin/phpunit tests/Feature/Auth` under `env -i`, explicit APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, empty DB_URL, APP_CONFIG_CACHE=/tmp/shrang-phpunit-config-cache-disabled.php (asserted nonexistent), synthetic 32-byte APP_KEY, CACHE_STORE=array, SESSION_DRIVER=array, MAIL_MAILER=array, BCRYPT_ROUNDS=4. New tests assert central isolation/array cache, flush only per-test array state, freeze/advance time, prohibit stray HTTP and fake queues. Central guards untouched. SQLite synthetic schema/data only; no LIVE DB access, real login attempts, provider/Stripe calls, queue/worker/server operations or migration commands. Production cache-backend/concurrency and LIVE/browser auth smoke not claimed. Evidence/commit: canonical section 19 and this atomic G1-FIX-02 commit.

Gate 1 remains OPEN. G1-02–G1-08 unchanged/OPEN; G1-09 DONE / PROTECTED; G1-10 OPEN / UNFINISHED, implementation NOT STARTED. Gate 0 CLOSED WITH EVIDENCE; Gate 2 work NOT STARTED; Admin protected. Next recommendation only: separately authorized remaining G1-01 Google endpoint throttling/cross-path regression proof; G1-02 linking excluded. STOP; no next package begun.


## 2026-09-05 — G1-FIX-03 Google endpoint throttling / G1-01 closure

G1-01 / Gate 1 / Critical: **OPEN → PARTIAL / OPEN (G1-FIX-02) → DONE / PROTECTED (G1-FIX-03)**. Baseline `main` / `2e542ddeec619e5708f192a0e1b58159dd2d745b`, clean; owner authorizes this package. Remaining Google endpoint protection completed with two Laravel route middleware additions: redirect `throttle:10,1,google-redirect:`, callback `throttle:10,1,google-callback:`. Independent 10-request/60-second IP buckets use pre-identity framework-hashed domain/IP signatures; session/query/email changes cannot reset them. Ten allows ordinary retries; independent buckets preserve callback capacity. Request eleven returns generic 429 with Retry-After before provider work. Existing Socialite state, active-account enforcement and password 5-failure/60-second behavior protected. G1-02 email matching/provider identity/linking code unchanged; its OPEN status is not amended.

Evidence: GoogleAuthThrottlingTest **6 tests / 265 assertions PASS**; complete Auth directory **38 tests / 714 assertions PASS**, zero failures/errors. Real Socialite state logic with network-only mocks proves normal active callback, inactive rejection, missing/mismatched/replayed state rejection before exchange, preserved pending state while throttled, endpoint/IP separation, expiry and generic account-independent rejection. All existing password/session/verification/CSRF tests pass. Original-route negative control yields 2 expected failures / 86 assertions (302 instead of 429). New test Pint, route PHP lint, git diff --check pass. See canonical v3.1 section 20 for complete evidence and limits. Closure commit: **this atomic G1-FIX-03 commit**, plus G1-FIX-02 baseline above; no historical entry rewritten.

Isolation: `/tmp/shrang-g1-fix-03` exact-baseline checkout, no LIVE .env/config cache; `env -i`, APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, SQLite :memory:, empty DB_URL, approved nonexistent APP_CONFIG_CACHE, synthetic APP_KEY, array cache/session/mail. Central safety barriers unchanged; per-test array cache isolation, synthetic SQLite data, HTTP prohibited, queues faked, Socialite getHttpClient forbidden and network methods mocked. No LIVE DB access/writes, real Google requests, provider/Stripe calls, queue/worker/server operations or migrations. Production-backend load/concurrency and real-browser OAuth are not claimed. No new independent issue/ID.

Gate 1 remains OPEN. G1-02–G1-08 OPEN/unchanged; G1-09 DONE / PROTECTED; G1-10 OPEN / UNFINISHED, implementation NOT STARTED. Gate 0 CLOSED WITH EVIDENCE; Admin protected; Gate 2 work NOT STARTED. Next recommendation only: separately authorized G1-02 Google provider identity/safe-linking package. STOP; G1-02 and Gate 2 not begun.


## 2026-09-05 — G1-FIX-04 email verification binding / G1-11 intake

G1-10 / Gate 1 / High: **OPEN → VERIFIED DEFECT → DONE / PROTECTED**. Previous G1-RO-01/G1-02 audit evidence confirmed profile replacement retained email_verified_at. G1-FIX-04 changes only AccountController application logic: validated fill/isDirty('email'), atomic save of replacement email plus null verification, existing notification to new address when enabled and notice redirect; dispatch failure retains unverified status and offers resend. Same/trimmed email preserves timestamp and sends nothing; case-only stored changes conservatively reverify. Existing uniqueness, CSRF, authenticated active session, verification policy and old-link current-email hash binding remain protected. No normalization redesign, middleware change or migration.

Evidence: EmailChangeVerificationTest **9 tests / 92 assertions PASS**; complete Auth directory + PublicLyricsPrivacyTest **55 tests / 898 assertions PASS**, zero failures/errors. New/current recipient, old-link rejection, new-link verification/idempotent replay, unchanged/trimmed/case-only updates, collision rejection, unverified and master-OFF behavior, notice/resend, generation/access gating and notification dispatch failure covered. Password/Google throttling, inactive-account/session invalidation, verification/CSRF and G1-09 privacy remain passing. Baseline controller negative control 1 test / 4 assertions / 1 expected failure; fixed suite restored/pass. Pint and diff whitespace checks pass. See canonical v3.1 section 21 for exact limits and normalization/access semantics.

Isolation: ephemeral /tmp/shrang-g1-fix-04 from verified clean main HEAD 580ed58f9a44c9249efe38471e5617f270d69ab9; no LIVE .env/config cache; env -i, APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, SQLite :memory:, empty DB_URL, approved nonexistent APP_CONFIG_CACHE, synthetic key, array cache/session/mail. Central guards intact; synthetic schema/data, fake notifications/mail/queues, HTTP prohibited, isolated per-test cache. No LIVE DB access/writes, real accounts/email, provider/Stripe, queue/worker/server/config/permission changes or migrations. Closure: this atomic G1-FIX-04 commit.

**G1-11 / Gate 1 / High / OPEN / UNFINISHED — RECORD ONLY.** Problem: public Forgot Password returns different success/error outcomes depending on whether the email belongs to an existing account, allowing account enumeration. Evidence: G1-02 read-only audit of ForgotPasswordController / PasswordBroker behavior; owner G1-FIX-04 instruction. Required future work: generic public response regardless of account existence while preserving real reset delivery for valid accounts, throttling, logging safety and isolated regression coverage. Implementation changed NO; closure/tests for a G1-11 fix NOT RECORDED. Canonical main row and Product/Defect registers contain the persistent issue; no new policy invented.

G1-01/G1-09/G1-10 DONE / PROTECTED; G1-02–G1-08 unchanged/OPEN; G1-11 OPEN. Gate 1 remains OPEN, Gate 0 closed, Admin protected, Gate 2 NOT STARTED. Next recommendation only: G1-02 owner policy approval then separately authorized safe-linking implementation. STOP; no G1-02/G1-11 implementation or Gate 2 work.


## 2026-09-05 — G1-FIX-05 password-reset response privacy / G1-11 closure

G1-11 / Gate 1 / High: **OPEN / UNFINISHED → VERIFIED DEFECT → DONE / PROTECTED**. G1-02 audit/G1-FIX-04 intake preserved; G1-FIX-05 negative control reproduces explicit missing-account error. ForgotPasswordController now retains the existing broker call and returns one generic success-style redirect/message for found, missing and broker-throttled accounts. Syntax validation unchanged. Delivery exceptions receive the same public response and fixed account-free warning without exception details. No translations/routes/templates/provider/notification/reset-action changes.

Delivery/throttle/token protection: found users retain existing notification delivery; absent users receive no notification/token/account. Existing 60-second broker resend throttle and 60-minute token expiry preserved, no token replacement on throttled request. Inactive/unverified reset eligibility unchanged; password reset does not activate/verify or bypass login checks. Existing 200 ms minimum broker timebox retained; real token/mail work may exceed it. No constant-time guarantee, real mail or LIVE timing test claimed.

Evidence: PasswordResetPrivacyTest **8 tests / 115 assertions PASS**; complete Auth directory + PublicLyricsPrivacyTest **63 tests / 1013 assertions PASS**, zero failures/errors. Exact known/unknown/throttled status/redirect/body/rendered-page equality, notification/no-notification, syntax, throttle/expiry, valid reset URL/token/password login, token replay/invalid/expired rejection, inactive protection and sanitized exception logging proved. G1-01/G1-09/G1-10 regressions pass. Baseline negative control 1 test / 4 assertions / 1 expected failure; restored fix passes. Pint and git diff --check pass. Canonical v3.1 section 22 records exact mechanism and evidence limits.

Isolation: clean main baseline 9dcb9a7f41557243359649ea3ab18847a14712c1; ephemeral /tmp/shrang-g1-fix-05 with copied dependencies, no LIVE .env/config cache. env -i, APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, SQLite :memory:, DB_URL empty, approved nonexistent APP_CONFIG_CACHE, synthetic key, array cache/session/mail. Central test barriers intact; isolated cache, fake notifications/mail/queues, HTTP prohibited, synthetic tokens/schema/users only. LIVE DB access/writes, real account/reset/email, Google/provider/Stripe, queue/worker/server changes and migrations NONE.

Closure: this atomic G1-FIX-05 commit, owner authorized. No new independent issue. G1-11 DONE / PROTECTED; G1-01/G1-09/G1-10 protected; G1-02–G1-08 unchanged/OPEN. Gate 1 OPEN; Gate 0 closed; Admin protected; Gate 2 NOT STARTED. Next recommendation only: G1-02 owner identity/linking/recovery policy approval then separately authorized implementation. STOP; no G1-02 or Gate 2 started.


## 2026-09-07 — TMP-CAPACITY-01 permanent worktree/tmp policy and bounded recovery

TMP-CAPACITY-01 / HIGH — operational validation, no application test run. Starting clean main 999bcf69dd7ea73a238dc8d4db91fff72e6e2a13; protected G1-02 clean at e4ac3b684a516587f6369da7f609d6ff0422b673. Host-level /proc scan (400 processes at baseline), fresh per-item descriptor/cwd/executable/mapping/argument checks, Git ancestor and clean-status checks passed. Only eleven authorized worktrees removed without force and two authorized non-Git directories deleted after no-symlink/same-device/no-nested-mount/Git/purpose checks. Nineteen log copies, 962,719 bytes, verified by SHA-256; private manifest records source/destination/digest. All nine protected HEAD/status digests unchanged. Durable/evidence roots shrang:shrang 0700; /home/shrang parent identity/mode unchanged. Exclusion-only tmpfiles parse and effective-config checks pass; global rule hash unchanged; timer active. Exact capacity decrease 1,089,687,552 bytes; available 1,024,573,440 bytes; usage 74%, inodes 38%. No application/DB/provider/migration/worker side effects. Governance diff validation and explicit staging accompany this atomic commit. Infrastructure/recovery DONE / PROTECTED; monitoring delivery/cadence OPEN G9-07/G9-11. G1-02 awaits LIVE deployment; Gate 1 OPEN, Gate 2 NOT STARTED.


Historical feature evidence imported from pinned e4ac3b684a516587f6369da7f609d6ff0422b673; September 5 statements retain their original execution-time scope.

## 2026-09-05 — G1-02-IMPLEMENT-A tested feature / awaiting LIVE approval

G1-02 / Gate 1 / High: **OPEN — IMPLEMENTED / TESTED / AWAITING LIVE DEPLOYMENT**. Main baseline 999bcf69dd7ea73a238dc8d4db91fff72e6e2a13 stays clean/unchanged; implementation/governance only in g1-02-implement-a at /tmp/shrang-g1-02-implement-a. Owner policy is recorded verbatim in substance in canonical section 24: stable subject identity; no email auto-link/backfill/merge/transfer; explicit Account current-password proof; one Google identity/user; strict provider verified evidence; independent local email verification; no self-service unlink/relink; normal password reset for legacy recovery.

Additive social_identities migration/UUID model: user FK cascade, provider, byte-sensitive subject, linked_at and timestamps; unique provider/subject and user/provider. No tokens, provider payload, email/photo snapshots or speculative fields. Subject-based login, generic collision guidance, transactional signup/defaults, unchanged local email, active/central verification policy checks. Explicit linking uses authenticated-user identity regardless of provider email, current password, regenerated session, five-minute user/session/state-bound intent, single-use shared-cache consumption and real Socialite state validation; 5/minute start and 10/minute callback throttles. Idempotent same link; conflicts reject. Approved Account control/status has no unlink. Fixed post-commit logs contain only internal user/identity IDs.

Focused GoogleIdentityLinkingTest **36 tests / 534 assertions PASS**. Auth + public lyric privacy + central safety suites **109 tests / 1565 assertions PASS**, zero failures/errors. New signup/evidence/collision/linked-email-change/inactive/proof/intent/state/replay/cache-failure/conflict/uniqueness/transaction-rollback/deletion/UI and existing G1-01/G1-09/G1-10/G1-11 regressions covered. Baseline-controller negative control: 1 test / 6 assertions / 1 expected failure (unsafe existing-email login). Pint/syntax/diff checks pass. Actual SQLite migration/constraints tested; deterministic race-conflict injection and installed MySQL VARBINARY grammar inspected, not a real concurrent LIVE/MySQL test. Existing fixtures adapted to linked identities without dropping outcome assertions.

Isolation: exact-baseline ephemeral worktree, copied dependencies, no LIVE .env/config cache; env -i, APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, SQLite :memory:, empty DB_URL, approved nonexistent APP_CONFIG_CACHE, synthetic key, array cache/session/mail. Central barriers unchanged/tested; fake mail/notifications/queues, HTTP prohibited, Socialite network boundaries mocked and getHttpClient forbidden. No LIVE DB writes/access, real accounts/OAuth/provider/Stripe/mail, main edits or queue/worker/server changes. Migration exists but LIVE execution NO.

Evidence/implementation commit: this atomic feature commit and canonical section 24; closure NOT RECORDED. Exact deployment/rollback packet: docs/G1_02_IMPLEMENT_A_DEPLOYMENT_PLAN.md. Requires separate owner approval, verified backup, additional authorized OAuth callback URI, additive migration before main fast-forward, route/view cache rebuild, bounded validation and acceptance. Do not drop identities on rollback or reopen old email auto-login; keep maintenance until a safe approved correction. No worker restart by default. No new independent issue.

G1-02 DONE: NO. Gate 1 OPEN; G1-01/G1-09/G1-10/G1-11 protected; G1-03–G1-08 OPEN/unchanged; Admin protected; Gate 0 closed; Gate 2 NOT STARTED. Next only: owner-approved bounded G1-02 LIVE deployment. STOP; no deployment in this package.


## 2026-09-07 — G1-02-INTEGRATE / integrated candidate awaiting deployment

G1-02 **OPEN — INTEGRATED / TESTED / AWAITING LIVE DEPLOYMENT**. Owner-authorized protected branch/worktree: `g1-02-deploy-integration` / `/home/shrang/worktrees/g1-02-deploy-integration`; purpose is current-main integration; starting clean main `f63c5b5be47042c0612e9f6258ef2e33dd5c808f`. Exactly 14 implementation/migration/test files imported byte-identically from `e4ac3b684a516587f6369da7f609d6ff0422b673`; no implementation adjustment. Source feature tree remains protected. Current-main AGENTS and TMP-CAPACITY-01 history preserved; imported historical feature evidence above is not a new LIVE action. Canonical section 25 records current integration; original feature evidence is section 24, TMP-CAPACITY-01 remains section 23. No issue ID removed or unrelated status amended.

Integrated Auth + PublicLyricsPrivacy + central safety suites **109 tests / 1565 assertions PASS**, zero failures/errors. Isolated clean environment, SQLite :memory:, mandatory sentinel, no LIVE environment/config cache, synthetic key, array cache/session/mail, faked queues/provider boundaries, separate network namespace blocking external traffic. Durable worktree TMPDIR; no /tmp worktree created. Actual migration/uniqueness/case-sensitive subject/user-delete cascade and transaction tests run only in memory. All twelve owner-approved Google rules preserved, no unsafe email auto-login/token storage/local-verification auto-grant/unlink/backfill. Prior read-only LIVE schema absence remains historical evidence; no LIVE query or migration in this integration package.

Google callback OWNER-CONFIRMED external configuration; deployment packet revised for current-main base, durable migration source, integration commit target and fresh verified backup. Existing backup is not accepted as fresh deployment evidence. Main/LIVE code remains clean at f63c5b5; no deployment/DB writes/real users/Google/provider/Stripe/network/worker/server/cache changes or cleanup. Commit: this integration-only commit, not deployed. Worktree remains PROTECTED until merge/deployment/closure and explicit release. Shared Git permissions unchanged after privileged creation resolved runtime-user metadata permission refusal.

TMP-CAPACITY-01 infrastructure/policy DONE / PROTECTED; actionable monitoring OPEN G9-07/G9-11. G1-01/G1-09/G1-10/G1-11 DONE / PROTECTED, other Gate-1 items unchanged; Gate 1 OPEN; Gate 2 NOT STARTED. Next: fresh verified DB/media backup and separately authorized bounded deployment of this exact integrated candidate, then validation/owner acceptance before closure. No DONE claim for G1-02.

Integration review: all 14 implementation files still exactly match e4ac3b6; PHP syntax passes for all 13 non-Blade PHP files; Pint passes on 12 files. Including routes/web.php in Pint reports its pre-existing ordered_imports warning (ClipReportController placement already present in main and feature). The source feature explicitly limited routes to syntax/diff review to avoid unrelated formatting; this integration preserves that exception and exact tested source. No formatting fix or new behavior introduced. Diff whitespace check passes.


## 2026-09-07 — G1-02 LIVE technical deployment, acceptance pending

G1-02 **DEPLOYED / TECHNICALLY VERIFIED / OWNER BROWSER ACCEPTANCE REQUIRED**, superseding prior awaiting-deployment status. NOT DONE / PROTECTED. Owner-authorized exact integration 499bc545819f93368c3b1076cd5d20c630ee71c1 fast-forwarded from f63c5b5 only after reviewed exact additive migration and schema/ledger checks. Protected verified pre-deployment checkpoint retained. Integrated regression 109 / 1565 remains passing evidence; no LIVE tests/OAuth. Exact times, SQL scope, health and limitations: canonical section 26 and Operations entry.

Migration created social_identities with UUID FK/cascade, binary subject and two unique constraints; only its ledger entry added. Identity count 0; users 826 and users schema unchanged. Route/view caches rebuilt as shrang; real FPM compiled-code freshness verified (PHP 8.5.9, OPcache timestamps enabled); no reload/restart needed. Homepage/login/Forgot Password 200, Account/linking callback guest redirects 302; services/Redis/scheduler healthy. Initial loopback TLS probe mismatch caused immediate maintenance restoration; normal-host TLS health passed without bypass. Final reopened 08:02:59.140173Z; total deployment window 185.35 seconds. No provider/Google/Stripe, user/credit/payment/job/media changes, backfill or rollback. No worktree released.

This separate append-only governance commit records technical deployment only. G1-01/G1-09/G1-10/G1-11 DONE / PROTECTED; TMP-CAPACITY-01 preserved with monitoring OPEN G9-07/G9-11. Gate 1 OPEN; Gate 2 NOT STARTED. Next ONLY owner browser acceptance of password recovery, explicit password-confirmed Google linking, safe collision/subject login and local verification behavior using owner-designated accounts. No G1-02 closure until actual acceptance evidence.


## 2026-09-07 — G1-12 legacy Google Login acceptance defect and G1-02 amendment

Persistent ID G1-12 was unused: intake **HIGH / OPEN**, existing migration experience BROKEN/RISKY. Owner found that legacy Google-created accounts do not know their internal random password; secure collision denial makes password recovery the only path, and the `email` error bag duplicates Google feedback. Current status after isolated validation: **G1-12 IMPLEMENTED / TESTED / AWAITING DEPLOYMENT**; **G1-02 DEPLOYED / TECHNICALLY VERIFIED / OWNER ACCEPTANCE BLOCKED BY G1-12**. Neither closed.

Owner-approved amendment: unlinked strictly verified subject + existing local email starts Shrang-originated six-digit confirmation sent to CURRENT STORED email. No email-only login/link. Ten-minute session/user/subject/exact-email-bound hashed intent, five failures, 60-second resend cooldown, maximum three resends; old code invalidated, expiry/attempts retained. Shared cache locks and consumption prevent concurrent/replayed proof. Transaction rechecks active/existing user/current email and identity conflicts; same-subject same-user idempotent, no reassignment. Shrang proof may set previously null local verification; provider evidence alone may not. Email/password unchanged; true new signup and authenticated current-password linking preserved. Reset is fallback. Visible copy uses Google Login / Add Google Login / Confirm your Shrang account; dedicated Google error renders once, normal validation preserved. Synchronous branded notification, no raw code/token/payload persistence or new migration. Full decision/design and limitations: canonical section 27.

Protected branch/worktree `g1-02-legacy-google-confirmation` / `/home/shrang/worktrees/g1-02-legacy-google-confirmation`, starting clean main e2c1b9b0bcfd4bc509497d470be1602ad84c5888, purpose this correction only. Focused **24 tests / 263 assertions PASS**; Auth + PublicLyricsPrivacy + central safety **133 tests / 1829 assertions PASS** on PHP 8.5.9. Baseline-controller negative control **1 / 5 / 1 expected failure** proves old legacy dead end; corrected source restored and passes. Explicit isolated env, SQLite :memory:, mandatory sentinel, no LIVE environment/config, array cache/session/mail, faked mail/notifications/queues, mocked provider boundaries, denied HTTP and network namespace. No real network/email/LIVE account/database test. Scoped formatting/syntax/diff checks pass. Evidence commit is this tested correction commit.

Main unchanged during implementation. Owner authorizes continuation in this package only after fresh existing backup PASS (current-main manifest HEAD, checksums, disposable restore/guards, media verification), then exact tested ff-only code deployment, route/view cache as shrang and proven web-runtime freshness. No migration/config-cache clear/default worker restart. Append actual deployment evidence separately; owner acceptance remains required. G1-01/G1-09/G1-10/G1-11 protected; TMP-CAPACITY-01 retained, monitoring OPEN G9-07/G9-11; Admin protected; Gate 0 closed; Gate 1 OPEN; Gate 2 NOT STARTED. Prior entries preserved; no other issue started.


## 2026-09-07 — G1-12 LIVE correction / G1-02 owner acceptance required

**G1-12 and G1-02: DEPLOYED / TECHNICALLY VERIFIED / OWNER BROWSER ACCEPTANCE REQUIRED**, superseding prior awaiting-deployment/blocked status. Neither DONE / PROTECTED. Owner-authorized correction `3d991050c01392c4bcf16877ceaab7bff209f212` fast-forwarded from clean `e2c1b9b0bcfd4bc509497d470be1602ad84c5888` after focused 24 / 263 and combined isolated 133 / 1829 PASS. Exact 21-file correction/governance scope; no migration or dependency changes. Section 27 owner amendment remains governing; full technical evidence in canonical section 28.

Fresh approved backup PASS 09:46:41Z–09:47:43Z, manifest HEAD exact pre-deployment main. DB 236673068 bytes, 27-table disposable restore/guards PASS; media 1203635616 bytes/extraction PASS; both checksums independently PASS. Protected `/home/shrang/backups/current/pre_g1_12_deployment_20260907T094743Z/` contains DB/media, checksums, manifest/log; prior checkpoint retained. PITR ROW, sync_binlog=1, retention259200, coordinates shrang-bin.000005:265054832. No rollback/restore to LIVE.

Maintenance 2026-09-07T09:54:05.291961+00:00 → 2026-09-07T09:54:56.240590+00:00 (50.95s). ff-only exact tested correction, route/view caches as shrang/PHP8.5. Actual FPM cached code timestamps match new files, no reload/worker restart/config clear. HTTPS homepage/login/Forgot Password 200; Account/no-intent confirmation/authenticated callback guest redirects302. New confirmation route methods and web/guest/throttles verified; auth/verification/reset routes retained. social_identities schema/ledger unchanged, identities0/users826 before and after; runtime/Redis/scheduler healthy. Private evidence /home/shrang/worktree-evidence/G1-12-DEPLOY/.

No real OAuth/code email/account acceptance performed. No LIVE user writes, backfill, migration, provider/Stripe, unrelated credits/payments/jobs/media changes or cleanup. Expected backup/disposable verification and deploy/cache/session/evidence writes only. Separate append-only deployment evidence commit; candidate/old worktrees remain protected. Owner must verify legacy Google Login → current Shrang email code → same account → subsequent subject login, clear single error and Add Google Login wording before either closure. G1-01/09/10/11 protected; TMP-CAPACITY-01 retained with monitoring OPEN G9-07/G9-11; Admin protected; Gate1 OPEN; Gate2 NOT STARTED. Prior history/IDs retained; no other issue begun.


## 2026-09-08 — G1-13 optional-title regression correction

**G1-13 — Gate 1 — HIGH — REGRESSION — IMPLEMENTED / TESTED / AWAITING DEPLOYMENT.** Classification: EXISTS BUT BROKEN/RISKY — fix. Owner reported that G1-FIX-01 / G1-09 privacy hardening unintentionally changed the established optional-title behavior. Commit `9a66273ba90781bc5a8c357ca4bfb6e9c2367387` introduced `resolveDisplayTitle((bool) $this->lyrics_public)` for public titles; hidden lyrics therefore caused blank-title public clips to display Untitled Clip. The parent commit's existing display resolver allowed the first-line fallback.

Owner-approved rule: explicit title if present; otherwise trimmed first lyric line; neutral fallback only when neither exists. `lyrics_public=false` hides full lyric body, excerpts and lyric-derived descriptions, but MUST NOT disable the first-line TITLE fallback. **Core/established Shrang behavior may not be changed as a side effect of another fix without a plain-language explanation and explicit owner approval.** This correction follows v3.1 sections 2–4 (owner authority, existing-first, working means protect, one package, read-only baseline, owner-visible approval and isolated tests), sections 9–10 (persistent issue and two-place tracking), and section 5 (no inferred Gate closure).

Starting clean main `80ea7e67d44432dbe2d77f317f03c98ef3c0e8eb`; protected branch `title-fallback-regression`, durable worktree `/home/shrang/worktrees/title-fallback-regression`, purpose this bounded correction only, PROTECTED until deployment/closure and evidence preservation. Earlier ownership discrepancy was conclusively reconciled as sandbox UID/GID remapping; no ownership correction or re-audit in this package. G1-13 was unused in canonical/registers at intake.

One central existing resolver: public_display_title delegates to display_title, without a lyrics_public gate. Existing explicit-title handling, first-line trimming and historical 50-character title limit remain unchanged; this is restoration, not a title-system redesign. Player headings, sharing data/WhatsApp title, OG/Twitter titles, Discover/Home cards and title/alt/ARIA labels already use public_display_title; My Clips/Studio use display_title. No template/layout edit needed. GenerateReelJob uses display_title whose output is unchanged; no job/provider/media behavior change or worker restart needed. Existing stored blank-title clips immediately resolve from existing lyrics; no persistence/backfill/migration.

Corrected G1-09 privacy tests permit the first line as title while still rejecting hidden second-line content, Player lyric body, Discover excerpt and lyric-derived social descriptions. Explicit titles, public opt-in lyric body/metadata, owner Studio/My Clips access and non-owner denial, private/moderated visibility and status JSON protections retained. Synthetic fixture fresh-read raw attributes remain identical after display requests.

Focused PublicLyricsPrivacyTest: **9 tests / 151 assertions PASS**. Combined Auth + PublicLyricsPrivacy + central safety integration/unit: **134 tests / 1888 assertions PASS**, PHP 8.5.9, zero failures/errors. Pre-fix model negative control: **1 test / 2 assertions / 1 expected failure**, actual Player title Untitled Clip instead of synthetic first line; corrected model restored before passing combined run. Scoped Pint and diff whitespace PASS. Initial test harness attempt had an incorrect synthetic key length; corrected before successful runs, no application change for that setup error.

Isolation: durable worktree has no LIVE .env or cached config; env -i; APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, empty DB_URL, approved nonexistent APP_CONFIG_CACHE, synthetic key, array cache/session/mail, sync queue; central barrier unchanged. Separate network namespace blocks outbound traffic, HTTP stray requests denied and queues faked; Google tests retain mocked provider boundaries. Only synthetic lyrics/accounts and in-memory schema writes, never LIVE DB/provider/Google/Stripe calls.

Evidence commit: this atomic correction commit. Before ff-only deployment require clean candidate/current main unchanged, recovery evidence and safe FPM freshness probe. No route/template changes: no route/view cache rebuild is necessary; no config/global cache clear. Deployment and actual LIVE checks are recorded separately after execution. G1-09 remains DONE / PROTECTED in its intended body/excerpt/description privacy scope; this entry explicitly supersedes only its prior title semantics. All prior IDs/history preserved. G1-01/G1-10/G1-11 and Admin remain protected. Gate 0 CLOSED WITH EVIDENCE; Gate 1 OPEN; G1-02/G1-12 deployed with owner Google Login acceptance pending; Gate 2 NOT STARTED. No other issue started.

Pre-deployment recovery/runtime evidence: current routine backup timestamp 2026-09-07T22:18:02Z, manifest PASS at exact baseline 80ea7e67d44432dbe2d77f317f03c98ef3c0e8eb; existing database/media archive checksums independently reverified PASS. General v3.1/v2.2 deployment policy requires recovery evidence; it does not require rerunning a validated routine backup for this accessor-only/no-data change. Earlier G1-02/G1-12 fresh-backup requirements were those packages' bounded deployment instructions. Existing matching verified recovery point retained; no backup execution/disposable database write in this package. Private FPM synthetic unsaved Clip before deployment confirms neutral public title and preserved owner first-line title on PHP 8.5.9, timestamp validation enabled (2 seconds), compiled Clip timestamp fresh. No Laravel boot, real clip read or database access in the probe. Private evidence location: /home/shrang/worktree-evidence/G1-13/.


## 2026-09-08 — G1-13 deployed / technical regression protected

**G1-13: DONE / PROTECTED — bounded technical correction deployed and verified.** Owner browser acceptance remains to be performed; no manual acceptance is claimed. This supersedes the prior awaiting-deployment status, preserving all history. Gate 1 remains OPEN; G1-02/G1-12 owner Google Login acceptance still pending; Gate 2 NOT STARTED.

Clean main baseline `80ea7e67d44432dbe2d77f317f03c98ef3c0e8eb` fast-forwarded to exact tested correction `9202c5f78a2d84944d6f606be7a887b49c4eeb81`. Pre-deployment candidate clean/direct child, eight-file scope limited to Clip accessor, synthetic privacy tests and governance. Focused **9 tests / 151 assertions** and combined **134 tests / 1888 assertions** PASS; negative control **1 test / 2 assertions / 1 expected failure**. No tests against LIVE. Existing matching routine backup PASS/checksums verified, no new backup run required or performed. Deployment interval 2026-09-08T04:12:35.397062+00:00 to 2026-09-08T04:12:38.666746+00:00.

Actual private PHP-FPM 8.5.9 probe before/after used only an unsaved synthetic Clip without Laravel boot or DB access. Before: hidden-lyrics blank-title public accessor returned Untitled Clip; after: first lyric line. Owner display_title output preserved. Compiled Clip timestamp equals deployed file mtime; OPcache validate_timestamps=1/revalidate_freq=2. No OPcache invalidation, worker/FPM/server restart. No route/template changes or required cache rebuild; bootstrap PHP cache hashes unchanged, no config/global cache clearing. Existing job display_title semantics unchanged.

Normal HTTPS/TLS: homepage, Discover, login and Forgot Password 200; My Clips/dashboard, Account, synthetic Studio URL, no-intent Google confirmation and unauthenticated Account Google callback 302. Synthetic nonexistent Player slug returned expected 404 (route/error-path health only); actual Player content rendering/title/privacy matrix proven by isolated synthetic tests, no arbitrary real clip/private lyric inspected. Google OAuth start/provider callback not exercised; routes/controllers/services unchanged in Git and passing auth/Google regression. MariaDB, Redis, Apache, PHP-FPM, worker and cron active; Redis PONG before deployment. No acceptance email or OAuth/provider/payment call.

LIVE DB/content writes by package: NONE; migration/backfill: NONE; Google/provider/Stripe: NONE; ownership/permissions changes: NONE; unrelated behavior changes: NONE. Normal HTTP session/log effects and Git/private test/evidence files are the only operational effects. Private evidence: `/home/shrang/worktree-evidence/G1-13/` (synthetic runtime probe, before/after JSON, deployment record). Separate governance-only closure commit follows this verified deployment; final app source remains byte-identical to tested 9202c5f. Protected durable title worktree retained for owner browser acceptance, no worktree cleanup or release. Next ONLY owner browser title acceptance and pending G1-02/G1-12 acceptance; no next issue or Gate 2 started.


## 2026-09-08 — Gate-1 owner acceptance / consolidated audit intake

Ajmal explicitly confirms browser acceptance of G1-02 Google Login, G1-12 legacy Google Login email-code migration, and G1-13 original title fallback restoration: Google Login works; title fallback works. **G1-02, G1-12 and G1-13: DONE / OWNER ACCEPTED / PROTECTED.** This owner decision supersedes all earlier pending-acceptance statuses, which remain preserved as historical evidence. No additional manual scenario coverage is invented. These issues are not reopened. Core/established behavior cannot change as a side effect without plain-language explanation and explicit owner approval.

Baseline main clean at 9d3cc44a0e8c1f8d8e220b60f1499c34e0fdb6bb; MariaDB, Redis, Apache, PHP-FPM, worker and cron active; Redis PONG. Authority: canonical v3.1 and current owner decision, existing-first, read-only before implementation, one Gate, protected working behavior, persistent issue tracking. Owner authorizes one consolidated read-only G1-03–G1-08 audit and one explicit governance-only acceptance/audit commit. No application/server fix, DB write, deletion, upload, migration, deployment or provider call authorized. Gate 0 CLOSED WITH EVIDENCE; Gate 1 OPEN; G1-01/09/10/11 DONE / PROTECTED; Admin COMPLETE / PROTECTED; Gate 2 NOT STARTED.


## 2026-09-08 — Consolidated Gate-1 audit result / G1-14 URGENT

Full source/runtime evidence and A/B/C validation/deployment plan: canonical v3.1 section “2026-09-08 — Consolidated G1-03–G1-08 read-only audit / G1-14 intake”. This dated entry supersedes earlier acceptance-pending prose without rewriting it. G1-02, G1-12, G1-13 **DONE / OWNER ACCEPTED / PROTECTED** by Ajmal's browser confirmation; no reopening.

- G1-03 CRITICAL / OPEN: auth/password/CSRF exist; sequential media cleanup has no recoverable intent/transaction/in-flight exclusion. LIVE schema confirms user deletion cascades payment orders, credit transactions/reservations, generation jobs, clips/media, social identities; audit/AI/moderation/webhook records lack cascade/anonymization. URGENT financial-evidence/partial-media-loss risk, no actual deletion/customer loss observed. Owner retention/credit/payment/in-flight policy required before full closure.
- G1-04 HIGH / OPEN: real FPM/worker 1006:1007; root scheduler every minute; framework/log/cache/public/private/worktree/evidence roots writable by shrang, but configured media/temp is root:root 0700 and not writable/traversable by shrang. Existing G4-11 cross-reference retained; repository public/storage stale link remains G4-12, actual cPanel public_html/storage points correctly to Laravel public media. No duplicate issue or Gate-4 implementation. Runtime/deploy writer standard incomplete.
- G1-05 HIGH / OPEN for explicit config/topology and isolated matrix: actual HTTPS session Secure/HttpOnly/Lax, two-hour lifetime, HTTP/www redirects correct, spoofed forwarded-proto did not remove Secure. secure=null config is not an observed insecure-cookie leak. Do not add wildcard proxy trust.
- G1-06 HIGH / OPEN: audio disabled; cover/video active with auth/ownership, MIME/size/structure/random names/visibility disks. Client-extension handling, exceptional cleanup and nontransactional retirement-before-create remain gaps; app video limit200 MiB vs cPanel upload110M/post120M needs effective limit reconciliation. No dedicated upload throttle; no pixel/duration/resource cap beyond size and positive structure checks.
- **G1-14 — Gate 1 — CRITICAL / OPEN / URGENT — newly assigned, previously unused.** Laravel MIME-validation PHP-extension blocklist omits php6; cover/video preserve client extension; actual Shrang Apache/FPM accepts .php6; actual public storage is web mapped and authorization rewrite covers GET/HEAD only. Potential executable-upload path through other methods; source/config mismatch confirmed, payload execution/exploitation NOT tested or claimed. Dependencies G1-06/G1-08. Required correction: canonical safe extensions + no-execution serving boundary + isolated failure/negative-control proof, owner upload acceptance. No mitigation executed in audit.
- G1-07 HIGH / OPEN / OWNER DECISION: root/password SSH allowed; key access configured but alternate recovery/key readiness UNKNOWN. Active CSF/LFD (SSH threshold5/permanent block) and enabled cPHulk IP protection/PAM (threshold5) exist. fail2ban inactive is not standalone insecurity or reason to add competing protection. Last24h SSH aggregate156 failed passwords,2 accepted passwords,0 accepted keys; no unauthorized login assertion.
- G1-08 OPEN for G1-14/06 upload and G1-04 runtime evidence only. Debug false, configured webhook signature enforcement, model-sanitized failures, private media gates, enabled verification, active-account enforcement, auth/Google/reset/email-change/lyrics protections preserved. Webhook error mutator prevents the superficially suspected raw-message persistence; no invented issue. Historical logs/payloads not read; M-02 unchanged.

Package A first: urgent G1-14 + related G1-06 upload ingest/replacement safety; minimum serving-rule protection as needed. Approved G1-03 guards/full recoverable deletion depend on Package C decisions. Package B: exact runtime/temp/scheduler/deploy standard, explicit cookie/proxy configuration and owner-approved SSH policy. Package C: combined retention/credits/payment/in-flight deletion policy plus SSH key/recovery/root policy. Detailed isolated/browser/runtime tests, migration and recovery requirements in canonical. Upload/guard migration NO; full deletion migration likely YES after policy; server configuration migration NO. Verified recovery required before deployment; fresh backup before schema/data changes. No tests run now; existing 134/1888 Auth/Google/privacy/safety evidence retained with its original scope.

Governance-only six-file change, one explicit commit; all history preserved. LIVE DB read-only transaction for foreign keys and allowlisted settings rolled back, no writes. App/server config/permissions/DB/content changes NONE; uploads/provider/Google/Stripe/queue/migration/deployment NONE. Normal HTTP sessions/logs only. Gate 1 OPEN, Gate 0 CLOSED WITH EVIDENCE, Admin protected, Gate 2 NOT STARTED. STOP; authorize urgent bounded A next, no fixes in audit.


## 2026-09-08 — Package A / G1-14 + bounded G1-06 upload correction

**G1-14 CRITICAL: VERIFIED CONFIGURATION MISMATCH → IMPLEMENTED / TESTED / AWAITING BOUNDED DEPLOYMENT. G1-06 PARTIAL / OPEN.** Owner explicitly authorizes this urgent application + Shrang-only serving correction, isolated tests, fresh backup, exact tested ff-only deployment and minimum graceful Apache reload within one package. No schema/data migration, account-deletion/SSH/Google/title/billing/job/provider/Admin/moderation/translation changes. Basis: canonical v3.1 §§2–5 and §10, existing-first, protect working/core behavior, one Gate/package, urgent security first and current owner-approved visible scope. G1-02/G1-12/G1-13 remain DONE / OWNER ACCEPTED / PROTECTED; no reopening.

Starting clean main `53f523d6da7ed35e0a4b8eb38d7bb79540358af7`; branch `g1-upload-security`, durable worktree `/home/shrang/worktrees/g1-upload-security`, purpose this bounded correction, PROTECTED until deployment/closure/evidence preservation. Installed dependencies copied; no new /tmp Git worktree. Main stays unchanged during implementation. Services healthy. Root cause reconfirmed: framework mimes PHP blocklist omits php6, controllers preserve client suffix, actual Shrang PHP85 FPM accepts .php6, Apache php[0-9]* handler and GET/HEAD-only storage rewrite leave other methods uncovered. No script payload uploaded/executed.

### Application and serving correction

SafeMediaFilename requires an allowed final media suffix and rejects executable tokens including php with any numeric suffix and dangerous double extensions. Client name is never used for storage. UploadedMediaService derives jpg/png/webp or mp4/mov/webm from detected MIME, keeps randomized server keys (24-character random suffix), checks image MIME/dimensions or existing ffprobe positive width/height/duration and 15-second timeout BEFORE writing managed storage. PHP request-scoped temporary uploads are cleaned by PHP normally; no dependency on the separate root-owned media_temp defect. Unsupported/invalid media cannot reach managed storage. Actual harmless fixtures exercise JPG/JPEG/PNG/WebP and MP4/MOV/WebM for public/private clips.

Within a DB transaction, lock/reload current Clip, choose current visibility disk, store with verified size/checksum, retire prior same-type assets, create replacement and update cover pointer. Database failure rolls back metadata/retirement; catch removes only the newly generated file. Prior physical assets remain for existing retention semantics. Cleanup failure is logged with fixed failure code/clip ID, no raw exception/user content; controllers show generic existing-style failure without leaking exceptions. Auth/owner policy and success flows unchanged; video enabled/formats/size settings preserved, configured formats intersect supported media types; audio remains disabled. No new throttling or upload capability.

Tracked `ops/apache/shrang-media-security.conf` is installed only into Shrang HTTP/HTTPS cPanel userdata includes. URL layer `/storage/`: only GET/HEAD and approved audio/image/video suffixes under known media directories allowed; other methods/suffixes denied. Filesystem layer for actual Laravel public media root: AllowOverride None, ExecCGI/Includes disabled, FilesMatch denies every non-approved media suffix; protects alternate URL aliases/PATH_INFO without trusting a single PHP blacklist. Laravel authorized GET/HEAD rewrite/front controller preserved. No global PHP-FPM extension-policy change, unrelated vhost rule, private-media exposure or rewrite to static unrestricted delivery.

### Validation and limits

Focused UploadSecurityTest: **56 tests / 304 assertions PASS**. Combined `tests/Feature/Auth/`, `tests/Feature/Media/`, central test-safety integration/unit: **231 tests / 2338 assertions PASS**, PHP 8.5.9. Covers actual harmless image/video bytes, every current PHP extension plus extra executable/double suffixes, detected extension normalization, auth/nonowner, public/private destinations, invalid media/ffprobe failure, oversized cover, rollback and prior-media survival, successful replacement and audio disabled. Existing lyric/title privacy and owner-accepted Google/auth behavior remain passing. No real concurrent LIVE test: upload-to-upload serialization proven by lock source, deterministic failure/replacement tests; races with generation/visibility workflows remain broader lifecycle proof.

Negative control restored only pre-fix CoverController in isolated worktree: harmless JPEG bytes named synthetic.php6 were accepted, causing the required rejection assertion to fail: **1 test / 1 assertion / 1 expected failure**. No PHP code/payload bytes, interpreter execution or LIVE storage. Corrected controller restored before passing runs. Initial fixture attempts hit absent GD/WebP encoder and fake MIME mismatch; corrected to real MIME-sniffed FFmpeg/Pillow-generated harmless fixtures, no production dependency installation/change. Dedicated test method resolved empty data-provider filter; final negative control actually executed one test.

Apache harness `scripts/verify_shrang_media_boundary.py`: **151 assertions PASS**, separate network namespace/loopback and disposable Apache instance, inert text files only. Tests allowed media GET/HEAD, dangerous suffix denial across GET/HEAD/POST/PUT/DELETE/OPTIONS, other-method denial for safe suffixes and filesystem denial through alternate alias. No PHP module or payload execution. Harness Apache process uses its own session/process group for safe termination. Syntax and scoped Pint/diff checks pass. Full LIVE active config and runtime checks recorded only after deployment.

Test isolation: env -i; APP_ENV=testing; SHRANG_TEST_ENVIRONMENT=isolated; SQLite :memory:; DB_URL empty; approved nonexistent config cache; no LIVE .env/config cache; synthetic key; array cache/session/mail; fake queues/HTTP denied and unshare network namespace. Temporary synthetic fixtures only, central barrier unchanged. No LIVE DB/network/provider/Google/Stripe tests.

G1-06 completed subitems: unsafe filename handling, MIME-derived keys, pre-storage structural validation, bounded ordinary/exception cleanup, transactional replacement and prior-asset preservation, authorization/public-private/audio protections. **Still OPEN:** app video limit200 MiB vs cPanel110M upload/120M post policy/effective UX reconciliation; explicit upload abuse-rate and pixel/duration/resource budgets; persistent recovery when filesystem cleanup itself fails; broader generation/visibility/delete races and real concurrent proof. These need bounded follow-up/owner policy, not this urgent no-redesign expansion. G1-06 is NOT DONE. Do not claim durable filesystem/DB atomicity or guaranteed cleanup when storage itself refuses deletion.

### Recovery and deployment plan

Required existing `/usr/local/sbin/shrang-backup` ran once, 2026-09-08T05:23:58Z–05:25:01Z, exit0 PASS. Manifest exact pre-deployment main `53f523d6da7ed35e0a4b8eb38d7bb79540358af7`; database checksum PASS, 27-table disposable restore PASS (10 seconds), media verification/checksum PASS. Protected private checkpoint `/home/shrang/backups/current/pre_g1_upload_security_20260908T052501Z/`; previous good backup retained until candidate validation. No LIVE restore or schema change. Backup's disposable verification database is an explicitly approved operational write, not a LIVE application write.

Deploy only this exact tested commit after unchanged clean main/candidate verification. Shrang-only persistent std/ssl cPanel userdata `shrang-media-security.conf`; use supported ensure_vhost_includes --domain=shrang.com --no-restart, config validation before minimal graceful reload. Verify non-Shrang vhost blocks unchanged and other FPM/services healthy. If config validation/scope check fails, do not reload; retain private prior config evidence and stop for bounded correction. No worker/DB/Redis restart. No route/view changes, so no route/view/config cache clear or rebuild needed. Private direct FPM probe loads the new classes and checks compiled timestamps plus rejects harmless existing fixture filename, without Laravel boot/DB write. Safe health requests discard bodies; no LIVE upload. Owner valid upload browser acceptance remains afterward.

Evidence commit: this atomic implementation/test/governance commit; actual deployment appended later. Private operational evidence `/home/shrang/worktree-evidence/G1-UPLOAD-SECURITY/`. G1-14 DONE only after all application/serving layers deployed/verified. Gate 1 remains OPEN; G1-03–08 and residual G1-06 remain open, Admin protected, Gate 0 closed, Gate 2 NOT STARTED. No next package begun.


### Package A serving verification refinement — same bounded correction

First tested application commit a3a142511c1fd56f40ec481a8edbcbc306906e46 was fast-forwarded from 53f523d after the required fresh backup; Shrang-only cPanel rules validated/reloaded and FPM new classes/harmless filename rejection passed. Initial LIVE nonexistent .php6 GET returned Laravel404, exposing a test-model limitation: per-directory front-controller rewrite superseded the Location check. This did not demonstrate script execution; no payload existed. G1-14 closure remained pending.

The serving source now adds early Shrang-vhost RewriteRule denial before front-controller rewriting, retaining both Location and physical-filesystem defenses. The isolated Apache harness now models the actual GET/HEAD rewrite; all **151 assertions PASS** with inert text and no PHP interpreter. No application PHP change in this refinement, so existing focused56/304 and combined231/2338 evidence remains applicable. Preserve initial record rather than claiming first serving probe passed. A fresh approved backup is required at current main a3a1425 before this supplemental tested ff-only serving commit; actual second backup and final serving evidence follow after execution. This remains Package A, not another issue or authorization prompt.


### Package A native denial response — serving evidence completion

After early-denial deployment, active include graph confirms both std/ssl Shrang files and syntax PASS. Normal and direct TLS-origin probes still returned404; cPanel global ErrorDocument403 points to an internal shared error page. Add Shrang-vhost native ErrorDocument403 response to prevent error-document/front-controller handling from masking denial. This changes Apache rejection presentation only, not Laravel success/private authorization or other vhosts. The Apache harness includes a simulated inherited cPanel error-document setting; candidate overrides it and passes151 harmless assertions. No PHP application change, executable content or LIVE upload. Final denial/health verification remains required before G1-14 closure.


## 2026-09-08 — Package A final deployment / G1-14 DONE / PROTECTED

**G1-14: DONE / PROTECTED — direct executable-upload risk corrected, tested and deployed. G1-06: PARTIAL / OPEN.** This is the latest controlling status, superseding prior OPEN/awaiting-deployment entries without deleting history. Owner normal cover/video browser acceptance remains afterward; no new OWNER ACCEPTED claim is invented. Accepted G1-02/G1-12/G1-13 remain DONE / OWNER ACCEPTED / PROTECTED. Gate 1 OPEN, Gate 0 CLOSED WITH EVIDENCE, Admin COMPLETE / PROTECTED, Gate 2 NOT STARTED.

| ID | Current status | Closure / exact remainder |
|---|---|---|
| G1-14 | DONE / PROTECTED | Application safe extensions/pre-storage validation plus Shrang-only all-method URL/physical storage denial deployed; harmless negative control, isolated151 Apache checks and live58 denials PASS. |
| G1-06 | PARTIAL / OPEN | Completed filename/type/structure, cleanup and upload replacement safeguards. Still open: video size-limit/UI/server policy consistency; upload abuse/resource budgets; durable recovery if storage cleanup fails; broader generation/visibility/delete races and concurrency proof. |

Final tested deployment commit **1e36c8f7f4452d5a5ef0944f5ae2ce572447dddf**. Application PHP remains exactly the tested a3a142511c1fd56f40ec481a8edbcbc306906e46 code; subsequent 113d353 and 1e36c8f changed only the serving configuration/harness/governance to address real rewrite/error-document observations. Each fast-forward was to an exact clean tested direct-child candidate on unchanged current main; no migration, merge commit or individual application-file copying. The original package baseline was53f523d. Final serving activation/check interval2026-09-08T05:55:57.253953+00:00–05:55:58.622768+00:00. Earlier probes returning404 are preserved above, not misreported as passing403 checks.

### Final layered serving protection

Installed byte-for-byte tracked `ops/apache/shrang-media-security.conf` into exactly:
- `/etc/apache2/conf.d/userdata/std/2_4/shrang/shrang.com/shrang-media-security.conf`
- `/etc/apache2/conf.d/userdata/ssl/2_4/shrang/shrang.com/shrang-media-security.conf`

Supported cPanel `ensure_vhost_includes --domain=shrang.com --no-restart` enabled persistent includes; active `httpd -t -D DUMP_INCLUDES` confirms both. Configuration syntax PASS before each activation. Early vhost RewriteRule rejects non-GET/HEAD or non-approved media suffix/directory before Laravel rewrites; Location Require layer repeats method/suffix restrictions; actual public-media Directory disables CGI/SSI and local overrides and FilesMatch denies non-media filenames even through another alias. Shrang-vhost `ErrorDocument 403 "Forbidden"` avoids cPanel's shared error-page handling masking the denial. Laravel normal GET/HEAD media authorization remains intact. No global PHP-FPM policy, other-vhost rule, private path mapping or storage content change.

Initial two activations used systemctl reload httpd, whose configured cPanel action is a soft restart; final activation explicitly used `/usr/local/cpanel/scripts/restartsrv_httpd --graceful`. No hard/server reboot, FPM/worker/MariaDB/Redis restart. No route/view changes or required caches; bootstrap PHP cache hashes unchanged and no config/global cache clearing. Final private direct FPM probe PHP8.5.9/fpm-fcgi confirms new controllers/rule/service cached timestamps match source, and SafeMediaFilename rejects harmless.php6 using the committed non-executable WebP fixture. Probe does not boot Laravel or access DB.

LIVE HTTPS checks: homepage/login/Discover200; Account, no-intent Google confirmation, unauthenticated Account Google callback and synthetic Studio URL302; nonexistent valid media jpg/mp4 URLs404 through normal delivery; fileless unauthenticated cover/video POSTs419 CSRF rejection. **58 explicit403 checks PASS** for dangerous suffixes across GET/HEAD/POST/PUT/DELETE/OPTIONS and disallowed methods on a harmless media suffix. All paths nonexistent, no payload/user content uploaded or modified. Private/public content authorization is proven by the combined isolated media suite; no private real media was inspected. Normal valid uploads are proven by isolated real-image/video paths and remain owner browser acceptance, not a LIVE synthetic-account mutation.

All eight checked services active: MariaDB, Redis, Apache, PHP82/PHP83/PHP85 FPM, Shrang worker and cron; Redis PONG. All22 non-Shrang vhost block hashes unchanged from initial pre-deployment config; one other site's existing static favicon remained200. No claim of exhaustive browser acceptance of other sites. Main clean at exact tested commit before this governance-only closure commit; application/config source unchanged by closure.

### Final test and recovery evidence

Focused **56 tests / 304 assertions PASS**; combined Auth + all Media + central safety **231 tests / 2338 assertions PASS**; negative control **1 test / 1 assertion / 1 expected failure** using harmless JPEG bytes with .php6 filename. Final rewrite/error-document-aware isolated Apache harness **151 assertions PASS**, no PHP/script interpreter payload. Mandatory sentinel, APP_ENV=testing, SQLite :memory:, no LIVE .env/config, clean env, synthetic key, fake queues/HTTP denial and isolated network namespace retained. No production application tests or real Google/provider/Stripe calls.

Three approved backup runs were performed because each serving refinement advanced main and the owner required manifest HEAD equal each actual pre-deployment main. All database/media checksums independently PASS, all media verification PASS, all27-table disposable restores PASS; protected hardlink checkpoints retained. Exact manifests:
1. 2026-09-08T05:25:01Z —53f523d6da7ed35e0a4b8eb38d7bb79540358af7, restore10s.
2. 2026-09-08T05:49:22Z —a3a142511c1fd56f40ec481a8edbcbc306906e46, restore10s.
3. 2026-09-08T05:55:41Z —113d353c1d718d8669fad2c6215ec5b65d23b74f, restore11s.
Final protected checkpoint `/home/shrang/backups/current/pre_g1_upload_native_20260908T055541Z/`; earlier two checkpoints retained. No LIVE restore. Private evidence `/home/shrang/worktree-evidence/G1-UPLOAD-SECURITY/`: three backup summaries/logs, original Apache config, prior serving includes, validation/activation logs, synthetic FPM before/after/final output and deployment-final.json. No secret values or real user content in public evidence.

### Safety and next boundary

LIVE application DB/user/content writes by package: NONE. Migration NONE; real executable upload NONE; real Google/provider/Stripe NONE; account-deletion/SSH/title/auth/billing/job/provider/Admin/moderation/translation behavior changes NONE. Authorized disposable backup verification databases and isolated SQLite test records are separate expected writes; generated test fixtures/Git/private evidence/cPanel Shrang include generation and normal HTTP session/log effects occurred. No existing user media cleanup/backfill or worktree retirement. Durable candidate remains PROTECTED for owner browser follow-up/evidence retention.

Next consolidated Gate-1 package, not started: Package B exact runtime/temp/scheduler/deploy standard, cookie/proxy evidence and only owner-approved SSH policy, with Package C deletion/financial-retention and access/recovery decisions before full G1-03 closure; residual G1-06 remains explicitly open for bounded follow-up. No Gate-2 work. STOP after governance-only evidence commit.


## 2026-09-08 — Gate 1 Package B technical closure

Final focused63/372 PASS; combined271/2500 PASS; isolated Apache151 PASS. Only known obsolete Admin wording assertion excluded (2026-09-03 record); expanded initial run reproduced it, Admin untouched. Two overlapping isolated fixture runs discarded and final runs serialized. SQLite :memory:, mandatory sentinel, clean env/no LIVE config and unshare --net; no outbound calls. Deterministic lock contention, two replacements, rollback/failed-delete audit detection, pixel/size/throttle checks and all protected auth/privacy suites covered. LIVE26 safe checks,8 services/Redis and natural scheduler1006:1007 PASS. Backup restore/checksums/media PASS.

See [complete package evidence](../G1_PACKAGE_B_EVIDENCE.md), [runtime standard](../SHRANG_RUNTIME_STANDARD.md) and the latest canonical v3.1 Package B entry. G1-04/G1-05/G1-06/G1-08 DONE / PROTECTED; Gate1 OPEN; G1-03/G1-07 Package C decisions only remain. G1-02/G1-12/G1-13 owner accepted and G1-14 protected. No LIVE application DB/content writes, migration, external provider action, SSH change or Gate2 work. History preserved.


## 2026-09-08 — G1-03 owner-approved deletion/financial retention candidate

Owner policy APPROVED: remove account access, social identity, clips/content/personal media; retain only minimized financial/refund/dispute/credit and necessary security/operational truth; block unfinished operations; recover safely; preserve current-password authentication. No reversible email/name substitute. Core behavior changes require plain-language explanation and explicit owner approval.

**G1-03 IMPLEMENTED / TESTED / AWAITING LIVE DEPLOYMENT — NOT DONE.** Durable protected branch/worktree g1-03-account-deletion starts at ef79acc9f5aa65ca05eef31bd998a55258146346. Controlled nullable financial FKs and random historical reference preserve accounting; transactional blockers, reversible private staging, minimized evidence, session invalidation and explicit recovery are implemented/tested only. No LIVE deployment/migration/account/financial/media action.

**G1-07 OWNER-AMENDED / DEFERRED DURING ACTIVE DEVELOPMENT; NOT DONE.** Owner requires current SSH/root password access for development. No SSH change or inferred permanent security closure. This newer explicit decision supersedes prior policy-pending status without rewriting history.

Focused38 tests/238 assertions and combined350 tests/3103 assertions PASS, zero failures/errors, final serialized UTC08:36:46/08:37:03 after final code corrections. Private timestamped logs and source hashes retained. SQLite :memory:, mandatory sentinel, clean environment and network namespace isolation. Only previously documented obsolete Admin wording exclusion; protected tests unchanged. No claim of concurrent MariaDB stress or LIVE migration verification.

See [G1-03 implementation, retention matrix, exact evidence and deployment/recovery plan](../G1_03_ACCOUNT_DELETION_EVIDENCE.md). G1-04/05/06 (Gate1 scope)/08/14 remain DONE / PROTECTED; G1-02/12/13 remain owner accepted/protected. Admin protected. Gate1 OPEN; G1-03 awaits bounded owner-approved deployment and acceptance. Gate2 NOT STARTED. No new persistent issue required; findings belong to existing G1-03. Historical entries preserved.


## 2026-09-08 — G1-03 deployed; owner acceptance remains required

**G1-03 DEPLOYED / TECHNICALLY VERIFIED / OWNER ACCEPTANCE REQUIRED — NOT DONE / PROTECTED.** Authorized application `39f088c08c66a77a68db6c149623142dfb618691` deployed ff-only from clean main `ef79acc9f5aa65ca05eef31bd998a55258146346`. Fresh backup PASS, manifest exact baseline, DB/media checksums PASS, catastrophic guard PASS, disposable restore11s PASS, media PASS; checkpoint `/home/shrang/backups/current/pre_g1_03_deploy_20260908T085045Z` retained.

Only migration2026_09_08_080000_support_safe_account_deletion applied (batch15) after22-statement bounded preview. Intended nullable financial user FKs/SET NULL, indexed pseudonymous references and recovery journal verified. No data deletion/backfill. Users838, orders13, credit transactions51, reservations101, identities11, clips543, media assets362, jobs779 and features30 unchanged by counts and original-row fingerprints;413 media-file metadata entries unchanged; account_deletions0. No final Delete Account request submitted.

Temporary Shrang-only Account mutation guard 2026-09-08T08:54:20.477567+00:00→2026-09-08T09:16:51.316233+00:00; homepage remained available. Apache syntax/graceful activation and removal PASS, global vhost config unchanged. View cache rebuilt as shrang; config/route caches unchanged. FPM14 class freshness checks PASS; necessary graceful worker refresh PASS;18 GET checks,7 route registrations,8 services, Redis and natural scheduler evidence PASS. Existing isolated38/238 and350/3103 passing sources verified by hashes; no implementation rerun or code change.

**G1-07 OWNER-AMENDED / DEFERRED DURING ACTIVE DEVELOPMENT, NOT DONE**, unchanged owner requirement for current SSH/root password access. All owner-accepted Google/title and other completed Gate1/Admin protections preserved. Gate1 remains OPEN. Gate2 NOT STARTED.

See [full deployment evidence, row matrix, safety and owner browser steps](../G1_03_ACCOUNT_DELETION_EVIDENCE.md). No real account, financial, content, media or identity mutation; only authorized DDL/ledger and deployment/runtime/evidence effects. Owner acceptance not inferred; any end-to-end LIVE deletion requires an explicitly designated disposable synthetic account, never a real customer. History preserved; no new persistent issue.


## 2026-09-08 — G1-15 HIGH / OWNER-ACCEPTANCE UI CORRECTION

**G1-15 — HIGH — IMPLEMENTED / TESTED; deployment verification pending.** G1-15 was unused at intake. Owner browser review found G1-03 technically safe deletion still used a generic browser-native final confirmation, which did not clearly present the approved Shrang deletion policy. Classification: EXISTS BUT INCOMPLETE. Owner explicitly authorizes this bounded confirmation UI correction, isolated tests, commit and same-package ff-only deployment; no new preflight approval loop.

Required behavior: Shrang-native destructive confirmation with clear permanent-deletion and minimized-retention wording. Replace only Account view inline `onclick` browser confirmation with the existing Studio/Create dialog classes. Cancel/Escape dismiss without submission, restore trigger focus; initial focus is Cancel, keyboard focus stays within the dialog. Backdrop clicks neither dismiss nor move focus outside. Password remains required on Account. Confirm disables controls and uses a synchronous latch before native submission of the existing POST form/DELETE override, CSRF and password, exactly once. No backend, route, shared CSS, translation, schema or config change.

Focused **40 tests / 258 assertions PASS**; existing combined Gate-1/G1-03 suite **352 tests / 3123 assertions PASS**; isolated Chromium **3 scenarios / 106 assertions PASS** (desktop/mobile/RTL, click/Enter, cancel/Escape, focus, repeated opening/confirmation clicks, intercepted native form payload). Existing wrong-password, deletion blockers/retention/recovery, Google, auth/verification/reset, privacy/upload and included regression coverage preserved. Same previously documented obsolete Admin wording exclusion; no new exclusions. All tests use APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, SQLite :memory:, clean environment, no LIVE .env/config, fake providers and network namespace isolation. Browser requests intercepted locally; remote font stylesheets stubbed. Two initial historical-source negative controls hit exact-worktree Git trust errors, resolved in runner without changing backend/tests; browser testing corrected second-opening-click backdrop dismissal/focus before final PASS.

**G1-03 remains DEPLOYED / TECHNICALLY VERIFIED / OWNER ACCEPTANCE REQUIRED. G1-07 remains OWNER-AMENDED / DEFERRED during active development. Gate 1 OPEN; Gate 0 CLOSED WITH EVIDENCE; Gate 2 NOT STARTED.** No owner acceptance inferred. Exact next step after technical deployment: one disposable-account end-to-end owner deletion test.

See [bounded UI evidence and deployment record](../G1_15_DELETE_CONFIRMATION_EVIDENCE.md). History preserved. LIVE application DB writes/account deletion/provider/Google/Stripe calls/migrations/server-config/unrelated changes NONE. Normal anonymous GET session/log effects are separate from business data writes.


## 2026-09-08 — G1-15 deployed / technically DONE / PROTECTED

**G1-15 HIGH / OWNER-ACCEPTANCE UI CORRECTION: DONE / PROTECTED technically.** Application `0a095740456cc82963ed1cd60959d6b764875dc4` deployed ff-only from verified clean main `4016b8b7748e4a71985d4ce44f31caa9e49cd46f`; exact candidate source hashes match passing focused40/258, combined352/3123 and Chromium3/106 evidence. This following closure commit changes governance only. No application/backend/route/schema/server-config drift.

Views rebuilt as shrang1006:1007; exact compiled Account template opcode refreshed and timestamp/source hash verified through private PHP8.5.9 FPM probe that exits before Laravel/DB. Dialog markup, policy wording and absence of browser confirm/alert verified in deployed template. All bootstrap/config/route PHP cache hashes unchanged; no config clearing, asset build, service/worker restart. Worker PID3968366 remains from05:07:57 AST.

Final live validation UTC2026-09-08T20:08:25Z: home/login/forgot-password/Discover200; Account guest boundary302; Google start/confirmation/no-code callback and Account Google callback302; zero redirects followed. Nine checks PASS, eight services active, Redis PONG. Authenticated Account rendering and dialog interactions are proven on exact-source isolated synthetic HTML, not a LIVE customer session; no real account selected. First curl pass followed the Account login redirect through local curl defaults; final checks use `-q`, and no Google destination was followed.

**G1-03 remains DEPLOYED / TECHNICALLY VERIFIED / OWNER ACCEPTANCE REQUIRED; owner accepted NO. G1-07 OWNER-AMENDED / DEFERRED. Gate 1 remains OPEN; Gate 0 CLOSED WITH EVIDENCE; Gate 2 NOT STARTED.** Exact next step: one disposable-account end-to-end owner deletion test. This technical UI closure does not accept G1-03 or close Gate1. No next issue begun.

LIVE application DB/user/content writes NONE; real deletion NONE; migration NONE; provider/Google/Stripe calls NONE; unrelated changes NONE. Expected writes only Git/governance, private synthetic evidence, view/opcode cache and ordinary anonymous HTTP session/log/rate-limit effects. Private evidence `/home/shrang/worktree-evidence/G1-15-DELETE-CONFIRMATION`; all history preserved.


## 2026-09-08 — G1-16 / G1-17 compatibility correction technically verified

**G1-16 and G1-17: IMPLEMENTED / TESTED / AWAITING DEPLOYMENT.** Owner authorizes the exact commit and same-package ff-only deployment. G1-16 adds five-minute, session/user/identity-bound Google deletion proof through existing /account/google/callback. Callback intent is explicitly link or delete, expires in five minutes, is pulled once, and retains Socialite state plus shared-cache replay rejection (ten-minute consumed-state marker). Only the same already-linked subject succeeds; provider email is irrelevant; no new identity/relink or Google token/raw payload storage. Final deletion still invokes unchanged G1-03 service and G1-15 Shrang dialog; correct password remains an alternative. Successful deletion consumes proof and invalidates session. Other privileged actions cannot use this proof.

**G1-17 Shrang bug YES:** ResetPassword custom Mailable omitted recipient binding. Laravel MailChannel dispatches a custom Mailable directly; unlike MailMessage, it does not inject the user's address. Exact fix: bind routeNotificationFor('mail', notification), as the working verification notification already does. No broker/controller/recovery-policy redesign. G1-11 account-neutral response and fixed-only exception logging unchanged. Exceptions do not emit PasswordResetLinkSent or return RESET_../G1_GOOGLE_DELETE_RESET_COMPAT_EVIDENCE.md_SENT; failed requests retain the original short token cooldown. Existing active/inactive reset eligibility is unchanged and reset never activates an account. Broker throttle60 seconds, expiry60 minutes and one-time token behavior preserved; synchronous notification, so Redis queue is not the reset delivery path.

Read-only LIVE evidence: configured Resend transport with sender/key present (values never emitted); token table expected email/token/created_at columns,29 total rows, one last-day row, newest2026-09-08 20:17:41 matching the fixed reset-failure log timestamp. Four historical missing-recipient errors found as counts only. SQL used explicit READ ONLY transaction and rollback. No account/email chosen or displayed. Source plus negative control proves failure before valid transport/provider dispatch; no Resend response/body/receipt is available for that failed attempt, and no external inbox success is claimed. Owner must verify actual receipt after deployment.

Validation PASS: focused75 tests/731 assertions; combined379 tests/3482 assertions; Chromium6 scenarios/212 assertions (desktop/mobile/RTL for password and empty-password Google-verified form). Negative control restores baseline notification in isolated worktree: one test/one expected transport error, then fixed source restored. All10 G1-03 active-operation blocker cases now also exercised through Google-authorized DELETE; full retention/recovery and existing Google/legacy confirmation/G1-10/G1-11/login/title/lyrics/upload/central-safety regressions pass. Combined set retains only the previously documented obsolete Admin Retry wording exclusion; no new exclusion. Synthetic harness development corrected array attribute ordering, an incorrect fake-transport override and test cookie propagation before final PASS; no production workaround.

Isolation: APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, env -i, empty DB_URL, approved absent config-cache path, synthetic APP_KEY, no LIVE .env/config in worktree, fake Socialite/notification/queue/HTTP and array mail transport; network namespace denies outbound traffic. Real mail-channel tests use in-memory transport; browser routes intercepted. Source manifest/timestamped logs retained privately in /home/shrang/worktree-evidence/G1-GOOGLE-DELETE-RESET. Tests never reach LIVE MySQL. No migration/new policy; package ready for authorized backup, exact ff-only deployment, route/view cache rebuild as shrang and private FPM freshness proof.

G1-02/G1-12 DONE / OWNER ACCEPTED / PROTECTED; G1-03 backend technical safety and G1-15 dialog protected; **G1-03 owner accepted NO; Gate 1 OPEN; Gate 2 NOT STARTED**. No real Google OAuth, deletion, reset email/provider/Stripe action, LIVE business DB mutation or unrelated behavior change. See [compatibility evidence](../G1_GOOGLE_DELETE_RESET_COMPAT_EVIDENCE.md). History preserved append-only.


## 2026-09-08 — G1-16 / G1-17 deployed technical correction

**G1-16 and G1-17: DONE / PROTECTED technically; owner browser/inbox acceptance remains pending.** Exact tested application `27bdf6dc7b411af0045aeaebf1370f9494032bc5` deployed ff-only from `a2763123a664788d730c53df664bd4a35c06b26d`. Final non-destructive LIVE validation `2026-09-08T21:12:08.267558+00:00`: eight GET boundaries PASS (home/login/Forgot Password/Discover200; Account/Google confirmation/no-code callbacks302), zero redirects followed in final checks; eight services active, Redis PONG. No real OAuth, email send or account deletion. This following governance-only commit records completed deployment and changes no tested application source.

Existing verified backup ran ONCE, PASS: manifest exact predeployment main, timestamp `2026-09-08T21:09:01Z`, independent DB/media checksums, catastrophic-loss guard, disposable restore10s and media verification PASS. Private checkpoint `/home/shrang/backups/current/pre_g1_google_delete_reset_20260908T210902Z`. No LIVE restore or migration. Backup validation's disposable database writes are distinct from LIVE application/business mutations, which remain NONE.

Only required route/view caches rebuilt as shrang1006:1007; exact four changed PHP classes, compiled Account view and route cache opcode freshness verified through private PHP8.5.9 FPM prepend probe that exits before Laravel/DB. Six source/opcode timestamps and source hashes match. Cached config hash unchanged, Secure cookie/debug safeguards preserved. No worker/service restart; worker PID3968366 unchanged. Route metadata comparison confirms only account.google.verify-deletion added, with POST/web/auth/throttle5/minute; existing named-route methods/URIs/middleware preserved. The verification helper initially assumed route cache returned an array, then accounted for Laravel's wrapper and generated closure metadata; no app fix/redeployment was needed. Initial Account GET followed its login redirect; final explicit no-location/max-redirs0 checks above prove guest boundaries. No Google destination followed.

Final tests unchanged: focused75/731, combined379/3482, Chromium6/212 PASS; baseline reset negative control failed with expected missing-recipient transport error. Exact tested-source manifest matches deployed source. G1-17 fix binds the reset recipient; public account-neutral response, safe fixed-only failure logging, throttle, reset eligibility, expiry and one-time behavior preserved. Transport-level synthetic delivery is proven, external provider/inbox acceptance is NOT claimed; owner receipt test next. Legacy six-digit ownership confirmation was never password creation/revelation.

G1-02/G1-12 DONE / OWNER ACCEPTED / PROTECTED preserved; G1-15 final Shrang dialog and G1-03 retention/blockers/recovery/locking protected. **G1-03 owner accepted NO; Gate 1 remains OPEN; Gate 2 NOT STARTED.** Exact next owner test: on a designated disposable linked-Google account, Account → Delete Account → Verify with Google Login (same linked identity) → return verified → leave password empty → Delete My Account → Cancel once, reopen, final Shrang confirmation → deletion; verify account access removed. Separately sign out and request/reset a disposable eligible account password, checking inbox receipt and token one-time use. Record owner acceptance only afterward. STOP; no Gate2.

Safety: real account deletion NONE; real Google OAuth NONE; LIVE business DB/user/content mutations NONE; Stripe/AI/mail provider calls NONE; migrations NONE; unrelated behavior NONE. Expected operational writes: Git/governance/private evidence, isolated synthetic tests, approved backup/disposable restore, route/view/opcode caches and anonymous HTTP session/log effects. Durable worktree remains PROTECTED pending owner browser acceptance and subsequent exact-path retirement review; older worktrees untouched. Private scripts, logs, source hashes and synthetic browser evidence preserved under /home/shrang/worktree-evidence/G1-GOOGLE-DELETE-RESET. History append-only.


## 2026-09-08 — G1-18 / G1-03 owner-found silent deletion rejection

**G1-18 — Gate 1 / HIGH / EXISTS BUT BROKEN — IMPLEMENTED / TESTED / AWAITING DEPLOYMENT; owner acceptance PENDING.** Next unused Gate-1 ID verified at intake. Ajmal's newest result supersedes the old G1-16/G1-17 acceptance checkpoint: Forgot Password email now arrives; linked-Google deletion verification returns successfully; final Shrang confirmation appears; final deletion returns to Account without deleting or explaining why. Actual inbox receipt is owner-confirmed and protected. End-to-end deletion remains unaccepted. No repeat of the old reset-email acceptance is requested.

Exact reproducible silence mechanism: AccountDeletionService and AccountQueueGuard reject under validation key `account`; AccountController rethrows; Laravel redirects back with the error bag; Account view renders password/google errors but never `account`, and x-notice renders flash strings only. Generic deletion exceptions/recovered failures were shown only at the top of Account. Baseline controller plus baseline view reproduces an invisible pending-work rejection (negative control 1 test / 6 assertions / expected failure); fixed view passes that same redirect (1 / 7). Safe read-only inspection of recent JSON file-session metadata found no surviving Google deletion proof or account blocker error attributable to the owner's request; that request's exact underlying blocker remains UNVERIFIED. Do not claim it was a particular song, payment or media failure. The identified rendering defect is proven independently.

Correction changes AccountController deletion feedback and Account view only. Valid five-minute Google proof still skips password validation and reaches the unchanged safe backend. Missing/expired proof with blank password on a linked account says 'Verify with Google Login again.' Wrong password says 'Incorrect password.' Missing password for password-only accounts says 'Enter your current password.' Existing job/clip/reel/held-credit/payment/refund/webhook blockers say 'Work or a payment is still processing. Please try again later.' Queue verification uncertainty, preflight/unknown errors and safely restored failures say 'We couldn't delete your account right now. Please try again.' Fixed allowlisted messages only; no private exception details. Redirects target /account#delete-account with dedicated deletion_error flash; a role=alert element in that section receives focus. Existing account-key validation is also rendered. Proof is retained on rejection within its original expiry; existing proof consumption/logout/session invalidation after completion or unavailable-account result remains unchanged.

Page copy: 'Permanently delete your account and clips. This cannot be undone.' Secondary: 'Some records may be retained where required for payment or security history.' Final dialog: 'Delete your account?' / 'Your account, clips and personal media will be permanently deleted. This cannot be undone.' Buttons Cancel / Delete My Account. Google verification and password alternative retained. Confirmation latch, Cancel/Escape/focus containment and one native POST with CSRF/DELETE override preserved.

Focused validation PASS: **190 tests / 2480 assertions** (complete AccountDeletionTest plus Auth directory; no exclusions), including real mocked-Google callback → Account → blank-password final POST → real deletion backend → logout/old-password authentication denial; all ten existing Google-authorized blockers now prove visible redirected error and retained proof; missing/expired proof, correct/wrong password, media recovery, preflight and unknown validation, unavailable queue check, full existing financial/media safety and Google/Login/reset recipient regressions. Chromium PASS: **6 scenarios / 230 assertions**, password and Google-only forms across desktop/mobile/RTL, Cancel/Confirm-once, concise copy and visible focused alert. Existing test isolation sentinel and SQLite :memory: enforced with env -i, no LIVE env/config, fake providers/mail/queues/storage and outbound network namespace isolation. Initial test iterations corrected Blade directive separation and test session-cookie continuity before final PASS. No full-project suite rerun.

Durable worktree /home/shrang/worktrees/g1-18-deletion-feedback, branch g1-18-deletion-feedback, starting main df8a594bf0ce2355ab48f6d1f72a7a177ba98bbb, purpose only this correction, PROTECTED pending owner acceptance and exact-path retirement review. Private evidence /home/shrang/worktree-evidence/G1-18-DELETION-FEEDBACK. No migration/new policy. Owner authorizes same-package commit and ff-only deployment after checks; main must remain exact/clean; verified backup then view cache only and exact controller/view FPM freshness, no route/config clearing or restart.

Unchanged: G1-03 financial retention/media recovery/blocking semantics; Google stable identity architecture and five-minute proof service; reset recipient fix; title, credits/payments, generation/jobs, Admin, SSH, uploads. LIVE deletion, business DB mutations, real OAuth/email/AI/payment calls NONE. Isolated synthetic writes only so far. G1-03 owner acceptance remains PENDING; Gate 1 OPEN; Gate 2 NOT STARTED. After deployment the only next owner test is the corrected final deletion on a disposable linked account: verify, leave password blank, Cancel once, reopen/confirm; expect deletion/logout or one visible truthful reason in Delete Account. STOP after this package.


## 2026-09-08 — G1-18 deployed / owner final deletion acceptance pending

**G1-18: DEPLOYED / TECHNICALLY VERIFIED / OWNER ACCEPTANCE PENDING.** Tested correction `ed3987fd8b66497f92a2f98175ac467e97ae0596` deployed ff-only from clean main `df8a594bf0ce2355ab48f6d1f72a7a177ba98bbb`. This subsequent governance-only commit records completed deployment. G1-03 remains pending owner acceptance; Gate 1 OPEN; Gate 2 NOT STARTED. G1-17 owner-confirmed inbox receipt and G1-16 successful verification return remain protected; no request to repeat the old reset acceptance.

Verified existing backup ran once: PASS at `2026-09-09T02:05:49Z` with exact baseline manifest, independent DB/media checksums, catastrophic-loss guard, disposable restore 11s and media verification. Recovery checkpoint `/home/shrang/backups/current/pre_g1_18_deletion_feedback_20260909T020550Z` retained privately. No LIVE restore or migration. Backup disposable restore writes are distinct from LIVE business DB writes, which remain NONE.

Only view:cache rebuilt as shrang1006:1007. Exact changed AccountController and compiled Account view refreshed in PHP8.5.9 FPM and verified by source/opcode timestamps and source hashes using a private prepend probe that exits before Laravel/DB. Required concise copy/alert markup/final native confirmation present in compiled view. Bootstrap config/route cache hashes unchanged during deployment checks; no route rebuild or config clearing. No services restarted; worker PID3968366 unchanged. Cached Account, DELETE Account, Google deletion-verification POST and Forgot Password GET routes confirmed intact.

Final LIVE technical checks UTC `2026-09-09T02:08:10.670076+00:00`: home/login/Forgot Password/Discover200, guest Account and no-code Google Account callback302; zero redirects followed. Eight services active; Redis PONG. Initial Account health status200 was inconsistent; immediate response classification and direct system curl showed the correct guest302. Final checks all passed without further application/cache/restart action; the transient's cause is not claimed. Authenticated page rendering/error visibility is proven with the exact deployed-source synthetic fixtures and Chromium, not by using a LIVE customer session. All tested source hashes match LIVE.

Final validation unchanged: **190 tests / 2480 assertions; Chromium6 scenarios / 230 assertions PASS**. Baseline negative control proves the hidden account-validation error; exact owner request's underlying blocker remains UNVERIFIED because no attributable proof/blocker session evidence survived. No new backend policy or guessed production cleanup. Fixed controller makes the next rejection visible and focused within Delete Account, with a truthful allowlisted reason.

Unchanged: financial retention/blocking rules, media recovery design, stable-sub Google architecture and proof lifetime, reset email recipient fix, title, credits/payments, generation/jobs, Admin, SSH, uploads. No real account deletion, provider/OAuth/email/payment/AI action, LIVE business data mutation, migration or unrelated change. Expected operational effects: Git/governance/private evidence, isolated synthetic tests, verified backup/disposable restore, view/opcode cache and ordinary anonymous GET session/log effects. All prior history preserved append-only.

Exact next owner test: on a disposable linked-Google account, Account → Verify with Google Login → return verified → leave password blank → Delete My Account → Cancel once → reopen and confirm. Eligible deletion must log out and remove old account access; a blocked attempt must show one clear reason in Delete Account. Report that result or the visible reason only. No need to repeat Forgot Password receipt. Owner acceptance remains PENDING until this corrected final step is tested. STOP; no Gate2. Worktree /home/shrang/worktrees/g1-18-deletion-feedback remains PROTECTED pending owner acceptance and subsequent exact-path retirement review; older worktrees untouched. Private evidence/scripts/browser fixtures retained under /home/shrang/worktree-evidence/G1-18-DELETION-FEEDBACK.


## 2026-09-08 — G1-19 / G1-03 owner simplification intake — IN PROGRESS

Gate 1 / G1-03; G1-19 HIGH / EXISTS BUT INCOMPLETE / OPEN. Owner amends the previous blocking policy: internal unfinished jobs/processing clips/releasable reservations and unpaid historical orders must not merely block deletion. Reuse existing lifecycle services and deletion journal; deny new account work, safely reconcile internal state, and defer purge behind an already-running operation while removing account access. Only a genuinely unsettled financial obligation that cannot safely survive deletion may block, with a specific visible reason. No migration authorized; stop if required. Preserve financial truth, stable Google identity, reset receipt fix, media recovery, title, Admin, SSH, uploads; no Gate2.

Verified clean main 152d5e46a7a5bebfa7831c563c9856e9c24ba80c. Protected worktree /home/shrang/worktrees/g1-19-deletion-simplification, branch g1-19-deletion-simplification, same starting HEAD; purpose only this G1-03 simplification. Private evidence /home/shrang/worktree-evidence/G1-19-DELETION-SIMPLIFICATION.

Read-only JSON session correlation found zero surviving sessions carrying the latest generic deletion rejection. Read-only database transaction rolled back; no business writes. Exact owner-account blocker NOT YET IDENTIFIED; account ID or sign-in email requested privately for read-only identification, never for automatic LIVE deletion. Do not infer a specific job/order cause from the generic error. Inspected existing worker output writes, account write guard, terminal failure/reservation release services, queue guard, deletion journal/recovery command and retained payment handling; no backend modifications yet.

UI prepared only in this worktree: requested single body sentence, no retention/legal sentence; Google verification with collapsed optional password method and disabled hidden password input; password-only confirmation retained; final native Shrang dialog body only 'This cannot be undone.' Three focused synthetic UI tests / 24 assertions PASS using sentinel/SQLite :memory:, no LIVE env/config and network namespace isolation. This is partial UI evidence only; complete backend/job/credit/auth/browser validation remains required before commit/deployment. No application commit or deployment performed. Main unchanged. G1-03 owner acceptance pending; Gate1 OPEN; Gate2 NOT STARTED.

Resume by identifying the designated test account read-only, completing the owner-approved deletion reconciliation and financial boundary, then focused tests, same-package ff-only deployment if safe/no migration, and STOP for owner browser acceptance. Existing G1-18/G1-16/G1-17 history remains unchanged. No real account/provider/payment/email/queue action performed.


## 2026-09-08 — G1-19 resumed / tested owner-approved deletion simplification

**G1-19 / Gate 1 / G1-03 — IMPLEMENTED / FOCUSED TESTS PASS / AWAITING SAME-PACKAGE DEPLOYMENT; owner acceptance PENDING.** Existing protected g1-19-deletion-simplification worktree resumed at 152d5e46a7a5bebfa7831c563c9856e9c24ba80c; all saved UI/checkpoint work preserved. No replacement worktree or new issue ID. Latest owner prompt authorizes completion from verified blocker code without another account-identification/preflight loop. Historical specific account rejection remains unattributed; no guessed user/job cause is asserted.

Verified old grouping: nonterminal generation jobs, processing clips/reels, held reservations, any nonterminal order including unpaid pending history, unresolved refunds/disputes/refund-request audit, related unprocessed webhook, and broad queue presence. Revised policy removes safe internal/unpaid-state blockers. Existing account lock + GenerationTerminalService + CreditService reconcile jobs/processing state and release held reservations without debiting/refunding or altering balances. A contradictory held-with-debit record is preserved and visibly rejected. Existing queue guard removes only matching ready/delayed payloads, retains in-flight reserved work, and bounds Redis scans to1000. Existing journal gains waiting state (existing varchar, no migration); accepted account becomes inactive, public files staged privately, worker start/output guarded, and existing recovery command resumes at most25 journal rows/minute. Accepted recovery never reactivates or republishes; safe unaccepted media failures retain original restoration behavior. Reel scratch output stays on existing private temp disk until guarded publication. No second queue/reconciliation architecture.

Specific financial failures replace the generic message: untraceable open dispute, payment/manual review, unresolved refund request, untraceable payment update, or contradictory credit charge. Traceable disputes/events can continue through existing minimized history. Historical unpaid/paid/refunded rows alone do not block. TopUpCreditsAction now records a late success against an already-retained anonymous order instead of silently losing that receipt when its user is gone; identical immutable amounts/credits/idempotency and existing refund logic preserved, no user recreated. No provider/payment action executed.

UI: one requested deletion sentence, no retention/legal sentence; linked Google users see verification and simple verified state, with password disabled/hidden inside optional 'Use password instead'; password-only users keep current-password confirmation. Final Shrang dialog: 'Delete your account?' / 'This cannot be undone.' / Cancel / Delete My Account. Existing proof lifetime/stable-sub linking, CSRF, focus containment, Cancel/Escape and single-submit latch protected. Success/accepted deletion logs out and shows 'Your account has been deleted.' Immediate deletion removes identity/content; in-flight cleanup finishes privately via existing journal.

Validation: **254 tests / 2908 assertions PASS** (AccountDeletion, Auth, Generation, CreditService, GenerationBillingLifecycle and Payments only; no exclusions). **Chromium6 scenarios / 233 assertions PASS**, desktop/mobile/RTL, normal Google password hidden, optional password, Cancel/no action, Confirm once, error focus. **Isolated Redis7 assertions PASS**, actual queue-guard Lua: matching ready/delayed removed, unrelated retained, reserved waits, bounded scan refuses mutation. Formatting and diff check PASS. No LIVE DB/provider access: sentinel, APP_ENV=testing, SQLite :memory:, clean env/no LIVE env/config, fake providers/mail/storage and network namespace isolation. Media preflight/shared-path checks, worker-output race, deferred public-file protection/retry, late retained receipt and traceable dispute closure are explicitly covered. Initial iterations corrected test fixture/keyboard assumptions and restored original early media validation before final PASS; no production workaround.

Existing verified DB/media backup reused (2026-09-09T02:05:49Z, original manifest df8a594); independent checksums PASS; source rollback baseline152d5e4 preserved. No fresh backup/disposable restore repeated for this no-migration code-only change. Read-only LIVE journal query found no operations; transaction rolled back. Main clean/exact before commit. Same-package ff-only deployment authorized; view cache only, exact FPM freshness and necessary graceful worker refresh; no unrelated service restart. Complete evidence: docs/G1_19_ACCOUNT_DELETION_EVIDENCE.md; private evidence /home/shrang/worktree-evidence/G1-19-DELETION-SIMPLIFICATION. G1-03 acceptance PENDING; Gate1 OPEN; Gate2 NOT STARTED. STOP after deployment and owner final deletion test.


## 2026-09-09 — G1-19 same-package worker deadline correction

Initial ff-only application deployment 7465ea852e9c67eb8b3475f041118d54af38a21a completed from152d5e4. Runtime verification found existing Redis retry_after90 seconds, shorter than the maximum600-second generation execution timeout. Queue absence alone is insufficient evidence that an external operation ended. Same-package correction records the running job execution deadline plus30 seconds in the existing journal manifest and waits before final purge, independently of reservation expiry. Stale running history remains immediately reconcilable. Accepted users remain inactive/logged out and public media stays private while recovery waits. Reel child rendering is bounded270 seconds beneath its existing300-second job timeout. Late worker exceptions after deletion no longer recreate failed-job payloads. No schema, queue configuration, financial policy or recovery architecture change.

Final validation supersedes earlier counts: **255 focused tests / 2919 assertions PASS; Chromium6 scenarios /233 assertions PASS; isolated Redis7 assertions PASS; touched PHP formatting and diff check PASS.** Added explicit reservation-expired-at91-seconds test: account stays inactive/private, then completes only after worker deadline. Full selected deletion/auth/generation/credit/payment regressions remain passing with SQLite :memory:, mandatory isolated sentinel, synthetic data and no real network/provider/payment calls. Exact source hashes retained privately. Final correction awaits same-package ff-only adoption and service verification; G1-19/G1-03 owner acceptance remains PENDING, Gate1 OPEN, Gate2 NOT STARTED. Existing verified backup remains reused for code-only/no-migration changes.


## 2026-09-09 — G1-19 deployed / technical verification complete / owner acceptance pending

**DEPLOYED / TECHNICALLY VERIFIED / OWNER ACCEPTANCE PENDING.** Existing G1-19 worktree preserved and resumed; ff-only main152d5e46a7a5bebfa7831c563c9856e9c24ba80c →7465ea852e9c67eb8b3475f041118d54af38a21a →f8b0ca468fe7c457018adb49489936565902faf9. Final application source is the exact tested candidate; this appended closure changes governance only. Final focused evidence:255 tests/2919 assertions, Chromium6 scenarios/233 assertions, isolated Redis7 assertions, formatting/diff PASS. No migrations, real-account deletion, generation/provider/payment actions or tool-issued business-data writes.

Runtime verification completed2026-09-09T03:56:09Z: main clean, source hashes match isolated tests; compiled Account has concise wording, optional hidden Google password, error rendering and Shrang confirmation; cached deletion DELETE and Google verification POST routes retained. Authenticated UI/error behavior tested synthetically against exact deployed source, not with a real customer session. PHP-FPM source/opcode timestamps and hashes verified (initial10 changed classes plus view; final5 changed classes plus view). View cache rebuilt as shrang; existing bootstrap config/route cache hashes unchanged. Necessary graceful worker adoption verified after each application deployment; final PID1899→3739. No unrelated service restart. Existing journal resume registered every minute. Existing verified backup reused; no redundant backup or restore run for code-only deployment.

Final public GET checks: /200, /login200, /account302, /account/google/callback302, /forgot-password200, /discover200, no followed redirects;8 services active and Redis PONG. One earlier aggregate health sample returned unexpected/account200; direct repeated checks showed302 to/login with no-cache/private and no deletion-card content, and complete final health verification passed. No customer content was printed. Safe HTTP checks do not substitute for owner authenticated acceptance.

G1-19 issue remains the same; G1-03 real-browser acceptance PENDING. Gate1 OPEN; Gate2 NOT STARTED. Previous G1-03/G1-16/G1-17/G1-18 and G1-19 checkpoint/evidence preserved. Google stable-sub/proof lifetime, reset-email recipient, financial retention schema/policy, payment/refund amounts, credit accounting truth, existing media recovery architecture, title/Admin/SSH/uploads/translations unchanged. Private evidence and protected worktree retained pending owner acceptance; older protected worktrees untouched.

One next owner acceptance journey: sign in to the disposable Google-linked test account, open Account, verify with Google Login, leave optional password closed, open final Shrang dialog and Cancel once; reopen and select Delete My Account once. Expect public success confirmation and logout, with old-account access denied (a later Google sign-in may create a new account under existing login rules). A genuine unresolved financial action must instead show its specific visible reason. Do not repeat old G1-16/G1-17 inbox acceptance. STOP; no Gate2 work.


## 2026-09-09 — G1-03 final success-feedback correction / G1-19 continuation

Owner browser evidence: account deletion WORKS, user logged out and reached homepage, but success confirmation was absent. EXISTS BUT INCOMPLETE, bounded final feedback correction only; previous G1-03/G1-18/G1-19 history preserved. Root cause: AccountController already flashes success AFTER logout, session invalidation and CSRF regeneration; welcome/public homepage never rendered that flash. Existing deletion-aware session middleware preserves the new anonymous flash. Controller and all deletion/session backend code remain byte-for-byte unchanged. Homepage now renders the exact existing success flash as a visible role=status notice using existing success styling. Standard Laravel flash expires after the redirected request; no identifier/query parameter, new persistence mechanism or email.

Reused existing protected G1-19 worktree/branch at clean current main270e865326473c5aac65fc6e74ff54541b5a4016 for this G1-03-only continuation; no new worktree. Focused validation:5 tests/47 assertions PASS, including real deletion→homepage visible message→second GET absent, guest state/deleted user/cannot authenticate, ordinary logout absent, failed/unsubmitted deletion absent and existing dialog markup. Chromium6 scenarios/233 assertions PASS verifies Cancel/no POST and Confirm once on password/Google desktop/mobile/RTL. Mandatory isolated sentinel, APP_ENV=testing, SQLite :memory:, no LIVE config/DB and no network/provider calls. Formatting/diff PASS. Application change only welcome.blade.php. No migration, financial/media/job/backend changes or new backup required for this presentation-only change. Same-package ff-only deployment authorized; view cache and exact compiled view opcode only, no service/worker restart. G1-03 final owner acceptance remains PENDING; Gate1 OPEN, Gate2 NOT STARTED. Private evidence: G1-19-DELETION-SIMPLIFICATION/success-feedback.


Deployment evidence: success-feedback application commit **e5ba2bcbba8e99cd616ffbc47801c122fd8c407c** deployed ff-only from270e865; exact tested homepage source adopted. view:cache rebuilt as shrang; compiled welcome view PHP-FPM timestamp/hash verified. Existing bootstrap config/route cache hashes unchanged; worker PID unchanged,8 services active. Anonymous LIVE homepage renders without false deletion success; authenticated success/once-only lifecycle verified synthetically, no real account deletion performed. A necessary graceful PHP8.5-FPM reload cleared persistent temporary auto_prepend probe state detected by the anonymous check; normal homepage response reverified afterward. No worker restart, migration, new backup or backend modification. Future probes must not set auto_prepend_file on the public front controller. This appended governance-only commit records completed deployment. G1-03 final success-feedback owner acceptance PENDING. Next owner test: delete a disposable account and confirm homepage shows 'Your account has been deleted.' once; refresh and confirm it disappears. STOP; Gate2 untouched.


## 2026-09-09 — G1-20 / G1-03 final transactional deletion email

Owner explicitly requires one final transactional email in addition to the protected one-time homepage success message. G1-20 / Gate1 / G1-03 / EXISTS BUT INCOMPLETE / IMPLEMENTED AND FOCUSED TESTED, deployment pending below. All G1-03/G1-18/G1-19 history preserved. Existing protected G1-19 worktree/branch reused at clean current mainaa17bd9400faa51ce89f4cddbcc45bac74fad80b for this bounded continuation; no new worktree. Protection continues pending owner acceptance.

Implementation: new AccountDeletedMail extends existing ShrangTransactionalMail, uses existing notifications queue, afterCommit and standard Laravel SendQueuedMailable retries (5 attempts,30-second timeout,60/300/900-second backoff). The existing locked staged→db_committed transition captures only the current recipient email before User removal and registers one DB::afterCommit callback. No User model, identifier, name, profile or content copied into the mail payload. Concurrent/repeated deletion and recovery cannot register another callback for the same transition; rollback discards it. Accepted/deferred deletion queues nothing until actual user-removal commit. Queue submission failure logs only fixed text and cannot reverse deletion. Provider exceptions propagate to existing queue retries; serialized job processes after the User is gone. No new mail subsystem/outbox/schema or deletion-policy change. Like existing queue/SMTP mail, one logical enqueue is proven; end-to-end exactly-once receipt cannot be guaranteed after ambiguous transport acceptance. A queue outage at initial after-commit submission is logged, not made a deletion blocker; no additional former-user persistence introduced.

Approved subject: 'Your Shrang account has been deleted'. Approved body: 'Hello,' / 'Your Shrang account has been deleted successfully.' / 'If you would like to use Shrang again in the future, you can create a new account at any time.' / 'Thank you for using Shrang.' / 'Shrang'. Existing transactional branding reused; optional signature section preserves all other templates' default Regards/The Shrang Team signature. No button, technical/financial/security/identity detail, deletion email before commit or real email test. Homepage success/session flow and failure behavior unchanged.

Focused validation: **95 tests/903 assertions PASS**: AccountDeletion, GoogleDeletionReauthentication and PasswordResetDelivery only. Covers current recipient/exact copy, one logical enqueue and no replay on repeated finish/delete, after outer commit/rollback, absent mail on no submission/wrong password/backend failure/real financial blocker, deferred completion, serialized retry with missing User, queue failure not reversing deletion, Google/password deletion, logout/cannot authenticate, one-time homepage feedback, existing deletion safety and reset recipient. **Chromium6 scenarios/233 assertions PASS**: Cancel/no POST, Confirm once, Google/password desktop/mobile/RTL. Mandatory isolated sentinel, APP_ENV=testing, SQLite :memory:, no LIVE env/config and network namespace isolation; fake mail/queue or array transport, synthetic data only. Formatting/diff PASS. No unrelated suite. Initial fixture-only errors corrected: existing manual_review is refund_status, and separate synthetic users require distinct email addresses.

No migration, LIVE business-data mutation, actual email/provider action, financial/credit/media/job semantics change or Gate2 work. Existing verified backup reused for code-only/no-migration package; no new backup/restore loop. Same-package ff-only deployment authorized; view cache, necessary PHP-FPM graceful reload to adopt changed code safely (no public auto_prepend probe), and existing graceful queue worker adoption only. Final owner acceptance PENDING until deletion works, homepage confirmation appears, and final email arrives.


G1-20 deployment evidence: application commit **0db5aded8722b15362a544c466b2ebc818b161e6** ff-only deployed fromaa17bd9; tested source hashes match LIVE. view:cache rebuilt as shrang; PHP8.5-FPM gracefully reloaded for fresh opcode adoption, without diagnostic auto_prepend mutation. Existing queue worker gracefully adopted code (PID3739→14743); notifications queue is already consumed. Bootstrap config/route caches unchanged.8 services active; homepage200, guest Account302, Forgot Password200; anonymous homepage has no false deletion confirmation. No real user deletion/email/provider call, migration, new backup or generation job execution by tools. Final governance-only commit records this evidence. G1-20 DEPLOYED / TECHNICALLY VERIFIED / OWNER ACCEPTANCE PENDING; G1-03 final acceptance PENDING, Gate1 OPEN, Gate2 NOT STARTED. Next owner test: delete one disposable Google-linked account and verify logout, one-time homepage success, and exactly one final email at its current address. STOP.


## 2026-09-09 — Gate 1 CLOSED WITH EVIDENCE / final G1-03 owner acceptance

**Current controlling status: Gate 1 — Security and Production Safety — CLOSED WITH EVIDENCE. G1-03: OWNER ACCEPTED / DONE / PROTECTED. G1-07: OWNER-AMENDED / DEFERRED DURING ACTIVE DEVELOPMENT (not implemented/DONE).** Ajmal explicitly accepts the final real-browser account-deletion flow: account deleted successfully; user logged out; homepage displays 'Your account has been deleted.' exactly once; one final deletion email arrives and says a new Shrang account can be created later. This is owner-supplied real-browser/inbox evidence, not an automated LIVE account action. It closes the prior owner-acceptance dependency of G1-03 and final G1-15/G1-16/G1-18/G1-19/G1-20 corrections without erasing their original findings or evidence.

Bounded requirement review uses the newest applicable living entries, not historical OPEN rows. No required Gate-1 issue remains OPEN. The sole unimplemented Gate-1 item is the explicit owner-amended/deferred G1-07; the owner's current instruction and existing v3.1 closure rule allow Gate closure with that amendment. No SSH inspection, access change or claim of completed hardening.

| Requirement / correction | Final controlling status | Closure evidence |
|---|---|---|
| G1-01 | DONE / PROTECTED | G1-FIX-02/03 password/Google throttling and account/session regressions; canonical sections19–20. |
| G1-02, G1-12 | OWNER ACCEPTED / DONE / PROTECTED | 2026-09-08 recorded owner Google Login/legacy confirmation acceptance; preserve stable-sub architecture. |
| G1-03 | OWNER ACCEPTED / DONE / PROTECTED | Current explicit acceptance of deletion, logout, one-time homepage notice and final email; implementation/validation chain below. |
| G1-04, G1-05, G1-06, G1-08 | DONE / PROTECTED within Gate-1 scope | 2026-09-08 Package B technical closure, docs/G1_PACKAGE_B_EVIDENCE.md and docs/SHRANG_RUNTIME_STANDARD.md; application5d5508e0342fcd4c53d69e3341e5bb66c6e928cf. Existing Gate-4/Gate-9 residual work stays in its assigned Gate. |
| G1-07 | OWNER-AMENDED / DEFERRED DURING ACTIVE DEVELOPMENT | Owner requires current SSH/root-password access during development; reaffirmed in this closure instruction. Not DONE, not permanent security acceptance. |
| G1-09, G1-10, G1-11 | DONE / PROTECTED | G1-FIX-01/04/05 privacy, replacement-email verification and neutral reset responses; canonical sections18/21/22; protected title correction applies. |
| G1-13 | OWNER ACCEPTED / DONE / PROTECTED | 2026-09-08 recorded owner title-browser acceptance; established title behavior unchanged. |
| G1-14 | DONE / PROTECTED | Package A executable-upload correction and Package B final Gate-1 upload closure; retain recorded scope/validation limits. |
| G1-15, G1-16, G1-18, G1-19 | OWNER ACCEPTED / DONE / PROTECTED for final G1-03 flow | Existing Shrang confirmation, Google deletion proof and final safe deletion/feedback corrections; current end-to-end owner acceptance resolves the previous pending acceptance. |
| G1-17 | OWNER ACCEPTED / DONE / PROTECTED | Owner-confirmed Forgot Password inbox receipt already recorded in G1-18 intake; recipient regression remains passing. No repeat test requested. |
| G1-20 | OWNER ACCEPTED / DONE / PROTECTED | Final transactional email implemented/deployed and current owner confirms one receipt with approved create-again wording. |
| TMP-CAPACITY-01 Gate-1 dependency | DONE / PROTECTED | Prior infrastructure/recovery/worktree policy closure. Monitoring remains OPEN under G9-07/G9-11, not a new Gate-1 blocker. |

Exact deployed baseline verified before this governance edit: clean main **9d01ea71999ee9795ab064c63cb69915a15f98da**. Private G1-20 deployment record matches that HEAD; application **0db5aded8722b15362a544c466b2ebc818b161e6** and recorded tested source hashes match the deployed checkout. Only governance differs between application/final deployed commits. G1-19 final application f8b0ca468fe7c457018adb49489936565902faf9; homepage feedback e5ba2bcbba8e99cd616ffbc47801c122fd8c407c; G1-20 application0db5ade. Previous evidence preserved: G1-19 focused255 tests/2919 assertions, Chromium6/233, Redis7; homepage feedback5/47 plus Chromium6/233; G1-20 focused95/903 plus Chromium6/233. These are prior passing counts, not suites rerun in this closure. G1-20 deployment verified source, view cache, PHP-FPM/worker adoption,8 healthy services and home/Account/Forgot Password boundaries. Current owner acceptance supplies the previously missing final real-browser/inbox evidence. Standard queue/transport delivery limitations recorded under G1-20 remain unchanged; no new infrastructure guarantee is inferred.

Governance-only closure: canonical v3.1, index and applicable registers updated; application/config/schema/public assets untouched. No test suite, migration, database/provider/mail/account action, cache rebuild, service restart/reload, SSH change or worktree cleanup. Existing protected worktrees/evidence remain retained for separately scoped retirement review; owner acceptance does not authorize force-removal or bypass ignored-file review. Historical OPEN/pending statements remain dated evidence and are superseded by this entry. Gate0 remains CLOSED WITH EVIDENCE; final product acceptance remains NOT RECORDED. **Exact next Gate: Gate 2 — Payments, Credits, and Cost Control; NOT STARTED in this package. Gates2–9 remain OPEN. STOP.**


## 2026-09-09 — Gate 2 activated / G2-02 and G2-03 verified cost-control blocker

Owner now activates **Gate 2 — Payments, Credits, and Cost Control — OPEN / ACTIVE**. Clean main verifieded5ea3de2cd77d60deeb696b60919f06e8268eec before this governance-only record. Gate1 CLOSED WITH EVIDENCE and G1-03 protection remain intact; G1-07 OWNER-AMENDED / DEFERRED, SSH untouched. Only Gate-2 requirements and directly relevant code/schema inspected. No Gate3+ work.

| ID | Classification | Current evidence | Exact required action |
|---|---|---|---|
| G2-02 | EXISTS BUT BROKEN/RISKY | LIVE276 usage rows,276 NULL provider costs,0 known costs; raw SQL SUM=NULL. Existing nullable decimal provider_cost_usd has no model/rate/version/cost-kind or authorized-exposure columns. AIService drops all cost/token metadata when calling tracker; tracker accepts a cost but defaults NULL and catches persistence failures. Successful adapters do not return a settled monetary charge; no trustworthy price schedule present in existing AI config/registry. | Add explicit per-request cost basis and separate authorized/estimated exposure from actual settled cost; preserve unknown historical costs. Capture safe provider metadata and cover every paid provider call; never invent prices or write estimates into actual-cost column. |
| G2-03 | EXISTS BUT BROKEN/RISKY | Database daily_spend_cap_usd=50. GenerationBillingService sums today's nullable cost before credit reservation and checks recorded total only; no global reservation of in-flight provider exposure, no projected-request amount. Direct Gemini cover/theme calls bypass AIService logging. | Atomically authorize/reserve trustworthy maximum exposure at the provider-call boundary, reconcile actual/unknown outcomes, enforce cap under concurrency and deny unknown authorization. NULL must not silently count as zero. |
| G2-04 | EXISTS BUT INCOMPLETE | Per-user hourly RateLimiterService exists (20 authenticated/3 guest attempts), distinct from external provider quota; no authoritative external quotas established in registry. | Obtain actual project/model quota evidence; implement bounded provider concurrency/rate/429 controls and operational thresholds without invented values. |
| G2-05 | EXISTS BUT INCOMPLETE | Existing CreditService user/reservation locks, matching debit checks, durable-output completion and GenerationTerminalService release paths exist. | Preserve them and complete the formal Song/Bed/Cover/Reel/enabled Upload/regeneration reserve→output→charge/release matrix. No balance/ledger mutation for investigation. |
| G2-06 | EXISTS BUT INCOMPLETE | Reservation replay protection exists per generationJobId; creation endpoints create a new job before reservation. Endpoint-level repeated-request closure matrix absent. | Prove all paid-entry idempotency/repeated-click paths, including distinct concurrent requests; do not equate per-job ledger idempotency with request deduplication. |
| G2-01 | EXISTS BUT INCOMPLETE | Both credits/buy hosted checkout and credits/checkout PaymentIntent routes/controllers remain executable. Existing order/webhook grant/refund locks and traceable records are protected. | Reconcile both live purchase paths against unified payment-flow requirement before consolidation or explicit amendment. |
| G2-07 | OWNER DECISION REQUIRED | Cached app timezone UTC; historical/current register has no approved cap-day timezone. | Owner confirms cap-day timezone; runtime default is not owner approval. |
| G2-08 | OWNER DECISION REQUIRED | Future abandoned-order lifecycle is unclosed; existing historical unpaid cleanup remains separate M-01. | Approve expiry/reconciliation policy using provider-confirmed payment state; never mutate paid truth based solely on local age. |
| G2-09 | EXISTS BUT INCOMPLETE | Verified webhook/refund/dispute handling and immutable credit actions exist; actionable lifecycle monitoring remains unclosed in current register. | Add safe pending/failure/processing and refund/dispute monitoring with actionable delivery; no payment-loss inference from aggregate status alone. |
| M-01, M-03, M-05 | POSTPONE | Historical unpaid cleanup, automatic partial-refund proportional credits, and future provider modes remain explicitly postponed. | No action without their separate authority/policy; preserve evidence and existing manual-review behavior. |

LIVE verification used PDO with explicit READ ONLY transaction and rollback; only information_schema column descriptions, aggregate usage counts, allowlisted cap value and cached timezone emitted. No identifiers, content, credentials or provider response bodies. Historical273 count remains historical; current276/276 replaces it only for this dated observation. A nullable-cost aggregate does not measure actual money spent; the $50 cap cannot be represented as effective provider-spend protection. Current cached UTC is verified configuration, not a resolved G2-07 policy. No historical cost backfill, balance correction, provider call or payment action.

**Highest-priority selected package: G2-02 with its direct G2-03 authorization dependency. STOPPED at the owner's schema-migration boundary; no implementation or application deployment.** The complete correction needs durable, separately typed request-authorized/estimated exposure and actual cost with pricing provenance and request identity; current usage schema contains only nullable actual-cost decimal and basic usage fields. A schema extension for these distinct monetary meanings requires migration authorization under this prompt. Exact migration must be reviewed before execution; no table/column changes performed or final migration design asserted here. Existing registry/config supplies no verified price basis; obtain it rather than invent rates. Owner must also confirm cap-day timezone (current UTC) and authorize the migration-required package. A NULL-only historical-sum check would not account for concurrent in-flight calls or direct untracked provider calls and must not be presented as full cap enforcement. No independently verified critical accounting corruption was established that would justify substituting an unrelated implementation. Existing credit locks/ledger truth remain protected; this observation is not blanket financial closure.

Tests run:0, because stopped before implementation. No broad suite, no LIVE MySQL tests, no synthetic or real financial writes. No application deployment, cache/service/worker change, SSH or protected Gate-1 modification. This commit records governance only; risk remains OPEN and paid-call behavior is unchanged, not newly fail-closed. Exact next package: G2-02/G2-03 migration-authorized trustworthy per-call cost/exposure recording and fail-closed provider authorization, with isolated concurrency/rollback/unknown-cost and relevant credit/payment regressions. Gate2 remains OPEN; Gate3 NOT STARTED. STOP.
