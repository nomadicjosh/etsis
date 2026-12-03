<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Institutional sign-in'),
    'google' => trans('Google Workspace'),
    'microsoft' => trans('Microsoft 365'),
    'intro' => trans(
        'Prepare the institutional connection for existing accounts. Saving settings does not '
        . 'verify a provider account or create a person.'
    ),
    'readiness' => trans('Enabled providers appear on Login after secure browser setup. '
        . 'Existing accounts require reviewed identity links. Complete institutional testing before enabling.'),
    'audience' => trans(
        'Staff, faculty and administrators must already have an enabled SIS account. Student '
        . 'sign-in requires its own switch and an owned student record. Email and password login '
        . 'remains available.'
    ),
    'refresh' => trans('Refresh settings'),
    'loading' => trans('Loading institutional sign-in settings…'),
    'client_id' => trans('Client ID'),
    'client_secret' => trans('Client secret'),
    'google_authority' => trans('Google Workspace domain'),
    'microsoft_authority' => trans('Directory (tenant) ID'),
    'domains' => trans('Allowed email domains'),
    'domain_help' => trans(
        'Enter exact lowercase domains separated by commas. Include permitted subdomains '
        . 'explicitly.'
    ),
    'secret_help' => trans(
        'Leave blank to keep the saved secret. Enter it again when changing the client or '
        . 'institutional authority. Saved secrets are never displayed.'
    ),
    'provider_help' => trans('The student setting applies only while this provider is enabled.'),
    'enabled' => trans('Enable this sign-in provider'),
    'students' => trans('Also allow eligible students to use this provider'),
    'callback' => trans('Registered callback URL'),
    'reason' => trans('Reason for this change'),
    'review' => trans('Review settings'),
    'review_title' => trans('Review institutional sign-in settings'),
    'confirm' => trans('Confirm these settings'),
    'revise' => trans('Revise'),
    'remove' => trans('Remove saved connection'),
    'remove_review' => trans('Remove this connection and its saved secret'),
    'replace_secret' => trans('Replace the client secret'),
    'keep_secret' => trans('Keep the saved client secret'),
    'configured' => trans('A client secret is saved.'),
    'unconfigured' => trans('No client secret is saved.'),
    'yes' => trans('Yes'),
    'no' => trans('No'),
    'saved' => trans('Settings were accepted. Refresh to inspect current settings.'),
    'retry' => trans('Retry the same confirmation'),
    'uncertain' => trans(
        'The result could not be confirmed. Retry the same confirmation to check whether it was '
        . 'accepted.'
    ),
    'stale' => trans('This review can no longer be used. Refresh the current settings and review again.'),
    'denied' => trans(
        'Access to institutional sign-in settings is no longer available. Sign in again or '
        . 'contact your access administrator.'
    ),
    'failed' => trans('The settings could not be loaded or reviewed. Refresh and try again.'),
    'secret_cleared' => trans('Enter any new client secret again before another review.'),
];
