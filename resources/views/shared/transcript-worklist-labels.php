<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

return [
    "queue_table" => trans_html("Transcript requests records"),
    "queue_request" => trans_html("Request"),
    "queue_delivery" => trans_html("Delivery"),
    "queue_requested" => trans_html("Requested"),
    "queue_actions" => trans_html("Actions"),
    "queue_privacy" => trans_html("transcript request {reference}"),
    "queue_open" => trans_html("Open Record {reference}"),
    "delivered" => trans_html("Delivered"),
    "cancelled" => trans_html("Cancelled"),
    "delivery_pickup" => trans_html("Pickup"),
    "delivery_electronic" => trans_html("Electronic"),
    "delivery_mail" => trans_html("Mail"),
    "queue_empty" => trans_html("No transcript requests match the submitted filters."),
    "queue_count" => trans_html("{count} requests · Page {page}"),
    "queue_filters" => trans_html("{scope} · {status} · Submitted search: {search}"),
    "queue_no_search" => trans_html("No search text"),
    "queue_loading" => trans_html("Reading transcript requests…"),
    "queue_retry" => trans_html("Retry transcript page"),
    "queue_refresh" => trans_html("Refresh transcript page"),
    "queue_previous" => trans_html("Previous transcript page"),
    "queue_next" => trans_html("Next transcript page"),
    "queue_first" => trans_html("Find current transcript requests"),
    "queue_limit" => trans_html("Fifty pages reached. Submit narrower filters to continue."),
    "queue_moved" => trans_html(
        "The selected request is no longer on this page. Its status or assignment may have changed."
    ),
    "queue_failed" => trans_html("Transcript requests could not be read. Retry the submitted page."),
    "queue_retained" => trans_html(
        "The accepted page remains displayed. Retry the exact requested transcript page."
    ),
    "queue_denied" => trans_html(
        "Private transcript results and filters have been cleared. Reopen after access is restored."
    ),
    "queue_search_error" => trans_html("Search with up to eighty characters and no control characters."),
    "denied" => trans_html(
        "Transcript assignment access changed. Reopen the request after your office access is restored."
    ),
    "title" => trans_html("Work assignment"),
    "help" => trans_html(
        "Route this request to an eligible colleague. Assignment grants no access "
        . "and does not prepare or deliver a transcript."
    ),
    "scope" => trans_html("Assigned work"),
    "status" => trans_html("Request status"),
    "all" => trans_html("All"),
    "mine" => trans_html("My work"),
    "unassigned" => trans_html("Unassigned"),
    "active" => trans_html("Active requests"),
    "pending" => trans_html("Pending"),
    "ready" => trans_html("Prepared"),
    "finished" => trans_html("Finished requests"),
    "held" => trans_html("Transcript holds"),
    "held_all" => trans_html("All requests"),
    "held_only" => trans_html("On hold only"),
    "on_hold_hold" => trans_html("On hold: student hold"),
    "on_hold_balance" => trans_html("On hold: balance due"),
    "assigned" => trans_html("Assigned to"),
    "current" => trans_html("Current assignment"),
    "loading" => trans_html("Loading transcript assignment…"),
    "reload" => trans_html("Reload assignment"),
    "closed" => trans_html("Finished requests retain their assignment; they cannot be reassigned."),
    "selected" => trans_html("Assignment to save"),
    "claim" => trans_html("Assign to me"),
    "clear" => trans_html("Clear assignment"),
    "you" => trans_html("You"),
    "search" => trans_html("Search eligible colleagues"),
    "find" => trans_html("Search colleagues"),
    "searching" => trans_html("Searching eligible colleagues…"),
    "search_required" => trans_html("Enter at least two characters to find eligible colleagues."),
    "choose" => trans_html("Choose a colleague; save the assignment when ready."),
    "empty" => trans_html("No eligible colleagues match this search."),
    "previous" => trans_html("Previous colleagues"),
    "more" => trans_html("More colleagues"),
    "save" => trans_html("Save assignment"),
    "saving" => trans_html("Saving assignment…"),
    "saved" => trans_html("Transcript assignment saved."),
    "changed" => trans_html(
        "The request or assignment changed. Reload the assignment before saving; your selection is retained.",
    ),
    "uncertain" => trans_html(
        "The save result is uncertain. Reload the current assignment before saving again; your selection is retained."
    ),
    "failed" => trans_html("The assignment is unavailable. Reload it or reopen the request to try again."),
];
