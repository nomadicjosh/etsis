<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'allocate_existing' => trans('Allocate part of an earlier manual journal'),
    'allocation_title' => trans('Manual journal allocations'),
    'allocated_amounts' => trans('Amounts assigned to this provider item'),
    'allocation_help' => trans(
        'Assign only this provider item’s exact signed account amounts from a combined manual journal. '
        . 'The allocation must fit its remaining debit and credit amounts. No money is posted.',
    ),
    'allocation_confirmed' => trans(
        'I verified this item belongs to the combined journal and its allocated amounts have not been assigned twice.',
    ),
    'allocation_complete' => trans('Journal fully allocated'),
    'allocation_incomplete' => trans('Journal has unallocated amounts'),
    'allocation_count' => trans('Active allocations: {count}'),
    'allocation_sides' => trans(
        'Remaining debit and credit amounts come from the original recorded journal lines. '
        . 'Each side is tracked independently when allocating costs or credits.',
    ),
    'allocation_certification' => trans(
        'Statement certification requires the whole journal to be allocated. Removing an allocation releases '
        . 'only that item’s amounts and preserves the original journal.',
    ),
    'remaining_amounts' => trans('Unallocated journal amounts'),
    'view_allocation' => trans('View allocation {number}'),
    'association_recorded' => trans('Association decision recorded'),
    'accounting_treatment' => trans('Accounting treatment'),
    'post_new' => trans('Post new accounting'),
    'associate_existing' => trans('Associate an earlier manual journal'),
    'existing_journal' => trans('Earlier manual journal'),
    'existing_confirmed' => trans(
        'I verified this exact earlier journal accounts for this provider item and ' .
        'has no other active association.'
    ),
    'existing_help' => trans(
        'Select the exact manual journal already posted for this item. Its date, ' .
        'currency and complete lines must match. Association records a link and ' .
        'posts no money.'
    ),
    'existing_unavailable' => trans('Unavailable for association'),
    'existing_more' => trans('More recorded journals'),
    'existing_choose' => trans('Choose a recorded journal'),
    'existing_zero' => trans('A zero-cost source requires no journal association.'),
    'existing_amounts' => trans('Original journal amounts already posted'),
    'association_review' => trans('Proposed journal association'),
    'associated' => trans('Earlier journal associated'),
    'unlinked' => trans('Journal association removed'),
    'unlink' => trans('Remove journal association'),
    'unlink_help' => trans(
        'Remove this association while preserving the original manual journal and ' .
        'its money effects. Only this item’s allocation is released; other allocations remain. '
        . 'Resolve the original accounting separately when needed, ' .
        'then deliberately review a replacement.'
    ),
    'existing_changed' => trans(
        'The associated manual journal changed or was reversed. Review the ' .
        'association and original accounting.'
    ),
    'original_date' => trans('Original journal date'),

    'close_retained' => trans('View retained certification'),
    'close_current' => trans('Back to current certification'),
    'close_historical' => trans(
        'Viewing an earlier accounting certification. Review the latest status before taking action.'
    ),
    'close_source_revision' => trans('Retained reconciliation revision'),
    'close_proposed' => trans('Proposed statement accounting decision'),
    'close_title' => trans('Statement accounting certification'),
    'close_open' => trans('View statement certification'),
    'close_certify' => trans('Certify complete statement accounting'),
    'close_reopen' => trans('Reopen statement accounting review'),
    'close_none' => trans('No statement accounting certification has been recorded.'),
    'close_certified' => trans('Complete statement accounting certified'),
    'close_reopened' => trans('Accounting review reopened'),
    'close_stale' => trans('Accounting sources changed. Review and reopen this certification before certifying again.'),
    'close_help' => trans(
        'Certification verifies every supported inventory entry, its accepted ' .
        'reconciliation and journal, and the matched bank payout. It preserves the ' .
        'original review and posts no money. It does not certify a complete provider ' .
        'account statement.'
    ),
    'close_attest' => trans(
        'I reviewed the entire payout inventory, its accounting sources and the ' .
        'actual bank match, including possible earlier manual entries.'
    ),
    'close_history' => trans('Retained accounting certifications and reopenings'),
    'close_back' => trans('Back to statement certification'),
    'close_back_statement' => trans('Back to working statement'),
    'close_reason' => trans('Private certification or reopening reason'),
    'close_review' => trans('Review statement accounting decision'),
    'close_confirm' => trans('Confirm statement accounting decision'),
    'close_count' => trans('Entries in the complete review'),
    'close_checked' => trans('Accounting checked on'),
    "statements" => trans("Automatic payout statements"),
    "statement_connection" => trans("Statement payment connection"),
    "statement_help" => trans(
        "Fetch a paid automatic Stripe payout on the server. Two retrieval passes check its " .
            "inventory and net total. A completion notification arrives when processing finishes. Manual payouts " .
            "cannot supply this inventory. Up to 5,000 entries and twenty working statements per staff member.",
    ),
    "statement_new" => trans("Import a payout statement"),
    "statement_open" => trans("Open working statement"),
    "statement_empty" => trans("No working payout statements yet."),
    "statement_back" => trans("Back to statements"),
    "statement_reference" => trans("Automatic payout reference"),
    "statement_queue" => trans("Queue server retrieval"),
    "statement_collecting" => trans("Retrieving payout entries"),
    "statement_checking" => trans(
        "Checking the retrieved inventory against the provider",
    ),
    "statement_complete" => trans("Inventory and payout total checked"),
    "statement_progress" => trans(
        "{fetched} entries retrieved; {checked} entries checked again.",
    ),
    "statement_job_queued" => trans(
        "Queued for the server worker. You can close this drawer.",
    ),
    "statement_job_running" => trans(
        "The server worker is processing this statement.",
    ),
    "statement_job_completed" => trans("Server retrieval completed."),
    "statement_job_cancelled" => trans(
        "Retrieval stopped. Remove this working copy and queue a new retrieval if needed.",
    ),
    "statement_job_attention" => trans(
        "Retrieval needs attention. Remove this working copy and queue a fresh retrieval.",
    ),
    "statement_refresh" => trans("Refresh statement and matches"),
    "statement_totals" => trans("Checked inventory totals"),
    "statement_payout_total" => trans("Provider payout amount"),
    "statement_match_help" => trans(
        "Matches show current accepted reconciliation sources for this page. " .
            "Refresh after accounting changes. Inventory completion does not approve accounting " .
            "or establish a bank match. " .
            "Refunds, disputes and other unsupported entries still need separate reconciliation.",
    ),
    "statement_bank" => trans("Separate bank payout reconciliation"),
    "statement_match_matched" => trans("Current reviewed source matches"),
    "statement_match_unmatched" => trans("No accepted reconciliation found"),
    "statement_match_offset" => trans(
        "Earlier reconciliation was offset; review a replacement",
    ),
    "statement_match_different" => trans(
        "Accepted source differs from this inventory entry",
    ),
    "statement_match_unsupported" => trans(
        "This entry requires an unsupported reconciliation workflow",
    ),
    "statement_previous" => trans("Previous entries"),
    "statement_stop" => trans("Stop statement retrieval"),
    "statement_remove" => trans("Remove working statement"),
    "statement_remove_help" => trans(
        "Remove this private inventory copy and stop any pending retrieval? " .
            "Accepted reconciliation decisions and journals remain available.",
    ),
    "statement_keep" => trans("Keep working statement"),
    "statement_remove_confirm" => trans("Remove this working copy"),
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
        "Review actual processor costs, fee credits and bank-matched payouts. Original student " .
            "payments stay at their gross amounts.",
    ),
    "inspect" => trans("Inspect a provider item"),
    "inspect_help" => trans(
        "Use one exact balance transaction or payout reference from the provider. This reads " .
            "the item without initiating a payment or bank transfer.",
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
        "Match the actual bank entry before confirming. Provider paid status alone does not " .
            "establish bank reconciliation.",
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
        "This records an opposite journal on the chosen open accounting date. The original " .
            "decision and journal remain unchanged.",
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
