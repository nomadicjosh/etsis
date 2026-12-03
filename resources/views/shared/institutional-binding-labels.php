<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Institutional identity links'),
    'help' => trans(
        'Record an independently verified directory identity for this existing person. '
        . 'Email alone does not establish the link.'
    ),
    'readiness' => trans('Provider login also requires an enabled institutional connection and an eligible account.'),
    'recover' => trans('Correct a wrong-person reservation'),
    'google' => trans('Google Workspace'), 'microsoft' => trans('Microsoft 365'),
    'google_subject' => trans('Google account subject ID'), 'microsoft_subject' => trans('Microsoft object ID'),
    'subject_help' => trans(
        'Use the stable subject/object identifier verified by institutional IT. '
        . 'Do not paste an email address, password, token or provider response.'
    ),
    'provider_email' => trans('Verified provider email'), 'sis_email' => trans('Current SIS account email'),
    'evidence' => trans('Verification evidence reference'), 'reason' => trans('Reason for this decision'),
    'verified' => trans('I independently verified this identity and its email against this person.'),
    'linked' => trans('A provider identity is linked.'), 'unlinked' => trans('No provider identity is linked.'),
    'mismatch' => trans('The connection changed. Unlink this identity and review it against the new connection.'),
    'ineligible' => trans(
        'Provider sign-in needs an eligible enabled account, an allowed email domain and a configured provider. '
        . 'Existing links may still be removed.'
    ),
    'email_mismatch' => trans('The SIS account email changed. Remove this link and independently verify it again.'),
    'disabled' => trans('This SIS account is disabled for sign-in. Existing identity links can still be removed.'),
    'off' => trans('This provider is currently off. A prepared link does not enable sign-in.'),
    'link' => trans('Review identity link'), 'unlink' => trans('Review removal of this link'),
    'reviewed' => trans('Review the exact person and provider identity'), 'confirm' => trans('Confirm this decision'),
    'revise' => trans('Revise'), 'refresh' => trans('Refresh identity links'), 'back' => trans('Back to person record'),
    'loading' => trans('Loading current identity links…'),
    'saved' => trans('This decision was accepted. Refresh to inspect current links.'),
    'retry' => trans('Retry the same confirmation'),
    'uncertain' => trans(
        'The result could not be confirmed. Retry the same decision to check whether it was accepted.'
    ),
    'stale' => trans('This review can no longer be used. Refresh the current person and links, then review again.'),
    'denied' => trans('Access is no longer available. Sign in again or contact your access administrator.'),
    'failed' => trans('The identity links could not be loaded or reviewed. Refresh and try again.'),
];
