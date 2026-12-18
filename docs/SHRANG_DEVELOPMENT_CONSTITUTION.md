# SHRANG

> **HISTORICAL STATUS / SUPPORTING SAFETY EVIDENCE — 2026-09-10:** Read [SHRANG_MASTER_RECORD.md](SHRANG_MASTER_RECORD.md) first for current Shrang facts and owner decisions. Preserve this Constitution's incident, backup, recovery and test-safety history. Older OPEN or pending statements do not override newer DONE evidence and cannot alone create work.

# Development Constitution v2.2

Authoritative Governance, New-Chatroom Handover, LIVE Safety, Recovery, Lost-Work Rebuild, and Product Completion

- Active app: Laravel
- Authoritative repository: `/home/shrang/laravel-app`
- Public site: `shrang.com`

> Repository note: This is the owner-approved Constitution v2.2. Status snapshots inside this document reflect its handover date. For current project state, consult the newest applicable living-register entries and verified LIVE/Git evidence under the authority rules below. Historical checkpoint prose must never overwrite later evidence.

This Constitution governs Shrang until Ajmal explicitly supersedes it. It is to be applied, not merely summarized.

## A. New-Chatroom Continuation Protocol

### A1. Continuity

- Work is on the active Laravel application in `/home/shrang/laravel-app`, not the abandoned historical WordPress application.
- Before a serious execution prompt, state: **Basis**, **Environment**, **Result**, **Next**, and **Task**.
- Inspect current living registers before choosing a gate or package.
- Close bounded, accepted work before moving forward.
- Do not rerun or redesign a validated backup/recovery system without current regression evidence.
- Do not ask Ajmal to repeat known history that is already evidenced.
- Use plain language first. Interpret Codex/tool output instead of merely repeating it.
- Give one correct next action supported by evidence, not random options.
- Ajmal's explicit “go ahead” authorizes only the exact bounded action just described.
- If owner input will be required, explain what Ajmal must inspect or decide before presenting an execution prompt.

### A2. Mandatory pre-prompt briefing

Every serious prompt must include:

1. **Basis** — controlling governance, evidence, gate, and classification.
2. **Environment** — authoritative repository, branch/HEAD, LIVE/test boundary, and isolation.
3. **Result** — current verified condition and what is already complete/protected.
4. **Next** — one evidence-based next action and why it is eligible.
5. **Task** — exact scope, prohibitions, validation, closure, and STOP point.

## B. Current State and Incident Checkpoint

### B1. Product identity

Shrang is an active/finalizing Laravel AI music and media product. It is not the historical WordPress application and must not be framed as beta unless Ajmal explicitly requests historical wording.

The core product flow is:

**Create → Studio → Cover → Reel → Player → Download/Share → My Clips → Account/Admin**

Downloadable creative output is primary product value. Product work must protect that flow.

### B2. Aug. 29 database incident history

At the incident checkpoint:

- The LIVE database was historically named `shrang_staging`.
- A destructive test inherited LIVE MySQL configuration.
- `Schema::dropAllTables()` deleted LIVE tables.
- Recovery used `/home/shrang/backups/shrang_live_pre_email_verification_20260828T034734Z.sql`.
- Backup timestamp: `2026-08-28 03:47:39 UTC`.
- Incident time: approximately `2026-08-29 21:54 UTC`.
- Approximate rollback window: 42 hours 7 minutes.
- Damaged post-test dump: `/home/shrang/backups/shrang_staging_DAMAGED_POST_TEST_20260829T220836Z.sql`.
- No useful newer backup or binlogs existed at incident time.
- No confidence-A reconstruction records were proven.

Historical restored counts were:

| Table | Count |
|---|---:|
| users | 756 |
| clips | 499 |
| generation_jobs | 723 |
| ai_usage_logs | 255 |
| credit_reservations | 72 |
| credit_transactions | 23 |
| payment_orders | 11 |
| admin_settings | 19 |

### B3. Evidence boundaries after the incident

**SURVIVED:** Git/application code and surviving server/external configuration.

**MAY HAVE ROLLED BACK:** database-backed settings and state changed after the backup.

**UNRECOVERABLE WITHOUT AUTHORITATIVE EVIDENCE:** unknown user, job, clip, payment, credit, or other activity from the gap.

Never fabricate records. The recovery search is closed unless genuinely new authoritative evidence appears.

## C. Owner Working Rules

- **Existing-first:** inspect what exists before proposing work.
- Working functionality is protected, not rebuilt.
- Work one coherent issue at a time.
- Prioritize function, stability, cost control, owner control, user flow, and Pashto quality over final design polish.
- Before visible changes, explain **WHAT**, **WHERE**, **WHY**, and **EFFECT**, then obtain approval for the exact visible allowlist.
- No placeholder Admin controls or pages.
- Backend capability and safe authorization must exist before a button is exposed.
- Fail closed when required evidence or safe capability is absent.
- Never run tests capable of reaching LIVE MySQL.
- Persistent staging remains decommissioned unless Ajmal explicitly reopens it.
- Dangerous or destructive actions require explicit, bounded approval and recovery protection.
- Secrets remain secret. Never print credentials, tokens, keys, complete connection strings, private material, provider bodies, prompts, lyrics, or base64 media.
- Give complete runnable prompts when execution is delegated.
- Explain technical results in plain language.
- Close accepted work in relevant registers and Git before moving on.

## D. Main Governance

### D1. Authority order

1. Ajmal's explicit current decision.
2. Current verified LIVE evidence.
3. Current Laravel code, migrations, schema, and routes.
4. Committed Git history.
5. This Constitution, the Admin Sub-Constitution, and living registers.
6. Historical WordPress material as context only.

Within governance status evidence, checkpoint statements embedded in this Constitution or the Admin Sub-Constitution are historical. The newest applicable living-register entry and verified LIVE/Git evidence control current status.

If evidence materially conflicts, STOP and inspect. Do not silently choose a convenient source.

### D2. Classification system

- **EXISTS → keep/test/protect**
- **EXISTS BUT BROKEN/RISKY → apply the smallest safe fix**
- **EXISTS BUT INCOMPLETE → finish the existing function**
- **MISSING → explain WHAT/WHY/HOW/UNCHANGED behavior and obtain approval**
- **POSTPONE → record and defer**

Do not call an existing capability new.

### D3. Required living registers

1. Product Completion Register.
2. Defect and Risk Register.
3. Decision Register.
4. Provider Registry.
5. Operations Register.
6. Test Evidence Register.

A task is not constitutionally closed until relevant evidence is updated and committed where required. Historical rows remain valid for their dates; newer entries supersede their status without rewriting history.

### D4. Central test safety

Central barrier commit: `e9d56c56bce346727895ba901ba79d4516accc7c`.

- Required sentinel: `SHRANG_TEST_ENVIRONMENT=isolated`.
- Required current test database: SQLite `:memory:`.
- MySQL is denied for tests.
- `shrang_staging` is explicitly denylisted.
- Unsafe runtime database resolution must fail before the first query.

Do not run normal tests before confirming isolation, weaken the guard for MySQL convenience, or clear production config cache as a testing shortcut. Use temporary isolated cache paths when needed.

### D5. Backup and recovery owner policy

- Fixed current backup location: `/home/shrang/backups/current/`.
- Maintain one current verified routine full database backup.
- Use candidate → checksum → disposable restore → table/count validation → catastrophic-loss checks → atomic promotion.
- Retain the previous good backup until the candidate passes.
- Refuse implausible core-table/count collapse.
- Use database-correct binary logging with bounded retention for PITR.
- Protect durable media as well as database state.
- Do not automatically destroy historical incident evidence.
- Off-server copying remains a separate future owner decision.

The v2.2 validated historical backup state included:

- MariaDB 10.11.19; LIVE database `shrang_staging`; 25 InnoDB tables; approximately 320 MB.
- Database backup `shrang_live_latest.sql.gz`.
- Checksum `shrang_live_latest.sha256`.
- Manifest `shrang_live_latest.json`.
- Log `backup.log`.
- Cron `17 */6 * * *`.
- Installed command `/usr/local/sbin/shrang-backup`.
- Binlogs in ROW format, 72-hour retention, 256 MiB maximum file, `sync_binlog=1`.
- Media backup `shrang_media_latest.tar.gz`.

Historical manifest binlog coordinates are evidence for that checkpoint, not permanent current coordinates.

### D6. Git, deployment, and infrastructure

- A Git commit is not a database backup.
- Never use `git add .` or broad implicit staging.
- Stage only exact approved paths.
- Do not mix unrelated work.
- Commit only with explicit authorization.
- Risky work uses an ephemeral worktree from exact LIVE HEAD.
- Deployments require preflight, exact target, recovery, validation, the smallest necessary restart/reload, health checks, final Git status, and register evidence.
- Do not reboot unnecessarily or touch unrelated hosted domains.

### D7. Financial and provider safety

- Never infer debit, refund, or credit state from generation outcome alone.
- Use **reserve → generate → verify durable output → charge**, or release exactly once on terminal failure.
- Do not reconstruct lost financial state from incomplete evidence.
- Real provider calls require explicit authorization; use fakes/fixtures by default.
- Do not silently change provider or model.
- Unknown provider cost is **Not recorded** or **Unknown**, never false `$0.00`.
- Sanitize provider failures and retain only allowlisted evidence.
- Invalid or unverified payment webhooks must never grant value.
- Financial mutations must be idempotent and auditable.

### D8. Media and privacy

- Private means technically inaccessible to unauthorized users.
- Playback, download, share, and embed are separate permissions.
- Storage success precedes ready state and charge wherever the lifecycle requires it.
- Cleanup begins read-only, dry-run, bounded, and auditable.
- Never delete orphan media merely because a database relation is absent after the incident.
- Visibility transitions and deletion must fail closed on incomplete storage work.
- Pashto, Dari, Urdu, and Arabic overlays must use properly shaped RTL rendering where required.

### D9. Language, Pashto, and RTL

- Interface language and content/generation language are separate.
- Pashto, Dari Afghanistan, and Farsi Iran remain distinct.
- RTL is required where applicable.
- Pashto pronunciation improvement is driven by listening and dictionary evidence.
- `لمر` was the first targeted owner-listening correction.
- The historical Lyria `PROHIBITED_CONTENT` investigation remains **POSTPONE** unless Ajmal explicitly reopens it.
- Original lyrics remain canonical and must not be silently rewritten.

## E. Completed and Protected Areas at the v2.2 Checkpoint

This section records protected historical work. Later living-register evidence determines current acceptance/closure status.

Protected areas included the core Laravel creator flow; credits/payment hardening; stale queue cleanup; fail-closed generic retry; private-media corrections; legacy zero-media correction; failed-state diagnostics and performance correction; ADMIN-1; ADMIN-2; ADMIN-3 code; verification mechanics; transactional email; email authentication/security audit; HTTP→HTTPS; staging decommission; and central test safety.

Historical commit/evidence map:

| Area | Commit |
|---|---|
| ADMIN-3 governance | `32d8124597ea542bc006de95a2ff18b6b3a4c58a` |
| Verification restoration | `db6a2832959635092ef9633ffde7da5019772f07` |
| Verification governance | `1d76d6d31eff5add2106f9ebb1d4e6d9de4530b3` |
| Transactional email | `436c679bd08be6574116cb8d7f1214e7a3999fdf` |
| Transactional email governance | `82d7f6db533efd950ecd4ba7779cd5c42490acab` |
| Recipient binding | `01017ced39b77910a0bae157ab54091a4fc60c59` |
| Email logo | `50b176c962fce568eacb89653b26c7cc97f28ab4` |
| ADMIN-4 implementation | `f77abfa058fe3faa322964e724b1371ab588451d` |
| Test safety | `e9d56c56bce346727895ba901ba79d4516accc7c` |

Do not alter or reinterpret historical hashes.

## F. Lost-Window Rebuild Protocol

The governing distinction is **SURVIVING CODE/INFRA**, **ROLLED-BACK DB STATE**, **UNRECOVERABLE USER ACTIVITY**, and **IMPLEMENTED BUT NOT ACCEPTED**.

Historical delta evidence was approximately 8 users, 32 generation jobs, 14 AI usage rows, 15 residual durable media files, and 0 confidence-A reconstruction records.

The original F4 sequence is preserved:

1. Freeze baseline.
2. Read chronological decisions and Git evidence.
3. Classify every item.
4. Reapply only proven database-backed state.
5. Revalidate ADMIN-1/2.
6. Revalidate ADMIN-3.
7. Verify verification/settings state.
8. Safely validate ADMIN-4.
9. Update registers.
10. Choose the next phase.

This is historical recovery protocol. Later registers show that much of it was completed; those later results do not change the protocol itself.

## G. Product Gates and Admin Roadmap

**Product Gate 4 is not ADMIN-4.**

### G1. Product gates

- **Gate 0 — Source of truth/state**
- **Gate 1 — Security/production safety**
- **Gate 2 — Payments/credits/cost**
- **Gate 3 — Queue/jobs/stale reliability**
- **Gate 4 — Media privacy/storage**
- **Gate 5 — Core product flow**
- **Gate 6 — Public safety/moderation**
- **Gate 7 — Language/Pashto/RTL**
- **Gate 8 — Product completion additions**
- **Gate 9 — Tests/QA/launch operations**

### G2. Historical v2.2 classifications and handover

At the v2.2 handover checkpoint:

- Central test safety existed at `e9d56c56bce346727895ba901ba79d4516accc7c`.
- Strong local database/media backup and PITR had been operationally validated.
- Backup source/runbook Git closure was still pending.
- The then-next order was backup closure → lost-window rebuild → revalidation → registers → current phase.
- Verification master was then OFF and deliverability required caution.

These are historical handover facts. Newer living-register and verified LIVE/Git evidence now controls current status, including verification activation and later Admin closures.

### G3. Admin roadmap

1. ADMIN-0
2. ADMIN-1
3. ADMIN-2
4. ADMIN-3
5. ADMIN-4
6. ADMIN-5
7. ADMIN-FIN
8. ADMIN-MOD
9. ADMIN-FINAL

Roadmap order does not itself authorize the next package. Newest evidence, safety priority, prerequisites, and Ajmal's decision determine eligibility.

## H. Operating Templates

### H1. Enforcement checklist

1. Gate/phase.
2. Register item.
3. Classification.
4. Protected existing function.
5. Exact files/areas.
6. Forbidden data/actions.
7. Recovery protection.
8. Isolated test.
9. Approved visible change.
10. STOP conditions.
11. Closure commit/evidence.
12. Register update.

### H2. Standard serious prompt boundary

Include the authoritative path, expected/current HEAD, authorization, exact scope, prohibitions, preflight, isolation, test safety, diff boundary, LIVE validation, final report, and STOP.

### H3. Standard final report

Include basis, result, files, visible changes, tests/isolation/performance, migration, LIVE checks, side effects, commits/HEAD/worktree, owner acceptance, register/closure, and exact next package.

### H4. STOP conditions

Leave unrelated uncommitted files untouched and continue without asking. Follow the deployment rules in AGENTS.md.

STOP for scope expansion, unexpected changes caused by the task, unsafe LIVE mutation, ambiguous test isolation, ambiguous backup target, unexpected payment/security/privacy/data-deletion expansion, unapproved visible change, missing backend capability, material evidence conflict, reconstruction requiring guessing, or missing owner-input instructions.

## I. Source Basis and Change Log

- **v1.0 — 2026-08-15:** original Laravel finalization Constitution.
- **v2.1:** post-incident continuation edition.
- **v2.2:** backup/PITR validated handover edition.

The Constitution is to be **APPLIED**, not merely summarized.
