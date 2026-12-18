# Shrang · Phase 2B owner review

**Isolated candidate · December 17, 2026 · deployment requires a separate decision**

The customer can see what the next song costs, choose an affordable duration, or open Checkout and come back to the draft. Neither a payment return nor a duration choice starts generation. Phase 2A stays closed. Current live application revision a9f4ce0ac38d027e52b7aedeacbbcc2ebd644ea0.

## Why this change

The accepted [baseline](../phase-2a/REPORT.md) counts 449 successful song jobs out of 519 and two buyers during December 5–16 UTC. Jobs and buyers have different denominators. Among 321 December 10–16 registrations with 24 hours of observation, 198 made a song (61.7%), 71 had multiple successes, 33 opened Checkout (10.3%) and zero bought within that day. This narrower cohort cannot establish an exact 12-day conversion rate. Around four in five measured sessions were mobile. The [audit](../phase-1/AUDIT.md) showed deep pricing placement, a passive Create balance and an offer based on the cheapest length.

**Hypothesis.** More visible choices and a reliable return may help customers complete a purchase. Neither price resistance, music dissatisfaction, missing payment methods nor a particular reason for abandonment is established. Expired unpaid sessions are incomplete Checkouts. They do not establish a card decline. Compare equally mature cohorts after release, using the most recent 10–12 days and reporting consent coverage separately.

## Customer journey

1. **Homepage.** Pricing sits under the existing primary and secondary actions. One tap scrolls to the existing package section. The same player keeps playing. No popup, forced purchase or change to registration.
2. **Create.** The balance opens the credit packs. The new Buy credits link sits beside a quote for the selected length. The quote uses spendable credits, including the effect of reservations, and the existing price source. With four credits and a three-minute choice at ten, the customer needs six more. No cheaper song is affordable. At six, a 30-second song fits. At eight, both 30 and 60 seconds fit. At ten, the three-minute choice leaves zero. Choosing a shorter length changes the selection only. Existing final price revalidation and generation submission protections remain. Legacy Create gains a purchase link and the shortfall in its existing dialog.
3. **Checkout.** Public packages retain package selection through authentication. Member packages retain their displayed localized prices, currency, location rules and existing provider handoff. The application describes cards and eligible Apple Pay or Google Pay options in USD. The hosted page determines actual availability. Its wallet display, authorization, rejection reasons, provider timing and actual customer completion were not tested. No provider setup or payment logic changed.
4. **Return.** The current tab stores the editor state per account. Create origin and the selected pack travel through a short-lived return marker. Cancel keeps a visible return link and allows a new attempt. A pending order keeps polling. Automatic return requires the existing signed-in account's paid order and matching pack. A fresh Create render picks up the new balance. Saving includes the current step, language, lyrics and edits, style, voice, length, occasion, direction, title, writer state and background settings. The existing pronunciation pipeline and stored corrections remain untouched. There is no new pronunciation preparation or paid call. If storage fails on departure, the purchase opens separately to retain the editor. Closing the tab, storage eviction and switching devices have no recovery guarantee.
5. **Results.** The owner sees the remaining spendable balance and a duration-specific current quote in Studio and on successful progress. Studio uses the existing audio length resolver. Progress uses the recorded request duration. Missing or unsupported length falls back to a labeled 30-second option. An affordable choice opens a fresh creation for that language and length. A purchase opens separately. Existing version, playback, download and sharing controls retain their eligibility and behavior.
6. **Free examples.** The 14-credit allowance remains temporary pending Phase 4. Each row below starts with a fresh 14. The application recalculates using current prices.

| Independent choice | Cost | Left |
|---|---:|---:|
| One 60-second song | 8 | 6 |
| One 30-second song plus one 60-second song | 6 + 8 | 0 |
| One 3-minute song where available | 10 | 4 |
| Two background tracks | 2 × 6 | 2 |

No 16-credit change, residual-credit spending prompt, balance adjustment, model, pronunciation, generation price, refund or Stripe configuration change.

## Measurement and safeguards

The existing Google measurement consent decision controls new events. The only custom field is surface, restricted to home, create, result or pricing. No lyrics, prompt, URL, customer identifier, amount, card or media data is added to the event payload.

| Event | Scope |
|---|---|
| invite_visible | First intersection per tagged link per page |
| invite_selected | Click on an instrumented invitation or Create balance |
| credit_shortfall | Transition to an unaffordable selection or legacy warning |
| checkout_started | Accepted browser form submission, grouped by surface |
| checkout_cancelled | Cancellation return following a recorded start |
| purchase_return | Confirmed local paid return following a recorded start |

Checkout outcomes consume a single tab marker within 24 hours. Starts measure intent. Returning without a marker, losing consent, blocking scripts, delayed navigation or missing referrer can lose events or reduce source precision. Guest sign-in can lose the original surface. No GTM publishing or external receipt was tested. Keep existing purchase attribution and financial records authoritative. Phase 2C remains separate.

A browser submission lock and atomic cache claim per account and rendered attempt block rapid repeats. The claim lasts a day. Older clients without the new field remain compatible. New forms in other tabs and independently started purchases have separate identifiers. Check shared atomic cache availability before release. No claim of distributed concurrency testing is made.

## Verification

Single temporary detached, disposable, unprotected build at /home/shrang/worktrees/growth-2b based on the revision above. Application tests used the isolated barrier, in-memory SQLite, fake AI and payment transport, null logging and synthetic data. No production tests, deployment, transaction or live check. The browser intercepted all off-origin requests.

* [Focused checks](CHECKS.txt) cover 225 tests and 5,324 assertions across pricing, Create, Studio, payments, credits, header balances, measurement and Pashto. A supplemental Studio, shared-interaction and Dari pronunciation run passed 42 tests and 390 assertions. The separate conversion browser run passed with five PHP assertions and 62 browser PASS entries. The initial pricing template error was corrected and the affected suite rerun.
* Chromium at 390 × 844 and 1440 × 900 checked Home, Create, Studio and Pricing in en, ps, fa, fa-ir, ur, ar, hi, de, es, fr, pt, ja and ko. Checks include direction, horizontal overflow and missing conversion keys. English and Pashto were visually sampled. Native-language editorial review and physical-device checks remain outstanding.
* Both sizes covered 0, 1, 2, 4, 6, 8, 10, 14, 16, 50 and 100 credits across three durations. The four English/Pashto journeys each canceled once and confirmed once. Stored draft comparisons matched across eight returns, including edited direction, selected voice and lyrics. Mock balances refreshed from 4 to 104 once per paid flow. Every attempt was double-submitted and reposted. Eight orders resulted, four paid, despite repeated delivery. No generation was triggered by return. The cancellation fixtures remain unpaid. Separate consent checks verified visible/selected events when granted and suppression when denied. No browser errors.
* [Full core smoke PASS list](SMOKE.txt) records 104 PASS lines and 3,604 PHP assertions. Coverage includes guest authentication and package resume, pricing and reservation protection, fake Checkout, generation, playback, download, share privacy and pronunciation. Screenshots in the private package include 16 matched before/after pairs and 12 extra return and example views. Sample prices, names and clips are synthetic. A plain color video is the test fixture.

## Diff review

Gate 2, customer credit packages and Checkout accessibility. This work addresses the hosted Checkout surface within G2-01 and does not close either the entire payment-flow review or a technical Gate.

The application patch covers 27 files, 591 inserted and 21 replaced or removed lines. Every replaced block is accounted for below.

* Home pricing section opener gains the anchor. Legacy balance markup gains the link. V2 balance span becomes a link and the existing dialog line gains shortfall and affordable choices.
* Create purchase handler signature, storage exception branch and previous single-link listener expand to cover entry points and storage fallback.
* Credits replaces the legacy-only resume condition and removes cancellation's deletion of the draft marker. The reel marker still clears on cancel.
* Studio replaces the fixed 30-second cost, conditional destination and link opener with the current quote, duration and player-preserving purchase link.
* The package submit handler replaces its original Create-only test and origin lookup with contextual origin and retry handling.
* Free examples replace the two inline quotient definitions, list opener and two old item rows with dynamic alternatives and balances. Included cover and Studio benefits remain.
* Other changes are additive. No existing user step or unrelated code was deleted. The prior December 9 Studio register entry stays intact.

## Release only after owner approval

1. Verify HEAD, relevant dirty paths, candidate SHA-256 and clean applicability. Rebuild in one approved isolated copy and rerun the focused checks, conversion browser harness and unchanged scripts/smoke.sh. Stop on drift, failures, unexpected policies or unavailable shared cache. Save a private manifest and byte-for-byte backup of every affected live file and record new paths.
2. Publish only the approved application files together through the existing controlled release procedure. Keep mirrored Create scripts synchronized. No migration, worker code, service, provider, pricing, Stripe, queue or scheduler change. Refresh affected compiled views using the normal release process. Preserve unrelated local changes.
3. As the application user run php artisan shrang:live-check. Record public, member and Admin counts and every failure. Any incomplete or failed check blocks closure. Inspect the live guest pricing jump and uninterrupted playback, member quote, RTL and LTR examples, permitted packages, draft return link and owner-only result actions without submitting a payment or generation. Verify the deployed asset revisions and monitor duplicate attempts, errors, consent and stale quotes.
4. On incorrect cost, lost draft, duplicate order, privacy issue or regression, halt release. Restore only the verified prior files, remove only newly added paths whose checksums still match, refresh views, and repeat live-check and affected screens. Preserve existing orders, ledger, balances, webhook configuration and evidence. Escalate any unexpected financial state without replaying, refunding or adjusting credits.

Private evidence directory /home/shrang/worktree-evidence/growth-2b. Candidate file candidate.patch, SHA-256 86352f70ca3cb1a8f11d2bffe5f206f6b52646966a2a57877077d2b99a991dad. Records are separate from the application patch. No deployment authorization is implied.
