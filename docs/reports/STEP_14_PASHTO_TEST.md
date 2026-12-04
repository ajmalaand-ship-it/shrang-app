# Step 14 · Pashto pronunciation owner review

[Open the private Pashto test](https://shrang.com/admin/pashto-test). The page follows the existing lyric-test owner boundary. Marks reviews and hand-marked references save separately from listening answers. Audio URLs use neutral A/B names, and a pair reveals its conditions and exact submitted prompts after the answer is saved. Both audio takes are required to answer a pair.

## Current production prompt and models

| Create duration | Model | Suffix appended by the provider |
| --- | --- | --- |
| 30 seconds | `lyria-3-clip-preview` | None |
| 60 seconds | `lyria-3-pro-preview` | ` Up to 1 minute.` |
| 3 minutes | `lyria-3-pro-preview` | ` Up to 3 minutes.` |

The explicit Create selections map to these models in [LyriaModeResolver.php, line 9](../../app/Services/AI/LyriaModeResolver.php#L9). The provider appends the suffix at [LyriaProvider.php, line 22](../../app/Services/AI/LyriaProvider.php#L22) and sends the result as one text part with audio output requested at [line 121](../../app/Services/AI/LyriaProvider.php#L121). Lyria 3.5 was used for the earlier experiment only.

The exact source text and assembly order are in [PromptService.php, line 127](../../app/Services/PromptService.php#L127), [SongVoices.php, line 15](../../app/Services/SongVoices.php#L15), [the Pashto pronunciation instructions](../../resources/prompts/pashto-music-pronunciation.txt), and [the consistency instructions](../../resources/prompts/pashto-music-consistency.txt). The prompt starts with duration, language and any chosen style, voice, title and creative direction. It adds the two instruction files verbatim apart from trailing line endings, then three closing pronunciation instructions. A literal `Lyrics:` line separates the poem inside the same text part. Optional pronunciation notes, the instruction against imitating an existing song or artist, and the duration reminder follow the poem. The builder adds no section tags. Tags already present in the prepared poem pass through. The pronunciation file names Persian, Dari, Urdu and Arabic among the accents to avoid, and the consistency file repeats the direction.

## Owner-poem test

The new input was copied with the owner’s exact letters, punctuation, spaces and line breaks, including the blank lines in poem 2. There were four marking requests. `gemini-flash-latest` resolved to `gemini-3.8-flash`. The newest general text Pro listed for the configured key was `gemini-3.1-pro-preview`.

| Poem | Flash | Pro |
| --- | --- | --- |
| Owner poem 1 | Failed exact-text validation. Original used. | Failed exact-text validation. Original used. |
| Owner poem 2 | Valid insertion-only result, 49 added marks | Valid insertion-only result, 58 added marks |

Validation checks character preservation, permitted marks and placement. The owner’s review determines whether the marks are correct. Poem 1’s two P1 samples therefore represent the same plain-lyrics condition. Poem 2’s baseline was blocked by `RECITATION` with HTTP 200. The four reserved calls covered one P1 pair per poem. The extra P1 takes and P2–P4 were deferred at the hard cap.

## Call accounting and evidence

The stopped run reserved 36 attempts. It saved 19 Clip and 13 Lyria 3.5 tracks, received one Clip `RECITATION` block, and had three Lyria 3.5 requests in flight when stopped. All 36 count against the cap. The completed tracks are $1.80 at list price, and the ceiling for all 36 attempts is $2.08. Its four text calls add about $0.119 at standard rates. The original audio and its manifest remain in the original private directory. The new page uses a separate private directory for the new poems and audio.

The owner-poem run reserved the four remaining Clip attempts, with a list-price music ceiling of $0.16. Its four marking calls add about $0.106. Combined ceiling including both text runs is $2.46 at standard list prices, rounded to cents. The final provider invoice and the charges, if any, for rejected or interrupted calls were unavailable. [Lyria pricing](https://aistudio.google.com/docs/pricing#lyria-3) · [Gemini pricing](https://aistudio.google.com/docs/pricing#gemini-3-8-flash)

No production generation instructions or settings changed. The source diff removes no blocks. No commit.

The four owner-poem calls saved three playable 30.77-second clips, or $0.12 at the per-song rate. The estimate based on all delivered audio and reported text tokens across both runs is $2.14. The maximum based on all reserved music attempts plus the text tokens is $2.46.

The focused admin suite passed 9 tests and 275 assertions. It checked owner access, range playback, hidden conditions before voting, one saved answer per pair, and persistence of marks reviews and references. The live anonymous request redirected to sign-in. Both accepted marked texts passed revalidation against the supplied originals.

<details>
<summary>Core smoke as shrang · 66 PASS</summary>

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

## Owner-poem continuation with approved normalization

The continuation has its own 40-call music cap and its own private manifest and audio. Earlier audio, scores, and costs are excluded from this run. The supplied text and the normalized test input are both visible on the owner page. The previous run preserved the original on validation failure and discarded the model's rejected text. Exact differences in those historical Flash and Pro replies cannot be recovered from the saved manifest. The runner captures fresh diagnostic replies against the original Poem 1 separately and retains any rejected text privately.

Poem 1 required six approved substitutions, listed by one-based line and code-point column.

| Positions | Original | Test input |
| --- | --- | --- |
| 2:12 and 4:15 | U+0649 | U+06CC |
| 3:7, 3:26, 4:7 and 4:14 | U+0643 | U+06A9 |

Poem 2 required zero substitutions. Both P1 arms use the same normalized base so the addition of marks is the only lyric change. All other original characters and line breaks are preserved. On top of that base, the new prompt puts the final two lines under `[Chorus]` and the earlier lines under `[Verse]`.

| Poem | Flash | Pro | Music marking source |
| --- | --- | --- | --- |
| 1 | Passed, 75 inserted marks | Failed. At 1:4 it replaced U+06CC with U+064A. | Flash |
| 2 | Passed, 35 inserted marks | Passed, 53 inserted marks | Pro |

The music matrix reserves 20 Clip and 16 Lyria 3.5 requests. Each blocked request is kept as recorded, with zero retries. The two P1 conditions share all instructions. P2 varies the prompt, P3 varies the direction language while holding the style words and section tags fixed, and P4 varies both the prompt and whether the lyrics carry marks. P4 cannot isolate the effect of marks on its own.

### Exact differences on replay of the old Poem 1 request

Both fresh requests failed the same exact-text validator against the unnormalized Poem 1. These are observed code-point changes in the replays. The historical rejected replies were discarded, so the replay cannot establish their exact edits. Positions are one-based line and code-point column. Approved pronunciation mark insertions are omitted from this comparison.

| Replay model | Positions | Original → returned |
| --- | --- | --- |
| Flash | 2:14, 3:3, 4:2, 4:12, 6:9, 6:14 | U+064A → U+06CC |
| Flash | 3:26, 4:14 | U+0643 → U+06A9 |
| Pro | 1:4 | U+06CC → U+064A |

The normalized Pro request still changed that same U+06CC at 1:4 to U+064A. The validator rejected it and the music tests used the accepted Flash result for this poem.

### Continuation results and verification

All 36 attempts produced playable tracks. Clip returned 20 tracks lasting 30.56–30.77 seconds. Lyria 3.5 returned 16 tracks lasting 61.41–66.87 seconds. All 18 pairs are available for blind review. P1–P4 each had zero blocked or failed requests and zero retries. In P1 the plain and marked conditions both completed all six takes. The earlier Poem 2 RECITATION block did not recur, so this run cannot establish whether marks affect blocking.

Music cost at list price was $2.08. The four normalized marking calls and two diagnostic replays cost an estimated $0.156 based on reported tokens. The continuation total is approximately $2.24, separate from earlier runs. [Google pricing](https://aistudio.google.com/docs/pricing)

The focused admin suite passed 9 tests and 276 assertions. An isolated owner-page render with the current manifest returned HTTP 200 and showed both owner poems and 18 pairs with no prompts exposed before rating. Core smoke ran as `shrang` and passed 66 checks with 619 PHP assertions. The itemized continuation smoke log is retained at `/home/shrang/experiments/step14-owner-normalized/smoke.log`. Production generation code, worker settings, and the previous experiment files were untouched. No commit.

## Simple 60-second owner comparison

The owner found Pashto Clip 30s already sounded great without preparation and narrowed this experiment to 60 seconds. No production prompts, scheduling, or duration settings changed. The existing Admin Pashto test page shows the new comparison first and retains older reviews and audio under a collapsed section.

Each poem has two Lyria 3.5 takes of each variant. V-A uses the current 60-second Shrang prompt and the normalized plain text. V-B uses the new positive Pashto prompt and the same plain text. V-C uses that exact new prompt with marks added to the same text. The two plain arms share the normalized base. The style and male voice are fixed across the three versions. The three version positions are shuffled independently per poem and saved. The page reveals the mapping after the owner answers the single question for that poem.

Gemini 3.1 Pro added 79 valid marks to Poem 1 on its second attempt, with the explicit U+06CC and U+064A preservation instruction. The runner treated fewer than ten insertions as too few for this six-line poem. The second result passed without using the Flash fallback. Poem 2 reused its previously validated 53 Pro marks.

All 12 music requests succeeded within the new cap of 14. No blocks or retries. The saved tracks measured 62.12–66.87 seconds. Estimated cost is $0.960 for Lyria and $0.072 for the two marking requests, or $1.03 total. [Google pricing](https://aistudio.google.com/docs/pricing#lyria-3-5)

The focused Admin suite passed 9 tests and 288 assertions. An isolated owner render with live experiment files returned HTTP 200 with twelve new audio players, two questions, and no revealed version labels. No earlier UI or results were removed. The previous sections are collapsed at page load. No commit.

<details>
<summary>Simple 60-second test core smoke as shrang · 66 PASS</summary>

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

## Per-song review and playback verification

The 60-second section now presents six numbered songs per poem in a stable shuffled order. Each song saves a pronunciation rating and optional note independently. The version mapping and totals render only after all six ratings for that poem are saved. Earlier experiments, twelve source tracks, the original manifest, and any earlier votes stay in their existing files. Per-song ratings use a separate file.

All twelve original files were valid MP3s. The original URLs returned HTTP 200 and 206 through the isolated authenticated application, including both former Version 3 pairs. The reported failure did not reproduce on those URLs in that environment. The redesign uses same-origin numbered MP3 URLs and loads metadata to show duration before play. Each numbered route returned HTTP 200 for the full file and 206 for a byte range. The live guest URL redirected to sign-in. No authenticated live session was used for the tests.

Browser checks at 1440 px and 390 px used copies of the real tracks in an isolated fixture. All twelve players advanced past zero at both widths. The checks passed for one-click save, recall after reload, the six-rating reveal, totals and winner, and horizontal fit. The focused admin suite passed 9 tests and 304 assertions. No generation calls or production rating writes were made.

Removed only the old three-version player grouping, one-answer-per-poem form and its submit handler from the 60-second section. The legacy audio URLs and older experiment sections remain. No commit.

<details>
<summary>Redesign smoke as shrang · 66 PASS</summary>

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

## Phase 2 · long-song production path and three-minute owner check

The owner rated the blind Better prompt + harakat version highest for both poems, at 4/4 and 3/4. The prompt-only version did not help. The 30-second Clip path remains as before.

The new private AI Settings switch defaults to Off and was verified Off after publication. When enabled, the worker applies the two letter substitutions to a provider-only copy for Pashto 60- and 180-second jobs. Gemini Pro can add the five approved marks only, with an exact code-point check and up to two retries. An unavailable or invalid marking result falls back to the normalized plain copy and still uses the new positive Pashto prompt. Each production marking attempt records sanitized status, token usage and estimated cost where available. The job keeps the marking result in a separate admin-visible field, which is reused if the music job retries.

The Write for me button puts its output into the same lyrics field submitted to the same song job. Studio and the share player use the canonical original. Reel timing resolves against the original text. Only the renderer's copy loses U+064B–U+065F and U+0670, preserving line and word timing values.

The private Poem 2 check used the same marking, prompt and Lyria 3.5 transport as the worker. It ran outside the customer queue with no clip, credit, or job database writes. One paid music attempt produced a playable 179.15-second track with validated Pro marks. Estimated cost was $0.08 for music and $0.038914 for marking. Both audio and rating are on [Admin → Pashto test](https://shrang.com/admin/pashto-test#three-minute). The isolated owner page returned HTTP 200 and the preview byte range returned HTTP 206. The live guest route redirects to sign-in. [Google pricing](https://aistudio.google.com/docs/pricing#lyria-3-5)

The detached private build worktree `/home/shrang/worktrees/step14-phase2` starts at `c0367ad` and contains the tested package plus the previous uncommitted experiment overlay. It is retained with the private rollback backup and explicit publish list in `/home/shrang/experiments/step14-three-minute/`. Both workers restarted gracefully and were active on new PIDs. Focused isolated tests passed 24 tests and 567 assertions. Staged core smoke passed 66 checks and 619 PHP assertions. No commit.

Replaced only the legacy singing-version preference for reel timing with canonical lyrics, and removed the share player's display trim to retain the exact original text. The standard generation branch stays in place for all jobs outside the Off/On switch's Pashto long-song scope. Earlier experiment UI, recordings and ratings are retained.

<details>
<summary>Phase 2 published checkout core smoke as shrang · 66 PASS</summary>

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

### Owner listening result

The owner heard invented words in the three-minute Poem 2 recording. This fails the lyric-fidelity check even though the Gemini marking pass preserved the input words. The shared 60-second and three-minute rollout switch was verified Off after the report. The recording remains available as evidence. No further generation was run.

## Phase 3 · rollout and structured Poem 2 comparison

The owner rated the first minute of the original three-minute take OK with two wrong words and found the second half hard to understand. The original run's parser kept the MP3 and duration and discarded the provider's text and structure blocks. Its manifest contains no provider timestamp or retrievable interaction ID. The saved evidence therefore establishes the owner's listening observation in approximately 0:00–1:00 and the latter half, but cannot distinguish invented lines, repeated lines or garbled delivery at specific timestamps.

At the owner's direction, the shared 60-second and 3-minute setting was turned On for everyone through the existing admin settings handler. The 30-second Clip route is unaffected. Both workers restarted gracefully and were active on new PIDs. Phase 2 and the prior Step 14 work were committed in `211f305`. No push.

The structured owner-only follow-up used the previously validated Pro marks. The opening couplet was selected for the chorus. The introduction, two breaks and outro were reserved for instrumental playing. The remaining couplets were used in order with the opening couplet repeated at the three planned chorus points. Two requests produced playable tracks of 181.00 and 180.90 seconds. Two of four music calls used, no block or retry, estimated music cost $0.16. [Google pricing](https://aistudio.google.com/docs/pricing#lyria-3-5)

Both returned text blocks had twelve lyric lines. After removing formatting and diacritics for comparison, both matched the intended source-line order exactly `1, 2, 1, 2, 3, 4, 1, 2, 5, 6, 1, 2`. No extra words appeared in the returned text. The provider supplied section labels without timestamps. These text blocks are retained privately and do not verify the words sung in the audio. [Listen and rate both takes](https://shrang.com/admin/pashto-test#three-minute)

Focused tests passed 24 tests and 585 assertions, including separate ratings and access protection. The isolated authenticated page returned HTTP 200 and all three audio endpoints returned HTTP 206 for byte ranges. The original recording and rating were preserved. Its player and form now share the same rendering loop as the two additional recordings. Only that admin section and its routes were extended. The follow-up remains uncommitted.

<details>
<summary>Phase 3 smoke as shrang · 66 PASS</summary>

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

## Poem 3 · test-only three-minute direction

The owner rated the earlier structured Poem 2 takes Good and OK, and the original Bad. This follow-up uses only the private test runner. No user-facing generation behavior, setting, job, or worker changed.

Cleanup made no edits to the supplied poem. The two approved letter substitutions also had no effect on it. Whole-poem Gemini Pro marking timed out, so the same model marked the four stanzas separately. Their reassembled result passed the exact insertion-only check against the entire cleaned input and added 225 marks. All 20 authored lines, including the author's existing refrains and repeated words, were submitted in order. The opening couplet is the sole tagged chorus; three numbered verses carry the remaining stanzas. Instrumental directions sit outside the singable lines. The private short-poem formatter reuses an explicit source couplet as its chorus.

Both Lyria 3.5 requests succeeded, using 2 of the 3 authorized music calls. The audio measured 179.83 and 181.52 seconds. Each returned text block matched all 20 input lines in order after ignoring marks and formatting, with no added or omitted lines. Neither contained timestamps. The returned text is not a transcription of the singing. [Poem 3 recordings and rating controls](https://shrang.com/admin/pashto-test#poem-3)

The isolated owner page returned HTTP 200 with Poem 3 above Poem 2, and both audio routes returned HTTP 206 for byte ranges. Focused tests passed 11 tests and 338 assertions, including both structures, deterministic cleanup and rating persistence. The new section and its routes only extend the existing admin review. Nothing was removed. No commit.

<details>
<summary>Poem 3 core smoke as shrang · 66 PASS</summary>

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

## Private 60-second script comparison

The owner's eight-line excerpt matched the saved Poem 3 Pro text after applying the existing insertion-only check. Version A reused those marks. The whole-excerpt Gemini Pro transliteration timed out, then four two-line Pro requests succeeded. Version C passed the script, line count, per-line word count, and per-word required character checks. Repeated words retained their positions. These checks do not establish pronunciation. Slot B remains empty.

Both variants used the same male voice, style, 60-second target, and exact-lyrics direction. Four of five music calls succeeded, with two takes per script and no music blocks or retries. Actual durations ranged from 66.43 to 68.21 seconds. [Script test](https://shrang.com/admin/pashto-test#script-test) appears above the other tests, shows both supplied texts below the players, and reveals the version mapping after all four ratings are saved.

The isolated authenticated page returned HTTP 200 and all four numbered audio URLs returned HTTP 206. Focused admin tests passed 11 tests and 349 assertions, including result gating. Earlier experiments and ratings remain available. The admin UI reuses the existing song cards, which were extracted without removing the sixty-second review. There were no customer generation changes and no commit.

<details>
<summary>Script test core smoke as shrang · 66 PASS</summary>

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

## Private Harakat judge

The judge uses the exact eight lines from the prior script test. The reused Gemini 3.1 Pro version passed the insertion-only validator against every line, with 83 approved added marks. Anthropic and OpenAI were skipped. To run those providers, the owner must add `ANTHROPIC_API_KEY` and `OPENAI_API_KEY` to `.env`, respectively. No text requests were submitted for this run, so incremental text cost was $0. No music requests were made.

The eight lines appear first on [Admin → Pashto test](https://shrang.com/admin/pashto-test#harakat-judge). The judge stores a randomized assignment of available candidates per line and highlights inserted marks. Only X is available until the other providers can run. The identity and wins total appear after all eight choices are saved. The single candidate can be reviewed now. A comparison between providers requires their marked versions.

The isolated owner page returned HTTP 200 and showed eight lines and 83 highlights with the candidate identity hidden. Twelve focused admin tests passed with 373 assertions. The fixture checked a two-model reveal, tied-line counting, and the owner-only route. No previous test panels, recordings, or ratings were removed. No customer-facing changes or commit.

<details>
<summary>Harakat judge smoke as shrang · 66 PASS</summary>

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

### Three-model judging round

The added credentials loaded from the application environment, with no Laravel config cache present. Claude Fable 5.2 and GPT-6.2 Astra each passed exact-text validation on the first request. Gemini Pro's already validated version was reused. The new review round shuffles X, Y and Z separately on each line and preserves the previous Gemini-only round and any votes in its private directory. The authenticated isolated page returned HTTP 200 with eight lines and 24 candidate buttons, and model labels remained hidden.

Estimated incremental text cost was $0.093312 from reported token usage, including Claude's reasoning tokens. Claude used 627 input and 1,860 output tokens at $8 and $40 per million. OpenAI used 307 input and 286 output tokens at the same rates. No new Gemini or music calls. Neither application config nor live generation changed. No commit. [Claude models and pricing](https://platform.claude.com/docs/en/models/overview) · [OpenAI models and pricing](https://developers.openai.com/api/docs/models)

<details>
<summary>Three-model judge smoke as shrang · 66 PASS</summary>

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

## Production application

The owner selected Gemini Pro after it won four of eight harakat votes, versus two each for Claude and OpenAI. The owner rated the new three-minute direction OK and kept Pashto three-minute generation enabled with its existing warning.

The published 60-second and 3-minute Pashto worker path cleans only a provider copy and marks it by stanza, using up to six lines per request. Each response must preserve its input code points, and a rejected or timed-out chunk stays plain. The bounded marking deadline preserves time for the music job. The prompt asks for exact words in order. Three-minute songs use the authored chorus or a repeated couplet where available, otherwise the opening couplet for short poems. Long poems use their opening couplet as chorus and retain every authored lyric line once in order, with rubab breaks between sections. The 30-second generator remains on its existing route and prompt.

Studio, sharing, and lyric timing retain the original. Reels still strip harakat from the rendering copy. Lyria's returned text, when supplied, is preserved separately by attempt in the private job view. The new three-minute language allowlist defaults to all supported languages and was verified to include Pashto. Create, lyric writing and regeneration check it before initiating work.

Development used the private detached `/home/shrang/worktrees/step14-apply` worktree at `211f305`, with the previously reviewed admin experiment overlay retained. Published paths and rollback copies are in `/home/shrang/experiments/step14-apply/`. Focused isolated tests passed 57 tests and 945 assertions, including a 6/1-sized split, partial fallback, original display, provider text, unchanged 30-second behavior, and the allowlist. Both workers restarted gracefully. No paid calls, migrations, or unrelated production data changes were needed.

The earlier comparison panels remain available. The song-card markup was moved to a shared partial, and the earlier Poem 2 one-player block was replaced by the existing comparison loop. The old whole-poem preparation path was replaced for long Pashto jobs by the chunked path. The previous provider parser's single-text assignment was replaced by collecting returned text blocks. The private test helper now calls the same cleanup and structure functions as production.

<details>
<summary>Published Step 14 core smoke as shrang · 66 PASS</summary>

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

## Harakat reliability fix after job 5b02d3d3

That live job used the plain fallback after two Gemini Pro responses changed source characters and the final attempt timed out. The new long-song worker sends two- or three-line chunks in parallel where stanza lengths permit. Gemini gets one retry per rejected or transiently failed chunk, followed by GPT-6.2 Astra and Claude Fable 5.2 for unresolved chunks. Content-policy blocks stay plain. Each request has a 20-second ceiling and the marking stage has a 100-second overall ceiling. A short stanza can be one line. Successful chunks are kept independently.

When an answer changes source characters, a bounded longest common subsequence aligns base letters. At least 90% of the longer letter sequence must match. The worker transfers only the allowed marks on matching Pashto letters, preserves author-supplied marks, and checks the final text against the prepared source. Other edits in the model output never enter the song prompt. Admin Jobs records marks added, chunks marked versus total, and the model and recovery method for each marked chunk. When generation has been observed, coverage under half is flagged. The historical failed job retains its original metadata.

The read-only private replay recovered both chunks of the original six-line poem on Gemini's first round. Both used mark transplantation and the final result passed exact-text validation with 67 added marks. GPT and Claude fallback routing was tested with mocked transports. Both fallback credentials are loaded in production. One authorized Lyria 3.5 music request created a 62.80-second male take at the original default style. Its marked text, coverage, and Good/OK/Bad rating are on [Admin → Harakat reliability check](https://shrang.com/admin/pashto-test#harakat-reliability). The isolated owner page returned HTTP 200 and audio range returned HTTP 206. This was a private replay outside the customer queue, with no production song, credit or job writes.

The private detached worktree `/home/shrang/worktrees/step14-harakat-reliability` starts at `3efe2b7` and is retained with its tested package. The published-file list and rollback copies are under the private experiment directory. The previous sequential long-song marking block was replaced. The older private whole-poem helper, existing recordings and 30-second path are preserved. Focused tests passed 60 tests and 964 assertions. Both queue workers restarted on new active PIDs. No commit.

<details>
<summary>Published harakat reliability smoke as shrang · 66 PASS</summary>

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

## Production full vocalization and completeness

The owner found the first live reliability fix better but still heard words with missing marks. The owner chose live Create for further listening. No new listening page or audio was produced.

The worker now asks every marking provider to vocalize each word, using the most common reading if uncertain. Insertions are still limited to the five allowed marks. The transplant and final exact-input check remain in force. A chunk under 90% is retried once on Gemini, then sent to GPT and Claude as necessary within the existing deadlines. The worker retains the valid candidate with the highest count of vocalized eligible letters, even if a later provider returns fewer. The score uses stable source positions, excludes ordinary unmarked word endings and likely long vowels, counts initial w/y as consonants, and requires a vowel mark or jazm. Tashdid alone does not count. Admin Jobs displays the weighted job percentage and each chunk's percentage, with a flag below 80%.

### Read-only re-mark of job 5b02d3d3

| Version | Vocalized / eligible letters | Completeness |
| --- | --- | --- |
| Original live fallback | 0 / 99 | 0.0% |
| Previous reliability rerun | 65 / 99 | 65.7% |
| New full-vocalization rerun | 96 / 99 | 97.0% |

The selected GPT results scored 50/51 and 46/48. Transplantation preserved the prepared source's base letters, and exact-text validation passed with 117 added marks. This is a marking-coverage estimate and leaves three eligible positions without a short vowel or jazm. No music call and no changes to the original job or clip. The marked comparison remains private.

The tested package was built in the private detached `/home/shrang/worktrees/step14-harakat-completeness` worktree at `3efe2b7`, with the earlier uncommitted reliability package overlaid. The explicit publish list and rollback copies are retained in the private completeness experiment directory. The fixed provider instruction replaces the earlier leave-uncertain-readings-unmarked text. The first-valid-candidate selection was replaced with best-valid-candidate selection. Isolated focused tests passed 62 tests and 989 assertions. Both queue workers restarted on new active PIDs.

Diff review found the sequential stanza-marking loop replaced by the parallel chunk service, the old provider instruction replaced by the shared full-vocalization instruction, marking metadata expanded to version 4, and one duplicate preparation-evidence entry removed. The Jobs metadata display and expected test results were updated to match. No unrelated product flow was removed.

### Published checkout smoke verification

Ran the isolated smoke suite as shrang using the installed Playwright environment.

<details>
<summary>66 PASS results</summary>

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

## Pashto singing letters

The owner selected the Eastern preset after hearing Lyria mispronounce ږ. Eastern replaces ږ→ګ, ښ→خ, ځ→ز, and څ→س. Kandahari replaces ږ→ژ, ښ→ش, ځ→ز, and څ→س. All other rows keep their original letters in either preset. Admin AI Settings also offers All keep and accepts a single validated letter per custom replacement. The default Eastern map is code-backed and requires no settings write at deployment.

Only the provider copy in the existing 60-second and 3-minute Pashto harakat path uses substitutions. Harakat remains attached when its base letter changes. Section selection uses the text before substitution so a pronunciation choice cannot change the stanza or chorus structure. Admin Jobs shows the exact lyrics block prepared for Lyria on new jobs through this path. Original lyrics and their display and timing paths are unchanged. Thirty-second and harakat-off generation retain their previous behavior. Audio pronunciation remains to be judged on live Create.

The candidate worktree was created privately at `/home/shrang/worktrees/step14-singing-letters`, detached from `b19782e`. The focused suite as shrang passed 64 tests and 1,026 assertions covering preset and custom settings, administrative access, mark retention, keep rows, provider text, stored lyrics, reel timing and the existing short-song path. Diff review found only the relocation of the long Pashto prompt-building block to record provider text, replacement of the old lyrics assignment and corresponding test expectations, and the Master Record date update.

Published as one verified package using the explicit file list and private rollback copies. Both workers restarted on new active processes. The live application smoke suite ran as shrang with 66 PASS results.

<details>
<summary>66 PASS results</summary>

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

## Harakat dictionary and Singing Version retirement

The owner approved the additive production migration for `harakat_readings`. The private candidate worktree was created under `/home/shrang/worktrees/step14-harakat-dictionary` at `b19782e` with the live, uncommitted singing-letter package carried forward. The dictionary stores individual normalized base words and marked readings, source, status, observed and reused counts, and last reuse time. It learns complete exact-letter readings from selected chunks at or above 90%, counts a repeated word only once per marking pass, and uses a short-lived per-job guard against retry duplicates. A likely-name filter checks common names and nearby titles, which is heuristic. No surrounding lyrics are written to the dictionary. Approved entries are applied before requests, fully covered lines are omitted, and dictionary readings are protected even when a partially covered line still goes to the model. Different observed AI readings need contextual marking until an owner override. Original lyrics, reel timing, substitutions after marking, and dashboard error counting retain their separate roles.

Diff review of the retired workflow found the Create/Studio editors and associated JS, admin switch, preview route and controller, preparation service and prompt, Gemini preview call, worker selection of historical singing copies, retired setting access, and obsolete legacy-only tests or fixtures removed. Historical metadata and the independent Admin Language Hints preview were retained. Legacy Original paid submission identities are preserved for already-submitted forms. No existing job rows were migrated or backfilled.

The focused suite passed 139 tests and 1,733 assertions. Two additional historical-job and account retry checks passed. The broader legacy run reproduced baseline failures in pricing expectations, direct view fixtures, and one account audit expectation. Those baseline cases stayed outside this package. The isolated candidate smoke passed 66 checks under the shrang account before publication. The approved production migration completed, the new admin routes registered, and both queue workers came back active on new PIDs.

### Live checkout smoke verification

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

## Generation errors and harakat provider order

Successful recorded harakat timings in the prior seven days put the OpenAI median at 6.321 seconds, p90 at 6.368 seconds, and maximum at 7.575 seconds (33 observations). Gemini's nine stored successes clustered around 20.01–20.02 seconds. The old pool recorded elapsed batch time, so the Gemini observations are a proxy rather than individual request measurements. Limits are 10 seconds for GPT‑6.2 Astra and 26 seconds for Gemini 3.1 Pro, with 4 seconds to connect and a 150-second total marking budget per job. After dictionary application, requests are sequential. An error or timeout can trigger Gemini for that chunk. A valid sparse response is accepted, and a content refusal stops that chunk. The disabled Claude request implementation remains available in code.

Dashboard, AI Usage, and generation alerts share a job-outcome query. New failures and proven long Pashto sends below 80% count once per live job, including admin accounts using normal Create. Legacy completeness is computed from saved original and marking records where possible without rewriting rows. Ordinary content rejections remain separately visible and excluded from generation emails. Raw attempt records remain available for cost accounting and in Jobs drill-down. Source-tagged admin jobs and file-based tests are linked from a separate dashboard section. The legacy provider-attempt and rate-limit error counters, the provider-log/attempt alert branches, and the old parallel sequence were replaced by these outcome and sequential paths.

The private candidate was prepared at `/home/shrang/worktrees/step-errors`, detached from `b19782e`, with the two previous uncommitted live packages preserved. The focused suite passed 87 tests and 1,157 assertions. At 08:11 UTC the UTC-day comparison was 78 old attempt-based errors versus 7 outcomes (4 failed jobs and 3 below coverage). The rolling seven-day comparison was 181 attempts versus 169 outcomes. Zero admin experiment jobs were tagged on that UTC day.

Read-only verification against the deployed dashboard at 08:14 UTC returned the same 78→7 today and 181→169 rolling seven-day comparison. Both queue workers restarted and were active on new PIDs. No production migration or provider check was run for this package.

### Published checkout smoke results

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

## Pashto dictionary retirement

The owner stopped the proposed merger before production deployment. The Language Hints archive contains 10 rows, and the Harakat dictionary archive contains zero rows. Both JSON exports were written with access mode 0600, parsed again, checked against export row counts and hashed. The backups and exact publish list are in the private retirement evidence directory. Earlier generation job history was preserved.

Removed the two admin pages and side navigation, the dashboard Languages shortcut, management routes, controllers and views, rule model, seeder, lookup and learning services, historic rule diagnostic command, and tests specific to those retired features. The old prompt’s appended notes are gone, including the approved ډ note. Removed runtime references and preserved the text normalizer and its regression test. Existing automatic marking, per-chunk completeness, three-minute structure and Eastern singing-letter substitution retain their current behavior. User-authored marks still take part in coverage and live provider text. There were no paid verification calls.

The candidate was built privately at `/home/shrang/worktrees/step14-dictionaries-retirement` at `b19782e` with prior uncommitted live packages preserved. Focused tests passed 68 cases and 973 assertions, including retired route checks, provider order and fallback, mark coverage, and the absence of injected notes in a mocked Lyria Clip request.

The broader Admin, Create, and account suite passed 249 of 250 checks. Its remaining moderation check references the missing `studio.visibility` route and failed the same way in the pre-change checkout. Both queue workers restarted and are active on new PIDs.

The owner separately approved dropping the tables. After worker restart, both exports matched every live row again and were still private. The retirement migration passed an isolated SQLite check and then dropped only the two archived tables in production. Both tables were verified absent. Historical create and change migrations remain in the migration history so an installation reaches the same current schema.

### Post-drop live checkout smoke verification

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
