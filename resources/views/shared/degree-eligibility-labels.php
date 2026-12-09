<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

return [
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
    'start_review' => trans_html('Review the recorded pursuit start before evaluating this group’s completion rule.'),
];
