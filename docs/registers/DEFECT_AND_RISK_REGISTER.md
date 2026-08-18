# Defect and Risk Register

Date: 2026-08-17
Source of truth: `/home/shrang/laravel-app`

| Status | Severity | Gate | Classification | Area / evidence | Impact | Completed fix / validation | Remaining risk | Next required action |
|---|---|---|---|---|---|---|---|---|
| CLOSED (scoped) | High | Gates 1, 2 | EXISTS BUT BROKEN/RISKY — fix | Invalid Stripe webhooks were not safely rejected; fixed by `751c088` | Forged events could enter trusted processing | Signature enforcement and regression tests committed | Legacy unverified rows are not reconciled; pending orders need broader reconciliation | Approve a safe, idempotent legacy-row and pending-order reconciliation policy |
| CLOSED (scoped) | High | Gates 4, 5 | EXISTS BUT BROKEN/RISKY — fix | API and public player ignored `allow_download=false`; fixed by `9b12ce3` | Unauthorized downloads and misleading controls | Focused test passed: 6 tests, 15 assertions | Direct durable private URLs remain outside this fix | Centralize durable private delivery in a separate Gate 4 task |
| CLOSED (scoped) | High | Gates 1, 9 | EXISTS BUT BROKEN/RISKY — fix | Production debug/log/cache posture | Excess exposure and unsafe operational defaults | Debug disabled; daily warning logging with 14-day retention; caches rebuilt | Storage mapping remains unsafe/unverified | Perform read-only mapping audit, then approve a correction plan |
| OPEN | Critical | Gate 4 | EXISTS BUT BROKEN/RISKY — fix | Durable private delivery and public/private storage split are incomplete | Private media may remain reachable through stable public delivery paths | Download permission fix does not close delivery risk | Decide policy, inventory paths, design revocable authorized delivery, and add tests |
| OPEN | Critical | Gate 4 | EXISTS BUT BROKEN/RISKY — fix | 58 private assets are recorded on the public disk with `cdn_url` | Private objects may have public addressing | Count supplied by current audit context; no mutation performed | Reconcile in dry-run mode before any approved migration or deletion |
| OPEN | High | Gates 4, 9 | EXISTS BUT BROKEN/RISKY — fix | `public/storage` symlink points to a staging path | Incorrect or unsafe public storage mapping | Explicitly excluded from recent tasks | Inspect target/rollback requirements; do not change until separately approved |
| OPEN | High | Gate 3 | EXISTS BUT BROKEN/RISKY — fix | Stale pending/running jobs and processing clips | User-visible stuck work and unreliable recovery | No closure evidence recorded | Define idempotent reconciliation and worker health checks |
| OPEN | Critical | Gate 2 | EXISTS BUT BROKEN/RISKY — fix | Pending payment orders and incomplete reconciliation | Payment and credit states may diverge | Webhook signature fix closes only verification | Build verified, idempotent order reconciliation |
| OPEN | Critical | Gate 2 | EXISTS BUT INCOMPLETE — complete | Cover/reel billing lifecycle | Cost and credit accounting may be inconsistent | Provider migration and metadata storage do not close billing | Implement one reserve/generate/verify/charge-or-release lifecycle |
| OPEN | High | Gate 1 | EXISTS BUT BROKEN/RISKY — fix | Active-account bans are not enforced across all login/session paths | Disabled accounts may retain access | No closure evidence recorded | Add centralized enforcement and regression tests |
| OPEN | High | Gates 1, 2 | EXISTS BUT BROKEN/RISKY — fix | Logs/provider response retention | Sensitive or costly payloads may be retained too long | Daily warning logging is only a scoped operational improvement | Define allowlist, redaction, and retention; test sensitive-data exclusion |
| OPEN | Medium | Gates 7, 9 | EXISTS BUT BROKEN/RISKY — fix | Urdu locale parse issue, if still present | Urdu UI may fail to load | Current reproducibility not verified | Reproduce safely, then fix only if confirmed |
| OPEN | Medium | Gate 9 | EXISTS BUT BROKEN/RISKY — fix | Full isolated suite has SQLite/MySQL migration incompatibility and ExampleTest schema setup failure | Full test gate cannot pass reliably | Media suite passes independently | Repair test harness in a separate task without changing production data |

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
