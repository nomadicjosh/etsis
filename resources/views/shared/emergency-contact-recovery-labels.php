<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

return [
    'loading' => trans_html('Loading emergency contacts…'),
    'load_failed' => trans_html('Emergency contacts could not be loaded.'),
    'retry' => trans_html('Retry emergency contact read'),
    'denied' => trans_html('Emergency contact details are not available for this account.'),
    'compare_help' => trans_html(
        'Your list is still here. Compare it with the saved list before trying to save again.',
    ),
    'compare' => trans_html('Compare saved emergency contacts'),
    'compare_ready' => trans_html('Review the saved contacts in priority order. Neither choice saves anything.'),
    'compare_failed' => trans_html('The saved contacts could not be checked. Your draft is still here.'),
    'saved_list' => trans_html('Saved emergency contacts in priority order'),
    'saved_empty' => trans_html('The saved list has no emergency contacts.'),
    'keep' => trans_html('Keep my draft list'),
    'use_saved' => trans_html('Use the saved list'),
];
