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
];
