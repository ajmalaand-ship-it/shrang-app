# G1-15 — Delete Account confirmation correction

Basis: canonical v3.1 §§2–5, Gate 1/G1-03; owner-visible approval, existing-first, working means protect, one issue/package, clear destructive confirmation, persistent issue/register evidence. Current explicit owner instruction authorizes implement/test/commit/deploy together.

Baseline verified: main, clean, `4016b8b7748e4a71985d4ce44f31caa9e49cd46f`; all eight services active. Durable worktree `/home/shrang/worktrees/g1-03-delete-confirmation`, branch `g1-03-delete-confirmation`, starts at that exact commit, private shrang:shrang/0700. PROTECTED while deployment/evidence is pending. Historical worktrees untouched.

Root cause: `resources/views/pages/account/index.blade.php` final submit button invokes inline `return confirm(...)`; true allows ordinary POST with `_method=DELETE` to unchanged `account.destroy` route, false cancels. It was not shared script. Studio/Create already share `.studio-dialog*` styles in `public/css/shrang.css`; reused without modifying global styles or introducing a design system.

Approved wording:

> Delete your account?
>
> Your account, clips and personal media will be permanently deleted.
> Necessary financial and security records may remain in minimized form.
> This cannot be undone.

Actions: **Delete My Account**, **Cancel**. Password stays on Account with required/current-password autocomplete and linked label. Submit handler opens the dialog after validation; Cancel/Escape close and return focus with no submission. Confirm disables controls before exactly one native form submission, preserving current action, CSRF, DELETE override and password. Tab/Shift+Tab and background focus are contained. Backdrop does not dismiss. Trigger starts disabled until the handler is installed. No browser confirm/alert.

Backend preservation: every tracked file under app/, routes/, database/, bootstrap/, config/ and all other resources except this single Account view remain byte-for-byte at baseline. AccountController password validation (`required`, `current_password`), account.destroy DELETE route, blockers, financial minimization/retention, staging/recovery, locks/concurrency, social identity deletion and final transaction unchanged. No migration/DB/config/worker change required.

Validation: focused 40 tests / 258 assertions; combined 352 tests / 3123 assertions; Chromium 3 scenarios / 106 assertions. All PASS. Commands and timestamped logs/source manifest retained privately under `/home/shrang/worktree-evidence/G1-15-DELETE-CONFIRMATION`. Companion browser test is `tests/Browser/account_delete_confirmation.py`; run after AccountDeletionTest generates only synthetic isolated HTML. It uses local CSS, empty font stubs, intercepted requests and network namespace isolation; no live login or deletion.

PHP isolation: APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, DB_URL empty, approved absent config-cache path, no .env or production cache in candidate, clean environment, HTTP/notifications/queues faked, unshare --net. Central barrier unchanged. Existing 38 deletion tests preserved plus page/wording/password tests. Combined suite exactly reuses G1-03's Auth/Media/Credits/Payments/AdminPaymentReadOnly/central safety/diagnostic/failure coverage and the existing obsolete Admin wording exclusion. No translation/title/Google/upload source changes.

Recovery: bounded forward UI correction or explicitly reviewed reversal of this single view; retain all G1-03 backend/schema/financial safety. Existing verified G1-03 backup/recovery evidence protected. Current owner explicitly authorizes this no-schema/no-DB/no-server-config UI package without another ordinary preflight loop or backup redesign. Rebuild only views as shrang; verify compiled Account template via private FPM probe, no Laravel boot or DB access in probe. Config/route caches and worker PID must remain unchanged.

Deployment: pending exact tested candidate commit and final unchanged-main check. Follow-up below records actual results. G1-15 technical closure only after those results. G1-03 owner accepted NO; Gate 1 remains OPEN; G1-07 OWNER-AMENDED / DEFERRED; Gate 2 NOT STARTED. Next: one disposable-account end-to-end owner deletion test. STOP.


## 2026-09-08 — G1-15 deployed / technically DONE / PROTECTED

**G1-15 HIGH / OWNER-ACCEPTANCE UI CORRECTION: DONE / PROTECTED technically.** Application `0a095740456cc82963ed1cd60959d6b764875dc4` deployed ff-only from verified clean main `4016b8b7748e4a71985d4ce44f31caa9e49cd46f`; exact candidate source hashes match passing focused40/258, combined352/3123 and Chromium3/106 evidence. This following closure commit changes governance only. No application/backend/route/schema/server-config drift.

Views rebuilt as shrang1006:1007; exact compiled Account template opcode refreshed and timestamp/source hash verified through private PHP8.5.9 FPM probe that exits before Laravel/DB. Dialog markup, policy wording and absence of browser confirm/alert verified in deployed template. All bootstrap/config/route PHP cache hashes unchanged; no config clearing, asset build, service/worker restart. Worker PID3968366 remains from05:07:57 AST.

Final live validation UTC2026-09-08T20:08:25Z: home/login/forgot-password/Discover200; Account guest boundary302; Google start/confirmation/no-code callback and Account Google callback302; zero redirects followed. Nine checks PASS, eight services active, Redis PONG. Authenticated Account rendering and dialog interactions are proven on exact-source isolated synthetic HTML, not a LIVE customer session; no real account selected. First curl pass followed the Account login redirect through local curl defaults; final checks use `-q`, and no Google destination was followed.

**G1-03 remains DEPLOYED / TECHNICALLY VERIFIED / OWNER ACCEPTANCE REQUIRED; owner accepted NO. G1-07 OWNER-AMENDED / DEFERRED. Gate 1 remains OPEN; Gate 0 CLOSED WITH EVIDENCE; Gate 2 NOT STARTED.** Exact next step: one disposable-account end-to-end owner deletion test. This technical UI closure does not accept G1-03 or close Gate1. No next issue begun.

LIVE application DB/user/content writes NONE; real deletion NONE; migration NONE; provider/Google/Stripe calls NONE; unrelated changes NONE. Expected writes only Git/governance, private synthetic evidence, view/opcode cache and ordinary anonymous HTTP session/log/rate-limit effects. Private evidence `/home/shrang/worktree-evidence/G1-15-DELETE-CONFIRMATION`; all history preserved.
