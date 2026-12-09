<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

return [
    'loading' => trans_html('Loading dated addresses…'),
    'read_failed' => trans_html('Dated addresses could not be loaded.'),
    'retry' => trans_html('Retry dated address read'),
    'denied' => trans_html('Dated address details are not available for this account.'),
    'compare_help' => trans_html('Your draft is still here. Compare it with the saved addresses before saving again.'),
    'compare' => trans_html('Compare saved addresses'),
    'compare_failed' => trans_html('The saved addresses could not be checked. Your draft is still here.'),
    'ready' => trans_html('No same-entry conflicts were found. Address dates will be checked when you save.'),
    'overlap' => trans_html('Some addresses changed in both lists. Review the differences before continuing.'),
    'open_ended' => trans_html('No end date'),
    'removed' => trans_html('Entry removed'),
    'saved' => trans_html('Saved dated addresses'),
    'empty' => trans_html('No dated addresses are saved.'),
    'draft' => trans_html('Your draft entry'),
    'saved_entry' => trans_html('Saved entry'),
    'conflicts' => trans_html('Addresses changed in both lists'),
    'limit' => trans_html('Combining the lists would exceed ten entries. Edit the draft or use the saved list.'),
    'keep' => trans_html('Keep my address edits'),
    'keep_nonconflicting' => trans_html('Keep only my non-conflicting edits'),
    'use_saved' => trans_html('Use saved addresses'),
    'edit_draft' => trans_html('Edit draft before comparing again'),
];
