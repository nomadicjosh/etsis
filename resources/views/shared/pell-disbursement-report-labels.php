<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'report_prepare' => trans('Prepare actual Pell disbursement report'),
    'report_intro' => trans('Prepare a report of genuine account credits or a replacement after actual reductions. ' .
        'This creates a private file, sends no money and does not establish COD acceptance. Retain original dates ' .
        'and qualify complete actual federal records before selecting a number or prior report.'),
    'origin_id' => trans('Accepted original Pell origination'),
    'previous_id' => trans('Actual prior report for this COD number'),
    'report_initial' => trans('Initial school report; no prior reporting checkpoint'),
    'number' => trans('Actual COD disbursement number'),
    'credit_ids' => trans('Protected credits for this disbursement'),
    'report_credit_help' => trans('Select only genuine credits for the same original date and payment period. ' .
        'Keep an existing number bound to its original credit group; do not number records by their screen order.'),
    'enrollment_school_code' => trans('Actual enrollment school OPEID code'),
    'report_school_help' => trans('Use the actual eight-digit OPEID for enrollment reporting, ' .
        'which is distinct from the COD routing identifiers.'),
    'enrollment_status' => trans('Enrollment status at original disbursement'),
    'enrollment_intensity' => trans('Enrollment intensity percentage at original disbursement'),
    'report_enrollment_statuses' => ['F' => trans('Full time'), 'Q' => trans('Three quarters time'),
        'H' => trans('Half time'), 'W' => trans('Withdrawn'), 'A' => trans('Leave of absence over 180 days')],
    'cip_code' => trans('Original program CIP code'),
    'cip_year' => trans('Original CIP code year'),
    'credential' => trans('Original program credential level'),
    'report_credentials' => ['1' => trans('Undergraduate certificate or diploma'), '2' => trans('Associate degree'),
        '3' => trans('Bachelor degree'), '4' => trans('Postbaccalaureate certificate'),
        '99' => trans('Noncredential preparatory or teacher certification coursework')],
    'special' => trans('Original special program classification'),
    'report_specials' => ['A' => trans('Selective admission associate program'),
        'B' => trans('Bachelor degree completion program'), 'N' => trans('Not applicable'),
        'P' => trans('Preparatory graduate or professional coursework'),
        'T' => trans('Noncredential teacher certification'), 'U' => trans('Preparatory undergraduate coursework')],
    'length_unit' => trans('Original published program length unit'),
    'report_length_units' => ['years' => trans('Years'), 'months' => trans('Months'), 'weeks' => trans('Weeks')],
    'length' => trans('Original published program length, with three decimal places'),
    'academic_weeks' => trans('Original academic year weeks, with three decimal places'),
    'awareness_on' => trans('Actual date aware that reporting or adjustment was required'),
    'report_awareness_help' => trans('Use the genuine awareness date. An initial reporting deadline retains ' .
        'the original disbursement date; a later review cannot restart it. Keep actual late facts.'),
    'report_number' => trans('COD disbursement number'),
    'report_sequence' => trans('School reporting sequence'),
    'report_previous_sequence' => trans('Actual previous accepted sequence'),
    'report_disbursed_on' => trans('Original actual disbursement date'),
    'report_period_starts_on' => trans('Original payment-period start'),
    'report_period_ends_on' => trans('Original payment-period end'),
    'report_awareness_on' => trans('Actual reporting or adjustment awareness date'),
    'report_reporting_due_on' => trans('Retained reporting deadline'),
    'report_reviewed_on' => trans('File preparation date'),
    'report_timezone' => trans('Original disbursement timezone'),
    'report_gross_minor' => trans('Original gross credits in this group'),
    'report_reduced_minor' => trans('Actual credit reductions in this group'),
    'report_amount_minor' => trans('Actual amount to report to COD'),
    'report_timeliness' => trans('File preparation timing'),
    'report_timing' => ['within_window' => trans('Prepared within the retained reporting window'),
        'late' => trans('Prepared after the retained deadline; late fact preserved')],
    'report_flags' => [
        'source_qualified' => trans('I verified these exact genuine credits, reductions and original dates.'),
        'federal_inventory_qualified' => trans('I verified the complete actual COD and federal inventory, ' .
            'including records outside this system and any agency or web adjustments.'),
        'number_qualified' => trans('I verified this actual school number, original credit group and ' .
            'latest checkpoint.'),
        'program_qualified' => trans('I verified actual original program, CIP, credential and published length facts.'),
        'enrollment_qualified' => trans('I verified the actual OPEID, enrollment status and intensity for ' .
            'the original disbursement.'),
        'eligibility_qualified' => trans('I verified the actual recorded disbursements and any known ' .
            'eligibility or adjustment requirements.'),
        'replacement_qualified' => trans('I verified this initial or replacement amount against actual ' .
            'financial and federal records.'),
        'timing_qualified' => trans('I verified genuine awareness, original dates and the retained ' .
            'deadline, including any lateness.'),
        'qualified' => trans('I authorize preparation of this exact private federal disbursement report.'),
    ],
];
