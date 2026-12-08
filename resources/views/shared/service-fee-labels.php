<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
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
    'capture_reserve' => trans('Online capture reserved'),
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
    "quoted" => trans("Quoted fee"),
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
    "owner_empty_page" => trans("No fees for this service on this page. You can still browse available pages."),
    "payment" => trans("Record received payment"),
    "waive" => trans("Review fee waiver"),
    "refund" => trans("Record completed refund"),
    "method" => trans("Payment method"),
    "reference" => trans("Receipt reference (optional)"),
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
    "overpaid" => trans(
        "Payments exceed the quoted fee. Contact the institution to review the excess.",
    ),
];
