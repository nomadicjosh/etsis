<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'reference' => trans('Follow-up reference'),
    'read_thread' => trans('Read this follow-up'),
    'retry_thread' => trans('The follow-up could not be loaded. Try reading it again.'),
    'find_receipts' => trans('Find follow-up receipts'),
    'current_follow_up_status' => trans('Current follow-up status'),
    'check_receipt' => trans('Check saved follow-up'),
    'checking' => trans('Checking the recorded follow-up…'),
    'no_receipt' => trans('No matching receipt was confirmed. Check the reference or try again later.'),
    'sent' => trans('Request sent'),
    'receipt_help' => trans('Save the reference to check your original action after leaving this page.'),
    "title" => trans("Application correction requests"),
    "help" => trans(
        "Choose a topic and describe what needs attention. Sending a request does not "
        . "change your application or guarantee approval.",
    ),
    "staff_help" => trans(
        "Review the applicant’s request. Use the separate correction editor when a change is "
        . "appropriate, then reply and close this follow-up. Closing a follow-up does not change the "
        . "application or approve admission.",
    ),
    "loading" => trans("Loading application correction requests…"),
    "refresh" => trans("Refresh requests"),
    "active" => trans("Open requests"),
    'replies' => trans('Admissions replies'),
    "finished" => trans("Closed requests"),
    "pages" => trans("Application correction request pages"),
    "previous" => trans("Previous"),
    "next" => trans("Next"),
    "empty" => trans("No correction requests in this view."),
    "new" => trans("Request a correction"),
    "area" => trans("What needs attention?"),
    "program" => trans("Planned program"),
    "entry_term" => trans("Entry term"),
    'checklist' => trans('Application checklist'),
    'documents' => trans('Application documents'),
    'matriculation' => trans('Starting as a student'),
    'matriculation_help' => trans(
        'Ask admissions about your recorded program, entry term or next steps for registration. '
        . 'A question or reply does not change your student record, enrollment or charges.'
    ),
    'withdrawal' => trans('Recorded withdrawal'),
    'withdrawal_help' => trans(
        'Ask admissions about your withdrawal or how to apply again. A question or reply does not reopen '
        . 'your application or restore an earlier offer.'
    ),
    'decision' => trans('Admission decision'),
    'decision_help' => trans(
        'Ask admissions about the decision or your next steps. A question or reply does not file an appeal, '
        . 'change the decision or extend any deadline.'
    ),
    'fee' => trans('Application fee'),
    'open_fee' => trans('Check my application fee'),
    'fee_only' => trans(
        'You can still ask about the original application fee. This leaves the admissions decision unchanged.'
    ),
    'fee_help' => trans(
        'Ask about the fee used for this application. Leave out payment details. '
        . 'A question or reply does not change the fee or issue a refund.'
    ),
    'offer' => trans('Admission offer'),
    'open_answers' => trans('Check my submitted answers'),
    'open_checklist' => trans('Check my application checklist'),
    'open_documents' => trans('Check my application documents'),
    'open_offer' => trans('Check my admission offer'),
    'review_checklist' => trans('Review application checklist'),
    'review_documents' => trans('Review application documents'),
    'review_history' => trans('Review application history'),
    'review_matriculation' => trans('Review matriculation history'),
    'history_return' => trans('Choose Back to application to return to your reply draft after checking history.'),
    'request_changed' => trans('The original question or applicant could not be verified. Check current requests and replies.'),
    'review_offer' => trans('Review admission offer'),
    'offer_help' => trans(
        'Ask about the offer or its response instructions. '
        . 'Sending a question leaves the offer and its deadline in place.'
    ),
    'checklist_help' => trans(
        'Describe the item that needs attention. This request leaves checklist progress unchanged.',
    ),
    'documents_help' => trans(
        'Describe the document issue without including its contents. Use the separate document area for uploads. '
        . 'This message cannot replace or remove a file.',
    ),
    'review_help' => trans('Your reply draft stays here while you review the application.'),
    "answers" => trans("Submitted answers"),
    "message" => trans("Describe the correction you would like"),
    "privacy" => trans(
        "Include only information needed to review this request. Do not include passwords, payment "
        . "details or supporting documents.",
    ),
    "send" => trans("Send request"),
    "closed_application" => trans(
        "This application stage is closed to new follow-ups. Contact admissions for other changes.",
    ),
    "requested" => trans("Awaiting admissions review"),
    "closed" => trans("Closed by admissions"),
    "cancelled" => trans("Cancelled by applicant"),
    "created" => trans("Requested (UTC)"),
    "resolved" => trans("Resolved (UTC)"),
    "changed" => trans(
        "The application has changed since this request. "
        . "Review its current details and submitted answers before responding.",
    ),
    "owner_changed" => trans(
        "The linked account has changed. This reply stays with the original request and will not "
        . "create an update for a different account.",
    ),
    "reply" => trans("Reply visible to the applicant"),
    "reply_help" => trans(
        "Explain what was changed or why a change could not be made. This message is visible to the applicant.",
    ),
    "close" => trans("Reply and close follow-up"),
    "cancel" => trans("Cancel request"),
    "cancel_reason" => trans(
        "The applicant cancelled this correction request.",
    ),
    "correct_program" => trans("Review program correction"),
    "correct_entry" => trans("Review entry-term correction"),
    'defer_entry' => trans('Review intake deferment'),
    'defer_help' => trans(
        'Ask admissions to review a later intake. Keep checking your current offer and entry term while you wait.'
    ),
    "review_answers" => trans("Review application answers"),
    "answers_help" => trans(
        "An answer follow-up does not reopen the form or pause admissions decisions. Admissions "
        . "must separately request revised answers when policy requires it. Closing this follow-up "
        . "does not submit or approve an answer correction.",
    ),
    "answers_denied" => trans(
        "These application answers are no longer available with your current access. Return to "
        . "the application to review available actions.",
    ),
    "retained" => trans(
        "Your reply draft is kept while you use the correction editor. Return to the application to "
        . "finish this follow-up.",
    ),
    "saving" => trans("Saving follow-up…"),
    "saved" => trans("Follow-up saved."),
    "failed" => trans(
        "The action could not be confirmed. Your captured action and draft are still here. Retry the "
        . "same action before making another change.",
    ),
    "load_failed" => trans(
        "Requests could not be refreshed. Any previous results and unsent drafts are still shown.",
    ),
    "denied" => trans(
        "These requests are no longer available with your current access. Return to the application "
        . "to review available actions.",
    ),
    "retry" => trans("Retry captured action"),
    "pending" => trans("Recover the captured follow-up action before leaving or making another change."),
    "refresh_pending" => trans(
        "The follow-up was saved, but current requests could not be refreshed. Retry the captured action "
        . "to recover its original result and refresh the same request page.",
    ),
    "refused" => trans(
        "This follow-up action was refused. Your draft is retained. Refresh requests before making a new change.",
    ),
    "unavailable" => trans(
        "The original follow-up is no longer open or the application no longer accepts this request. "
        . "Your unsent message is retained. Review current requests before choosing another action.",
    ),
    'topic_draft' => trans(
        'Your unsent request is still on its original topic. Finish or clear your draft before choosing another topic.'
    ),
    'topic_changed' => trans('This topic is no longer available. Reload next steps to review your options.'),
    "topic_unavailable" => trans("A new follow-up is currently unavailable for this topic."),
    'discard_unavailable' => trans('Discard unsent message'),
    'confirm_discard' => trans('Discard this unsent message? You cannot recover it after discarding it.'),
    "unsent" => trans("Unsent follow-up message"),
    "leave" => trans(
        "Leave unfinished correction follow-ups? Unsent messages will be discarded.",
    ),
    "busy" => trans("Wait for the current request to finish."),
    "queue_pending" => trans("Applicant correction requests"),
    "case_missing" => trans("Staff checklist not started"),
    "case_done" => trans("Staff casework complete"),
    "queue_help" => trans(
        "Open applicant correction requests remain visible even when staff casework is complete or "
        . "the application is withdrawn. Assignment and due-date filters use staff casework.",
    ),
];
