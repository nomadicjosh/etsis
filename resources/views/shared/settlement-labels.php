<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    "created_on" => trans("Provider transaction date (UTC)"),
    "available_on" => trans("Provider availability date (UTC)"),
    "account" => trans("Account"),
    "debit" => trans("Debit"),
    "credit" => trans("Credit"),
    "effects" => trans("Reviewed journal lines"),
    "history" => trans("Earlier reconciliation decisions"),
    "earlier_journal" => trans("Open earlier reconciliation journal"),
    "title" => trans("Processor reconciliation"),
    "intro" => trans(
        "Review actual processor costs, fee credits and bank-matched payouts. Original student "
        . "payments stay at their gross amounts.",
    ),
    "inspect" => trans("Inspect a provider item"),
    "inspect_help" => trans(
        "Use one exact balance transaction or payout reference from the provider. This reads "
        . "the item without initiating a payment or bank transfer.",
    ),
    "connection" => trans("Payment connection"),
    "kind" => trans("Provider reference type"),
    "transaction" => trans("Balance transaction"),
    "payout" => trans("Bank payout"),
    "payment_fee" => trans("Posted payment processing fee"),
    "provider_fee" => trans("Processor fee or credit"),
    "reference" => trans("Provider reference"),
    "fetch" => trans("Inspect provider item"),
    "more" => trans("Load more choices"),
    "empty" => trans("No reconciled provider items yet."),
    "back" => trans("Back to reconciliations"),
    "back_record" => trans("Back to reconciliation"),
    "view" => trans("View reconciliation"),
    "record" => trans("Reconciliation details"),
    "source" => trans("Verified provider item"),
    "gross" => trans("Provider gross amount"),
    "fee" => trans("Provider fee"),
    "net" => trans("Provider net balance movement"),
    "date" => trans("Accounting date"),
    "reason" => trans("Reason for this reconciliation"),
    "asset" => trans("Processor clearing asset"),
    "expense" => trans("Processing expense account"),
    "bank" => trans("Matched bank asset"),
    "bank_reference" => trans("Matched bank entry reference"),
    "bank_help" => trans(
        "Match the actual bank entry before confirming. Provider paid status alone does not "
        . "establish bank reconciliation.",
    ),
    "original_asset" => trans(
        "This payment uses the clearing asset retained by its original captured receipt.",
    ),
    "unrecorded" => trans(
        "I verified that this provider item has no other active accounting entry.",
    ),
    "review" => trans("Review reconciliation"),
    "confirm" => trans("Confirm reconciliation"),
    "review_title" => trans("Review the accounting effects"),
    "journal" => trans("Open reconciliation journal"),
    "correct" => trans("Offset this reconciliation"),
    "correct_help" => trans(
        "This records an opposite journal on the chosen open accounting date. The original "
        . "decision and journal remain unchanged.",
    ),
    "reconcile" => trans("Reconciled"),
    "corrected" => trans("Offset recorded"),
    "again" => trans("Review a replacement reconciliation"),
    "zero" => trans(
        "No processing fee was charged. Confirming retains the checked source without posting a journal.",
    ),
    "saved" => trans("Reconciliation recorded."),
    "denied" => trans(
        "Reconciliation access is unavailable. Refresh or contact an administrator.",
    ),
    "choose" => trans("Choose an account"),
    "test" => trans("Test mode"),
    "live" => trans("Live mode"),
    "currency" => trans("Currency"),
    "more_actions" => trans("Reconciliation actions"),
];
