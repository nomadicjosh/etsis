<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    "title" => trans("Pell settings"),
    "intro" => trans(
        "Review institutional participation and federal routing for each award year. Changes " .
        "apply to new work; earlier awards retain their original settings.",
    ),
    "year" => trans("Award year"),
    "enabled" => trans(
        "Enable approved Pell award authorizations for this year",
    ),
    "enabled_status" => trans("Enabled"),
    "disabled_status" => trans("Disabled"),
    'rules_ready' => trans(
        'Annual authorization rules are installed. Institutional approval and operational acceptance remain separate.'
    ),
    'setup_only' => trans(
        'Institutional setup, ISIR/Pell indicator intake, evidence reviews and supported annual costs are available. ' .
        'Award calculations and federal exchange ' .
        'for this year are not yet qualified. Save setup with authorizations disabled.'
    ),
    "unconfigured" => trans(
        "Pell authorizations remain disabled until an authorized administrator reviews and " .
        "saves actual institutional settings.",
    ),
    "source_kind" => trans("COD source type"),
    "school" => trans("Institution"),
    "servicer" => trans("Approved third-party servicer"),
    "source_routing_id" => trans("Source COD routing ID"),
    "reporting_routing_id" => trans("Reporting school COD routing ID"),
    "attended_routing_id" => trans("Attended school COD routing ID"),
    "enrollment_school_code" => trans(
        "Enrollment school code (eight-digit OPE ID)",
    ),
    "identifiers" => trans(
        "Use actual approved identifiers. The enrollment school code identifies the physical " .
        "enrollment location and is separate from COD routing IDs.",
    ),
    "participation_reference" => trans(
        "Private institutional participation approval reference",
    ),
    "reference_help" => trans(
        "Enter an approved private system reference. Keep credentials, student records and " .
        "document contents out of these settings.",
    ),
    "transport" => trans("Federal exchange route"),
    "saig" => trans("Institution-managed SAIG file exchange"),
    "provider_help" => trans(
        "An optional federal gateway or provider appears here after its adapter is installed. " .
        "Selecting a route does not send a file.",
    ),
    "qualified" => trans(
        "I verified actual participation approval, identifiers, award-year scope and the selected exchange route.",
    ),
    "reason" => trans("Reason for this settings decision"),
    "review" => trans("Review Pell settings"),
    "confirm" => trans("Confirm Pell settings"),
    "edit" => trans("Edit settings"),
    "refresh" => trans("Reload current settings"),
    "history" => trans("Settings history"),
    "revision" => trans("Revision"),
    "back" => trans("Back to current settings"),
    "more" => trans("Earlier settings decisions"),
    "empty" => trans("No settings decisions have been recorded for this year."),
    "saved" => trans(
        "Pell settings saved. Earlier awards retain their original settings.",
    ),
    "changed" => trans(
        "The settings changed. Review the current values again before confirming.",
    ),
    "denied" => trans("Access to Pell settings is no longer available."),
    "failure" => trans(
        "Pell settings could not be completed. Check the result before trying again.",
    ),
    "retry" => trans(
        "The result is uncertain. Retry this same confirmation to retrieve its original receipt.",
    ),
];
