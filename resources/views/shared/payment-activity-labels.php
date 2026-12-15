<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'ach' => trans('ACH bank debit'),
    'bank_reserved' => trans('Bank checkout reserved · No money recorded'),
    'bank_cancelled' => trans('Bank checkout ended or debit failed · No money recorded'),
    'processing' => trans('Bank payment processing · No money recorded'),
    'returned' => trans('Bank payment returned · Original receipt reversed'),
    'return_pending' => trans('Bank return verified · Awaiting reversal posting'),
    'return_review' => trans('Bank-return reconciliation required'),
    'bank_help' => trans(
        'Bank payments can take several business days. A pending debit does not clear the bill. '
        . 'A verified bank return preserves the original receipt and records its reversal.'
    ),
    'title' => trans('Payment activity'),
    'statement' => trans('View account statement'),
    'view_posting' => trans('View posted payment in statement'),
    'view_fee_payment' => trans('View recorded fee payment'),
    'return_activity' => trans('Back to payment activity'),
    'posting_absent' => trans('That payment is unavailable on this activity page.'),
    'back' => trans('Back to record'),
    'intro' => trans(
        'Online payments are recorded only after server verification. Cards use authorization and capture; '
        . 'bank debits reserve the amount while processing.'
    ),
    'held' => trans(
        'An online payment is being finalized. Conflicting balance reductions wait until verification finishes.'
    ),
    'open' => trans('Checkout open · No money recorded'),
    'reserved' => trans('Capture reserved · Verification in progress'),
    'received' => trans('Funds received · Awaiting ledger posting'),
    'paid' => trans('Payment recorded'),
    'cancelled' => trans('Authorization cancelled · No money collected'),
    'expired' => trans('Checkout expired'),
    'review' => trans('Provider reconciliation required'),
    'quoted' => trans('Checkout amount'),
    'capture' => trans('Maximum capture'),
    'received_amount' => trans('Verified received amount'),
    'retry' => trans('Request verification'),
    'refresh' => trans('Refresh payment activity'),
    'queued' => trans('Verification is queued on the server. Refresh this activity after processing.'),
    'verify_failed' => trans('Verification could not be confirmed. Refresh the activity before requesting it again.'),
    'empty' => trans('No online checkouts on this page.'),
    'next' => trans('Next page'),
    'previous' => trans('Previous page'),
    'first' => trans('Start from newest payment activity'),
    'page_bound' => trans('Fifty pages reached. Start from the newest payment activity to continue.'),
    'loading_page' => trans('Loading payment activity…'),
    'read_failed' => trans('Payment activity could not be read. Retry the same page.'),
    'page_retained' => trans('The requested page is unavailable. The last successfully loaded page is still shown.'),
    'retry_read' => trans('Retry payment activity read'),
    'receipt_absent' => trans(
        'The selected receipt is no longer on this page. Start from the newest activity to look again.'
    ),
    'denied' => trans('Payment activity is unavailable with your current access.'),
    'review_help' => trans(
        'Student accounts must reconcile this provider outcome. '
        . 'Requesting verification cannot change the retained capture amount.'
    ),
];
