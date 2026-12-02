# Server-move preservation checkpoint — December 2, 2026 UTC

Owner authorizes exactly two explicit-path commits; no push. Step12A remains work in progress. TMP-FULL-02 root activation remains pending and will be applied on the NEW server; no installer, service/config/cache/worker/migration/provider/payment/business-data action is authorized or performed by this commit-only package.

Reviewed starting HEAD: `2d82ef98ea1802981ed0491c88c9e9b39b641a85`. Step12A preservation commit: `aa943f68416ec17c4300a6d01969f7b3dc52e893`, verified as exactly the seven paths below. The separate TMP-FULL-02 recording commit identifies itself through Git rather than claiming a self-referential hash.

Private experiment data is outside Git and excluded from both commits. `.claude/` and `resources/css/backups/` remain excluded and untouched. No tracked file is deleted. Existing generation, credit, privacy, media and accepted product protections remain; Gate5 stays OPEN.

## Exact first-commit manifest

Title: Lyric sync test (Step 12A) — admin test page, work in progress

- app/Services/AI/GeminiLyricsProvider.php
- app/Http/Controllers/Admin/LyricSyncTestController.php
- app/Services/LyricSyncExperiment.php
- resources/views/pages/admin/lyric-sync-test.blade.php
- routes/admin.php
- resources/views/layouts/admin.blade.php
- tests/Feature/LyricSyncExperimentRecoveryTest.php

## Exact second-commit manifest

Title: TMP-FULL-02 — temp folders, hourly cleanup, low-space retry for jobs (root activation pending, will be applied on the new server)

- app/Console/Commands/MediaCleanupTempCommand.php
- app/Jobs/GenerateBedMusicJob.php
- app/Jobs/GenerateCoverImageJob.php
- app/Jobs/GenerateReelJob.php
- app/Jobs/GenerateSongJob.php
- app/Jobs/Concerns/UsesGenerationTemporaryStorage.php
- app/Services/GenerationTemporaryStorage.php
- app/Services/TemporaryWorkspace.php
- app/Services/OwnerStorageSignal.php
- config/media.php
- config/temporary.php
- routes/console.php
- scripts/cleanup-temp.py
- scripts/experiment-run.sh
- scripts/monitor-owner-alerts.py
- scripts/smoke.sh
- ops/tmp-full-02/account-temp.sh
- ops/tmp-full-02/configure-server.py
- ops/tmp-full-02/install.sh
- ops/tmp-full-02/shrang-temp-cleanup.path
- ops/tmp-full-02/shrang-temp-cleanup.service
- ops/tmp-full-02/shrang-temp-cleanup.timer
- ops/tmp-full-02/worker-temp.conf
- phpunit.xml
- tests/Feature/Generation/TemporaryStorageSafetyTest.php
- tests/Feature/Media/MediaOperationsCommandTest.php
- tests/Support/TestEnvironmentSafety.php
- tests/owner_alert_backup_test.py
- tests/temp_cleanup_test.py
- docs/SHRANG_MASTER_RECORD.md
- docs/registers/OPERATIONS_REGISTER.md
- docs/reports/SERVER_MOVE_CHECKPOINT_2026_12_02.md

## Diff/removal review

No tracked file deleted and no existing user-facing step/function removed. Every replaced/removed block in the aggregate change:

- MediaCleanupTempCommand: existing signature/description extended; minimum24h/default48h becomes6h; ready-only eligibility gains active-job protection; direct file-deletion/temp-metadata loop becomes checked helper/plan/reconcile handling; eligible-count output includes runtime candidates. Dry-run and ready media protection remain.
- GenerateReelJob: the two-line shared overlay disk/directory assignment becomes a private attempt-directory assignment and mkdir. Existing render templates and finally output cleanup remain. Other job handlers retain their existing generation bodies behind additive wrappers; cover adds crop-finally cleanup.
- OwnerStorageSignal: observer input cap4 becomes16; allowed paths and fallback measurement retain/tmp and/root and add/home temp/cache folders.80/90 thresholds and cooldowns remain unchanged.
- config/media.php: retention48h becomes6h as owner requested.
- routes/console.php: daily01:30 cleanup/comment becomes hourly fallback with handoff to the single root cleanup service. Other schedules remain.
- monitor-owner-alerts.py: original disk tuple becomes those same paths plus/home temp/cache paths; existing transport/threshold/cooldown policies remain.
- scripts/smoke.sh: three/tmp evidence/cache assignments move under/home; test subprocess temp/MAGICK/runtime isolation is added.
- phpunit.xml and TestEnvironmentSafety.php: disabled-cache paths/approved path move from/tmp to/home, with the same sentinel/SQLite :memory:/MySQL and shrang_staging denial barrier.
- Master Record: prior last-updated/verified-through metadata is replaced with reviewed current evidence and current owner decisions. Historical entries are preserved; new dated package entries and new-server checklist are additive. Operations Register is additive.

No experimental result files, live credentials/environment files, private experiment folders, media payloads, root backups, raw provider response bodies, user lyrics or private prompts are included. Root activation assets are source/configuration templates only; do not execute them on the current host.

## Fresh required smoke

Fresh pre-commit scripts/smoke.sh completed with exit0: **66 PASS / zero FAIL / 619 PHP assertions**,390/1440. Isolated SQLite :memory:, SHRANG_TEST_ENVIRONMENT=isolated, fake provider/payment transport, separate/null test logs and no production business-data writes. No product code changed during this preservation step. Full exact PASS list:

- PASS 390: login
- PASS 390: Create v2 full flow + submit
- PASS 390: progress ready + automatic Studio open
- PASS 390: Studio play/time/duration/pause
- PASS 390: Download MP3
- PASS 390: Copy Link
- PASS 390: Open Player
- PASS 390: logged-out /s/{token} playback
- PASS 390: regenerate audio → progress → ready
- PASS 390: cover → progress → candidate; Use new / Keep old / history; playback
- PASS 390: reel button → progress → ready
- PASS 390: background music → progress → ready
- PASS 390: My Clips lists created song
- PASS 390: Discover
- PASS 390: Credits page
- PASS 390: checkout start (fake Stripe; no charge)
- PASS 390: Account save + reload
- PASS 390: logout
- PASS 390: public player playback
- PASS 390: Admin login
- PASS 390: Admin dashboard
- PASS 390: Admin jobs
- PASS 390: Admin clips
- PASS 390: Admin settings
- PASS 390: Admin pricing/audits; live package counts; stale quote/credit dialog; signup bonus; restore
- PASS 390: all pages HTTP 200 and zero JS/console errors
- PASS 1440: login
- PASS 1440: Create v2 full flow + submit
- PASS 1440: progress ready + automatic Studio open
- PASS 1440: Studio play/time/duration/pause
- PASS 1440: Download MP3
- PASS 1440: Copy Link
- PASS 1440: Open Player
- PASS 1440: logged-out /s/{token} playback
- PASS 1440: regenerate audio → progress → ready
- PASS 1440: cover → progress → candidate; Use new / Keep old / history; playback
- PASS 1440: reel button → progress → ready
- PASS 1440: background music → progress → ready
- PASS 1440: My Clips lists created song
- PASS 1440: Discover
- PASS 1440: Credits page
- PASS 1440: checkout start (fake Stripe; no charge)
- PASS 1440: Account save + reload
- PASS 1440: logout
- PASS 1440: public player playback
- PASS 1440: Admin login
- PASS 1440: Admin dashboard
- PASS 1440: Admin jobs
- PASS 1440: Admin clips
- PASS 1440: Admin settings
- PASS 1440: Admin pricing/audits; live package counts; stale quote/credit dialog; signup bonus; restore
- PASS 1440: all pages HTTP 200 and zero JS/console errors
- PASS 390: optional password reminder; existing setup link; dismiss failure/retry; no playback interruption or reload recurrence; zero JS exceptions
- PASS 1440: optional password reminder; existing setup link; dismiss failure/retry; no playback interruption or reload recurrence; zero JS exceptions
- PASS 390/ltr: all 13 language rows native-left/English/check-right; native RTL retained; Arabic/Dari/Farsi/Urdu/Pashto search and selection; no overflow/JS exceptions
- PASS 390/rtl: all 13 language rows native-left/English/check-right; native RTL retained; Arabic/Dari/Farsi/Urdu/Pashto search and selection; no overflow/JS exceptions
- PASS 1440/ltr: all 13 language rows native-left/English/check-right; native RTL retained; Arabic/Dari/Farsi/Urdu/Pashto search and selection; no overflow/JS exceptions
- PASS 1440/rtl: all 13 language rows native-left/English/check-right; native RTL retained; Arabic/Dari/Farsi/Urdu/Pashto search and selection; no overflow/JS exceptions
- PASS PHP: login/logout; product pages; Account persistence; Admin authorization/routes
- PASS PHP: normal generation/billing workers with fake AI; fake checkout only; zero paid orders/external HTTP
- PASS PHP: approved action pricing; length-based regeneration; frozen reservations; deletion-safe daily reel cap; pricing audits; live package math; new signup bonus and unchanged existing balances
- PASS PHP: Google verified ID token to Create with 20 credits; false/missing claim code step; existing-email code before linking; optional password setup and Forgot password
- PASS PHP: Google-linked login guidance; generic normal/unknown errors; original login throttle; first-password reset; first-ready-song reminder; durable owner-only dismissal and Account reminder
- PASS PHP: eligible-only welcome bonus promise/live setting; blocked inbox neutral email; shared 13 generation languages; approved blocked message; LTR language-row markup with native auto direction
- PASS PHP assertions: 619
- PASS CORE SMOKE — 390/1440; isolated SQLite :memory:; no production writes, paid AI or real payment
