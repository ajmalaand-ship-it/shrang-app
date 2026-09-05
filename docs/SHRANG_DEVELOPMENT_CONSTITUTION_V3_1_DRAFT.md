# SHRANG
## Development Constitution v3.1 — Owner Master Completion & Issue Tracking Plan

**Prepared:** 4 September 2026  
**Active application:** Laravel  
**Repository:** `/home/shrang/laravel-app`  
**Status:** Owner master update after Gate 0C factual LIVE baseline. Intended for repository adoption after owner approval. The repository canonical v3.0 remains authoritative until this v3.1 update is adopted.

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

Closure also requires the canonical main document and applicable living registers to be updated and committed. No required OPEN issue ID may remain hidden outside the main document.

## 6. Current truthful Gate status

### Gate 0 — Source of Truth and State
**Status:** OPEN — v3.0 adopted; Gate 0C factual baseline complete; Gate 0D record/closure pending

**Current truth:** The repository now has canonical v3 governance and a verified read-only LIVE baseline. The remaining Gate 0 work is to record that factual baseline and the newly discovered issue IDs in the canonical main document and living registers, then close Gate 0 with evidence.

**To close:** Complete Gate 0D append-only governance synchronization, preserve historical evidence, register every new factual issue, and confirm G0-01 through G0-04 are DONE / PROTECTED.

### Gate 1 — Security and Production Safety
**Status:** OPEN — major completed protections preserved; new factual gaps verified

**Current truth:** HTTPS, verification, private media, active-account enforcement and several runtime safeguards are working. Gate 0C verified missing login throttling, incomplete Google provider identity/safe-linking policy, secure-cookie/trusted-proxy gaps, a runtime ownership mismatch, and a possible `lyrics_public` publication/privacy issue that requires high-priority verification.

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

The Admin Improvement roadmap is a separate sub-program. In the current chat it was later implemented, tested and owner-accepted through ADMIN-FINAL. It is therefore **COMPLETE / OWNER ACCEPTED / PROTECTED** as an Admin program.

That Admin closure does **not** automatically close Product Gates 1-9. If a later product Gate discovers a real regression in Admin, reopen only the affected bounded package.

## 8. Strict execution order — binding

### Step 0 — Finish Gate 0 baseline synchronization and closure
Canonical v3.0 is adopted and Gate 0C factual baseline is complete. No code feature work until Gate 0D records the baseline/new issue IDs append-only and closes Gate 0 with evidence.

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
| G3-05 | 3 | High | Current baseline contains exactly 3 pending Song jobs + 3 processing Clips. Their HTTP-500 attribution is UNKNOWN. They must be resolved by the general automatic reconciliation mechanism, not a manual per-user special case. |
| G3-06 | 3 | High | Prove queue/stale monitoring queries and cleanup batches remain scalable for very large user/job volumes (target thinking: 300,000 users). |
| G4-01 | 4 | Critical | Run dry-run media reconciliation for orphan, superseded, dangling and database-missing files before any deletion. |
| G4-02 | 4 | High | Define retention policy for retired/superseded audio, covers and reels; coordinate with previous-audio version feature before deleting retained audio. |
| G4-03 | 4 | Critical | Integrate account deletion with physical media cleanup while preserving required financial/audit evidence. |
| G4-04 | 4 | High | Verify storage write/durable output before DB success and credit charge for every generated/uploaded asset type. |
| G4-05 | 4 | High | Revalidate public/private transitions and old-URL revocation for all asset types, downloads and embeds. |
| G4-06 | 4 | High | Decide disposition of incident-era durable media/partial-evidence files that were intentionally not reattached. |
| G4-07 | 4 | High | Implement bounded cleanup/retention operations with dry-run, counts, rollback evidence and no broad destructive scan. |
| G1-07 | 1 | Critical | Login throttling is factually absent on the current login path. |
| G1-08 | 1 | High | Google authentication has no stored provider ID and uses email-based linking; formal safe-linking policy is absent. |
| G1-09 | 1 | Critical / Verify | Player lyric rendering and OG description may not honor `lyrics_public`; treat as a high-priority privacy/publication verification, not a proven leak until tested. |
| G1-10 | 1 | High | Secure-session cookie is not explicitly true and no dedicated TrustProxies configuration was found; verify production proxy/cookie safety. |
| G1-11 | 1 | High | Fail2ban unit is installed/enabled but inactive; effective SSH/root/password policy remains UNKNOWN pending separately authorized server inspection. |
| G2-06 | 2 | Critical | All 273 AI usage rows lack provider cost; the current $50 daily spend cap therefore records spend as zero and is not effectively protecting actual provider spend. |
| G2-07 | 2 | High | Both `/credits/buy` and `/credits/checkout` remain executable purchase paths and require later unified payment-flow reconciliation. |
| G2-08 | 2 | High | Stripe webhook lifecycle/monitoring needs interpretation: verified received rows exist without complete processed-state monitoring; do not infer payment loss from aggregate state alone. |
| G3-07 | 3 | Critical | Existing `generation:monitor-stale` reports/logs attention/stale candidates but performs no automatic job/Clip reconciliation and no reservation release. |
| G3-08 | 3 | Critical | Stale monitoring is not Redis-aware, loads active jobs with unbounded `get()`, is not batched/indexed for scale, and is not proven safe for very large usage. |
| G4-08 | 4 | Critical | Read-only media audit found 3 database rows missing files, 24 managed files without database rows, and 1 privacy/storage mismatch. |
| G4-09 | 4 | Critical | `storage/app/media/temp` is root:root mode 0700 while request/worker runtime identity is shrang:shrang. |
| G4-10 | 4 | Critical | `public/storage` points to the historical staging storage path and requires dedicated safe validation/correction. |
| G4-11 | 4 | High | `storage/app/public` and main public subdirectories are owned by nobody:nobody rather than the documented runtime identity; validate before correction. |
| G5-01 | 5 | Critical | Finish owner acceptance of Correction 1A across Song and Bed: pre-form credit guidance, no 500, real Get More Credits flow, sufficient-credit form entry, regeneration success/failure notices. |
| G5-02 | 5 | High | Correction 1B: expose already-retained previous audio versions for owner preview and safe selection; keep exactly one primary, no regeneration charge for selecting an existing version. |
| G5-03 | 5 | High | Complete user-facing provider outage, quota/capacity, insufficient-credit, failed and stale-state messages across Create/Studio/My Clips/Player. |
| G5-04 | 5 | High | Formal acceptance matrix for result guidance, Studio media protection during regeneration, My Clips audio/cover/reel/public state accuracy, download/share availability. |
| G5-05 | 5 | High | Repeat one owner end-to-end walkthrough only after all Gate-5 corrections are complete; record acceptance evidence. |
| G6-01 | 6 | Decision | Prompt-abuse/banned-word filtering is a PENDING OWNER DECISION unless governing source evidence proves it is a current-release requirement. Do not invent the requirement. |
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
| G7-10 | 7 | Critical | Public Urdu, Arabic and Hindi interface selections currently fall back to English because the actual interface allowlist is only en/ps/fa. |
| G7-11 | 7 | Critical | Transactional email templates/classes are currently English/hard-coded and are not localized. |
| G8-01 | 8 | High | Provider outage/status notices driven by truthful internal/provider evidence; no invented health or quota meters. |
| G8-02 | 8 | High | Generation receipt/history showing credits reserved/charged/released and safe provider/model metadata after telemetry is trustworthy. |
| G8-03 | 8 | Medium | Verify whether existing Studio/media cards satisfy the original unified media/dashboard requirement; improve existing structure only if incomplete. |
| G8-04 | 8 | Decision | Explicitly owner-amend/postpone user audio upload activation and browser recording until safety/storage/credit/moderation dependencies are ready. |
| G8-05 | 8 | Decision | Explicitly keep subscriptions, automatic provider failover, longer/high-volume generation, public API/mobile clients, automated social publishing, and premium/full AI video out of the current release unless owner reopens them. |
| G8-06 | 8 | Decision | Reel thumbnail extraction is not implemented; current Player OG uses cover art. Classify whether a separate Reel-thumbnail requirement is needed for the current release. |
| G8-07 | 8 | High | Current default cover-provider label says Stability while active cover engine is Gemini 3.1; reconcile provider registry/config labeling without inventing runtime facts. |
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
| G9-11 | 9 | Critical | Actionable alarms are largely absent for worker/Redis, stale/failed jobs, provider limits/outages, payment/webhooks, disk/storage, database and scheduler. |
| G9-12 | 9 | High | Authenticated `/dashboard` route is declared twice; record and correct later as a bounded route-quality issue. |
| G9-13 | 9 | High | Current backup/restore is healthy, but the latest verified manifest recorded an earlier Git HEAD than the current app HEAD; final launch backup evidence must be refreshed at closure time. |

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
- Urdu/Arabic/Hindi interface launch remains disabled unless Ajmal explicitly approves and translations are complete.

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
- Gate 0 remains OPEN only until Gate 0D records the baseline/new issue IDs append-only and closes G0-01 through G0-04 with evidence.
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

This v3.1 owner master becomes the governing completion plan only after Ajmal approves it and the repository canonical v3/registers are updated. Until then, repository v3.0 remains the canonical authority and this file is the updated owner-review copy.

After adoption, no assistant/Codex session may declare a Gate or the product complete based only on phrases such as 'working', 'major cleanup done', 'tests mostly pass', or 'owner QA looked good'. Closure requires the evidence defined here.

---

### Source basis

- Shrang Development Constitution v1.0 — Finalization Governance.
- Shrang Development Constitution v2.2 — incident/handover governance and safety rules.
- Shrang Admin Improvement Sub-Constitution v1.0-v1.3.
- September 2026 gate-status reconciliation audit supplied by Ajmal.
- Current September 2026 owner-testing conversation and Codex evidence, including the Create 500/runtime permission defect, credit-dialog interaction regression, stale job artifacts, completed Admin/finance/moderation work, and Final-QA findings.
- Gate 0C read-only factual LIVE baseline dated 4 September 2026, including queue/stale, provider cost, media consistency, runtime ownership, localization, privacy-publication and monitoring findings.