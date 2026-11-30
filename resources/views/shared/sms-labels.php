<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

// Plain strings: shared JavaScript controls use textContent, never HTML interpolation.
return [
    'delivery_service_result' => trans('Delivery-service result: {status}'),
    'delivery_evidence_label' => trans('Delivery-service receipt or institutional case reference'),
    'delivery_evidence_help' => trans(
        'A confirmed send needs a delivery-service receipt or institutional evidence reference. '
        . 'Record a short reason and reference; keep message text, addresses, credentials and raw provider '
        . 'responses out of these notes. Closing the review leaves an already claimed send free to finish. '
        . 'These actions never send or retry a message.'
    ),
    'delivery_channel_blocked' => trans(
        'Sending stopped before a new send could be claimed. Check current permissions, recipient accounts, '
        . 'verified mobile consent where applicable and institutional delivery settings before reviewing '
        . 'the remaining queue.'
    ),
    'delivery_settings_blocked' => trans(
        'Delivery stopped. Review access, recipients and institutional delivery settings.'
    ),
    'sms_title' => trans('Text messages'),
    'sms_refresh_receipts' => trans('Refresh text delivery receipts'),
    'sms_queued_consent' => trans(
        'Queued texts keep their original mobile consent. If that consent changes or expires, '
        . 'prepare and review a fresh message; an old queue cannot switch to a new number or consent.'
    ),
    'sms_help' => trans(
        'Choose whether your institution may send you operational text messages. This setting does not '
        . 'change your profile phone number.'
    ),
    'sms_on' => trans('Verified mobile consent is active.'),
    'sms_off' => trans('Text messages are off or mobile verification needs renewal.'),
    'sms_unavailable' => trans(
        'Your institution has not enabled text messaging. You can still stop an earlier consent.'
    ),
    'sms_owner_only' => trans('Only this person can verify a number and opt in. Staff may stop delivery.'),
    'sms_phone' => trans('Your mobile number'),
    'sms_format' => trans('Include the international prefix and omit spaces, for example +15555550123.'),
    'sms_request_ack' => trans(
        'I control this number and request one verification text. Message and data rates may apply.'
    ),
    'sms_request' => trans('Send verification code'),
    'sms_code' => trans('Verification code'),
    'sms_consent' => trans(
        'I agree to receive operational text messages from my institution. Frequency varies. Message '
        . 'and data rates may apply. Reply STOP to opt out. Consent is optional.'
    ),
    'sms_confirm' => trans('Verify and opt in'),
    'sms_stop' => trans('Stop text messages'),
    'sms_refresh' => trans('Refresh text settings'),
    'sms_more' => trans('Use another number or request a new code'),
    'sms_loading' => trans('Loading mobile consent…'),
    'sms_saving' => trans('Updating mobile consent…'),
    'sms_saved' => trans('Mobile consent updated.'),
    'sms_requested' => trans('Enter the code sent to your mobile number. Verification alone does not opt you in.'),
    'sms_code_failed' => trans('The code was not approved. Check the code and try again before it expires.'),
    'sms_changed' => trans('Mobile consent changed. Refresh before continuing.'),
    'sms_failed' => trans(
        'This action could not be completed. Check the number, code and consent choices; requests also '
        . 'have a short cooldown and an hourly limit.'
    ),
    'sms_uncertain' => trans(
        'The provider outcome is uncertain. No text will be resent automatically and consent is not '
        . 'active. Wait at least a minute before deliberately requesting another code.'
    ),
    'sms_provider_stop' => trans(
        'Your previous number was opted out with the provider. Reply START in that conversation to '
        . 'lift its block, then verify and opt in here again. START alone does not enable this account.'
    ),
    'sms_expiry' => trans(
        'Mobile verification must be renewed every {days} days. A new number or changed messaging '
        . 'policy requires fresh verification and consent.'
    ),
    'sms_settings' => trans('Text messaging settings'),
    'sms_refresh_settings' => trans('Refresh text messaging settings'),
    'sms_method' => trans('Delivery method'),
    'sms_email' => trans('Email'),
    'sms_channel' => trans('Text message (SMS)'),
    'sms_audience_help' => trans(
        'Select up to 25 people with current verified mobile consent. You will review the complete '
        . 'text, including institution and opt-out wording. Queueing does not send.'
    ),
    'sms_receipt_queued' => trans('Awaiting provider acceptance'),
    'sms_receipt_accepted' => trans('Accepted by text provider'),
    'sms_receipt_sending' => trans('Sending through text provider'),
    'sms_receipt_sent' => trans('Sent by text provider'),
    'sms_receipt_delivered' => trans('Provider reports delivered'),
    'sms_receipt_failed' => trans('Provider reports failed'),
    'sms_receipt_undelivered' => trans('Provider reports undelivered'),
    'sms_receipt_canceled' => trans('Provider reports cancelled'),
    'sms_receipt_needs_review' => trans('Conflicting provider receipts need review'),
    'sms_back' => trans('Back to Communications'),
    'sms_settings_help' => trans(
        'Configure Twilio Verify for mobile ownership and a Messaging Service for operational texts. '
        . 'Saving settings sends no messages. Real provider and institutional qualification are required '
        . 'before use.'
    ),
    'sms_enabled' => trans('Enable institutional text messaging'),
    'sms_services' => trans('Twilio services'),
    'sms_safeguards' => trans('Recipient safeguards'),
    'sms_account_sid' => trans('Account SID'),
    'sms_verify_sid' => trans('Verify Service SID'),
    'sms_messaging_sid' => trans('Messaging Service SID'),
    'sms_auth_token' => trans('Authentication token'),
    'sms_token_help' => trans(
        'Enter a token for initial setup or replacement. Leave blank to keep the saved token. Saved '
        . 'tokens are never displayed.'
    ),
    'sms_sender_label' => trans('Institution name in texts'),
    'sms_prefixes' => trans('Allowed dialing prefixes'),
    'sms_prefixes_help' => trans(
        'Comma-separated international prefixes, for example +1, +44. New verification requests are '
        . 'limited to these destinations.'
    ),
    'sms_consent_days' => trans('Re-verify mobile ownership after this many days'),
    'sms_inbound_url' => trans('Advanced Opt-Out incoming-message webhook'),
    'sms_webhook_help' => trans(
        'In the Messaging Service, enable Advanced Opt-Out and use this HTTPS POST URL for incoming '
        . 'messages. STOP suppresses current consent; START alone never opts an account in.'
    ),
    'sms_qualified' => trans(
        'I configured and tested the Verify service, Messaging Service sender, dialing prefixes and '
        . 'Advanced Opt-Out callback for this institution.'
    ),
    'sms_review_settings' => trans('Review text settings'),
    'sms_confirm_settings' => trans('Confirm text settings'),
    'sms_back_settings' => trans('Back to settings'),
    'sms_settings_changed' => trans('Settings changed. Review them again before confirming.'),
    'sms_settings_failed' => trans(
        'Text settings could not be saved. Check service identifiers, the token, dialing prefixes and '
        . 'qualification.'
    ),
    'sms_settings_saved' => trans('Text messaging settings saved.'),
    'sms_maximum' => trans(
        'The complete text, including institution and opt-out wording, has a limit of 160 text units '
        . 'and may use up to three SMS segments. The subject is a staff-only label.'
    ),
    'sms_preview' => trans('Complete text sent to recipients'),
    'sms_content_privacy' => trans(
        'Use a brief operational notice and direct recipients to their campus account for details. '
        . 'Keep grades, balances, personal identifiers and private case information out of text messages.'
    ),
    'sms_units' => trans('{used} of {maximum} text units'),
    'sms_over_limit' => trans('Shorten the complete text before saving.'),
    'sms_policy_failed' => trans(
        'Text messaging is unavailable or its policy changed. Refresh the editor after institutional '
        . 'setup is reviewed.'
    ),
];
