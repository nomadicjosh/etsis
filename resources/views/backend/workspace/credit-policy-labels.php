<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'course_title' => trans('Course credit policy'),
    'section_title' => trans('Offering credits'),
    'allow_choice' => trans('Allow each student to choose credits within the published range'),
    'original_choice' => trans('Originally selected academic credits'),
    'student_choice' => trans('Academic credits for this registration'),
    'restore_waitlist_credits' => trans('Use waitlist credits ({credits})'),
    'choice_review' => trans(
        'Choose credits, then refresh the review to calculate fees before confirming. '
        . 'Editing credits requires a new review.',
    ),
    'back' => trans('Back to record'),
    'loading' => trans('Loading credit settings…'),
    'default' => trans('Default academic credits'),
    'mode' => trans('Course credit rule'),
    'fixed' => trans('Fixed credits'),
    'range' => trans('Credit range'),
    'minimum' => trans('Minimum academic credits'),
    'maximum' => trans('Maximum academic credits'),
    'increment' => trans('Credit increment'),
    'inherit' => trans('Use the retained course default'),
    'section_value' => trans('Default credits for this offering'),
    'range_help' => trans('Allowed: {min}–{max} academic credits, in increments of {step}.'),
    'fixed_help' => trans('The retained course allows {value} academic credits.'),
    'precision' => trans('Use up to three decimal places. These are academic credits; CEUs are separate.'),
    'course_help' => trans(
        'Save a draft default and permitted credit range together, then publish the course definition. '
        . 'Existing publications, student attempts and charges retain their accepted facts.',
    ),
    'section_help' => trans(
        'Set the offering’s default credits and whether students may choose within its published course range. '
        . 'Publish and select the offering before new registrations use these rules.',
    ),
    'save' => trans('Save credit draft'),
    'saved' => trans('Credit draft saved. Review its publication before using it for new registrations.'),
    'review' => trans('Review publication'),
    'invalid' => trans('Use a nonnegative credit value with up to three decimal places, at most 999.999.'),
    'retry_read' => trans('Retry credit settings read'),
    'read_failed' => trans('Credit settings could not be read. Retry this read or return to your draft.'),
    'compare' => trans('Compare current credit settings'),
    'return_draft' => trans('Return to credit draft'),
    'adopt' => trans('Use current source and keep my credit draft'),
    'replace' => trans('Replace credit draft with current settings'),
    'current_rules' => trans('Current saved credit settings'),
    'your_draft' => trans('Your unfinished credit draft'),
    'not_entered' => trans('Not entered'),
    'no_choice' => trans('Students use the offering default credits'),
    'raw_values' => trans('Unfinished values are shown as entered, including inactive range or default fields.'),
    'draft_scope' => trans(
        'These are working drafts. Student attempts, charges and published definitions retain their accepted facts.'
    ),
    'saving' => trans('Wait for the credit draft save to finish before changing or leaving this workflow.'),
    'uncertain' => trans(
        'The save result is unknown. Compare current settings before saving again or reviewing publication.'
    ),
    'changed' => trans(
        'The credit save was refused or its source changed. Compare current settings before saving again.'
    ),
    'observed' => trans(
        'This read shows current settings. It does not prove that the earlier interrupted save was accepted.'
    ),
    'verified' => trans(
        'Current source verified. Your unfinished credit values have been retained. Review them before saving.'
    ),
    'replaced' => trans('The credit draft now uses the verified current settings.'),
    'invalid_policy' => trans(
        'Use an aligned credit minimum, maximum and increment with a permitted default. Student choices '
        . 'require a retained variable-credit course.'
    ),
    'unrecorded' => trans('Not recorded in this publication'),
    'unbound' => trans(
        'No course publication is selected. These limits come from the course draft. '
        . 'Choose a published course definition before publishing this offering.',
    ),
    'draft_inherit' => trans('Use the course draft default'),
    'draft_fixed_help' => trans('The course draft allows {value} academic credits.'),
];
