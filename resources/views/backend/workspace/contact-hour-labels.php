<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Section contact hours'),
    'eyebrow' => trans('Teaching contact time'),
    'form' => trans('Section contact time'),
    'loading' => trans('Loading section contact time…'),
    'not_recorded' => trans('Contact hours were not recorded in this publication.'),
    'unknown' => trans('Weekly instructional contact time is unknown.'),
    'unavailable' => trans('Contact-time information is unavailable.'),
    'calculation' => trans(
        '{hours} weekly contact hours · {minutes} instructional minutes per typical teaching week'
    ),
    'applied' => trans('{unit} instructional minutes per contact hour; rounding {rounding} to a thousandth.'),
    'nearest' => trans('nearest'),
    'down' => trans('down'),
    'up' => trans('up'),
    'policy_version' => trans('Institutional policy {version}.'),
    'default_policy' => trans('Default policy: 50 minutes per contact hour.'),
    'help' => trans(
        'Contact hours describe direct instruction during a typical teaching week. They are separate from academic '
        . 'credits, elapsed timesheet hours, preparation and office hours. They do not calculate pay.'
    ),
    'working' => trans('Working calculation'),
    'selected' => trans('Selected offering publication'),
    'minutes' => trans('Weekly instructional minutes (optional)'),
    'input_help' => trans(
        'Blank means unknown; zero is an explicit value. Enter the typical instructional week, including eligible '
        . 'lecture/lab contact under institutional policy. The system does not infer it from course credits or '
        . 'cancelled/special meeting weeks.'
    ),
    'current_policy' => trans(
        'Current conversion: {unit} instructional minutes per contact hour, rounding {rounding}. Save the draft, '
        . 'then review and publish section details to retain the calculation. Earlier offerings stay unchanged.'
    ),
    'save' => trans('Save working contact time'),
    'saved' => trans('Working contact time saved. The current calculation was read separately.'),
    'publish' => trans('Review offering publication'),
    'back' => trans('Back to section'),
    'refresh' => trans('Refresh contact-time information'),
    'read_only' => trans('This view is read-only. Saving working instructional minutes requires catalog authority.'),
    'retry_read' => trans('Retry contact-time read'),
    'read_failed' => trans('Contact-time information could not be read. Retry this read separately or return.'),
    'compare' => trans('Compare current contact time'),
    'return_draft' => trans('Return to contact-time draft'),
    'current' => trans('Current saved contact time'),
    'your_draft' => trans('Your unfinished contact-time draft'),
    'raw' => trans('Entered weekly instructional minutes: {minutes}'),
    'adopt' => trans('Use current source and keep my contact-time draft'),
    'replace' => trans('Replace contact-time draft with current settings'),
    'verified' => trans('Current source verified. Your unfinished instructional minutes have been retained.'),
    'replaced' => trans('The contact-time draft now uses verified current settings.'),
    'invalid' => trans('Enter a whole number of weekly instructional minutes from 0 to 10080, or leave unknown.'),
    'saving' => trans('Wait for the contact-time save to finish before changing or leaving this workflow.'),
    'uncertain' => trans('The save result is unknown. Compare current contact time before saving again.'),
    'changed' => trans(
        'The contact-time save was refused or its source changed. Compare current settings before saving again.'
    ),
    'observed' => trans(
        'This read shows current settings. It does not prove that the earlier interrupted save was accepted.'
    ),
    'acknowledged' => trans(
        'The save was acknowledged. Read the current calculation separately; it may include later edits. '
        . 'Do not repeat the acknowledged save.'
    ),
];
