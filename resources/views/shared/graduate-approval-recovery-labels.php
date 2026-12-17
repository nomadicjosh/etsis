<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'Compare current graduate approvals' => trans('Compare current graduate approvals'),
    'Current graduate approvals' => trans('Current graduate approvals'),
    'Advisor approval is on file.' => trans('Advisor approval is on file.'),
    'No advisor approval is on file.' => trans('No advisor approval is on file.'),
    'Registrar approval is on file.' => trans('Registrar approval is on file.'),
    'No registrar approval is on file.' => trans('No registrar approval is on file.'),
    'Current approvals could not be read. Check the same pursuit again.' => trans('Current approvals could not be read. Check the same pursuit again.'),
    'receipt_reference' => trans('Graduate decision reference'),
    'receipt_find' => trans('Find graduate decision receipt'),
    'receipt_title' => trans('Original graduate decision'),
    'receipt_check' => trans('Check saved graduate decision'),
    'receipt_help' => trans('Save this reference to check the decision later for this pursuit and section.'),
    'receipt_reading' => trans('Checking the recorded graduate decision…'),
    'receipt_missing' => trans('The graduate decision could not be confirmed. Check the reference or try again.'),
    'receipt_effective' => trans('Effective date and time'),
    'receipt_history' => trans('Later decisions can change eligibility. Refresh eligibility for the current result.'),
    'Current graduate-course eligibility' => trans('Current graduate-course eligibility'),
    'Retry approval read' => trans('Retry approval read'),
    'Acknowledged decision: {reference}' => trans('Acknowledged decision: {reference}'),
    'Return to approval draft' => trans('Return to approval draft'),
    'Reading current graduate-course approvals…' => trans('Reading current graduate-course approvals…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Current eligibility checked. Your action and reason are retained; review them against these checks.' => trans('Current eligibility checked. Your action and reason are retained; review them against these checks.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Approval details could not be read. Retry this read; your draft and any acknowledgement are retained.' => trans('Approval details could not be read. Retry this read; your draft and any acknowledgement are retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Current history includes this acknowledged decision.' => trans('Current history includes this acknowledged decision.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Later decisions exist for this pursuit. The acknowledgement remains the original result.' => trans('Later decisions exist for this pursuit. The acknowledgement remains the original result.'),
    'Choose an approval action' => trans('Choose an approval action'),
    ' (no longer available)' => trans(' (no longer available)'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Choose an action available under the current eligibility and duties. Your reason is retained.' => trans('Choose an action available under the current eligibility and duties. Your reason is retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Provide a reason of at most one thousand characters without control characters.' => trans('Provide a reason of at most one thousand characters without control characters.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'No approval action is currently available to this account.' => trans('No approval action is currently available to this account.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This decision applies to this student, section and selected pursuit. New registration still requires current eligibility.' => trans('This decision applies to this student, section and selected pursuit. New registration still requires current eligibility.'),
    'Matching course sections' => trans('Matching course sections'),
    'Retry section read' => trans('Retry section read'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Search changed. Find sections to read current results.' => trans('Search changed. Find sections to read current results.'),
    'Reading course sections…' => trans('Reading course sections…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Two hundred forty sections are loaded. Refine the search to continue.' => trans('Two hundred forty sections are loaded. Refine the search to continue.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Course sections could not be read. Retry the same search or page.' => trans('Course sections could not be read. Retry the same search or page.'),
];
