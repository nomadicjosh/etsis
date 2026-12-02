<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'reconcile_correction' => trans('Qualify corrected COD disbursement values'),
    'reconcile_correction_help' => trans('Compare the explicitly corrected federal values with genuine local credits ' .
        'and reductions. Original submissions and COD correction codes remain recorded. This qualification changes ' .
        'no money, eligibility decision or bank outcome.'),
    'response_id' => trans('Actual corrected federal response'),
    'source_kind' => trans('Federal response source'),
    'correction_sources' => ['school' => trans('Response to the original school file'),
        'web' => trans('Independent COD web response')],
    'correction_values' => trans('Explicit corrected federal values'),
    'correction_current' => trans('Corrected checkpoint qualification matches current federal and financial sources'),
    'correction_stale' => trans('Corrected checkpoint requires renewed reconciliation'),
    'correction_echo' => trans('Conflicting echoed original fields'),
    'correction_statuses' => ['complete' => trans('Complete corrected values; financial qualification required'),
        'incomplete' => trans('Corrected values are incomplete'), 'unsupported' => trans('Unsupported corrected field'),
        'contradictory' => trans('Conflicting federal values')],
    'correction_flags' => [
        'source_qualified' => trans('I verified this actual corrected response and its original ' .
            'student, school and year.'),
        'inventory_qualified' => trans('I verified complete federal processing history, ' .
            'actual predecessor and school ' .
            'counter, including the disposition of every observed response.'),
        'correction_qualified' => trans('I verified the explicit corrected values, program and ' .
            'enrollment facts against ' .
            'qualified institutional evidence. Echoed originals and reported values are not corrections.'),
        'net_qualified' => trans('I verified the corrected amount against genuine paired credits and reductions, ' .
            'preserving the original group, disbursement date and period.'),
        'eligibility_qualified' => trans('I independently verified current eligibility and the applicable award-year ' .
            'rules. A COD correction does not create eligibility.'),
        'bank_separate_qualified' => trans('I verified bank outcomes and original-return reconciliation separately.'),
        'qualified' => trans('I authorize this exact corrected checkpoint qualification and private reason.'),
    ],
];
