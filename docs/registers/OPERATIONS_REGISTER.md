# Operations Register

## 2026-09-04 — v3.0 governance-only adoption boundary

- Starting repository evidence: `main` at `9cece45fc36987b2a8c2eda637dcd37a12a915d6`; the owner-supplied `docs/SHRANG_DEVELOPMENT_CONSTITUTION_V3_DRAFT.md` was the only untracked item.
- Scope: governance files only. No application code, runtime configuration, migration, database read/write, LIVE data/content/credit/job/media action, provider/Stripe call, queue/worker/scheduler/cache operation, cleanup, or application test.
- The corrected `docs/SHRANG_DEVELOPMENT_CONSTITUTION_V3.md` is the canonical completion authority after this package commit. v2.2 and all historical register entries remain preserved.
- Current truth after adoption: Product Gates 0–9 OPEN; Admin Improvement COMPLETE / OWNER ACCEPTED / DONE / PROTECTED; final product owner acceptance NOT RECORDED.
- Post-register correction sequence now recorded: `2e3b7a5`, `c64c053`, `590f2f0`, `96aa3f0`, `9cece45`. The exact Create-entry `9cece45` correction still requires owner real-browser acceptance. Correction 1B is NOT STARTED.
- Gate 0 remains OPEN. Exact next operation requires separate authorization: factual LIVE baseline verification and complete requirement traceability. No LIVE baseline verification occurred in this package.

## 2026-09-03 — Final Product QA operational closure

- Final-QA operational foundation PASS: MariaDB, Apache, Shrang worker, cron/scheduler, configured Redis queues, storage capacity, HTTPS, six-hour verified backup, and PITR were healthy. Binlogging remained ON in ROW format with 259,200-second retention and `sync_binlog=1`.
- Unique stale-Reel reconciliation: safe job `01a06292…6393` changed running→failed and safe expired reservation `01a06292…6df6` changed held→released at `2026-09-03T01:43:20Z`. The owning clip remained ready/public; no Reel output existed or was attached. Stored/spendable balance stayed 0→0; credit transactions stayed 36; no provider/AI call, FFmpeg generation, retry, dispatch, debit, credit, payment, package, setting, moderation, email, clip, media, or other-record mutation occurred.
- Expected aggregates passed: running Reels 1→0; stale Reels 1→0; held reservations 1→0; released reservations 50→51; total reservations 87→87; credit transactions 36→36; aggregate balances remained 20,230. Queues remained empty and services/routes remained healthy.
- Recovery evidence: verified pre-change backup timestamp `2026-09-03T01:20:31Z`; owner-only checkpoint `/home/shrang/backups/current/pre_stale_reel_reconciliation_20260903T012031Z/` preserves verified database and media artifacts. Verified post-change backup timestamp `2026-09-03T01:44:53Z`. Both sets passed checksum, gzip integrity, core/catastrophic-loss guard, isolated restore, manifest, and media verification; the pre-change checkpoint remained valid afterward.
- Payment evidence: read-only LIVE Stripe retrieval checked the exact 10 local Pending orders through two PaymentIntent and eight Checkout Session retrievals. All objects were found; no Stripe or LIVE database write occurred. Both intents were unpaid with zero received, and all sessions were expired/unpaid. Customer-money blockers: 0; rows remain historical cleanup only.
- Ajmal then completed the one required owner-controlled real LIVE Song check and reported successful generation, correct credit behavior, successful playback, acceptable audible output, and correct expected flow/result behavior.
- Final end-to-end Product QA is **COMPLETE / PASSED** with technical blockers 0 and remaining owner manual QA checks 0. Overall Shrang final product owner acceptance remains **NOT YET RECORDED**. Exact next decision: final owner product acceptance.

## 2026-09-02 — ADMIN-FINAL final owner acceptance and Admin program closure

- Truthful sequence: technical correction `5bb5bee23de2ec1084667bbe8968b473de66eba4` completed first; UI-density correction `565821e3322680ab4d2bf30dfd7ad24363dc98f4` completed next; owner acceptance remained pending after both deployments.
- Clarification: the earlier operational phrase `owner final desktop acceptance YES` meant owner acceptance was required, not that it had already occurred. No historical entry is rewritten or deleted.
- Subsequent owner decision recorded exactly: “ADMIN-FINAL approved.” ADMIN-FINAL is now **COMPLETE / OWNER ACCEPTED / CLOSED**, with zero remaining technical blockers.
- ADMIN-1, ADMIN-2, ADMIN-3, ADMIN-4, ADMIN-5, ADMIN-FIN, ADMIN-MOD, and ADMIN-FINAL are all closed. The Shrang Admin Improvement program is **COMPLETE / OWNER ACCEPTED / CLOSED**. No additional Admin package is opened.
- Exact next phase: **Final end-to-end product QA — NOT STARTED**. This documentation-only closure performs no application, LIVE, database/schema, content, financial, configuration/cache, test, or worker change.

## 2026-09-02 — ADMIN-FINAL owner-UI density correction deployment

- Exact tested implementation commit: `565821e` (`admin: compact summary information layout`), fast-forwarded from `5bb5bee23de2ec1084667bbe8968b473de66eba4` with no migration or worker restart.
- Focused isolation: 15 tests / 211 assertions PASS with `APP_ENV=testing`, `SHRANG_TEST_ENVIRONMENT=isolated`, SQLite `:memory:`, temporary Laravel caches, and provider/payment credentials blank.
- Deployment: only the Blade view cache was rebuilt. LIVE read-only rendering confirmed six compact AI Usage cards, all existing metric labels, Provider Activity, usage records, Audit headings, structured evidence, pagination, and the scoped spacing hook; mutating SQL was zero.
- HTTP health: homepage/login `200`; guest AI Usage/Audit Log redirected `302` to protected authentication. No Admin form/action was submitted and no database, finance, credit, moderation, settings, provider, generation, user, content, or queue write occurred.
- Status: ADMIN-FINAL technical blockers `0`; owner final desktop acceptance `YES`; final end-to-end product QA `NOT STARTED`.

## 2026-09-02 — ADMIN-MOD LIVE deployment accepted and closed

- Exact implementation commit: `147e087c0fe441481816a9aba149976cd20c8172` (`admin: add moderation and reporting workflow`).
- Pre-migration safety: fresh database/media backup verification PASS; MariaDB ROW binlogging, 72-hour retention, and `sync_binlog=1` healthy; worker active; relevant queues empty.
- Deployment: the single authorized migration `2026_09_02_010000_create_clip_reports_and_add_clip_moderation` completed successfully; only the production route cache was rebuilt; no service restart was required because no long-lived worker code changed.
- LIVE read-only result: homepage/login `200`; Admin Moderation and eligible report UI render PASS; Admin authorization preserved; clips `530→530`, public `123→123`, private `407→407`, public-ready `68→68`, moderation-hidden `0`; Discover features `30→30`, blocked `0→0`; report count `0`; clip-state digest remained `7d1b1b17d0dbf37aed389deb42a80c82d01c8362694182a875a3816c2b965644`; worker active and queues `0/0/0`.
- Side-effect boundary: no real report, review, dismiss, hide, restore, ban/unban, delete, media/content mutation, payment/credit action, provider action, setting change, or LIVE write occurred beyond the authorized schema migration and route-cache rebuild.
- Owner acceptance: after desktop review of the deployed Moderation page, Ajmal stated “its ok, go ahead”. ADMIN-MOD is **COMPLETE / OWNER ACCEPTED / CLOSED**. `ADMIN-FINAL — final Admin performance / owner acceptance` remains NOT STARTED; final end-to-end product QA follows ADMIN-FINAL.

## 2026-09-02 — ADMIN-FIN-3B deployment acceptance and final ADMIN-FIN closure

| Operation | Evidence | Result / boundary |
|---|---|---|
| Exact accepted deployment | Commit `5dfb623b07e7fb3541048918e0eb81e355ae3a32`; one forward-only PaymentOrder migration added nullable `purchased_credits` and `package_name_snapshot`; no backfill. All 12 historical orders remained NULL. Worker restarted and active; queues healthy. | ADMIN-FIN-3B COMPLETE / OWNER ACCEPTED / CLOSED — Ajmal: “ADMIN-FIN-3B approved” |
| Financial invariants | Payment orders `12→12`; credit transactions `33→33`; aggregate user credits `20,090→20,090`; webhooks `7→7`; refunded `2→2`; package commercial-state digest unchanged. ADMIN-FIN-1/2 and Gate 2 refund/dispute behavior remained unchanged. | PASS — no financial write beyond the authorized schema migration |
| Parent phase and continuation | ADMIN-FIN-1, ADMIN-FIN-2, ADMIN-FIN-3A, and ADMIN-FIN-3B are all closed. Postponed financial additions remain deferred and are not blockers. | `ADMIN-FIN — Financial-control safety`: COMPLETE / OWNER ACCEPTED / CLOSED. No further ADMIN-FIN package opened. Next: `ADMIN-MOD — Moderation/reporting`, NOT STARTED. |

## 2026-09-02 — ADMIN-FIN-3A owner-acceptance closure

| Operation | Evidence | Result / boundary |
|---|---|---|
| Exact accepted package | Commit `37be6226757109ca20e561c36f282b632c365a77`; 30 tests / 310 assertions PASS with guarded SQLite `:memory:` and no real Stripe calls. Owner desktop review passed. | COMPLETE / OWNER ACCEPTED / CLOSED — Ajmal: “ADMIN-FIN-3A approved” |
| Financial and LIVE boundary | Closure is documentation-only. No application, database, package, payment-order, credit, Stripe, webhook, user, setting, test, or configuration mutation occurred; ADMIN-FIN-1, ADMIN-FIN-2, and Gate 2 webhook/refund accounting remain unchanged. | PASS — no LIVE package or financial writes |
| Continuation boundary | Purchase snapshots and package/order backfill were not implemented; no historical financial reconstruction or foreign-key migration is authorized. Foreign-key deletion hardening remains postponed; currencies remain USD-only; no subscriptions, coupons, or new package types. | Next candidate: `ADMIN-FIN-3B — immutable purchase snapshots`; NOT STARTED / MIGRATION NOT AUTHORIZED |

## 2026-09-01 — ADMIN-FIN-2 deployment and owner-acceptance closure

| Operation | Evidence | Result / boundary |
|---|---|---|
| Exact tested deployment | Commit `15dba618f76628376078d2ac6574aa7260f7fa9f`; 34 affected tests / 277 assertions PASS with guarded SQLite `:memory:` and mocked Stripe behavior. Exactly one Admin Full Refund route and one Stripe dispatch are deployed; no migration or service restart was required. | COMPLETE / OWNER ACCEPTED / CLOSED — Ajmal: “ADMIN-FIN-2 approved.” |
| Non-mutating LIVE validation | Payment review and historical refund evidence rendered; Admin authorization, one protected POST route, homepage/login, and old-control removal passed. LIVE had zero currently paid/eligible orders, so no refund control was exercised. Aggregates remained payment orders `12→12`, credit transactions `33→33`, total user-credit balance `20,062→20,062`, webhook events `7→7`, refunded `2→2`, with partial/manual-review/dispute aggregates `0→0`; mutating SQL was zero. | PASS — no real Stripe call, refund POST, payment/credit mutation, ledger write, or other LIVE financial write |
| Policy and continuation boundary | Admin supports safe Full Refund only; verified Stripe webhooks remain final refund and purchased-credit accounting authority. Partial refunds are POSTPONED pending explicit proportional policy and are not an ADMIN-FIN-2 defect. | Protect accepted ADMIN-FIN-2. Next is `ADMIN-FIN-3 — Credit Package safety`, NOT STARTED. |

## 2026-09-01 — ADMIN-FIN-1 deployment and owner-acceptance closure

| Operation | Evidence | Result / boundary |
|---|---|---|
| Exact tested deployment | Commit `76654f493a508cc0e3a7e1f1737c0fdddc5394f8`; 20 tests / 211 assertions PASS with isolated SQLite `:memory:`. No migration or long-lived-service restart was required. | COMPLETE / OWNER ACCEPTED / CLOSED — Ajmal: “ADMIN-FIN-1 approved.” |
| Non-mutating LIVE validation | Admin user page, explicit Add/Deduct control, bounds, token, history columns, authorization middleware, homepage/login, and protected guest behavior passed. Aggregate invariants remained credit transactions `33→33`, total user-credit balance `20,062→20,062`, manual-adjustment audits `0→0`, and total audits `120→120`. | PASS — no LIVE adjustment, balance, payment, or other financial write |
| Scope boundary | Payment/refund mutation, Stripe, automated refund/dispute accounting, Credit Packages, users outside read-only rendering, settings, providers, tests, and configuration were unchanged. Existing negative-balance permission was preserved without a new overdraft decision. | Protect ADMIN-FIN-1; next is `ADMIN-FIN-2 — unsafe manual payment/refund mutation control`, NOT STARTED |

## 2026-09-01 — ADMIN-5 deployment and owner-acceptance closure

| Operation | Evidence | Result / boundary |
|---|---|---|
| Exact package | Initial ADMIN-5 `de17273ee74a22191bb471db7766a536f385a2b8`; final fail-closed correction `4d9489f1f5a33d54fd8d972a425cb946dd9a6535`. Final isolated validation passed 40 tests / 261 assertions with SQLite `:memory:` and fake HTTP/provider behavior. | COMPLETE / OWNER ACCEPTED / CLOSED — Ajmal: “ADMIN-5 approved.” |
| LIVE deployment health | Current supported modes remained Song `dev_pro_60` and Bed `dev_pro_180`; Settings and AI Settings rendered healthy; homepage/login returned `200`; worker was restarted once to load long-lived generation code and remained active; queues were `0/0/0`. | PASS — no invalid value was written to LIVE and no provider call occurred |
| Side-effect boundary | No migration, LIVE setting/database mutation, provider dispatch, payment/credit, user, media, verification, or configuration action was part of final validation or this governance closure. | Preserve accepted scope and historical checkpoint rows; next is `ADMIN-FIN — Financial-control safety`, not started |

## 2026-09-01 — Refund/dispute accounting LIVE deployment closure

| Operation | Evidence | Result / boundary |
|---|---|---|
| Exact tested deployment | Fast-forwarded `main` from `bd53cd8b28a6812b0d0b1bcb0a9e06cf3d8b114e` to reconciliation commit `3cdeccadea3e7f4374ae0c641f82c85dc323ce9b`; no migration or historical financial repair occurred. | COMPLETE / DEPLOYED / CLOSED |
| Non-mutating financial validation | LIVE counts remained `payment_orders` 12→12, `credit_transactions` 33→33, `credit_reservations` 83→83, and `webhook_events` 7→7. No real refund, dispute, payment, Stripe call, webhook replay, or LIVE credit mutation occurred. | PASS — financial state unchanged |
| Runtime activation and health | Long-lived worker restarted once only to load payment job code; worker active, queues `0/0/0`, Stripe webhook route present, homepage/login HTTP `200`, and final application worktree clean. | PASS; no provider, user, media, verification, or configuration effect |
| Policy boundary | Full refund/dispute accounting is traceable and idempotent; missing/conflicting linkage fails closed. Partial refunds retain the established manual-review policy without proportional automation. | KEEP / PROTECT; historical financial repair remains separate and unauthorized |

## 2026-09-01 — Diagnostic source-prevention LIVE deployment closure

| Operation | Evidence | Result / boundary |
|---|---|---|
| Exact tested deployment | Fast-forwarded `main` from `1e32a782cff28dbfee9e366f4da23763858081fe` to source-prevention commit `e0c294fbe2b6839c3a56ab8eb6e8cb63c90a9c15`; no migration, configuration/cache operation, LIVE DB write, historical-row change, log deletion, or provider/payment/credit/user/media/verification action occurred. | FIXED / DEPLOYED / CLOSED |
| Runtime activation and health | Long-lived worker restarted once only to load job code; worker active/running, Redis queues default/ai-generation/notifications `0/0/0`, homepage HTTP `200`, protected Create HTTP `302`, and final worktree clean. | PASS |
| Retention boundary | New unsafe diagnostic sources are blocked. Historical raw rows/logs were not altered; full `webhook_events.payload` persistence and historical retention/cleanup architecture are unchanged. | POSTPONED / separate future package; no payment semantics or user-visible behavior changed |

## 2026-08-31 — Deployment credential-source drift closure

| Operation / area | Evidence | Status / constraint | Required next action |
|---|---|---|---|
| Laravel MySQL credential/config source | Secret-safe read-only comparison found current `.env` and `bootstrap/cache/config.php` MATCH for every explicitly supplied affected database key. Each source independently authenticated with `SELECT 1`; no DB process override, worker systemd `EnvironmentFile`, literal worker-unit override, or identified Apache override exists. CLI/current cache MATCH; LIVE web returned HTTP 200; the active long-lived worker started after the current cache was created and has zero observed DB-authentication failures; Redis queues were 0/0/0. | PASS — NO CURRENT DRIFT / HISTORICAL REGISTER ITEM STALE / CLOSED. A normal supported future config-cache rebuild would resolve the same effective database configuration on current evidence. | No credential/configuration correction, rotation, cache rebuild, service operation, or restart is required. Preserve the 2026-08-23 `Config source drift` row as historical checkpoint evidence; do not treat it as a current blocker. |

## 2026-08-31 — LIVE email-verification activation governance closure

| Operation / area | Evidence | Status / constraint | Required next action |
|---|---|---|---|
| Verification-policy activation | Successfully completed at `2026-08-31T03:51:30+00:00`: master `1`, restrict-unverified `1`, require-generation `1`, allow-existing-login `1`; verified Admin healthy, unverified restrictions validated, and public access preserved. No rollback and no bulk email. | LIVE ACTIVE / SUCCESSFUL / CLOSED | Monitor and protect the accepted policy; do not repeat activation or change settings through governance work. |
| Final read-only confirmation | Exact clean application HEAD before closure: `ea0dbf66aed58a8304f581c7f42ad8204a40dffc`. Read-only policy/Admin audit returned the same four effective values and activation timestamp; exactly one Admin exists and is active and verified. | PASS — zero corrective action required. No application/code/UI/settings/user/email/provider/payment/media action was performed. | Commit only these five living-register updates, then inspect the registers and stop before the separately selected next package. |

## 2026-08-30 — Verification success-confirmation closure boundary

| Operation / area | Evidence | Status / constraint | Required next action |
|---|---|---|---|
| Authenticated post-verification success confirmation | `a4c60297f031bc683dc4c790201e0c56954fc77b`; 37 focused tests / 256 assertions PASS with `APP_ENV=testing`, isolated sentinel, SQLite `:memory:`, empty `DB_URL`, and central fail-closed guard. One-time Dashboard flash, guest flow, invalid/expired refusal, already-verified idempotency, and verification/security regressions PASS. LIVE: Homepage 200, Login 200, verified Admin Dashboard 200, ordinary Dashboard false-success NO, policy rows 0, mutating SQL 0. | FIXED / CLOSED. Master remained OFF. No migration, LIVE write, settings/user mutation, email, provider/payment/credit effect, or media effect. Activation is not authorized. | Run a separate final Gates 1/9 rollout-readiness decision. Do not turn master ON or treat this closure as rollout approval. |

## 2026-08-30 — Verification access-isolation closure boundary

| Operation / area | Evidence | Status / constraint | Required next action |
|---|---|---|---|
| Strict verification coverage for authenticated private media and status/download APIs | `c934c570f5682756084e804e45aefceaed4838af`; 36 focused isolated tests / 235 assertions PASS with SQLite `:memory:` and zero LIVE MySQL test connections. LIVE master-OFF read-only regression: Homepage/Login, verified Admin private media, clip-status, job-status, download, and guest public media PASS; policy rows 0; mutating SQL 0. | ACCESS-ISOLATION BLOCKER CLOSED. Master remains OFF; activation is NOT authorized. No master-ON LIVE test, migration, LIVE write, settings/user mutation, email, provider/payment/credit effect, or media mutation occurred. | Preserve the separate OPEN success-confirmation UX issue as SHOULD FIX BEFORE ACTIVATION. Revisit activation readiness after remaining pre-activation work; do not activate from this closure. |

## 2026-08-30 — Real email-verification/link acceptance closure

| Operation / area | Evidence | Status / boundary |
|---|---|---|
| One-email Phase A | Unique active Admin was initially unverified; effective master/restriction/generation policy OFF with 0 verification settings rows. Existing recipient-bound, expiring signed `https://shrang.com` notification rendered Shrang presentation. Exactly one normal notification was accepted; queue `0→1→0`, failed jobs `0→0`, direct observed DB mutations 0, and no automatic retry occurred. | PASS; one real email delivered and no second message sent |
| Owner click and Phase B | Ajmal received the email in Gmail, clicked Verify Email Address once, and reached the normal Shrang dashboard. Read-only post-click state showed the same active Admin VERIFIED with `email_verified_at=2026-08-30T04:19:49+00:00`. No manual verification write, settings write, or file change occurred. | PASS / ACCEPTED |
| Policy/integrity | Verification master, strict restriction, and generation restriction remained OFF; verification-policy rows remained 0. No global activation, bulk mail, other-account mutation, provider/payment/credit/media effect, migration, code change, or service/config operation occurred. | CLOSED; future activation requires separate explicit owner approval |

## 2026-08-30 — ADMIN-4 post-incident and owner-acceptance closure

| Operation / area | Evidence | Status / boundary |
|---|---|---|
| Technical revalidation | Original `f77abfa`: `tests/Feature/Admin/AdminOperationsTest.php` passed 8 tests / 94 assertions on guarded SQLite `:memory:` with zero LIVE MySQL test connections or LIVE mutations. Jobs retained status/provider/type filters, bounded search, query preservation, 30-row pagination, 4 SELECTs, no N+1/raw errors/mutation controls, and fail-closed retry. AI Usage retained timeout-inclusive errors, truthful Not recorded cost, provider/capability/status/date filters, 30-row pagination, 7 SELECTs, bounded aggregates, no N+1, stored seven-day status/429 summary, and no unsupported claims. | PASS / EXISTS — PROTECTED |
| Jobs owner correction | Owner initially withheld acceptance because failure cause and unavailable-retry explanation were unclear. Exact commit `f118853` presents Job / Clip, Generation Type, Song / Bed Music, Completed, Finished, Failure Reason, Action, Retry not available, incomplete-original-details explanation, sanitized reasons, and truthful generic fallback. Correction passed 4 tests / 60 assertions on SQLite `:memory:`; 4 queries before/after, 30 rows, no N+1, migration, DB write, LIVE mutation, or provider/payment/credit/user/media/email effect. | PASS; retry remains fail-closed |
| AI Usage owner correction | Owner initially withheld acceptance because metric labels and time periods were technical or ambiguous. Exact commit `31abd69` presents Total AI Calls, Failed / Timed-out Calls, Provider Cost Data, Average Provider Response Time, Today's/This Week's Usage, Provider Activity — Last 7 Days, Successful/Errors/Timeouts/Rate Limits (429), Provider / Capability, Response Time / Output Length, Failure Reason, and Date / Time. Cost remains Not recorded where unknown; sanitized reasons and claim boundaries remain intact. Correction passed 8 tests / 127 assertions on SQLite `:memory:`; 7 queries before/after, 30 rows, no N+1, migration, DB write, LIVE mutation, or provider/payment/credit/user/media/email effect. | PASS |
| Final acceptance | Ajmal’s binding desktop decision: “ADMIN-4 approved.” Accepted scope adds no requeue, cancel, status mutation, destructive power, quota estimate, or provider-health/model claim. | COMPLETE / OWNER ACCEPTED / CLOSED; no later phase started |

## 2026-08-30 — ADMIN-3 post-incident closure

| Operation / area | Evidence | Status / boundary |
|---|---|---|
| Technical revalidation | Original `9de9385` package passed 6 focused tests / 87 assertions on guarded SQLite `:memory:` with zero LIVE MySQL test connections. LIVE read-only validation retained a 2-query/30-row Users index, 8-query/15-Clip User Detail, ten-row Jobs/transaction/reservation/payment histories, safe links, no N+1, and zero LIVE writes. | PASS |
| Owner correction | Initial desktop review did not accept the list without direct verification state. Exact tested commit `8e83268` adds only the approved Verification column; correction suite passed 6/91 on isolated SQLite, LIVE index remained 2 queries with zero Clip hydration, and there was no migration, user/account mutation, verification activation/email, or provider/payment/credit/media effect. | PASS |
| Final acceptance | Ajmal’s binding decision: “ADMIN-3 approved.” Existing ban/unban and credit-adjustment behavior remains preserved; no new destructive power was added. | COMPLETE / OWNER ACCEPTED / CLOSED; ADMIN-4 unchanged and unaccepted |

## 2026-08-30 — Backup/PITR operational closure

| Operation / area | Evidence | Status / boundary |
|---|---|---|
| Verified current backups | Fixed DB dump/checksum/manifest/log and media archive/checksum under `/home/shrang/backups/current/`; candidate DB restored with exact 25-table/core-count match; media extraction matched 390 files and 1,173,320,683 source bytes. Prior verified set remained until replacement passed. | PASS; one current scheduled DB/media set retained; historical incident evidence untouched |
| Replacement safety | Required-table and measured count floors, prior-manifest decline tolerances, exclusive lock, checksum, hard `shrang_backup_verify_*` name guard, failure logging/syslog, candidate cleanup, and rollback hard links are installed. | PASS; catastrophic-loss replacement refuses non-zero and preserves prior good backup |
| PITR and schedule | MariaDB 10.11.19: `/var/lib/mysql/shrang-bin.*`, ROW, 259200-second retention, `sync_binlog=1`; disposable logged create/insert proof passed and was removed. `/etc/cron.d/shrang-backup` runs `/usr/local/sbin/shrang-backup` at `17 */6 * * *`. | LIVE OPERATIONAL PASS; verification restores suppress only their own binlogging |
| Closure boundary | Repository sources/runbook match installed LIVE artifacts; this Git/governance closure changes no installed behavior. | Off-server backup remains unconfigured/separate; F4 lost-window rebuild and all Admin work remain paused |

## 2026-08-28 — Guest verification and transactional email promotion

| Operation / area | Evidence | Status / boundary |
|---|---|---|
| Exact promotion | Clean LIVE `0f29c08` fast-forwarded to tested application commit `436c679`; route/Blade caches rebuilt; only `shrang-worker.service` restarted to load changed notification code. | PASS; no migration |
| Activation and integrity | Verification master remains OFF; no verification-setting/user/credit/payment/provider/generation mutation; no real email sent. | PASS |
| LIVE validation | Guest callback has no auth middleware; synthetic signed URL validates; Welcome/Verification/Reset render Shrang-only presentation; auth/invalid-link HTTPS smoke PASS. | Ready for one separately authorized real verification email/link test; no bulk mail or enforcement activation |

## 2026-08-28 — Bounded real verification-email acceptance attempt

| Operation / area | Evidence | Status / boundary |
|---|---|---|
| Owner-controlled preflight | Exact account match 1; Admin, active, unverified; master OFF; queue empty | PASS |
| Single real notification | One normal queued verification-notification invocation; no Welcome mail or second send | QUEUED ONCE; DELIVERY FAIL |
| Blocking evidence | Retained failure is bound to the approved account and verification notification; running worker could not resolve `verification.verify` | STOP — no restart/retry/resend authorized in this task |
| Integrity | Account remains unverified; all other users unchanged; protected generation/credit/payment/provider totals unchanged; master OFF | PASS; activation remains prohibited |

## 2026-08-28 — Existing email verification restoration promotion

| Operation / area | Evidence | Status / boundary |
|---|---|---|
| Preflight and rollback | LIVE clean at exact `32d8124`; worker active; scheduler cron present. Transactional dump `shrang_live_pre_email_verification_20260828T034734Z.sql`, 320,892,228 bytes, mode `0600`, clean completion marker. | PASS; no migration |
| Exact promotion | LIVE fast-forwarded to isolated/tested application commit `db6a283`; config, route, and Blade caches rebuilt. No worker restart, user-row update, email, queue dispatch, provider call, credit/payment action, or media mutation. | PASS; master OFF and verification setting rows remain 0 |
| Technical validation | Signed LIVE-domain URL construction, route coverage, owner-readable settings, verification notice, protected-count integrity, and HTTPS smoke PASS. | Ready only for one separately authorized owner-controlled real email/link test; enforcement activation, bulk outreach, bonus, and ADMIN-4 remain out of scope |

## 2026-08-27 — ADMIN-3 Users investigation promotion

| Operation / area | Evidence | Status / boundary |
|---|---|---|
| Preflight and rollback | LIVE clean at expected `df79152`; fresh transactional dump `shrang_live_pre_admin3_20260828T014307Z.sql`, 320,888,196 bytes, mode `0600`, clean completion; worker active and scheduler entry present. | PASS; no migration |
| Exact promotion | Clean LIVE fast-forwarded to isolated/tested application commit `9de9385`; only Blade views cleared/cached as application user; routes/config unchanged; no worker restart. | PASS |
| Technical validation | Existing records prove both filters, aggregate counts, View links, account summary, bounded Clips/Jobs/credits/reservations/payments, safe links, existing control forms, 2-query index, 8-query/15-Clip detail, protected counts unchanged, and zero mutating SQL. Broader Admin/public smoke PASS. | All visible additions operational; no placeholder/future control; OWNER DESKTOP ACCEPTANCE PENDING; ADMIN-4 not started |

## 2026-08-27 — ADMIN-2 desktop table-width correction promotion

| Operation / area | Evidence | Status / boundary |
|---|---|---|
| Preflight and rollback | LIVE clean at expected `a913f30`; exact presentation-only commit is directly reversible; no migration, schema/data path, or normal-governance need for a database dump. Scheduler entry present and worker active. | PASS; no database, provider, queue, payment/credit, or media action |
| Exact promotion | Clean LIVE fast-forwarded to isolated/tested application commit `671c66a`; only Blade views cleared/cached as application user; static CSS cachebuster changed through file modification time; no worker restart. | PASS |
| Technical validation | Six approved Admin pages render the shared wide-list hook/table and overflow fallback; Clips content and Users View preserved; existing Clips query count remains 5; protected counts and mutating queries unchanged/zero; Dashboard and public smoke PASS. | OWNER DESKTOP ACCEPTANCE PENDING; ADMIN-3 not started |

## 2026-08-27 — My Clips failed-card regression promotion

| Operation / area | Evidence | Status / boundary |
|---|---|---|
| Owner direction and rollback | Owner rejected My Clips reason text due to mobile usability/performance and approved only its removal plus per-card query removal. Fresh dump `shrang_live_pre_my_clips_regression_20260827T200048Z.sql`: 321,054,492 bytes, mode `0600`, clean footer. | PASS; no migration or data mutation |
| Exact promotion | Clean LIVE `3826dbf` fast-forwarded to isolated/tested `c59066f`; My Clips controller/view restored to exact pre-`8b09fd9` behavior | PASS; Studio/Admin behavior unchanged; no cache refresh or worker restart |
| Technical validation | Existing My Clips records: 6 queries, zero diagnostic queries, compact card source restored; Studio/Admin preservation PASS; production-vhost smoke PASS | OWNER MOBILE/DESKTOP ACCEPTANCE PENDING |

## 2026-08-27 — Failed-state presentation promotion

| Operation / area | Evidence | Status / boundary |
|---|---|---|
| Owner approval and rollback | Approval limited to four failed-state presentation changes. Fresh dump `shrang_live_pre_failed_presentation_20260827T192857Z.sql`: 321,054,492 bytes, mode `0600`, clean completion footer. | PASS; no migration or historical-row mutation |
| Exact promotion | Clean LIVE `40549632` fast-forwarded to isolated/tested application commit `8b09fd9`; no manual reproduction, worker restart, provider call, queue dispatch, credit/payment action, or media change | PASS |
| Technical validation | Existing-record sanitized groups PASS; raw user binding absent; Admin Retry non-actionable while backend remains fail closed; HTTPS homepage/Create/My Clips/ready Studio/public player PASS | OWNER BROWSER ACCEPTANCE PENDING |

## 2026-08-27 — LIVE single legacy zero-media clip correction

| Operation / area | Evidence / result | Boundary |
|---|---|---|
| Owner approval and backup | Ajmal approved only sanitized case `4450ceee86a9`, ready → failed. Fresh dump `shrang_live_pre_gate4_exception_20260827T061941Z.sql`: 321,000,175 bytes, mode `0600`, clean completion marker. | No job, billing, provider, media, visibility, title, user, retry, or generation mutation authorized. |
| Exact guarded correction | Revalidated one public ready clip, one Song/done job, zero MediaAssets, empty historical provider audio data/no URL, absent expected audio file, and zero reservation/debit/AI usage rows. Exactly one clip row changed to failed. | Historical GenerationJob and billing metadata preserved as evidence; historical financial truth remains UNKNOWN. |
| Postcondition | Ready clips 144→143; failed clips 317→318. Protected job, reservation, ledger, balances, payments, AI usage, and media fingerprints unchanged; provider calls and dispatches 0; Redis unchanged at zero. | Public player now returns `404`; Ready dashboard query excludes the clip and Failed query includes it. |

## 2026-08-27 — LIVE bounded detached-generation cleanup and retry safety

| Operation / area | Evidence / result | Boundary |
|---|---|---|
| Owner approval and rollback | Ajmal approved the exact 181-record cleanup and smallest fail-closed Admin Retry fix. Fresh DB dump `shrang_live_pre_gate4_exception_20260827T054623Z.sql`: 320,987,806 bytes, mode `0600`, clean completion marker. | No generation, retry, provider, media, debit, refund, migration, or queue action authorized. |
| Admin Retry safety | Exact isolated commit `484174a`; incomplete generic replay is refused before job mutation or dispatch with a clear admin error. Focused 5/49 and relevant broader 22/257 PASS on SQLite `:memory:` with isolated caches and inert providers. | No job type currently persists a complete replayable constructor payload. Replacement retry architecture remains out of scope. |
| Exact manifest and cleanup | Mode-`0600` explicit-ID manifest revalidated 135 pending attempts=0 (116 Song/19 Bed) and 46 running attempts=3 (28 Song/18 Bed). All were over one hour, processing, queue-detached, debit/charge-free, and without valid expected output. Existing terminal handler changed 181 jobs and clips to failed and released exactly 46 held reservations. | Manifest was not committed. No broader pending/running query was used for mutation. |
| Postcondition | Pending 0, running 0, failed 349, processing clips 0, processing accounts 0; Redis ready/reserved/delayed remained 0/0/0 for all three queues. Debits, balances, payments, media, and AI usage retained exact fingerprints. | Root cause remains partially unknown: 135 dispatch-vs-queue-loss unknown; 30 exhausted without failed history; 16 proven failed-queue terminal mismatch. |

## 2026-08-26 — LIVE Pashto Pronunciation Foundation Deployment

| Operation / area | Evidence / result | Boundary |
|---|---|---|
| Exact promotion | LIVE fast-forwarded from `4214851` to tested pronunciation endpoint `9df5949`; only `66968ff`, `6f756c5`, `db4639f` and their pronunciation evidence commits were included | LIVE and STAGING intentionally diverge after `9df5949`; do not force alignment with later STAGING recovery/provider/probe/media commits |
| Backup and schema | Fresh verified 321,163,366-byte mode-`0600` dump; exactly three pronunciation migrations ran successfully | No STAGING data copy, manual schema change, or linguistic content edit |
| Activation | Config/routes/views cached; queue restart signal broadcast; worker relaunched active as `shrang:shrang`; `crond` active | No provider, payment, credit, media, generation, or unrelated service action |
| Ongoing maintenance | Use LIVE Admin → Language Hints for list/search/add/edit/approve/unapprove/activate/deactivate/retire/delete and QA Preview | New/edited candidates remain unapproved until explicit owner linguistic approval; `لمر` is next but was not changed here |

Date: 2026-08-20
Source of truth: `/home/shrang/laravel-app`

## 2026-08-24 — Owner-approved Gate 4 deterministic exception repair LIVE

| Operation / area | Evidence | Status / constraint | Next action |
|---|---|---|---|
| Fresh rollback boundary | DB dump `shrang_live_pre_gate4_exception_20260824T050612Z.sql`, 316,672,713 bytes, mode `0600`, completion footer verified. Bounded shared-cover archive `shrang_live_pre_gate4_exception_covers_20260824T050941Z.tar`, 3,310,080 bytes, mode `0600`, two physical sources/four rows checksum-verified. Previous public/private media backups remain available. | PASS | Retain rollback artifacts |
| Exact promotion | LIVE fast-forwarded `a4bba12` → tested `aa0704a` → register head `2429f86`; no config/migration files, no pending migrations, no migration run, cache rebuild, or worker restart required. | PASS | Preserve exact tested chain |
| Reconfirmation and manifest | READ-ONLY rebuild returned 12 deterministic rows: 4 shared covers and 8 metadata-only covers; 3 missing songs and 8 unknown orphans excluded. Manifest mode `0600`; all 12 explicit actions passed dry-run. | PASS | Never reuse manifest for broader work |
| Bounded apply | Attempted 12; succeeded 12; skipped 0; failed 0. Two rows received verified distinct private keys, paired remainder rows migrated normally, and eight rows received metadata-only refresh. | COMPLETE | No further exception apply authorized |
| Post-apply reconciliation | 323 total: 320 correct, 0 public→private, 0 private→public, 3 missing, 0 mismatches, 0 shared-key ambiguity, 0 conflicts, 0 manual review, 8 orphans, 1 privacy/storage mismatch attributable to the excluded missing private song. | PASS | Keep excluded cases OPEN and untouched |
| LIVE validation/integrity | Four cover rows independently render; shared sources preserved through verification; old public sources absent; private guest `404`; public cover available; cache policy safe; private audio owner Range `206`, private guest `404`, and public audio playback pass. Clips, unselected MediaAssets, missing rows, orphans, unrelated files, protected financial/provider/job tables, and queues retained exact fingerprints. | PASS | Provider/generation/payment/credit actions remained zero |

Gate 4 practical implementation is COMPLETE for the durable architecture, original 105 deterministic migrations, and 12 deterministic exception corrections. The 3 unrecoverable missing songs, 8 unknown orphans, automated media backup coverage, and retention/legal-hold policy remain OPEN.

## 2026-08-24 — Gate 4 exception investigation and STAGING repair package

LIVE evidence was read-only. The 105-item migration was not repeated. Counts cross-correlate to 20 underlying problems: 2 shared-cover physical-key groups, 3 missing songs, 7 distinct mismatched-cover keys, and 8 unrelated orphan files.

| Sanitized cases | Classification | Recommended action | Deterministic LIVE repair | Approval / preservation |
|---|---|---|---|---|
| SHARED-COVER-1, SHARED-COVER-2 | SAFE DUPLICATE REFERENCE — two ready rows on one private clip, one primary, same source bytes/key | Give one explicit row a new verified private key while preserving the shared public source; then migrate the remaining explicit row normally | YES | New bounded owner approval required; untouched on LIVE |
| SHARED-COVER-3, SHARED-COVER-4 | SAFE DUPLICATE REFERENCE — second pair with the same proven pattern | Same guarded separate-key then remaining-row migration sequence | YES | New bounded owner approval required; untouched on LIVE |
| MISSING-SONG-1, MISSING-SONG-2 | TRULY MISSING / UNRECOVERABLE — ready public rows; derived media exists but is not an audio replacement | Preserve rows/evidence; no regeneration or fabricated restore | NO | Owner/manual product decision required; untouched |
| MISSING-SONG-3 | TRULY MISSING / UNRECOVERABLE — ready private clip; no durable alternate | Preserve row/evidence; no regeneration or fabricated restore | NO | Owner/manual product decision required; untouched |
| MISMATCH-COVER-1 through MISMATCH-COVER-8 | SAFE METADATA CORRECTION — size-only stale values, no recorded checksum conflict, correct disk/key/MIME; verified backup bytes exactly match current bytes | Refresh size and SHA-256 for each explicit row | YES | New bounded owner approval required; untouched on LIVE |
| ORPHAN-1 through ORPHAN-8 | UNKNOWN — PRESERVE/MANUAL REVIEW | No attachment or deletion; no current/legacy key, checksum, missing-song, or mismatch correlation | NO | Must remain untouched pending evidence and retention decision |

The verified public-media backup contains none of the three missing-song basenames, but contains one exact current-content match for each mismatched cover. There are no older verified media archives. One mismatched key is shared by two rows, so 8 mismatch rows represent 7 physical-key problems. No orphan maps to a missing song, mismatched cover, shared cover, MediaAsset checksum, or legacy Clip cover field.

STAGING package `aa0704a` adds only explicit-ID, dry-run-default actions. It refuses ambiguous state/content, verifies destination size/checksum before metadata updates, preserves shared sources, never deletes orphans, and has no provider, queue, credit, or payment integration. Synthetic STAGING dry-run/apply, private cover delivery/guest denial, restored-audio Range `206`, source survival, unknown-orphan preservation, and fixture cleanup all passed.

## 2026-08-24 — Owner-approved Gate 4 clean physical migration

| Operation / area | Evidence | Status / constraint | Next action |
|---|---|---|---|
| Approval boundary | Ajmal explicitly approved only the stricter 105-item mode-`0600` manifest. The original 109 candidates were reduced by holding 4 covers with shared storage keys. | PASS — bounded set only | Keep every excluded or newly ambiguous item untouched |
| Pre-apply safety | LIVE/STAGING clean and aligned at `0035017`; worker and `crond` active; matched DB/public/private rollback artifacts remained present, mode `0600`, integrity-marked, and suitable. Zero MediaAsset or managed-file changes occurred after the backup boundary, so backups were not repeated. | PASS | Retain the matched rollback set |
| Bounded apply | Explicit-ID `media:reconcile-storage --apply` scanned 105: attempted 105, succeeded 105, skipped 0, failed 0; 237,555,844 source bytes became verified private bytes. | COMPLETE for deterministically safe set | Do not broaden this completion to exceptions |
| Post-apply reconciliation | 323 total: 308 correct, 4 public→private, 0 private→public, 3 missing, 8 DB/file mismatches, 0 destination conflicts, 0 duplicate-primary conflicts, 0 manual review; 8 orphan managed files and 5 privacy/storage mismatches. | PASS — excluded exceptions unchanged | Keep 4 shared-key covers, 3 missing songs, 8 mismatches, and 8 orphans OPEN |
| Representative LIVE validation | Migrated song, bed, cover, reel, and uploaded-video samples passed owner delivery/rendering, guest `404`, private cache controls, unchanged download policy, private placement/public-source removal, and MIME checks; audio/video Range returned `206`. | PASS | Preserve application-mediated private delivery |
| Integrity boundary | Clips, unselected MediaAssets, financial/provider/job tables, unrelated managed files, and queue fingerprints remained identical. Credit/payment/provider/generation actions were zero. | PASS | No opportunistic cleanup |

Gate 4 clean physical migration is COMPLETE only for the approved deterministic 105-item set. Automated media backup coverage and retention/legal-hold policy remain OPEN; historical billing uncertainty, five unknowable billing cases, partial/indeterminate refund review, and the postponed Pashto Lyria false-positive remain unchanged.

## 2026-08-23 — Gate 4 code promoted LIVE; migration dry-run only

| Operation / area | Evidence | Status / constraint | Next action |
|---|---|---|---|
| Rollback backups | Fresh DB dump 316,659,483 bytes; managed public snapshot 1,098,424,320 bytes; private baseline snapshot 10,240 bytes because the private root was absent; timestamp `20260824T023848Z`; all mode `0600` and integrity-verified | PASS | Retain as one matched pre-Gate-4 rollback set |
| Exact promotion and schema | Clean fast-forward `0add293` → tested application `05924a8` → `c1acfad`; only expected lifecycle migration ran normally as batch 10 | PASS | Preserve exact application code; no media apply yet |
| Runtime activation | Gate 4 config disks and active DB revalidated; views refreshed; only `shrang-worker.service` restarted and active; cron active; HTTP and media 200/206/404 behavior passed | PASS | Monitor normal runtime |
| LIVE reconciliation dry-run | 323 assets: 203 correct, 109 public→private, 0 private→public, 3 missing, 8 DB/file mismatch, 0 destination conflict/duplicate/manual review; privacy mismatch 110; orphan managed files 8 | READ-ONLY PASS | Ajmal reviews counts; require separate approval and explicit bounded set before `--apply` |
| Zero-write proof | Before/after DB, managed-file, and queue fingerprints identical; no provider, credit, payment, or queue action | PASS | Preserve dry-run output and rollback evidence |
| Config source drift | Active cached DB credentials work; raw `.env` DB credentials failed authentication. Cache was safely rebuilt from the active in-memory values and validated. | OPEN operational risk | Reconcile secret source before future unattended config rebuild; never clear config blindly |

No LIVE media file was moved or deleted. Missing, mismatch, and orphan categories remain untouched; actual reconciliation is not complete.

## 2026-08-23 — Gate 4 media/storage lifecycle staging package

| Operation / area | Evidence | Status / constraint | Next action |
|---|---|---|---|
| Storage policy | Public clips use `public`; private clips use non-web-root `media_private`; application temp uses `media_temp`; logical `/storage/{key}` URLs remain independent of physical disk | STAGING PASS | Do not expose private disk through Apache or a symlink |
| Transition/reconciliation | Copy, size/checksum verify, DB update, then source removal; destination conflicts/missing sources fail safely; shared references preserve source; dry-run default and sanitized category counts | STAGING PASS | LIVE dry-run first; no apply without count review and Ajmal approval |
| Staging backup/migration | `shrang_staging_pre_gate4_20260824T014150Z.sql`, 36,459 bytes, mode `0600`, clean footer; one expected lifecycle migration ran as batch 3 | PASS | Retain backup; normal forward migration only during future deployment |
| Runtime validation | Synthetic private/public audio, cover, reel, Range, download, transitions, delete, orphan report, and temp cleanup passed; config cache refreshed; daily `media:cleanup-temp --apply` registered at 01:30 | PASS | Worker restart is required during eventual LIVE promotion because job code changed |
| Current staging audit | Reconciliation dry-run scanned 0 rows; audit found 7 managed files without rows; all other categories 0 | MANUAL REVIEW; files untouched | Classify the 7 candidates before any deletion |
| Backup coverage | Current evidence confirms DB dumps; automated public/private media backup coverage is not established | OPEN operational risk | Require a fresh restorable DB dump plus public and private media snapshots before LIVE apply |

### Future LIVE migration and rollback sequence — prepared, not executed

1. Verify clean LIVE/STAGING commit chain and take a fresh `0600` database dump.
2. Take restorable snapshots of both public media and the private-media target; record sizes/checksums/coverage.
3. Deploy the exact tested application and register commits; review and run only the normal lifecycle migration.
4. Refresh only configuration/views needed by the package and restart only `shrang-worker.service`.
5. Run `media:reconcile-storage` in default DRY-RUN mode; record every category/count without paths.
6. Ajmal reviews missing/conflict/duplicate/manual-review counts and separately approves a bounded apply set.
7. Run controlled `--apply` with explicit IDs/limit; never delete audit-only orphan candidates automatically.
8. Verify sampled private/public audio, cover, and reel authorization, download policy, old URL revocation, and Range/206.
9. Re-run reconciliation dry-run and `media:audit`; preserve logs and sample evidence.
10. Rollback, if required: stop further apply batches, restore the pre-apply DB and both media snapshots as one matched set, redeploy the prior commit, refresh relevant caches/restart worker, and reverify private/public samples and Range.

LIVE media was not migrated by this package.

## 2026-08-23 — Gate 2 refund/dispute staging package

| Operation / area | Evidence | Status / constraint | Next action |
|---|---|---|---|
| Verified webhook adjustments | Full refund and dispute-loss reverse one traceable grant once; dispute-open flags; won restores only prior dispute reversal; negative balances preserve spent-credit truth | STAGING PASS; exact application commit `7d0c551` | Ajmal approval required before LIVE promotion |
| Unsupported/early cases | Partial refund flags `manual_review` without credit mutation; refund-before-grant blocks later grant and flags review | PASS | Manual owner review; do not infer proportional credits |
| Five historical LIVE jobs | Explicit bounded read-only query and classifier; all five failed/no durable output/no reservation/no debit/no payment link despite 10/10 metadata | 5/5 category 5; LIVE unchanged | Preserve financial rows; historical completeness remains UNKNOWN |
| Safety | Isolated PHPUnit plus rollback-only `shrang_stage2`; no real Stripe/provider calls; no LIVE writes | PASS | Preserve isolation and exact tested commit |

## 2026-08-23 — Gate 2 accounting package promoted LIVE

| Operation / area | Evidence | Status / constraint | Next action |
|---|---|---|---|
| Backup and exact promotion | Fresh dump `shrang_live_pre_gate2_billing_20260823T084125Z.sql`: 304,897,232 bytes, mode `0600`, clean completion footer. LIVE fast-forwarded `a49d1c7` → exact staging `e3ce057` (`3663b26` application + register evidence). | PASS; no migration files and no migration run | Retain backup under approved policy |
| Runtime activation | Only `shrang-worker.service` restarted; active/running with new PID. No Laravel config, routes, or views changed, so no cache refresh was required. | PASS | Preserve exact tested code/history |
| LIVE verification | Homepage `200`; Create and parameterized Studio `302`; cron active/running; both credit tables present; Cover 3 and Reel 5; billing audit command registered; shared durable-output completion deployed for Song/Bed/Cover/Reel | PASS; no provider, Stripe, or user-credit mutation | Monitor normal billing lifecycle |
| Separate OPEN risks | Refund/dispute handling; five historical LIVE billing-risk cases; historical missing credit-row uncertainty; postponed Pashto Lyria false-positive | Unchanged; no five-case audit run | Require separate Ajmal approval and scope |

## 2026-08-23 — Gate 2 unified accounting package staged

| Operation / area | Evidence | Status / constraint | Next action |
|---|---|---|---|
| Application package | `3663b26`; shared durable-output billing completion; reuse-aware reservation; idempotent commit/release; active retries excluded from expiry; Cover and Reel billing completed | STAGING PASS; no migration | Await Ajmal approval before LIVE promotion; worker restart will be required because queued job code changed |
| Costs/policy | Actual staging configuration: Song 10, Bed 5, Cover 3, Reel 5 | PRESERVED — no commercial decision changed | Keep Decision Register unchanged |
| Synthetic lifecycle | Rollback-contained `shrang_stage2`: all four success flows produced exactly one reservation/debit and matching ending balance/metadata; all four failure flows released with zero debit; duplicate completion safe | PASS; provider/Stripe calls 0 | Preserve fake-output validation for promotion gate |
| Stripe purchase credits | Verified signatures retained; event and order locking plus package/amount/currency validation; duplicate event/job/intent grants once; pending/failed grants zero | STAGING PASS | Refund/dispute policy remains separately OPEN |
| Five-case LIVE preparation | `generation:audit-billing --job-id=<UUID> ... --json`; explicit IDs only, maximum 50, sanitized hashed references, read-only transaction, reservation/ledger/metadata comparison and correction recommendation | READY; NOT RUN ON LIVE | Separate Ajmal approval required before the five known LIVE IDs are inspected or corrected |
| Separate risks | Historical missing credit-row uncertainty OPEN; Pashto Lyria false-positive POSTPONED | Unchanged | Do not mix with Gate 2 promotion |

## 2026-08-23 — Gate 3 monitor-policy contradiction resolved

| Operation / area | Evidence | Status / constraint | Next action |
|---|---|---|---|
| Exact cause | Prior cleanup used `pending|running` with `created_at <= now()-7 days`; deployed monitor called pending older than 30m and running older than 15/35m “stale” | CAUSE A — monitor threshold mismatch | Preserve the established seven-day stale policy |
| Read-only LIVE classification | Original 88: 83 existed before cleanup, 5 were created after cleanup, all 88 predated prevention activation; all pending with processing clips; durable output 0; billing risk 0; proven synthetic 0; corresponding Redis work 0 | PASS; private data not emitted; no records changed | Short thresholds remain visible as a separate attention category |
| Tested correction | `8940efc` reports disjoint `stale` (>7 days by `created_at`) and type-aware `attention` categories; staging focused suite 14/192 PASS; staging runtime stale/attention 0/0 | STAGING PASS; exact commit promoted LIVE | No migration, provider call, retry, billing/media/queue write, or worker restart |
| LIVE result | Corrected monitor stale count 0. Attention changed from 88 to 89 only because another pre-activation record crossed the short threshold during the task; all 89 predate prevention activation and none is over 7 days | CLOSED — monitor mismatch fixed; no new lifecycle defect proven | Continue scheduled read-only monitoring; investigate only if a record reaches the seven-day stale category or post-activation lifecycle evidence appears |
| Separate risks | Five historical billing-risk cases and historical credit-row uncertainty remain OPEN; Pashto Lyria false-positive remains POSTPONED | Unchanged | Keep outside Gate 3 operational stale-state closure |

## 2026-08-23 — LIVE generation lifecycle prevention promotion

| Operation / area | Evidence | Status / constraint | Next action |
|---|---|---|---|
| Exact promotion and backup | Clean LIVE `4912d18` fast-forwarded to tested `6fcc007`; fresh pre-promotion dump `shrang_live_pre_gate3_prevention_20260823T064751Z.sql` is 304,897,009 bytes, mode `0600`, with a clean completion footer | PASS; no migration | Retain backup under approved policy |
| Prevention controls | Song/Bed/Reel timeout and final-failure handling, idempotent terminal cleanup, and durable-output gates are active; only config cache refreshed; only `shrang-worker.service` restarted | LIVE ACTIVE | Preserve the exact tested implementation |
| Runtime health | Worker and cron active/running; monitor registered and scheduled every 5 minutes; Redis `default`, `ai-generation`, and `notifications` queues 0/0/0; homepage `200`; Create and parameterized Studio `302` | PASS; provider calls 0; no credit/payment mutation | Continue ordinary operational monitoring |
| Monitor result | Read-only LIVE run completed but reported 88 threshold-stale active jobs: 76 pending Song and 12 pending Bed Music | OPEN — contradicts the previously recorded post-cleanup count of 0; no reconciliation authorized or performed | Audit this newer/type-aware monitor population separately before any state, billing, retry, or queue action |
| Separate risks | Five billing-risk cases and historical credit-row uncertainty remain OPEN; Pashto Lyria false-positive remains POSTPONED | Unchanged | Keep outside this deployment scope |

## 2026-08-23 — Staged generation lifecycle prevention and monitor

| Operation / area | Evidence | Status / constraint | Next action |
|---|---|---|---|
| Terminal lifecycle | Song, Bed Music, and Reel have `failOnTimeout`, final queue `failed()` callbacks, sanitized idempotent terminal handling, and dispatch-failure cleanup | STAGING PASS | Promote only after Ajmal staging review; restart LIVE workers only during approved promotion |
| Durable success gates | Song remains ffprobe-gated; Bed now requires decoded, stored, positive, ffprobe-valid MP3 before media/job/clip success and credit commit; Reel now requires ffprobe-valid output before media/job success | STAGING PASS | Preserve provider fakes for tests; no real provider call required |
| Retry semantics | Retryable provider/exception paths remain active for queue retry; reservation is retained until terminal exhaustion; final failure releases held reservation once | STAGING PASS | Monitor retry/timeout behavior after staged worker refresh |
| Read-only monitor | `generation:monitor-stale` uses type-aware thresholds (pending 30m; Song/Bed running 35m; Reel running 15m), reports sanitized type/status counts, logs a warning, and is scheduled every 5 minutes | STAGING PASS; no retry/credit/media mutation | Connect accepted production log warning to operational alert delivery separately |
| Remaining Gate 3 scope | Backlog cleanup is complete and prevention implementation is staged | OPEN overall | Admin retry, cancellation/recovery policy, user-visible stale state, and production alert acceptance remain separate work |

## 2026-08-23 — Remaining stale TEST generation-state cleanup

| Operation / area | Evidence | Status / constraint | Next action |
|---|---|---|---|
| Safety backup | `/home/shrang/backups/shrang_staging_pre_gate3_cleanup_20260823T045644Z.sql`; 302,894,724 bytes; mode `0600`; clean dump-completed footer | PASS | Retain under approved backup policy |
| Exact stale set | Established criteria found exactly 85 pending/running jobs older than 7 days | PASS | No broader or newer job population was changed |
| Deterministic transaction | Valid expected output remaining: 0; jobs marked failed: 85; processing clips marked failed: 73; already-failed clips unchanged: 8; draft clips unchanged: 3; ready clip unchanged: 1 | PASS — stale active count 0 | Do not process any other reconciliation group without new approval |
| Protected state | Credit balances, reservations, ledger transactions, `credits_charged`, payments/orders, and media rows were unchanged; Redis queues remained 0/0/0; retries, dispatches, provider calls, and media deletion were zero | PASS | Preserve the 5 billing-risk cases for separate manual review; historical credit uncertainty remains OPEN |
| Prevention work | Data backlog is cleared, but type-aware/idempotent recovery policy and operational alerts are not completed | OPEN | Design and test prevention controls separately before closing Gate 3 |

## 2026-08-23 — Owner-approved stale Reel reconciliation

| Operation / area | Evidence | Status / constraint | Next action |
|---|---|---|---|
| Revalidation | Exactly 2 stale running Reel/FFmpeg jobs still had a ready clip and durable reel output; physical files existed, sizes were positive, and ffprobe passed | PASS | Preserve invariant checks for every future reconciliation group |
| State-only transaction | Exactly 2 generation jobs changed to `done`, `progress_pct=100`, and populated `completed_at`, matching the existing Reel success lifecycle | PASS | No further group is approved by this operation |
| Protected state | Shared clip remained `ready`; media rows/files, credit balances, reservations, transactions, `credits_charged`, payment orders, and Redis queue lengths remained unchanged; provider calls 0 | PASS | Never infer or apply credit changes from job-state reconciliation |
| Remaining Gate 3 scope | 85 stale pending/running jobs remain after commit | OPEN | Require separate Ajmal approval per action group; billing-risk records require protected manual review |

## 2026-08-23 — LIVE guarded credit-table schema repair

| Operation / area | Evidence | Status / constraint | Next action |
|---|---|---|---|
| Immediate pre-repair backup | `/home/shrang/backups/shrang_staging_pre_credit_repair_20260823T041421Z.sql`; 302,891,764 bytes; mode `0600`; clean dump-completed footer | PASS | Retain under the approved backup policy |
| Exact promotion | Normal fast-forward `4c28aed` → `5748bf6`; production worktree clean | PASS | Preserve exact deployment history |
| Guarded migration | It was the only pending migration; normal Laravel migration ran only `2026_08_22_000000_repair_missing_credit_tables` as batch 9 | PASS | Do not alter migration history or run rollback/fresh |
| Schema verification | `credit_reservations` and `credit_transactions` exist; each contains 0 rows; repair migration has one history row | PASS; schema blocker removed | Historical credit-row state remains UNKNOWN; do not fabricate or infer rows |
| LIVE restoration | Maintenance mode disabled; `shrang-worker.service` active; homepage `200`; protected Create and parameterized Studio `302` | PASS | Gate 3 reconciliation remains separate and was not performed |

## 2026-08-22 — Credit-table staging recovery and LIVE backup audit

| Operation / area | Evidence | Status / constraint | Exact next action |
|---|---|---|---|
| Staging recovery | `shrang_stage2` recovery completed; `credit_reservations` and `credit_transactions` restored; staging worker active | PASS | Preserve recovered staging state; do not repeat rebuild, migrations, or synthetic seeding |
| Focused validation and test-cache safety | 5 focused tests / 112 assertions passed. Isolated test caches prevented staging deployment config from overriding the test database. | PASS; existing test-cache safeguard remains mandatory | Continue using isolated `/tmp` cache paths; never clear production caches for tests |
| Known LIVE database dump | `/home/shrang/backups/laravel_db_20260531.sql` has a clean `-- Dump completed on 2026-05-31 03:20:26` footer. Both credit tables are present with 0 rows each. | Usable as a 2026-05-31 snapshot only | Do not treat this old zero-row snapshot as proof of the state immediately before the August 2026 loss |
| Newer backup search | Bounded scan of existing on-disk backup files found no newer Laravel database dump; the local cPanel backup-job catalog contained no jobs | No newer usable database backup established | Locate or obtain a sufficiently recent pre-loss LIVE database backup or point-in-time snapshot before deciding whether historical credit rows require restoration |
| LIVE credit-table state | Read-only `information_schema` check: both `credit_reservations` and `credit_transactions` are absent | Classification **C** — no sufficiently reliable backup establishes the immediate pre-loss state; LIVE unchanged | Stop before repair. Any LIVE schema creation or data restoration requires a separately approved, rollback-aware task; do not infer or synthesize rows |

## 2026-08-22 — Forward-only credit-table schema repair staged

| Operation / area | Evidence | Status / constraint | Required next action |
|---|---|---|---|
| Guarded repair migration | Application commit `09b75e7` adds one forward-only migration that independently creates `credit_reservations` or `credit_transactions` only when absent and otherwise performs no schema/data operation | STAGING PASS; schema-only | Do not fabricate historical rows; LIVE historical credit-row state remains UNKNOWN |
| Migration regression coverage | Both-present no-op/row preservation, both-missing creation, each one-missing case, columns, primary indexes, and user foreign keys passed: 4 tests / 39 assertions | PASS using isolated in-memory SQLite and isolated `/tmp` cache paths | Keep deployment caches isolated from all automated tests |
| Staging application | Verified database `shrang_stage2`; migration recorded in batch 2; both pre-existing tables remained present with aggregate counts unchanged at 0/0 | PASS; no synthetic or user data loss | Do not promote automatically |
| Credit/Gate 3 regressions | Credit lifecycle plus Gate 3 dry-run: 5 tests / 112 assertions passed; combined focused run including migration coverage: 9 tests / 151 assertions | PASS | Preserve dry-run-only and billing safety controls |
| Eventual LIVE repair | No recent backup or binlog establishes the immediate pre-loss row state | OWNER APPROVAL REQUIRED; LIVE unchanged | Take a fresh LIVE backup immediately before a separately approved migration; apply schema repair only; do not restore or synthesize unknown historical rows |

## 2026-08-20 — Isolated staging baseline and promotion workflow

Staging is `https://staging.shrang.com`, deployed at `/home/shrang/staging-app` from commit `9238bd2`. Its goal is **production-parity behavior with isolated mutable state**, not literal identity.

| Area | Production | Staging | Result |
|---|---|---|---|
| Source/runtime | `9238bd2`; Laravel 13.11.2; PHP 8.3.33 | Same commit/runtime/dependencies/extensions | Behavior parity |
| Web/TLS | cPanel EasyApache `httpd.service`; production vhost | Same service; separate HTTPS vhost and valid certificate | Hostname/TLS isolated |
| Database | MariaDB 10.11.18; production data untouched | MariaDB 10.11.18; only `shrang_stage2`; 26 migrations; synthetic fixtures | Engine/migration parity; data isolated |
| Redis/queue | DB 0/1; production prefix/worker | DB 14/15; staging prefix; `shrang-staging-worker.service`; same arguments/queues | Backend/identity isolated |
| Scheduler | Root cron invokes production app | `/etc/cron.d/shrang-staging` invokes staging `schedule:run` each minute | Separate app path |
| Cache/session/logs | Redis cache; production file paths | Redis DB 15; staging file paths | Mutable paths isolated |
| Storage/media | Production storage/authorized delivery | Separate staging storage/document root; same authorization | Public `200`, private guest `404`, owner `200`, Range `206` |
| Media tools | FFmpeg/ffprobe 5.1.10 | Same binaries | Reel passed |
| Frontend | Production deployment layout | Staging manifest and nine assets from tested commit | Tested assets deployed |
| Providers | Lyria `lyria-3-pro-preview`; Gemini 3.1 Flash Image | Same paths | English/Pashto Lyria and Gemini cover passed; cost-bearing |
| Safety | Production mail/payment behavior | Mail logged; live Stripe disabled; Basic Auth | Intentional differences |

Persistent Basic Auth uses `/home/shrang/.staging-secrets/staging.htpasswd`, mode `0600` in a mode `0700` `shrang:shrang` directory outside the repository/document root. Plaintext smoke credentials were securely removed. Apache syntax passed; application access without Basic Auth returns `401`, valid Basic Auth reaches Laravel, and `/.well-known/` bypasses Basic Auth.

Staging config, routes, and views are cached. Operational rule: **before isolated automated tests, do not allow deployment config cache to override test database configuration**. Use temporary `APP_CONFIG_CACHE` and related isolated paths under `/tmp`, or clear only staging caches. Never clear production caches merely to run tests; rebuild staging caches afterward.

Required staging test invocation (use unique, nonexistent temporary cache paths; never clear a deployment cache):

```bash
test_cache_dir="$(mktemp -d /tmp/shrang-stage2-tests.XXXXXX)"
env APP_CONFIG_CACHE="$test_cache_dir/config.php" APP_ROUTES_CACHE="$test_cache_dir/routes.php" DB_CONNECTION=sqlite DB_DATABASE=:memory: /opt/cpanel/ea-php85/root/usr/bin/php vendor/bin/phpunit
test_status=$?
rm -f "$test_cache_dir/config.php" "$test_cache_dir/routes.php"
rmdir "$test_cache_dir"
exit "$test_status"
```

Promotion workflow:

1. Make one scoped change and commit it.
2. Deploy that exact commit to staging.
3. Run targeted automated tests with isolated test caches/database.
4. Run staging smoke tests and record evidence.
5. Obtain Ajmal's acceptance when required.
6. Promote the **same tested commit** to production.
7. Refresh production caches/restart workers only when relevant.
8. Run production smoke and update registers.

Git commit identity is the promotion unit; staging and production must not evolve as unrelated codebases.

## 2026-08-19 — Lyria Create Song provider hardening

| Operation / area | Evidence | Status | Remaining control |
|---|---|---|---|
| Active provider | Gemini Developer API `generateContent` v1beta, `lyria-3-pro-preview`; authenticated discovery did not expose Lyria 3.5 | KEEP active provider/configuration; no migration performed | Recheck model discovery only after Google publishes an API identifier |
| Failure telemetry | Top-level prompt blocks now map to sanitized `prohibited_content`, `safety`, `blocklist`, `copyright`, `other`, or unexplained `no_audio`; Developer response bodies are no longer logged | CLOSED for active-path classification/body logging | Monitor category counts without prompts, lyrics, response bodies, or base64 |
| Durable-output gate | Strict base64, minimum size, durable file existence, and ffprobe-recognized MP3/duration are required before media/status/billing success | CLOSED for Create Song path | Ensure `/usr/bin/ffprobe` remains installed and worker-executable; provider filtering remains external |
| Historical Pashto compatibility | Sanitized controlled investigation reproduced `PROHIBITED_CONTENT`/empty output across Developer and Vertex for exact legitimate historical folk input while nearby Pashto and isolated controls generated | OPEN — request-side experiments complete; no production/configuration change | Create a Google Cloud support case with representative response IDs and privately provide exact reproduction text only if requested; do not retry policy blocks or store prompts/lyrics in registers |

| Operation / area | Commit | Gate | Classification | Evidence | Validation | Closure status | Remaining risk | Next required action |
|---|---|---|---|---|---|---|---|---|
| Development governance established | `f32c217` | Gate 0 | EXISTS BUT INCOMPLETE — complete | Constitution and repository rules committed | Files verified | CLOSED (scoped) | Registers require ongoing maintenance | Update registers before each task closes |
| Production debug and logging posture | Environment change; no commit | Gates 1, 9 | EXISTS BUT BROKEN/RISKY — fix | `APP_DEBUG=false`; daily log channel; warning level; 14-day retention | Configuration cache rebuilt successfully | CLOSED (scoped) | Log contents and provider-response retention still require audit | Verify redaction/allowlisting without printing sensitive content |
| Laravel runtime caches refreshed | Environment change; no commit | Gate 9 | EXISTS — keep/test/protect | Optimization cache cleared, then config/routes/views cached | All Artisan commands reported success | CLOSED (scoped) | Deployment monitoring and rollback evidence remain incomplete | Record these steps in deployment checklist and verify health separately |
| Queue worker code refresh signal | Environment change; no commit | Gates 3, 9 | EXISTS — keep/test/protect | Queue restart signal broadcast after cache refresh | Artisan reported successful signal | CLOSED (scoped) | Signal does not prove worker health or resolve stale jobs | Verify configured backend health and implement stale-job reconciliation |
| Public storage mapping | None | Gates 4, 9 | EXISTS BUT BROKEN/RISKY — fix | Known symlink target points to a staging path | Not changed or validated by recent work | OPEN | Mapping changes can expose or break media | Perform read-only audit and approve rollback-aware correction separately |
| Private assets on public storage | None | Gate 4 | EXISTS BUT BROKEN/RISKY — fix | Known inventory: 58 private assets on public disk with `cdn_url` | No database or media mutation performed | OPEN | Durable public addressing may violate privacy | Run approved dry-run reconciliation before any move or deletion |
| Provider quota/capacity operations | `9fef988`, `0e5879e` | Gates 2, 9 | EXISTS BUT INCOMPLETE — complete | Provider path and metadata exist | No operational quota monitor closure evidence | OPEN | Capacity, 429s, and spend may be insufficiently visible | Add provider health/quota/cost monitoring and alerts |
| Stale queue/application state audit | Register update pending | Gate 3 | EXISTS BUT BROKEN/RISKY — fix | 97 pending and 3 running generation jobs; 86 processing clips; 66 pending jobs, 3 running jobs, and 55 processing clips over 7 days; all three Redis queues empty; 8 failed `GenerateSongJob` queue entries from 2026-08-17 | Read-only counts recorded; no operational or application-data mutation | OPEN | Recovery, billing, media, and orphan classifications remain unknown | Perform read-only correlation before designing a dry-run reconciliation; obtain Ajmal approval before writes |

## 2026-08-17 — Private Media Delivery/Storage Planning

| Operation / area | Gate | Classification | Current evidence | Status / constraint | Required future items |
|---|---|---|---|---|---|
| Public/private storage topology and symlink correction | Gate 4 / Gate 9 | EXISTS BUT BROKEN/RISKY — inspect/design before fix | `public/storage` points to `/home/shrang/public_html/staging.shrang.com/storage/app/public` | OPEN — do not repoint the symlink yet. Correction is blocked until the private/public storage design and dry-run reconciliation are approved. | Storage topology; rollback; CDN invalidation; backup check; dry-run migration; monitoring |

## 2026-08-17 — Private Media Direct URL Revocation

| Operation / area | Decision | Status / constraint | Required next action |
|---|---|---|---|
| Private-media revocation and public storage mapping | Old/direct URLs must stop working when a clip becomes private | OPEN — `public/storage` must not be repointed yet; symlink correction remains blocked until the revocation/private-delivery plan is implemented or safely phased | Approve and test topology, dry-run reconciliation/migration, rollback, retention, backup checks, CDN invalidation, and monitoring before any storage or symlink change |

## 2026-08-17 — Confirmed Private Media Direct-Link Exposure

| Operation / area | Confirmed evidence | Status / constraint | Next required action |
|---|---|---|---|
| Private direct-link delivery and public storage mapping | Private and public media direct links both returned HTTP 200 without authentication; `public/storage` was not resolvable, so exposure is not explained only by that symlink | Durable private-media delivery remains OPEN; symlink correction remains BLOCKED; do not repoint it and do not close Gate 4 | First add a failing private direct-link regression test, then apply the smallest safe fix before any separately approved storage or symlink correction |

## 2026-08-17 — Authorized Media Delivery Route Added

| Operation / area | Commit / evidence | Status / constraint | Next required task |
|---|---|---|---|
| Laravel media authorization and Apache handoff | `bb0e87a`; authorized GET/HEAD route and both focused media suites passed | PARTIAL — Apache/cPanel still serves `/storage/...` before Laravel, so live exposure remains OPEN. `public/storage`, media files, and migration remain untouched. | Add a rollback-aware Apache/server rewrite sending `/storage` requests to Laravel, refresh relevant runtime caches, then verify private denial and public playback |

## 2026-08-17 — Live Storage Rewrite Verified

| Operation / area | Deployed evidence | Rollback | Status / remaining work |
|---|---|---|---|
| Apache-to-Laravel handoff for `/storage/audio`, `/storage/covers`, `/storage/reels`, and `/storage/uploaded-videos` | GET/HEAD requests route through Laravel; private test returned HTTP 404 and public test returned HTTP 200 | Backup exists at `/home/shrang/public_html/.htaccess.rollback-20260817-private-media`; rollback was not needed | Live exposure is mitigated for tested prefixes. Gate 4 remains OPEN for full private/public storage separation; migration/reconciliation of existing assets; inventory and dry-run cleanup; CDN/cache/backup/retention planning; broader asset-type coverage if needed |

## 2026-08-17 — Active Account Enforcement Completed

| Operation / area | Commit / deployment evidence | Refresh evidence | Status / separate issue |
|---|---|---|---|
| Active-account enforcement deployment | `e7d2532`; password login requires active status and existing inactive sessions are logged out and invalidated; Google OAuth inactive-user behavior was preserved | Configuration, routes, and views were refreshed; queue workers were sent a restart signal | CLOSED — scoped Gate 1 active-account enforcement item; unrelated full-suite SQLite/MySQL migration harness issue remains OPEN |

## 2026-08-18 — Stale Jobs/Clips Age-Bucket Audit

| Operation / area | Read-only evidence | Status / constraint | Required next action |
|---|---|---|---|
| Redis queue health versus generation-job and clip state | Jobs: 97 pending (92 song, 5 bed), 3 running (all reel), 300 done, 70 failed, 470 total. Pending ages: 1/9/3/18/66 across 1–6h, 6–24h, 1–3d, 3–7d, and over 7d; running over 7d: 3. Clips: 5 draft, 86 processing, 116 ready, 50 failed, 257 total; processing ages: 1/9/3/18/55 across the same buckets. Redis `default`, `ai-generation`, and `notifications`: 0 each. Failed queue: 8 `App\Jobs\GenerateSongJob` entries from 2026-08-17. | OPEN — evidence recording only. Do not retry, dispatch, alter status/credits/media/payments, delete, or reconcile without explicit approval. | Correlate stale jobs to clips, media readiness/durable output, credit state, and failed queue evidence; classify sanitized groups; prepare a dry-run plan only after that audit |

## 2026-08-19 — Read-Only Stale-Job Correlation Audit

| Operation / area | Current sanitized evidence | Status / constraint | Next required action |
|---|---|---|---|
| Queue/application correlation | Redis `default`, `ai-generation`, and `notifications` remain empty. All 55 stale processing clips map exactly once to stale pending jobs. The other 11 stale pending jobs map to 3 draft and 8 failed clips. Three stale running reel jobs map to ready clips; two have durable reel evidence. | CORRELATION COMPLETE; RECONCILIATION NOT AUTHORIZED. No application-state writes occurred. | Prepare dry-run-only rules for stale processing, contradictory failed/draft clips, and output-present running reels |
| Billing safeguards | Eight jobs have direct risk flags: 3 committed/charged with debit, 3 declared reserved without reservation/debit, and 2 released but declared charged without debit. Sixty-one jobs lack complete reservation-lifecycle evidence. | OPEN — no credit state may be inferred or changed from job status | Dry-run must surface reservation, declared charge, and ledger evidence independently; require Ajmal approval for every write class |
| Failed queue evidence | Prior snapshot: 8 song failures on 2026-08-17. Current: 1 database failure, a 2026-08-18 reel job, unmatched to `generation_jobs`; Redis failed list 0. | OPEN evidence gap — prior failed entries are unavailable; no deletion/retry was performed or cause inferred | Define failed-job retention and correlation diagnostics before relying on failed queue history for reconciliation |

## 2026-08-19 — Private Studio Audio Route Session Deployment

| Operation / area | Deployment evidence | Status | Worker impact |
|---|---|---|---|
| Authorized storage route session restoration | Route cache rebuilt. Cached GET/HEAD route lists cookie decryption, queued-cookie handling, and session startup. Authenticated synthetic browser changed from private-media 404 to 206 and playable 58.07-second audio. | DEPLOYED and verified for scoped Gate 5 defect | No job code changed; worker restart not required. Existing Shrang worker remained active. |

## 2026-08-21 — Create Select Styling Promotion

| Operation / area | Application commit / deployment evidence | Status | Operational impact |
|---|---|---|---|
| Promote tested Create dropdown compatibility fix | Production fast-forwarded from `5440e192` to exact staging commit `a386e56`; commit scope verified as only `resources/css/shrang.css` and `public/css/shrang.css`; live HTTPS CSS hash matched the committed served asset | DEPLOYED — scoped dropdown regression CLOSED | No Vite build, migration, queue-worker restart, database write, payment action, or provider call |

## 2026-08-21 — AI Usage Timestamp Live Promotion

| Operation / area | Deployment evidence | Status | Operational impact |
|---|---|---|---|
| Promote tested AI usage timestamp fix | Production fast-forwarded from `fbfc593` to exact tested staging commit `415837f`; `shrang-worker.service` restarted with a new PID/start time; homepage returned 200 and protected Create/parameterized Studio routes returned 302; current Laravel and worker logs restored to `shrang:shrang` 0664 and verified writable | DEPLOYED — scoped `ai_usage_logs.created_at` defect CLOSED | No migration, database mutation, payment action, provider call, config/cache refresh, or other service restart |

## 2026-08-24 — Pashto Pronunciation Operations

| Operation | Safe procedure | Boundary |
|---|---|---|
| Diagnose pronunciation processing | Run `php artisan pashto:pronunciation-check --text='…'` or use an approved fixture under `tests/Fixtures/PashtoPronunciation`; add `--show-text` only in a private terminal when the text may be displayed | Default output is hashes/counts/rule IDs and does not persist, log, queue, charge, or call a provider |
| Maintain rules | Authorized admin Language Hints page supports validated add/edit/activate/deactivate; duplicate/conflicting canonical source + match-mode combinations are refused | Exact replacement text and source/approval reference require owner/linguistic evidence; do not guess mappings |
| Quality acceptance | Follow `docs/PASHTO_SINGING_QA_CHECKLIST.md` in a separately approved real-provider stage | Current architecture is technically complete; owner listening acceptance remains pending |

## 2026-08-21 — Gate 3 Dry-Run Reconciliation Tool

| Operation / area | Application commit / evidence | Status / constraint | Next required action |
|---|---|---|---|
| Explicit stale-generation classification | `b02338c`; `generation:reconcile-stale-dry-run` requires one or more explicit `--job-id` values and reports job, clip, durable-media, billing, proposed action, reason, and write-safety evidence | DRY-RUN TOOL COMPLETE (scoped). The command has no apply mode and performs no status, queue, Redis, credit, payment, media, provider, deletion, or record write. Existing stale staging records were not inspected or changed by this task. | Review/approve a separately scoped staging run against audited stale IDs before any reconciliation-write design or live inspection |
| Synthetic `shrang_stage2` exercise | Nine synthetic cases executed inside a rollback-only transaction; all six classifications were emitted; SQL monitoring recorded zero mutating statements and the synthetic state hash remained unchanged | PASS; transaction rolled back and provider calls were zero | Keep all real reconciliation writes prohibited until separately approved |

## 2026-08-24 — Pronunciation Knowledge Base Operations

| Operation | Safe procedure | Boundary / rollback |
|---|---|---|
| Maintain pronunciation knowledge | Use existing Admin → Language Hints to create drafts, edit, approve/unapprove, activate/deactivate, retire, or delete. Approval requires usable provider guidance or replacement plus accepted provenance. Material linguistic/scope edits reset approval. | Never seed or build a parallel dictionary. The 10 existing rules remain draft until Ajmal reviews them. |
| Owner QA preview | Paste test text into the admin-only local preview. It reports normalization, all matches, ignored reasons, effective guidance, derived Singing Version, manual override, and processing version. | Preview bypasses mutation auditing to guarantee zero database writes and never dispatches, calls a provider, charges, or persists pasted text. |
| Deploy governance schema/code | Apply migration `2026_08_24_010000_add_governance_to_language_hints`, rebuild route/view caches, and signal the isolated worker to reload service code. | Roll back the migration to remove governance columns; restore rule rows from the restricted `/tmp` snapshot if row recovery is required. Do not promote LIVE without separate approval. |
| Real pronunciation acceptance | Record provider/model/date/result/dialect through provenance, source, review note, and notes after separately approved listening tests. | Architecture readiness does not equal linguistic or provider-output acceptance; no provider call is authorized by this package. |

## 2026-08-27 — LIVE Simple Pronunciation Deployment and Persistent STAGING Decommission

| Operation | Evidence | Status / boundary |
|---|---|---|
| Deploy and validate simple owner workflow | LIVE `0d13e15` → tested `403876a`; no migration; view cache refreshed. Existing `لمر` row ID 8 reused, active/owner-approved, final-ر guidance present, replacement empty. Homepage 200 and authenticated Language Hints GET 200; preparation preserved originals and bypassed non-Pashto. | TECHNICAL LIVE VALIDATION PASS; OWNER ADMIN ACCEPTANCE PENDING; zero provider/payment/media actions |
| Decommission persistent staging | Compact record `/home/shrang/backups/shrang_staging_decommission_record_20260826.txt`; clean 0600 dumps of both staging DBs; removed staging worker/unit, cron, vhost/FPM pool, Basic Auth, app/docroot, Redis 14/15, DBs/user, and local DNS records. | COMPLETE; LIVE DB `shrang_staging`, Redis 0/1, app, media, worker, scheduler, and vhost excluded and revalidated |

## 2026-08-27 — Private-Media Ownership Procedure

| Operation | Required procedure | Fail-closed verification |
|---|---|---|
| Media-writing maintenance or migration | Run Laravel media-writing commands as the normal application identity from the exact LIVE path: `cd /home/shrang/laravel-app` then `runuser -u shrang -- /opt/cpanel/ea-php85/root/usr/bin/php artisan ...`. Root may orchestrate read-only checks but must not create/move managed media as root. | Before and after the operation, require zero results from owner/group checks against `storage/app/media/private`, require directories 0700 and files 0600, and stop before HTTP acceptance if any mismatch exists. Never repair with 0777 or broaden ownership outside the managed media path. |
| Bounded 2026-08-27 correction | Restricted manifest preserved; required parent plus 5 directories and 109 files changed from `root:root` to `shrang:shrang`; modes and checksums unchanged. | Owner GET 200, Range 206, allowed download 200, guest/private-player 404, safe private cache headers PASS; no restart required |

## 2026-08-27 — ADMIN-1 LIVE promotion

| Operation / area | Evidence | Status / boundary |
|---|---|---|
| Rollback and preflight | Fresh transactional dump `shrang_live_pre_admin1_20260827T210002Z.sql`: 321,056,900 bytes, mode `0600`, clean completion; LIVE clean at expected `f2359f2`; worker and scheduler active | PASS; no migration |
| Exact promotion | Clean LIVE fast-forwarded to isolated/tested application commit `7ab5790`; only Blade view cache refreshed; worker restart not required | PASS; existing Admin architecture/routes preserved |
| Technical validation | Dashboard and independent LIVE aggregates agreed; 11 unique existing sidebar destinations; query count 7→7; at most 5 failed-job models; protected row counts unchanged; homepage `200`, protected Create/My Clips/Admin `302`, public player `200`, and direct Ready Studio/My Clips/Language Hints rendering passed | OWNER DESKTOP/MOBILE ACCEPTANCE PENDING; provider, queue, payment/credit, media, and application-data mutations zero |

## 2026-08-27 — ADMIN-2 LIVE promotion

| Operation / area | Evidence | Status / boundary |
|---|---|---|
| Rollback and preflight | Fresh transactional dump `shrang_live_pre_admin2_20260827T215926Z.sql`: 321,056,900 bytes, mode `0600`, clean completion; LIVE clean at expected `5e4d16a`; worker and scheduler active | PASS; no migration |
| Exact promotion | Clean LIVE fast-forwarded to isolated/tested application commit `56c4897`; route and Blade caches refreshed; worker restart not required | PASS; one GET-only page inside existing Admin |
| Technical validation | Admin Clips route/sidebar/page, approved searches/filters/pagination, User/Job/authorized Studio/public Player links, and media/latest-job evidence passed; 5 constant queries, zero diagnostic queries, private paths/player links absent; Dashboard, Users, Jobs, AI Usage, Language Hints, homepage, Create, My Clips, and public player smoke passed | OWNER DESKTOP ACCEPTANCE PENDING; provider, queue, payment/credit, media, and application-data mutations zero |

## 2026-09-05 — Gate 0D v3.1 adoption / superseding current status

Source: owner’s Gate 0D instruction and unchanged owner V3_1_DRAFT recording Gate 0C on 2026-09-04; v3.0 adoption HEAD `157274047e906ab4b892390eb273da5762834e2d`. No Gate 0C LIVE inspection was repeated. Snapshot counts are historical inspection facts, not current live counts. Unknown cost, HTTP-500 attribution, effective server policy and possible lyrics publication exposure remain unknown/unproven where stated.

Canonical authority: [v3.1](../SHRANG_DEVELOPMENT_CONSTITUTION_V3_1.md). [Preservation audit](../GATE_0D_V3_1_PRESERVATION_AUDIT.md) records all 75 original IDs/texts, 92 final IDs and every draft mapping/correction. Prior entries below/above remain unchanged; this newer dated entry supersedes only current-status conclusions.

Gate 0: **CLOSED WITH EVIDENCE** in this atomic commit; G0-01–G0-04 **DONE / PROTECTED**. Gates 1–9: **OPEN**. Final Product Owner Acceptance: **NOT RECORDED**. Admin Improvement: **COMPLETE / OWNER ACCEPTED / DONE / PROTECTED**, reopened **NO**, including ADMIN-3, ADMIN-4, ADMIN-5, ADMIN-FIN, ADMIN-MOD, ADMIN-FINAL, email verification, finance/refund/package protections and moderation/reporting. Prior completed corrections and Bed Music remain protected. Correction 1A acceptance remains OPEN; Correction 1B NOT STARTED.

No application code/tests, DB writes, LIVE data changes, provider/Stripe calls, migrations, cleanup, queue/worker/cache/scheduler/server changes. Validation is governance-only. Source keys: S0: v3.0, 2026-09-04; S1: owner Gate 0C record, 2026-09-04; S2: Gate 0D owner instruction, 2026-09-05. Closure commit denotes this atomic Gate 0D commit; unfinished-item closure remains NOT RECORDED.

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
| M-02 | 4 | Maintenance | POSTPONE | Historical sensitive logs/provider-response retention: Unsafe new writes were prevented; historical cleanup/retention architecture remains a separate bounded maintenance package. | Retain separate bounded maintenance/decision scope; no cleanup or expansion authorization. | S1 + preserved register history | PENDING if action/policy needed; no new owner decision | NOT RECORDED |
| M-04 | 9 | Maintenance | POSTPONE | Off-server backup layer: Separate owner decision; local verified backup/PITR is protected. | Retain separate bounded maintenance/decision scope; no cleanup or expansion authorization. | S1 + preserved register history | PENDING if action/policy needed; no new owner decision | NOT RECORDED |

Next: G1-RO-01 — read-only privacy/account/runtime verification: lyrics_public in Player visible lyrics and OG/meta description; login throttling; Google provider-ID/safe-linking structure; session/cookie/HTTPS/trusted-proxy safety; runtime ownership/write paths and effective server-security evidence. NOT STARTED; requires its own bounded read-only execution package. No Gate-1 verification occurs in Gate 0D.


## 2026-09-07 — TMP-CAPACITY-01 permanent policy and exact recovery evidence

HIGH / Gate 1 G1-02 deployment-capacity blocker; monitoring linked to G9-07/G9-11. Owner authorized exact writes/removals and this atomic governance commit. Infrastructure, permanent worktree policy, exact tmpfiles protection and bounded recovery DONE / PROTECTED; monitoring OPEN, so overall issue not fully closed.

Starting main: clean `main`, `999bcf69dd7ea73a238dc8d4db91fff72e6e2a13`. Protected G1-02 clean at `e4ac3b684a516587f6369da7f609d6ff0422b673`. Host baseline process scan found no candidate references; clean worktree commits retained as main ancestors. Rechecked status/process references immediately before each removal. No blocked or skipped candidate.

Created `/home/shrang/worktrees` and `/home/shrang/worktree-evidence`, both shrang:shrang 0700 on the large root/home filesystem. Outside inspected Apache/cPanel document roots/aliases; no web mapping found. Existing `/home/shrang` ownership/mode unchanged; host Git metadata owned shrang:shrang. No new Shrang Git worktree under /tmp: use `/home/shrang/worktrees/<package-id>`. Record purpose, branch, starting commit and protection state; preserve required evidence and remove using Git only after successful merge/deployment/closure. Never force a dirty tree or infer disposability from age.

Evidence base: `/home/shrang/worktree-evidence/TMP-CAPACITY-01/`. Private `baseline.json` records initial protected HEAD/status digests and capacity/global-rule hash; private `recovery.json` records exact removals, bytes, source/destination and evidence SHA-256. Package subdirectories 0700; evidence files 0600, shrang:shrang. Log contents never printed. Classified 19 logs (962,719 bytes); credential-signature scan found no matches and copies verified before removal and afterward. This bounded scan is not a universal secret-detection guarantee. No vendor/test caches/compiled views copied; unknown or potentially credential-bearing evidence would have blocked that worktree.

| Retired exact worktree | Allocated bytes reclaimed | Preserved evidence |
|---|---:|---|
| `/tmp/shrang-admin-fin-2.gtOaEj` | 105,762,816 | error_log and storage/logs/laravel.log |
| `/tmp/shrang-admin-fin-3b` | 105,893,888 | error_log and storage/logs/laravel.log |
| `/tmp/shrang-admin-fin3a` | 105,627,648 | error_log and storage/logs/laravel.log |
| `/tmp/shrang-admin-final` | 106,135,552 | error_log and storage/logs/laravel.log |
| `/tmp/shrang-admin-mod` | 105,840,640 | error_log |
| `/tmp/shrang-admin4-20260829` | 105,717,760 | error_log and storage/logs/laravel.log |
| `/tmp/shrang-admin4-ai-usage` | 5,808,128 | error_log and storage/logs/laravel.log |
| `/tmp/shrang-create-credit-fix` | 6,307,840 | error_log |
| `/tmp/shrang-g1-fix-01` | 106,422,272 | error_log and storage/logs/laravel.log |
| `/tmp/shrang-preform-credit-gate` | 6,303,744 | error_log |
| `/tmp/shrang-verification-access` | 105,549,824 | error_log and storage/logs/laravel.log |

Each log destination is `<evidence-base>/<worktree-basename>/error_log` or `storage__logs__laravel.log` respectively. All eleven removals used `git -C /home/shrang/laravel-app worktree remove <exact-path>`, no force and no raw deletion. Worktree bytes total 865,370,112; Git inventory afterward contains main plus nine retained trees. Branches/commits were not deleted or pruned.

| Non-Git exact directory | Allocated bytes reclaimed | Verification/removal |
|---|---:|---|
| `/tmp/dnf-ajmalaand-xo8iv_rg` | 178,245,632 | Regenerable repository metadata; no active/Git reference; purpose rechecked |
| `/tmp/shrang-gate4-tests` | 46,071,808 | Synthetic test output namespace confirmed by current test helper; no active/Git reference; numeric process directories |

Both exact directories passed non-symlink, same-/tmp-device, no nested mount, no nested Git metadata and fresh process checks. fd-based symlink-resistant directory deletion used; no extra paths selected. The test helper still references its output namespace; application code was not changed.

Installed `/etc/tmpfiles.d/shrang-protect.conf`, root-owned 0644, containing exactly these nine recursive age-cleanup exclusions (lowercase x, no glob):

- `/tmp/shrang-admin-fin1`
- `/tmp/shrang-admin3-verification-column`
- `/tmp/shrang-g1-fix-02`
- `/tmp/shrang-g1-fix-03`
- `/tmp/shrang-g1-fix-04`
- `/tmp/shrang-g1-fix-05`
- `/tmp/shrang-verification-success-17bfc96`
- `/tmp/shrang-g1-02-implement-a`
- `/tmp/shrang-correction-1a-96aa3f0`

Installed tmpfiles documentation verifies lowercase x protects directory contents, unlike uppercase X. `systemd-tmpfiles --create /etc/tmpfiles.d/shrang-protect.conf` parsed only the exclusion-only file, which contains no creation/removal actions; exit 0. Effective `--cat-config` inspection includes all nine rules. No --clean/--remove invoked. Global `/usr/lib/tmpfiles.d/tmp.conf` checksum unchanged (10-day /tmp, 30-day /var/tmp); daily timer active. No timer change, competing tmpwatch cron, mount change, shortened retention or three-day test policy.

Capacity: used 4,002,435,072 → 2,912,747,520 bytes; exact net reclaimed 1,089,687,552 bytes. Available 1,024,573,440 bytes (df 978M); size 3.9G, used 2.8G, usage 100% → 74%. Inodes 211,146 → 99,481 used of 262,144; 162,663 free, 81% → 38%. Target approximately 1 GB decimal free achieved; less than 1 GiB, with no extra cleanup authorized or performed.

All nine retained trees' HEAD/status digests match baseline. Seven historical dirty trees remain dirty and protected; G1-02 remains clean at its protected commit; Correction 1A untouched. Protected non-Git paths untouched.

Monitoring evidence carried from this package's read-only audit: cPanel system thresholds 82.55% warning / 92.55% critical; /tmp not excluded. September 7 02:03:07 -0400 log detected /tmp 100% and recorded sent disk notifications; subsequent entries suppressed as too soon. Recipient delivery/cadence and deeper 80/90/emergency behavior remain OPEN under G9-07/G9-11. No alert/dashboard implementation; no monitoring closure.

Server actions above are separate from Git evidence: this atomic commit contains only AGENTS, canonical v3.1 and five applicable living registers. Application code, DB writes, user changes, deployment/migration, provider/Google/Stripe calls and worker changes NONE. G1-02 remains IMPLEMENTED / TESTED / AWAITING LIVE DEPLOYMENT. Gate 0 CLOSED WITH EVIDENCE; Gate 1 OPEN; Gate 2 NOT STARTED. Next: separately authorized repeat G1-02 deployment preflight against final governance HEAD; no feature integration or deployment here.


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


## 2026-09-07 — G1-02 bounded LIVE deployment / owner browser acceptance required

**Current G1-02 status: DEPLOYED / TECHNICALLY VERIFIED / OWNER BROWSER ACCEPTANCE REQUIRED.** This supersedes earlier INTEGRATED / TESTED / AWAITING LIVE DEPLOYMENT status, preserving those historical records. G1-02 is NOT DONE / PROTECTED; Gate 1 remains OPEN. G1-01/G1-09/G1-10/G1-11 remain DONE / PROTECTED; other Gate-1 issues unchanged. Gate 0 CLOSED WITH EVIDENCE; Gate 2 NOT STARTED. TMP-CAPACITY-01 policy/recovery remains DONE / PROTECTED, monitoring OPEN under G9-07/G9-11.

Owner authorized this exact migration-before-code deployment and separate governance evidence commit. Pre-deployment main clean at `f63c5b5be47042c0612e9f6258ef2e33dd5c808f`; integration clean at `499bc545819f93368c3b1076cd5d20c630ee71c1`, direct descendant. Approved 21-file diff reviewed: exact G1-02 implementation/tests/migration plus reconciled governance; no dependency upgrade, secret file or unrelated Gate work. Integrated regression evidence remains 109 tests / 1565 assertions PASS; no automated suite run against LIVE.

Protected recovery checkpoint `/home/shrang/backups/current/pre_g1_02_deployment_20260907T075145Z/` retained. Manifest PASS at the exact pre-deployment HEAD; DB/media checksums reverified during final preflight. Prior backup step verified disposable restore (26 tables), catastrophic-loss guards, media extraction and ROW PITR with sync_binlog=1, 259200-second retention. No restore/rollback used.

Maintenance entered 2026-09-07T07:59:53.790306Z. Preview as shrang with `/opt/cpanel/ea-php85/root/usr/bin/php`, from LIVE main, used only `artisan migrate --pretend --realpath --path=/home/shrang/worktrees/g1-02-deploy-integration/database/migrations/2026_09_05_120000_create_social_identities_table.php --force`. Reviewed SQL created social_identities only: UUID CHAR(36) id/user_id, provider VARCHAR(32), subject VARBINARY(255), linked_at/timestamps, FK users.id ON DELETE CASCADE, unique(provider,provider_subject), unique(user_id,provider). No backfill or destructive up().

Exact same bounded migration without --pretend executed 2026-09-07T08:00:27.828221Z → 08:00:28.152322Z, PASS. Verified actual types/constraints, table initially empty, migration ledger gained exactly this one entry, users count 826 and users schema hash unchanged; no other migration executed. Then `git merge --ff-only 499bc545819f93368c3b1076cd5d20c630ee71c1` deployed main exactly to the approved commit, no merge commit or individual file copying.

Only `route:cache` and `view:cache` rebuilt, as shrang under verified PHP 8.5 runtime; no config/global cache clear. All deployed files readable by shrang and required session/view/log/bootstrap-cache directories writable; permissions unchanged. Actual Shrang FPM runtime is PHP 8.5.9, OPcache enabled, validate_timestamps=1, revalidate_freq=2. Private non-web-accessible direct FPM probe loaded GoogleController before/after: callback compiled signature changed from no parameters to Request + GoogleIdentityService, proving active new code. No CLI OPcache assumption, FPM reload, server restart, worker restart or targeted invalidation needed. Private operational evidence lives in `/home/shrang/worktree-evidence/G1-02-DEPLOY/`.

Cached routes verified: GET /auth/google and /auth/google/callback retain guest plus separate 10/min throttles; POST /account/google/connect has auth and 5/min; GET /account/google/callback has auth and 10/min. Password GET/POST login, Forgot/Reset Password, verification and Player routes present. Existing global active/verification protections remain as in tested source; no OAuth start/login/link was exercised.

Initial post-up probe forced loopback and reached a default TLS virtual host: curl certificate-name mismatch, no application response. Maintenance immediately restored. Read-only diagnosis through normal HTTPS hostname verified TLS and expected maintenance 503; no TLS bypass or server configuration change. Reopened and tested the normal hostname successfully: homepage 200, login 200, Forgot Password 200; Account and unauthenticated Google linking callback 302 to https://shrang.com/login. Final verified-open time 2026-09-07T08:02:59.140173Z; overall maintenance/deployment window 185.35 seconds including the brief initial reopen/restoration. Maintenance file absent. Public Player/privacy behavior relies on the integrated isolated regression and route verification; no arbitrary real clip/account acceptance test was performed.

After HTTP checks: social_identities=0, users=826. No existing-user write, verification grant, identity backfill/reassignment, real Google OAuth/provider/Stripe call, or credit/payment/job/clip/media mutation performed. Expected writes limited to additive schema/migration ledger, main fast-forward, required generated route/view caches, maintenance state, ordinary HTTP session effects and operational/governance evidence. MariaDB, Redis, Apache, Shrang PHP-FPM, worker and cron active; Redis PONG; scheduler configured every minute with recent cron-log executions verified. /tmp remained 74% with about 978 MiB available.

Separate governance commit: this append-only evidence update, after main was verified clean at deployed 499bc545819f93368c3b1076cd5d20c630ee71c1. It changes no application code. Original protected feature and durable integration worktrees retained; no cleanup or release performed.

Next ONLY: owner browser acceptance using owner-designated accounts. Verify existing password login/recovery, same-email Google collision denies automatic login/link, current-password explicit Account connect, same-subject subsequent login, unchanged local email/local verification policy, and absence of self-service unlink. Provider-email-change behavior may be checked where safely feasible; otherwise retain isolated evidence without claiming manual acceptance. Do not test arbitrary user accounts or backfill identities. Owner confirmation of callback configuration is retained, but real OAuth acceptance remains outstanding. Record actual acceptance/limitations before any G1-02 DONE / PROTECTED closure. If callback configuration fails, retain safe code/table and correct configuration separately; never restore email-only auto-login, routinely migrate:rollback, or drop identity bindings. No next issue or Gate 2 work authorized.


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

Deployed5d5508e0342fcd4c53d69e3341e5bb66c6e928cf ff-only from2315796ef1995be5324abdfa83eb3803695d6491. Backup once PASS, manifest exact baseline, checksum/restore/media PASS; checkpoint pre_g1_package_b_20260908T063930Z. Supported Shrang-only cPanel LangPHP limits, exact empty temp-root chown and single runuser cron row; syntax PASS, global vhosts unchanged, no service restart/reload. Config/route/view rebuilt as1006:1007. Natural scheduler3930494 UID/GID1006/1007, FPM freshness,26 HTTP checks,8 services/Redis PASS. Private evidence retained; candidate clean/no active references but remains PROTECTED pending private ignored-log/artifact retirement review. Other worktrees untouched.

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


## 2026-09-09 — G2-02/G2-03 trustworthy Lyria exposure candidate / G2-07 UTC owner decision

**G2-07 OWNER DECIDED / UTC — internal provider-safety day resets00:00 UTC; not user billing. G2-02/G2-03 IMPLEMENTED / FOCUSED TESTS PASS for bounded Lyria authorization, awaiting controlled migration/deployment. Gate2 OPEN / ACTIVE.** Owner explicitly authorizes additive migration, normal verified backup and same-package deployment. Clean main baseline db4e428d58ce98cbc4c325e6fe833f826bd015b6; protected worktree /home/shrang/worktrees/g2-cost-exposure, branchg2-cost-exposure, private evidence /home/shrang/worktree-evidence/G2-COST-EXPOSURE. Purpose only this package; older protected worktrees untouched.

Pricing provenance, verified2026-09-09: https://ai.google.dev/gemini-api/docs/pricing#lyria-3 lists Developer API lyria-3-clip-preview30s atUSD0.04/song and lyria-3-pro-preview full song atUSD0.08/song. Owner's0.04 applies to clip only. Read-only LIVE modes are dev_pro_60/song and dev_pro_180/bed; both resolve to Developer Pro, so preserve models/durations and use verified0.08 for them, never underprice Pro as clip. Governed LyriaPricing records model/API-specific integer micro-USD40000/80000, provenance URL and verification date. No invented rates for Vertex002 or Vertex interactions; these fail closed until separately evidenced. Developer request has one candidate by omission (official https://ai.google.dev/api/generate-content#GenerationConfig states candidateCount defaults1), no batching/output loop. Guard reads actual candidate count; current billable count1. Vertex payload explicitly instances1×sample_count1 but pricing unknown so request denied. No provider call made during verification; current pricing is published exposure, not an invoice assertion.

Minimal additive migration2026_09_09_120000: provider_spend_days(date primary key mutex); provider_exposures(request hash primary key, UTC day, API/model, count, authorized_micro_usd integer, nullable settled_cost_usd decimal14,6, USD currency, pricing reference, reserved/chargeable/released state, timestamps); nullable indexed ai_usage_logs.provider_exposure_key. No user/profile/prompt/content copied into exposure ledger; request identity is a one-way hash of generation job/capability. No financial FKs/schema or existing monetary columns changed. Migration down deliberately refuses routine destruction of exposure evidence. Reviewed MariaDB SQL consists only of CREATE TABLE/INDEX and ADD nullable usage link/index; no historical data rewrite. Current LIVE276 usage rows all have NULL cost; settled amounts and historical meaning remain unknown.

Authorization: exact decimal parsing rejects floats/invalid cap, reads current stored cap(default50 only if absent), locks UTC-day row transactionally, and totals all reserved exposure plus current-day chargeable exposure. Each row counts at least authorized exposure; trustworthy actual cost can increase that floor but NULL cannot make it zero. Current-day unlinked usage with unknown actual cost fails closed; older historical unknowns remain unknown/outside the new day's period. Known current-day unlinked costs count. Linked usage does not double-count reserved/chargeable exposure. Exposure committed before HTTP; preparation failure before possible dispatch releases. Just before dispatch it rechecks UTC-day/cap and marks chargeable; timeout/HTTP failure/parser/downstream failure retains exposure conservatively. No automatic release merely because output failed. A repeated job hash cannot authorize another paid request, even across days. Outer DB transactions are refused so HTTP cannot precede committed exposure. Unknown pricing/missing identity/cap/DB uncertainty follows existing sanitized provider failure pattern, without spending figures. Existing user-credit reservation, debit/release and payment/refund logic unchanged.

Validation: **72 tests/298 assertions PASS** (ProviderExposure, LyriaProvider/ModeResolver, CreditService, GenerationBillingLifecycle, Payments). Sentinel APP_ENV=testing/SHRANG_TEST_ENVIRONMENT=isolated/SQLite :memory:, network-isolated, fake HTTP, no LIVE MySQL tests/provider calls. Additive migration executed in SQLite; MariaDB DDL rendered with isolated dialect stub/no server connection and reviewed. Deterministic concurrent interleavings show reserved budget cannot be reused; MySQL protection is transactional day-row locking plus current locking reads. This is not claimed as a live parallel MySQL stress test. UTC/cross-midnight, exact multiplication, unknowns, linked usage, actual-cost floor, duplicate/no second HTTP, pre/post-send failures and existing financial regressions pass. Formatting/diff PASS. Settled cost is never fabricated by the adapter; no settlement-import mechanism added.

Limits: bounded Lyria paid-call safety is implemented; Gemini cover/theme and other provider exposure remain G2-02/G2-03 follow-up, so no global/all-provider cap closure claim. Old unknown current-day usage may pause Lyria until the next UTC day; no fabricated backfill or reset. Conservative exposure can outlive a crashed pre-send reservation until evidence supports release; no speculative recovery subsystem. G2-04 quotas, G2-05 lifecycle matrix, G2-06 request idempotency, G2-01 checkout reconciliation, G2-08 abandoned-order policy, G2-09 monitoring remain OPEN; M-01/M-03/M-05 postponed. Gate1 protected, SSH/deletion/Google/Admin/title/uploads/localization/Gate3+ untouched. Next: one verified current backup, exact additive migration once and tested ff-only adoption; no additional ordinary approval required.


## 2026-09-09 — G2-02/G2-03 Lyria exposure migrated and deployed

**Bounded Lyria exposure authorization DEPLOYED / TECHNICALLY VERIFIED / PROTECTED. G2-02/G2-03 remain PARTIAL / OPEN for other paid-provider coverage and full closure matrix. G2-07 OWNER DECIDED / UTC (00:00 UTC reset) / IMPLEMENTED for this guard. Gate2 OPEN / ACTIVE.** Exact tested application040b8a63777454913b336203175bf43e541d0466 deployed ff-only from clean db4e428d58ce98cbc4c325e6fe833f826bd015b6. This subsequent commit changes governance only. No public spending-effectiveness claim beyond the evidenced Lyria boundary.

One normal verified backup: PASS2026-09-09T06:22:52Z, manifest exact baseline db4e428, DB/media independent checksums PASS, catastrophic-loss guard PASS, disposable restore11s PASS, media verification PASS. Private hardlinked checkpoint /home/shrang/backups/current/pre_g2_cost_exposure_20260909T062253Z. No repeated backup, LIVE restore or historical financial backfill. Additive SQL rendered/reviewed in isolation and LIVE migrate --pretend for only the exact migration path. Before migration: original13 usage columns, no exposure/day tables, no migration row,276 usage rows. During short maintenance: exact additive migration2026_09_09_120000_add_provider_exposure_accounting executed ONCE. After:14 usage columns,2 new tables, exactly1 migration record; fingerprints prove all276 original id/cost values unchanged. No existing financial row or user credit balance changed by tools.

Technical deployment verified2026-09-09T06:24:03Z: tested source hashes match LIVE; PHP8.5-FPM gracefully reloaded without auto_prepend probe; worker gracefully drained/adopted new code PID14743→37241; maintenance ended. Existing config/route/view bootstrap cache hashes unchanged; no unnecessary cache rebuild. Home200, login200, guest Account302, Forgot Password200;8 services active. No real Google/Stripe/provider request used as a deployment test. Exact source shows all3 Lyria paid-HTTP branches cross ProviderExposure; unpriced branches fail before invocation. Developer clip4c and actual LIVE Developer Pro8c remain distinct; no model/duration change. Published rates are authorized exposure only; actual settled cost remains NULL absent billing evidence.

Final focused tests unchanged:72 tests/298 assertions PASS, including migration application on SQLite :memory:, exact integer money, price/count, unknown fail-closed, committed reservation before invocation, in-flight interleavings, UTC rollover/crossing, no duplicate paid call, safe release versus conservative post-dispatch retention, usage linkage, actual-cost floor, Lyria parsing and user-credit/payment/refund regressions. SQLite interleaving evidence is not mislabeled as concurrent LIVE MySQL stress. MySQL concurrency safety uses the reviewed day-row mutex/current locking reads. No broad project suite.

Remaining priority: G2-02/G2-03 unmetered Gemini cover/theme and other enabled paid-call coverage first; G2-04 provider quota/concurrency controls; G2-05 paid lifecycle matrix and G2-06 request idempotency; G2-01 checkout reconciliation; G2-08 abandoned-order policy; G2-09 actionable monitoring. M-01/M-03/M-05 remain POSTPONE. Exact next bounded package: establish official current pricing/billable units for existing Gemini paid calls and extend the same exposure boundary without adding a second subsystem. Not started here. Gate1 accepted/protected and G1-07 owner-amended/deferred preserved; no deletion/Google Login/Admin/SSH/title/upload/moderation/localization or Gate3+ work.

Protected worktree /home/shrang/worktrees/g2-cost-exposure remains retained with synthetic test/migration evidence pending exact-path retirement review; no age-based or force cleanup. Private package scripts, backup/schema snapshots and deployment evidence retained under G2-COST-EXPOSURE. STOP after this governance deployment; Gate2 not closed, Gate3 NOT STARTED.


## 2026-09-09 — G2-03/G2-07 owner amendment: provider-side spending authority

**Owner supersedes the local $50/day cap and its UTC reset authorization. G2-03 provider-spend-cap requirement OWNER-AMENDED; G2-07 cap-reset decision SUPERSEDED (UTC retained for reporting). Gate 2 OPEN / ACTIVE.**

Shrang does not enforce hidden or hard-coded provider spending/cost limits that can conflict with provider-side limits.

Provider websites control provider spending limits.

Shrang keeps cost tracking, user-credit rules, duplicate protection and normal operational safety.

Any future Shrang-side provider spending limit must be visible/changeable in Admin and explicitly approved by the owner before implementation.

Exact clean baseline main068e22b899e64284b3cc8fce99dcf9e4e4d24562. Reused clean protected worktree /home/shrang/worktrees/g2-cost-exposure, branchg2-cost-exposure; purpose this owner-directed removal only. Evidence /home/shrang/worktree-evidence/G2-COST-EXPOSURE/remove-caps. Interrupted Gemini expansion script was not executed; no Gemini exposure extension added.

Found and removed: GenerationBillingService recorded-daily-cost cap; ProviderExposure projected/reserved/chargeable dollar comparisons, default50 and invalid-cap rejection; unknown current-day historical cost rejection. Existing daily_spend_cap_usd actually had an Admin control, but the newer guard contradicted its zero-disable behavior. Retired this obsolete setting from editable/displayed controls and removed its dashboard pause banner/accessor; stored row remains untouched. No replacement threshold, provider quota, cap synchronization or new Admin setting. Code/config searches found no other provider-money ceiling; normal per-user/guest/abuse limits remain. Existing model-pricing validation and transaction/identity checks are operational/tracking integrity, not accumulated-dollar thresholds.

Kept existing additive schema, pricing records, integer authorized exposure, NULL actual/settled meaning, usage linkage, reservation/chargeable/released lifecycle, atomic duplicate protection and current-read transaction mutex. Day table remains only a mutex, never permission based on spending or UTC rollover. No historical rewrite, migration, LIVE financial mutation or real provider test call. Credits/reservations/charging, payment/refund amounts, user prices, queue safety and protected Gate1 unchanged. Provider429 evidence is logged as safe status/category; Lyria returns terminal sanitized failure and no duplicate dispatch. Existing Gemini/Imagen429 cover branch now terminal rather than automatic retry; no Gemini cost/pricing expansion. English user message: "AI generation is temporarily unavailable. Please try again later." Other timeout/server operational retry behavior remains bounded and unchanged.

Focused isolated validation PASS:99 tests/663 assertions (exposure/Lyria modes and adapter, credit lifecycle/payment regressions, generation/abuse limits, failure presentation, directly affected Admin settings/dashboard). APP_ENV=testing; SHRANG_TEST_ENVIRONMENT=isolated; SQLite :memory:; network namespace; no real Google/Stripe requests. Exposure above50.01,100.01,999999.99 with obsolete settings0/1/50/invalid still dispatches and records; duplicate same-job remains denied. Current/historical NULL usage remains NULL. Credit reservation works without querying provider-spend tables. Dashboard query budget reduces7→6. Initial run also exposed unrelated pre-existing FailurePresentationTest Admin retry-button wording mismatch (expects "Retry unavailable", protected view says "Retry not available"); source unchanged, excluded only that unrelated test from final focused run, not fixed or claimed passing. Initial/new failure evidence preserved. No broad suite.

G2-02 tracking remains PARTIAL / OPEN for non-Lyria tracking coverage; canceled Gemini enforcement expansion is superseded, not pending implementation. G2-03 money-cap portion OWNER-AMENDED; remaining repeated-entry/control evidence stays with G2-06. G2-04 provider operational quota/rate/concurrency work must not recreate a duplicate spending ceiling. G2-05 lifecycle matrix, G2-06 request idempotency, G2-01 checkout reconciliation, G2-08 abandoned-order policy, G2-09 monitoring remain OPEN. No next package begun. Deployment evidence follows after exact tested ff-only adoption; no schema change or new backup required for this code-only package. Older history remains preserved.


### G2 owner-directed cap removal — deployment evidence, 2026-09-09

**DEPLOYED / VERIFIED:** exact tested application7757793d76e584348fda530d0af3c00ecc57dba6 ff-only from068e22b899e64284b3cc8fce99dcf9e4e4d24562; verified2026-09-09T07:37:35Z. Source hashes match candidate. PHP8.5-FPM graceful reload; worker37241→52643 adopted code. Required view cache rebuilt; config/route/bootstrap caches unchanged. Home200/login200/guest Account302/Forgot Password200;8 services active. No migration, destructive cleanup, LIVE financial correction or real provider call. Final source scan of app/config/routes/resources has no active daily_spend_cap/dailySpendCap/provider-budget/unknown-spend blocking reference; only a comment explains the retained transaction mutex is not a cap.99 focused tests/663 assertions passed; the explicitly recorded unrelated pre-existing retry-button test was excluded, not represented as passing.

Local provider-money-control removal DONE / PROTECTED under current owner amendment; old50/day and UTC cap authorization SUPERSEDED. G2-02 tracking remains partial; G2-03 provider-spend rule OWNER-AMENDED; G2-07 SUPERSEDED for cap permission, UTC reporting only. Gate2 remains OPEN / ACTIVE; no next Gate2 package or Gate3 started. This follow-up commit records governance only. Protected worktree/evidence retained, no cleanup. STOP.


## 2026-09-10 — G2-06 / Step 1A — Accidental duplicate paid submissions

**EXISTS BUT INCOMPLETE → FIXED / FOCUSED TESTS PASS / deployment pending; owner acceptance PENDING.** Same submitted Song/Bed action could create two jobs; Studio audio/Cover/Reel checks could race. Hidden per-form tokens now identify the submitted action. Existing database transactions, current user/job row locks and the job primary key select one creation before reservation/dispatch. Duplicate copies reuse the existing job; changed requests/fresh forms remain allowed. Existing Studio per-clip active-job limits remain, without a new per-user active-job rule.

Focused isolated validation: **78 tests / 670 assertions PASS**, no exclusions. Six paid paths cover normal/duplicate/completed replay, overlapping copies, single reservation/debit, changed/fresh actions, stale Studio checks and rollback. Existing credit/provider duplicate protection and generation limits pass. Original Song controller negative control reproduces the defect. SQLite `:memory:` plus mandatory isolated sentinel, cleared test environment, network namespace and fake dispatch/HTTP; no LIVE database tests or real provider calls. Interleavings are deterministic, not a parallel MySQL stress test.

No migration; prices, reservation/release rules, payments/refunds, provider settings/spending limits and queue architecture unchanged. Deployment commit: this tested package commit (exact deployed hash follows after deployment). Worktree `/home/shrang/worktrees/g2-06-paid-submissions`, same-named branch, starting clean main `7d1f5a4bbd962540dc0df73625a5e27893917453`, protected pending owner acceptance; evidence retained privately under G2-06-PAID-SUBMISSIONS. Existing verified DB/media backup checksums pass; code rollback uses starting HEAD. Gate 2 remains OPEN / ACTIVE. Next only same-package deployment and owner double-click test; no next plan item.


### Step 1A deployment — Accidental duplicate paid submissions

**G2-06 DEPLOYED / TECHNICALLY VERIFIED / OWNER ACCEPTANCE PENDING.** Application commit `51a40e5f676ec5e27851bce234154c5f866f8ffc` deployed from `7d1f5a4bbd962540dc0df73625a5e27893917453` on 2026-09-10 at 04:23 UTC. Exact tested source hashes match LIVE; **78 tests / 670 assertions PASS**, no exclusions. View cache rebuilt as shrang, PHP 8.5-FPM gracefully reloaded, config/route/bootstrap caches unchanged. Worker unchanged (no worker code change). Home/login/Forgot Password 200, guest Account 302; eight services active. No migration, tool-issued LIVE business-data writes, real provider/payment call or new financial rule.

This documentation-only follow-up records the deployment hash; application source remains the tested commit above. Owner test: on a freshly opened Create form, complete one generation request and quickly double-click Generate; expect one generation and one credit charge after success. A different request remains allowed under existing limits. Owner acceptance remains pending until Ajmal confirms. Gate 2 OPEN / ACTIVE; no next plan item started. Clean worktree and private evidence remain protected pending acceptance; no retirement of historical worktrees. STOP.


## 2026-09-10 — Future stuck-generation automatic resolution

**G3-01/G3-08/G3-09 — EXISTS BUT INCOMPLETE → IMPLEMENTED / FOCUSED TESTS PASS / awaiting same-package deployment. Owner acceptance PENDING.** Ajmal explicitly selects this bounded future-monitor package while Gate 2 remains open; no other Gate is closed or started and the completed historical stale cleanup stays protected.

Before: the five-minute monitor loaded all active jobs and only reported seven-day stale versus shorter attention thresholds; no Redis inspection or reservation release. Now: seek through the existing job primary index, read at most25 small job snapshots per run, rotate the existing-cache cursor, and label counts as current-batch counts. Scheduled overlap is prevented. Only jobs meeting the unchanged seven-day rule can resolve, after current user/job locking reads, the job's existing600/180/300-second execution limit plus the established30-second completion margin, and the existing atomic Redis ready/delayed/reserved snapshot (1000-entry scan cap). Recent/missing execution evidence, provider-owned/unknown work, other active work on the clip, ambiguous/matching output, conflicting billing, unsupported/unavailable queue state or inspection errors defer without mutation. Cache failure resolves nothing. Prior ready output stays ready.

Proven abandonment uses unchanged GenerationTerminalService/CreditService: one failed transition, Processing clip becomes failed, held reservation releases without debit, internal reason `stale_generation_abandoned`. No retry, new queue/recovery infrastructure, provider/worker/Admin change, new timeout, migration, price/payment/accounting-rule change or old-backlog cleanup. `--report-only` remains available for bounded inspection without cursor/state writes. A full cursor cycle grows with retained job history; no instantaneous seven-day resolution or large-volume performance benchmark is claimed. Gate3 overall and broader scalability/monitoring policy remain open.

Validation: **74 focused tests /1140 assertions PASS, no exclusions; disposable network-isolated Redis23 assertions PASS.** Covers abandonment/clip failure/single release, queued/recent/uncertain work, post-selection worker start, exact deadline boundary, conflicting billing/output, terminal rollback, cursor bounds/fairness, previous ready output, successful durable billing and paid-submission duplicate regressions. Original report-only monitor negative control fails as expected. Mandatory sentinel, SQLite :memory:, clean test environment and fake providers/dispatch; no LIVE DB tests/provider calls. Deterministic database interleavings, not parallel LIVE MySQL stress. Existing LIVE Redis configuration, PHP worker pcntl timeout support and scheduler confirmed through allowlisted read-only configuration/capability checks.

Deployment commit: this tested package commit; exact deployed hash follows after adoption. Protected worktree `/home/shrang/worktrees/g3-future-stuck`, branch `g3-future-stuck`, starting clean main `3a7a16334095326fda6052e26a861ea72fe37111`; private evidence G3-FUTURE-STUCK. Existing verified DB/media backup checksums pass; no new backup or restore loop. No manual LIVE monitor invocation or historical-record changes during deployment; ordinary future scheduled runs use the safe rules. No new owner policy decision is needed; acceptance remains pending. STOP after deployment/recording; no next plan item.


### Future stuck-generation automatic resolution — deployment evidence

**DEPLOYED / TECHNICALLY VERIFIED / OWNER ACCEPTANCE PENDING.** Application commit `05e217fc39f5d9ec8df5b1afbc342584b250d3b6` deployed from `3a7a16334095326fda6052e26a861ea72fe37111` on 2026-09-10 at05:05 UTC. Tested source hashes match LIVE. **74 tests /1140 assertions and23 isolated Redis assertions PASS**, no exclusions. Home/login/Forgot Password200, guest Account302; eight services active. No migration, worker/FPM restart, cache rebuild, real provider call, manual LIVE monitor invocation or historical-record cleanup. Existing scheduler adopts the console code on ordinary future five-minute runs; eligible transitions have not been forced or claimed observed on LIVE.

The existing seven-day stale threshold, execution deadlines and completion margin remain unchanged. Only proven abandonment resolves through the existing failed-state/reservation-release services; uncertain records remain reported. A complete scan may span multiple scheduled runs. No new owner policy decision is required; owner acceptance remains pending. This documentation-only follow-up records the deployed hash and leaves tested application source unchanged. Protected worktree/private evidence retained pending acceptance. Gate2 and Gate3 remain OPEN; broader alarm/scale/retry policies are not closed. STOP; no next plan item started.


## 2026-09-10 — Cover-provider label corrected

**G8-08 / owner-directed label-only package — TESTED, awaiting same-package deployment.** The default `ai.default_cover_provider` incorrectly said `stability`; corrected to `gemini`. Cover jobs already inject GeminiProvider and select `gemini31` / `gemini-3.1-flash-image`; no routing, provider, model, cover logic, credit/payment/spending rule, Admin feature or user flow changes. LIVE's explicit label override and cached label need the same correction; deployment must prove all other environment/configuration values unchanged.

**2 focused tests /15 assertions PASS**: label/provider/engine configuration and existing cover durable-output/single-charge behavior. Mandatory isolated sentinel, SQLite :memory:, network isolation and no real provider call or LIVE DB test. Application diff is exactly one default string; PHP syntax/test formatting pass. No migration or broad suite. Deployment commit is this tested package commit; exact hash follows after adoption. Protected worktree `/home/shrang/worktrees/g8-08-cover-label`, same-named branch, starting HEAD `ad75b11676ad79700c4c019446b137a62b0eeea5`; private evidence G8-08-COVER-LABEL. No Gate closure or owner acceptance inferred. STOP after deployment/record; no next plan item.


### Cover-provider label corrected — deployment evidence

**G8-08 label correction DEPLOYED / TECHNICALLY VERIFIED.** Commit `6b7b11bd2e79cb43fa1c109477211c6ce327da3f` deployed on 2026-09-10 at05:45 UTC. Changed only the Stability label to Gemini in the source default, matching runtime override and cached configuration. Exact comparisons prove every other environment/configuration value unchanged; actual GeminiProvider routing, gemini31 engine and gemini-3.1-flash-image model are unchanged.

**2 tests /15 assertions PASS**, isolated SQLite/network environment; no real provider call, LIVE DB test, migration or broad suite. Source hashes match; normal HTTP checks passed and eight services active. PHP-FPM refreshed for cached-label adoption; workers, views and other bootstrap caches unchanged. This documentation-only follow-up records the deployed hash. No user-facing acceptance claim or Gate closure; no next plan item. Private package evidence and worktree remain protected pending record/acceptance review. STOP.


## 2026-09-10 — One page's web address is accidentally listed twice in the system's internal map

**G9-12 / owner-directed cleanup — TESTED / deployment pending / OWNER ACCEPTANCE PENDING.** Confirmed two identical authenticated GET `/dashboard` declarations; removed exactly one line from `routes/web.php`. The remaining URL, route name, controller, page and authentication middleware are unchanged. No other route, My Clips/Admin feature, credit/payment behavior or user flow changed. **3 focused tests /13 assertions PASS** for authenticated page rendering, guest login redirect and one remaining declaration with the same route contract. Mandatory isolated sentinel and SQLite :memory:; no LIVE database tests or broad suite. PHP syntax/diff/test formatting pass; no migration. Deployment commit: this tested cleanup commit, exact deployed hash follows. Protected worktree `/home/shrang/worktrees/g9-12-dashboard-route`, branch `g9-12-dashboard-route`, starting HEAD `37041b9ff7e2de101b883158a6e814a68a6c0c71`; private evidence G9-12-DASHBOARD-ROUTE. Only required route cache rebuild and PHP-FPM freshness on deployment; effective route contracts must match. No Gate closure or next plan item.


### One page's web address is accidentally listed twice in the system's internal map — deployment evidence

**G9-12 DEPLOYED / TECHNICALLY VERIFIED / OWNER ACCEPTANCE PENDING.** Removed one identical `/dashboard` declaration. Application commit `496b6a43746186dde5872435c941044d7dbf3fb3`; verified2026-09-10 at06:35 UTC. **3 focused tests /13 assertions PASS**, plus identical framework-produced effective route maps from original/corrected source in isolation. Rebuilt LIVE route cache contains117 routes and one Dashboard route with unchanged URL/name/controller/authentication. Initial verification helpers required correction for Laravel's cache format and raw cache-hash differences; raw cache hashes are not claimed identical. Deployment resumed after source route-map parity passed, then maintenance ended.

LIVE guest Dashboard302 to login; Home/login200 and guest Account302; eight services active. Tested source hashes match. PHP-FPM refreshed; worker, configuration/view caches and all other route source unchanged. No migration, LIVE database test, broad suite, credit/payment/Admin/My Clips change or new user flow. This documentation-only follow-up records deployment. Owner acceptance remains pending. Private evidence and clean worktree remain protected pending acceptance. STOP; no next plan item.


## 2026-09-10 — Old internal storage link corrected

**G4-12 reference correction COMPLETE / TECHNICALLY VERIFIED; owner acceptance not recorded.** Corrected only ignored repository `public/storage`: `/home/shrang/public_html/staging.shrang.com/storage/app/public` → `/home/shrang/laravel-app/storage/app/public`. This matches the existing configuration and already-correct LIVE `public_html/storage`. No real media moved/deleted, permissions changed, application changes, deployment/restart or cache rebuild. Authorization, downloads, uploads and deletion behavior unchanged.

**12 tests /35 assertions PASS**, only MediaDeliveryAuthorizationTest; mandatory isolated sentinel, SQLite :memory: and network isolation. Covers private owner access, guest/non-owner denial, public access, range playback, downloads and HEAD. No LIVE DB tests or broad suite. LIVE configured public/private roots readable by application user; LIVE symlink target/inode, storage directory inodes, web entrypoint/rewrite rules and config/route cache hashes unchanged. No authenticated LIVE playback replay or user-media reads claimed.

Applied at unchanged HEAD `a9f2d722ee6117ee8eaae53d5e61185127efc5db`. Link is Git-ignored; records updated without a commit because this request did not explicitly authorize one as required by AGENTS.md. Private evidence G4-12-STORAGE-LINK. Test-only worktree `/home/shrang/worktrees/g4-12-storage-link`, branch `g4-12-storage-link`, starting at that HEAD; preserve known synthetic evidence and retire cleanly under TMP-CAPACITY-01. Historical protected worktrees untouched. Gate4 overall remains OPEN. STOP; no next plan item.


## 2026-09-10 — Nobody gets notified when something breaks.

**G9-07/G9-11 bounded owner-alert package — IMPLEMENTED / FOCUSED TESTS PASS / same-package deployment pending / OWNER ACCEPTANCE PENDING.** Existing Resend transactional email reused. Only visible Admin addition: **Owner Alert Email** on existing Settings, editable through its existing authorized POST, with email validation and existing Admin access unchanged. Read-only LIVE lookup found exactly one active Admin with a valid address; initialize this existing address without hard-coding it. Setting is private in existing admin_settings; a private local last-known mirror permits database-outage notification. No schema migration or new external service.

Every five minutes, an independent root-owned cron helper observes existing worker/Redis service state, LIVE login availability and the final PASS/HIGH PRIORITY FAIL in at most64KiB of the existing backup log. It passes only booleans/status to Laravel running as shrang; Resend sends synchronously, independent of generation workers. Backup schedule/script unchanged; lack of success for two existing six-hour intervals reports uncertainty. Application checks read existing pending/running attention thresholds, DB/cache accessibility, readable/writable media roots and90% filesystem use. No generation state/provider calls/retries or media changes.

Provider alerts use at most500 recent usage records: at least3 unavailable/rate-limit/timeout failures and at least50% of that provider's sampled15-minute usage. Existing cover and Lyria HTTP logs fill current usage-recording gaps: at least5 exact structured429/5xx/connection-failure messages of the same type in15 minutes, reading at most256KiB per log and four configured paths. Ordinary single failures, input/safety rejection and stale log events do not alert. Database queries return bounded evidence; no new index or large-history load benchmark claimed.

One combined email for newly due areas; six-hour cooldown per area, protected by local file locks and reserved before sending so concurrent checks, crashes or ambiguous mail acceptance do not cause spam. Cooldown survives Redis outages and recovery flapping. Failed transport retains cooldown; existing fixed-text logging records failure, and later due checks can try again. Content contains only fixed reason, area, timestamp and existing Admin link; no raw provider responses, lyrics, secrets or user identifiers. Local state0600/private directory; root wrapper installed outside app-writable source, sanitized snapshot root-owned/readable by app. This remains an in-host monitor: total host/cron/PHP failure or simultaneous loss of mail/local state cannot deliver its own alert; no external uptime guarantee is claimed.

**32 focused PHP tests /257 assertions PASS;7 synthetic Python backup/wrapper tests PASS.** Only OwnerAlertsTest and existing AdminSettingsSafetyTest: successful/no-alert behavior, configured/default destination and updates, invalid email/non-Admin rejection, serious/repeated signals, ordinary failures quiet, per-area cooldown/recovery/overlap, backup simulation, DB/cache fallback, sanitized content, bounded reads and existing Admin controls. Existing three-attempt/log thresholds covered; no real provider failures, LIVE database tests, user-media writes or broad suite. Diff check and PHP formatting PASS. First non-Admin fixture omitted the model's active flag and received existing inactive-account redirect; fixed fixture and all tests pass, no authorization change.

Deployment commit: this tested package commit; exact deployed hash follows. Worktree `/home/shrang/worktrees/g9-owner-alerts`, branch `g9-owner-alerts`, starting HEAD `e6e231dbe1f73e8b2df7e6ab97630ed680c5674f`; purpose only this alert package, protected pending owner acceptance. Private evidence G9-OWNER-ALERTS; existing backup checksums pass. No credit/payment/provider/backup-schedule/account-security redesign, new Admin feature beyond the approved setting, Gate closure or next item. Owner test after deployment: confirm the recipient in Admin Settings, request one safe test alert, and confirm inbox receipt. STOP after deployment/record.


### Nobody gets notified when something breaks. — deployment evidence

**DEPLOYED / TECHNICALLY VERIFIED / OWNER ACCEPTANCE PENDING.** Initial application `9f9d2bc1a997c837adb0fd9eb0d1b6377a7cf17a` deployed2026-09-10 at08:17 UTC. Final application `048b4039343e1598b8d96c4df5faf64d2f09d519` also includes the exact existing Lyria connection-exception signal found during final verification. Final focused result: **32 PHP tests /259 assertions PASS;7 synthetic Python tests PASS.** All final application source hashes match tested worktree; no provider calls, LIVE DB tests, real test email or induced production failure.

Verified the single private Owner Alert Email row and private local mirror match the unique active Admin account; address not printed or hard-coded. Existing Resend mailer retained. Root-owned `/usr/local/sbin/shrang-owner-alerts` and `/etc/cron.d/shrang-owner-alerts` enable the five-minute observer independently of generation workers. Initial/final report-only LIVE runs found no alert conditions and sent nothing. View cache rebuilt as shrang and PHP8.5-FPM refreshed for the Admin field; worker unchanged. Existing config/route caches, environment, backup executable and backup schedule hashes unchanged; no migration. Home/login200, guest Admin Settings/Account302, eight services active. Real inbox delivery remains owner acceptance, not claimed by fake-mail tests. Total host/cron/PHP or mail/local-state loss remains outside this in-host monitor's delivery guarantee.

Final application uses the existing six-hour cooldown and current attention thresholds; no ordinary-generation emails, retries, financial/provider settings or unrelated Admin/account changes. Worktree/private evidence protected pending owner acceptance. Owner test: confirm Owner Alert Email in Admin Settings, request one safe test alert, and verify receipt of “Shrang needs attention”. This follow-up records exact deployment evidence only; broader Gate9 remains OPEN. STOP; no next plan item.


## 2026-09-11 — G3-LYRIA-DIAG-01 safe Developer API failure diagnostics

Owner-directed bounded diagnostic package, supporting G3/G5 investigation; no Gate closure or root-cause conclusion. Baseline main `861b3cdc80bdbd61927a631e6e1b1d5d008ebab5`. Removed only the prior uncommitted investigation edit and verified a clean main before application work. Private worktree `/home/shrang/worktrees/g3-lyria-diagnostics`, branch `g3-lyria-diagnostics`, same starting commit, purpose only this package, shrang:shrang/0700. Evidence/recovery `/home/shrang/worktree-evidence/G3-LYRIA-DIAGNOSTICS`. Protected until deployment evidence is preserved and exact-path retirement is safe.

Previously the active Song/Bed Developer API parser received the response JSON, read first-candidate finishReason/finishMessage and prompt blockReason, but only logged a collapsed no-audio category. Separate reasons were returned transiently and discarded downstream on failure. Safety ratings, responseId/modelVersion and candidate/part structure were not retained. HTTP errors logged status without job correlation; successful-HTTP/no-audio failures omitted status. Usage stored latency and collapsed error code, not this diagnostic summary.

Adds existing structured-log event `LyriaProvider developer failure diagnostics` only for failed Developer API responses, invalid encoding and parser failure. Summary: job UUID, provider/API/model, bounded validated response/model IDs, HTTP status/elapsed time, separate prompt block reason and candidate finish reasons, safety category/probability/severity/blocked booleans, candidate/part counts and known part types, audio MIME presence and inline-data presence. At most 4 candidates, 32 parts per candidate, 16 ratings per list, with candidate/part truncation flags. Presence describes inspected parts, not successful audio validation. Unknown enums become UNRECOGNIZED. No arbitrary provider keys/values are copied.

finishMessage normalization retains only complete allowlisted content-free diagnostic sentences (maximum input 512 bytes); all other supplied prose becomes [redacted] with a redaction flag. This deliberately cannot preserve arbitrary deeper prose safely; more metadata does not guarantee Google explains OTHER. No guessed lyric/content cause, raw response, generated text, prompt, lyrics, email, media bytes/URLs or authentication fields are added to logs/database. IDs are bounded and syntax-filtered. This package adds no database metadata, schema or migration.

28 tests / 283 assertions PASS: new isolated LyriaFailureDiagnosticsTest plus existing LyriaProviderTest, GenerateSongJobValidationTest and GenerationBillingLifecycleTest. Central sentinel/SQLite :memory:, fake HTTP with stray-request prevention in new tests, no LIVE DB tests/provider calls. Candidate autoload source explicitly verified. Tests cover SAFETY/RECITATION/OTHER, independent prompt blocks, safe/unsafe finish messages, hostile payloads, bounded summaries, HTTP429/invalid audio, successful audio unchanged, logger failure non-interference and existing reserve/charge/release lifecycle. Initial harness failures (shared Composer class-map resolution and cumulative HTTP fakes) corrected before final passing run. Formatting/diff checks PASS.

Generation request, provider/model/mode, timeout, retries, safety controls, success/failure rules, billing and user wording unchanged. Logging failures cannot change provider outcomes. Alternate Vertex branches and transport-exception behavior unchanged. Deployment authorized by owner; no commit explicitly authorized, so package files remain uncommitted and HEAD unchanged. Deployment evidence follows below. Exact next owner test: submit one Farsi Song normally; if it fails, retain its Studio clip link and time for correlation of the new safe diagnostics. No automatic retry or next plan item.


Deployment verification: exact tested application files copied atomically (helper first), source hashes matched; helper autoload and PHP syntax PASS. Worker gracefully replaced PID 407554 with 857646, active/running; PHP-FPM active. Home/login HTTP200. Existing database/media backup checksums passed, baseline source and package manifest preserved privately. No FPM reload or config/route/view cache rebuild needed for this queue-only diagnostic change. Final HEAD remains `861b3cdc80bdbd61927a631e6e1b1d5d008ebab5`; exactly seven intended files modified/untracked, no commit. Diagnostic capability DEPLOYED / TECHNICALLY VERIFIED; real owner reproduction pending. Underlying Farsi cause remains unresolved. Worktree remains protected/dirty until explicit commit approval and safe retirement; no forced removal. STOP.


## 2026-09-14 — ADMIN-NOTES-01 simple private Admin Notes

Owner-selected Gate 8 scope addition, MISSING → IMPLEMENTED / FOCUSED TESTS PASS; no Gate closure or accepted Admin program reopening. Optional title, required plain text, Open/Done, timestamps; add/edit/Done/reopen/delete via one new Operations → Notes link and existing Admin layout/auth/audit/CSRF. Plain escaped content, 20 Open and 20 Done notes per independently paginated page, Shrang delete confirmation. One additive migration creates only admin_notes; no unrelated tables or business behavior changed.

29 focused isolated PHP tests / 273 assertions PASS (AdminNotesTest, AdminNavigationDashboardTest, AdminTableLayoutTest); 12 synthetic Chromium dialog checks PASS with network requests blocked. No LIVE database tests or production note writes. Existing verified backup/restore/media routine PASS at 2026-09-15 00:54:47 UTC; independent checksums PASS, manifest baseline dcde7dc4076c2e741b5a2f54a7bce14780dc3a9a. LIVE migration NOT RUN, deployment NOT DONE, explicit commit approval pending under AGENTS. Main clean at baseline. Master Record updated in the same candidate package.

Worktree /home/shrang/worktrees/admin-notes, branch admin-notes, baseline dcde7dc4076c2e741b5a2f54a7bce14780dc3a9a, purpose ADMIN-NOTES-01 only; shrang:shrang/0700, protected pending commit/deployment. Private evidence /home/shrang/worktree-evidence/ADMIN-NOTES-01. Retire only after successful closure and evidence preservation. Next: approved package commit, exact tested deployment, only notes migration once, required route/view freshness and bounded load verification. No next feature or unrelated service restart.


### ADMIN-NOTES-01 — owner-approved deployment complete (2026-09-15 UTC)

Exact prepared/tested package committed and deployed as `e37c682d5f34b1405b36279d56a4fd9117100bfb` from clean baseline `dcde7dc4076c2e741b5a2f54a7bce14780dc3a9a`; all source hashes match. Existing verified backup/database restore/media verification and independent checksums PASS; fresh enough for schema deployment. Only `2026_09_14_120000_create_admin_notes_table` ran, once. Six expected columns, one new table, one ledger increment, all unrelated table schema hashes unchanged.

Route/view caches rebuilt, PHP8.5-FPM gracefully reloaded, no worker or unrelated service restart. Non-Notes route contracts unchanged; the comparison pause concerned only two randomized internal names for existing unnamed routes. Brief maintenance ended 01:14:43 UTC. LIVE login200, guest Notes302. Authenticated deployed HTTP-kernel Notes request200 using an existing verified active Admin only in process-local memory, array session and read-only LIVE transaction; Operations → Notes appears exactly once, Add form/Open/Done sections loaded. No persistent session, test note or LIVE database test. Prior isolated evidence remains 29 tests/273 assertions, 12 Chromium checks PASS.

Master Record updated. Worktree clean and inactive, ignored dependencies/test caches/startup-warning log reviewed, evidence preserved privately, exact-path worktree removal completed without force. This follow-up is documentation only. Technical package complete; no owner browser acceptance or broader Gate closure invented. STOP; no next feature.


## 2026-09-15 — POSTHOG-WEB-01 prepared / build and focused checks PASS

Owner-selected Gate 9 web analytics integration, MISSING → IMPLEMENTED; no broader Gate closure. Official npm posthog-js1.433.3, Vite JS entry plus shared public/app/auth partial; existing CSS/page scripts and Admin layout protected. Stable internal ID before first pageview, logout/guest/user-switch reset, platform=web. Automatic pageviews/autocapture/heatmaps, client replay, surveys/flags/experiments readiness. Public project config HTTP200: autocapture allowed, replay OFF; owner asked to enable replay. No real event receipt yet, no deployment or commit; explicit commit approval required by AGENTS.

Privacy tested through actual intercepted event/flag/replay traffic, including decompressed full DOM/mutations: form/password/card/hidden/CSRF masking, sanitized acquisition/referrer/URL/link metadata, narrowly excluded token-bearing auth URLs, no network bodies/headers or console capture.11 JS tests,4 isolated PHP tests/20 assertions,19 Chromium checks PASS; build/PHP formatting/diff PASS; npm install audit0 vulnerabilities. Blocked analytics and missing SDK preserve existing interactions/logout. No LIVE DB tests, provider calls, schema or business-data writes, or real test events.

Worktree /home/shrang/worktrees/posthog-web, branch posthog-web, baseline c58e771154fe789f244ed0abcfbc1f01082c85b4, shrang:shrang/0700, protected pending approved commit/deployment. Private evidence /home/shrang/worktree-evidence/POSTHOG-WEB-01 preserves exact tested assets/hashes; existing verified DB/media checksums PASS. Master Record updated in same candidate. Next: approved exact package commit/deployment and safe LIVE pageview ingestion verification; stop, no Admin Analytics page.


### POSTHOG-WEB-01 — approved deployment complete (2026-09-15 UTC)

Owner explicitly approved the prepared package commit/deployment. Exact application commit `19df2e5cccfe37393556e0ab9c269c0edd7a02cc` fast-forwarded to LIVE/main from `c58e771154fe789f244ed0abcfbc1f01082c85b4`; no implementation edits. Node22 rebuild matched every previously tested asset hash. Assets published to Laravel public/build and actual public_html/build; public Vite build variables preserved in runtime environment. View cache refreshed and PHP8.5-FPM gracefully reloaded; worker and configuration cache unchanged. Home/login HTTP200, guest Admin Notes302; real LIVE login form visible with zero uncaught JavaScript errors. No migration or unrelated service restart. Prior focused evidence: 11 JS tests, 4 isolated PHP tests/20 assertions, 19 Chromium checks PASS. Existing verified DB/media backup evidence retained; no schema change.

Worktree `/home/shrang/worktrees/posthog-web`, branch `posthog-web`, starting commit `c58e771154fe789f244ed0abcfbc1f01082c85b4`, purpose POSTHOG-WEB-01 only: clean/inactive state and ignored dependencies/caches/startup warnings reviewed, evidence preserved privately under `/home/shrang/worktree-evidence/POSTHOG-WEB-01`, then retired with exact-path Git worktree removal without force. Technical deployment complete; dashboard label and owner browser acceptance not invented. STOP; no Admin Analytics page.

Real anonymous LIVE login `$pageview`, platform=web: PostHog HTTP200 and recognized success response. No credentials entered. Public project configuration rechecked: autocapture allowed, replay OFF; client heatmaps enabled, surveys/flags/experiments SDK-ready. Private dashboard “Waiting for events” label remains unverified; no dashboard authentication is available.


## 2026-09-15 — POSTHOG-SERVER-01 prepared

**MISSING → IMPLEMENTED / isolated focused checks PASS; deployment next.** Owner-selected bounded Gate 9 observational analytics package. Browser analytics EXISTS / OWNER-CONFIRMED WORKING / PROTECTED. No broader Gate closure or Admin Analytics page. The owner explicitly authorizes commit/deployment when tests pass and no migration is needed.

A dedicated provider observes Eloquent created/status/visibility transitions. It snapshots scalar properties and sends only after the outer database transaction commits; nested rollback discards callbacks. Generation success observes the existing durable-output/billing completion, failure the existing terminal lifecycle, starts the first running transition; payment completion observes committed paid order truth. Existing business services, queues, generation jobs, controllers and frontend implementation are unchanged. No analytics business table or migration.

Authoritative events: `account_created`; `song_generation_started`, `song_generation_succeeded`, `song_generation_failed`; `bed_generation_started`, `bed_generation_succeeded`, `bed_generation_failed`; `cover_generation_succeeded`, `cover_generation_failed`; `reel_generation_succeeded`, `reel_generation_failed`; `credit_purchase_completed`; `clip_published_public`. Publication means a persisted public visibility choice (including initially public clips); readiness, moderation and Discover eligibility are separate existing rules. Bulk query updates bypass Eloquent events; current terminal/fulfillment/publication paths were traced to the observed model transitions. No historical backfill. Orders fulfilled after account removal omit analytics when no authenticated internal user ID remains.

Uses the existing public Vite project token/host via cached Laravel analytics configuration and the official PostHog capture API; no new SDK dependency. Distinct ID is the same string internal user ID as the browser. `event_source=server`; current origin convention `platform=web`, with explicit allowlisted `android`/`ios` values supported for future mobile integrations. These are outcome counts, not browser click counts. No raw request platform header is trusted.

Safe properties where available: generation type, allowlisted provider/language, credits reserved/charged, success/failed result, generic terminal failure category, visibility; purchases include exact existing `amount_cents`, currency, purchased credits and package ID. Unreliable model/style/duration fields are omitted. No lyrics, prompts, creative direction, title, email, name, payment identifiers/card details, package free text, provider response/error bodies, private URLs or secrets. Capture has a property allowlist, no person profile updates, and disables server-IP geolocation. The public project ingestion key remains transport configuration only.

Duplicate protection: existing idempotent business transitions emit once; deterministic UUIDv5 from immutable account/job/order ID plus state, and persisted outcome timestamp, preserves PostHog’s full deduplication tuple (event/UUID/distinct ID/timestamp). Public visibility transitions also include persisted transition time, so later republishing can count separately. PostHog deduplication is eventual, not an exactly-once downstream delivery guarantee. [Official event deduplication reference](https://github.com/PostHog/posthog.com/blob/master/contents/docs/data/events.mdx).

Delivery is best-effort, 0.5-second connection/1-second total HTTP timeout, no network retry or analytics queue. All preparation, after-commit registration, resolution, transport, rejection and safe logging exceptions are contained. Analytics cannot roll back committed outcomes or throw into business actions; delivery can be lost during outages or process termination. No outbox or guaranteed recovery is claimed.

**34 focused isolated tests /234 assertions PASS**, including four durable-output success types, four terminal failure types, first starts/retries, existing lifecycle/output validation, duplicate webhooks/fulfillment, actual registration controller, publication, rollback/nested rollback, deterministic payload deduplication, private-field exclusion and outages preserving success/credits/purchase/registration/publication. All HTTP faked; no real providers/Stripe, LIVE DB tests or fake LIVE business records. PHP formatting and worker PHP8.3 syntax checks PASS. No frontend rebuild needed.

Private worktree `/home/shrang/worktrees/posthog-server`, branch `posthog-server`, baseline `7c31841360b4110164b6b4f7cc5447a794bb2afe`, purpose POSTHOG-SERVER-01 only; shrang:shrang/0700, protected until approved deployment and evidence preservation. Private evidence `/home/shrang/worktree-evidence/POSTHOG-SERVER-01`. Next: exact tested commit, cached configuration refresh, graceful queue adoption and PHP freshness, one harmless server verification capture via existing console bootstrap without business records, then final record and STOP.


### POSTHOG-SERVER-01 — deployed / real server ingestion verified

Owner-authorized exact tested application commit `59c856a5395416f64ac1307b36e45de2fdaf71c2` deployed from clean baseline `7c31841360b4110164b6b4f7cc5447a794bb2afe` on 2026-09-15 UTC. All source hashes match the tested manifest; no migration or frontend asset change. Config cache rebuilt and compared without exposing values: only analytics configuration/provider added. PHP8.5-FPM gracefully reloaded. Existing PHP8.3 queue worker gracefully adopted code via queue restart; PID 1471258 → 2109731, active with repository cwd verified. No forced interruption or unrelated service restart. LIVE home/login HTTP200 and account guest redirect302.

One harmless `server_analytics_verified` event accepted by PostHog using the deployed service, existing console bootstrap and worker PHP8.3 as shrang; stable verification identity with person-profile processing off, no business records or real provider/Stripe calls. Remote acceptance verified; private dashboard inspection is not claimed. Existing repeated Redis-module startup warnings were observed without affecting successful verification; no unrelated runtime cleanup undertaken. Worktree clean/inactive; ignored test evidence and startup logs inspected and archived privately, dependencies recognized, exact-path worktree removal completed without force. Master Record updated; final follow-up is documentation only. STOP; no Admin Analytics page.

Focused isolated tests: 34 PASS /234 assertions. All HTTP fake in tests; no LIVE database tests. Safe property allowlist and deterministic UUID plus persisted timestamp protect privacy and logical deduplication; analytics remains best-effort and non-blocking.


## 2026-09-15 — ADMIN-ANALYTICS-01 prepared; STOP before key/deployment

**MISSING → PREPARED / MOCKED ISOLATED TESTS PASS / NOT LIVE.** Owner-selected bounded Admin analytics addition; no broader Gate closure or reopening of the accepted Admin redesign program. Existing layout/styles are reused; the only navigation addition is Analytics under Operations. GET `/admin/analytics` uses existing auth/admin/audit middleware. Defaults to last 7 days, allows 30 days; invalid selections safely use 7. No Admin behavior or public frontend integration changes.

Read-only official PostHog Query API at `https://us.posthog.com/api/projects/609911/query/`, project ID **609911**. Five bounded HogQL aggregate queries cover current/previous outcomes and audience, language/platform counts, safe page groups, and ordered new-account funnel. No raw history is downloaded. Current and preceding comparison windows are UTC and non-overlapping; maximum lookback is 60 days for a 30-day comparison. Funnel is limited to new accounts in the selected period, then their first successful Song after signup, then a purchase after that Song, with all steps inside the same period. Unique users use PostHog person identity inside aggregation; no identifiers are returned to the page.

Cards: active users including visitors, new accounts, successful/failed Songs, all-generation success rate, completed purchases, gross USD purchase amount and purchased credits; previous-period values shown. Creation table includes Song/Bed starts/success/failure and Cover/Reel success/failure. Success rate excludes in-progress work and uses successes divided by successes plus failures across all four types; no completed outcomes shows a dash. Product counters require the authoritative `event_source=server` events, never browser clicks. Purchase amount uses integer cents throughout and is labelled gross USD, before refunds; analytics is not the financial ledger. Additional aggregates: public visibility publication count, successful Song/Bed languages ranked by count, active users per web/android/ios platform (zero defaults), web pageviews/visitors and top safe page groups. Future mobile events with the same platform convention appear automatically. Returning-user retention is left to PostHog; the page clearly labels active users instead of guessing returning status.

Personal query-key support is server-only via `POSTHOG_PERSONAL_API_KEY`, `POSTHOG_PROJECT_ID`, `POSTHOG_APP_HOST`; `.env.example` has an empty key placeholder only. No real Personal API Key requested, read, installed, logged or committed. The read-only key will later be installed directly into the protected server environment using a secure server-side secret/terminal path, never pasted into chat. Query credentials are never passed to Blade/JavaScript or cache contents/keys. Only the approved US application host receives authorization, redirects are disabled. Existing public ingestion-token configuration and analytics senders are unchanged.

Successful normalized aggregates use the existing application cache for 300 seconds, separately by project and period; no migration or new cache table. Query calls use 2-second connect /5-second total timeout each, no retries; a cold load makes at most five calls. Missing key, API rejection, timeout, malformed/incomplete data, private labels or cache failure produces only **“Analytics is temporarily unavailable.”** Exceptions/provider bodies are not logged or rendered. Other Admin pages do not query PostHog. Response validation allows only expected aggregate fields, known language/platform labels and page groups; URLs, query strings, titles, lyrics, prompts, personal names/emails, private media paths, payment details, raw errors and distinct IDs are not displayed. Open PostHog links to the project for deeper analysis/replay/heatmaps.

**44 focused isolated tests /358 assertions PASS:** mocked 7/30-day views, Admin-only access, cards/rate/integer money, language/mobile platform aggregates, ordered funnel rendering and bounded query structure, empty periods, timeout/401/403/429/500, missing key, unsafe host, raw/private response rejection, partial funnel rejection, cache TTL/isolation/failure and secret-free HTML/logging/cache. Existing Admin navigation/dashboard and Notes regression tests pass. All tests use APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, SQLite :memory:. No LIVE database tests, real PostHog project query, payments or providers. PHP formatting and diff checks PASS. Mocked responses do not prove live HogQL execution/project permissions; that bounded verification is reserved for the separately approved setup/deployment step. Official Query API and HogQL conversion definitions were reviewed: [Query API](https://github.com/PostHog/posthog.com/blob/master/contents/docs/product-analytics/surfaces/api.mdx), [HogQL conversions](https://github.com/PostHog/posthog/blob/master/posthog/hogql/functions/clickhouse/conversions.py).

Private worktree `/home/shrang/worktrees/admin-analytics`, branch `admin-analytics`, baseline `7f79f716b217962c300f296595f6f3b683ed9939`, purpose ADMIN-ANALYTICS-01 mocked preparation only; shrang:shrang/0700, protected pending owner-approved completion. Evidence `/home/shrang/worktree-evidence/ADMIN-ANALYTICS-01` preserves test summary and exact candidate hashes. LIVE/main remains clean at baseline. No commit, deployment, migration, service/cache refresh or LIVE secret installation. Next requires owner approval and secure installation of the Query—Read key directly on the server, then exact tested commit/deployment, necessary cache refresh and bounded authenticated LIVE query/page verification. STOP now.


### ADMIN-ANALYTICS-01 — owner-approved deployment complete

Exact tested package committed/deployed as `b658c6b8e1a449138b18d24eecde6ec28827a84f` from clean baseline `7f79f716b217962c300f296595f6f3b683ed9939` on 2026-09-15 UTC. All candidate source hashes matched; no implementation changes or full-suite rerun. Prior focused evidence remains **44 tests /358 assertions PASS**. No migration or frontend rebuild. Config/routes/views refreshed and PHP8.5-FPM gracefully reloaded; worker PID unchanged and no unrelated service restart. Home/login HTTP200; unauthenticated Analytics/Notes302.

LIVE PostHog Query API: **10/10 HTTP200** (five aggregate queries each for 7 and 30 days). Both service results contain real aggregate sections and traffic activity. Authoritative product-event aggregates currently return zero rows/counts; zeros are displayed truthfully, without fake business events. Authenticated deployed HTTP-kernel rendering using an existing verified active Admin in a process-local guard and read-only database transaction: both periods HTTP200, Operations → Analytics exactly once, all cards/activity/language/platform/publication/funnel/traffic sections present. No persistent session or business record created. Process-only missing-key check displayed the exact safe unavailable message while Dashboard and Notes remained HTTP200; LIVE key/config and PostHog project were not disrupted.

Secret-safety **PASS**: installed-key scan of tracked files, reachable Git history, diffs, both frontend asset roots, logs/evidence and rendered HTML. No key value/hash or raw query response saved in evidence, source or this record. Only expected private runtime .env/config contains the server-side key. Analytics remains aggregate/read-only/non-blocking; existing web/server analytics share the project and future Android/iOS platform convention.

Worktree `/home/shrang/worktrees/admin-analytics`, branch `admin-analytics`, starting commit `7f79f716b217962c300f296595f6f3b683ed9939`, purpose ADMIN-ANALYTICS-01: private shrang:shrang/0700 while active; clean/inactive state and ignored test caches/logs/dependencies reviewed, required evidence archived privately under `/home/shrang/worktree-evidence/ADMIN-ANALYTICS-01`, then exact-path Git worktree removal completed without force. Final documentation closure follows the deployed application commit; owner browser acceptance is not invented. STOP; no new analytics feature.


## 2026-09-15 — ADMIN-ANALYTICS-RESILIENCE-01

**ADMIN-ANALYTICS-RESILIENCE-01 (2026-09-15):** Owner-authorized bounded Gate 9 correction for the reproduced five-second timeout. Request timeout is now 15 seconds; connection timeout remains two seconds, authentication/redirect handling unchanged. Fresh aggregate cache remains 300 seconds, separately for project and 7/30-day period. Complete validated results are retained without a time-based expiry in the existing cache; failed live queries use this last success with an Admin-only delayed-refresh notice and last-success UTC timestamp. Failed/partial refreshes never overwrite the saved result. HTTP rejections and invalid query responses also fall back to previously validated data; invalid configuration remains refused. No raw error logging/output. Cache eviction, loss or unavailability can still leave no usable fallback. With no usable success, the safe unavailable message remains. Analytics failures remain contained; refresh still runs synchronously with bounded per-request waits, not a new background job. Queries, metrics/events, credentials, other Admin pages and business flows unchanged. **25 focused AdminAnalytics tests /226 assertions PASS on reconnection**, including an actual six-second loopback HTTP response, both periods, exact metrics, fallback beyond 24 hours/recovery, partial-response preservation, HTTP failure fallback/config refusal and secret-free output/logs. Mandatory isolated SQLite :memory: barrier retained; no real payment/provider calls or migrations. PHP formatting and diff checks pass. Prior diagnostic note is folded into this package, with no separate diagnostic commit. Private worktree `/home/shrang/worktrees/analytics-resilience`, branch `analytics-resilience`, start `7bf1b8a5fe015b0015dd20a656b7bf2b366af347`, purpose this package only; shrang:shrang/0700, protected through deployment verification. Existing backup/recovery protection unchanged; code rollback is the prior commit plus view/PHP freshness refresh. Deployment evidence follows.

### ADMIN-ANALYTICS-RESILIENCE-01 — resumed deployment; LIVE acceptance blocked (2026-09-15)

Resumed at baseline `7bf1b8a5fe015b0015dd20a656b7bf2b366af347`. Existing private candidate contained implementation, 25-test/220-assertion evidence and prepared documentation; no commit/deployment had occurred. Preserved candidate and diagnostic record. Corrected fallback expiry/failure exclusions to match current owner instruction; no metric/query/calculation changes. **25 focused Analytics tests /226 assertions PASS**, including six-second loopback transport, both periods and prolonged outage fallback. Initial rerun required a process-only synthetic application key; successful rerun disabled result-cache writes. Formatting/diff checks PASS.

Tested application committed and deployed as `24d6bbafdf0a7b7d721460cd35547596b38ab1ae`; deployed source hashes matched. View cache refreshed and PHP8.5-FPM gracefully reloaded. Configuration, credentials, queries, events, metrics, generation, payments/credits, users and providers unchanged; no migrations, business database writes or queue jobs. Home HTTP200.

**LIVE verification did not establish recovery.** Fresh deployed service calls for both 7/30 days returned no dashboard despite HTTP200 on the first aggregate query. One additional bounded 7-day diagnostic inspected only field types and exception location: three metric rows had integer counts but NULL in both summed numeric fields; the existing `number()` validator rejected these in `metric()`. No provider bodies, row values or exception messages were printed/saved. There is no usable prior successful fallback in the current cache. Authenticated deployed HTTP-kernel rendering returned HTTP200 for both periods, Operations → Analytics link exactly once and secret-free HTML, but both displayed the safe unavailable message. Verification used a read-only database transaction and process-local authentication/array sessions; no user/session records created.

**ADMIN-ANALYTICS-NULL-01 — Gate 9, OPEN / owner scope decision needed:** existing aggregate validation blocks current data. No numeric coercion, metric-definition or query change was attempted under the owner's protected calculation boundary. Timeout/fallback implementation is deployed; full LIVE restoration and package acceptance remain blocked. This records the finding only and does not start another task or close a Gate. STOP.

Private worktree `/home/shrang/worktrees/analytics-resilience`, branch `analytics-resilience`, start `7bf1b8a5fe015b0015dd20a656b7bf2b366af347`, remains protected for this incomplete verification package. Tested hashes, diagnostic preservation and focused evidence are archived under `/home/shrang/worktree-evidence/ADMIN-ANALYTICS-RESILIENCE-01`. Historical retained worktrees are untouched. This follow-up changes records only.

### ADMIN-ANALYTICS-SNAPSHOT-01 — background snapshots (2026-09-15)

Owner-authorized continuation of the existing Analytics resilience package and ADMIN-ANALYTICS-NULL-01, bounded Gate 9. Baseline `6eec4e9a7894843bb999e7b4b75c4da4951556be`; main and retained package worktree clean, no loose diagnostic note. A single small read-only 7-day summary using the unchanged private PostHog key confirmed HTTP200 and existing pageviews/visitors before implementation. No IDs or private row details printed.

Admin HTTP rendering now reads only the existing application's last-success cache for its period. It makes zero PostHog requests and dispatches no job. Snapshots hold the fully validated dashboard and successful UTC refresh timestamp, without time-based expiry. `analytics:refresh` refreshes 7 and 30 days independently; failed or partial refreshes preserve the prior success. The page always shows Last updated with the true successful timestamp, and adds the owner-approved delayed-refresh notice after a failed refresh. No snapshot means the safe unavailable state. Cache eviction/loss/unavailability remains an infrastructure limit, not a time-based expiry policy.

Existing Laravel scheduler: every five minutes, `withoutOverlapping(15)`, `runInBackground()` so unrelated scheduled tasks are not held up. An additional project-scoped 15-minute application-cache lock also covers manual invocations. Four named queries per period execute sequentially (previously five, ten across both views); eight maximum per normal cycle, one in flight. Each HTTP request has a 5-second connect and 50-second total deadline to allow remote queue/execution time. Normal `blocking` uses PostHog caching; no force mode or retries. Date windows are bounded to 7/30 days and their preceding comparisons, ending on a five-minute UTC boundary. Traffic query combines the existing audience and page-group aggregates; uniqueness, filters and funnel ordering remain unchanged. Query-level `coalesce(sumIf(...), 0)` corrects only USD purchase cents and purchased-credit sums. Counts/unique counts already produce zero; valid empty grouped arrays retain truthful empty/zero displays. PHP does not globally convert NULLs and still rejects malformed/incomplete/auth/API failures. Event names/capture, metric definitions, credentials and product functions unchanged.

Safe warning logs contain only fixed text and period_days; per-period failure timestamps are cached separately. No exception objects, messages, raw responses, credentials or personal rows saved. Existing OwnerFailureSignals has no Analytics incident category; no alert expansion or per-failure mail. No migrations, database tables, new daemon, queue jobs, real payment/provider calls or unrelated Admin changes.

**25 focused isolated Analytics tests /381 assertions PASS**: no-network rendering for both periods even after two days; exact unchanged values/funnel; successful replacement; failures preserve last success; dated notice/recovery; first-ever failure; zero/empty groups; HTTP401/403/429/500/timeouts, malformed/NULL/private/incomplete responses; independent period failures; shared lock and scheduler registration; cache/log failure containment. SQLite :memory: with SHRANG_TEST_ENVIRONMENT=isolated and synthetic process-only key. Formatting/diff checks pass. Official behavior checked against [PostHog Query API documentation](https://posthog.com/docs/api/queries).

Uses the retained private worktree `/home/shrang/worktrees/analytics-resilience`, branch `analytics-resilience`, original start `7bf1b8a5fe015b0015dd20a656b7bf2b366af347`, continued at `6eec4e9a7894843bb999e7b4b75c4da4951556be`, purpose this authorized Analytics completion only. Protected until deployment verification. Existing backup/media/PITR protection unchanged; code recovery is prior commit plus view/PHP freshness refresh. Tested evidence archived privately. Candidate ready for authorized commit/deploy and one manual bootstrap; LIVE verification follows. No Gate closure or new task.
