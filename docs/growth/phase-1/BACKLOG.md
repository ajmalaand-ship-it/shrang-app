# Decision backlog

All 20 entries are proposals. Priority indicates impact and urgency. Phase and Gate indicate sequencing. P0 requires owner review before using financial totals. P1 affects the primary outcome. P2 is a controlled follow-up. S means one contained surface, M means multiple paths and L means cross-system or multilingual work. No labor rates or budgets are assumed.

## 01 · Reconcile refunded orders

**P0 · Phase 2 · Gate 2 · M**

Broken. One Dec 13 refund succeeded at Stripe while the order remains paid. The live endpoint omits refund and dispute events handled in code. Revenue and entitlement reports can diverge.

Review historical event and ledger parity, design reconciliation and request a separate endpoint decision. Preserve balances.

**Scope and dependencies** — Payments, webhook delivery, Admin finance and an exception report. Requires owner finance and Stripe approval.

**Acceptance** — Every matched refund has an explicit reconciliation disposition. Isolated duplicate and late-event tests pass. No automatic balance reduction.

## 02 · Explain failed songs

**P1 · Phase 2 · Gate 3 · M**

Incomplete. 104 of 577 recent jobs failed, 20 without a linked music call. 40 customers saw failures. Repeat attempts hide the number of people affected. A failed first attempt limits activation.

Separate policy refusals, transport issues, preparation failures and retry outcomes. Preserve existing approved recovery.

**Scope and dependencies** — Job diagnostics, failure catalog and Create recovery. Requires redacted error taxonomy and Gate 2 safety.

**Acceptance** — Every terminal synthetic case has one final reason, next step and correct release. Weekly reports distinguish jobs, attempts and people. No weaker content protections.

## 03 · Protect historical support evidence

**P1 · Phase 2 · Gate 4 · S for design, recovery unknown**

Incomplete historical recovery. 484 validated submissions survive in old logs. Owner confirms current support works. Private records and unresolved old requests warrant controlled handling.

Approve retention and a restricted triage plan. Deduplicate without contacting customers automatically.

**Scope and dependencies** — Owner and privacy review before any access expansion, import, deletion or communication.

**Acceptance** — Owner signs a disposition plan. No raw content reaches analytics or general reports. Current form and email remain protected.

## 04 · Clarify free examples

**P1 · Phase 2 · Gate 5 · S**

Incomplete. Pricing lists 8 credits for a song and 12 for two beds alongside 14 free. A visitor could read examples as a combined promise.

Use explicit alternatives and show live remaining credits after each. Give the 6 plus 8 path.

**Scope and dependencies** — Pricing, Help and 13 translations. Requires approved copy and current prices.

**Acceptance** — Every example adds up for each configured allowance. Mobile and RTL screenshots pass with no lost action.

## 05 · Reconcile measurement

**P1 · Phase 2 · Gate 9 · L**

Missing linked steps. GA sees two purchase events against four recent charges in its seven dates. Both tagged channels have zero identified buyers. Ad budgets and changes cannot be evaluated reliably.

Define consent-safe funnel events, unify transaction deduplication and exclude staff traffic. Keep missing attribution explicit.

**Scope and dependencies** — Analytics, app events, test fixtures and Admin reports. Requires privacy approval and financial definitions.

**Acceptance** — One synthetic acquisition to purchase journey reconciles once across retries. Opt-out produces no analytics payload. Unknown coverage and refunds are visible daily.

## 06 · Protect vocal and pronunciation baselines

**P1 · Phase 3 · Gate 7 · M**

Working but uneven. Pashto has protected preparation, 14 bypasses, and owner listening evidence. Other paths differ. A generic change can erase successful pronunciation.

Freeze fixture and listening references. Audit flagged script mismatches, bypass decisions and duplicated words by format.

**Scope and dependencies** — Native reviewers, Music lab, fixed public-equivalent inputs. Requires explicit listening budget.

**Acceptance** — No approved baseline changes without owner sign-off. Blind evaluations include rights-safe originals, pronunciation and omission scores.

## 07 · Test music beyond Ghazal

**P1 · Phase 3 · Gate 7 · L plus up to $5.12 initial music calls**

Unoptimized. 68 named style rows rely on labels. Attan and wedding share a key. Musical intent may be unclear or inaudible.

Run M01–M16 in small tranches, beginning with Pashto. Test rhythm, instruments and form separately.

**Scope and dependencies** — Research only until approved. Depends on 06, native panels and cost controls.

**Acceptance** — Each candidate has a matched control, cost, failed takes and independent scores. Ship only individually accepted improvements.

## 08 · Establish vocal separability

**P2 · Phase 3 · Gate 7 · M plus $1.44 for one language**

Unverified. Earlier male and female subtypes sounded alike. Duet and choir were distinct. Extra indistinguishable controls weaken trust.

Run a blinded six-condition feasibility screen with fixed melody brief and lyrics. Retain current five controls by default.

**Scope and dependencies** — Music lab only. Requires 06, rights checks and a paid-test cap.

**Acceptance** — Confusion matrix and independent repeat results meet section 9. Otherwise keep the picker unchanged.

## 09 · Price on measured contribution

**P1 · Phase 4 · Gate 2 · M**

Incomplete. No settled music rows. Cover and render cost gaps prevent a gross margin claim. Subsidies may exceed contribution.

Reconcile provider invoices, retry and free-run allocation, refund fees, storage, rendering and bandwidth.

**Scope and dependencies** — Finance export and job-cost joins. Depends on 01, 02 and finance access.

**Acceptance** — Monthly charges and variable costs reconcile to invoices with a documented unmatched bucket. Per-pack lower and upper bounds reviewed.

## 10 · Make trial credits useful

**P1 · Phase 4 · Gate 2 · L, subsidy unknown**

Unoptimized. 70 of 339 clean 14-credit recipients hold four. Song minimum is six. First long song can block another creation.

Compare current 14 and improved guidance against 16 with a 2-credit cover only after cost review. Keep song prices stable initially.

**Scope and dependencies** — Prices, bonus policy, ledger, anti-abuse, Help, all locales. Requires 04, 05, 09 and explicit owner approval.

**Acceptance** — No balance is reduced. All three first song lengths leave another viable song. All proposed reachable trial remainders can reach zero by price. Guardrails pass.

## 11 · Expose a purchase route in Create

**P1 · Phase 5 · Gate 5 · M**

Incomplete. The local amount is a span. An actionable offer exists on insufficiency. Customers may leave the draft to seek prices.

Test a clearly labeled link beside the existing balance with a return to exactly the same draft and quote refresh.

**Scope and dependencies** — Create, session return and localization. Requires 05 and current draft protections.

**Acceptance** — Keyboard and touch journey returns to the chosen step, language, lyrics and valid current quote, including cancellation. No extra checkout.

## 12 · Offer the right next song

**P1 · Phase 5 · Gate 5 · M**

Incomplete. Studio tests six credits even when repeating an 8 or 10 credit song. A user may be told another song fits when the desired length does not.

Keep the primary creation action and add an honest same-length price and optional top-up. Measure after play or download.

**Scope and dependencies** — Studio, progress and My Clips. Requires 05 and 10 decision.

**Acceptance** — Balances 0, 2, 4, 6, 8, 10 and 16 have correct destinations and remaining-length examples. No interruption of playback or export.

## 13 · Make mobile price discovery easier

**P2 · Phase 5 · Gate 5 · S**

Unoptimized. No first-screen Pricing link in 13 mobile homes. First card at 3424–4398 px. Price-sensitive visitors may miss the offer.

Test a low-emphasis price and trial link near examples. Preserve registration, main CTA and navigation.

**Scope and dependencies** — Public pages and mobile menu. Requires 04 and 05.

**Acceptance** — One tap to prices at 390 px in both directions. Signup completion and sample playback do not deteriorate against the agreed baseline.

## 14 · Reduce wrong-language attempts

**P2 · Phase 5 · Gate 7 · M**

Incomplete. 33 script conflicts among 410 classified jobs. The locale default already exists. Lyrics may bypass specialist preparation.

Keep independent selection and current default. Test a persistent language chip and optional one-tap correction before spending.

**Scope and dependencies** — Create and detection UX. Depends on 06 and native review.

**Acceptance** — No forced change. Explicit choice survives retries. Benchmark bilingual, romanized and ambiguous inputs and track false alarms.

## 15 · Triage translation differences

**P2 · Phase 5 · Gate 7 · M**

Unverified. Static differences concentrate in Admin and conditional keys. Public checks show no raw keys. Unexpected fallback can reduce confidence in payment or recovery.

Review actual runtime fallbacks and placeholder differences first on prices, errors and receipts. Separate Admin-only keys.

**Scope and dependencies** — Language files, Help and test fixtures. Requires native reviewers and word lists.

**Acceptance** — 13 journey fixtures show correct placeholders, digits, direction and navigation. Every flagged difference has a disposition.

## 16 · Make secondary rendering clear

**P2 · Phase 5 · Gate 5 · M**

Working core, incomplete outcome visibility. 32 automatic cover failures, 31 recent reel completions. Users may misread an unfinished cover as a failed song.

Keep audio available. Review independent pending, failure, recovery and completion states. Keep manual export and custom covers.

**Scope and dependencies** — Studio, My Clips and progress. Requires 02 and measured timings.

**Acceptance** — Each media kind has accessible busy and terminal states. Refresh, background tab, failure and manual-open paths work without fake percentages or duplicate charges.

## 17 · Consider threaded support

**P2 · Phase 5 · Gate 8 · L**

Current flow owner-confirmed. Mail-app replies do not provide in-product history. A team can lose context.

Scope human replies, ticket history and delivery status. Keep the mail action. Assess optional reviewed drafts only later.

**Scope and dependencies** — Admin, mail, privacy and retention. Depends on owner acceptance and 03. No paid helper work.

**Acceptance** — Role checks, audit trail and message correlation pass. Notifications, acknowledgement and existing contact flow stay intact. Human approval precedes any assisted send.

## 18 · Prove acquisition quality

**P1 · Phase 6 · Gate 9 · M, media budget unapproved**

Incomplete. CPC and AI referrals bring signups, payer sources are unknown. Traffic volume cannot establish customer acquisition cost.

Validate campaigns, tagged landing paths and net revenue. Start with approved Pashto examples, then Dari, Farsi and Urdu.

**Scope and dependencies** — Search Console, GA, attribution and permission-cleared examples. Requires 05 and 09.

**Acceptance** — Compare matched cohorts at 7 and 30 days with spend, qualified creations and retained purchases. Do not scale on clicks alone.

## 19 · Localize differentiation

**P2 · Phase 6 · Gate 9 · M**

Opportunity. English root dominates search clicks while translated pages exist. Generic claims may miss local musical demand.

Review indexation, titles, alternatives, native examples and unique language benefits. Keep all locales. Stage German and French after evidence.

**Scope and dependencies** — SEO, marketing and native reviewers. Depends on 07 and 18.

**Acceptance** — Every page has a canonical, correct alternate links and a verified representative sample or honest limitation. Measure by country and language.

## 20 · Operate a weekly scorecard

**P1 · Phase 7 · Gate 9 · S to establish, ongoing time unknown**

Missing linked retention, cost and quality review. Regression or marketing waste may remain hidden.

Run the review in section 14 and assign decisions and follow-up dates.

**Scope and dependencies** — Owner, engineering, finance and language reviewers. Requires preceding metrics.

**Acceptance** — Four consecutive reviews include denominators, coverage, discrepancies, outcomes, explicit decisions and rollback ownership.
