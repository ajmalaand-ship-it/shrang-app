# Provider Registry

Date: 2026-08-17
Source of truth: `/home/shrang/laravel-app`

This register records only evidence available from completed commits and current task context. Endpoint, location, price, and approval details are not inferred.

| Provider / model | Use case | Commits | Gate | Classification | Evidence | Validation | Closure status | Open controls / next action |
|---|---|---|---|---|---|---|---|---|
| Google Gemini — Gemini 3.1 Flash Image | Cover image generation | `9fef988`, `0e5879e` | Gates 2, 5, 9 | EXISTS BUT BROKEN/RISKY — fix; metadata EXISTS BUT INCOMPLETE — complete | Cover job/provider/config migration and provider metadata persistence | Commit evidence verified; historical runtime test details not captured here | CLOSED for provider/job migration and metadata path | OPEN: confirm maturity/approval, endpoint/location, quota/capacity, 429 handling, cost accounting, retry/fallback policy, and safe metadata retention |
| Google Lyria — `lyria-3-pro-preview` | Create Song | Current hardening commit | Gates 1, 2, 5, 9 | EXISTS BUT BROKEN/RISKY — scoped hardening completed | Gemini Developer API `generateContent` v1beta; historical HTTP-success/no-candidate responses contained `PROHIBITED_CONTENT` or `OTHER`; copyright filtering is distinct; Lyria 3.5 was absent from authenticated Developer and Vertex discovery | Prompt/provider/lifecycle tests: 14 passed, 81 assertions; controlled English, Pashto, and Urdu calls each returned one candidate and ffprobe-valid MP3 audio | CLOSED for prompt isolation, block classification, and audio validation; provider filtering remains external | Keep Lyria 3 Pro active; do not retry policy blocks blindly; monitor `promptFeedback` categories; revisit 3.5 only when an official model ID is exposed |

## Required provider fields still to establish

- Provider/model maturity: GA, preview, or experimental.
- Endpoint/location and data-processing implications.
- Quota/capacity status and alert thresholds.
- Actual or safely estimated cost accounting.
- Retry classification, idempotency, and fallback policy.
- Ajmal approval status for any preview/experimental use.
- Allowlisted response metadata and retention period; no provider body, prompt, lyrics, or base64 media in logs.

The Gemini migration is not evidence that these operational controls are complete.
