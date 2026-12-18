# Phase 2C · Targeted recovery corrections
December 17, 2026 · Product Growth Plan v1.1 · Gate 2 · Owner review pending

## Decision requested
Inspect the recovery actions and credit explanations before accepting this revision. The first Phase 2C candidate is the visual baseline. Neither candidate is deployed. No homepage, Admin reporting, payment, pricing, music model, musical prompt, analytics transport or queue policy change was made in this revision.

## What to inspect
* Safety4 shows a safety explanation followed by Review lyrics and music description. A refusal without a specific safety reason keeps separate guidance. Recognized works retain the existing Edit my words and optional writing paths. No rewriting starts automatically.
* Timeout4 and unconfirmed outcomes put Go to My Clips first. It is an ordinary link. Editing a valid draft remains available. No direct paid retry appears. An unknown result without a hold record has no no-charge claim.
* Retry14 shows a confirmed temporary failure with 14 credits available. The one-minute example costs eight. Try again explicitly starts another generation. Its normal price check, submission guard and reservation still apply.
* With four spendable credits the same eight-credit request needs four more. A new purchase link opens pricing separately and the original failure remains available. The six-credit example offers the affordable 30-second choice. Selecting that link opens duration review with the original 60-second choice unchanged. Customers must choose any different length themselves. Existing length warnings and validation continue to apply.
* Invalid input points to Review settings. Studio4 places draft editing before creating another song or deleting the clip. Studio timeout prioritizes checking My Clips. The failure actions now precede the stage history on Progress. Long labels wrap.
* A no-deduction statement requires positive recorded reservations all released or expired, no matching debit and no recorded positive charge. Held credits retain their existing hold explanation. An uncertain external result and a verified local release can coexist. No claim is made about provider costs.

## Evidence
Select any image in index.html to see the original browser capture. The 128 pairs cover four states in all 13 languages at both widths, plus six additional cases in English and Pashto at each width. There are 256 full pages, 128 supplemental scrolled mobile views and four affordable-duration examples. These are browser screenshots from synthetic fixtures. Header and bottom navigation can cross controls in static full-page captures. The scrolled views show the reachable controls.

The independent browser checks in BROWSER.txt followed My Clips, Studio recovery and the six-credit duration link in English and Pashto at both widths without a customer write request. The reopened draft retained synthetic Pashto text, female voice and the original selection. Separate tests check replay input equality, edit ownership, stale draft protection, duplicate submissions and the original Pashto preparation pipeline. The earlier manual correction and Checkout draft evidence is retained. No new live Checkout or paid generation was attempted.

454 focused isolated tests passed with 8,837 assertions. Coverage includes Phase 2A adjustment handling, Phase 2B purchasing and credit protections, analytics consent, generation, media and replay. See SMOKE.txt for the complete mandatory PASS list. Counts overlap. Early isolated runs caught a Studio template compilation error, outdated safety and billing copy expectations and a test fixture retaining a previous diagnostic. These were corrected before final verification.

The original 48 rows are preserved in MATRIX.csv. Earlier evidence references refer to the original Phase 2C review. Four partial items remain for hosted Checkout visibility, failed-payment coverage, browser deduplication and abandonment intent. Three unverified items remain for commercial outcomes, genuine operational conditions and owner acceptance with live verification. The December 5–16 reference and December 26 and 30 assessment dates are unchanged.

## Retry safety and cross-feature assessment
Confirmed rate limits kept safe automatic handling for song, background music and cover fixtures. Ambiguous 503 responses did not schedule another provider attempt. The additional background music test expects one provider invocation per case and checks retained versus released reservations and zero debits. Pre-dispatch storage tests exercise all four job types including reels. Core smoke exercises reel creation, playback, sharing and downloads. Reels do not make the same music generation call. A failed secondary operation must not remove ready audio. Existing successful playback and cover evidence remains applicable.

Controls use the spendable balance at status rendering time. A separately opened pricing page cannot establish payment success. A stale page may need refreshing after a balance change. Final server-side validation remains authoritative. Older records missing valid settings may lack a safe edit route or a duration-specific quote. There is no general guarantee about external provider behavior after an interrupted request. Browser checks exercise Chromium, not every device, and language coverage does not constitute independent linguistic certification.

## Replacement inventory
The targeted delta changes 24 files with 253 additions and 21 removed lines. The combined private candidate changes 40 files with 803 additions and 45 removed lines. No files were removed. The earlier Phase 2C report retains the base change inventory.
* The fixed step-two edit destination now permits an explicit duration-review entry. Existing edits still start at step two.
* The song-only Studio edit lookup is replaced by owner-checked audio recovery eligibility. Released credit wording now also checks the charged amount. The status payload includes localized recovery data and restricts direct retry visibility.
* The progress script replaces recognized-work-only history positioning and generic edit visibility with failure-specific control selection. The existing edit link permits wrapping. Studio replaces the generic suggestion, secondary edit and primary unrelated creation with contextual actions. Create and Delete remain.
* Tests replace the old generic safety and retry assumptions, the ambiguous terminal retry suggestion and two returned-credit expectations. The status test now checks the confirmed safety wording. Added tests protect the charge and retry boundaries.

## Controlled release and rollback after separate approval
Reconfirm application revision 9baa4ce44bc13b56aca5600125755d649557e660, private combined patch digest and clean applicability. Do not stack the two candidates. Verify the backup and scoped reverse patch. Keep the independent owner download service, live verifier, original evidence and unrelated files. Complete the required isolated checks. Publish the approved application, public generation-progress script, views and language files together. Verify the changed public script is readable and the versioned asset is served. Refresh compiled views through the established process and restart both workers gracefully for the combined package. Confirm new active PIDs. No migration, financial replay or Stripe configuration change is needed.

Run php artisan shrang:live-check as the application user for Public, Member and Admin. Check safe failure states, billing messages, consent and reporting, queues and unaffected media. Do not initiate paid operations. Record the UTC release time and require production verification before closure. If a critical regression appears, preserve evidence, isolate uncertain jobs and restore only the backed-up changed files including the matching script. Refresh the views and workers, repeat live checks and never reverse ledger entries or replay jobs as part of rollback.

Combined candidate SHA-256 822e962291bd82181b666f1284dcd03be2da09b899d486a226cfb3e150c563f8

## Evidence retention
[Owner package](https://shrang.com/owner-reviews/phase-2c-recovery) · expires December 24, 2026 at 23:59 UTC. Guest 302, member 403, owner private attachment 200 with matching digest, subsequent guest 302. ZIP SHA-256 282863ce5e3e2fe7e6c6d567a0c274f213a64d7bd5f4a88559406cc3ebf4b6a0. Offline browser decoded 388 images.

[Updated matrix](RECOVERY-MATRIX.csv) · [Smoke](RECOVERY-SMOKE.txt) · [Browser](RECOVERY-BROWSER.txt) · [Original Phase 2C report](REPORT.md)
Private evidence and combined candidate under /home/shrang/worktree-evidence/growth-2cr. One isolated detached worktree growth-2cr based on 9baa4ce for targeted recovery corrections only. Prior Phase 2C material and unrelated work remain protected.
