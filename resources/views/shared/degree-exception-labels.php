<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'history_failed' => trans('Exception history could not be read. Try the same page again.'),
    'history_retry' => trans('Retry exception history'),
    'approve' => trans('Approve reviewed exception'),
    'revoke' => trans('Revoke reviewed exception'),
    'change' => trans('Change review'),
    'back' => trans('Back to student exceptions'),
    'receipt_find' => trans('Find an exception receipt'),
    'receipt_reference' => trans('Exception decision reference'),
    'receipt_reading' => trans('Checking the recorded exception decision…'),
    'receipt_missing' => trans('No matching receipt could be verified for this account and pursuit.'),
    'check' => trans('Check saved exception decision'),
    'keep' => trans('Keep this reference privately to check the decision later in Student exceptions.'),
    'receipt_heading' => trans('Recorded exception decision'),
    'grant' => trans('Approval recorded'),
    'revoke_receipt' => trans('Revocation recorded'),
    'active' => trans('The approval is still on file. Check current requirements for applicability.'),
    'inactive' => trans('The approval has been replaced or revoked.'),
    'original' => trans('Original approval reference'),
    'version' => trans('Decision number'),
    'recorded_at' => trans('Recorded on'),
    'effective_at' => trans('Effective on'),
    'reduction' => trans('Published minimum {published} reduced to {required}.'),
    'kinds' => [
        'waiver' => trans('Course waiver'),
        'minimum' => trans('Minimum reduction'),
        'substitution' => trans('Course substitution'),
        'placement' => trans('Course placement'),
        'course_version' => trans('Course publication approval'),
        'component_route' => trans('Course routing'),
    ],
    'record' => trans('Confirm recorded progress'),
    'revise_record' => trans('Revise recorded review'),
    'recorded' => trans('Progress review recorded.'),
];
