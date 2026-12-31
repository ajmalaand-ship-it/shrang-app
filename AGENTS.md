# AGENTS.md — Shrang Laravel Development Rules
## December 31, 2026 · Accepted Studio requests

Never change the request text of an owner-accepted Studio function without the owner’s explicit approval. This includes instrument spelling and language, punctuation, timing and preservation instructions. Do not refresh the exact request tests to accommodate unapproved changes.

## December 30, 2026 · Protected Studio styles

Ajmal requires explicit approval before changing Qawwali, Sitar and Mangay, New music or Classical Ghazal. Preserve their music text, instruments, recordings and selection, structures, generation methods and singing instructions for every supported length. Owner dictionary corrections must still reach each style. Studio preview work grants no permission to change these recipes. Keep the existing public experience unchanged.

## SEO LOCKED · December 19, 2026

December 28 owner amendment for OpenAI Ads. Preserve oppref, oppcref, oaiq_test_session_id and oaiq_test_pixel_id during public query cleanup alongside the existing ad IDs. Keep canonical URLs and all other cleanup rules unchanged.

December 23 owner amendment for Pashto style pages only. Keep /ps/styles/slow-ghazal for ورو غزل. Keep /ps/styles/ghazal and /ps/styles/tappa for the surviving styles and use /ps/styles/soft-pop. Redirect retired addresses directly to a surviving guide with HTTP 301. List only current pages in the sitemap. All other SEO locks stand.

Stop and ask Ajmal before any change that breaks these rules. Do not update the lock fixtures to accommodate a regression. Run the isolated InterfaceLanguagesTest SEO checks for changes to public routing, metadata, indexing, languages, styles, navigation or visibility. Include Admin/UserSongsTest for visibility changes and the tests matching `seo_lock|crawl_directives|public_cleanup|legacy_returns|menu_switch|normalized_lyrics|oldest_showcase|same_lyrics_use|public_admin_and_test|public_recording_metadata|sitemap_lists|indexnow_only`.

- Preserve all existing URLs and the exact public robots.txt in tests/Fixtures/seo-robots.txt. Keep /lang/ crawlable with noindex and real internal returns only. Switch languages directly. Keep 909b871 query cleanup with a 301 for junk and preserve q, page, type, sort, lang, language, mode, output, email, campaign, gclid, gbraid, wbraid, fbclid and utm_*. Known word-digits/code-digits spam paths and remote.xhtml return 410. Other missing pages stay 404.
- Login, registration, passwords and verification remain noindex. Private recordings stay unavailable with 404 and noindex. Public duplicates with published lyrics point to the kept recording by canonical alone. Never add noindex for duplication. Style pages show up to six kept recordings with distinct normalized lyrics in the matching language and style. Prefer current Showcase, then oldest with ID as tiebreaker. Members may explicitly publish generated songs with lyrics after email verification. Old recordings stay private unless their owners publish them. A stale public flag or pin alone never authorizes an ordinary song. Guests, background music and uploads remain private. No owner name or email on public players. Withdrawing a song or a takedown immediately removes public access, media, sitemap entries and listings. Unhide keeps it private until the owner republishes. Homepage and Showcase remain internal and curated. Keep one canonical under the song language across all interface aliases.
- Index and list on Discover only completed, active public songs with verified owners, available primary audio, at least 20 Unicode letters or digits in published lyrics, no pending or in-review reports, and no indexing or moderation block. Use the same kept recordings for the sitemap. A report alone never hides playback. Otherwise eligible duplicates use only the kept canonical. Other publicly playable recordings receive noindex and stay out of the sitemap. Turning off Users can publish songs hides the choice and makes public song pages noindex without altering visibility. Public songs never expire automatically.
- Every indexable public page has unique localized title and description, self canonical, reciprocal hreflang and x-default. Only link equivalent styles across enabled languages. Keep the Create catalog, guide content, examples, three visible FAQ answers and FAQPage markup in sync.
- Only indexable language homes, pricing, public help, about, terms, privacy, support, discover, populated style indexes and guides, and kept public songs with published lyrics belong in the sitemap.

## Owner-approved Ghazal lock · December 18, 2026

Ghazal Slow + Fast (ps, fa_af, fa, ur) is owner-approved and LOCKED: prompt text, section labels, couplet selection (matla + first couplets + maqta), vocal alaap opening, two instrumental breaks, Admin limits (Slow 3, Fast 4). Do not change any of it, directly or as a side effect, without the owner's explicit approval in the prompt.

For every change to song building, include this lock in focused tests in the isolated build copy before deployment. Run `SHRANG_TEST_ENVIRONMENT=isolated DB_CONNECTION=sqlite DB_DATABASE=:memory: php vendor/bin/phpunit tests/Feature/StableMusicPromptBaselineTest.php --filter owner_approved_ghazal_payload_lock`. A mismatch blocks deployment. Do not refresh `tests/Fixtures/approved-ghazal-180.json` without explicit owner approval. The general music baseline update flag must never rewrite this fixture.

## Admin Lyria 4 Pashto Ghazal lock · December 27, 2026
With or without a recording, preserve couplet selection, order, repeats, breaks, music text and duration. Change only at the owner’s explicit request.
Run the isolated MusicLibraryTest filter `owner_approved_admin_four_ghazal_payload_lock` for every song-building change. A mismatch blocks release.

## Owner-approved Tappa lock · December 19, 2026

Folk Tappa and Modern Tappa are LOCKED. Preserve plain section labels, title-line skipping in the singing copy, adjacent short/long pairs, no refrain, the connected-phrase flow sentence, and each style's solo, duet and choir wording. Preserve Folk timing, rotating middle call and no-repeat instructions. Under the December 20 owner decision, Modern Tappa uses free contemporary arrangement, the same rotating three-minute middle call and switch as Folk Tappa, no prescribed breaks, and the selected voice. Approved live Admin settings are 180 seconds Folk 7 and Modern 8, 60 seconds 3, 30 seconds 1, shared middle call on. The unsaved Folk fallback remains 6. Changes require explicit owner approval, including indirect changes.

For every song-building change also run `SHRANG_TEST_ENVIRONMENT=isolated DB_CONNECTION=sqlite DB_DATABASE=:memory: php vendor/bin/phpunit tests/Feature/StableMusicPromptBaselineTest.php --filter owner_approved_tappa_payload_lock` in the isolated build before deployment. A mismatch blocks deployment. Never refresh `tests/Fixtures/approved-tappa-180.json` without explicit owner approval. The general baseline update flag must never rewrite it.

## Owner deployment rules · December 18, 2026

1. Small changes such as prompt text, an Admin page, one style or copy require focused tests for the affected code and behavior. After they pass, deploy the authorized change and run `php artisan shrang:live-check --quick`. Skip core smoke and the full suite.
2. Bigger changes involving payments, credits, signup or login, database migrations or the generation pipeline require focused tests and `scripts/smoke.sh`. After both pass, deploy the authorized change and run the full `php artisan shrang:live-check`. Use this rule if a change spans both categories.
3. At session end, run the full isolated suite and then the full live check. Resolve failures before the owner pushes. Never push on the owner’s behalf.
4. Leave unrelated uncommitted files alone and continue without asking. Preserve existing edits, make private rollback copies and review the complete task diff. Keep all tests isolated with `SHRANG_TEST_ENVIRONMENT=isolated` and SQLite `:memory:`. Never test against a live database. Run live checks as the application user in the live checkout and verify the affected outcome. A failed or incomplete required check blocks readiness.
5. Ajmal listens to musical changes through normal Shrang use after deployment. No separate listening package, documented listening or extra approval round is required before deployment. Keep all other safety rules, including explicit approval for paid calls and generation.

## Permanent owner rule · Pronunciation stewardship · December 17, 2026

Pronunciation improvement is an ongoing Admin-managed process. Use the existing Admin controls for individual readings. Focus development on systemic defects and protect deliberate owner corrections.

## Permanent owner rule · Shared multilingual development · December 17, 2026

Shrang is one shared application with 13 localized interfaces. Verify shared functionality once in English. Avoid duplicating identical functional tests for each language. Perform targeted checks where translation, fonts, right-to-left layout or actual behavior differs. Preserve required release checks. Musical pronunciation and cultural directions remain language-specific. Improve existing systems before replacing or duplicating them.

Develop each feature once in the shared Shrang application. Use English as the primary development interface and canonical source for translations. Implement improvements in shared components and application logic so they reach every supported interface automatically through the existing Laravel localization system.

Use translation keys for customer-facing text. Supply accurate translations for every new or changed term in all supported languages, following the approved word lists. Keep the interface language independent of the song language. Use a language-specific implementation only when a genuine requirement cannot be met through shared behavior and localization. Keep any exception limited to that requirement.

## Permanent owner rule · December 17, 2026

Improve existing systems before building replacements or parallel systems. Reuse working functionality, controls, evidence and safeguards wherever practical. When replacement or duplication is necessary, document the specific gap and how existing behavior will be protected.

This repository is the active Shrang Laravel application.

## Permanent current record — read first

Before planning or changing Shrang, read `docs/SHRANG_MASTER_RECORD.md` and compare its verified commit with current HEAD. Inspect newer commits before deciding status.

- Do not reopen DONE work without a new owner-reported problem or verified regression.
- Do not use an old OPEN row alone to create work; later evidence wins over stale status.
- Recommendations are not requirements unless owner approved.
- Update the Master Record in the same completion package whenever current Shrang truth changes, including owner decisions and current/later/dropped status.
- If no current fact changes, report: "Master Record update not required because current product status did not change."

All assistants, Codex sessions, Claude sessions, and manual development must follow the repository governance indexed at:

`docs/GOVERNANCE_INDEX.md`

## Required reading before work

Before selecting or performing work, read:

1. `docs/SHRANG_MASTER_RECORD.md`
2. `docs/GOVERNANCE_INDEX.md`
3. `docs/SHRANG_DEVELOPMENT_CONSTITUTION_V3_1.md` and `docs/SHRANG_DEVELOPMENT_CONSTITUTION.md` for supporting governance and incident/safety history
4. For Admin work, `docs/SHRANG_ADMIN_IMPROVEMENT_SUB_CONSTITUTION.md`
5. The newest applicable entries in `docs/registers/`
6. The current task prompt from Ajmal
7. The relevant files for the specific task

Historical WordPress Shrang documents are context only. They do not override the current Laravel repo.

`docs/SHRANG_DEVELOPMENT_CONSTITUTION_V3_DRAFT.md` is retained owner-supplied draft/audit input. It is not canonical and must not override the adopted v3.1 Constitution.

`docs/SHRANG_DEVELOPMENT_CONSTITUTION_V3.md` is the historical v3.0 predecessor. `docs/SHRANG_DEVELOPMENT_CONSTITUTION_V3_1_DRAFT.md` is retained owner input, not canonical. Admin Improvement remains subordinate and COMPLETE / OWNER ACCEPTED / DONE / PROTECTED.

The Master Record, current owner decisions and newer verified LIVE/Git evidence control current project status. Supporting Constitutions/registers must not override newer facts or create work from stale OPEN labels.

Product work follows the v3.1 Gate order, one Gate/package at a time. Do not jump Gates except for the Constitution's emergency conditions. A Product Gate closes only when every requirement is evidenced DONE / PROTECTED or explicitly OWNER-AMENDED; package completion and POSTPONED status do not close a Gate.

The centralized test-safety barrier must remain enforced: tests require `SHRANG_TEST_ENVIRONMENT=isolated` and SQLite `:memory:`; MySQL and `shrang_staging` are denied. Never clear production config cache as a testing shortcut.

## Current product status language

Do not call Shrang “beta” unless Ajmal explicitly asks for historical context.

Use:

“active/finalizing product”

## Copy style
Use the [Pashto word list](docs/PASHTO_WORD_LIST.md) for all Pashto copy, including emails, Help and Admin. Owner-approved terms include اکاونټ، اکاونټونه، سیټینګونه، خوندي کول، شریکول، لټون، ولټوئ، ټولنیزې رسنۍ، وېبپاڼه، کورپاڼه، تڼۍ، تڼیو، لوګو، واټرمارک and تازه. Quote button names as in پر «سندره جوړه کړئ» کلیک وکړئ.
Use the [Urdu word list](docs/URDU_WORD_LIST.md) for Urdu interface copy.
Use the [Dari word list](docs/DARI_WORD_LIST.md) for Dari interface copy.
Use the [Arabic word list](docs/ARABIC_WORD_LIST.md) for Arabic interface copy.
Use the [Hindi word list](docs/HINDI_WORD_LIST.md) for Hindi interface copy.
Use the [Spanish word list](docs/SPANISH_WORD_LIST.md) for Spanish interface copy.
Use the [Portuguese word list](docs/PORTUGUESE_WORD_LIST.md) for Portuguese interface copy.
Use the [French word list](docs/FRENCH_WORD_LIST.md) for French interface copy.
Use the [German word list](docs/GERMAN_WORD_LIST.md) for German interface copy.
Use the [Japanese word list](docs/JAPANESE_WORD_LIST.md) for Japanese interface copy.
Use the [Korean word list](docs/KOREAN_WORD_LIST.md) for Korean interface copy.

Write the product name in the language's own script. Use شرنګ in Pashto, شرنگ in Urdu and Dari/Farsi, شرنغ in Arabic, and श्रंग in Hindi. Keep Shrang on English pages. On the Pashto, Urdu, Dari, Arabic and Hindi homepages, the search title includes the local name followed by “(Shrang)” once. Keep shrang.com, email addresses, and the reel watermark “Made with shrang.com” in English letters. Preserve the logo artwork.

Every new function or wording change must also update the language files and, when needed, the help articles.

- Shrang is for creators everywhere and in every supported language.
- Use plain, warm American English, short sentences, and “you.” Use sentence case for buttons and headings, digits for numbers, and no exclamation marks, including in the Welcome email subject.
- Use “song” for music with singing and “background music” for instrumental music. Use “cover” and “Upload a cover.” Use “reel” for Shrang output and “video” for a user's upload.
- Use “Studio,” “My Clips,” “Create a song,” “Continue with Google” for the sign-in button, “Google sign-in” in text, “credits,” “Write for me,” and “Try again.”
- Use the localized product name or the equivalent of “the music AI” for AI services. Name AI providers only in the Privacy Policy. Google account sign-in uses its own label.
- Put user-facing copy in translation keys with English values in resources/lang/en.
- Text changes must keep the existing page design. Compare before/after screenshots.

## Permanent owner acceptance rules · December 17, 2026

These requirements apply to every development package, including Admin work. Automated success alone cannot establish product acceptance. Before approval, deployment or a completion claim, provide a review record that covers every item below.

1. Map every original requirement to the actual delivered result, evidence, status, gaps and any proposed correction. Explain any inapplicable check.
2. Examine the actual deliverables and functionally verify realistic customer journeys, including failure and recovery.
3. Visually inspect interface changes using actual before and after screens in relevant roles, languages, directions, states and device sizes.
4. Ajmal evaluates music during normal use after deployment. Automated results do not establish musical quality.
5. Cover affected regressions in focused tests. Include core smoke for bigger changes. Assess cross-feature effects.
6. Inspect the complete diff. Account for every replaced or removed block and verify that no unauthorized change or removal of useful functionality occurred.
7. Disclose limitations, unverified conditions, failures and residual risks. Keep unresolved requirements open until evidenced or explicitly amended by the owner.
8. Record Ajmal’s authorization for the specific deployment. Musical changes need no additional approval round. A test pass, review request or earlier approval for another revision cannot authorize release.
9. After an authorized deployment, verify production, including mandatory live checks and the affected customer outcomes. Record results and failures before final closure. Do not label a candidate complete or close a package on isolated evidence.

Existing safety, Gate, approval, rollback and live verification requirements remain in force. A review does not authorize fixes or release.

## Owner-requested downloads · December 28, 2026

At the start of every task, delete everything left inside `public/temp/` if it exists. Keep cleanup inside that folder and never follow symlinks. Never add `public/temp/` or its contents to Git.

When the owner asks for a report or file to download, save the download only in `public/temp/`. Create the folder if needed. Use a hard-to-guess filename with at least 32 cryptographically random characters. Never include passwords, keys, tokens, other credentials or user data. Do not link the file from any page or the sitemap. Verify the download and reply with only the clickable HTTPS link on shrang.com. When the owner says “downloaded”, delete the file immediately.

This rule takes precedence over the review delivery instructions below for explicitly requested downloads. Keep underlying review evidence private.

## Permanent owner requirement for review delivery · December 17, 2026

Provide a simple clickable HTTPS download link on shrang.com for every review package. Use authorized, expiring access. Keep evidence outside all public directories. Never include private customer data, credentials, source code or operational secrets in owner-facing downloads. Reuse existing secure delivery infrastructure when suitable. Obtain separate owner authorization before creating new production infrastructure. Verify the authorized download, file integrity and access controls before reporting a working link. If unavailable, disclose the gap and keep the archive private. An alternate handoff does not satisfy the domain requirement.

## Core smoke and diff review

For bigger changes, run `scripts/smoke.sh` before deployment and include its PASS list. For every change, preserve unrelated code, review the diff for unexpected deletions and list removed blocks in the report.

The smoke command must retain isolated SQLite :memory:, fake provider/payment transport, separate/null test logging and zero production data changes. A failed smoke item blocks a ready claim.

## Mandatory post-deployment live check

After deployment, run the quick or full live check specified above in the live checkout as the application user. Include the public, member and Admin counts and every failure in the task report. A failed or incomplete run blocks a ready claim. This GET-only check supplements isolated tests. After deployment, also prove the change itself is visible live in the affected role, language and page state. An HTTP success or redirect alone is insufficient. Include the observed result and relevant content checks in the report. Never expose session data, private content or full response bodies. Use only sanitized evidence.

## Work rules

- Follow [Stripe payment methods and approval rules](docs/operations/stripe-payment-methods.md). Get owner approval before changing any Stripe setting, including re-enabling Klarna, Affirm or Cash App Pay. Use the current live Stripe configuration for payment method reports. Old Checkout sessions are historical evidence only.

- Never remove, skip or replace an existing user-facing step or function (sign-up, login, verification, payment, sharing, playback, etc.) unless the owner explicitly asks. If something looks redundant, STOP and ask first.
- Work one task at a time.
- Do not mix unrelated changes.
- `resources/css/backups/` is a known, owner-approved local backup exclusion (also in `.git/info/exclude`); never touch it or treat it as unrelated dirty work requiring confirmation.
- Do not use `git add .`.
- When the owner confirms a step works (e.g. "confirmed", "works", "OK"), immediately commit that step yourself by explicit paths only (never `git add .`), update the Master Record, apply the deployment rules above, and report the commit hash + PASS count — no separate commit request needed. Never push; the owner pushes to GitHub at the end of each session.
- Do not commit an unconfirmed step unless Ajmal explicitly authorizes it.
- Do not print secrets, `.env` values, API keys, tokens, private keys, webhook secrets, credential paths, provider response bodies, prompts, full lyrics, or base64 media.
- Do not run AI generation, payment actions, migrations, destructive commands, queue jobs, or database writes unless explicitly approved.
- Do not repeat existing features as “new.” Classify work as:
  - EXISTS — keep/test/protect
  - EXISTS BUT BROKEN/RISKY — fix
  - EXISTS BUT INCOMPLETE — complete
  - MISSING — add
  - POSTPONE — later

## Priority order

Shrang development prioritizes:

1. security
2. payments and credits
3. queue/job reliability
4. media privacy and storage lifecycle
5. cost/provider/quota control
6. admin control and moderation
7. core user flow completion
8. Pashto/Dari/Farsi/RTL quality
9. tests and deployment readiness
10. design polish only when it blocks usability

## Stop conditions

Stop and ask Ajmal if:

- task edits unexpectedly modify files outside the authorized scope
- the task touches payment, credits, security, privacy, or data deletion unexpectedly
- secrets might be exposed
- a command may mutate production data
- assumptions conflict with current code
- a task cannot be mapped to the Constitution gates

## Known local files — do not ask, do not touch

Keep these owner-approved local files outside task diffs and commits. Leave them untouched and continue.

- `.claude/settings.local.json`
- The existing protected local environment backup

## Permanent Shrang worktree policy — TMP-CAPACITY-01

- No new Shrang Git worktree may be created under `/tmp`. Use `/home/shrang/worktrees/<package-id>` (private root, shrang:shrang, 0700).
- Record each worktree's purpose, branch, starting commit, and protection state in the package evidence.
- After successful merge/deployment/package closure, preserve needed evidence privately under `/home/shrang/worktree-evidence`, then use proper `git worktree remove <exact-path>`.
- Never force-remove a dirty worktree or treat age alone as proof of disposability. Inspect ignored/untracked evidence and active-process references before retirement; stop for unknown or potentially credential-bearing items.
- Retained historical worktrees and the G1-02 candidate remain protected until separately released. Exact retained paths are recorded in the 2026-09-07 TMP-CAPACITY-01 Operations entry and `/etc/tmpfiles.d/shrang-protect.conf`.
- Keep OS automatic cleanup enabled; preserve the global 10-day `/tmp` rule. No blanket deletion, competing tmpwatch cron, or aggressive worktree aging policy.
- Capacity recovery/worktree policy is protected. The later deployed owner-alert system covers important high-disk conditions; consult the Master Record for its scope and remaining limits. This policy does not authorize deployment or a new monitoring project.

## One temporary build copy

"Work only in /home/shrang/laravel-app" includes the temporary copy in /home/shrang/worktrees/.

For every change, build and test in one temporary copy outside the live folder. When tests pass, move the change into `/home/shrang/laravel-app`, preserve required evidence, then delete the temporary copy and remove its worktree if registered. Keep only the newest smoke evidence folder. After a task, keep only the newest evidence folder in /home/shrang/worktree-evidence/; delete older ones. Preserve backups of removed features, user files, logs and environment files. Never leave test debris in Shrang folders. Keep the existing worktree protections and leave `.claude/`, environment files, and backups untouched.

Core smoke checks the exact approved Lyria lyrics and prompts. Update the fixture only after the owner approves the output change. In the isolated build copy run `SHRANG_UPDATE_MUSIC_PROMPT_BASELINE=1 php vendor/bin/phpunit tests/Feature/StableMusicPromptBaselineTest.php`, review the fixture diff, then rerun the test without the update flag.

## Generation worker deployment

- Build and test job, service and provider changes outside the live checkout. Publish the complete verified package together. Never leave generation code half-edited on production.
- After any deployed change to jobs, services or providers, restart both Shrang queue workers gracefully and verify that both are active on new PIDs.

## Full tests and push

As shrang, clone main with real history using `git clone --no-hardlinks --single-branch -b main` under the private worktrees directory. Overlay the working diff and reviewed untracked source, install the matching dependencies and include built assets. Keep live environment files, caches and customer data out.

Use a clean environment with a random throwaway APP_KEY, localhost URL, test addresses, fake transports, APP_ENV=testing, SHRANG_TEST_ENVIRONMENT=isolated, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, MAIL_MAILER=array and LOG_CHANNEL=null. Append a private directory containing a memory_limit=2G ini file to PHP_INI_SCAN_DIR (keep the default scan path). Verify child PHP sees 2G. Run `php -d memory_limit=2G vendor/bin/phpunit` once to completion.

Ajmal normally pushes. Only with explicit authorization for that session, verify the existing GitHub SSH login and origin. Use root’s existing GitHub SSH key only for the push with the verified remote URL as the destination and the explicit refspec `refs/heads/main:refs/heads/main`. Never force or push other branches. Compare GitHub main with local main and refresh origin/main as shrang. Check file ownership.
