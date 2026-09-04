# SHRANG

# Admin Improvement FDP / Sub-Constitution v1.3

Subordinate to the current [Shrang Development Constitution v3.0](SHRANG_DEVELOPMENT_CONSTITUTION_V3.md). Development Constitution v2.2 remains preserved historical incident and safety evidence.

> Repository note: Status statements in this document describe the v1.3 handover checkpoint. Later evidence establishes ADMIN-3, ADMIN-4, ADMIN-5, ADMIN-FIN, ADMIN-MOD, ADMIN-FINAL, and the overall Admin Improvement program as COMPLETE / OWNER ACCEPTED / DONE / PROTECTED. Historical pending states must not reopen that accepted work. Completed Admin packages do not automatically close Product Gates.

## 1. Purpose

Shrang Admin exists to provide a safer, clearer owner operating system, not merely a prettier dashboard. The owner should be able to understand users, clips, jobs, media state, credit/payment history, provider evidence, sanitized failures, retry safety, moderation, and settings.

## 2. Authority

- The Development Constitution v3.0 is authoritative; v2.2 remains historical incident/safety evidence.
- Ajmal's current explicit instruction overrides older governance status prose.
- Current verified LIVE evidence and code outrank stale Admin checkpoint prose.
- This Sub-Constitution cannot weaken payment, credit, provider, account, privacy, media, backup, recovery, or test-safety rules.
- If Admin evidence materially conflicts with current evidence, STOP and inspect.

## 3. Absolute Admin Rules

- Existing-first; protect working functions.
- Maintain one Admin; do not create a parallel Admin system.
- Read-only before write.
- No surprise visible UI.
- Backend capability before button; no placeholders.
- Fail closed; no hidden destructive powers.
- Financial controls are separate and high-risk.
- No LIVE-MySQL Admin tests.
- Require backup/recovery protection before dangerous LIVE writes.
- No N+1 queries or unbounded hydration.
- Admin is desktop operational scope unless a task explicitly includes responsive work.
- Obtain owner acceptance where required and close accepted work before moving on.

## 4. Admin Classifications

- **EXISTS → keep/test/protect**
- **EXISTS BUT BROKEN/RISKY → smallest safe fix**
- **EXISTS BUT INCOMPLETE → finish the existing function**
- **MISSING → explain and obtain approval before adding**
- **POSTPONE → record and defer**

## 5. Visible Change Protocol

Before visible Admin work, state **WHAT**, **WHERE**, **WHY**, **EFFECT**, and the exact visible-change allowlist. No visible change is authorized merely because backend work is authorized.

## 6. Admin Package Lifecycle

1. Briefing.
2. Read-only preflight.
3. Visible-change approval.
4. Ephemeral implementation from exact HEAD.
5. Isolated tests.
6. Diff allowlist review.
7. Regression checks.
8. Recovery confirmation.
9. Exact tested deployment.
10. LIVE and owner acceptance.
11. Register closure.
12. Close and move on.

## 7. Historical v1.3 Admin Status

At the v1.3 handover checkpoint:

- ADMIN-0 was complete.
- ADMIN-1 was complete and owner accepted.
- ADMIN-2 was complete and owner accepted.
- ADMIN-3 was implemented; revalidation/acceptance was then pending.
- ADMIN-4 implementation existed; acceptance was interrupted.
- ADMIN-5 had not started unless registers proved otherwise.
- ADMIN-FIN remained separate.
- ADMIN-MOD remained separate.
- ADMIN-FINAL remained future work.

These are historical v1.3 snapshots. Newest registers supersede the ADMIN-3 and ADMIN-4 pending states.

## 8. ADMIN-3 Protected Historical Scope

Users index: Active/Inactive, Verified/Unverified, clip count, and failed clip count.

User detail: account/verification, clips, jobs, credit transactions/reservations, payments, and safe links.

Existing ban, unban, and credit actions remain protected. Histories must be bounded; do not hydrate complete Clip history merely to calculate counts.

## 9. ADMIN-4 Protected Historical Scope

### Jobs

- Query-string preservation; provider/type filters; bounded ID/clip search.
- Generation type, attempts, timestamps/duration, and stale/attention state.
- Safe links and sanitized failure categories.
- Retry remains fail-closed.

### AI Usage

- Timeout included in errors; unknown cost shown as **Not recorded**.
- Provider/capability/status/date filters and bounded pagination.
- Full timestamps, safe errors/links, and seven-day summary.

Do not invent model history, provider cost, quota, account-health, or reputation claims.

## 10. Verification Admin Rules

The v1.3 checkpoint recorded verification master OFF. That remains historical evidence only; newest living-register and verified LIVE evidence governs current policy.

- Do not add an Admin verification bypass without owner approval.
- Do not weaken signed-link, recipient-binding, throttling, or access-isolation controls.
- Settings mutation and bulk email are separately authorized operations.

## 11. Jobs, Errors, and Retry

- Retry stays fail-closed when complete original state is unavailable.
- Use sanitized categories.
- Job failure does not automatically prove provider-call failure.
- Unknown cost does not mean `$0.00`.
- Present stored evidence and real authorized links only.
- Keep filters and pagination bounded.
- No retry/requeue control before safe persisted parameters, billing preservation, idempotency, and authorization exist.

## 12. Performance

- Measure query counts.
- Use eager loading, `withCount`, and aggregates where appropriate.
- Do not add speculative indexes or migrations.
- Do not hydrate complete histories for counts.
- Keep expensive diagnostics off compact list pages.
- Prove behavior stays bounded as row counts increase.

## 13. Post-Incident Admin Sequence

The original v1.3 sequence is preserved:

1. Backup closure.
2. Lost-window inventory.
3. ADMIN-1/2 revalidation.
4. ADMIN-3 revalidation/acceptance.
5. ADMIN-4 validation/acceptance.
6. Governance update.
7. Determine the next phase.

Later registers establish which steps are now complete.

## 14. Package Closure

An Admin package closes only when scope is implemented; working behavior is preserved; isolated tests pass; no LIVE database test access occurred; performance remains healthy; side effects are stated; LIVE is validated where authorized; owner acceptance is recorded where required; registers are updated; and the package is explicitly closed.

## 15. STOP Conditions

STOP for unsafe/missing backend capability, unapproved visible change, ambiguous test isolation, unapproved migration/index, unexpected financial/privacy/provider expansion, invented retry/repair state, performance regression, current evidence conflict, or unhealthy backup/recovery evidence.

## 16. Change Log

- **v1.0 — 2026-08-27:** original Admin improvement governance.
- **v1.2:** post-incident continuation.
- **v1.3:** backup/PITR validated handover.

Admin improvement makes operation safer and easier; it does not authorize endless redesign.
