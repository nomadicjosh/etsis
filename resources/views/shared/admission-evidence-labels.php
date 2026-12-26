<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

return [
    'count' => trans_html('{count} of 10 files selected. Confirmation retains these files as decision evidence.'),
    'loading' => trans_html('Loading evidence choices…'),
    'refresh' => trans_html('Refresh evidence choices'),
    'retry' => trans_html('Retry evidence read'),
    'failed' => trans_html('Evidence choices could not be read. Your selections are retained.'),
    'denied' => trans_html('Evidence choices are no longer available with your current access.'),
    'unavailable' => trans_html('Not available for a new decision.'),
    'changed' => trans_html('This file changed after you selected it. Review its current version or remove it.'),
    'use_current' => trans_html('Use current file revision'),
    'use_named' => trans_html('Use current file revision for {file}'),
    'limit' => trans_html('Choose up to ten available files.'),
    'missing' => trans_html('Some selected files are no longer listed. Remove those selections to continue.'),
    'remove_missing' => trans_html('Remove selections for missing files'),
    'review_changed' => trans_html('Review or remove the changed and unavailable selections before continuing.'),
    'load_before_review' => trans_html('Load the current file choices before reviewing this decision.'),
    'heading' => trans_html('Decision evidence'),
    'not_recorded' => trans_html('Earlier document evidence was not recorded.'),
    'none_selected' => trans_html('No uploaded files were selected for this decision.'),
    'choose' => trans_html('Choose evidence'),
    'legend' => trans_html('Files used for this decision'),
    'help' => trans_html(
        'Choose available files you relied on, up to ten. A safety scan does not verify a document’s authenticity.',
    ),
    'download' => trans_html('Download'),
    'download_named' => trans_html('Download {file}'),
    'empty' => trans_html('No uploaded documents are available.'),
    'clear' => trans_html('Clear selection'),
];
