<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    "title" => trans("Institutional financial aid"),
    "intro" => trans(
        "Review institutional grant offers and student decisions for this term account. " .
            "Offered or accepted aid does not reduce the balance until staff disburses it.",
    ),
    "funds" => trans("Institutional award types"),
    "fund_help" => trans(
        "Publish the institutional grant name, currency and liability mapping. " .
            "Earlier packages retain their original definition. " .
            "Federal aid and ISIR processing require separate setup.",
    ),
    "new_fund" => trans("Publish an award type"),
    "edit_fund" => trans("Revise award type"),
    "name" => trans("Award type name"),
    "currency" => trans("Currency"),
    "liability" => trans("Award liability account"),
    "load_liabilities" => trans("Load liability accounts"),
    "enrollment_required" => trans(
        "Require a current registration in the account term before disbursement",
    ),
    "enrollment_optional" => trans(
        "Enrollment verification is not required by this award type",
    ),
    "active" => trans("Available for new offers and disbursements"),
    "inactive" => trans("Unavailable for new offers and disbursements"),
    "no_funds" => trans("No published institutional award types yet."),
    "offer" => trans("Offer an aid package"),
    "offer_help" => trans(
        "Choose one to ten institutional grants in the account currency and explain the exact " .
            "student-facing terms. The student must accept the package before staff can disburse it. " .
            "Do not enter FAFSA, tax or ISIR information.",
    ),
    "package_title" => trans("Aid package title"),
    "terms" => trans("Terms shown to the student"),
    "deadline" => trans("Acceptance deadline (UTC)"),
    "available_on" => trans("Earliest disbursement date"),
    "load_funds" => trans("Load more award types"),
    "award" => trans("Institutional award"),
    "fund" => trans("Award type"),
    "amount" => trans("Award amount"),
    "add_award" => trans("Add an award"),
    "remove_award" => trans("Remove this award"),
    "invalid_amount" => trans(
        "Enter a positive award amount using the currency decimal places.",
    ),
    "view" => trans("View aid package"),
    "empty" => trans("No institutional aid packages for this account yet."),
    "total" => trans("Total offered aid"),
    "offered" => trans("Awaiting student decision"),
    "accepted" => trans("Accepted by the student; awaiting disbursement"),
    "declined" => trans("Declined by the student"),
    "cancelled" => trans("Offer withdrawn by staff"),
    "disbursed" => trans("Applied to the term account"),
    "returned" => trans("Returned to the award source"),
    "accept" => trans("Accept aid package"),
    "decline" => trans("Decline aid package"),
    "cancel" => trans("Withdraw this offer"),
    "disburse" => trans("Disburse accepted aid"),
    "return" => trans("Return disbursed aid"),
    "accept_help" => trans(
        "Accept these exact institutional grant amounts and terms. This does not initiate a loan or cash payment.",
    ),
    "decline_help" => trans(
        "Declining ends this offer. Ask the financial aid office if you need a revised package.",
    ),
    "cancel_help" => trans(
        "Withdraw the offered or accepted package with a recorded reason. Earlier student decisions remain in history.",
    ),
    "disburse_help" => trans(
        "Verify institutional eligibility, enrollment where required and actual funding. " .
            "The full package must fit the current term account balance; " .
            "pending online payments retain their collection budget.",
    ),
    "return_help" => trans(
        "Restore the disbursed amount to the original award liability and increase the term account balance. " .
            "This preserves the original journals and does not send cash to the student or funding source.",
    ),
    "eligible" => trans(
        "I verified institutional eligibility, award conditions and available funding",
    ),
    "reference" => trans("Funding verification reference"),
    "owner_decision" => trans(
        "I reviewed the amounts and terms and confirm this decision",
    ),
    "reason" => trans("Private staff reason"),
    "review" => trans("Review aid decision"),
    'publication_reference' => trans('Award publication reference'),
    'publication_find' => trans('Find award publication receipt'),
    'publication_check' => trans('Check recorded award publication'),
    'publication_title' => trans('Original award publication'),
    'publication_help' => trans('Keep the reference private. Verify it under Institutional award types.'),
    'publication_note' => trans('Later revisions may have changed the terms for new offers.'),
    'publication_missing' => trans('Check the publication reference and try again.'),
    'publication_revision' => trans('Publication version'),
    "receipt_reference" => trans("Aid decision reference"),
    "receipt_find" => trans("Find aid decision receipt"),
    "receipt_reading" => trans("Checking the recorded aid decision…"),
    "receipt_missing" => trans("This decision could not be verified. Check the account and reference or try again."),
    "receipt_check" => trans("Check recorded aid decision"),
    "receipt_title" => trans("Original aid decision"),
    "receipt_current" => trans("Current package status"),
    "receipt_help" => trans("Save this reference to verify your decision later from Institutional financial aid."),
    "receipt_note" => trans("This receipt shows the original decision. Check the package for its current status."),
    "receipt_offered" => trans("Package offered"),
    "receipt_accepted" => trans("Student accepted the offer"),
    "receipt_declined" => trans("Student declined the offer"),
    "receipt_cancelled" => trans("Staff withdrew the offer"),
    "receipt_disbursed" => trans("Aid applied to the term account"),
    "receipt_returned" => trans("Aid returned to the award source"),
    "reload_recorded" => trans("Reload recorded aid decision"),
    "recorded" => trans("The aid decision was recorded. Reload the current details to verify the result."),
    "refresh" => trans("Refresh aid details"),
    "confirm" => trans("Confirm reviewed aid decision"),
    "effects" => trans("Reviewed accounting effects"),
    "posted_on" => trans("Accounting date"),
    "balance_before" => trans("Account balance before"),
    "balance_after" => trans("Account balance after"),
    "disburse_effect" => trans(
        "Debit each retained award liability; credit student receivables for the same amount.",
    ),
    "return_effect" => trans(
        "Debit student receivables; credit each original award liability for the same amount.",
    ),
    "history" => trans("Aid package decisions"),
    "choose" => trans("Choose an award account or type"),
    "more" => trans("Load more"),
    "back" => trans("Back to financial aid"),
    "back_funds" => trans("Back to award types"),
    "back_account" => trans("Back to account"),
    "back_packages" => trans("Back to aid packages"),
    "back_record" => trans("Back to aid package"),
    "owner_loading" => trans("Reading institutional aid…"),
    "owner_loaded" => trans("Institutional aid loaded."),
    "owner_failed" => trans("The aid package could not be read. Retry the same request or go back."),
    "owner_retry" => trans("Retry aid read"),
    "owner_keep" => trans("Keep the last loaded aid view"),
    "owner_refresh" => trans("Refresh this aid view"),
    "owner_previous" => trans("Previous page"),
    "owner_limit" => trans("The page limit was reached. Return to an earlier page."),
    "owner_missing" => trans("That aid package is no longer on this page."),
    "owner_denied" => trans("Private workflow details have been cleared because access is unavailable."),
    "owner_posted" => trans("Applied to the term account on"),
    "owner_returned" => trans("Returned on"),
    "denied" => trans(
        "Aid access is unavailable. Sign in again or contact the institution.",
    ),
];
