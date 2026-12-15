<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'identity_change' => [
        'title' => trans('Change institutional ID'),
        'context' => trans('Person identity'),
        'identifier' => trans('Institutional ID'),
        'generate' => trans('Generate a new institutional ID'),
        'reason' => trans('Reason for ID correction'),
        'help' => trans('Enter a replacement ID or select generation. Earlier records keep their history.'),
        'save' => trans('Save ID'),
        'saved' => trans('Institutional ID updated.'),
        'unchanged' => trans('The institutional ID is unchanged.'),
    ],
    'contact_receipts' => [
        'institutional_id' => trans('Institutional ID revision'),
        'profile' => trans('Person profile revision'),
        'contact' => trans('Contact information revision'),
        'addresses' => trans('Address book revision'),
        'emergency' => trans('Emergency contacts revision'),
        'check' => trans('Check saved change'),
        'find' => trans('Find my saved change'),
        'revision' => trans('Revision to check'),
        'invalid' => trans('Enter a positive revision number.'),
        'missing' => trans('No matching change could be verified.'),
        'loading' => trans('Checking your saved change…'),
        'help' => trans('This is the original change. The editor shows the last loaded record.'),
    ],
    'retry' => trans('Retry original request'),
    'uncertain' => trans(
        'The result is uncertain. Your original request is locked. Retry it before changing this workflow.'
    ),
    'updates' => [
        'latest' => trans('Latest campus updates'),
        'loading' => trans('Loading campus updates…'),
        'opening' => trans('Checking access to this update…'),
        'failed' => trans('This update could not be loaded. Please try again.'),
        'unavailable' => trans('This update is no longer available.'),
        'empty' => trans('No campus updates yet'),
        'help' => trans('Published campus updates will appear here.'),
        'retry_page' => trans('Retry campus updates'),
        'older' => trans('Older campus updates'),
        'open' => trans('Read update'),
    ],
    'student_links_loading' => trans('Checking your student records…'),
    'student_links_failed' => trans('Your student records could not be checked. Please try again.'),
    'student_links_retry' => trans('Retry student records'),
    'profile_failed' => trans('Could not save the profile changes. Your draft is still here.'),
    'confirmation_saving' => trans('Saving the original confirmation…'),
    'review_changed' => trans(
        'This review is no longer current. Revise and review the details before confirming again.'
    ),
    'saved_refresh' => trans('The confirmation was saved. Reopen the application to refresh its status.'),
    'denied' => trans('Private workflow details have been cleared because access is unavailable.'),
];
