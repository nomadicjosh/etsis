<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    "title" => trans("Eligible programs"),
    "eyebrow" => trans("SECTION REGISTRATION"),
    "loading" => trans("Loading section program eligibility…"),
    "help" => trans(
        // phpcs:ignore Generic.Files.LineLength -- Keep this complete translated message together.
        "An empty list allows every program. Otherwise, new registrations must belong to one of these programs. Save the draft, then publish and select the offering before it can govern registration.",
    ),
    "all" => trans("All programs"),
    "selected" => trans("Selected programs"),
    'campus_rule' => trans('Require program cohort to include the section campus'),
    'campus_help' => trans(
        'The section campus must be a primary or additional campus in the student’s assigned published program cohort. '
        . 'An empty program list still applies this campus rule when selected. Assign a section campus, '
        . 'then publish and select the offering to apply the rule.'
    ),
    'campus_heading' => trans('Program campus eligibility'),
    'campus_enabled' => trans('Section campus must be included in the assigned program cohort.'),
    'campus_disabled' => trans('No program campus restriction.'),
    'campus_unknown' => trans('Program campus eligibility was not recorded in this publication.'),
    "current_labels" => trans(
        "Program names describe the current catalog. Published rules retain the selected program identities.",
    ),
    "search" => trans("Find a program"),
    "find" => trans("Find programs"),
    "none" => trans("No programs match this search."),
    "previous" => trans("Previous programs"),
    "more" => trans("More programs"),
    "remove" => trans("Remove program"),
    "limit" => trans("Choose at most twenty programs."),
    "save" => trans("Save eligible programs"),
    "saved" => trans("Program eligibility draft saved. Publish and select the offering to apply it."),
    "publish" => trans("Review offering publication"),
    "back" => trans("Back to record"),
    "reload" => trans("Reload saved policy"),
    "reload_help" => trans(
        "Your choices remain in this drawer. Reload the saved policy before replacing a changed revision.",
    ),
    'retry_read' => trans('Retry eligibility source read'),
    'read_failed' => trans('Eligibility settings could not be read. Retry this read or return to your draft.'),
    'compare' => trans('Compare current eligibility settings'),
    'return_draft' => trans('Return to eligibility draft'),
    'adopt' => trans('Use current source and keep my eligibility draft'),
    'replace' => trans('Replace eligibility draft with current settings'),
    'current_rules' => trans('Current saved eligibility settings'),
    'your_draft' => trans('Your unfinished eligibility draft'),
    'selection_count' => trans('{count} of 20 programs selected'),
    'remove_named' => trans('Remove program: {code}'),
    'retry_choices' => trans('Retry program search'),
    'choices_loading' => trans('Loading the requested program search page…'),
    'choices_failed' => trans('The program search page could not be read. Retry the same search and page.'),
    'page_limit' => trans('The fifty-page program search limit was reached. Start a new search for further results.'),
    'saving' => trans('Wait for the eligibility save to finish before changing or leaving this workflow.'),
    'uncertain' => trans(
        'The save result is unknown. Compare current eligibility settings before saving again or reviewing publication.'
    ),
    'changed' => trans(
        'The eligibility save was refused or its source changed. Compare current settings before saving again.'
    ),
    'observed' => trans(
        'This read shows current settings. It does not prove that the earlier interrupted save was accepted.'
    ),
    'verified' => trans('Current source verified. Your unfinished program and campus choices have been retained.'),
    'replaced' => trans('The eligibility draft now uses the verified current settings.'),
    "not_recorded" => trans("Program eligibility was not recorded in this publication."),
    "restricted" => trans("Restricted to the selected programs"),
    "pending" => trans(
        "The eligible-program draft is still saving. Wait for completion, then reload this policy.",
    ),
    "denied" => trans("Program eligibility is no longer available to this account."),
];
