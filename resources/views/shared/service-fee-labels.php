<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'assisted_pending' => trans(
        'The original fee still needs attention. Keep this drawer open while the fee is resolved in another tab, '
        . 'then check again.'
    ),
    'assisted_back' => trans('Return to application setup'),
    'application_used' => trans(
        'This fee was already used for a submitted application. Refresh your application status to check it.'
    ),
    'application_recheck' => trans('Recheck application fee'),
    'application_changed' => trans(
        'Your application has not been submitted. The fee needs attention. '
        . 'Keep this page open to retain your answers until you can review them again.'
    ),
    'application_checking' => trans('Checking your application fee…'),
    'application_unavailable' => trans('The fee could not be checked. Try again from this page.'),
    'application_resumed' => trans('The fee is cleared. Review your answers again before submitting.'),
    'waiver_number' => trans('Waiver number'),
    'waiver_trace' => trans('View original waiver'),
    'waiver_link' => trans('Original fee waiver'),
    'decision_number' => trans('Fee decision'),
    'payment_number' => trans('Payment number'),
    'payment_trace' => trans('View original payment'),
    'payment_link' => trans('Original fee payment'),
    'payment_details' => trans('View payment breakdown'),
    'payment_refunds' => trans('Completed refunds for this payment'),
    'payment_returns' => trans('Verified bank returns for this payment'),
    'payment_changes' => trans('Refunds, account credits and bank returns for this payment'),
    'payment_left' => trans('Net from this payment after this decision'),
    'payment_then' => trans('Net from this payment immediately after this decision'),
    'payment_net' => trans('Net from this payment'),
    'history_return' => trans('Back to fee history'),
    'decision_reference' => trans('Fee decision reference'),
    'decision_keep' => trans('Keep this reference to verify the decision after closing this tab.'),
    'decision_find' => trans('Find recorded fee decision'),
    'decision_clear' => trans('Clear fee receipt'),
    'decision_missing' => trans('No matching recorded decision was found for this fee and reference.'),
    'decision_failed' => trans('The receipt could not be verified. Check this reference again.'),
    'decision_saved' => trans('Recorded fee decision'),
    'decision_payment' => trans('Payment received'),
    'decision_void_waiver' => trans('Waiver corrected and balance reopened'),
    'void_waiver' => trans('Correct a mistaken waiver'),
    'waiver_reference' => trans('Original waiver reference'),
    'waiver_reopen' => trans('Balance after correction'),
    'waiver_changed' => trans('The waiver has changed. Open the current fee and review the waiver again.'),
    'waiver_correction' => trans(
        'This removes the waiver from an unused fee. The student or applicant must clear the remaining balance '
        . 'before submission. All payments and the original waiver stay in history.'
    ),
    'decision_waive' => trans('Balance waived'),
    'decision_refund' => trans('Refund recorded'),
    'decision_net' => trans('Payments less refunds, account credits and returns at that time'),
    'decision_date' => trans('Recorded on'),
    'decision_original' => trans('This receipt shows the original decision. Check the current fee for later changes.'),
    'decision_compare' => trans('Compare with the current fee'),
    'decision_current' => trans('Current fee balance'),
    'refundable' => trans('Available to refund'),
    'refund_net' => trans('Net payments on this fee after the refund'),
    'payment_quote' => trans('Fee at the time of the payment'),
    'payment_due' => trans('Remaining fee after the payment'),
    'payment_excess' => trans('Excess on this fee after the payment'),
    'waive_quote' => trans('Fee at the time of the waiver'),
    'waive_due' => trans('Remaining payment after the waiver'),
    'void_waiver_quote' => trans('Fee at the time of the waiver correction'),
    'void_waiver_due' => trans('Remaining payment after the waiver correction'),
    'bank_return_quote' => trans('Fee at the time of the bank return'),
    'bank_return_due' => trans('Remaining payment on this fee after the bank return'),
    'bank_return_excess' => trans('Excess payment on this fee after the bank return'),
    'refund_quote' => trans('Fee at the time of the refund'),
    'refund_waived' => trans('A waiver covered the remaining fee at that time.'),
    'refund_applied' => trans('The fee had already been used for an accepted request or application.'),
    'refund_due' => trans('Remaining payment on this fee after the refund'),
    'refund_excess' => trans('Excess payment on this fee after the refund'),
    'refund_left' => trans('Remaining on this receipt after the refund'),
    'draft_quote_changed' => trans(
        'The assessed fee changed while this draft was open. Nothing was recorded from this draft. '
        . 'Return to the current fee and verify the amount and currency before starting again.'
    ),
    'original_draft' => trans('Unsubmitted draft under the previous quote'),
    'refund_changed' => trans('The original receipt is no longer available for a refund. Review the current fee.'),
    'check_saved' => trans('Check recorded fee decision'),
    'unverified' => trans('Could not verify this decision. Check again or retry the original request.'),
    'reload_fee' => trans('Reload current fee'),
    'policy_refresh' => trans('Refresh current fee policy'),
    'policy_current' => trans('Current fee policy'),
    'policy_unavailable' => trans('The fee policy could not be read. Retry the current policy.'),
    'policy_uncertain' => trans('Check the current fee policy before saving this draft again.'),
    'policy_matches' => trans('The current fee policy matches this draft.'),
    'policy_draft' => trans(
        'The current fee policy differs from this draft. Review the current figures before saving.'
    ),
    'saved_fee' => trans('The decision was recorded. Reload the current fee to see the updated balance.'),
    'method_choose' => trans('Choose a payment method'),
    'method_card' => trans('Credit or debit card'),
    'method_ach' => trans('ACH bank debit'),
    'method_help' => trans('Choose one of the methods offered for this fee.'),
    'review_payment' => trans('Review payment'),
    'review_checkout' => trans('Review fee payment'),
    'card_help' => trans('Your card is authorized first. The server verifies the remaining fee before capture.'),
    'bank_help' => trans(
        'Bank payments can take several business days. This fee stays unpaid until the server verifies receipt. '
        . 'Pending debits reserve the amount and cannot be started again.',
    ),
    'resume_checkout' => trans('Resume original checkout'),
    'waiting_payment' => trans('A payment is being verified. Open Payment activity for its current state.'),
    'bank_returns' => trans('Verified bank returns'),
    'bank_return' => trans('Verified bank payment return'),
    'return_help' => trans(
        'A bank payment was returned. The original payment, earlier refunds and accepted request remain recorded. '
        . 'Contact the institution to resolve the remaining fee.',
    ),
    'unavailable' => trans('Online payment is currently unavailable for this fee.'),
    'denied' => trans('Your access to this fee changed. Reopen it after signing in again.'),
    'payment_activity' => trans('Payment activity'),
    'accounting_retained' => trans('Automatic journals use the accounting setup retained by this quote.'),
    'accounting_unmapped' => trans(
        'This quote has no automatic GL mapping. Later setup does not change its accounting.'
    ),
    'capture_reserve' => trans('Online payment reserved'),
    'capture_progress' => trans('Online capture verification'),
    "title" => trans("Application and transcript fees"),
    "policies" => trans("Service fee policies"),
    "application" => trans("Application fee"),
    "transcript" => trans("Official transcript fee"),
    "policy_help" => trans(
        "Fees are optional. Enter zero to disable a fee for new assessments. Existing quotes " .
        "retain their amount, currency and waiver policy. Unofficial transcripts remain free.",
    ),
    "amount" => trans("Amount"),
    "currency" => trans("Currency"),
    "waivers" => trans("Allow reasoned staff waivers"),
    "save" => trans("Save policy"),
    "back" => trans("Back to record"),
    "back_fees" => trans("Back to fees"),
    "prepare" => trans("Prepare a fee"),
    "program" => trans("Academic program"),
    "term" => trans("Entry term"),
    "student" => trans("Student record"),
    "person_help" => trans(
        "Prepare a quote for this person, then record an actual payment or authorized waiver. " .
        "Application fees apply to one program and entry term; transcript fees apply to one " .
        "official request.",
    ),
    "empty" => trans("No service fees found."),
    "free" => trans("No fee is required for this selection."),
    "more" => trans("Load more fees"),
    "open" => trans("View fee"),
    "retained_quote" => trans("The fee policy has changed. This assessment keeps its original amount and currency."),
    "quoted" => trans("Quoted fee"),
    'gross_payments' => trans('Total payments received'),
    'completed_refund_total' => trans('Total completed refunds'),
    'bank_return_total' => trans('Total verified bank returns'),
    'applied_refund_help' => trans(
        'The accepted application or transcript request is still recorded after the refund.'
    ),
    "paid" => trans("Net payments"),
    "remaining" => trans("Remaining payment"),
    "cleared" => trans("Fee cleared"),
    "due" => trans("Payment required"),
    "waived" => trans("Authorized waiver"),
    "used" => trans("Applied to the accepted request"),
    "pending" => trans(
        "Ready for the selected application or transcript request",
    ),
    "pay" => trans("Pay securely"),
    "refresh" => trans("Refresh payment status"),
    "checkout_help" => trans(
        "Payment is confirmed by the server. Returning from checkout alone does not clear this " .
        "fee. Refresh its status if confirmation is still pending.",
    ),
    "contact" => trans(
        "Contact the institution if you need help with payment or a fee waiver.",
    ),
    "resume" => trans("Resume application"),
    "history" => trans("Fee decision history"),
    "more_history" => trans("Earlier decisions"),
    "owner_loading" => trans("Reading service fee records…"),
    "owner_loaded" => trans("Service fee records loaded."),
    "owner_failed" => trans("The fee records could not be read. Retry the same request."),
    "owner_retry" => trans("Retry fee read"),
    "owner_keep" => trans("Keep the last loaded fee view"),
    "owner_refresh" => trans("Refresh this fee view"),
    "owner_previous" => trans("Previous page"),
    "owner_limit" => trans("The page limit was reached. Return to an earlier page."),
    "owner_missing" => trans("That fee is no longer on this page."),
    "owner_denied" => trans("Private workflow details have been cleared because access is unavailable."),
    "owner_back" => trans("Back to fee list"),
    "owner_no_history" => trans("No fee decisions on this page."),
    'application_selected' => trans('Showing the current status of the application linked to this fee.'),
    'open_application' => trans('View the application for this fee'),
    'open_request' => trans('View transcript request status in a new tab'),
    'assessment_reference' => trans('Fee assessment reference'),
    'open_assessment' => trans('Open original fee assessment'),
    'find_assessment' => trans('Find fee by reference'),
    'assessment_invalid' => trans('Enter a 26-character fee assessment reference.'),
    'person_fee_missing' => trans('No matching fee was found for this person.'),
    'assessment_missing' => trans('No matching fee was found for this service.'),
    'assessment_return' => trans('Return to the previous fee page'),
    "payment" => trans("Record received payment"),
    "waive" => trans("Review fee waiver"),
    "refund" => trans("Record completed refund"),
    "method" => trans("Payment method"),
    "reference" => trans("Receipt reference (optional)"),
    "reassess" => trans("Review fee reassessment"),
    "decision_reassess" => trans("Fee reassessed"),
    "reassess_help" => trans(
        "Use the current published policy for this unapplied assessment. Existing receipts stay recorded. "
        . "Any excess stays on this fee until a separate completed refund is recorded."
    ),
    "reassess_due" => trans("Remaining fee after reassessment"),
    'reassess_block_applied' => trans('The accepted service keeps its original fee assessment.'),
    'reassess_block_currency' => trans(
        'Recorded payments keep their original currency. This fee cannot be reassessed.'
    ),
    'reassess_block_owner' => trans('Reassessment requires the account that was linked when the fee was assessed.'),
    'reassess_block_activity' => trans('Checkout or provider payment history prevents fee reassessment.'),
    'reassess_block_waiver' => trans('An active waiver prevents fee reassessment.'),
    'reassess_block_waiver_currency' => trans('A corrected waiver must keep its original currency.'),
    "reassess_excess" => trans("Excess payment after reassessment"),
    "reassess_previous" => trans("Previous quote"),
    "reassess_new" => trans("New quote"),
    "published_quote" => trans("Currently published fee"),
    "reassess_waivers_allowed" => trans("Waivers allowed"),
    "reassess_waivers_disallowed" => trans("Waivers unavailable"),
    "reassess_changed" => trans("The fee or newer policy is no longer available for reassessment. Return to the fee."),
    "refund_duplicate" => trans("This completed refund reference is already recorded for the selected payment."),
    "refund_reference" => trans("Completed refund reference"),
    "refund_help" => trans(
        "Record a refund already completed through the institution's payment process. This does " .
        "not send money or cancel an accepted application or transcript request.",
    ),
    "receipt_help" => trans(
        "Record money actually received. Use a receipt reference only; never enter card numbers, " .
        "bank details or credentials.",
    ),
    "reason" => trans("Reason"),
    "review" => trans("Review decision"),
    "confirm" => trans("Confirm decision"),
    "edit" => trans("Back to fee"),
    "review_help" => trans(
        "Review this decision before confirming. The amount, policy and recorded balance must still match.",
    ),
    "recorded" => trans("Decision recorded."),
    "payments" => trans("Received payments"),
    "refunds" => trans("Completed refunds"),
    "receipt" => trans("Original payment"),
    "cash" => trans("Cash"),
    "check" => trans("Check"),
    "card" => trans("Card"),
    "bank_transfer" => trans("Bank transfer"),
    "wire_transfer" => trans("Wire transfer"),
    "money_order" => trans("Money order"),
    "paypal" => trans("PayPal"),
    "other" => trans("Other"),
    "assess" => trans("Fee assessed"),
    "apply" => trans("Fee applied"),
    "continue" => trans("Continue to application"),
    "transcript_help" => trans(
        "Any required fee must be cleared before requesting an official transcript. The registrar" .
        " then reviews your request and arranges delivery.",
    ),
    "minor_error" => trans("Enter a valid amount in this currency."),
    'excess_on_fee' => trans('Excess payment on this fee'),
    'credit' => trans('Move to student account'),
    'decision_credit' => trans('Moved to student account'),
    'credits' => trans('Moved to the student account'),
    'credit_total' => trans('Total moved to the student account'),
    'credit_account' => trans('Student account for term'),
    'credit_account_reference' => trans('Student account'),
    'credit_help' => trans(
        'This moves money already paid on this fee to the student\'s account as a credit. No money is returned '
        . 'to the payer. The original payment and fee stay recorded, and an accepted application or transcript '
        . 'request is not cancelled.'
    ),
    'credit_summary_help' => trans(
        'Money moved to the student account is a credit on that account, separate from completed refunds.'
    ),
    'credit_changed' => trans(
        'The receipt or student account is no longer available for this credit. Review the current fee.'
    ),
    'credit_quote' => trans('Fee at the time of the credit'),
    'credit_due' => trans('Remaining payment on this fee after the credit'),
    'credit_excess' => trans('Excess payment on this fee after the credit'),
    'credit_left' => trans('Remaining on this receipt after the credit'),
    'credit_net' => trans('Net payments on this fee after the credit'),
    'credit_block_no_student' => trans(
        'Only a person with a student record can receive account credit. Record a completed refund instead.'
    ),
    'credit_block_no_account' => trans(
        'The student has no account in this fee\'s currency. Open one before moving money to it, or record a '
        . 'completed refund.'
    ),
    'credit_block_accounting' => trans(
        'This fee has no accounting assignment for the active ledger, so it cannot become account credit. '
        . 'Record a completed refund instead.'
    ),
    'payment_credits' => trans('Moved to the student account from this payment'),
    'excess_title' => trans('Resolve the excess payment'),
    'excess_help' => trans('Return or move exactly the excess on this fee:'),
    'excess_split' => trans(
        'No single receipt covers the whole excess. Resolve the rest from another receipt afterward.'
    ),
    'excess_refund' => trans('Record a completed refund of the excess'),
    'excess_credit' => trans('Move the excess to the student account'),
    'service_cancelled' => trans('The transcript request this fee paid for was cancelled.'),
    'service_withdrawn' => trans('The application this fee paid for was withdrawn.'),
    'service_ended_refundable' => trans(
        'Nothing is refunded automatically. Whether to refund the fee is the institution\'s decision; if it '
        . 'applies, record a completed refund or move the money to the student account.'
    ),
    'service_ended_settled' => trans('No paid money remains on this fee to refund.'),
    'void_payment' => trans('Correct a payment recorded in error'),
    'void_refund' => trans('Correct a refund recorded in error'),
    'void_credit' => trans('Correct an account credit recorded in error'),
    'decision_void_payment' => trans('Payment corrected as recorded in error'),
    'decision_void_refund' => trans('Refund corrected as recorded in error'),
    'decision_void_credit' => trans('Account credit corrected as recorded in error'),
    'void_payment_quote' => trans('Fee at the time of the payment correction'),
    'void_payment_due' => trans('Remaining payment on this fee after the payment correction'),
    'void_payment_excess' => trans('Excess payment on this fee after the payment correction'),
    'void_refund_quote' => trans('Fee at the time of the refund correction'),
    'void_refund_due' => trans('Remaining payment on this fee after the refund correction'),
    'void_refund_excess' => trans('Excess payment on this fee after the refund correction'),
    'void_credit_quote' => trans('Fee at the time of the account credit correction'),
    'void_credit_due' => trans('Remaining payment on this fee after the account credit correction'),
    'void_credit_excess' => trans('Excess payment on this fee after the account credit correction'),
    'correctable' => trans('Entries recorded in error'),
    'correctable_help' => trans(
        'Correct a staff entry only when it was recorded by mistake. The original entry stays in fee history, '
        . 'marked as corrected, and a reversing entry undoes its effect. Correct any refund or account credit '
        . 'taken from a payment before the payment itself. Checkout payments and bank returns are resolved '
        . 'through payment reconciliation.'
    ),
    'correct_payment' => trans('Correct payment'),
    'correct_refund' => trans('Correct refund'),
    'correct_credit' => trans('Correct account credit'),
    'correction_help' => trans(
        'This records that the entry was made in error. It moves no money: complete any actual return of money '
        . 'through the institution\'s payment process first. The original entry stays recorded.'
    ),
    'correction_credit_help' => trans(
        'The matching credit on the student account is reversed in the same step. If the credit already paid '
        . 'charges or was refunded from the account, the account shows that amount as due again.'
    ),
    'correction_changed' => trans(
        'This entry can no longer be corrected. Reload the fee to see its current entries.'
    ),
    'correction_entry' => trans('Entry recorded in error'),
    'corrected' => trans('Corrected as recorded in error'),
    'corrected_payment' => trans('Payment'),
    'corrected_refund' => trans('Completed refund'),
    'corrected_credit' => trans('Moved to the student account'),
    'corrected_help' => trans(
        'These entries were corrected as recorded in error. They remain in fee history but no longer count '
        . 'toward the fee.'
    ),
    'payment_corrected' => trans('This payment was corrected as recorded in error'),
    "overpaid" => trans(
        "The excess remains on this fee. Contact the institution to review it for a refund or account credit.",
    ),
];
