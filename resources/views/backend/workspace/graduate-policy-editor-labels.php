<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'receipt_reference' => trans('Graduate policy publication reference'),
    'receipt_find' => trans('Find graduate policy receipt'),
    'receipt_title' => trans('Original graduate policy publication'),
    'receipt_check' => trans('Check saved graduate policy'),
    'receipt_help' => trans('Save this reference to check the publication later from the graduate policy editor.'),
    'receipt_reading' => trans('Checking the recorded graduate policy…'),
    'receipt_missing' => trans('The graduate policy could not be confirmed. Check the reference or try again.'),
    'receipt_history' => trans('These rules and academic level identifiers belong to the original publication.'),
    'receipt_back' => trans('Back to policy draft'),
    'Your unfinished policy' => trans('Your unfinished policy'),
    'Retry current policy read' => trans('Retry current policy read'),
    'Acknowledged publication: {reference}' => trans('Acknowledged publication: {reference}'),
    'Return to policy draft' => trans('Return to policy draft'),
    'Reading current graduate-course policy…' => trans('Reading current graduate-course policy…'),
    'Current institutional policy' => trans('Current institutional policy'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The current policy is this acknowledged publication.' => trans('The current policy is this acknowledged publication.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The current policy has changed since this publication was accepted. The acknowledgement remains the original result.' => trans('The current policy has changed since this publication was accepted. The acknowledgement remains the original result.'),
    'Start another policy draft' => trans('Start another policy draft'),
    'Current policy checked; your draft is unchanged.' => trans('Current policy checked; your draft is unchanged.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Current policy could not be read. Retry this read; your draft and any publication acknowledgement are retained.' => trans('Current policy could not be read. Retry this read; your draft and any publication acknowledgement are retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Compare the current policy with your draft before adopting its version. This does not publish your draft.' => trans('Compare the current policy with your draft before adopting its version. This does not publish your draft.'),
    'Use current source and keep my policy draft' => trans('Use current source and keep my policy draft'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Current source adopted. Review the complete draft before publishing.' => trans('Current source adopted. Review the complete draft before publishing.'),
    'Compare current policy' => trans('Compare current policy'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The institutional policy changed. Your original draft is retained.' => trans('The institutional policy changed. Your original draft is retained.'),
    ' (retired)' => trans(' (retired)'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Search changed. Find levels to start a new result page.' => trans('Search changed. Find levels to start a new result page.'),
    'Use at most eighty search characters.' => trans('Use at most eighty search characters.'),
    'Reading academic levels…' => trans('Reading academic levels…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Two hundred levels are loaded. Refine the search to continue.' => trans('Two hundred levels are loaded. Refine the search to continue.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Academic levels loaded. Your policy selections are retained.' => trans('Academic levels loaded. Your policy selections are retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'No academic levels match. Your policy selections are retained.' => trans('No academic levels match. Your policy selections are retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Academic levels could not be read. Retry the same search or page; your draft is retained.' => trans('Academic levels could not be read. Retry the same search or page; your draft is retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Compare and adopt the current policy source before reviewing this retained draft.' => trans('Compare and adopt the current policy source before reviewing this retained draft.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Choose distinct required levels and enter GPA and grade points from 0 through 10 with at most three decimal places, plus a reason.' => trans('Choose distinct required levels and enter GPA and grade points from 0 through 10 with at most three decimal places, plus a reason.'),
    'Proposed graduate-course policy' => trans('Proposed graduate-course policy'),
];
