<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Course subjects'),
    'assignment' => trans('Course subject'),
    'eyebrow' => trans('ACADEMIC CATALOG'),
    'help' => trans(
        'Subjects classify courses independently of their course codes. '
        . 'Retiring a subject preserves its earlier published uses.'
    ),
    'draft_help' => trans(
        'Save a draft subject, then review and publish the course to retain it. '
        . 'Earlier publications and student records stay unchanged.'
    ),
    'find' => trans('Find subjects'),
    'search' => trans('Search subjects'),
    'add' => trans('Add subject'),
    'edit' => trans('Edit {code}'),
    'choose' => trans('Choose {code}'),
    'active' => trans('Active'),
    'retired' => trans('Retired'),
    'empty' => trans('No matching subjects. Add a subject to begin.'),
    'previous' => trans('Previous subjects'),
    'more' => trans('More subjects'),
    'back' => trans('Back to subjects'),
    'back_assignment' => trans('Back to course subject'),
    'edit_title' => trans('Edit subject'),
    'code' => trans('Subject code'),
    'name' => trans('Subject name'),
    'active_field' => trans('Active subject'),
    'save' => trans('Save subject'),
    'choose_subject' => trans('Choose subject'),
    'save_assignment' => trans('Save draft subject'),
    'clear' => trans('Clear draft subject'),
    'none' => trans('No subject assigned'),
    'publish' => trans('Review course publication'),
    'saving' => trans('Saving subject settings…'),
    'loading' => trans('Loading subject details…'),
    'retry' => trans('Retry subject read'),
    'read_failed' => trans('Subject details could not be read. Your unfinished draft is still here.'),
    'compare' => trans('Compare current subject settings'),
    'current' => trans('Current saved subject settings'),
    'your_draft' => trans('Your unfinished subject draft'),
    'keep' => trans('Use current source and keep my subject draft'),
    'replace' => trans('Replace subject draft with current settings'),
    'return_draft' => trans('Return to subject draft'),
    'unknown' => trans('The save result is unknown. Compare current settings before saving again.'),
    'fresh' => trans('Compare current settings before saving again. Your unfinished draft has been kept.'),
    'observed' => trans(
        'Current settings show what is saved now; '
        . 'they do not confirm whether an interrupted save was accepted.'
    ),
    'verified' => trans('Current source selected. Check your draft before saving or reviewing publication.'),
    'replaced' => trans('The unfinished draft was replaced with current subject settings.'),
    'saved' => trans('Subject settings saved.'),
    'acknowledged' => trans('The save was acknowledged. Retry only the current subject read.'),
    'invalid' => trans('Enter a valid subject code and name.'),
    'no_current' => trans('No subject currently uses that exact code.'),
    'limit' => trans('Use a narrower subject search to continue.'),
];
