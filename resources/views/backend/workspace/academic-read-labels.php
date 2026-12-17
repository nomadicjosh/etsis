<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'academic_dates_current' => trans('Current academic dates and posting term'),
    'course_current' => trans('Current awarded course publication'),
    'course_receipt_title' => trans('Saved course publication decision'),
    'course_receipt_find' => trans('Find saved course publication decision'),
    'course_receipt_check' => trans('Check saved course publication decision'),
    'course_receipt_reference' => trans('Course publication decision reference'),
    'course_receipt_failed' => trans(
        'Could not read a saved course publication decision. Check the reference and try again.',
    ),
    'course_receipt_help' => trans(
        'This is the original academic decision. Later course changes remain in the current record.',
    ),
    'course_receipt_accepted' => trans('Course publication accepted'),
    'course_receipt_corrected' => trans('Awarded course corrected'),
    'course_receipt_before' => trans('Course and publication before this decision'),
    'course_receipt_after' => trans('Course and publication recorded by this decision'),
    'date_receipt_title' => trans('Saved academic correction'),
    'date_receipt_find' => trans('Find saved academic correction'),
    'date_receipt_check' => trans('Check saved academic correction'),
    'date_receipt_reference' => trans('Academic correction reference'),
    'date_receipt_failed' => trans('Could not read a saved academic correction. Check the reference and try again.'),
    'date_receipt_help' => trans(
        'These are the original accepted changes. Later corrections remain in the current record.',
    ),
    'date_receipt_loading' => trans('Loading the saved academic correction…'),
    'date_receipt_start' => trans('Academic-period start'),
    'date_receipt_completion' => trans('Actual completion date'),
    'date_receipt_term' => trans('Academic posting term'),
    'date_receipt_effective' => trans('Effective date'),
    'date_receipt_unknown' => trans('Unknown'),
    'date_receipt_current' => trans('Read current grade record'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The academic read could not be verified. Try this read again or return; no earlier or partial results are displayed.' => trans('The academic read could not be verified. Try this read again or return; no earlier or partial results are displayed.'),
    'Requirement matches' => trans('Requirement matches'),
    'Academic work' => trans('Academic work'),
    'STUDENT ACADEMIC RECORDS' => trans('STUDENT ACADEMIC RECORDS'),
    'Previous page' => trans('Previous page'),
    'Next page' => trans('Next page'),
    'Try academic read again' => trans('Try academic read again'),
    'Refresh requirement matches' => trans('Refresh requirement matches'),
    'Refresh academic work' => trans('Refresh academic work'),
    'First academic work page' => trans('First academic work page'),
    'View academic work only' => trans('View academic work only'),
    'Check requirement matches' => trans('Check requirement matches'),
    'Back to degree requirements' => trans('Back to degree requirements'),
    'Loading academic records…' => trans('Loading academic records…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Current records on this page: {count}. These pages are current reads, not a frozen historical inventory.' => trans('Current records on this page: {count}. These pages are current reads, not a frozen historical inventory.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Fifty academic work pages have been reached. Start from the first page to continue browsing.' => trans('Fifty academic work pages have been reached. Start from the first page to continue browsing.'),
    'Academic page read.' => trans('Academic page read.'),
    'Academic input verification' => trans('Academic input verification'),
    'Credits & GPA' => trans('Credits & GPA'),
    'Back to academic work' => trans('Back to academic work'),
    'Back to previous screen' => trans('Back to previous screen'),
];
