<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Uncertain security notices'),
    'intro' => trans(
        'These account security notices started sending, but the mail service did not confirm them. They may '
        . 'already have arrived, so the system never sends them again on its own. Resend one only when the '
        . 'owner should hear about the change, or dismiss it with a reason. Notices are discarded {days} days '
        . 'after they were staged, whatever their state.'
    ),
    'refresh' => trans('Refresh'),
    'loading' => trans('Loading uncertain notices.'),
    'empty' => trans('No notices are waiting for review.'),
    'count' => trans('Notices on this page: {count}'),
    'next' => trans('Next page'),
    'first' => trans('First page'),
    'kinds' => [
        'email_change_requested' => trans('Sign-in email change requested'),
        'email_changed_old' => trans('Sign-in email changed, sent to the previous address'),
        'email_changed_new' => trans('Sign-in email changed, sent to the new address'),
        'password_changed' => trans('Password changed'),
        'new_browser_sign_in' => trans('Sign-in from a new browser'),
        'sign_in_disabled' => trans('Sign-in turned off by staff'),
        'sign_in_enabled' => trans('Sign-in turned back on by staff'),
        'institutional_linked' => trans('Institutional sign-in link added'),
        'institutional_unlinked' => trans('Institutional sign-in link removed'),
        'unknown' => trans('Unrecognized notice'),
    ],
    'owner' => trans('Account owner'),
    'unnamed' => trans('No name on record'),
    'recipient' => trans('Written for'),
    'unreadable' => trans('This notice cannot be read. It can only be dismissed.'),
    'addresses' => [
        'current' => trans('This is the current sign-in email.'),
        'previous' => trans('This was the sign-in email before the change, as intended for this notice.'),
        'changed' => trans(
            'The sign-in email has changed since this notice was written. A resend still goes to the address '
            . 'it was written for.'
        ),
        'unknown' => '',
    ],
    'staged' => trans('Staged'),
    'uncertain_since' => trans('Uncertain since'),
    'not_recorded' => trans('Not recorded'),
    'reason_label' => trans('What happened'),
    'reasons' => [
        'handoff_failed' => trans('The mail service did not confirm the handoff.'),
        'interrupted' => trans('Sending stopped before it finished.'),
        'unknown' => trans('Not recorded'),
    ],
    'resends' => trans('Resent {count} of {maximum} times'),
    'expires' => trans('Discarded after'),
    'resend' => trans('Resend'),
    'dismiss' => trans('Dismiss'),
    'resend_for' => trans('Resend notice for {name}'),
    'dismiss_for' => trans('Dismiss notice for {name}'),
    'resend_heading' => trans('Resend this notice'),
    'dismiss_heading' => trans('Dismiss this notice'),
    'resend_warning' => trans(
        'The original may already have arrived, so the owner could receive this notice twice. It is sent by '
        . 'the next scheduled run, not now.'
    ),
    'last_resend' => trans('This is the last resend allowed. If it is uncertain again, it can only be dismissed.'),
    'dismiss_warning' => trans('Dismissing is final. The notice will not be sent again.'),
    'capped' => trans('This notice was resent {maximum} times. It can only be dismissed.'),
    'reason' => trans('Reason'),
    'reason_help' => trans('Required, up to 500 characters. Visible to administrators, never to the owner.'),
    'reason_required' => trans('Give a reason of up to 500 characters.'),
    'review' => trans('Review'),
    'cancel' => trans('Cancel'),
    'confirm_resend' => trans('Confirm resend'),
    'confirm_dismiss' => trans('Confirm dismissal'),
    'reviewing' => trans('Reviewing the notice.'),
    'reviewed' => trans('Check the details, then confirm.'),
    'resent' => trans('The notice was queued again. The next scheduled run sends it.'),
    'dismissed' => trans('The notice was dismissed.'),
    'reference' => trans('Decision reference: {reference}'),
    'retry' => trans('Retry original request'),
    'uncertain' => trans(
        'We could not confirm whether your decision was saved. Retry the original request; it will not be '
        . 'applied twice.'
    ),
    'stale' => trans('This notice changed since it was reviewed. The list was refreshed; review it again.'),
    'gone' => trans('This notice is no longer waiting for review. The list was refreshed.'),
    'invalid' => trans('This decision is not available for the notice. Refresh the list and try again.'),
    'denied' => trans('You do not have access to uncertain security notices.'),
    'failed' => trans('Uncertain notices could not be loaded. Try again.'),
];
