# SHRANG MASTER RECORD

**Purpose:** The current factual record of Shrang development and operation.

**Last updated:** 2026-09-15 UTC

**Verified through Git commit:** `123ef02b040a863cc183e763cbe93e8634d99fe2` (background snapshots deployed; real 7/30-day traffic and cache-only Admin rendering verified)

**Current LIVE status:** Active/finalizing product. Admin → Operations → Analytics restored with ADMIN-ANALYTICS-SNAPSHOT-01 at `123ef02b`: PostHog refreshes in the background every five minutes; Admin reads last successful Redis snapshots immediately. Real 7/30-day traffic, timestamps and authenticated HTTP200 rendering verified with outbound HTTP blocked. POSTHOG-SERVER-01 server outcome analytics active at `59c856a5395416f64ac1307b36e45de2fdaf71c2`; worker adopted code and a harmless server event was accepted by PostHog. POSTHOG-WEB-01 deployed on 2026-09-15 UTC; rebuilt assets match the tested hashes, LIVE home/login HTTP200, real anonymous login pageview accepted by PostHog. Owner now confirms working Web Analytics, autocapture and Session Replay.  ADMIN-NOTES-01 deployed and technically verified on 2026-09-15 UTC at `e37c682d5f34b1405b36279d56a4fd9117100bfb`; the single notes migration ran once and the authenticated LIVE Notes page/menu loaded successfully. G3-LYRIA-DIAG-01 diagnostic capability deployed and technically verified on 2026-09-11 initially as uncommitted changes over `861b3cd` (subsequently committed in `dcde7dc`); queue worker gracefully replaced, source hashes/autoload and home/login HTTP200 verified. The diagnostic deployment itself made no real provider call; later owner-authorized bounded Farsi investigation calls are recorded below and are now closed. Latest committed deployment evidence confirms the owner-alert application at `048b403`; subsequent `2196d31` records verification. Owner confirms successful test-alert receipt in the instruction creating this record. The earlier Master Record creation did not perform a whole-server health check or deployment; the present diagnostic package checks only its bounded deployment. Final overall launch acceptance is not claimed.

**Current work:** None. ADMIN-ANALYTICS-SNAPSHOT-01 deployed and technically verified; prior NULL blocker and synchronous resilience package closed. STOP; no next task.

**Repository:** `/home/shrang/laravel-app`

**Website:** https://shrang.com

This document describes Shrang as it exists now. It is the permanent living factual record, not another temporary Constitution or a replacement roadmap. Update this same file throughout future development.

Older Constitutions, registers and evidence files remain historical and supporting evidence, but they do not override newer facts recorded here. Ajmal's explicit current decisions and newer verified evidence control; this file must be corrected when those change. Existing test safety, privacy, backup and authorization rules continue to apply. A historical OPEN row or an assistant recommendation is not permission to start work.

The verified hash identifies the repository evidence reviewed before this record-only commit. The commit introducing/updating this file is discoverable with `git log -1 -- docs/SHRANG_MASTER_RECORD.md`; do not invent a self-referential commit hash. Review any intervening commits, including documentation and owner decisions, before relying on this checkpoint.

## 1. Evidence and reconciliation boundary

Sources are current code, Git history, the newest applicable entries in the six [registers](registers/), deployment evidence, and the owner's current instructions. Earlier completion evidence remains protected; later fixes and owner decisions supersede stale status, not the underlying history.

The separately named **previous full project-history reconciliation and its exact HEAD**, and the **current Word plan**, were not identifiable in the available repository/session sources at creation. They are not silently equated with an older Constitution. The available committed baseline is the August 31 governance reconciliation, `1e32a78`, plus the September 2/3 completion records, September 4/5 reconciliation and September 9 Gate-1 acceptance. The complete chronological commit list from `1e32a78..2196d31` was reviewed, with current source and later package records used for the facts below. That range includes all recent packages named by the owner. Missing source documents remain a provenance limitation, not a new development task.

Evidence types are distinguished throughout:

- **DONE / PROTECTED:** implemented/completed behavior to preserve; this does not assert every possible extension or a whole-product launch closure.
- **DEPLOYED / TECHNICALLY VERIFIED:** source, focused validation and deployment evidence exist. Where a package record still asks for browser acceptance, do not invent that acceptance or rebuild the package.
- **OWNER DECISION / OWNER CONFIRMATION:** the current instruction is authoritative, including decisions not previously committed.
- **Historical observation:** counts, modes and operational checks have dates; they are not continuously measured facts.

**Interrupted-job continuation:** On resumption, HEAD was still `2196d31`; all 18 sections already existed in this untracked file, with only `AGENTS.md` and `docs/GOVERNANCE_INDEX.md` modified. Nothing was staged; no historical-status notices had yet been added and no unrelated changes were present. The existing reconciliation draft was preserved and reviewed, recent committed evidence and selected source facts were checked, and the two planned historical-status notices were completed. The full history investigation was not repeated. Earlier session-only observations below are inherited draft evidence, not newly performed LIVE checks.

## 2. What Shrang is

Shrang lets people create AI music and related artwork/video, manage their clips, listen, download and share. User credits pay for generation actions; provider costs are a separate matter controlled through provider websites. Public publication and Discover selection are separate choices.

| Area | Status | What it does / important current rule | Evidence |
|---|---|---|---|
| Create Song | Working / PROTECTED | Creates vocal music from user input and selected language/style. Checks available credits, reserves once, then runs asynchronously. Repeated copies of the same submission reuse one job. | Creation controllers; `51a40e5`, `3a7a163` |
| Bed Music | Working / PROTECTED | Creates instrumental background music. Separate Bed mode and credit price remain; it is not an unfinished duplicate of Song. | `LyriaProvider::generateBed`; `51a40e5` |
| Cover | Working / PROTECTED | Creates artwork through Google Gemini; supports approved cover uploads. The old Stability label was corrected without changing the generation engine. | `6b7b11b`, `37041b9` |
| Reel | Working / PROTECTED | Builds downloadable video from clip audio, artwork/templates or an uploaded video. FFmpeg renders locally; uploaded video uses clip audio. Existing RTL title rendering remains. | `GenerateReelJob`; `05924a8`; later deletion/output safeguards `f8b0ca4` |
| Studio | Working / PROTECTED | Manages audio, cover, reel, title, visibility, regeneration and deletion. Previous ready output is protected during subsequent attempts. Retained older audio is not proof of an implemented version-selection UI. | Studio controllers; `2e3b7a5`, `c64c053`, `51a40e5` |
| Player | Working / PROTECTED | Plays eligible public clips or authorized private media. Lyric-body publication respects `lyrics_public`; the accepted title fallback remains independent. | `9a66273`, `9202c5f`, `53f523d` |
| Download / Share | Working / PROTECTED | Shares eligible public pages and delivers media subject to visibility, moderation and download permission. Knowing a private URL does not grant access. | `bb0e87a`, `9b12ce3`, `05924a8`; current media routes/policies |
| My Clips | Working / PROTECTED | Gives an owner access to their clips and Studio/media state. Existing filters/pagination stay protected; old requests for additions are not automatically active work. | Dashboard/clip views and authenticated routes; `496b6a4` |
| Discover | Working / PROTECTED | Shows eligible public, ready, moderation-active clips selected by Admin, with pin/order/filter controls. Public publication alone does not add a clip to Discover. | `DiscoverService`, Admin Discover routes |
| Accounts | DONE / PROTECTED | Registration, password login, profile/preferences, active-account enforcement and sessions. | `2e542dd`, `5d5508e`, `ed5ea3d` |
| Google Login | DONE / OWNER ACCEPTED / PROTECTED | Uses stable Google identity; legacy collisions need Shrang email proof, never email-only automatic linking. | `499bc54`, `3d99105`, acceptance `53f523d` |
| Email verification | DONE / PROTECTED | Existing verification/access policy is active in accepted deployment evidence. Changing an email invalidates prior verification. | `c934c57`, `9dcb9a7`, `ed5ea3d` |
| Password reset | DONE / PROTECTED | Uses recipient-bound reset mail and account-neutral request responses. | `999bcf6`, `27bdf6d`, `ed5ea3d` |
| Account deletion | DONE / OWNER ACCEPTED / PROTECTED | Reauthenticates, removes personal/media data through recoverable steps, safely settles internal work, retains minimized necessary financial evidence, and queues final confirmation after commit. | `39f088c`, `f8b0ca4`, `e5ba2bc`, `0db5ade`; final acceptance `ed5ea3d` |
| Credits / payments | DONE / PROTECTED | Protected generation accounting and Stripe purchases, fulfillment, refunds/disputes and Admin finance controls. No new payment project without a real problem. | Section 7 |
| Admin Analytics | LIVE / TECHNICALLY VERIFIED | Cache-only 7/30-day snapshots; PostHog background refresh every five minutes; last good data survives query failures. | ADMIN-ANALYTICS-SNAPSHOT-01, `123ef02b` |
| Admin Notes | DEPLOYED / TECHNICALLY VERIFIED | Private plain-text reminders: add/edit/Done/reopen/delete; Admin → Operations → Notes. | ADMIN-NOTES-01, `e37c682` |
| Admin / moderation | DONE / OWNER ACCEPTED / PROTECTED | Existing operational pages, reports, hide/restore, financial safeguards and settings. | `147e087`, `6584182`, `fc88a44` |
| Owner alerts | DEPLOYED / TEST EMAIL RECEIVED | Sends important service alerts to the configured private Owner Alert Email through Resend. Owner confirms receipt of the one safe acceptance-test email. | `9f9d2bc`, `048b403`, `2196d31`; current owner instruction |
| Languages | Foundations working / PROTECTED; interface completion LATER | Pashto pronunciation, Dari/Farsi separation and RTL foundations exist. Full non-English interface completion waits for stable wording before launch. | `66968ff`, `403876a`, `8568610`; current owner decision |

## 3. Current technical structure

- **Application:** Laravel 13 (`composer.json` requires `^13.8`), PHP 8.5 runtime in deployment records, at `/home/shrang/laravel-app`. This is the Laravel product, not the historical WordPress system.
- **Folders:** `app/Http/Controllers` handles requests; `app/Services` coordinates providers, billing, media and operations; `app/Actions` contains bounded business actions; `app/Jobs` runs background work; `app/Models` maps data; `app/Policies` and middleware enforce access. `resources/views`, `resources/js`, `resources/css` and `resources/lang` hold interface assets. `database/migrations` records schema evolution. `tests` holds isolated tests; `scripts`, `ops` and `docs` hold operational sources/evidence.
- **Routes:** `routes/web.php` serves public and authenticated product pages; `routes/admin.php` protects Admin with authentication/Admin/audit middleware; `routes/api.php` includes job/clip status; `routes/webhooks.php` accepts signed Stripe notifications; `routes/console.php` defines scheduled commands.
- **Web/runtime:** cPanel/Apache serving and PHP 8.5-FPM, with Shrang runtime user/group `shrang:shrang`, documented in Gate-1 and later deployments. Public entrypoint is under `/home/shrang/public_html`. Eight supporting services were reported active at the latest alert deployment; this file does not certify uninterrupted current health.
- **Data:** MariaDB/MySQL-compatible LIVE database named `shrang_staging`. Despite that historical name, it is production and must never be used for tests. Persistent staging was decommissioned.
- **Queue:** Redis and Laravel workers. Song/Bed/audio regeneration/Cover use `ai-generation`; Reel uses `default`; webhook processing uses `notifications`. Deletion confirmation uses queued mail. Worker execution limits and queue visibility are safety inputs, not permission to retry uncertain paid work.
- **Scheduler:** ordinary Laravel schedule runner, with the cadence listed in section 6. The owner-alert observer has a separate five-minute cron helper so it does not depend on generation workers.
- **Storage:** local public/private/temp disks and authorized application delivery; section 8 records paths. S3 configuration existing in source is not evidence of an active object-storage deployment.
- **Email:** existing Laravel mail path uses Resend. Verification, reset, account mail and owner alerts reuse transactional delivery. Never record recipient addresses or delivery credentials here.
- **AI:** Google Lyria music, Google Gemini cover/theme processing; locally rendered FFmpeg Reels. Active versus alternate modes are distinguished below.

### PostHog web analytics — POSTHOG-WEB-01 (2026-09-15 UTC)

**MISSING → DEPLOYED / FOCUSED CHECKS PASS / REAL INGESTION VERIFIED.** Owner-selected bounded Gate 9 analytics integration; no broader Gate closure or Admin Analytics page. The existing Vite `resources/js/app.js` was empty and unused by layouts. It now initializes the official npm `posthog-js` package, version **1.433.3**, once through `resources/js/analytics.js`; a shared Blade partial loads only that JS entry on public, app and auth layouts. Existing CSS/page scripts stay intact. Admin layout is not instrumented. No backend generation, financial, provider, queue, media, account-rule, Admin-action or schema changes.

Uses the owner-supplied public PostHog project token at build time and US Cloud ingestion host `https://us.i.posthog.com`; no personal/administrative PostHog API key is stored in source. `.env.example` documents the two public Vite variables. Public SDK tokens are necessarily present in the browser bundle; server/provider credentials are not supplied to it. Defaults snapshot **2026-08-30**, automatic history-aware pageviews/pageleaves, autocapture, heatmaps, replay enabled on the client, surveys and web experiments available, normal feature-flag evaluation retained. Funnels/retention can use collected events later; no dashboards, surveys, flags or experiments were created.

Identity uses only the stable internal Shrang user ID, supplied by an escaped metadata element; no email/profile details are sent by identification. It identifies before the automatic initial pageview. Logout observes the existing form without canceling/delaying submission and resets identity; guest return or a changed signed-in ID also clears a previous identified identity before capture. Every event carries `platform=web`, ready for future Android/iOS SDKs to use the same project with their own platform values. No mobile integration was built.

Privacy: replay masks form inputs and lyric text, blocks hidden/password/card fields, CSRF metadata, embedded payment frames and credential-bearing links. Network headers/bodies, console recordings and JSON-LD capture are off. Event/person acquisition properties, URL fragments/query secrets, serialized autocapture links, replay URL metadata and the separate flag-referrer cache are sanitized; ordinary UTM campaign attribution remains. Token-bearing password-reset and signed-email-verification paths are narrowly excluded from initialization. No global masking of ordinary page text or broad disabling of useful replay. Missing SDK/import, network or reset failures cannot block normal page scripts or logout; a missing build manifest also cannot break Blade rendering.

**Build PASS** using existing Node22 and Vite8; npm install audit reported **0 vulnerabilities**. New lockfile pins dependencies. **11 focused JavaScript tests PASS; 4 isolated PHP tests /20 assertions PASS; 19 Chromium checks PASS** against the exact production bundle with all network traffic intercepted. Includes single automatic pageview per document, stable ID/reset, actual autocapture/heatmaps/replay, full decompression of DOM snapshots/mutations to check sensitive sentinels/card values, and normal page/logout behavior with PostHog blocked or the SDK unavailable. No LIVE database tests, real provider actions or synthetic analytics sent to the owner project. PHP formatting and diff check PASS.

Historical deployment check returned HTTP200: **autocapture allowed; session replay OFF at that time**. Newer owner confirmation (2026-09-15): pageviews, autocapture, Web Analytics and Session Replay now work; this supersedes the old replay-OFF status. Heatmaps are explicitly enabled by client config. Surveys/flags are available through the SDK but none were configured in the returned project settings. The project replay switch was subsequently enabled as evidenced by the owner’s confirmation; no frontend implementation change is needed. **Real safe event receipt VERIFIED:** a fresh anonymous Chromium visit to LIVE `/login` emitted `$pageview` with `platform=web`; PostHog returned HTTP200 with recognized success. No credentials were entered. Owner subsequently answered **“Activity is visible”** to the dashboard verification question (2026-09-15). PostHog dashboard activity is therefore **OWNER-CONFIRMED**; no independent assistant dashboard inspection is claimed. Two bounded anonymous verification visits were made; the first returned HTTP200, and the second verified the alternate success response format. Official references reviewed: [JavaScript setup](https://posthog.com/docs/libraries/js), [configuration](https://posthog.com/docs/libraries/js/config), [replay privacy](https://posthog.com/docs/session-replay/privacy); installed SDK source and intercepted browser traffic provided implementation evidence.

Owner explicitly approved the prepared package commit/deployment. Exact application commit `19df2e5cccfe37393556e0ab9c269c0edd7a02cc` fast-forwarded to LIVE/main from `c58e771154fe789f244ed0abcfbc1f01082c85b4`; no implementation edits. Node22 rebuild matched every previously tested asset hash. Assets published to Laravel public/build and actual public_html/build; public Vite build variables preserved in runtime environment. View cache refreshed and PHP8.5-FPM gracefully reloaded; worker and configuration cache unchanged. Home/login HTTP200, guest Admin Notes302; real LIVE login form visible with zero uncaught JavaScript errors. No migration or unrelated service restart. Prior focused evidence: 11 JS tests, 4 isolated PHP tests/20 assertions, 19 Chromium checks PASS. Existing verified DB/media backup evidence retained; no schema change.

Worktree `/home/shrang/worktrees/posthog-web`, branch `posthog-web`, starting commit `c58e771154fe789f244ed0abcfbc1f01082c85b4`, purpose POSTHOG-WEB-01 only: clean/inactive state and ignored dependencies/caches/startup warnings reviewed, evidence preserved privately under `/home/shrang/worktree-evidence/POSTHOG-WEB-01`, then retired with exact-path Git worktree removal without force. Technical deployment complete; PostHog dashboard activity subsequently OWNER-CONFIRMED on 2026-09-15. STOP; no Admin Analytics page.

### PostHog server product events — POSTHOG-SERVER-01 (2026-09-15 UTC)

**MISSING → DEPLOYED / isolated focused checks PASS / real server ingestion VERIFIED.** Owner-selected bounded Gate 9 observational analytics package. Browser analytics EXISTS / OWNER-CONFIRMED WORKING / PROTECTED. No broader Gate closure or Admin Analytics page. The owner explicitly authorizes commit/deployment when tests pass and no migration is needed.

A dedicated provider observes Eloquent created/status/visibility transitions. It snapshots scalar properties and sends only after the outer database transaction commits; nested rollback discards callbacks. Generation success observes the existing durable-output/billing completion, failure the existing terminal lifecycle, starts the first running transition; payment completion observes committed paid order truth. Existing business services, queues, generation jobs, controllers and frontend implementation are unchanged. No analytics business table or migration.

Authoritative events: `account_created`; `song_generation_started`, `song_generation_succeeded`, `song_generation_failed`; `bed_generation_started`, `bed_generation_succeeded`, `bed_generation_failed`; `cover_generation_succeeded`, `cover_generation_failed`; `reel_generation_succeeded`, `reel_generation_failed`; `credit_purchase_completed`; `clip_published_public`. Publication means a persisted public visibility choice (including initially public clips); readiness, moderation and Discover eligibility are separate existing rules. Bulk query updates bypass Eloquent events; current terminal/fulfillment/publication paths were traced to the observed model transitions. No historical backfill. Orders fulfilled after account removal omit analytics when no authenticated internal user ID remains.

Uses the existing public Vite project token/host via cached Laravel analytics configuration and the official PostHog capture API; no new SDK dependency. Distinct ID is the same string internal user ID as the browser. `event_source=server`; current origin convention `platform=web`, with explicit allowlisted `android`/`ios` values supported for future mobile integrations. These are outcome counts, not browser click counts. No raw request platform header is trusted.

Safe properties where available: generation type, allowlisted provider/language, credits reserved/charged, success/failed result, generic terminal failure category, visibility; purchases include exact existing `amount_cents`, currency, purchased credits and package ID. Unreliable model/style/duration fields are omitted. No lyrics, prompts, creative direction, title, email, name, payment identifiers/card details, package free text, provider response/error bodies, private URLs or secrets. Capture has a property allowlist, no person profile updates, and disables server-IP geolocation. The public project ingestion key remains transport configuration only.

Duplicate protection: existing idempotent business transitions emit once; deterministic UUIDv5 from immutable account/job/order ID plus state, and persisted outcome timestamp, preserves PostHog’s full deduplication tuple (event/UUID/distinct ID/timestamp). Public visibility transitions also include persisted transition time, so later republishing can count separately. PostHog deduplication is eventual, not an exactly-once downstream delivery guarantee. [Official event deduplication reference](https://github.com/PostHog/posthog.com/blob/master/contents/docs/data/events.mdx).

Delivery is best-effort, 0.5-second connection/1-second total HTTP timeout, no network retry or analytics queue. All preparation, after-commit registration, resolution, transport, rejection and safe logging exceptions are contained. Analytics cannot roll back committed outcomes or throw into business actions; delivery can be lost during outages or process termination. No outbox or guaranteed recovery is claimed.

**34 focused isolated tests /234 assertions PASS**, including four durable-output success types, four terminal failure types, first starts/retries, existing lifecycle/output validation, duplicate webhooks/fulfillment, actual registration controller, publication, rollback/nested rollback, deterministic payload deduplication, private-field exclusion and outages preserving success/credits/purchase/registration/publication. All HTTP faked; no real providers/Stripe, LIVE DB tests or fake LIVE business records. PHP formatting and worker PHP8.3 syntax checks PASS. No frontend rebuild needed.

Private worktree `/home/shrang/worktrees/posthog-server`, branch `posthog-server`, baseline `7c31841360b4110164b6b4f7cc5447a794bb2afe`, purpose POSTHOG-SERVER-01 only; shrang:shrang/0700 while active; retired after verified deployment and private evidence preservation. Private evidence `/home/shrang/worktree-evidence/POSTHOG-SERVER-01`. Owner-authorized exact tested application commit `59c856a5395416f64ac1307b36e45de2fdaf71c2` deployed from clean baseline `7c31841360b4110164b6b4f7cc5447a794bb2afe` on 2026-09-15 UTC. All source hashes match the tested manifest; no migration or frontend asset change. Config cache rebuilt and compared without exposing values: only analytics configuration/provider added. PHP8.5-FPM gracefully reloaded. Existing PHP8.3 queue worker gracefully adopted code via queue restart; PID 1471258 → 2109731, active with repository cwd verified. No forced interruption or unrelated service restart. LIVE home/login HTTP200 and account guest redirect302.

One harmless `server_analytics_verified` event accepted by PostHog using the deployed service, existing console bootstrap and worker PHP8.3 as shrang; stable verification identity with person-profile processing off, no business records or real provider/Stripe calls. Remote acceptance verified; private dashboard inspection is not claimed. Existing repeated Redis-module startup warnings were observed without affecting successful verification; no unrelated runtime cleanup undertaken. Worktree clean/inactive; ignored test evidence and startup logs inspected and archived privately, dependencies recognized, exact-path worktree removal completed without force. Master Record updated; final follow-up is documentation only. STOP; no Admin Analytics page.

### Admin → Operations → Analytics — ADMIN-ANALYTICS-01 (2026-09-15 UTC)

**Current design — ADMIN-ANALYTICS-SNAPSHOT-01:** PostHog remains the analytics source. `analytics:refresh` runs every five minutes without overlap in the existing scheduler, makes four named sequential cached/blocking queries per period, and atomically stores each last successful Redis snapshot and UTC refresh timestamp without expiry. Admin reads only snapshots, displays Last updated, and retains numbers/timestamp with a delayed notice after failed refresh. Only no usable snapshot yields unavailable. USD purchase amount and purchased-credit sums use query-level COALESCE to return legitimate zero; other NULL/malformed/auth/API errors remain rejected. Metrics, events, credentials, capture and product functions unchanged. Real 7/30-day snapshots and traffic restored at `123ef02b`; original deployment evidence below is historical.

**MISSING → LIVE / MOCKED ISOLATED TESTS PASS / REAL QUERIES VERIFIED.** Owner-selected bounded Admin analytics addition; no broader Gate closure or reopening of the accepted Admin redesign program. Existing layout/styles are reused; the only navigation addition is Analytics under Operations. GET `/admin/analytics` uses existing auth/admin/audit middleware. Defaults to last 7 days, allows 30 days; invalid selections safely use 7. No Admin behavior or public frontend integration changes.

Read-only official PostHog Query API at `https://us.posthog.com/api/projects/609911/query/`, project ID **609911**. Five bounded HogQL aggregate queries cover current/previous outcomes and audience, language/platform counts, safe page groups, and ordered new-account funnel. No raw history is downloaded. Current and preceding comparison windows are UTC and non-overlapping; maximum lookback is 60 days for a 30-day comparison. Funnel is limited to new accounts in the selected period, then their first successful Song after signup, then a purchase after that Song, with all steps inside the same period. Unique users use PostHog person identity inside aggregation; no identifiers are returned to the page.

Cards: active users including visitors, new accounts, successful/failed Songs, all-generation success rate, completed purchases, gross USD purchase amount and purchased credits; previous-period values shown. Creation table includes Song/Bed starts/success/failure and Cover/Reel success/failure. Success rate excludes in-progress work and uses successes divided by successes plus failures across all four types; no completed outcomes shows a dash. Product counters require the authoritative `event_source=server` events, never browser clicks. Purchase amount uses integer cents throughout and is labelled gross USD, before refunds; analytics is not the financial ledger. Additional aggregates: public visibility publication count, successful Song/Bed languages ranked by count, active users per web/android/ios platform (zero defaults), web pageviews/visitors and top safe page groups. Future mobile events with the same platform convention appear automatically. Returning-user retention is left to PostHog; the page clearly labels active users instead of guessing returning status.

Personal query-key support is server-only via `POSTHOG_PERSONAL_API_KEY`, `POSTHOG_PROJECT_ID`, `POSTHOG_APP_HOST`; `.env.example` has an empty key placeholder only. Owner installed the Query—Read Personal API Key privately in LIVE .env and explicitly approved deployment. Verification confirmed presence/non-empty only, project 609911 and approved US host; .env remains Git-ignored and unchanged. The key is server-side private runtime configuration and is NOT recorded in this document or deployment evidence. Query credentials are never passed to Blade/JavaScript or cache contents/keys. Only the approved US application host receives authorization, redirects are disabled. Existing public ingestion-token configuration and analytics senders are unchanged.

Successful normalized aggregates use the existing application cache for 300 seconds, separately by project and period; no migration or new cache table. Query calls use 2-second connect /5-second total timeout each, no retries; a cold load makes at most five calls. Missing key, API rejection, timeout, malformed/incomplete data, private labels or cache failure produces only **“Analytics is temporarily unavailable.”** Exceptions/provider bodies are not logged or rendered. Other Admin pages do not query PostHog. Response validation allows only expected aggregate fields, known language/platform labels and page groups; URLs, query strings, titles, lyrics, prompts, personal names/emails, private media paths, payment details, raw errors and distinct IDs are not displayed. Open PostHog links to the project for deeper analysis/replay/heatmaps.

**44 focused isolated tests /358 assertions PASS:** mocked 7/30-day views, Admin-only access, cards/rate/integer money, language/mobile platform aggregates, ordered funnel rendering and bounded query structure, empty periods, timeout/401/403/429/500, missing key, unsafe host, raw/private response rejection, partial funnel rejection, cache TTL/isolation/failure and secret-free HTML/logging/cache. Existing Admin navigation/dashboard and Notes regression tests pass. All tests use APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, SQLite :memory:. No LIVE database tests or real payments/providers. Preparation used only mocks; owner-approved deployment subsequently performed the bounded real aggregate queries described below. PHP formatting and diff checks PASS. Subsequent approved LIVE verification confirms all five HogQL queries execute successfully for both periods with the installed read-only credentials. Official Query API and HogQL conversion definitions were reviewed: [Query API](https://github.com/PostHog/posthog.com/blob/master/contents/docs/product-analytics/surfaces/api.mdx), [HogQL conversions](https://github.com/PostHog/posthog/blob/master/posthog/hogql/functions/clickhouse/conversions.py).

Exact tested package committed/deployed as `b658c6b8e1a449138b18d24eecde6ec28827a84f` from clean baseline `7f79f716b217962c300f296595f6f3b683ed9939` on 2026-09-15 UTC. All candidate source hashes matched; no implementation changes or full-suite rerun. Prior focused evidence remains **44 tests /358 assertions PASS**. No migration or frontend rebuild. Config/routes/views refreshed and PHP8.5-FPM gracefully reloaded; worker PID unchanged and no unrelated service restart. Home/login HTTP200; unauthenticated Analytics/Notes302.

LIVE PostHog Query API: **10/10 HTTP200** (five aggregate queries each for 7 and 30 days). Both service results contain real aggregate sections and traffic activity. Authoritative product-event aggregates currently return zero rows/counts; zeros are displayed truthfully, without fake business events. Authenticated deployed HTTP-kernel rendering using an existing verified active Admin in a process-local guard and read-only database transaction: both periods HTTP200, Operations → Analytics exactly once, all cards/activity/language/platform/publication/funnel/traffic sections present. No persistent session or business record created. Process-only missing-key check displayed the exact safe unavailable message while Dashboard and Notes remained HTTP200; LIVE key/config and PostHog project were not disrupted.

Secret-safety **PASS**: installed-key scan of tracked files, reachable Git history, diffs, both frontend asset roots, logs/evidence and rendered HTML. No key value/hash or raw query response saved in evidence, source or this record. Only expected private runtime .env/config contains the server-side key. Analytics remains aggregate/read-only/non-blocking; existing web/server analytics share the project and future Android/iOS platform convention.

Worktree `/home/shrang/worktrees/admin-analytics`, branch `admin-analytics`, starting commit `7f79f716b217962c300f296595f6f3b683ed9939`, purpose ADMIN-ANALYTICS-01: private shrang:shrang/0700 while active; clean/inactive state and ignored test caches/logs/dependencies reviewed, required evidence archived privately under `/home/shrang/worktree-evidence/ADMIN-ANALYTICS-01`, then exact-path Git worktree removal completed without force. Final documentation closure follows the deployed application commit; owner browser acceptance is not invented. STOP; no new analytics feature.

## 4. Database structure and migration reference

This is a functional schema map from current migrations/models, not a dump or a fresh LIVE schema audit. No user records, financial records or database values were read for this documentation package.

| Group | Important tables | Purpose |
|---|---|---|
| Users/accounts | `users`, `sessions` | Identity, account state, verification, preferences, balance and sessions. Password reset uses the configured Laravel broker/token store; do not infer a dedicated token table solely from an old diagram. |
| Clips/media | `clips`, `media_assets`, `reels` | Creative content and ownership, visibility/moderation, audio/artwork/video file references, primary/retired lifecycle and render state. |
| Generation | `generation_jobs` | Request identity, job type, parameters, processing/terminal status and charged-credit evidence. |
| Credits | `credit_packages`, `credit_reservations`, `credit_transactions` | Offered packages, held/released/committed generation credits and traceable credits/debits. |
| Payments/refunds | `payment_orders`, `webhook_events` | Pending/paid orders, immutable purchased terms, Stripe correlation, verified events and refund/dispute state. Refund evidence also uses audit records; a separate refunds table is not presumed. |
| Google identity | `social_identities` | Provider subject linked to a local account. Proof flows also use existing session/cache mechanisms; no email-only automatic linking. |
| Moderation | `clip_reports`, moderation fields on `clips` | User reports, deduplication, review and hide/restore decisions separate from owner visibility. |
| Discover | `clip_features`, `clip_likes`, `clip_stats` | Admin curation, pin/block/order and engagement counts. |
| Admin | `admin_settings`, `audit_logs`, `admin_notes` | Validated private/public settings and structured operational evidence. Owner Alert Email is a private existing setting. Private Notes use only the dedicated admin_notes table. |
| Provider reporting | `ai_usage_logs`, `provider_exposures`, `provider_spend_days` | Usage and known/estimated exposure history; day rows provide transaction coordination. These are not a monetary permission system. Unknown actual cost remains unknown. |
| Language | `language_hints` | Existing pronunciation/hint knowledge and its governance metadata. |
| Deletion/recovery | `account_deletions`, minimized references in retained financial/audit records | Recovery journal, safe progress through deletion and traceable retained evidence without retaining an ordinary active account. |
| Framework infrastructure | `jobs`, `job_batches`, `failed_jobs`, `cache`, `cache_locks`, migration ledger | Framework bookkeeping/schema support. Their existence does not mean the active queue transport is the database. |

**Latest migration in source and applied LIVE:** `2026_09_14_120000_create_admin_notes_table`, application `e37c682`, applied once on 2026-09-15 UTC. Exactly admin_notes was added; all pre-existing table schema hashes stayed unchanged and migration-ledger count increased by one.

**Previous documented migration:** `2026_09_09_120000_add_provider_exposure_accounting`, application `040b8a6`, deployment evidence `068e22b`. Evidence records execution once and preservation of earlier usage data. Its tables remain after cap removal; no reverse migration or historical backfill occurred. Earlier major additions: purchase snapshots and moderation on September 2, social identities on September 5, deletion/recovery on September 8. Subsequent packages through `2196d31` recorded no migration. Current LIVE migration-ledger parity was not queried in this job.

## 5. AI providers and models

**Provider websites control provider spending limits. Shrang has no hidden/local provider monetary cap. Existing cost/usage records may remain for reporting/history but are not a second spending-control system.** Do not add another local cap, unknown-spend blocker or provider-budget synchronization system.

| Active use | Provider/model | Current status / evidence | Operational rule |
|---|---|---|---|
| Song and Song regeneration | Google Developer API, `lyria-3-pro-preview`, `dev_pro_60` | LIVE selection read on September 9 in Provider Registry; current resolver/code agrees. | Up-to-60-second mode hint, not guaranteed exact duration; reserve credits and preserve same-job provider duplicate protection. |
| Bed and Bed regeneration | Google Developer API, `lyria-3-pro-preview`, `dev_pro_180` | Same September 9 LIVE mode evidence. | Instrumental/no vocals; up-to-180-second mode hint. Do not silently change provider/model. |
| Cover images | Google Vertex AI, `gemini-3.1-flash-image`, engine `gemini31`, global location | Correctly routed before label correction; runtime/default label verified at `6b7b11b` / `37041b9`. | Stable label is Gemini. Provider 429 failures are terminal rather than automatic duplicate cover dispatch. |
| Cover-theme text | Google Gemini Developer API, `gemini-flash-latest` alias | Current `GeminiProvider::describePoemTheme` and cover-job call path. Alias's underlying provider revision is not pinned/proven here. | Describes imagery; failures permit existing fallback. Do not log full user text or raw provider bodies. |
| Reel | Local FFmpeg with existing ImageMagick/Pango title rendering | Current Reel job; no external AI model for rendering itself. | Protect source audio/media and private scratch output; rendering costs are host resources, not a new provider cap. |

These model names describe Shrang's configuration/code and dated deployment evidence, not a fresh assertion about Google's current availability, prices, quota or release maturity. No provider call or external pricing research was required for this record. Actual settled costs must not be invented from estimates.

**Historical / alternate / deferred:** Developer `lyria-3-clip-preview` (`dev_clip_30`), Vertex `lyria-002`, Vertex Lyria Pro interactions, and Imagen 4 (`imagen-4.0-generate-001`) have source/history but are not the latest evidenced active selections. Vertex music modes still require known model pricing in existing validation and are not assumed usable simply because a mode name exists. Stability/ElevenLabs adapters are not evidence of active production use. Gemini's generic lyrics-processing method/config label does not prove that the active Lyria Song path calls it. Future modes/fallbacks and historical Lyria Pashto false-positive investigation remain separately deferred, not an automatic provider migration.

Removal evidence: `7757793`, `7d1f5a4`; [Provider Registry](registers/PROVIDER_REGISTRY.md), September 9 owner amendment. Existing request identity, pricing integrity, provider rate-limit handling, user-credit rules and abuse controls remain operational safeguards, not accumulated-dollar ceilings.

### Safe Lyria failure diagnostics — G3-LYRIA-DIAG-01 (2026-09-11)

Existing Developer API Song/Bed failure logs now have a bounded, job-correlated diagnostic summary: separate candidate finish reasons and prompt block reason, allowlisted finish messages, safety ratings, validated response/model IDs, HTTP status/time, counts, known part types, audio MIME/inline-data presence. Free-form finish messages are replaced with `[redacted]` unless they exactly normalize to a known content-free sentence. No raw body, lyrics, prompt, generated text, media, user email or credentials are copied. Up to 4 candidates/32 parts/16 safety ratings; counts and part/candidate truncation flags disclose limits. No migration or database diagnostic write.

Existing request/model/timeout/retry/safety, generation, credit and failure behavior and user-facing wording remain unchanged. **28 isolated mock tests / 283 assertions PASS**; no real provider calls or LIVE database tests occurred during implementation testing. DEPLOYED / TECHNICALLY VERIFIED: exact tested source hashes/autoload verified, worker gracefully replaced and active, home/login HTTP200. Baseline HEAD before this package was `861b3cd`. Detailed evidence: newest Provider, Test Evidence and Operations register entries.

**Farsi investigation CLOSED by owner decision:** The investigated Farsi request was blocked by Google with prompt block reason `OTHER`. The safe evidence did not prove the exact deeper cause. It does not prove copyright, recitation or lyrics as the cause. The owner chose no further investigation or action now; no further provider call is authorized.

## 6. Jobs, queues and workers

1. A validated authenticated request identifies one submitted action, creates/reuses its generation job, reserves available credits and dispatches background work.
2. A Redis-backed worker runs Song, Bed, Cover or Reel processing. Existing deadlines, terminal handling and bounded provider error behavior apply.
3. Expected durable output must exist before completion and credit charge. Failure releases the held reservation through the existing terminal service; it does not mint a refund credit or erase successful prior output.

**Accidental duplicate paid submissions — DONE / technically verified:** `PaidSubmissionService`, `51a40e5`, deployment `3a7a163`. Hidden per-form identity, transaction/row locking and existing job identity select one submission. Replays reuse the same job; fresh/different actions remain allowed. This covers generation submission, not a claim of new Stripe checkout request deduplication. Focused evidence: 78 tests / 670 assertions. Separate owner double-click acceptance was pending in that deployment record; current owner lists the implementation as completed.

**Future proven abandoned generation resolution — DONE / technically verified:** `05e217f`, deployment `ad75b11`; 74 tests / 1140 assertions plus 23 isolated Redis assertions. The existing five-minute monitor reads at most 25 indexed job snapshots per run. Only the unchanged seven-day stale candidates can resolve, after locked rechecks, execution deadline plus completion margin, bounded Redis ready/delayed/reserved inspection and output/billing checks. Unknown, queued, still-running, conflicting or provider-owned work is deferred. Failure to inspect safely resolves nothing. Proven abandonment uses the same failure/release service, with no provider retry. Full scans can span many runs; large-scale instantaneous resolution is not claimed. LIVE forced abandonment was not part of deployment or this record.

**Failed work and Retry:** Failed jobs retain normal framework evidence subject to existing pruning. Admin Retry remains safely unavailable when exact reconstruction is unsafe; no new Retry system is needed now. Correcting the outdated wording test (`fdf1909`, `a9f2d72`) did not enable Retry. No retry/requeue is authorized by reading an old failed-job row.

**Old stale-job cleanup is DONE and must not be repeated.** Historical bounded cleanup/reconciliation evidence includes `ba45c01`, `4912d18`, `f109015` and the final-QA Reel reconciliation recorded with `3072f60`. These were exact historical operations, not a standing instruction to clean current rows. No backlog cleanup happened in the future-monitor package.

Current schedule includes `analytics:refresh` every five minutes without overlap, launched in the background; the Admin page performs no PostHog query. Other schedule from `routes/console.php`: expired reservation release every five minutes; stale monitor every five minutes without overlap; account-deletion journal recovery every minute without overlap; application-owned temporary-media cleanup at 01:30 daily; normal failed-job pruning daily. The independent owner-alert observer runs every five minutes. None was manually executed here.

## 7. Credits and payments

**These systems are DONE / PROTECTED unless a new real bug appears.** The owner's current instruction protects working credit/payment accounting, reservation/release, Stripe webhook protections, refunds/disputes, package safeguards and payment fulfillment idempotency. Do not turn old Gate-2 OPEN labels into a new finance project.

- **Generation:** available balance excludes held reservations. Reserve before work; charge once after expected durable output; release an unconsumed reservation on failure. `CreditService`, `GenerationBillingService` and `GenerationTerminalService` coordinate the existing transactions.
- **Buying credits:** current Credits package buttons POST to **`/credits/buy`**. `CheckoutController::checkout` calls `PaymentService::createCheckoutSession`, stores a pending order and purchased terms, and redirects to Stripe's hosted card-payment page.
- **Fulfillment:** a verified Stripe payment-success webhook enters `ProcessWebhookJob` and `TopUpCreditsAction`. Duplicate event handling plus locked order/account checks prevent granting the same order twice. The grant creates linked credit history and marks the order paid. A browser success URL does not grant credits.
- **Failure/cancellation:** unsuccessful or abandoned payments do not grant credits; pending history may remain. Historical unpaid orders are not assumed lost customer money.
- **Purchase terms:** server-side active-package checks and immutable purchased price/currency/credits/name protect existing orders against later package edits (`37be622`, `5dfb623`, acceptance `6584182`).
- **Refunds/disputes:** shared traceable adjustment logic and protected Admin full-refund workflow remain (`7d0c551`, `3cdecca`, `15dba61`, `97d9663`, `2dd095f`). Do not add partial-refund policy or manual paid/unpaid switching.
- **Admin finance:** audited manual credit adjustments, exact integer pricing, used-package protection and bounded read-only payment investigation remain protected (`76654f4`, `edca08c`, `37be622`).

**Legacy `/credits/checkout`: LATER cleanup; not current launch work.** `createIntent` prepares a Stripe PaymentIntent and returns payment data; it has no current UI/JavaScript/form caller. It was introduced May 24 (`2ee9fed`); hosted `/credits/buy` replaced its unfinished UI on May 25 (`ec23ae2`). Both still share order snapshots and protected fulfillment. September hardening intentionally covered both implementations, but did not establish a continuing UI need for the legacy route.

Read-only review at `2196d31` confirmed this relationship. `e6e231d` is an ancestor three commits earlier, not a later main. The interrupted draft reported a short access-log sample with no requests to either endpoint; its underlying session evidence was not independently available on resumption, and it cannot prove no older clients. Retirement is separately approved later work, not implemented here. Merely keeping two routes does not cause duplicate charging/grants. Separate completed purchase attempts can be separate purchases; creation does not reuse a purchase-request idempotency key. This is a preserved distinction, not a newly authorized audit or redesign.

## 8. Files and media

Current disk roots from `config/filesystems.php` / `config/media.php`:

- Public media: `/home/shrang/laravel-app/storage/app/public`.
- Private managed media: `/home/shrang/laravel-app/storage/app/media/private`.
- Private application scratch: `/home/shrang/laravel-app/storage/app/media/temp`.
- General private application storage: `/home/shrang/laravel-app/storage/app/private`.
- Managed keys include `audio/`, `covers/` and `reels/`; `media_assets` records disk/key/type/primary/lifecycle. Do not infer privacy from a filename alone.

Public delivery requires eligible visibility/moderation and applicable download permission. Private media is served through authorization, not public links. Visibility changes and retirement preserve lifecycle rules. Hidden lyric bodies stay private while the accepted explicit-title/first-line fallback remains (`9a66273`, `9202c5f`).

Cover and video uploads require account/clip authorization, approved types, structural/MIME checks, server-generated names, size/resource/rate safeguards and correct visibility disks. Cover policy is 5 MiB; video uses the existing Admin-configured limit (100 MiB fallback). Audio/browser-recording upload remains disabled unless separately approved. Serving-boundary and upload/runtime fixes were completed in `a3a1425`, `113d353`, `1e36c8f`, `5d5508e`, with closure `ef79acc` / `ed5ea3d`.

Account deletion stages public files privately, waits safely for in-flight work and resumes via the existing recovery journal before final purge. Minimized financial evidence survives; deleted personal/media data is not recreated by late jobs. Evidence: section 2 and `ed5ea3d`.

**Completed historical cleanup/migration:** durable lifecycle architecture `05924a8`; 105 explicitly approved private migrations (`a4bba12`); 12 deterministic exception corrections (`aa0704a`, `2429f86`); private ownership repair `f52db88`. Do not repeat those operations or broaden their old manifests. Historical missing-file/orphan exceptions excluded from those packages remain protected evidence, not newly verified current defects or deletion authority. The older September 4 count snapshot is not a current inventory.

**Current `public/storage` link:** `/home/shrang/laravel-app/public/storage` points to `/home/shrang/laravel-app/storage/app/public`, corrected September 10 and recorded in `e6e231d`. The old staging link was removed as a reference correction only: no media move/delete, no permission change, no new storage system. Latest evidence also records the already-correct public web link. This documentation package does not run cleanup or inventory user files.

**Current media problem:** none newly demonstrated by this documentation review. This is not a fresh all-media consistency certification. Unknown historical exceptions cannot be silently marked repaired or promoted to current work.

## 9. Admin

**Admin Improvement program: DONE / OWNER ACCEPTED / DO NOT REOPEN without a new regression.** Final acceptance `fc88a44`; finance acceptance `6584182`; moderation acceptance `c0c27ce`.

Existing Admin includes dashboard summaries; users and account/job/credit context; clip listings; jobs with safe failure information and Retry refusal; AI usage with truthful missing-cost presentation; audited credit adjustments; payment/order investigation and safe full refunds; package price/credit/activation controls; reports and moderation hide/restore; Discover feature/unfeature/pin/block; audit log; AI mode controls; language hints; and Admin Settings.

General Settings expose the existing free-tier bonus, per-action credit costs, lyric-length and video upload enablement/formats/size. Verification settings control the accepted verification policy. AI settings retain validated modes; invalid modes fail closed. The old local daily provider spend setting is no longer an active control.

**Owner Alert Email:** private destination in existing Admin Settings with email validation and a private last-known local mirror for database-outage delivery. Never print the address. Alerts use existing Resend synchronously, with local locking and a six-hour cooldown per incident area. The independent observer detects important worker/Redis/site/backup trouble; application checks include bounded generation/provider evidence, database/cache/storage availability and high disk usage. Ordinary single provider failures do not generate incident mail.

Alert evidence: `048b403`, `2196d31`; 32 focused PHP tests / 259 assertions and 7 synthetic helper tests. One separately authorized email with subject **Shrang alert test** stated that no problem had been detected, was accepted by Resend, and is now confirmed received by the owner. It used the production mail path without incident creation, monitor-state writes or changing real cooldowns. Total host/cron/mail failure still cannot be reported reliably by this in-host observer; external monitoring is not implicitly implemented.

### Private Admin Notes — ADMIN-NOTES-01 (2026-09-14)

**DONE / DEPLOYED / TECHNICALLY VERIFIED.** Owner explicitly authorizes this single bounded Admin addition, mapped to Gate 8 product completion as a current owner-selected scope amendment; no broader Gate closure or reopening of the completed Admin Improvement program.

One new navigation item, **Admin → Operations → Notes**, at `/admin/notes`. Uses existing Admin layout, `web`/`auth`/`admin`/`audit` middleware and CSRF. Optional title (255 characters), required plain-text body (10,000 characters), Open/Done status, created/updated timestamps; no creator relationship or unrelated table changes. Add, edit, explicitly mark Done/reopen, and delete with the existing Shrang-styled confirmation pattern. Open notes above Done notes, independently paginated at 20 each; escaped text with preserved line breaks and automatic text direction. Audit metadata excludes note content.

Additive migration `2026_09_14_120000_create_admin_notes_table` creates only `admin_notes`; isolated up/down checks preserve unrelated tables. **LIVE migration applied once on 2026-09-15 UTC.** Verified the six expected columns, one migration-ledger entry, exactly one added table, and unchanged pre-existing table schema hashes. Existing verified backup routine completed 2026-09-15 00:54:47 UTC with database restore and media verification PASS; independent database/media checksums PASS, manifest HEAD `dcde7dc`. Backup checksums and age were revalidated immediately before this deployment.

**29 focused isolated PHP tests / 273 assertions PASS**, covering every Notes endpoint's guest/non-admin rejection, Admin CRUD/status/reopen, required/type/length validation, CSRF rejection, escaping, timestamps, independent bounded pagination, isolated migration rollback and existing Admin navigation/dashboard/table layout. **12 synthetic Chromium dialog checks PASS** (cancel, Escape, focus trap/return, correct target, CSRF/method preservation, submission guard); external requests blocked. No LIVE database tests or production note writes.

Owner explicitly approved committing/deploying the unchanged tested package. Application commit `e37c682d5f34b1405b36279d56a4fd9117100bfb` fast-forwarded LIVE/main from `dcde7dc`. Every prepared source hash matched before and after deployment. Route/view caches rebuilt and PHP 8.5-FPM gracefully reloaded; no worker or unrelated service restart, production config cache rebuild, provider call, or note creation/deletion. A brief maintenance window covered schema/code/cache adoption; it ended at 01:14:43 UTC. Route comparison initially paused on Laravel-generated random names for the two existing unnamed routes; normalized comparison proved all non-Notes URLs, handlers, middleware and named routes unchanged. Six Notes route entries are present.

LIVE `/login` HTTP200 and guest `/admin/notes` HTTP302 to authentication. The deployed HTTP kernel returned **HTTP200** for `/admin/notes` with an existing verified active Admin in a process-local guard and array session, under a **read-only LIVE database transaction** rolled back afterward. DOM verification found **Operations → Notes exactly once**, plus the Add form and Open/Done sections. No persistent login session or test note was created; no owner browser acceptance is invented.

Implementation worktree `/home/shrang/worktrees/admin-notes`, branch `admin-notes`, baseline `dcde7dc4076c2e741b5a2f54a7bce14780dc3a9a`, purpose only ADMIN-NOTES-01, was shrang:shrang/0700. It was clean and had no active process references; ignored dependency/test-cache files and routine PHP already-loaded warnings were reviewed, needed evidence preserved privately under `/home/shrang/worktree-evidence/ADMIN-NOTES-01`, and exact-path `git worktree remove` retired it without force. Package complete; STOP, no next feature or broader Gate closure.

## 10. Security, backup and recovery

**Protected implemented safeguards:** HTTPS; secure session/runtime configuration; active-account enforcement; login/Google throttling; verified-email access policy; recipient-bound verification/reset; stable Google identity and explicit legacy proof; private-media authorization; hidden lyric privacy; upload/serving restrictions; minimized recoverable account deletion; sanitized new diagnostic output. Gate-1 acceptance and protected matrix: `ed5ea3d`, with `5d5508e` / `ef79acc` for runtime/session/upload closure. This is protection of evidenced scope, not an assertion that no future vulnerability can exist.

**Tests:** central barrier `e9d56c5` requires `APP_ENV=testing`, `SHRANG_TEST_ENVIRONMENT=isolated`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`. MySQL and LIVE `shrang_staging` are denied. Use isolated configuration/cache/provider substitutes; never clear production config cache as a test shortcut. No tests were needed or run for this record.

**Local backup/PITR — DONE / PROTECTED:** `bccae2d` and [backup/recovery runbook](SHRANG_BACKUP_RECOVERY_RUNBOOK.md). The existing backup runs at minute 17 every six hours, keeps verified current database/media archives under `/home/shrang/backups/current`, and preserves the previous good set until candidate checksums, disposable restore/count/structure validation and media verification pass. Catastrophic-loss checks refuse implausible replacement. MariaDB ROW binlogs retain 72 hours for point-in-time recovery; documented `sync_binlog=1` and bounded binlog sizes apply. Recovery first proves an exact isolated target; never casually restore over LIVE. The last routine backup is not rerun just to recreate historical evidence.

The August 29 LIVE database-loss incident remains historical safety evidence. Lost-window reconstruction is closed without new authoritative evidence; do not fabricate missing users, payments or media relationships. Off-server backups are a separate later decision, not a missing local-backup implementation.

**Runtime/worktrees:** `TMP-CAPACITY-01`, `f63c5b5`: no new Shrang worktree under `/tmp`; use private `/home/shrang/worktrees/<package-id>`, record branch/start/purpose/protection, preserve needed evidence under `/home/shrang/worktree-evidence`, and retire only with proper exact-path Git worktree removal after inspection. Retained historical worktrees/G1-02 candidate remain protected. Keep normal OS cleanup and global ten-day `/tmp` policy; no blanket deletion. Owner alerts now cover important high-disk conditions; a full external 80/90/emergency notification program is not implied by that bounded package.

**SSH/root-password decision:** owner requires current access during active development. **SSH hardening is LATER, when active development is ending.** It is deferred, not DONE or permanently waived. Existing CSF/LFD/cPHulk evidence does not authorize changes or installation of competing controls; do not revive old fail2ban observations as an automatic task. Evidence: September 8/9 owner amendment and `ed5ea3d`, reaffirmed in this record's owner instruction.

## 11. Languages

Pashto input/pronunciation foundations, script-safe processing, hint validation and RTL rendering foundations exist. Dari Afghanistan and Farsi Iran remain distinct generation choices; interface locale is not generation language. Original user lyrics remain canonical. The existing Admin Language Hints workflow is the one knowledge system; manual owner/Admin save is approval in the simplified workflow, with source/dialect optional in normal use (`403876a`, `8568610`, superseding older mandatory provenance workflow).

English and existing `en`/`ps`/`fa` resources and RTL layouts are foundations, not proof that all exposed non-English interfaces/emails are complete. Historical selector/fallback inconsistencies and hard-coded wording are final-language review context, not an instruction to translate during active development.

**Owner decision:** Do not finish non-English interface translation during active development. All non-English interface translation and final RTL acceptance happen at the final pre-launch stage, after wording/features are stable. This includes user-facing pages, dialogs, errors and emails; do not create page-by-page translation tasks prematurely. Native quality/pronunciation refinement and the historical provider false-positive investigation remain distinct from interface translation.

## 12. DONE — DO NOT REOPEN

DONE items may only reopen if **Ajmal reports a new problem** or **newer current evidence proves a regression**. An old OPEN document is not enough. Preserve the completed behavior and evidence; do not infer blanket launch acceptance from this list.

| Protected group | Completed scope / verification references |
|---|---|
| Core creative product | Existing Song/Bed, Studio, Cover, Reel, Player, sharing/download, My Clips and Discover; bounded final-QA evidence `3072f60`, subsequent Create/Studio fixes `2e3b7a5`, `c64c053`, `590f2f0`, `96aa3f0`, `9cece45`. The old global QA conclusion was superseded; its successful checks were not erased. |
| Credit/payment accounting | Existing billing, terminal release, grant idempotency, refund/dispute corrections `7d0c551`, `3cdecca`, `97d9663`; Admin credits/refunds/packages/snapshots `76654f4`, `15dba61`, `37be622`, `5dfb623`, acceptance `6584182`. Current owner explicitly protects this system. |
| Admin and moderation | All accepted Admin phases, safe settings/AI modes, reporting and curation; `de17273`, `4d9489f`, `147e087`, `565821e`, `c0c27ce`, `fc88a44`. No ADMIN-FINAL-2 invented. |
| Account/security | Login throttling, Google identity/proof, verification/reset, privacy/title, serving/upload/session/runtime and recoverable deletion through final email; `2e542dd`, `580ed58`, `9dcb9a7`, `999bcf6`, `3d99105`, `9202c5f`, `5d5508e`, `f8b0ca4`, `0db5ade`; final acceptance `ed5ea3d`. SSH deferral is excluded from DONE. |
| Backup and recovery | Verified local DB/media backup/PITR and restore barrier `bccae2d`; central test barrier `e9d56c5`; lost-window/credential-drift closure `145c1cc`, `1e32a78`; worktree capacity recovery/policy `f63c5b5`. |
| Historical generation/media cleanup | Exact stale cleanup `ba45c01`, `4912d18`, `f109015`, final-QA Reel evidence `3072f60`; durable migration and deterministic repairs `05924a8`, `a4bba12`, `aa0704a`, `2429f86`; ownership repair `f52db88`. No repeat cleanup. |
| Language foundations | Pashto processing/rule safety and simplified owner hints `66968ff`, `db4639f`, `403876a`, `8568610`; accepted Dari/Farsi and RTL foundations. Full translated interfaces are excluded from DONE. |
| Spending-rule removal | Hidden/local accumulated-dollar limits and unknown-historical-cost blocking removed; `7757793`, `7d1f5a4`. No reintroduction under a different name. |
| Recent reliability | Accidental duplicate generation submissions `51a40e5` / `3a7a163`; future proven-abandonment resolution `05e217f` / `ad75b11`. Implementation/deployment protected; package-specific unrecorded browser acceptance is not invented. |
| Recent corrections | Gemini cover label `6b7b11b` / `37041b9`; duplicate Dashboard route `496b6a4` / `ff33839`; obsolete Retry test wording `fdf1909` / `a9f2d72`; ignored storage-link correction `e6e231d`. |
| Owner alerts and acceptance email | Implemented/deployed `9f9d2bc`, `048b403`, `2196d31`; one safe production-path message accepted by Resend and owner-confirmed received in the current instruction. No fake incident or cooldown change. |

## 13. Current work

**ADMIN-ANALYTICS-SNAPSHOT-01 deployed and technically verified; 25 focused tests /381 assertions PASS. Both 7/30-day Analytics snapshots show existing real traffic. Prior NULL blocker closed. No current package; STOP. Existing browser/server analytics remain protected.** Do not invent the next task from the Word plan, a historical Gate priority, a recommendation or an old OPEN row.

The original Word-plan file/progress checklist is not independently available here. Recent named packages are reflected above; no unchecked Word item is inferred. This record does not reopen finance, Admin, old cleanup, provider caps or translation. Historical Gate labels remain traceability context; they do not select work or prove final launch acceptance.

## 14. LATER — not current work

| Item | Controlling boundary |
|---|---|
| Legacy `/credits/checkout` retirement | Current owner decision following read-only route review. Preserve `/credits/buy`; consider older consumers before a separately approved removal. Not current launch work. |
| Non-English interfaces and final RTL acceptance | Final pre-launch stage after product wording/features stabilize; current owner instruction. |
| SSH hardening | End of active development; preserve required current root/password access until owner-authorized transition. |
| Historical unpaid pending payment rows | M-01: prior Stripe classification found ten unpaid/expired objects, no paid/ambiguous missing grants. Maintenance only; no reclassification or cleanup here. |
| Historical sensitive log retention/cleanup | M-02: safe new-write prevention is DONE; retained old material needs separately bounded policy/action. Never print or broadly delete it. |
| Partial refunds | M-03: needs explicit proportional-credit policy. Full-refund/dispute protections are DONE. |
| Off-server backup | M-04: separate owner decision; local backup/PITR is DONE. |
| Future provider modes/preview maturity, quota/monitoring expansion | M-05 and preserved provider decisions: only owner-selected operational work, no hidden spending limits. Existing owner alerts are DONE, not a task to rebuild. |
| Pashto pronunciation refinement / historical provider false positives | Existing foundation is DONE; further linguistic/content investigation is separate, owner-directed work. Preserve original lyrics and existing hints system. |
| Historical unknown media exceptions/retention | Previously excluded ambiguous files/rows remain protected pending evidence and explicit disposition. Counts are historical, not a current cleanup list. |
| True synchronized Reel lyrics | Historical June decision deferred this until real timing/alignment evidence; title-only rendering is intentional. Do not recreate fake evenly timed lyrics. |

Other old proposals (such as previous-audio selection, object storage/CDN or additional dashboards) are not automatically approved current or launch requirements. Their prior documents explain context; the owner must select scope. No new priority order is invented here.

## 15. DROPPED / SUPERSEDED

| Old approach | Why it no longer controls |
|---|---|
| Local Shrang provider spending caps, including old editable daily cap | Owner chose provider websites as spending authority; duplicate ceilings conflicted with that policy and could block paid generation unexpectedly. Removed `7757793`. Retained stored setting rows are not active controls. |
| `$50/day` and UTC spending-permission/reset rule | Explicitly superseded September 9. UTC may label reporting; it does not grant/deny generation permission. |
| Gemini local-cap expansion | Owner canceled it before implementation. It is not pending follow-up work. |
| Unnecessary Unknown-cost blocking/system | Unknown historical spend is not a reason to block generation or build another spending system. Unknown actual cost stays unknown for reporting; existing model/identity validation remains. |
| Stability as the current cover-provider label; older Imagen-default status | Current cover engine is Gemini 3.1 Flash Image. September 10 correction fixed stale labeling; it was not a new cover-provider migration. |
| Unfinished browser PaymentIntent purchasing UI | Hosted Stripe `/credits/buy` replaced it in May. Backend legacy retirement is later, not done. |
| Rebuilding unsafe Admin Retry now | Owner says keep safe refusal where reconstruction is unsafe; no new Retry system now. Test-wording correction is complete. |
| Admin pre-approval for ordinary public publishing | Current owner decision and visibility code allow owner publication subject to safety/moderation. Discover is separately Admin-curated. |
| Finishing translations during active development | Owner schedules non-English completion/final RTL after wording stabilizes before launch. |
| Treating old current-status/OPEN prose as a new task list | This permanent record, current owner decisions and newer evidence replace stale status as the work-selection basis. Completed work remains protected. |
| Mandatory source/dialect fields as the normal hints workflow | Simplified owner-save approval in `403876a` / `8568610` supersedes the earlier mandatory workflow; the single existing knowledge base remains. |

## 16. Current owner decisions

1. Provider websites control provider spending limits. Do not create another hidden/local Shrang monetary cap. Retain reporting and ordinary operational/user-credit safeguards. September 9 amendment, reaffirmed now.
2. Public songs/clips do not require Admin pre-approval; ordinary visibility remains subject to moderation and access rules. Discover remains Admin-curated. Current owner instruction and existing code agree.
3. Admin Retry remains safe/unavailable where reconstruction is unsafe; no new Retry system now. Current owner instruction and accepted Admin behavior agree.
4. Current working credits/payments, reservations/releases, fulfillment, refunds/disputes and finance/package protections are DONE / PROTECTED unless a real new problem appears. Current instruction is the controlling scope decision.
5. `/credits/buy` is the active UI purchase flow. Legacy `/credits/checkout` retirement is later cleanup, not current launch work or permission to change routes now.
6. All non-English interface completion and final RTL acceptance are final pre-launch work after stable wording/features. This timing is explicitly recorded from the current owner instruction; no older committed timing confirmation is invented.
7. SSH/root-password hardening waits until active development is ending. Existing access remains required meanwhile, not permanently accepted as the final policy.
8. Admin Improvement is DONE / OWNER ACCEPTED. Reopen only a newly demonstrated regression, not the whole program.
9. Keep one pronunciation knowledge base; normal owner/Admin save approves a hint. Preserve canonical lyrics and distinct Pashto/Dari/Farsi semantics.
10. Keep the verified local DB/media backup/PITR system and central isolated-test barrier. No production-data tests, speculative recovery, repeated old cleanup or unapproved destructive action.
11. Preserve the accepted title fallback independently of hidden lyric-body publication. Do not alter working core behavior through an incidental privacy/polish change.
12. The safe owner test alert was received successfully (owner confirmation in this creation request). This does not assert every possible incident or total-host-loss delivery scenario was tested.
13. Maintain this same Master Record in every package that changes current truth; recommendations are not requirements without owner approval. No next development task is authorized by this documentation job.

14. On 2026-09-14, owner requests only simple private Admin Notes, with one additive notes table, focused isolated tests, verified backup protection and exact tested deployment. Owner subsequently explicitly approved the exact tested package commit and deployment, completed 2026-09-15 UTC. No other feature is authorized.

15. Owner requests PostHog web analytics in the supplied existing US Cloud project, stable internal-ID identification, reset on logout, platform=web, useful standard features with sensitive-field protection and failure isolation. Future mobile apps will use the same project. Admin Analytics was outside that earlier package; ADMIN-ANALYTICS-01 was subsequently prepared with mocks and then explicitly approved for private-key setup/deployment; both are now complete.

16. Owner authorizes background Analytics snapshots, truthful query-level zero aggregates, unchanged metrics/events/credentials, and exact tested commit/deployment plus one bootstrap refresh; completed and LIVE verified in ADMIN-ANALYTICS-SNAPSHOT-01.

Superseded monetary/UTC, translation timing and other approaches are in section 15, not current decisions.

## 17. Recent development history

### ADMIN-ANALYTICS-SNAPSHOT-01 — LIVE restored and technically verified (2026-09-15)

Application `123ef02b040a863cc183e763cbe93e8634d99fe2` deployed from `6eec4e9a7894843bb999e7b4b75c4da4951556be`; exact tested source hashes matched. **25 focused isolated Analytics tests /381 assertions PASS**, formatting/diff checks PASS. Only view cache refreshed and PHP8.5-FPM gracefully reloaded; no configuration change, migration, business database write, generation/payment/provider call, queue work or unrelated service restart.

`analytics:refresh` manually invoked **once** after deployment: exit0; **8/8 PostHog HTTP200**, four sequential queries for each period. Redis confirmed as existing application cache. Both real 7/30-day snapshots stored successfully, including existing pageviews/visitors and successful timestamps, with no delayed flag. The initial pre-change summary already confirmed old traffic remained in PostHog; no fake traffic was generated to populate Analytics.

Authenticated deployed HTTP-kernel verification: **7-day HTTP200 ~20.5ms; 30-day HTTP200 ~1.2ms**, all metric sections, existing traffic, Operations link once and Last updated timestamp visible. Outbound HTTP was blocked in the verification process; page rendering issued no live query. Both unavailable indicators false. Read-only database transaction, existing Admin process-local guard and array sessions; no user/session records created. Home HTTP200. Exact private-key absence scan passed across 29 package/log/evidence files; both HTML scans PASS. No secret, raw PostHog response or private row detail printed/saved.

Scheduler registration verified: every five minutes, withoutOverlapping15 minutes and background process enabled. Existing active root scheduler cron remains in place; no new daemon or cron modification. Manual/scheduled service lock and isolated tests prove non-overlap; no simultaneous-query pool. Future refresh failures keep the last successful numbers/timestamp and show the small delayed notice; no successful snapshot remains the only normal unavailable state. PostHog remains source, Shrang cache serves Admin, query-level zero-safe purchase sums are truthful, strict validation remains. Analytics slowness is isolated from HTTP requests and other scheduled/product functions. No metric/event/capture/credential change or alert expansion.

**ADMIN-ANALYTICS-NULL-01 CLOSED / ADMIN-ANALYTICS-RESILIENCE-01 completed by ADMIN-ANALYTICS-SNAPSHOT-01.** Prior failed LIVE checks are historical and superseded by this successful bootstrap/rendering evidence. No broader Gate or whole-product acceptance asserted. Owner browser acceptance is not invented.

Package worktree `/home/shrang/worktrees/analytics-resilience` (branch analytics-resilience; original start `7bf1b8a5fe015b0015dd20a656b7bf2b366af347`, continuation `6eec4e9a7894843bb999e7b4b75c4da4951556be`) was clean and had no active process references. Ignored PHPUnit/package/view caches and test/startup logs were inspected and privately archived; dependency directory recognized. Required evidence retained under `/home/shrang/worktree-evidence/ADMIN-ANALYTICS-SNAPSHOT-01`, prior resilience evidence preserved separately. Exact-path `git worktree remove` completed without force. Other historical worktrees untouched. This final follow-up is records only. STOP; no next task.

### ADMIN-ANALYTICS-SNAPSHOT-01 — background snapshots (2026-09-15)

Owner-authorized continuation of the existing Analytics resilience package and ADMIN-ANALYTICS-NULL-01, bounded Gate 9. Baseline `6eec4e9a7894843bb999e7b4b75c4da4951556be`; main and retained package worktree clean, no loose diagnostic note. A single small read-only 7-day summary using the unchanged private PostHog key confirmed HTTP200 and existing pageviews/visitors before implementation. No IDs or private row details printed.

Admin HTTP rendering now reads only the existing application's last-success cache for its period. It makes zero PostHog requests and dispatches no job. Snapshots hold the fully validated dashboard and successful UTC refresh timestamp, without time-based expiry. `analytics:refresh` refreshes 7 and 30 days independently; failed or partial refreshes preserve the prior success. The page always shows Last updated with the true successful timestamp, and adds the owner-approved delayed-refresh notice after a failed refresh. No snapshot means the safe unavailable state. Cache eviction/loss/unavailability remains an infrastructure limit, not a time-based expiry policy.

Existing Laravel scheduler: every five minutes, `withoutOverlapping(15)`, `runInBackground()` so unrelated scheduled tasks are not held up. An additional project-scoped 15-minute application-cache lock also covers manual invocations. Four named queries per period execute sequentially (previously five, ten across both views); eight maximum per normal cycle, one in flight. Each HTTP request has a 5-second connect and 50-second total deadline to allow remote queue/execution time. Normal `blocking` uses PostHog caching; no force mode or retries. Date windows are bounded to 7/30 days and their preceding comparisons, ending on a five-minute UTC boundary. Traffic query combines the existing audience and page-group aggregates; uniqueness, filters and funnel ordering remain unchanged. Query-level `coalesce(sumIf(...), 0)` corrects only USD purchase cents and purchased-credit sums. Counts/unique counts already produce zero; valid empty grouped arrays retain truthful empty/zero displays. PHP does not globally convert NULLs and still rejects malformed/incomplete/auth/API failures. Event names/capture, metric definitions, credentials and product functions unchanged.

Safe warning logs contain only fixed text and period_days; per-period failure timestamps are cached separately. No exception objects, messages, raw responses, credentials or personal rows saved. Existing OwnerFailureSignals has no Analytics incident category; no alert expansion or per-failure mail. No migrations, database tables, new daemon, queue jobs, real payment/provider calls or unrelated Admin changes.

**25 focused isolated Analytics tests /381 assertions PASS**: no-network rendering for both periods even after two days; exact unchanged values/funnel; successful replacement; failures preserve last success; dated notice/recovery; first-ever failure; zero/empty groups; HTTP401/403/429/500/timeouts, malformed/NULL/private/incomplete responses; independent period failures; shared lock and scheduler registration; cache/log failure containment. SQLite :memory: with SHRANG_TEST_ENVIRONMENT=isolated and synthetic process-only key. Formatting/diff checks pass. Official behavior checked against [PostHog Query API documentation](https://posthog.com/docs/api/queries).

Uses the retained private worktree `/home/shrang/worktrees/analytics-resilience`, branch `analytics-resilience`, original start `7bf1b8a5fe015b0015dd20a656b7bf2b366af347`, continued at `6eec4e9a7894843bb999e7b4b75c4da4951556be`, purpose this authorized Analytics completion only. Protected until deployment verification. Existing backup/media/PITR protection unchanged; code recovery is prior commit plus view/PHP freshness refresh. Tested evidence archived privately. Candidate ready for authorized commit/deploy and one manual bootstrap; LIVE verification follows. No Gate closure or new task.

### Historical ADMIN-ANALYTICS-RESILIENCE-01 — initial LIVE blocker, subsequently resolved by ADMIN-ANALYTICS-SNAPSHOT-01

Resumed at baseline `7bf1b8a5fe015b0015dd20a656b7bf2b366af347`. Existing private candidate contained implementation, 25-test/220-assertion evidence and prepared documentation; no commit/deployment had occurred. Preserved candidate and diagnostic record. Corrected fallback expiry/failure exclusions to match current owner instruction; no metric/query/calculation changes. **25 focused Analytics tests /226 assertions PASS**, including six-second loopback transport, both periods and prolonged outage fallback. Initial rerun required a process-only synthetic application key; successful rerun disabled result-cache writes. Formatting/diff checks PASS.

Tested application committed and deployed as `24d6bbafdf0a7b7d721460cd35547596b38ab1ae`; deployed source hashes matched. View cache refreshed and PHP8.5-FPM gracefully reloaded. Configuration, credentials, queries, events, metrics, generation, payments/credits, users and providers unchanged; no migrations, business database writes or queue jobs. Home HTTP200.

**LIVE verification did not establish recovery.** Fresh deployed service calls for both 7/30 days returned no dashboard despite HTTP200 on the first aggregate query. One additional bounded 7-day diagnostic inspected only field types and exception location: three metric rows had integer counts but NULL in both summed numeric fields; the existing `number()` validator rejected these in `metric()`. No provider bodies, row values or exception messages were printed/saved. There is no usable prior successful fallback in the current cache. Authenticated deployed HTTP-kernel rendering returned HTTP200 for both periods, Operations → Analytics link exactly once and secret-free HTML, but both displayed the safe unavailable message. Verification used a read-only database transaction and process-local authentication/array sessions; no user/session records created.

**Historical ADMIN-ANALYTICS-NULL-01 — subsequently CLOSED by ADMIN-ANALYTICS-SNAPSHOT-01:** existing aggregate validation blocks current data. No numeric coercion, metric-definition or query change was attempted under the owner's protected calculation boundary. Timeout/fallback implementation is deployed; full LIVE restoration and package acceptance remain blocked. This records the finding only and does not start another task or close a Gate. STOP.

Private worktree `/home/shrang/worktrees/analytics-resilience`, branch `analytics-resilience`, start `7bf1b8a5fe015b0015dd20a656b7bf2b366af347`, remains protected for this incomplete verification package. Tested hashes, diagnostic preservation and focused evidence are archived under `/home/shrang/worktree-evidence/ADMIN-ANALYTICS-RESILIENCE-01`. Historical retained worktrees are untouched. This follow-up changes records only.

**ADMIN-ANALYTICS-RESILIENCE-01 (2026-09-15):** Owner-authorized bounded Gate 9 correction for the reproduced five-second timeout. Request timeout is now 15 seconds; connection timeout remains two seconds, authentication/redirect handling unchanged. Fresh aggregate cache remains 300 seconds, separately for project and 7/30-day period. Complete validated results are retained without a time-based expiry in the existing cache; failed live queries use this last success with an Admin-only delayed-refresh notice and last-success UTC timestamp. Failed/partial refreshes never overwrite the saved result. HTTP rejections and invalid query responses also fall back to previously validated data; invalid configuration remains refused. No raw error logging/output. Cache eviction, loss or unavailability can still leave no usable fallback. With no usable success, the safe unavailable message remains. Analytics failures remain contained; refresh still runs synchronously with bounded per-request waits, not a new background job. Queries, metrics/events, credentials, other Admin pages and business flows unchanged. **25 focused AdminAnalytics tests /226 assertions PASS on reconnection**, including an actual six-second loopback HTTP response, both periods, exact metrics, fallback beyond 24 hours/recovery, partial-response preservation, HTTP failure fallback/config refusal and secret-free output/logs. Mandatory isolated SQLite :memory: barrier retained; no real payment/provider calls or migrations. PHP formatting and diff checks pass. Resumed from uncommitted tested candidate and prepared documentation at the same baseline; preserved partial work and corrected the unrequested 24-hour expiry and failure exclusions to match the resumed owner instruction. Initial resumed test invocation lacked a synthetic application key; rerun with a process-only synthetic key passed. Prior diagnostic note is folded into this package, with no separate diagnostic commit. Private worktree `/home/shrang/worktrees/analytics-resilience`, branch `analytics-resilience`, start `7bf1b8a5fe015b0015dd20a656b7bf2b366af347`, purpose this package only; shrang:shrang/0700, protected through deployment verification. Existing backup/recovery protection unchanged; code rollback is the prior commit plus view/PHP freshness refresh. Deployment evidence follows.

**ADMIN-ANALYTICS-DIAG-01 (2026-09-15, read-only; HEAD `7bf1b8a5fe015b0015dd20a656b7bf2b366af347`):** Owner reports the unavailable message. Cached Laravel runtime configuration confirms the personal key is present, project matches 609911 and host matches the approved US application host; no secrets printed. One real query through the existing `AdminAnalyticsService::dashboard(7)` failed at its unchanged five-second total timeout, with no HTTP status or response data. A process-local array cache avoided production cache writes and forced a fresh query; a one-request guard prevented additional remote queries. The initial sandbox DNS denial was excluded from production diagnosis. Separate unauthenticated host connectivity succeeded with HTTP302 in approximately 0.045 seconds, including DNS/TCP/TLS. Authentication acceptance and query/API errors remain unconfirmed because the authenticated request returned no response before timeout. Sixteen application log files contained no matching Analytics/PostHog failure entries; the service deliberately catches failures without logging. Comparison from the previously working `b658c6b` through current HEAD proves query logic, configuration, authentication and cache code unchanged; polish changed only the view and documentation. Classification: EXISTS BUT CURRENTLY UNAVAILABLE; reproduced immediate cause is timeout, underlying delay and permanent remedy not yet established. No code/key/config/service changes, deployment or database writes. Further longer-deadline diagnosis would be needed before selecting a permanent fix; owner requested STOP before fixes.

**ANALYTICS-READABILITY-01 (2026-09-15):** Owner confirms Admin Analytics works with real data. Analytics-only spacing, consistent summary cards, readable table columns with narrow-screen horizontal scrolling, and list/funnel spacing polished. All wording, data, PostHog queries/configuration/cache, navigation and other pages unchanged. 24 focused tests /216 assertions and 8 Chromium layouts (7/30 days × 1440/768/390/320px) PASS; exact displayed values compared with baseline. Deployed as `0cdae905b3d76873478cccd41cf78736415cd902`; LIVE authenticated 7/30-day views and home HTTP200, secret checks PASS. Only views/PHP freshness refreshed; no migration or PostHog/config/navigation change. Private layout worktree retired cleanly after evidence preservation. STOP.

Readable index only; exact package scope and evidence remain in Git and registers. Dates below follow Git commit dates except explicitly dated register/owner events.

| Date | Item | Status | Commit / evidence |
|---|---|---|---|
| 2026-08-23–27 | Durable media migration/repairs and bounded stale cleanup | DONE / PROTECTED | `05924a8`, `a4bba12`, `2429f86`, `4912d18`, `f109015` |
| 2026-08-26 | Simplified pronunciation workflow / staging retirement | DONE / PROTECTED | `403876a`, `8568610` |
| 2026-08-29–31 | Backup/PITR, verification, Admin-3/4 and governance reconciliation | DONE / PROTECTED | `bccae2d`, `f46c182`, `32981a2`, `1e32a78` |
| 2026-09-01–02 | Diagnostic prevention, refunds/disputes and Admin finance/package snapshots | DONE / OWNER ACCEPTED | `e0c294f`, `97d9663`, `6584182` |
| 2026-09-02 | Moderation and final Admin acceptance | DONE / OWNER ACCEPTED | `c0c27ce`, `fc88a44` |
| 2026-09-02/03 | Bounded final-QA record and historical Reel reconciliation | Evidence PROTECTED; global readiness later superseded | `3072f60`; September 3 register entry |
| 2026-09-03–05 | Create/Studio feedback and credit dialog; governance preservation | Implemented / PROTECTED | `2e3b7a5`, `c64c053`, `9cece45`, `6b1dbad` |
| 2026-09-05 | Login/Google throttling, email-change verification and neutral reset | DONE / PROTECTED | `2e542dd`, `580ed58`, `9dcb9a7`, `999bcf6` |
| 2026-09-07–08 | Google legacy proof, title fallback and worktree policy | DONE / accepted where recorded | `3d99105`, `9202c5f`, `53f523d`, `f63c5b5` |
| 2026-09-08–09 | Upload/runtime/security and recoverable account deletion through final mail | DONE / OWNER ACCEPTED | `5d5508e`, `f8b0ca4`, `0db5ade`, `ed5ea3d` |
| 2026-09-09 | Provider exposure schema/tracking introduced | Tracking retained; monetary guard later superseded | `040b8a6`, `068e22b` |
| 2026-09-09 | Local provider monetary limits removed under owner policy | DONE / DEPLOYED / PROTECTED | `7757793`, `7d1f5a4` |
| 2026-09-10 | Accidental duplicate paid generation submission protection | DEPLOYED / TECHNICALLY VERIFIED | `51a40e5`, `3a7a163` |
| 2026-09-10 | Future proven-abandoned generation resolution | DEPLOYED / TECHNICALLY VERIFIED | `05e217f`, `ad75b11` |
| 2026-09-10 | Stability-to-Gemini label correction | DONE / DEPLOYED | `6b7b11b`, `37041b9` |
| 2026-09-10 | Duplicate Dashboard route removed | DONE / DEPLOYED | `496b6a4`, `ff33839` |
| 2026-09-10 | Obsolete Retry assertion corrected | DONE; no application deployment | `fdf1909`, `a9f2d72` |
| 2026-09-10 | Historical internal public/storage link corrected | DONE; ignored link, no media move | `e6e231d` |
| 2026-09-10 | Owner alerts implemented and deployment verified | DONE / DEPLOYED | `9f9d2bc`, `048b403`, `2196d31` |
| 2026-09-10 | One safe alert sent; owner confirms receipt | RECEIVED; safe-test details preserved from interrupted draft | Prior session at `2196d31` as recorded in draft; receipt reaffirmed by current owner instruction |
| 2026-09-10 | Purchase-route read-only review and current-main confirmation | COMPLETE / no payment work | Current source at `2196d31`; owner defers legacy retirement |
| 2026-09-10 | Permanent Master Record and current owner decisions adopted | DOCUMENTATION ONLY | This file's introducing commit; product evidence through `2196d31` |
| 2026-09-11 | Safe Developer API Lyria failure diagnostics | DEPLOYED / 28 tests, 283 assertions PASS | G3-LYRIA-DIAG-01; subsequently committed `dcde7dc` |
| 2026-09-14–15 | Private Admin Notes | DEPLOYED / 29 tests, 273 assertions and 12 Chromium checks PASS; migration once, LIVE menu/page verified | ADMIN-NOTES-01; application `e37c682`; deployment record in this follow-up |
| 2026-09-15 | Admin Analytics | LIVE /44 focused tests,358 assertions PASS; real queries/rendering 7/30 days PASS; secret scan PASS | ADMIN-ANALYTICS-01, `b658c6b` |
| 2026-09-15 | PostHog server product events | DEPLOYED /34 isolated tests,234 assertions PASS; worker adopted; real safe server event accepted | POSTHOG-SERVER-01, `59c856a` |
| 2026-09-15 | PostHog web analytics | DEPLOYED / exact rebuild and prior focused checks PASS; real pageview accepted; Web Analytics/replay working and dashboard activity OWNER-CONFIRMED | POSTHOG-WEB-01, app `19df2e5` |

## 18. How this file must be maintained

### BEFORE EVERY SHRANG JOB

1. Read this Master Record.
2. Compare its **Verified through Git commit** with current HEAD.
3. If current HEAD is newer, inspect the commits since the recorded commit before deciding current status. If histories diverge or HEAD is older, investigate rather than assuming chronology from a supplied hash. Record-only commits still need inspection for changed decisions/status.
4. Never create work from an old OPEN entry alone. Recommendations are not requirements unless owner approved.

### AFTER EVERY SHRANG JOB

If the job changes functionality, status, provider/model, database/schema, infrastructure, owner decision, or current/later/dropped status, update this Master Record in the **SAME completion package**.

Update the relevant section, current status, latest evidence/commit, recent development history, and **Verified through Git commit**. Distinguish implementation, deployment, observed behavior and owner acceptance. Preserve important historical evidence; remove stale claims from current sections or explicitly move them to historical/superseded context. Do not create another replacement master file.

For a record-only commit, identify the exact reviewed input HEAD and make clear that the recording commit changes documentation/decisions only. Its own hash is obtained from Git after commit; a file cannot contain its own final commit hash. A subsequent substantive package must reconcile from the last recorded evidence HEAD, including this record's changes.

If a job truly does not change any current Shrang fact, its final report must say:

> Master Record update not required because current product status did not change.

### Verification limits and protected scope

The separately referenced full reconciliation/Word plan were not located; the existing reconciled draft was preserved. Prior session-only access-log sampling and safe-test transport/cooldown details were not independently reverified on resumption. Fresh LIVE schema parity, a new provider-mode query, all-file media inventory, external provider quotas/prices and continuous host health were not checked here. Dated deployment/schema/provider evidence is identified above. These limitations are not newly authorized work. Owner alert receipt and newly stated owner policies are explicitly owner evidence, not fabricated older commits.

This creation package changes documentation only: this record, AGENTS reading/maintenance rules, the governance entrypoint and short notices on the two obvious old status authorities. No application code, migration/schema/data, user/credit/payment/job/media/provider/service/server configuration changes; no deployment, tests or external provider calls; no historical evidence deleted.
