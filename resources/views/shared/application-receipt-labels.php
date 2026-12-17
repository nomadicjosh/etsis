<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

return [
    'program_search' => trans_html('Search all academic programs'),
    'program_query' => trans_html('Program code or title'),
    'program_more' => trans_html('Show more programs'),
    'program_find' => trans_html('Find programs'),
    'program_retry' => trans_html('Retry program search'),
    'program_loading' => trans_html('Finding programs…'),
    'program_loaded' => trans_html('{count} matching programs loaded. Choose one below.'),
    'program_closed' => trans_html(' — application not yet available'),
    'program_choose' => trans_html('Choose…'),
    'program_missing' => trans_html('The linked program is unavailable. Search for a program or contact admissions.'),
    'program_failed' => trans_html(
        'Could not verify the program results. Your choices are unchanged. Retry the search or enter a new query.'
    ),
    'reference' => trans_html('Application submission reference'),
    'change_intake' => trans_html('Discard your unfinished application answers and change the program or entry term?'),
    'discard' => trans_html('Discard the unfinished answers in this drawer and open the submitted application?'),
    'open' => trans_html('View this application'),
    'unavailable_application' => trans_html('We could not open that application. Check your account or try again.'),
    'latest' => trans_html('Return to latest applications'),
    'refreshed' => trans_html('Showing the current status of the selected application.'),
    'selected' => trans_html('Showing the current status of the application on this receipt.'),
    'find' => trans_html('Find submission receipt'),
    'hint' => trans_html('Save this reference to check your submission after leaving this page.'),
    'check' => trans_html('Check saved application'),
    'checking' => trans_html('Checking the submitted application…'),
    'retry' => trans_html('Retry original submission'),
    'uncertain' => trans_html('Submission could not be confirmed. Check the saved application before retrying.'),
    'unavailable' => trans_html('No receipt could be confirmed. Check the reference or try again later.'),
    'denied' => trans_html('Access has changed. Sign in again to check this submission.'),
    'different' => trans_html('The saved application differs from this review. Check the original before continuing.'),
    'confirmed' => trans_html('Application submission confirmed'),
    'original' => trans_html('Original program and entry term'),
    'recorded' => trans_html('Recorded on'),
];
