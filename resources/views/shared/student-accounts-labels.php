<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

return [
    'title' => trans_html('Your student accounts'),
    'refresh' => trans_html('Refresh balances and accounts'),
    'loading' => trans_html('Loading your current accounts and balances…'),
    'failed' => trans_html('Your accounts could not be refreshed. Retry the current account overview.'),
    'retry' => trans_html('Retry account overview'),
    'denied' => trans_html(
        'Private account details have been cleared because access or the selected account could not be verified. '
        . 'Refresh balances and accounts to check your current access.'
    ),
    'no_accounts' => trans_html('A clear starting point.'),
    'no_accounts_help' => trans_html(
        'Student account statements will appear when the institution opens an account for you.'
    ),
    'statement' => trans_html('View statement'),
    'statement_payment_missing' => trans_html('That payment could not be matched in the current statement.'),
    'back_payment_activity' => trans_html('Back to payment activity'),
    'statement_title' => trans_html('{term} — account statement'),
    'neutral' => trans_html('Student account'),
    'statement_loading' => trans_html('Loading the selected account’s statement…'),
    'statement_failed' => trans_html('Your statement could not be read. Retry this account when ready.'),
    'statement_retry' => trans_html('Retry account statement'),
    'pay' => trans_html('Pay bill'),
    'payment_title' => trans_html('Paying your student bill'),
    'payment_loading' => trans_html('Checking the selected account’s balance and payment options…'),
    'payment_failed' => trans_html('Payment options could not be checked. Retry this account when ready.'),
    'payment_retry' => trans_html('Retry payment options'),
    'payment_unavailable' => trans_html(
        'Online payment setup is not yet available. '
        . 'Contact student accounts for the institution’s current payment options.'
    ),
    'statement_help' => trans_html('Your balance and payment history remain available in your statement.'),
    'entry' => trans_html('Entry'),
    'amount' => trans_html('Amount'),
    'status' => trans_html('Status'),
    'entries' => trans_html('Your student account entries'),
    'source_unknown' => trans_html('Detailed charge source not recorded'),
    'entry_balance_forward' => trans_html('Balance brought forward'),
    'price' => trans_html('{credits} credits × {rate} per credit'),
    'payment_link' => trans_html('For payment {payment} · {amount}'),
    'payment_source_title' => trans_html('Payment linked to this refund'),
    'payment_source_amount' => trans_html('Original payment amount'),
    'payment_source_status' => trans_html('Original payment status'),
    'payment_refund_total' => trans_html('Total refund amount'),
    'payment_refund_status' => trans_html('Refund status'),
    'payment_refund_share' => trans_html('Part of the refund linked to this payment'),
    'payment_linked_refunds' => trans_html('Current refunds linked to this receipt'),
    'payment_source_back' => trans_html('Back to account statement'),
    'payment_source_unavailable' => trans_html('The original payment cannot be matched in this statement.'),
    'payment_source_help' => trans_html(
        'These are recorded account entries. They do not confirm when money reached a bank account.',
    ),
    'entry_charge' => trans_html('charge'),
    'entry_charge_credit' => trans_html('charge credit'),
    'entry_payment' => trans_html('payment'),
    'entry_refund' => trans_html('refund'),
    'refund_source_unknown' => trans_html('Original payment is unknown'),
    'reversed' => trans_html('Reversed'),
    'posted' => trans_html('Posted'),
    'balances_help' => trans_html(
        'Balances are shown separately by account and currency. '
        . 'A payment appears after it has been verified by the provider.'
    ),
    'checkout_returned' => trans_html(
        'Welcome back. Returning from checkout does not confirm payment; your statement updates after verification.'
    ),
    'checkout_cancelled' => trans_html(
        'Checkout was cancelled. You can review your statement or start again when you’re ready.'
    ),
];
