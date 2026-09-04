# SHRANG

# Development Constitution v3.0 — Truthful Completion Governance

- Adopted governance package prepared: 4 September 2026
- Active application: Laravel
- Authoritative repository: `/home/shrang/laravel-app`
- Product status: active/finalizing product

> This is the canonical completion Constitution after its adoption commit. Development Constitution v2.2 remains historical incident, recovery, backup, PITR, deployment, and test-safety evidence. The owner-supplied `SHRANG_DEVELOPMENT_CONSTITUTION_V3_DRAFT.md` remains draft/audit input and is not authority.

## 1. Purpose and core correction

Important work completed inside a Product Gate does not close the Gate. Later owner real-user testing found defects after an earlier Final Product QA conclusion, so current status must be reconciled requirement by requirement without erasing that historical evidence.

- A Product Gate is **OPEN** or **CLOSED WITH EVIDENCE**.
- A required item is satisfied only by **DONE / PROTECTED** evidence or an explicit **OWNER-AMENDED** owner decision.
- **POSTPONED** alone does not satisfy a required current-release item.
- “Working,” “major cleanup complete,” “foundation complete,” “treat as working,” package closure, or mostly passing tests are not formal Gate closure.
- Completed and accepted work is protected; it is not falsely reopened merely because its parent Product Gate remains OPEN.
- Final Product QA and final product acceptance are distinct. Final product acceptance is not recorded.

## 2. Authority and historical preservation

1. Ajmal's explicit current owner decision.
2. Current verified LIVE evidence.
3. Current Laravel code, migrations, schema, routes, and runtime behavior.
4. Committed Git history.
5. This Constitution and the newest applicable living-register entries.
6. Original v1.0 Gate requirements preserved in Git history at `f32c217`, except where a later explicit owner amendment changes them.
7. Development Constitution v2.2 as historical incident, recovery, backup/PITR, safety, and handover evidence.
8. Admin Improvement Sub-Constitution for its subordinate, completed Admin program.
9. Historical WordPress materials as context only.

If sources materially conflict, STOP and inspect. Historical register entries are append-only evidence; newer dated entries supersede their current-status conclusions without deleting or rewriting them.

## 3. Non-negotiable working rules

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

## 4. Required before/after briefing

Before every serious execution prompt, report in plain language:

1. Current Gate and package.
2. What is being checked or changed and why.
3. Governing requirement and evidence basis.
4. What must remain unchanged.
5. Environment, isolation, and side-effect boundary.
6. Stop conditions.

After every serious result, report:

1. What actually happened.
2. Exact changes and protected behavior.
3. Tests/evidence, isolation, and side effects.
4. Package status and current Gate status.
5. Git/deployment state where applicable.
6. One exact next step; no jumping.

## 5. Closure rule

A Gate may be marked **CLOSED WITH EVIDENCE** only when a committed closure packet maps every original and current approved requirement to:

- **DONE / PROTECTED** — implemented, tested, accepted where required, and evidenced; or
- **OWNER-AMENDED** — Ajmal explicitly changed or removed it for the current release.

Incomplete, unproven, unknown, or merely postponed items keep the Gate OPEN. Closure requires synchronized Product Completion, Defect/Risk, Decision, Operations, Provider, and Test Evidence entries where applicable.

## 6. Current truthful status

Product Gates 0–9 are **OPEN**. The Admin Improvement program is **COMPLETE / OWNER ACCEPTED / DONE / PROTECTED**. Final product owner acceptance is **NOT RECORDED**.

Gate 0 remains OPEN after this governance adoption because a separately authorized current factual LIVE baseline and complete requirement traceability still remain.

## 7. Protected completed work

The following bounded work is DONE / PROTECTED according to later Git, register, test, LIVE, and owner evidence:

- ADMIN-3, ADMIN-4, ADMIN-5, ADMIN-FIN, ADMIN-MOD, and ADMIN-FINAL.
- The overall Admin Improvement program: **COMPLETE / OWNER ACCEPTED / DONE / PROTECTED**.
- Email-verification mechanics, enforcement rollout, and acceptance evidence.
- Finance, full-refund, dispute, credit-package, purchase-snapshot, reservation, debit/release, and webhook safeguards within their evidenced scopes.
- Reporting, moderation queue, duplicate/throttle safeguards, hide/restore, and audit evidence.
- Existing private-media, backup/PITR, test-safety, Create, Studio, credit, generation, and operational corrections within their evidenced scopes.

Completed Admin packages do not automatically close Product Gates. Reopen only a directly proven bounded regression, not the accepted Admin program.

## 8. Binding execution order

1. **Step 0:** adopt corrected governance, reconcile registers, then separately verify the factual baseline and trace every requirement.
2. **Step T:** obtain owner browser acceptance for the deployed Create-entry Correction 1A, or fix only a directly proven regression.
3. **Gate 1:** security/account/runtime safety.
4. **Gate 2:** payments/credits/provider cost control.
5. **Gate 3:** queue/job/stale reliability.
6. **Gate 4:** media lifecycle/storage cleanup.
7. **Gate 5:** core user-flow completion, including Correction 1B only when eligible.
8. **Gate 6:** public safety/moderation closure.
9. **Gate 7:** localization/Pashto/RTL.
10. **Gate 8:** current-release completion scope.
11. **Gate 9:** zero-failure QA, SEO, launch, rollback, and monitoring.
12. **Step F:** explicit final owner product acceptance.

New owner findings are logged immediately under the correct Gate but wait unless the emergency exception applies.

## 9. Master requirement register

### Gate 0 — Source of truth and state — OPEN

Protected: current Laravel repository, Git history, v2.2 safety/incident evidence, living registers, and centralized test barrier.

- **G0-01:** Supersede premature Gate/Final-QA conclusions append-only.
- **G0-02:** Adopt this corrected canonical v3 and update governance authority references.
- **G0-03:** Separately verify a current factual baseline: HEAD, schema/counts, settings, provider registry, services, and open corrections. Governance adoption does not authorize LIVE reads.
- **G0-04:** Produce complete v1.0-to-v3 requirement traceability across all living registers.

### Gate 1 — Security and production safety — OPEN

Protected: HTTPS foundations, verification, private-media safeguards, log-source prevention, active-account controls, and the corrected runtime ownership incident.

- **G1-01:** Prove login throttling and active/banned enforcement across password login, Google login, and active sessions.
- **G1-02:** Complete or prove Google provider identity storage and safe account-linking policy.
- **G1-03:** Complete account-deletion semantics, physical media cleanup, and privacy-safe retention of financial/audit evidence.
- **G1-04:** Formalize Laravel request/worker runtime identities, ownership/permissions, and every required write path.
- **G1-05:** Prove secure-cookie, trusted-proxy, HTTPS, and session/cookie runtime configuration.
- **G1-06:** Classify every enabled upload path for type, MIME, size, storage, authorization, moderation, and failure safety.
- **G1-07:** Record operational server-access evidence—root policy, key access, firewall/cPHulk/fail2ban-equivalent controls, and logging—without assuming present configuration.
- **G1-08:** Re-prove production debug disabled, sanitized error/log handling, secret non-disclosure, active webhook enforcement, private-storage policy, and upload-safety requirements before Gate closure; preserve already completed safeguards rather than rebuilding them.

### Gate 2 — Payments, credits, and cost control — OPEN

Protected: verified webhook, package snapshot, refund/dispute, reservation, idempotency, charge/release, and completed ADMIN-FIN safeguards.

- **G2-01:** Reconcile current `/credits/checkout` and `/credits/buy` behavior with the original unified Stripe/payment-flow requirement; consolidate or obtain an explicit amendment.
- **G2-02:** Record trustworthy provider cost/estimate metadata per call; unknown remains Not recorded/Unknown.
- **G2-03:** Prove spend caps remain effective when cost metadata is unavailable; cover user, daily, global, and provider controls as required.
- **G2-04:** Establish evidence-based provider quota, capacity, concurrency, 429, and operational thresholds without inventing external values.
- **G2-05:** Produce one reserve → generate → durable output → charge/release matrix for Song, Bed, Cover, Reel, Upload if enabled, and regeneration.
- **G2-06:** Prove repeated-click/idempotency protection across every paid entry point.
- **G2-07:** Record the owner-approved timezone for time-based caps.
- **G2-08:** Define safe automated lifecycle for future abandoned/expired payment orders; historical unpaid rows remain protected evidence pending separate cleanup authority.
- **G2-09:** Provide payment/webhook/refund/dispute monitoring and actionable alarms.

### Gate 3 — Queue, jobs, and stale-state reliability — OPEN

Protected: completed bounded backlog work, scheduled stale monitoring foundations, terminal-state hardening, and fail-closed unavailable Retry.

- **G3-01:** Implement scheduled, Redis-aware, bounded/indexed, type-aware, idempotent automatic stale-job and processing-clip reconciliation; no manual per-user cleanup architecture.
- **G3-02:** Implement safe typed Retry preserving original parameters, type, billing, and idempotency, or obtain explicit OWNER-AMENDED status.
- **G3-03:** Monitor and alarm on Redis, queues, workers, scheduler, stale jobs, and failed jobs using real backend evidence.
- **G3-04:** Define cancellation/recovery policy and truthful user-visible pending, processing, ready, failed, stale, retrying, or canceled states where supported.
- **G3-05:** Define failed-job retention, correlation, sanitized evidence, and attention policy.
- **G3-06:** Prove reconciliation and monitoring scale through bounded queries/batches for large user/job populations.
- **G3-07:** Prior owner/audit evidence reported three 500-created pending Song jobs with processing Clips. Treat the count and current state as **NEEDS FACTUAL VALIDATION**; after scalable automation exists, reconcile verified records through that mechanism rather than special-casing users.

### Gate 4 — Media privacy, storage, and cleanup — OPEN

Protected: private delivery, public/private foundations, durable-output lifecycle, dry-run tooling, and backup/PITR evidence.

- **G4-01:** Dry-run reconcile orphan, superseded, dangling, database-missing, and account-deletion media before deletion.
- **G4-02:** Decide retention for retired/superseded audio, covers, reels, logs, and provider metadata; coordinate audio retention with Correction 1B.
- **G4-03:** Integrate account deletion with physical media cleanup while preserving required financial/audit evidence.
- **G4-04:** Prove durable storage before ready/success and charge for every generated or enabled uploaded asset.
- **G4-05:** Revalidate public/private transitions and old-URL revocation across playback, downloads, shares, and embeds.
- **G4-06:** Decide incident-era durable or partial-evidence media disposition without inferred deletion.
- **G4-07:** Implement bounded cleanup/reconciliation with dry-run counts, exact targets, recovery/rollback evidence, and no broad scan.
- **G4-08:** Verify application/runtime storage mappings for every asset type.
- **G4-09:** Decide object-storage/CDN strategy and timing for scale; mark unknown facts OPEN.

### Gate 5 — Core product flow — OPEN

Protected: existing Create/Studio/credit flows, server-authoritative billing failure, Studio regeneration notices/media protection, and completed correction commits within their exact scopes.

- **G5-01:** Record each post-Final-QA owner correction as a separate package with exact commit, scope, tests, deployment, and acceptance state; do not bundle unrelated fixes under one label.
- **G5-02:** Obtain owner real-browser acceptance for current Correction 1A at `9cece45`: the existing Create handler calls the existing credit dialog for insufficient Song/Bed while sufficient users enter existing forms.
- **G5-03:** Correction 1B—previous retained audio preview and safe selection—is **NOT STARTED**. Preserve one primary asset and do not charge regeneration credits for selecting an existing version.
- **G5-04:** Complete the Song/Bed/Cover/Reel/Studio/My Clips/Player matrix for sufficient/insufficient credits, success, failure, stale state, media protection, download/share, visibility, and result guidance.
- **G5-05:** Complete truthful user-facing failed, stale, quota, and capacity presentation. Gate 8 owns provider-wide outage/status and receipt completion; Gate 5 consumes that behavior.
- **G5-06:** Perform and record the final Gate-5 owner walkthrough only after all Gate-5 corrections close.

### Gate 6 — Public safety and moderation — OPEN

Protected: reporting intake, moderation queue, deduplication/throttling, hide/restore, public fail-closed behavior, and audit evidence are **DONE / PROTECTED**.

- **G6-01:** Implement original audited delete behavior or record an explicit OWNER-AMENDED hide/restore-only release policy.
- **G6-02:** Verify blocked/hidden content is excluded from Discover and all public delivery/share surfaces.
- **G6-03:** Verify and record the public self-publishing limitation/policy until moderation requirements are satisfied.
- **G6-04:** Prompt-abuse/banned-word filtering is **PENDING OWNER DECISION** as a possible current-release requirement. It is not classified as an original v1.0 requirement without source evidence.

### Gate 7 — Language, Pashto quality, RTL, and translation — OPEN

Protected: interface/content-language separation foundations, distinct Pashto/Dari Afghanistan/Farsi Iran generation choices, partial RTL, and accepted pronunciation Admin workflow.

- **G7-01:** Complete one Laravel localization architecture and extract hard-coded user-facing strings.
- **G7-02:** Obtain owner decision on launch interface locales; complete every exposed locale and never offer an incomplete selector choice.
- **G7-03:** Correct the current mismatch where public selectors expose languages beyond proven `en`/`ps`/`fa` interface support and some selections fall back to English.
- **G7-04:** Translate Home, Create/Song/Bed, Studio, My Clips, Player, Discover, Credits/Pricing, Account/Auth, verification/reset, Support/FAQ, notices, errors, dialogs, and approved legal-page surfaces.
- **G7-05:** Keep interface locale separate from generation language and preserve distinct Pashto, Dari Afghanistan, and Farsi Iran generation choices.
- **G7-06:** Localize transactional emails and validate RTL email rendering.
- **G7-07:** Complete RTL acceptance across pages, dialogs, errors, emails, Admin content/messages, and Reel/title/lyric overlays.
- **G7-08:** Use proper RTL shaping/rendering for overlays; do not rely on broken direct FFmpeg text rendering.
- **G7-09:** Reconcile legacy `fa`, `fa_af`, and `fa_ir` codes and any Urdu/Arabic/Hindi interface choices.
- **G7-10:** Protect the simplified pronunciation workflow: manual Admin save is owner approval and source/dialect are optional in normal workflow. Formally record the departure from older provenance/native-review wording as OWNER-AMENDED before Gate closure.
- **G7-11:** Continue Pashto pronunciation/dictionary refinement as active quality work without rewriting canonical original lyrics.

### Gate 8 — Product completion additions — OPEN

Protected: Bed Music is **DELIVERED / DONE / PROTECTED** within its evidenced current flow; Studio/media and My Clips foundations also exist.

- **G8-01:** Complete truthful provider outage/status notices driven by verified evidence; do not invent health, quota, or availability.
- **G8-02:** Complete generation receipts/history for credits reserved, charged, or released plus safe provider/model metadata after telemetry is trustworthy.
- **G8-03:** Verify whether existing Studio/media cards satisfy the original unified media/dashboard requirement; improve existing structure only if evidence shows a gap.
- **G8-04:** Complete My Clips search and selectable sorting while protecting existing filters and pagination.
- **G8-05:** Classify and complete or explicitly amend the original Reel-thumbnail requirement.
- **G8-06:** Obtain explicit owner amendments if user audio upload and browser recording remain disabled/outside the current release.
- **G8-07:** Record PENDING owner decisions for subscriptions, automatic provider failover, longer/high-volume generation, public API/mobile clients, automated social publishing, and premium/full AI video.

### Gate 9 — Tests, QA, SEO, and launch operations — OPEN / LAST

Protected: central test safety, extensive automated suites, backup/PITR, existing SEO primitives, and accepted Admin regression evidence.

- **G9-01:** Required automated regression must finish with zero required failures; correct the prior obsolete Retry wording assertion.
- **G9-02:** Add browser-level coverage for critical JavaScript interactions and runtime-user permission smoke/coverage.
- **G9-03:** Run the final automated/manual matrix only after Gates 0–8 close; later owner defects supersede the earlier current-readiness conclusion.
- **G9-04:** Audit titles, descriptions, canonicals, robots, sitemap, index/noindex, duplicate/stale URLs, OG/Twitter metadata, and public/private/moderated clip behavior.
- **G9-05:** Complete real-browser responsive/mobile/desktop and RTL acceptance for primary actions.
- **G9-06:** Complete deployment/rollback runbook covering preflight, migration review, cache plan, runtime ownership, worker-restart rule, scheduler, storage mapping, health checks, and rollback.
- **G9-07:** Close monitoring/alarms for backup, payment/webhooks, workers, Redis, queues, stale/failed jobs, provider 429/quota/capacity, disk/storage, database, and scheduler.
- **G9-08:** Prove storage mappings and complete final backup/PITR restoration evidence; obtain owner decision on off-server backup.
- **G9-09:** Complete final real transactional-email acceptance after localization changes.
- **G9-10:** Record final owner product acceptance only after every requirement is DONE or OWNER-AMENDED and closure registers are committed.

## 10. Pending owner decisions

These remain **PENDING** and must not be guessed:

1. Launch interface locales.
2. Typed Retry implementation versus OWNER-AMENDED unavailable status.
3. Moderation hard-delete versus OWNER-AMENDED hide/restore-only policy.
4. Whether prompt-abuse/banned-word filtering is required for the current release.
5. Retention for retired media, logs, provider metadata, and account-deletion evidence.
6. Off-server backup requirement.
7. Object-storage/CDN scale strategy and timing.
8. Gate 8 expansion scope.
9. Timezone for daily/time-based caps.
10. Any amendment required to reconcile multiple payment flows.

## 11. Gate closure packet

Every closure packet must include:

- requirement-by-requirement DONE / OWNER-AMENDED / OPEN mapping;
- exact files and areas changed;
- test counts and isolation proof;
- owner/browser acceptance where user-facing;
- performance/query/scale evidence where relevant;
- migration and backup evidence for risky writes;
- provider/payment/credit/media/data side effects expected and actual;
- LIVE health and exact final HEAD;
- synchronized committed living-register entries.

## 12. Adoption and current transition

The commit containing this document, its authority references, and synchronized register entries adopts v3.0. It does not close Gate 0 or authorize baseline LIVE inspection.

Current transition after adoption:

- Product Gates 0–9: **OPEN**.
- Admin Improvement: **COMPLETE / OWNER ACCEPTED / DONE / PROTECTED**.
- Final product owner acceptance: **NOT RECORDED**.
- Correction 1A technical implementation at `9cece45`: deployed evidence exists; owner real-browser acceptance remains required.
- Correction 1B: **NOT STARTED**.
- Exact stale incident-job count/current state: **NEEDS FACTUAL VALIDATION**.
- Exact next step: separately authorized Step 0 factual LIVE baseline verification and requirement traceability. Do not start Gate 1.
