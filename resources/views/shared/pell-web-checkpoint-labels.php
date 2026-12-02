<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'reconcile_web' => trans('Qualify an observed COD web checkpoint'),
    'reconcile_web_help' => trans('Match an actual accepted web response to its genuine credit group and complete ' .
        'federal processing history. Qualify the last accepted school counter independently. This records no money ' .
        'or submission; bank outcomes and original-return reconciliation remain separate.'),
    'web_id' => trans('Actual accepted COD web response'),
    'last_school_sequence' => trans('Last accepted school-assigned sequence in the complete federal history'),
    'web_school_help' => trans('Enter the independently verified school counter from 0 through 65. Zero means ' .
        'no accepted school-assigned transaction. Do not infer a counter from missing local records.'),
    'web_opening' => trans('No retained earlier checkpoint; qualify the complete external history'),
    'web_current' => trans('Recorded web qualification matches the current accepted group and genuine net credits'),
    'web_stale' => trans('Observed web activity or changed financial sources require renewed reconciliation'),
    'web_flags' => [
        'source_qualified' => trans('I verified this actual accepted web response and original ' .
            'student, school and year.'),
        'inventory_qualified' => trans('I verified complete current federal processing history, including external, ' .
            'web and agency activity, and the disposition of every observed response.'),
        'group_qualified' => trans('I verified the original number, credit group, disbursement date and period.'),
        'net_qualified' => trans('I verified the actual reported net against genuine paired credits and reductions.'),
        'sequence_qualified' => trans('I independently verified the last accepted school counter and actual previous ' .
            'federal sequence; missing local files are not evidence of absence.'),
        'bank_separate_qualified' => trans('I verified bank outcomes separately; COD acceptance does not ' .
            'prove settlement.'),
        'qualified' => trans('I authorize recording this exact financial checkpoint qualification and private reason.'),
    ],
    'web_response' => trans('Review an independent COD web response'),
    'web_response_help' => trans('Select the actual independently obtained web response for this Pell identity. ' .
        'Its own Document ID and federal sequence are retained. This sends no file or money and creates no school ' .
        'disbursement. Local financial reconciliation remains separate.'),
    'web_response_qualified' => trans('I authorize retaining this exact independent federal response without ' .
        'treating it as a school submission or a completed financial reconciliation.'),
    'web_result' => trans('Independent COD web response'),
    'web_accepted' => trans('Observed federal records accepted; local reconciliation remains required'),
    'web_review' => trans('Observed federal records require reconciliation'),
    'web_document' => trans('Independent web response Document ID'),
    'web_process_on' => trans('Actual federal processing date'),
    'web_amount' => trans('Actual amount reported by the federal response'),
    'web_sequence' => trans('Actual federal disbursement sequence'),
    'web_actual' => trans('Reported disbursement release indicator'),
    'web_true' => trans('Actual disbursement record; bank money remains separate'),
    'web_false' => trans('Anticipated disbursement record'),
];
