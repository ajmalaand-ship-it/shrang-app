# Welcome email and Create language-row corrections — 2026-11-30

Package `G5-WELCOME-LANGUAGE-01`, reviewed/current HEAD `7d67b38112dac1372247edfc18155d649403dc4f`. Bounded owner-requested corrections on the existing uncommitted signup/Google package. IMPLEMENTED / PUBLISHED / OWNER REVIEW PENDING, no commit/push; Gate5 OPEN.

## Owner evidence and corrections

Owner manual test PASS: a Gmail +1 alias received zero credits because the normalized inbox already received its bonus. This accepts that observed inbox-reuse rule only; no whole-Gate/product acceptance inferred. Existing normalization, retained hashes, rolling IP grants, verification timing and ledger remain protected.

1. WelcomeMail now reads fresh account state when rendered and asks the existing SignupBonusService whether a verification offer is appropriate. The same inbox/IP eligibility predicate is shared with the existing locked grant transaction, not duplicated in the mail layer. Only active, unverified, pending, non-deleting accounts with a positive current free_tier_bonus, unclaimed normalized inbox and room under the rolling IP limit get “Verify your email to get your [live amount] free credits.” Blocked, handled/legacy, already-verified, missing-IP or disabled-offer zero-credit welcome emails use neutral account-ready copy with no free-credit claim. The existing mail, action button, feature list and support footer remain. Existing positive-credit historical welcome receipts retain their recorded awarded amounts; the current live setting controls the pending offer, not retrospective receipt repricing. Eligibility is read at rendering; verification remains the sole authoritative transactional grant and does not reserve a future bonus in advance.
2. LanguageService now owns the same13 visible generation codes and native/English name map previously local to Create v2. Both Create and WelcomeMail use this map, with English names alphabetized as in the UI. The email lists Arabic, Dari, English, Farsi, French, German, Hindi, Japanese, Korean, Pashto, Portuguese, Spanish and Urdu through the shared data, not a hardcoded list. Existing interface languages, backend SUPPORTED/legacy fa compatibility and enum values are untouched. No generation language was added or removed.
3. Every existing Create v2 language label gets dir=ltr and the scoped row CSS fixes physical text alignment to the left. Native spans keep dir=auto, their actual RTL direction and isolated bidi text. English stays after native; the existing check circle stays right. This applies in both LTR/RTL page directions, without changing global RTL styles or the selected-language card. Radios, names, values, hidden selected row, search, alphabetical order, selection/Next and all wizard steps remain.

Exact owner-approved blocked_email message: “Free credits were already given to this email inbox. You can still use Shrang and buy credits anytime.” Other blocked outcomes unchanged.

## Tests, publication and side effects

59 focused tests /780 assertions PASS; expanded affected **126 tests /1,453 assertions PASS** across welcome/bonus, Create v2, pricing, registration/verification, Google owner flow and owner alerts. Cases cover live20→37 setting changes even after constructing the mail, normalized Gmail/googlemail plus/dot reuse with zero award, queued-state changes before render, already-handled/verified users, disabled bonus, IP window/full/expiry, neutral blocked mail, positive historical28-credit receipt preservation, exact blocked copy, shared13-language catalog, no legacy fa duplicate, and all label/span direction/order attributes. Mail eligibility checks create no bonus decision or ledger row. Original bonus and Create tests retain their existing checks.

Browser checks at390/1440 × LTR/RTL page direction: actual PHP-rendered Create, published CSS and unchanged wizard JS; all13 rows measured using actual native-text glyph bounds, English bounds and check-circle bounds. Arabic/Dari/Farsi/Urdu/Pashto retain RTL native text and correct search/selection/Next behavior. No overflow or JS exceptions. Selected hidden row is temporarily unhidden only in the geometry measurement, then restored before screenshots and interaction. Screenshots retained;390/RTL visually inspected. Every HTTP request intercepted; no generation/provider/analytics transport.

Six changed/new PHP/Blade files lint PASS on web PHP8.5 and worker PHP8.3. Source/public CSS parity and diff/shell checks PASS. Published CSS is backed up privately before copying only the reviewed source file; the existing broad CSS helper was inspected but not run because it clears global application cache unnecessarily. Compiled views refreshed as shrang, config/global application cache not cleared. Graceful queue:restart broadcast ensures queued mail uses the changed Mailable/service; both existing worker units finish current work, restart with new PIDs and are active. No abrupt kill, manual queue work or new job dispatch. No new migration, live test signup/email/bonus/credit/payment/provider action, worktree, staging, commit or push. Known resources/css/backups/ untouched.

LIVE read-only direct rendering under a before-execute SQL write-denial guard confirms an actual blocked welcome contains no free-credit claim and Create has13 LTR labels/native auto spans. Analytics disabled only in that ephemeral read process, no persistent setting changed. No email sent. Actual HTTPS versioned CSS returns200 and exactly matches source/public bytes. Final mandatory smoke and exact PASS list follow below; no full-repository zero-failure or real email-client/native-language acceptance inferred.

## Removed/replaced inventory — no user step or function removed

- SignupBonusService's existing inbox/IP decision block is extracted into one private predicate and called from the same locked transaction; read-only mail eligibility reuses it. Same comparisons/window/limits/claims/ledger behavior. Only blocked_email guidance is reworded at explicit owner request.
- Welcome's unconditional zero-credit pending promise is replaced with eligibility-guarded live wording or neutral copy. Hardcoded six-language sentence is replaced with the shared13-language names. Positive earned-credit receipt paragraph, mail itself, Start Creating button, feature list and support footer remain.
- Create's local13-code/name setup moves into existing LanguageService; its style-building loop reads those same codes. No choices/order/labels or controls removed. Each row gains dir=ltr; only its two existing scoped CSS declarations gain direction/text alignment/bidi isolation. Native dir=auto remains. No original JS or inline script changed.
- Tests/smoke add the new PHP case and four layout browser checks. All existing core smoke checks remain; no test skip or function deletion.

Private evidence `/home/shrang/experiments/welcome-language-polish-20261130/`. Rollback can restore only these exact source/published/view paths from their pre-correction version and refresh views/graceful worker freshness, keeping all earlier signup protections and database state. No database restoration or credit/password reversal is appropriate for this copy/layout correction.


Final mandatory `scripts/smoke.sh`: **66 PASS lines /zero FAIL /619 PHP assertions**,390/1440. All previous checks retained; new welcome and four direction/layout checks included.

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
PASS 390/ltr: all 13 language rows native-left/English/check-right; native RTL retained; Arabic/Dari/Farsi/Urdu/Pashto search and selection; no overflow/JS exceptions
PASS 390/rtl: all 13 language rows native-left/English/check-right; native RTL retained; Arabic/Dari/Farsi/Urdu/Pashto search and selection; no overflow/JS exceptions
PASS 1440/ltr: all 13 language rows native-left/English/check-right; native RTL retained; Arabic/Dari/Farsi/Urdu/Pashto search and selection; no overflow/JS exceptions
PASS 1440/rtl: all 13 language rows native-left/English/check-right; native RTL retained; Arabic/Dari/Farsi/Urdu/Pashto search and selection; no overflow/JS exceptions
PASS PHP: login/logout; product pages; Account persistence; Admin authorization/routes
PASS PHP: normal generation/billing workers with fake AI; fake checkout only; zero paid orders/external HTTP
PASS PHP: approved action pricing; length-based regeneration; frozen reservations; deletion-safe daily reel cap; pricing audits; live package math; new signup bonus and unchanged existing balances
PASS PHP: Google verified ID token to Create with 20 credits; false/missing claim code step; existing-email code before linking; optional password setup and Forgot password
PASS PHP: Google-linked login guidance; generic normal/unknown errors; original login throttle; first-password reset; first-ready-song reminder; durable owner-only dismissal and Account reminder
PASS PHP: eligible-only welcome bonus promise/live setting; blocked inbox neutral email; shared 13 generation languages; approved blocked message; LTR language-row markup with native auto direction
PASS PHP assertions: 619
PASS CORE SMOKE — 390/1440; isolated SQLite :memory:; no production writes, paid AI or real payment
```
