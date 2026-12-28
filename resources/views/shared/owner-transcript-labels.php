<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'older' => trans('Older transcript requests'),
    'newer' => trans('Newer transcript requests'),
    'history_retry' => trans('Retry loading transcript requests'),
    'history_failed' => trans('This page could not be loaded. Your current page and delivery choices are unchanged.'),
    'history_loading' => trans('Loading transcript requests…'),
    'history_loaded' => trans('Transcript requests loaded. Open a reference to check its current status.'),
    'history_empty' => trans('There are no requests on this page.'),
    'check_request' => trans('Check saved transcript request'),
    'checking' => trans('Checking the original request without submitting again…'),
    'missing' => trans('We could not verify this request. Check again or retry the original request.'),
    'reference' => trans('Transcript request reference'),
    'reference_help' => trans('Keep this reference to check the request after closing this page.'),
    'find' => trans('Find a transcript request'),
    'open' => trans('View request status'),
    'open_fee' => trans('View fee assessment for this request'),
    'fee_unverified' => trans('The fee assessment could not be verified. Contact the registrar for fee details.'),
    'invalid' => trans('Enter the 26 characters of your request reference.'),
    'request' => trans('Request official transcript'),
    'cancelling' => trans('Checking whether the transcript request was cancelled…'),
    'cancel_help' => trans('Cancelling stops this pending request. It does not refund a fee.'),
    'still_pending' => trans('This request is still pending. Check its status before cancelling again.'),
    'cancel' => trans('Cancel request'),
    'cancel_review' => trans('Review transcript cancellation'),
    'cancel_confirm' => trans('Confirm cancellation'),
    'cancel_keep' => trans('Keep request'),
    'refresh' => trans('Refresh transcript requests'),
    'cancel_retry' => trans('Check cancellation status'),
    'saving' => trans('Checking and saving your transcript request…'),
    'failed' => trans('Transcript requests are unavailable. Your delivery choices are retained.'),
    'on_hold' => trans('On hold'),
    'on_hold_title' => trans('This official transcript is on hold.'),
    'on_hold_office' => trans('Contact {office} to resolve a hold on your record.'),
    'on_hold_contact' => trans('Contact the registrar to resolve a hold on your record.'),
    'on_hold_balance' => trans('Pay the balance due on your student account, or contact the registrar.'),
    'on_hold_help' => trans(
        'Your request is kept. Once the hold is resolved, the registrar continues it; resolving a hold does not '
        . 'send the transcript automatically.'
    ),
    'delivery' => trans('How should we deliver it?'),
    'delivery_pickup' => trans('Pick up in a sealed envelope from the registrar'),
    'delivery_mail' => trans('Mail it to an address'),
    'delivery_help' => trans(
        'The registrar prints your transcript on official paper and seals it. Electronic delivery is not offered.'
    ),
    'address' => trans('Mailing address'),
    'address_help' => trans(
        'Enter the address exactly as it should appear on the envelope. Only you and the registrar can see it.'
    ),
    'address_name' => trans('Recipient name'),
    'address_organization' => trans('Organization or office (optional)'),
    'address_line1' => trans('Street address'),
    'address_line2' => trans('Address line 2 (optional)'),
    'address_city' => trans('City or town'),
    'address_region' => trans('State, province or region (optional)'),
    'address_postal_code' => trans('Postal code (optional)'),
    'address_country' => trans('Country'),
    'list_pickup' => trans('Sealed pickup'),
    'list_mail' => trans('Mail'),
    'list_electronic' => trans('Electronic'),
    'refresh_required' => trans('Refresh transcript requests before trying again. Your delivery choices are retained.'),
];
