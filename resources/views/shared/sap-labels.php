<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Satisfactory academic progress'),
    'policies' => trans('SAP policies'),
    'help' => trans(
        'Assess documented cumulative GPA, completion pace and maximum timeframe ' .
        'using the published institutional policy.',
    ),
    'owner_help' => trans(
        'Review your recorded progress assessments. Contact the financial aid office ' .
        'about aid eligibility and next steps.',
    ),
    'owner_loading' => trans('Reading SAP assessments…'),
    'owner_loaded' => trans('SAP assessments loaded.'),
    'owner_failed' => trans('The SAP assessment could not be read. Retry the same request or go back.'),
    'owner_retry' => trans('Retry SAP read'),
    'owner_keep' => trans('Keep the last loaded SAP view'),
    'owner_refresh' => trans('Refresh this SAP view'),
    'owner_previous' => trans('Previous page'),
    'owner_limit' => trans('The page limit was reached. Return to an earlier page.'),
    'owner_missing' => trans('That SAP assessment is no longer on this page.'),
    'owner_denied' => trans('Private workflow details have been cleared because access is unavailable.'),
    'owner_revision' => trans('Revision'),
    'owner_first' => trans('First recorded assessment. There is no earlier revision to compare.'),
    'owner_comparison' => trans('Changes from the previous assessment'),
    'owner_before' => trans('Previous'),
    'owner_after' => trans('Recorded'),
    'owner_same_measures' => trans('No recorded measurements changed.'),
    'policy_refresh' => trans('Refresh SAP policy details'),
    'policy_read_failed' => trans('Current SAP policy details could not be verified.'),
    'policy_refreshed' => trans('Current SAP policy details loaded. Review the publication again before confirming.'),
    'policy_retry_current' => trans('Retry current SAP policy'),
    'policy_current_failed' => trans('The policy publication was recorded. Retry reading the current policy.'),
    'correction_refresh' => trans('Refresh SAP assessment details'),
    'correction_refreshed' => trans('Current assessment details loaded. Review the action again before confirming.'),
    'correction_read_failed' => trans('Current SAP assessment details could not be verified.'),
    'correction_retry_current' => trans('Retry current SAP assessment'),
    'correction_current_failed' => trans('The assessment change was recorded. Retry reading the current assessment.'),
    'back_policy' => trans('Back to policy'),
    'back_assessment' => trans('Back to assessment'),
    'back_progress' => trans('Back to degree progress'),
    'measure_help' => trans(
        'Use a complete cumulative review under the selected written policy, ' .
        'including applicable transfer work and periods without aid. Keep ' .
        'sensitive documents in the approved system; enter only a non-sensitive ' .
        'reference.'
    ),
    'program' => trans('Program'),
    'level' => trans('Program level'),
    'unit' => trans('Credit unit'),
    'length' => trans('Published program length (credits)'),
    'minimum_gpa' => trans('Minimum cumulative GPA'),
    'pace' => trans('Minimum completion pace'),
    'maximum' => trans('Maximum timeframe multiplier'),
    'frequency' => trans('Evaluation frequency'),
    'undergraduate' => trans('Undergraduate'),
    'graduate' => trans('Graduate'),
    'semester' => trans('Semester credits'),
    'quarter' => trans('Quarter credits'),
    'payment_period' => trans('Every payment period'),
    'annual' => trans('At least annually'),
    'active' => trans('Available'),
    'inactive' => trans('Retired'),
    'term' => trans('Completed review period'),
    'evaluated' => trans('Evaluation date'),
    'attempted' => trans('Cumulative attempted credits'),
    'completed' => trans('Cumulative completed credits'),
    'remaining' => trans('Credits still required to finish'),
    'gpa' => trans('Cumulative GPA'),
    'gpa_met' => trans('GPA standard'),
    'pace_met' => trans('Completion pace standard'),
    'timeframe_met' => trans('Maximum timeframe standard'),
    'met' => trans('Met'),
    'not_met' => trans('Not met'),
    'unavailable' => trans('Insufficient measurement'),
    'standards_met' => trans('Measured standards met'),
    'standards_not_met' => trans('Measured standards not met'),
    'not_evaluable' => trans('Additional measurements needed'),
    'back_record' => trans('Back to student'),
    'back_workspace' => trans('Back to workspace'),
    'back_list' => trans('Back to SAP assessments'),
    'evaluate' => trans('Record SAP assessment'),
    'publish' => trans('Publish SAP policy'),
    'empty' => trans('No SAP records in this view.'),
    'view' => trans('View SAP record'),
    'next' => trans('More'),
    'revise' => trans('Revise SAP policy'),
    'correct' => trans('Correct SAP assessment'),
    'publication' => trans('Retained policy publication'),
    'voided' => trans('Voided assessment'),
    'replace' => trans('Replace voided assessment'),
    'void' => trans('Void mistaken assessment'),
    'history' => trans('Retained SAP revisions'),
    'choose' => trans('Choose an option'),
    'programs' => trans('Program'),
    'terms' => trans('Completed review period'),
    'pursuits' => trans('Program pursuit'),
    'name' => trans('SAP policy name'),
    'policy_reference' => trans('Approved written policy reference'),
    'availability' => trans('Available for new assessments'),
    'policy' => trans('Applicable SAP publication'),
    'pace_numerator' => trans('Pace numerator (for example, 2)'),
    'pace_denominator' => trans('Pace denominator (for example, 3)'),
    'maximum_numerator' => trans('Maximum timeframe numerator (for example, 3)'),
    'maximum_denominator' => trans('Maximum timeframe denominator (for example, 2)'),
    'evidence_reference' => trans('Complete cumulative review reference'),
    'attest' => trans(
        'I reviewed all applicable enrollment periods and applied the written ' .
        'policy to transfers, repeats, withdrawals, incompletes and other ' .
        'coursework.'
    ),
    'reason' => trans('Private staff reason'),
    'review' => trans('Review SAP assessment'),
    'confirm' => trans('Confirm SAP record'),
    'precision' => trans('Use no more than three decimal places.'),
    'denied' => trans('This SAP information is no longer available to your account.'),
    'enable_outcomes' => trans('Enable outcome decisions and student notices for this publication'),
    'allow_warnings' => trans('Permit one-period warnings after every-payment-period reviews'),
    'instructions' => trans('Student notice instructions for recovery, appeals and contacting the aid office'),
    'appeals_disabled' => trans('Student SAP appeals are disabled.'),
    'plans_disabled' => trans('Academic plans are disabled.'),
    'no_appeal_deadline' => trans('No appeal deadline recorded.'),
    'appeals_enabled' => trans('Permit student SAP appeals'),
    'allow_plans' => trans('Permit agreed academic plans after successful appeals'),
    'appeal_days' => trans('Appeal window in days (optional, from the current notice)'),
    'policy_rules' => [
        'publication_lookup' => trans('Find a saved SAP publication'),
        'publication_check' => trans('Check saved SAP publication'),
        'publication_open' => trans('Open saved SAP publication'),
        'publication_back' => trans('Back to the policy or schedule'),
        'publication_reference' => trans('SAP publication reference'),
        'publication_original' => trans('Original publication'),
        'publication_current' => trans('Current publication'),
        'publication_saved' => trans('Saved SAP publication'),
        'publication_invalid' => trans('Enter a valid SAP publication reference.'),
        'publication_loading' => trans('Loading the saved SAP publication…'),
        'publication_missing' => trans('No saved publication matches this reference on the selected record.'),
        'publication_failed' => trans('The saved SAP publication could not be loaded. Try the same reference again.'),
        'year_policy' => trans('Academic-year SAP rules'),
        'enable_years' => trans('Publish academic-year applicability'),
        'program_years' => trans('Reviewed program length in academic years'),
        'year_cadence' => trans('Programs of one academic year or less require payment-period reviews.'),
        'one_or_less' => trans('One academic year or less'),
        'over_one_through_two' => trans('More than one, up to two academic years'),
        'over_two' => trans('More than two academic years'),
        'year_basis' => trans('Second-year qualitative basis'),
        'c_equivalent' => trans('Institutional C-equivalent GPA'),
        'graduation_consistent' => trans('GPA consistent with graduation requirements'),
        'year_minimum' => trans('Second-year minimum GPA'),
        'year_help' => trans(
            'Publish the institution’s reviewed program length and numeric GPA standard. ' .
            'Programs of one academic year or less require payment-period reviews. ' .
            'Programs longer than two academic years need a C-equivalent or graduation-consistent standard. ' .
            'Credits and cohort years do not establish completed academic years.'
        ),
        'year_review' => trans('Academic-year applicability review'),
        'year_stage' => trans('Reviewed student academic-year stage'),
        'before_second_year_end' => trans('Before the end of the second academic year'),
        'second_year_end_or_later' => trans('At or after the end of the second academic year'),
        'not_applicable' => trans('Second-year checkpoint does not apply to this program length'),
        'year_reference' => trans('Private academic-year review reference'),
        'year_attest' => trans('I verified the actual academic-year stage and required evaluation calendar.'),
        'year_review_help' => trans(
            'Determine the stage at the selected review-period end. ' .
            'Review actual enrollment and the institution’s academic-year and payment-period rules. ' .
            'Do not infer this stage from credits, class level, elapsed calendar time or catalog cohort. ' .
            'Use a non-sensitive reference to the review held in the approved system.'
        ),
        'year_not_due' => trans('The second-year GPA checkpoint does not apply at this review.'),
        'year_result' => trans('Second-year GPA standard'),
        'year_required' => trans('Record the academic-year stage and calendar review.'),
        'met' => trans('Met'),
        'not_met' => trans('Not met'),
        'unknown' => trans('Additional measurements needed'),
        'schedules' => trans('Program SAP schedules'),
        'schedule_help' => trans(
            'Match exact policy publications by the completed review period’s end date, ' .
            'with optional retained catalog-cohort and recorded enrollment-load categories.'
        ),
        'categories' => trans('Applicable student categories'),
        'choose_category' => trans('Choose a catalog cohort or enter a load-classification code.'),
        'changed' => trans(
            'Recorded SAP evidence changed. Review the catalog cohort and coursework ' .
            'before making a new outcome decision.'
        ),
        'applied_categories' => trans('Retained category evidence'),
        'enable_categories' => trans('Limit this period to student categories'),
        'cohort' => trans('Catalog cohort'),
        'any_cohort' => trans('Any catalog cohort'),
        'any_load' => trans('Any enrollment-load classification'),
        'load_code' => trans('Enrollment-load classification code'),
        'category_help' => trans(
            'Choose a catalog cohort, enter an exact published load-classification code, or use both. ' .
            'Blank fields accept any value. At least one category is required. ' .
            'Overlapping dates must target distinct categories; there is no priority fallback.'
        ),
        'recorded_load' => trans('Recorded enrollment-load determination'),
        'use_load' => trans('Use a recorded enrollment-load category'),
        'load_help' => trans(
            'Select the actual determination for this pursuit and period that your written SAP policy uses. ' .
            'It retains its original credits and classification after later withdrawals. ' .
            'This does not establish a federal census or attendance determination.'
        ),
        'load_records' => trans('Load recorded determinations'),
        'more_loads' => trans('More recorded determinations'),
        'no_loads' => trans(
            'No classified determination is available on this page. ' .
            'Record one in Enrollment load, or check more pages.'
        ),
        'load_date' => trans('Load determination date'),
        'load_credits' => trans('Retained registered credits'),
        'more_cohorts' => trans('More catalog cohorts'),
        'schedule_name' => trans('Program schedule name'),
        'active_schedule' => trans('Enable this program schedule'),
        'no_schedule' => trans('No program SAP schedule has been published.'),
        'view_schedule' => trans('View program SAP schedule'),
        'publish_schedule' => trans('Publish program SAP schedule'),
        'revise_schedule' => trans('Revise program SAP schedule'),
        'back_policies' => trans('Back to SAP policies'),
        'back_programs' => trans('Back to program schedules'),
        'schedule_denied' => trans('This SAP schedule is no longer available to your account.'),
        'schedule_refresh' => trans('Refresh program SAP schedule'),
        'schedule_refreshed' => trans('Current schedule and policy choices loaded. Review again before confirming.'),
        'schedule_read_failed' => trans('Current SAP schedule details could not be verified.'),
        'schedule_retry_current' => trans('Retry current SAP schedule'),
        'schedule_current_failed' => trans('The publication was recorded. Retry reading the current schedule.'),
        'schedule_retry_choices' => trans('Retry loading schedule choices'),
        'back_schedule' => trans('Back to program SAP schedule'),
        'from_date' => trans('Review-period end on or after'),
        'through_date' => trans('Review-period end on or before (optional)'),
        'period' => trans('Schedule period'),
        'add_period' => trans('Add schedule period'),
        'remove_period' => trans('Remove schedule period'),
        'sort_periods' => trans('Sort by start date'),
        'more_policies' => trans('More policy publications'),
        'policy' => trans('Scheduled policy publication'),
        'publication' => trans('Policy revision'),
        'active' => trans('Active schedule'),
        'retired' => trans('Retired schedule'),
        'history' => trans('Retained program schedules'),
        'progression' => trans('SAP progression standards'),
        'enable_progression' => trans('Use credit-based progression standards'),
        'progression_help' => trans(
            'Base GPA and pace apply before the first credit boundary. Each band applies ' .
            'from its boundary until the next. These are cumulative credit bands, not ' .
            'completed academic years.'
        ),
        'base_help' => trans('The base GPA and pace apply below the first band. Maximum timeframe stays program-wide.'),
        'basis' => trans('Progression credit basis'),
        'attempted_milli' => trans('Cumulative SAP attempted credits'),
        'completed_milli' => trans('Cumulative SAP completed credits'),
        'band' => trans('Progression band'),
        'add_band' => trans('Add progression band'),
        'remove_band' => trans('Remove progression band'),
        'sort_bands' => trans('Sort by starting credits'),
        'from_credits' => trans('Starting credits (inclusive)'),
        'before_credits' => trans('Applies below credits'),
        'minimum_gpa' => trans('Required cumulative GPA'),
        'band_gpa' => trans('Band minimum GPA'),
        'pace' => trans('Required completion pace'),
        'pace_numerator' => trans('Band pace numerator'),
        'pace_denominator' => trans('Band pace denominator'),
        'applied_band' => trans('Applied SAP progression band'),
        'selection_mode' => trans('Policy selection method'),
        'manual' => trans('Select a publication manually'),
        'automatic' => trans('Match the program schedule'),
        'retained' => trans('Keep this assessment’s original selection'),
        'match' => trans('Find applicable SAP policy'),
        'match_first' => trans('Find and review the applicable SAP policy before continuing.'),
        'choose_scope' => trans('Choose the pursuit and completed review period first.'),
        'selection_help' => trans(
            'A program schedule retains exact policy publications. A later policy revision ' .
            'does not move the schedule. Review applicability and all other SAP ' .
            'requirements before confirming.'
        ),
        'selected' => trans('Program schedule selection'),
        'checked_on' => trans('Selection checked on'),
        'unbounded' => trans('No upper boundary'),
        'choose' => trans('Choose an option'),
        'next' => trans('More programs'),
        'reason' => trans('Private publication reason'),
        'review' => trans('Review program SAP schedule'),
        'confirm' => trans('Confirm program SAP schedule'),
        'precision' => trans('Use nonnegative values with at most three decimal places.'),
        'denied' => trans('This SAP policy information is no longer available to your account.'),
    ],
    'coursework' => [
        'title' => trans('Recorded SAP coursework'),
        'enable' => trans('Enable recorded coursework calculations'),
        'use' => trans('Use recorded coursework totals'),
        'calculate' => trans('Calculate recorded coursework'),
        'repeat_completed' => trans('Completed institutional repeat credits'),
        'repeat_gpa' => trans('Institutional repeat GPA'),
        'withdrawal_gpa' => trans('Withdrawal GPA treatment'),
        'all_eligible' => trans('Every eligible attempt'),
        'highest_earned' => trans('Highest earned credits per course'),
        'highest_grade' => trans('Highest eligible grade per course'),
        'latest_eligible' => trans('Latest eligible posting period per course'),
        'exclude' => trans('Exclude withdrawals from GPA'),
        'published' => trans('Use published withdrawal grade flags'),
        'policy_help' => trans(
            'All applicable attempts count for pace, including repeats and withdrawals. ' .
            'Accepted program transfer hours count as both attempted and completed; GPA uses ' .
            'institutional work and the retained published grading scale.'
        ),
        'measure_help' => trans(
            'Review every source and exclusion. These totals use current verified work ' .
            'through the selected posting period, including periods without aid. Review ' .
            'remaining program requirements separately.'
        ),
        'qualify' => trans(
            'I verified pursuit applicability, all relevant periods, common credit units, ' .
            'accepted transfers, and the published treatment of repeats, withdrawals, ' .
            'incompletes and special coursework.'
        ),
        'attempted' => trans('SAP attempted credits'),
        'completed' => trans('SAP completed credits'),
        'gpa' => trans('Institutional GPA'),
        'gpa_credits' => trans('GPA credits'),
        'transfers' => trans('Accepted transfer credits'),
        'recorded_attempted' => trans('Recorded attempted credits'),
        'recorded_completed' => trans('Recorded completed credits'),
        'gpa_treatment' => trans('GPA treatment'),
        'calculated_on' => trans('Calculated on'),
        'gpa_included' => trans('Included in GPA'),
        'gpa_not_included' => trans('Excluded under this policy'),
        'gpa_grade_excludes_gpa' => trans('The published grade excludes GPA'),
        'gpa_no_gpa_credits' => trans('No GPA credits'),
        'gpa_repeat_not_selected' => trans('Another repeat supplies GPA'),
        'gpa_equivalent_gpa_alternative' => trans('Equivalent repeat; counted once'),
        'review_records' => trans('Review coursework and exclusions'),
        'removed' => trans('Verified early removals'),
        'grade' => trans('Recorded grade'),
        'unavailable' => trans('Not established'),
        'included' => trans('Included in the SAP review'),
        'future_period' => trans('Later posting period; excluded'),
        'audit' => trans('Audit enrollment; excluded'),
        'ceu' => trans('CEU-only work; excluded'),
        'voided' => trans('Voided award; excluded'),
        'institutional' => trans('Institutional coursework'),
        'transfer' => trans('Accepted transfer work'),
        'not_enabled' => trans('This publication has no recorded coursework calculation rules.'),
        'choose_scope' => trans('Select the pursuit, completed review period and SAP publication first.'),
        'calculate_first' => trans('Calculate and review the recorded coursework before continuing.'),
        'changed' => trans(
            'The recorded coursework has changed. Correct this assessment before using it for' .
            ' a new SAP decision.'
        ),
    ],
    'outcomes' => [
        'title' => trans('SAP decisions and notices'),
        'check_saved' => trans('Check saved SAP action'),
        'saved_unverified' => trans('The saved SAP action could not be verified. Check again or retry the original request.'),
        'owner_loading' => trans('Reading SAP notice information…'),
        'owner_loaded' => trans('SAP notice information loaded.'),
        'owner_failed' => trans('The SAP notice information could not be read. Retry the same request or go back.'),
        'owner_retry' => trans('Retry SAP notice read'),
        'owner_keep' => trans('Keep the last loaded notice view'),
        'owner_refresh' => trans('Refresh this notice view'),
        'owner_previous' => trans('Previous page'),
        'owner_limit' => trans('The page limit was reached. Return to an earlier page.'),
        'owner_missing' => trans('That SAP notice is no longer on this page.'),
        'owner_denied' => trans('This SAP outcome is no longer available to your account.'),
        'owner_retry_current' => trans('Retry current SAP notice'),
        'owner_current_failed' => trans('Your acknowledgment was recorded. Retry reading the current notice.'),
        'owner_earlier_ack' => trans(
            'Your acknowledgment was recorded for the earlier notice. It does not apply to this newer notice.',
        ),
        'warning_allowed' => trans('One-period warnings permitted after qualifying reviews.'),
        'warning_not_allowed' => trans('One-period warnings are disabled for this publication.'),
        'not_configured' => trans('Outcome decisions are not enabled for this publication.'),
        'help' => trans(
            'Review recorded financial aid progress outcomes, the payment periods they ' .
            'cover and notice history.'
        ),
        'owner_help' => trans(
            'Read your financial aid progress notice and contact the aid office about ' .
            'overall eligibility, recovery or an appeal.'
        ),
        'probation' => trans('One-period financial aid probation'),
        'plan_pending' => trans('Academic plan awaiting student agreement'),
        'plan' => trans('Continuing under an agreed academic plan'),
        'plan_completed' => trans('Academic plan completed'),
        'satisfactory' => trans('SAP standards met'),
        'warning' => trans('One-period financial aid warning'),
        'ineligible' => trans('SAP requirement not met'),
        'voided' => trans('Voided SAP outcome'),
        'back_list' => trans('Back to SAP decisions'),
        'back_assessments' => trans('Back to SAP assessments'),
        'back_record' => trans('Back to outcome'),
        'empty' => trans('No SAP outcome is recorded for this student.'),
        'create' => trans('Record SAP outcome'),
        'revise' => trans('Review the next or corrected outcome'),
        'view' => trans('View outcome and notice'),
        'next' => trans('More'),
        'program' => trans('Program'),
        'review_period' => trans('Assessed payment period'),
        'period' => trans('Covered payment period'),
        'decided_on' => trans('Actual decision date'),
        'pending' => trans('Notice follow-up required'),
        'delivered' => trans('Notice delivery or acknowledgment recorded'),
        'elapsed' => trans(
            'The covered payment period has ended. This retained outcome does not ' .
            'extend to another period.'
        ),
        'stale' => trans(
            'The supporting assessment has changed. Staff must review this outcome ' .
            'again before relying on it.'
        ),
        'instructions' => trans('Student notice and next steps'),
        'history' => trans('Retained outcome and notice history'),
        'decision_read_failed' => trans('Current SAP decision details could not be verified.'),
        'decision_refreshed' => trans(
            'Current SAP decision details loaded. Review the action again before confirming.',
        ),
        'decision_refresh' => trans('Refresh SAP decision details'),
        'decision_retry_choices' => trans('Retry loading SAP decision choices'),
        'decision_source_changed' => trans(
            'The assessment changed. Refresh SAP decision details and select the current revision.',
        ),
        'decision_retry_current' => trans('Retry current SAP decision'),
        'decision_current_failed' => trans('The SAP decision was recorded. Retry reading the current outcome.'),
        'source_revision' => trans('Retained assessment revision'),
        'assessment' => trans('Current SAP assessment'),
        'choose' => trans('Choose an option'),
        'coverage' => trans(
            'I verified the policy applies and all applicable enrolled payment periods ' .
            'have been reviewed, including any intervening or summer periods.'
        ),
        'grant_warning' => trans('Grant a single payment-period warning where the policy and prior status permit it'),
        'prior_status' => trans('Documented prior SAP position'),
        'unknown' => trans('Earlier position unknown'),
        'first_evaluation' => trans('Verified first SAP evaluation'),
        'prior_satisfactory' => trans('Documented satisfactory prior evaluation'),
        'prior_reference' => trans('Prior-position evidence reference'),
        'prior_recorded' => trans(
            'The prior outcome comes from this case. It cannot be replaced by a new ' .
            'opening position.'
        ),
        'baseline_help' => trans(
            'Unknown prior history cannot support a warning. A first evaluation or ' .
            'satisfactory prior position requires a non-sensitive reference to the ' .
            'complete external review.'
        ),
        'decision' => trans('Outcome decision'),
        'delivery' => trans('Completed notice delivery'),
        'acknowledgment' => trans('Student acknowledgment'),
        'void' => trans('Void mistaken outcome'),
        'record_delivery' => trans('Record completed notice delivery'),
        'delivery_help' => trans(
            'Record only a notice already delivered through the institution’s approved ' .
            'process. Saving this receipt does not send a message.'
        ),
        'delivery_refresh' => trans('Refresh SAP delivery details'),
        'delivery_refreshed' => trans('Current notice loaded. Review the delivery action again.'),
        'delivery_read_failed' => trans('The current delivery details could not be verified.'),
        'delivery_current_failed' => trans('The delivery action was recorded. Retry reading the current notice.'),
        'delivery_retry_current' => trans('Retry current SAP delivery'),
        'matches_notice' => trans(
            'The completed delivery matches this exact outcome, covered period and ' .
            'notice instructions.'
        ),
        'delivery_voided' => trans('Voided delivery record'),
        'receipt_version' => trans('Original delivery revision'),
        'correct_delivery' => trans('Void mistaken delivery record'),
        'channel' => trans('Delivery method'),
        'reference' => trans('Delivery evidence reference'),
        'occurred_on' => trans('Actual action date'),
        'email' => trans('Email'),
        'postal' => trans('Postal mail'),
        'in_person' => trans('In person'),
        'approved_system' => trans('Approved institutional system'),
        'reason' => trans('Private staff reason'),
        'review' => trans('Review outcome action'),
        'confirm' => trans('Confirm outcome action'),
        'ack' => trans('Acknowledge this notice'),
        'ack_help' => trans(
            'Confirm that you have read this notice. This records acknowledgment, not ' .
            'acceptance of an award or waiver of an appeal.'
        ),
        'ack_reason' => trans('The student acknowledged the retained SAP notice.'),
        'acknowledged' => trans('You acknowledged this notice.'),
        'confirm_ack' => trans('Confirm acknowledgment'),
        'void_help' => trans(
            'Void an outcome recorded in error while retaining the decision, original ' .
            'notice and delivery history. A reviewed replacement can follow.'
        ),
        'denied' => trans('This SAP outcome is no longer available to your account.'),
        'appeals' => [
            'title' => trans('Appeal and academic plan'),
            'appeal_submitted' => trans('Student appeal submitted'),
            'appeal_withdrawn' => trans('Appeal withdrawn'),
            'appeal_decided' => trans('Appeal reviewed'),
            'plan_agreed' => trans('Student plan decision'),
            'appeal_voided' => trans('Appeal or plan entry voided'),
            'plan_reviewed' => trans('Plan progress reviewed'),
            'submit' => trans('Submit SAP appeal'),
            'amend' => trans('Request an academic plan change'),
            'withdraw' => trans('Withdraw pending appeal'),
            'review' => trans('Review student appeal'),
            'agree' => trans('Agree to academic plan'),
            'decline' => trans('Decline academic plan'),
            'monitor' => trans('Review academic plan progress'),
            'void' => trans('Void mistaken appeal entry'),
            'void_plan' => trans('Void active plan entry'),
            'back' => trans('Back to SAP outcome'),
            'why' => trans('Why progress requirements were not met'),
            'changed' => trans('What has changed and how progress can improve'),
            'privacy' => trans(
                'Use a concise explanation. Keep detailed supporting documents in the ' .
                'institution’s approved process.'
            ),
            'pending' => trans('Pending review'),
            'offered' => trans('Awaiting student agreement'),
            'approved' => trans('Approved'),
            'denied' => trans('Denied'),
            'withdrawn' => trans('Withdrawn'),
            'declined' => trans('Declined'),
            'voided' => trans('Voided'),
            'completed' => trans('Completed'),
            'failed' => trans('Plan requirements not met'),
            'active' => trans('Active plan'),
            'submitted_on' => trans('Submitted on'),
            'finish_on' => trans('Plan completion date'),
            'finish_kind' => trans('Plan completion goal'),
            'standards' => trans('Meet SAP standards'),
            'program_completion' => trans('Complete the program'),
            'terms' => trans('Agreed plan requirements'),
            'message' => trans('Student-facing decision and next steps'),
            'reference' => trans('Approved review evidence reference'),
            'reason' => trans('Private staff reason'),
            'date' => trans('Actual review date'),
            'approved_label' => trans('Approve this appeal'),
            'recovery' => trans('Approved recovery path'),
            'one_period' => trans('Recovery within one payment period'),
            'academic_plan' => trans('Agreed academic plan'),
            'feasible' => trans(
                'I verified that the documented recovery or finite plan is feasible under the ' .
                'applicable policy.'
            ),
            'accept_help' => trans(
                'Review every requirement and the completion date before agreeing. Agreement does' .
                ' not accept an aid package or authorize a payment.'
            ),
            'withdraw_help' => trans(
                'Withdraw this pending request while retaining the submission and current SAP ' .
                'outcome.'
            ),
            'void_help' => trans(
                'Correct an entry recorded in error while retaining the original request, ' .
                'decisions and agreements. Explain the correction in the student notice.'
            ),
            'review_action' => trans('Review this action'),
            'confirm' => trans('Confirm this action'),
            'submit_reason' => trans('The student submitted a SAP appeal.'),
            'withdraw_reason' => trans('The student withdrew the pending SAP appeal.'),
            'agree_reason' => trans('The student recorded a decision on the offered academic plan.'),
            'assessment' => trans('Completed-period SAP assessment'),
            'period' => trans('Following enrolled payment period'),
            'complete' => trans('Close this plan after successful documented completion (no following period)'),
            'conditions' => trans('The student met the agreed plan requirements for the reviewed period.'),
            'coverage' => trans(
                'I reviewed all applicable periods and verified the plan, assessment and policy ' .
                'apply.'
            ),
            'choose' => trans('Choose an option'),
            'next' => trans('More'),
            'deadline' => trans('Published appeal deadline'),
            'progress_source_changed' => trans(
                'The selected assessment changed. Refresh SAP appeal details and select the current assessment again.',
            ),
            'progress_retry_choices' => trans('Retry loading review choices'),
            'owner_refresh' => trans('Refresh SAP appeal details'),
            'owner_refreshed' => trans('Current appeal details loaded. Review the action again before confirming.'),
            'owner_read_failed' => trans('Current appeal information could not be verified.'),
            'owner_current_failed' => trans('Your action was recorded. Retry reading the current appeal and notice.'),
            'owner_retry_current' => trans('Retry current SAP appeal'),
            'check_saved' => trans('Check saved SAP action'),
            'saved_unverified' => trans('The saved SAP action could not be verified. Check again or retry the original request.'),
            'private_review' => trans('Private appeal details require appeal-review authority.'),
            'denied_access' => trans('This appeal is no longer available to your account.'),
        ],
    ],
];
