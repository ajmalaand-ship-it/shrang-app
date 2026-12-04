# Pashto singing rebuild — Step 1

The owner approved the clean pipeline for 60-second and three-minute Pashto songs. It runs inside the song job after the user submits lyrics, including lyrics from Write for me. The five steps are in `app/Services/Pashto/`. The pipeline keeps Eastern singing substitutions and song structure on the provider copy. Studio, share and lyric timing still use the stored original. Reel drawing still strips harakat. The 30-second song job retains the ordinary prompt and Lyria Clip route.

The marking loop sends one request at a time per job. GPT‑6.2 Astra has a 10-second call limit and Gemini 3.1 Pro has a 26-second limit. A successful marking may receive one top-up from the same provider containing only unresolved words. The worker carries allowed marks onto matching source letters when needed. It preserves a valid first result if the top-up fails. A chunk may go out plain when both providers fail. If the overall 250-second budget expires before a chunk can be attempted, the job's failure handling runs before any Lyria request. Coverage measures eligible letters and makes incomplete results visible.

The short three-minute arrangement chooses an authored chorus where present, then the most repeated couplet, then the opening couplet. Long three-minute lyrics retain every lyric line in order, with introductory and closing instrumental sections and breaks between stanzas. The provider prompt uses the selected Shrang style and voice, or the Pashto folk fallback with rubab and tabla. Admin Jobs exposes original lyrics, the separate outgoing lyrics block, coverage, chunk providers and response text. Recovered calls remain attempt notes. The real-error query counts terminal failure or dispatched long Pashto coverage below 80% once per live job.

The private detached worktree `/home/shrang/worktrees/pashto-singing-step1` was built from `b19782e`, with the prior uncommitted live state carried forward. The focused suite passed 45 tests and 495 assertions in an isolated network namespace with mocked providers. Review found the existing one-line dashboard timestamp expression and owner-alert filter were extended to account for sub-80% results. The existing short-song and original-text paths were kept. No production data migration or real provider checks were used.

The final focused run included failure presentation and passed 57 tests and 569 assertions. The checked production configuration had both marking credentials available and Lyria selected for music. Both workers restarted and became active on new PIDs. The verified deployment used the explicit publish list and private rollback copies. No paid calls or commit.

### Deployed checkout smoke

<details>
<summary>66 PASS results as shrang</summary>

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

</details>


## Final-vowel jazm

The owner specified that final ه/ـه, ې, ي, ی, ۍ, و and ا must not carry jazm. Both providers receive the same instruction, and chunk output is cleaned before coverage scoring and Eastern substitutions. The cleanup removes only U+0652 on those endings and preserves other marks and internal jazm. Lyrics stored for display remain the user's original. Mocked tests covered OpenAI and Gemini, punctuation, connected final he, and other retained marks. The verified edit was prepared in the private worktree `/home/shrang/worktrees/pashto-final-jazm` from `b19782e` with live changes overlaid.

<details>
<summary>66 PASS as shrang</summary>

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

</details>

## Zer before ې

The shared instruction forbids zer (U+0650) on a letter immediately before ې. Cleanup applies after provider marking and preserves all other marks. Mocked OpenAI and Gemini tests exercise the three requested examples, preservation of tashdid on the same letter, and retention of an unrelated zer. The existing private worktree `/home/shrang/worktrees/pashto-final-jazm` at `b19782e` was reused for focused verification. Seven pipeline tests passed. A wider check in that worktree also reproduced seven failures and one error in the separate ClipSongPolicy tests with the change reverted.

Both queue workers restarted on new PIDs. Eight live-checkout focused tests passed with 49 assertions. No commit or paid calls.

<details>
<summary>66 PASS as shrang</summary>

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

</details>

## Pre-commit smoke

<details>
<summary>66 PASS as shrang</summary>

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

</details>
