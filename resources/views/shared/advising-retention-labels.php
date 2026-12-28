<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Advising record retention'),
    'intro' => trans(
        'Advising check-in conversations, advising appointments and the notices about them are kept for the '
        . 'retention period after the later of the student\'s last enrollment and their newest advising record. '
        . 'Students past that point are listed here for review. Nothing is deleted until a staff member approves '
        . 'it, and a legal hold pauses deletion. Advisor assignments, registrations and academic records are never '
        . 'deleted here.'
    ),
    'refresh' => trans('Refresh'),
    'loading' => trans('Loading advising record retention.'),
    'failed' => trans('Advising record retention could not be loaded. Try again.'),
    'denied' => trans('You do not have access to advising record retention.'),
    'policy_heading' => trans('Retention period'),
    'years' => trans('Years after the last enrollment'),
    'years_help' => trans(
        'A whole number from 1 to 50. The change applies to the next review and every later approval.'
    ),
    'years_invalid' => trans('Choose a whole number of years from 1 to 50.'),
    'policy_current' => trans('Records are kept {years} years after the last enrollment.'),
    'policy_updated' => trans('Last changed {when}.'),
    'save_policy' => trans('Save retention period'),
    'policy_saved' => trans('The retention period was saved.'),
    'queue_heading' => trans('Waiting for review'),
    'empty' => trans('No students are waiting for review.'),
    'count' => trans('Students on this page: {count}'),
    'next' => trans('Next page'),
    'first' => trans('First page'),
    'unnamed' => trans('No name on record'),
    'institutional_id' => trans('Institutional ID'),
    'no_id' => trans('None recorded'),
    'last_enrolled' => trans('Last enrollment ended'),
    'never_enrolled' => trans('No enrollment recorded'),
    'latest_record' => trans('Newest advising record'),
    'earliest_record' => trans('Oldest advising record'),
    'eligible' => trans('Past retention since'),
    'counts' => trans('Check-ins: {checkins}. Appointments: {appointments}. Notices: {updates}.'),
    'dispose' => trans('Delete records'),
    'dispose_for' => trans('Delete advising records for {name}'),
    'keep' => trans('Keep longer'),
    'keep_for' => trans('Keep advising records longer for {name}'),
    'dispose_heading' => trans('Delete these advising records'),
    'keep_heading' => trans('Keep these advising records longer'),
    'dispose_warning' => trans(
        'Deleting removes the conversations, private notes, appointments and notices for good, including their '
        . 'recovery copies. Only a record of what was deleted, when and by whom is kept.'
    ),
    'keep_warning' => trans('The student leaves the list until the extra time passes, then returns for review.'),
    'keep_years' => trans('More years to keep them'),
    'keep_years_option' => trans('{count} more years'),
    'reason' => trans('Reason'),
    'reason_help' => trans('Up to 500 characters. Stored encrypted with the decision.'),
    'reason_required' => trans('Give a reason of up to 500 characters.'),
    'review' => trans('Review'),
    'cancel' => trans('Cancel'),
    'reviewing' => trans('Checking the records as they are now.'),
    'reviewed' => trans('Check the details, then confirm.'),
    'confirm_dispose' => trans('Confirm deletion'),
    'confirm_keep' => trans('Confirm keep longer'),
    'disposed' => trans('The advising records were deleted.'),
    'kept' => trans('The advising records will be kept longer.'),
    'reference' => trans('Reference: {reference}.'),
    'retry' => trans('Retry original request'),
    'uncertain' => trans('We could not confirm whether your decision was saved. Retry the original request.'),
    'stale' => trans('These records changed since they were reviewed. The list was refreshed.'),
    'gone' => trans('This student is no longer waiting for review. The list was refreshed.'),
    'invalid' => trans('Check the details and try again.'),
    'holds_heading' => trans('Legal holds'),
    'holds_intro' => trans('A legal hold keeps all of a student\'s advising records until it is released.'),
    'holds_empty' => trans('No advising records are on a legal hold.'),
    'holds_more' => trans('Only the first 100 legal holds are shown.'),
    'placed' => trans('Placed {when}'),
    'release' => trans('Release hold'),
    'release_for' => trans('Release the legal hold for {name}'),
    'release_heading' => trans('Release this legal hold'),
    'confirm_release' => trans('Release hold'),
    'released' => trans('The legal hold was released.'),
    'place_heading' => trans('Place a legal hold'),
    'student_id' => trans('Student institutional ID'),
    'student_id_required' => trans('Enter the student\'s institutional ID.'),
    'place' => trans('Place legal hold'),
    'placed_hold' => trans('The legal hold was placed.'),
    'not_recorded' => trans('Not recorded'),
];
