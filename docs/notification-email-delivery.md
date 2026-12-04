# Notification email delivery

Notification emails are optional generic prompts to sign in. They do not contain a name,
application decision, course, grade, standing, transcript, amount or document attachment.
The SIS checks the current owner and original notice again before handing mail to the server.

## Choose your preference

In the workspace, open **People → person → More → Notification preferences**.
In the portal, open **Personal information → Manage notification preferences**.
**Notification emails** appears below the separate sound and display settings. The bell
continues to contain notices and deletion controls.

Emails default off. Only the account owner can enable them, using a verified current sign-in
email. Use **Verify email in a new tab**, finish verification and refresh email settings.
Select **Email me about new private campus updates** and **Save email preference**.
Saving sound preferences does not change email consent, and saving email consent preserves
an unsaved sound selection. Authorized person-management staff can disable someone else's
emails; they cannot opt that person in, inspect their delivery queue or retry their mail.

A changed email address requires verification and fresh consent, even if it is later changed
back. Changing the linked owner never transfers consent. Disabling emails clears pending
delivery work. Earlier preferences are not archived.

## Which updates send email

After consent, new accepted private admissions, course-registration, waitlist, advising check-in,
final-grade, academic-standing, graduation and transcript preparation/delivery notices can queue email.
The queue is written in the same transaction as the new notice. Original operation retries,
event replay, ordinary reads and enabling the preference do not email existing notices.
An updated source notice replaces its earlier pending delivery.

Graduation eligibility, conferral, wording correction and revocation use the same consent and worker.
They replace pending mail only for that pursuit. Their details remain in the private owner reader;
the email remains the same generic sign-in prompt. Earlier awards are not backfilled into notices.

Shared campus announcements, current registration-opening notices, temporary action feedback,
staff import results and automatic appointment reminders are outside this delivery milestone.
They keep their existing behavior. Transactional account-setup, verification and payment-receipt
emails keep their separate policies; this preference does not disable those messages.

Reading or deleting a personal notice cancels its pending email when possible. Acknowledging
an older admissions revision does not cancel a newer unread update. An email already handed
to the mail server cannot be recalled. Removing a notice or cancelling an email never changes
the protected academic or financial decision that produced the notice.

## Review pending delivery

The owner can refresh or page through twenty pending deliveries at a time in email settings.
The list shows operational state, without copying private notice details. **Cancel this email**
physically removes that delivery work. Sent emails leave no delivery archive in this list.

An interrupted or failed mail handoff may have reached the mail server. Its state becomes
**Delivery outcome uncertain**, and automatic retries stop. The owner must explicitly acknowledge
that retrying may send a duplicate, then select **Retry this email**. The retry rechecks current
consent, verified email, ownership and the original unread notice. A stale review cannot overwrite
a newer retry or cancellation. A late receipt from an older attempt cannot finish a newer attempt.

## Operate the server worker

Configure the existing mail service, a canonical HTTPS application URL, a valid sender and
`sis.mail_enabled`. Keep mailer debugging disabled. The existing scheduler launches
`sis:notifications:email --apply --limit=1` once per minute with one instance admitted at a time.
The framework maintenance policy pauses this command. The browser never performs delivery.

Without `--apply`, the command shows usage only. The explicit batch size is limited to one
through five notices. Admission stops after twenty seconds; a checking or sending lease lasts
two minutes. This admission budget does not interrupt an SMTP call already in progress.
Operators must configure finite mail transport timeouts and an appropriate outer process deadline.
An expired checking lease can retry preflight because no network call began. An expired sending
lease becomes uncertain and never automatically sends again. SMTP acceptance is not proof of
inbox delivery, and this feature does not claim exactly-once external delivery.

The disposable `sis_notification_email_preferences` and `sis_notification_emails` tables are
ordinary CRUD. Consent bindings are encrypted and pin the genuine verified account/email revision.
Jobs contain references, versions, attempt identifiers and state, without email addresses or
message bodies. The worker resolves the current recipient privately. Delivery uses the installed
mail transport outside database transactions; output contains generic counters only. No events
are backfilled and no parallel event store, delivery archive, report or permission grant is added.

## Validation boundary

Automated checks use fictional accounts, genuine local verification proofs, isolated SQLite and
an injected mail transport. They cover consent/authority, source revisions, cancellation, lease
recovery, uncertain retries, transaction rollback, private HTTP/CSRF, server command bounds and
accessible settings. Portable migration compilation and installed PostgreSQL preservation are
checked separately. Real provider credentials, SMTP timing, spam handling, inbox placement and
institutional acceptance must be verified by the operator before enabling production mail.

See [Your notifications](account-notifications.md), [workspace feedback](workspace-notifications.md)
and [email verification](email-verification.md) for the connected workflows.
