<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'both' => trans('Learning & teaching'),
    'teaching' => trans('Teaching'),
    'learning' => trans('Learning'),
    'instructor' => trans('Instructor: {name}'),
    'empty_title' => trans('Your next chapter has room to grow.'),
    'empty' => trans(
        'Your timetable will appear here when you have an active course registration or teaching assignment.'
    ),
    'view' => trans('Timetable view'),
    'week' => trans('Week'),
    'month' => trans('Month'),
    'apply' => trans('View timetable'),
    'timezone' => trans(
        'Times use {timezone}. Room names and meeting times come from your institution’s published class '
        . 'schedule.'
    ),
    'loading_context' => trans('Checking your timetable terms…'),
    'context_failed' => trans('Your timetable terms could not be read. Retry this context to continue.'),
    'retry_context' => trans('Retry timetable context'),
    'refresh_context' => trans('Refresh timetable context'),
    'loading' => trans('Getting your published class times…'),
    'failed' => trans('These class times could not be read. Retry this same term, date and view.'),
    'retry_view' => trans('Retry timetable view'),
    'choose_dates' => trans('Choose View timetable to show these dates.'),
    'academic_term' => trans('Academic term'),
    'date' => trans('Calendar date'),
    'term_code' => trans('Term code'),
    'more_terms' => trans('More terms'),
    'previous_terms' => trans('Previous terms'),
    'find_terms' => trans('Find terms'),
    'another_term' => trans('Find another term'),
    'find_term' => trans('Find a term'),
    'search_help' => trans(
        'Term paging uses the last submitted search. Submit a new search to change it; your selected term '
        . 'remains available.'
    ),
    'retry_terms' => trans('Retry term search'),
    'finding_terms' => trans('Finding your timetable terms…'),
    'terms_failed' => trans(
        'Term choices could not be read. Retry this same search and page; your selected timetable is '
        . 'retained.'
    ),
    'term_limit' => trans('The term page limit was reached. Narrow your search or contact the registrar.'),
    'no_terms' => trans('No other terms match this search. Your selected term is still available.'),
    'terms_found' => trans('{count} terms available. Choose a term above.'),
    'joining' => trans('Checking joining options for this class meeting…'),
    'join_failed' => trans('Joining options could not be read. Check this same meeting again.'),
    'course_missing' => trans('Course details unavailable'),
    'online_location' => trans('Online · No room'),
    'overlap_review' => trans('Schedule overlap review'),
    'overlap_one' => trans('{count} possible overlap to review'),
    'overlap_many' => trans('{count} possible overlaps to review'),
    'overlap_title' => trans('Published meeting overlap review'),
    'overlap_summary' => trans(
        '{meetings} meetings in {sections} classes share time in this term’s published {period}. Review '
        . 'these times with your institution.'
    ),
    'no_overlap' => trans(
        'No overlaps between different sections in this term’s published meetings for this {period}.'
    ),
    'no_meetings_compare' => trans('There are no published meetings in this period to compare.'),
    'unpublished' => trans('Some class meeting times have not been published yet.'),
    'overlaps_only' => trans('Show overlapping meetings only'),
    'review_overlaps' => trans('Review possible overlaps'),
    'advisory' => trans(
        'Advisory review of the selected term’s published times. Other terms and unpublished class times are '
        . 'outside this review.'
    ),
    'reload' => trans('Reload your timetable before reviewing these overlaps.'),
    'overlaps_for' => trans('Overlaps for {section}'),
    'overlap_details' => trans('Selected meeting overlap details'),
    'through' => trans('{start} through {end}'),
    'shared' => trans('Shared time on {date}. Compare these classes before contacting your institution.'),
    'seconds' => trans('{count} seconds'),
    'minute' => trans('{count} minute'),
    'minutes' => trans('{count} minutes'),
    'mixed_time' => trans('{minutes} min {seconds} sec'),
    'other_class' => trans('Other class'),
    'role' => trans('Role'),
    'shared_time' => trans('Shared time'),
    'location' => trans('Location'),
    'overlap_table' => trans('Overlapping class meetings'),
    'comparison_pages' => trans('Overlap comparison pages'),
    'previous_comparisons' => trans('Previous comparisons'),
    'next_comparisons' => trans('Next comparisons'),
    'comparison_count' => trans('Comparisons {from}–{through} of {count}'),
    'back_meetings' => trans('Back to meetings'),
    'period_title' => trans('{term} · {from} through {through}'),
    'dates' => trans('Timetable dates'),
    'previous' => trans('Previous'),
    'this_week' => trans('This week'),
    'next' => trans('Next'),
    'choose_day' => trans('Choose a day'),
    'day_label' => trans('{date}: {count} meetings; {overlaps} with overlaps'),
    'meeting_count' => trans('{count} meetings'),
    'day_overlaps' => trans('{count} with possible overlaps'),
    'class' => trans('Class'),
    'starts' => trans('Starts'),
    'ends' => trans('Ends'),
    'overlap_column' => trans('Overlap review'),
    'continues_before' => trans('Continues from an earlier day'),
    'continues_after' => trans('Continues into the next day'),
    'review_one' => trans('Review {count} overlap'),
    'review_many' => trans('Review {count} overlaps'),
    'no_day_overlap' => trans('No overlap on this day'),
    'class_table' => trans('Published class meetings'),
    'no_day_overlaps' => trans('No overlapping class meetings for this day.'),
    'no_day_meetings' => trans('No published meetings for this day.'),
    'daily' => trans('Daily class meetings'),
    'filtered' => trans('Showing meetings with overlaps only.'),
    'daily_pages' => trans('Daily meeting pages'),
    'previous_meetings' => trans('Previous meetings'),
    'next_meetings' => trans('Next meetings'),
    'daily_count' => trans('Meetings {from}–{through} of {count}'),
    'assignment_scores' => trans('Assignment scores for {section}'),
    'coursework_return_missing' => trans('The previous class could not be selected in your timetable.'),
    'my_classes' => trans('My classes in this term'),
    'classes_title' => trans('Your classes this term'),
    'not_published' => trans('Meeting times have not been published yet'),
    'unscheduled' => trans('Published without scheduled meetings'),
    'published' => trans('Meeting times published'),
    'period_total' => trans('{count} published meetings in this {period}. {timezone}.'),
    'week_period' => trans('week'),
    'month_period' => trans('month'),
    'weekdays' => [
        trans('Mon'),
        trans('Tue'),
        trans('Wed'),
        trans('Thu'),
        trans('Fri'),
        trans('Sat'),
        trans('Sun'),
    ],
];
