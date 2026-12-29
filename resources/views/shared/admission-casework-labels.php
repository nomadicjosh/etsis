<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    "draft_pending" => trans("Save or discard the preset draft before leaving. Your unsaved values are still here."),
    "discard_preset" => trans(
        "Discard this unsaved preset draft and return to the checklist? Saved presets remain unchanged.",
    ),
    "preset_retained" => trans("Casework saved. Your separate unsaved preset draft is still open."),
    "retry" => trans(
        "Retry original casework save",
    ),
    "refresh" => trans(
        "Refresh saved casework",
    ),
    "discard" => trans(
        "Discard casework draft",
    ),
    "discard_help" => trans(
        "Discard the local casework and preset drafts and load the saved casework? This does not undo an"
        . " accepted save.",
    ),
    "current" => trans(
        "Current saved values",
    ),
    "selected" => trans(
        "Selected colleague",
    ),
    "needed" => trans(
        "Requested for review",
    ),
    "additional" => trans(
        "Additional item",
    ),
    "visible" => trans(
        "Shown to applicant",
    ),
    "private" => trans(
        "Staff only",
    ),
    "pending" => trans(
        "Recover the original save before leaving or making another change.",
    ),
    "busy" => trans(
        "Wait for the current casework request to finish.",
    ),
    "saving" => trans(
        "Saving original casework instructions…",
    ),
    "denied" => trans(
        "Private casework details have been cleared because access is unavailable.",
    ),
    "load_failed" => trans(
        "Casework could not be loaded. Close and reopen this panel to try again.",
    ),
    "read_failed" => trans(
        "The private casework request could not be completed. Try again.",
    ),
    "uncertain" => trans(
        "The save could not be confirmed. Your original instructions are locked. Retry the original save"
        . " before making another change.",
    ),
    "refresh_pending" => trans(
        "The save was accepted, but current values could not be loaded. Retry the original save to"
        . " recover it and load current values.",
    ),
    "refused" => trans(
        "The save was refused. Your draft is retained. Refresh saved values and review them before making"
        . " a new change.",
    ),
    "refresh_failed" => trans(
        "Saved values could not be refreshed. Your draft is retained and remains locked until a current"
        . " read succeeds.",
    ),
    "retained" => trans(
        "Current saved values are available for comparison. Your unsaved draft is still shown. Review every field"
        . " before saving a new change.",
    ),
    "assignee_changed" => trans(
        "The colleague selection needs review. Find and choose an eligible colleague again.",
    ),
    "preset_saved" => trans(
        "The preset was saved. Find presets again to refresh the library; your casework draft is"
        . " unchanged.",
    ),
    "next_steps" => trans(
        "Next steps",
    ),
    "next_steps_for" => trans(
        "Next steps for {label}",
    ),
    "guidance" => trans(
        "Application next steps",
    ),
    "guidance_pending_count" => trans("Required items still marked pending on your checklist: {value}"),
    "guidance_due_today" => trans("The earliest pending item is due today ({value})."),
    "guidance_due_past" => trans("The earliest listed due date has passed ({value}). Check with admissions about next steps."),
    "guidance_due_future" => trans("The next listed due date is {value}."),
    "guidance_open_item" => trans("Review pending item: {value}"),
    'guidance_pending_position' => trans('Pending requirement {position} of {total} in due date order'),
    'guidance_pending_undated' => trans('Pending requirement {position} of {total} in checklist order'),
    'guidance_pending_next' => trans('Next pending requirement: {value}'),
    'guidance_pending_previous' => trans('Previous pending requirement: {value}'),
    'guidance_pending_return' => trans('Return to pending requirements'),
    'guidance_program_questions' => trans('Review program questions'),
    'guidance_entry_term_questions' => trans('Review entry term questions'),
    'guidance_answers_questions' => trans('Review submitted answer questions'),
    'guidance_documents_questions' => trans('Review application document questions'),
    'guidance_checklist_questions' => trans('Review checklist questions'),
    "guidance_received" => trans("Admissions marked this item received. It has not yet been marked complete."),
    "guidance_title" => trans(
        "Your next steps",
    ),
    "guidance_loading" => trans(
        "Loading current application next steps…",
    ),
    "guidance_reload" => trans(
        "Reload next steps",
    ),
    "guidance_documents" => trans("Open this application’s documents"),
    "guidance_offer" => trans("Check this application’s admission offer"),
    "guidance_failed" => trans(
        "Application next steps could not be loaded. Reload this private guidance to try again.",
    ),
    "guidance_denied" => trans(
        "Application next steps are no longer available with your current access.",
    ),
    "no_steps" => trans(
        "Admissions has not added a specific next step. Contact the office with questions.",
    ),
    "office" => trans(
        "Office: {value}",
    ),
    "due" => trans(
        "Due: {value}",
    ),
    "progress_pending" => trans(
        "Pending",
    ),
    "progress_received" => trans(
        "Received",
    ),
    "progress_complete" => trans(
        "Complete",
    ),
    "progress_not_needed" => trans(
        "Not needed",
    ),
    "guidance_help" => trans(
        "Checklist progress does not itself mean that admission or registration has been approved.",
    ),
    'guidance_stage_title' => trans('Current application status'),
    'guidance_stage_submitted' => trans('Submitted for review'),
    'guidance_stage_accepted' => trans('Admission accepted'),
    'guidance_stage_rejected' => trans('Application not accepted'),
    'guidance_stage_withdrawn' => trans('Application withdrawn'),
    'guidance_stage_matriculated' => trans('Matriculation complete'),
    'guidance_stage_unverified' => trans('Application status could not be verified'),
    'guidance_accepted' => trans(
        'Check your admission offer to see whether a response is needed. The admissions office records matriculation.'
    ),
    'guidance_offer_accepted' => trans(
        'Your offer response is recorded. The admissions office must complete matriculation before registration.'
    ),
    'guidance_response_deadline' => trans('Offer response deadline · {value}'),
    'guidance_response_deadline_end' => trans('Offer response deadline · end of {value}'),
    'guidance_offer_pending' => trans('Open your current offer to check its response deadline and available actions.'),
    'guidance_offer_expired' => trans('The response deadline has passed. Contact admissions to discuss your options.'),
    'guidance_offer_declined' => trans('You declined the current offer. Contact admissions to discuss your options.'),
    'guidance_offer_cancelled' => trans(
        'Admissions cancelled the current offer. Contact the office about a replacement.'
    ),
    'guidance_update_changed' => trans(
        'The program or entry term has changed. Choose Refresh updates to review the current application.'
    ),
    'guidance_target_changed' => trans(
        'The program or entry term has changed. Refresh this application before reviewing its next steps.'
    ),
    'guidance_target_refresh' => trans('Refresh this application'),
    'guidance_term_changed' => trans(
        'We could not verify the entry term shown here. Reload your applications and check the term before registering.'
    ),
    'guidance_matriculated' => trans(
        'You can check your registration options. Each course still requires a registration review.'
    ),
    'guidance_answer_revision_pending' => trans(
        'Admissions requested changes to your submitted answers. Open the request to see which answers need changing.'
    ),
    'guidance_correction_pending' => trans(
        'You have an open correction request. Sending a request does not change your application.'
    ),
    'guidance_replies' => trans('Admissions has replied to a request for this application.'),
    'guidance_open_replies' => trans('Review admissions replies'),
    'guidance_open_answer_reply' => trans('Review the answer correction reply'),
    'guidance_offer_questions' => trans('Review admission offer questions'),
    'guidance_fee_questions' => trans('Review application fee questions'),
    'guidance_matriculation_questions' => trans('Review matriculation questions'),
    'guidance_withdrawal_questions' => trans('Review withdrawal questions'),
    'guidance_decision_questions' => trans('Review decision questions'),
    'guidance_rejected' => trans(
        'You can ask admissions about next steps. A question does not file an appeal or extend any deadline.'
    ),
    'guidance_open_corrections' => trans('Review open correction requests'),
    'guidance_open_requested_answers' => trans('Open requested answer changes'),
    'guidance_withdrawal_pending' => trans(
        'A withdrawal request is awaiting admissions review. Check Application withdrawal for the current request.'
    ),
    'guidance_withdrawal_contact' => trans(
        'A withdrawal review is pending. Contact admissions for help with this application.'
    ),
    'guidance_open_withdrawal' => trans('Open withdrawal request'),
    'guidance_fee' => trans('View application fee assessment in a new tab'),
    'guidance_registration' => trans('Check registration options'),
    'guidance_closed' => trans('Contact the admissions office if you have questions about this application.'),
    'guidance_office_instructions' => trans('Instructions from the admissions office'),
    "queue_denied" => trans(
        "The follow-up queue is no longer available with your current access.",
    ),
    "queue_failed" => trans(
        "Could not refresh the queue. Previous results are still shown.",
    ),
    "current_office" => trans(
        "Office",
    ),
    "current_status" => trans(
        "Working status",
    ),
    "current_due" => trans(
        "Follow-up date",
    ),
    "current_next" => trans(
        "Applicant next step",
    ),
    "current_notes" => trans(
        "Private staff notes",
    ),
    "open" => trans(
        "Open",
    ),
    "waiting" => trans(
        "Waiting",
    ),
    "done" => trans(
        "Done",
    ),
];
