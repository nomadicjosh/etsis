<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'report_row' => trans('report row {row}'),
    'report_help' => trans(
        'Pages list up to 50 students. Review the page before downloading. If results change, run the report again.'
    ),
    'report_changed' => trans('Results changed. Run the report again and review the page before downloading.'),
    'report_export_help' => trans(
        'The CSV contains the report results. Check current student directory privacy separately and follow your institution’s release procedure before sharing.'
    ),
    'privacy_check' => trans('Check directory privacy for {name}'),
    'unlinked_photo' => trans('No student record is linked to this photo match.'),
    'unlinked' => trans('No student record is linked to this applicant.'),
    'unlinked_person' => trans('No student record is linked to this person.'),
    'privacy_close' => trans('Close privacy notice'),
    'check' => trans('Check directory privacy'),
    'record_title' => trans('Student record'),
    'record_review' => trans('Record review'),
    'record_loading' => trans('Loading record details…'),
    'record_failed' => trans('The student record could not be loaded. Try again.'),
    'record_retry' => trans('Retry student record'),
    'directory_denied' => trans('Access to these records is unavailable. The search and results have been cleared.'),
    'record_unavailable' => trans('Student record unavailable'),
    'record_cleared' => trans(
        'Private student details have been cleared. Reopen the student record to check current access.'
    ),
    'enrollments_retry' => trans('Retry registration list'),
    'enrollments_failed' => trans('The requested registrations could not be loaded. Try again.'),
    'enrollments_more' => trans('Load more registrations'),
    'programs_retry' => trans('Retry program page'),
    'programs_failed' => trans('The requested program page could not be loaded. Try again.'),
    'programs_loading' => trans('Loading student programs…'),
    'programs_previous' => trans('Previous program page'),
    'programs_next' => trans('Next program page'),
    'programs_count' => trans('{count} programs on this page.'),
    'programs_more' => trans('More are available.'),
    'title' => trans('Student directory privacy'),
    'loading' => trans('Checking the current FERPA directory restriction…'),
    'restricted' => trans('FERPA directory restriction recorded'),
    'needs_review' => trans('FERPA-coded restriction needs history review'),
    'not_current' => trans('FERPA-coded restriction is not active today'),
    'none_recorded' => trans('No current FERPA directory restriction is recorded'),
    'general' => trans('The separate person-directory privacy setting is restricted.'),
    'help' => trans(
        'Before directory disclosure, verify the current restriction and institutional policy. '
        . 'Education records remain private; this notice does not grant disclosure permission.'
    ),
    'unavailable' => trans('Privacy status is unavailable. Verify with the registrar before directory disclosure.'),
    'denied' => trans('Student privacy status is no longer available to this account.'),
    'refresh' => trans('Refresh privacy status'),
    'as_of' => trans('Status date'),
    'owner_title' => trans('Your directory-information choice'),
    'staff_receipt_reference' => trans('Received privacy decision reference'),
    'staff_receipt_check' => trans('Check saved received privacy decision'),
    'staff_receipt_find' => trans('Find saved received privacy decision'),
    'staff_receipt_title' => trans('Saved received privacy decision'),
    'staff_receipt_failed' => trans('Could not read a saved received decision. Check the reference and try again.'),
    'staff_receipt_current' => trans('Read current received privacy record'),
    'staff_receipt_requested' => trans('Received restriction request recorded'),
    'staff_receipt_rescinded' => trans('Received rescission recorded'),
    'staff_receipt_voided' => trans('Received record voided'),
    'staff_receipt_help' => trans(
        'This is the original decision. A later record may have changed the current privacy status.'
    ),
    'owner_receipt_reference' => trans('Online privacy choice reference'),
    'owner_receipt_check' => trans('Check saved online privacy choice'),
    'owner_receipt_find' => trans('Find your saved online privacy choice'),
    'owner_receipt_title' => trans('Saved online privacy choice'),
    'owner_receipt_failed' => trans('Could not read a saved online choice. Check the reference and try again.'),
    'owner_receipt_requested' => trans('This decision recorded your online restriction request.'),
    'owner_receipt_rescinded' => trans('This decision recorded the rescission of your online request.'),
    'owner_receipt_help' => trans('This is the original choice. Refresh privacy status to read what applies now.'),
    'owner_help' => trans(
        'You can ask the institution to restrict disclosure of its designated directory information. '
        . 'Read the institution’s FERPA notice or contact the registrar about its scope. '
        . 'This choice does not change registration, account access or ordinary authorized staff access.'
    ),
    'owner_none' => trans('You have no recorded online directory-information choice.'),
    'owner_requested' => trans('Your online directory-information restriction is recorded.'),
    'owner_rescinded' => trans('You rescinded your online directory-information restriction.'),
    'owner_restricted' => trans(
        'A separate directory restriction is active. Changing your online choice does not end that restriction.'
    ),
    'owner_unverified' => trans(
        'An earlier directory record needs review. Contact the registrar before relying on its dates. '
        . 'Your online choice will not change that earlier record.'
    ),
    'staff_unverified' => trans(
        'An earlier entry has no verified placement decision. Check the original evidence before relying on its dates. '
        . 'Recording a separate request does not resolve the earlier entry.'
    ),
    'owner_legacy' => trans(
        'A separate FERPA-coded record also exists. Your online choice does not remove that record. '
        . 'Contact the registrar to review any remaining restriction.'
    ),
    'owner_general' => trans('The separate person-directory setting is not evidence of a student request.'),
    'owner_request' => trans('Request directory restriction'),
    'owner_rescind' => trans('Rescind my online request'),
    'owner_request_explanation' => trans(
        'I ask the institution to restrict disclosure of my designated directory information. '
        . 'This request continues until I explicitly rescind it; leaving the institution does not cancel it.'
    ),
    'owner_rescind_explanation' => trans(
        'I rescind my recorded online directory-information restriction. '
        . 'Other recorded restrictions and institutional disclosure rules still apply. '
        . 'This does not authorize release of other education records.'
    ),
    'owner_confirm' => trans('I have read the explanation and confirm this choice.'),
    'owner_confirm_request' => trans('Confirm directory restriction'),
    'owner_confirm_rescind' => trans('Confirm rescission of my online request'),
    'owner_cancel' => trans('Cancel this choice'),
    'owner_loaded' => trans('Your current directory-privacy status is ready.'),
    'owner_saved' => trans('Your choice was recorded. The current status is shown below.'),
    'owner_changed' => trans('Privacy records changed. Refresh your status before making another choice.'),
    'owner_denied' => trans('Your directory-privacy record is unavailable to this account.'),
    'owner_unavailable' => trans('Your directory-privacy status is unavailable. Refresh or contact the registrar.'),
    'owner_external_requested' => trans(
        'The institution has also recorded a request received outside this portal. '
        . 'Your online choice does not remove it. Contact the registrar to review that request.'
    ),
    'owner_external_rescinded' => trans(
        'The most recent request received outside this portal is recorded as rescinded.'
    ),
    'staff_title' => trans('Received directory requests'),
    'staff_help' => trans(
        'Record an actual student request received outside the portal. Keep the original evidence in approved '
        . 'private institutional custody and enter its reference here. Records take effect here when recorded; '
        . 'the received date does not invent earlier enforcement. Other requests and legacy restrictions stay separate.'
    ),
    'staff_none' => trans('No received directory request is currently recorded.'),
    'staff_requested' => trans('Received directory restriction is recorded.'),
    'staff_rescinded' => trans('Received directory restriction is recorded as rescinded.'),
    'staff_online' => trans('Online student choice'),
    'staff_legacy' => trans('Existing FERPA-coded record'),
    'staff_void_hold' => trans('Void legacy hold verification'),
    'staff_void_hold_help' => trans('This returns the evidence to review and preserves the underlying restriction.'),
    'staff_receipt_hold_voided' => trans('Legacy hold verification voided'),
    'staff_verify_hold' => trans('Verify legacy hold decision'),
    'staff_hold_date' => trans('Actual hold decision date'),
    'staff_hold_verified' => trans('Legacy hold decision verified'),
    'staff_receipt_hold_verified' => trans('Legacy hold verification recorded'),
    'staff_legacy_range' => trans('{start} through {end} · {id}'),
    'staff_legacy_open_range' => trans('From {start} · {id}'),
    'staff_legacy_reference' => trans('Legacy restriction reference'),
    'staff_legacy_none' => trans('No legacy restriction linked'),
    'staff_legacy_evidence' => trans(
        'Check the retained institutional record for the student’s actual request or rescission. '
        . 'If verified, record it using the original receipt date and the private evidence reference. '
        . 'Refer unresolved evidence to the registrar for review.'
    ),
    'staff_action' => trans('Receipt action'),
    'staff_request' => trans('Record received request'),
    'staff_rescind' => trans('Record received rescission'),
    'staff_void' => trans('Void the current received record'),
    'staff_void_help' => trans(
        'Void corrects a recorded receipt and restores the previous received-record state. '
        . 'It does not claim that the student rescinded a request. Enter correction evidence and a reason.'
    ),
    'staff_received_on' => trans('Date received'),
    'staff_recorded_at' => trans('Recorded at'),
    'staff_method' => trans('Evidence source'),
    'staff_paper' => trans('Paper request'),
    'staff_secure_message' => trans('Secure institutional message'),
    'staff_verified_email' => trans('Verified institutional email receipt'),
    'staff_institution_record' => trans('Retained institutional record'),
    'staff_evidence' => trans('Private evidence reference'),
    'staff_policy' => trans('Institutional policy reference'),
    'staff_reason' => trans('Reason for recording or correcting this receipt'),
    'staff_verified' => trans(
        'I verified the student’s actual request or correction evidence and the applicable policy.'
    ),
    'staff_review' => trans('Review received record'),
    'staff_confirm' => trans('Confirm received record'),
    'staff_reviewed' => trans('Review the received record before confirmation.'),
    'staff_loaded' => trans('The current received-record context is ready.'),
    'staff_saved' => trans('The receipt was recorded. The current context is shown below.'),
    'staff_failed' => trans('The current received-record context is unavailable. Refresh or contact the registrar.'),
    'staff_refresh' => trans('Refresh received-record context'),
    'staff_restart' => trans('Discard draft and read current received record'),
    'staff_source_changed' => trans(
        'The current received record changed. Your draft is retained. '
        . 'Discard this draft and read the current record before choosing a different receipt.'
    ),
    'staff_draft_refreshed' => trans('Current privacy sources refreshed. Your working fields are retained.'),
    'staff_review_failed' => trans('The review could not be completed. Your draft is retained; review again.'),
];
