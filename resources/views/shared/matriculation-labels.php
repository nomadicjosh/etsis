<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    "reason" => trans(
        "Reason for matriculation",
    ),
    "reason_review" => trans(
        "Reviewed reason",
    ),
    "changed" => trans(
        "The matriculation context changed. Review the application and student setup again.",
    ),
    "denied" => trans(
        "Matriculation information is unavailable with your current access.",
    ),
    "title" => trans(
        "Matriculate student",
    ),
    "context" => trans(
        "ACCEPTED APPLICATION",
    ),
    "back" => trans(
        "Back to application",
    ),
    "help" => trans(
        "Review the student’s first program, entry term and cohort before creating their record. The"
        . " person and institutional ID stay connected.",
    ),
    "review" => trans(
        "Review matriculation",
    ),
    "confirm" => trans(
        "Confirm matriculation",
    ),
    "reviewed" => trans(
        "REVIEWED DECISION",
    ),
    "revise" => trans(
        "Revise matriculation",
    ),
    "leave" => trans(
        "Leave this matriculation review? Your unsaved reason and review will be discarded.",
    ),
    "refresh" => trans(
        "Refresh matriculation context",
    ),
    "loading" => trans(
        "Loading current matriculation context…",
    ),
    "unavailable" => trans(
        "This application no longer accepts an initial matriculation. Review its current application and"
        . " existing student programs.",
    ),
    "load_failed" => trans(
        "Current matriculation context could not be loaded. Your reason is retained. Refresh the context"
        . " before reviewing again.",
    ),
    "review_failed" => trans(
        "The matriculation review could not be loaded. Your reason is retained. Try the review again.",
    ),
    "institutional_id" => trans(
        "Institutional ID: {id}",
    ),
    "cohort_available" => trans(
        "Cohort: {year}. Curriculum revision {revision} is available.",
    ),
    "cohort_create" => trans(
        "Cohort: {year}. Curriculum revision {revision} will be created on confirmation.",
    ),
    "no_cohort" => trans(
        "This term has no linked academic year. No cohort will be assigned; review calendar setup separately.",
    ),
    "active_on" => trans(
        "The student becomes active on {date}. This records the first program and primary selection"
        . " together. Degree-audit requirements are assigned separately.",
    ),
    "saved" => trans(
        "Student record created. Initial program and activity history recorded.",
    ),
    "history" => trans(
        "Matriculation history",
    ),
    "history_context" => trans(
        "ADMISSIONS RECORD",
    ),
    "reload_history" => trans(
        "Reload matriculation history",
    ),
    "history_loading" => trans(
        "Loading matriculation history…",
    ),
    "history_failed" => trans(
        "Matriculation history could not be loaded. Reload this private record to try again.",
    ),
    "unknown" => trans(
        "This application’s earlier matriculation was not recorded in the event history. No creation date"
        . " or first program is inferred from current records.",
    ),
    "initial" => trans(
        "Initial matriculation",
    ),
    "original_cohort" => trans(
        "Original cohort: {year} · curriculum revision {revision}",
    ),
    "no_original_cohort" => trans(
        "No cohort was assigned at matriculation.",
    ),
    "confirmed" => trans(
        "Confirmed: {date}",
    ),
    "history_known" => trans(
        "These are the original creation facts. Acceptance is retained in Application history. Later"
        . " program and activity decisions remain in their respective histories. Protected reasons and actor"
        . " details are excluded.",
    ),
    "history_unknown" => trans(
        "These are the original creation facts. Later program and activity decisions remain in their"
        . " respective histories. The preceding acceptance decision is not yet tracked as an academic event."
        . " Protected reasons and actor details are excluded.",
    ),
];
