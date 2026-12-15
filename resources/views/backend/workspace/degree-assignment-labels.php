<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'receipt_find' => trans('Find an assignment receipt'),
    'receipt_reference' => trans('Degree assignment reference'),
    'receipt_reading' => trans('Checking the recorded degree assignment…'),
    'receipt_missing' => trans('No assignment could be verified for this account, pursuit and reference.'),
    'receipt_check' => trans('Check saved assignment'),
    'receipt_keep' => trans('Keep this reference privately to check the original assignment later.'),
    'receipt_date' => trans('Assignment {version} recorded on {date}.'),
    'REGISTRAR REVIEW' => trans('REGISTRAR REVIEW'),
    'Retry degree assignment source' => trans('Retry degree assignment source'),
    'Reading the current degree assignment…' => trans('Reading the current degree assignment…'),
    'Resume degree assignment draft' => trans('Resume degree assignment draft'),
    'Back to selected requirements' => trans('Back to selected requirements'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The current assignment could not be read. Retry this read; the publication, pursuit date and reason are retained.' => trans('The current assignment could not be read. Retry this read; the publication, pursuit date and reason are retained.'),
    'Previous page' => trans('Previous page'),
    'Next page' => trans('Next page'),
    'Retry degree publication page' => trans('Retry degree publication page'),
    'Refresh degree publication page' => trans('Refresh degree publication page'),
    'First degree publication page' => trans('First degree publication page'),
    'Refresh degree assignment source' => trans('Refresh degree assignment source'),
    'Review requirement assignment' => trans('Review requirement assignment'),
    'Selected version {version}: {name}.' => trans('Selected version {version}: {name}.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Choose a specific published version for the current matriculation cohort. Record the actual pursuit start date; it is not inferred from the entry term. This replaces only the selected program’s requirement reference.' => trans('Choose a specific published version for the current matriculation cohort. Record the actual pursuit start date; it is not inferred from the entry term. This replaces only the selected program’s requirement reference.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Refresh degree assignment source before another review. Your draft is retained.' => trans('Refresh degree assignment source before another review. Your draft is retained.'),
    'Program pursuit start date' => trans('Program pursuit start date'),
    'Reason for requirement assignment' => trans('Reason for requirement assignment'),
    'Reading degree publications…' => trans('Reading degree publications…'),
    'Version {version} · {name} · {academic_year_code}' => trans('Version {version} · {name} · {academic_year_code}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This requirement version belongs to a different program catalog revision or needs an updated reusable-group composition.' => trans('This requirement version belongs to a different program catalog revision or needs an updated reusable-group composition.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'No published requirements for this matriculation cohort. Catalog staff must publish the degree composition first.' => trans('No published requirements for this matriculation cohort. Catalog staff must publish the degree composition first.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Fifty publication pages have been reached. Start from the first page to continue browsing.' => trans('Fifty publication pages have been reached. Start from the first page to continue browsing.'),
    'Degree publications on this page: {count}.' => trans('Degree publications on this page: {count}.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The publication page could not be read. Retry the same page; your draft and accepted position are retained.' => trans('The publication page could not be read. Retry the same page; your draft and accepted position are retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Choose a published version, the actual pursuit start date, and a reason of up to 1000 characters.' => trans('Choose a published version, the actual pursuit start date, and a reason of up to 1000 characters.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The assignment source changed. Refresh current source before reviewing the retained draft.' => trans('The assignment source changed. Refresh current source before reviewing the retained draft.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The review was refused. Refresh degree assignment source before another review; your draft is retained.' => trans('The review was refused. Refresh degree assignment source before another review; your draft is retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The assignment review could not be read. Retry review with the same draft.' => trans('The assignment review could not be read. Retry review with the same draft.'),
    'Change selection' => trans('Change selection'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    '{year} · Version {version}. Pursuit began {started}. Anticipated completion: {completion}.' => trans('{year} · Version {version}. Pursuit began {started}. Anticipated completion: {completion}.'),
    'Not specified' => trans('Not specified'),
    'Reason: {reason}' => trans('Reason: {reason}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Previously selected pursuit start: {started}. Requirement reference: {reference}.' => trans('Previously selected pursuit start: {started}. Requirement reference: {reference}.'),
    'No earlier degree requirement assignment.' => trans('No earlier degree requirement assignment.'),
    'Assign reviewed requirements' => trans('Assign reviewed requirements'),
    'Accepted degree requirement assignment' => trans('Accepted degree requirement assignment'),
    'Original accepted assignment' => trans('Original accepted assignment'),
    '{name} · Version {version}' => trans('{name} · Version {version}'),
    'Pursuit began {started}.' => trans('Pursuit began {started}.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This is the original accepted assignment. Current selection is read separately and may reflect a later decision.' => trans('This is the original accepted assignment. Current selection is read separately and may reflect a later decision.'),
    'Current degree requirement assignment' => trans('Current degree requirement assignment'),
    'Retry current degree assignment' => trans('Retry current degree assignment'),
    'Assignment history' => trans('Assignment history'),
    'No published requirements have been assigned.' => trans('No published requirements have been assigned.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The accepted assignment is retained. Current source is unavailable; retry only this read.' => trans('The accepted assignment is retained. Current source is unavailable; retry only this read.'),
];
