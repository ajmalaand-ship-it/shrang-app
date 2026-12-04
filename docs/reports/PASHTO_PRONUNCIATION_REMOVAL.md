# Pashto pronunciation removal

The owner requested complete removal of the pronunciation pipeline before rebuilding. The song job now sends submitted text through the ordinary Lyria prompt without character substitutions, normalization, mark insertion or added lyric sections. The same transport preserves spaces, line breaks, existing harakat and invisible characters. Live generation uses the standard configured Lyria modes, including Lyria 3 Pro Preview for the Developer API 60-second and 3-minute selections. The experimental Pashto Lyria 3.5 route was removed with its helper pipeline.

Removed the text marking services, prompts, provider settings, score calculation, singing substitutions, special structure, admin preview and rating routes, and associated experiments and tests. Real-error reporting still counts failed jobs. It no longer grades pronunciation. General lyric length counting, disclosure of returned Lyria text, and reel display formatting remain separate from song generation. Historical job records, production settings rows, experiment media, protected file backups and migration history were not edited.

The private worktree was created at `/home/shrang/worktrees/pashto-plain-lyrics` from `b19782e`, overlaid with the prior uncommitted live changes. All tests used isolated SQLite. The broad PHPUnit run used a network namespace without external connectivity, while smoke used its built-in fake transports.

## File inventory

### Deleted (33)

- `app/Http/Controllers/Admin/PashtoTestController.php`
- `app/Http/Middleware/PreservePashtoLyrics.php`
- `app/Services/PashtoChunkMarker.php`
- `app/Services/PashtoLongSong.php`
- `app/Services/PashtoMarkCompleteness.php`
- `app/Services/PashtoMarkTransplant.php`
- `app/Services/PashtoSingingLetters.php`
- `app/Services/PashtoSongText.php`
- `app/Services/PashtoTestExperiment.php`
- `app/Services/PashtoTextNormalizer.php`
- `resources/prompts/pashto-music-consistency.txt`
- `resources/prompts/pashto-music-pronunciation.txt`
- `resources/views/pages/admin/partials/pashto-harakat-judge.blade.php`
- `resources/views/pages/admin/partials/pashto-harakat-reliability.blade.php`
- `resources/views/pages/admin/partials/pashto-poem3.blade.php`
- `resources/views/pages/admin/partials/pashto-script-test.blade.php`
- `resources/views/pages/admin/partials/pashto-sixty-results.blade.php`
- `resources/views/pages/admin/partials/pashto-sixty-test.blade.php`
- `resources/views/pages/admin/partials/pashto-song-cards.blade.php`
- `resources/views/pages/admin/pashto-test.blade.php`
- `scripts/experiments/PashtoThreeMinuteText.php`
- `scripts/experiments/pashto-harakat-compare.php`
- `scripts/experiments/pashto-harakat-completeness.php`
- `scripts/experiments/pashto-harakat-judge.php`
- `scripts/experiments/pashto-harakat-reliability.php`
- `scripts/experiments/pashto-poem3.php`
- `scripts/experiments/pashto-script-test.php`
- `scripts/experiments/pashto-sixty-test.php`
- `scripts/experiments/pashto-structured-three-minute.php`
- `scripts/experiments/pashto-test.php`
- `scripts/experiments/pashto-three-minute.php`
- `tests/Feature/Pashto/PashtoTextNormalizerTest.php`
- `tests/Feature/Pashto/PromptAmendmentTest.php`

### Modified (32)

- `app/Http/Controllers/Admin/AiSettingsController.php`
- `app/Http/Controllers/Admin/DashboardController.php`
- `app/Http/Controllers/Creation/SongController.php`
- `app/Http/Controllers/Studio/AudioController.php`
- `app/Jobs/GenerateSongJob.php`
- `app/Services/AI/LyriaPricing.php`
- `app/Services/AI/LyriaProvider.php`
- `app/Services/AdminSettingsService.php`
- `app/Services/FailurePresentationService.php`
- `app/Services/GenerationOutcome.php`
- `app/Services/GenerationRetryService.php`
- `app/Services/LyricsPromptService.php`
- `app/Services/OwnerGenerationFailureSignal.php`
- `app/Services/PromptService.php`
- `bootstrap/app.php`
- `config/ai.php`
- `docs/SHRANG_MASTER_RECORD.md`
- `resources/views/layouts/admin.blade.php`
- `resources/views/pages/admin/ai-usage/index.blade.php`
- `resources/views/pages/admin/ai/index.blade.php`
- `resources/views/pages/admin/dashboard.blade.php`
- `resources/views/pages/admin/jobs/index.blade.php`
- `resources/views/pages/studio/index.blade.php`
- `routes/admin.php`
- `tests/Browser/product_select.py`
- `tests/Browser/shared_interactions.py`
- `tests/Feature/Admin/AdminNavigationDashboardTest.php`
- `tests/Feature/Generation/GenerateSongJobValidationTest.php`
- `tests/Feature/LyricsWriterTest.php`
- `tests/Feature/OwnerAlertsTest.php`
- `tests/Feature/Pashto/ClipSongPolicyTest.php`
- `tests/Unit/PromptServiceTest.php`

### Added (3)

- `app/Http/Middleware/PreserveSongLyrics.php`
- `docs/reports/PASHTO_PRONUNCIATION_REMOVAL.md`
- `tests/Feature/Pashto/SongPromptCompatibilityTest.php`

## Verification

- Focused PHP suite: 115 passed, 951 assertions. The separate mocked HTTP and regeneration checks passed both cases and checked byte-exact unmodified lyrics. The focused worker checks covered 30 seconds, 60 seconds, and 3 minutes.
- The all-suite invocation encountered earlier Account Deletion failures and terminated in the Account Deletion retry test. Broader reruns still reproduced known failures in error diagnostics, authentication fixtures, registration, and moderation. The run that bypassed Account Deletion and Turnstile Registration passed 458 of 470 reported checks before another test-process abort. An earlier checkout reproduced the same twelve failure/error cases. These failures were not changed to make this package appear green.
- Both workers restarted and are active on new PIDs. No production database writes, migrations, or paid verification calls were run.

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
