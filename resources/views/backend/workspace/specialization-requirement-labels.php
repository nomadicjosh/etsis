<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'receipt_reference' => trans('Specialization decision reference'),
    'receipt_check' => trans('Check saved specialization decision'),
    'receipt_missing' => trans('No decision could be verified for this reviewer and pursuit.'),
    'receipt_keep' => trans('Keep this reference privately for lookup in Specialization history.'),
    '{name} · Assigned publication {version}' => trans('{name} · Assigned publication {version}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'No requirements publication has been assigned to this specialization.' => trans('No requirements publication has been assigned to this specialization.'),
    'Specialization requirements' => trans('Specialization requirements'),
    'RETAINED STUDENT REQUIREMENTS' => trans('RETAINED STUDENT REQUIREMENTS'),
    'Back to specialization choices' => trans('Back to specialization choices'),
    'Accepted requirements assignment' => trans('Accepted requirements assignment'),
    'Requirements assignment recorded.' => trans('Requirements assignment recorded.'),
    '{name} · Publication {version}' => trans('{name} · Publication {version}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This is the original accepted assignment. Current requirements are read separately and may reflect a later assignment or removal.' => trans('This is the original accepted assignment. Current requirements are read separately and may reflect a later assignment or removal.'),
    'Retry requirements source' => trans('Retry requirements source'),
    'Resume requirements draft' => trans('Resume requirements draft'),
    'Reading the current requirements assignment…' => trans('Reading the current requirements assignment…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The requirements source could not be read. Retry only this read; your publication, reason and any accepted result are retained.' => trans('The requirements source could not be read. Retry only this read; your publication, reason and any accepted result are retained.'),
    'Current requirements assignment' => trans('Current requirements assignment'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Assign an exact published requirements version. Later publications do not replace it. Degree requirements, earned work and financial records keep their separate decisions.' => trans('Assign an exact published requirements version. Later publications do not replace it. Degree requirements, earned work and financial records keep their separate decisions.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The cohort changed after this assignment. Earlier requirements remain retained. Review specialization choices against the current cohort before assigning new requirements.' => trans('The cohort changed after this assignment. Earlier requirements remain retained. Review specialization choices against the current cohort before assigning new requirements.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'A new assignment needs an active pursuit, current cohort selection and degree-assignment permission.' => trans('A new assignment needs an active pursuit, current cohort selection and degree-assignment permission.'),
    'Inspect assigned requirements' => trans('Inspect assigned requirements'),
    'Review specialization progress' => trans('Review specialization progress'),
    'Specialization exceptions' => trans('Specialization exceptions'),
    'Choose a requirements publication' => trans('Choose a requirements publication'),
    'Refresh requirements source' => trans('Refresh requirements source'),
    'Back to builder' => trans('Back to builder'),
    'Requirements preview' => trans('Requirements preview'),
    'Review selected publication' => trans('Review selected publication'),
    'Selected: {name} · Publication {version}' => trans('Selected: {name} · Publication {version}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    ' This selection is already assigned or unavailable in the current context. Choose another publication or return to requirements.' => trans(' This selection is already assigned or unavailable in the current context. Choose another publication or return to requirements.'),
    'Choose a matching publication below.' => trans('Choose a matching publication below.'),
    'Previous requirements page' => trans('Previous requirements page'),
    'Next requirements page' => trans('Next requirements page'),
    'Refresh requirements page' => trans('Refresh requirements page'),
    'Retry requirements page' => trans('Retry requirements page'),
    'First requirements page' => trans('First requirements page'),
    'Enter a reason of up to 1,000 characters.' => trans('Enter a reason of up to 1,000 characters.'),
    'Choose specialization requirements' => trans('Choose specialization requirements'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Refresh requirements source before another review. Your publication, reason and accepted page are retained.' => trans('Refresh requirements source before another review. Your publication, reason and accepted page are retained.'),
    'Reason for assigning these requirements' => trans('Reason for assigning these requirements'),
    'Back to assigned requirements' => trans('Back to assigned requirements'),
    'Reading published requirements…' => trans('Reading published requirements…'),
    'Review publication {version}' => trans('Review publication {version}'),
    'Matches this pursuit’s retained program revision.' => trans('Matches this pursuit’s retained program revision.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This publication belongs to a different program revision.' => trans('This publication belongs to a different program revision.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'No requirements are published on this page for this specialization and academic year.' => trans('No requirements are published on this page for this specialization and academic year.'),
    'Publications on this page: {count}.' => trans('Publications on this page: {count}.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    ' This browse reached fifty pages. Start from the first page or contact the records office.' => trans(' This browse reached fifty pages. Start from the first page or contact the records office.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This page or source changed. Retry the requested page or start from the first page, and refresh source before another review.' => trans('This page or source changed. Retry the requested page or start from the first page, and refresh source before another review.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The accepted page remains displayed. Retry the same requested requirements page.' => trans('The accepted page remains displayed. Retry the same requested requirements page.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Published requirements could not be read. Retry this page; no assignment was submitted.' => trans('Published requirements could not be read. Retry this page; no assignment was submitted.'),
    'Inspect reviewed requirements' => trans('Inspect reviewed requirements'),
    'Before' => trans('Before'),
    'After' => trans('After'),
    'Confirm requirements assignment' => trans('Confirm requirements assignment'),
    'Revise requirements assignment' => trans('Revise requirements assignment'),
    'Specialization progress review' => trans('Specialization progress review'),
    'INDEPENDENT RETAINED REVIEW' => trans('INDEPENDENT RETAINED REVIEW'),
    'Retry specialization progress' => trans('Retry specialization progress'),
    'Back to specialization requirements' => trans('Back to specialization requirements'),
    'Reading current specialization progress…' => trans('Reading current specialization progress…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Specialization progress could not be verified. Retry this read; no earlier or partial totals are displayed.' => trans('Specialization progress could not be verified. Retry this read; no earlier or partial totals are displayed.'),
];
