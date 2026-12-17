<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

return [
    'title' => trans_html('Drop selected courses'),
    'search_label' => trans_html('Find a registered course'),
    'search' => trans_html('Search courses'),
    'selection' => trans_html('Selected courses'),
    'intro' => trans_html(
        'Select up to ten courses. Review each drop/add deadline, transcript effect and charge treatment '
        . 'before changing anything.'
    ),
    'count' => trans_html('{count} of 10 courses selected. Nothing changes until confirmation.'),
    'remove' => trans_html('Remove'),
    'review' => trans_html('Review selected drops'),
    'reviewing' => trans_html('Reviewing the selected course drops…'),
    'review_failed' => trans_html('The drop review could not be read. Your selection is retained; review it again.'),
    'replaced' => trans_html(
        'A selected registration changed. We cleared that choice. Review the current course before selecting it again.'
    ),
    'changed' => trans_html('Your selection changed. Review the selected courses again.'),
    'fresh' => trans_html(
        'Current drop details are required. Refresh the courses, compare your choices and review again.'
    ),
    'refresh' => trans_html('Refresh drop choices'),
    'loading' => trans_html('Loading the selected student’s current registrations…'),
    'failed' => trans_html('Course choices could not be read. Retry this search and page; your selection is retained.'),
    'retry_read' => trans_html('Retry course choices'),
    'empty' => trans_html('No ungraded active registrations match. Posted grades need registrar review.'),
    'previous' => trans_html('Previous courses'),
    'more' => trans_html('More courses'),
    'back' => trans_html('Back'),
    'neutral' => trans_html('Course drops'),
    'limit' => trans_html(
        'These linked courses exceed the ten-course limit. Ask the registrar to review the full set.'
    ),
    'page_limit' => trans_html('The course page limit was reached. Narrow the search or contact the registrar.'),
    'seed_course' => trans_html('Selected registration'),
    'seed_section' => trans_html('Linked course'),
    'preview' => trans_html('Review selected drops'),
    'confirm' => trans_html('Confirm selected drops'),
    'change' => trans_html('Change selection'),
    'check' => trans_html('Check saved drops'),
    'checking' => trans_html('Checking the original saved drop result…'),
    'check_failed' => trans_html('The saved result could not be verified. Retry the original request or check again.'),
    'pending' => trans_html('Resolve the original drop confirmation before changing or leaving this workflow.'),
    'leave' => trans_html('Discard this unfinished course drop selection and leave?'),
    'all_or_none' => trans_html(
        'All selected drops are saved together. If any course cannot be changed, none of these drops are saved. '
        . 'No cash refund is issued.'
    ),
    'blocked' => trans_html(
        'A selected drop would leave a required co-requisite unsupported. '
        . 'Include the linked courses, then review all drops together.'
    ),
    'warning' => trans_html(
        'This leaves a required co-requisite unsupported. Institutional policy permits proceeding with this warning.'
    ),
    'include' => trans_html('Include linked courses'),
    'linked_limit' => trans_html(
        'This exceeds the ten-course selection limit. Ask the registrar to review these dependencies.'
    ),
    'dates' => trans_html('Effective {effective}. Drop/add ends {deadline}.'),
    'early' => trans_html(
        'Remove the current enrollment and academic credit. Reverse the original course charge if present.'
    ),
    'audit_early' => trans_html(
        'Remove this audit from current enrollment and academic records. Reverse the original course charge if present.'
    ),
    'audit_late' => trans_html(
        'The transcript will show AU/W for this withdrawn audit. It earns no academic credit and is excluded '
        . 'from GPA. The original charge remains.'
    ),
    'late' => trans_html(
        'Keep the attempted course with grade {grade} and no earned credit. Keep its charge. GPA: {gpa}.'
    ),
    'included' => trans_html('included'),
    'excluded' => trans_html('excluded'),
    'credit_review' => trans_html(
        'Scheduled account credit: {amount}. This reduces registration charges; it does not issue a cash refund.'
    ),
    'credit_none' => trans_html('No additional registration-charge credit is due under this schedule.'),
    'ceu_preserved' => trans_html(
        'This academic withdrawal preserves the independently recorded CEUs. '
        . 'Any CEU correction or revocation requires a separate reviewed decision.'
    ),
    'expiry' => trans_html(
        'Reviews expire after 20 minutes. Any account credit is considered separately for a refund; '
        . 'other institutional fees stay unchanged.'
    ),
    'done' => trans_html('Course drops completed'),
    'result' => trans_html(
        '{removed} removed during drop/add; {withdrawn} withdrawn with retained grades and charges.'
    ),
    'staff_saved_find' => trans_html('Find saved grouped drop'),
    'saved_find' => trans_html('Find your saved grouped drop'),
    'saved_reference' => trans_html('Grouped drop reference'),
    'saved_reference_help' => trans_html(
        'Keep this reference to look up the group if the page closes during confirmation. '
        . 'The reference itself does not mean the drops were saved.'
    ),
    'saved_invalid_reference' => trans_html('Enter a valid 26-character grouped drop reference.'),
    'saved_read_failed' => trans_html('The saved group could not be read. Check the same reference to retry.'),
    'saved_missing' => trans_html('No saved group matches this reference for your account and student record.'),
    'saved_section_number' => trans_html('section {number}'),
    'reference' => trans_html('Reference: '),
    'view_enrollment' => trans_html('View dropped or withdrawn enrollment status for {section}'),
    'view_drop_charge' => trans_html('View original charge outcome for {section}'),
    'reading_enrollment' => trans_html('Reading the selected drop confirmation…'),
    'retry_enrollment' => trans_html('Retry selected drop confirmation'),
    'enrollment_read_failed' => trans_html('The selected drop confirmation could not be read.'),
    'back_to_receipt' => trans_html('Back to grouped drop confirmation'),
    'return' => trans_html('Return to registrations'),
];
