# Shrang · Phase 2B acceptance review

**Hold for correction and independent review.** December 17, 2026. Owner acceptance, deployment and production verification are outstanding. The current candidate does not meet every original requirement. The earlier implementation report records a candidate, not final completion.

## Decision and rationale

The new homepage link improves discovery with little visual cost. The Create quote, exact shortage and direct draft return solve real usability problems. Three findings block a positive recommendation.

1. **Result after payment.** At eight credits Studio quoted a two-credit shortage for three minutes. The result purchase opened another tab. After that tab confirmed a synthetic 100-credit package, the original Studio tab still displayed eight credits and the shortage. Reload restored the three-minute action. Refresh spendable balance and offers on return to the visible tab without reloading the player. Test pending, canceled and confirmed orders.
2. **Independent attempts.** The same submitted form is protected. Two separately rendered tabs selecting the same package both reached mocked Checkout and created two pending orders. That proves the limit of form-level deduplication. It does not demonstrate a duplicate charge. Define when a second attempt is intentional. Coordinate or warn about a recent open same-account, same-package session without blocking legitimate purchases or mixing workflow contexts.
3. **Lyrics fit.** With eight credits and a long draft on step six, the new shortcut switched three minutes to 30 seconds. The fit warning became applicable but was invisible inside an inactive step. The review screen showed the new length with no visible warning there. Show the consequence beside the shortcut or take the customer to the duration step for confirmation. No generation was submitted, so actual truncation is unverified.

No candidate code was edited. This review does not authorize a correction. Recheck these cases and any affected existing behavior on a separately approved revision before seeking acceptance.

## Evidence key

The original Phase 2B request controls scope. Pass means supported within the named conditions. Partial means only some conditions are covered. Fail means an observed counterexample. Unverified means insufficient direct evidence. Review judgments about clutter are visual assessments, not customer research.

* A — saved Phase 1 audit and backlog, v1.1 and Phase 2A baseline. December 5–16 had 449 successful jobs and two buyers. The 321 accounts with 24 hours of observation were a narrower December 10–16 cohort, with 198 successful creators, 33 opening Checkout and zero purchases within 24 hours. Approximately 80% of measured sessions were mobile. These figures do not establish the reason for abandonment.
* D — static review of the exact 27-file patch against a9f4ce0ac38d027e52b7aedeacbbcc2ebd644ea0. SHA-256 86352f70ca3cb1a8f11d2bffe5f206f6b52646966a2a57877077d2b99a991dad. Forward and reverse applicability checked. See block inventory below.
* S — original SMOKE.txt, 104 PASS lines, 3,604 PHP assertions. F — saved focused 225 tests with 5,324 assertions and supplemental 42 with 390. C — CHECKS.txt and browser harness, 62 PASS entries and five PHP assertions. Counts overlap in scope and should not be summed as unique coverage.
* V — actual screenshots named home, create, studio, pricing, dialog, examples, cancel and paid. Four pairs per screen cover English and Pashto at 390 × 844 and 1440 × 900. Test packages and media are synthetic. Brown video frames are fixtures.
* R — targeted isolated browser evidence in REVIEW-CHECKS.txt. Baseline and candidate used the same fixture, with the original user path on each version. The baseline required manual navigation back to Create after cancellation. Both paths then reached a mock confirmation. Extra images long, short, eight and stale show the new edge cases.

## Original requirement matrix

| ID and requirement | Actual implementation | Evidence | Status | Shortcoming or next check |
|---|---|---|---|---|
| 1.1 Reuse recent evidence | Accepted window and mature cohort kept distinct | A | Pass | No new audit needed |
| 1.2 Improve conversion without assuming cause | More routes and contextual cost information | A, V | Unverified | No deployed cohort or measured lift. Compare equal windows later |
| 2.1 Compact mobile one-tap pricing | Hero link scrolls to existing package section | V home, C home clicks | Pass | Keep primary action dominant |
| 2.2 Keep Create and sample playback | Existing actions retained, playing media remained unpaused | D welcome, C English both widths | Pass | Other devices not directly exercised |
| 2.3 No redesign, popup or advertising | Small orange text link in existing palette | V home | Pass | Subtle desktop placement |
| 2.4 All 13 home locales | Shared link uses existing translated Pricing label | D, C layout, V home | Partial | Click checks in English and Pashto only. Verify label and target in other 11 |
| 3.1 Actionable available balance and Buy | V2 pill and purchase link. Legacy gains link | V create, D Create, C | Pass | Remove visual redundancy only after owner review |
| 3.2 Selected duration, price, sufficiency and shortage | Spendable balance compared with current price, remainder or exact gap shown | V create/dialog, C prices, S stale quote | Pass | English 4 versus 10 displays 6 required |
| 3.3 Preserve lyrics, language, style, voice, duration, occasion and settings | Per-account tab draft saved, step restored | C stored equality, V paid, D JS | Partial | Edited direction and voice exercised. Nondefault occasion, specific style, writer state and every optional setting not separately verified |
| 3.4 Preserve pronunciation preparation and manual corrections | Existing lyrics state and server pipeline retained | D, F Pashto | Partial | No round trip with a deliberately corrected Pashto draft. Add a synthetic corrected fixture |
| 3.5 Return after purchase and cancellation | Matching paid return resumes editor. Canceled return exposes link | C eight returns, R, V cancel/paid | Pass | Same account, tab and working session storage. Cross-device recovery not promised |
| 3.6 Prevent repeated Checkout sessions | Submit lock and daily account plus form-token cache claim | C repeated POST, R independent tabs | Fail | Repeated identical attempt passes. Independent tabs create separate sessions |
| 3.7 Prevent accidental duplicate generation | Return does not auto-submit. Existing busy flag and submission token remain | D JS, C, S creation | Partial | Race after browser history restoration and parallel submission not specifically tested |
| 4.1 Preserve playback, download and share | Existing controls visible, no purchase gate | S Studio, V studio | Partial | Playback and MP3 exercised. End-to-end share destination not demonstrated |
| 4.2 Another song and version where eligible | Fresh link carries language and seconds. Existing version flow retained | D another-song, R 60-second click, S regenerate | Pass | Reel fixture does not exercise every version-eligible state |
| 4.3 Same-duration cost and remaining credits | Uses resolved or requested duration and current setting | C Studio, V studio, D | Partial | Missing or unsupported duration falls back to 30 seconds. Verify metadata-poor progress and label fallback explicitly |
| 4.4 Discover affordable shorter choices | Only cheaper lengths within balance offered | C alternatives, R 60 and 30 clicks | Partial | Shorter duration can hide a lyrics-fit consequence |
| 4.5 Optional purchase without leaving completed music | Result opens a separate tab, original stays open | D, R, V eight | Partial | Simultaneous audio continuity during tab switch not measured. Stale offer on return |
| 4.6 No aggressive interruption | Inline result card and no forced Checkout | V studio/eight, D | Pass | Three equally weighted choices compete with media actions |
| 5.1 Accurate shortage and direct route | Four plus six covers a ten-credit song | V create/dialog, C | Pass | Keep the exact explanation |
| 5.2 Preserve residual credits and avoid unrelated spending | No debit for navigation, no residual-spending operation promoted | D, F credits, C | Pass | Normal paid actions retain existing prices |
| 5.3 Test all requested balances | 0, 1, 2, 4, 6, 8, 10, 14, 16, 50 and 100 at 30, 60 and 180 seconds | C both widths | Pass | Synthetic balances. A 16-credit fixture does not change registration |
| 5.4 Offer genuinely suitable alternatives | Affordable buttons set duration immediately | R long and short, D word guidance | Fail | Final-step shortcut hides active length warning. Require visible guidance before proceeding |
| 6.1 Alternative examples and remainder | Four independent rows, current allowance 14 | V examples, D free-to-start | Pass | Costs 8, 14, 10 and 12 leave 6, 0, 4 and 2 |
| 6.2 Effective pricing and eligibility | Dynamic prices and allowance | D, S pricing | Partial | Long option appears when any language supports it. Clarify language limits and verify atypical configurations |
| 6.3 No price, bonus or routing changes | Existing settings and generation code retained | D, S | Pass | Optimization remains in Phase 4 |
| 7.1 Package selection, login and signup | Guest selection resumed, members reach fake Checkout | S guest/member, V pricing | Pass | Existing signup coverage spans English, Arabic and Pashto |
| 7.2 Visible price, currency and payment options | Application shows synthetic USD prices and payment note | V pricing/cancel, S | Partial | Hosted wallet and card availability depend on provider and device |
| 7.3 Cancel and confirmed return | Paid local order check retained, safe origin and return link | C, R, V | Pass | No genuine provider interaction |
| 7.4 Credit refresh on return | Create refreshed 4 to 104. Original Studio still showed 8 after mock success | C, R stale | Fail | Refresh original result when focus returns |
| 7.5 Pending, expired and failed outcomes | Existing pending poll and expired_unpaid distinction preserved | D credits, PaymentOrder.checkoutNotCompleted | Partial | No new customer-facing comparison across delayed, expired and declined returns. Exercise fixtures |
| 7.6 Real provider behavior | No real transactions or Stripe changes | D, R | Unverified | Actual authorization, provider delivery timing and abandonment reasons unknown |
| 8.1 Keep analytics and attribution | Existing consent framework with additive events | D measurement, F | Partial | Off-origin delivery blocked. Verify attribution across guest sign-in and absent referrers |
| 8.2 Invitation displayed and selected | First intersection per tagged element, click tracking | C granted and denied home, D | Pass | Only tested invitations and local data layer |
| 8.3 Initiation from Create and results | Submitted forms classify a fixed surface | C tab marker, R result source, D | Partial | Create marker presence tested. Source accuracy on every route not proven |
| 8.4 Insufficient-credit encounter | Transition emits credit_shortfall | R one event, D | Pass | Counts encounters, not distinct customers |
| 8.5 Cancellation and success | Start marker consumed once. One confirmed return and zero on reload | C, R | Partial | Cancellation marker consumed. Direct event count and delayed or cross-tab correlation not fully tested |
| 8.6 Consent, deduplication and private data | Fixed source field, allowlisted events and consent check | D, C denied, R reload | Partial | No sensitive custom fields found. Concurrent consent changes across tabs and downstream enrichment unverified |
| 8.7 Defer broader analytics | No new attribution or financial reconciliation implementation | D | Pass | Phase 2C untouched |
| 9.1 Layout, direction and translation | 13 interfaces, both widths, overflow and key checks | C, V | Partial | English and Pashto visually reviewed. Native wording and all other language states not certified |
| 9.2 Guest, registered, free and paid paths | Guest signup, member purchase, mock credit grant and sufficient/insufficient balances | S, C, R | Pass | Physical devices remain unverified |
| 9.3 Generation, billing and Pashto regression | Existing isolated suites passed, no provider or language-pipeline edits | F, S, D | Partial | No actual listening claim. Explicit correction round trip outstanding |
| 9.4 Isolated testing and core smoke | Original unchanged candidate smoke and targeted gap probes | S, R | Pass | Original smoke reused by owner instruction |
| 10.1 Coherent candidate, report, screenshots and findings | Original patch retained and review evidence added separately | D, V, R | Pass | Independent review still required |
| 10.2 Implementation, rollback and records | Prior report includes controlled release and rollback. Governance and records updated | REPORT.md, permanent rules | Pass | Procedures only. No deployment authorized |
| 11.1 No unauthorized deployment, live mutations, paid actions or unrelated redesign | Static diff and isolated review only | D, R | Pass | No live check applies to this review |
| 11.2 Preserve working functionality | No intentional useful control removal found | D inventory, S, R | Partial | Hidden warning and stale result are cross-feature regressions |
| 11.3 Owner acceptance and live closure | Neither has occurred | Master Record | Unverified | Stop here. Approval and later production evidence required |

## Visual assessment

The pricing shortcut is the clearest improvement. Buy credits is useful in Create, but repeating the balance and purchase routes costs space. The completed-song card needs a clearer action hierarchy when several durations fit. These observations apply to the captured screens, not a measured conversion change.

| Screen | Delivered result and judgment | Recommended refinement |
|---|---|---|
| Home | Orange Pricing link sits below the two established actions. Create retains the strongest contrast. English sample and Pashto free introduction move down slightly. No purchase overlay. | Keep the modest hierarchy. Check tap targets on actual phones |
| Create | Balance appears in the site header and editor, plus a separate Buy credits link. The quote wraps across lines. At 390 px the selected three-minute card drops below the fixed navigation in the captured top-of-step view. Desktop has more room. | Consolidate redundant information and keep the selected length visible without hiding cost |
| Insufficient credits | The dialog adds the missing six-credit explanation and retains package, all packs and cancel. On mobile it is taller. At eight credits the shortcut buttons compete for attention. | Keep the shortfall near the balance and present fit guidance at the selection |
| Studio | The ten-credit price and six-credit gap explain why purchase is offered. With eight credits, Get more credits, 30 seconds and 1 minute have similar weight. Additional height pushes downloads lower. | Prioritize music, label shorter actions explicitly and refresh after return |
| Pricing | Package prices and primary buttons remain familiar. The registered pricing page shows packages before examples. The free section now separates alternatives, but four multi-line rows are dense in Pashto and English. | Align costs and balances for scanning. Clarify language availability of the longest song |
| Cancellation | Return link above the notice gives a way back. Orange text is less prominent than purchase buttons. | Group return with cancellation feedback. Keep retry optional |
| Confirmation | Before, the choice screen obscured the editor. After, the correct review step reopens with the new balance. Buy credits still appears even after the top-up. | De-emphasize the next sale when sufficient. Consider lightweight confirmation |
| RTL and LTR | Header, actions and progress mirror correctly in the sampled Pashto screens. The English test title and package names are fixtures. Mixed numerals, units and separators require more effort to scan in RTL. | Check terminology and number ordering with native reviewers across all locales |

## Regression and side-effect review

| Surface | Existing protection and observed impact | Residual risk |
|---|---|---|
| Registration and login | S guest selection, login, Google, account and return checks passed. Existing auth routes unchanged | Surface attribution may be lost across authentication |
| Song creation and settings | S full wizard and creation passed. R selects 60 from Studio and 30 inside Create. No new automatic generation handler | Hidden warning on final-step shortcut. Recheck long lyrics, fresh start and browser back |
| Lyrics and pronunciation | Stored lyrics compared on return. F Pashto and supplemental Dari suites passed. No model, preparation or dictionary changes | Direct manual pronunciation edit round trip unverified. No musical change proposed and no listening evaluation performed |
| Draft recovery | Same-tab return restored saved fields. D tab storage fallback attempts a new tab | Storage eviction, writer still running, separate devices and simultaneous draft versions unverified |
| Payment and credits | C eight synthetic orders for eight intended submissions, four paid, repeated grant processing preserved single top-up. Existing server-side grants unchanged | Shared-cache semantics and two independent attempts require review. Stale Studio display does not establish an incorrect ledger |
| Playback and downloads | C homepage sample and S Studio seek, playback and MP3 passed. Purchase link opens separately | Browser focus changes, audio interruptions on physical devices and renewed balance visibility need checks |
| Sharing | V share and WhatsApp retained. S retired links and privacy checks passed | No external share was sent. Destination behavior unverified |
| Covers and reels | S cover history, apply and keep, reel creation and player checks passed | Shared purchase partial also serves reel upgrades. Retest an upgrade after canceled Create Checkout |
| Mobile navigation | S both widths and C overflow passed | Additional quote pushes duration lower. Test keyboard, zoom and narrower screens |
| Localization | D 13 files, C render and direction checks. V English and Pashto inspection | Presence of keys does not certify translation quality |
| Admin | S dashboard, settings, jobs, user actions, pricing and pronunciation passed | Shared measurement script has wider reach than the customer pages. No Admin policy change found |
| Analytics consent | Granted and denied homepage checks. R result source and purchase deduplication on reload passed | Marker is per tab and expires in 24 hours. A URL cancellation flag is not provider proof. Test revocation in another tab |
| Performance | D adds observers, DOM updates and result pricing reads. No additional paid service call found | No comparative latency, query-count, battery or memory benchmark. Measure before asserting parity |
| Multiple tabs | R same package in two tabs produced two pending attempts. C replaying one rendered form was blocked | Optional token supports old clients. Avoid promises of global idempotency |

## Complete replacement inventory

Patch hunk references below use the saved candidate.patch line numbers. The 21 removed lines are grouped by their effects. No entire feature or file was deleted.

| File and hunk | Removed lines | Replacement and effect |
|---|---:|---|
| Create index, 254 | 1 | Legacy passive balance paragraph now also links to Buy credits |
| Create credit-offer, 280 | 1 | rememberCreate now receives the event so the departure target can change on storage failure |
| Create credit-offer, 292 | 2 | Silent catch becomes new-tab fallback. Single offer anchor listener becomes delegated handling for offer, nav and balance links |
| Create V2, 317 | 1 | Passive balance span becomes an anchor with live balance and a separate quote area |
| Create V2, 334 | 1 | Dialog line gains the gap and shorter alternatives. Existing required and available values retained |
| Credits page, 374 | 1 | Legacy-only resume hash condition becomes a resume hash on all validated Create returns |
| Credits page, 383 | 1 | Clearing the Create marker on cancel is removed. Retry can return to the draft. Stale context can persist until expiry |
| Studio another-song, 395 | 5 | Fixed 30-second price, three-line destination choice and CTA opening replaced by current length, live price, duration link and separate pricing tab |
| Buy-credit-package, 469 | 2 | Narrow Create-origin test and URL read replaced by source classification and cancellation retry logic |
| Free-to-start, 494 | 5 | Two old counts, list opener and two combined example rows replaced by computed independent options and remaining credits. Cover and Studio benefits retained |
| Welcome, 546 | 1 | Section opener gains pricing anchor and navigation offset |

Additions include the CheckoutController validation and cache guard, matching JS changes in public and source copies, measurement hooks, extra notices and links, 13 translation files and two test files. The original 27 files contain 591 insertions. No unrelated application edits, unauthorized price or financial policy changes, new paid calls, deployment or deliberate removal of useful functionality were identified. This evidence does not rule out untested interaction defects.

## Review controls

One temporary detached disposable review copy at /home/shrang/worktrees/growth-2b-review, unprotected, based on the revision above. Baseline app files came from HEAD. Only test support was added for the baseline. The candidate was then applied unchanged to the isolated copy with additional independent test files. SQLite in memory, synthetic user, mocked provider, blocked off-origin browser requests, array cache, null logging. No production data, payment or provider call. The permanent owner rules apply to every future package. Only records and review evidence were updated. No candidate enhancements, commit, push or live deployment.

Retain the original report as historical implementation evidence. This acceptance assessment supersedes any inference of acceptance from prior test success. The original release and rollback plan remains conditional on future owner authorization and revalidation of the exact approved revision.
