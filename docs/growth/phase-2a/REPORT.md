# Phase 2A · Owner review · December 17, 2026

[Active plan v1.1](../phase-1/ROADMAP.md) · Gate 2, G2-09 evidence and reconciliation candidate · base ede82b64ed222b62c6f663cb1c0b8cf7e4d5f22b. No production correction or Gate closure.

## December 5–16 UTC

[Daily jobs](../phase-1/tables/daily-songs.csv) sum to 519 attempts, 449 successes (86.51%) and 70 failures (13.49%). Failed jobs charged zero credits. December 5–9 contributed 93/77/16 and December 10–16 contributed 426/372/54 respectively. The prior equal window November 23–December 4 had 181 attempts, 91 successes and 90 failures (49.72%). Traffic mix and fixes changed. This comparison cannot establish cause. December 15–16 alone accounted for 236 attempts and 34 failures.

The [saved tables](../phase-1/tables/) have no daily account, model, successful debit or Checkout breakdown. The following are nested windows, **not** a trend comparison. Bounds follow from subset inclusion for nonnegative counts. Do not sum daily unique users or prorate totals.

| Metric | Dec 10–16 | Dec 3–16 | Dec 5–16 evidence |
|---|---:|---:|---|
| Signups | 465 | 552 | 465–552 |
| Signups with a successful song by cutoff | 278 | 330 | 278–330 |
| Signups with multiple successful jobs by cutoff | 78 | 106 | 78–106 |
| Active successful song creators, all signup dates | 282 | 336 | 282–336 |
| Song credits charged | 3,062 | 3,958 | 3,062–3,958 |
| Background / cover / reel credits | 168 / 30 / 0 | 180 / 36 / 0 | 168–180 / 30–36 / 0 |
| Checkout users / sessions | 53 / 107 | 59 / 125 | 53–59 / 107–125 |
| Expired / open / completed | 93 / 10 / 4 | 109 / 10 / 6 | 93–109 / 10 / 4–6 |
| Buyers / charges | 2 / 4 | 2 / 6 | **2** / 4–6 |
| Gross / fees | $11.96 / $1.56 | $17.94 / $2.34 | $11.96–17.94 / $1.56–2.34 |
| Refunds by charge date | $2.99 | $2.99 | **$2.99** |
| After fees and refunds | $7.41 | $12.61 | Exact amount unavailable |

Sources: cohorts.csv (signup outcomes through cutoff), actions.csv (job events), periods.csv (all eligible events). The buyers are event-window buyers, independent of signup date. The snapshot cannot distinguish repeat visits from multiple creations. A fixed first-day view from first-1d.csv covers 321 mature December 10–16 signups, 205 attempts by distinct accounts, 198 successful accounts, 71 with multiple successes, 33 opening Checkout and zero buying in 24 hours. Exact 12-day cohort rates are unavailable.

**Model failures** from selection.csv, December 10–16 versus enclosing December 3–16 respectively. Lyria 3.5 3/62 (4.84%) and 3/111 (2.70%), Pro Preview 36/271 (13.28%) and 61/331 (18.43%), Clip Preview 15/93 (16.13%) and 40/135 (29.63%). Exactly three 3.5 failures fall inside the baseline. No exact 12-day model denominators or rates. Routing differs.

**Acquisition** from ga-days.csv, ga-sessionSourceMedium.csv and AUDIT.md §11 covers December 10–16 GA dates only. The daily session rows total 940. Separate source reporting includes 444 Google CPC, 240 ChatGPT, 162 direct and 22 Google organic sessions. GA saw 424 signup events for 393 users and two purchase events worth $5.98 against four Stripe charges worth $11.96. GA identity, consent and day boundaries differ. Both buyers lack usable campaign tags. No reliable 12-day attribution, channel conversion, CAC or profit. Visibility, price resistance and satisfaction are hypotheses.

## December 13 refund trace

Read-only Stripe retrieval and a read-only application transaction confirmed one $2.99 USD payment on that UTC day. The Admin full-refund start and request audit records exist. The recorded provider response was succeeded. The stored refund reference retrieves a succeeded full refund matching the order's payment intent, amount and currency. The paid order has empty refund status, amount, reason, reference and time. One matching stripe_payment grant of 50 credits belongs to that order and account. No order-linked reversal or second grant. No other local order uses that refund reference.

* 08:15:00 UTC — the only retained HTTPS request to the site webhook on December 13 local time returned 200. The signed payment success was processed at that time.
* 08:16:27 UTC — Stripe emitted charge.refunded and refund.created.
* 08:18:36 UTC — Stripe emitted refund.updated (succeeded) and charge.refund.updated. None of the four event IDs exists in the local webhook store. Zero pending deliveries does not prove receipt.
* The sole listed live endpoint matches the site and /webhooks/stripe, currently enabled and created May 25. Its current list covers payment intents and Checkout only. No wildcard, charge.refunded, refund.updated, charge.dispute.created or charge.dispute.closed. Its historical configuration and Stripe delivery attempt history are unavailable here.

**Conclusion.** The application records a request and relies on a later event for finality. No refund reached the retained intake path. The subscription gap explains why this configuration cannot deliver the expected update and is the strongest historical explanation. Exact historical subscription state and possible upstream delivery failures remain unproven. No evidence of a failed refund, rejected duplicate or worker failure for these IDs.

PaymentService and Admin PaymentController record the request separately from final state. WebhookController verifies signatures and deduplicates by event ID, including a unique collision check. ProcessWebhookJob skips processed and unverified rows. A received duplicate does not repair an unprocessed row. AdjustPurchasedCreditsAction locks the order and checks the reversal ledger. Distinct event IDs can still revisit metadata. A normal full refund can reverse credits even into a negative balance. A charge event can supply a charge identifier instead of a refund identifier. TopUpCreditsAction refuses another grant for nonpending orders. Do not replay events or simply enable subscriptions.

## Isolated proposal and production approval boundary

Private candidate only. No public entry point, migration, queue dispatch or external call added. The operator action is limited to the December 13 USD 299-cent exception. It requires a freshly retrieved Stripe Refund matched to the audited Admin request, date, intent, exact full amount, sole original 50-credit grant and unchanged paid state. In one locked transaction it sets status and refund_status to refunded, refund_amount_cents to 299, stripe_refund_id to the verified refund reference, refunded_at to the Stripe refund creation time, and refund_reason to the specific credits-preserved marker. Standard updated_at changes and one system reconciliation audit entry records the disposition. No customer or ledger update. Identical reruns return without writing.

The companion guard under the order lock protects that marked terminal record from subsequent adjustments. Late payment success cannot regrant. The marker must stay intact. New disputes for this exception require independent manual review since the guard leaves financial fields unchanged. Normal webhook policy for unrelated orders is unchanged. This patch addresses the single discrepancy only. It does not fix future delivery gaps or protect against a reversal already applied before reconciliation.

**Separate approvals required**

1. Review the candidate and confirm the entitlement decision. Before any application, verify live account and fresh provider status, check for intervening events or disputes, capture a restricted before-image and confirm the grant. Stop on any mismatch. Approve deploying the guard and action together, reloading affected workers and verifying the guard before invoking the action once for this order. Preserve the credits and check the audit, ledger, order, financial totals and paid-only eligibility effects. A later deployment requires standard smoke, live checks and role-specific evidence.
2. Separately decide future refund intake and credit policy. Review charge.refunded and refund.updated subscriptions only after a safe no-debit intake design and tests for future orders. Review charge.dispute.created and charge.dispute.closed separately. No changes to payment methods, replay or Stripe financial actions are necessary for the local exception.

**Rollback.** Before commit, a failed check or insert aborts the transaction. After commit, pause affected processing under separate authorization. Compare the locked order with the recorded post-image, ledger and later events. If unchanged and explicitly approved, restore only the prior order fields and timestamp from the before-image, append a compensating audit record and flag the reopened mismatch. Never delete audit history, reverse Stripe or edit credits. Stop for manual reconciliation on intervening activity. Keep the guard while the exception remains. Restore previous code and reload workers only when safe. Reverify financial parity, smoke and live behavior. No endpoint rollback applies to this candidate.

## Verification and diff review

Isolated SQLite in memory with fake transport and null logging. Payments suite passed 43 tests / 428 assertions. Synthetic fixtures verified repeat execution, distinct and repeated event IDs, delayed payment, partial and full refund, won/lost dispute and grant preservation. Wrong ID, intent, amount, currency, status, date, ledger or changed order failed closed. The synthetic balance stayed at four and the original ledger stayed identical. This verifies sequential delivery after correction. SQLite cannot establish production locking under simultaneous MySQL traffic.

[Core smoke · all 104 PASS lines](SMOKE.txt) includes 86 tests / 3,590 PHP assertions. Initial Playwright startup lacked libatomic. Reran the complete unchanged script using existing system Node and Chromium. No infrastructure change. Candidate adds one action, one adjustment guard and two tests with a fixture. No application or test blocks removed. Original roadmap v1.0 preserved verbatim alongside its active successor. Records are additive, including the pre-existing Studio entry. No UI copy or screenshot change.
