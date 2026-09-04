# Provider Registry

## 2026-09-04 — v3.0 provider/use-case reconciliation

This governance-only reconciliation performed no provider call, LIVE runtime/settings inspection, database read, or model/configuration change. Existing historical entries below remain preserved. Unproven runtime facts are explicitly UNKNOWN / NEEDS EVIDENCE / OPEN.

| Use case / engine | Provider / model or mode | Current evidence classification | Cost | Quota / capacity / concurrency | Approval / maturity | Required next evidence |
|---|---|---|---|---|---|---|
| Create Song | Historical Lyria entry: `lyria-3-pro-preview`; actual current runtime selection not inspected | EXISTS / use-case path protected; operational controls OPEN | UNKNOWN / NEEDS EVIDENCE; historical usage can be Not recorded | UNKNOWN / NEEDS EVIDENCE / OPEN | Historical preview/compatibility evidence exists; current approval and maturity NEED EVIDENCE | Verify exact current model/mode, endpoint/location, cost, limits, 429 behavior, retention, and owner approval without provider calls unless separately authorized. |
| Bed Music | Runtime provider/model/mode not proven in this package | EXISTS / delivered flow protected; registry detail INCOMPLETE | UNKNOWN / NEEDS EVIDENCE | UNKNOWN / NEEDS EVIDENCE / OPEN | UNKNOWN / NEEDS EVIDENCE | Establish provider/model/mode variants, approval, cost, quota, capacity, concurrency, and safe metadata. |
| Regeneration | Runtime provider/model/mode and whether variants differ from initial generation not proven | EXISTS / Studio correction flow protected; registry detail INCOMPLETE | UNKNOWN / NEEDS EVIDENCE | UNKNOWN / NEEDS EVIDENCE / OPEN | UNKNOWN / NEEDS EVIDENCE | Map every supported regeneration type/mode to its provider, billing, idempotency, cost, limits, and approval. |
| Cover | Historical Google Gemini 3.1 Flash Image entry; actual current runtime selection not inspected | EXISTS / historical provider path protected; operational controls OPEN | UNKNOWN / NEEDS EVIDENCE | UNKNOWN / NEEDS EVIDENCE / OPEN | Historical entry needs current maturity/approval proof | Verify current model variants/modes, endpoint/location, cost, quota/capacity, 429, retention, and approval. |
| Reel | Governed processing engine appears to include FFmpeg in repository history; exact current mode/runtime mapping not inspected | EXISTS / use-case path protected; registry detail INCOMPLETE | External provider cost may be not applicable; compute cost UNKNOWN / NEEDS EVIDENCE | Processing capacity/concurrency UNKNOWN / OPEN | Internal-engine policy/approval NEEDS EVIDENCE | Record mode variants, compute/capacity limits, failure/timeout behavior, RTL shaping engine, retention, and operational approval. |
| Cross-provider fallback / alternate modes | Not proven enabled | PENDING OWNER DECISION / OPEN | UNKNOWN | UNKNOWN | NOT APPROVED by this entry | Do not enable or infer fallback. Reconcile only through a separately authorized Gate 2/8 package. |

Required provider coverage includes Song, Bed, regeneration, Cover, Reel, every active model/mode variant, governed processing engines, cost/estimate metadata, quota, capacity, concurrency, endpoint/location, maturity, use-case approval, safe failure metadata, retention, retry/idempotency, and fallback policy. Unknown values must never be rendered as zero or healthy.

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
