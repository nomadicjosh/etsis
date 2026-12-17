<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'receipt_reference' => trans('Refund decision reference'),
    'receipt_help' => trans('Save this reference. To check later, open Withdrawal credits on the term bill.'),
    'receipt_title' => trans('Refund decision receipt'),
    'receipt_find' => trans('Find refund decision receipt'),
    'receipt_check' => trans('Check saved refund decision'),
    'receipt_reading' => trans('Checking the recorded refund decision…'),
    'receipt_missing' => trans('The refund decision could not be confirmed. Check the reference or try again later.'),
    'receipt_history' => trans('This decision concerns account credit. Any payment refund is recorded separately.'),
    'receipt_back' => trans('Back to refund credit'),
    'receipt_date' => trans('Recorded on'),
    'setting_receipt_find' => trans('Find a refund policy publication'),
    'setting_receipt_check' => trans('Check saved refund policy publication'),
    'setting_receipt_help' => trans(
        'Save this reference to check the publication later from the policy list or assignment.'
    ),
    'setting_receipt_original' => trans('Original refund policy publication'),
    'setting_receipt_current' => trans('Current refund policy settings'),
    "open_bill" => trans("Open term bill"),
    "open_invoice" => trans("Open original invoice"),
    "back_credit_detail" => trans("Back to withdrawal credit details"),
    "back_bill" => trans("Back to term bill"),
    "back_credits" => trans("Back to withdrawal credits"),
    'queue_loading' => trans('Checking withdrawal credits…'),
    'queue_ready' => trans('Page {page} · {count} withdrawal credits'),
    'queue_failed' => trans('This page of withdrawal credits could not be read. Try again.'),
    'queue_retry' => trans('Retry withdrawal credits'),
    'previous' => trans('Previous page'),
    "owner_case_missing" => trans("That withdrawal credit is no longer on this page."),
    'owner_calculation' => trans(
        'The policy percentage applies to the eligible part of each invoice charge. Earlier credits can reduce '
        . 'the proposal. The amount left after credits and other pending proposals limits each new credit.'
    ),
    'owner_invoiced' => trans('Original invoice charge'),
    'owner_eligible' => trans('Eligible amount for this withdrawal'),
    'owner_policy_amount' => trans('Amount at the policy rate'),
    'owner_offset' => trans('Earlier credit counted toward this amount'),
    'owner_available' => trans('Available when this proposal was calculated'),
    "owner_line_proposed" => trans("Proposed for this charge"),
    "owner_line_approved" => trans("Approved for this charge"),
    "back_credit" => trans("Back to refund credit"),
    "title" => trans("Tuition refund credits"),
    "intro" => trans(
        "Review policy-calculated account credits from accepted withdrawals. Approval reduces "
         . "original charges; cash refunds are separate.",
    ),
    "policies" => trans("Refund policies"),
    "new" => trans("Create refund policy"),
    "edit" => trans("Edit refund policy"),
    "name" => trans("Policy name"),
    "reason" => trans("Reason for this refund decision"),
    "periods" => trans("Refund periods"),
    "period" => trans("Period"),
    "through_day" => trans("Through day from term start (inclusive)"),
    "basis_points" => trans("Credit percentage"),
    "add" => trans("Add period"),
    "remove" => trans("Remove period"),
    "help" => trans(
        "Use ascending inclusive day offsets from term start and nonincreasing percentages. Day "
         . "0 is the term start. After the last period, no credit is due.",
    ),
    "calculation" => trans(
        "Tuition and selected flat term fees use actual invoiced amounts, prorated by the withdrawn "
         . "course’s original academic credits at each invoice. No academic credits means no prorated "
         . "credit. Selected course fees use their actual original amounts. Existing credits and "
         . "pending proposals cap the remaining charge. Cash refunds remain separate.",
    ),
    "term_tuition" => trans("Invoiced term tuition"),
    "section_fee" => trans("Invoiced section fees"),
    "credit_fee" => trans("Invoiced per-credit fees"),
    "term_fee" => trans("Invoiced flat term fees (prorated by original credits)"),
    "assignment" => trans("Refund policy assignment"),
    "schedule_default" => trans("Set schedule refund default"),
    "account_override" => trans("Set account refund override"),
    "mode" => trans("How to handle refunds"),
    "policy" => trans("Use selected refund policy"),
    "manual" => trans("Manual adjustment only"),
    "inherit" => trans("Use schedule default"),
    "select_policy" => trans("Refund policy"),
    "review" => trans("Review refund decision"),
    "refresh" => trans("Refresh refund details"),
    "confirm" => trans("Confirm refund decision"),
    "review_title" => trans("Review before confirming"),
    "back" => trans("Back"),
    "more" => trans("Next page"),
    "empty" => trans("No refund credits on this page."),
    "saved" => trans("Refund decision recorded."),
    "denied" => trans(
        "Refund information is unavailable with your current access.",
    ),
    "view" => trans("View refund credit"),
    "view_bill" => trans("Withdrawal credits"),
    "status" => trans("Status"),
    "pending" => trans("Awaiting finance review"),
    "approved" => trans("Credit approved"),
    "declined" => trans("Credit declined"),
    "not_due" => trans("No invoiced credit due"),
    "effective" => trans("Withdrawal effective date"),
    "anchor" => trans("Retained term start"),
    "proposed" => trans("Proposed account credit"),
    "actual" => trans("Approved account credit"),
    "amount" => trans("Amount to credit"),
    "approve" => trans("Review credit approval"),
    "decline" => trans("Review decline"),
    "pending_notice" => trans(
        "A withdrawal may propose a refund credit under the institution’s invoice policy. It "
         . "remains pending until finance approves it and does not issue cash.",
    ),
    "no_reprice" => trans(
        "This proposal retains its original policy and invoice amounts. Later policy changes do not reprice it.",
    ),
];
