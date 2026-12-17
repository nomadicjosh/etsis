<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;
use function Codefy\Framework\Helpers\trans_html;

return [
    'booking_receipt_find' => trans('Find your saved advising booking'),
    'booking_receipt_check' => trans('Check saved advising booking'),
    'booking_receipt_reference' => trans('Advising booking reference'),
    'booking_receipt_title' => trans('Saved advising booking'),
    'booking_receipt_current' => trans('Read current booked appointment'),
    'booking_receipt_failed' => trans('Could not read a saved advising booking. Check the reference and try again.'),
    'booking_receipt_verified' => trans(
        'Your original booking was accepted. Current appointment status is shown separately.',
    ),
    'booking_receipt_help' => trans('This is the original time you booked. Your current appointment may differ.'),

    'policy' => trans_html('Current booking limits'),
    'policy_maximum' => trans_html('Maximum active appointments per program pursuit'),
    'policy_notice' => trans_html('Minimum advance notice in minutes'),
    'policy_horizon' => trans_html('Booking horizon in calendar days'),
    'policy_classes' => trans_html('Published student class overlaps'),
    'policy_teaching' => trans_html('Published advisor teaching overlaps'),
    'class_allow' => trans_html('Allow overlaps'),
    'class_block' => trans_html('Block overlaps'),
    'class_help' => trans_html(
        'The enabled checks use published meetings only. '
        . 'Changes after confirmation do not automatically change this appointment.'
    ),
    'capacity_reached' => trans_html(
        'The active-appointment limit has been reached. Resolve existing appointments or contact the advising office.'
    ),
    'title' => trans_html('Advisor availability'),
    'mine' => trans_html('Manage my availability'),
    'intro' => trans_html('Offer dated times for assigned students to book. Closing availability stops '
        . 'new bookings and preserves confirmed appointments.'),
    'add' => trans_html('Add availability'),
    'start' => trans_html('Availability starts at'),
    'end' => trans_html('Availability ends at'),
    'minutes' => trans_html('Minutes per appointment'),
    'instructions' => trans_html('Meeting instructions visible to students'),
    'save' => trans_html('Save availability'),
    'close' => trans_html('Close availability'),
    'reason' => trans_html('Reason for closing availability'),
    'confirm_close' => trans_html('Confirm closure'),
    'close_help' => trans_html('Confirmed appointments remain scheduled. Review and cancel those appointments '
        . 'separately if necessary.'),
    'limits' => trans_html('Use a future same-day window of up to four hours, with equal slots of 5–120 '
        . 'minutes. Times use the institution timezone. Choose times outside clock '
        . 'changes.'),
    'empty' => trans_html('No availability on this page.'),
    'refresh' => trans_html('Refresh availability'),
    'finished' => trans_html('Finished availability'),
    'upcoming' => trans_html('Upcoming availability'),
    'more' => trans_html('More availability'),
    'previous' => trans_html('Previous availability'),
    'back' => trans_html('Back to appointments'),
    'back_advisors' => trans_html('Back to advisor search'),
    'find' => trans_html('Find an advisor'),
    'search' => trans_html('Search advisors'),
    'more_advisors' => trans_html('More advisors'),
    'previous_advisors' => trans_html('Previous advisors'),
    'choose' => trans_html('Manage availability'),
    'choose_host' => trans_html('Assigned advisor'),
    'book' => trans_html('Book an available time'),
    'booking_intro' => trans_html('Choose an assigned advisor and date, then select an offered time. Times are '
        . 'checked again when you confirm; they are not reserved while you browse.'),
    'date' => trans_html('Availability date'),
    'find_windows' => trans_html('Find availability'),
    'choose_window' => trans_html('View available times'),
    'choose_slot' => trans_html('Choose this time'),
    'confirm_book' => trans_html('Confirm booking'),
    'keep' => trans_html('Keep choosing'),
    'no_hosts' => trans_html('No eligible advisors are assigned for self-booking. Contact the advising office.'),
    'no_windows' => trans_html('No offered availability for this advisor and date.'),
    'no_slots' => trans_html('No free future times remain in this window. Choose another window or date.'),
    'saved' => trans_html('Availability saved.'),
    'availability_loading' => trans_html('Loading current dated availability…'),
    'availability_saving' => trans_html('Saving the original dated availability action…'),
    'availability_pending' => trans_html('Recover the original availability action before leaving '
        . 'or changing this workflow.'),
    'availability_uncertain' => trans_html('The availability result is uncertain. Your original request is locked. '
        . 'Retry it before making changes.'),
    'availability_current_failed' => trans_html('The availability action was saved, but current windows '
        . 'could not be loaded. Retry the original request to recover its result and refresh the same page.'),
    'availability_refused' => trans_html('This availability changed or the action was refused. Your draft is retained. '
        . 'Refresh availability before saving a new action.'),
    'availability_retained' => trans_html('Current availability is loaded. Your unsent drafts are retained. '
        . 'Review the original windows and actions before saving again.'),
    'availability_load_failed' => trans_html('Availability could not be refreshed. Your previous page '
        . 'and unsent drafts are retained. Refresh availability to try again.'),
    'availability_unsent' => trans_html('The original availability action is no longer available. Your unsent details '
        . 'are retained with saving disabled; they have not been applied to another window.'),
    'availability_leave' => trans_html('Leave unfinished availability? Your unsent drafts will be discarded. '
        . 'Accepted offers, closures and appointments stay saved.'),
    'availability_discard' => trans_html('Discard this local availability draft? Recorded offers, closures '
        . 'and appointments stay saved.'),
    'availability_discarded' => trans_html('Local availability draft discarded. Recorded actions stay saved.'),
    'availability_failed' => trans_html('The availability action could not be completed. '
        . 'Your unsent drafts are retained.'),
    'discard_availability' => trans_html('Discard availability draft'),
    'unsent_closure' => trans_html('Unsent availability closure reason'),
    'closed' => trans_html('Availability closed. Existing appointments remain unchanged.'),
    'booked' => trans_html('Your appointment is booked. Review it in Advising appointments or My timetable.'),
    'retry' => trans_html('Retry original request'),
    'refresh_choices' => trans_html('Refresh booking choices'),
    'booking_loading' => trans_html('Loading current offered advising times…'),
    'booking_saving' => trans_html('Confirming the original advising booking…'),
    'booking_pending' => trans_html('Recover the original booking before leaving or choosing another advising time.'),
    'booking_leave' => trans_html('Leave this unconfirmed advising time? Your choice will be discarded. '
        . 'Accepted appointments stay saved.'),
    'booking_refused' => trans_html('This booking changed or was refused. Refresh booking choices or use '
        . 'Keep choosing, then explicitly select a current offered time before confirming again.'),
    'booking_uncertain' => trans_html('The booking result is uncertain. Your original choice is locked. '
        . 'Retry the original request before making changes.'),
    'booking_current_failed' => trans_html('The booking was accepted, but its current appointment could not be loaded. '
        . 'Retry the original request to recover its result and read the same appointment.'),
    'booking_load_failed' => trans_html('Offered times could not be loaded. Refresh booking choices to try again. '
        . 'A retained earlier confirmation stays disabled until you select a freshly loaded time.'),
    'booking_sources_changed' => trans_html('The selected advisor is no longer available for booking. '
        . 'Choose a current advisor and date.'),
    'booking_failed' => trans_html('Booking could not be completed. Refresh booking choices '
        . 'and review the current offer.'),
    'current_appointment' => trans_html('Current booked appointment'),
    'appointment_status' => [
        'scheduled' => trans_html('Scheduled'),
        'cancelled' => trans_html('Cancelled'),
        'held' => trans_html('Held'),
        'no_show' => trans_html('No-show'),
    ],
    'error' => trans_html('Unable to complete this action. Your draft remains here. Refresh the current '
        . 'source and review it before trying again.'),
    'denied' => trans_html(
        'Advising availability access is unavailable. Reopen the program after your access is restored.'
    ),
    'timezone' => trans_html('Institution timezone'),
    'expired' => trans_html('Expired availability'),
    'recurring' => trans_html('Recurring availability'),
    'recurring_intro' => trans_html(
        'Offer a finite weekly pattern as explicit dated windows. Review every window before confirming.'
    ),
    'add_recurring' => trans_html('Add recurring availability'),
    'refresh_recurring' => trans_html('Refresh recurring offers'),
    'recurring_retry_list' => trans_html('Retry recurring availability page'),
    'back_availability' => trans_html('Back to availability'),
    'back_recurring' => trans_html('Back to recurring offers'),
    'view_recurring' => trans_html('View recurring offer'),
    'window_count' => trans_html('Dated windows'),
    'no_recurring' => trans_html('No recurring offers on this page.'),
    'pattern_help' => trans_html('Choose inclusive dates and weekdays. Repeats count from the Monday of the first '
        . 'selected week. Offer at most twenty windows together; each uses the same '
        . 'instructions and equal appointment slots.'),
    'from' => trans_html('First pattern date'),
    'through' => trans_html('Last pattern date'),
    'start_time' => trans_html('Daily availability starts at'),
    'end_time' => trans_html('Daily availability ends at'),
    'choose_days' => trans_html('Availability weekdays'),
    'every_weeks' => trans_html('Repeat every number of weeks'),
    'excluded_dates' => trans_html('Skipped availability dates'),
    'excluded_help' => trans_html('Optional: one ISO date per line, such as 2026-12-25. Each date must be a selected '
        . 'occurrence within the pattern.'),
    'weekdays' => [trans_html('Monday'), trans_html('Tuesday'), trans_html('Wednesday'), trans_html('Thursday'),
        trans_html('Friday'), trans_html('Saturday'), trans_html('Sunday')],
    'review_pattern' => trans_html('Review dated windows'),
    'draft_changed' => trans_html('Your draft changed while the review loaded. Review the current draft again.'),
    'confirm_help' => trans_html('All listed windows are offered together. Conflicts, limits and current access are '
        . 'checked again at confirmation. This does not book any appointments.'),
    'confirm_offer' => trans_html('Confirm recurring offer'),
    'keep_editing' => trans_html('Keep editing'),
    'recurring_saved' => trans_html('Recurring availability offered.'),
    'recurring_loading' => trans_html('Loading current recurring availability…'),
    'recurring_saving' => trans_html('Saving the original reviewed recurring action…'),
    'recurring_pending' => trans_html('Recover the original recurring action before leaving '
        . 'or changing this workflow.'),
    'recurring_uncertain' => trans_html('The recurring action result is uncertain. Your reviewed confirmation '
        . 'is locked. Retry the original request before making changes.'),
    'recurring_current_failed' => trans_html('The recurring action was saved, but its current offer '
        . 'could not be loaded. Retry the original request to recover the result and read that same offer.'),
    'recurring_refused' => trans_html('This recurring action changed or was refused. Your draft is retained. '
        . 'Use Keep editing to load current context, then review again before confirming.'),
    'recurring_review_failed' => trans_html('The recurring action could not be reviewed. Your draft is retained. '
        . 'Review the current draft again.'),
    'recurring_load_failed' => trans_html('Current recurring availability could not be loaded. Your previous view '
        . 'and unsent drafts are retained. Refresh or use Keep editing to try again.'),
    'recurring_unavailable' => trans_html('New recurring offers are unavailable for this advisor. '
        . 'Your unsent pattern is retained with reviewing disabled.'),
    'recurring_leave' => trans_html('Leave unfinished recurring availability? Your unsent pattern and reasons '
        . 'will be discarded. Accepted offers, closures and appointments stay saved.'),
    'recurring_failed' => trans_html('The recurring action could not be completed. Your unsent drafts are retained.'),
    'review_remaining' => trans_html('Review remaining-window closure'),
    'confirm_remaining' => trans_html('Close listed windows'),
    'no_remaining' => trans_html('No open unexpired windows remain for series closure. Earlier individual closures '
        . 'and expired windows retain their records.'),
    'series_status' => ['open' => trans_html('Offered'), 'closed' => trans_html('Remaining windows closed')],
    'status' => ['open' => trans_html('Open for booking'), 'closed' => trans_html('Closed to new bookings')],
];
