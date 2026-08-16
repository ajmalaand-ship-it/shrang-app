# Shrang Development Constitution v1.0

## 1. Purpose

This Constitution governs all future development of Shrang, the Laravel-based AI music and media product at `shrang.com`.

Its purpose is to take Shrang from the current active/finalizing state to a complete, stable, production-ready product without repeating work, mixing tasks, breaking existing flows, or adding attractive features before the foundations are safe.

This Constitution controls both:

1. Defect and risk removal: security, payments, credits, queues, privacy, logging, provider cost, stale jobs, and tests.
2. Product completion: missing final functions such as moderation/reporting, verified-email enforcement, media dashboard completion, upload/audio expansion, Pashto quality, final QA, and launch operations.

Shrang must not be described as “beta” in product-facing planning. The correct status is:

**Shrang is an active/finalizing AI music product undergoing production hardening and product completion.**

---

## 2. Current Source of Truth

The current active application is:

`/home/shrang/laravel-app`

The current active architecture is Laravel.

Historical WordPress/theme/plugin documents may be used only as context. They cannot override the current Laravel code, migrations, database schema, route list, tests, or current audit evidence.

When there is conflict:

1. Current code and migrations outrank old documents.
2. Current production audit evidence outranks assumptions.
3. Current committed history outranks memory.
4. Ajmal’s explicit decision outranks assistant suggestions.

No future Claude, Codex, or ChatGPT work may assume Shrang is still the old WordPress plugin/theme app unless Ajmal explicitly asks about the historical version.

---

## 3. Product Definition

Shrang helps users turn lyrics, poems, and creative ideas into music and related media assets.

The intended complete product flow is:

**Create music → manage in Studio/My Clips → generate or upload cover → generate reel → download/share/publish → manage later through account/admin tools.**

Shrang’s final product must support:

- generated music
- cover image
- reel/video asset
- download/export
- public/private control
- sharing
- account library
- credits/payment control
- admin moderation
- multilingual/RTL experience
- Pashto/Dari/Farsi quality

---

## 4. Classification System

Every feature, bug, or idea must be classified before work begins.

Use only these five labels:

1. **EXISTS — keep/test/protect**
2. **EXISTS BUT BROKEN/RISKY — fix**
3. **EXISTS BUT INCOMPLETE — complete**
4. **MISSING — add**
5. **POSTPONE — later**

No future task may call something “new” when it already exists.

Examples:

- Credits exist, but the lifecycle/accounting is risky.
- Covers exist, but cover billing/provider tracking must be hardened.
- Reels exist, but reel cost/concurrency policy is incomplete.
- Admin exists, but moderation/reporting and safe retry controls are incomplete.
- Upload audio exists only as disabled/planned structure and must remain postponed until upload safety is ready.

---

## 5. Required Registers

Shrang finalization must be managed through living registers.

### 5.1 Product Completion Register

Tracks every product area with:

- Area
- Status label
- What already exists
- Gap/risk
- Required action
- Priority
- Constitution rule needed
- Evidence
- Completion proof

### 5.2 Defect and Risk Register

Tracks:

- Severity
- Area/file
- Evidence
- Impact
- Required fix
- Test required
- Status
- Commit that closed it

### 5.3 Decision Register

Tracks decisions Ajmal must make, including:

- email verification rules
- cover/reel credit cost rules
- private media policy
- launch-supported interface languages
- timezone for daily limits
- retention period for lyrics/media/logs
- refund/credit rules
- public sharing moderation policy
- provider/model acceptance

### 5.4 Provider Registry

Tracks each AI provider/model:

- provider name
- model name
- endpoint/location
- maturity: GA / preview / experimental
- use case
- quota/capacity status
- cost status
- retry behavior
- fallback policy
- Ajmal approval status

### 5.5 Deployment and Operations Register

Tracks:

- deployment steps
- rollback steps
- queue workers
- scheduler
- storage mapping
- backups
- cache commands
- log rotation
- provider outage handling
- health checks

---

## 6. Finalization Gates

Shrang cannot be declared finalized until all gates are passed.

### Gate 0 — Source of Truth and Current State

Required:

- Laravel repo confirmed clean.
- Current-state audit available.
- Product Completion Register updated.
- Defect/Risk Register updated.
- No old WordPress assumption drives Laravel work.

### Gate 1 — Security and Production Safety

Required:

- production debug off
- safe log level and rotation
- no secrets/provider bodies/base64 in logs
- invalid Stripe webhooks rejected
- password login and Google login enforce active account status
- private media policy decided
- upload safety rules defined before enabling uploads
- account deletion physical-media handling designed

### Gate 2 — Payments, Credits, and Cost Control

Required:

- one unified Stripe flow
- verified webhook-only credit grant
- pending orders reconciled safely
- refund/credit rules defined
- all generation types use one billing lifecycle
- reserve → generate → verify durable output → charge, or release on failure
- cover and reel credit policy decided
- cost metadata recorded for all provider calls
- daily/user/global/provider limits enforced
- duplicate clicks/jobs cannot double-charge

### Gate 3 — Queue, Jobs, and Stale-State Recovery

Required:

- stale pending/running jobs reconciled
- stale processing clips resolved
- Redis queue health measured from Redis
- admin retry becomes type-aware
- retries preserve original safe parameters
- retries are idempotent
- user sees truthful job states
- cancellation/recovery policy defined
- worker alerts exist

### Gate 4 — Media Privacy, Storage, and Cleanup

Required:

- private media cannot be accessed through stable public URL
- public/private transition revokes unauthorized access
- download permission enforced server-side
- storage write verified before success/charge
- superseded non-primary media lifecycle defined
- orphan cleanup has dry-run mode before deletion
- account deletion erases or legally retains media according to policy
- object storage/CDN plan decided for scale

### Gate 5 — Core Product Flow Completion

Required:

- Create music flow stable
- Result page directs user clearly to Studio/cover/reel/download/share
- Studio works for audio, covers, reels, visibility, delete, regenerate
- My Clips/media library shows accurate asset status
- Public player works for audio/cover/reel
- Discover remains curated
- Downloads/sharing/embed follow permission rules
- user-visible errors are clear

### Gate 6 — Public Safety and Moderation

Required before broader public publishing:

- report/flag button
- report categories
- admin report queue
- moderation actions with reason/status/history
- hide/restore/delete actions audited
- blocked content remains blocked outside Discover
- public self-publishing limited until moderation works

### Gate 7 — Language, Pashto Quality, and RTL

Required:

- interface language and music/lyrics language remain separate
- Pashto, Dari Afghanistan, and Farsi Iran remain distinct
- unsupported interface locales are not shown publicly
- user-visible strings are translatable
- RTL tested in Create, Studio, My Clips, Player, Discover, admin messages, email, and reel overlays
- Pashto pronunciation hints have provenance and native-speaker review
- original lyrics are not silently rewritten

### Gate 8 — Product Completion Features

Only after Gates 1–5 are stable, add/complete:

- user media dashboard completion
- filters/search/sort in My Clips
- generation receipt showing credits reserved/charged
- provider outage/status notices
- upload audio after validation/storage/moderation rules
- browser recording after upload is stable
- bed music after billing/storage/provider safety is fixed
- final multilingual UI expansion after translation review
- reel thumbnail extraction after storage cleanup rules

### Gate 9 — Final QA, Launch, and Operations

Required:

- isolated test suite passes
- payment/credit/security/authorization/privacy tests pass
- end-to-end user/admin/payment/media/moderation test matrix passes
- mobile and RTL checks pass
- storage mapping verified
- backups verified
- rollback plan documented
- provider outage plan documented
- production launch checklist complete
- monitoring for queues, payments, provider errors, 429s, failed jobs, and storage growth

---

## 7. Development Workflow Rules

### 7.1 One Task at a Time

Every task must have:

- one purpose
- one gate
- one status label
- one file/area group
- one test plan
- one commit

Do not combine security fixes, payment fixes, provider work, UI polish, schema changes, storage changes, dependency upgrades, or feature work in one task unless Ajmal explicitly approves.

### 7.2 Commit Rules

- Never use `git add .`.
- Stage only reviewed files.
- Commit only after validation.
- Commit message must describe one concern.
- Do not commit generated media, logs, credentials, `.env`, caches, or temporary files.
- Do not leave unrelated modified files in the worktree.
- Every commit must be reviewable and reversible.

### 7.3 Branch Rules

Unless Ajmal explicitly allows direct main work, use a scoped branch for risky work.

### 7.4 Assistant Prompt Rules

Every Codex/Claude task must include:

- repo path
- task goal
- allowed files
- forbidden files/actions
- whether database writes are allowed
- whether provider calls are allowed
- whether payment/credit actions are allowed
- whether commit is allowed
- validation commands
- exact reporting format

---

## 8. Security and Privacy Rules

- Production debug must remain off.
- Secrets must never be printed, logged, committed, pasted, or stored in tickets.
- Provider responses, prompts, lyrics, base64 media, tokens, private keys, webhook secrets, and full user messages must not be routine logs.
- Logs must use allowlisted metadata, redaction, rotation, and retention.
- “Private” must mean technically private, not only hidden from pages.
- All state-changing actions require server-side authorization.
- Uploads are untrusted until probed/scanned/validated.
- Account deletion must handle database records and physical media.

---

## 9. Payment and Credit Rules

- Never process an unverified Stripe webhook.
- Invalid webhook signatures must fail and must not queue trusted work.
- Credit grants must be idempotent.
- Active package, price, currency, and package status must be revalidated server-side.
- User is charged only after promised durable output exists.
- Terminal failure releases credits once.
- Retryable failure retains accountable reservation.
- Manual credit adjustment records admin, reason, before/after values, and immutable ledger entry.
- Refund and dispute rules must be explicit.
- No direct balance edits outside the approved credit service.

---

## 10. AI Provider and Cost Rules

- Every provider call must be tracked.
- Every model must be recorded with provider/model/engine metadata.
- Every paid provider call must have cost accounting or safe estimated cost.
- Provider errors must be classified as retryable, rate-limited, safety-blocked, quota/capacity, or permanent.
- 429 / RESOURCE_EXHAUSTED must be visible in admin/operations.
- Preview or experimental models require explicit Ajmal approval.
- Retries must not duplicate paid calls, duplicate assets, or double-charge.
- Provider fallback must be deliberate, documented, and tested.
- No provider migration may be mixed with unrelated UI work.

---

## 11. Media and Storage Rules

- Every media object must have a database owner and lifecycle state.
- Storage write must be verified before database success and credit charge.
- Replaced media must be retired and eventually deleted under a defined retention rule.
- Public and private media delivery must be technically separate.
- Direct download, sharing, and embed must be separately authorized.
- Cleanup jobs must start as dry-run reconciliation before deletion.
- Deletions must be idempotent and auditable.

---

## 12. Queue and Job Rules

- Queue health must be measured from the configured backend.
- Job state must be reconciled between queue backend and application `generation_jobs`.
- Stale pending/running/processing records must have recovery rules.
- Admin retry must be type-aware.
- Retry must preserve original safe input metadata.
- Retry must preserve billing state.
- Repeated clicks must not create duplicate running jobs for the same expensive operation.
- Worker restart must be part of deployment when job code changes.

---

## 13. Language and Pashto Rules

- Shrang’s language strength is core product value.
- Interface language and music/lyrics language are separate.
- Pashto, Dari Afghanistan, and Farsi Iran must remain separate unless Ajmal explicitly decides otherwise.
- Unsupported interface languages must not be displayed as available.
- All user-facing strings should move to translation files over time.
- RTL is required for release-quality Pashto/Dari/Arabic-script flows.
- Pashto pronunciation hints require review and examples.
- No automated process may silently rewrite a user’s lyrics.

---

## 14. Design and UI Rules

- No broad redesign during security, payment, queue, provider, credit, or storage work.
- Only fix UI when it blocks usability, clarity, trust, or final flow completion.
- Required UI states: loading, processing, failed, retrying, quota/provider outage, insufficient credits, stale job, private/public, and download unavailable.
- Existing usable UI should be preserved unless it creates confusion or blocks final product flow.
- Final copy and responsive pass belongs near Gate 9.

---

## 15. Testing Rules

- Every critical bug fix should have a regression test when practical.
- Payment, credits, webhooks, authorization, privacy, deletion, queue retry, and provider failure require automated tests.
- Provider tests should use fakes/fixtures unless Ajmal explicitly approves a real provider call.
- Tests must run on isolated test database, not production.
- Deployment is blocked if required tests fail.
- Manual/browser tests must be recorded for core user flows until automated coverage is strong.

---

## 16. Deployment Rules

Every deployment must include:

1. preflight status check
2. expected files/commits
3. migration review, if any
4. config/cache plan
5. queue restart plan
6. scheduler check
7. storage mapping check
8. rollback note
9. post-deploy verification
10. final git status

Production requires:

- debug off
- safe log level
- secure cookies
- trusted proxy setup
- route/config/view cache plan
- storage mapping
- queue monitoring
- backups
- provider/payment credentials checked by presence/status only, never printed

---

## 17. Feature Addition Rules

Safe to add only after foundation fixes:

- admin stale-job diagnostics
- provider outage notice
- generation receipt
- improved translation of existing strings
- more reviewed Pashto pronunciation hints
- download toggle after authorization is centralized
- user cancellation after billing state machine is fixed

Postpone:

- subscriptions
- recurring billing
- public API/mobile API
- automatic provider failover
- public self-publishing without moderation
- uploaded audio activation
- browser recording
- full Urdu/Arabic/Hindi interface launch
- provider-preview music modes
- full AI video/premium video
- automated social publishing
- longer/high-volume generation

---

## 18. Immediate Task Order

The next development tasks must follow this order unless Ajmal explicitly changes priority:

1. Fix Stripe webhook signature handling and add forged/duplicate webhook tests.
2. Turn production debug off, correct logging/caches, and verify storage mapping.
3. Unify Stripe payment flow and reconcile pending orders safely.
4. Build one idempotent generation billing lifecycle for music, covers, and reels.
5. Reconcile stale jobs/clips and add worker/queue alarms.
6. Fix private media/download authorization.
7. Enforce active-account bans across all login/session paths.
8. Enforce rate limits, provider/cost quotas, and atomic cost caps.
9. Remove sensitive provider/audio/support content from logs and stored responses.
10. Build real test harness for payments, credits, authorization, jobs, privacy, deletion, and RTL.

---

## 19. Finalization Definition

Shrang is not finalized merely because pages exist or generation works.

Shrang is finalized only when:

- current functionality is safe
- payment and credit states reconcile
- user is charged only for durable output
- queues recover from failure
- private media is truly private
- provider cost/quota issues are visible
- public reporting/moderation exists
- language/RTL flows are reviewed
- tests cover critical invariants
- deployment/rollback is documented
- final user flow works end to end
- admin can see and control operational risk

---

## 20. Required Open Decisions for Ajmal

These must be decided before related implementation:

1. Should email verification be required before free credits, generation, publishing, or payment?
2. Should covers and reels consume credits, or should one/both be free?
3. Must private media be inaccessible even if someone knows an old direct media URL?
4. Which interface languages are launch-supported: English, Pashto, Dari only, or more?
5. What should happen to legacy `fa`, `fa_af`, and `fa_ir` in interface and generation contexts?
6. Is any preview Lyria mode allowed in production?
7. What timezone governs daily limits, spend caps, reports, and usage days?
8. What is the retention period for lyrics, prompts, generated media, logs, and provider metadata?
9. What happens to credits after refunds, partial refunds, and disputes?
10. Should public clips go live immediately, or require moderation approval?

---

## 21. Constitutional Enforcement

Every future task must answer before coding:

1. Which gate does this belong to?
2. Which register item does it address?
3. Is it fix, complete, add, protect, or postpone?
4. What existing feature must not be rebuilt?
5. What files may be touched?
6. What data/actions are forbidden?
7. What test proves it worked?
8. What would make us stop?
9. What commit will close it?
10. What documentation/register update is needed after completion?

If a task cannot answer these, it is not ready for Codex/Claude implementation.

---

## 22. Standing Instruction to Assistants

When helping with Shrang:

- Say this is the Laravel app unless discussing historical WordPress context.
- Do not call it beta.
- Do not over-prioritize design.
- Do not repeat existing features as new.
- Do not mix unrelated tasks.
- Do not offer random options.
- Use the current audit, Product Completion Register, and Constitution before coding.
- Prefer stability, security, user flow, admin control, cost control, Pashto quality, and finalization.
- Ask Ajmal only for decisions that block implementation.
- Use exact commands and one file/area at a time.
- Never print secrets.
- Never commit without explicit approval.

This Constitution governs Shrang development from the current state until finalization.
