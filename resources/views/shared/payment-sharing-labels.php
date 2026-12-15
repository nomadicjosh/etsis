<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'method' => trans('Payment method'),
    'method_choose' => trans('Choose a payment method'),
    'method_card' => trans('Credit or debit card'),
    'method_ach' => trans('ACH bank debit'),
    'method_help' => trans('Choose one of the methods offered for this term account.'),
    'card_help' => trans(
        'Your card is authorized first. The server verifies the remaining account balance before capture.',
    ),
    'bank_reserved' => trans('Bank checkout reserved · No money recorded'),
    'bank_cancelled' => trans('Bank checkout ended or debit failed · No money recorded'),
    'processing' => trans('Bank payment processing · No money recorded'),
    'returned' => trans('Bank payment returned · Original receipt reversed'),
    'return_pending' => trans('Bank return verified · Awaiting reversal posting'),
    'return_review' => trans('Bank-return reconciliation required'),
    'bank_help' => trans(
        'Bank payments can take several business days. Pending debits reserve this amount until verified. '
        . 'A bank return preserves and reverses the original payment.'
    ),
    'payment_wait_help' => trans(
        'A payment is being verified. Check Payment activity before starting another payment.'
    ),
    "resume" => trans("Resume original checkout"),
    "resume_help" => trans("Continue the original payment with its retained amount and receipt choices."),
    "share" => trans("Share a payment link"),
    "refresh_receipt" => trans("Refresh receipt details"),
    'check_resend' => trans('Check receipt resend status'),
    'resend_unverified' => trans('Could not verify this resend. Check again or retry the original request.'),
    "retry_activity" => trans("Retry current payment activity"),
    "resend_recorded" => trans(
        "The resend was recorded. Retry reading current activity without requesting another resend.",
    ),
    "refresh_link" => trans("Refresh payment link details"),
    "link_title" => trans("Payer link for this term account"),
    "scope" => trans(
        "This link covers only this term account, including after the term ends. Anyone holding it "
            . "can see its term, currency and amount due and can start a payment. It does not open a "
            . "student statement or academic record.",
    ),
    "consent" => trans(
        "I agree to share this limited term-account billing access.",
    ),
    "link" => trans("Reusable payment link"),
    "copy" => trans("Copy payment link"),
    "copied" => trans("Payment link copied."),
    "copy_help" => trans(
        "Select and copy the link if your browser cannot use the clipboard.",
    ),
    "create" => trans("Create payer link"),
    "regenerate" => trans("Regenerate payer link"),
    "revoke" => trans("Revoke payer link"),
    "review_link" => trans("Review link change"),
    "confirm_link" => trans("Confirm link change"),
    "rotation" => trans(
        "Regeneration invalidates the previous link. Earlier checkouts still complete payment verification.",
    ),
    "active" => trans("Active"),
    "revoked" => trans("Revoked"),
    "none" => trans("No payer link"),
    "back" => trans("Back to account"),
    "review_title" => trans("Review before confirming"),
    "link_saved" => trans("Payer link updated."),
    "public_title" => trans("Pay a term account"),
    "public_intro" => trans(
        "Use the payment link shared with you to contribute toward one term account.",
    ),
    "open_link" => trans(
        "Open the original payment link shared with you to begin.",
    ),
    "loading" => trans("Loading payment information…"),
    "unavailable" => trans(
        "Payment information is unavailable. Open the shared link again or contact student accounts.",
    ),
    "due" => trans("Current amount due"),
    "available" => trans("Available to pay now"),
    "zero" => trans(
        "There is no outstanding amount available to pay on this account.",
    ),
    "disabled" => trans(
        "Online payment setup is unavailable. Contact student accounts for payment options.",
    ),
    "amount" => trans("Payment amount"),
    "amount_error" => trans(
        "Enter a positive amount within the displayed balance and currency precision.",
    ),
    "email_student" => trans("Email a receipt to the student"),
    "email_payer" => trans("Email a receipt to the payer"),
    "payer_email" => trans("Payer receipt email"),
    "email_help" => trans(
        "Receipt choices apply to this payment. Email receipts are queued after the payment is verified and recorded.",
    ),
    "review_payment" => trans("Review payment"),
    "continue" => trans("Continue to secure checkout"),
    "provider_help" => trans(
        'Payment details are entered on the secure provider page. Bank payments can take several business days; '
        . 'the SIS records a payment only after server verification.',
    ),
    "refresh" => trans("Refresh payment status"),
    "verify" => trans("Request payment verification"),
    "verification_queued" => trans(
        "Payment verification is queued on the server.",
    ),
    "next_payment" => trans("Start another payment"),
    "checkout_returned" => trans(
        "Returning from checkout does not confirm payment. The status below comes from server verification.",
    ),
    "open" => trans("Checkout open"),
    "reserved" => trans("Capture reserved"),
    "received" => trans("Funds received; recording pending"),
    "paid" => trans("Payment recorded"),
    "cancelled" => trans("Authorization cancelled"),
    "expired" => trans("Checkout expired"),
    "review" => trans("Provider reconciliation required"),
    "authorized" => trans("Requested amount"),
    "received_amount" => trans("Amount received"),
    "access_ended" => trans(
        "This link no longer permits new access. You can still check this browser’s earlier payment attempt.",
    ),
    "receipts" => trans("Receipt emails"),
    "student" => trans("Student receipt"),
    "payer" => trans("Payer receipt"),
    "queued" => trans("Queued for email"),
    "sending" => trans("Email processing"),
    "sent" => trans("Accepted by mail transport"),
    "uncertain" => trans("Delivery outcome needs review"),
    "failed" => trans("Receipt needs staff review"),
    "resend" => trans("Review receipt resend"),
    "resend_reason" => trans("Reason for resending this receipt"),
    "resend_warning" => trans(
        "An earlier email may already have arrived. Confirming a resend can create another copy.",
    ),
    "review_resend" => trans("Review receipt resend"),
    "confirm_resend" => trans("Confirm receipt resend"),
    "resend_queued" => trans("Receipt resend queued."),
    "origin_owner" => trans("Student checkout"),
    "origin_payer" => trans("Shared payer link"),
    "requested_receipts" => trans("Requested receipt emails"),
    "no_receipts" => trans("No receipt email selected"),
    "receipt_student" => trans("Student"),
    "receipt_payer" => trans("Payer"),
    "payment_title" => trans("Review your account payment"),
    "private_notice" => trans(
        "This page provides limited payment access. It does not create a student sign-in account.",
    ),
    "js_required" => trans(
        "JavaScript is required to open a shared payment link and use secure checkout.",
    ),
];
