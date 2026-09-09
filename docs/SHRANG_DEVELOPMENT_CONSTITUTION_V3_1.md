# SHRANG

> **Current Gate status — 2026-09-09:** Gate 1 CLOSED WITH EVIDENCE; G1-03 OWNER ACCEPTED / DONE / PROTECTED; G1-07 OWNER-AMENDED / DEFERRED DURING ACTIVE DEVELOPMENT. See the final dated closure entry and requirement matrix below. Earlier snapshots remain historical. Gate 2 NOT STARTED.
## Development Constitution v3.1 — Owner Master Completion & Issue Tracking Plan

**Prepared:** 4 September 2026

**Active application:** Laravel

**Repository:** `/home/shrang/laravel-app`

**Status:** Current canonical completion authority upon the atomic Gate 0D adoption commit, authorized by Ajmal on 5 September 2026. v3.0 is the unchanged historical predecessor; V3_1_DRAFT remains unchanged owner input, not canonical.

Product: **active/finalizing product**. Gate 0: **CLOSED WITH EVIDENCE** upon this commit; Gates 1–9: **OPEN**; final owner acceptance: **NOT RECORDED**.

---

## 1. Why this document exists

Shrang was repeatedly described as nearly complete because important work inside several gates had been finished. The original Constitution, however, requires each Gate to close only when all required conditions are satisfied with evidence. Later real-user testing also found defects after a Final-QA closure had already been recorded.

This v3.1 owner master restores strict gate discipline and adds permanent issue tracking. It does **not** discard completed work. It protects completed work, identifies what is still genuinely unfinished, and defines one binding execution order so work cannot jump randomly between Gates. The main document itself must stay current as new issues are discovered.

### Core correction

- 'Largely hardened', 'major cleanup completed', 'treat as working', and similar phrases are not Gate closure statuses.
- A Gate is either **OPEN** or **CLOSED WITH EVIDENCE**.
- A required item may be removed from the current release only by an explicit **OWNER-AMENDED** decision.
- **POSTPONED** by itself does not satisfy a required Gate item unless the owner explicitly amends that requirement out of the current release.
- A previous QA/closure record remains historical evidence, but newer owner-discovered defects supersede any claim that final acceptance has already been reached.
- Every newly discovered unfinished issue must receive a persistent ID and be added to this main document and to the appropriate living register(s).
- A Gate cannot close while a required issue ID assigned to that Gate remains OPEN, unless Ajmal explicitly OWNER-AMENDS that requirement.

## 2. Authority and source of truth

1. Ajmal's explicit current owner decision.
2. Current verified LIVE evidence.
3. Current Laravel code, migrations, schema, routes and runtime behavior.
4. Committed Git history.
5. The current repository canonical Constitution and current living registers; after adoption, this v3.1 owner master becomes the canonical completion authority.
6. Development Constitution v1.0 requirements, except where a newer explicit owner amendment changes them.
7. v2.2 incident/handover material as historical evidence and safety guidance, not as proof that a Gate is closed.
8. Historical WordPress materials are context only.

## 3. Non-negotiable working rules

- **Existing-first:** inspect current routes/controllers/models/services/schema/views/tests before proposing changes.
- **Working means protect:** do not rebuild a working feature because a cleaner design is possible.
- **One current package:** only one gate/package may be active at a time.
- **No jumping:** a newly discovered non-critical issue is logged under its correct Gate and waits for that Gate's turn.
- **Main document stays current:** every newly discovered issue must be added to the canonical main completion document, not left only in chat, an audit, or a register.
- **Persistent issue IDs:** each issue must carry Gate, priority, status, evidence/source, required action, owner decision if needed, and closure evidence/commit.
- **Emergency exception only:** active data loss, privacy leak, security exploit, customer-money loss, or material outage may interrupt the current Gate. After the emergency closes, return to the interrupted Gate.
- **Read-only before write:** every new package starts with evidence inspection.
- **Owner-visible approval:** explain WHAT, WHERE, WHY, EFFECT and protected behavior before visible changes.
- **Dangerous LIVE actions:** backup/recovery gate first; exact target only; no inference.
- **Test safety:** no test may touch LIVE MySQL; `SHRANG_TEST_ENVIRONMENT=isolated` and SQLite `:memory:` are mandatory; MySQL and `shrang_staging` are denied. Never clear production config cache as a testing shortcut.
- **No broad cleanup:** media/data deletion begins with dry-run and bounded batches.
- **No `git add .` / `git add -A`:** stage explicit files only.
- **No 'finished/ready' claim:** do not call Shrang complete until all Gates are closed or owner-amended with evidence and final owner acceptance is recorded.

## 4. Before/after every Codex prompt

### Before the prompt — required plain-language briefing
1. Current Gate and package.
2. What we are checking, fixing, improving, adding, creating or editing.
3. Why it is needed.
4. What must not change.
5. Which canonical v3.1 persistent requirement authorizes it, with environment/isolation and side-effect boundary.
6. Stop conditions.

### After the result — required plain-language report
1. What actually happened.
2. What changed and what did not.
3. Tests/evidence and side effects.
4. Whether the issue/package is closed.
5. Current Gate status.
6. Exact next step — no jumping.

## 5. Gate closure rule

A Gate may be marked CLOSED only when every original and current approved requirement is one of:
- **DONE / PROTECTED** — implemented, tested, accepted where required, and evidenced.
- **OWNER-AMENDED** — Ajmal explicitly changed or removed the requirement for the current release.

A Gate stays OPEN when an original required item is merely incomplete, unproven, or only POSTPONED without an explicit release-scope amendment.

Closure also requires the canonical main document and applicable living registers to be updated and committed. No required OPEN issue ID may remain hidden outside the main document.

## 6. Current truthful Gate status

### Gate 0 — Source of Truth and State
**Status:** CLOSED WITH EVIDENCE upon this atomic Gate 0D commit.

G0-01 through G0-04 are DONE / PROTECTED with the closure packet in section 17. The owner-confirmed Gate 0C baseline is recorded with inspection-date limits and unknowns preserved; no LIVE inspection is repeated here.

### Gate 1 — Security and Production Safety
**Status:** OPEN — major completed protections preserved; new factual gaps verified

**Current truth:** HTTPS, verification, private media, active-account enforcement and several runtime safeguards are working. Gate 0C verified missing login throttling, incomplete Google provider identity/safe-linking policy, secure-cookie/trusted-proxy gaps, a runtime ownership mismatch, and the `lyrics_public` publication/privacy issue subsequently verified by G1-RO-01 and fixed under G1-09 in G1-FIX-01 (section 18). G1-10 replacement-email verification is DONE / PROTECTED under G1-FIX-04 (section 21); G1-11 password-reset account enumeration is DONE / PROTECTED under G1-FIX-05 (section 22). G1-FIX-02 implements password-login throttling and proves account-status regressions (section 19); G1-FIX-03 closes remaining Google endpoint throttling with isolated state/auth regression evidence, making G1-01 DONE / PROTECTED (section 20).

**To close:** Resolve the verified account/runtime/security gaps, prove account-deletion related-record semantics, and complete the privacy/security acceptance matrix without reopening completed Admin work.

### Gate 2 — Payments, Credits, and Cost Control
**Status:** OPEN — major finance protections preserved; cost control not yet truthful

**Current truth:** Credit lifecycle, refunds/disputes, packages, full refund, purchase snapshots and idempotency are substantially complete. Gate 0C verified that all 273 AI usage rows lack provider cost, so the current $50 daily spend cap resolves recorded spend to zero and does not yet protect actual provider spend. Provider quota/capacity/concurrency and payment monitoring also remain incomplete.

**To close:** Make provider cost/cap/quota/capacity controls truthful and effective, reconcile payment paths/monitoring, and complete the all-paid-path lifecycle matrix.

### Gate 3 — Queue, Job, and Stale-State Reliability
**Status:** OPEN — high priority

**Current truth:** Gate 0C verified exactly 3 pending Song jobs and 3 processing Clips at the time of inspection. Their HTTP-500 attribution remains UNKNOWN. The existing stale monitor runs every five minutes but only reports/logs; it does not reconcile jobs/Clips, release reservations, use Redis state, batch records, or prove scalability.

**To close:** Implement/prove bounded Redis-aware automatic reconciliation at scale, resolve typed Retry by implementation or explicit owner amendment, define failed-job/cancellation policy, and add actionable monitoring.

### Gate 4 — Media Privacy, Storage, and Cleanup
**Status:** OPEN — factual cleanup inconsistencies verified

**Current truth:** Private delivery and durable-output foundations are strong, but Gate 0C found 3 database media rows missing files, 24 managed files without rows, 1 privacy/storage mismatch, `media_temp` owned root:root mode 0700 while runtime is shrang:shrang, and `public/storage` still targeting a historical staging path. Retention and object-storage/CDN policy also remain unresolved.

**To close:** Dry-run first, then reconcile orphan/missing/privacy/storage issues, correct runtime mappings/ownership safely, prove account-deletion media behavior, define retention, and complete bounded cleanup with rollback evidence.

### Gate 5 — Core Product Flow Completion
**Status:** OPEN - owner corrections active

**Current truth:** Core flow works broadly, but owner testing found real Create/regeneration UX/runtime defects. Correction 1A is deployed but still needs final acceptance; previous audio version selection is not started.

**To close:** Finish owner corrections, then close the full end-to-end user-state matrix with real owner acceptance.

### Gate 6 — Public Safety and Moderation
**Status:** OPEN — moderation workflow implemented/protected; policy closure incomplete

**Current truth:** Reporting, moderation queue, duplicate protection, throttling, hide/restore and audit are implemented and protected. The original audited-delete requirement needs implementation or explicit owner amendment. Blocked-content/public-publishing policy needs proof. Prompt-abuse/banned-word filtering is a PENDING OWNER DECISION unless the governing source proves it is an original release requirement.

**To close:** Resolve the delete-policy requirement, verify blocked/public publishing behavior, and record any prompt-abuse scope decision explicitly.

### Gate 7 — Language, Pashto Quality, RTL and App Translation
**Status:** OPEN — major unfinished domain

**Current truth:** Translation resources exist, but Gate 0C verified that the public selector exposes Urdu, Arabic and Hindi even though those interface selections fall back to English. Many strings remain hard-coded, transactional emails are English-only, and full RTL acceptance is absent. Pashto/Dari Afghanistan/Farsi Iran generation separation and the pronunciation foundation are protected.

**To close:** Complete localization architecture/string extraction, choose launch locales, remove or complete unsupported selectors, localize transactional emails, complete RTL/email/overlay acceptance, reconcile legacy locale codes, and continue Pashto quality under the owner-approved provenance rule.

### Gate 8 — Product Completion Features
**Status:** OPEN / scope decisions required

**Current truth:** Some items exist, some are intentionally postponed. Provider outage/status notices and generation receipts remain unclosed; several future features need explicit current-release amendments.

**To close:** Complete required current-scope items and formally owner-amend/postpone non-blocking expansions.

### Gate 9 — Tests, QA, SEO and Launch Operations
**Status:** OPEN — must be last

**Current truth:** Test isolation, backup/PITR, HTTPS, workers and scheduler are strong foundations. Gate 0C verified that actionable worker/Redis/provider/payment/storage/database/scheduler alarms are mostly absent, no complete deployment/rollback runbook exists, browser interaction coverage is incomplete, and SEO/privacy publication gaps remain for final review.

**To close:** After Gates 0-8 close, achieve zero required test failures, browser/runtime coverage, dedicated SEO/publication audit, responsive/RTL acceptance, operational alarms, deployment/rollback closure, backup decision, localized email acceptance, and final owner product acceptance.

## 7. Admin Improvement status

The Admin Improvement roadmap is a separate sub-program. In the current chat it was later implemented, tested and owner-accepted through ADMIN-FINAL. It is therefore **COMPLETE / OWNER ACCEPTED / DONE / PROTECTED** as an Admin program.

That Admin closure does **not** automatically close Product Gates 1-9. If a later product Gate discovers a real regression in Admin, reopen only the affected bounded package.

## 8. Strict execution order — binding

### Step 0 — Finish Gate 0 baseline synchronization and closure
Gate 0D adopts canonical v3.1 and closes Gate 0 with evidence in this commit. No application work is part of this package.

### Step T — Transition: finish already-deployed Correction 1A owner acceptance
Correction 1A acceptance remains required under G5-02; no acceptance is invented. Ajmal’s Gate 0D instruction explicitly selects Gate 1 read-only verification as the next package due to potential privacy exposure, superseding Step T as the immediate next action only. Correction 1B remains NOT STARTED under G5-03.

### Step 1 — Close Gate 1 - Security/account/runtime safety
Finish every Gate-1 item or record explicit owner amendment.

### Step 2 — Close Gate 2 - Payments/credits/provider cost controls
Protect completed finance work; finish cost/quota/capacity and paid-path evidence.

### Step 3 — Close Gate 3 - Queue/job/stale reliability
Automatic recovery and monitoring must work at scale; resolve typed Retry requirement.

### Step 4 — Close Gate 4 - Media lifecycle/cleanup
Dry-run first; no broad deletion; settle retention before deleting retired audio.

### Step 5 — Close Gate 5 - Core user flow
Resume Correction 1B and remaining owner-flow states; finish owner acceptance matrix.

### Step 6 — Close Gate 6 - Public safety/moderation
Resolve audited-delete policy, blocked/public publishing proof, and any explicitly approved prompt-abuse requirement.

### Step 7 — Close Gate 7 - Localization/Pashto/RTL
Full app translation/localization and RTL matrix. This is a required completion domain, not optional polish.

### Step 8 — Close Gate 8 - Current-release completion scope
Finish outage/status + receipt; explicitly owner-amend/postpone non-blocking expansion items.

### Step 9 — Close Gate 9 - Tests/SEO/launch
Zero-failure regression, browser/mobile, SEO, launch/rollback, monitoring, backup, final emails.

### Step F — Final owner product acceptance
Only after all prior rows are closed with evidence. No 'ready' language before this point.

### No-jump rule for new owner findings

Ajmal may continue using the app as a real user. New findings are logged immediately, but they do not automatically become the next coding task. Each finding receives a Gate ID and waits for the current Gate to finish unless it qualifies for the emergency exception.

## 9. Master Remaining Work Register

Draft-derived action proposals (including future-feature scope and provenance policy) are not owner decisions; the preserved requirement and explicit PENDING owner-decision field control.

Source keys: S0: v3.0, 2026-09-04; S1: owner Gate 0C record, 2026-09-04; S2: Gate 0D owner instruction, 2026-09-05. S1 is owner-supplied prior inspection evidence, not a new Gate 0D LIVE audit. Original v3.0 requirement text is retained verbatim in the action column; G0 adoption/baseline wording and G3-07 count wording are historical requirements whose current disposition is explicit in the adjacent evidence column. All other Gate requirements remain OPEN/VERIFY. Priority is conservative triage, not a new owner scope decision. Maintenance status does not amend any required Gate item.

| ID | Gate | Priority | Status | Factual problem / evidence detail | Required action / preserved requirement | Source | Owner decision | Closure evidence / commit |
|---|---:|---|---|---|---|---|---|---|
| G0-01 | 0 | Critical | DONE / PROTECTED | 2026-09-04 superseding entries at 157274047e906ab4b892390eb273da5762834e2d preserve the earlier QA evidence and supersede readiness; reaffirmed by this packet. | Supersede premature Gate/Final-QA conclusions append-only. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | This atomic Gate 0D commit; see closure packet |
| G0-02 | 0 | High | DONE / PROTECTED | Canonical v3.1, GOVERNANCE_INDEX and AGENTS adopted in this atomic Gate 0D commit; v3.0 and both drafts preserved. | Adopt this corrected canonical v3 and update governance authority references. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | This atomic Gate 0D commit; see closure packet |
| G0-03 | 0 | High | DONE / PROTECTED | Owner confirms Gate 0C factual LIVE baseline COMPLETE; September 4 owner draft sections 6, 9 and 15 preserve findings and unknowns. Starting Git baseline rechecked in Gate 0D; no new LIVE inspection. | Separately verify a current factual baseline: HEAD, schema/counts, settings, provider registry, services, and open corrections. Governance adoption does not authorize LIVE reads. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | This atomic Gate 0D commit; see closure packet |
| G0-04 | 0 | High | DONE / PROTECTED | All 75 v3.0 requirements retain original IDs/text; all draft rows mapped; all 92 final persistent IDs have main-document and register records. Original v1.0 Gate requirements at f32c217 checked against retained Gate requirements/protected scope. | Produce complete v1.0-to-v3 requirement traceability across all living registers. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | This atomic Gate 0D commit; see closure packet |
| G1-01 | 1 | Critical | DONE / PROTECTED | Password throttling/account-session regressions proved in G1-FIX-02; remaining Google redirect/callback throttling and Socialite state regressions proved in G1-FIX-03 (section 20). | Prove login throttling and active/banned enforcement across password login, Google login, and active sessions. | S0 + S1 + S2 + G1-RO-01 + owner G1-FIX-02/03, 2026-09-05 | No requirement amendment; G1-02 linking remains separate and OPEN | This atomic G1-FIX-03 commit plus G1-FIX-02 at 2e542ddeec619e5708f192a0e1b58159dd2d745b; section 20 |
| G1-02 | 1 | High | OPEN — DEPLOYED / TECHNICALLY VERIFIED / OWNER BROWSER ACCEPTANCE REQUIRED | Subject identity, safe linking and legacy Shrang email-code correction deployed; owner real-browser acceptance outstanding. | Preserve safe subject identity and finish owner acceptance under the approved current-email proof policy. | Owner G1-02 legacy correction package, 2026-09-07 | Shrang-originated email code required for unlinked legacy collision; never email-only linking | Correction 3d991050c01392c4bcf16877ceaab7bff209f212; focused 24 / 263, regression 133 / 1829 PASS; section 28; owner closure NOT RECORDED |
| G1-03 | 1 | Critical | OPEN | Complete account deletion semantics, including physical media and privacy-safe handling of related records/evidence. | Complete account-deletion semantics, physical media cleanup, and privacy-safe retention of financial/audit evidence. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |
| G1-04 | 1 | High | OPEN | Formalize Laravel runtime ownership/permission deployment standard and verify request/worker write paths under real runtime identities. Gate 0C media_temp runtime mismatch is also tracked in G4-11; earlier bounded ownership repairs remain protected. | Formalize Laravel request/worker runtime identities, ownership/permissions, and every required write path. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G1-05 | 1 | High | OPEN | Secure-session cookie is not explicitly true and no dedicated TrustProxies configuration was found; verify production proxy/cookie safety. | Prove secure-cookie, trusted-proxy, HTTPS, and session/cookie runtime configuration. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G1-06 | 1 | High | OPEN | Verify safety of any currently enabled upload path (type/MIME/size/storage/authorization/moderation); keep unapproved audio/browser recording disabled. | Classify every enabled upload path for type, MIME, size, storage, authorization, moderation, and failure safety. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G1-07 | 1 | High | OPEN | Review server access hardening after repeated failed root SSH login attempts: root policy, key-based access, firewall/cPHulk/fail2ban-equivalent controls, logging. Fail2ban unit is installed/enabled but inactive; effective SSH/root/password policy remains UNKNOWN pending separately authorized server inspection. | Record operational server-access evidence—root policy, key access, firewall/cPHulk/fail2ban-equivalent controls, and logging—without assuming present configuration. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G1-08 | 1 | High | OPEN | Original requirement remains unclosed; no later closure evidence is recorded. | Re-prove production debug disabled, sanitized error/log handling, secret non-disclosure, active webhook enforcement, private-storage policy, and upload-safety requirements before Gate closure; preserve already completed safeguards rather than rebuilding them. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |
| G1-09 | 1 | Critical | DONE / PROTECTED | Historical VERIFY at Gate 0D; G1-RO-01 established VERIFIED DEFECT in Player lyrics, social descriptions and public lyric-derived title fallbacks. G1-FIX-01 gates public publication on lyrics_public while preserving explicit titles and owner fallback. No evidence of a particular user viewing hidden lyrics. | Verify the recorded finding and resolve safely in its assigned Gate; supply closure evidence before closure. | S0 + S1 + S2 + G1-RO-01 + owner-authorized G1-FIX-01, 2026-09-05 | No amendment required | Atomic G1-FIX-01 commit; section 18; PublicLyricsPrivacyTest: 8 tests / 92 assertions; selected regression: 33 tests / 253 assertions |
| G1-10 | 1 | High | DONE / PROTECTED | G1-FIX-04 clears verification on a stored profile-email change and requests verification for the new address when enabled; old-address links cannot verify the replacement. | Safely invalidate/re-establish email verification when email changes, preserve existing auth/account protections, and prove verification belongs to the current address. | G1-RO-01 + G1-02 read-only audit + owner G1-FIX-04, 2026-09-05 | No verification-policy amendment; case-only stored changes conservatively reverify | This atomic G1-FIX-04 commit; section 21, 9 focused tests / 92 assertions; selected regression 55 / 898 |
| G1-11 | 1 | High | DONE / PROTECTED | G1-FIX-05 returns one account-neutral public success response for reset requests, including missing accounts and broker throttling, while retaining real reset delivery and token behavior. | Return a generic public response regardless of account existence while preserving real password-reset delivery for valid accounts, throttling, logging safety and isolated regression coverage. | G1-02 read-only audit + G1-FIX-04 intake + owner G1-FIX-05, 2026-09-05 | No recovery-policy amendment; Google safe linking remains separate | This atomic G1-FIX-05 commit; section 22; focused 8 tests / 115 assertions, selected regression 63 / 1013 |
| G1-12 | 1 | High | OPEN — DEPLOYED / TECHNICALLY VERIFIED / OWNER BROWSER ACCEPTANCE REQUIRED | Legacy Google Login confirmation and single-message correction deployed; owner legacy-account browser acceptance outstanding. | Preserve safe subject identity and finish owner acceptance under the approved current-email proof policy. | Owner G1-02 legacy correction package, 2026-09-07 | Shrang-originated email code required for unlinked legacy collision; never email-only linking | Correction 3d991050c01392c4bcf16877ceaab7bff209f212; focused 24 / 263, regression 133 / 1829 PASS; section 28; owner closure NOT RECORDED |
| G1-13 | 1 | High | DONE / PROTECTED — DEPLOYED / TECHNICALLY VERIFIED | REGRESSION: G1-09 disabled the established first-line title fallback for hidden lyrics. | Restore one title rule independent of lyrics_public; protect lyric body/excerpt/description privacy. | Owner title-regression report and approval, 2026-09-08 | Explicit title, else first lyric line, else neutral fallback; core behavior requires explicit approval before side-effect changes | 9202c5f78a2d84944d6f606be7a887b49c4eeb81; 9 / 151 focused, 134 / 1888 combined PASS; FPM/HTTPS verified; browser acceptance pending |
| TMP-CAPACITY-01 | 1 (G1-02 blocker); 9 monitoring | High | Infrastructure/recovery DONE / PROTECTED; monitoring OPEN | Small /tmp filesystem exhausted by accumulated development/test artifacts; 2026-09-07 bounded recovery reclaimed 1,089,687,552 bytes. | Use /home/shrang/worktrees/<package-id>; no future Shrang Git worktrees under /tmp; preserve evidence and retire only after merge/deployment/closure; exact tmpfiles protections; validate capacity alert delivery/cadence under G9-07/G9-11. | Owner-authorized audit and implementation, 2026-09-07 | Exact bounded policy/recovery and governance commit authorized; no deployment | Section 23 and Operations/Test Evidence entries; this atomic governance commit; monitoring closure NOT RECORDED |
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

## 10. Permanent Issue Tracking Protocol

This main document is the owner-readable master work list. It must be updated continuously as development discovers new unfinished work.

### Required rule for every new issue
Every issue discovered by owner testing, Codex audit, automated tests, logs, LIVE baseline, security review, payment review, queue review, media audit, localization review, SEO review or launch review must be recorded with:

- Persistent issue ID.
- Gate.
- Priority.
- Status: OPEN / VERIFY / DONE / PROTECTED / OWNER DECISION / OWNER-AMENDED.
- Exact factual problem.
- Evidence/source and date.
- Required action.
- Dependencies and what must not change.
- Closure evidence and commit when finished.

### Two-place recording rule
The issue must be recorded in:
1. this canonical main Constitution/completion document; and
2. the appropriate living register(s).

An issue is not considered safely tracked if it exists only in chat history, a pasted audit, Codex transcript, or one register.

### No-jump handling
New issues are recorded immediately, but are worked only when their Gate is active unless they meet the emergency exception.

### Gate closure check
Before any Gate closes, Codex/assistant must search this main document and the living registers for every OPEN/VERIFY issue ID assigned to that Gate. The Gate cannot close while a required issue remains OPEN unless Ajmal explicitly OWNER-AMENDS the requirement.

## 11. Gate 7 localization / translation package — required detail

This domain is explicitly unfinished and must not be treated as visual polish.

### Localization architecture
- Move user-facing hard-coded strings into one Laravel translation structure instead of continuing page-by-page English text.
- Locale preference must persist safely and must remain separate from content-generation language.
- Do not expose an interface locale until its translation is complete enough for the current release.
- English remains the canonical source text for translation review unless Ajmal decides otherwise.

### Required public-app surfaces
- Home / Discover / How It Works / Pricing / FAQ / Support.
- Create entry, Song form, Bed Music form and all credit/error dialogs.
- Studio, regeneration, asset cards, notices, failures, stale states and download/share guidance.
- My Clips / media library.
- Public Player / share metadata where user-facing copy is localized.
- Credits / packages / checkout-facing Shrang copy.
- Account, Login, Register, Verification, Forgot/Reset Password.
- Transactional emails.
- Validation errors and system notices.
- Terms / Privacy translation policy must be explicitly decided before exposing localized legal-page links.

### RTL and language correctness
- Interface locale and generation language remain separate.
- Pashto, Dari Afghanistan and Farsi Iran remain distinct.
- RTL must be tested across Create, Studio, My Clips, Player, Discover, emails, dialogs/notices, Admin content/messages and reel overlays.
- Reel overlays must use proper shaping/rendering for Pashto/Dari/Urdu; do not rely on broken direct FFmpeg text rendering.
- Urdu/Arabic/Hindi full interface launch is not approved by this document. Gate 0C found exposed choices falling back to English; G7-02/G7-03/G7-09 require an owner locale decision and completion or removal of unsupported choices. Do not mistake policy intent for currently disabled selectors.

### Pashto quality
- Continue pronunciation/dictionary refinement as a controlled Gate-7 package.
- Record the owner-approved rule for provenance/dialect/native review. If the older provenance requirement is intentionally simplified, record that as OWNER-AMENDED rather than silently treating it as completed.

## 12. Maintenance / non-blocking backlog

- **M-01 — Historical 10 unpaid/expired Pending payment rows:** Historical cleanup only; Stripe proved no money received. Do not treat as customer-money blocker.
- **M-02 — Historical sensitive logs/provider-response retention:** Unsafe new writes were prevented; historical cleanup/retention architecture remains a separate bounded maintenance package.
- **M-03 — Partial refunds:** Postponed until explicit proportional-credit policy exists.
- **M-04 — Off-server backup layer:** Separate owner decision; local verified backup/PITR is protected.
- **M-05 — Provider-preview maturity / future provider modes:** Do not expand without owner approval and provider registry evidence.
- **M-06 — Ongoing Pashto pronunciation refinement:** Continue after Gate-7 structural localization/RTL work; not a substitute for translation closure.

## 13. Required current-release owner decisions

These decisions must be recorded when their Gate is active; they must not be guessed:

1. Final interface launch locales (for example: English + Pashto only, or English + Pashto + Dari).
2. Whether original typed Admin Retry is required for this release or the Gate-3 requirement is OWNER-AMENDED to truthful 'Retry unavailable'.
3. Whether moderation hard-delete is required or the current release is explicitly hide/restore-only.
4. Final retention periods for retired audio/media, logs, provider metadata and account deletion.
5. Whether off-server backup is required for this release or explicitly deferred.
6. Which Gate-8 expansions are formally outside the current release.
7. Whether a separate Reel-thumbnail feature is required for the current release.
8. Object-storage/CDN scale strategy for the current release.
9. Whether prompt-abuse/banned-word filtering is a current-release requirement.

## 14. Gate closure packet — required evidence

Before closing any Gate, produce one closure packet containing:

- Requirement-by-requirement table: DONE / OWNER-AMENDED / still OPEN.
- Exact files/areas changed.
- Test counts and isolation proof.
- Real owner/browser acceptance where user-facing.
- Performance/query evidence where scale matters.
- Migration YES/NO and backup evidence for risky LIVE writes.
- Provider/payment/credit/media/data side effects expected vs actual.
- LIVE health and exact final HEAD.
- Updated living registers and closure commit.

## 15. Current transition state after Gate 0C

- Repository canonical v3.0 was adopted in governance commit `157274047e906ab4b892390eb273da5762834e2d`.
- Gate 0C read-only factual LIVE baseline is COMPLETE.
- Gate 0 is CLOSED WITH EVIDENCE by this atomic Gate 0D commit; G0-01 through G0-04 are DONE / PROTECTED.
- Gates 1–9 remain OPEN.
- Admin Improvement remains COMPLETE / OWNER ACCEPTED / DONE / PROTECTED.
- Final Product QA from the earlier period remains historical evidence but is superseded as current readiness status.
- Final Product Owner Acceptance is NOT RECORDED.
- Exactly 3 pending Song jobs + 3 processing Clips existed at Gate 0C inspection; their HTTP-500 attribution remains UNKNOWN.
- Current stale monitor reports/logs only and does not automatically reconcile.
- All 273 AI usage rows lacked provider cost at Gate 0C inspection; recorded spend cap effectiveness is therefore OPEN.
- Current media audit found 3 missing files, 24 orphan managed files, and 1 privacy/storage mismatch.
- Gate 1 contains a high-priority VERIFY item for possible `lyrics_public` publication/privacy behavior.
- Correction 1A is deployed but still requires owner browser acceptance of the exact current correction boundary.
- Correction 1B remains NOT STARTED and belongs to Gate 5.
- Every future newly discovered issue must be added to this main document and the appropriate living register(s).

## 16. Adoption rule

Ajmal’s 5 September 2026 Gate 0D instruction authorizes preservation-corrected v3.1 adoption and one atomic governance commit. That commit adopts this file with the index, AGENTS and six synchronized registers. v3.0 and V3_1_DRAFT remain unchanged historical predecessor and owner input respectively. No product-scope owner amendment or final acceptance is inferred.

After adoption, no assistant/Codex session may declare a Gate or the product complete based only on phrases such as 'working', 'major cleanup done', 'tests mostly pass', or 'owner QA looked good'. Closure requires the evidence defined here.

---

### Source basis

- Shrang Development Constitution v1.0 — Finalization Governance.
- Shrang Development Constitution v2.2 — incident/handover governance and safety rules.
- Shrang Admin Improvement Sub-Constitution v1.0-v1.3.
- September 2026 gate-status reconciliation audit supplied by Ajmal.
- Current September 2026 owner-testing conversation and Codex evidence, including the Create 500/runtime permission defect, credit-dialog interaction regression, stale job artifacts, completed Admin/finance/moderation work, and Final-QA findings.
- Gate 0C read-only factual LIVE baseline dated 4 September 2026, including queue/stale, provider cost, media consistency, runtime ownership, localization, privacy-publication and monitoring findings.
## 17. Gate 0D preservation and closure packet — 2026-09-05

Starting baseline: branch `main`, HEAD `157274047e906ab4b892390eb273da5762834e2d`; only expected untracked V3_1_DRAFT, no application/unrelated changes. This packet records prior owner-supplied Gate 0C evidence, not new runtime/database observations. No fresh schema/count/settings/service values beyond the supplied record are invented.

Historical v3.0 and owner v3.1 draft remain byte-for-byte unchanged. Detailed preservation audit and complete draft-to-canonical ID crosswalk: [Gate 0D audit](GATE_0D_V3_1_PRESERVATION_AUDIT.md).

- **G0-01: DONE / PROTECTED** — 2026-09-04 superseding entries at 157274047e906ab4b892390eb273da5762834e2d preserve the earlier QA evidence and supersede readiness; reaffirmed by this packet.
- **G0-02: DONE / PROTECTED** — Canonical v3.1, GOVERNANCE_INDEX and AGENTS adopted in this atomic Gate 0D commit; v3.0 and both drafts preserved.
- **G0-03: DONE / PROTECTED** — Owner confirms Gate 0C factual LIVE baseline COMPLETE; September 4 owner draft sections 6, 9 and 15 preserve findings and unknowns. Starting Git baseline rechecked in Gate 0D; no new LIVE inspection.
- **G0-04: DONE / PROTECTED** — All 75 v3.0 requirements retain original IDs/text; all draft rows mapped; all 92 final persistent IDs have main-document and register records. Original v1.0 Gate requirements at f32c217 checked against retained Gate requirements/protected scope.

Gate 0: **CLOSED WITH EVIDENCE** upon this atomic commit. Gates 1–9: **OPEN**. Admin: **COMPLETE / OWNER ACCEPTED / DONE / PROTECTED**, reopened **NO**. Final Product Owner Acceptance: **NOT RECORDED**. This closes source-of-truth synchronization, not later security, payment, queue, media or launch requirements.

Validation: document-only ID/text preservation, draft-row coverage, register parity, append-only history, authority links and Git allowlist checks; no application tests. No application code, DB writes, LIVE data changes, provider/Stripe calls, queue/worker/cache/scheduler/server changes, migrations or cleanup. Closure commit means the Git commit containing this packet (self-reference avoids an impossible embedded self-hash); obtain its exact hash with Git history.

Next Gate = **Gate 1**. First package: G1-RO-01 — read-only privacy/account/runtime verification: lyrics_public in Player visible lyrics and OG/meta description; login throttling; Google provider-ID/safe-linking structure; session/cookie/HTTPS/trusted-proxy safety; runtime ownership/write paths and effective server-security evidence. NOT STARTED; requires its own bounded read-only execution package. No Gate-1 verification occurs in Gate 0D.

### Retained v3.0 safeguards and protected scope

The following predecessor clauses remain binding; they close omissions in the owner draft rather than reopening completed work. Admin Sub-Constitution remains subordinate; its historical v3.0 links do not override the current authority index. Original v1.0 requirements are preserved in Git at `f32c217`. Material source conflicts require STOP and inspection. Historical register entries remain append-only. Before/after briefings must include environment, isolation, side effects, Git/deployment state and the exact next step.

#### Non-negotiable working rules

- **Existing-first:** inspect current routes, controllers, models, services, schema, views, tests, registers, and verified evidence before proposing work.
- **Working means protect:** do not rebuild working behavior merely because another architecture is possible.
- **One current package:** one Gate/package at a time.
- **No jumping:** log non-emergency findings under the correct Gate and finish the current package first.
- **Emergency exception only:** active data loss, privacy leak, security exploit, customer-money loss, or material outage may interrupt the current Gate. Return to the interrupted Gate after the emergency closes.
- **Read-only before write:** every package begins with evidence inspection.
- **Owner-visible approval:** explain WHAT, WHERE, WHY, EFFECT, and protected behavior before visible changes.
- **Dangerous LIVE actions:** require explicit bounded approval, exact targets, recovery evidence, and no inference.
- **Central test safety:** `SHRANG_TEST_ENVIRONMENT=isolated` and SQLite `:memory:` are mandatory. MySQL and `shrang_staging` are denied. Never clear production config cache as a test shortcut.
- **Dry-run before destructive cleanup:** cleanup must be bounded, counted, auditable, and recoverable.
- **Explicit Git staging:** never use `git add .` or `git add -A`.
- **No premature completion claim:** do not call Shrang finished, ready, or accepted before every Gate is closed and final owner acceptance is recorded.
- Protect secrets, private content, provider bodies, prompts, lyrics, credentials, and private media.
- Provider, payment, credit, queue, database, media, migration, or destructive operations require their own explicit authorization.

#### Protected completed work

The following bounded work is DONE / PROTECTED according to later Git, register, test, LIVE, and owner evidence:

- ADMIN-3, ADMIN-4, ADMIN-5, ADMIN-FIN, ADMIN-MOD, and ADMIN-FINAL.
- The overall Admin Improvement program: **COMPLETE / OWNER ACCEPTED / DONE / PROTECTED**.
- Email-verification mechanics, enforcement rollout, and acceptance evidence.
- Finance, full-refund, dispute, credit-package, purchase-snapshot, reservation, debit/release, and webhook safeguards within their evidenced scopes.
- Reporting, moderation queue, duplicate/throttle safeguards, hide/restore, and audit evidence.
- Existing private-media, backup/PITR, test-safety, Create, Studio, credit, generation, and operational corrections within their evidenced scopes.

Completed Admin packages do not automatically close Product Gates. Reopen only a directly proven bounded regression, not the accepted Admin program.


#### Preserved Gate-specific completed foundations

Gate 0 — Protected: current Laravel repository, Git history, v2.2 safety/incident evidence, living registers, and centralized test barrier.

Gate 1 — Protected: HTTPS foundations, verification, private-media safeguards, log-source prevention, active-account controls, and the corrected runtime ownership incident.

Gate 2 — Protected: verified webhook, package snapshot, refund/dispute, reservation, idempotency, charge/release, and completed ADMIN-FIN safeguards.

Gate 3 — Protected: completed bounded backlog work, scheduled stale monitoring foundations, terminal-state hardening, and fail-closed unavailable Retry.

Gate 4 — Protected: private delivery, public/private foundations, durable-output lifecycle, dry-run tooling, and backup/PITR evidence.

Gate 5 — Protected: existing Create/Studio/credit flows, server-authoritative billing failure, Studio regeneration notices/media protection, and completed correction commits within their exact scopes.

Gate 6 — Protected: reporting intake, moderation queue, deduplication/throttling, hide/restore, public fail-closed behavior, and audit evidence are **DONE / PROTECTED**.

Gate 7 — Protected: interface/content-language separation foundations, distinct Pashto/Dari Afghanistan/Farsi Iran generation choices, partial RTL, and accepted pronunciation Admin workflow.

Gate 8 — Protected: Bed Music is **DELIVERED / DONE / PROTECTED** within its evidenced current flow; Studio/media and My Clips foundations also exist.

Gate 9 — Protected: central test safety, extensive automated suites, backup/PITR, existing SEO primitives, and accepted Admin regression evidence.


## 18. G1-FIX-01 — Public lyric disclosure closure / G1-10 intake — 2026-09-05

This dated entry supersedes current G1-09 status only. Earlier Gate 0C/0D VERIFY statements, transition snapshots and register evidence remain historical, including the original row preserved below. No other Gate-1 requirement is amended or closed.

Historical G1-09 row at starting HEAD `6b1dbaddb4c2e78d2de19392b422bd74c15c85a3`:

| G1-09 | 1 | Critical | VERIFY | Player lyric rendering and OG description may not honor `lyrics_public`; treat as a high-priority privacy/publication verification, not a proven leak until tested. | Verify the recorded finding and resolve safely in its assigned Gate; supply closure evidence before closure. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |

Progression: **VERIFY → VERIFIED DEFECT (G1-RO-01) → DONE / PROTECTED (G1-FIX-01)**. The verified defect was public lyric disclosure through Player body/HTML, OG/Twitter descriptions and blank-title fallbacks. Inspection in this package also traced that same fallback to home-page featured titles/image/link labels. No evidence establishes that a particular user's hidden lyrics were actually viewed.

Implementation extends the existing Clip title resolver with `public_display_title`; Player, Discover and home use it. Hidden lyrics produce the existing neutral `Untitled Clip` fallback and empty social descriptions; explicit titles remain public. Player body requires lyrics_public as well as its existing lyrics/audio conditions. Opted-in publication, internal display_title, Studio/My Clips access, public audio and private/moderation exclusions are preserved. No API/controller, sitemap, billing, job/provider, media-storage or Admin implementation changed.

Evidence: `tests/Feature/Media/PublicLyricsPrivacyTest.php` passes **8 tests / 92 assertions**, covering explicit/blank titles, hidden lyrics with/without audio, OG/Twitter metadata, Discover/home including image/link labels, opt-in publication, private/moderated exclusion, owner Studio/My Clips and owner-only status JSON. Combined with MediaDeliveryAuthorizationTest, MediaPrivacyDownloadTest and ModerationWorkflowTest: **33 tests / 253 assertions, zero failures/errors**. PHP formatting check passed for the model/test. Earlier pre-fix execution reproduced four privacy failures; two initial auth-fixture errors were resolved by explicitly marking synthetic fixture users active, without application auth changes.

Isolation: ephemeral worktree from exact starting HEAD; installed dependencies copied without production .env or config cache; environment cleared with `env -i`; APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, DB_URL empty, approved nonexistent APP_CONFIG_CACHE; synthetic APP_KEY; array session/cache/mail, isolated temporary media disks. Central bootstrap/effective-connection safety guards retained. Focused tests prohibit stray HTTP and fake queues. No provider/Stripe credentials, LIVE DB access, real content changes, provider/Stripe calls, queue/worker/server operations, ownership changes or migrations.

**G1-10: High / OPEN / UNFINISHED**, recorded only. G1-RO-01 inspected AccountController::updateProfile and found replacement email retains email_verified_at without re-verification. Future action: safely invalidate/re-establish verification for changed email while preserving existing auth/account protections and proving binding to the current address. Closure evidence: NOT RECORDED; no policy amendment inferred; not fixed here. Canonical main row and Product/Defect registers carry this issue; Test Evidence records that no G1-10 fix/test closure is claimed.

Closure evidence/commit: **this atomic G1-FIX-01 commit**, identifiable in Git by package and changed paths; no self-referential hash is fabricated. G1-09 is closed within this bounded implementation/test scope. Historical external copies or social-preview caches were not inspected or purged; no retrospective access claim is made.

Gate 0 remains CLOSED WITH EVIDENCE. Gate 1 and Gates 2–9 remain OPEN. G1-01–G1-08 remain unchanged/OPEN; G1-10 remains OPEN / UNFINISHED. Admin Improvement remains COMPLETE / OWNER ACCEPTED / DONE / PROTECTED; final product owner acceptance NOT RECORDED.

Next recommendation only: G1-01 / G1-FIX-02 — bounded password-login throttling and active-account/session regression proof, based on G1-RO-01. Requires its own owner-authorized package; NOT STARTED. No Gate 2 work.


## 19. G1-FIX-02 — Password-login throttling / account-status regression evidence — 2026-09-05

Baseline verified: branch `main`, HEAD `9a66273ba90781bc5a8c357ca4bfb6e9c2367387`, clean worktree. GOVERNANCE_INDEX confirms v3.1 is canonical; v2.2 safety/history remains protected. Owner authorizes this bounded G1-01 implementation and atomic commit. Classification: throttling MISSING; existing password authentication, active-account middleware, CSRF, session regeneration and verification policy EXISTS — keep/test/protect.

Historical G1-01 row before this package (preserved verbatim):

| G1-01 | 1 | Critical | OPEN | Prove login throttling and active/banned enforcement across password login, Google login and active sessions. Login throttling is factually absent on the current login path. | Prove login throttling and active/banned enforcement across password login, Google login, and active sessions. | S0 + S1 + S2 | None newly decided; seek a decision if required by evidence | NOT RECORDED |

Progression: **OPEN / missing password-login throttling (Gate 0C and G1-RO-01) → password portion implemented and tested / G1-01 PARTIAL / OPEN**. Root cause: guest POST `/login` called `LoginController::store` and `Auth::attempt` with validation but no throttle middleware or failed-attempt limiter. The existing RateLimiterService serves other actions, not password login.

Exact implementation: `app/Http/Controllers/Auth/LoginController.php` uses Laravel's existing RateLimiter facade (`tooManyAttempts`, `hit`, `availableIn`, `clear`) and configured cache abstraction. The key is `password-login:` plus SHA-256 of lowercase/trimmed validated email, a delimiter, and Request::ip(); no raw identifier is stored in the key. Normalization affects only the throttle key, preserving credential matching. Five failed Auth::attempt calls within 60 seconds are allowed; subsequent attempts are rejected before authentication until expiry. Failed inactive-account attempts also count. A fully successful login clears its own key after the existing verification-policy check. Verification-policy denial retains the existing logout/invalidation/message and does not clear prior failures. No schema, cache configuration, Redis architecture, authentication system or middleware changes.

User response: existing redirect-back form errors, email-only old input, and generic credential mismatch below the limit. While blocked, every account state receives `Too many login attempts. Please try again in N seconds.` with remaining key-window time. This adds no account-existence/status wording; the original correct-password verification-policy response remains unchanged. Session regeneration, remember option, intended redirect, CSRF form/middleware, and active-session invalidation remain intact. Limiter exceptions are not caught to permit authentication; the isolated exception test proves no login on a limiter-read exception. Framework cache persistence/concurrency semantics apply; this bounded account/IP control is not a claim of distributed-attack or global-IP protection.

Evidence: new `tests/Feature/Auth/PasswordLoginThrottlingTest.php` **8 tests / 224 assertions passed**; complete `tests/Feature/Auth` **32 tests / 449 assertions passed**, zero failures/errors. Coverage includes five generic failures then blocked correct password, expiry, absent/inactive identical errors, success reset, case/whitespace normalization, distinct account/IP buckets and reset isolation between IPs, inactive correct-password denial before/after expiry, real synthetic login followed by database deactivation and next-request logout/session+CSRF-token invalidation, successful session regeneration/intended redirect, enforced missing-CSRF-token rejection, and limiter exception rejection. Existing ActiveAccountEnforcementTest and both email-verification suites pass, including mocked inactive Google callback; no external OAuth. Pre-fix negative control using the baseline controller fails the first throttle test because the sixth correct-password attempt succeeds (1 test / 27 assertions / 1 expected failure); restored fixed controller passes. Pint check on both PHP files and git diff --check pass. Initial fixture setup errors (synthetic key length and CSRF middleware resolution) were corrected only in test setup.

Isolation: ephemeral worktree `/tmp/shrang-g1-fix-02` from exact baseline; copied installed dependencies, no production .env or config cache. Tests invoked via `env -i` with APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, DB_URL empty, approved nonexistent APP_CONFIG_CACHE, synthetic 32-byte APP_KEY, array cache/session/mail and low-cost test hashing. Existing bootstrap/application/connection guards unchanged; new tests explicitly assert isolation and array cache, clear only that array cache per test, prevent stray HTTP, and fake queues. Test schema writes affect only SQLite memory; no migration commands. Initial dependency copy ownership-preservation warnings were resolved by copying without preserving ownership; no LIVE ownership changes.

**Google boundary:** `routes/web.php` Google redirect/callback have only guest/web middleware and GoogleController has no limiter. Google code/linking changed **NO**. Canonical G1-01 explicitly covers throttling and active/banned enforcement across password login, Google login and active sessions; full closure is therefore **NOT claimed**. Remaining endpoint throttling belongs to existing G1-01, not a new issue. G1-02 safe linking stays OPEN and untouched. No genuinely new independent issue discovered; no new ID required.

Commit/evidence: **this atomic G1-FIX-02 commit** containing the controller, new tests, this canonical update and Product/Defect/Test Evidence register additions. Historical entries remain unchanged. No LIVE DB reads/writes or real account attempts; no provider/Stripe calls, queue operations, worker/server changes, migrations, cache clearing or unrelated changes. No LIVE login smoke or production-backend load/concurrency test is claimed.

G1-FIX-02 password package COMPLETE within owner scope; **G1-01 PARTIAL / OPEN; Gate 1 OPEN**. G1-02–G1-08 remain OPEN/unchanged; G1-09 DONE / PROTECTED; G1-10 OPEN / UNFINISHED, implementation NOT STARTED. Gate 0 CLOSED WITH EVIDENCE; Gate 2 work NOT STARTED; Admin COMPLETE / OWNER ACCEPTED / DONE / PROTECTED. Exact next recommendation: a separately authorized G1-01 Google-endpoint throttling and remaining cross-path regression package, preserving the G1-02 linking boundary. STOP; no next issue or Gate 2 started.


## 20. G1-FIX-03 — Google endpoint throttling / G1-01 closure — 2026-09-05

Baseline verified: `main`, HEAD `2e542ddeec619e5708f192a0e1b58159dd2d745b`, clean worktree; v3.1 canonical under GOVERNANCE_INDEX. Owner authorizes only remaining G1-01 endpoint abuse protection, isolated regression evidence, governance and one atomic commit. Classification: Google endpoint throttling MISSING; existing auth/state/account-status and password throttling EXISTS — keep/test/protect.

Historical G1-01 row after G1-FIX-02, preserved verbatim:

| G1-01 | 1 | Critical | PARTIAL / OPEN | Password-login throttling and active-account/session regressions proved in G1-FIX-02 (section 19); Google redirect/callback still lack endpoint throttling, so the full cross-path requirement remains OPEN. | Prove login throttling and active/banned enforcement across password login, Google login, and active sessions. | S0 + S1 + S2 + G1-RO-01 + owner G1-FIX-02, 2026-09-05 | Google work excluded from this package; no requirement amendment | Password portion: this atomic G1-FIX-02 commit; full closure NOT RECORDED |

Progression: **OPEN (Gate 0C/G1-RO-01 missing login throttling) → PARTIAL / OPEN after G1-FIX-02 → DONE / PROTECTED after G1-FIX-03**. This dated entry supersedes the earlier current-status/next-package statements; their historical evidence remains unchanged.

Existing flow: GET `/auth/google` calls GoogleController::redirect and stateful Socialite::driver('google')->redirect(); GET `/auth/google/callback` calls Socialite::user(), catches failures with the existing generic login error, then executes existing email matching and active-account checks. Both routes previously had only web/guest middleware. Installed Socialite stores random state in the session, pulls it on callback, and rejects missing/mismatched state before token exchange; no stateless override exists in this path.

Exact implementation: only two route declarations in `routes/web.php` change, adding `throttle:10,1,google-redirect:` and `throttle:10,1,google-callback:` respectively. Laravel's existing ThrottleRequests/RateLimiter and configured cache provide separate **10 requests / 60 seconds per guest IP per endpoint** buckets. For guests, keys use the endpoint prefix plus the framework-hashed route-domain/IP signature. No email, provider identity, callback query or session ID is trusted for the key. Session rotation cannot reset the budget. Separate prefixes prevent entry exhaustion from blocking a pending callback. Both successful and failed requests count; the eleventh request is blocked before controller/provider work. No new tables, cache backend/configuration or authentication architecture.

Rationale: existing application routes already use numeric Laravel route throttles (verification 6/minute; reports 10/hour). Ten/minute is a bounded, modest auth-endpoint allowance for ordinary retries and shared IPs; separate callback capacity protects the round trip. Unlike password failures, these endpoints need request-abuse protection before identity is known. IP limits can affect shared networks and are not a claim of distributed-attack protection; existing proxy behavior is unchanged under G1-05. Password 5-failure/60-second behavior and success reset remain byte-for-byte unchanged.

Response: framework HTTP **429 Too Many Requests**, generic message (`Too Many Attempts.` in JSON) and Retry-After/rate-limit headers. Responses contain no new local-account existence/status information. Throttled requests do not call Socialite or consume/replace session state. No credentials/provider data logging was added. GoogleController, email matching, provider identity storage, claim handling and all linking policies are unchanged; **G1-02 remains OPEN**, not implicitly accepted by this closure.

Evidence: new `tests/Feature/Auth/GoogleAuthThrottlingTest.php`: **6 tests / 265 assertions PASS**. Complete `tests/Feature/Auth`: **38 tests / 714 assertions PASS**, zero failures/errors. Covers ten normal redirects then 429/Retry-After and expiry; ten invalid callbacks then generic 429 independent of local-account query/session rotation; callback recovery; separate endpoint budgets; active mocked login; inactive Google rejection; valid state generation/consumption; missing/mismatched/missing-session/replayed state rejected before token exchange; throttling preserves pending state; distinct IP budgets. Socialite redirect/user/state logic runs unmodified in partial test doubles; only token/user network methods are mocked with synthetic values, and getHttpClient is explicitly forbidden. Existing password throttle (8 tests / 224 assertions), active/inactive password and next-request session invalidation, verification and CSRF regressions all pass in the combined suite.

Negative control: original baseline routes produce **2 expected failures / 86 assertions**, both returning 302 instead of required 429 at request eleven; restored throttled routes pass. New test Pint check, route PHP syntax and git diff --check pass. Initial fixture corrections only: helper renamed to avoid PHPUnit's final callback method, and direct status assertion avoids PHPUnit's failure-rendering error on the unthrottled callback control. No application behavior was changed to accommodate fixtures.

Isolation: exact-baseline ephemeral worktree `/tmp/shrang-g1-fix-03`, installed dependencies copied without ownership preservation, no LIVE .env or config cache. `env -i` with APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, DB_URL empty, approved nonexistent APP_CONFIG_CACHE, synthetic 32-byte APP_KEY, array cache/session/mail, BCRYPT_ROUNDS=4. Existing central bootstrap/application/connection safety guards preserved. New tests explicitly assert isolated DB/array cache, flush only per-test array state, freeze/advance time, prohibit stray HTTP and fake queues. Socialite's direct Guzzle access is separately prohibited. Synthetic SQLite schema/data only; no migration commands, LIVE DB access, real-user changes, real Google authentication, provider/Stripe calls, queue operations or worker/server changes. No LIVE/browser OAuth or production-cache load/concurrency proof claimed.

Closure evidence/commit: **this atomic G1-FIX-03 commit**, containing two route middleware additions, the new test and canonical/Product/Defect/Test Evidence documentation, together with G1-FIX-02 `2e542ddeec619e5708f192a0e1b58159dd2d745b`. Full G1-01 authentication-throttling/account-status requirement is satisfied within the above evidence boundaries. No genuinely new independent issue discovered; no new persistent ID required.

**G1-01 DONE / PROTECTED; Gate 1 remains OPEN.** G1-02–G1-08 unchanged/OPEN; G1-09 DONE / PROTECTED; G1-10 OPEN / UNFINISHED, implementation NOT STARTED. Gate 0 CLOSED WITH EVIDENCE; Admin COMPLETE / OWNER ACCEPTED / DONE / PROTECTED; Gate 2 work NOT STARTED. Exact next recommendation: separately owner-authorized **G1-02 Google provider identity and safe-linking policy** inspection/implementation package. STOP: G1-02 and Gate 2 are not started here.


## 21. G1-FIX-04 — Current-email verification binding / G1-11 intake — 2026-09-05

Verified baseline: `main`, HEAD `580ed58f9a44c9249efe38471e5617f270d69ab9`, clean worktree. Canonical v3.1 controls; v2.2 safety/history and latest registers retained. Owner explicitly authorizes G1-10 only, G1-11 recording only, isolated tests and one atomic commit. Classification: profile email verification EXISTS BUT BROKEN/RISKY — fix; existing verification/session/throttling/privacy architecture EXISTS — keep/test/protect.

Historical G1-10 row preserved verbatim:

| G1-10 | 1 | High | OPEN / UNFINISHED | Changing the account email currently retains email_verified_at, so verification can continue to apply to a replacement address without verifying it. | Safely invalidate/re-establish email verification when email changes, preserve existing auth/account protections, and prove verification belongs to the current address. | G1-RO-01 read-only AccountController::updateProfile inspection; owner G1-FIX-01 instruction, 2026-09-05 | None decided; future bounded implementation required | NOT RECORDED; recorded only, not fixed in G1-FIX-01 |

Progression: **OPEN → VERIFIED DEFECT (G1-RO-01 / G1-02 read-only audit and G1-FIX-04 negative control) → DONE / PROTECTED**. Root cause: AccountController::updateProfile validated name/email and updated them without clearing email_verified_at or requesting verification, carrying old-address trust to a replacement.

Implementation: only `app/Http/Controllers/AccountController.php` application logic changes. Fill validated fields, inspect Eloquent isDirty('email'), clear email_verified_at when dirty, and save the new address/unverified state together. Clear even with verification master OFF. If enabled and changed, use existing User::sendEmailVerificationNotification and redirect to verification.notice; unchanged/master-OFF submissions retain the account redirect. Notification dispatch exceptions produce a generic notice/resend message without exception logging, retaining the new unverified state and authentication. The existing queued notification handles later delivery; no worker or notification implementation changed.

Normalization/uniqueness: existing TrimStrings middleware removes surrounding whitespace before validation; no lowercasing or normalization redesign. Identical/whitespace-only submissions preserve the timestamp and send nothing. Case-only input changes the stored email string, so conservatively clears verification and resends; the signed-link hash is also case-sensitive. Existing required/email/max:255/unique validation remains byte-for-byte intact. Production's existing case-insensitive unique index is unchanged; isolated SQLite proves exact-address collision rejection, not production collation equivalence. No migration or database configuration change.

Access: session remains authenticated; enabled verification restrictions apply on subsequent protected requests. Verification notice, resend, signed verification and logout stay allowlisted. Generation gating is proved with general restriction ON and separately OFF/generation restriction ON. When general restriction is ON, an already-unverified account still cannot update its profile until verified; this pre-existing policy is preserved, not bypassed. When that restriction is OFF, unverified email changes work and remain unverified until the new link is used. Resend provides delivery recovery; profile-edit access for an inaccessible/mistyped address is not redesigned. Profile updates currently require authenticated active access and CSRF, not recent password confirmation; no password-confirmation feature added.

Old/new links: existing EmailVerificationController checks the signed URL and hash of the current stored email before marking verification. Old-address URLs fail after replacement; new-address URLs verify, and replay cannot dispatch Verified twice or change the timestamp. No parallel verification mechanism or signed-link controller change.

Evidence: new `tests/Feature/Auth/EmailChangeVerificationTest.php` **9 tests / 92 assertions PASS**. Complete Auth directory plus PublicLyricsPrivacyTest: **55 tests / 898 assertions PASS**, zero failures/errors. Covers saved new address/unverified state, explicit notification mail recipient only new address, old-link rejection/new-link success/idempotent replay, account access restored after verification, identical/trimmed/case-only input, unverified update under existing policy, unique collision, master OFF, generation gating, authenticated session, notice/resend and dispatch-failure recovery. Existing password throttle, Google throttle/state, active/inactive password/Google/session, verification/CSRF, and G1-09 public lyric privacy regressions pass. Baseline AccountController negative control: **1 test / 4 assertions / 1 expected failure**, retaining a verification timestamp after email replacement; restored fix passes. Pint on controller/test and git diff --check PASS.

Isolation: exact-baseline ephemeral `/tmp/shrang-g1-fix-04`, copied installed dependencies, no LIVE .env/config cache; env -i with APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, DB_URL empty, approved nonexistent APP_CONFIG_CACHE, synthetic 32-byte APP_KEY, array cache/session/mail, low-cost test hashing. Central bootstrap/application/connection guards unchanged. New tests assert isolation and array cache, reset only isolated array state, fake notifications/mail/queues and prohibit stray HTTP. All schema/data writes are synthetic SQLite memory; no migration commands. Notification delivery is asserted via generated mail recipient metadata, not real mail. No LIVE DB access, real accounts, real email, Google/provider/Stripe calls, queue/worker/server/config/permission/cache operations.

**G1-11 / Gate 1 / High / OPEN / UNFINISHED** is recorded only. Public Forgot Password exposes different success/error outcomes for existing versus absent addresses (G1-02 read-only ForgotPasswordController/PasswordBroker audit). Future work: generic public response while preserving valid reset delivery, throttling, logging safety and isolated regressions. Canonical main row and Product/Defect registers record it; Test Evidence explicitly claims no implementation/closure. ForgotPasswordController and reset flow unchanged. No additional independent issue discovered.

Closure evidence/commit: **this atomic G1-FIX-04 commit**, containing AccountController, new tests and canonical/Product/Defect/Test Evidence updates. Historical rows/entries remain unchanged except current G1-10 master-row/status refresh with its old row preserved above. G1-10 DONE / PROTECTED. G1-11 OPEN, recorded not fixed. G1-01 and G1-09 DONE / PROTECTED; G1-02–G1-08 unchanged/OPEN; G1-02 implementation NOT STARTED. Gate 0 CLOSED WITH EVIDENCE; Gate 1 OPEN; Admin COMPLETE / OWNER ACCEPTED / DONE / PROTECTED; Gate 2 work NOT STARTED. Next recommendation only: **G1-02 owner approval of identity/linking/recovery policy followed by a separately authorized implementation package**. STOP; neither G1-02 nor G1-11 nor Gate 2 started.


## 22. G1-FIX-05 — Password-reset account-neutral response / G1-11 closure — 2026-09-05

Baseline verified: `main`, HEAD `9dcb9a7f41557243359649ea3ab18847a14712c1`, clean worktree; v3.1 canonical and latest register evidence control. Owner authorizes G1-11 only, isolated tests, governance and one atomic commit. Classification: existing reset delivery/token/throttle EXISTS — keep/test/protect; public response EXISTS BUT BROKEN/RISKY — fix.

Historical G1-11 row preserved verbatim:

| G1-11 | 1 | High | OPEN / UNFINISHED | The public Forgot Password flow can return different success/error outcomes depending on whether the supplied email belongs to an existing account, allowing account enumeration. | Return a generic public response regardless of account existence while preserving real password-reset delivery for valid accounts, throttling, logging safety and isolated regression coverage. | G1-02 read-only audit of ForgotPasswordController / PasswordBroker behavior; owner G1-FIX-04 instruction, 2026-09-05 | Future bounded implementation; no policy amendment | NOT RECORDED; recorded only, not fixed in G1-FIX-04 |

Progression: **OPEN / UNFINISHED (G1-FIX-04 intake) → VERIFIED DEFECT (G1-02 read-only audit / G1-FIX-05 negative control) → DONE / PROTECTED**. Root cause: ForgotPasswordController flashed success only for RESET_LINK_SENT and exposed broker error statuses for missing accounts and throttled accounts. Baseline negative control displays the explicit missing-user error. Validation only requires syntactically valid email, not existence. The Eloquent users provider does not filter on active/local-verification status, so those accounts retain existing reset eligibility; reset does not activate or verify them. No Google-origin classification is possible/introduced.

Implementation: only `app/Http/Controllers/Auth/ForgotPasswordController.php` application behavior changes. Keep validation and one existing Password::sendResetLink invocation; disregard returned public broker status and always redirect back with the same success flash: `If an account exists for that email, you will receive password reset instructions.` Normal syntax errors remain validation errors. No existing neutral translation string was found; this bounded controller message follows existing auth-controller wording practice, with no translation-file edits. Catch broker/delivery exceptions so known-account transport failure does not become a public existence oracle; log only the fixed message `Password reset request could not be completed.` with no exception, email, user ID, token or provider data. No route/template/provider/schema/notification/reset-action changes.

Delivery and throttling: existing broker creates/sends real reset notifications only for found users, creates no missing-user tokens/accounts, and retains 60-second per-email token/send throttling and 60-minute token expiry from config/auth.php. Throttled requests do not replace the token or resend; they now receive the same generic public response. No endpoint-level throttle added and no auth-throttle redesign. Failed delivery can leave a valid token and the existing short resend cooldown; no fake success token or delivery claim is created internally. Existing broker delivery runs synchronously; public wording is conditional, not proof of delivery.

Timing: retain installed Laravel's existing 200,000-microsecond minimum broker timebox and one broker call for every syntactically valid request. Do not add a separate controller existence lookup, sleeps, dummy tokens or dummy mail. Token creation and actual mail transport remain known-account work, which can exceed the timebox; failures may also differ in timing. **No constant-time or network-timing indistinguishability claim**, no LIVE mail/timing measurements. Closure covers account-neutral public status/message/redirect structure, not elimination of all transport timing effects.

Evidence: new `tests/Feature/Auth/PasswordResetPrivacyTest.php` **8 tests / 115 assertions PASS**; complete Auth directory plus PublicLyricsPrivacyTest **63 tests / 1013 assertions PASS**, zero failures/errors. Exact response status, Location, redirect body and rendered Forgot Password HTML match across known/unknown/throttled cases. Tests prove existing notification delivery, absent-user no notification/token/account, invalid syntax rejection, unchanged token during throttle and resend after expiry, valid URL/token/reset/password login, consumed-token replay rejection, invalid/expired token rejection, inactive/unverified account neutral response with no activation/verification and continued login denial, and delivery exception response/fixed-only logging. Existing password/Google throttling, state/CSRF, active-session invalidation, G1-10 and G1-09 regressions pass. Baseline controller negative control: **1 test / 4 assertions / 1 expected failure** showing the missing-account error; restored fix passes. Pint on controller/test and git diff --check PASS.

Isolation: exact-baseline ephemeral `/tmp/shrang-g1-fix-05`, copied installed dependencies, no LIVE .env/config cache; env -i with APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, DB_URL empty, approved nonexistent APP_CONFIG_CACHE, synthetic 32-byte APP_KEY, array cache/session/mail and low-cost test hashing. Existing central bootstrap/application/connection guards retained; new tests assert DB/cache isolation, flush only array cache, fake notifications/mail/queues and prohibit stray HTTP. Tokens/accounts/schema exist only in synthetic SQLite memory. No migration command, LIVE DB access/write, real reset/account changes, real email, Google/provider/Stripe calls, queue/worker/server/config changes. No secret or provider data logged/printed.

Closure commit/evidence: **this atomic G1-FIX-05 commit** containing ForgotPasswordController, new tests and canonical/Product/Defect/Test Evidence updates. Historical intake and audit evidence preserved. No new independent issue discovered. **G1-11 DONE / PROTECTED; Gate 1 OPEN**. G1-01/G1-09/G1-10 remain DONE / PROTECTED; G1-02–G1-08 unchanged/OPEN; Google linking/recovery/provider identity implementation untouched. Gate 0 CLOSED WITH EVIDENCE; Admin COMPLETE / OWNER ACCEPTED / DONE / PROTECTED; Gate 2 NOT STARTED. Exact next recommendation: **G1-02 owner approval of Google identity/linking/recovery policy, followed by separately authorized implementation**. STOP; G1-02 and Gate 2 not started.

## 23. TMP-CAPACITY-01 permanent worktree/tmp policy and recovery — 2026-09-07

Priority HIGH. Current G1-02 deployment-capacity blocker mapped to Gate 1; operational monitoring remains linked to G9-07/G9-11. Classification: existing OS cleanup protected; unsafe worktree location/lifecycle corrected; actionable monitoring EXISTS BUT INCOMPLETE.

Owner authorized the exact recovery allowlist, private durable/evidence roots, exact tmpfiles exclusions, operating-policy updates, and an atomic governance-only commit. Starting main was clean at `999bcf69dd7ea73a238dc8d4db91fff72e6e2a13`. Current G1-02 remains **IMPLEMENTED / TESTED / AWAITING LIVE DEPLOYMENT**, protected at `e4ac3b684a516587f6369da7f609d6ff0422b673`; owner reports the required Google callback URI added. No deployment or provider verification occurred here.

**DONE / PROTECTED:** `/home/shrang/worktrees` and `/home/shrang/worktree-evidence`, both shrang:shrang 0700, on the large root/home filesystem outside inspected public document roots/aliases. No new Shrang Git worktree may use `/tmp`; use `/home/shrang/worktrees/<package-id>`. Record purpose, branch, starting commit and protection state. Only after successful merge/deployment/closure, preserve needed evidence and use `git worktree remove` without force. Dirty worktrees remain protected; age alone never proves disposability.

**DONE / PROTECTED:** `/etc/tmpfiles.d/shrang-protect.conf` contains nine exact lowercase `x` exclusions for retained worktrees (Operations entry lists them). Installed documentation confirms recursive age-cleanup exclusion. Parsing of this exclusion-only file and effective configuration inspection passed without running cleanup. Existing daily systemd-tmpfiles-clean.timer remains active; global `/tmp` 10-day policy hash unchanged. No competing cron, retention reduction or three-day test policy introduced.

**DONE / PROTECTED:** Eleven explicitly authorized clean historical worktrees retired with proper Git removal after ancestor, ignored-file classification, host-process and fresh cleanliness checks. Nineteen logs (962,719 bytes) preserved privately with verified SHA-256 copies; dependencies, caches and compiled views not copied. Exactly two authorized non-Git disposable directories removed with filesystem/symlink/Git/process checks. Exact paths, sizes and preservation map are in Operations. No blocked/skipped candidate; no extra path selected. Protected worktrees' HEADs/status digests unchanged.

Recovery: used bytes 4,002,435,072 → 2,912,747,520; exact net decrease 1,089,687,552 bytes. Available 1,024,573,440 bytes (about 978 MiB); df usage 100% → 74%; inodes 211,146 → 99,481 of 262,144 (81% → 38%). Approximately 1 GB decimal available achieved; no claim of 1 GiB free. Snapshot evidence, not a future capacity guarantee.

**OPEN:** notification receipt, cadence and actionable 80/90/emergency monitoring under G9-07/G9-11. Existing cPanel thresholds 82.55%/92.55%; prior read-only log evidence recorded /tmp 100% with notification sent and later suppression. Recipient delivery remains unverified. No dashboard or alert implementation here. TMP-CAPACITY-01 is not fully closed while this sub-requirement remains OPEN.

Validation: metadata/process/configuration/evidence checks only, no application tests or database access. Server configuration, evidence preservation and removals are operational actions distinct from this Git commit, which contains governance/policy files only. Application code, DB writes, migrations, deployment, Google/provider/Stripe calls and worker changes NONE. Gate 0 CLOSED WITH EVIDENCE; Gate 1 OPEN; Gate 2 NOT STARTED. Next: separately authorized repeat G1-02 deployment preflight against the new governance HEAD and protected feature commit; no merge/rebase/deployment is authorized by this package.


Historical feature evidence imported from pinned e4ac3b684a516587f6369da7f609d6ff0422b673 on 2026-09-07. The following September 5 snapshot describes the original feature execution, not a new LIVE action; section 25 supplies current integration status. TMP-CAPACITY-01 section 23 is preserved unchanged.

## 24. G1-02-IMPLEMENT-A — Safe Google identity/linking, awaiting LIVE deployment — 2026-09-05

Verified main baseline: branch `main`, HEAD `999bcf69dd7ea73a238dc8d4db91fff72e6e2a13`, clean. Feature branch `g1-02-implement-a`, isolated worktree `/tmp/shrang-g1-02-implement-a`, created from that exact HEAD. All edits, migration tests and governance changes occur only there. Main/LIVE code unchanged. G1-02 **OPEN — IMPLEMENTED / TESTED / AWAITING LIVE DEPLOYMENT**, not DONE / PROTECTED.

Historical G1-02 row preserved verbatim:

| G1-02 | 1 | High | OPEN | Complete or prove Google provider identity storage and safe account-linking policy. Google authentication has no stored provider ID and uses email-based linking; formal safe-linking policy is absent. | Complete or prove Google provider identity storage and safe account-linking policy. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |

### Owner-approved policy — governing for this package

1. Stable Google `sub` identifies Google users, never email alone.
2. Unlinked subject matching an existing local email cannot log in, duplicate or auto-link that account; independent normal Shrang access and explicit Account linking required.
3. Linked login resolves by subject even if provider email changes; local email is not automatically changed.
4. Missing/false/malformed provider email-verification evidence cannot create or link an account.
5. Inactive accounts remain blocked and cannot be reactivated through Google.
6. One provider subject belongs to one Shrang user; no transfer, reassignment or silent merge.
7. No self-service unlink/relink this release; postponed until alternate-login/recovery guarantees exist. Same-existing-link submission is idempotent, not identity replacement.
8. No legacy identity backfill, guesses or weak-origin flags; independent account access before first link.
9. Separate social identity table, not Google-specific users columns.
10. Current-password confirmation is required before explicit first linking. Unknown password uses the existing secured reset flow; authenticated users sign out first because reset routes remain guest-only.
11. Google verified-email evidence permits signup/linking only; it never sets local email_verified_at. Existing Shrang local verification/sign-in/access policy remains authoritative.

### Implementation and protected boundaries

Additive migration `2026_09_05_120000_create_social_identities_table.php` and SocialIdentity UUID model/user relationship: id, user_id FK/cascade, provider, opaque provider_subject, linked_at, created_at/updated_at. Unique(provider, provider_subject) and unique(user_id, provider) support identity and user/provider lookups. MySQL subject uses VARBINARY(255) for byte-sensitive comparison; installed Laravel grammar inspected, SQLite migration/constraints exercised. No backfill, stored provider email/photo, tokens/raw payload, speculative revoked_at or last_authenticated_at. Operational identity deletion does not close broader G1-03.

GoogleIdentityService centralizes nonempty string subject (max 255 bytes, no surrounding whitespace) and required syntactically valid email validation; raw email_verified must be boolean true, rejecting strings/numbers/arrays/missing/false. Subject is stored unchanged. Guest GoogleController uses subject lookup first, never provider email to select another linked user. Unlinked email collision, invalid evidence and provider/DB failures return the same generic normal-login/reset/Account guidance. New user/defaults/random hashed local password and identity are transactional; uniqueness conflicts fail closed without partial signup. Linked active users use existing auth/session regeneration and EmailVerificationPolicy::maySignIn, then existing access middleware. New signup keeps local verification null and requests existing verification notification when enabled. Notification failure offers existing notice/resend recovery.

Explicit Account linking: new GoogleLinkController; authenticated active/verification-allowed POST `/account/google/connect`, current_password:web validation (password never stored/flashed), session regeneration, five-minute user/session/state-bound intent. Separate authenticated `/account/google/callback` keeps Socialite state validation; session intent pull plus shared-cache atomic add consumes the state once, including concurrent/restored session copies. Replay marker expires after ten minutes; cache failure rejects. Link start is throttled at 5/minute and callback 10/minute per framework authenticated-user signature with separate prefixes. Guest Google/password throttle declarations unchanged. Transaction locks target user, rechecks active state, preserves same-subject idempotency and lets DB constraints reject cross-user/other-subject conflicts. Provider email may differ from local email or match someone else's local email: only authenticated user + subject selects the link. Local email/trust is unchanged.

Account page adds approved current-password Connect Google form/connected status, no unlink controls/routes. An unknown password has explicit sign-out/forgot-password guidance. A fixed post-commit log event records internal user/identity IDs only; no passwords, raw subject, email, tokens, provider responses or new personal profile data. Existing audit/log architecture, Admin, financial/job/provider/media lifecycle and translations remain untouched.

### Test evidence

`GoogleIdentityLinkingTest`: **36 tests / 534 assertions PASS**. Complete Auth directory + PublicLyricsPrivacyTest + TestEnvironmentSafetyTest + TestEnvironmentSafetyIntegrationTest: **109 tests / 1565 assertions PASS**, zero failures/errors. Covers new signup/local verification ON/OFF, strict evidence variants/missing subject, email collision denial, subject-first lookup even when provider email matches another local account, inactive accounts, password proof/no password flashing, user/session/expiry/state binding, replay including restored session snapshot, cache-failure denial, link throttles, same/different subject conflicts, independent verified provider email, local email-change trust, uniqueness, transactional conflict rollback, case-sensitive subject distinction and FK cascade/migration down/up. Existing G1-01/G1-09/G1-10/G1-11 and active-session/verification/CSRF regressions pass. The old Google fixtures now supply strict verified evidence and real linked identities; two old mock getEmail/getName expectation counts disappear, while outcome assertions remain. Shared isolated schema helper and the custom verification schema load the actual additive migration so account-page regressions test the real relationship.

Negative control: baseline GoogleController fails the existing-email-collision test by logging into/redirecting to create, **1 test / 6 assertions / 1 expected failure**. Restored implementation passes. During test development, explicit carrying/saving of the regenerated session cookie/state was necessary to model browser redirects and actual session replay; production session checks were retained. Pint on changed PHP files (routes limited to syntax/diff review to avoid unrelated formatting) and git diff --check pass. No full-product acceptance or real parallel MySQL load test is claimed: unique constraints are exercised directly, and deterministic conflict injection proves transaction rollback/neutral response.

Isolation: exact-baseline feature worktree with copied vendor dependencies only, no LIVE .env/config cache; env -i, APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, DB_URL empty, approved nonexistent APP_CONFIG_CACHE, synthetic 32-byte APP_KEY, array cache/session/mail and low-cost test hashing. Central safety guards intact and their tests pass. Notifications/mail/queues faked; HTTP prohibited; real Socialite state logic uses mocked token/user network boundaries with direct getHttpClient forbidden. No LIVE DB access/writes, real Google/provider/Stripe/mail, real user changes, main edits, queue/worker/server changes or LIVE migration.

### Deployment boundary

[Exact deployment and rollback plan](G1_02_IMPLEMENT_A_DEPLOYMENT_PLAN.md) is part of this feature commit. Read-only cached configuration showed file sessions, Redis cache and cached routes/config; no mutation. Additional authorized Google callback URI `/account/google/callback` must be confirmed by an authorized operator; not configured/verified here. Plan requires verified pre-deployment backup, exact migration/schema review, owner-approved maintenance, additive migration from reviewed worktree before main fast-forward, route/view cache rebuild (no config/global cache clear), runtime/OPcache preflight and bounded validation. No worker restart by default. Rollback retains identity data and must not reopen old email-auto-login behavior; use maintenance until an approved safe correction. LIVE/browser acceptance and any real OAuth/synthetic-account operations require separate approval.

Feature commit = the atomic commit containing this packet; no self-referential hash fabricated. Main remains at the baseline and clean. G1-02 cannot close until bounded LIVE migration/deployment, post-deployment account-regression validation and governance closure evidence. No new independent issue discovered.

G1-01/G1-09/G1-10/G1-11 DONE / PROTECTED; G1-03–G1-08 unchanged/OPEN. Gate 0 CLOSED WITH EVIDENCE; Gate 1 OPEN; Admin COMPLETE / OWNER ACCEPTED / DONE / PROTECTED; Gate 2 NOT STARTED. **Next: owner approval and execution of the bounded G1-02 deployment plan only. STOP; no deployment or next issue in this package.**


## 25. G1-02-INTEGRATE — current-main integration, awaiting LIVE deployment — 2026-09-07

G1-02 **OPEN — INTEGRATED / TESTED / AWAITING LIVE DEPLOYMENT**, not DONE / PROTECTED. Owner authorized durable worktree creation, exact implementation import, governance reconciliation, isolated regression and integration-only commit; LIVE deployment is not authorized.

Purpose: integrate reviewed Google identity/linking without losing current-main TMP-CAPACITY-01 policy/history. Starting clean main: `f63c5b5be47042c0612e9f6258ef2e33dd5c808f`; shared feature base `999bcf69dd7ea73a238dc8d4db91fff72e6e2a13`; reviewed feature `e4ac3b684a516587f6369da7f609d6ff0422b673`. New branch `g1-02-deploy-integration`, worktree `/home/shrang/worktrees/g1-02-deploy-integration`, **PROTECTED pending deployment/closure**. Original `/tmp/shrang-g1-02-implement-a` remains intact/clean/protected. No future /tmp worktree created.

All 14 owner-allowlisted application/migration/test files imported byte-for-byte from the pinned feature. None changed on main since the shared base; no integration-specific implementation changes. Current-main AGENTS unchanged. All prior governance text preserved apart from updating the current G1-02 master row; its prior row is preserved below. TMP-CAPACITY-01 section 23, issue row, worktree policy and monitoring OPEN status preserved; feature historical evidence appended as section 24; current integration evidence is section 25. Registers append source-attributed feature and current integration evidence without replacing newer history. Deployment plan revised for durable path/current baseline and owner-confirmed callback.

Prior current-main G1-02 master row, preserved historical evidence:

| G1-02 | 1 | High | OPEN | Complete or prove Google provider identity storage and safe account-linking policy. Google authentication has no stored provider ID and uses email-based linking; formal safe-linking policy is absent. | Complete or prove Google provider identity storage and safe account-linking policy. | S0 + S1 + S2 | PENDING in assigned Gate; no amendment inferred | NOT RECORDED |

Reviewed owner policy PASS: stable subject identity; existing-email collision denies login/auto-link; normal independent sign-in then explicit current-password linking; changed provider email preserves linked user/local email; strict boolean provider verification required; inactive accounts denied; one subject/account and one provider/user enforced; no merge/reassignment/unlink/backfill; no provider verification auto-grant of local email_verified_at. No provider token/raw-payload persistence added. Actual synthetic migration tests cover uniqueness, case-sensitive subject, user-delete cascade and transactional signup failure. The additive up() has no backfill/destructive operation; down() is prohibited for routine LIVE rollback.

Integrated regression **109 tests / 1565 assertions PASS**, zero failures/errors: tests/Feature/Auth, tests/Feature/Media/PublicLyricsPrivacyTest.php, tests/Feature/TestEnvironmentSafetyIntegrationTest.php, tests/Unit/TestEnvironmentSafetyTest.php. PHP 8.3.33 / PHPUnit 12.5.26. Installed dependencies copied; no LIVE environment/config cache. Explicit clean environment, APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, SQLite :memory:, DB_URL empty, approved nonexistent APP_CONFIG_CACHE, synthetic key, array cache/session/mail, fake queues/notifications/provider boundaries. Separate network namespace blocks external networking. TMPDIR points inside the durable worktree cache directory; no new /tmp test tree. Central safety guards unchanged. No LIVE DB connection, real Google/provider/Stripe/mail/user action. The migration ran only through synthetic in-memory tests, never on LIVE.

Owner-confirmed external configuration: https://shrang.com/account/google/callback added, existing https://shrang.com/auth/google/callback retained. No Google call or new external verification here. Prior read-only preflight found LIVE social_identities absent and migration unrecorded, compatible users UUID FK; this is dated preflight evidence, not a schema mutation or fresh DB query. /tmp capacity blocker resolved by TMP-CAPACITY-01; monitoring delivery/cadence remains OPEN G9-07/G9-11.

Runtime-user Git worktree creation initially failed because shared .git/worktrees metadata was not writable by shrang; privileged Git completed only the authorized creation. Shared repository permissions unchanged; new worktree files owned shrang:shrang. This is recorded tooling evidence, not authorization to alter shared permissions.

Commit evidence: this atomic integration commit contains exact pinned implementation plus reconciled documentation, only on g1-02-deploy-integration. Main remains clean at f63c5b5be47042c0612e9f6258ef2e33dd5c808f. G1-01/G1-09/G1-10/G1-11 DONE / PROTECTED; other Gate-1 requirements unchanged/OPEN; Gate 0 CLOSED WITH EVIDENCE; Gate 1 OPEN; Gate 2 NOT STARTED. Next requires fresh verified DB/media backup and separate bounded LIVE deployment approval for the integration commit; migration-before-code, route/view caches and verified web OPcache handling, bounded validation and owner acceptance before G1-02 closure. Never reopen old email-only Google login on rollback; retain identity table and remain fail-closed until approved correction. No deployment, LIVE migration, cache rebuild, worker/server change, cleanup or main fast-forward occurred.

Integration review: all 14 implementation files still exactly match e4ac3b6; PHP syntax passes for all 13 non-Blade PHP files; Pint passes on 12 files. Including routes/web.php in Pint reports its pre-existing ordered_imports warning (ClipReportController placement already present in main and feature). The source feature explicitly limited routes to syntax/diff review to avoid unrelated formatting; this integration preserves that exception and exact tested source. No formatting fix or new behavior introduced. Diff whitespace check passes.


## 26. 2026-09-07 — G1-02 bounded LIVE deployment / owner browser acceptance required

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


## 27. 2026-09-07 — G1-12 legacy Google Login correction / owner-approved G1-02 amendment

**Intake: G1-12 — HIGH — OPEN**, previously unused persistent Gate-1 ID. Classification: existing legacy migration experience EXISTS BUT BROKEN/RISKY — fix. Owner acceptance found that Google-created accounts with an unknown internal random password reach the secure same-email collision error and cannot finish Google Login without separate password recovery. The default `email` error key also renders the same Google error in the login top alert and email-field feedback. This blocks G1-02 acceptance; no security regression is authorized.

**Current implementation status: G1-12 IMPLEMENTED / TESTED / AWAITING DEPLOYMENT. G1-02 DEPLOYED / TECHNICALLY VERIFIED / OWNER ACCEPTANCE BLOCKED BY G1-12.** Neither issue is DONE / PROTECTED. This section amends the normal legacy recovery path in sections 24–26; those dated records remain historical evidence. Owner explicitly authorizes implementation, isolated tests, one fresh verified backup and bounded code deployment within this same package if every readiness check passes. No new migration is expected or authorized here.

Baseline: clean main `e2c1b9b0bcfd4bc509497d470be1602ad84c5888`. Protected branch `g1-02-legacy-google-confirmation`, worktree `/home/shrang/worktrees/g1-02-legacy-google-confirmation`, created from that exact commit for this correction only; retain until successful deployment/acceptance/closure and explicit release. Existing social_identities table and migration present; initial identity count 0. Durable root ownership/mode, disk/tmp and services verified; no new /tmp worktree. Main untouched during implementation.

### Owner-approved policy amendment

An unlinked Google subject with strict verified-email evidence matching an existing active Shrang user starts a one-time **Confirm your Shrang account** flow. Email matching alone never logs in, creates a duplicate account or attaches an identity. Send a cryptographically random six-digit code to the exact CURRENT STORED SHRANG EMAIL. Password reset remains fallback recovery, not the normal legacy migration path. Successful Shrang-originated proof of that stored email permits transactional first subject linking and login into the same account. It MAY set a previously null local email_verified_at because Shrang delivered the proof; Google's email_verified claim alone still never grants local verification. Local email/password remain unchanged.

All other G1-02 protections remain: strict provider evidence, stable opaque subject identity and subject-first future login even after provider email changes, inactive-account denial, unique subject/account and user/provider constraints, no silent merge/reassignment, backfill or unlink. True new signup remains unchanged. Authenticated manual addition still requires current-password proof. Normal visible wording is **Google Login**, **Add Google Login**, and **Confirm your Shrang account**; internal existing route names/paths need not be renamed. Google failures use a dedicated `google` error key and render once; normal email/password validation remains intact.

### Implementation and safety evidence

Existing Laravel session, shared Cache/RateLimiter, Socialite state validation, GoogleIdentityService, notifications and branded transactional mail are reused. No parallel OAuth system/table or migration. Session stores only an opaque random intent ID; shared cache stores the subject/user binding, exact-email/session fingerprints, password-style code hash, issue/expiry/counter metadata. Raw code exists transiently for synchronous mail only, never in session/cache/queued payload/log/query strings. No Google tokens/raw payload, password or unnecessary profile snapshot stored.

Intent expires ten minutes after issuance; five failed submissions exhaust it; resend requires at least 60 seconds, at most three resends, invalidates the old code and retains original expiry/failed attempts. Per-account mail cooldown spans restarted intents. Per-intent and per-account cache locks bound concurrent attempts/sends; cache/mail failures fail closed. Successful proof consumes shared state before linking so restored session snapshots cannot replay it. Transaction reloads/locks the user, rechecks existence/active/current email, then uses existing identity service and unique constraints to reject other-user/different-subject conflicts and allow same-user same-subject idempotency. Missing/deleted/changed-email/inactive accounts cannot complete. Authentication regenerates the session. No local email/password edit.

Guest web/CSRF routes: GET `/auth/google/confirm` (30/min), POST `/auth/google/confirm` (10/min), POST `/auth/google/confirm/resend` (5/min), with separate throttle prefixes. No intent/code in URLs. Existing Google, password, verification, reset, privacy and Account protections retained. Existing synchronous mail architecture means no worker code change/restart requirement.

### Isolated validation

Focused GoogleLegacyConfirmationTest: **24 tests / 263 assertions PASS**. Combined `tests/Feature/Auth/`, `tests/Feature/Media/PublicLyricsPrivacyTest.php`, `tests/Feature/TestEnvironmentSafetyIntegrationTest.php`, `tests/Unit/TestEnvironmentSafetyTest.php`: **133 tests / 1829 assertions PASS**, zero failures/errors, after scoped formatting. PHP 8.5.9, matching deployed runtime. Covers start/no premature login/link, stored-email destination, hash-only state, correct/wrong/fifth/expired/replayed codes, session binding, resend cooldown/replacement/limit/original expiry/attempt preservation, cache lock/failure and mail failure, user deletion/deactivation/email changes, identity conflict/idempotence, local verification/password/email preservation, branded mail, new signup, manual password-confirmed addition, exact wording/error-once and existing auth/privacy/safety regressions.

Negative control restores only the pre-change GoogleController temporarily inside the isolated worktree: **1 test / 5 assertions / 1 expected failure** because baseline redirects to the old login error instead of confirmation. Corrected controller restored before passing runs. No real account is involved. Scoped Pint, PHP syntax and diff whitespace checks pass; routes retain pre-existing unrelated import ordering, reviewed by syntax/diff.

Isolation: env -i; APP_ENV=testing; SHRANG_TEST_ENVIRONMENT=isolated; DB_CONNECTION=sqlite; DB_DATABASE=:memory:; empty DB_URL; approved nonexistent APP_CONFIG_CACHE; no LIVE .env/config cache; synthetic key; array cache/session/mail, sync queue; fake notifications/mail/queues, mocked Socialite network boundaries, HTTP denied and separate network namespace with no outbound access. Test scratch/logs stay inside the durable worktree. Central safety barrier unchanged. No real network/email, LIVE database, real OAuth/account or provider/Stripe action in tests. Existing migration tests execute only in memory; no new migration and no LIVE migration.

Commit evidence: this atomic tested correction commit. Before deployment require clean candidate, main still exact baseline, unchanged LIVE schema, healthy services and one fresh existing shrang-backup PASS with current-main manifest HEAD, checksums, disposable restore/guards and media verification. Deployment is ff-only to this tested candidate; only required route/view caches as shrang, verified web OPcache method, no config/global cache clear or default worker restart. No migration. Preserve safe code/identity data on failure, never reopen unsafe email-auto-login; no routine migration rollback/DB restore. Deployment evidence will be appended after actual success, not inferred here.

All earlier canonical/register history and issue IDs preserved. G1-01/G1-09/G1-10/G1-11 DONE / PROTECTED; TMP-CAPACITY-01 policy/capacity DONE / PROTECTED with monitoring OPEN G9-07/G9-11; Admin protected; Gate 0 CLOSED WITH EVIDENCE; Gate 1 OPEN; Gate 2 NOT STARTED. G1-12 and G1-02 require owner browser acceptance after deployment. No other issue started.


## 28. 2026-09-07 — G1-12 bounded LIVE correction deployed / G1-02 acceptance pending

**G1-12: DEPLOYED / TECHNICALLY VERIFIED / OWNER BROWSER ACCEPTANCE REQUIRED. G1-02: DEPLOYED / TECHNICALLY VERIFIED / OWNER BROWSER ACCEPTANCE REQUIRED.** This supersedes section 27 awaiting-deployment/acceptance-blocked status. Neither issue is DONE / PROTECTED or owner accepted. Gate 1 remains OPEN; Gate 2 NOT STARTED. The owner-approved amendment in section 27 governs the legacy path; earlier policy/deployment evidence remains historical.

Prior current master rows preserved verbatim:

| G1-02 | 1 | High | OPEN — INTEGRATED / TESTED / AWAITING LIVE DEPLOYMENT | Subject-based Google identity and explicit password-confirmed linking integrated on current-main base f63c5b5 in protected durable worktree; no LIVE migration/deployment. | Complete or prove Google provider identity storage and safe account-linking policy. | S0 + S1 + S2 + owner G1-02-IMPLEMENT-A / G1-02-INTEGRATE | Approved policy preserved; Google callback OWNER-CONFIRMED external configuration; deployment separately authorized | Pinned source e4ac3b684a516587f6369da7f609d6ff0422b673; this integration commit, 109 tests / 1565 assertions PASS; sections 24–25; LIVE closure NOT RECORDED |
| G1-12 | 1 | High | OPEN — IMPLEMENTED / TESTED / AWAITING DEPLOYMENT | Legacy Google-created users cannot complete the deployed same-email collision flow without separate password recovery; Google errors render twice. | Session-bound Shrang email-code confirmation before subject linking/login; clear Google Login wording and one error display. | Owner legacy Google Login acceptance defect and explicit policy amendment, 2026-09-07 | Shrang-originated proof of current stored email permits first linking and local verification; never email-only auto-linking | This correction commit; section 27; focused 24 / 263 and combined 133 / 1829 PASS; owner acceptance pending |

Clean pre-deployment main `e2c1b9b0bcfd4bc509497d470be1602ad84c5888` and protected clean durable candidate `3d991050c01392c4bcf16877ceaab7bff209f212` verified; main direct ancestor, exact 21-file correction/governance diff, no migration/dependency/unrelated application change. Correction commit passed focused **24 tests / 263 assertions** and combined Auth/PublicLyricsPrivacy/central safety **133 tests / 1829 assertions** on isolated PHP 8.5.9; no tests against LIVE. Tested branch/worktree remains PROTECTED. No other worktree touched/released.

Existing approved `/usr/local/sbin/shrang-backup` matched tracked source and ran once, 2026-09-07T09:46:41Z → 09:47:43Z. PASS: DB 236673068 bytes; disposable restore of 27 tables in 10 seconds, catastrophic-loss guards; media 1203635616 bytes, 413 files, extraction PASS. Both archive hashes independently reverified against checksum files and manifest. Manifest PASS at exact pre-deployment main `e2c1b9b0bcfd4bc509497d470be1602ad84c5888`. Protected checkpoint `/home/shrang/backups/current/pre_g1_12_deployment_20260907T094743Z/` contains DB/media archives, both checksum files, manifest and backup log; hardlinks preserve it across normal current-backup promotion. Earlier pre-G1-02 checkpoint retained. Backup system preserved previous good files until validation. No recovery/rollback used. PITR still enabled, ROW, sync_binlog=1, retention 259200 seconds; coordinates shrang-bin.000005:265054832 recorded.

Bounded maintenance `2026-09-07T09:54:05.291961+00:00` → `2026-09-07T09:54:56.240590+00:00`, 50.95 seconds including final HTTP validation. Main fast-forwarded only to tested correction `3d991050c01392c4bcf16877ceaab7bff209f212`, no merge commit/file copying. **No LIVE migration**: existing social_identities schema fingerprint and ledger unchanged, identities remained 0 and users 826. Required route/view caches rebuilt as shrang under `/opt/cpanel/ea-php85/root/usr/bin/php`; no config/global cache clear. Deployed files readable and runtime directories writable; permissions unchanged. Actual Shrang FPM PHP 8.5.9, OPcache enabled, validate_timestamps=1/revalidate_freq=2; private direct FPM probe loaded the new controller/service and verified cached script timestamps equal deployed file mtimes. No OPcache invalidation, FPM reload, worker or server restart needed.

Normal HTTPS/TLS health PASS after reopening: homepage/login/Forgot Password 200; Account, no-intent confirmation page and unauthenticated Account Google callback 302 to login. New confirmation GET/POST/resend routes have guest/web protections and separate 30/10/5 per-minute throttles; existing ordinary Google and authenticated linking routes/middleware verified from cached route metadata. Password/verification/reset routes present. No real Google OAuth, code email or arbitrary account action during technical validation. Actual confirmation delivery/legacy-account completion remains owner acceptance, not inferred from route health. Public lyric privacy and detailed security behavior rely on the passing isolated regression.

After HTTP checks schema/identity/user counts unchanged; MariaDB, Redis, Apache, Shrang PHP-FPM, worker and cron active; Redis PONG; recent scheduler executions verified. /tmp 74%, about 978 MiB available, ample root/home capacity. Existing Redis cache/file session/transactional mail configuration retained. Expected operational writes: verified backup and disposable restore database, worktree/test/evidence/Git files, main fast-forward, route/view caches, maintenance state and ordinary HTTP sessions. No LIVE user/account writes by this package, identity backfill/reassignment, real OAuth/provider/Stripe calls, or credit/payment/job/clip/media changes. No application migration or cleanup.

Private operational evidence: `/home/shrang/worktree-evidence/G1-12-DEPLOY/` (preflight, backup summary, actual web-runtime probe, deployment timestamps/routes/HTTP/schema checks). This separate explicit governance commit follows successful technical deployment; it changes no application code. G1-01/G1-09/G1-10/G1-11 remain DONE / PROTECTED; TMP-CAPACITY-01 policy/recovery retained, monitoring OPEN G9-07/G9-11; all earlier issue IDs/history preserved; Admin protected, Gate 0 CLOSED WITH EVIDENCE, Gate 1 OPEN, Gate 2 NOT STARTED.

Next ONLY owner browser acceptance with the designated legacy account: sign out, choose Google Login, reach Confirm your Shrang account without premature login/link, receive the six-digit code at current Shrang email, submit it and reach the same account; confirm subsequent Google Login resolves that subject normally. Confirm code/resend/error wording and single Google error display; Account says Add Google Login and authenticated password proof remains required. Check local email unchanged; successful Shrang proof may verify it, while Google evidence alone does not. No password reset should be required for the normal legacy route. Record actual acceptance/limitations before closing either issue. On callback/email delivery failure preserve safe code/identity data for a bounded correction; never restore email-only auto-login, backfill identities or routinely roll back schema/restore LIVE DB. No next issue/Gate 2 authorization inferred.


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

Prior G1-13 master row preserved:

| G1-13 | 1 | High | OPEN — IMPLEMENTED / TESTED / AWAITING DEPLOYMENT | REGRESSION: G1-09 disabled the established first-line title fallback for hidden lyrics. | Restore one title rule independent of lyrics_public; protect lyric body/excerpt/description privacy. | Owner title-regression report and approval, 2026-09-08 | Explicit title, else first lyric line, else neutral fallback; core behavior requires explicit approval before side-effect changes | This correction commit; 9 / 151 focused and 134 / 1888 combined PASS; deployment pending |


## 2026-09-08 — G1-13 deployed / technical regression protected

**G1-13: DONE / PROTECTED — bounded technical correction deployed and verified.** Owner browser acceptance remains to be performed; no manual acceptance is claimed. This supersedes the prior awaiting-deployment status, preserving all history. Gate 1 remains OPEN; G1-02/G1-12 owner Google Login acceptance still pending; Gate 2 NOT STARTED.

Clean main baseline `80ea7e67d44432dbe2d77f317f03c98ef3c0e8eb` fast-forwarded to exact tested correction `9202c5f78a2d84944d6f606be7a887b49c4eeb81`. Pre-deployment candidate clean/direct child, eight-file scope limited to Clip accessor, synthetic privacy tests and governance. Focused **9 tests / 151 assertions** and combined **134 tests / 1888 assertions** PASS; negative control **1 test / 2 assertions / 1 expected failure**. No tests against LIVE. Existing matching routine backup PASS/checksums verified, no new backup run required or performed. Deployment interval 2026-09-08T04:12:35.397062+00:00 to 2026-09-08T04:12:38.666746+00:00.

Actual private PHP-FPM 8.5.9 probe before/after used only an unsaved synthetic Clip without Laravel boot or DB access. Before: hidden-lyrics blank-title public accessor returned Untitled Clip; after: first lyric line. Owner display_title output preserved. Compiled Clip timestamp equals deployed file mtime; OPcache validate_timestamps=1/revalidate_freq=2. No OPcache invalidation, worker/FPM/server restart. No route/template changes or required cache rebuild; bootstrap PHP cache hashes unchanged, no config/global cache clearing. Existing job display_title semantics unchanged.

Normal HTTPS/TLS: homepage, Discover, login and Forgot Password 200; My Clips/dashboard, Account, synthetic Studio URL, no-intent Google confirmation and unauthenticated Account Google callback 302. Synthetic nonexistent Player slug returned expected 404 (route/error-path health only); actual Player content rendering/title/privacy matrix proven by isolated synthetic tests, no arbitrary real clip/private lyric inspected. Google OAuth start/provider callback not exercised; routes/controllers/services unchanged in Git and passing auth/Google regression. MariaDB, Redis, Apache, PHP-FPM, worker and cron active; Redis PONG before deployment. No acceptance email or OAuth/provider/payment call.

LIVE DB/content writes by package: NONE; migration/backfill: NONE; Google/provider/Stripe: NONE; ownership/permissions changes: NONE; unrelated behavior changes: NONE. Normal HTTP session/log effects and Git/private test/evidence files are the only operational effects. Private evidence: `/home/shrang/worktree-evidence/G1-13/` (synthetic runtime probe, before/after JSON, deployment record). Separate governance-only closure commit follows this verified deployment; final app source remains byte-identical to tested 9202c5f. Protected durable title worktree retained for owner browser acceptance, no worktree cleanup or release. Next ONLY owner browser title acceptance and pending G1-02/G1-12 acceptance; no next issue or Gate 2 started.


## 2026-09-08 — Gate-1 owner acceptance / consolidated audit intake

Ajmal explicitly confirms browser acceptance of G1-02 Google Login, G1-12 legacy Google Login email-code migration, and G1-13 original title fallback restoration: Google Login works; title fallback works. **G1-02, G1-12 and G1-13: DONE / OWNER ACCEPTED / PROTECTED.** This owner decision supersedes all earlier pending-acceptance statuses, which remain preserved as historical evidence. No additional manual scenario coverage is invented. These issues are not reopened. Core/established behavior cannot change as a side effect without plain-language explanation and explicit owner approval.

Baseline main clean at 9d3cc44a0e8c1f8d8e220b60f1499c34e0fdb6bb; MariaDB, Redis, Apache, PHP-FPM, worker and cron active; Redis PONG. Authority: canonical v3.1 and current owner decision, existing-first, read-only before implementation, one Gate, protected working behavior, persistent issue tracking. Owner authorizes one consolidated read-only G1-03–G1-08 audit and one explicit governance-only acceptance/audit commit. No application/server fix, DB write, deletion, upload, migration, deployment or provider call authorized. Gate 0 CLOSED WITH EVIDENCE; Gate 1 OPEN; G1-01/09/10/11 DONE / PROTECTED; Admin COMPLETE / PROTECTED; Gate 2 NOT STARTED.


## 2026-09-08 — Consolidated G1-03–G1-08 read-only audit / G1-14 intake

This is the current requirement-level audit, appended after owner acceptance above. Earlier master rows and pending-acceptance statements are preserved history, superseded by these dated entries. No implementation or Gate closure is claimed. Baseline main 9d3cc44a0e8c1f8d8e220b60f1499c34e0fdb6bb; only six authorized governance files changed during audit. Host inspection used the real host namespace, not sandbox overflow IDs. Authority: v3.1 §§2–5 and §10, current explicit consolidated-audit instruction. No application tests executed; prior 134 tests / 1888 assertions are existing G1-13 Auth/Google/privacy/safety evidence, not new deletion/upload coverage.

### Current disposition

| ID | Priority | Current status | Exact remaining closure work |
|---|---|---|---|
| G1-02 | High | DONE / OWNER ACCEPTED / PROTECTED | None; owner Google Login acceptance recorded above. |
| G1-12 | High | DONE / OWNER ACCEPTED / PROTECTED | None; owner legacy email-code flow acceptance recorded above. |
| G1-13 | High | DONE / OWNER ACCEPTED / PROTECTED | None; owner title fallback acceptance recorded above. |
| G1-03 | Critical | OPEN / UNFINISHED; OWNER DECISION REQUIRED | Recoverable deletion, in-flight/payment guards, privacy-safe financial/evidence retention and schema semantics. |
| G1-04 | High | OPEN / VERIFIED MISMATCH | Fix bounded temp write-path mismatch; establish scheduler/deploy/runtime standard and verify it. |
| G1-05 | High | OPEN / EVIDENCE HARDENING | Explicit secure-cookie/deployment proxy standard and isolated spoofed-header/session matrix; actual public session cookie is secure. |
| G1-06 | High | OPEN / UNFINISHED | G1-14 urgent executable-extension correction plus upload failure/replacement and limit consistency proof. |
| G1-07 | High | OPEN / OWNER DECISION REQUIRED | Approve root/password access policy with tested alternate/recovery access; prove effective layered SSH protection without redundant tooling. |
| G1-08 | High | OPEN / SPECIFIC DEPENDENCIES ONLY | G1-14/G1-06 upload safety and G1-04 runtime write safety, plus assembled closure evidence; preserve completed security controls. |
| G1-14 | Critical | OPEN / URGENT | Newly verified upload extension/Apache-FPM mismatch; prevent executable upload storage and executable delivery across HTTP methods. |

### G1-03 — Account deletion

EXISTS / protect: authenticated DELETE /account, CSRF form, current_password validation, explicit browser confirmation; auth owner resolved from session, not submitted user ID. AccountController::destroy calls MediaStorageService::deleteClipAssets before deleting user, stops on returned cleanup failure, logs out and invalidates session/regenerates CSRF token after deletion. MediaStorageService::deleteAsset preserves files with another asset reference, records delete_failed on filesystem false return, and removes an asset row only after storage removal/safe shared reference. These are useful partial safeguards, not full account-deletion closure.

LIVE foreign-key metadata was read through PDO in an explicitly READ ONLY transaction, rolled back without writes. CASCADE from users: clips, generation_jobs, media_assets, credit_reservations, credit_transactions, payment_orders, social_identities, clip_likes and clip_features.featured_by. Clip cascades: media_assets, reels, clip_features, clip_likes and clip_stats. No restrict/retention barrier exists on these relationships. Account credit_balance disappears with users. Refund/dispute history is handled through payment_orders, credit_transactions and webhook_events; payment-order and credit-history cascades can destroy the local evidence needed by later callbacks. TopUpCreditsAction returns when order/user is absent; AdjustPurchasedCreditsAction also relies on retained orders/users/transactions. No separate refund retention policy can be inferred.

No LIVE foreign keys were returned for audit_logs, ai_usage_logs, clip_reports, webhook_events or sessions. Source confirms moderation reporter/target/admin references, audit actor/target/before/after/IP/user-agent, AI user/job references, and full signed webhook payloads remain without account-deletion anonymization. Generation-job clip_id is not a LIVE FK. These retained records need a privacy-safe retention policy, not blanket deletion. Social identities correctly cascade; no Google implementation change is required.

OPEN: no deletion-intent state, no account-level locking/in-flight job exclusion, no reservation/pending-payment guard, no coordination with workers already holding clip/job data, no durable cleanup plan/retry/recovery, and no account-wide transaction. Media rows/files are removed incrementally, so later failure leaves a surviving account partially stripped of media; filesystem removal cannot be undone by a DB rollback. Pending/running workers can race this cleanup. Full content copies in queued job parameters and signed webhook payloads require retention handling; no payloads were inspected. Session/cache cleanup beyond current-session invalidation is not comprehensively proven. No account-deletion end-to-end failure/race/financial-retention suite found in inspected tests; existing media deletion unit/feature coverage does not close this gap.

URGENT risk under existing G1-03: reachable account deletion can destroy financial evidence and encounter partial media loss. No account was deleted and no actual customer loss is claimed. Owner decisions: unused-credit/pending-payment/dispute treatment; retained financial/audit/moderation/webhook fields and periods; anonymization vs hard deletion; cancellation/wait policy for generation; recoverable deletion UX. Smallest safe interim package is explicit fail-closed guards before any cleanup when lifecycle/financial state is unsafe, with owner-approved visible behavior. Full closure requires the approved lifecycle/retention design and likely schema migration; do not guess policy or repair finance under Gate 2.

### G1-04 — Actual runtime and deployment paths

Actual Shrang PHP-FPM child observed UID/GID 1006:1007; pool shrang_com configured shrang:shrang, on-demand; masters 0:0. Worker PID 2543571 actual 1006:1007 and service User/Group shrang, active. Scheduler runs every minute from root crontab without application-user switching; root scheduler identity is verified, not inferred from filesystem mapping.

storage/framework, cache/sessions/views, storage/logs, bootstrap/cache, public media: 1006:1007 directories 0755. Private media parent/private: 1006:1007 0700. Durable worktree/evidence roots: 1006:1007 0700. Shrang write/traverse test-only checks PASS for views/logs/bootstrap/public/private/worktree/evidence roots. Aggregate sampled existing framework/log/cache file owners are 1006:1007 (modes 0644/0664/0755); no raw file contents or private names printed. Deployed app/Models/Clip.php is root:root 0644 and readable; that alone is not a runtime failure, but deployment-created ownership needs an explicit standard. No ownership was changed.

CONFIRMED mismatch: configured media_temp is storage/app/media/temp, root:root 0700, no files observed, Shrang write/traverse FALSE. GenerateReelJob uses this disk for overlays. This is existing G1-04/G4-11, not a new issue ID or Gate-4 package. Uploads use PHP upload temp before saving directly to covers/uploaded-videos on visibility-selected disks; explicit PHP upload_tmp_dir not found in inspected pool/global config, so actual FPM temp-dir effective value remains unproven. No upload/write probe performed. Root scheduler may create mixed ownership in future; no such current framework/log/cache mismatch found.

cPanel serves /home/shrang/public_html with PHP85; its index references current Laravel vendor/bootstrap. LIVE public_html/storage resolves to current Laravel public media. The repository's own public/storage still points to historical staging, already G4-12; do not confuse these two mappings or claim the live public link is broken. Runtime standard remains incomplete: exact writer identity/umask, scratch paths, scheduler user, immutable deploy files vs writable runtime directories, cache rebuild identity and no broad recursive chown. Package B must use bounded exact paths and preserve TMP-CAPACITY-01 roots/global cleanup policy.

### G1-05 — Cookies, HTTPS, proxy and session

Effective cached configuration: APP_DEBUG false; session file driver, lifetime 120 minutes, expire_on_close=false, secure=null, http_only=true, same_site=lax, JSON serialization. Actual normal HTTPS /login response sets session Secure + HttpOnly + SameSite=Lax and 7200-second Max-Age. XSRF-TOKEN is Secure/SameSite=Lax and intentionally JavaScript-readable; its lack of HttpOnly is not a defect. No cookie values retained or printed. HTTP apex and HTTP/HTTPS www redirect 301 to HTTPS apex; HTTPS apex 200. Spoofed X-Forwarded-Proto http/https headers on HTTPS did not remove Secure or change 200 behavior. No HSTS header observed; defense-in-depth decision, not proof of current plaintext session leakage.

bootstrap/app.php uses Laravel standard web middleware/CSRF; no broad trustProxies override. Installed TrustProxies does not trust arbitrary senders absent configured proxies; direct Apache TLS/FPM deployment explains working HTTPS. Login/Google proof paths regenerate sessions; logout/inactive enforcement invalidate and regenerate tokens. Existing protected auth suites cover these. No LIVE login/provider action in audit. No demonstrated insecure-cookie/forwarded-HTTPS bypass. OPEN is explicit secure=true deployment guarantee and documented actual trusted proxy topology (do not add wildcard trust), plus future isolated direct/proxied/spoofed header/CSRF/session tests. Dedicated browser/proxy-origin matrix is not newly proven here.

### G1-06 and new G1-14 — Uploads

Audio: disabled; authenticated /create/upload redirects with unavailable notice and never handles a file. Keep disabled; no audio/browser-recording activation authorized.

Cover: enabled, auth/central active+verification middleware and ClipPolicy owner-only update; mimes jpg/jpeg/png/webp, max 5120 KiB; random 8-character suffix; getimagesize validates dimensions after storage; canonical size/checksum; private/public visibility selects disk. Video: enabled by allowlisted LIVE admin setting, configured 200 MiB, formats mp4,mov,webm; owner authorization; MIME-guessed extension validation, random suffix; ffprobe requires width/height/duration >0, timeout 15 seconds; canonical size/checksum. Audio of uploaded video is not used for final soundtrack. Neither upload route has dedicated rate limiting. Moderation-state/publishing rules are inherited, but upload replacement on an already public clip is not quarantined before validation/record creation.

Both preserve the CLIENT extension instead of deriving a known safe extension from validated media type. Laravel validateMimes uses MIME inference and a PHP-extension blocklist, so plain PHP masquerading as media is normally rejected. However, the installed blocklist enumerates php/php3/php4/php5/php7/php8/phtml/phar and omits php6. Shrang Apache FilesMatch accepts php[0-9]* and the actual PHP85 pool security.limit_extensions explicitly includes .php6. public_html/storage points to the actual public media disk. LIVE media rewrite routes GET/HEAD through Laravel but leaves other methods to normal existing-file handling.

**G1-14 — CRITICAL / OPEN / URGENT; classification EXISTS BUT BROKEN/RISKY.** Source/config evidence establishes a validation/handler mismatch: structurally valid image media retaining executable .php6 could reach FPM through a non-GET/HEAD request. Cover getimagesize/MIME checks do not establish absence of embedded PHP. Video has the same client-extension mechanism; exploit payload feasibility was not exercised. This is a potential remote-code-execution path, not a claim that exploitation occurred. No upload, payload execution or offensive runtime test was performed. Dependency: G1-06/G1-08; owner source: this authorized audit, 2026-09-08. G1-14 was unused at intake. Closure: canonical safe media extensions, executable-extension rejection independent of framework list, no-script storage delivery across methods, isolated negative controls and authorized synthetic runtime proof before DONE. Preserve owner upload capabilities, private media, Google/auth/credits and core behavior; no emergency fix authorized by this audit.

Other G1-06 gaps: files are written before structural validation; ordinary invalid-media returns attempt deletion but do not prove deletion succeeded; ffprobe timeout/exception, getimagesize warning/exception, checksum/DB/clip-update failure lack compensating cleanup. Old assets are retired before new row creation without transaction/clip lock; failure or concurrent uploads can leave no primary/multiple primaries, orphan files or inconsistent cover pointer. Old physical media is retained as retired lifecycle state, not automatically a defect; retention policy stays separate. No image pixel/decompression budget or video resolution/duration cap beyond positive checks. Limits differ: app video setting 200 MiB, cPanel document-root php.ini/.user.ini upload 110M/post 120M; global PHP defaults 2M/8M are overridden by these files when applied. Actual FPM ini merge/browser large-upload proof remains UNKNOWN (no upload/probe file created). Do not claim 200 MiB is effectively usable. Smallest closure unifies safe ingest/cleanup/replacement and proves size/resource/rate-limit boundaries without changing generation/storage architecture.

### G1-07 — Server access layers

Effective sshd -T and root connection context: PermitRootLogin yes, PasswordAuthentication yes, PubkeyAuthentication yes, AuthenticationMethods any, KbdInteractiveAuthentication no, PermitEmptyPasswords no, UsePAM yes, MaxAuthTries 6, MaxStartups 10:30:100, LogLevel INFO. sshd active/enabled. Last-24h journal aggregate: 156 failed-password lines, 2 accepted-password lines, 0 accepted-publickey lines. No account/IP/raw log lines inspected or printed and no assertion of unauthorized success.

CSF TESTING=0; LFD active/enabled, LF_SSHD=5 and LF_SSHD_PERM=1, permanent blocking enabled. Active inspected firewall table defaults INPUT/FORWARD/OUTPUT DROP, 614 rules with 222 drop/1 reject rules; SSH accept rules present. Legacy-table coexistence warning means no exhaustive dual-stack/legacy-path acceptance matrix claimed. cPHulk service active (systemd unit disabled is not proof of disabled cPanel-managed protection), enabled marker present; verified local load_cphulk_config API returns is_enabled=1, ip_based_protection=1, max_failures_byip=5, 15-minute IP period, excessive brute-force firewall block enabled. PAM password-auth/system-auth include pam_hulk. Username/root-username protection off, notify_on_brute off; not equivalent to no IP protection. Initial wrong read API name returned failure; corrected using local API source, no config write.

fail2ban installed/enabled but inactive; firewalld masked/inactive. Existing CSF/LFD/cPHulk cover the failed-login/firewall role; do not start redundant competing tools solely to satisfy a checkbox. Genuine hardening gap/policy decision: root password access remains allowed; verified working alternate administrator key and out-of-band recovery access are UNKNOWN. Owner must approve key-only/root policy after recovery access validation. No account-takeover or compromise proven. No SSH/firewall/cPHulk/fail2ban changes performed.

### G1-08 — Specific security closure evidence

Protected evidence retained: effective debug false; source-level diagnostic prevention and FailurePresentationService allowlisted errors, model mutators for webhook/job/AI diagnostics, provider status/class-only logging; webhook signature checked before create/dispatch and rechecked by worker, configured signing secret presence verified without disclosure; private media ownership/visibility/moderation/download gates and no-store/nosniff responses; enabled local verification, active-account middleware; auth throttles, owner-accepted Google subject/legacy confirmation safety, reset privacy, replacement-email verification, owner-accepted title fallback with hidden lyric body/descriptions, working HTTPS. ProcessWebhookJob assigning getMessage is sanitized by WebhookEvent mutator, so it is not recorded as a new raw-storage leak. No private historical logs/provider bodies/webhook payloads were read; M-02 historical retention is unchanged.

G1-08 remains OPEN only for upload safety G1-14/G1-06, runtime write-path G1-04 and consolidated security closure proof; it does not reopen G1-01/02/09/10/11/12/13. No blanket all-security-passed claim and no new test execution. Financial lifecycle consequences stay bounded to account deletion G1-03, not Gate-2 feature work.

### Consolidated next packages and validation plan

**Package A — application/media lifecycle safety, urgent G1-14 first.** Canonical safe upload suffixes, defense against executable formats, failure cleanup/transactional replacement and concurrent-primary handling under G1-06; coordinate minimum no-execution web-serving boundary with B if source requires. Do not delay urgent containment for broad retention policy. Include bounded G1-03 pre-cleanup guards only after the visible denial policy is approved; full deletion implementation follows C's decision. Tests: mandatory isolated SQLite :memory:/sentinel/no network; synthetic media extension vs executable-handler negative control, auth/nonowner/private/public, ffprobe timeout, DB/storage failures, replacement/concurrency and no content mutation on refusal; existing Auth/Google/privacy/media/signature regressions. No LIVE uploads until separately authorized synthetic fixture acceptance. Migration NO for urgent upload correction/guards; full deletion migration likely YES after approved retention design. Recovery: verified matching DB/media backup for deployment; fresh verified backup mandatory before any approved schema/data mutation. Owner acceptance: normal cover/video upload/replacement, safe error paths, preserved Google/title/core behavior, any changed deletion UX.

**Package B — exact server/runtime configuration and evidence.** G1-04 media/temp writer ownership + scheduler identity/umask/deploy-cache standard; G1-05 explicit secure-cookie/proxy topology; G1-07 approved SSH access policy, reuse CSF/LFD/cPHulk; serving-path no-execution protection supporting G1-14 if needed. No blanket chown or unapproved SSH lockout. Tests: config lint; test-only runtime access checks then separately authorized scratch writes under real FPM/worker identities; isolated session/proxy tests; safe cookie/redirect/browser matrix; alternate key plus recovery console proof before SSH reload, existing session retained, no brute-force production test. Migration NO. Recovery: exact config backups/rollback and existing app recovery evidence; no routine DB restore. Owner acceptance required for access-policy changes; runtime/browser functional checks for write paths. No worker/scheduler/config change in this audit.

**Package C — combined owner policy decisions feeding A/B.** Account deletion financial/audit/moderation/webhook retention/anonymization, credits and in-flight operation handling; root/password/key policy and recovery method. Do not infer retention periods or automatic refunds. No tests/migration/backup needed for decision-only record; later implementation inherits A/B validation and backup gates. Preserve acceptance of existing features.

Recommendation: authorize Package A urgent G1-14/G1-06 closure first, with any exact required serving-rule protection in the same bounded security correction; obtain C decisions while unrelated implementation remains stopped, then full G1-03 deletion and B runtime/access closure. Urgent risks: G1-14 potential executable-upload path; G1-03 financial-evidence loss/partial deletion risk. No active exploitation, private lyric leak or observed customer loss claimed.

### Audit safety / closure

Changes limited to canonical v3.1 and five registers. Only allowlisted cached settings/admin configuration and LIVE schema metadata read; explicit read-only transaction rolled back. No DB writes, account changes, uploads, permission/config edits, application tests, provider/Google/Stripe calls, queue operations, migration, deployment or server restart. Normal GET session/log and local cPanel read-API operational effects are not configuration changes. No worktree creation or cleanup. Commit is one explicit governance-only owner-acceptance/audit package. All historical entries/IDs retained. Gate 1 CLOSED: NO. Remaining work G1-03–G1-08 and G1-14, organized as A/B with C decisions. Gate 0 closed, Admin protected, accepted G1-02/12/13 protected, Gate 2 NOT STARTED. STOP after evidence commit; no fix implemented.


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


## 2026-09-08 — Gate 1 Package B deployed technical closure

**G1-04, G1-05, G1-06 and G1-08: DONE / PROTECTED within their Gate-1 technical requirements. Gate 1 remains OPEN.** Latest controlling evidence supersedes earlier OPEN/PARTIAL rows without deleting them. G1-03 account-deletion/retention policy and G1-07 SSH/root-access policy remain OPEN / OWNER DECISION REQUIRED for Package C. No Package C or Gate-2 implementation started. G1-14 remains DONE / PROTECTED; G1-02/G1-12/G1-13 remain DONE / OWNER ACCEPTED / PROTECTED. Gate0 closed and Admin protected.

| Requirement | Verified result |
|---|---|
| G1-04 | Empty media/temp root corrected0:0/0700 to1006:1007/0700; existing root cron now runs the same PHP8.3 scheduler every minute through runuser shrang. Natural process3930494 observed all real/effective/saved UID1006/GID1007. FPM1006:1007 PHP8.5.9 and worker1006:1007 PHP8.3 unchanged. Runtime standard and exact permissions documented. |
| G1-05 | Production Secure default explicit; cached-config comparison shows only session.secure changed null→true. Cookie name, driver, lifetime, path/domain, HttpOnly and SameSite unchanged. Effective HTTPS flags, forwarded-header handling and HTTP/www redirects PASS. No unnecessary TrustProxies or Google/session product redesign. |
| G1-06 | Configured200MiB video limit now matches scoped PHP200M upload/201M POST and existing localized hint. Cover5MiB and supported formats retained;40MP image security ceiling, existing15s ffprobe timeout, distinct upload-only10/minute user throttle and120s shared Redis processing lease. Final primary authority remains existing row-lock transaction. Contention, two replacements, rollback and failed-delete audit visibility proved in isolation. |
| G1-08 | Technical dependencies above closed; debugfalse, sanitized diagnostics, webhook signatures, media authorization, active/verified access, auth/Google throttling, subject-based identity, reset/email-change privacy, title/lyric privacy, HTTPS and executable-upload protection remain evidenced. G1-03/G1-07 stay distinct owner-policy requirements. |

Detailed evidence: [G1 Package B](G1_PACKAGE_B_EVIDENCE.md) and [runtime standard](SHRANG_RUNTIME_STANDARD.md); register links resolve via docs root. Exact tested application deployment5d5508e0342fcd4c53d69e3341e5bb66c6e928cf, ff-only from2315796ef1995be5324abdfa83eb3803695d6491 at2026-09-08T06:46:00Z. Main was clean and unchanged before deployment. This later entry is governance-only; no second application deployment.

Focused63 tests/372 assertions PASS; combined271 tests/2500 assertions PASS; isolated Apache151 assertions PASS. The already-recorded obsolete Admin wording assertion is the only deliberate exclusion from the expanded combined set; Admin is not changed or reopened. Tests serialized after an overlapping fake-storage run was discarded. Mandatory testing sentinel, SQLite :memory:, no LIVE .env/config and unshare network isolation held throughout. Deterministic contention is not represented as a real parallel MySQL stress test.

Backup ran ONCE, PASS;2026-09-08T06:37:38Z manifest exact predeployment2315796ef1995be5324abdfa83eb3803695d6491; independent DB/media checksum PASS;27-table disposable restore PASS10s; media verification PASS. Private recovery checkpoint pre_g1_package_b_20260908T063930Z retained. No LIVE restore/migration.

Only Shrang cPanel per-vhost user directives changed through supported LangPHP API: php.ini/.user.ini and matching .htaccess limit values. cPanel also relocated one byte-identical PHP8.5 handler block; normalized review proves no other rule change. Cron syntax and Apache syntax PASS; global Apache/vhost configuration hash unchanged. No service reload/restart needed. Required config/route/view caches rebuilt as1006:1007; no config-clear testing shortcut. Private FPM confirms compiled source freshness,200M/201M limits,256M memory, Securetrue and debugfalse.26 safe HTTP checks PASS;8 services active; RedisPONG. Guest Account/Studio/verification/Google-confirmation routes protected; nonexistent Player/media404 and fileless upload419 are healthy boundary checks, not real-user media acceptance. Hidden/private content access remains proven by isolated media tests, not real-content inspection. Normal cover/video browser acceptance remains for owner; no OWNER ACCEPTED claim invented.

**Gate-4 mapping, not Gate-4 implementation:** automatic orphan repair/retention and broader generation/visibility/delete concurrency remain in existing G4-01/G4-04/G4-05/G4-07; failed-delete detection is covered by the existing read-only media:audit and fixed upload_cleanup_failed diagnostic. No second cleanup subsystem or vague duplicate G1-06 dependency. G4-11's exact physical temp-root mismatch is corrected by this G1-04 evidence; Gate4 as a whole remains NOT STARTED. No persistent issue ID removed or new issue invented.

Owner rule preserved: core/established Shrang behavior must not change as a side effect without plain-language explanation and explicit owner approval. Package B changes only authorized technical safeguards; account deletion, SSH/firewall, Google/title behavior, payments/credits, generation/jobs/providers, Admin/moderation/translations are untouched.

Safety: LIVE application DB/user/content writes by implementation/probes NONE; migrations NONE; provider/Google/Stripe calls NONE; no real uploads, forced scheduler execution, jobs, account actions or media cleanup. Approved backup uses its disposable restore DB; isolated tests use synthetic SQLite/files; ordinary HTTP session/log/cache effects and normal pre-existing cron activity are distinct. Private evidence root `/home/shrang/worktree-evidence/G1-PACKAGE-B` retained. Candidate `/home/shrang/worktrees/g1-package-b`, branchg1-package-b, baseline2315796 remains PROTECTED: clean tracked state/no active process references, but ignored diagnostic logs and test artifacts retained pending private retirement review. No force removal or unrelated worktree cleanup.

STOP: next boundary is Package C owner decisions only—G1-03 financial/audit/media retention and deletion/in-flight handling; G1-07 root/password/key-access and recovery policy. Do not begin either or Gate2 in this package.


## 2026-09-08 — G1-03 owner-approved deletion/financial retention candidate

Owner policy APPROVED: remove account access, social identity, clips/content/personal media; retain only minimized financial/refund/dispute/credit and necessary security/operational truth; block unfinished operations; recover safely; preserve current-password authentication. No reversible email/name substitute. Core behavior changes require plain-language explanation and explicit owner approval.

**G1-03 IMPLEMENTED / TESTED / AWAITING LIVE DEPLOYMENT — NOT DONE.** Durable protected branch/worktree g1-03-account-deletion starts at ef79acc9f5aa65ca05eef31bd998a55258146346. Controlled nullable financial FKs and random historical reference preserve accounting; transactional blockers, reversible private staging, minimized evidence, session invalidation and explicit recovery are implemented/tested only. No LIVE deployment/migration/account/financial/media action.

**G1-07 OWNER-AMENDED / DEFERRED DURING ACTIVE DEVELOPMENT; NOT DONE.** Owner requires current SSH/root password access for development. No SSH change or inferred permanent security closure. This newer explicit decision supersedes prior policy-pending status without rewriting history.

Focused38 tests/238 assertions and combined350 tests/3103 assertions PASS, zero failures/errors, final serialized UTC08:36:46/08:37:03 after final code corrections. Private timestamped logs and source hashes retained. SQLite :memory:, mandatory sentinel, clean environment and network namespace isolation. Only previously documented obsolete Admin wording exclusion; protected tests unchanged. No claim of concurrent MariaDB stress or LIVE migration verification.

See [G1-03 implementation, retention matrix, exact evidence and deployment/recovery plan](G1_03_ACCOUNT_DELETION_EVIDENCE.md). G1-04/05/06 (Gate1 scope)/08/14 remain DONE / PROTECTED; G1-02/12/13 remain owner accepted/protected. Admin protected. Gate1 OPEN; G1-03 awaits bounded owner-approved deployment and acceptance. Gate2 NOT STARTED. No new persistent issue required; findings belong to existing G1-03. Historical entries preserved.


## 2026-09-08 — G1-03 deployed; owner acceptance remains required

**G1-03 DEPLOYED / TECHNICALLY VERIFIED / OWNER ACCEPTANCE REQUIRED — NOT DONE / PROTECTED.** Authorized application `39f088c08c66a77a68db6c149623142dfb618691` deployed ff-only from clean main `ef79acc9f5aa65ca05eef31bd998a55258146346`. Fresh backup PASS, manifest exact baseline, DB/media checksums PASS, catastrophic guard PASS, disposable restore11s PASS, media PASS; checkpoint `/home/shrang/backups/current/pre_g1_03_deploy_20260908T085045Z` retained.

Only migration2026_09_08_080000_support_safe_account_deletion applied (batch15) after22-statement bounded preview. Intended nullable financial user FKs/SET NULL, indexed pseudonymous references and recovery journal verified. No data deletion/backfill. Users838, orders13, credit transactions51, reservations101, identities11, clips543, media assets362, jobs779 and features30 unchanged by counts and original-row fingerprints;413 media-file metadata entries unchanged; account_deletions0. No final Delete Account request submitted.

Temporary Shrang-only Account mutation guard 2026-09-08T08:54:20.477567+00:00→2026-09-08T09:16:51.316233+00:00; homepage remained available. Apache syntax/graceful activation and removal PASS, global vhost config unchanged. View cache rebuilt as shrang; config/route caches unchanged. FPM14 class freshness checks PASS; necessary graceful worker refresh PASS;18 GET checks,7 route registrations,8 services, Redis and natural scheduler evidence PASS. Existing isolated38/238 and350/3103 passing sources verified by hashes; no implementation rerun or code change.

**G1-07 OWNER-AMENDED / DEFERRED DURING ACTIVE DEVELOPMENT, NOT DONE**, unchanged owner requirement for current SSH/root password access. All owner-accepted Google/title and other completed Gate1/Admin protections preserved. Gate1 remains OPEN. Gate2 NOT STARTED.

See [full deployment evidence, row matrix, safety and owner browser steps](G1_03_ACCOUNT_DELETION_EVIDENCE.md). No real account, financial, content, media or identity mutation; only authorized DDL/ledger and deployment/runtime/evidence effects. Owner acceptance not inferred; any end-to-end LIVE deletion requires an explicitly designated disposable synthetic account, never a real customer. History preserved; no new persistent issue.


## 2026-09-08 — G1-15 HIGH / OWNER-ACCEPTANCE UI CORRECTION

**G1-15 — HIGH — IMPLEMENTED / TESTED; deployment verification pending.** G1-15 was unused at intake. Owner browser review found G1-03 technically safe deletion still used a generic browser-native final confirmation, which did not clearly present the approved Shrang deletion policy. Classification: EXISTS BUT INCOMPLETE. Owner explicitly authorizes this bounded confirmation UI correction, isolated tests, commit and same-package ff-only deployment; no new preflight approval loop.

Required behavior: Shrang-native destructive confirmation with clear permanent-deletion and minimized-retention wording. Replace only Account view inline `onclick` browser confirmation with the existing Studio/Create dialog classes. Cancel/Escape dismiss without submission, restore trigger focus; initial focus is Cancel, keyboard focus stays within the dialog. Backdrop clicks neither dismiss nor move focus outside. Password remains required on Account. Confirm disables controls and uses a synchronous latch before native submission of the existing POST form/DELETE override, CSRF and password, exactly once. No backend, route, shared CSS, translation, schema or config change.

Focused **40 tests / 258 assertions PASS**; existing combined Gate-1/G1-03 suite **352 tests / 3123 assertions PASS**; isolated Chromium **3 scenarios / 106 assertions PASS** (desktop/mobile/RTL, click/Enter, cancel/Escape, focus, repeated opening/confirmation clicks, intercepted native form payload). Existing wrong-password, deletion blockers/retention/recovery, Google, auth/verification/reset, privacy/upload and included regression coverage preserved. Same previously documented obsolete Admin wording exclusion; no new exclusions. All tests use APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, SQLite :memory:, clean environment, no LIVE .env/config, fake providers and network namespace isolation. Browser requests intercepted locally; remote font stylesheets stubbed. Two initial historical-source negative controls hit exact-worktree Git trust errors, resolved in runner without changing backend/tests; browser testing corrected second-opening-click backdrop dismissal/focus before final PASS.

**G1-03 remains DEPLOYED / TECHNICALLY VERIFIED / OWNER ACCEPTANCE REQUIRED. G1-07 remains OWNER-AMENDED / DEFERRED during active development. Gate 1 OPEN; Gate 0 CLOSED WITH EVIDENCE; Gate 2 NOT STARTED.** No owner acceptance inferred. Exact next step after technical deployment: one disposable-account end-to-end owner deletion test.

See [bounded UI evidence and deployment record](G1_15_DELETE_CONFIRMATION_EVIDENCE.md). History preserved. LIVE application DB writes/account deletion/provider/Google/Stripe calls/migrations/server-config/unrelated changes NONE. Normal anonymous GET session/log effects are separate from business data writes.


## 2026-09-08 — G1-15 deployed / technically DONE / PROTECTED

**G1-15 HIGH / OWNER-ACCEPTANCE UI CORRECTION: DONE / PROTECTED technically.** Application `0a095740456cc82963ed1cd60959d6b764875dc4` deployed ff-only from verified clean main `4016b8b7748e4a71985d4ce44f31caa9e49cd46f`; exact candidate source hashes match passing focused40/258, combined352/3123 and Chromium3/106 evidence. This following closure commit changes governance only. No application/backend/route/schema/server-config drift.

Views rebuilt as shrang1006:1007; exact compiled Account template opcode refreshed and timestamp/source hash verified through private PHP8.5.9 FPM probe that exits before Laravel/DB. Dialog markup, policy wording and absence of browser confirm/alert verified in deployed template. All bootstrap/config/route PHP cache hashes unchanged; no config clearing, asset build, service/worker restart. Worker PID3968366 remains from05:07:57 AST.

Final live validation UTC2026-09-08T20:08:25Z: home/login/forgot-password/Discover200; Account guest boundary302; Google start/confirmation/no-code callback and Account Google callback302; zero redirects followed. Nine checks PASS, eight services active, Redis PONG. Authenticated Account rendering and dialog interactions are proven on exact-source isolated synthetic HTML, not a LIVE customer session; no real account selected. First curl pass followed the Account login redirect through local curl defaults; final checks use `-q`, and no Google destination was followed.

**G1-03 remains DEPLOYED / TECHNICALLY VERIFIED / OWNER ACCEPTANCE REQUIRED; owner accepted NO. G1-07 OWNER-AMENDED / DEFERRED. Gate 1 remains OPEN; Gate 0 CLOSED WITH EVIDENCE; Gate 2 NOT STARTED.** Exact next step: one disposable-account end-to-end owner deletion test. This technical UI closure does not accept G1-03 or close Gate1. No next issue begun.

LIVE application DB/user/content writes NONE; real deletion NONE; migration NONE; provider/Google/Stripe calls NONE; unrelated changes NONE. Expected writes only Git/governance, private synthetic evidence, view/opcode cache and ordinary anonymous HTTP session/log/rate-limit effects. Private evidence `/home/shrang/worktree-evidence/G1-15-DELETE-CONFIRMATION`; all history preserved.


## 2026-09-08 — G1-16 / G1-17 Google deletion and reset compatibility intake

Gate 1, HIGH, owner-authorized coherent implementation/test/deployment package; baseline clean main a2763123a664788d730c53df664bd4a35c06b26d. G1-16 and G1-17 were the next unused Gate-1 IDs at intake.

- **G1-16 OPEN / EXISTS BUT INCOMPLETE:** owner-discovered password-only deletion dead end for linked Google users. The legacy six-digit code proved ownership of the current Shrang email; it did not create or reveal a password. Google-authenticated users may legitimately not know a Shrang password. Add deletion-specific recent linked-subject proof through the existing authenticated callback, preserving password alternative and G1-03 backend/G1-15 final dialog.
- **G1-17 OPEN / EXISTS BUT BROKEN:** owner reports Forgot Password email not received. Source inspection finds ResetPassword returns a custom Mailable without recipient binding, unlike working verification/Google confirmation notifications. Laravel MailChannel sends custom Mailables directly without injecting the notifiable recipient. Investigate real mail path and prove correction with synthetic transport-level tests; preserve G1-11 neutral response, throttle, expiry, and eligibility.

Durable worktree /home/shrang/worktrees/g1-google-delete-reset-compat, same-named branch, exact baseline above, purpose only this compatibility correction; PROTECTED pending deployment/evidence retirement. No migration or new owner policy required by inspected implementation. G1-02/G1-12 DONE / OWNER ACCEPTED / PROTECTED unchanged; G1-03 owner accepted NO; Gate 1 OPEN; Gate 2 NOT STARTED. Closure/tests/deployment not yet claimed. History append-only.


## 2026-09-08 — G1-16 / G1-17 compatibility correction technically verified

**G1-16 and G1-17: IMPLEMENTED / TESTED / AWAITING DEPLOYMENT.** Owner authorizes the exact commit and same-package ff-only deployment. G1-16 adds five-minute, session/user/identity-bound Google deletion proof through existing /account/google/callback. Callback intent is explicitly link or delete, expires in five minutes, is pulled once, and retains Socialite state plus shared-cache replay rejection (ten-minute consumed-state marker). Only the same already-linked subject succeeds; provider email is irrelevant; no new identity/relink or Google token/raw payload storage. Final deletion still invokes unchanged G1-03 service and G1-15 Shrang dialog; correct password remains an alternative. Successful deletion consumes proof and invalidates session. Other privileged actions cannot use this proof.

**G1-17 Shrang bug YES:** ResetPassword custom Mailable omitted recipient binding. Laravel MailChannel dispatches a custom Mailable directly; unlike MailMessage, it does not inject the user's address. Exact fix: bind routeNotificationFor('mail', notification), as the working verification notification already does. No broker/controller/recovery-policy redesign. G1-11 account-neutral response and fixed-only exception logging unchanged. Exceptions do not emit PasswordResetLinkSent or return RESET_G1_GOOGLE_DELETE_RESET_COMPAT_EVIDENCE.md_SENT; failed requests retain the original short token cooldown. Existing active/inactive reset eligibility is unchanged and reset never activates an account. Broker throttle60 seconds, expiry60 minutes and one-time token behavior preserved; synchronous notification, so Redis queue is not the reset delivery path.

Read-only LIVE evidence: configured Resend transport with sender/key present (values never emitted); token table expected email/token/created_at columns,29 total rows, one last-day row, newest2026-09-08 20:17:41 matching the fixed reset-failure log timestamp. Four historical missing-recipient errors found as counts only. SQL used explicit READ ONLY transaction and rollback. No account/email chosen or displayed. Source plus negative control proves failure before valid transport/provider dispatch; no Resend response/body/receipt is available for that failed attempt, and no external inbox success is claimed. Owner must verify actual receipt after deployment.

Validation PASS: focused75 tests/731 assertions; combined379 tests/3482 assertions; Chromium6 scenarios/212 assertions (desktop/mobile/RTL for password and empty-password Google-verified form). Negative control restores baseline notification in isolated worktree: one test/one expected transport error, then fixed source restored. All10 G1-03 active-operation blocker cases now also exercised through Google-authorized DELETE; full retention/recovery and existing Google/legacy confirmation/G1-10/G1-11/login/title/lyrics/upload/central-safety regressions pass. Combined set retains only the previously documented obsolete Admin Retry wording exclusion; no new exclusion. Synthetic harness development corrected array attribute ordering, an incorrect fake-transport override and test cookie propagation before final PASS; no production workaround.

Isolation: APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, env -i, empty DB_URL, approved absent config-cache path, synthetic APP_KEY, no LIVE .env/config in worktree, fake Socialite/notification/queue/HTTP and array mail transport; network namespace denies outbound traffic. Real mail-channel tests use in-memory transport; browser routes intercepted. Source manifest/timestamped logs retained privately in /home/shrang/worktree-evidence/G1-GOOGLE-DELETE-RESET. Tests never reach LIVE MySQL. No migration/new policy; package ready for authorized backup, exact ff-only deployment, route/view cache rebuild as shrang and private FPM freshness proof.

G1-02/G1-12 DONE / OWNER ACCEPTED / PROTECTED; G1-03 backend technical safety and G1-15 dialog protected; **G1-03 owner accepted NO; Gate 1 OPEN; Gate 2 NOT STARTED**. No real Google OAuth, deletion, reset email/provider/Stripe action, LIVE business DB mutation or unrelated behavior change. See [compatibility evidence](G1_GOOGLE_DELETE_RESET_COMPAT_EVIDENCE.md). History preserved append-only.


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
