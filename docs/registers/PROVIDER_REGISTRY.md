# Provider Registry

## 2026-08-31 — Verification rollout provider boundary

The successful LIVE email-verification activation and this governance closure made no provider call, model/configuration change, quota/cost action, retry/fallback change, or provider-registry status change. Existing Gemini and Lyria classifications below remain authoritative and open controls remain unchanged.

Date: 2026-08-17
Source of truth: `/home/shrang/laravel-app`

This register records only evidence available from completed commits and current task context. Endpoint, location, price, and approval details are not inferred.

| Provider / model | Use case | Commits | Gate | Classification | Evidence | Validation | Closure status | Open controls / next action |
|---|---|---|---|---|---|---|---|---|
| Google Gemini — Gemini 3.1 Flash Image | Cover image generation | `9fef988`, `0e5879e` | Gates 2, 5, 9 | EXISTS BUT BROKEN/RISKY — fix; metadata EXISTS BUT INCOMPLETE — complete | Cover job/provider/config migration and provider metadata persistence | Commit evidence verified; historical runtime test details not captured here | CLOSED for provider/job migration and metadata path | OPEN: confirm maturity/approval, endpoint/location, quota/capacity, 429 handling, cost accounting, retry/fallback policy, and safe metadata retention |
| Google Lyria — `lyria-3-pro-preview` | Create Song | Current hardening and escalation-evidence commits | Gates 1, 2, 5, 7, 9 | EXISTS BUT BROKEN/RISKY — scoped hardening completed; compatibility risk OPEN | Gemini Developer API `generateContent` v1beta and Vertex AI Interactions; exact legitimate historical Pashto folk input reproducibly receives `PROHIBITED_CONTENT`/empty output before generation; ordinary Pashto and nearby controls generate; request structure, API path, script, response modalities, and factual glossaries were ruled out as complete-input solutions | Prompt/provider/lifecycle tests: 14 passed, 81 assertions; controlled English, Pashto, and Urdu calls produced ffprobe-valid MP3; sanitized delta tests isolated context-sensitive historical-person/title relationships, but the exact complete input remains blocked | CLOSED for prompt isolation, block classification, and audio validation; OPEN for Lyria Pashto false-positive compatibility | Stop request-wording experiments; preserve sanitized response IDs; open a Google engineering/support false-positive case without repository-stored lyrics, prompts, credentials, identities, or provider bodies |

## Required provider fields still to establish

- Provider/model maturity: GA, preview, or experimental.
- Endpoint/location and data-processing implications.
- Quota/capacity status and alert thresholds.
- Actual or safely estimated cost accounting.
- Retry classification, idempotency, and fallback policy.
- Ajmal approval status for any preview/experimental use.
- Allowlisted response metadata and retention period; no provider body, prompt, lyrics, or base64 media in logs.

The Gemini migration is not evidence that these operational controls are complete.
