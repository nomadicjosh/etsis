# Optional text messaging

etSIS can send short operational SMS notices through Twilio from **Communications**. A person must verify their own mobile number and explicitly opt in before staff can select them for a text. Staff can stop delivery; they cannot verify a number or consent for somebody else.

This completes deliberate, reviewed SMS campaigns. WhatsApp, automatic fee/schedule reminders, marketing campaigns and certified emergency alerts remain separate roadmap work. SMS starts disabled. Fictional-provider tests establish application behavior, not qualification of an institution's real Twilio account, sender or country requirements.

## Who can do what?

| Task | Required access |
| --- | --- |
| Configure Twilio | Usual workspace/Communications access plus `sis:communications:sms:manage`. |
| Draft and send SMS | `sis:communications:manage`, `sis:communications:sms:send` and the ordinary campaign ownership/administration rules. |
| Choose recipients and authorize background delivery | The sending duties above plus `sis:person:manage`. |
| Read another person's masked SMS setting or stop texts | Existing person-record access with `sis:person:manage`. |
| Verify a number, opt in or stop one's own texts | The signed-in, enabled canonical account belonging to that person; staff permissions do not substitute for ownership. |
| Resolve an uncertain send | Existing Communications administration, management and person-management duties. |

The installation adds two permission definitions, without assigning them to roles or accounts. The protected `super` role retains its existing unrestricted authority. Even a super administrator cannot opt another person in.

## Set up the institution

Open **Communications → Text messaging settings**. Provider settings are editable here and encrypted in the database; there are no Twilio credentials in `.env`.

1. Create a Twilio **Verify Service** for ownership verification and a separate **Messaging Service** with the institution's qualified SMS sender. Use both services from the same Account SID.
2. Enter the Account SID (`AC…`), Verify Service SID (`VA…`), Messaging Service SID (`MG…`) and authentication token. Saved tokens are never displayed. Leave the token blank to keep the saved one; enter a replacement to rotate it.
3. Choose a recognizable institution name, allowed international dialing prefixes and a mobile re-verification period. The default is 90 days; the supported range is 30–365 days. Prefixes restrict where verification can start; they are not a country-by-country sender qualification service.
4. Enable **Advanced Opt-Out** in the Messaging Service and configure its incoming-message integration to send an HTTPS **POST** to the exact webhook URL shown in the drawer. An ordinary incoming-message webhook without the service's `OptOutType` metadata does not establish a local STOP decision. Configure and qualify the service's own HELP/STOP/START replies.
5. Check the services, sender, regional registration, institution consent wording, privacy notice, carrier charges and callback reachability using institution-approved test recipients. The website's configured public origin must match the actual HTTPS callback origin; proxy/host rewriting cannot change a signed URL.
6. Choose **Enable institutional text messaging**, acknowledge qualification, **Review text settings**, then **Confirm text settings**. Review alone changes nothing and sends nothing. Reviews belong to the current staff account/revision and expire after twenty minutes. Edits require another review.

Disabling the service stops new verification and message claims. People can still stop their existing consent, and authenticated provider callbacks can still arrive. A send already claimed may finish. Changing the account, services, institution label, prefixes or renewal policy requires fresh recipient verification/consent and fresh message composition. Credential rotation alone preserves current consent; up to two previous tokens remain encrypted for a 24-hour callback grace period.

Use Twilio's official [Messaging Services](https://www.twilio.com/docs/messaging/services), [Verify limits](https://www.twilio.com/docs/verify/api/rate-limits-and-timeouts) and [webhook security](https://www.twilio.com/docs/usage/security) documentation during provider qualification. Application settings do not automatically configure the Twilio console or purchase/register a sender.

## A person chooses whether to receive texts

In the workspace, open the person's **Notification preferences**. In the student portal, open **Personal information → Notification preferences**. SMS appears beside the existing email/in-application choices. The notification bell continues to contain notifications and deletion controls.

1. Enter one's own mobile number in international format, including `+` and the country prefix, without spaces. For example, `+15005550006` is a fictional test entry.
2. Check **I control this number and request one verification text**, then **Send verification code**. This authorizes one verification text; it does not enable operational messaging.
3. Enter the received code, separately agree to institutional operational texts, then **Verify and opt in**. Both an approved ownership check and explicit consent are required.
4. The screen displays only the last four digits. **Stop text messages** withdraws current consent. Changing numbers requires another verification and opt-in; editing the profile's contact phone never changes SMS delivery.

Codes are not stored. Verification has a ten-minute local window, a sixty-second request cooldown, three starts per person per UTC hour, one hundred institution-wide starts per UTC day and at most five checks per challenge. Changing numbers does not reset those budgets. Twilio can impose additional limits. An incorrect code does not opt the person in. An uncertain provider result does not activate consent or automatically repeat a text: refresh, wait for the cooldown and deliberately request a new challenge if needed.

One current mobile number belongs to one canonical person for this service. Stopping consent removes the stored encrypted number/proof and releases its lookup reservation, allowing a different owner to verify it independently. Abandoned verification reservations expire after ten minutes; a later request can release an expired reservation without resetting its old request budget. Expired consent can likewise release its reservation. This never transfers consent: the new owner must verify and agree independently. Existing queued messages retain their original consent binding and cannot move to that new owner. An inactive account cannot receive texts; authorized staff can still stop its setting.

### STOP and START

A valid, signed Advanced Opt-Out **STOP** callback immediately clears the current local consent and number/proof. Twilio's own service suppression also applies. **START alone never opts an etSIS account in**. To resume after STOP, the person must lift the provider block in the original conversation and verify/consent here again. Staff cannot override either requirement.

## Compose, review and send

Choose **Draft a message → Delivery method → Text message (SMS)**, or use the same composer from an authorized person/student/application record or an existing saved student-report shortlist. Reusable private and approved institutional templates also retain their delivery method. A saved message/template keeps its channel; create a separate one to change from email to SMS.

The subject is a staff-only label. The complete recipient text is previewed separately:

```text
Eastbound: Registration information is available in your campus account. Reply STOP to opt out.
```

The institution label and opt-out wording are part of the reviewed, stored text. They are not silently added after review. Keep the entire text within **160 UTF-16 text units**; an emoji can consume two units. Depending on encoding, this can use up to three SMS segments and incur corresponding carrier charges. This bound is not a promise that every message costs one segment. Use generic notices and direct recipients to their campus account for grades, bills or private case details. Do not put those details in a text.

Choose at most **25 recipients**, each with an enabled linked account and current verified consent. An unavailable recipient stops the whole selection; nobody is silently skipped. **Review message and recipients** displays the complete text and audience. **Confirm recipient queue** checks that exact draft, current account links and the reviewed consent for every recipient. This queues without sending.

Next, **Review background delivery**, choose send now or a future start in the institution's time zone, then confirm. The browser returns immediately. The existing server worker handles bounded batches even after the browser closes. Email and SMS share the same campaign queue and progress controls; SMS does not require outgoing email to be enabled. Email campaigns retain their existing 500-recipient limit and mail-transport requirements.

Each queued SMS pins the original verified consent and mobile lookup. Stopping/renewing consent, changing number, relinking an account or changing messaging policy prevents new claims under that old binding. **Prepare a fresh message and review it again** for newly verified consent; reauthorizing an old queue cannot redirect it. Pause/cancel stop new claims, while an already claimed request can finish.

## Read delivery results correctly

| Result | Meaning and next step |
| --- | --- |
| Campaign sent / provider accepted | Twilio accepted the request. This is not proof of handset delivery or reading. |
| Provider reports delivered | An authenticated provider observation reports delivery. It still does not prove the person read the text. |
| Provider reports failed, undelivered or cancelled | Preserve the accepted attempt and investigate its provider reference through authorized institutional procedures. No automatic resend occurs. |
| Needs review after an uncertain request | The provider may have accepted the request before a timeout. The worker holds it rather than risking a duplicate. |
| Conflicting provider receipts | Contradictory terminal observations are retained as a conflict; the earlier receipt is not overwritten. Investigate, without automatic resend. |

Reopen the message or choose **Refresh text delivery receipts** for current provider observations. Ordinary progress counts accepted campaign sends separately from those observations. Late callbacks do not retroactively change an uncertain campaign attempt into a confirmed send. Use the existing reasoned delivery-review workflow, canceling active delivery authorization first. It records an evidence-based administrative decision or closes without resending; neither action sends a message. A provider failure is not automatically eligible for a different administrative transport result.

Callbacks authenticate every submitted field against the exact public URL and account token, then check the service, delivery reference, original mobile lookup and known provider message reference. Duplicates and stale progress cannot repeat sending or roll a terminal receipt backward. Incoming message bodies and raw provider responses are not retained or logged.

## Server operation and data boundaries

Apply the portable additive migration through the configured server PHP interpreter:

```sh
php codex migrate:up 20261130000002
```

Use the existing once-a-minute Codefy scheduler described in [Communications](communications.md#server-setup). It registers the channel-independent bounded worker, without enabling SMS or authorizing drafts:

```sh
php codex sis:communications:send --apply --limit=10
```

Run that command only when deliberately processing authorized messages. Omitting `--apply` displays usage without sending. It examines at most ten authorizations, attempts one to twenty deliveries per invocation (default ten) and stops starting work after thirty seconds. Provider requests have finite connection/total timeouts, fixed HTTPS destinations, bounded response sizes and no automatic retries. Do not run a worker against real recipients as a test.

Provider settings, current consent and minimal protected delivery bindings/receipts are ordinary revision-checked operational records. They do not change profile contact history, grades, financial decisions or the sole authoritative event journal. Required actor/action metadata audits commit with browser changes; provider STOP is recorded as provider suppression, not a fictional staff action. Delivery evidence retains the original consent policy, actor/account binding, verification reference and times without retaining the phone or verification code in the delivery binding. Current preference removal and institutional retention/custody of earlier delivery evidence are separate concerns; encrypted backups and provider-held copies follow their own policies.

Browser mutations retain normal CSRF protection. Only the two exact, signed provider POST endpoints bypass that browser boundary; malformed, forged, oversized or ambiguous callback bodies are rejected. STOP remains reachable during maintenance. Private responses are no-store, debug collectors stay suppressed, and numbers, codes, tokens, message bodies and upstream responses are absent from browser storage, metadata logs and queued-job payloads. There is no new report, notification category, event journal or historical backfill.
