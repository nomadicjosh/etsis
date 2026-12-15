<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;
use function Codefy\Framework\Helpers\trans_html;

return [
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
    'group_average_gpa_review' => trans(
        'This group requires a minimum average GPA of {gpa}. Ask the registrar to review this requirement.'
    ),
    'course_rule_review_help' => trans(
        'Open Saved course rule checks in the affected group and ask the registrar to verify the course information ' .
        'from the publication used for that work.'
    ),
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
    'attempt_approved_alternative' => trans_html('This attempt uses a reviewed course or publication approval.'),
    'attempt_approved_alternative_excluded' => trans_html(
        'A reviewed course or publication approval applies. This attempt must still meet the eligibility checks above.'
    ),
    'start_review' => trans_html('Review the recorded pursuit start before evaluating this group’s completion rule.'),
];
