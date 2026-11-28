# Pashto Clip30 production package

Owner-authorized MUSIC-QUALITY-03, isolated from `744b7182c4fc66235fb6c92c297363a65f794815`. Owner evidence: T1/T2 Good (Clip30); T3 Bad (reported Lyria3.5 about60s). Pashto requested duration is capped at30 seconds for pronunciation quality; full-song Lyria3.5 sounded bad in this comparison. Earlier evidence stays preserved. Other languages are protected.

`LyriaModeResolver::song` owns the language override. PromptService and LyriaProvider consume it. No controller-specific routing, provider fallback, preparation edits or credit-policy changes. `credit_cost_song=17` currently applies equally to the existing Clip30 tariff; no duration-specific price exists. Admin settings and billing/refund/payment controls unchanged.

Both approved pronunciation block files remain byte-identical. Final payload replaces about60s with about30s and omits the Pro mode suffix only for Pashto. User style/voice/lyrics and preparation behavior are preserved.

Existing `generation_jobs.request_metadata.music_generation_attempts[]` links transport evidence to existing usage rows: requested model, reported identity or null, route, requested duration, measured FFprobe seconds or null, final dispatched prompt hash. Only allowlisted scalars retained; no raw prompt/response logs or migration. Measurements are truthful;30s target is not an exact physical30.000s output guarantee. Older records are not backfilled and unreported versions are not inferred.

276 isolated tests /2532 assertions; six browser layouts. PHP tests run with SQLite `:memory:`, safety sentinel and network namespace disabled. Shared local vendor requires explicit candidate autoload/classmap/base-path overrides; no production environment file is loaded. Synthetic encryption key only. Exact before/after Pashto and Urdu request bodies are in private package evidence; Urdu unchanged,35 non-Pashto prompt/mode snapshots and existing Bed snapshots unchanged. No paid calls.

Rollback is code-only to the previous accepted application, preserving database/media/settings/history. Use the private verified rollback runner after queue/drain and maintenance checks; rebuild views, reload PHP8.5 FPM and restart the empty existing worker. Database backup is disaster-recovery protection, not routine feature rollback. No schema rollback. Deployment commit, recovery checkpoint, live health and final rollback command are recorded in the Master Record and private package evidence after deployment.

Remaining limits: Clip outputs about30s and may omit/repeat lyric content or mispronounce words; longer poems may not fit. Model pronunciation and `فرعون` remain linguistic limitations. Preparation consistency attestation does not certify native singing. Do not crop/pad outputs or claim new acoustic acceptance from mocked tests. Permanent Pashto pronunciation improvement remains a strategic priority.

Deployment verified: `0a1b60f04f6f7ef7b696e5756750cc1a2ebac5b0`; recovery checkpoint `/home/shrang/backups/current/pre_pashto_clip30_20261128T081309Z`. Six HTTPS checks/eight services, queues empty and mocked deployed workflows PASS. Rollback ready using the private runner above;0 paid calls. Owner first test: create one Pashto song, listen for pronunciation and confirm about30s and17 credits.
