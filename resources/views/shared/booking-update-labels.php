<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'intro' => trans(
        'See the latest approval, rescheduling or cancellation for each of your requests. '
        . 'Class timetables remain in My timetable.'
    ),
    'include' => trans('Include read updates'),
    'list' => trans('Your booking updates'),
    'details' => trans('Booking update details'),
    'refresh' => trans('Refresh booking updates'),
    'refresh_detail' => trans('Refresh this booking update'),
    'unread_count' => trans('Unread booking updates (%count%)'),
    'open' => trans('Read update'),
    'back' => trans('Back to booking updates'),
    'unread' => trans('Unread'),
    'read' => trans('Read'),
    'empty' => trans('No booking updates are available yet.'),
    'empty_unread' => trans('There are no unread booking updates.'),
    'pages' => trans('Booking update pages'),
    'previous' => trans('Previous updates'),
    'next' => trans('Next updates'),
    'bound' => trans('Fifty pages reached. Refresh booking updates to start again.'),
    'requested' => trans('Requested'),
    'approved' => trans('Approved'),
    'cancelled' => trans('Cancelled'),
    'original' => trans('Previous meeting'),
    'meetings' => trans('Meeting details'),
    'replacement' => trans('Replacement meeting'),
    'previous_dates' => trans('Previous meeting dates'),
    'more_dates' => trans('More meeting dates'),
    'mark' => trans('Mark update as read'),
    'acknowledging' => trans('Marking the displayed update as read…'),
    'marked' => trans('Marked as read.'),
    'still_unread' => trans('This update is still unread. You can mark the displayed revision as read.'),
    'newer' => trans('A newer update is shown. Review it before marking it as read.'),
    'newer_required' => trans('A newer update is available. Refresh it before marking it as read.'),
    'unknown' => trans('The acknowledgement could not be confirmed. Refresh this update to check whether it is read.'),
    'check_failed' => trans('The current read status is unavailable. Retry the update read.'),
    'loading_page' => trans('Loading booking updates…'),
    'page_ready' => trans('Booking updates loaded.'),
    'not_in_page' => trans(
        'The selected update is no longer on this page. Use Refresh booking updates to start again.'
    ),
    'page_failed' => trans('Booking updates could not be loaded. Retry the same page.'),
    'page_failed_retained' => trans(
        'The requested page is unavailable. The last successfully loaded page is still shown.'
    ),
    'loading_detail' => trans('Loading this booking update…'),
    'detail_failed' => trans('This booking update could not be loaded. Retry the same update.'),
    'retry_page' => trans('Retry booking updates page'),
    'retry_detail' => trans('Retry booking update read'),
    'denied' => trans('Booking updates are unavailable with your current access.'),
];
