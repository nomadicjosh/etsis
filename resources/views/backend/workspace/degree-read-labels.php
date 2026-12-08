<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'Student degree requirements' => trans('Student degree requirements'),
    'RETAINED PROGRAM REQUIREMENTS' => trans('RETAINED PROGRAM REQUIREMENTS'),
    'Retry selected requirements' => trans('Retry selected requirements'),
    'Back to student' => trans('Back to student'),
    'Loading academic requirements…' => trans('Loading academic requirements…'),
    'Refresh selected requirements' => trans('Refresh selected requirements'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Selected requirements could not be verified. Retry this read or return to the student; no earlier or partial requirements are displayed.' => trans('Selected requirements could not be verified. Retry this read or return to the student; no earlier or partial requirements are displayed.'),
    'Student requirement assignment history' => trans('Student requirement assignment history'),
    'RETAINED ASSIGNMENT DECISIONS' => trans('RETAINED ASSIGNMENT DECISIONS'),
    'Previous page' => trans('Previous page'),
    'Next page' => trans('Next page'),
    'Retry assignment history page' => trans('Retry assignment history page'),
    'Refresh assignment history page' => trans('Refresh assignment history page'),
    'First assignment history page' => trans('First assignment history page'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Each decision retains its exact requirement reference and pursuit start date. Later changes preserve earlier decisions.' => trans('Each decision retains its exact requirement reference and pursuit start date. Later changes preserve earlier decisions.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Continuations retain their original cutoff. Start from the first page to discover later decisions. Protected reasons, actors and raw events are excluded.' => trans('Continuations retain their original cutoff. Start from the first page to discover later decisions. Protected reasons, actors and raw events are excluded.'),
    'Back to selected requirements' => trans('Back to selected requirements'),
    'Reading degree assignment history…' => trans('Reading degree assignment history…'),
    'Decision {version}' => trans('Decision {version}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Pursuit began {started}. Effective {effective}. Recorded {recorded}.' => trans('Pursuit began {started}. Effective {effective}. Recorded {recorded}.'),
    'Not recorded' => trans('Not recorded'),
    'Requirement reference: {reference}' => trans('Requirement reference: {reference}'),
    'No requirement assignment decisions on this page.' => trans('No requirement assignment decisions on this page.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Decisions on this page: {count}. Current verified history position: {version}.' => trans('Decisions on this page: {count}. Current verified history position: {version}.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Fifty history pages have been reached. Start from the first page to continue browsing.' => trans('Fifty history pages have been reached. Start from the first page to continue browsing.'),
    'Assignment history page read.' => trans('Assignment history page read.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This history continuation is unavailable. The accepted page is retained; refresh it or start from the first page.' => trans('This history continuation is unavailable. The accepted page is retained; refresh it or start from the first page.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The history page could not be read. Retry the same requested page; the accepted page and position are retained.' => trans('The history page could not be read. Retry the same requested page; the accepted page and position are retained.'),
];
