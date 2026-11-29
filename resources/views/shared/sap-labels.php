<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Satisfactory academic progress'),
    'policies' => trans('SAP policies'),
    'help' => trans(
        'Assess documented cumulative GPA, completion pace and maximum timeframe ' .
        'using the published institutional policy.',
    ),
    'owner_help' => trans(
        'Review your recorded progress assessments. Contact the financial aid office ' .
        'about aid eligibility and next steps.',
    ),
    'back_policy' => trans('Back to policy'),
    'back_assessment' => trans('Back to assessment'),
    'back_progress' => trans('Back to degree progress'),
    'measure_help' => trans(
        'Use a complete cumulative review under the selected written policy, ' .
        'including applicable transfer work and periods without aid. Keep ' .
        'sensitive documents in the approved system; enter only a non-sensitive ' .
        'reference.'
    ),
    'program' => trans('Program'),
    'level' => trans('Program level'),
    'unit' => trans('Credit unit'),
    'length' => trans('Published program length (credits)'),
    'minimum_gpa' => trans('Minimum cumulative GPA'),
    'pace' => trans('Minimum completion pace'),
    'maximum' => trans('Maximum timeframe multiplier'),
    'frequency' => trans('Evaluation frequency'),
    'undergraduate' => trans('Undergraduate'),
    'graduate' => trans('Graduate'),
    'semester' => trans('Semester credits'),
    'quarter' => trans('Quarter credits'),
    'payment_period' => trans('Every payment period'),
    'annual' => trans('At least annually'),
    'active' => trans('Available'),
    'inactive' => trans('Retired'),
    'term' => trans('Completed review period'),
    'evaluated' => trans('Evaluation date'),
    'attempted' => trans('Cumulative attempted credits'),
    'completed' => trans('Cumulative completed credits'),
    'remaining' => trans('Credits still required to finish'),
    'gpa' => trans('Cumulative GPA'),
    'gpa_met' => trans('GPA standard'),
    'pace_met' => trans('Completion pace standard'),
    'timeframe_met' => trans('Maximum timeframe standard'),
    'met' => trans('Met'),
    'not_met' => trans('Not met'),
    'unavailable' => trans('Insufficient measurement'),
    'standards_met' => trans('Measured standards met'),
    'standards_not_met' => trans('Measured standards not met'),
    'not_evaluable' => trans('Additional measurements needed'),
    'back_record' => trans('Back to student'),
    'back_workspace' => trans('Back to workspace'),
    'back_list' => trans('Back to SAP assessments'),
    'evaluate' => trans('Record SAP assessment'),
    'publish' => trans('Publish SAP policy'),
    'empty' => trans('No SAP records in this view.'),
    'view' => trans('View SAP record'),
    'next' => trans('More'),
    'revise' => trans('Revise SAP policy'),
    'correct' => trans('Correct SAP assessment'),
    'publication' => trans('Retained policy publication'),
    'voided' => trans('Voided assessment'),
    'replace' => trans('Replace voided assessment'),
    'void' => trans('Void mistaken assessment'),
    'history' => trans('Retained SAP revisions'),
    'choose' => trans('Choose an option'),
    'programs' => trans('Program'),
    'terms' => trans('Completed review period'),
    'pursuits' => trans('Program pursuit'),
    'name' => trans('SAP policy name'),
    'policy_reference' => trans('Approved written policy reference'),
    'availability' => trans('Available for new assessments'),
    'policy' => trans('Applicable SAP publication'),
    'pace_numerator' => trans('Pace numerator (for example, 2)'),
    'pace_denominator' => trans('Pace denominator (for example, 3)'),
    'maximum_numerator' => trans('Maximum timeframe numerator (for example, 3)'),
    'maximum_denominator' => trans('Maximum timeframe denominator (for example, 2)'),
    'evidence_reference' => trans('Complete cumulative review reference'),
    'attest' => trans(
        'I reviewed all applicable enrollment periods and applied the written ' .
        'policy to transfers, repeats, withdrawals, incompletes and other ' .
        'coursework.'
    ),
    'reason' => trans('Private staff reason'),
    'review' => trans('Review SAP assessment'),
    'confirm' => trans('Confirm SAP record'),
    'precision' => trans('Use no more than three decimal places.'),
    'denied' => trans('This SAP information is no longer available to your account.'),
];
