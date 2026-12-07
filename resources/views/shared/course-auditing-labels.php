<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Course auditing'),
    'basis' => trans('Enrollment basis'),
    'standard' => trans('Standard enrollment'),
    'audit' => trans('Audit — no credit or GPA'),
    'allowed' => trans('Allow auditing for this section'),
    'self_service' => trans('Allow students to request an audit seat'),
    'fee' => trans('Audit section fee'),
    'policy_help' => trans(
        'Auditors use a seat and follow the same eligibility, timetable and registration limits. '
        . 'They receive no academic credits, GPA points or CEUs and cannot satisfy prerequisites '
        . 'or degree requirements.'
    ),
    'pricing_help' => trans(
        'The audit fee replaces the ordinary section fee. Registered-credit charges are zero; '
        . 'applicable once-per-term fees still apply. Enter zero to waive the audit section fee.'
    ),
    'publication_help' => trans(
        'Save these draft rules, then publish and select the section offering. '
        . 'Later policy changes do not change existing enrollment bases or charges.'
    ),
    'review_help' => trans(
        'Audit enrollment uses one seat and earns zero academic credits, GPA points or CEUs. '
        . 'AU is an audit designation, not an earned grade. Review the charges before confirming.'
    ),
    'change_help' => trans(
        'To change an audit enrollment, review its drop and make a new registration during add/drop. '
        . 'Credit waitlist requests cannot be converted to audit requests.'
    ),
    'save' => trans('Save audit rules'),
    'saved' => trans('Audit rules saved. Publish and select the offering before using them.'),
    'publish' => trans('Review offering publication'),
    'back' => trans('Back to record'),
    'loading' => trans('Loading audit rules…'),
    'retry_read' => trans('Retry audit-rule read'),
    'read_failed' => trans('Audit rules could not be read. Retry this request or return.'),
    'saving' => trans('Saving audit rules. Wait before changing or leaving this workflow.'),
    'compare' => trans('Read and compare current audit rules'),
    'return_draft' => trans('Return to my audit draft'),
    'current_rules' => trans('Current saved audit rules'),
    'your_draft' => trans('Your proposed audit rules'),
    'adopt' => trans('Use current version and keep my draft'),
    'replace' => trans('Replace my draft with current rules'),
    'verified' => trans('Current audit rules verified. Offering publication remains a separate reviewed decision.'),
    'uncertain' => trans(
        'The save result is unknown. Read and compare current audit rules before saving or publishing.'
    ),
    'observed' => trans('This read shows current audit rules. The earlier save result remains unknown.'),
    'changed' => trans('The audit rules could not be saved. Read current rules, retain your draft and compare again.'),
    'currency_changed' => trans(
        'The section currency changed. Replace the draft with current rules and enter the intended fee. '
        . 'No currency conversion is inferred.'
    ),
    'invalid_fee' => trans('Enter a valid nonnegative audit fee for this currency.'),
    'not_allowed' => trans('Auditing is not allowed'),
    'staff_only' => trans('Audit registration requires staff'),
    'not_entered' => trans('Not entered'),
    'draft_scope' => trans(
        'Unpublished changes can pause new registration and reinstatement. '
        . 'Select a reviewed offering publication or restore the selected rules before continuing. '
        . 'Existing students retain their accepted enrollment basis and charges.'
    ),
    'auditor' => trans('Auditor'),
    'no_grade' => trans('Audited courses do not receive an academic grade.'),
    'certification_scope' => trans(
        'Includes current standard enrollments and withdrawals, up to fifty. '
        . 'Auditors, early drops and cancelled registrations are excluded. Certification retains this review; '
        . 'later grade corrections remain available. Names and institutional IDs shown here are current values.'
    ),
];
