<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Document retention review'),
    'intro' => trans(
        'Uploaded admissions documents are kept for a retention period. For someone who never enrolled, it runs '
        . 'from their latest admissions decision; for a student, from their last enrollment; and never ends before '
        . 'the newest upload plus the period. People past that point are listed here for review. Nothing is '
        . 'removed until a staff member approves it.'
    ),
    'protected_intro' => trans(
        'Files under a hold, files used in an admissions decision and files whose own retention date is later are '
        . 'always kept. Place holds from an application\'s Documents panel, under Document preservation.'
    ),
    'refresh' => trans('Refresh'),
    'loading' => trans('Loading document retention review.'),
    'failed' => trans('Document retention review could not be loaded. Try again.'),
    'denied' => trans('You do not have access to document retention review.'),
    'policy_heading' => trans('Retention periods'),
    'applicant_years' => trans('Years after the decision, for applicants who never enrolled'),
    'student_years' => trans('Years after the last enrollment, for students'),
    'years_help' => trans(
        'Whole numbers from 1 to 50. A change applies to the next review and every later approval.'
    ),
    'years_invalid' => trans('Choose a whole number of years from 1 to 50.'),
    'policy_current' => trans(
        'Applicants who never enrolled: {applicant} years after the decision. Students: {student} years after the '
        . 'last enrollment.'
    ),
    'policy_updated' => trans('Last changed {when}.'),
    'save_policy' => trans('Save retention periods'),
    'policy_saved' => trans('The retention periods were saved.'),
    'queue_heading' => trans('Waiting for review'),
    'empty' => trans('No one is waiting for review.'),
    'count' => trans('People on this page: {count}'),
    'next' => trans('Next page'),
    'first' => trans('First page'),
    'unnamed' => trans('No name on record'),
    'institutional_id' => trans('Institutional ID'),
    'no_id' => trans('None recorded'),
    'basis' => trans('Measured as'),
    'basis_applicant' => trans('Applicant who never enrolled'),
    'basis_student' => trans('Student'),
    'decided' => trans('Latest admissions decision'),
    'last_enrolled' => trans('Last enrollment ended'),
    'latest_upload' => trans('Newest upload'),
    'earliest_upload' => trans('Oldest upload'),
    'eligible' => trans('Past retention since'),
    'counts' => trans('Documents kept: {documents}. Ready to remove: {removable}.'),
    'dispose' => trans('Remove documents'),
    'dispose_for' => trans('Remove documents for {name}'),
    'dispose_separated' => trans(
        'You released a document hold for this person, so another person must approve removing the documents. '
        . 'You can still keep them longer.'
    ),
    'keep' => trans('Keep longer'),
    'keep_for' => trans('Keep documents longer for {name}'),
    'dispose_heading' => trans('Remove these documents'),
    'keep_heading' => trans('Keep these documents longer'),
    'dispose_warning' => trans(
        'Removing deletes the files that are ready to remove for good, from local storage or Amazon S3. Each file '
        . 'keeps only an encrypted record that it was removed, when and by whom. Protected files stay.'
    ),
    'keep_warning' => trans('The person leaves the list until the extra time passes, then returns for review.'),
    'keep_years' => trans('More years to keep them'),
    'keep_years_option' => trans('{count} more years'),
    'reason' => trans('Reason'),
    'reason_help' => trans('Up to 500 characters. Stored encrypted with the decision.'),
    'reason_required' => trans('Give a reason of up to 500 characters.'),
    'review' => trans('Review'),
    'cancel' => trans('Cancel'),
    'reviewing' => trans('Checking the documents as they are now.'),
    'reviewed' => trans('Check the details, then confirm.'),
    'confirm_dispose' => trans('Confirm removal'),
    'confirm_keep' => trans('Confirm keep longer'),
    'disposed' => trans('Removal was approved. The files are deleted by the background document worker.'),
    'kept' => trans('The documents will be kept longer.'),
    'reference' => trans('Reference: {reference}.'),
    'retry' => trans('Retry original request'),
    'uncertain' => trans('We could not confirm whether your decision was saved. Retry the original request.'),
    'stale' => trans('These documents changed since they were reviewed. The list was refreshed.'),
    'gone' => trans('This person is no longer waiting for review. The list was refreshed.'),
    'invalid' => trans('Check the details and try again.'),
    'not_recorded' => trans('Not recorded'),
];
