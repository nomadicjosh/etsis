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
    'remove_help' => trans(
        'Remove an incorrect person association with a recorded reason. Intake review will reset.',
    ),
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
    'actor' => trans('Recorded by'),
    'actor_unknown' => trans('Unavailable account'),
    'unknown' => trans('Not supplied'),
    'none' => trans('None'),
    'yes' => trans('Yes'),
    'no' => trans('No'),
    'denied' => trans('This restricted ISIR record is no longer available to your account.'),
    'receipt_reference' => trans('ISIR decision reference'),
    'receipt_find' => trans('Find a saved ISIR decision'),
    'receipt_check' => trans('Check saved ISIR decision'),
    'receipt_unverified' => trans('The ISIR decision could not be verified. Check the reference or try again.'),
    'receipt_saved' => trans('Original ISIR decision verified'),
    'receipt_later' => trans('Later history is recorded for this application.'),
    'verification_title' => trans('Verification follow-up'),
    'resolution_title' => trans('Conflicts and C flags'),
    'resolution_help' => trans(
        'Record actual issues and evidence-based decisions from the approved institutional system. ' .
        'Source completion covers this ISIR intake review; federal eligibility, packaging and funding remain separate.',
    ),
    'issues' => trans('Conflicting-information issues'),
    'no_issues' => trans('No issues have been recorded in this case.'),
    'issue_title' => trans('Issue summary without sensitive details'),
    'issue_opened_on' => trans('Issue identified on'),
    'acted_on' => trans('Actual action date'),
    'conflict_opened' => trans('Open conflicting-information issue'),
    'conflict_decided' => trans('Record issue decision'),
    'source_clearance' => trans('Review current source completion'),
    'source_ready' => trans('Current intake checks are complete'),
    'intake_checks' => trans('Current intake review'),
    'source_pending' => trans('Current intake checks require follow-up'),
    'source_reviews' => trans('Retained source completion reviews'),
    'current_source_review' => trans('Review applies to the current source and case decisions'),
    'retained_source_review' => trans('Earlier review retained; reassessment required'),
    'c_attestation' => trans('I reviewed every applicable C-flag comment and documented its required resolution'),
    'resolve_issue' => trans('Resolve issue'),
    'reopen_issue' => trans('Reopen issue'),
    'void_issue' => trans('Void incorrect issue'),
    'issue_open' => trans('Issue remains open'),
    'issue_resolved' => trans('Issue resolved'),
    'issue_reopened' => trans('Issue reopened'),
    'issue_voided' => trans('Issue voided; original facts retained'),
    'retained_issue' => trans('Original issue association'),
    'back_resolution' => trans('Back to conflicts and C flags'),
    'resolution_history_help' => trans(
        'Return to the record and expand Retained intake decisions for earlier actions and reasons.',
    ),
    'block_unmatched' => trans('Match an existing institutional person.'),
    'block_rejects' => trans('Reject codes require correction through the authorized federal process.'),
    'block_status' => trans('The source still requires processing action.'),
    'block_sai' => trans('A valid source SAI is still required.'),
    'block_verification' => trans('Complete the applicable verification follow-up.'),
    'block_identity_reporting' => trans('Record the outstanding actual identity-reporting submission.'),
    'block_conflicts' => trans('Resolve or correct the open issues for this person.'),
    'block_c_flag_review' => trans('Review and document every applicable C-flag resolution.'),
    'block_clearance_required' => trans('Reassess the current source after the recorded issue decisions.'),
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
    'new_exclusion' => trans('Record a verification exclusion'),
    'exclusions' => trans('Verification exclusions'),
    'verification_excluded' => trans('Record verification exclusion'),
    'exclusion_voided' => trans('Void verification exclusion'),
    'void_exclusion' => trans('Void or replace exclusion'),
    'current_exclusion' => trans('Current source exclusion'),
    'retained_exclusion' => trans('Retained exclusion; reassess the current source'),
    'exclusion_is_voided' => trans('Exclusion voided; original evidence retained'),
    'exclusion_ground' => trans('Exclusion basis'),
    'external_transaction' => trans('Valid ISIR transaction number in the previous school letter'),
    'exclusion_help' => trans(
        'Record a documented exclusion under the reviewed award-year guidance. Keep evidence in the ' .
        'approved system. Remaining verification, identity reporting and conflicting information still ' .
        'require review. An exclusion does not authorize aid.',
    ),
    'remaining_financial_attestation' => trans(
        'All required financial items outside the recorded exclusion were verified in the approved system',
    ),
    'scope_all' => trans('Applies to the selected application; this does not establish aid eligibility.'),
    'scope_financial' => trans('Financial verification only; V4/V5 identity verification remains required.'),
    'scope_parents' => trans(
        'Parent information only; student information and any required identity verification remain.',
    ),
    'scope_spouse' => trans(
        'Spouse information only; student information and any required identity verification remain.',
    ),
    'ex_student_death' => trans('Student has died'),
    'ex_not_recipient' => trans('Not receiving Title IV aid for another reason'),
    'ex_unsubsidized_only' => trans('Eligible for unsubsidized assistance only'),
    'ex_verified_elsewhere' => trans('Verified at the previous school'),
    'ex_post_enrollment' => trans('Selected after enrollment ended'),
    'ex_parents_deceased' => trans('Parent death'),
    'ex_parents_incapacitated' => trans('Applicable parents mentally incapacitated'),
    'ex_parents_abroad' => trans('Parents abroad and uncontactable'),
    'ex_parents_unlocatable' => trans('Parent contact information cannot be obtained'),
    'ex_spouse_deceased' => trans('Spouse has died'),
    'ex_spouse_incapacitated' => trans('Spouse mentally incapacitated'),
    'ex_spouse_abroad' => trans('Spouse abroad and uncontactable'),
    'ex_spouse_unlocatable' => trans('Spouse contact information cannot be obtained'),
    'ex_disaster' => trans('Documented major-disaster relief'),
    'fact_student_died' => trans('The student has died; the supporting evidence was reviewed'),
    'fact_disbursement_limits_reviewed' => trans(
        'The applicable restrictions on further disbursements were reviewed',
    ),
    'fact_no_aid_other_than_verification' => trans(
        'The student will not receive Title IV aid for reasons other than failing verification',
    ),
    'fact_only_unsubsidized_eligible' => trans('The student is eligible only for unsubsidized student assistance'),
    'fact_transferred_after_verification' => trans(
        'Verification was completed at the previous school before transfer',
    ),
    'fact_same_award_year' => trans('That verification covers this same award year'),
    'fact_same_fafsa_information' => trans('The FAFSA information remains the same as at the previous school'),
    'fact_school_letter_held' => trans(
        'The previous school letter confirms verification and identifies the pertinent valid ISIR ' .
        'transaction',
    ),
    'fact_selected_after_enrollment' => trans(
        'The student was selected after ceasing enrollment at this institution',
    ),
    'fact_no_reenrollment' => trans('The student does not intend to reenroll for this award year'),
    'fact_no_further_disbursements' => trans(
        'No further disbursements, including late disbursements, will be made',
    ),
    'fact_dependent_student' => trans('The student is dependent for this FAFSA application'),
    'fact_independent_student' => trans('The student is independent for this FAFSA application'),
    'fact_no_reason_inaccurate' => trans(
        'There is no reason to believe this contributor information is inaccurate',
    ),
    'fact_parents_or_custodial_parent_died' => trans('Both parents, or the custodial parent, have died'),
    'fact_applicable_parents_incapacitated' => trans('All applicable parents are mentally incapacitated'),
    'fact_parents_abroad_uncontactable' => trans(
        'The parents reside outside the United States and cannot be contacted by normal means',
    ),
    'fact_parents_contact_unobtainable' => trans(
        'The student does not have and cannot obtain the parents\' contact information',
    ),
    'fact_spouse_died' => trans('The spouse has died'),
    'fact_spouse_incapacitated' => trans('The spouse is mentally incapacitated'),
    'fact_spouse_abroad_uncontactable' => trans(
        'The spouse resides outside the United States and cannot be contacted by normal means',
    ),
    'fact_spouse_contact_unobtainable' => trans(
        'The student does not have and cannot obtain the spouse\'s contact information',
    ),
    'fact_individual_assistance_disaster' => trans(
        'The federal major-disaster declaration qualifies for Individual Assistance relief',
    ),
    'fact_affected_at_disaster' => trans(
        'The student or family was affected in the qualifying area at the time of the disaster',
    ),
    'fact_records_lost_destroyed' => trans(
        'Required verification records were lost or destroyed by that disaster',
    ),
    'fact_reconstruction_attempted' => trans('The institution attempted to preserve and reconstruct the records'),
    'fact_applicable_relief_reviewed' => trans(
        'The institution reviewed and documented the applicable award-year relief and alternative ' .
        'procedures',
    ),
    'coordination_title' => trans('Financial-aid conflicts across years'),
    'coordination_help' => trans(
        'Review known conflicts for this person across retained ISIR applications and award years. Each ' .
        'affected year needs its own evidence-based decision. This casework does not establish federal ' .
        'eligibility or authorize funds.',
    ),
    'back_coordination' => trans('Back to person conflicts'),
    'related_applications' => trans('Related ISIR applications'),
    'case_status' => trans('Overall case status'),
    'coordinated_issues' => trans('Person conflicts and affected years'),
    'view_source_case' => trans('Review issue and source record'),
    'historical_match' => trans('Earlier person association retained; the current match has changed'),
    'no_related_applications' => trans(
        'No retained ISIR person associations were found. Match an application before opening a source ' .
        'case.',
    ),
    'affected_years' => trans('Affected award years'),
    'affected_years_help' => trans(
        'List every award year requiring investigation. Use its starting year, for example 2026 for ' .
        '2026–27. Adding a year opens a separate review; completing one year does not close the others.',
    ),
    'year_start' => trans('Award-year start'),
    'add_year' => trans('Add another award year'),
    'remove_year' => trans('Remove this award year'),
    'conflict_year_added' => trans('Add affected award year'),
    'review_year' => trans('Year being reviewed'),
    'year_review_help' => trans(
        'Record the findings for this year only. Keep the evidence in the approved system and explain ' .
        'the decision in the private reason.',
    ),
    'not_affected' => trans('Record no effect for this year'),
    'issue_not_affected' => trans('Reviewed; no effect for this year'),
    'block_cross_year_conflicts' => trans(
        'Resolve the known open person conflicts, including earlier award years.',
    ),
    'block_cross_year_review' => trans(
        'Review source completion again after the related case decisions.',
    ),
];
