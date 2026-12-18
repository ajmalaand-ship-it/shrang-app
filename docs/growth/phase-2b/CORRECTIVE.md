# Shrang · Phase 2B corrective assessment

**Awaiting independent visual inspection and explicit owner acceptance. The customer-facing candidate is not deployed.** The owner separately authorized a private download service. Its release does not authorize the conversion changes.

## Review guide

Open gallery.html and start with Duration at original size, Studio with 8 credits and Pricing. Compare the production revision, first candidate and replacement. Select either width and any of the 13 interfaces. Click an image to see the original pixels. The last entries cover extra corrected-only states and failure reproductions.

The gallery includes 2,579 browser screenshots. There are 31 matching states for each of 13 languages, two widths and three versions, 156 more corrected-only views and five targeted edge cases. Production baseline means the production application revision rendered in isolation. All three versions use test accounts, the same four package definitions and synthetic media. Content, timestamps and locally simulated transaction history can differ. Original-size images show mobile and desktop hierarchy. Expanded captures use additional browser height to expose the whole flow and controls. No generated artwork stands in for UI evidence.

The original evidence showed 449 successful jobs and two buyers in December 5–16. Of the 321 accounts in the smaller first-day cohort, 198 created successfully, 33 opened Checkout and none bought in that day. Roughly four in five measured sessions were mobile. No conclusion about the cause of abandonment or conversion lift is justified yet.

## Resolution of the three failures

1. **Studio return.** A separate-tab Mini purchase changed the original tab from 8 to 38 credits. The three-minute action returned, the paid reel controls unlocked, and the original video continued playing. The player and rename form retained their DOM identities. A same-owner check prevents importing an unrelated page. A focus, visibility or payment notification triggers a debounced request. The original controls remain if that request fails.
2. **Overlapping Checkout.** A per-account, per-package shared lock protects creation. A valid open hosted session is reused via its encrypted cached URL. Two tabs and a cancellation retry produced one pending order. The expired-unpaid fixture permitted a new order, and a later successful payment permitted another purchase. A second PHP process holding the shared file lock prevented the competing request from creating an order. Production cache topology and failure behavior still need release checks. A lost cache, service crash during creation or delayed provider state can undermine this safeguard. It does not guarantee exactly-once financial processing.
3. **Lyrics fit.** Selecting 30 seconds from an unaffordable long draft returned to the visible duration warning. The exact original text stayed unchanged. Final review repeated the warning before submission. No lyrics were shortened by the shortcut. The test made no real song and makes no assertion about sung output.

## What changed visually

* **Create.** One header balance replaces repeated balances. The short cost line retains the exact gap. The Buy credits link is subdued when affordable. All three duration choices fit above fixed navigation in the inspected 390 px English and Pashto views. Existing review, voice, style, language and extra settings remain.
* **Studio.** Playback, sharing, downloads and the watermark-free reel route precede the compact repeat choices. The invitation is lower on the page by design. Test sharing reached a mock file-share handler. No file was sent to a person. The existing clean-reel flow returned with the watermark-free choice selected across the locale matrix.
* **Pricing.** Four alternative uses of 14 credits show costs of 8, 14, 10 and 12 with 6, 0, 4 and 2 left. A translated note explains that duration eligibility depends on language. Commercial fixtures follow the saved active package table. Mini is USD 1.49 for 30 credits, Starter USD 2.99 for 70, Creator USD 7.99 for 200 and Pro USD 16.99 for 450. No prices or allowances changed.
* **Return and privacy.** Modified Pashto spelling and nondefault settings survived cancellation and payment. A synthetic manual dictionary correction also remained intact. A second signed-in user could not see the first draft, return link, order status or Studio. A draft remains in same-tab session storage after logout, scoped by account. Do not treat local browser storage as encrypted or as protection from someone with access to that browser profile.
* **Measurement.** Cross-tab consent denial suppressed subsequent custom events and regrant restored them. A confirmed return appeared once and did not repeat on reload. This checks the local event queue. External receipt, browser policy differences, guest attribution and provider activity remain outside the evidence.

## Performance comparison

Isolated loopback GET requests using the same English mobile account fixture. Each route had three warmups and 11 measured requests per revision. Times below are medians in milliseconds. These are application response timings including local transport. They omit browser paint, image loading and external services. The small sample is descriptive and not a capacity test.

| Page | Baseline | First | Corrected | Corrected minus baseline |
|---|---:|---:|---:|---:|
| Home | 18.44 | 18.39 | 18.44 | 0.00 |
| Create | 17.05 | 21.40 | 17.64 | +0.59 |
| Studio | 18.54 | 18.71 | 20.77 | +2.23 |
| Pricing | 14.64 | 14.79 | 15.59 | +0.95 |
| Credits | 14.56 | 14.62 | 14.78 | +0.22 |

Studio had the largest measured increase, about 12%. Returning to the tab may add a full Studio GET, roughly 75 KB of uncompressed HTML in the fixture. Only balance and eligibility elements are updated. Monitor actual latency and request volume if approved. A narrower refresh response may be worth evaluating if this becomes material.

## Regression evidence and limitations

268 focused tests with 5,723 assertions, 104 core smoke PASS lines with 3,605 PHP assertions, 62 browser checks from the original conversion harness plus the new return, tab, privacy and language checks. These overlap and are not a single test count. Fake transport, SQLite in memory and synthetic accounts only. The new shared-lock check uses a private file cache. No production purchase, refund, generation, pricing or user balance change took place.

Sign-in, registration, existing credit protection, fake generation, progress, Studio playback and seeking, MP3 download, cover change and recovery, reels, share privacy, navigation and Admin paths were exercised in smoke. The separate pricing matrix checks balances 0, 1, 2, 4, 6, 8, 10, 14, 16, 50 and 100. There is no new 16-credit registration policy. The tests do not establish real wallet visibility, live provider behavior, native editorial approval, physical-device performance or commercial impact. No music model, prompt or pronunciation pipeline was altered. There is no musical improvement or listening claim.

## Replacement and side-effect inventory

Compared with the production revision, the private application patch covers 35 files, 1,164 additions and 44 replaced or removed lines. No deliberate removal of a useful workflow was found.

* Hosted Checkout creation and its private helper signature now coordinate pending sessions. Gift and PaymentIntent entry points remain separate. The form guard retains protection against identical requests.
* Both copies of the duration warning condition now control the duration and review messages. The reel script replaces immutable name and logo references and the single logo initialization branch so paid controls can bind after return.
* The legacy Create balance paragraph gains a purchase link. Its offer listener signature, silent storage failure branch and single anchor listener expand to cover multiple purchase routes and a separate-tab fallback. V2 replaces the redundant pill with the secondary link, adds the review warning and expands the shortage dialog.
* Credits replaces the legacy-only resume hash and stops deleting the Create return marker on cancellation. The package submit handler replaces the original origin test and lookup to allow retry. Stale tab context, disabled storage and blocked popups can affect recovery.
* Studio adds an owner check to the action section and moves the repeat block below media controls. The prior fixed price, destination, card wrappers, CTA and count block become a compact duration-aware offer. Existing cover, reel, sharing and download actions stay in place.
* Free-credit count definitions, combined list and two ambiguous examples become an independent alternatives table. The homepage pricing section opener gains the anchor. Primary creation and playback remain.
* Tests now expect seven distinct pending buyers instead of 14 repeated attempts, verify all six guest second-pack orders, give distinct synthetic payment intents to distinct orders and assert media actions precede the repeat invitation. Existing payment, billing and media checks remain.
* The separately reviewed owner-download route is additive. No customer-facing candidate files are included in its production change.

## Conditional implementation and rollback

Only after explicit acceptance, verify revision, scoped diff, archive checksums, shared cache lock behavior, key stability and rollback files. Rebuild and rerun isolated checks on the exact release. Preserve the independent review service and all unrelated local changes. Publish the approved application and matched browser assets together. No migration or Stripe changes are required. Gracefully restart both queue workers for the service change and confirm new active PIDs. Run the mandatory live check, then verify guest, member, Studio and RTL states with safe read-only checks. Record every failure and withhold closure on incomplete evidence.

On any financial anomaly, wrong price, draft loss, playback interruption or privacy regression, halt. Restore only the backed-up changed files, retire only matching new assets, refresh affected views, repeat worker and live verification, and retain existing orders, balances and ledgers. Do not initiate a financial action as rollback.

## Updated 48-requirement matrix

37 passed within the stated evidence, eight partial and three unverified. The three previously observed failures did not recur in the specific isolated checks. These results support owner review only.
| Original requirement | First review | Now | Delivered result | Evidence | Limit or follow-up |
| --- | --- | --- | --- | --- | --- |
| 1.1 Reuse recent evidence | Pass | Pass | Saved 12-day baseline and mature first-day cohort remain distinct. | Prior baseline | No audit repeated. |
| 1.2 Improve conversion without assuming cause | Unverified | Unverified | The interface has changed only in isolation. | No deployed cohort | Measure lift over equal windows after approval. |
| 2.1 Compact mobile one-tap pricing | Pass | Pass | One-tap hero link reaches pricing. | Home and reel-route probes | Two viewport widths. |
| 2.2 Keep Create and sample playback | Pass | Pass | Primary Create retained. English sample continued through anchor navigation. | Conversion browser suite | No physical-device audio claim. |
| 2.3 No redesign, popup or advertising | Pass | Pass | Original candidate link retained unchanged. | Home comparison | No redesign. |
| 2.4 All 13 home locales | Partial | Pass | First-screen link opens localized package section in 13 interfaces. | Reel-route probes | Native editorial sign-off remains separate. |
| 3.1 Actionable available balance and Buy | Pass | Pass | Single header balance and separate secondary purchase link. | Step 5 and enough5 | Link subdued when affordable. |
| 3.2 Selected duration, price, sufficiency and shortage | Pass | Pass | Selected length, current price and precise shortage. Review shows projected balance. | Pricing matrix and step6 | 4 versus 10 requires 6. |
| 3.3 Preserve lyrics, language, style, voice, duration, occasion and settings | Partial | Pass | Draft equality includes voice, style, custom direction, title, occasion override, lyrics, language, length, step and submission token. | Edges and conversion suite | Tested active song path. Storage loss and cross-device recovery excluded. |
| 3.4 Preserve pronunciation preparation and manual corrections | Partial | Pass | Manually marked Pashto spelling survives both returns. Admin dictionary override retained. | Edge browser and dictionary assertions, focused Pashto tests | No claim about sung pronunciation. |
| 3.5 Return after purchase and cancellation | Pass | Pass | Cancel returns to draft. Local paid confirmation resumes automatically. | Cancel and paid, both widths | Same account and browser tab. |
| 3.6 Prevent repeated Checkout sessions | Fail | Pass | Identical form replay blocked. Independent tabs and cancellation retry resume one open hosted order. | Edge, separate-process file lock and snapshot tests | Validate production cache topology, crash recovery and eviction before release. |
| 3.7 Prevent accidental duplicate generation | Partial | Pass | Double-click followed by Back produced one generation job. Existing server submission token remains. | Edge and core smoke | No claim for every device or deliberate separate requests. |
| 4.1 Preserve playback, download and share | Partial | Pass | Studio prioritizes playback, downloads and share. File share invoked mock transport. | Studio, playback, sharing and core smoke | External delivery and physical share sheets unverified. |
| 4.2 Another song and version where eligible | Pass | Pass | Fresh creation carries requested language and seconds. Existing eligible version route retained. | Conversion suite, Studio and regeneration smoke | No generation on purchase return. |
| 4.3 Same-duration cost and remaining credits | Partial | Partial | Current price uses resolved duration. Unknown or unsupported duration uses a labeled 30-second option. | Studio fixtures and resolver review | Legacy records missing reliable duration cannot prove the original price. |
| 4.4 Discover affordable shorter choices | Partial | Pass | Only affordable cheaper choices shown. Selecting a poor fit returns to duration guidance. | Eight-credit views and edge probe | Never edits lyrics automatically. |
| 4.5 Optional purchase without leaving completed music | Partial | Pass | Purchase in separate tab. Refresh preserves the original video node and rename form. | Edge probe | Browser background playback policies vary. |
| 4.6 No aggressive interruption | Pass | Pass | Compact controls follow sharing, downloads and watermark route. | Studio4, studio8 and studio14 | Visual judgment awaits owner review. |
| 5.1 Accurate shortage and direct route | Pass | Pass | Required, available and missing amount displayed with direct purchase route. | Shortage and duration views | No price changes. |
| 5.2 Preserve residual credits and avoid unrelated spending | Pass | Pass | No new debit or residual-credit suggestion. | Diff and credit tests | No real account touched. |
| 5.3 Test all requested balances | Pass | Pass | 11 balances checked at 30, 60 and 180 seconds on both widths. | Conversion suite | 16 is a test value only. |
| 5.4 Offer genuinely suitable alternatives | Fail | Pass | A poor fit focuses the visible warning and repeats it at final review. Draft contents match. | Long, warning, review-fit | No real song generated. |
| 6.1 Alternative examples and remainder | Pass | Pass | Four independent choices now show aligned cost and remaining amounts. | Pricing screenshots | 14 initial credits. |
| 6.2 Effective pricing and eligibility | Partial | Pass | Effective settings used and localized language eligibility note added. | Pricing and focused pricing tests | Availability still depends on selected language. |
| 6.3 No price, bonus or routing changes | Pass | Pass | No pricing, bonus or model-routing edits. | Diff and core smoke | Phase 4 unchanged. |
| 7.1 Package selection, login and signup | Pass | Pass | Guest pack resume and member purchases retained. | Core smoke in English, Arabic and Pashto | Same member reuses open session. |
| 7.2 Visible price, currency and payment options | Partial | Partial | All four commercial packs and localized USD prices rendered from synthetic fixtures. | Pricing and credits | Actual payment options are provider and device dependent. |
| 7.3 Cancel and confirmed return | Pass | Pass | Canceled, pending and confirmed screens captured. Return checks order ownership. | Privacy and edge tests | Mock transport only. |
| 7.4 Credit refresh on return | Fail | Pass | Studio changed from 8 to 38 after Mini. Same-length option and paid reel eligibility refreshed. | Refreshed and edge test | Network failure retains existing controls until another refresh. |
| 7.5 Pending, expired and failed outcomes | Partial | Partial | Pending status captured, expired_unpaid fixture permitted new order. Cancellation reuses open session. | Edge and pending screenshots | Actual delayed delivery and issuer decline behavior unverified. |
| 7.6 Real provider behavior | Unverified | Unverified | No provider transactions performed. | Boundary | Wallet availability and authorization require genuine activity. |
| 8.1 Keep analytics and attribution | Partial | Partial | Existing measurement preserved. Consent synchronized across tabs. | Measurement tests and static review | Downstream receipt and guest attribution remain unverified. |
| 8.2 Invitation displayed and selected | Pass | Pass | Visibility and click events retained and checked. | Conversion suite | Local event queue only. |
| 8.3 Initiation from Create and results | Partial | Partial | Result source verified, Create markers and origin logic retained. | Edge and conversion suite | Referrer loss and interrupted login can obscure origin. |
| 8.4 Insufficient-credit encounter | Pass | Pass | Shortfall recorded on transition rather than every render. | Prior event probe and JS review | Encounter count is not unique users. |
| 8.5 Cancellation and success | Partial | Partial | Confirmed purchase emitted once and zero after reload. Cancellation clears the marker. | Edges and conversion suite | Offline and delayed returns may miss events. |
| 8.6 Consent, deduplication and private data | Partial | Pass | Cross-tab consent revocation suppressed events. Regrant restored them. Fixed surface names only. | Edge and denied-home probes | No downstream analytics audit. |
| 8.7 Defer broader analytics | Pass | Pass | No broader attribution project. | Diff | Phase 2C untouched. |
| 9.1 Layout, direction and translation | Partial | Partial | 13 locale render and layout checks, all screens available for review. | Gallery and conversion suite | Native editorial approval and physical devices outstanding. |
| 9.2 Guest, registered, free and paid paths | Pass | Pass | Guest, member, free, sufficient, insufficient and mock paid paths covered. | Smoke, edges and gallery | Synthetic users. |
| 9.3 Generation, billing and Pashto regression | Partial | Pass | Fake generation, billing and approved Pashto protection suites passed. | Focused and core tests | No musical change or listening claim. |
| 9.4 Isolated testing and core smoke | Pass | Pass | In-memory SQLite, isolated application, mocked calls and core smoke. | Test record | No production tests. |
| 10.1 Coherent candidate, report, screenshots and findings | Pass | Pass | Private corrected patch and review archive are separate. | Review report and gallery | Domain delivery tracked separately. |
| 10.2 Implementation, rollback and records | Pass | Pass | Release and rollback runbook and authoritative records updated. | Report | Procedures only. |
| 11.1 No unauthorized deployment, live mutations, paid actions or unrelated redesign | Pass | Pass | No deployment, paid transport, live writes or policy changes. | Diff and isolation controls | Review only. |
| 11.2 Preserve working functionality | Partial | Partial | Media, settings, credit, reel, cover and account paths retained in tested flows. | Regression record | Physical devices, production cache and live behavior unverified. |
| 11.3 Owner acceptance and live closure | Unverified | Unverified | No owner acceptance or live release. | Owner boundary | Separate authorization and mandatory production checks required. |

## Internal evidence record

Detached temporary build /home/shrang/worktrees/growth-2bc from a9f4ce0ac38d027e52b7aedeacbbcc2ebd644ea0. Disposable, no historical protection. Private evidence /home/shrang/worktree-evidence/growth-2bc. The original candidate remains intact. Replacement candidate.patch SHA-256 c9ec3a46f4aeed74431c6ca7d7cad07583be3636bb1eba706d5406bc02de3558. [Full isolated PASS list](CORRECTIVE-SMOKE.txt). The download route is outside the candidate and has independent release evidence.
