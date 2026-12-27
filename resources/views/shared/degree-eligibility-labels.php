<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;
use function Codefy\Framework\Helpers\trans_html;

return [
    'work_origin' => trans('Credit origin'),
    'work_filter' => trans('Filter recorded work'),
    'gpa_inputs' => trans('{credits} GPA credits · {points} quality points. Minimum checks use three decimals without rounding up.'),
    'gpa_unweighted' => trans('No eligible GPA credits were recorded. A GPA has not been established.'),
    'gpa_cumulative_scope' => trans('Cumulative GPA uses institutional work only.'),
    'gpa_overall_scope' => trans('Overall GPA follows the selected rules for transfer grades.'),
    'review_contributions' => [
        'credit' => trans('Review earned credit contributions'),
        'cumulative_gpa' => trans('Review cumulative GPA contributions'),
        'overall_gpa' => trans('Review overall GPA contributions'),
    ],
    'return_contributions' => [
        'credit' => trans('Return to earned credits and restore the previous work list'),
        'cumulative_gpa' => trans('Return to cumulative GPA and restore the previous work list'),
        'overall_gpa' => trans('Return to overall GPA and restore the previous work list'),
    ],
    'contribution_help' => trans(
        'The count includes tied alternatives. Each tied set contributes once. Check the treatment column for this total.'
    ),
    'work_filters' => [
        'credit' => trans('Earned credit contributions and ties'),
        'cumulative_gpa' => trans('Cumulative GPA contributions and ties'),
        'overall_gpa' => trans('Overall GPA contributions and ties'),
        'all' => trans('All work'),
        'pending' => trans('Awaiting grades'),
        'unused' => trans('Unused completed work'),
        'placed' => trans('Proposed placements and alternatives'),
        'other' => trans('Other academic outcomes'),
        'institutional' => trans('Institutional work'),
        'transfer' => trans('Transfer work'),
        'unknown' => trans('Unverified credit origin'),
    ],
    'work_placement' => trans('Course-group placement'),
    'work_placements' => [
        'proposed' => trans('In the proposed plan'),
        'alternative' => trans('Alternative in the proposed plan'),
        'not_used' => trans('Unused in the proposed plan'),
        'unplaced' => trans('No completed course placement'),
        'not_established' => trans('Placement needs review'),
    ],
    'work_attempted' => trans('Attempted credits'),
    'work_showing' => trans('Showing {first}–{last} of {count} records'),
    'work_empty' => trans('No current academic work is recorded.'),
    'credits_shortfall' => trans('Remaining earned credits needed for this minimum: {credits}.'),
    'pending_credits' => trans('Credits awaiting final grades are excluded from earned credits.'),
    'institutional_work' => trans('Institutional work'),
    'transfer_work' => trans('Transfer credit supplies no institutional residency credit.'),
    'unknown_origin' => trans('Credit origin needs review'),
    'review_residency' => trans('Review coursework for residency'),
    'return_residency' => trans('Return to the residency minimum'),
    'residency_treatment' => trans(
        'Check credit origin alongside credit treatment. Only earned institutional credits that count after repeat rules'
        . ' can satisfy residency. If attempts are tied, use the range shown at the minimum.'
    ),
    'internal_transfer' => trans(
        'Transfer from another program at this institution. These credits do not count toward institutional residency.'
    ),
    'internal_transfer_excluded' => trans(
        'This group requires a listed sending institution. Credit transferred between programs here does not qualify.'
    ),
    'completion_recorded' => trans('Actual completion on {date}'),
    'completion_missing' => trans('Actual completion date unavailable'),
    'completion_from' => trans('Window starts on {date}'),
    'completion_through' => trans('Window ends on {date}'),
    'completion_start' => trans('Pursuit starts on {date}'),
    'completion_start_age' => trans('Earliest completion at pursuit start is {date}'),
    'completion_review_age' => trans('Earliest completion for the review on {review} is {date}'),
    'completion_inclusive' => trans('Boundary dates are included.'),
    'repeat_period' => trans('Period start for repeat GPA: {date}'),
    'repeat_completion' => trans('Completion date for repeat GPA: {date}'),
    'missing_period' => trans('Period start for repeat GPA is missing.'),
    'missing_completion' => trans('Completion date for repeat GPA is missing.'),
    'approval_check_title' => trans('Why approved coursework still needed review or did not qualify'),
    'approval_check_help' => trans(
        'Each check compares one attempt with one named requirement after a course or publication approval. '
        . 'The same attempt can appear in several checks.'
    ),
    'approval_kind_publication' => trans('Accepted publication of the same course'),
    'approval_kind_substitution' => trans('Approved substitute course'),
    'approval_check_count' => trans('{kind} · {reason} Matching checks: {count}.'),
    'match_unknown' => trans('This attempt needs registrar review.'),
    'match_reasons' => [
        'audited' => trans('Audited courses do not satisfy degree requirements.'),
        'component_excluded' => trans('An approved course route reserves this course for another component.'),
        'candidate' => trans("Eligible after this group's publication, grade and coursework eligibility checks."),
        'requirement_grade_insufficient' => trans(
            "This retained grade does not meet any applicable requirement card’s minimum."
        ),
        'requirement_origin_excluded' => trans(
            "No requirement card in this group accepts this work’s recorded origin."
        ),
        'origin_excluded' => trans("This group's recorded credit-origin restriction excludes this work."),
        'transfer_institution_excluded' => trans("The retained sending institution is not listed for this group."),
        'transfer_institution_unknown' => trans(
            "Review the award's retained sending-institution evidence before allocating it."
        ),
        'origin_unknown' => trans("The recorded credit origin needed by this group is unavailable."),
        'completion_date_unknown' => trans(
            "Record the actual completion date before evaluating this group's date or age rule."
        ),
        'pursuit_start_unknown' => trans(
            "Review the recorded pursuit start before evaluating this group’s completion rule."
        ),
        'completed_before_pursuit_start' => trans(
            "Completed before the recorded pursuit start required by this group."
        ),
        'evaluation_date_unknown' => trans(
            "Refresh progress with its explicit review date before evaluating expiration."
        ),
        'completion_expired' => trans("Completed too early for this group at the retained review date."),
        'completion_too_old' => trans(
            "Completed too early for this group's age limit at the recorded pursuit start."
        ),
        'completed_before_window' => trans("Completed before this group's permitted window."),
        'completed_after_window' => trans("Completed after this group's permitted window."),
        'placement_restricted' => trans("An approved preference reserves this course for another group."),
        'approval_conflict' => trans("Course approvals conflict. Registrar review is needed."),
        'voided' => trans("This award was voided."),
        'dropped' => trans("Dropped work cannot meet a completed-course requirement."),
        'in_progress' => trans("Awaiting a final grade and earned credit."),
        'grade_unknown' => trans("The recorded grade definition is unavailable."),
        'not_passing' => trans("The recorded grade is not passing."),
        'no_credit' => trans("No earned credit is available to apply."),
        'course_version_unknown' => trans("The accepted course publication was not retained."),
        'course_version_differs' => trans("The accepted course publication needs an equivalence review."),
        'scale_unknown' => trans("The retained grading policy needed for the grade minimum is unavailable."),
        'scale_differs' => trans("The grading publications need review before comparing the grade minimum."),
        'sequence_not_followed' => trans(
            "This group requires another course first, and the recorded terms show it was not completed earlier."
        ),
        'insufficient_grade' => trans("Below this group's required per-course grade points."),
        'waived' => trans("This course requirement is waived. No credit is created."),
    ],
    'residency_basis' => trans('Credits from institutional work count toward this minimum.'),
    'residency_range' => trans(
        'The institutional credit range crosses the required minimum. Review which credits count before confirming it.'
    ),
    'residency_missing' => trans('The retained work does not establish an institutional credit total.'),
    'residency_shortfall' => trans('At least {credits} more institutional credits are needed.'),
    'accepted_course_publication' => trans('Reviewed publication accepted for {course}'),
    'live_checklist' => trans('Requirement checklist'),
    'live_checklist_heading' => trans('Requirements in this proposed plan'),
    'live_checklist_credits' => trans('Met in proposed plan · {applied} of {required} required credits applied.'),
    'live_checklist_courses' => trans('Met in proposed plan · {applied} of {required} required courses covered.'),
    'recorded_availability_heading' => trans('Eligible work at the recorded review'),
    'recorded_shortfall' => trans('Verified eligible work fell short of this group’s requirements at that review.'),
    'recorded_no_simple_shortfall' => trans('The review found no individual shortfall for this group.'),
    'recorded_availability_help' => trans(
        'These upper bounds show what the eligible work at that review could support. Sharing and competing ' .
        'requirements can reduce how much work is placed.'
    ),
    'recorded_availability' => trans('Recorded requirement availability'),
    'recorded_checklist' => trans('Recorded requirement checklist'),
    'recorded_checklist_heading' => trans('Requirements in this recorded placement'),
    'recorded_checklist_credits' => trans(
        '{applied} of {required} required credits applied in the recorded placement.'
    ),
    'recorded_checklist_courses' => trans(
        '{applied} of {required} required courses covered in the recorded placement.'
    ),
    'checklist_pool' => trans('Eligible pool · No separate minimum on this card.'),
    'checklist_waiver' => trans('1 course requirement waived. No credit created.'),
    'checklist_waivers' => trans('{count} course requirements waived. No credit created.'),
    'checklist_total_one' => trans(
        '{credits} applied credits · 1 distinct course. Overlapping cards do not create additional group credit.'
    ),
    'checklist_total' => trans(
        '{credits} applied credits · {courses} distinct courses. ' .
        'Overlapping cards do not create additional group credit.'
    ),
    'checklist_previous' => trans('Previous checklist requirements'),
    'checklist_more' => trans('More checklist requirements'),
    'course_rule_checks' => trans('Saved course rule checks'),
    'course_rule_help' => trans(
        'These checks use each recorded course publication. Placement also checks grades, credits and approved ' .
        'exceptions.'
    ),
    'course_rule_grade' => trans('Recorded grade {grade}'),
    'course_rule_matches' => trans('Matches the saved course conditions.'),
    'course_rule_does_not_match' => trans('Does not match the saved course conditions.'),
    'course_rule_unknown' => trans('Ask the registrar to verify the missing course information.'),
    'course_rule_review_title' => trans('Review missing saved course rule evidence'),
    'final_residency_basis' => trans(
        'Counts institutional credits completed after your most recent transfer credit, by actual completion ' .
        'date. Courses still in progress count once they are graded.'
    ),
    'final_residency_missing' => trans(
        'A completion date needed to order your most recent credits is missing. Ask the registrar to review it.'
    ),
    'final_residency_range' => trans(
        'Between {minimum} and {maximum} credits, because some institutional work was completed on the same day ' .
        'as a transfer award or equally eligible repeats differ. Ask the registrar to review it.'
    ),
    'final_residency_shortfall' => trans(
        '{credits} more institutional credits are needed after the most recent transfer credit.'
    ),
    'group_average_required' => trans('Minimum average GPA of the courses applied to this group: {required}.'),
    'group_average_basis' => trans(
        'Only grades that count toward GPA on this group\'s grading scale are averaged, weighted by attempted ' .
        'credits. Transfer grades count only when this degree includes them in overall GPA. A waiver adds no ' .
        'grade points; an approved substitute counts with its own grade.'
    ),
    'group_average_satisfied' => trans(
        'The applied courses average {gpa} ({points} quality points over {credits} GPA credits), which meets the ' .
        'minimum.'
    ),
    'group_average_below' => trans(
        'The applied courses average {gpa}, below the minimum. The highest eligible grade for this group is ' .
        '{best}, so current coursework cannot reach {required}. Higher grades in future courses can still raise it.'
    ),
    'group_average_not_established' => trans(
        'None of the applied courses has a grade that counts toward GPA, so the group average is not yet ' .
        'established. Ask the registrar to review it.'
    ),
    'group_average_grade_unknown' => trans(
        'An applied course has no recorded grade, so the group average cannot be calculated. Ask the registrar ' .
        'to review it.'
    ),
    'group_average_scale_unknown' => trans(
        'A course for this group was graded on a different or unverified grading scale, so its grade points are ' .
        'not compared. Ask the registrar to review it.'
    ),
    'group_average_alternatives_differ' => trans(
        'Equally eligible attempts with different grades could apply, so the group average depends on which ' .
        'attempt counts. Ask the registrar to review it.'
    ),
    'group_average_placement_dependent' => trans(
        'The proposed placement averages {gpa}, below the minimum, but a different arrangement of eligible ' .
        'courses might meet it. Ask the registrar to review the placement.'
    ),
    'group_average_placement_incomplete' => trans(
        'The group average is checked once a complete course-group placement is found.'
    ),
    'credit_limit_pass_fail' => trans(
        'At most {limit} pass/fail credits count toward this group. Pass/fail credit is passing credit whose grade ' .
        'does not count toward GPA, such as pass, satisfactory or credit.'
    ),
    'credit_limit_transfer' => trans('At most {limit} transfer credits count toward this group.'),
    'credit_limit_raised' => trans('Raised for you from {published} by an approved exception.'),
    'credit_limit_counted' => trans('{counted} of the {placed} {kind} credits placed here count.'),
    'credit_limit_surplus' => trans(
        'The other {surplus} credits stay earned and can count elsewhere, but not toward this group.'
    ),
    'credit_limit_eligible' => trans(
        'You have {eligible} eligible {kind} credits for this group; only {limit} can count toward it.'
    ),
    'credit_limit_kind_pass_fail' => trans('pass/fail'),
    'credit_limit_kind_transfer' => trans('transfer'),
    'credit_limit_institutional_first' => trans(
        'Institutional credits with grades always count in full; only credits over a limit are left out.'
    ),
    'sequence_rule' => trans('Take {first} before {then}.'),
    'sequence_rule_same_term' => trans('Take {first} before {then}, or in the same term.'),
    'sequence_met' => trans('Met: {first} was completed in an earlier term.'),
    'sequence_met_same_term' => trans('Met: {first} was completed in an earlier or the same term.'),
    'sequence_not_followed' => trans(
        '{then} cannot count here yet because {first} was not completed first. Ask the registrar about your options.'
    ),
    'sequence_needs_review' => trans(
        'The recorded terms do not show which course came first. Ask the registrar to review the order.'
    ),
    'sequence_not_applicable' => trans('Applies once {then} is completed.'),
    'sequence_waived' => trans('This order does not apply to you because of an approved exception or waiver.'),
    'sequence_order_unknown' => trans(
        'A required course order could not be confirmed from the recorded terms. Ask the registrar to review it.'
    ),
    'credit_limit_alternatives_differ' => trans(
        'Equally eligible attempts differ in grading basis or origin, so a credit limit depends on which ' .
        'attempt counts. Ask the registrar to review it.'
    ),
    'group_average_gpa_review' => trans(
        'This group requires a minimum average GPA of {gpa}. Ask the registrar to review this requirement.'
    ),
    'course_rule_review_help' => trans(
        'Open Saved course rule checks in the affected group and ask the registrar to verify the course information ' .
        'from the publication used for that work.'
    ),
    'course_rule_requirement' => trans('Filter checks by requirement'),
    'course_rule_result' => trans('Filter checks by course match'),
    'course_rule_all_cards' => trans('All requirements'),
    'course_rule_all_results' => trans('All course checks'),
    'course_rule_filter_matches' => trans('Matching courses'),
    'course_rule_filter_does_not_match' => trans('Excluded courses'),
    'course_rule_filter_unknown' => trans('Missing information'),
    'course_rule_empty' => trans('No checks match these filters.'),
    'course_rule_clear' => trans('Clear course check filters'),
    'course_rule_origin' => trans('Recorded credit origin is {origin}'),
    'course_rule_required_origin' => trans('Required credit origin is {origin}'),
    'course_rule_points' => trans('Recorded grade points {points}'),
    'course_rule_page' => trans('Checks {first}–{last} of {total}'),
    'course_rule_previous' => trans('Previous course rule checks'),
    'course_rule_more' => trans('More course rule checks'),
    'named_card_checks' => trans('Named requirement checks'),
    'named_card_number' => trans('Requirement {number}'),
    'named_card_origin' => trans('Credit origin: {origin}'),
    'named_card_origin_any' => trans('institutional or transfer'),
    'named_card_origin_institutional' => trans('institutional'),
    'named_card_origin_transfer' => trans('transfer'),
    'named_card_points' => trans('Minimum grade points: {points}'),
    'more_named_card_checks' => trans('Open Degree progress to review the remaining requirement cards.'),
    'approved_alternative' => trans('Approved alternative: {course}'),
    'approved_alternative_help' => trans('Degree progress checks the course publication recorded for your enrollment.'),
    'grade_plan_help' => trans(
        'Check the minimum grade and any repeat rules with your advisor before registering.'
    ),
    'plan_course' => trans_html('Plan registration for {course}'),
    'find_sections' => trans_html('Find sections for {course}'),
    'sections_help' => trans_html(
        'Explore sections for a course with no matching work in this review. Course options are choices, '
        . 'not instructions to take every course. Registration eligibility and credit toward this '
        . 'retained requirement are checked separately.',
    ),
    'pursuit' => trans_html('Program pursuit for this registration'),
    'plan_pursuit' => trans_html('Program pursuit for this schedule'),
    'plan_pursuit_help' => trans_html(
        'All sections in this schedule use the selected program pursuit for academic eligibility and attribution. '
        . 'Review the proposed charges separately.',
    ),
    'plan_uncertain' => trans_html(
        'The schedule confirmation outcome is uncertain. Retry Confirm schedule to recover this exact request. '
        . 'Editing and new reviews are paused until its result is known.',
    ),
    'plan_stale' => trans_html('This schedule review is no longer valid. Refresh the review before confirming.'),
    'plan_denied' => trans_html('Access changed. Private schedule details have been cleared.'),
    'plan_review' => trans_html('Review schedule'),
    'plan_checking' => trans_html('Checking eligibility, meetings and charges…'),
    'plan_review_unavailable' => trans_html(
        'The schedule could not be reviewed. Refresh the schedule review to try these selections again.'
    ),
    'plan_course_limits' => trans('Term course limits'),
    'plan_course_limit_dates' => trans('Term starting {date}'),
    'plan_course_limit_count' => trans(
        '{registered} registered + {selected} selected = {projected} of {limit} allowed.'
    ),
    'plan_course_limit_exceeded' => trans('Reduce this term’s selection by at least {count}.'),
    'plan_revise' => trans_html('Revise selection'),
    'plan_confirm' => trans_html('Confirm schedule'),
    'plan_refresh' => trans_html('Refresh schedule review'),
    'plan_saving' => trans_html('Saving the original schedule confirmation…'),
    'plan_retry' => trans_html(
        'If confirmation is interrupted, check the saved schedule or retry Confirm schedule to send the same request. '
        . 'Previously accepted requests cannot add duplicate registrations or charges.',
    ),
    'pursuit_loading' => trans_html('Loading your program pursuits…'),
    'pursuit_choose' => trans_html('Choose an active program pursuit before reviewing registration.'),
    'pursuit_more' => trans_html('Load more program pursuits'),
    'pursuit_empty' => trans_html('No active program pursuit is available. Contact the registrar.'),
    'pursuit_review' => trans_html('Review the selected program pursuit before confirming registration.'),
    'pursuit_failed' => trans_html('Program choices could not load. Reopen registration to try again.'),
    'selected_course' => trans_html('Showing sections for the course selected in degree progress.'),
    'all_courses' => trans_html('Show all courses'),
    'selected_section' => trans_html('Showing the section selected in the course catalog.'),
    'all_sections' => trans_html('Show all sections'),
    'sections_none' => trans_html(
        'No matching sections are available. Ask your advisor about future offerings or approved alternatives.',
    ),
    'since_start' => trans_html('Require completion on or after pursuit start'),
    'since_start_help' => trans_html(
        'Use the actual completion date and recorded start of the selected program pursuit. '
        . 'This restricts this group only; awarded credit and GPA stay unchanged.'
    ),
    'since_start_rule' => trans_html('Actual completion must be on or after the recorded pursuit start.'),
    'since_start_date' => trans_html('Recorded pursuit start: {date} (inclusive).'),
    'start_unknown' => trans_html('The recorded pursuit start is unavailable; registrar review is required.'),
    'before_start' => trans_html('Completed before the recorded pursuit start required by this group.'),
    'attempt_approved_publication' => trans('The registrar accepted this publication of the same course.'),
    'attempt_approved_publication_excluded' => trans(
        'The registrar accepted this publication of the same course. The eligibility checks above still apply.'
    ),
    'attempt_approved_substitution' => trans('The registrar approved this course as a substitute.'),
    'attempt_approved_substitution_excluded' => trans(
        'The registrar approved this course as a substitute. The eligibility checks above still apply.'
    ),
    'attempt_approved_alternative' => trans_html('This attempt uses a reviewed course or publication approval.'),
    'attempt_approved_alternative_excluded' => trans_html(
        'A reviewed course or publication approval applies. This attempt must still meet the eligibility checks above.'
    ),
    'start_review' => trans_html('Review the recorded pursuit start before evaluating this group’s completion rule.'),
];
