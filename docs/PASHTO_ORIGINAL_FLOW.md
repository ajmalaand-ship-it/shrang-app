# Pashto original-lyrics flow

Owner-authorized MUSIC-QUALITY-04. Free saved-payload check: both T1 takes and both T2 takes sent the exact original poem, no prepared version; music instruction bundles differ. Owner's simplification plan stands. Earlier evaluations and evidence are retained.

`AdminSettingsService::pashtoPreparationEnabled()` owns `pashto_preparation_enabled`, default false when missing. Admin Settings has a dedicated authenticated boolean control; first owner save creates the existing admin_settings row and flushes its normal key. No new table, migration, seed or production setting write is needed for default OFF. ON restores the existing preparation workflow without deployment.

OFF: Create/Audio regeneration reject use of stale preparation fields by selecting Original before validation; worker independently selects Original for old queued snapshots. Original canonical text stays untouched. The existing invisible-character regex is extracted into PashtoTextNormalizer::removeInvisibleCharacters and applied only to provider text; no new phonetic substitutions or spacing/diacritic changes. PronunciationService selection and approved language_hints notes retained. Clip30 policy, approved blocks, selected style/voice and traceability unchanged.

PashtoPreparationService and preview controller gate before identity/cache/AI operations. No preparation cache lookup/cost/call while OFF. Admin-setting/dictionary caching remains; no cache purge. Preparation instructions, edit validator, encrypted data and no-repeat markers are preserved. No generation credit/payment/provider-cost/duplicate-protection change.

Create omits preparation controls and their submit-handler script while OFF; fixed30s line remains. Studio retains old derived versions in a read-only historical disclosure; regenerations use canonical original lyrics while OFF, preserving all prior rows. ON restores prior preview/review/manual/Advanced UI and historical-selection logic. Other languages' visible flow and payloads protected.

292 isolated mocked tests/2796 assertions; six browser layouts testing both OFF/ON. Real production generation/regeneration/financial POSTs are not used for acceptance. Fresh verified DB restore/media/code recovery checkpoint and code-only rollback precede controlled deployment. Rollback restores the prior application/Automatic workflow; no database or schema rollback/old-Singing-Version deletion. Private evidence and exact deployment/rollback command are recorded in Master Record after adoption.

Limits: unchanged pronunciation instructions are not acoustic proof. Clip produces approximately30s; long poems may not fit and word/phoneme errors (including فرعون) remain possible. Owner listening is still required. Permanent Pashto quality priority remains; no unrelated engine/research task authorized.

Deployment verified: `68730ff00784d1e001539340b89530dfe07f52e6`. Recovery checkpoint `/home/shrang/backups/current/pre_pashto_original_20261128T083545Z`. Production default OFF, authenticated Create/Studio/Admin, disabled preview, final original Clip30 payload and process-local ON restore PASS;0 paid calls. Rollback runner retained privately.
