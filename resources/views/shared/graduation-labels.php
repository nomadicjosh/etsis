<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'evaluation_history_link' => trans('Back to graduation history'),
    'open_degree_progress' => trans('Open Degree progress'),
    'historical_evaluation_help' => trans(
        'This is the original eligibility evaluation, not a current credential or a new review.'
    ),
    'direct_evaluation_failed' => trans('The recorded evaluation could not be loaded. You can retry this evaluation.'),
    'current_pursuit_program' => trans('Current program label'),
    'queue_retry' => trans('Retry conferral candidate page'),
    'queue_refresh' => trans('Refresh accepted candidate page'),
    'queue_first' => trans('Find current conferral candidates'),
    'queue_loading' => trans('Reading conferral candidates…'),
    'queue_failed' => trans('This candidate page could not be read. Retry its original cursor.'),
    'queue_retained' => trans('The accepted candidate page and your selection remain. Retry the exact failed page.'),
    'queue_position' => trans('Candidate page {page}'),
    'queue_count' => trans('{count} candidates on this page.'),
    'queue_selected' => trans('Selected for review: {count} of 10'),
    'queue_remove' => trans('Remove {name} from selection'),
    'queue_limit' => trans(
        'Choose no more than ten candidates across all pages. Remove a selection before adding another.'
    ),
    'queue_pages' => trans('Conferral candidate pages'),
    'queue_bound' => trans('Fifty candidate pages reached. Start current discovery to continue.'),
    'queue_draft_help' => trans(
        'Selections and your reason stay together across pages. The next review checks every selected candidate.'
    ),
    'queue_moved' => trans(
        'The opened candidate is no longer on this page. Check your selection before a fresh review.'
    ),
    'queue_leave' => trans('Leave this conferral selection and reason? Unsaved working choices will be discarded.'),
    'retry_current' => trans('Retry graduation record'),
    'refresh_current' => trans('Refresh graduation record'),
    'current_failed' => trans('This graduation record could not be read. Retry before starting another decision.'),
    'history_loading' => trans('Reading credential decision history…'),
    'retry_history' => trans('Retry credential history page'),
    'refresh_history' => trans('Refresh accepted credential history page'),
    'fresh_history' => trans('Read fresh credential history'),
    'previous_history' => trans('Previous credential history page'),
    'close_history' => trans('Close credential history'),
    'history_pages' => trans('Credential history pages'),
    'history_failed' => trans('This credential history page could not be read. Retry its original cursor.'),
    'history_retained' => trans('The accepted credential history page remains displayed. Retry the exact failed page.'),
    'history_position' => trans('History page {page} · Entries through {through} · Current record version {current}'),
    'history_ready' => trans('{count} credential decisions on this page.'),
    'history_cutoff' => trans('Entries retain this recording cutoff. Read fresh history to include later decisions.'),
    'history_limit' => trans('Two hundred credential history pages reached. Start fresh discovery or seek review.'),
    'no_current_credential' => trans('No current credential'),
    'former_credential' => trans(
        'There is no current credential. A previous award remains in credential decision history.'
    ),
    'last_eligibility' => trans('Last reviewed eligibility: {title} · {date}'),
    'check_current' => trans('Check current graduation record'),
    'retry_original' => trans('Retry original graduation decision'),
    'review_stale' => trans(
        'Graduation information changed or this review expired. Review the decision again before confirming.',
    ),
    'confirm_uncertain' => trans(
        'The result could not be confirmed. Retry the original decision or check the current record '
        . 'before starting another review.',
    ),
    'check_saved_credential_decision' => trans('Check saved credential decision'),
    'check_saved_credential_failed' => trans(
        'The saved decision could not be verified. Check again or retry the original request.'
    ),
    'find_credential_decision' => trans('Find saved credential decision'),
    'credential_lookup_label' => trans('Credential decision reference'),
    'credential_decision_reference' => trans('Credential decision reference: {reference}'),
    'credential_keep_reference' => trans(
        'Keep this reference to find your saved decision in credential decision history.'
    ),
    'credential_reference_invalid' => trans('Enter a valid 26-character credential decision reference.'),
    'loading_credential_receipt' => trans('Loading the saved credential decision…'),
    'credential_receipt_missing' => trans('No saved credential decision was found for this reference.'),
    'credential_receipt_failed' => trans('This decision could not be read. Check the same reference again.'),
    'saved_credential_decision' => trans('Original credential decision'),
    'compare_credential_decision' => trans('Check current credential'),
    'current_credential_comparison' => trans('Current credential on this pursuit'),
    'credential_comparison_ready' => trans('Current credential status verified.'),
    'credential_comparison_failed' => trans('The current credential could not be checked. Try again from the original decision.'),
    'saved_credential_help' => trans(
        'This is the original accepted decision, not the current credential. Later decisions remain separate.'
    ),
    'check_saved_evaluation' => trans('Check saved graduation evaluation'),
    'check_saved_evaluation_failed' => trans(
        'The saved evaluation could not be verified. Check again or retry the original decision.'
    ),
    'find_evaluation' => trans('Find recorded evaluation'),
    'back_evaluation_lookup' => trans('Back to the history page'),
    'back_current_graduation' => trans('Back to current graduation record'),
    'evaluation_version' => trans('Evaluation version: {version}'),
    'evaluation_reference' => trans('Evaluation reference: {reference}'),
    'evaluation_keep_reference' => trans(
        'Keep this reference to find your saved evaluation in credential decision history.'
    ),
    'evaluation_lookup_staff' => trans('Evaluation version or your saved reference'),
    'evaluation_lookup_owner' => trans('Evaluation version'),
    'evaluation_invalid_staff' => trans(
        'Enter an evaluation version from 1 to 2,000 or a valid 26-character reference.'
    ),
    'evaluation_invalid_owner' => trans('Enter an evaluation version from 1 to 2,000.'),
    'evaluation_not_found' => trans('No recorded evaluation was found for this selection.'),
    'evaluation_lookup_failed' => trans('This evaluation could not be read. Retry the same selection.'),
    'view_evaluation' => trans('View recorded evaluation'),
    'view_correction_evaluation' => trans('View original evaluation for the corrected credential'),
    'view_revocation_evaluation' => trans('View original evaluation for the revoked credential'),
    'view_conferral_evaluation' => trans('View evaluation used for this conferral'),
    'verify_evaluation' => trans('Verify recorded calculation'),
    'progress_reference_label' => trans('Saved degree progress reference (optional)'),
    'progress_reference' => trans('Saved degree progress reference: {reference}'),
    'use_recorded_progress' => trans('Use this review for graduation eligibility'),
    'back_recorded_progress' => trans('Back to the saved degree progress review'),
    'verifying_evaluation' => trans('Checking the original calculation…'),
    'evaluation_verified' => trans('The original inputs reproduce the recorded calculation.'),
    'evaluation_mismatch' => trans('The original inputs produced a different result. Send the evaluation for review.'),
    'evaluation_verification_failed' => trans('The recorded calculation could not be checked. Try again.'),
    'recorded_evaluation' => trans('Recorded graduation evaluation'),
    'loading_evaluation' => trans('Loading the recorded evaluation…'),
    'close_evaluation' => trans('Close recorded evaluation'),
    'retry_evaluation' => trans('Retry recorded evaluation'),
    'evaluation_denied' => trans(
        'This graduation record is no longer available to you. Reopen it from your authorized records.',
    ),
    'evaluation_failed' => trans('The recorded evaluation could not be loaded. You can retry or close this view.'),
    'confirmed' => trans('Confirmed'),
    'unconfirmed' => trans('Not confirmed'),
    'evaluation_summary' => [
        'title' => trans('Retained academic evaluation'),
        'date' => trans('Evaluation date: {date}. {count} academic records checked.'),
        'feasible' => trans('A complete course-group placement was found.'),
        'incomplete' => trans('A complete course-group placement was not found.'),
        'help' => trans(
            'This is the original eligibility evidence, separate from the current credential and current degree '
            . 'progress. Individual historical coursework and protected staff reasons are withheld.',
        ),
        'needs_review' => trans('Needs review'),
        'version' => trans('Version'),
        'minimum' => trans('Minimum'),
        'min_credits_milli' => trans('Earned credits'),
        'min_resident_milli' => trans('Institutional credits'),
        'min_cumulative_gpa_milli' => trans('Cumulative GPA'),
        'min_overall_gpa_milli' => trans('Overall GPA'),
        'min_final_resident_milli' => trans('Final credits earned here'),
        'check' => trans('{name}: required {required}; observed {actual}. {status}.'),
        'history_gaps' => trans('Earlier history was unknown for some work at this review.'),
        'gpa' => trans('Cumulative GPA: {cumulative}. Overall GPA: {overall}.'),
        'explanations_not_recorded' => trans('Explanations were not recorded for this saved review.'),
        'help_saved' => trans(
            'This is the original eligibility evidence, separate from the current credential and current degree '
            . 'progress. Courses in progress at this review are not listed individually, and protected staff '
            . 'reasons are withheld.',
        ),
        'explanations_omitted' => trans(
            'Explanations were not kept for this saved review because the audit was too large to store with it.',
        ),
        'courses' => trans('{count} required courses'),
        'credits' => trans('{count} required credits'),
        'coverage' => trans('{courses} courses / {credits} credits in the recorded placement.'),
        'exceptions' => [
            'minimum' => trans('The approved reduction changed the published minimum from {published} to {required}.'),
            'group_minimums' => [
                'min_credits_milli' => trans('Group credit minimum reduced from {published} to {required}.'),
                'min_courses' => trans('Group course count reduced from {published} to {required}.'),
                'min_gpa_milli' => trans('Group GPA minimum reduced from {published} to {required}.'),
                'min_course_grade_points_milli' => trans(
                    'Group minimum grade points per course reduced from {published} to {required}.'
                ),
            ],
            'waivers' => trans(
                'Courses waived in this group: {count}. Waivers grant no credit and leave group minimums unchanged.'
            ),
            'substitutions' => trans(
                'Placements using approved substitutions in this group: {count}.'
            ),
            'course_publication_acceptances' => trans('Placements using an approved course publication: {count}.'),
            'unmet' => [
                'unmet_title' => trans('What remains'),
                'unmet_none' => trans('No unmet requirement was found in this recorded summary.'),
                'unmet_minimum' => trans(
                    '{label}: {name} is below the required {required}; observed {observed}, short by {shortfall}.'
                ),
                'unmet_minimum_unconfirmed' => trans(
                    '{label}: {name} (required {required}) could not be confirmed from the recorded evidence.'
                ),
                'unmet_group_credits' => trans('{label}: {group} needs {credits} more credits.'),
                'unmet_group_courses' => trans('{label}: {group} needs {courses} more courses.'),
                'unmet_group_both' => trans(
                    '{label}: {group} needs {credits} more credits and {courses} more courses.'
                ),
                'unmet_group_gpa' => trans(
                    '{label}: {group} averages {observed}, below the required group GPA of {required}; its highest '
                    . 'eligible grade is {best}.'
                ),
                'unmet_placement' => trans(
                    'A complete course-group placement was not established, so remaining group requirements '
                    . 'could not be listed.'
                ),
            ],
        ],
        'no_coverage' => trans('Placement not established.'),
        'statuses' => [
            'satisfied' => trans('Satisfied'),
            'below_minimum' => trans('Below minimum'),
            'not_required' => trans('Not required'),
            'unknown' => trans('Unknown'),
        ],
    ],
    "title" => trans("Graduation & credentials"),
    "queue" => trans("Group conferral queue"),
    "back" => trans("Back to record"),
    "back_queue" => trans("Back to conferral queue"),
    "loading" => trans("Loading graduation record…"),
    "empty" => trans("No credential is recorded for this pursuit."),
    "help" => trans(
        "Eligibility records the reviewed academic evidence and institutional clearance. Conferral "
        . "is a separate authorized decision and closes only this pursuit."
    ),
    "eligible" => trans("Eligible for conferral"),
    "deferred" => trans("Eligibility incomplete"),
    "review_eligibility" => trans("Review eligibility"),
    "confer" => trans("Review conferral"),
    "correct" => trans("Correct title or honors"),
    "revoke" => trans("Revoke credential"),
    "history" => trans("Credential decision history"),
    "more" => trans("More decisions"),
    "credential_title" => trans("Credential title"),
    "awarded_on" => trans("Graduation date"),
    "term" => trans("Graduation term"),
    "honors" => trans("Honors (optional)"),
    "reason" => trans("Reason and supporting evidence"),
    "attested" => trans(
        "I verified the institution’s other graduation requirements and release clearances.",
    ),
    "history_acknowledged" => trans(
        "I reviewed any earlier-history gaps and verified the supporting records.",
    ),
    "academic_help" => trans(
        "All supported academic minimums and curriculum components must be satisfied. An "
        . "attestation cannot override a failed or unknown academic check."
    ),
    "date_help" => trans(
        "Enter the actual graduation date, on or before today. Earned work needs verified "
        . "completion dates. The academic review uses this date for recency checks."
    ),
    "review" => trans("Review decision"),
    "confirm" => trans("Confirm decision"),
    "revise" => trans("Revise review"),
    "saved" => trans("Graduation decision recorded."),
    "close_help" => trans(
        "Conferral closes this pursuit automatically. The student, account and other pursuits "
        . "remain available."
    ),
    "revoke_help" => trans(
        "Revocation retains the original award and its history. This does not reopen the pursuit or "
        . "change earned course credits."
    ),
    "correct_help" => trans(
        "Correct only the credential title or honors here. A change to graduation date, term or "
        . "curriculum requires revocation, a fresh eligibility review and a new conferral."
    ),
    "history_empty" => trans(
        "No graduation decisions have been recorded. A closed pursuit alone does not prove graduation.",
    ),
    "queue_help" => trans(
        "Choose up to ten candidates with recorded eligibility. Every selected candidate is "
        . "rechecked before the group is confirmed. If any review is stale, the entire selection "
        . "remains unconfirmed."
    ),
    "queue_empty" => trans(
        "No recorded eligible candidates are waiting for conferral. Review eligibility from each "
        . "student’s program record first."
    ),
    "select" => trans("Select candidate"),
    "review_group" => trans("Review selected conferrals"),
    "confirm_group" => trans("Confer selected group"),
    'group_reference' => trans('Group conferral reference {reference}'),
    'group_reference_label' => trans('Group conferral reference'),
    'group_keep_reference' => trans(
        'Keep this reference in your approved institutional records to find the saved group later.',
    ),
    'saved_group' => trans('Saved group conferral'),
    'saved_group_help' => trans(
        'These are the original credentials recorded together. Later changes appear in the current student record.',
    ),
    'find_saved_group' => trans('Find saved group conferral'),
    'check_saved_group' => trans('Check saved group conferral'),
    'group_receipt_failed' => trans(
        'Could not read a saved group for this reference. Check the reference and try again.',
    ),
    "group_saved" => trans(
        "The selected credentials were conferred and their pursuits closed.",
    ),
    "next" => trans("Next candidates"),
    "previous" => trans("Previous candidates"),
    "selected" => trans("Selected candidates"),
    "details" => trans("Credential details"),
    "eligibility" => trans("Eligibility decision"),
    "conferred" => trans("Credential conferred"),
    "corrected" => trans("Credential corrected"),
    "revoked" => trans("Credential revoked"),
    "recorded" => trans("Recorded"),
    "program" => trans("Program"),
    "components" => trans("Retained curriculum"),
    "requirements" => trans("Academic requirements"),
    "eligible_summary" => trans(
        "The retained curriculum allocation and all supported academic minimums are satisfied.",
    ),
    "deferred_summary" => trans(
        "Some graduation checks remain incomplete. Review the degree progress details before "
        . "recording a new eligibility decision."
    ),
    "choose" => trans("Choose at least one candidate."),
    "transfer_required" => trans(
        "This coursework belongs to a graduated pursuit. Formal transfer evaluation into the "
        . "receiving pursuit is required; ordinary reuse approval cannot make it count."
    ),
    "current" => trans("Current credential"),
    "history_note" => trans(
        "Original awards remain in history after correction or revocation. Protected reasons and "
        . "raw event details are excluded."
    ),
];
