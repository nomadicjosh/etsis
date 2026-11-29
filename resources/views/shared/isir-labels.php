<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('ISIR intake and review'),
    'record' => trans('ISIR application'),
    'intro' => trans(
        'Restricted intake and staff review by award year. A reviewed ISIR does not establish federal ' .
        'eligibility or authorize an award or disbursement.',
    ),
    'server_intake' => trans('Server-side intake'),
    'server_help' => trans(
        'An authorized operator queues an approved private server inbox file. The shared import ' .
        'worker processes it and sends the importer a completion or attention notification. Raw ' .
        'ISIR files are not uploaded through this screen.',
    ),
    'back_workspace' => trans('Back to workspace'),
    'back_queue' => trans('Back to ISIR queue'),
    'back_record' => trans('Back to record'),
    'transaction' => trans('Transaction'),
    'transactions' => trans('Retained transactions and corrections'),
    'birth_date' => trans('Date of birth'),
    'processed_on' => trans('Source processed date'),
    'processed_at' => trans('Source processed timestamp'),
    'award_year' => trans('Award year'),
    'sai' => trans('Student Aid Index'),
    'verification' => trans('Verification tracking group'),
    'c_flag' => trans('FPS C flag'),
    'rejects' => trans('Reject codes'),
    'source_status' => trans('Source processing status'),
    'processed' => trans('Processed'),
    'action_required' => trans('Processed with action required'),
    'reference' => trans('Institutional batch reference'),
    'person' => trans('Matched institutional person'),
    'matched' => trans('Person matched'),
    'unmatched' => trans('Person matching required'),
    'pending' => trans('Staff review required'),
    'needs_followup' => trans('Follow-up required'),
    'reviewed' => trans('Intake reviewed'),
    'excluded' => trans('Excluded from further intake processing'),
    'received' => trans('Source transaction received'),
    'view' => trans('View ISIR application'),
    'more' => trans('Next page'),
    'empty' => trans('No ISIR applications have been received.'),
    'match' => trans('Match an existing person'),
    'rematch' => trans('Correct person matching'),
    'remove_match' => trans('Remove person matching'),
    'remove_help' => trans('Remove an incorrect person association with a recorded reason. Intake review will reset.'),
    'match_help' => trans(
        'Enter the existing institutional ID. Compare at least two independent identifiers ' .
        'against approved institutional records. Name similarity alone is insufficient. ' .
        'Confirming a match resets intake review for this application.',
    ),
    'verified' => trans('I verified at least two independent identifiers for this existing person'),
    'institutional_id' => trans('Existing institutional ID'),
    'review' => trans('Record intake review'),
    'review_help' => trans(
        'Review the latest transaction. Rejected, C-flagged, verification-selected or incomplete ' .
        'transactions require follow-up or exclusion. Federal eligibility and verification ' .
        'resolution are separate workflows.',
    ),
    'disposition' => trans('Intake disposition'),
    'choose' => trans('Choose a disposition'),
    'reason' => trans('Private staff reason'),
    'private_help' => trans(
        'Do not enter tax information, full Social Security numbers or copied ISIR contents in ' .
        'reasons or batch references.',
    ),
    'preview' => trans('Review ISIR decision'),
    'confirm' => trans('Confirm ISIR decision'),
    'confirm_help' => trans(
        'Confirm this exact person or disposition. The source transaction, institutional person ' .
        'and current permissions will be checked again.',
    ),
    'history' => trans('Retained intake decisions'),
    'actor' => trans('Staff account'),
    'unknown' => trans('Not supplied'),
    'none' => trans('None'),
    'yes' => trans('Yes'),
    'no' => trans('No'),
    'denied' => trans('This restricted ISIR record is no longer available to your account.'),
    'verification_title' => trans('Verification follow-up'),
    'verification_help' => trans(
        'Record actual requests, results and reporting receipts from the institution-approved verification system. ' .
        'Keep tax information and documents there. ' .
        'This screen does not submit anything to FSA or determine aid eligibility.',
    ),
    'verification_status' => trans('Verification follow-up status'),
    'verification_ready' => trans('Recorded verification requirements are complete'),
    'verification_pending' => trans('Verification follow-up remains'),
    'first_request' => trans('First recorded identity request'),
    'reporting_due' => trans('Identity reporting due date'),
    'overdue' => trans('Past the recorded due date'),
    'late_receipt' => trans('Identity reporting occurred after the retained reporting deadline.'),
    'new_request' => trans('Record a request already sent'),
    'new_result' => trans('Record verification result'),
    'new_report' => trans('Record FPP reporting receipt'),
    'requests' => trans('Recorded requests'),
    'results' => trans('Retained verification results'),
    'reports' => trans('Retained FPP reporting receipts'),
    'correct_request' => trans('Correct request details'),
    'void_request' => trans('Void incorrect request'),
    'voided' => trans('Request voided; original facts retained'),
    'request_active' => trans('Recorded request remains active'),
    'back_verification' => trans('Back to verification follow-up'),
    'retained_scope' => trans('Original request or result scope'),
    'requested_on' => trans('Actual request date'),
    'voided_on' => trans('Date incorrect request was identified'),
    'reviewed_on' => trans('Actual verification review date'),
    'reported_on' => trans('Actual FPP submission date'),
    'external_reference' => trans('Non-sensitive external case or receipt reference'),
    'identity_requested' => trans('Identity documentation was requested'),
    'existing_evidence' => trans('Acceptable evidence was already held in the approved verification system'),
    'financial_attestation' => trans('Required financial verification items were verified in the approved system'),
    'financial_complete' => trans('Required financial items recorded as verified'),
    'financial_pending' => trans('Financial items incomplete or not applicable to this group'),
    'identity_result' => trans('Identity verification result'),
    'identity_1' => trans('1 — Identity verified in person'),
    'identity_2' => trans('2 — Identity verified through an accepted remote method'),
    'identity_3' => trans('3 — Acceptable identity documentation was not received'),
    'identity_5' => trans('5 — No applicant response or applicant could not be located'),
    'aware_on' => trans('Date institution learned the reported result changed'),
    'actual_attestation' => trans(
        'I verified that this records an actual action and its supporting external reference',
    ),
    'verification_request' => trans('Record or correct verification request'),
    'verification_void' => trans('Void an incorrect verification request'),
    'verification_result' => trans('Record verification review result'),
    'verification_report' => trans('Record actual identity-reporting receipt'),
];
