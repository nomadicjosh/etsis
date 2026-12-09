<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

return [
    'loading' => trans_html('Loading educational background…'),
    'load_failed' => trans_html('Educational background could not be loaded.'),
    'retry' => trans_html('Retry educational background read'),
    'denied' => trans_html('Educational background is not available for this account.'),
    'compare_help' => trans_html('Compare the saved background before saving again. Your draft is still here.'),
    'compare' => trans_html('Compare saved educational background'),
    'compare_failed' => trans_html('Saved educational background could not be checked. Your draft is still here.'),
    'saved' => trans_html('Saved institutions in current order'),
    'empty' => trans_html('No institutions are saved.'),
    'draft' => trans_html('Your draft entry'),
    'saved_entry' => trans_html('Saved entry'),
    'removed' => trans_html('Entry removed'),
    'clashes' => trans_html('Institutions changed in both versions'),
    'clashes_help' => trans_html(
        'Keeping independent edits uses saved values for conflicts and keeps the saved order. Nothing is submitted.',
    ),
    'ready' => trans_html(
        'Keeping independent edits takes the saved order and latest review results. Nothing is submitted.',
    ),
    'limit' => trans_html(
        'Combining the lists would exceed twenty institutions. Edit the draft or use the saved list.',
    ),
    'keep' => trans_html('Keep independent education edits'),
    'use_saved' => trans_html('Use saved educational background'),
    'edit' => trans_html('Edit education draft before comparing again'),
    'institution' => trans_html('Institution name'),
    'institution_code' => trans_html('School code'),
    'start_date' => trans_html('Attended from'),
    'end_date' => trans_html('Attended through'),
    'major' => trans_html('Field of study'),
    'degree' => trans_html('Qualification awarded'),
    'conferred_date' => trans_html('Awarded on'),
    'gpa' => trans_html('Reported GPA'),
    'gpa_max' => trans_html('Original GPA maximum'),
];
