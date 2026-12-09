<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

return [
    'compare_help' => trans_html('Your edits are still here. Check the saved contact information before saving again.'),
    'refresh' => trans_html('Compare saved contact information'),
    'loading' => trans_html('Checking your saved contact information…'),
    'failed' => trans_html('The saved contact information could not be checked. Your edits are still here.'),
    'ready' => trans_html(
        'Review these saved values. Keeping your edits also takes the latest values for fields you did not edit.',
    ),
    'keep' => trans_html('Keep my edits'),
    'use_current' => trans_html('Use saved values'),
    'denied' => trans_html('Your contact details have been cleared because access could not be verified.'),
    'preferred_name' => trans_html('Saved preferred name'),
    'phone' => trans_html('Saved phone number'),
    'address' => trans_html('Saved mailing address'),
    'empty' => trans_html('Not entered'),
    'managed' => trans_html(
        'Dated addresses now control the mailing address. An unsaved mailing edit cannot replace it.',
    ),
];
