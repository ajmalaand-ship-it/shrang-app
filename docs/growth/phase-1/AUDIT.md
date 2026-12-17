# Shrang · Phase 1 comprehensive audit

Owner review edition · 17 December 2026 UTC · source ede82b64ed222b62c6f663cb1c0b8cf7e4d5f22b

## 1. Owner summary

**Protect the improved first song. Investigate the gap between a successful song and a second visit before buying more traffic.** Of 2,567 accounts through December 16, 629 made a song successfully, 129 completed multiple song jobs and 33 attempted songs on multiple dates. Only 57 creators completed a song before their first recorded Checkout. Six customers paid. The biggest measurable losses occur before creation and before Checkout. Exposure to a purchase invitation is unknown.

- **First action improved.** Among accounts observed for a full day, first-day success rose from 50/226 to 250/408. No recent mature account bought within that first day. One recent signup did buy later and accounts for five payments.
- **Reliability improved unevenly.** Recent customer failures were 18.0% overall and 2.7% on Lyria 3.5. Count refusals separately from technical errors while retaining both in the customer outcome.
- **Correct financial reporting first.** Stripe shows $34.90 gross, $27.79 after fees and a refund. One refunded order still shows paid. Review the event history before any correction. Leave credits intact.
- **A real balance problem exists.** Of 339 accounts with only the 14-credit award as funding, 70 have four left. A cover can spend three. Test clearer choices now in planning, then consider 16 credits and two-credit extra covers only after costing.
- **Music is the strongest product opportunity.** Pashto has the clearest usage and revenue association. Most named styles depend on a label. Preserve pronunciation work, then compare musical changes blindly. Avoid promising distinct voices until listeners can identify them reliably.

Requested decision is review of [the backlog](BACKLOG.md), starting with 01–05. The [roadmap](ROADMAP.md) is approved. No implementation or research spending is approved.

## 2. Commercial performance

**Scope.** Read-only application records, Stripe live reads, retained delivery logs, GA4, Search Console, current code, browser observations and existing research records. Snapshot around 04 UTC December 17. Of 2,585 current customer accounts, 18 arrived after the last complete UTC day. Main analysis covers May through December 16, excluding staff, designated tests and records without a surviving customer link. Eight deletion records cannot simply be added back. Historical gaps, changed fields and deleted assets limit counts. Status, balances, preferences and refunds reflect extraction time. Small groups are sensitive. Keep this package internal.

| Outcome | Through Dec 16 | Dec 3–16 events |
|---|---:|---:|
| Users with generation jobs including automatic work | 812 | 379 |
| Song attempters / successful users | 768 / 629 | 359 / 336 |
| Checkout users / sessions | 91 / 164 | 59 / 125 |
| Expired / open / complete | 144 / 10 / 10 | 109 / 10 / 6 |
| Sessions with a PaymentIntent | 11 | 7 |
| Buyers / successful charges | 6 / 10 | 2 / 6 |
| Gross / fees / refunds by charge date | $34.90 / $4.12 / $2.99 | $17.94 / $2.34 / $2.99 |

6/2,567 accounts paid (0.23%). 6/91 Checkout users paid (6.6%). 10/164 sessions completed (6.1%). Of those users, 64 opened one session and one opened 21. Five buyers paid once and one paid five times. Nine historical 50-credit Starter orders and one 150-credit Creator order reconcile to 600 purchase credits. These differ from today's package sizes. Four buyers have successful song jobs and three completed one after payment. Fungible credits prevent attribution to a specific purchase.

**Broken financial state.** Matched ten successful charges by payment intent. A December 13 charge has a successful $2.99 refund in Stripe and empty local refund fields on a paid order. The enabled site endpoint lacks charge.refunded, refund.updated and dispute creation/closure subscriptions handled by ProcessWebhookJob. This is a plausible gap. Historic delivery, other endpoints and event processing require reconciliation before assigning cause. No replay or mutation performed.

| Independent grouping | Buyers | Gross | Net after refund and fees |
|---|---:|---:|---:|
| US billing | 4 | $28.92 | $22.67 |
| Netherlands billing | 1 | $2.99 | $2.56 |
| Pakistan billing | 1 | $2.99 | $2.56 |
| Main song language Pashto | 3 | $25.93 | $20.07 |
| Afghan Dari | 1 | $2.99 | $2.60 |
| Unknown language | 2 | $5.98 | $5.12 |

Billing location cannot establish residence or diaspora identity. Current UI preferences were English for five buyers and Portuguese for one. Successful jobs from buyers include 26 Pashto and two each in Dari, English and Urdu. All six lack usable campaign tags. Owner experience of organic Pashto demand is consistent with a strong signal, but universal origin and acquisition claims remain unverified. See [revenue](tables/revenue.csv) and [event periods](tables/periods.csv).

## 3. Historical and recent outcomes

Use December 3 as a practical two-week boundary from the owner's timing. Multiple fixes and changing traffic prevent a causal estimate. Prior 14 days are November 19–December 2. Earlier includes the prior period. Cohorts count outcomes through cutoff for people registered in that period. Event windows include older accounts active then.

| Signup cohorts | Accounts | No job | Tried song | First failed | First succeeded | Ever succeeded | Multiple successes | Checkout users | Buyers |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| All | 2,567 | 1,755 | 768 | 177 | 591 | 629 | 129 | 91 | 6 |
| Earlier | 2,015 | 1,575 | 416 | 148 | 268 | 299 | 23 | 36 | 5 |
| Prior 14 days | 226 | 165 | 60 | 12 | 48 | 55 | 18 | 14 | 3 |
| Recent 14 days | 552 | 180 | 352 | 29 | 323 | 330 | 106 | 55 | 1 |

Of recent signups 485 are verified, 113 verified accounts and 67 unverified accounts have no job. Older verification fields are less comparable. All-time 916 currently verified and 2,565 flagged active. Active status measures eligibility. It does not measure visits.

| Fixed first 24 hours | Mature | Attempted | Successful | Multiple | Checkout | Paid |
|---|---:|---:|---:|---:|---:|---:|
| Prior | 226 | 54 | 50 | 14 | 10 | 3 |
| Recent | 408 | 261 | 250 | 99 | 39 | 0 |

At seven days only 87 recent accounts qualify, 52 succeeded, eight opened Checkout and one paid. Avoid extrapolating. [Cohorts](tables/cohorts.csv) · [24 hours](tables/first-1d.csv) · [seven days](tables/first-7d.csv)

**Reliability.** Failed songs fell from 554/874 earlier (63.4%) and 57/133 in the preceding fortnight (42.9%) to 104/577 (18.0%). Last week 54/426 (12.7%), December 16 alone 20/110 (18.2%). Among 355 first-ever attempts dated in the recent window, 30 failed. Recent model rates were 3/111 on 3.5, 61/331 on Pro Preview and 40/135 on Clip Preview. Even the last week on 3.5 was 3/62. Routing depends on lyrics, language and length. These groups are not randomized.

Among recent failures, linked song usage records show 52 provider rejections, 27 other blocks, five known-work blocks and one timeout. Twenty failed jobs lack a linked song usage row. Categories can overlap on retries. A missing row cannot identify a cause. No failed customer job showed a credit charge. No evidence justifies reopening a particular old incident. [Daily counts](tables/daily-songs.csv) · [selections](tables/selection.csv) · [actions](tables/actions.csv)

## 4. Behavior and abandonment

- 1,799 accounts have no retained song attempt. Of 177 first failures, 38 recovered and 139 have no recorded success. Among recent active song users, 40 saw failures and 23 had no success in that window.
- 500 people have one successful job and 129 have multiple. Counting distinct clips instead gives 516 and 113. The 793 jobs produced 773 distinct clips, with versions explaining the difference. Only 44 users had any jobs on multiple UTC dates. Eleven did so within the recent period and four of 379 also had earlier activity. Automatic processing can span midnight.
- 562 of 629 successful creators have no matched Checkout. Of 67 who did both, only 57 succeeded first. In the recent window 45 did both and two succeeded and paid. These intersections do not establish a sequential funnel.
- Of 164 matched live sessions, 144 expired, including one with a PaymentIntent. Ten open sessions are unresolved. Excluded 12 staff/test sessions and two unlinked sessions. Local orders count 141 failed, 13 pending and 10 paid. The expiry process can mark local orders failed. Expiry does not prove a decline, technical error or deliberate abandonment.
- **Unknown intent.** A customer can stop after one good result, encounter an unwanted refusal, miss a purchase link, dislike the output or find the price unsuitable. Only failure events, balances and link positions are observed. Measure next action, playback and optional exit reasons before claiming causation.

**Export evidence.** December 3–16 retained HTTPS download requests with 200/206 responses and a current eligible asset match give the following upper-level counts. Range requests, retries and third-party access mean asset owners are proxies only.

| Asset | Requests | Assets | Owners |
|---|---:|---:|---:|
| Song | 235 | 195 | 154 |
| Reel | 22 | 20 | 19 |
| Background music | 13 | 12 | 10 |

171 distinct owners combined. Excluded 2,090 unmatched or out-of-scope requests. GA recorded 198 file download events from 122 users in its shorter window. Neither measure proves completed downloads. Public visibility for 53 song creators and four legacy token owners cannot establish shared links received. Native share completion and reel shares remain unknown. No dependable count exists for insufficient-credit attempts. Client checks can preempt requests and redirects or validation codes have multiple causes.

## 5. Journey from discovery to return

**Method.** Real Chromium at 390×844 and 1440×900 on home, registration and pricing for 13 locales, 78 public GET observations. Media and third-party loads restricted. [Public observations](tables/live-pages.csv) recorded 200 responses, direction, titles, canonicals, alternates, headings, links, cards, no horizontal overflow and no raw translation keys detected. Isolated Chromium smoke supplies synthetic member, RTL and LTR screens. Code and isolated tests cover conditional payments, verification, failure and return branches. No live signup, hosted transaction, generation, personal inbox, first-person audio review or timed usability trial. Device emulation cannot prove native wallets, mobile keyboards or screen-reader behavior. See [all smoke passes](SMOKE.txt).

| Step | Observed experience | Classification and friction |
|---|---|---|
| 1 Discovery | Google and ChatGPT sessions reach the product. Localized URLs exist. | Working. Social attribution incomplete. |
| 2 Landing | Orange waveform and Shrang identity, clear creation and example actions. | Working. Customers may need to scroll several screens for pricing. |
| 3 Value | Words become a song. Examples give a route to listening. | Unoptimized. General studio positioning underplays native pronunciation and local forms. |
| 4 Register | Email and Google paths. Guest package path can resume after authentication. | Working in tests. No measured drop-off by route. |
| 5 Verify | Verified Google claims can lead to Create. Existing-email linking and unverified claims retain code checks. | Working. Preserve safeguards. A missing job cannot be attributed to verification alone. |
| 6 Bonus | Eligible new users receive 14. Pricing presents song and background examples together. | Incomplete. A combined reading would require 20. |
| 7 Language | Interface locale supplies a default, with independent selector and URL override. | Working. Reconfirm when script suggests a conflict. |
| 8 Lyrics | Own words or writing assistance with idea and occasion paths. | Working. Word guidance is easier to miss than the hard limit. |
| 9 Settings | Language-specific style, voice and duration including automatic choices. | Unoptimized. Labels leave sound and affordable alternatives uncertain. |
| 10 Submit | Selected length determines required credits. Insufficient balance can trigger an offer. | Working. Capture the blocked action without collecting lyrics. |
| 11 Wait | Queue, generation, saving and completion stages, elapsed feedback and automatic opening. | Working main path. Separate artwork and video readiness can confuse. |
| 12 Listen | Studio playback, artwork state and further creation actions. | Working UI. First play and listening depth unverified. |
| 13 Export | Download, visibility and sharing controls, optional reel. | Working controls. Success and recipient reach unverified. |
| 14 Repeat | Another-song action leads to Create if the minimum fits. | Incomplete. A previous long song can cost more than that threshold. |
| 15 Shortfall | Below minimum, the next action can lead to Pricing. Create supplies a contextual package. | Working. Four left after a long song is easy to misinterpret. |
| 16 Find credits | Pricing, Credits, account navigation, member balance and contextual offers. | Unoptimized on phones and within the draft. |
| 17 Checkout | Hosted session, localized options subject to eligibility. | Historically works. Limited evidence about customer-visible methods or exit. |
| 18 Receive credits | Paid orders reconcile to ledger additions. Redirect alone cannot establish payment. | Working grants. Refund reporting is broken for one order. |
| 19 Return | My Clips and Studio support replay and another version. | Working entry points. Sparse repeat activity warrants follow-up. |

Selected [desktop Create](screens/create-language-1440-ltr.png), [mobile RTL Create](screens/create-language-390-rtl.png), [duration](screens/create-pashto-length-390-rtl.png), [Arabic Studio](screens/studio-featured-ar-390.png) and [reel](screens/studio-reel-layout-390.png). The orange test artwork is a fixture.

## 6. Where customers can buy

| Surface | Current route and exposure |
|---|---|
| Localized homes | Four shared cards in every viewport tested. First card top 3,424–4,398 px on mobile, 3,081–3,473 desktop. No first-viewport pricing link detected on mobile, one on desktop. [Pashto cards](screens/home-pricing-guest-ps-390.png) |
| Pricing and Credits | Common orange credit total, muted estimated songs, package actions. Estimates vary in practical value with length. [English mobile](screens/en-pricing-390.png) and [Portuguese desktop](screens/pt-pricing-1440.png) |
| Registration completion | Ordinary path favors Create. An existing purchase choice has a resume route. No standalone purchase pitch needed before hearing a result. |
| Navigation and Account | Global balance links to Pricing, menu and account provide credit access. Phone users may need to open the menu. |
| Create | Local balance text itself is passive. Shortfall dialog offers a package and a route to all choices. Keep draft and selected length through any return. |
| First result | Progress and Studio encourage another song. Conditional route to Pricing below six. No unique first-success invitation tied to listening or exact repeat cost. |
| Studio | New version can prompt purchase. Reel watermark context can also expose an offer. No need to obstruct playback. |
| My Clips | Global navigation and linked Studio actions. No inline package deck. |
| Reminder | Unfinished-purchase email links back to Credits. Receipt and incremental conversion unverified here. |

**Diagnosis.** Purchase is available in context, yet discoverability before a shortfall is weak. Test a compact mobile pricing route and make the local balance actionable. After first playback show the exact cost to repeat the chosen length, any affordable alternative and the shortfall. Measure resumed drafts, purchases, plays and repeat creation. Avoid a forced interruption.

GA4 over December 10–16 counted 35 users on pricing paths, 67 on Credits and 91 across either, deduplicated in that reporting scope. This separate population happens to equal the cumulative number of matched Checkout customers. It cannot be divided into that total to estimate conversion. Two observed Stripe configuration contexts supported card, Link and device wallets. One also listed Amazon Pay, Bancontact, BLIK, EPS, MB WAY and Pix. Default currency, individual method display, switches and form interaction remain unverified. Never infer that all Brazilian visitors saw Pix.

## 7. Credit economics

| Operation | Customer credits | Scope |
|---|---:|---|
| Eligible registration | +14 | Conditional one-time grant |
| Song or new version | 6 / 8 / 10 | 30 / 60 / 180 seconds on current public routes, no model surcharge |
| Background music | 6 | 180-second target |
| Lyrics and pronunciation | 0 extra | Internal processing still incurs cost |
| Initial artistic cover | 0 extra | Already included on current normal creation |
| Additional generated cover | 3 | Customization remains available |
| Reel | 0 | Ten per UTC day for regular customers, rendering still consumes resources |
| User uploads | No active separate debit verified | Legacy upload 2 and flat song 17 settings are unsafe inputs for pricing calculations |

**Balance evidence.** 165 zero balances overall include accounts without observed spend. 87 have a positive debit and zero remaining. Of 505 marked granted, 82 reached this state. Of 339 with a 14-credit signup entry, no other funding reason and no purchase, 43 are at zero after debit, 96 hold 1–5, including 70 at four and 20 at one or two. Across all accounts 171 hold 1–5 and 39 hold one or two. Three through five can fund a cover on an eligible clip. One or two cannot buy a priced action. These are snapshot measures, not permanent loss or lifetime exhaustion counts. [Balances](tables/balances.csv) · [enumerated combinations](tables/credit-paths.csv)

**Proposed test only.** Today 14 = 6 + 8 or 8 + 3 + 3. Ten leaves four and an extra cover then leaves one. Show alternative free examples explicitly. For a later trial use a two-credit spending increment with 16 new credits, songs unchanged, background six and extra cover two. Then 10 + 6 and 8 + 8 each fund two songs. Even residuals can reach zero through eligible covers, though 6 + 6 still leaves four if the customer only wants songs. Two covers may have little value to them. Retain 14 as control. Protect all existing balances including odd amounts, allow carry-forward, and consider a separately costed voluntary use of small residuals. No expiry, rounding down or forced spend. Compare second completed songs, balance distribution, refund-adjusted purchase contribution and cost per activated account.

| Current package | USD | Credits | Whole 3-minute songs | One call each | Remainder before fees and other costs |
|---|---:|---:|---:|---:|---:|
| Mini | 1.49 | 30 | 3 | $0.24 | $1.25 |
| Starter | 2.99 | 70 | 7 | $0.56 | $2.43 |
| Creator | 7.99 | 200 | 20 | $1.60 | $6.39 |
| Pro | 16.99 | 450 | 45 | $3.60 | $13.39 |

The 1,000-credit $39.99 pack is inactive. [Package scenarios](tables/packages.csv) assume one music call per output, no retries or residual redemption. [Google pricing](https://ai.google.dev/gemini-api/docs/pricing?hl=en) and authorization records support $0.04 Clip and $0.08 Pro or 3.5 planning rates. Observed fees total $4.12 (11.8% of gross), including $0.39 on some $2.99 charges. At that fee, seven long songs leave $2.04 or 68.2% before all other costs. No extrapolated fee schedule for the other packages.

**Margin unverified.** Across mixed staff and customer [usage logs](tables/usage.csv), only 1,583 of 5,443 records carry costs totaling about $10.87. [Authorization exposure](tables/exposure.csv) shows 204 Clip, 1,121 Pro and 191 3.5 units totaling $113.12, plus 2,670 seconds on a separate historical/private route at $6.675. No settled rows there. Do not sum overlapping sources or compare mixed testing spend directly to customer revenue. Match invoices by period and capability including failed or retried calls, pronunciation, writing, image preparation and generation. Deduct refunds, processing, rendering, alignment, storage, bandwidth, hosting, support and applicable taxes at the proper level. Separate fixed overhead from variable contribution and include free cohorts when assessing sustainability.

## 8. Musical inventory and evidence

**How to look up any combination.** Start with [localized controls](tables/interface-options.csv) and [duration labels](tables/length-labels.csv). Match generation language and style to [musical characteristics](tables/styles.csv). Then filter [1,305 song combinations](tables/music-matrix.csv) by language, style key, voice key and seconds. Compare [recorded routes](tables/observed-routes.csv) separately. The interface codes fa and fa-ir correspond to fa_af and fa_ir. An unspecified field means the builder leaves the decision to the model. English descriptions of musical intent are interpretations of labels unless explicitly directed.

| Evidence level | Finding | Limit |
|---|---|---|
| 1 · Control | 74 named language/style entries and 13 automatic rows, five vocal choices and three lengths. 87 × 5 × 3. | Individual language lists differ. Existence does not establish usage. |
| 2 · API | 243 observed combinations including historical routes, 488 attempts with results, 421 audio returns. 239 automatic selections, 249 literal style matches, 389 voice keyword matches. 227 cells had traces on their normal matrix route. | Absence of a trace or literal keyword is inconclusive. Older routes can differ. Attempts include retries. |
| 3 · Instructions | Unique synthetic builder digests for the 1,305 combinations. 68 of 74 named entries mainly supply a label, two specify rubab and tabla and four can activate Ghazal structure. | Different strings can have almost identical musical instructions. No systematic preset BPM or rhythm map. |
| 4 · Listening | Owner research on Pashto marks and some voice comparisons. | No complete controlled score for any matrix cell. A returned file does not demonstrate style, intelligibility or preference. |

**Exact instruction index.** Repository rules protect raw prompts. Use these file ranges at the full source revision above for the exact instructions, in the private repository. The download contains references, characteristics and fingerprints. It excludes protected text, requests and customer lyrics. Synthetic probes used a single fixed placeholder, no real title or custom direction, duration introduction and relevant builder. They fingerprint the builder stage before content-specific preparation, final provider formatting and retries. A single fixed prompt per menu choice does not exist.

| Source under app/ | Effective behavior |
|---|---|
| Jobs/GenerateSongJob.php 69–229 | Resolves selected and detected language, duration, eligibility, structure, social treatment, preparation and retry context. |
| Services/PromptService.php 24–118, 120–135, 137–189, 191–200 | Style lists including shared international options, short and long introductions, language, style, title, voice, words, Dari exceptions and optional direction. |
| Services/SongVoices.php 11–34 | Automatic leaves casting open. Male and Female indicate vocal category. Duet requests paired vocals and Choir a group texture. No fixed singer identities. |
| Services/SongOccasions.php 30–56 | [78 direction entries](tables/occasion-directions.csv). Birthday, Eid, mother, lullaby and graduation each repeat across languages. Wedding has four variants. |
| Services/Pashto/Prompt.php 10–31 and SingingPipeline.php 20–116 | Pashto builder and pronunciation sequence. Automatic normally favors folk with rubab and tabla. Explicit labels can displace that default. |
| Services/Pashto/SongShape.php 10–145, Harakat.php and DariSungSpelling.php | Couplet and ending logic, marking and distinct Afghan spelling preparation. |
| Services/AI/LyriaModeResolver.php 8–55 and LyriaProvider.php 20–50, 77–213 | Mode, provider transport, model and outgoing construction. |
| Services/PromptService.php 201–223 | [210 background combinations](tables/instrumental.csv), seven cultural choices × five purposes × six moods, optional description, instrumental target. These are separate from the 13 interface locales. |

**Current normal routing.** Google Lyria through the developer path for 30 seconds (lyria-3-clip-preview). At 60 and 180 seconds eligible prepared Pashto uses developer_interactions with lyria-3.5. Most other singing uses lyria-3-pro-preview at those lengths. Detected non-Pashto content can bypass preparation and alter routing. Background music uses Pro Preview. Historical tests and private modes do not establish a current public choice. Gemini writing assistance is separate from singing. The inspected Pashto marking path uses gpt-6.2-astra with Gemini 3.1 Pro fallback. Production calls were not made to validate these configured paths.

**Structure and overlap.** Short forms favor an early hook and limited repetition. The 180-second introduction and Ghazal form differ. Pashto, Afghan Dari, Iranian Farsi and Urdu have dedicated Ghazal choices with at least a couplet, and an automatic path can recognize even poems with repeated endings across at least four lines. A style label alone does not force every lyric into the same form. Attan and wedding share one selection. Shared pop, romantic, sad and acoustic labels rely heavily on language, words and model interpretation. A mood word can affect emotion without specifying tempo, meter, instruments or melodic development.

**Pashto protection.** Eligible preparation spans styles and lengths. It applies dictionary readings, native marks, spoken rules and final overrides. This supports folk and Attan pronunciation without proving that accents survive fast dance rhythms. Afghan Dari has local spelling rules and conditional sound instructions. Enhanced administrative preparation cannot be assumed for ordinary customers. No equivalent validated pronunciation evidence was located for the other languages. Historical owner comparisons favored marked Pashto in two blind judgments. Later corrections for invented words remain protected. Preserve approved baseline tests and check for omissions, additions, dialect and final syllables before accepting any variation.

**Actual use.** Recent jobs were led by Pashto 185, Iranian Farsi 92, Arabic 76, Spanish 67 and Portuguese 55. English 39, Afghan Dari 38, Urdu 20, Korean three and Hindi two complete the 577. No recorded German, French or Japanese job in that window. Automatic or blank style 282, Pashto folk 39, pop 31, rubab and tabla 28, sad 26. Male 243, automatic 137, female 134, duet 39 and choir 24. Lengths were 237 long, 189 one-minute and 151 short. Historical Pashto led with 681 jobs. Earlier voice and model fields are absent on 771 jobs. [Style checks](tables/style-checks.csv) · [Language checks](tables/song-language-checks.csv)

## 9. Controlled research for later approval

[Experiment specifications M01–M34](tables/experiments.csv) give the current baseline key, original lyric brief, candidate instructions as musical changes, pronunciation checks, additional acceptance criterion, length, expected route and planning cost for every trial. Native reviewers should write or license the text and validate the style before spending. Proposed directions are hypotheses. The cultural anchors include the [Landay form](https://www.poetryfoundation.org/education/glossary/Landays), [rubab traditions](https://ich.unesco.org/en/RL/art-of-crafting-and-playing-rubab-rabab-02143) and [Iranian radif](https://ich.unesco.org/en/RL/radif-of-iranian-music-00279). They do not define a single correct arrangement.

| Priority | Trial set | Musical questions |
|---|---|---|
| Pashto | M01–07 | Preserve Ghazal, test unequal Tappa/Landay lines, Attan pulse, folk responses, modern pop hook, romantic space and wedding ensemble separately. |
| Afghan Dari | M08–10 | Kabuli Ghazal, Afghan folk and contemporary pop with local pronunciation. |
| Iranian Farsi | M11–13 | Persian Ghazal, classical phrasing and Iranian pop with distinct vowel and stress review. |
| Urdu | M14–16 | Ghazal, Qawwali-inspired response and contemporary pop. |
| English, German, French | M17–22 | Acoustic folk and soul pop, Liedermacher and Schlager, chanson and French pop. |
| Spanish, Portuguese, Hindi | M23–28 | Bolero and Latin pop, Brazilian MPB and sertanejo, film-inspired ballad and folk. |
| Arabic, Korean, Japanese | M29–34 | Khaleeji and classical Arabic, Korean ballad and dance pop, acoustic and city pop in Japanese. |

1. Start with M01 as a variability guard and M02 and M03 as challenges. Two independent baseline and two candidate renders per brief. Same original text, model, language, duration, voice, preparation and volume matching. M01 repeats the approved condition. Retain failures and randomize anonymous order. Initial music allowance $0.96 if separately authorized.
2. Three independent native listeners including one musician transcribe difficult words first, identify style without labels, then rate diction, rhythm, arrangement, emotion and replay appeal from 1–5. Record missing or invented words, ending errors, preference and disagreement. An unrelated listener should be able to reject a wrong style.
3. Screening proposal requires two of three listeners preferring the candidate on both pairs, median pronunciation at least four with no deterioration, no added or lost words and the row-specific criterion. For the guard require fidelity across repeats. Stop on regressions or disagreement. Validate wins on fresh lyrics, alternate voice and intended full length under another cap. Small screens cannot justify broad release.
4. All 34 screens would use 136 music calls at $0.08 or $10.88, including $5.12 for the first 16. Preparation, licensing, human review, retries and confirmation runs are extra and unpriced. Disable incidental artwork in a future approved research harness. Stop before any cap overrun.

**Voice feasibility remains unverified.** [Google music generation guidance](https://ai.google.dev/gemini-api/docs/music-generation?hl=en) supports descriptive vocal direction without guaranteeing persistent identities. Past owner comparisons found two male variants similar and two female variants similar, with duet and choir more distinguishable. Test three delivery conditions within each of the existing solo categories, ordinary baseline, intimate breathy delivery and projected resonant delivery. These are internal hypotheses. Hold lyrics, key request, arrangement and route constant. Three repeats each cost $1.44 music only. Blindly group held-out takes against references, score within-category confusion as well as six-way accuracy and check intelligibility. Require at least 80% identification per condition across fresh material and languages in a later replicated test. If listeners mainly distinguish category, retain the existing controls. No new names, cloning or provider changes.

## 10. Functionality, usability and localization

| Area | Classification | Evidence and implication |
|---|---|---|
| Brand | Working, unoptimized | Branded waveform, logo and creation CTA. Generic studio language and standard pricing framing offer little evidence of language expertise. No confirmed stock framework placeholder on inspected public pages. |
| Create | Working, incomplete guidance | The interface default already exists. Reimplementing it would be redundant. Keep independent selection visible beside lyrics. Guide lengths around 30, 50 and 150 words within the 3,000-character ceiling. |
| Language conflicts | Unverified intent | 33/410 classified recent jobs had a script discrepancy (8.0%). 167 unclassified. English 15 and Pashto eight mismatches. Fourteen Pashto preparations bypassed. Shared scripts, mixed text and transliteration defeat exact language identification. Suggest a reversible confirmation, never silently change words or language. |
| Writing and setup | Working controls | Step navigation reflects form position. Writing assistance has separate busy feedback. Duration of preparation and comprehension of loading text remain unmeasured. |
| Song and background wait | Working main path | State and time drive progress. Polling about 3 seconds, slowing to 10 after 180 seconds, pauses while hidden. Completed main path opens result after about 1.5 seconds. No confirmed fake completion percentage. Estimates can be wrong. |
| Artwork and reel wait | Incomplete consistency | Studio has separate processing notices, cover states and reel progress links. Retention percentage measures time left. Verify background return, expired links, slow work and announcements before redesign. |
| Covers | Working with failures | All 577 recent song jobs had the included-cover flag. Of 520 automatic cover jobs, 488 completed and 32 failed. Twelve additional paid jobs completed for 36 credits. Across all dates 591/674 cover jobs completed. Job populations include other creation paths. Avoid promising a one-to-one success rate. |
| Reels | Working, sustainability unverified | Overall 57/62 jobs completed for 49 of 54 users. Recent 31/31 for 25 users at zero credits. 52 ready files occupy 439 MiB, mean duration 84.54 s. Nine ready uploaded videos from seven owners. |
| Support | Working by owner confirmation, incomplete workflow | Current correction and successful test accepted. No repeat investigation. Existing review found ticket storage, acknowledgements and an external reply action. Integrated responses, history and end-to-end delivery tracking remain opportunities. |
| Localization | Working sampled surfaces, wider quality unverified | All 13 public variants passed the structural browser checks. Static differences need native review. |
| Financial reporting | Broken | The confirmed refund mismatch affects reporting and possibly entitlement review. Do not automatically deduct credits. |

Recent successful median / 90th percentile elapsed seconds were 31/70 for songs, 35/47 for background music, 16/18 for covers and 38/80 for reels. These measurements exclude failures. Keep estimates approximate, track stale and resumed states and distinguish audio ready from artwork pending. [Media inventory](tables/media.csv) · [Ready cover](screens/studio-cover-ready-390.png)

**Artwork and reel economics.** Adding automatic cover generation or making reels free again would be redundant. Preserve customization and regeneration. Average current ready reel size is about 8.4 MiB. At that size 1,000 retained reels require about 8.2 GiB before source files, replicas or transfers. One full download each adds roughly the same traffic. Measure CPU seconds rather than using queue time as CPU, alignment costs, retention days and actual egress. Keep the existing cap pending evidence. Free rendering is sustainable only when incremental retained contribution or a defined promotional budget covers the variable cost and peak capacity. No measured break-even yet.

**Translation review.** [Static comparison](tables/localization.csv) uses 2,175 English PHP strings as reference. Other locales have 586–682 missing reference keys, many in Admin and internal tools, zero blank matched entries and up to four placeholder-set differences. Key parity and identical text cannot measure naturalness. Trace reachable public, checkout, failure, account and email keys first. Compare rendered variables with native reviewers in each locale including RTL numerals and embedded LTR amounts. Keep every language.

**Historical support risk.** Prior evidence identified 484 submissions (182 June, 139 July, 163 August 1–16) and 394 distinct payloads in retained logs during an earlier false-success period. They may include tests, duplicates and spam. Neither a unique customer count nor a lost sales estimate is defensible. No content recovered here. Obtain separate privacy approval for retention and triage. Consider threaded Admin replies and delivery status first. Any future guidance assistant should use reviewed public help, avoid private tickets, defer uncertain answers to humans and require separate approval.

## 11. Search and marketing

**Reach.** GA4 evidence covers December 10–16 only, about 785 active users and roughly 940 sessions. The returning segment reports 77 users. Mobile accounted for 753 of 946 device-report sessions. Separate reporting queries varied slightly. Use each table's own denominator. GA reporting dates and identity differ from UTC customer records. [Sources](tables/ga-sessionSourceMedium.csv) · [Devices](tables/ga-deviceCategory.csv) · [Countries](tables/ga-country.csv) · [Landing pages](tables/ga-landingPage.csv)

- Google CPC 444 sessions, ChatGPT AI assistant 240, direct 162 and Google organic 22. Authentication and payment redirects also appear as referrals. CPC tagging is evidence of campaign traffic. Ad account spend, targeting quality, social reach and incremental lift are unverified.
- Top landing sessions included root 239, Portuguese 183, Arabic 140 and Spanish 134. Country sessions included Brazil 195, Saudi Arabia 131 and Iran 126. This is acquisition volume, with no reliable paid conversion by these landing pages.
- GA measured 424 signup events for 393 users. First-source Google had 244 signup users, ChatGPT 115 and direct 26. Two purchase events worth $5.98 were attributed to one direct user versus four Stripe charges worth $11.96 in the seven dates. Timezone, consent, missing returns, repeat firing and identity differences require review. These are candidate explanations.

| Account campaign evidence | Registered | Tried song | Succeeded | Opened order | Buyers |
|---|---:|---:|---:|---:|---:|
| ChatGPT | 141 | 93 (66.0%) | 89 (63.1%) | 19 (13.5%) | 0 |
| Google CPC | 68 | 37 (54.4%) | 36 (52.9%) | 8 (11.8%) | 0 |
| Untagged | 2,358 | 638 (27.1%) | 504 (21.4%) | 64 (2.7%) | 6 (0.25%) |

Rates use registrations within each row. Tags are recent and captured for only 209 accounts. The untagged group spans earlier months and includes unknown channels. No reliable channel visit-to-registration rate, paid acquisition cost or lifetime value follows from these groups.

**Search Console, May 25–December 16.** The [page report](tables/search-page.csv) attributes 452 of 485 grouped clicks to the root on 1,582 root impressions. Pashto home recorded one impression and zero clicks in that report. Sparse localized data cannot establish lack of demand. [Reported queries](tables/search-query.csv) include 338 branded clicks on 1,179 impressions and zero on 40 other impressions. Suppressed queries mean totals differ. [Country report](tables/search-country.csv) includes Pakistan 214 clicks, Afghanistan 103, Iran 28 and US 18. No verified backlink inventory or search-volume estimate. Organic Google exists. ChatGPT referrals exist, though their tagging does not by itself verify unpaid discovery.

**Strategy.** Keep the 13 self-localized routes. Inspect indexing and canonical selection for each before adding pages. Test a permission-cleared native example and a truthful language-specific benefit beside the existing creation CTA. Begin with Pashto and measure repeat creation and retained purchases. Afghan Dari and Iranian Farsi require separate cultural and pronunciation review, then Urdu. Test German and French with capped spend only after attribution works. Maintain other languages and their organic visibility. Treat diaspora demand as a research hypothesis without profiling individuals.

## 12. Missing evidence and measurement requirements

| Question | Proposed minimum measurement | Check |
|---|---|---|
| Who reached value? | Landing locale and consented first source, registration, verification, bonus, Create view, language override, submit, refusal category, ready, first play and play depth | Distinct users and elapsed time by signup week at 24 hours, 7 and 30 days |
| What blocked a purchase? | Available balance band, desired action cost, insufficiency, offer shown and position, choice, draft resume, hosted session, expiry, payment and refund | Deduplicate sessions, reconcile daily against provider and ledger. Report unknown currency or method exposure explicitly. |
| Was the result useful? | Download requested and response, share opened and completed where reported, reel export, second song, return date and voluntary reason | Separate owner and visitor activity, distinguish cancellation and unknown delivery |
| Can Shrang afford it? | Job and attempt correlation, retry, settled provider units, image, CPU, storage days, transfers, fees, campaign spend | Invoice reconciliation and contribution per activated and paying cohort |
| Did music improve? | Versioned configuration, language, style, voice, duration, anonymous listener scores and error classes | Preserve a holdout and unchanged approved controls |
| What remains unknown? | Indexing and backlinks, ad reports, historical account gaps, native qualitative sessions and delivery receipts | Assign evidence owner and coverage dates before using estimates |

Minimize collection. Prefer opaque internal event references, aggregate reports, defined retention and access controls. Exclude raw lyrics, generated prompts, private URLs, inbox contents, card data and unnecessary identifiers. Never record hosted form input. Validate consent and deletion behavior first. Keep provider-side financial truth separate from analytics coverage.

## 13. Prioritized backlog

[Twenty review cards](BACKLOG.md) and [spreadsheet](tables/backlog.csv) carry evidence, impact, scope, dependencies, effort and acceptance checks. Start with 01 refund reconciliation, 02 failed-song classification, 03 historical support safeguards, 04 free-example clarity and 05 measurement. Only 01 is P0. Investigate before changing any live configuration. Later research, pricing, design and acquisition ideas depend on these controls. Complexity is relative. No rates, engineering hours or conversion lift are assumed.

## 14. Recommended sequence and review

Follow the [approved seven phases](ROADMAP.md) under the existing technical Gates. Phase 2 verifies and resolves current defects and establishes measurement. Phase 3 protects approved baselines and screens musical differences. Phase 4 models contribution before a prospective credit test. Phase 5 improves the first successful listen, next affordable action and mobile buying route. Phase 6 tests attributable demand in priority order. Phase 7 maintains the review cycle.

Each week engineering reports customer failures and first-song recovery, finance reconciles settlements and costs, product reviews first play, 7-day repeat creation and funded orders, and native reviewers report blind comparisons. Ajmal records continue, stop or revise with a named owner and date. Compare equally mature cohorts. Pause rollout on entitlement mismatch, privacy regression, failed protected baseline, or deterioration beyond a pre-agreed threshold. No Gate or later phase is approved by this audit.

**Verification.** Isolated SQLite in memory, 1,490 tests passed with 35,214 assertions. [Core smoke](SMOKE.txt) has 104 PASS lines including 3,590 PHP assertions. No production test writes, application changes, deployment, payment changes, paid generation or support retesting. Documentation only. Stop for owner review.
