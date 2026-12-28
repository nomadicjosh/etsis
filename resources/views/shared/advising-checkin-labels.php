<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'receipt_check' => trans("Check saved check-in action"),
    'receipt_find' => trans("Find a saved check-in action"),
    'receipt_reference' => trans("Check-in reference"),
    'receipt_action' => trans("Check-in action"),
    'receipt_title' => trans("Original check-in action"),
    'receipt_loading' => trans("Checking the saved check-in action…"),
    'receipt_help' => trans("This is the original result. Later follow-up may have changed the current status."),
    'compare' => trans("Check current follow-up"),
    'current_title' => trans("Current follow-up"),
    'current_loaded' => trans("Current follow-up verified."),
    'current_failed' => trans("The current follow-up could not be checked. Try again from the original action."),
    'receipt_verified' => trans("Saved check-in action verified."),
    'receipt_missing' => trans("No saved check-in action was found for that reference."),
    'receipt_conflict' => trans(
        "The saved action does not match this submission, or the context changed. "
        . "Your original submission is still held."
    ),
    'receipt_failed' => trans("The saved check-in action could not be checked. Try checking again."),
    'receipt_actions' => [
        'record' => trans("Record check-in"),
        'respond' => trans("Student response"),
        'close' => trans("Close follow-up"),
        'cancel' => trans("Cancel follow-up"),
    ],
    'receipt_status' => [
        'open' => trans("Open"),
        'responded' => trans("Responded"),
        'closed' => trans("Closed"),
        'cancelled' => trans("Cancelled"),
    ],
    "context" => trans("STUDENT PROGRAM"),
    "back_programs" => trans("Back to programs"),
    "discarded" => trans("Local check-in draft discarded. Recorded actions stay saved."),
    "title" => trans(
        "Advising check-ins",
    ),
    "details" => trans(
        "Check-in details",
    ),
    "help" => trans(
        "Completed check-ins and follow-up for this program. Next steps and outcomes are visible to the"
        . " student. This does not change academic records or schedule an appointment.",
    ),
    "refresh" => trans(
        "Refresh check-ins",
    ),
    "finished" => trans(
        "Finished check-ins",
    ),
    "active" => trans(
        "Active check-ins",
    ),
    "older" => trans(
        "Older check-ins",
    ),
    "previous" => trans(
        "Previous check-ins",
    ),
    "retry_page" => trans("Retry check-in page"),
    "page_failed" => trans("This check-in page could not be loaded. The previous page is still available."),
    "page_loaded" => trans("Check-in page loaded."),
    "record" => trans(
        "Record a check-in",
    ),
    "retry" => trans(
        "Retry original request",
    ),
    "held" => trans(
        "Held on",
    ),
    "due" => trans(
        "Follow-up due (optional)",
    ),
    "next_step" => trans(
        "Next step visible to the student",
    ),
    "private_note" => trans(
        "Private advising note (optional)",
    ),
    "privacy" => trans(
        "Private notes are available to authorized advising staff only. Keep notes relevant to advising;"
        . " follow institutional privacy and retention rules. Original wording is retained. Cancel with a"
        . " reason to correct a check-in. Up to 20 active check-ins per program.",
    ),
    "save" => trans(
        "Save check-in",
    ),
    "recorded" => trans(
        "Check-in saved. The student can review the next step and respond.",
    ),
    "responded" => trans(
        "Your response was saved.",
    ),
    "resolved" => trans(
        "Follow-up outcome saved.",
    ),
    "status_open" => trans(
        "Awaiting student response",
    ),
    "status_responded" => trans(
        "Ready for advisor review",
    ),
    "status_closed" => trans(
        "Closed",
    ),
    "status_cancelled" => trans(
        "Cancelled",
    ),
    "checkin" => trans(
        "Check-in · {date}",
    ),
    "created" => trans(
        "Recorded {at}",
    ),
    'due_today' => trans('Follow-up is due today ({today}).'),
    'due_passed' => trans('The follow-up date has passed as of {today}. You can still respond.'),
    "due_at" => trans(
        "Follow-up due {date}",
    ),
    "step" => trans(
        "Next step",
    ),
    "note" => trans(
        "Private advising note",
    ),
    "response" => trans(
        "Student response",
    ),
    "outcome" => trans(
        "Outcome",
    ),
    "responded_at" => trans(
        "Responded {at}",
    ),
    "resolved_at" => trans(
        "Resolved {at}",
    ),
    "outcome_type" => trans(
        "Outcome type",
    ),
    "action_close" => trans(
        "Close follow-up",
    ),
    "action_cancel" => trans(
        "Cancel with a reason",
    ),
    "your_response" => trans(
        "Your response",
    ),
    "outcome_visible" => trans(
        "Outcome visible to the student",
    ),
    "respond" => trans(
        "Send response",
    ),
    "resolve" => trans(
        "Save follow-up outcome",
    ),
    "owner_changed" => trans(
        "The student account link changed. Cancel this earlier check-in before recording fresh follow-up.",
    ),
    "empty_finished" => trans(
        "No finished check-ins on this page.",
    ),
    "retention_removed" => trans(
        "Older advising records were removed under the institution's retention policy.",
    ),
    "empty_active" => trans(
        "No active check-ins on this page.",
    ),
    "loading" => trans(
        "Loading current advising check-ins…",
    ),
    "saving" => trans(
        "Saving the original advising check-in action…",
    ),
    "load_failed" => trans(
        "Check-ins could not be refreshed. Your previous page and unsent drafts are retained. Refresh"
        . " check-ins to try again.",
    ),
    "refresh_pending" => trans(
        "The action was saved, but current check-ins could not be loaded. Retry the original request to"
        . " recover its result and refresh the same check-in page.",
    ),
    "uncertain" => trans(
        "The result is uncertain. Your original request is locked. Retry it before changing this"
        . " workflow.",
    ),
    "changed" => trans(
        "This check-in changed or the action was refused. Your draft is retained. Refresh check-ins"
        . " before saving a new action.",
    ),
    "retained" => trans(
        "Current check-ins are loaded. Your unsent draft is retained. Review the original check-in and"
        . " action before saving again.",
    ),
    "denied" => trans(
        "Private advising check-in details have been cleared because access is unavailable.",
    ),
    "pending" => trans(
        "Recover the original check-in action before leaving or changing this workflow.",
    ),
    "leave" => trans(
        "Leave unfinished advising check-ins? Your unsent drafts will be discarded. Accepted actions stay"
        . " saved.",
    ),
    "unavailable" => trans(
        "The original check-in action is no longer available. Your unsent wording is retained separately;"
        . " it has not been applied to another action or check-in.",
    ),
    "unsent" => trans(
        "Unsent check-in wording",
    ),
    "discard" => trans(
        "Discard this draft",
    ),
    "discard_help" => trans(
        "Discard this local check-in draft? Accepted actions and recorded original wording stay saved.",
    ),
    "failed" => trans(
        "The check-in request could not be completed. Your unsent draft is retained. Try again.",
    ),
];
