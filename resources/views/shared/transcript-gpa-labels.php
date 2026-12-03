<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'undetermined' => trans('Undetermined'),
    'not_applicable' => trans('Not applicable'),
    'title' => trans('GPA calculation context'),
    'basis' => trans('This summary includes all posted GPA-eligible attempts using their retained grading policies.'),
    'separate' => trans(
        'A combined GPA is undetermined. Separate grading contexts have not been converted or combined.'
    ),
    'unknown' => trans(
        'Some GPA-eligible records have no retained grading policy. '
        . 'Ask the records office to review the grading history.'
    ),
    'none' => trans('No posted GPA-eligible credits are available.'),
    'context' => trans('Grading context {number}'),
    'context_column' => trans('Grading context'),
    'credits' => trans('GPA credits'),
    'gpa' => trans('GPA'),
    'contexts' => trans('GPAs by retained grading context'),
    'unknown_context' => trans('Grading history not recorded'),
    'changed' => trans(
        'The current academic review differs from this document. '
        . 'Review the current records and calculated totals before delivery.'
    ),
];
