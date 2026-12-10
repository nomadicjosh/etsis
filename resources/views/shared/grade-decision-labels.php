<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'resolution_find' => trans('Find saved grade correction decision'),
    'resolution_check' => trans('Check saved grade correction decision'),
    'resolution_saved' => trans('Saved grade correction decision'),
    'resolution_reference' => trans('Grade correction decision reference'),
    'resolution_request' => trans('Grade correction request reference'),
    'resolution_failed' => trans(
        'Could not read a saved grade correction decision. Check both references and try again.',
    ),
    'resolution_help' => trans(
        'This is the original decision. Later changes to the academic record remain separate.',
    ),
    'resolution_outcome' => trans('Decision outcome'),
    'resolution_approved' => trans('Approved'),
    'resolution_rejected' => trans('Rejected'),
    'resolution_cancelled' => trans('Cancelled'),
    'resolution_loading' => trans('Loading the saved grade correction decision…'),
    'resolution_recorded' => trans('Recorded at'),
    'resolution_effective' => trans('Effective at'),
    'resolution_grade' => trans('Grade recorded by this decision'),
    'resolution_current' => trans('Read current grade correction request'),

    'change_review' => trans('Change review'),
    'submit_request' => trans('Submit request'),
    'confirm_grade' => trans('Confirm final grade'),
    'confirm_decision' => trans('Confirm decision'),
];
