<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('General Ledger report'),
    'help' => trans('Choose a currency and inclusive original posting dates. This report shows current retained '
        . 'postings and reversals for those dates. It is an activity report; it does not calculate opening balances '
        . 'or a balance as of an earlier recording time.'),
    'reversals' => trans('A reversal offsets its original journal on the original posting date. Details show when '
        . 'each decision was recorded. Account names are the current chart labels.'),
    'currency' => trans('Report currency'),
    'start' => trans('First posting date'),
    'end' => trans('Last posting date'),
    'run' => trans('Run ledger report'),
    'refresh' => trans('Refresh ledger report'),
    'back' => trans('Back to ledger summary'),
    'back_detail' => trans('Back to ledger detail'),
    'back_filters' => trans('Change report dates or currency'),
    'summary' => trans('Account activity summary'),
    'detail' => trans('Account transaction detail'),
    'account' => trans('Ledger account'),
    'debits' => trans('Debits'),
    'credits' => trans('Credits'),
    'net' => trans('Net debit / (credit)'),
    'totals' => trans('All account activity totals'),
    'minor' => trans('{currency} {minor} minor units; decimal precision is unknown'),
    'details' => trans('View account activity'),
    'journal' => trans('View journal'),
    'reference' => trans('Journal reference'),
    'posted' => trans('Original posting date'),
    'recorded' => trans('Recorded at'),
    'range' => trans('{currency} · {start} through {end}'),
    'movement' => trans('Decision'),
    'posting' => trans('Posting'),
    'reversal' => trans('Reversal'),
    'line' => trans('Journal line'),
    'more' => trans('Next report page'),
    'previous' => trans('Previous report page'),
    'count' => trans('{count} accounts with activity'),
    'detail_count' => trans('{count} transaction lines'),
    'empty' => trans('No ledger activity exists for these dates and currency.'),
    'loading' => trans('Verifying ledger activity…'),
    'error' => trans('The report is unavailable. Run it again after resolving the reported problem.'),
    'denied' => trans('Your current permissions do not allow this ledger report.'),
];
