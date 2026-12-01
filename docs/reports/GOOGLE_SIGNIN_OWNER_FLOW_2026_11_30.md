# Google sign-in owner decision and prior replacement audit — 2026-11-30

Package G5-SIGNUP-BONUS-01 follow-up; current/input HEAD `7d67b38112dac1372247edfc18155d649403dc4f`. All changes remain UNCOMMITTED / OWNER REVIEW PENDING. Gate5 remains OPEN. This report supplements [the original bonus-protection report](SIGNUP_BONUS_PROTECTION_2026_11_30.md); its old test counts are historical, not this follow-up's final result.

## Permanent rule and precise owner decision

Added verbatim to AGENTS.md and the Master Record: “Never remove, skip or replace an existing user-facing step or function (sign-up, login, verification, payment, sharing, playback, etc.) unless the owner explicitly asks. If something looks redundant, STOP and ask first.”

HEAD7d67b38 inspection showed email_verified=false/missing was rejected before account creation, rather than sent to a code page. This conflict was raised before implementing that branch. Ajmal explicitly answered: “Reuse the existing six-digit code flow.” The decision is implemented using GoogleAccountConfirmation, ConfirmGoogleLogin notification, the existing confirmation page/routes, session-bound cache state,10-minute expiry,5 attempts,60-second resend cooldown,3 resends, single-use codes and existing web/guest/throttle/CSRF controls. No second code system.

## Current flow

- New Google email plus a valid Google ID token with boolean email_verified=true: zero-credit account is created and locally verified, the shared SignupBonusService applies the existing inbox/IP rules and normal CreditService ledger, then login goes straight to Create. Normal eligible default bonus20. Blocked bonus still allows login/Create with polite guidance. No code step or user-chosen password is forced.
- False or missing verification claim on a valid token: create pending/unverified account only if missing, send the existing six-digit code, and keep the session a guest. No Google identity or bonus decision exists for a new user before proof. Correct code connects, verifies, grants once and logs in to Create. Already-linked subjects with false/missing claims also require the same code to the current local inbox, without creating a second link or award.
- Existing email without the presented Google subject already linked: the original collision branch still calls the original confirmation service before any link or login, regardless of Google's verification flag. Inactive users, email changes, wrong/expired/replayed codes, conflicting provider subjects and exhausted attempts retain their fail-closed protections. Existing legacy balance/password/verification state remain protected. Default confirmation behavior is unchanged; one optional internal flag allows an already-linked matching subject to perform code sign-in, without accepting a different subject or bypassing any code check.
- Existing linked subject with a true claim follows HEAD's identity-bound login behavior. The earlier automatic local-email verification extension has been removed. It may recover a pending bonus only if local verification already succeeded; it never marks an existing local address verified here. A ledger failure after successful code confirmation is recoverable on the next eligible login without repeating an award.

The application previously used Socialite's access-token userinfo email flag. To satisfy the owner's ID-token wording precisely, a small GoogleIdTokenProvider subclass preserves Socialite's state/code exchange and userinfo request, and reuses its installed Google JWT verifier for signature, expiry, issuer and OAuth audience. It requires an ID token and expiry and matches its subject to userinfo. The decision reads the signed token's email/email_verified; a missing token claim cannot inherit true from userinfo. Tokens are neither persisted nor logged. Invalid issuer/audience/expiry/signature or a missing ID token fails closed; a valid ID token whose email_verified claim is false/missing takes the code branch. This follows Google's [ID-token validation requirements](https://developers.google.com/identity/openid-connect/openid-connect#validatinganidtoken). No new crypto library or OAuth system was built.

## Optional password — existing-first

EXISTS: Forgot password, broker token storage/expiry/throttle, reset email/page/action, password hashing, password login, and Account's current-password change form. All retained.

MISSING: an Account “Set a password” action usable by a Google-created user who does not know its random stored placeholder password. Added an optional button for linked Google accounts and one throttled authenticated POST that sends the normal broker's reset link only to the current user's stored email. Request-supplied email is ignored. The user is told to sign out before opening the existing guest reset page. The original password-change form remains intact. Setup never removes current-password validation from that form, bypasses email proof, auto signs out the user, or forces password setup before Create. Forgot password itself is unchanged and now tested end to end for a Google-created account.

## Every earlier replaced item: user-visible impact and disposition

| Earlier item | Removed user-visible step/function? | Disposition and reason |
|---|---|---|
| RegisterController duplicate bonus lookup / immediate starting balance | No signup, Turnstile, throttle, notification or login step removed. Credit availability changes. | Keep: owner explicitly required granting only at verification. Shared service replaces duplicated backend award logic; registration remains. |
| Register welcome/success credit claim and zero-credit WelcomeMail argument | No email or success notice removed; wording changed. | Keep: a real false-claim bug after deferred awards. The same welcome email is queued, with verification guidance; previously queued positive-credit receipts retain their recorded amount. |
| Raw welcome-mail exception logging / unused import | No user-facing behavior. | Keep safe fixed logging and remove unused import; avoids leaking raw transport details. |
| Google duplicate lookup / immediate starting balance | No sign-in or account-creation function removed. | Keep shared grant; subject to the explicitly approved timing/inbox/IP policy. |
| New verified Google account's forced local-verification email/notice branch | YES: the extra local verification step was removed. | Explicitly APPROVED now for NEW Google users with a valid true ID-token claim. False/missing claims use the existing code service under the owner's subsequent explicit answer. No code step is skipped for an existing-email collision. |
| Existing-linked-subject short return replaced by automatic local-email verification | YES: could skip that existing user's local verification requirement. | RESTORED: callback no longer marks an existing local address verified. Original identity-bound login/local-verification policy applies. Only an already-verified pending bonus can be retried, so no proof step is skipped. |
| GoogleConfirmationController success extension | No code/password/session function removed. | Original legacy success message restored exactly; only newly granted/blocked bonus outcomes append guidance. The original proof service still precedes linking/login. |
| EmailVerificationController standalone mark/event replaced by transactional mark/grant | No verification step removed. | Keep: same signed link, recipient hash, guest/login boundary, replay behavior and legacy success messages. Transaction/locks add the explicitly requested grant and prevent partial/repeated awards. |
| Welcome email unconditional “you have credits” paragraph | No email/function removed; copy conditional. | Keep correction: pending new accounts have no credits yet. Positive-credit historical welcome receipts are preserved. |
| Owner-alert label map, signals, Admin controls/dashboard, verification notice | No existing function removed. | Additive only; old owner-alert cooldown/delivery and Admin controls remain. |
| Privacy page “all associated data” deletion sentence | No deletion/export function removed; policy wording changed. | Keep real accuracy fix: owner-required anti-abuse hashes survive deletion, so the old absolute deletion statement would be false. Account/clip deletion and support export remain. |
| Signup/Google/pricing test expectations and fixture migrations/query bound | No product behavior. | Tests follow explicit owner-approved bonus timing and Google branches. Original security tests retained; false/missing rejection cases are now separately tested as code-before-login/link/bonus. New dashboard count adds one indexed query; no-hydration checks remain. |

No file deletion, payment/sharing/playback/Create/player-function removal or unrelated code rewrite. All Studio inline scripts (five on current HEAD) and the Account deletion inline script remain byte-for-byte unchanged. The local CSS backup directory remains untouched and excluded. This follow-up adds password capability and restores existing-account verification behavior; the only skipped user step is the explicitly approved new-verified-Google step.

## Validation and operational boundary

Focused signed-token/code/identity/bonus suite:80 tests /1,050 assertions PASS. Tests sign synthetic RSA ID tokens and fake JWKS/transports; verify actual false/missing claim dominance over true userinfo, no pre-code login/link/bonus, original collision proof, invalid JWT cases, inbox/IP blocking, optional password setup, invalid reset-token rejection, successful reset/password login and grant recovery after a synthetic ledger outage. Existing legacy code tests prove expiry/attempt/resend/email/session/single-use protections.

LIVE read-only SQL-guarded Account rendering confirms Set a password and the original change-password form; cached route/provider registration also PASS. This is direct rendering, not live browser OAuth acceptance. No new migration, production test signup/account/password/balance write, real Google exchange, reset email or provider/payment call. Route and Blade caches refreshed as shrang for the new optional Account action; production config cache never cleared. The prior bonus migration/backup remain as recorded. Tests use isolated SQLite :memory:, fake mail/network and null logging. No staging, commit, push or new worktree. Final broader affected regression: **432 tests /5,959 assertions PASS**. The selection includes Auth, Admin, Credits, Billing, Generation, pricing, owner alerts and bonus rules, excluding the four previously baseline-proven failing auth/moderation fixture classes; it does not claim the entire repository suite is green.32 changed/new PHP/Blade lint, shell syntax and git diff --check PASS. Byte comparison to HEAD confirms all five Studio script blocks and the Account script unchanged. Exact final mandatory smoke PASS list follows.


Final `scripts/smoke.sh`: **58 PASS lines /zero FAIL /426 PHP assertions**,390/1440. The runner now includes the real signed-fixture GoogleOwnerFlowTest, so its Google/code/password PASS line is backed by executable checks.

Exact PASS list:

```text
PASS 390: login
PASS 390: Create v2 full flow + submit
PASS 390: progress ready + automatic Studio open
PASS 390: Studio play/time/duration/pause
PASS 390: Download MP3
PASS 390: Copy Link
PASS 390: Open Player
PASS 390: logged-out /s/{token} playback
PASS 390: regenerate audio → progress → ready
PASS 390: cover → progress → candidate; Use new / Keep old / history; playback
PASS 390: reel button → progress → ready
PASS 390: background music → progress → ready
PASS 390: My Clips lists created song
PASS 390: Discover
PASS 390: Credits page
PASS 390: checkout start (fake Stripe; no charge)
PASS 390: Account save + reload
PASS 390: logout
PASS 390: public player playback
PASS 390: Admin login
PASS 390: Admin dashboard
PASS 390: Admin jobs
PASS 390: Admin clips
PASS 390: Admin settings
PASS 390: Admin pricing/audits; live package counts; stale quote/credit dialog; signup bonus; restore
PASS 390: all pages HTTP 200 and zero JS/console errors
PASS 1440: login
PASS 1440: Create v2 full flow + submit
PASS 1440: progress ready + automatic Studio open
PASS 1440: Studio play/time/duration/pause
PASS 1440: Download MP3
PASS 1440: Copy Link
PASS 1440: Open Player
PASS 1440: logged-out /s/{token} playback
PASS 1440: regenerate audio → progress → ready
PASS 1440: cover → progress → candidate; Use new / Keep old / history; playback
PASS 1440: reel button → progress → ready
PASS 1440: background music → progress → ready
PASS 1440: My Clips lists created song
PASS 1440: Discover
PASS 1440: Credits page
PASS 1440: checkout start (fake Stripe; no charge)
PASS 1440: Account save + reload
PASS 1440: logout
PASS 1440: public player playback
PASS 1440: Admin login
PASS 1440: Admin dashboard
PASS 1440: Admin jobs
PASS 1440: Admin clips
PASS 1440: Admin settings
PASS 1440: Admin pricing/audits; live package counts; stale quote/credit dialog; signup bonus; restore
PASS 1440: all pages HTTP 200 and zero JS/console errors
PASS PHP: login/logout; product pages; Account persistence; Admin authorization/routes
PASS PHP: normal generation/billing workers with fake AI; fake checkout only; zero paid orders/external HTTP
PASS PHP: approved action pricing; length-based regeneration; frozen reservations; deletion-safe daily reel cap; pricing audits; live package math; new signup bonus and unchanged existing balances
PASS PHP: Google verified ID token to Create with 20 credits; false/missing claim code step; existing-email code before linking; optional password setup and Forgot password
PASS PHP assertions: 426
PASS CORE SMOKE — 390/1440; isolated SQLite :memory:; no production writes, paid AI or real payment
```

Private final artifacts: `/home/shrang/experiments/google-owner-flow-20261130/`.
