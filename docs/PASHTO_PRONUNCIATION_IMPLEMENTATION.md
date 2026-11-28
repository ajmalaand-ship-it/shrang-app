# Pashto pronunciation implementation — acceptance candidate

SHRANG — PASHTO PRONUNCIATION IMPLEMENTATION
2026-11-28 UTC | MUSIC-QUALITY-01 | Owner acceptance candidate, NOT DEPLOYED

Outcome
The existing Original / Automatic / Manual Pashto Singing Version workflow is
extended, not replaced. Automatic preparation is an explicit Prepare for review
action. Generation accepts only the reviewed Automatic text for the exact original
and current preparation evidence. Users can choose Original or edit the separate
Singing Version. Typing, changing styles or running a music worker never silently
invokes preparation. Successful preparations are reused; manual corrections are
never automatically rebuilt. This is a technical implementation candidate, not
proof that arbitrary poems will all be pronounced correctly.

Final research decisions
Retain the existing Lyria3.5-backed integration and every configured model/alias.
Refined Method C is the strongest owner-accepted experimental preparation baseline.
ACE-Step1.5 and MiniMax3.0 are CLOSED / OWNER REJECTED. All four alternatives were
Bad/completely unacceptable, worse than unsuccessful Lyria; MiniMax30.041/22.256s
also failed>=60s. Suno and all other engines POSTPONED INDEFINITELY; no further
alternative-provider research. Earlier evaluations remain dated evidence. Latest
unchanged Lyria reference: Good / Native Pashto / vocals within2s Yes / فرعون wrong.

Exact research recovery and generalization
Byte-identical baseline remains at:
/home/shrang/experiments/pashto-pronunciation-baseline-20261128/baseline/
It includes the full3705-character successful prompt, English musical/native-accent/
context instructions, original poem, separate prepared text, all five aligned
adaptations, exact request/result and65.437s reference. Prompt SHA256:
67b438eef3e0899c1702f070c4837eace4f42a044dde68f8f1589ad68c4f88c2
Prepared lyrics SHA256:
f606b2b32afa0bb60657e8ad6f447cdff11ba6895faed39481f20dd44aab14c6
Recording SHA256:
248a676a80f153c4c5ce491b3c995dac2c532d5b8f4e681f10e5574ea1cb6a64

The runtime template generalizes complete-poem/context/proper-name analysis,
native sound distinctions, dialect caution, minimal Pashto spelling/diacritics,
line/rhythm/lexical conservation and uncertainty handling. It does not transplant
the tested poem, names, five local spellings, male voice or folk arrangement into
every song. The exact historical prompt and new reusable runtime instructions are
separate artifacts; prior whole-song listening cannot establish per-edit causality.

Architecture and data flow
1. PreservePashtoLyrics captures only lyric fields on the three relevant POST
   paths before global trimming. Controllers restore them only for Pashto Song or
   the Pashto preview, then validate the complete untrimmed values. Non-Pashto and
   background-music processing remain on their previous paths. The original is
   never normalized or replaced with the prepared representation.
2. Existing authenticated preview endpoint now calls PashtoPreparationService.
   It uses the existing Gemini text model/transport/configured credentials, not
   the music-provider binding. No new account, SDK, model installation or dependency.
   If configured lyrics provider is incompatible or the key absent, fail gracefully
   without switching. No production credential/configuration was inspected/changed.
3. English-only preparation instructions ask for contextual understanding of the
   COMPLETE poem and a JSON list of indexed original/replacement words with English
   reasons. Approved, active, general-dialect, provider-applicable and unambiguous
   dictionary entries are contextual suggestions. Draft/inactive/conflicting rules
   are excluded. Existing dictionary rows/approval/admin controls are untouched.
4. The server validates every source index and exact word, forbids duplicate edits,
   Latin output/new words, consonant substitution, excessive expansion and edits to
   unresolved فرعون. Only conservative vowel spellings/diacritics are accepted.
   Applying aligned edits preserves original word order, punctuation, whitespace,
   half-spaces and line breaks. A prepared version remains a reviewable proposal;
   these structural checks cannot prove semantic or acoustic correctness.
5. HMAC cache identity includes user, exact original, effective dictionary evidence,
   runtime instruction contents/version, lyrics-provider identity, endpoint and
   existing text-model alias. Music style/voice are independent musical settings,
   not reasons to re-prepare unchanged pronunciation. Results encrypted for24h;
   per-identity90s lock and pre-send1h no-repeat marker,20 actual new preparations/
   user/hour, existing endpoint auth/verification and20 requests/hour throttle.
   Cache/lock/guard failure stops before transport; missing/expired/stale reviews
   stop before song claim/reservation. No HTTP retries;4096 output-token bound.
   A timeout/malformed/refused result retains the marker for1h. No silent original
   fallback: the user can explicitly choose Original or Manual. Cache eviction or
   expiry can permit a later explicit fresh request; this is not perpetual billing
   idempotency. No local monetary cap is invented; existing provider quota/spending
   policy remains authoritative. Usage metadata uses existing tracking, no lyrics
   or response bodies; actual monetary cost stays unknown unless supplied.
6. Create and Studio share the same preparation interaction. A busy button blocks
   overlapping clicks; stale source, changed manual text/mode/language or input
   revisions invalidate an in-flight response. Replacing an existing draft requires
   an explicit Replace current Singing Version checkbox. Edits select Manual.
   Automatic submission requires the exact reviewed cache value; submitted text is
   frozen into the job. Music workers make NO preparation requests and do not
   reapply dictionary replacements. Current-song credit/payment mechanisms remain.
7. Pashto request_metadata privately retains selected original and Singing Version
   before queue dispatch, and the worker retains them with source/provider hashes.
   Studio restores the latest submitted draft, including failed attempts. Canonical
   clip lyrics stay separate and only follow existing explicit edit/regenerate
   success semantics. Historical Automatic text is offered as retained Manual text
   for reuse without a new AI call; Original can always be selected explicitly.
8. Pashto-only music guidance requests authentic native Afghan delivery, clear
   prominent vocals, first-line entry around2s, faithfulness, native sound contrasts,
   no translation/English additions and respect for manual spellings. Existing
   style, voice, duration and model settings control the music; no universal folk
   style or male voice is imposed. Bed prompts and other-language prompts unchanged.

Verification
315 isolated PHP tests /2900 assertions PASS, plus6 Chromium layouts PASS:
Create and Studio at1440/390/320px. Coverage includes original/manual preservation,
contextual edit alignment/rejection, dictionary governance, reviewed Automatic and
stale/no-review refusal before credit reservation, failed-attempt recovery,
regeneration reuse/Original override, final worker payload selection, preparation
failure/no-repeat behavior, held lock, unavailable guard, rate/provider/key denial,
non-Pashto transport/preparation, Lyria configuration, billing/duplicate lifecycle,
private lyrics and central test safety. All provider responses mocked; live calls0.
One older privacy fixture lacked financial tables for Studio's existing balance
lookup; its balance dependency is mocked only in that isolated privacy test.

Browser: actual rendered pages, mocked fetch only, review/edit/replacement, duplicate
button prevention, in-flight edit protection, failures/stale submit, RTL/control
bounds and no JS errors. Existing installed headless-shell/single-page workaround
used; no browser installation. Studio at320px has20px whole-page overflow from the
existing hero action row: exact unchanged-HEAD baseline also340px. New controls fit
320px and introduce no overflow regression. No unrelated design/CSS fix made.
Earlier harness failures (hidden native selector, collapsed Studio accordion and
headless context close) corrected in the harness; final browser checks pass.

All tests use mandatory SHRANG_TEST_ENVIRONMENT=isolated, SQLite :memory:, approved
nonexistent APP_CONFIG_CACHE path and synthetic process-only APP_KEY. No LIVE DB,
Laravel production boot, queue dispatch, provider call or application test shortcut.
Full application suite was not claimed; focused protected-area checks are recorded.
Detailed results: FINAL-TESTS.json, browser-results.json, screenshots, source hashes,
changed-file inventory and Preservation-Validation.json in this experiment directory.

Changed files
See Changed-Files.json. Core: PashtoPreparationService; PreservePashtoLyrics;
PronunciationService; preview/Create/Studio controllers; GenerateSongJob; the new
English preparation template and shared view script; Create/Studio views;
Pashto-specific PromptService branch; additive Gemini text method/optional JSON
configuration; preview route throttle/verification and middleware registration.
Tests cover the same boundaries; Master Record/Test Evidence updated. No migration,
configuration/model/payment/credit code change, dependency or public redesign.

Acceptance limits and rollback
Ready for FINAL OWNER TECHNICAL/PRODUCTION ACCEPTANCE REVIEW; NOT DEPLOYED.
Arbitrary-poem AI preparation quality, native accent, lyric fidelity, actual onset
and provider's current live JSON behavior have not been proven by mocked responses.
The accepted audio remains the experimental reference; no new music/text-AI calls
are authorized here. فرعون remains unresolved; OPED variants are prior linguistic
research, not a verified correction. Structural validation may conservatively
reject legitimate consonant changes or very large/many edits; Manual/Original are
available. Cached failures require cooldown; browser-only behavior is not a native
phone/device listening certification. No universal pronunciation guarantee.

Candidate: /home/shrang/worktrees/pashto-pronunciation-final
Branch: pashto-pronunciation-final
Reviewed start/live HEAD: e21b633dbd1e1f8ac823848b235d66f26f89a74b
Private root shrang:shrang/0700; retained/protected, uncommitted. Dependencies reused
locally with a private hardlink tree, no install or shared dependency modification.
Prior dirty documentation/CSS backup preserved. No commit/push/deployment authorized.

Current rollback: production is unchanged, so no operational rollback is needed.
Preserve the candidate/evidence; do not discard or force-remove the dirty worktree.
If a later separately approved deployment occurs, use governance preflight/recovery,
verify text-provider readiness and private lock-capable cache without paid tests,
and ensure pre-v2 queued Pashto Automatic jobs are drained before worker adoption.
Deploy only the reviewed package and refresh affected worker/view/PHP state under
that separate approval. To roll back, restore the prior accepted application build
and its usual worker/view state; no schema rollback, dictionary rewrite or destructive
cache purge. New cache keys naturally expire; private selection metadata can remain
in existing JSON fields and must not be deleted. Preserve experimental evidence.

STOP FOR FINAL OWNER ACCEPTANCE. No next research chapter or alternative testing.


## Owner exact prompt amendment — 2026-11-28 UTC

2026-11-28 UTC — OWNER EXACT LANGUAGE/VOCAL BLOCK AMENDMENT

Implemented in the same protected Pashto candidate, not deployed. The complete
owner block is stored verbatim in resources/prompts/pashto-music-pronunciation.txt
and included only by buildSongPrompt for language=ps. Existing pronunciation/
accent/translation/rewrite paragraphs that overlapped it were removed or reconciled.
Unique Refined-C-derived guidance remains: native dialect/retroflex/clusters,
first-line vocals around2s, clear prominent voice, selected style/voice/duration,
diacritics/phonetic spellings, contextual notes and protection of manual spelling.
The existing prohibition on imitating artists/songs is retained. Missing/empty mandatory resource fails closed.

Final HTTP boundary verified using real PromptService + real LyriaProvider and
Http::fake, isolated provider-exposure ledger, synthetic credentials and placeholder
singing text. The complete literal owner block occurs exactly once in
contents[0].parts[0].text; the captured text includes the provider's unchanged
Up to1minute suffix. Exact AUDIO request payload saved in Mocked-Lyria-Payload.json,
without URL/credentials or private owner lyrics. Final-Assembled-Pashto-Prompt.txt
is an assembled verification EXAMPLE (Modern emotional/male/60s with explicit
USER-REVIEWED PASHTO SINGING VERSION placeholder), not a new poem, live request,
production setting query or full disclosure of the private reference poem.
Production uses each request's selected style/voice/lyrics/notes and configured
existing duration/model. No actual returned model was queried or invented.

315 earlier focused tests expanded to318 tests/2923 assertions, all PASS. Added
regressions assert literal block equality/once-only inclusion in the actual mocked
outbound payload, preserved settings/lyrics and no duplicate older pronunciation
instructions; all7 other-language song prompts and8 background-language prompts
match pre-amendment frozen snapshots byte-for-byte; missing resource prevents an
outbound call. Prior six browser layouts remain applicable: UI code unchanged,
not newly rerun or claimed; existing320px Studio20px overflow limitation retained.
Initial missing-resource test used an unavailable framework helper; corrected to
the actual installed application's setBasePath method. Final isolated run PASS.

Changed for this amendment: PromptService, verbatim instruction resource,
PromptServiceTest assertion, new PromptAmendmentTest and protected prompt fixture;
Master Record/Test Evidence and candidate implementation documentation updated.
No other candidate application/UI/AI/dictionary/credit/model code modified.
Earlier baseline, reports, test outputs and listening evidence remain intact.
No paid calls, real generation, live database, production source/configuration,
model/provider change, deployment, commit or push.

Current rollback remains no-op for production. Retain protected candidate/evidence.
A future separately approved deployment must include the instruction resource;
existing package preflight/drain/cache/worker/rollback requirements still apply.
Candidate technically ready for final owner acceptance review, NOT DEPLOYED.
No further alternative-provider research or next development chapter authorized.


## 2026-11-28 UTC — MUSIC-QUALITY-01 production deployment / OWNER ACCEPTED / implementation phase CLOSED

**Deployment:** accepted implementation commit `b06d808905b86f0f69f87206d92c23278cad7cbc` fast-forwarded to LIVE/main from `e21b633dbd1e1f8ac823848b235d66f26f89a74b` at05:09:50–05:09:53 UTC, approximately2.7s maintenance. All32 deployed package files matched accepted hashes. Exact verbatim owner instruction resource SHA256 `d905c6248ccf316ae744c04731d2deb426b881a1396a5c1849aa47e321492885`, unchanged. Route/view caches rebuilt as shrang; PHP8.5 FPM gracefully reloaded and previously empty PHP8.3 worker restarted (new PID443932) to adopt accepted source. No generic deploy script, global/config-cache clear, migration, dependency/model/provider/configuration/other-language/Bed/financial/account changes. Known CSS backup preserved. Owner has accepted this implementation; no further implementation acceptance pending.

**Recovery / rollback:** fresh protected checkpoint `/home/shrang/backups/current/pre_pashto_pronunciation_20261128T050628Z` contains prior application archive and independently checksum-verified database/media backup. Installed/tracked backup script matched;31-table disposable database restore and full media extraction/verification PASS, ROW PITR retained. Environment and cached-config hashes unchanged; approved dictionary/admin-settings digests unchanged before/after. Prior Git application `e21b633dbd1e1f8ac823848b235d66f26f89a74b` and exact-source recovery manifest retained. No schema change or routine database rollback required: code-only recovery to prior accepted source plus route/view/FPM/empty-worker refresh, under the same queue/drain and maintenance safeguards. Never restore the database merely to undo this feature; checkpoint is disaster recovery protection. Recovery/runbook retained privately; rollback not needed/executed.

**LIVE verification:** HTTPS home/login/Forgot Password200; guest Create/Account302; GET-only pronunciation preview405, all expected. Eight services active, maintenance absent, generation/database and Redis ai-generation/default/notifications queues empty before/after adoption. Real production Redis lock/encrypted-cache roundtrip PASS with only a unique synthetic key cleaned immediately. Authenticated deployed HTTP-kernel Create and preview and existing owner-only Pashto Studio rendered successfully within a READ ONLY database transaction, rolled back; process-local authentication/session/cache and mocked HTTP/usage tracking prevented user/session/financial/provider writes. Preview preserved original spacing/lines and unresolved فرعون, exact Manual/Automatic/Original selection, one-request reuse, stale review rejection, rate-limit no-send and failed-preparation no-repeat PASS. Selected female/Modern emotional settings and exact owner block verified in deployed prompt. No private identities/lyrics/credentials or real HTML exposed; no paid text/music call. Live credit-reserving regeneration/generation POSTs intentionally not executed:318 isolated tests/2923 assertions cover their lifecycle and final mocked Lyria payload, and exact deployed hashes prove source parity. Prior6 browser-layout checks remain applicable; no new native-phone or acoustic certification. Initial CLI-only diagnostic logger stub was incompatible with framework deprecation handling; corrected only the private verifier, then all checks PASS, no product fix or public-health failure.

**Closure / strategic roadmap / limits:** implementation phase **DEPLOYED / TECHNICALLY VERIFIED / OWNER ACCEPTED / CLOSED / PROTECTED**. Pashto pronunciation improvement remains a **PERMANENT STRATEGIC DEVELOPMENT PRIORITY**, not a new task, additional spend or new research authorization. Refined C baseline, all earlier owner evaluations/listening evidence and733 prior evidence hashes preserved. Lyria3.5-backed engine/existing configured aliases retained; ACE/MiniMax rejected; Suno/other alternatives indefinitely postponed, no further alternative research. Remaining فرعون pronunciation unresolved; arbitrary-poem semantic/acoustic quality, consistent native accent and real onset are not proven by mocked tests; conservative changes may require Manual/Original, cache expiry/eviction may require an explicit new preparation, existing320px Studio20px hero overflow unchanged. These are recorded limits, not grounds to reopen a research chapter automatically. Broader Gate7/final product acceptance unchanged.

**Evidence / worktree:** `/home/shrang/experiments/pashto-pronunciation-deployment-20261128/` stores recovery, deployment, public/live-workflow, source/config/dictionary preservation and rollback records. Accepted-source archive and recognized synthetic/cache/log evidence preserved privately under `/home/shrang/worktree-evidence/MUSIC-QUALITY-01-PASHTO/`. Exact current feature worktree audited clean, known reused vendor/89 generated ignored files inspected, no environment file or active process reference; normal `git worktree remove` completed without force. Feature branch/commit retained; historical protected worktrees untouched. STOP; no unrelated task or research.
