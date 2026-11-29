<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    "bbb" => trans("BigBlueButton"),
    "server_url" => trans("BigBlueButton server URL"),
    "server_address" => trans("Verified public server address"),
    "server_address_help" => trans(
        "Enter the public IPv4 or IPv6 address provided by your BigBlueButton server administrator.",
    ),
    "shared_secret" => trans("BigBlueButton shared secret"),
    "prepare_before" => trans("Prepare rooms before class (minutes)"),
    "prepare_help" => trans(
        "Default: 60 minutes. Choose 15 to 1,440 minutes, at least as early as the join window. This " .
        "applies to new bookings.",
    ),
    "bbb_help" => trans(
        "Connect your institutional BigBlueButton server. Empty rooms are temporary, so the server " .
        "prepares each room shortly before class. Recording is disabled.",
    ),
    "bbb_identity" => trans(
        "BigBlueButton uses the assigned instructor's SIS identity. No separate BigBlueButton user or " .
        "provider host link is required.",
    ),
    "bbb_identity_short" => trans("Uses the assigned SIS instructor"),
    "bbb_join_privacy" => trans(
        "Opening this meeting shares your display name and a session-specific identifier with the " .
        "institution's BigBlueButton server. Students enter as viewers and may wait for the " .
        "instructor to admit them.",
    ),
    "bbb_reload" => trans("Reload your timetable before opening the meeting."),

    "host_links" => trans("Online meeting host links"),
    "hosts_intro" => trans(
        "Link this instructor to their existing provider account once. Their sections reuse this link; " .
            "shared application credentials stay in institutional connection settings.",
    ),
    "no_person_account" => trans(
        "Link this person to their sign-in account before configuring meeting hosts.",
    ),
    "host_enabled" => trans("Use this host for new class meetings"),
    "faculty_host" => trans("Assigned instructor host"),
    "no_host_link" => trans(
        "This instructor has no active host link for this connection. Configure it on their person " .
            "record first.",
    ),
    "manage_hosts" => trans("Manage instructor host links"),

    "refresh" => trans("Refresh meeting status"),
    "title" => trans("Online class meetings"),
    "connections" => trans("Online meeting connections"),
    "back" => trans("Back"),
    "back_connections" => trans("Back to connections"),
    "back_record" => trans("Back to record"),
    "back_meetings" => trans("Back to meetings"),
    "connection_intro" => trans(
        "Add up to eight named provider connections. Authorized staff can edit these settings here " .
            "without changing server configuration.",
    ),
    "credential_help" => trans(
        "Credentials are encrypted. Saved credentials are never displayed; leave a credential field " .
            "blank to keep its current value. Disabling a connection stops new meeting creation while " .
            "preserving cancellation access.",
    ),
    "no_connections" => trans(
        "No online meeting connections have been configured.",
    ),
    "add" => trans("Add a connection"),
    "edit" => trans("Edit connection"),
    "label" => trans("Connection name"),
    "provider" => trans("Provider"),
    "zoom" => trans("Zoom"),
    "google" => trans("Google Meet"),
    "enabled" => trans("Enabled"),
    "disabled" => trans("Disabled"),
    "enable" => trans("Enable new meeting creation"),
    "join_before" => trans(
        "Open private join links this many minutes before class",
    ),
    "account_id" => trans("Zoom account ID"),
    "client_id" => trans("Zoom client ID"),
    "client_secret" => trans("Zoom client secret"),
    "workspace_domain" => trans("Google Workspace domain"),
    "service_account" => trans("Service-account JSON key"),
    "file_help" => trans(
        "Choose a service-account JSON key file of 16 KiB or less. Leave it unselected to keep the " .
            "saved key.",
    ),
    "zoom_help" => trans(
        "Use a Zoom Server-to-Server OAuth application with user read and meeting read, create and " .
            "delete scopes for licensed hosts in this account.",
    ),
    "google_help" => trans(
        "Use a Google Workspace service account with domain-wide delegation for Calendar events and " .
            "calendar-list read access. Each section must name its delegated faculty host.",
    ),
    "reason" => trans("Reason for this change"),
    "save" => trans("Save connection"),
    "faculty" => trans("Assigned instructor"),
    "unavailable" => trans("Unavailable"),
    "section_help" => trans(
        "Review the provider and instructor host before planning class meetings. New bookings receive " .
            "background work; approval permits creation. Existing bookings are not backfilled, and " .
            "published timetable times remain authoritative.",
    ),
    "policy" => trans("Section meeting policy"),
    "automatic" => trans("Create online meetings for new class bookings"),
    "connection" => trans("Connection"),
    "choose" => trans("Choose a connection"),
    "host" => trans("Instructor provider account"),
    "host_help" => trans(
        "Zoom: host user ID or email. Google Meet: primary Calendar email in the configured Workspace " .
            "domain. Confirm that this account belongs to the assigned instructor.",
    ),
    "review" => trans("Review settings"),
    "reviewed" => trans("Reviewed change"),
    "confirm" => trans("Confirm reviewed change"),
    "meetings" => trans("Meeting processing"),
    "empty" => trans("No meeting requests for this section."),
    "failure_help" => trans(
        "This meeting needs review. Verify provider access and the original class session before taking " .
            "action.",
    ),
    "reconcile" => trans("Reconcile meeting"),
    "pages" => trans("Meeting request pages"),
    "previous" => trans("Previous meetings"),
    "next" => trans("Next meetings"),
    "reconcile_help" => trans(
        "Match the provider meeting to this exact class session before adopting it. An interrupted " .
            "creation is never automatically repeated. For a retry after an uncertain result, check the " .
            "provider account for this topic and time and explicitly confirm that no meeting exists.",
    ),
    "no_reference" => trans("No provider reference was confirmed."),
    "adopt" => trans("Adopt the verified existing meeting"),
    "absent" => trans("Confirm no provider meeting was created"),
    "retry" => trans("Retry creation after review"),
    "action" => trans("Recovery action"),
    "reference" => trans("Provider meeting reference"),
    "attest" => trans(
        "I checked the provider account and confirmed that no meeting was created.",
    ),
    "state_waiting" => trans("Awaiting booking approval"),
    "state_pending" => trans("Queued on the server"),
    "state_checking" => trans("Checking host access"),
    "state_creating" => trans("Creation started"),
    "state_provisioning" => trans(
        "Waiting for Google Meet to become available",
    ),
    "state_ready" => trans("Meeting ready"),
    "state_blocked" => trans("Setup or authority needs review"),
    "state_failed" => trans("Operation needs review"),
    "state_uncertain" => trans(
        "Creation outcome uncertain; check the provider",
    ),
    "state_deleting" => trans("Cancellation pending"),
    "state_removed" => trans("Meeting removed or confirmed absent"),
    "join" => trans("Online meeting"),
    "join_open" => trans("Open meeting"),
    "join_early" => trans("The meeting link opens at {time}."),
    "join_ended" => trans("This class session has ended."),
    "join_pending" => trans(
        "The online meeting is not ready. Check again or contact your instructor.",
    ),
    "join_help" => trans(
        "This private link is for your class session. Your provider may require sign-in or host " .
            "admission.",
    ),
];
