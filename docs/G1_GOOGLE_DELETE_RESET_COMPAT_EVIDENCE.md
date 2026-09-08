# G1-16 / G1-17 — Google deletion and reset compatibility

Basis: canonical v3.1 Gate1 §§2–5/9–10, existing-first, working means protect, owner instruction2026-09-08. Baseline main clean a2763123a664788d730c53df664bd4a35c06b26d. One package; no Gate2. Durable worktree /home/shrang/worktrees/g1-google-delete-reset-compat, same branch, exact baseline; PROTECTED until evidence preservation/retirement review. No other worktree released.

The legacy six-digit code was ownership proof, not a password; local password was never created/revealed by that confirmation. Linked Google users can legitimately lack a known password. The account deletion flow now supports their actual authentication method.

Flow: Account → Delete Account section → Verify with Google Login → choose the already linked Google account → return with verified message → Delete My Account → existing final Shrang confirmation → deletion. No reset/password required with valid proof. Incorrect account, missing/unrecognized mode, expired intent, wrong state/session/user, restored-state replay and unavailable cache fail closed. Reauthentication uses the existing authenticated callback, no Console change. Starts regenerate session and replace previous intent/proof; POST is CSRF-protected and throttled5/minute, shared callback retains10/minute. Proof expires after5 minutes; account active/identity existence checked again for DELETE. Link intent still requires password and cannot grant deletion proof. No provider email matching, linking, relinking or token storage on the delete path.

Final dialog behavior retained: Cancel initial focus, Tab containment, Escape/cancel without submission, backdrop stays open, focus restored, synchronous submission latch/disabled controls and exactly one native POST with CSRF/DELETE override. Browser test proves empty password accepted after Google verification. Expired proof fails server authorization and offers verification again. Retention, financial blockers/transactions and media recovery code unchanged.



## 2026-09-08 — G1-16 / G1-17 compatibility correction technically verified

**G1-16 and G1-17: IMPLEMENTED / TESTED / AWAITING DEPLOYMENT.** Owner authorizes the exact commit and same-package ff-only deployment. G1-16 adds five-minute, session/user/identity-bound Google deletion proof through existing /account/google/callback. Callback intent is explicitly link or delete, expires in five minutes, is pulled once, and retains Socialite state plus shared-cache replay rejection (ten-minute consumed-state marker). Only the same already-linked subject succeeds; provider email is irrelevant; no new identity/relink or Google token/raw payload storage. Final deletion still invokes unchanged G1-03 service and G1-15 Shrang dialog; correct password remains an alternative. Successful deletion consumes proof and invalidates session. Other privileged actions cannot use this proof.

**G1-17 Shrang bug YES:** ResetPassword custom Mailable omitted recipient binding. Laravel MailChannel dispatches a custom Mailable directly; unlike MailMessage, it does not inject the user's address. Exact fix: bind routeNotificationFor('mail', notification), as the working verification notification already does. No broker/controller/recovery-policy redesign. G1-11 account-neutral response and fixed-only exception logging unchanged. Exceptions do not emit PasswordResetLinkSent or return RESET_LINK_SENT; failed requests retain the original short token cooldown. Existing active/inactive reset eligibility is unchanged and reset never activates an account. Broker throttle60 seconds, expiry60 minutes and one-time token behavior preserved; synchronous notification, so Redis queue is not the reset delivery path.

Read-only LIVE evidence: configured Resend transport with sender/key present (values never emitted); token table expected email/token/created_at columns,29 total rows, one last-day row, newest2026-09-08 20:17:41 matching the fixed reset-failure log timestamp. Four historical missing-recipient errors found as counts only. SQL used explicit READ ONLY transaction and rollback. No account/email chosen or displayed. Source plus negative control proves failure before valid transport/provider dispatch; no Resend response/body/receipt is available for that failed attempt, and no external inbox success is claimed. Owner must verify actual receipt after deployment.

Validation PASS: focused75 tests/731 assertions; combined379 tests/3482 assertions; Chromium6 scenarios/212 assertions (desktop/mobile/RTL for password and empty-password Google-verified form). Negative control restores baseline notification in isolated worktree: one test/one expected transport error, then fixed source restored. All10 G1-03 active-operation blocker cases now also exercised through Google-authorized DELETE; full retention/recovery and existing Google/legacy confirmation/G1-10/G1-11/login/title/lyrics/upload/central-safety regressions pass. Combined set retains only the previously documented obsolete Admin Retry wording exclusion; no new exclusion. Synthetic harness development corrected array attribute ordering, an incorrect fake-transport override and test cookie propagation before final PASS; no production workaround.

Isolation: APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, env -i, empty DB_URL, approved absent config-cache path, synthetic APP_KEY, no LIVE .env/config in worktree, fake Socialite/notification/queue/HTTP and array mail transport; network namespace denies outbound traffic. Real mail-channel tests use in-memory transport; browser routes intercepted. Source manifest/timestamped logs retained privately in /home/shrang/worktree-evidence/G1-GOOGLE-DELETE-RESET. Tests never reach LIVE MySQL. No migration/new policy; package ready for authorized backup, exact ff-only deployment, route/view cache rebuild as shrang and private FPM freshness proof.

G1-02/G1-12 DONE / OWNER ACCEPTED / PROTECTED; G1-03 backend technical safety and G1-15 dialog protected; **G1-03 owner accepted NO; Gate 1 OPEN; Gate 2 NOT STARTED**. No real Google OAuth, deletion, reset email/provider/Stripe action, LIVE business DB mutation or unrelated behavior change. See this evidence file. History preserved append-only.


## Changed files

- `app/Http/Controllers/AccountController.php`
- `app/Http/Controllers/Auth/GoogleLinkController.php`
- `app/Notifications/ResetPassword.php`
- `app/Services/GoogleDeletionReauthentication.php`
- `routes/web.php`
- `resources/views/pages/account/index.blade.php`
- `tests/Feature/AccountDeletionTest.php`
- `tests/Feature/Auth/GoogleDeletionReauthenticationTest.php`
- `tests/Feature/Auth/PasswordResetDeliveryTest.php`
- `tests/Browser/account_delete_confirmation.py`
- `docs/SHRANG_DEVELOPMENT_CONSTITUTION_V3_1.md`
- `docs/registers/DEFECT_AND_RISK_REGISTER.md`
- `docs/registers/PRODUCT_COMPLETION_REGISTER.md`
- `docs/registers/DECISION_REGISTER.md`
- `docs/registers/TEST_EVIDENCE_REGISTER.md`
- `docs/registers/OPERATIONS_REGISTER.md`
- `docs/G1_GOOGLE_DELETE_RESET_COMPAT_EVIDENCE.md`

## Owner acceptance after technical deployment

Use an explicitly disposable linked-Google account. Open Account, select Verify with Google Login in Delete Account, use its linked identity, return verified, leave password empty, select Delete My Account, first Cancel, reopen and confirm deletion. Verify removal/account access denial. Separately request Forgot Password for an eligible test account while signed out, confirm inbox receipt and one-time reset. A different Google account must fail. No owner acceptance inferred; G1-03 stays pending until actual disposable deletion.


## 2026-09-08 — G1-16 / G1-17 deployed technical correction

**G1-16 and G1-17: DONE / PROTECTED technically; owner browser/inbox acceptance remains pending.** Exact tested application `27bdf6dc7b411af0045aeaebf1370f9494032bc5` deployed ff-only from `a2763123a664788d730c53df664bd4a35c06b26d`. Final non-destructive LIVE validation `2026-09-08T21:12:08.267558+00:00`: eight GET boundaries PASS (home/login/Forgot Password/Discover200; Account/Google confirmation/no-code callbacks302), zero redirects followed in final checks; eight services active, Redis PONG. No real OAuth, email send or account deletion. This following governance-only commit records completed deployment and changes no tested application source.

Existing verified backup ran ONCE, PASS: manifest exact predeployment main, timestamp `2026-09-08T21:09:01Z`, independent DB/media checksums, catastrophic-loss guard, disposable restore10s and media verification PASS. Private checkpoint `/home/shrang/backups/current/pre_g1_google_delete_reset_20260908T210902Z`. No LIVE restore or migration. Backup validation's disposable database writes are distinct from LIVE application/business mutations, which remain NONE.

Only required route/view caches rebuilt as shrang1006:1007; exact four changed PHP classes, compiled Account view and route cache opcode freshness verified through private PHP8.5.9 FPM prepend probe that exits before Laravel/DB. Six source/opcode timestamps and source hashes match. Cached config hash unchanged, Secure cookie/debug safeguards preserved. No worker/service restart; worker PID3968366 unchanged. Route metadata comparison confirms only account.google.verify-deletion added, with POST/web/auth/throttle5/minute; existing named-route methods/URIs/middleware preserved. The verification helper initially assumed route cache returned an array, then accounted for Laravel's wrapper and generated closure metadata; no app fix/redeployment was needed. Initial Account GET followed its login redirect; final explicit no-location/max-redirs0 checks above prove guest boundaries. No Google destination followed.

Final tests unchanged: focused75/731, combined379/3482, Chromium6/212 PASS; baseline reset negative control failed with expected missing-recipient transport error. Exact tested-source manifest matches deployed source. G1-17 fix binds the reset recipient; public account-neutral response, safe fixed-only failure logging, throttle, reset eligibility, expiry and one-time behavior preserved. Transport-level synthetic delivery is proven, external provider/inbox acceptance is NOT claimed; owner receipt test next. Legacy six-digit ownership confirmation was never password creation/revelation.

G1-02/G1-12 DONE / OWNER ACCEPTED / PROTECTED preserved; G1-15 final Shrang dialog and G1-03 retention/blockers/recovery/locking protected. **G1-03 owner accepted NO; Gate 1 remains OPEN; Gate 2 NOT STARTED.** Exact next owner test: on a designated disposable linked-Google account, Account → Delete Account → Verify with Google Login (same linked identity) → return verified → leave password empty → Delete My Account → Cancel once, reopen, final Shrang confirmation → deletion; verify account access removed. Separately sign out and request/reset a disposable eligible account password, checking inbox receipt and token one-time use. Record owner acceptance only afterward. STOP; no Gate2.

Safety: real account deletion NONE; real Google OAuth NONE; LIVE business DB/user/content mutations NONE; Stripe/AI/mail provider calls NONE; migrations NONE; unrelated behavior NONE. Expected operational writes: Git/governance/private evidence, isolated synthetic tests, approved backup/disposable restore, route/view/opcode caches and anonymous HTTP session/log effects. Durable worktree remains PROTECTED pending owner browser acceptance and subsequent exact-path retirement review; older worktrees untouched. Private scripts, logs, source hashes and synthetic browser evidence preserved under /home/shrang/worktree-evidence/G1-GOOGLE-DELETE-RESET. History append-only.
