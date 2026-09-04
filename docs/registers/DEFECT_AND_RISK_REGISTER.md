# Defect and Risk Register

## 2026-09-04 — v3.0 current open-risk reconciliation

This dated entry supersedes the 2026-09-03 “technical blocker count 0” conclusion as current status without deleting it. Later owner real-user defects and the strict Gate-by-Gate requirement audit prove that Product Gates remain OPEN. Completed bounded work remains protected.

| Status | Severity | Gate | Risk / unfinished requirement | Evidence / truth boundary | Required disposition |
|---|---|---:|---|---|---|
| OPEN | Critical | 0, 9 | Premature Final-QA/current-readiness conclusion | Prior QA recorded 279/280 passing and later owner testing found real Create/Studio defects. | Preserve historical evidence; use v3 requirement-level closure and final acceptance only after Gates 0–8. |
| OPEN | Critical | 1 | Account/login/runtime security closure incomplete | Login throttling, active-session enforcement proof, Google identity/linking, deletion semantics, upload safety, runtime paths, secure cookies/proxies, and server-access proof remain incomplete or unproven. | Resolve in Gate 1; do not infer current server state. |
| OPEN | Critical | 2 | Payment/cost/capacity closure incomplete | Multiple payment entry paths require unified-flow reconciliation; cost completeness, effective caps, quotas, capacity, concurrency, repeated clicks, timezone, monitoring, and abandoned-order lifecycle remain open. | Resolve or explicitly owner-amend applicable original requirements. |
| OPEN | Critical | 3 | Automatic stale recovery and monitoring incomplete | Existing monitor foundations do not prove bounded/indexed Redis-aware reconciliation or alarms at scale. Typed Retry, cancellation/recovery, and failed-job retention remain unresolved. | No manual per-user cleanup architecture. Prior report of three incident jobs is **NEEDS FACTUAL VALIDATION**. |
| OPEN | Critical | 4 | Media lifecycle/cleanup incomplete | Orphan/superseded/dangling/account-deletion reconciliation, retention, mappings, incident media, old-URL revocation, and object-storage/CDN decisions remain open. | Read-only inventory and dry-run before any bounded deletion. |
| OPEN | High | 5 | Owner correction acceptance and state matrix incomplete | Commits `2e3b7a5`, `c64c053`, `590f2f0`, `96aa3f0`, and `9cece45` are post-QA correction evidence. Exact `9cece45` browser acceptance remains outstanding. | Protect corrections; Correction 1B remains NOT STARTED. |
| OPEN | High | 6 | Moderation release policy incomplete | Reporting/hide/restore/audit are DONE / PROTECTED. Original audited delete and publishing/blocked-content policy need proof or amendment. | Prompt-abuse filtering is PENDING OWNER DECISION, not proven original v1.0 scope. |
| OPEN | Critical | 7 | Full localization and RTL incomplete | Exposed interface choices exceed proven `en`/`ps`/`fa` interface support and some fall back to English; hard-coded strings and cross-surface RTL remain. | Decide launch locales; reconcile selectors, translations, email/overlay RTL, and provenance amendment. |
| OPEN | High | 8 | Completion-feature scope unresolved | Outage/status, receipts, My Clips search/sort, unified media/dashboard proof, Reel thumbnails, and expansion decisions remain. | Bed Music is delivered/protected; pending decisions are not amendments. |
| OPEN | Critical | 9 | Zero-failure/browser/launch closure incomplete | Required zero-failure regression, browser JS/runtime-user coverage, SEO, responsive/RTL, rollback, storage, monitoring, backups, email, and owner acceptance remain. | Gate 9 runs last. |

Current Product Gate blocker count is not represented as zero. All Gates 0–9 are OPEN until their closure packets satisfy v3.0.

## 2026-09-03 — Final Product QA blocker closure and non-blocking maintenance boundary

| Status | Severity | Gate | Classification | Evidence | Impact | Resolution / boundary |
|---|---|---|---|---|---|---|
| CLOSED | High | Gates 2, 3, 5, 9 | Final-QA stale Reel blocker — reconciled | Exactly one running 0% Reel job with two attempts had no queued/reserved Redis work, no FFmpeg process, no linked/managed Reel output, no debit, and one expired held five-credit reservation. Atomic reconciliation set the job failed and reservation released; balance/spendable remained 0, ledger count remained 36, and clip/media remained unchanged. | Indefinitely running Reel state removed without inventing or destroying credit truth. | CLOSED. Verified pre/post database+media backups passed and the owner-only pre-change rollback checkpoint remains valid. |
| POSTPONED | Low | Gates 2, 9 | Historical stale Pending rows — cleanup only | LIVE Stripe read-only verification found 10/10 objects: two PaymentIntents `requires_payment_method` with amount received 0 and eight Checkout Sessions expired/unpaid. Successful 0; ambiguous 0; customer-money blockers 0. | No customer paid without a Shrang grant; local Pending presentation is historical only. | Preserve rows until a separately authorized cleanup decision. Not a Final Product QA blocker. |
| POSTPONED | Low | Gate 9 | Obsolete Retry wording assertion | Final bounded regression: 280 tests / 2,266 assertions, 279 passed; one test expects obsolete wording while accepted disabled Retry presentation and authoritative safety tests pass. | Test wording drift only; no unsafe retry or user-function defect. | Correct only in a later maintenance task. Not a product blocker. |

Final Product QA technical blocker count: **0**. Pashto pronunciation/dictionary refinement, historical provider/log retention cleanup, partial refunds, off-server backup, provider monitoring/quota maturity, and other constitutionally postponed expansion remain non-blocking maintenance.

## 2026-09-02 — ADMIN-FINAL acceptance and Admin Improvement program closure

| Status | Severity | Gate | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED / OWNER ACCEPTED | Low | Gates 1, 6, 9 | TECHNICALLY COMPLETE → COMPLETE / OWNER ACCEPTED / CLOSED | `5bb5bee23de2ec1084667bbe8968b473de66eba4` completed the bounded ADMIN-FINAL technical correction; `565821e3322680ab4d2bf30dfd7ad24363dc98f4` completed the final owner-UI density correction. Owner acceptance was still pending at those checkpoints. Ajmal subsequently stated: “ADMIN-FINAL approved.” This newer evidence supersedes any ambiguous reading of the prior phrase `owner final desktop acceptance YES`. | ADMIN-FINAL blockers: 0. The overall Admin Improvement program is COMPLETE / OWNER ACCEPTED / CLOSED. Only a genuinely new Critical regression found during final product QA may reopen its specifically affected package. Final end-to-end product QA is NOT STARTED. |

## 2026-09-02 — ADMIN-FINAL owner-UI density correction technically closed

| Status | Severity | Gate | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| TECHNICALLY CLOSED / OWNER FINAL UI ACCEPTANCE PENDING | Low | Gates 6, 9 | EXISTS BUT INCOMPLETE → COMPLETE | Commit `565821e` reuses existing compact informational cards for the six AI Usage metrics and separates Audit Log Target / Context from Change with scoped presentation only. Focused isolated tests passed 15/211; LIVE render/health passed with zero mutating SQL. No data, query, presenter, authorization, action, or business logic changed. | ADMIN-FINAL technical blockers: 0. Ajmal final desktop acceptance is required. Final end-to-end product QA remains NOT STARTED. |

## 2026-09-02 — ADMIN-MOD moderation/reporting gap closed

| Status | Severity | Gate | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED / OWNER ACCEPTED | High | Gates 1, 4, 6, 9 | MISSING → COMPLETE / OWNER ACCEPTED / CLOSED | `147e087c0fe441481816a9aba149976cd20c8172` closes missing report persistence/intake, Admin moderation queue, moderation-specific hide/restore enforcement, durable decisions, and action-specific atomic actor/before/after/reason evidence. Authenticated intake is eligibility-, allowlist-, size-, duplicate-, and throttle-bounded. Hidden content fails closed publicly without altering owner visibility or destroying content; owner republishing cannot bypass the restriction; preserved UUID-value evidence survives missing/deleted clips or reporters. Evidence: 61 tests / 578 assertions PASS under guarded SQLite `:memory:`; LIVE migration/health passed with unchanged existing clip/Discover state and zero real moderation actions. After desktop review of the deployed Moderation page, Ajmal stated: “its ok, go ahead”. | ADMIN-MOD is COMPLETE / OWNER ACCEPTED / CLOSED. No ADMIN-MOD-2 or additional moderation package is opened. Automated bans, strikes, AI moderation, Admin hard-delete moderation, appeals, analytics, and other expanded policy systems remain outside this closed package. Next: `ADMIN-FINAL — final Admin performance / owner acceptance`, NOT STARTED. |

## 2026-09-02 — ADMIN-FIN-3B risk and parent ADMIN-FIN phase closed

| Status | Severity | Gate | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED / OWNER ACCEPTED | High | Gates 1, 2, 6, 9 | EXISTS BUT BROKEN/RISKY → COMPLETE / OWNER ACCEPTED / CLOSED | `5dfb623b07e7fb3541048918e0eb81e355ae3a32` ensures new orders persist nullable purchased-credit and package-name snapshots before provider dispatch and grant only from the immutable credit snapshot. Later mutable package changes cannot rewrite entitlement/history. Legacy NULL-snapshot initial fulfillment fails closed with zero guessed grants; no historical backfill occurred and 12/12 pre-existing orders remained NULL. Evidence: 53 tests / 574 assertions PASS under guarded SQLite `:memory:`; LIVE migration/health and unchanged financial aggregates passed. Ajmal stated “ADMIN-FIN-3B approved”. | ADMIN-FIN-3B is closed. ADMIN-FIN-1, ADMIN-FIN-2, ADMIN-FIN-3A, and ADMIN-FIN-3B together close `ADMIN-FIN — Financial-control safety`: COMPLETE / OWNER ACCEPTED / CLOSED. Do not open ADMIN-FIN-4. Partial refunds, new currencies, subscriptions, coupons/discounts, historical reconstruction/backfill, restrictive package→order foreign-key hardening, new payment products, provider redesign, and additional financial features remain POSTPONED, not current blockers. Next is `ADMIN-MOD — Moderation/reporting`, NOT STARTED. |

## 2026-09-02 — ADMIN-FIN-3A Credit Package control risks closed

| Status | Severity | Gate | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED / OWNER ACCEPTED | High | Gates 1, 2, 6, 9 | EXISTS BUT BROKEN/RISKY / EXISTS BUT INCOMPLETE → COMPLETE / OWNER ACCEPTED / CLOSED | `37be6226757109ca20e561c36f282b632c365a77` closes float price rounding, unsafe technical bounds, unsupported currency acceptance, inactive-package checkout, blind status toggles, same-form duplicate Create submission, insufficient package-specific audit evidence, non-atomic package/audit mutation, and unconfirmed material changes. Explicit status requests are idempotent; separate forms may intentionally create similar packages; obsolete Stripe Price ID editing is removed while existing IDs and used-package delete protection are preserved. Evidence: 30 tests / 310 assertions PASS under guarded SQLite `:memory:`; no real Stripe calls, migration, or LIVE package/financial writes. Ajmal stated “ADMIN-FIN-3A approved”. | Purchase snapshots were not implemented. `ADMIN-FIN-3B — immutable purchase snapshots` remains NOT STARTED / MIGRATION NOT AUTHORIZED. No historical financial reconstruction or inferred package/order backfill; foreign-key package deletion hardening is POSTPONED; no new currencies, subscriptions, coupons, or package types. |

## 2026-09-01 — ADMIN-FIN-2 unsafe Admin refund mutation risk closed

| Status | Severity | Gate | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED / OWNER ACCEPTED | Critical | Gates 1, 2, 6, 9 | EXISTS BUT BROKEN/RISKY → COMPLETE / OWNER ACCEPTED / CLOSED | `15dba618f76628376078d2ac6574aa7260f7fa9f` leaves exactly one executable Full Refund initiation route and one authoritative Admin Stripe dispatch. Server eligibility, a non-editable amount, a trimmed 5–1000-character reason, deterministic Stripe idempotency, safe acting-Admin audit evidence, and webhook-only final financial truth replace the former partial amount, manual refund/dispute/status rewrite, generic correction, payment-route credit adjustment, `manualAdjust()` coupling, and parallel form/path. Evidence: 34 tests / 277 assertions PASS under guarded SQLite `:memory:`; no migration, real Stripe call, or LIVE refund/payment/credit mutation. Ajmal decided “ADMIN-FIN-2 approved.” | Admin supports safe Full Refund only. Partial refunds are POSTPONED until an explicit proportional-credit/refund policy is approved; this is policy scope, not an ADMIN-FIN-2 defect. Preserve all historical containment/pending evidence. `ADMIN-FIN-3 — Credit Package safety` is NOT STARTED. |

## 2026-09-01 — ADMIN-FIN-1 manual credit-adjustment risks closed

| Status | Severity | Gate | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED / OWNER ACCEPTED | High | Gates 1, 2, 6, 9 | EXISTS BUT BROKEN/RISKY → COMPLETE / OWNER ACCEPTED / CLOSED | `76654f493a508cc0e3a7e1f1737c0fdddc5394f8` closes ambiguous signed input, weak validation, missing actor/balance proof, missing durable adjustment identity, duplicate execution, non-atomic evidence, and incomplete owner history for the existing Admin user-credit control. The UUID credit-transaction primary key is the durable uniqueness boundary; balance, ledger, and linked structured financial audit commit or roll back together. Evidence: 20 tests / 211 assertions PASS under guarded SQLite `:memory:`. | Ajmal decided “ADMIN-FIN-1 approved.” Existing Admin deductions may leave a negative balance; this owner-accepted existing behavior was preserved and is a separate future policy decision, not a defect under current governance. Payment/refund mutation and Credit Package controls remain outside this closure. `ADMIN-FIN-2` is NOT STARTED. |

## 2026-09-01 — ADMIN-5 Settings and AI-mode risks closed

| Status | Severity | Gate | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED / OWNER ACCEPTED | High | Gates 1, 2, 5, 6, 9 | EXISTS BUT BROKEN/RISKY / EXISTS BUT INCOMPLETE → COMPLETE / OWNER ACCEPTED / CLOSED | Initial package `de17273ee74a22191bb471db7766a536f385a2b8` closed unsafe/dead editable-setting exposure and validation/usability gaps. Correction `4d9489f1f5a33d54fd8d972a425cb946dd9a6535` removed the silent Developer Lyria Pro 60-second fallback for unsupported persisted Song/Bed modes; missing settings retain their intentional defaults, supported modes retain exact provider/model/duration semantics, and invalid stored modes raise a safe deterministic exception before HTTP dispatch. Final evidence: 40 tests / 261 assertions PASS under guarded SQLite `:memory:`. | Ajmal decided “ADMIN-5 approved.” Preserve historical pending/audit entries as checkpoint evidence. No migration, LIVE settings change, provider call, or payment/credit/user/media/verification side effect occurred. `ADMIN-FIN — Financial-control safety` is next but remains unstarted and separately governed. |

## 2026-09-01 — Refund/dispute accounting risk closed

| Status | Severity | Gate | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED | Critical | Gate 2 | EXISTS BUT INCOMPLETE → COMPLETE / DEPLOYED / CLOSED | Commit `3cdeccadea3e7f4374ae0c641f82c85dc323ce9b` is deployed against current HEAD. Confirmed full refunds and final dispute losses reverse only the linked purchased-credit grant exactly once; dispute wins restore only an existing proven Shrang dispute reversal; duplicates remain idempotent; missing/ambiguous linkage and conflicting refund/dispute sequences fail closed with no additional balance mutation; unrelated users/orders remain protected. Isolated evidence: 32 tests / 139 assertions PASS. | No remaining Critical payment-lifecycle blocker was identified within this package. Partial refunds remain manual review. No real refund, dispute, payment, LIVE credit mutation, migration, or historical financial repair occurred during validation. Preserve older staging-only and historical-uncertainty entries as evidence for their checkpoints. |

## 2026-09-01 — New unsafe diagnostic source prevention closed

| Status | Severity | Gate | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED for new unsafe sources | High | Gates 1, 2 | HIGH RISK CONFIRMED / EXISTS BUT BROKEN/RISKY → NEW UNSAFE SOURCE PREVENTION FIXED / CLOSED | Commit `e0c294fbe2b6839c3a56ab8eb6e8cb63c90a9c15` applies bounded source controls to the proven active support, provider, generation, AI Usage, Reel/subprocess, payment, and webhook diagnostic sinks. New normal writes retain safe failure categories and allowlisted provider metadata; Admin Jobs/AI Usage and Studio failure presentation remain useful. Isolated evidence: 33 tests / 190 assertions PASS; LIVE health PASS after one worker restart. | No historical cleanup occurred. Historical raw DB rows and legacy logs, full `webhook_events.payload` retention, unbounded historical diagnostic retention, retention policy, and the owner-accepted Stripe transcript exposure remain separate POSTPONED risks. No payment semantics, user-visible behavior, provider/model, verification, user, media, or credential state changed. |

## 2026-08-31 — Governance source-of-truth defect closed

| Status | Severity | Gate | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED | High | Gate 0 | EXISTS BUT BROKEN/RISKY — governance/source-of-truth reconciled | Repository governance now identifies the owner-approved Development Constitution v2.2 and subordinate Admin Improvement Sub-Constitution v1.3, with a concise governance index and fresh-session instructions. Status precedence explicitly preserves embedded handover snapshots as history while requiring newest living-register and verified LIVE/Git evidence for current state. The centralized test-safety barrier remains mandatory. | Do not rewrite historical register rows or use older OFF/pending/open checkpoint prose to regress later backup, Admin, verification, or credential-drift closure evidence. Future governance changes require explicit owner authority. |

## 2026-08-31 — Deployment credential-source drift re-audited and closed

| Status | Severity | Gate | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED — historical register item stale | High at historical checkpoint; no current defect | Gate 9 | NO CURRENT DRIFT / REGISTER ITEM STALE / CLOSED | The preserved 2026-08-23 finding recorded a real checkpoint where cached Laravel database configuration authenticated but raw `.env` database credentials did not. A current secret-safe read-only re-audit at exact clean HEAD `0ed427f900fe9bb58dfd64b197a15b152a0582c5` found every explicitly supplied affected `.env` database key matches cached Laravel configuration; both sources independently passed authentication using only `SELECT 1`; and no process, worker systemd `EnvironmentFile`, literal worker-unit, or identified Apache DB override exists. CLI, web, and worker effective sourcing is consistent; the worker is active with zero observed DB-authentication failures, LIVE homepage returned 200, and Redis queues were 0/0/0. A normal future config-cache rebuild would not change the effective database configuration on current evidence. | No credential/configuration correction, credential rotation, config-cache rebuild, or worker restart is required. Preserve the historical finding as valid for its date; current evidence closes it and it must not remain an active Gate 9 blocker. |

## 2026-08-31 — LIVE verification rollout risk closed

| Status | Severity | Gates | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED / LIVE ACTIVE | Critical | Gates 1, 2, 5, 9 | EXISTS BUT INCOMPLETE → COMPLETE / KEEP / PROTECT | The previously accepted verification mechanics, access-isolation fix, and success-confirmation fix were activated successfully. Effective LIVE policy is master ON, restrict-unverified ON, require-verification-for-generation ON, allow-existing-unverified-login ON, activated at `2026-08-31T03:51:30+00:00`. Verified Admin health, unverified restrictions, and public access passed. Final governance read-only confirmation at exact HEAD `ea0dbf66aed58a8304f581c7f42ad8204a40dffc` matched the policy and sole verified active Admin invariant. | No rollback, bulk email, policy change, application change, or corrective action belongs to this closure. Existing unverified users may still log in by explicit policy but remain restricted; future policy changes require separate owner approval. |

## 2026-08-30 — Verification success-confirmation issue closed

| Status | Severity | Gates | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| FIXED / CLOSED | Low | Gates 1, 9 | EXISTS BUT INCOMPLETE → FIXED / CLOSED | Commit `a4c60297f031bc683dc4c790201e0c56954fc77b` removes the authenticated Login→Dashboard intermediate redirect that consumed the success flash. Existing flash and Dashboard notice conventions are reused. Isolated SQLite `:memory:` validation passed 37 tests / 256 assertions: authenticated success and one-time display PASS; guest flow preserved; invalid/expired links show no success; already-verified behavior remains safe/idempotent; security regressions PASS. LIVE master-OFF validation returned Homepage/Login/verified Admin Dashboard 200, policy rows 0, ordinary Dashboard false-success NO, and mutating SQL 0. | Verification activation remains NOT AUTHORIZED. The known access-isolation MUST-FIX and this SHOULD-FIX item are closed, but overall rollout readiness requires a separate current-evidence decision. |

## 2026-08-30 — Verification access-isolation blocker closed

| Status | Severity | Gates | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED — specific access-isolation blocker | Critical | Gates 1, 9 | EXISTS BUT BROKEN/RISKY → FIXED / CLOSED | Commit `c934c570f5682756084e804e45aefceaed4838af` extends the existing verification enforcement to authenticated private media delivery and the clip-status, job-status, and download APIs. Focused isolated suites passed 36 tests / 235 assertions: master OFF preserves access and authorization; master ON permits verified owners and blocks unverified authenticated users; cross-user and guest private access remain blocked; legitimate public media remains available. LIVE master-OFF regression checks passed with zero policy rows and zero mutating SQL. | Verification master remains OFF and activation is NOT authorized. The separate successful-verification confirmation UX item below remains OPEN / SHOULD FIX BEFORE ACTIVATION; prior NOT READY evidence remains valid for its checkpoint. |

## 2026-08-30 — Verification success confirmation usability observation

| Status | Severity | Gates | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| OPEN — SHOULD FIX BEFORE ACTIVATION | Low | Gates 5, 9 | EXISTS BUT INCOMPLETE — possible visible confirmation gap | Real signed-link verification succeeded and the Admin account has the correct verified timestamp, but after clicking once while already logged in the owner reached the normal Shrang dashboard without noticing a clear explicit success confirmation. No security, binding, account-state, or data-integrity failure is present; impact is user uncertainty only. | Do not reopen verification mechanics or fix incidentally. Address only through a separately approved bounded UI task and acceptance before activation readiness is reconsidered. |

## 2026-08-30 — ADMIN-4 owner-review presentation risks closed

| Status | Severity | Gates | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED / OWNER ACCEPTED | Medium | Gates 3, 6, 9 | EXISTS BUT INCOMPLETE — smallest visible corrections completed | Original ADMIN-4 `f77abfa` passed post-incident revalidation: Jobs filters/search/pagination and fail-closed retry remained protected at 4 SELECTs; AI Usage metrics/filters/pagination/bounded aggregates remained protected at 7 SELECTs. Initial owner review found Jobs failure/retry wording insufficiently clear; `f118853` added owner-facing generation, completion, Failure Reason, Action, and truthful unavailable-retry wording with sanitized fallback. Initial AI Usage review found labels/time periods too technical; `31abd69` added the accepted owner labels while preserving timeout, cost, filters, aggregation, and sanitization semantics. | Ajmal decided “ADMIN-4 approved.” Final status is COMPLETE / OWNER ACCEPTED / CLOSED. No destructive power was added; ADMIN-5 or any other phase requires separate evidence-based selection and approval. |

## 2026-08-30 — ADMIN-3 owner-review incompleteness closed

| Status | Severity | Gates | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED / OWNER ACCEPTED | Medium | Gates 6, 9 | EXISTS BUT INCOMPLETE — smallest visible completion | Post-incident technical revalidation passed, but initial owner desktop review found the Users list did not directly show verification state. Approved commit `8e83268` adds only one Verification column from already-selected `users.email_verified_at`; focused tests pass 6/91, LIVE index remains 2 queries/30 rows with zero Clip hydration, no N+1, migration, LIVE write, user mutation, verification activation, or email. | ADMIN-3 is protected and closed. ADMIN-4 remains a separate package requiring revalidation and acceptance. |

## 2026-08-30 — Local backup/PITR coverage risk closed

| Status | Severity | Gates | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED for current local policy | Critical | Gates 4, 9 | EXISTS BUT INCOMPLETE — completed | Fixed current DB/media artifacts are replaced only after checksum and isolated restore/extraction verification; measured structure/business-count floors and prior-manifest tolerances refuse catastrophic replacement. Six-hour cron, MariaDB ROW binlogs, 72-hour expiration, `sync_binlog=1`, and disposable PITR proof are operational. | Off-server/provider backup is not configured and remains a separate future resilience decision. Incident evidence is preserved; lost-window recovery remains unresolved. |

## 2026-08-27 — Admin User Detail Clip count hydration corrected

| Status | Severity | Gates | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED technically on LIVE | Medium | Gates 6, 9 | EXISTS BUT BROKEN/RISKY — performance fix | The largest account previously hydrated 108 Clips only to count them, then hydrated 20 again for display: 128 Clip models across 3 controller/render queries. Application commit `9de9385` uses SQL count plus 15-row pagination and four new bounded history queries: 8 constant detail queries and 15 displayed Clip models, with zero count-only hydration. Users index is 2 queries with aggregate clip/failed subqueries and zero Clip hydration. | Query total grows 3→8 because ADMIN-3 adds four current-data investigation histories; pattern is constant with no N+1. Owner desktop acceptance pending. |

## 2026-08-27 — ADMIN-2 desktop table-width usability defect corrected

| Status | Severity | Gates | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED technically on LIVE | Medium | Gates 6, 9 | EXISTS BUT BROKEN/RISKY — shared presentation fix | Root cause D: the shared 860px page cap, nowrap table cells, inconsistent inner overflow, and clipped outer Admin overflow combined to push routine right-side information/actions too far away. Application commit `671c66a` scopes full available width and overflow fallback to six approved table/list pages. | All columns/data/actions/filters preserved; owner final desktop acceptance pending; no ADMIN-3 work. |

## 2026-08-27 — My Clips failed-card regression closed

| Status | Severity | Gates | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED technically on LIVE | High | Gates 5, 9 | EXISTS BUT BROKEN/RISKY — regression fixed | Commit `8b09fd9` added a reason paragraph and per-card presenter work. Owner-approved `c59066f` restores the exact prior Dashboard controller/view behavior; three failed cards measure 6 queries and zero diagnostic queries instead of 13/7. | Failure details remain in Studio; Admin Retry remains disabled/fail-closed; no other UI change authorized; OWNER MOBILE/DESKTOP ACCEPTANCE PENDING |

## 2026-08-27 — Failed-state presentation defect closed

| Status | Severity | Gates | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED technically on LIVE | High | Gates 2, 3, 5 | EXISTS BUT BROKEN/RISKY — bounded presentation fix | Tested commit `8b09fd9` replaces raw user-facing job errors and speculative/blanket credit claims with allowlisted existing-evidence messages, neutral billing wording unless release is proven, and a non-actionable Admin Retry control matching the existing fail-closed backend | Historical unknowns remain unknown; billing history unchanged; no provider/queue/lifecycle/retry architecture changed; OWNER BROWSER ACCEPTANCE PENDING |

## 2026-08-27 — Single legacy zero-media Ready state corrected

| Status | Severity | Gate | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED — exact misleading clip state | High | Gates 2, 4, 5 | EXISTS BUT BROKEN/RISKY — fixed for one bounded row | Sanitized case `4450ceee86a9` was created under legacy ordering that marked job/clip successful before durable media verification. Provider response had empty audio data/no URL; no MediaAsset or expected file ever existed. Owner-approved exact row changed ready→failed. | GenerationJob remains historical `done`; reserved/charged metadata remains 10/10 while reservation/debit/usage rows are absent. Historical billing truth is UNKNOWN and no financial correction was made. |

## 2026-08-27 — Detached generation state corrected; unsafe Retry closed

| Status | Severity | Gate | Classification | Evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED — misleading active state for exact bounded set | High | Gates 2, 3 | EXISTS BUT BROKEN/RISKY — fixed | Owner-approved 181/181 detached Song/Bed jobs terminalized with their processing clips; exactly 46 held reservations released; zero debit, balance, payment, media, provider, usage, or queue side effects. Global pending/running and processing counts are zero. | Historical cause is not fully proven: 135 dispatch-vs-queue-loss unknown; 30 exhausted lack failed-queue history; 16 are proven failed-queue terminal mismatches. Continue monitoring new lifecycle events. |
| CLOSED — generic Admin Retry unsafe | High | Gate 3 | EXISTS BUT BROKEN/RISKY — fail-closed fix | Commit `484174a` removes generic reconstruction/dispatch and refuses retry when complete original parameters are unavailable. Song, Bed, Cover, Reel, zero-dispatch/state/credit, and admin authorization tests pass. | Type-aware replay remains unavailable; do not claim retry/recovery is implemented. A future design requires complete persisted parameters and separate approval. |

## 2026-08-26 — LIVE Pronunciation Governance Foundation

| Status | Severity | Gate | Classification | Resolution / evidence | Remaining boundary |
|---|---|---|---|---|---|
| CLOSED technically on LIVE | High | Gates 7, 9 | EXISTS BUT BROKEN/RISKY — active unreviewed hints could influence generation | The tested Language Hints governance foundation is deployed. All 10 retained legacy Pashto rules are draft/review-required; approved count 0 and replacement count 0. Only active+approved+general-scope rules can affect generation; material edits reset review. | OWNER ADMIN ACCEPTANCE PENDING. Do not approve `لمر` or bulk-add candidate vocabulary during deployment. Historical Pashto Lyria false-positive remains POSTPONED. |

Date: 2026-08-20
Source of truth: `/home/shrang/laravel-app`

## 2026-08-24 — Gate 4 deterministic exceptions corrected LIVE

| Status | Severity | Gate | Classification | Evidence | Remaining risk / action |
|---|---|---|---|---|---|
| CLOSED — 4 shared-cover rows | High | Gate 4 | EXISTS BUT BROKEN/RISKY — fixed | Exact bounded apply produced four independent verified private cover rows across two former shared-key groups; owner render, guest `404`, cache policy, and old-public-source removal passed. | No remaining risk for this bounded set |
| CLOSED — 8 cover metadata rows | Medium | Gate 4 | EXISTS BUT BROKEN/RISKY — fixed | Exact bounded metadata refresh corrected size/SHA-256 only; file bytes remained identical and rendering passed. | No remaining risk for this bounded set |
| OPEN — historical exceptions/policy | High/Medium | Gates 4, 9 | EXISTS BUT BROKEN/RISKY / EXISTS BUT INCOMPLETE | Three missing songs and eight unknown orphans retained exact fingerprints; automated backup coverage and retention/legal-hold policy were not changed. | Preserve until separate evidence and owner decision |

Gate 4 practical implementation is COMPLETE without claiming recovery of unavailable historical media. Unrelated billing, refund, and postponed Pashto risks remain unchanged.

## 2026-08-24 — Gate 4 exceptions isolated and repair tooling staged

| Status | Severity | Gate | Classification | Evidence | Remaining risk / action |
|---|---|---|---|---|---|
| STAGING READY — 4 shared-cover rows | High | Gate 4 | EXISTS BUT BROKEN/RISKY — deterministic fix prepared | Two physical keys, each referenced by two ready rows on the same private clip; one primary per pair; exact source bytes shared. Guarded separate-key copy preserves source and enables independent migration. | LIVE untouched; separate owner approval required for exact rows/target keys |
| STAGING READY — 8 cover metadata rows | Medium | Gate 4 | EXISTS BUT BROKEN/RISKY — deterministic fix prepared | All are size-only stale metadata on the correct disk/key/MIME with no checksum conflict; verified backup content exactly matches current content. Eight rows represent seven physical keys. | LIVE untouched; explicit-row metadata refresh requires owner approval |
| OPEN — 3 missing songs | High | Gate 4 | EXISTS BUT BROKEN/RISKY — unrecoverable from available evidence | No current same-basename or checksum-proven durable copy; none exists in the only verified media backup; derived reels are not source-audio replacements. | Preserve rows; no provider regeneration/fabrication; owner/manual decision required |
| OPEN — 8 managed orphans | Medium | Gates 4, 9 | EXISTS BUT BROKEN/RISKY — unknown/preserve | No MediaAsset, legacy Clip, checksum, missing-song, mismatch, or shared-key correlation. | Preserve all; no deletion before retention policy and new evidence/approval |

Durable Gate 4 architecture and the 105 clean migrations are COMPLETE. These isolated exceptions do not reopen those completed scopes. Automated backup coverage and retention/legal-hold policy remain OPEN; unrelated billing/refund/Pashto risks remain unchanged.

## 2026-08-24 — Gate 4 deterministic physical migration applied

| Status | Severity | Gate | Classification | Evidence | Remaining risk / action |
|---|---|---|---|---|---|
| CLOSED for approved 105 only | Critical | Gates 4, 9 | EXISTS BUT BROKEN/RISKY — fixed for deterministic set | Stricter manifest excluded 4 shared-key covers from the original 109. Explicit-ID apply migrated 105/105 with verified size/checksum and safe source removal; 237,555,844 bytes matched. Representative song/bed/cover/reel/uploaded-video privacy and playback passed. | Do not generalize closure: 4 shared-key covers, 3 missing songs, 8 DB/file mismatches, 8 orphans, and 5 privacy/storage mismatches remain OPEN and untouched. Automated backup coverage and retention/legal-hold policy remain OPEN. |

## 2026-08-23 — Gate 4 code active LIVE; physical reconciliation approval-gated

| Status | Severity | Gate | Classification | Completed control / evidence | Remaining risk / next action |
|---|---|---|---|---|---|
| LIVE ACTIVE — Gate 4 application controls | Critical | Gate 4 | EXISTS BUT BROKEN/RISKY — code fixed; legacy files not migrated | Exact tested application `05924a8` and staging evidence `c1acfad` fast-forwarded from `0add293`; the reviewed lifecycle migration ran normally as batch 10. Authorized private/public delivery, Range, cache policy, visibility transitions, deletion controls, audit, and dry-run reconciliation are deployed. | Actual media reconciliation remains OPEN and prohibited without separate Ajmal approval. |
| OPEN — LIVE physical storage reconciliation | Critical | Gates 4, 9 | EXISTS BUT BROKEN/RISKY — classified, unchanged | Default dry-run scanned 323 assets: 203 correct, 109 public→private, 0 private→public, 3 missing, 8 DB/file mismatch, 0 destination conflict, 0 duplicate, 0 manual review; audit found 8 managed orphan files and 110 privacy/storage mismatches. DB, managed-file, and queue fingerprints were unchanged. | Review missing/mismatch/orphan categories and approve an explicit bounded apply separately. No orphan deletion is authorized. |
| OPEN — deployment credential source drift | High | Gate 9 | EXISTS BUT BROKEN/RISKY — operational configuration | LIVE's active cached database configuration is valid, but raw `.env` database credentials did not authenticate. Gate 4 config cache was rebuilt using the already-active credentials in memory and revalidated without disclosing or writing them separately. | Reconcile the authoritative LIVE secret/config source before a future unattended cache rebuild; do not clear config blindly. |

Unrelated risks remain unchanged: historical credit completeness, five unknowable billing cases, partial/indeterminate refund manual review, retention/legal duration, and postponed Pashto Lyria false-positive.

## 2026-08-23 — Gate 4 media/storage lifecycle package staged

| Status | Severity | Gate | Classification | Completed control / evidence | Remaining risk / next action |
|---|---|---|---|---|---|
| STAGING PASS — physical privacy and lifecycle | Critical | Gate 4 | EXISTS BUT BROKEN/RISKY — fixed on staging | `05924a8` adds non-web-root private storage, app-mediated stable delivery URLs, verified/idempotent visibility moves, MediaAsset readiness/checksum/deletion state, shared-file-safe deletion, private/public cache policy, Range support, and download enforcement. | LIVE unchanged. Promote only after fresh DB and media backups, LIVE dry-run counts, and separate Ajmal apply approval. |
| STAGING PASS — reconciliation and cleanup controls | High | Gates 4, 9 | MISSING — added | `media:reconcile-storage` is dry-run by default and supports explicit apply/IDs/limit; `media:audit` is read-only; temp cleanup is restricted to configured application-owned paths and preserves ready assets. | STAGING audit found 7 managed files without MediaAsset rows. They remain untouched and require manual classification before any deletion. |
| OPEN — media backup coverage | High | Gates 4, 9 | EXISTS BUT INCOMPLETE — operational evidence unavailable | Fresh staging DB backup verified before migration; existing server evidence establishes manual DB dumps only. Automated backup/snapshot coverage for both public and new private media is not established. | Do not apply LIVE reconciliation until a fresh restorable snapshot covers DB, public media, and private media. |
| OPEN — retention/legal duration | Medium | Gate 4 | EXISTS BUT INCOMPLETE — decision required | Superseded media is marked `retired`; automatic deletion is prohibited. Clip/account deletion is fail-closed and keeps tracking rows when file deletion fails. | Ajmal must approve retention durations/legal holds before retired-media or account-retention automation is added. |

Unrelated risks remain unchanged: historical credit completeness, five unknowable billing cases, partial/indeterminate refund manual review, and postponed Pashto Lyria false-positive.

## 2026-08-23 — Gate 2 refund/dispute practical completion staged

| Status | Severity | Gate | Classification | Completed control / evidence | Remaining risk / next action |
|---|---|---|---|---|---|
| STAGING PASS — verified-event refund/dispute accounting | Critical | Gate 2 | EXISTS BUT INCOMPLETE — completed | `7d0c551` handles full refunds, dispute open/loss/win, refund-before-grant, immutable traceable reversal/restoration entries, negative balance truth, and duplicate protection. Signed-webhook enforcement unchanged. Payment tests 21/65 and core billing tests 9/71 PASS; rollback-only stage validation PASS. | Partial/indeterminate refunds remain explicit manual review; promote only after Ajmal approval. |
| OPEN — five historical LIVE cases / missing credit rows | High | Gate 2 | Historical truth cannot be reconstructed | Read-only LIVE classification found five failed jobs/clips, each metadata 10 reserved/10 charged, no reservation, debit, payment link, or durable media. | Classification 5 for all: leave financial rows untouched and annotate uncertainty. Zero safe metadata correction; owner approval required for any future financial decision. |

## 2026-08-23 — Gate 2 unified generation accounting LIVE

| Status | Severity | Gate | Classification | Completed control / evidence | Remaining risk / next action |
|---|---|---|---|---|---|
| LIVE ACTIVE — scoped generation accounting | Critical | Gate 2 | EXISTS BUT BROKEN/RISKY — fixed for Song/Bed/Cover/Reel lifecycle | Exact tested `3663b26` promoted within HEAD `e3ce057` after fresh verified backup. Worker/cron, HTTP, credit tables, costs, command registration, durable-output completion, and duplicate/debit guards verified LIVE without provider/payment/credit mutation. | Refund/dispute handling remains OPEN/INCOMPLETE. Five historical LIVE billing-risk cases remain unaudited and unchanged. Historical missing credit-row uncertainty remains OPEN; Pashto Lyria false-positive remains POSTPONED. |

## 2026-08-23 — Gate 2 unified generation accounting staged

| Status | Severity | Gate | Classification | Completed control / evidence | Remaining risk / next action |
|---|---|---|---|---|---|
| STAGING PASS — scoped generation accounting | Critical | Gate 2 | EXISTS BUT BROKEN/RISKY — fixed for Song/Bed/Cover/Reel lifecycle | `3663b26` makes reservation creation reuse-aware; preserves held reservations during active retries; requires durable expected media before commit; commits one debit and matching `GenerationJob` metadata transactionally; makes repeat completion/release safe; adds Cover terminal release and Reel cost/reservation; preserves costs Song 10, Bed 5, Cover 3, Reel 5. Isolated tests 32/195 PASS; rollback-only `shrang_stage2` lifecycle PASS with provider calls 0. | LIVE not promoted. Historical missing credit-row uncertainty remains OPEN. Refund/dispute policy and automated dispute handling remain OPEN/INCOMPLETE. |
| STAGING PASS — five-case billing classifier | High | Gate 2 | EXISTS BUT INCOMPLETE — completed read-only diagnostic | `generation:audit-billing` requires explicit UUIDs, reads reservation/debit/job metadata only, emits sanitized hashed refs, classifies safe correction/manual review/unknown, and has zero-write regression evidence across all five known patterns. | Do not run against or correct the five LIVE cases without separate Ajmal approval; ambiguous cases remain manual/unknown. |

## 2026-08-23 — Gate 3 monitor mismatch closed

| Status | Severity | Gate | Classification | Completed control / evidence | Remaining risk / next action |
|---|---|---|---|---|---|
| CLOSED — operational job-staleness policy aligned | High | Gate 3 | EXISTS BUT BROKEN/RISKY — monitor mismatch fixed | Cause A proven: cleanup used a seven-day `created_at` cutoff while the monitor mislabeled 30m/15m/35m attention thresholds as stale. Exact staging-tested `8940efc` separates seven-day stale from short-threshold attention. LIVE stale count is 0; all 89 current attention records predate prevention activation; no new lifecycle defect proven. | Short-threshold attention remains observable and read-only. Investigate future seven-day stale or post-activation failures rather than reconciling sub-seven-day records. Five historical billing-risk cases and historical credit-row uncertainty remain OPEN separately; Pashto Lyria false-positive remains POSTPONED. |

## 2026-08-23 — Gate 3 lifecycle prevention LIVE; monitor discrepancy open

| Status | Severity | Gate | Classification | Completed control / evidence | Remaining risk / next action |
|---|---|---|---|---|---|
| LIVE ACTIVE; operational stale-state closure OPEN | High | Gate 3 | EXISTS BUT BROKEN/RISKY — prevention fixed; runtime population requires audit | Exact tested `6fcc007` deployed after a fresh verified backup. Song/Bed/Reel timeout and final-failure handling, idempotent terminal cleanup, durable-output gates, and the scheduled read-only stale monitor are active. Worker/cron and HTTP/Redis health passed; provider calls and credit/payment mutations were zero. | First LIVE monitor run reported 88 threshold-stale active jobs (76 pending Song, 12 pending Bed), contradicting the previously recorded zero post-cleanup count. No reconciliation is authorized by this deployment. Audit the population separately before any write/retry/billing action. Five billing-risk cases and historical credit-row uncertainty remain OPEN; Pashto Lyria false-positive remains POSTPONED. |

## 2026-08-23 — Gate 3 lifecycle prevention staged

| Status | Severity | Gate | Classification | Completed control / evidence | Remaining risk / next action |
|---|---|---|---|---|---|
| STAGING PASS — scoped lifecycle prevention | High | Gate 3 | EXISTS BUT BROKEN/RISKY — fixed for Song/Bed/Reel terminal handling | Proven gaps fixed: missing timeout/final queue callbacks; retryable exceptions prematurely terminalized; dispatch/billing failures could leave pending/processing records; Bed could charge before durable audio; Reel lacked ffprobe validation; stale states had no scheduled signal. Shared idempotent failure handling now fails only active jobs, fails only processing clips, preserves ready/draft clips, and releases only held reservations. | LIVE promotion requires separate Ajmal approval. Gate 3 overall remains OPEN for admin retry controls, user-facing recovery/cancellation policy, and production alert delivery/monitoring acceptance. |

## 2026-08-23 — Remaining stale TEST generation-state backlog reconciled

| Status | Severity | Gate | Classification | Completed control / evidence | Remaining risk / next action |
|---|---|---|---|---|---|
| CLOSED — stale active-state backlog only; Gate 3 remains OPEN | High | Gate 3 | EXISTS BUT BROKEN/RISKY — stale state fixed | After a fresh verified LIVE backup and Ajmal's explicit approval, exactly 85 remaining stale pending/running TEST jobs were reconciled in one guarded transaction. No valid expected output remained: all 85 jobs became `failed`; 73 processing clips became `failed`; 8 already-failed, 3 draft, and 1 ready clip remained unchanged. Stale pending/running count is 0. | The 5 billing-risk records remain OPEN for separate manual billing review; no credit/payment reconciliation occurred. Historical credit-row uncertainty remains recorded. Gate 3 prevention work—idempotent/type-aware recovery, retry safeguards, and monitoring/alerts—remains OPEN. |

## 2026-08-23 — Gate 3 stale Reel state-only reconciliation

| Status | Severity | Gate | Classification | Completed control / evidence | Remaining risk / next action |
|---|---|---|---|---|---|
| PARTIAL — 2 stale Reel jobs reconciled; Gate 3 OPEN | High | Gate 3 | EXISTS BUT BROKEN/RISKY — partial fix | With Ajmal's explicit approval, exactly 2 stale `GenerateReelJob` / FFmpeg records were revalidated and changed from `running` to `done` using the normal terminal-success fields. Their shared clip remained `ready`; both durable reel files remained present, positive-size, and ffprobe-valid. Credit balances, billing rows, `credits_charged`, payment orders, media records, and Redis queue lengths were unchanged; provider calls were zero. | 85 stale pending/running jobs remain. Billing-risk, retry, failed/draft contradiction, and missing-media groups remain OPEN and require separate owner approval; do not continue automatically. |

## 2026-08-23 — LIVE credit-table schema repair completed

| Status | Severity | Gate | Classification | Completed control / evidence | Remaining risk / next action |
|---|---|---|---|---|---|
| CLOSED — schema blocker only | Critical | Gates 2, 9 | EXISTS BUT BROKEN/RISKY — fixed for missing schema | LIVE fast-forwarded from `4c28aed` to tested `5748bf6`; the only pending migration was `2026_08_22_000000_repair_missing_credit_tables`; normal migration ran it as batch 9; both credit tables now exist with 0 rows; worker and HTTP health passed | Historical credit-row state remains UNKNOWN; no rows were fabricated or restored. Gate 3 reconciliation remains a separate prohibited/unapproved action for this task. |

## 2026-08-22 — LIVE credit-table schema loss

| Status | Severity | Gate | Classification | Evidence | Required future action |
|---|---|---|---|---|---|
| OPEN — LIVE unchanged | Critical | Gates 2, 9 | EXISTS BUT BROKEN/RISKY — fix; repair evidence class **C** | Read-only LIVE check confirms `credit_reservations` and `credit_transactions` absent. The clean 2026-05-31 dump contains both tables with 0 rows, but no newer usable on-disk backup was established; it cannot prove the immediate pre-loss row state. Staging recovery and 5 focused tests / 112 assertions passed. | First locate or obtain a sufficiently recent pre-loss backup/PITR snapshot. Do not infer or synthesize rows. Plan any LIVE schema creation or data restoration as a separate, approved, rollback-aware task. |

## 2026-08-22 — Missing LIVE credit tables: schema repair prepared

| Status | Severity | Gate | Classification | Completed control / evidence | Remaining risk / next action |
|---|---|---|---|---|---|
| OPEN on LIVE; STAGING PASS | Critical | Gates 2, 9 | EXISTS BUT BROKEN/RISKY — fix | `09b75e7` adds a guarded, forward-only, schema-only repair matching the original table definitions. Isolated migration tests passed 4/39; credit lifecycle and Gate 3 dry-run passed 5/112; staging migration preserved both existing tables and 0/0 aggregate rows. | Historical credit-row state is UNKNOWN and no rows may be fabricated. Require a fresh immediate pre-repair LIVE backup and Ajmal's explicit approval before running the migration on LIVE. |

## 2026-08-20 — Risks preserved during staging completion

| Status | Severity | Gate | Classification | Evidence | Required future action |
|---|---|---|---|---|---|
| OPEN | Critical | Gate 2 | EXISTS BUT BROKEN/RISKY — fix | Synthetic staging: reservation works; release works; commit fails/rolls back; ledger insert appears not to populate required `created_at` | Separate credit-lifecycle task with regression coverage |
| OPEN | Medium | Gate 9 | EXISTS BUT BROKEN/RISKY — fix | Isolated SQLite has SQLite-incompatible migration and homepage/schema-bootstrap failures | Separate test-harness task |
| MITIGATED operationally | High | Gate 9 | EXISTS BUT BROKEN/RISKY — protect | Cached staging MySQL config previously overrode phpunit SQLite and reset only `shrang_stage2`, which was reseeded | Use temporary test-cache paths or clear only staging caches; rebuild afterward; never clear production caches for tests |
| OPEN / POSTPONED | High | Gates 5, 7, 9 | POSTPONE — later | Existing Lyria historical Pashto false-positive remains unresolved | Do not reopen or close during staging work |

The pre-existing `shrang_staging` database was preserved and untouched by staging setup/smoke. The staging application is restricted to `shrang_stage2`.

| Status | Severity | Gate | Classification | Area / evidence | Impact | Completed fix / validation | Remaining risk | Next required action |
|---|---|---|---|---|---|---|---|---|
| CLOSED (scoped) | High | Gates 1, 2 | EXISTS BUT BROKEN/RISKY — fix | Invalid Stripe webhooks were not safely rejected; fixed by `751c088` | Forged events could enter trusted processing | Signature enforcement and regression tests committed | Legacy unverified rows are not reconciled; pending orders need broader reconciliation | Approve a safe, idempotent legacy-row and pending-order reconciliation policy |
| CLOSED (scoped) | High | Gates 4, 5 | EXISTS BUT BROKEN/RISKY — fix | API and public player ignored `allow_download=false`; fixed by `9b12ce3` | Unauthorized downloads and misleading controls | Focused test passed: 6 tests, 15 assertions | Direct durable private URLs remain outside this fix | Centralize durable private delivery in a separate Gate 4 task |
| CLOSED (scoped) | High | Gates 1, 9 | EXISTS BUT BROKEN/RISKY — fix | Production debug/log/cache posture | Excess exposure and unsafe operational defaults | Debug disabled; daily warning logging with 14-day retention; caches rebuilt | Storage mapping remains unsafe/unverified | Perform read-only mapping audit, then approve a correction plan |
| OPEN | Critical | Gate 4 | EXISTS BUT BROKEN/RISKY — fix | Durable private delivery and public/private storage split are incomplete | Private media may remain reachable through stable public delivery paths | Download permission fix does not close delivery risk | Decide policy, inventory paths, design revocable authorized delivery, and add tests |
| OPEN | Critical | Gate 4 | EXISTS BUT BROKEN/RISKY — fix | 58 private assets are recorded on the public disk with `cdn_url` | Private objects may have public addressing | Count supplied by current audit context; no mutation performed | Reconcile in dry-run mode before any approved migration or deletion |
| OPEN | High | Gates 4, 9 | EXISTS BUT BROKEN/RISKY — fix | `public/storage` symlink points to a staging path | Incorrect or unsafe public storage mapping | Explicitly excluded from recent tasks | Inspect target/rollback requirements; do not change until separately approved |
| OPEN | High | Gate 3 | EXISTS BUT BROKEN/RISKY — fix | Confirmed audit: 97 pending and 3 running generation jobs; 66 pending and all 3 running jobs are over 7 days old; 86 processing clips, including 55 over 7 days old; all three configured Redis queues are empty; 8 failed queue entries are `GenerateSongJob` failures from 2026-08-17 | User-visible stuck work, queue/application divergence, and possible billing or durable-output ambiguity | Exact age-bucket audit recorded; no reconciliation, retry, status, credit, queue, media, payment, or database mutation performed | Correlate stale jobs to clips, media, durable output, credit state, and failed queue evidence; classify cases before a dry-run plan and approved writes |

| OPEN | Critical | Gate 2 | EXISTS BUT BROKEN/RISKY — fix | Pending payment orders and incomplete reconciliation | Payment and credit states may diverge | Webhook signature fix closes only verification | Build verified, idempotent order reconciliation |
| OPEN | Critical | Gate 2 | EXISTS BUT INCOMPLETE — complete | Cover/reel billing lifecycle | Cost and credit accounting may be inconsistent | Provider migration and metadata storage do not close billing | Implement one reserve/generate/verify/charge-or-release lifecycle |
| OPEN | High | Gate 1 | EXISTS BUT BROKEN/RISKY — fix | Active-account bans are not enforced across all login/session paths | Disabled accounts may retain access | No closure evidence recorded | Add centralized enforcement and regression tests |
| OPEN | High | Gates 1, 2 | EXISTS BUT BROKEN/RISKY — fix | Logs/provider response retention | Sensitive or costly payloads may be retained too long | Daily warning logging is only a scoped operational improvement | Define allowlist, redaction, and retention; test sensitive-data exclusion |
| OPEN | Medium | Gates 7, 9 | EXISTS BUT BROKEN/RISKY — fix | Urdu locale parse issue, if still present | Urdu UI may fail to load | Current reproducibility not verified | Reproduce safely, then fix only if confirmed |
| OPEN | Medium | Gate 9 | EXISTS BUT BROKEN/RISKY — fix | Full isolated suite has SQLite/MySQL migration incompatibility and ExampleTest schema setup failure | Full test gate cannot pass reliably | Media suite passes independently | Repair test harness in a separate task without changing production data |
| CLOSED (scoped) | High | Gates 1, 2, 5 | EXISTS BUT BROKEN/RISKY — fix | Active Lyria 3 Pro path accepted structural Creative-direction whitespace, ignored top-level `promptFeedback`, and could accept non-audio bytes over the size floor | Legitimate prompt structure was ambiguous; provider policy blocks appeared as unknown; invalid output could reach success handling | Creative direction is bounded to one plain-text line without semantic word filtering; lyrics are passed unchanged; block categories are allowlisted; strict base64 plus durable ffprobe MP3 validation precedes media/job/clip success and debit; 14 tests/81 assertions and three controlled language calls passed | Google safety/copyright/`OTHER` filtering remains unavoidable; exact historical failing Creative direction remains unavailable | Monitor sanitized block categories and investigate only reproducible content classes; no blanket retries for policy blocks |
| OPEN | High | Gates 5, 7, 9 | EXISTS BUT BROKEN/RISKY — investigate/escalate | Lyria 3 Pro reproducibly rejects exact legitimate historical Pashto folk input before candidate/audio generation on Developer `generateContent`; Vertex returns an equivalent empty output. Minimum blocked interactions involve a historical-person entity with a Pashto vocative or historical title, while nearby controls generate and precise clarification unblocks the pairs only in isolation. | A core-language legitimate user input cannot generate; retries and prompt restructuring do not resolve it and would add provider cost | Request-side diagnosis is complete: canonical lyrics structure, default/AUDIO+TEXT, Interactions, multipart, script/semantic controls, and generic/precise glossaries were tested with sanitized metadata only; final combined clarification still returned `PROHIBITED_CONTENT` (`B5mGas3tGuKPjMcP5f7HsA8`) | Exact complete input remains blocked; Google exposes no subcategory or supported request-side remedy | File a sanitized Google false-positive support case with representative response IDs; keep risk OPEN until Google confirms expected behavior, provides a supported remedy, or fixes the classifier |

## 2026-08-17 — Private Media Delivery/Storage Planning

| Risk | Severity | Gate | Classification | Evidence | Status | Closure boundary / next action |
|---|---|---|---|---|---|---|
| Private media can be exposed through durable public URLs | Critical/High | Gate 4 / Gate 9 | EXISTS BUT BROKEN/RISKY — inspect/design before fix | All tracked assets use the public disk; 58 private assets have `cdn_url`; visibility changes do not revoke old URLs | OPEN | Do not close from `allow_download` enforcement: that fix covers API/player download controls, not durable private URLs. Approve private delivery/storage policy and revocation design before implementation. |

## 2026-08-17 — Private Media Direct URL Revocation

| Risk | Decision | Status | Remaining work |
|---|---|---|---|
| Durable private-media exposure through old/direct URLs | Ajmal decided old URLs must be revoked or blocked when clips become private | OPEN — policy decided, not implemented | Design and test authorized private delivery, revocation, legacy-media reconciliation/migration, rollback, and CDN invalidation without treating `allow_download` enforcement as closure |

## 2026-08-17 — Confirmed Private Media Direct-Link Exposure

| Status | Severity | Gate | Classification | Confirmed evidence | Remaining risk | Next required action |
|---|---|---|---|---|---|---|
| OPEN | Critical | Gate 4 | EXISTS BUT BROKEN/RISKY — confirmed defect | A recent private media direct link returned HTTP 200 without login; a recent public media direct link also returned HTTP 200; `public/storage` was not resolvable, so the exposure is not explained only by that symlink | Durable private-media delivery remains open and Gate 4 is not closed | First add a failing regression test for private direct-link exposure, then apply the smallest safe fix |

## 2026-08-17 — Authorized Media Delivery Route Added

| Risk | Completed mitigation | Status | Remaining exposure / next action |
|---|---|---|---|
| Live Apache/cPanel bypass of Laravel authorization for `/storage/...` | Commit `bb0e87a` added Laravel-side GET/HEAD delivery authorization with owner-only private access and ready-public access; `MediaDeliveryAuthorizationTest` and `MediaPrivacyDownloadTest` passed | OPEN — partial Gate 4 fix only | Apache/cPanel still serves existing files before Laravel. Route `/storage` through Laravel and verify live private denial/public playback; no symlink or media migration occurred |

## 2026-08-17 — Live Storage Rewrite Verified

| Defect | Live mitigation evidence | Status | Remaining risk |
|---|---|---|---|
| Apache direct serving bypassed Laravel authorization for MediaAsset-backed `/storage` paths | Approved GET/HEAD prefixes now route to `MediaDeliveryController`; tested private asset returned HTTP 404 without login and tested public asset returned HTTP 200 | MITIGATED for tested prefixes; do not close Gate 4 | Full private/public storage separation; migration/reconciliation of existing assets; inventory and dry-run cleanup; CDN/cache/backup/retention planning; broader asset-type coverage if needed |

## 2026-08-17 — Active Account Enforcement Completed

| Defect | Commit / fix evidence | Status | Separate open risk |
|---|---|---|---|
| Inactive accounts could use password login or retain authenticated access to protected pages | `e7d2532` requires an active account for password login and centrally logs out and invalidates existing inactive sessions; active-account tests and media regressions passed; Google OAuth inactive-user behavior was preserved | CLOSED — scoped Gate 1 active-account enforcement item | Unrelated full-suite SQLite/MySQL migration harness issue remains OPEN |

## 2026-08-18 — Stale Jobs/Clips Age-Bucket Evidence

| Evidence group | Confirmed counts | Risk boundary |
|---|---|---|
| Generation jobs | 97 pending (92 `GenerateSongJob`, 5 `GenerateBedMusicJob`), 3 running (`GenerateReelJob`), 300 done, 70 failed, 470 total | Counts do not prove which records are safe to fail or retry |
| Pending ages | 1 at 1–6h; 9 at 6–24h; 3 at 1–3d; 18 at 3–7d; 66 over 7d | Older records require clip/media/billing correlation |
| Running ages | 3 over 7d | Running application state conflicts with empty Redis queues but must not be changed blindly |
| Clips | 5 draft, 86 processing, 116 ready, 50 failed, 257 total | Processing state alone does not prove output absence |
| Processing clip ages | 1 at 1–6h; 9 at 6–24h; 3 at 1–3d; 18 at 3–7d; 55 over 7d | Eleven fewer over-7-day processing clips than pending jobs makes one-to-one assumptions unsafe |
| Queue backend | Redis `default`: 0; `ai-generation`: 0; `notifications`: 0; failed queue: 8, all `App\Jobs\GenerateSongJob`, failed 2026-08-17 | Failed queue evidence and application records require sanitized correlation |

## 2026-08-19 — Read-Only Stale-Job Correlation Evidence

| Status | Severity | Gate | Classification | Confirmed sanitized evidence | Risk / contradiction | Required next action |
|---|---|---|---|---|---|---|
| OPEN | High | Gate 3 | EXISTS BUT BROKEN/RISKY — fix | 66 pending jobs over 7 days: 62 song and 4 bed, all provider `lyria`; clip states are 55 processing, 3 draft, 8 failed; none has expected durable-media evidence | Empty Redis queues conflict with pending application state; eight pending jobs already point to failed clips | Preserve all cases for dry-run category planning; do not mark terminal or retry without approved rules and safe original parameters |
| OPEN | High | Gate 3 | EXISTS BUT BROKEN/RISKY — fix | 3 running jobs over 7 days: all reel/provider `ffmpeg`, all clips ready; 2 have expected durable reel evidence at clip level and 1 has no expected durable-media evidence | Running state conflicts with empty Redis queues; two outputs appear complete while job state is stale | Treat the two output-present cases as media-exists-but-status-stale and all three as manual review until idempotent rules exist |
| OPEN | Critical | Gates 2, 3 | EXISTS BUT BROKEN/RISKY — fix | Billing cross-tab: 3 pending jobs committed/charged 10 with matching debit; 3 declare 10 reserved with no reservation/debit; 3 have released reservations and no charge/debit; 2 have released reservations but declare 10 charged with no debit; 55 pending and 3 running show zero/no billing records | Eight jobs have direct billing-risk indicators; 61 have no complete reservation lifecycle evidence and remain semantically unresolved | Reconcile only through approved ledger-preserving rules; never infer release/refund/charge from job status alone |
| OPEN | High | Gate 3 | EXISTS BUT BROKEN/RISKY — fix | Category counts overlap: safe terminal failure 0; maybe recoverable 55; needs manual review 69; billing-risk 8; media-exists-but-status-stale 2; orphan job 0 | No stale job can currently be classified safe for automatic terminal handling | Dry-run plan must show category overlaps and exclude automatic writes until Ajmal approves |
| OPEN | Medium | Gate 3 | EXISTS BUT BROKEN/RISKY — fix | Prior snapshot recorded 8 failed `GenerateSongJob` entries from 2026-08-17; current evidence has 1 database failed entry (`GenerateReelJob`, 2026-08-18), Redis failed list 0, and it could not be correlated to a generation job | Historical failed payload evidence is no longer available; cause of disappearance is unknown and was not inferred | Preserve future failed-job diagnostics and investigate retention/removal policy separately without deleting or retrying entries |

The 11-record difference is explained by actual clip states, not orphan jobs: 55 of 66 stale pending jobs map to the 55 stale processing clips; the remaining 11 map to 3 draft and 8 failed clips. Every stale pending/running job has a valid associated clip.

## 2026-08-19 — Private Studio Audio Session Restored

| Status | Severity | Gate | Classification | Proven cause | Completed fix / validation | Remaining boundary |
|---|---|---|---|---|---|---|
| CLOSED (scoped) | High | Gate 5 | EXISTS BUT BROKEN/RISKY — fix | The late-registered authorized `/storage/{path}` route had no cookie/session middleware. Authenticated owners could open Studio, but private audio requests were treated as guests and returned 404, leaving the player at `0:00 / 0:00`. | Added the concrete cookie/session middleware required by the late route. The same synthetic private clip changed from browser 404 to 206, rendered `0:00 / 0:58`, and advanced playback. 17 focused tests passed with 69 assertions. | No storage topology, historical duration reconciliation, provider, or frontend change was made. |

## 2026-08-24 — Pashto Pronunciation Quality Package

| Status | Severity | Gate | Classification | Resolution / evidence | Remaining risk |
|---|---|---|---|---|---|
| CLOSED technically on STAGING | High | Gates 1, 5, 7, 9 | EXISTS BUT BROKEN/RISKY — canonical/derived ambiguity and substring matching | Original lyrics remain canonical; provider representation is explicit by mode; rules use Unicode-safe boundaries, longest-match selection, conflict refusal, and Pashto-only isolation; provider responses are allowlisted and response bodies are no longer logged on Lyria Vertex errors | Actual Pashto singing quality is unaccepted until Ajmal listens to controlled real outputs; 10 existing rules remain descriptive-only pending linguistic/owner approval |
| POSTPONED — unchanged | High | Gate 5 | POSTPONE | Historical Pashto Lyria prohibited-content false-positive was not retested, bypassed, or redesigned in this package | Requires separate provider-policy work and explicit approval |

## 2026-08-21 — Create Select Styling Regression Closed

| Status | Severity | Gate | Classification | Proven cause | Completed fix / validation | Remaining boundary |
|---|---|---|---|---|---|---|
| CLOSED | Medium | Gates 5, 7 | EXISTS BUT BROKEN/RISKY — fix | The shared `.sh-select` reset suppressed native appearance only with the unprefixed property, leaving WebKit-derived browsers able to retain native select chrome. The Create markup, custom wrapper/chevron, direct CSS deployment, and source/public synchronization were intact. | Application commit `a386e56` added `-webkit-appearance: none` to the shared form-control rule in the canonical and directly served CSS. Desktop, 375px mobile, focus, option selection, and RTL computed-style checks passed; live HTTPS served CSS is byte-identical to the tested committed asset. | No Create functionality, language/style options, layout, queue code, provider integration, migration, or worker state changed. |

## 2026-08-21 — AI Usage Timestamp Insert Restored

| Status | Severity | Gate | Classification | Exact error / cause | Fix / proof | Remaining boundary |
|---|---|---|---|---|---|---|
| CLOSED (scoped) | High | Gates 2, 5 | EXISTS BUT BROKEN/RISKY — fix | `SQLSTATE[HY000] 1364`: `ai_usage_logs.created_at` had no default. The migration and `shrang_stage2` schema correctly require the column, but `AiUsageLog` discarded the tracker-supplied timestamp because `created_at` was absent from `$fillable`. | Staging application commit `5b05638` allows the existing explicit timestamp. Focused regression and full fake-provider lifecycle passed with one usage row, one media asset, and one debit. No migration was needed. | One permitted neutral real Lyria smoke reached the provider once but returned `no_audio`; credits released and no debit/media remained. This provider result is separate from the closed database defect and was not retried. |

## 2026-08-21 — Gate 3 Dry-Run Safety Control Added

| Status | Severity | Gate | Classification | Completed control / evidence | Remaining risk / boundary | Required next action |
|---|---|---|---|---|---|---|
| OPEN (control implemented) | High | Gate 3 | EXISTS BUT BROKEN/RISKY — fix | `b02338c` adds a fail-closed, explicit-ID-only dry-run classifier. Nine rollback-only synthetic `shrang_stage2` cases covered all six required overlapping categories; zero mutating SQL statements, dispatches, media changes, credit/payment changes, Redis changes, deletions, and provider calls occurred. | The 69 previously audited real stale jobs remain untouched and unreconciled; classification output is advisory and no apply mode exists. | Obtain separate approval to inspect audited stale staging IDs with the dry-run tool; review every proposed action before designing any write path |

## 2026-08-24 — Pronunciation Rule Governance

| Status | Severity | Gate | Classification | Resolution / evidence | Remaining risk |
|---|---|---|---|---|---|
| CLOSED technically on STAGING | High | Gates 7, 9 | EXISTS BUT BROKEN/RISKY — active unreviewed hints could influence provider guidance | `6f756c5` defaults existing/new rules to draft and permits processing only for active, approved, general-scope rules; material edits reset approval; provider guidance and replacements are independently optional; admin preview is read-only; mutation audit timestamps now persist. `db4639f` refuses replacements that normalize empty and provider instructions containing unsupported controls/invisible characters. | Ajmal has approved none of the 10 retained rules; actual pronunciation quality still requires controlled owner listening |
| POSTPONED — unchanged | High | Gate 5 | POSTPONE | Historical Lyria prohibited-content false-positive was not reopened, retested, or changed | Separate provider-policy escalation remains required |

## 2026-08-27 — LIVE Private-Media Runtime Ownership Restored

| Status | Severity | Gate | Classification | Resolution / evidence | Remaining risk |
|---|---|---|---|---|---|
| CLOSED technically on LIVE | High | Gates 4, 5 | EXISTS BUT BROKEN/RISKY — operational ownership artifact | The Aug-24 root-run media migration left the managed private-media parent, 5 directories, and 109 files owned by `root:root`; restrictive modes were correct but PHP-FPM/worker run as `shrang:shrang`, so owner delivery failed 500. Ownership only was restored to `shrang:shrang`; directories remain 0700, files 0600, and all checksums match the pre-fix manifest. Real owner GET 200, Range 206, allowed download 200, guest media 404, and private player 404 passed. | Any future media-writing maintenance must run as `shrang`; owner browser acceptance remains pending |

## 2026-08-27 — Pronunciation Owner-Workflow Complexity Closed

| Status | Severity | Gate | Classification | Resolution / evidence | Remaining risk |
|---|---|---|---|---|---|
| CLOSED technically on LIVE | Medium | Gates 7, 9 | Useful safeguards obscured the normal owner workflow | Commit `403876a` makes manual admin save owner-approved knowledge, source optional, and rare metadata Advanced-only while preserving internal compatibility/audit controls. History proved no automatic self-learning existed; experience learning is immediate reuse of owner-entered active hints. | Quality still depends on native-speaker feedback; speculative dictionary loading and automatic pronunciation invention remain prohibited |
| POSTPONED — unchanged | High | Gate 5 | POSTPONE | Historical Lyria prohibited-content false-positive was not reopened, retested, or changed | Separate provider-policy escalation remains required |
