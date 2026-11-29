# Card and ACH choices for a term account

Institutions can offer **Credit or debit card** and **ACH bank debit** together for a USD student term account. Students and authorized shared payers choose one before starting hosted checkout. [Application and official-transcript fees](ach-service-fees.md) now also offer card/ACH choices through their own fee gate.

## Offer both methods

1. Prepare the [student accounting mapping and periods](student-ledger-accounting.md), then create a reviewed [card connection](payment-gateways.md) and [ACH connection](ach-bank-payments.md). Each retains its own merchant and clearing asset. Both must be enabled, use USD and have the same live/test mode. ACH capability must be available on its merchant.
2. Open **Student accounts → Payment gateways → Payment routing → Assign payment route**. Select **Student account · Tuition and fees** and USD.
3. Choose the primary **Payment connection**, then select the other method under **Additional payment method**. A route supports one card connection and one bank connection. An additional connection of the same method is refused. The primary controls display order; it does not silently choose for the customer when both are offered.
4. Enter a reason, review both merchant/mode/clearing summaries, and confirm. Changing either selection clears the review. A changed route or either changed connection requires a new review before acceptance.
5. Qualify both methods using the existing [server worker and provider procedures](ach-bank-payments.md#configure-a-bank-connection) before enabling live collection.

Choose **No additional payment method** to offer only the primary. Removing the primary disables the route and removes its additional selection. Disabling a connection removes that method from new customer choices; another valid enabled method remains available. Removing a method does not cancel or redirect earlier checkouts.

## Choose, review and resume

In the portal, use **Student accounts → Pay bill**. An external payer uses the student's [term-bound shared link](third-party-payments.md). Choose a method, enter a positive amount within the available balance, and select optional receipt delivery. **Review payment** shows the method, amount, timing and receipt choices before **Continue to secure checkout**. With two methods, a choice is required. With one, that method is displayed. Editing any choice clears the earlier review.

An open checkout resumes its original method, amount, connection, clearing assignment and receipt choices. It cannot switch to the other method by reusing its payment identifier or by clicking Pay bill again. Staff routing changes apply to new checkouts. Resolve or finish the earlier attempt through [Payment activity](payment-capture.md#recover-uncertain-or-delayed-outcomes) before starting another owner checkout. A payer can resume only that browser's original attempt, subject to the existing shared-link rules.

Both methods share one protected account budget. Card payments retain authorization followed by a final balance-limited capture or cancellation. ACH reserves its entire original amount before admitting the hosted URL and waits for authenticated bank success or failure; processing money does not clear the bill. For example, with $123.45 owed and an $80.00 bank debit reserved, a competing $60.00 card authorization can capture at most $43.45. Each actual receipt uses its original clearing asset.

These separate contracts follow Stripe's [manual-capture limitations](https://docs.stripe.com/payments/place-a-hold-on-a-payment-method) and [delayed ACH confirmation](https://docs.stripe.com/payments/ach-direct-debit), reviewed November 29, 2026. ACH does not support the card authorization/manual-capture flow.

## Privacy, history and acceptance

Customer method lists contain only `card` and/or `ach`. Merchant identifiers, connection IDs, credentials, provider bodies and bank details stay out of those responses and browser storage. Existing owner/link authorization, current staff setup and ledger duties, CSRF, private/no-store responses and access-loss handling apply.

New term-account checkout events retain their actual selected method in the existing protected `payment_checkout` stream in `sis_history_events`. Encrypted operational bindings retain the exact connection and route revision. Final source checks protect new staging; later reconciliation uses the original retained contract. Earlier events and bindings without these fields remain unchanged and receive no inferred historical choice. This adds no schema, event family, parallel journal, report or notification category.

External refund/cancellation tools, other providers, recurring debits, independent provider/bank/institutional acceptance and wider load qualification remain separate roadmap work. Automated checks use fictional providers and do not enable real collection or establish production readiness.
