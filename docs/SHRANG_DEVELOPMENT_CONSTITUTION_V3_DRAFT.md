# SHRANG
## Development Constitution v3.0 — Truthful Completion & Remaining Work Plan

**Prepared:** 4 September 2026
**Active application:** Laravel
**Repository:** `/home/shrang/laravel-app`
**Status:** Draft for owner approval; intended to supersede optimistic gate-status language in v2.2 while preserving its incident, backup, PITR and test-safety rules.

---

## 1. Why this document exists

Shrang was repeatedly described as nearly complete because important work inside several gates had been finished. The original Constitution, however, requires each Gate to close only when all required conditions are satisfied with evidence. Later real-user testing also found defects after a Final-QA closure had already been recorded.

This v3.0 document restores strict gate discipline. It does **not** discard completed work. It protects completed work, identifies what is still genuinely unfinished, and defines one binding execution order so work cannot jump randomly between gates.

### Core correction

- 'Largely hardened', 'major cleanup completed', 'treat as working', and similar phrases are not Gate closure statuses.
- A Gate is either **OPEN** or **CLOSED WITH EVIDENCE**.
- A required item may be removed from the current release only by an explicit **OWNER-AMENDED** decision.
- **POSTPONED** by itself does not satisfy a required Gate item unless the owner explicitly amends that requirement out of the current release.
- A previous QA/closure record remains historical evidence, but newer owner-discovered defects supersede any claim that final acceptance has already been reached.

## 2. Authority and source of truth

1. Ajmal's explicit current owner decision.
2. Current verified LIVE evidence.
3. Current Laravel code, migrations, schema, routes and runtime behavior.
4. Committed Git history.
5. This v3.0 Constitution and current living registers after owner approval.
6. Development Constitution v1.0 requirements, except where a newer explicit owner amendment changes them.
7. v2.2 incident/handover material as historical evidence and safety guidance, not as proof that a Gate is closed.
8. Historical WordPress materials are context only.

## 3. Non-negotiable working rules

- **Existing-first:** inspect current routes/controllers/models/services/schema/views/tests before proposing changes.
- **Working means protect:** do not rebuild a working feature because a cleaner design is possible.
- **One current package:** only one gate/package may be active at a time.
- **No jumping:** a newly discovered non-critical issue is logged under its correct Gate and waits for that Gate's turn.
- **Emergency exception only:** active data loss, privacy leak, security exploit, customer-money loss, or material outage may interrupt the current Gate. After the emergency closes, return to the interrupted Gate.
- **Read-only before write:** every new package starts with evidence inspection.
- **Owner-visible approval:** explain WHAT, WHERE, WHY, EFFECT and protected behavior before visible changes.
- **Dangerous LIVE actions:** backup/recovery gate first; exact target only; no inference.
- **Test safety:** no test may touch LIVE MySQL; SQLite `:memory:` and the isolation sentinel remain mandatory unless a separately approved isolated strategy exists.
- **No broad cleanup:** media/data deletion begins with dry-run and bounded batches.
- **No `git add .` / `git add -A`:** stage explicit files only.
- **No 'finished/ready' claim:** do not call Shrang complete until all Gates are closed or owner-amended with evidence and final owner acceptance is recorded.

## 4. Before/after every Codex prompt

### Before the prompt — required plain-language briefing
1. Current Gate and package.
2. What we are checking, fixing, improving, adding, creating or editing.
3. Why it is needed.
4. What must not change.
5. Which v3.0 requirement authorizes it.
6. Stop conditions.

### After the result — required plain-language report
1. What actually happened.
2. What changed and what did not.
3. Tests/evidence and side effects.
4. Whether the issue/package is closed.
5. Current Gate status.
6. Exact next step — no jumping.

## 5. Gate closure rule

A Gate may be marked CLOSED only when every original requirement is one of:
- **DONE / PROTECTED** — implemented, tested and evidenced.
- **OWNER-AMENDED** — Ajmal explicitly changed or removed the requirement for the current release.

A Gate stays OPEN when an original required item is merely incomplete, unproven, or only POSTPONED without an explicit release-scope amendment.

Closure also requires applicable living registers to be updated and committed.

## 6. Current truthful Gate status

### Gate 0 — Source of Truth and State
**Status:** OPEN / ACTIVE

**Current truth:** Old v2.2 status language and later Final-QA closure are no longer sufficient. Current registers must be reconciled to the actual September owner-testing state.

**To close:** Adopt v3.0, reconcile registers, freeze current baseline, and make v3.0 + current registers authoritative.

### Gate 1 — Security and Production Safety
**Status:** OPEN - major work protected

**Current truth:** HTTPS, verification, private media, log-source prevention, active-account enforcement, and runtime permission correction are strong. Full account/login/deletion and infrastructure-access closure is not proven.

**To close:** Close remaining account/login/deletion/upload/runtime-access requirements with evidence.

### Gate 2 — Payments, Credits, and Cost Control
**Status:** OPEN - major hardening protected

**Current truth:** Credit lifecycle, refunds/disputes, packages, full refund, purchase snapshots and idempotency are substantially complete. Provider cost/quota/capacity/concurrency truth is still incomplete.

**To close:** Complete provider cost/quota/capacity controls and formal all-paid-path closure matrix.

### Gate 3 — Queue, Job, and Stale-State Reliability
**Status:** OPEN - high priority

**Current truth:** Backlog cleanup and fail-closed Retry were done, but automatic stale recovery at scale, typed safe retry, and Redis-aware alarms are not closed. Three 500-created stale jobs/clips exposed a real gap.

**To close:** Build/complete scalable automatic reconciliation and either implement safe typed retry or obtain explicit owner amendment.

### Gate 4 — Media Privacy, Storage, and Cleanup
**Status:** OPEN

**Current truth:** Private-media protection is strong, but orphan/superseded/dangling files, account-deletion media, retention, and dry-run cleanup lifecycle remain incomplete.

**To close:** Complete dry-run reconciliation, retention policy, account-deletion media handling, and bounded cleanup.

### Gate 5 — Core Product Flow Completion
**Status:** OPEN - owner corrections active

**Current truth:** Core flow works broadly, but owner testing found real Create/regeneration UX/runtime defects. Correction 1A is deployed but still needs final acceptance; previous audio version selection is not started.

**To close:** Finish owner corrections, then close the full end-to-end user-state matrix with real owner acceptance.

### Gate 6 — Public Safety and Moderation
**Status:** OPEN - workflow implemented, closure incomplete

**Current truth:** Reporting, moderation queue, hide/restore and audit are implemented. Original prompt-abuse/banned-word safeguard and delete-policy requirement still need completion or explicit owner amendment.

**To close:** Complete lightweight prompt-abuse safeguard and record explicit release policy for moderation delete vs hide/restore.

### Gate 7 — Language, Pashto Quality, RTL and App Translation
**Status:** OPEN - major unfinished domain

**Current truth:** Language separation and RTL foundations exist, but full app localization/translation, locale policy, cross-surface RTL matrix, and original pronunciation-governance requirements are not closed.

**To close:** Complete localization architecture and translations, then full RTL/locale acceptance.

### Gate 8 — Product Completion Features
**Status:** OPEN / scope decisions required

**Current truth:** Some items exist, some are intentionally postponed. Provider outage/status notices and generation receipts remain unclosed; several future features need explicit current-release amendments.

**To close:** Complete required current-scope items and formally owner-amend/postpone non-blocking expansions.

### Gate 9 — Tests, QA, SEO and Launch Operations
**Status:** OPEN - must be last

**Current truth:** Strong test safety, backup/PITR, HTTPS, scheduler and operational checks exist, but final QA was closed too early and owner testing found defects afterward.

**To close:** After Gates 0-8 close: zero-failure regression, SEO audit, browser/mobile/RTL matrix, launch/rollback/monitoring closure, then final owner acceptance.

## 7. Admin Improvement status

The Admin Improvement roadmap is a separate sub-program. In the current chat it was later implemented, tested and owner-accepted through ADMIN-FINAL. It is therefore **COMPLETE / OWNER ACCEPTED / PROTECTED** as an Admin program.

That Admin closure does **not** automatically close Product Gates 1-9. If a later product Gate discovers a real regression in Admin, reopen only the affected bounded package.

## 8. Strict execution order — binding

### Step 0 — Adopt v3.0 and reconcile governance/registers
No code feature work until the current truth is recorded. Supersede premature gate/final-QA closure language append-only.

### Step T — Transition: finish already-deployed Correction 1A owner acceptance
Only acceptance or a directly proven regression fix. Do not start Correction 1B yet.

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
Complete prompt-abuse safeguard and explicit delete-policy amendment.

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

| ID | Gate | Priority | Unfinished issue |
|---|---:|---|---|
| G0-01 | 0 | Critical | Correct premature/optimistic gate and Final-QA statuses in living registers; old closure text remains historical but is superseded. |
| G0-02 | 0 | High | Adopt this v3.0 document in repo governance and point GOVERNANCE_INDEX / AGENTS to it. |
| G0-03 | 0 | High | Freeze a new authoritative baseline: current HEAD, schema/counts, settings, provider registry, service health, open owner corrections. |
| G0-04 | 0 | High | Make every gate requirement explicitly traceable to Product Completion, Defect/Risk, Decision, Operations, Provider and Test Evidence registers. |
| G1-01 | 1 | Critical | Prove login throttling and active/banned enforcement across password login, Google login and active sessions. |
| G1-02 | 1 | High | Complete or prove Google provider identity storage and safe account-linking policy. |
| G1-03 | 1 | Critical | Complete account deletion semantics, including physical media and privacy-safe handling of related records/evidence. |
| G1-04 | 1 | High | Formalize Laravel runtime ownership/permission deployment standard and verify request/worker write paths under real runtime identities. |
| G1-05 | 1 | High | Review server access hardening after repeated failed root SSH login attempts: root policy, key-based access, firewall/cPHulk/fail2ban-equivalent controls, logging. |
| G1-06 | 1 | High | Verify safety of any currently enabled upload path (type/MIME/size/storage/authorization/moderation); keep unapproved audio/browser recording disabled. |
| G2-01 | 2 | Critical | Record trustworthy provider cost/estimate metadata per call where available; Admin currently shows 'Not recorded'. |
| G2-02 | 2 | Critical | Complete provider quota/capacity/concurrency/rate-limit controls and operational thresholds; do not invent external quota values. |
| G2-03 | 2 | High | Produce one formal closure matrix proving reserve -> generate -> durable output -> charge/release for Song, Bed, Cover, Reel, Upload and Regeneration. |
| G2-04 | 2 | High | Verify spend caps/daily cost controls and repeated-click protection across all paid entry points. |
| G2-05 | 2 | High | Define/automate safe lifecycle for future abandoned/expired pending payment orders; the 10 historical unpaid rows are maintenance only. |
| G3-01 | 3 | Critical | Automatic stale-job/processing-clip reconciliation at scale: scheduled, Redis-aware, bounded/indexed, type-aware, idempotent, no manual per-user cleanup. |
| G3-02 | 3 | Critical | Resolve original typed Retry requirement: implement safe type-aware retry preserving original parameters/billing, or record explicit owner amendment that Retry remains unavailable. |
| G3-03 | 3 | Critical | Queue/worker/scheduler monitoring and alarms from real Redis/backend state, including stale reconciliation and failed-job attention. |
| G3-04 | 3 | High | Ensure truthful user-visible job states across pending, processing, ready, failed, retrying/canceled if supported, and stale. |
| G3-05 | 3 | High | Use the completed automatic stale mechanism to reconcile the three exact 500-created pending Song jobs + processing Clips; do not manually special-case them. |
| G3-06 | 3 | High | Prove queue/stale monitoring queries and cleanup batches remain scalable for very large user/job volumes (target thinking: 300,000 users). |
| G4-01 | 4 | Critical | Run dry-run media reconciliation for orphan, superseded, dangling and database-missing files before any deletion. |
| G4-02 | 4 | High | Define retention policy for retired/superseded audio, covers and reels; coordinate with previous-audio version feature before deleting retained audio. |
| G4-03 | 4 | Critical | Integrate account deletion with physical media cleanup while preserving required financial/audit evidence. |
| G4-04 | 4 | High | Verify storage write/durable output before DB success and credit charge for every generated/uploaded asset type. |
| G4-05 | 4 | High | Revalidate public/private transitions and old-URL revocation for all asset types, downloads and embeds. |
| G4-06 | 4 | High | Decide disposition of incident-era durable media/partial-evidence files that were intentionally not reattached. |
| G4-07 | 4 | High | Implement bounded cleanup/retention operations with dry-run, counts, rollback evidence and no broad destructive scan. |
| G5-01 | 5 | Critical | Finish owner acceptance of Correction 1A across Song and Bed: pre-form credit guidance, no 500, real Get More Credits flow, sufficient-credit form entry, regeneration success/failure notices. |
| G5-02 | 5 | High | Correction 1B: expose already-retained previous audio versions for owner preview and safe selection; keep exactly one primary, no regeneration charge for selecting an existing version. |
| G5-03 | 5 | High | Complete user-facing provider outage, quota/capacity, insufficient-credit, failed and stale-state messages across Create/Studio/My Clips/Player. |
| G5-04 | 5 | High | Formal acceptance matrix for result guidance, Studio media protection during regeneration, My Clips audio/cover/reel/public state accuracy, download/share availability. |
| G5-05 | 5 | High | Repeat one owner end-to-end walkthrough only after all Gate-5 corrections are complete; record acceptance evidence. |
| G6-01 | 6 | High | Add/complete lightweight prompt-abuse and banned-word safeguards required by the original Constitution without building heavy AI moderation. |
| G6-02 | 6 | High | Owner decision/amendment: original requirement says audited hide/restore/delete; current moderation intentionally has hide/restore but no Admin hard-delete. Record the final release rule explicitly. |
| G6-03 | 6 | Medium | Protect completed reporting queue, duplicate protection, throttling, hide/restore and moderator evidence; do not rebuild. |
| G7-01 | 7 | Critical | Build/complete one Laravel localization architecture for the app; move hard-coded user-facing strings into translation files instead of page-by-page duplication. |
| G7-02 | 7 | Critical | Owner decision: exact launch interface locales. At minimum complete all currently exposed locales; never show a locale selector for an incomplete translation. |
| G7-03 | 7 | Critical | Complete full app translation for launch locales across Home, Create, Song/Bed forms, Studio, My Clips, Player, Discover, Credits/Pricing, Account/Auth, verification/reset, Support/FAQ, system notices, errors and dialogs. |
| G7-04 | 7 | High | Keep interface locale separate from content-generation language; preserve Pashto, Dari Afghanistan and Farsi Iran as distinct generation choices. |
| G7-05 | 7 | Critical | RTL acceptance matrix across Create, Studio, My Clips, Player, Discover, emails, notices/dialogs, Admin content/messages and reel overlays. |
| G7-06 | 7 | High | Localize transactional emails and ensure RTL email rendering for supported RTL interface locales. |
| G7-07 | 7 | High | Reel/title/lyric overlays must use proper RTL shaping/rendering; do not rely on broken direct FFmpeg text for Pashto/Dari/Urdu. |
| G7-08 | 7 | High | Pashto pronunciation/dictionary remains an active quality package; define the final owner-approved provenance/dialect/native-review rule or formally amend the older requirement. |
| G7-09 | 7 | High | Audit legacy locale codes/selectors (fa, fa_af, fa_ir and any Urdu/Arabic/Hindi interface options) and either complete or remove them from public interface choices. |
| G8-01 | 8 | High | Provider outage/status notices driven by truthful internal/provider evidence; no invented health or quota meters. |
| G8-02 | 8 | High | Generation receipt/history showing credits reserved/charged/released and safe provider/model metadata after telemetry is trustworthy. |
| G8-03 | 8 | Medium | Verify whether existing Studio/media cards satisfy the original unified media/dashboard requirement; improve existing structure only if incomplete. |
| G8-04 | 8 | Decision | Explicitly owner-amend/postpone user audio upload activation and browser recording until safety/storage/credit/moderation dependencies are ready. |
| G8-05 | 8 | Decision | Explicitly keep subscriptions, automatic provider failover, longer/high-volume generation, public API/mobile clients, automated social publishing, and premium/full AI video out of the current release unless owner reopens them. |
| G9-01 | 9 | Critical | Required automated regression suite must finish with zero required failures; fix the obsolete Retry wording assertion instead of shipping a known red test. |
| G9-02 | 9 | Critical | Add/define browser-level interaction coverage for critical JS flows and runtime-user permission smoke; owner testing found defects markup-only tests missed. |
| G9-03 | 9 | Critical | Run final end-to-end automated + manual matrix only after Gates 0-8 close; previous Final-QA closure is superseded by later owner-discovered defects. |
| G9-04 | 9 | High | Dedicated SEO closure: titles, descriptions, canonicals, robots, sitemap, index/noindex, duplicate/stale URLs, OG/Twitter previews, public/private/moderated clip behavior. |
| G9-05 | 9 | High | Final responsive/mobile/desktop usability pass on real browser widths, including RTL and primary actions; avoid aesthetic redesign. |
| G9-06 | 9 | Critical | Complete deployment/rollback runbook: preflight, migration review, cache plan, runtime ownership, queue restart rule, scheduler, storage mapping, health checks and rollback steps. |
| G9-07 | 9 | Critical | Final operational monitoring/alarm closure: backup failure, worker/Redis, stale jobs, failed jobs, provider 429/quota, disk/storage, database, scheduler. |
| G9-08 | 9 | High | Final verified backup/PITR restoration test and explicit owner decision on off-server backup layer. |
| G9-09 | 9 | High | Final real transactional-email acceptance for verification/reset and any launch-critical email after localization changes. |
| G9-10 | 9 | Critical | Final owner product acceptance only after every Gate requirement is DONE or explicitly OWNER-AMENDED for the current release and registers are committed. |

## 10. Gate 7 localization / translation package — required detail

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
- Urdu/Arabic/Hindi interface launch remains disabled unless Ajmal explicitly approves and translations are complete.

### Pashto quality
- Continue pronunciation/dictionary refinement as a controlled Gate-7 package.
- Record the owner-approved rule for provenance/dialect/native review. If the older provenance requirement is intentionally simplified, record that as OWNER-AMENDED rather than silently treating it as completed.

## 11. Maintenance / non-blocking backlog

- **M-01 — Historical 10 unpaid/expired Pending payment rows:** Historical cleanup only; Stripe proved no money received. Do not treat as customer-money blocker.
- **M-02 — Historical sensitive logs/provider-response retention:** Unsafe new writes were prevented; historical cleanup/retention architecture remains a separate bounded maintenance package.
- **M-03 — Partial refunds:** Postponed until explicit proportional-credit policy exists.
- **M-04 — Off-server backup layer:** Separate owner decision; local verified backup/PITR is protected.
- **M-05 — Provider-preview maturity / future provider modes:** Do not expand without owner approval and provider registry evidence.
- **M-06 — Ongoing Pashto pronunciation refinement:** Continue after Gate-7 structural localization/RTL work; not a substitute for translation closure.

## 12. Required current-release owner decisions

These decisions must be recorded when their Gate is active; they must not be guessed:

1. Final interface launch locales (for example: English + Pashto only, or English + Pashto + Dari).
2. Whether original typed Admin Retry is required for this release or the Gate-3 requirement is OWNER-AMENDED to truthful 'Retry unavailable'.
3. Whether moderation hard-delete is required or the current release is explicitly hide/restore-only.
4. Final retention periods for retired audio/media, logs, provider metadata and account deletion.
5. Whether off-server backup is required for this release or explicitly deferred.
6. Which Gate-8 expansions are formally outside the current release.

## 13. Gate closure packet — required evidence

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

## 14. Current transition state at preparation

- Admin Improvement: COMPLETE / OWNER ACCEPTED / PROTECTED.
- Final Product QA closure recorded earlier is **not** sufficient for final product acceptance because owner real-user testing subsequently found real defects.
- Current owner-testing Correction 1A (Create/Regeneration credit guidance and Create-500/runtime corrections) is deployed and still requires final owner acceptance before the strict Gate sequence proceeds.
- Correction 1B (previous regenerated audio preview/selection) is **not started** and belongs to Gate 5.
- Three 500-created pending Song jobs + processing Clips are evidence for Gate 3 automatic stale reconciliation; they should not become a manual per-user cleanup workflow.
- Current working baseline at preparation: Git HEAD reported as `9cece45fc36987b2a8c2eda637dcd37a12a915d6`; every future package must re-check the actual HEAD rather than assume this value.

## 15. Adoption rule

This document becomes the governing completion plan only after Ajmal approves it and the repository governance/registers are updated. Until then it is a reconciliation draft.

After adoption, no assistant/Codex session may declare a Gate or the product complete based only on phrases such as 'working', 'major cleanup done', 'tests mostly pass', or 'owner QA looked good'. Closure requires the evidence defined here.

---

### Source basis

- Shrang Development Constitution v1.0 — Finalization Governance.
- Shrang Development Constitution v2.2 — incident/handover governance and safety rules.
- Shrang Admin Improvement Sub-Constitution v1.0-v1.3.
- September 2026 gate-status reconciliation audit supplied by Ajmal.
- Current September 2026 owner-testing conversation and Codex evidence, including the Create 500/runtime permission defect, credit-dialog interaction regression, stale job artifacts, completed Admin/finance/moderation work, and Final-QA findings.
