# Decision Register

## 2026-09-04 — Owner adopts strict v3.0 Gate-by-Gate completion governance

| Decision | Gate | Status | Current rule |
|---|---:|---|---|
| Development Constitution v3.0 | 0 | ADOPTED by this committed governance package | v3.0 is canonical. v2.2 remains historical incident/safety evidence; the owner-supplied V3_DRAFT remains draft/audit input. |
| Product Gate closure | 0–9 | BINDING | One Gate/package at a time; no jumping except genuine emergency. Every requirement must be DONE / PROTECTED or explicitly OWNER-AMENDED. POSTPONED and package-level completion do not close a Gate. |
| Current Gate truth | 0–9 | ALL OPEN | Step 0B does not close Gate 0. Final product acceptance is NOT RECORDED. |
| Historical 2026-09-03 Final QA conclusion | 9 | SUPERSEDED AS CURRENT STATUS / PRESERVED HISTORICALLY | Preserve its evidence, but later owner defects and strict closure requirements control current readiness. |
| Admin Improvement program | Related Gates | COMPLETE / OWNER ACCEPTED / DONE / PROTECTED | ADMIN-3, ADMIN-4, ADMIN-5, ADMIN-FIN, ADMIN-MOD, and ADMIN-FINAL remain closed as bounded Admin packages; they do not automatically close Product Gates. |
| Email verification, finance safeguards, moderation/reporting | Related Gates | DONE / PROTECTED within evidenced scope | Protect later completed work; do not regress to older pending checkpoint prose. |
| Correction 1A | 5 | TECHNICAL IMPLEMENTATION PROTECTED / OWNER BROWSER ACCEPTANCE PENDING | Record post-QA correction commits separately. Current exact Create-entry scope fix is `9cece45`; Correction 1B is NOT STARTED. |

### Pending owner decisions — not amendments

- Launch interface locales.
- Typed Retry implementation versus OWNER-AMENDED unavailable status.
- Moderation hard-delete versus OWNER-AMENDED hide/restore-only status.
- Whether prompt-abuse/banned-word filtering is a current-release requirement.
- Retired-media, log, provider-metadata, and account-evidence retention.
- Off-server backup requirement.
- Object-storage/CDN strategy and timing.
- Gate 8 expansion scope.
- Timezone for daily/time-based caps.
- Any amendment required for the unified Stripe/payment-flow requirement.

None of these PENDING items is approved or OWNER-AMENDED by this entry.

## 2026-09-03 — Final Product QA closure and acceptance boundary

| Decision | Gate | Status | Rule |
|---|---|---|---|
| Final end-to-end Product QA | Gates 0–9 | COMPLETE / PASSED | Protect the completed technical/read-only/isolated evidence, the exact stale-Reel reconciliation, the read-only Stripe classification, and Ajmal's real Song generation/listening evidence. Technical blockers are 0 and remaining owner manual QA checks are 0. |
| Historical Pending payments | Gates 2, 9 | POSTPONED / MAINTENANCE | All 10 configured-LIVE-Stripe objects were found and authoritatively unpaid/expired; paid 0, ambiguous 0, customer-money blockers 0. Do not reopen them as Final QA blockers or mutate them without a separate cleanup decision. |
| Postponed scope | Gates 0–9 | NON-BLOCKING / PRESERVE | Keep the obsolete Retry wording assertion, Pashto pronunciation/dictionary refinement, historical provider/log retention cleanup, partial refunds, off-server backup decision, provider monitoring/quota maturity, and other constitutionally postponed expansion outside final acceptance blockers. |
| Overall Shrang product acceptance | Gate 9 | NOT YET RECORDED | Completing Final Product QA and owner manual Song QA does not itself record overall final product owner acceptance. A separate explicit owner statement approving/accepting/completing the whole product is required. |
| Exact next decision | Gate 9 | READY | Final owner product acceptance. Do not begin another development phase under this documentation closure. |
| Closure boundary | Gates 0, 9 | DOCUMENTATION ONLY | This closure changes only the five living registers. No application, LIVE database/schema, content, job/reservation, credit, payment/Stripe/refund, package, moderation, setting, provider, email, test, configuration/cache, or worker action is authorized or performed. |

## 2026-09-02 — Final ADMIN-FINAL acceptance and Admin Improvement closure

| Decision | Gate | Status | Rule |
|---|---|---|---|
| Truthful acceptance sequence | Gates 0, 6, 9 | DECIDED — SUPERSEDING CLARIFICATION | ADMIN-FINAL technical correction `5bb5bee23de2ec1084667bbe8968b473de66eba4` completed, followed by owner-UI density correction `565821e3322680ab4d2bf30dfd7ad24363dc98f4`; owner acceptance remained pending at both completion checkpoints. Ajmal subsequently stated: “ADMIN-FINAL approved.” Only after that statement did ADMIN-FINAL become COMPLETE / OWNER ACCEPTED / CLOSED. Preserve all earlier entries as historical checkpoint evidence. |
| Overall Admin Improvement program | Gates 1–7, 9 | COMPLETE / OWNER ACCEPTED / CLOSED | Protect the closed sequence: ADMIN-1, ADMIN-2, ADMIN-3, ADMIN-4, ADMIN-5, ADMIN-FIN, ADMIN-MOD, and ADMIN-FINAL. Do not create ADMIN-FINAL-2, ADMIN-6, a new ADMIN-FIN, or a new ADMIN-MOD for further polish. Only a genuinely new Critical regression discovered during final product QA may reopen the specifically affected package under the Constitution. |
| Continuation boundary | Gate 9 | NOT STARTED | Exact next phase: Final end-to-end product QA. This closure does not start it and authorizes no application, LIVE, database, schema, content, financial, configuration, cache, test, or worker change. |

## 2026-09-02 — ADMIN-FINAL owner-UI density correction

| Decision | Gate | Status | Rule |
|---|---|---|---|
| Existing summary-density presentation | Gates 6, 9 | DECIDED — IMPLEMENTED / TECHNICALLY COMPLETE | Reuse the established compact informational-card presentation only where multiple existing small top-level metrics waste full-width rows. Inspection found AI Usage qualified; Dashboard already used compact cards, and Jobs, Users, Clips, Payments, Credit Packages, Moderation, Settings, Discover, and Language Hints did not qualify. No new statistic, query, action, or workflow is authorized. |
| Audit Log spacing | Gates 1, 6, 9 | DECIDED — IMPLEMENTED / PRESERVE EVIDENCE | Apply only scoped width, padding, and a subtle divider between Target / Context and Change. Preserve Actor, Action, Target / Context, Change, IP, Time, pagination, safe structured evidence, and presenter logic. |
| Continuation boundary | Gate 9 | OWNER ACCEPTANCE PENDING | ADMIN-FINAL has zero technical blockers and awaits final owner desktop acceptance. Final end-to-end product QA remains NOT STARTED and is not authorized by this correction. |

## 2026-09-02 — ADMIN-MOD final owner acceptance

| Decision | Gate | Status | Rule |
|---|---|---|---|
| ADMIN-MOD acceptance | Gates 1, 4, 6, 9 | COMPLETE / OWNER ACCEPTED / CLOSED | After desktop review of the deployed Moderation page, Ajmal stated: “its ok, go ahead”. Protect commit `147e087c0fe441481816a9aba149976cd20c8172` and its authenticated bounded reporting, single governed Admin queue, durable review/dismiss/hide/restore decisions, structured atomic moderator evidence, separate moderation state, public fail-closed enforcement, preserved owner management/visibility, republish refusal while hidden, and durable report history. |
| Expansion boundary | Gate 6 | DECIDED — KEEP / PROTECT | Do not open ADMIN-MOD-2 or another moderation package under this closure. No automated bans, strike system, AI moderation, Admin hard-delete moderation, or expanded moderation system was authorized or added. Existing ADMIN-3 ban/unban, payments/credits, providers, settings, media lifecycle, and owner deletion remain unchanged. |
| Governance-only boundary | Gates 0, 6, 9 | CLOSED / NO RUNTIME CHANGE | Preserve all historical ADMIN-MOD audit and pending evidence. This closure changes only living-register documentation and performs no application, database/schema, report, clip, moderation-state, user, payment/credit, provider, setting, test, or configuration change and no moderation/content write. |
| Continuation boundary | Gates 0, 6, 9 | NOT STARTED | Next constitutional phase: `ADMIN-FINAL — final Admin performance / owner acceptance`. After ADMIN-FINAL comes final end-to-end product QA. This closure does not start either phase. |

## 2026-09-02 — ADMIN-FIN-3B and final ADMIN-FIN owner acceptance

| Decision | Gate | Status | Rule |
|---|---|---|---|
| ADMIN-FIN-3B acceptance | Gates 1, 2, 6, 9 | COMPLETE / OWNER ACCEPTED / CLOSED | Ajmal stated: “ADMIN-FIN-3B approved”. Protect `5dfb623b07e7fb3541048918e0eb81e355ae3a32`: new PaymentOrders snapshot purchased credits and package name before provider dispatch; immutable order credits govern initial grant; later package edits cannot alter entitlement/history; ambiguous legacy NULL-snapshot fulfillment fails closed; and historical rows remain unbackfilled. |
| ADMIN-FIN phase closure | Gates 1, 2, 6, 9 | COMPLETE / OWNER ACCEPTED / CLOSED | ADMIN-FIN-1 manual user-credit adjustment safety, ADMIN-FIN-2 safe Admin Full Refund, ADMIN-FIN-3A Credit Package control safety, and ADMIN-FIN-3B immutable new-purchase snapshots are all closed. This is the FINAL ADMIN-FIN package. Do not open ADMIN-FIN-4 or another financial package. |
| Postponed financial boundary | Gate 2 | POSTPONED / NOT CURRENT BLOCKERS | Do not reopen partial refunds, new currencies, subscriptions, coupons/discounts, historical financial reconstruction, package/order snapshot backfill, restrictive package→order foreign-key hardening, new payment products, Stripe/provider redesign, or additional financial features under this closure. |
| Governance-only boundary | Gates 0, 2, 9 | CLOSED / NO RUNTIME CHANGE | Preserve all historical ADMIN-FIN evidence. This closure changes no application, database, schema, payment, refund, Stripe, credit, balance, package, webhook, user, setting, test, or configuration state and performs no financial/schema write. |
| Continuation boundary | Gates 0, 6, 9 | NOT STARTED | Next constitutional phase: `ADMIN-MOD — Moderation/reporting`. This closure does not start ADMIN-MOD. |

## 2026-09-02 — ADMIN-FIN-3A final owner acceptance

| Decision | Gate | Status | Rule |
|---|---|---|---|
| ADMIN-FIN-3A acceptance | Gates 1, 2, 6, 9 | COMPLETE / OWNER ACCEPTED / CLOSED | Ajmal stated: “ADMIN-FIN-3A approved”. Protect commit `37be6226757109ca20e561c36f282b632c365a77` and its exact integer USD pricing, signed-INT technical bounds, USD-only policy, inactive-package checkout refusal, explicit idempotent status actions, Create replay protection, package-specific acting-Admin before/after audit evidence, atomic mutation/audit behavior, material-change confirmations, preserved existing Stripe Price IDs, and used-package delete protection. |
| Preserved financial boundary | Gates 0, 2, 9 | DECIDED — KEEP / PROTECT | ADMIN-FIN-1, ADMIN-FIN-2, and Gate 2 webhook/refund accounting remain unchanged. Do not perform historical financial reconstruction or infer package/order snapshot backfills. Foreign-key package deletion hardening remains POSTPONED. Add no currencies, subscriptions, coupons, or package types under this closure. |
| Closure boundary | Gates 0, 2, 9 | GOVERNANCE ONLY / CLOSED | Preserve all historical ADMIN-FIN-3/3A audit and pending entries. This closure changes no application, database, package, payment order, credit, Stripe, webhook, user, setting, test, or configuration state and performs no LIVE or financial write. |
| Continuation boundary | Gates 0, 2, 9 | NOT STARTED / MIGRATION NOT AUTHORIZED | Next candidate is `ADMIN-FIN-3B — immutable forward-only purchase snapshots for new payment orders`. It requires a separate migration decision. This closure does not authorize or start ADMIN-FIN-3B or ADMIN-MOD. |

## 2026-09-01 — ADMIN-FIN-2 final owner acceptance

| Decision | Gate | Status | Rule |
|---|---|---|---|
| ADMIN-FIN-2 acceptance | Gates 1, 2, 6, 9 | COMPLETE / OWNER ACCEPTED / CLOSED | Ajmal decided: “ADMIN-FIN-2 approved.” Protect `15dba618f76628376078d2ac6574aa7260f7fa9f`: exactly one Admin Full Refund initiation path and one Stripe dispatch; strict eligibility; no owner-editable amount; trimmed required 5–1000-character reason; server-controlled `shrang-admin-full-refund-v1:{payment UUID}` idempotency; safe acting-Admin request audit; no direct final payment/credit/ledger truth; and verified-webhook-only confirmation and Gate 2 reconciliation. |
| Full Refund-only policy | Gate 2 | DECIDED — KEEP / PROTECT | Admin supports safe Full Refund only. Partial refunds remain POSTPONED until an explicit proportional-credit/refund policy is approved. This postponed scope is not an ADMIN-FIN-2 defect. |
| Historical and closure boundary | Gates 0, 2, 9 | GOVERNANCE ONLY / CLOSED | Preserve all historical ADMIN-FIN-2 audit, pending, and disabled-containment entries as checkpoint evidence. This closure changes no application, database, Stripe/payment state, credit, balance, package, user, setting, provider, test, configuration, or service state and performs no financial write. |
| Continuation boundary | Gates 0, 2, 9 | DECIDED — NOT STARTED | Next is `ADMIN-FIN-3 — Credit Package safety`. It requires separate authorization; this closure does not start it. |

## 2026-09-01 — ADMIN-FIN-1 final owner acceptance

| Decision | Gate | Status | Rule |
|---|---|---|---|
| ADMIN-FIN-1 acceptance | Gates 1, 2, 6, 9 | COMPLETE / OWNER ACCEPTED / CLOSED | Ajmal decided: “ADMIN-FIN-1 approved.” Protect `76654f493a508cc0e3a7e1f1737c0fdddc5394f8`: explicit Add/Deduct, bounded positive amount, meaningful reason, durable actor and exact balances, linked UUID ledger/audit identity, database-enforced duplicate refusal, atomic rollback, and bounded owner history are the accepted manual user-credit behavior. |
| Existing negative-balance behavior | Gate 2 | PRESERVED / SEPARATE FUTURE POLICY DECISION | Current Admin deductions may take a user balance below zero. ADMIN-FIN-1 intentionally did not create or alter an overdraft rule. Do not classify this accepted existing behavior as a defect unless later governance explicitly prohibits negative balances. |
| Closure boundary | Gates 0, 2, 9 | GOVERNANCE ONLY / CLOSED | No application, database, balance, payment, Stripe, credit, package, user, setting, provider, test, configuration, or service action belongs to this closure. Preserve historical ADMIN-FIN evidence. |
| Continuation boundary | Gates 0, 2, 9 | DECIDED — NOT STARTED | Next is `ADMIN-FIN-2 — unsafe manual payment/refund mutation control`. It requires separate authorization; this closure does not start it. |

## 2026-09-01 — ADMIN-5 final owner acceptance

| Decision | Gate | Status | Rule |
|---|---|---|---|
| ADMIN-5 acceptance | Gates 1, 2, 5, 6, 9 | COMPLETE / OWNER ACCEPTED / CLOSED | Ajmal decided: “ADMIN-5 approved.” Protect initial implementation `de17273ee74a22191bb471db7766a536f385a2b8` and final fail-closed correction `4d9489f1f5a33d54fd8d972a425cb946dd9a6535`: only known active settings remain editable; typed validation and accepted wording/confirmations remain; supported Song/Bed modes control their independent current paths; unsupported persisted modes fail closed before provider dispatch; missing-setting defaults remain preserved. |
| Closure boundary | Gates 0, 9 | GOVERNANCE ONLY / CLOSED | Preserve historical ADMIN-5 pending/audit entries as checkpoint evidence. This closure changes no application, LIVE setting/database, provider, payment/credit, verification, user, media, configuration, worker, or test state. |
| Continuation boundary | Gates 0, 2, 9 | DECIDED — NOT STARTED | The next constitutional phase is `ADMIN-FIN — Financial-control safety`. It requires a separate current-evidence briefing and explicit authorization; this closure does not start it. |

## 2026-09-01 — Refund/dispute accounting closure boundary

| Decision | Gate | Status | Rule |
|---|---|---|---|
| Refund/dispute purchased-credit lifecycle | Gate 2 | COMPLETE / DEPLOYED / CLOSED | Protect commit `3cdeccadea3e7f4374ae0c641f82c85dc323ce9b`: confirmed full refunds and final dispute losses reverse only traceable purchased-credit grants exactly once, and dispute wins restore only the amount of a proven prior Shrang dispute reversal exactly once. |
| Missing or conflicting evidence | Gate 2 | DECIDED — FAIL CLOSED | Missing grant/reversal linkage, refund-after-dispute-loss, and dispute-loss-after-refund must not create an additional balance mutation. Preserve manual-review evidence rather than inventing financial history. |
| Partial refunds and history | Gate 2 | POSTPONED / separate owner decision | Keep partial or indeterminate refunds in manual review; no proportional-credit rule was invented. Historical financial repair remains excluded and requires authoritative case-specific evidence and separate approval. |
| Validation boundary | Gate 2 | CLOSED — NO FINANCIAL MUTATION | Closure evidence used fixtures/fakes and read-only LIVE validation only. No real refund, dispute, payment, Stripe call, webhook replay, LIVE credit mutation, migration, or historical repair occurred; no remaining Critical blocker was identified within this bounded package. |

## 2026-09-01 — Diagnostic source-prevention closure boundary

| Decision | Gate | Status | Rule |
|---|---|---|---|
| New unsafe diagnostic sources | Gates 1, 2 | FIXED / DEPLOYED / CLOSED | Protect commit `e0c294fbe2b6839c3a56ab8eb6e8cb63c90a9c15`: affected logs retain only bounded operational evidence, new GenerationJob/AI Usage errors use safe categories, and new GenerationJob provider responses use allowlisted metadata. Preserve existing payment semantics and Admin/Studio failure presentation. |
| Historical data and retention | Gates 1, 2 | POSTPONED / separate future package | This closure performs and authorizes no historical-row or log cleanup, retention automation, or full `webhook_events.payload` redesign. Those risks remain recorded but are not current work absent new evidence of an immediate serious blocker. |
| Behavior boundary | Gates 1, 2, 5 | DECIDED — preserve | No payment/credit/provider/model, verification, user/media, configuration, or user-visible behavior change belongs to this source-prevention closure. The owner-accepted Stripe transcript exposure remains POSTPONED; no rotation occurred. |

## 2026-08-31 — Authoritative governance source reconciled

| Decision | Gate | Status | Rule |
|---|---|---|---|
| Repository governance | Gate 0 | RECONCILED / CLOSED | Development Constitution v2.2 and its subordinate Admin Improvement Sub-Constitution v1.3 are the repository governing documents. `docs/GOVERNANCE_INDEX.md` is the concise entrypoint; it does not replace either Constitution. |
| Status precedence | Gate 0 | DECIDED — PROTECT | Historical status snapshots inside v2.2/v1.3 and older register rows remain valid for their checkpoint. Ajmal's current decision, verified LIVE evidence, current Laravel state, committed Git history, and newest applicable living-register evidence govern current status; later closure evidence must not be regressed. |
| Current-state protection | Gates 0, 9 | DECIDED — PRESERVE | Backup/PITR closure; ADMIN-1/2 complete and owner accepted; ADMIN-3/4 complete, owner accepted, and closed; LIVE verification activation; and stale credential-drift closure remain current. This governance reconciliation changes no application, LIVE, infrastructure, provider, payment, user, verification, or media state. |

## 2026-08-31 — LIVE email-verification activation governance closure

| Decision | Gate | Status | Rule |
|---|---|---|---|
| Activation outcome | Gates 1, 2, 5, 9 | LIVE ACTIVE / SUCCESSFUL / CLOSED | Record the completed owner-authorized activation at `2026-08-31T03:51:30+00:00`: verification master ON, strict unverified restriction ON, generation restriction ON, and existing-unverified login allowed. The rollout required no rollback and sent no bulk email. |
| Protected policy | Gates 1, 2, 5 | DECIDED — KEEP / PROTECT | Preserve existing-user login while applying the existing verification-only restriction and generation gate. Preserve verified Admin access and legitimate public access. Any later policy or setting change requires a separate explicit owner decision. |
| Closure boundary | Gates 0, 9 | GOVERNANCE ONLY / CLOSED | Read-only confirmation at exact clean HEAD `ea0dbf66aed58a8304f581c7f42ad8204a40dffc` matched all policy values and the sole active verified Admin invariant. This closure authorizes only the five living-register updates and their documentation commit; it does not authorize reactivation, rollback, settings/user/email/provider/payment/media/application work, or the next package. |

## 2026-08-30 — Verification success-confirmation closure

| Decision | Gate | Status | Rule |
|---|---|---|---|
| Success-confirmation issue | Gates 1, 9 | FIXED / CLOSED | Accept `a4c60297f031bc683dc4c790201e0c56954fc77b` as closure of the recorded authenticated post-verification confirmation gap. Preserve the existing one-time success flash, Dashboard notice presentation, direct Dashboard redirect for the matching authenticated user, and unchanged guest/invalid/expired/already-verified semantics. |
| Current pre-activation items | Gates 1, 9 | KNOWN MUST-FIX CLOSED; KNOWN SHOULD-FIX CLOSED | The media/API access-isolation gap and successful-verification confirmation issue are both fixed/closed on current evidence. This is a status record, not a rollout-readiness decision. |
| Activation boundary | Gates 1, 9 | MASTER OFF / NOT AUTHORIZED | Correction evidence (37 tests / 256 assertions and non-mutating LIVE master-OFF checks) does not authorize activation. Final rollout readiness must be assessed in a separate package before any owner-controlled activation decision. |

## 2026-08-30 — Verification access-isolation security closure

| Decision | Gate | Status | Rule |
|---|---|---|---|
| Access-isolation blocker | Gates 1, 9 | FIXED / CLOSED | Accept correction `c934c570f5682756084e804e45aefceaed4838af` as closure of the specific pre-activation gap affecting authenticated private media delivery and the clip-status, job-status, and download APIs. The correction reuses existing verification middleware/policy and preserves public-media and ownership authorization. |
| Activation boundary | Gates 1, 9 | MASTER OFF / NOT AUTHORIZED | Focused isolated evidence (36 tests / 235 assertions) and LIVE master-OFF read-only regression evidence close this blocker only. They do not authorize activation or declare verification fully ready; prior NOT READY evidence remains historical truth at its checkpoint. |
| Remaining pre-activation item | Gates 5, 9 | OPEN — SHOULD FIX BEFORE ACTIVATION | Successful verification while already authenticated may reach Dashboard without a clear visible confirmation. Keep this as a separate bounded UX package and revisit readiness afterward. |

## 2026-08-30 — Real email-verification acceptance and policy preservation

| Decision | Gate | Status | Rule |
|---|---|---|---|
| Real verification acceptance | Gates 1, 9 | PASS / ACCEPTED / CLOSED | One existing Admin account received the normal Shrang verification email and was verified by one owner click through the ID/email-hash-bound signed-link flow. `email_verified_at` became `2026-08-30T04:19:49+00:00`; no manual verification write or bypass occurred. |
| Activation boundary | Gates 1, 9 | MASTER OFF / NOT AUTHORIZED | Verification master remains OFF; verification-policy rows remain absent/0 and no dependent strict control is globally active. Successful verification of the Admin account is not global policy activation. Any activation requires separate explicit owner approval. |
| Scope boundary | Gates 1, 9 | DECIDED — preserve | No bulk email, settings write, other-account mutation, provider/payment/credit/media effect, application change, or phase start is part of this acceptance closure. The missing visible dashboard confirmation is a separate low-severity usability observation, not a failed verification acceptance. |

## 2026-08-30 — ADMIN-4 final owner acceptance

| Decision | Gate | Status | Rule |
|---|---|---|---|
| ADMIN-4 acceptance | Gates 3, 6, 9 | COMPLETE / OWNER ACCEPTED / CLOSED | After post-incident revalidation of original `f77abfa`, owner-approved Jobs correction `f118853`, and owner-approved AI Usage correction `31abd69`, Ajmal decided: “ADMIN-4 approved.” Protect the accepted Jobs and AI Usage scope and its truthful, sanitized, bounded, fail-closed behavior. |
| Jobs boundary | Gates 3, 6, 9 | DECIDED — protect | Preserve status/provider/type filters, bounded Job ID/clip search, query strings, generation type, attempts, timeline/duration, stale attention, safe links, sanitized Failure Reason, and fail-closed Retry not available. Do not add requeue, cancel, status mutation, or retry without complete persisted parameters, idempotency, and separate approval. |
| AI Usage boundary | Gates 2, 3, 6, 9 | DECIDED — protect | Preserve truthful totals, timeout-inclusive errors, Not recorded unknown cost, existing filters, 30-row bound, timestamps, response time/output length, sanitized Failure Reason, stored seven-day status/429 summary, and absence of unsupported provider/model/quota/health claims. |
| Continuation boundary | Gates 0, 9 | DECIDED | This closure starts neither ADMIN-5 nor another phase. The next eligible phase must be selected separately from current Product Completion, Defect/Risk, Decision, and Operations evidence. |

## 2026-08-30 — ADMIN-3 final owner acceptance

| Decision | Gate | Status | Rule |
|---|---|---|---|
| ADMIN-3 acceptance | Gate 9 | COMPLETE / OWNER ACCEPTED / CLOSED | After post-incident revalidation and the single approved Verification-column correction `8e83268`, Ajmal decided: “ADMIN-3 approved.” Protect the final Users index/detail scope and preserved existing ban/unban and credit-adjustment behavior. No new destructive power was accepted. |
| Continuation boundary | Gates 6, 9 | DECIDED | ADMIN-4 remains separate, unchanged, and unaccepted by this closure. |

## 2026-08-30 — Backup and PITR operating policy

| Decision | Gate | Status | Rule |
|---|---|---|---|
| One-current verified local backup | Gates 4, 9 | DECIDED — operational | Retain one fixed current database dump and one fixed current media archive. Never replace the prior good set until a candidate checksum, isolated restore/extraction, required-table, and exact core-count checks pass; refuse catastrophic source collapse. Preserve historical incident evidence outside rotation. |
| Recovery window | Gates 4, 9 | DECIDED — operational | Run the verified backup at minute 17 every six hours. Keep MariaDB binary logging in ROW format with 72-hour automatic expiration and `sync_binlog=1`; record recovery coordinates in the manifest. |
| Off-server coverage | Gates 4, 9 | OPEN — separate future decision | No off-server destination is configured by this package. Evaluate provider/off-server backup separately without weakening the accepted local verified-backup policy. |

## 2026-08-28 — Existing email verification restoration

| Decision | Gate | Status | Rule |
|---|---|---|---|
| Existing verification capability | Gates 1, 2, 5, 9 | DECIDED — complete without activation | Reuse `users.email_verified_at`, current authentication, current mail/queue, Welcome email, Admin Settings, and Laravel signed verification. No parallel account or token system and no migration. |
| Strict policy | Gates 1, 2, 5 | DECIDED — implemented behind master | When master, restriction, and AI-generation controls are ON, unverified users retain only verification/logout access and all current cost-generating routes fail before job creation, credit reservation, queue dispatch, or provider access. Existing balances remain intact. |
| Activation boundary | Gates 1, 9 | DEPLOYED OFF — owner acceptance required | Master remains OFF. One owner-controlled real email/link test and owner/admin access proof are required before a separate activation operation. Bulk outreach and verification incentives remain deferred. ADMIN-4 remains paused. |

## 2026-08-27 — ADMIN-3 Users investigation improvements

| Decision | Gate | Status | Rule |
|---|---|---|---|
| Existing Users investigation workflow | Gates 6, 9 | DECIDED — completed from current data | Users index may filter current active and email-verification state and show aggregate clip/failed counts. User Detail may show current account/verification/balance evidence plus bounded Clips, Generation Jobs, Credit Transactions, Credit Reservations, and Payment Orders with only proven existing-route links. |
| Function boundary | Gates 2–6 | DECIDED — preserve | Every exposed addition is read-only and operational. Existing ban/unban and credit-adjustment controls remain unchanged. No verification mutation, retry, refund, credit/reservation action, impersonation, deletion, provider action, new route, or placeholder is exposed. Per-job failure summaries are deferred because the current presenter would create per-row diagnostic queries. |
| Acceptance boundary | Gate 9 | TECHNICALLY COMPLETE LIVE | Owner desktop acceptance remains pending. Do not begin ADMIN-4. |

## 2026-08-27 — ADMIN-2 owner desktop table-width correction

| Decision | Gate | Status | Rule |
|---|---|---|---|
| Existing Admin table/list width | Gates 6, 9 | DECIDED — presentation-only correction | Clips, Users, Jobs, AI Usage, Payments, and Audit Log may use the available Admin desktop content width through one shared list-page hook. Preserve every existing column, datum, filter, link, action, sidebar behavior, and horizontal overflow fallback. Dashboard, forms/details, mobile Admin, public views, routes, queries, and business logic remain outside scope. |
| Acceptance boundary | Gate 9 | TECHNICALLY CORRECTED LIVE | Owner final desktop acceptance remains pending. Do not begin ADMIN-3. |

## 2026-08-26 — LIVE Pronunciation Maintenance Governance

| Decision | Gate | Status | Rule |
|---|---|---|---|
| Single pronunciation knowledge base | Gate 7 | DECIDED — LIVE | Use existing Admin → Language Hints. Do not create a parallel pronunciation system. |
| Candidate maintenance | Gates 7, 9 | DECIDED | Adding/editing unapproved candidates is an owner/admin data workflow. Approval remains an explicit linguistic/owner decision. Software or schema changes continue through normal development governance. |
| First confirmed correction target | Gate 7 | DECIDED — next, not applied | `لمر`; owner cue “Lmarr”; final `ر` must be clearly articulated. Ajmal first verifies the LIVE admin, then manages and explicitly approves the rule separately. This deployment does not mutate or approve it. |
| Historical Pashto Lyria false-positive | Gate 5 | POSTPONED | Do not reopen during pronunciation vocabulary maintenance. |

Date: 2026-08-20
Source of truth: `/home/shrang/laravel-app`

## 2026-08-24 — Bounded Gate 4 exception-repair approval applied

| Decision | Gate | Classification | Policy / constraint |
|---|---|---|---|
| Exact deterministic correction set | Gates 4, 9 | DECIDED — applied | Ajmal approved promotion of tested package `aa0704a`/`2429f86` and mutation of exactly 12 rows: 4 shared-key cover rows and 8 metadata-only cover rows. Apply completed 12/12 with zero skips/failures. |
| Excluded historical exceptions | Gate 4 | DECIDED — preserve | The 3 unrecoverable missing-song rows and 8 unknown orphan files were explicitly excluded, remained unchanged, and require separate evidence/decision. No regeneration or cleanup is authorized. |

Gate 4 practical implementation is COMPLETE for the durable architecture, the original 105 clean migrations, and these 12 deterministic corrections. Automated media backup coverage and retention/legal-hold policy remain OPEN.

## 2026-08-24 — Revised bounded Gate 4 migration approval

| Decision | Gate | Classification | Policy / constraint |
|---|---|---|---|
| Exact clean migration set | Gates 4, 9 | DECIDED — applied | Ajmal approved only the stricter 105-item mode-`0600` manifest. The 4 shared-key covers removed from the original 109 were explicitly excluded and remain OPEN. |
| Exception handling | Gate 4 | DECIDED — preserve | The 4 shared-key covers, 3 missing songs, 8 DB/file mismatches, and 8 orphan managed files must remain untouched pending separate evidence and approval. |
| Scoped completion | Gate 4 | EXISTS BUT BROKEN/RISKY — fixed for deterministic set | Exactly 105/105 approved assets migrated to verified private storage with zero skips/failures. Gate 4 physical migration is complete only for this clean set, not for excluded exceptions or open backup/retention policy. |

## 2026-08-23 — Durable media storage and lifecycle policy

| Decision | Gate | Classification | Policy / constraint |
|---|---|---|---|
| Private clip media is physically private | Gate 4 | DECIDED — implemented on staging | Store outside the web root on `media_private`; every playback/download request passes Laravel authorization; private responses are non-cacheable. Never create a public symlink to this disk. |
| Public media remains application-addressed | Gate 4 | DECIDED — implemented on staging | Public files may use `public`, but user-facing URLs remain canonical `/storage/{key}` application routes. Physical disk layout and future CDN implementation are not part of URLs. |
| Visibility transitions are verified moves | Gate 4 | DECIDED — implemented on staging | Copy, verify size/checksum, update MediaAsset/Clip, then remove an unshared source. Missing sources and destination conflicts stop safely; reruns are idempotent. |
| Temporary media is isolated and conservative | Gate 4 | DECIDED — implemented on staging | Only configured `media_temp` prefixes are eligible; minimum 24 hours and configured default 48 hours; ready MediaAsset files are never removed by temp cleanup. |
| Superseded/deletion policy | Gate 4 | PARTIAL DECISION — safe preservation | Superseded assets become `retired`; no automatic retired/orphan deletion. Explicit clip/account deletion removes controlled unshared files, fails closed, and records deletion failures. |
| Retention duration/legal holds | Gate 4 | OPEN | Ajmal must approve durations by media/data class before automatic retired-media or account-retention deletion is added. |
| LIVE reconciliation approval boundary | Gates 4, 9 | DECIDED | Backup DB/public/private media, deploy, migrate normally, run DRY-RUN, report categories, then require separate Ajmal approval for bounded `--apply`. |

Fresh matched manual DB/public/private-baseline rollback artifacts now cover this specific LIVE migration boundary. Automated ongoing public/private media backup coverage is still not established and remains an operational risk after this point-in-time set.

## 2026-08-23 — Refund/dispute credit policy

| Decision | Gate | Classification | Policy / constraint |
|---|---|---|---|
| Full confirmed refund or final dispute loss reverses the traceable purchased-credit grant exactly once | Gate 2 | EXISTS BUT INCOMPLETE — completed on staging | Preserve immutable grant/reversal ledger rows linked to payment order and verified webhook event. A safely supported negative balance records spent refunded credits truthfully. Dispute-open only flags; dispute-win restores only a proven prior dispute reversal and only once. |
| Partial or indeterminate refunds require manual review | Gate 2 | POSTPONE — automatic proportional recovery | Do not guess proportional credits. Flag the payment explicitly without automatic credit mutation. Refund-before-grant is blocked from later grant and flagged. |
| Historical pre-repair credit rows remain unknowable | Gate 2 | EXISTS BUT BROKEN/RISKY — historical evidence unavailable | Current ledger is authoritative from the repair point forward. Never fabricate missing reservations/debits; ambiguous historical jobs remain flagged and financially untouched. |

## 2026-08-24 — Pashto Pronunciation Decisions

| Status | Decision | Reason / boundary |
|---|---|---|
| DECIDED | Exact user-entered lyrics are canonical; normalization, automatic Singing Version, manual override, and provider text are separate concepts | Prevents silent lyric corruption and makes regeneration auditable |
| DECIDED | Pashto-only normalization removes transport/control differences but does not map Dari/Farsi/Urdu characters into Pashto letters | No unapproved semantic substitutions |
| DECIDED | Existing 10 hints remain descriptive notes; exact transformation replacement and source must be owner/linguist approved | Repository evidence does not establish authoritative replacement spellings |
| DECIDED | Request metadata stores mode/version/hashes/rule IDs, not duplicate lyric bodies; provider responses use an allowlist | Privacy and auditability without unnecessary lyric/audio persistence |
| PENDING | Actual Pashto singing-quality acceptance | Ajmal must listen to separately approved controlled real-provider outputs |
| POSTPONED | Historical Lyria prohibited-content false-positive | Explicitly outside this package; no retest or workaround performed |

## 2026-08-20 — Staging operation and promotion decisions

| Status | Decision | Gate | Evidence / boundary |
|---|---|---|---|
| DECIDED | Staging targets production-parity behavior with isolated mutable state | Gates 0, 9 | Same tested source/runtime; separate hostname, key, database, Redis DBs/prefix, worker, storage, logs, sessions, Basic Auth, synthetic data, mail, and payment safety |
| DECIDED | Git commit identity is the promotion unit | Gate 9 | Deploy, test, accept, and promote the same commit |
| DECIDED | Real staging Lyria/Gemini calls are permitted only when genuinely required and are cost-bearing | Gates 2, 9 | Initial English/Pashto Lyria and Gemini evidence remains valid; routine smoke does not repeat calls |
| DECIDED | Isolated tests must not inherit staging deployment config cache | Gate 9 | Use temporary `/tmp` test-cache paths or clear only staging caches, then restore them; never clear production cache for tests |
| DECIDED | Live Stripe activity remains disabled in staging | Gates 1, 2, 9 | Synthetic staging testing only |

| Status | Decision / completed direction | Commit / evidence | Gate | Classification | Current evidence / validation | Remaining risk | Next required action |
|---|---|---|---|---|---|---|---|
| DECIDED (scoped) | Repository governance follows the Shrang Development Constitution | `f32c217` | Gate 0 | EXISTS BUT INCOMPLETE — complete | Constitution and `AGENTS.md` committed | Living registers must remain current | Require register updates before task closure |
| DECIDED (scoped) | Cover generation uses Gemini 3.1 Flash Image and stores provider metadata | `9fef988`, `0e5879e` | Gates 2, 5 | EXISTS BUT BROKEN/RISKY — fix | Provider/job and metadata paths committed | Maturity, quota, cost, retry, and retention controls remain undecided/open | Record explicit provider approval and operational policy |
| DECIDED (scoped) | Invalid/unverified Stripe webhooks are rejected and not trusted for processing | `751c088` | Gates 1, 2 | EXISTS BUT BROKEN/RISKY — fix | Enforcement and regression coverage committed | Treatment of legacy unverified rows remains undecided | Approve idempotent reconciliation/quarantine policy |
| DECIDED (scoped) | `allow_download=false` denies non-owner API download and hides public MP3/reel download controls | `9b12ce3`; focused test 6 passed, 15 assertions | Gates 4, 5 | EXISTS BUT BROKEN/RISKY — fix | API/UI enforcement verified; playback and owner Studio behavior preserved | Durable private delivery remains undecided/incomplete | Decide revocable private-media delivery and storage split |
| DECIDED (scoped) | Production debug/log settings use debug off, daily warning logging, and 14-day retention | Environment change; no commit | Gates 1, 9 | EXISTS BUT BROKEN/RISKY — fix | Cache refresh completed successfully | Content-level redaction and provider-response retention remain open | Approve detailed logging allowlist and retention policy |
| OPEN | Durable private-media policy and public/private storage split | Known unresolved risk | Gate 4 | EXISTS BUT BROKEN/RISKY — fix | Download permission is only a partial control | Stable public URLs may bypass intended privacy | Decide delivery mechanism, revocation behavior, and transition plan |
| OPEN | Correction policy for staging-targeted `public/storage` symlink | Known unresolved risk | Gates 4, 9 | EXISTS BUT BROKEN/RISKY — fix | Explicitly not changed | Incorrect changes could break or expose media | Approve audited target and rollback plan before mutation |
| OPEN | Reconciliation of 58 private public-disk assets with `cdn_url` | Known unresolved risk | Gate 4 | EXISTS BUT BROKEN/RISKY — fix | Inventory count recorded; no mutation | Privacy and lifecycle exposure | Approve dry-run reconciliation and retention/migration rules |
| OPEN | Pending orders and unified cover/reel billing lifecycle | Known unresolved risk | Gate 2 | EXISTS BUT INCOMPLETE — complete | Signature verification does not reconcile financial state | Payment/credit divergence and cost leakage | Decide refund/release/retry rules and implement one lifecycle |
| OPEN | Active-account ban enforcement scope | Known unresolved risk | Gate 1 | EXISTS BUT BROKEN/RISKY — fix | No closure evidence | Disabled users may retain access | Decide enforcement points and session invalidation policy |
| OPEN | Lyrics, prompts, provider metadata, media, and log retention periods | Constitution open decision/current risk | Gates 1, 4 | EXISTS BUT INCOMPLETE — complete | Daily log file retention is scoped to 14 days only | Sensitive content may persist elsewhere | Approve retention/deletion policy by data class |
| OPEN | Urdu locale parse issue | Known issue, if still present | Gates 7, 9 | EXISTS BUT BROKEN/RISKY — fix | Current reproducibility unknown | Possible locale failure | Reproduce before deciding a fix |
| OPEN | Test-harness policy for MySQL-specific migrations under isolated SQLite | Full-suite evidence | Gate 9 | EXISTS BUT BROKEN/RISKY — fix | Full suite: 15 tests, 7 passed, 1 failed, 7 errors; media suite passes | CI isolation gate remains unreliable | Decide compatible migration/test-schema approach in a separate task |

## 2026-08-17 — Private Media Delivery/Storage Planning

Status: OPEN — Ajmal decisions required before tests and implementation planning.

- Must old direct URLs stop working immediately when a clip becomes private?
- Storage target: local private delivery, private object storage, or object storage plus CDN authorization?
- Should every asset have a private canonical copy and a public publication copy?
- What should the private playback URL TTL be?
- Are private embeds allowed or prohibited?
- Which asset types are downloadable when `allow_download=true`?
- What is the required public-to-private transition behavior?
- What is the rollback/retention window?
- What is the CDN purge/invalidation approach?
- Should `cdn_url` be deprecated or used only for public publication?
- Is the staging symlink target intentional or historical?

## 2026-08-17 — Private Media Direct URL Revocation

- Decision: Yes, old/direct URLs must stop working when a clip becomes private. Private must mean technically private, not only hidden from pages.
- Status: DECIDED.
- Implementation status: Not implemented yet.
- Remaining work: Design and safely test authorized private delivery, legacy-media migration/reconciliation, URL revocation, rollback, retention, and any CDN invalidation before implementation.

## 2026-08-24 — Pronunciation Knowledge Governance

- Decision: Shrang pronunciation knowledge is managed through the existing Admin Language Hints system. New pronunciation systems must not be created in parallel without architectural justification and Ajmal approval.
- Decision: Only active, owner-approved, general-scope rules may affect default generation. Dialect-specific rules remain stored and testable but are not applied globally.
- Decision: Original lyrics remain canonical. Provider pronunciation guidance and optional derived Singing Version replacement are separate rule functions.
- Decision: New and materially edited rules require review. Ajmal/native-speaker approval is valid provenance and does not require an academic source; published-source approval requires its reference.
- Decision: Actual singing quality remains unaccepted until Ajmal completes controlled listening. No current rule was linguistically approved by this implementation package.

## 2026-08-27 — Simple Experience-Driven Language Hints and Ephemeral Testing

- The existing Language Hints backend remains the single pronunciation knowledge base. Manual admin save is explicit owner-approved knowledge, active by default unless disabled; source/reference, review state, and dialect are not required in the normal workflow. Useful audit metadata remains internal.
- Pronunciation improvement is experience-driven: owner/native-speaker feedback creates or edits a hint, and future matching Pashto lyrics reuse it. No autonomous correctness judgment or historical self-learning mechanism is claimed.
- Do not bulk-load speculative rules. Correct pronunciations need no forced hint. Use provider guidance first; Singing Version only if guidance fails.
- Persistent public STAGING is decommissioned because divergence and recovery failures made it unreliable for owner acceptance. Future risky work uses isolated tests, ephemeral worktrees, temporary databases, and explicit LIVE owner acceptance. Persistent staging requires a new explicit owner decision.
- The historical Pashto Lyria prohibited-content false-positive remains POSTPONED.

## 2026-08-27 — ADMIN-1 Navigation + Compact Owner Dashboard

| Decision | Gate | Classification | Policy / constraint |
|---|---|---|---|
| Existing Admin improvement package | Gates 6, 9 | DECIDED — ADMIN-1 implemented | Owner approved only grouped existing navigation, three label changes, compact existing-evidence Dashboard attention, and the responsive support needed by those elements. Existing routes and Admin architecture remain authoritative. |
| ADMIN-1 boundary | Gates 2–7 | DECIDED — preserve | No Admin Clips page, user/jobs/AI/settings redesign, financial control, moderation, retry, provider behavior, product-flow, Language Hints, public frontend, migration, or destructive action was authorized. ADMIN-2 requires a new owner decision. |

## 2026-08-27 — ADMIN-2 Admin Clips + basic cross-links

| Decision | Gate | Classification | Policy / constraint |
|---|---|---|---|
| Existing Admin Clips visibility | Gates 4, 6, 9 | DECIDED — ADMIN-2 implemented | Add one read-only Clips index inside the existing Admin with approved title/user/status/visibility/type filters, ready primary media indicators, latest-job context, pagination, and existing-route links. No parallel content system or mutation endpoint. |
| Cross-link and diagnostic boundary | Gates 3–6 | DECIDED — preserve | User links use existing Admin Users; latest jobs use the supported Jobs status context; Studio appears only when the existing owner policy authorizes the current admin; Player appears only for public Ready clips. Per-row failure reasons remain deferred to avoid diagnostic queries. |
