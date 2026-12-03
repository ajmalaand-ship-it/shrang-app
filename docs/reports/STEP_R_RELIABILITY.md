# Step R generation reliability

This Gate 3 reliability package covers Song, Cover, Lyrics writing, Reel and Bed Music. The Step R worktree is a detached candidate at `333b678628130d990522a3d08518518d9064d3f7` under the private Shrang worktree root. It incorporates the existing uncommitted Studio and AI-failure work. Retain it and its evidence until the owner accepts the package. No Gate closure is claimed.

The previous job’s own `TemporaryWorkspace::close()` called `File::deleteDirectory()` after that job finished. The PHP process had already cached that directory for `php://temp`, causing the next large Cover or Lyria response to fail at Guzzle PSR-7 `Stream.php:257`. The hourly helper did not cause the reproduced failure. PHP uses a stable spill root, and child processes receive a fresh workspace for each attempt. The application cleanup checks the workspace lease during selection and again at unlink. Per-job teardown holds its lease through cleanup.

## Original Step R catalog

The current owner-review wording and retry flags are displayed in Admin → Generation → Error messages. The table below records the original Step R package.

The application checks the reservation and debit evidence before saying credits were released. Included cover and lyrics writing have no charge. When the billing evidence is incomplete, the application directs the user to their credit activity. The table lists presentation codes. Older stored aliases such as `prohibited_content`, `recitation_copyright`, `rate_limited` and `storage_failure` resolve to these descriptions.

| First failing path | Code | User reason and action | Admin reason |
| --- | --- | --- | --- |
| Google safety, prohibited content, blocklist or recitation in Song, Bed, Cover, Lyrics or Reel timing | `provider_rejected` | The AI service blocked this content. Edit the input and try again. | Provider content filter rejected the request. |
| Provider declined without a clear safety reason | `provider_blocked_other` | The AI service declined the request. Try changing the input. | Provider declined without a specific content reason. |
| Provider 429, resource exhaustion or capacity limit | `provider_rate_limited` | The AI service is busy. Wait a moment and try again. | Rate or capacity limit reached. |
| HTTP 5xx | `provider_500` | The AI service had a temporary problem. Please try again. | Provider server error. |
| Connection or transport failure | `provider_network` | The connection to the AI service was interrupted. Please try again. | Provider connection failed. |
| Provider, subprocess or worker deadline | `timeout` | Generation took too long. Please try again. | Generation or provider request timed out. |
| Provider unavailable without a verified transient subtype, including prior Lyria errors | `provider_unavailable` | The AI service is temporarily unavailable. Please try again later. | AI service unavailable. |
| Credentials unreadable, token missing, or provider returns 401/403 | `provider_credentials_unavailable` | The AI service is temporarily unavailable. Please try again later. | Provider credentials or authentication failed. |
| Song or Bed response has no audio, invalid encoding, or unusable audio | `no_audio` | The AI service returned no playable audio. Please try again. | Provider returned no valid audio. |
| Cover has no image, malformed bytes, or invalid dimensions | `no_image` | The AI service returned no usable cover. Please try again. | Provider returned no valid image. |
| Lyrics missing, truncated, invalid or wrong language/script | `invalid_lyrics` | The AI service returned no usable lyrics. Edit your idea and try again. | Empty lyrics or output validation failure. |
| Lyrics feature, language provider or model unavailable | `lyrics_disabled` | Lyrics writing is unavailable for this request. Enter your own lyrics. | Feature or configuration unavailable. |
| Another request owns the lyrics-writing lock | `lyrics_busy` | Lyrics are already being written. Wait for that request to finish. | Existing request holds the account lock. |
| Temp space exhausted, workspace missing, spill/write/publish verification failed | `storage_error` | We could not save the result. Please try again. | Temporary or durable storage error. |
| Required Reel source audio or artwork missing | `missing_media` | Check the Reel’s audio and required media, then try again. | Generated Reel source media missing. |
| Invalid submission or selected Reel template needs lyrics | `invalid_input` | Check the required input and try again. | Input validation failed. |
| FFmpeg failed or Reel output was too small or invalid | `render_failed` | We could not create a playable reel. Please try again. | Renderer failed or produced invalid media. |
| Gemini/MMS returned no usable timings | `alignment_failed` | We could not match the words to the audio. Try again or choose a reel without timed lyrics. | Lyric timing produced no usable alignment. |
| Dispatch failed, stale job was reconciled, or worker exited before finishing | `queue_failed` | We could not start or finish generation. Please try again. | Queue could not dispatch, retain or finish the job. |
| Insufficient balance at admission | `billing_insufficient_credits` | Check your balance before trying again. | Insufficient credits. |
| Reservation or charge evidence is inconsistent or unavailable | `billing_reservation_error` | Check your credit activity before trying again. | Credit reservation could not be verified. |
| Unexpected exception or historical row with no reliable cause | `unexpected_error` | A temporary problem on our side. Please try again. | Unexpected generation error. Inspect safe exception class and source where recorded. |

Queue retries use 15 and 45 seconds for typed transient errors. A low-space preflight keeps its 180-second initial delay, with a longer second delay and no provider call. Laravel hard worker timeouts recover through the existing Redis lease. Lyria idempotency uses the original exposure identity unless a verified transient failure authorized the next numbered attempt. All attempts share the original user reservation. Synchronous Lyrics writing divides its configured request budget across up to three attempts. Its existing single output-validation retry remains.

Replacing a failed included cover uses the existing idempotent free recovery endpoint. Studio shows Shrang artwork when there is no cover. Song billing and completion remain independent of the cover job.

Owner monitoring uses the existing recipient and observer cadence. It bundles at least three real errors in 15 minutes or a first-seen error code. The monitor reports counts, available credit evidence and allowlisted technical details. Content-filter rejections are excluded from the new signal.

## Worker unit updates

Both existing services already use `--max-jobs=500`. The supplied drop-ins retain the current queues, tries, timeouts and sleep values and add `--max-time=3600` and a stable private PHP spill directory. The owner installed the drop-ins. Both running processes were verified with the job and time limits. The unchanged Laravel scheduler continues its existing lease-aware temporary cleanup.

## Diff review

Replaced the former queue failure branches and temporary-capacity exhaustion branch with typed retry and terminal handling. Replaced generic usage/presentation fallbacks, the two-attempt-only lyrics branch, cover fallback markup and error presentation, and the single visible credit-release flag with verified credit status. Removed the former failure-detail sanitizer from the generation diagnostic path when raw detail was replaced with fixed catalog prose. Audio, cover, lyrics, Reel and Bed Music entry points and existing recovery actions are retained.

## Verification and live activation

The candidate passed 221 focused PHP tests, 2,260 assertions and 18 cleanup tests. The four Reel cases in GenerationProgress data set 5 failed on the pre-Step R baseline as well. No paid calls were used. Publication was completed in maintenance mode with both workers stopped and the generation count idle. The initial copy was rolled back after a directory ownership failure, and the verified retry preserved original ownership. Both services are active. Live core smoke passed 66 checks and 619 PHP assertions. The exact path manifest, rollback copies and full smoke list are retained privately at `/home/shrang/experiments/step-r-release-20261203/`. No commit.
