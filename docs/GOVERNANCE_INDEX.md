# Shrang Governance Index

## Owner deployment rules · December 18, 2026

1. Small changes such as prompt text, an Admin page, one style or copy require focused tests for the affected code and behavior. After they pass, deploy the authorized change and run `php artisan shrang:live-check --quick`. Skip core smoke and the full suite.
2. Bigger changes involving payments, credits, signup or login, database migrations or the generation pipeline require focused tests and `scripts/smoke.sh`. After both pass, deploy the authorized change and run the full `php artisan shrang:live-check`. Use this rule if a change spans both categories.
3. At session end, run the full isolated suite and then the full live check. Resolve failures before the owner pushes. Never push on the owner’s behalf.
4. Leave unrelated uncommitted files alone and continue without asking. Preserve existing edits, make private rollback copies and review the complete task diff. Keep all tests isolated with `SHRANG_TEST_ENVIRONMENT=isolated` and SQLite `:memory:`. Never test against a live database. Run live checks as the application user in the live checkout and verify the affected outcome. A failed or incomplete required check blocks readiness.
5. Ajmal listens to musical changes through normal Shrang use after deployment. No separate listening package, documented listening or extra approval round is required before deployment. Keep all other safety rules, including explicit approval for paid calls and generation.

## Permanent owner rule · Pronunciation stewardship · December 17, 2026

Pronunciation improvement is an ongoing Admin-managed process. Use the existing Admin controls for individual readings. Focus development on systemic defects and protect deliberate owner corrections.

## Permanent owner rule · Shared multilingual development · December 17, 2026

Shrang is one shared application with 13 localized interfaces. Verify shared functionality once in English. Avoid duplicating identical functional tests for each language. Perform targeted checks where translation, fonts, right-to-left layout or actual behavior differs. Preserve required release checks. Musical pronunciation and cultural directions remain language-specific. Improve existing systems before replacing or duplicating them.

Develop each feature once in the shared Shrang application. Use English as the primary development interface and canonical source for translations. Implement improvements in shared components and application logic so they reach every supported interface automatically through the existing Laravel localization system.

Use translation keys for customer-facing text. Supply accurate translations for every new or changed term in all supported languages, following the approved word lists. Keep the interface language independent of the song language. Use a language-specific implementation only when a genuine requirement cannot be met through shared behavior and localization. Keep any exception limited to that requirement.

## Permanent owner rule · December 17, 2026

Improve existing systems before building replacements or parallel systems. Reuse working functionality, controls, evidence and safeguards wherever practical. When replacement or duplication is necessary, document the specific gap and how existing behavior will be protected.

[Reusable owner delivery procedure](operations/owner-review-downloads.md)

## Permanent owner requirement for review delivery · December 17, 2026

Provide a simple clickable HTTPS download link on shrang.com for every review package. Use authorized, expiring access. Keep evidence outside all public directories. Never include private customer data, credentials, source code or operational secrets in owner-facing downloads. Reuse existing secure delivery infrastructure when suitable. Obtain separate owner authorization before creating new production infrastructure. Verify the authorized download, file integrity and access controls before reporting a working link. If unavailable, disclose the gap and keep the archive private. An alternate handoff does not satisfy the domain requirement.

## Permanent owner acceptance rules · December 17, 2026

These requirements apply to every development package, including Admin work. Automated success alone cannot establish product acceptance. Before approval, deployment or a completion claim, provide a review record that covers every item below.

1. Map every original requirement to the actual delivered result, evidence, status, gaps and any proposed correction. Explain any inapplicable check.
2. Examine the actual deliverables and functionally verify realistic customer journeys, including failure and recovery.
3. Visually inspect interface changes using actual before and after screens in relevant roles, languages, directions, states and device sizes.
4. Ajmal evaluates music during normal use after deployment. Automated results do not establish musical quality.
5. Cover affected regressions in focused tests. Include core smoke for bigger changes. Assess cross-feature effects.
6. Inspect the complete diff. Account for every replaced or removed block and verify that no unauthorized change or removal of useful functionality occurred.
7. Disclose limitations, unverified conditions, failures and residual risks. Keep unresolved requirements open until evidenced or explicitly amended by the owner.
8. Record Ajmal’s authorization for the specific deployment. Musical changes need no additional approval round. A test pass, review request or earlier approval for another revision cannot authorize release.
9. After an authorized deployment, verify production, including mandatory live checks and the affected customer outcomes. Record results and failures before final closure. Do not label a candidate complete or close a package on isolated evidence.

Existing safety, Gate, approval, rollback and live verification requirements remain in force. A review does not authorize fixes or release.

## CURRENT SHRANG TRUTH / START HERE

[docs/SHRANG_MASTER_RECORD.md](SHRANG_MASTER_RECORD.md)

The Master Record is the permanent current factual record. Older Constitutions/registers/evidence are historical and supporting evidence. They may explain history and preserve safety rules, but must not override newer facts in the Master Record. Current owner decisions and newer verified evidence require updating that same record; an old OPEN row alone never creates work.

This file is a navigation and precedence index. It does not duplicate or replace the governing documents.

## Start here

1. Read the [Master Record](SHRANG_MASTER_RECORD.md), compare its verified commit with HEAD, and inspect newer commits; then read this index.
2. Consult the [Development Constitution v3.1](SHRANG_DEVELOPMENT_CONSTITUTION_V3_1.md) as supporting governance/history.
3. Consult [Development Constitution v2.2](SHRANG_DEVELOPMENT_CONSTITUTION.md) for preserved incident, recovery, backup/PITR, deployment, and test-safety history.
4. For Admin work, also read the [Admin Improvement Sub-Constitution v1.3](SHRANG_ADMIN_IMPROVEMENT_SUB_CONSTITUTION.md).
5. Inspect the newest applicable living-register entries and verified LIVE/Git evidence before selecting work.

## Authoritative order

1. Ajmal's explicit current owner decision.
2. Verified current LIVE evidence.
3. Current Laravel code, schema, migrations, and routes.
4. Committed Git history.
5. The maintained Master Record for reconciled current facts; older Constitutions and registers support its evidence and safety rules, without overriding newer facts.
6. Shrang Development Constitution v2.2 as historical incident/safety evidence.
7. Admin Improvement Sub-Constitution v1.3 for its subordinate, completed Admin program.
8. Historical WordPress material as context only.

If sources materially conflict, STOP and inspect rather than silently choosing one.

## Current-status rule

Status/checkpoint statements embedded in older Constitutions and registers reflect when those entries were written. They preserve history; they do not freeze current state. Owner-supplied drafts remain draft/audit input. For current operational/project status, start with the Master Record and reconcile any newer owner decisions and verified LIVE/Git evidence.

Product Gates must be handled in v3.1 order, one Gate/package at a time. A Gate closes only through requirement-level DONE / PROTECTED evidence or an explicit OWNER-AMENDED decision. Package completion, postponed work, or general progress wording does not close a Product Gate.

Therefore older statements such as verification master OFF, Admin acceptance pending, backup closure pending, or credential drift open remain valid only for their historical checkpoint when newer evidence closes or supersedes them.

The historical Gate chronology remains in the Constitutions/registers. Gate 0 and Gate 1 closure and accepted Admin protections remain evidenced; SSH remains owner-deferred. Do not use the old Gate-2 activation snapshot to select current work. No next development task is authorized; the Master Record holds current/later/dropped scope. Final product acceptance is not inferred.

## Current record and supporting documents

- [Shrang Master Record](SHRANG_MASTER_RECORD.md) — permanent current factual record; mandatory before work and updated whenever current truth changes
- [Development Constitution v3.1](SHRANG_DEVELOPMENT_CONSTITUTION_V3_1.md) — preserved governance/requirement history; stale status does not override the Master Record
- [Development Constitution v3.0](SHRANG_DEVELOPMENT_CONSTITUTION_V3.md) — unchanged historical predecessor
- `SHRANG_DEVELOPMENT_CONSTITUTION_V3_1_DRAFT.md` — unchanged owner input/draft; not canonical
- [Development Constitution v2.2](SHRANG_DEVELOPMENT_CONSTITUTION.md) — preserved historical incident and safety authority
- `SHRANG_DEVELOPMENT_CONSTITUTION_V3_DRAFT.md` — retained draft/audit input; not canonical
- [Admin Improvement Sub-Constitution v1.3](SHRANG_ADMIN_IMPROVEMENT_SUB_CONSTITUTION.md)
- [Product Completion Register](registers/PRODUCT_COMPLETION_REGISTER.md)
- [Defect and Risk Register](registers/DEFECT_AND_RISK_REGISTER.md)
- [Decision Register](registers/DECISION_REGISTER.md)
- [Operations Register](registers/OPERATIONS_REGISTER.md)
- [Test Evidence Register](registers/TEST_EVIDENCE_REGISTER.md)
- [Provider Registry](registers/PROVIDER_REGISTRY.md)

The six registers are supporting living evidence. Preserve historical entries and add newer entries where the package requires them; update the Master Record in the same completion package whenever current truth changes. Recommendations are not requirements unless owner approved.
