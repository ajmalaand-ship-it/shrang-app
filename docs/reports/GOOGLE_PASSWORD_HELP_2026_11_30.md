# Google-linked login help and optional password reminder — 2026-11-30

Package `G5-GOOGLE-PASSWORD-HELP-01`; current/input HEAD `7d67b38112dac1372247edfc18155d649403dc4f`. Builds on the same uncommitted signup/Google owner-flow work. IMPLEMENTED / PUBLISHED / OWNER REVIEW PENDING; no commit/push or Gate closure. Gate5 remains OPEN.

## Owner decision and existing-first behavior

Owner reports that a Google-created user trying the normal password form receives an unhelpful generic error. Existing Google signup stores an unknown random hashed placeholder, not an empty database password; old hashes cannot reveal whether a user later chose a password. No hashes were classified or replaced. Ajmal explicitly resolves historical ambiguity: **“Show guidance for ALL Google-linked accounts (new and old), preserve all existing passwords.”** The exact revised guidance is:

> This account is linked to Google. Tap Google Login to sign in, or Forgot password to set a new password.

The existing LoginController still validates, checks its original five-attempt/60-second normalized-email+trusted-request-IP limiter, attempts normal active-account authentication, regenerates the session, enforces verification policy, clears successful counters and honors intended redirects. After a failed attempt it increments the same limiter and uses the guard's already-attempted user to check the existing Google relationship. All active Google-linked accounts get the owner's guidance, including those with a usable password; this explicitly supersedes the initial Google-only condition. Unknown email, non-Google wrong password and inactive-account failures keep exactly “These credentials do not match our records.” No user record/password hash or Google identity is returned. Password input is never flashed. The existing Google Login button and Forgot password link remain.

EXISTS / KEEP / PROTECT: Google signup/code/collision/verification/bonus rules, normal password login, current-password validation, Account Set a password, Forgot password, reset token broker/email/expiry/throttle, reset page/action, password hashing, sharing, playback, generation and payment flows. No additional Google signup steps. Forgot password already works for Google users; tests now additionally prove its first-password state and disappearance of the reminder.

## One optional reminder, no player interruption

MISSING → ADDED: one shared card partial with the exact copy “Set a password so you can also log in with your email (optional)”. Its CTA goes to existing Account password settings at `/account#password-settings`; no new password page or reset implementation. Account retains its existing Set a password mail-link action, sign-out guidance and current-password change form.

Studio renders one card only on the owner's first currently ready Song with ready primary song_audio; not processing/failed clips, Bed/uploaded audio, other users' clips or subsequent ready Songs. It remains available there until dismissed, with a durable per-account dismissal timestamp. Dismissal is idempotent, CSRF/auth/throttle protected and owner-only, under the existing AccountWriteGuard row lock. The small external JS submits only that form, removes the card only after confirmed JSON success, retains it on failure, and never reloads or touches playback. No-JS fallback returns to that Studio normally. Dismissal persists across reloads/sessions/other songs; it does not hide the Account card.

Account continues showing the card until a usable password is positively recorded. A nullable private `has_login_password` marker distinguishes known state from unknown history: new Google creation=false; new password signup=true; old accounts=NULL, with every old hash preserved. The existing model password-saving path records true after a password change/reset/rehash, and successful password login records true without replacing its password. Known-password and non-Google accounts get no card. Historical Google-linked unknown-state accounts can see the optional card until positive password proof; this does not claim to infer their existing password or prevent its use. Fields are hidden in User serialization and not accepted from request mass assignment.

## Verified backup and additive migration

Normal backup completed **2026-11-30 23:42:28 UTC**, database disposable restore PASS and media verification PASS before only migration `2026_11_30_110000_track_google_password_setup.php`. Adds nullable `has_login_password` and `password_reminder_dismissed_at` to users. Pre/post comparison proves all **1,987 existing password hashes, balances and remember tokens unchanged**, and ledger count unchanged. Historical marker state remains NULL; no password reset or destructive backfill. Down deliberately refuses dropping state/preferences during code rollback.

LIVE existing password-reset token table confirmed present; no duplicate reset table added. Route/Blade caches refreshed as shrang, source/public JS published identically; config cache never cleared. LIVE direct read-only Account and first-ready-Song Studio render with a before-execute SQL write-denial guard confirms one Studio card, Account card and original password form, plus cached dismissal route. No production login/reset/dismiss action, test account/song/credit write, real Google/provider/payment/mail call or queue restart. No new worktree, staging, commit or push. `resources/css/backups/` untouched.

## Tests and evidence

Focused **29 tests /494 assertions PASS**: new/old/known-password Google-linked failed login gets exact wording; normal/unknown/inactive failures generic; same five failures then60-second block; first-password reset and password login; Account/Studio card disappearance after setting; first ready Song only, no Bed/later Song/processing/non-Google/known-password card; durable idempotent dismissal, Account card retained, cross-account dismissal denied; current-password validation preserved; successful old password login records state without replacing its hash. Original Google owner-flow and throttle suites retained. A new fixture initially lacked its reset-token table; corrected in the fixture only after independently confirming the LIVE table exists.

Broader affected Auth/Admin/Credits/Billing/Generation/pricing/owner-alert/bonus suite **387 tests /5,170 assertions PASS**, excluding the four previously independently baseline-proven failing fixture classes. This is not a full-repository zero-failure claim. All tests require SHRANG_TEST_ENVIRONMENT=isolated and SQLite :memory:, fake mail/provider/payment transport and null/separate logging.

Browser checks390/1440 use the actual PHP-rendered partial, published JS and existing CSS, with every request intercepted: setup link, exactly one card, no overflow, failed dismissal/retry, continued advancing audio without reload, and no recurrence after reload PASS; zero JS exceptions. Intentional503 exercises the error path. Both width screenshots visually reviewed. New checks are included in scripts/smoke.sh along with all original checks.

PHP/Blade lint38 changed/new files PASS; JS/shell syntax, source/public JS parity, git diff --check PASS. All five original Studio inline script blocks and Account's deletion script remain byte-for-byte identical to HEAD. Final smoke PASS list is appended below.

## Every removed/replaced block in this follow-up

- LoginController's unconditional generic-error expression is replaced by the owner-approved conditional guidance. The original generic text remains for all other failures. No login input, validation, throttle, sign-in or redirect removed. Successful login adds only proven-password metadata.
- User casts/hidden fields/model saving hook are additive. Hashing and all existing password/reset functions remain. No password hash is rewritten by migration, failed login, reminder rendering or dismissal.
- Google/Register pending-state initialization lines gain only explicit password-state markers. No Google signup code/verification/password step added or removed; all bonus logic stays in the same existing service.
- Studio's view-data return gains the reminder boolean. Existing queries/actions/player scripts and markup remain; the shared card is inserted without moving/removing any Studio block. One owner-only dismissal method/route is additive.
- Account's existing password-section wrapper gains an anchor ID and a shared reminder is inserted. Its Google/password/reset/deletion forms and script remain intact.
- Shared/custom test fixtures gain the real additive migration. Smoke adds the new PHP class and scoped browser test, preserving every prior test and PASS check. No skip introduced. The synthetic reminder HTML is private test evidence only.

No file deletion or user-facing function/step removal. Prior replacement audit remains at [Google owner-flow report](GOOGLE_SIGNIN_OWNER_FLOW_2026_11_30.md). This issue changes guidance and adds an optional reminder; it forces no password/signup step.

Rollback: restore only this issue's changed source/assets to the pre-issue reviewed version, retaining additive columns and dismissal/password markers. Do not change passwords/balances or roll back the earlier bonus/Google-flow package. Exact evidence is retained privately under `/home/shrang/experiments/google-password-help-20261130/`.


Final mandatory `scripts/smoke.sh`: **61 PASS lines /zero FAIL /530 PHP assertions**,390/1440. It retains all prior Core/Pricing/Google checks and adds GooglePasswordHelpTest plus the actual-rendered-card browser test. No production test writes or real provider/payment/mail calls.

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
PASS 390: optional password reminder; existing setup link; dismiss failure/retry; no playback interruption or reload recurrence; zero JS exceptions
PASS 1440: optional password reminder; existing setup link; dismiss failure/retry; no playback interruption or reload recurrence; zero JS exceptions
PASS PHP: login/logout; product pages; Account persistence; Admin authorization/routes
PASS PHP: normal generation/billing workers with fake AI; fake checkout only; zero paid orders/external HTTP
PASS PHP: approved action pricing; length-based regeneration; frozen reservations; deletion-safe daily reel cap; pricing audits; live package math; new signup bonus and unchanged existing balances
PASS PHP: Google verified ID token to Create with 20 credits; false/missing claim code step; existing-email code before linking; optional password setup and Forgot password
PASS PHP: Google-linked login guidance; generic normal/unknown errors; original login throttle; first-password reset; first-ready-song reminder; durable owner-only dismissal and Account reminder
PASS PHP assertions: 530
PASS CORE SMOKE — 390/1440; isolated SQLite :memory:; no production writes, paid AI or real payment
```
