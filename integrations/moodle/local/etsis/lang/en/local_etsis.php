<?php
// SPDX-License-Identifier: GPL-3.0-or-later

defined("MOODLE_INTERNAL") || die();

$string["pluginname"] = "etSIS connector";
$string["enabled"] = "Enable instance verification";
$string["enabled_desc"] =
    "Allow authorized integration service users to read this installation identity. This does not enable SSO or synchronize any records.";
$string["etsis:viewinstance"] = "Read the etSIS installation verification identity";
$string["identityunavailable"] =
    "The installation identity is unavailable. Ask the site administrator to review plugin installation; no new identity has been generated.";
$string["integrationdisabled"] = "etSIS instance verification is disabled.";
$string["etsis:provisionaccounts"] = "Provision reviewed etSIS accounts";
$string["provisioning"] = "Enable reviewed account provisioning";
$string["provisioning_desc"] =
    "Allow the restricted integration service to create accounts. No roles or enrollments are assigned. Requires a reviewed authentication setup.";
$string["ssoauth"] = "Institutional SSO authentication plugin";
$string["ssoauth_desc"] =
    "Installed, enabled external authentication plugin name, such as ldap or saml2. Leave blank to disable SSO provisioning. Configure identity-provider account matching before use.";
$string["passwordemail"] = "Allow Moodle password-setup email";
$string["passwordemail_desc"] =
    "Create manual-authentication accounts and send the native one-use password-reset link. No password is emailed. Verify outbound mail first.";
$string["policyrevision"] = "Authentication policy revision";
$string["policyrevision_desc"] =
    "Change this identifier after significant identity-provider, mail or authentication-policy changes. Earlier reviewed requests will stop for review.";
$string["provisioningunavailable"] =
    "Account provisioning is unavailable. Review service capability, approved installation and authentication setup; retain the original operation for reconciliation.";
$string["provisioningconflict"] =
    "The account request requires identity review. No existing account was adopted.";
$string["privacy:metadata:accounts"] =
    "Account-creation receipts prevent duplicate accounts and repeated setup emails.";
$string["privacy:metadata:userid"] = "The Moodle account created for the operation.";
$string["privacy:metadata:operation"] = "Opaque creation operation reference.";
$string["privacy:metadata:requesthash"] = "Digest of the reviewed request, used to refuse changed retries.";
$string["privacy:metadata:signinstatus"] = "Whether SSO or password-setup email completed or needs review.";
$string["privacy:metadata:timecreated"] = "Receipt creation time.";

$string["launch"] = "Enable direct etSIS launch";
$string["launch_desc"] =
    "Allow linked accounts to sign in from etSIS. Requires a dedicated deployment secret. Linked sessions stop when the originating etSIS sign-in ends or cannot be verified.";
$string["sisurl"] = "Trusted etSIS HTTPS base URL";
$string["sisurl_desc"] =
    "Exact canonical HTTPS address of the etSIS institution. Browser launch Origin must match this address.";
$string["launchunavailable"] =
    "Moodle launch is unavailable. Return to etSIS and try again, or contact your institution.";
$string["linkedsessionended"] =
    "Your linked campus sign-in ended or could not be verified. Return to etSIS and sign in again.";
$string["launchaccountswitch"] = "Sign out of the current Moodle account, then open Moodle from etSIS again.";
$string["privacy:metadata:sessionchannel"] =
    "Direct launch sends a one-use credential or a linked-session reference and Moodle user ID to the institution’s etSIS server to verify access. The Moodle session stores the reference and original expiry; it does not store the etSIS cookie.";
$string["privacy:metadata:grant"] = "Opaque reference to the originating campus sign-in.";

$string["launchsiteadmin"] =
    "Direct launch is disabled for Moodle site administrator accounts. Use Moodle’s normal sign-in page for this account.";
$string["launcherrortitle"] = "Moodle could not be opened";
$string["launchhelp"] =
    "Return to etSIS and try Open Moodle again. If this continues, contact your institution so they can review the account link and launch setup.";
$string["launchmoodlesignin"] = "Go to Moodle sign-in";
$string["launchbacktocampus"] = "Return to etSIS";

$string["launchadminhelp"] =
    "Your etSIS account remains available. This restriction affects only direct launch into the linked Moodle administrator account.";

$string['privacy:metadata:members'] = 'Ownership references for institution-managed course access.';
$string['privacy:metadata:courseid'] = 'The Moodle course reference.';
$string['privacy:metadata:enrolid'] = 'The managed enrollment-method reference.';
$string['privacy:metadata:version'] = 'The synchronization version preventing stale updates.';
$string['privacy:metadata:roles'] = 'The institution-selected course role references.';
$string['etsis:syncsections'] = 'Synchronize institution-managed course access';

$string['rostersync'] = 'Enable etSIS section access synchronization';
$string['rostersync_desc'] = 'Separate opt-in. Only connector-owned manual enrollments are changed; learning records are retained.';
$string['studentrole'] = 'Moodle course student role ID';
$string['studentrole_desc'] = 'Choose an existing role with the student archetype.';
$string['teacherrole'] = 'Moodle course instructor role ID';
$string['teacherrole_desc'] = 'Choose an existing teacher or editingteacher role; no site-administrator authority is transferred.';

$string['coursecreation'] = 'Enable section course creation';
$string['coursecreation_desc'] = 'Create and retain one Moodle course for an approved SIS section publication. No existing course is adopted or overwritten.';

$string['etsis:exportgrades'] = 'Export an explicitly linked user course total to etSIS for review';
$string['gradeexport'] = 'Allow reviewed course-total export';
$string['gradeexport_desc'] = 'Allow a restricted service account to read one visible numeric course total for one linked enrolled user. Does not publish SIS grades or change Moodle grades.';

$string['privacy:metadata:gradecourse'] = 'The explicitly linked course identifier.';
$string['privacy:metadata:coursetotal'] = 'The visible numeric course total and original scale, without feedback or assignment grades.';
$string['privacy:metadata:gradeexport'] = 'Explicitly enabled export of one linked course total to etSIS for an independent reviewed academic grade decision.';
