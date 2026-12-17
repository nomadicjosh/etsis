<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'receipt_reference' => trans('Payment plan reference'),
    'receipt_title' => trans('Payment plan receipt'),
    'receipt_help' => trans('Save this reference to check the receipt later from Payment plan on the term bill.'),
    'receipt_check' => trans('Check saved payment plan receipt'),
    'receipt_find' => trans('Find payment plan receipt'),
    'receipt_reading' => trans('Checking the payment plan reference…'),
    'receipt_missing' => trans('The payment plan receipt could not be confirmed. Check the reference or try again.'),
    'receipt_submitted' => trans('Request submission confirmed'),
    'receipt_declined' => trans('Request decline confirmed'),
    'receipt_active' => trans('Arrangement recorded'),
    'receipt_cancelled' => trans('Cancellation recorded'),
    'receipt_history' => trans('This receipt shows the original action.'),
    'receipt_compare' => trans('Check current payment plan'),
    'receipt_current' => trans('Current payment plan'),
    'receipt_same_request' => trans('Original request status'),
    'receipt_latest_request' => trans('Latest request is a separate submission'),
    'receipt_no_request' => trans('No current request is recorded.'),
    'receipt_back' => trans('Back to payment plan'),
    'setting_receipt_find' => trans('Find a payment plan publication'),
    'setting_receipt_help' => trans('Save this reference to check the publication later from the template list or schedule.'),
    'setting_receipt_original' => trans('Original payment plan publication'),
    'setting_receipt_current' => trans('Current payment plan settings'),

    'refresh' => trans('Refresh payment plan details'),
    'retry_read' => trans('Retry payment plan details'),
    'unavailable' => trans('Payment plan details could not be read. Keep your draft and retry.'),
    "title" => trans("Payment plan"),
    "templates" => trans("Payment plan templates"),
    "new" => trans("Create payment plan template"),
    "edit" => trans("Edit payment plan template"),
    "name" => trans("Plan name"),
    "currency" => trans("Currency"),
    "reason" => trans("Reason for this payment plan decision"),
    "periods" => trans("Installment schedule"),
    "period" => trans("Installment"),
    "due_day" => trans("Due day from term start"),
    "percent" => trans("Installment percentage"),
    "add" => trans("Add installment"),
    "remove" => trans("Remove installment"),
    "due_on" => trans("Due date"),
    "amount" => trans("Installment amount"),
    "help" => trans(
        "Set one to twelve ascending due days from term start. Percentages must total exactly 100 "
         . "percent. The last installment receives any rounding remainder.",
    ),
    "calculation" => trans(
        "Plans arrange payment of existing invoices. They do not change charges, collect money, or "
         . "alter the original invoice due date.",
    ),
    "coverage" => trans(
        "Account activity covers other charges first, then the earliest installments. Coverage "
         . "includes payments and charge reductions; it is not a receipt or a separate allocation of "
         . "cash.",
    ),
    "pay_help" => trans(
        "To pay an installment, return to Student accounts and enter its outstanding amount through Pay bill.",
    ),
    "cancelled_help" => trans(
        "This installment schedule has ended. Review the term bill and use Pay bill in Student accounts for any"
        . " outstanding balance."
    ),
    "no_installments_help" => trans(
        "To make a payment on an outstanding balance, use Pay bill in Student accounts."
    ),
    "back_bill" => trans("Back to term bill"),
    "back" => trans("Back"),
    "more" => trans("Next page"),
    "previous_page" => trans("Previous page"),
    "review" => trans("Review payment plan decision"),
    "confirm" => trans("Confirm payment plan decision"),
    "review_title" => trans("Review before confirming"),
    "saved" => trans("Payment plan decision recorded."),
    "saving" => trans("Saving the original payment plan instruction…"),
    "uncertain" => trans(
        "The result is uncertain. Your original instruction is locked. Retry it to check or complete the same action.",
    ),
    "retry_decision" => trans("Retry original payment plan decision"),
    "retry_request" => trans("Retry original payment plan request"),
    "changed" => trans("The payment plan context changed. Review the retained draft again before confirming."),
    "request_changed" => trans(
        "The request could not be accepted. Go back to reload the current payment plan before sending another request.",
    ),
    "denied" => trans(
        "Payment plan information is unavailable with your current access.",
    ),
    "empty" => trans("No payment plan has been activated."),
    "empty_templates" => trans("No payment plan templates on this page."),
    "assign" => trans("Set schedule payment plan default"),
    "select" => trans("Payment plan template"),
    "none" => trans("No default payment plan"),
    "selection" => trans("Template source"),
    "default" => trans("Use schedule default"),
    "retained" => trans("Use the retained plan template"),
    "template" => trans("Choose another template"),
    "activate" => trans("Arrange installments"),
    "adjust" => trans("Adjust or recalculate installments"),
    "cancel" => trans("Cancel payment plan"),
    "cancel_help" => trans(
        "Canceling this arrangement leaves invoices and the account balance unchanged.",
    ),
    "load" => trans("Load current eligible charges"),
    "loading" => trans("Loading the current arrangement…"),
    "scheduled" => trans("Accepted scheduled amount"),
    "cancelled_scheduled" => trans("Scheduled amount before cancellation"),
    "remaining" => trans("Current outstanding eligible balance"),
    "covered" => trans("Covered by account activity"),
    "outstanding" => trans("Outstanding"),
    "active" => trans("Active"),
    "cancelled" => trans("Cancelled"),
    "satisfied" => trans("Covered in full"),
    "due" => trans("Due today"),
    "overdue" => trans("Overdue"),
    "upcoming" => trans("Upcoming"),
    "outside" => trans(
        "Additional eligible charges need a reviewed recalculation.",
    ),
    "unscheduled" => trans(
        "Account activity has increased the balance beyond this schedule. Review a recalculation.",
    ),
    "open_invoice" => trans("Open original invoice"),
    "back_plan" => trans("Back to payment plan"),
    "invoice_sources" => trans("Charges included in the payment plan"),
    "cancelled_invoice_sources" => trans("Charges in the cancelled plan"),
    "invoice_source_help" => trans(
        "These are amounts included in the plan. The original invoice may show different amounts and due dates.",
    ),
    "invoice_source_missing" => trans("That invoice is no longer listed as a source in this payment plan."),
    "status" => trans("Status"),
    "request" => trans("Request a payment plan"),
    "request_title" => trans("Your payment plan request"),
    "request_help" => trans(
        "Submit your preferred number of installments and first payment date. Staff must review and "
         . "accept an arrangement before it becomes active.",
    ),
    "count" => trans("Preferred number of installments"),
    "first" => trans("Preferred first payment date"),
    "note" => trans("Note for the finance team"),
    "submit" => trans("Send payment plan request"),
    "submitted" => trans("Your request has been sent for staff review."),
    "pending" => trans("Awaiting staff review"),
    "accepted" => trans("Accepted"),
    "declined" => trans("Declined"),
    "requests" => trans("Payment plan requests"),
    "empty_requests" => trans("No pending payment plan requests on this page."),
    "view" => trans("View payment plan"),
    "accept_request" => trans("Review an arrangement for this request"),
    "decline_request" => trans("Decline payment plan request"),
    "shared_reason" => trans("Explanation for the student"),
    "request_warning" => trans(
        "Review the student’s preferences below. Accepting this arrangement will also accept the pending request.",
    ),
    "no_account" => trans(
        "Issue a nonzero invoice before arranging a payment plan.",
    ),
    "term_fee" => trans("Invoiced term fees"),
    "term_tuition" => trans("Invoiced term tuition"),
    "section_fee" => trans("Invoiced section fees"),
    "credit_fee" => trans("Invoiced per-credit fees"),
];
