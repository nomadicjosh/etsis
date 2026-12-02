<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'queue_duties' => \Domain\Aid\ValueObject\FederalExchangeQueue::DUTIES,
    'schema_protocol' => trans('Recorded COD protocol'),
    'queue_title' => trans('Federal exchange work queue'),
    'queue_help' => trans('Choose registered files or Pell credit reporting follow-up by award year. ' .
        'Reporting follow-up finds local credits without a report, adjustments and retained file work. ' .
        'Open an item for its current reviewed controls. These local results grant no payment authority ' .
        'and do not prove the institution\'s complete federal inventory.'),
    'queue_view' => trans('Queue view'),
    'queue_views' => ['files' => trans('Registered exchange files'), 'reporting' => trans('Pell credit reporting')],
    'reporting_filters' => [
        'pending' => trans('All pending reporting work'), 'unreported' => trans('Credits without a registered report'),
        'adjustment' => trans('Accepted checkpoint needs adjustment'),
        'file_followup' => trans('Retained file follow-up'),
        'review' => trans('Reporting reconciliation needed'), 'current' => trans('Current qualified local coverage'),
        'all' => trans('All awards with actual Pell credits'),
    ],
    'reporting_counts' => [
        'unreported' => trans('Credits without a registered report'),
        'adjustment' => trans('Credits needing an accepted-checkpoint adjustment'),
        'file_followup' => trans('Credits with retained file follow-up'),
        'review' => trans('Credits needing reconciliation'),
        'current' => trans('Credits with current qualified local coverage'),
    ],
    'reporting_initial_due' => trans('Earliest original deadline for an unreported credit'),
    'reporting_open' => trans('Open award reporting workflow'),
    'reporting_inventory_intro' => trans('Review original Pell credits, actual reductions and retained federal ' .
        'processing before preparing a report or recording a reconciliation. Local coverage does not replace ' .
        'the required complete federal inventory qualification.'),
    'queue_all_years' => trans('Include all award years'),
    'queue_filter' => trans('Exchange work status'),
    'queue_purpose' => trans('Exchange purpose'),
    'queue_load' => trans('Load exchange queue'),
    'queue_close' => trans('Close exchange queue'),
    'queue_back' => trans('Back to exchange queue'),
    'queue_empty' => trans('No matching exchange operations on this page.'),
    'queue_more_empty' => trans('No matching operations on this page. Continue to the next queue page.'),
    'queue_open' => trans('Open exchange operation'),
    'queue_previous' => trans('Previous queue page'),
    'queue_next' => trans('Next queue page'),
    'queue_changed' => trans('The exchange queue context changed. Reload the queue before continuing.'),
    'queue_filters' => [
        'pending' => trans('All pending work'), 'handoff' => trans('Private handoff needed'),
        'dispatch' => trans('Optional provider dispatch needed'),
        'transfer' => trans('Transfer evidence needed'), 'response' => trans('Awaiting a federal response'),
        'review' => trans('Reconciliation or source review needed'), 'recorded' => trans('Recorded outcomes'),
        'all' => trans('All registered operations'),
    ],
    'queue_kinds' => [
        'handoff' => trans('Private handoff needed'), 'dispatch' => trans('Optional provider dispatch needed'),
        'transfer' => trans('Transfer evidence needed'),
        'response' => trans('Awaiting a federal response'), 'review' => trans('Reconciliation or source review needed'),
        'recorded' => trans('Recorded outcome; financial authority remains separate'),
    ],
    ...(require __DIR__ . "/pell-web-checkpoint-labels.php"),
    ...(require __DIR__ . "/pell-correction-labels.php"),
    ...(require __DIR__ . "/pell-origination-rejection-labels.php"),
    ...(require __DIR__ . '/pell-federal-retry-labels.php'),
    ...(require __DIR__ . '/pell-disbursement-report-labels.php'),
    'document_edits' => trans('Document edit codes'),
    'disbursements' => trans('Protected Pell account credits for federal reporting'),
    'disbursements_help' => trans('These local financial facts do not establish COD acceptance. ' .
        'Keep the original disbursement date when reporting a replacement amount after a reduction.'),
    'credit' => trans('Original protected Pell credit'),
    'disbursed_on' => trans('Original actual account-credit date'),
    'gross_minor' => trans('Original Pell account credit'),
    'reduced_minor' => trans('Pell credit reductions'),
    'net_minor' => trans('Current net amount of this original credit'),
    'reporting_due_on' => trans('Original disbursement reporting deadline'),
    'period_dates' => trans('Original payment-period dates'),
    'reduction_on' => trans('Local credit-reduction posting date'),
    'reconciliation_help' => trans('Compare these local facts with the institution\'s actual COD records. ' .
        'A bank receipt or local posting does not establish federal acceptance.'),
    'title' => trans('Pell federal exchange'),
    'intro' => trans(
        'Review the exact approved unpaid award before preparing a federal file. File custody, ' .
        'actual transmission, COD responses and cash posting are separate steps.'
    ),
    'back' => trans('Back to Pell award'),
    'inventory' => trans('Retained federal files'),
    'empty' => trans('No federal file is retained for this award.'),
    'refresh' => trans('Refresh federal files'),
    'prepare' => trans('Prepare unpaid Pell origination'),
    'open' => trans('Open retained file'),
    'back_files' => trans('Back to federal files'),
    'reason' => trans('Private staff reason'),
    'reference' => trans('Private evidence reference'),
    'reference_help' => trans(
        'Use a reference to your approved private records system; keep document contents out of ' .
        'this field.'
    ),
    'source_id' => trans('Reviewed period supplying annual origination basis'),
    'source_help' => trans(
        'Select the actual reviewed source whose attendance cost and FPS transaction apply to the ' .
        'whole annual authorization. The file amount remains the approved annual total.'
    ),
    'enrollment_date' => trans('Actual enrollment date for COD'),
    'student_eligibility_code' => trans('Documented COD student eligibility basis'),
    'choose' => trans('Choose the documented value'),
    'verification_status' => trans('COD verification status'),
    'verification_blank' => trans('Omit verification status'),
    'verification_v' => trans('V — verified'),
    'verification_s' => trans('S — selected, not verified'),
    'verification_w' => trans('W — without documentation'),
    'verification_help' => trans(
        'Omit this field only when COD permits it: no FPS selection, or the selected FPS transaction ' .
        'arrived after enrollment ended. Verify the actual code and remaining requirements.'
    ),
    'prepare_fence' => trans(
        'Confirmation retains this exact file and prevents ordinary award amendment or cancellation ' .
        'until its custody or financial reconciliation is resolved.'
    ),
    'atb_administrator' => trans('Approved ATB test administrator code'),
    'atb_test' => trans('Approved ATB test code'),
    'atb_state' => trans('Approved ATB state process'),
    'atb_completed_on' => trans('Actual ATB completion date'),
    'atb_help' => trans(
        'Use the approved COD code and actual completion date. The published approval window is ' .
        'checked.'
    ),
    'identity_qualified' => trans(
        'I matched the protected institutional identity and SSN with the actual FPS/COD student.'
    ),
    'address_qualified' => trans('I verified the appropriate actual student address is available to FPS/COD.'),
    'origination_basis_qualified' => trans(
        'I verified that the selected reviewed attendance cost and FPS transaction apply to this ' .
        'complete annual authorization.'
    ),
    'new_award_qualified' => trans(
        'I verified this is a new Pell origination for this student, school and award year without ' .
        'an unresolved duplicate.'
    ),
    'prepare_qualified' => trans(
        'I authorize preparation of this exact approved unpaid origination without disbursements.'
    ),
    'handoff' => trans('Review private SAIG handoff'),
    'handoff_help' => trans(
        'Confirm approved private custody for your institution’s SAIG software. A confirmed handoff ' .
        'allows your account to download the original file for five minutes.'
    ),
    'handoff_qualified' => trans(
        'I verified the approved operator, secure local custody and institution-managed SAIG ' .
        'destination for this exact file.'
    ),
    'download' => trans('Download original federal file'),
    'download_help' => trans(
        'The download contains protected student identifiers. Use approved private custody and SAIG ' .
        'software. Downloading does not record transmission or COD acceptance.'
    ),
    'downloaded' => trans(
        'The original file was downloaded. Record transmission only after independently verifying ' .
        'its actual completion.'
    ),
    'transfer' => trans('Record actual transfer evidence'),
    'occurred_on' => trans('Actual completed transfer date'),
    'transfer_qualified' => trans(
        'I independently verified actual completed transmission of this exact file and its private ' .
        'evidence reference.'
    ),
    'release' => trans('Resolve an untransmitted controlled file'),
    'release_help' => trans(
        'This resolution releases the amendment restriction only after independent non-transmission ' .
        'and copy-control review. It retains the original file and history.'
    ),
    'not_transmitted_qualified' => trans(
        'I independently verified that this exact file has never been transmitted by any route.'
    ),
    'copies_controlled_qualified' => trans(
        'I verified control of every retained or downloaded copy so this file cannot later be ' .
        'transmitted under the earlier authorization.'
    ),
    'release_qualified' => trans(
        'I verified the unpaid financial position and authorize this controlled-file resolution.'
    ),
    'response' => trans('Review actual COD response file'),
    'response_file' => trans('Actual COD response XML'),
    'received_on' => trans('Actual COD response receipt date'),
    'response_help' => trans(
        'Choose one actual response from the approved federal exchange source, at most two MiB. ' .
        'Matching verifies each submitted record independently. Corrected values require separate review.'
    ),
    'source_qualified' => trans(
        'I independently verified this actual COD response and its approved source; it is not a ' .
        'constructed or edited response.'
    ),
    'response_qualified' => trans(
        'I reviewed the actual receipt evidence and authorize retention of the independently ' .
        'matched response outcome.'
    ),
    'file_error' => trans('Choose one nonempty actual COD XML response no larger than two MiB.'),
    'review' => trans('Review federal action'),
    'confirm' => trans('Confirm federal action'),
    'edit' => trans('Edit federal action'),
    'retry' => trans('Retry exact confirmation'),
    'check_saved' => trans('Check retained file status'),
    'uncertain' => trans(
        'The confirmation outcome is uncertain. Retry this exact operation or check the retained ' .
        'status before further work.'
    ),
    'saved' => trans('Federal action recorded; inspect the retained status before the next step.'),
    'changed' => trans('The draft changed during review. Review the current values again.'),
    'denied' => trans(
        'Your current permissions no longer allow this private federal workflow. Private controls ' .
        'have been cleared.'
    ),
    'failure' => trans('The federal workflow could not be completed. Check the current state before retrying.'),
    'unavailable' => trans(
        'A current approved unpaid authorization without an active federal file is required for a ' .
        'new preparation.'
    ),
    'provider' => trans(
        'This file uses its selected installed provider. Automatic provider dispatch requires its ' .
        'separately qualified workflow.'
    ),
    'history' => trans('File history'),
    'more' => trans('Earlier file actions'),
    'version' => trans('Recorded version'),
    'recorded_at' => trans('Recorded at'),
    'action_on' => trans('Action date'),
    'prepared_on' => trans('Prepared on'),
    'document_id' => trans('COD Document ID'),
    'message_class' => trans('Message class'),
    'transport' => trans('Exchange route'),
    'saig' => trans('Institution-managed SAIG'),
    'year' => trans('Award year'),
    'amount' => trans('Approved annual amount'),
    'attendance_cost' => trans('Reviewed annual attendance cost'),
    'fps_transaction' => trans('Reviewed FPS transaction'),
    'masked_identity' => trans('Matched SSN ending'),
    'no_disbursements' => trans('Origination only; no disbursements'),
    'result' => trans('Independently matched response outcome'),
    'document_result' => trans('Document response'),
    'unmatched' => trans('Unmatched records'),
    'record' => trans('Submitted record'),
    'unknown' => trans('Requires review'),
    'not_reported' => trans('Not reported'),
    'statuses' => [
        'corrected_reconciled' => trans('Corrected COD values qualified; current financial sources must still verify'),
        'web_reconciled' => trans('COD web checkpoints qualified; current financial sources must still verify'),
        'web_review_required' => trans('COD web activity observed; reconciliation required'),
        'prepared' => trans('Prepared; not recorded as sent'),
        'handed_off' => trans('Private handoff recorded'),
        'transferred' => trans('Actual transfer evidence recorded'),
        'received' => trans('COD receipt recorded; acceptance remains separate'),
        'accepted' => trans('Submitted Pell records accepted; cash remains separate'),
        'resolved_rejection' => trans('Rejected unpaid origination resolved; no federal acceptance recorded'),
        'resolved_retry' => trans('Original rejection reconciled with an accepted retry'),
        'review_required' => trans('Reconciliation required'),
        'released' => trans('Controlled untransmitted-file resolution recorded'),
    ],
    'kinds' => [
        'reconcile_web' => trans('Qualify an observed COD web checkpoint'),
        'reconcile_correction' => trans('Qualify corrected COD disbursement values'),
        'web_response' => trans('Independent COD web response'),
        'prepare' => trans('Federal file preparation'),
        'disbursement' => trans('Actual Pell disbursement report preparation'),
        'handoff' => trans('Private SAIG handoff'),
        'transfer' => trans('Actual transfer evidence'),
        'release' => trans('Controlled-file resolution'),
        'response' => trans('Actual COD response'),
        'resolve_rejection' => trans('Rejected unpaid origination resolution'),
        'resolve_retry' => trans('Accepted-retry reconciliation'),
    ],
    'outcomes' => [
        'matched' => trans('Every submitted record matched and accepted'),
        'received' => trans('Document receipt only'),
        'document_rejected' => trans('Document rejected'),
        'review_required' => trans('Record reconciliation required'),
    ],
    'codes' => [
        'A' => trans('A — accepted'),
        'R' => trans('R — rejected'),
        'C' => trans('C — corrected; review required'),
        'D' => trans('D — reserved document status; review required'),
    ],
    'record_kinds' => [
        'reporting_school' => trans('Reporting school'),
        'attended_school' => trans('Attended school'),
        'student' => trans('Student'),
        'pell_award' => trans('Pell award'),
        'pell_disbursement' => trans('Pell disbursement'),
    ],
    'eligibility_codes' => [
        '01' => trans('01 — ATB test; first enrollment before July 2012'),
        '02' => trans('02 — ATB credits; first enrollment before July 2012'),
        '03' => trans('03 — approved ATB state process and eligible career pathway'),
        '04' => trans('04 — qualifying homeschool completion'),
        '06' => trans('06 — high school diploma'),
        '07' => trans('07 — GED or state-authorized equivalent'),
        '09' => trans('09 — qualifying two-year academic transcript'),
        '10' => trans('10 — documented exceptional high-school admission to an associate-level or higher program'),
        '12' => trans('12 — ATB test and career pathway; first enrollment July 2012 or later'),
        '14' => trans('14 — ATB credits and career pathway; first enrollment July 2012 or later'),
        '15' => trans('15 — comprehensive transition and postsecondary program'),
    ],
];
