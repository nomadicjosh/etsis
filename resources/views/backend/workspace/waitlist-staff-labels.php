<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'policy_find' => trans('Find a saved waitlist policy decision'),
    'policy_reference' => trans('Waitlist policy decision reference'),
    'policy_check' => trans('Check saved waitlist policy'),
    'policy_receipt_title' => trans('Original waitlist policy decision'),
    'policy_receipt_loading' => trans('Checking the saved waitlist policy…'),
    'policy_receipt_missing' => trans('No saved waitlist policy matches that reference.'),
    'policy_receipt_failed' => trans('The saved waitlist policy could not be checked. Try checking again.'),
    'eyebrow' => trans('SECTION WAITLIST'),
    'queue' => trans('Section waitlist'),
    'queue_loading' => trans('Loading accepted requests…'),
    'queue_retry' => trans('Retry waitlist page'),
    'queue_failed' => trans('This waitlist page could not be read. Retry the same page.'),
    'queue_refresh' => trans('Refresh waitlist'),
    'queue_empty' => trans('No active waitlist requests.'),
    'queue_summary' => trans(
        '{state} · {count} waiting · {seats} available seats. Names and institutional IDs are current.'
    ),
    'explanation' => trans(
        'Places are ordered by accepted server decisions. Joining records interest without enrollment or charges. '
        . 'Registration requires your turn, an available seat and the normal eligibility-and-fee confirmation. '
        . 'Existing places keep their priority when new requests are disabled.'
    ),
    'allowed' => trans('New requests allowed'),
    'disabled' => trans('New requests disabled'),
    'order' => trans('Accepted waitlist order'),
    'place' => trans('Place'),
    'student' => trans('Student (current)'),
    'institutional_id' => trans('Institutional ID (current)'),
    'action' => trans('Action'),
    'register_oldest' => trans('Review registration for oldest request'),
    'waiting_seat' => trans('Waiting for a seat'),
    'earlier_priority' => trans('Earlier requests have priority'),
    'remove' => trans('Review removal'),
    'previous' => trans('Previous waitlist page'),
    'next' => trans('Next waitlist page'),
    'back_section' => trans('Back to section'),
    'back_history' => trans('Back to bypass history'),
    'check_privacy' => trans('Check directory privacy'),
    'back_queue' => trans('Back to queue'),
    'current_queue' => trans('View current waitlist'),
    'page_limit' => trans(
        'The page limit was reached. Refresh to start again or contact the registrar.'
    ),
    'policy' => trans('Waitlist policy'),
    'policy_title' => trans('Section waitlist policy'),
    'policy_loading' => trans('Loading this section’s policy…'),
    'policy_retry' => trans('Retry section policy'),
    'policy_failed' => trans('This section policy could not be read. Retry to continue with your retained draft.'),
    'policy_reload' => trans('Reload section policy'),
    'policy_refresh' => trans('Refresh policy review'),
    'policy_existing' => trans(
        '{count} existing requests. This setting belongs to this section. Other sections keep their own settings.'
    ),
    'availability' => trans('Section availability'),
    'enabled' => trans('Allow waitlisting for this section'),
    'maximum' => trans('Maximum active requests'),
    'policy_decision' => trans('Policy decision'),
    'policy_reason' => trans('Reason for this section policy'),
    'policy_review' => trans('Review waitlist policy'),
    'policy_review_title' => trans('Review section waitlist policy'),
    'policy_confirm' => trans('Confirm waitlist policy'),
    'policy_revise' => trans('Revise policy'),
    'policy_view' => trans('View policy'),
    'policy_saved' => trans('Section waitlist policy recorded.'),
    'current_policy' => trans('Current section policy:'),
    'proposed_policy' => trans('Proposed section policy:'),
    'allow' => trans('Allow'),
    'disable' => trans('Disable new'),
    'policy_summary' => trans(
        '{state} waitlist requests · limit {limit} · first accepted, first served. '
        . 'Existing requests retain their priority.'
    ),
    'policy_original' => trans(
        'This confirms the original policy decision. Later policy and queue changes remain separate facts. '
        . 'View policy reads the current settings without repeating the decision.'
    ),
    'policy_limit' => trans(
        'This policy needs a registrar review before further changes. '
        . 'Existing waiting requests can still be resolved.'
    ),
    'remove_title' => trans('Remove waitlist request'),
    'remove_reason' => trans('Reason for removing this request'),
    'remove_review' => trans('Review waitlist removal'),
    'remove_confirm' => trans('Confirm waitlist change'),
    'remove_revise' => trans('Revise reason'),
    'remove_refresh' => trans('Refresh removal review'),
    'remove_person' => trans('Remove request for {name}'),
    'remove_effect' => trans('This closes the selected waiting request and preserves its history.'),
    'remove_reference' => trans('Waitlist removal reference'),
    'remove_entry_reference' => trans('Original request reference'),
    'remove_reference_help' => trans(
        'Keep this reference to reopen the receipt from this section’s waitlist. '
        . 'It does not prove the removal was saved.'
    ),
    'remove_find' => trans('Find saved waitlist removal'),
    'remove_check' => trans('Check saved waitlist removal'),
    'remove_checking' => trans('Reading the original removal confirmation…'),
    'remove_check_uncertain' => trans(
        'The saved removal could not be verified yet. Check again or retry the original request.'
    ),
    'remove_read_failed' => trans(
        'The saved removal could not be read. Check the same reference to retry.'
    ),
    'remove_not_found' => trans('No saved removal matches this section and account.'),
    'remove_back_lookup' => trans('Back to removal receipt lookup'),
    'remove_saved' => trans('Waitlist change recorded.'),
    'remove_original' => trans(
        'This confirms removal of the original selected request. A later request keeps its own priority and history. '
        . 'View current waitlist reads the current queue without repeating the removal.'
    ),
    'credits' => trans('Academic credits for this registration: {credits}'),
    'expires' => trans('This review expires in twenty minutes.'),
    'pending' => trans('Resolve the original waitlist decision before changing or leaving this workflow.'),
    'review_loading' => trans('Checking the selected waitlist decision and current queue…'),
    'review_failed' => trans('This waitlist review could not be read. Refresh the same decision to try again.'),
    'fresh' => trans('The waitlist details changed. Refresh this review and compare the current effects.'),
    'saved' => trans('The original waitlist decision was saved. Its result is retained.'),
    'history_retry' => trans('Retry bypass history page'),
    'history_failed' => trans('This bypass history page could not be read. Retry the same history page.'),
    'offer_until' => trans('Seat offered until {date}'),
    'offer_lapsed' => trans('Seat offer deadline passed; the next offer run records its expiry'),
    'register_offer' => trans('Review registration for offered seat'),
    'seats_held' => trans('{count} open seats are held by active seat offers.'),
    'allocation' => trans('Seat allocation'),
    'allocation_oldest' => trans('Oldest request may register'),
    'allocation_timed' => trans('Offer open seats with a deadline'),
    'allocation_help' => trans(
        'Timed offers hold each open seat for the next eligible request until its deadline. '
        . 'An expired or declined offer passes the seat to the next request.'
    ),
    'offer_hours' => trans('Seat offer window (hours)'),
    'offer_hours_help' => trans('From 1 through 336 hours. The suggested window is 48 hours.'),
    'policy_summary_timed' => trans(
        '{state} waitlist requests · limit {limit} · first accepted, first offered · {hours}-hour seat offers. '
        . 'Existing requests retain their priority.'
    ),
    'policy_summary_term' => trans(
        '{state} waitlist requests · limit {limit} · first accepted, first offered · term seat offer windows. '
        . 'Existing requests retain their priority.'
    ),
    'offer_window' => trans('Seat offer window'),
    'window_term' => trans('Use term offer windows'),
    'window_section' => trans('Set hours for this section'),
    'window_help' => trans(
        'Term windows follow the term’s current publication when each offer is issued. '
        . 'Issued offers keep their recorded deadline.'
    ),
    'window_effective_section' => trans('Offers issued now last {hours} hours, set for this section.'),
    'window_effective_term' => trans(
        'Offers issued now last {hours} hours: term publication revision {version}, step {step}.'
    ),
    'window_unpublished' => trans(
        'This term has no published seat offer windows, so no offers are issued. '
        . 'Publish them from Academic catalog → Terms → Waitlist seat offers.'
    ),
    'window_cap' => trans(
        'Deadlines never pass the close of registration ({date}). With less than an hour of registration left, '
        . 'no offer is issued.'
    ),
    'term_windows_title' => trans('Waitlist seat offers'),
    'term_windows_eyebrow' => trans('ACADEMIC TERM · STEPS → REVIEW → PUBLISH'),
    'term_windows_help' => trans(
        'Set how long a waitlist seat offer lasts for sections that use term offer windows. Add shorter steps as '
        . 'the term approaches. A publication governs only offers issued after it; issued offers keep their '
        . 'deadline. No deadline passes the close of registration.'
    ),
    'term_windows_times' => trans(
        'Enter times in your browser time zone ({browser}). Exact UTC instants are kept, and students see deadlines '
        . 'in the institution time zone ({institution}).'
    ),
    'term_windows_published' => trans(
        'Published revision {version}. Offers issued now use step {step}: {hours} hours.'
    ),
    'term_windows_none' => trans(
        'No seat offer windows are published for this term. Sections that use term offer windows issue no offers.'
    ),
    'term_windows_term' => trans('Term'),
    'term_windows_zone' => trans('Institution time zone'),
    'term_steps' => trans('Offer window steps'),
    'term_steps_help' => trans(
        'One to five steps. The first applies from the start; each later step applies from its start time, '
        . 'which must be later than the step before it.'
    ),
    'term_steps_invalid' => trans('Give each later step a start time later than the step before it.'),
    'term_step' => trans('Step {rank}'),
    'term_step_hours' => trans('Offer window (hours)'),
    'term_step_start' => trans('Starts'),
    'term_step_from_start' => trans('Applies from the start.'),
    'term_step_first' => trans('From the start: {hours}-hour offers'),
    'term_step_from' => trans('From {date}: {hours}-hour offers'),
    'term_step_add' => trans('Add step'),
    'term_step_up' => trans('Move step up'),
    'term_step_down' => trans('Move step down'),
    'term_step_remove' => trans('Remove step'),
    'term_step_moved' => trans('Step moved to position {rank}.'),
    'term_step_removed' => trans('Step removed.'),
    'term_windows_reason' => trans('Reason for publication'),
    'term_windows_review' => trans('Review seat offer windows'),
    'term_windows_review_title' => trans('Review seat offer windows'),
    'term_windows_effect' => trans(
        'Offers already issued keep their deadline. New offers follow these steps, capped at the close of registration.'
    ),
    'term_windows_revise' => trans('Revise'),
    'term_windows_publish' => trans('Publish seat offer windows'),
    'term_windows_history' => trans('Seat offer window history'),
    'term_windows_history_empty' => trans('No published seat offer windows.'),
    'term_windows_more' => trans('More history'),
    'term_windows_revision' => trans('Revision {version}'),
    'term_windows_recorded' => trans('Recorded {date}'),
    'term_windows_back' => trans('Back to term'),
    'term_windows_back_edit' => trans('Back to seat offer windows'),
    'offers_issue' => trans('Send due seat offers now'),
    'offers_issuing' => trans('Recording expired offers and offering open seats…'),
    'offers_issued' => trans('Due seat offers were recorded. The queue shows current offers.'),
    'offers_failed' => trans('Seat offers could not be sent. Refresh the waitlist and try again.'),
    'ordering' => trans('Waitlist order'),
    'ordering_help' => trans(
        'Order can change only while no requests are waiting. Each request’s priority group is decided once, '
        . 'from the student’s record when the request is accepted, and does not change afterwards.'
    ),
    'ordering_fifo' => trans('First accepted, first served'),
    'ordering_ranked' => trans('Priority groups, then first-come or a lottery within each group'),
    'within' => trans('Order within each group'),
    'within_fifo' => trans('First accepted within each group'),
    'within_lottery' => trans('Lottery at a set time'),
    'within_help' => trans(
        'A lottery orders requests accepted before its draw time once, at that time. Later requests join the end '
        . 'of their group in the order accepted. Nobody registers from the waitlist until the draw is recorded.'
    ),
    'draw_at' => trans('Lottery draw time (your local time)'),
    'draw_at_help' => trans('Choose a time in the future. The scheduled job records the draw within a minute.'),
    'groups' => trans('Priority groups'),
    'groups_help' => trans(
        'Up to five groups, highest priority first. A student joins the first group whose every chosen fact '
        . 'matches. Everyone who matches no group comes after all groups.'
    ),
    'group_heading' => trans('Priority group {rank}'),
    'group_label' => trans('Group name shown to staff and to students in it'),
    'group_programs' => trans('Students in one of these programs (current primary program)'),
    'group_program_search' => trans('Search programs by code or title'),
    'group_program_find' => trans('Find programs'),
    'group_program_add' => trans('Add {program}'),
    'group_program_remove' => trans('Remove {program}'),
    'group_program_none' => trans('No programs chosen.'),
    'group_program_results' => trans('Matching programs'),
    'group_program_empty' => trans('No programs match that search.'),
    'group_program_failed' => trans('Programs could not be searched. Try again.'),
    'group_program_loading' => trans('Searching programs…'),
    'group_program_limit' => trans('A group can name up to twenty programs.'),
    'group_credits' => trans('At least this many earned credits (verified academic record)'),
    'group_credits_help' => trans('Leave empty when credits do not matter for this group.'),
    'group_needed' => trans('The course is still required in the student’s current degree audit'),
    'group_up' => trans('Move priority group {rank} up'),
    'group_down' => trans('Move priority group {rank} down'),
    'group_remove' => trans('Remove priority group {rank}'),
    'group_add' => trans('Add priority group'),
    'group_moved' => trans('Priority group moved to position {rank}.'),
    'group_removed' => trans('Priority group removed.'),
    'group_added' => trans('Priority group {rank} added.'),
    'group_incomplete' => trans('Give each priority group a name and at least one student fact.'),
    'everyone_else' => trans('Everyone else'),
    'policy_summary_ranked' => trans('Priority order: {groups}, then everyone else.'),
    'policy_summary_lottery' => trans('Lottery within each group at {date}.'),
    'policy_summary_within_fifo' => trans('First accepted within each group.'),
    'group_summary_programs' => trans('{count} programs'),
    'group_summary_credits' => trans('{credits}+ earned credits'),
    'group_summary_needed' => trans('needed for degree'),
    'priority_group' => trans('Priority group'),
    'lottery_pending' => trans(
        'Lottery draws at {date}. Nobody registers from this waitlist until the draw is recorded.'
    ),
    'lottery_due' => trans('The lottery draw time has passed. The scheduled job records the draw within a minute.'),
    'lottery_drawn' => trans('The lottery was drawn. Places follow the recorded draw.'),
    'lottery_draw' => trans('Draw lottery now'),
    'lottery_drawing' => trans('Recording the lottery draw and any due seat offers…'),
    'lottery_drawn_now' => trans('The lottery draw was recorded. The queue shows the drawn order.'),
];
