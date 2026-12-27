/* Connected people, account maintenance and admissions review. No private browser storage. */
window.createWorkspacePeople = function (ui) {
    "use strict";
    const matriculationLabels = JSON.parse(document.getElementById('matriculation-labels')?.textContent || '{}');
    const queueLabels = JSON.parse(document.getElementById('admission-office-queue-labels').textContent);
    const {
        node,
        request,
        task,
        openDrawer,
        buildForm,
        formData,
        notify,
        can,
        openPerson,
        badge,
        flow,
        historyPanel,
        recordSummary,
        actionMenu,
    } = ui;
    const button = (label, callback, style = "btn-outline-primary") =>
        node(
            "button",
            {
                type: "button",
                class: `btn ${style}`,
                onclick: (event) => task(callback, event.currentTarget),
            },
            label,
        );
    const personId = (person) => person.id.value;

    async function editIdentityNames(person, host, callbacks, directory = false) {
        if (host.identityEditor) {
            host.querySelector('input')?.focus();
            return host.identityEditor;
        }
        const labels = window.profileRequestLabels;
        const id = personId(person);
        const record = await request(`/sis/ui/people/${id}/profile/`);
        if (!window.privateWorkflowActive(host)) return null;
        if (record.person.id?.value !== id) throw Object.assign(new Error(), { status: 403 });
        const fields = [['given_name', labels.given_name], ['family_name', labels.family_name],
            ['reason', labels.reason, 'textarea']];
        const preset = { given_name: record.person.givenName, family_name: record.person.familyName, reason: '' };
        if (directory) {
            fields.push(['directory_restricted', labels.directory, 'checkbox']);
            preset.directory_restricted = record.person.directoryRestricted;
        }
        const form = await buildForm(fields, preset, { layout: 'people' });
        if (!window.privateWorkflowActive(host)) return null;
        form.elements.reason.maxLength = 1000;
        const status = node('p', { role: 'status', class: 'form-text' });
        let closed = false;
        const dirty = () => fields.some(([key, , type]) =>
            (type === 'checkbox' ? form.elements[key].checked : form.elements[key].value) !== preset[key]);
        const editor = { beforeLeave: () => {
            if (closed || (!writer.pending && !dirty())) return true;
            status.textContent = labels.names_draft;
            form.querySelector('input')?.focus(); return false;
        } };
        host.identityEditor = editor;
        const cancel = button(directory ? labels.back_person : labels.cancel_names, () => {
            if (writer.pending) return;
            closed = true; host.identityEditor = null; host.replaceChildren();
            return callbacks.saved();
        }, 'btn-outline-secondary');
        const save = node('button', { type: 'submit', class: 'btn btn-primary' }, directory ? labels.save_profile : labels.save_names);
        form.append(node('div', { class: 'd-flex flex-wrap gap-2 mt-3' }, save, cancel), status);
        const writer = window.createPrivateProfileAction({ root: form, request, task, status,
            onDenied: error => { closed = true; host.identityEditor = null; callbacks.denied(error); },
        });
        writer.attachReceipts({ node, person: id, staff: true }, 'profile', () => record.version);
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (!form.reportValidity()) return;
            const data = { directory_restricted: record.person.directoryRestricted,
                ...formData(form, fields), revision: record.revision };
            writer.submit(data, save, async (original, checking) => {
                if (!checking) await request(`/sis/ui/people/${id}/profile/`, 'POST', original);
                if (!window.privateWorkflowActive(host)) return null;
                return callbacks.current();
            }, async observed => {
                if (!window.privateWorkflowActive(host)) return;
                closed = true; host.identityEditor = null; host.replaceChildren();
                notify(directory ? labels.profile_saved : labels.names_saved);
                await callbacks.saved(observed);
            });
        });
        host.append(form); form.querySelector('input')?.focus();
        return editor;
    }

    function identityWorkflow(body, person) {
        const labels = window.profileRequestLabels;
        const panel = node('section', { class: 'record-section mt-3', 'aria-label': labels.identity_requests });
        let workflow = null;
        const open = button(labels.identity_requests, () => {
            if (workflow) return workflow.compose('identity');
            panel.replaceChildren();
            workflow = window.createPersonProfileRequests({ node, request, task, notify }).mount(
                panel, `/sis/ui/people/${personId(person)}/update-requests/`, {
                    personId: personId(person), staff: true, area: 'identity', openEditor: (area, host, callbacks) =>
                        editIdentityNames(person, host, callbacks),
                },
            );
        });
        panel.append(open); body.append(panel);
        return { beforeLeave: () => workflow?.beforeLeave() ?? true };
    }

    async function editProfile(person) {
        const id = personId(person);
        const labels = window.profileRequestLabels;
        const body = openDrawer(labels.save_profile, person.givenName + ' ' + person.familyName, { personId: id });
        body.append(node('p', { class: 'form-text' }, labels.profile_help));
        return editIdentityNames(person, body, {
            current: () => request(`/sis/ui/people/${id}/profile/`),
            saved: () => openPerson(id),
            denied: () => {},
        }, true);
    }
    async function account(person) {
        const pendingView = openDrawer("Sign-in account", "CONNECTED WORKSPACE", { skipPrivacy: true });
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading record details…"));
        const id = personId(person);
        const record = await request(`/sis/ui/people/${id}/account/`);
        if (!window.privateWorkflowActive(pendingView)) return;
        const body = openDrawer("Sign-in account", "CONNECTED TO THIS PERSON", { personId: id });
        body.append(button("Back to person", () => openPerson(id), "btn-link"));
        body.append(
            node(
                "dl",
                { class: "detail-list" },
                node(
                    "div",
                    {},
                    node("dt", {}, "Username"),
                    node("dd", {}, record.username),
                ),
                node(
                    "div",
                    {},
                    node("dt", {}, "Email address"),
                    node("dd", {}, record.email),
                ),
                node("div", {}, node("dt", {}, "Sign-in access"),
                    node("dd", {}, record.sign_in_enabled ? "Enabled" : "Disabled")),
            ),
        );
        body.append(
            button("Change sign-in email", () =>
                flow(
                    "Save sign-in email",
                    [["email", "Email address", "email"]],
                    `/sis/ui/people/${id}/account/email/`,
                    (data) => ({ ...data, version: record.version }),
                    () => account(person),
                    record,
                    "Changing the address preserves this person’s institutional ID and effective roles.",
                ),
            ),
        );
        body.append(
            button(
                record.is_self ? "Change my password" : "Reset password",
                () => password(person, record),
            ),
        );
        if (!record.is_self) {
            body.append(button(record.sign_in_enabled ? "Disable sign-in" : "Enable sign-in",
                () => signIn(person, record)));
        }
        if (can("admin:access:manage"))
            body.append(
                node(
                    "p",
                    { class: "form-text mt-4" },
                    "Assign effective roles and extra permissions from this person’s Access tab. A sign-in profile does not assign roles.",
                ),
            );
    }
    async function signIn(person, record) {
        const pendingView = openDrawer("Review sign-in access", "CONNECTED WORKSPACE", { skipPrivacy: true });
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading record details…"));
        const id = personId(person);
        const enabled = !record.sign_in_enabled;
        const operation = (await request("/sis/ui/operation-id/")).id;
        if (!window.privateWorkflowActive(pendingView)) return;
        const body = openDrawer(enabled ? "Enable sign-in" : "Disable sign-in", "ACCOUNT ACCESS", { personId: id });
        body.append(button("Back to account", () => account(person), "btn-link"));
        body.append(node("p", {}, enabled
            ? "This person will be able to sign in again with their current password. Earlier sessions and setup links stay invalid."
            : "This blocks new sign-ins and invalidates existing etSIS sessions and linked Moodle launches on their next check. Their person, academic and employment records and roles remain intact."));
        body.append(node("p", { class: "form-text" },
            "This does not change academic standing or independent Moodle password/SSO access."));
        const fields = [["reason", "Reason for sign-in change", "textarea"]];
        const form = await buildForm(fields);
        form.elements.reason.maxLength = 1000;
        const save = node("button", { type: "submit", class: "btn btn-primary" },
            enabled ? "Confirm enable sign-in" : "Confirm disable sign-in");
        form.append(save);
        form.addEventListener("submit", event => {
            event.preventDefault();
            task(async () => {
                if (!form.reportValidity()) return;
                await request(`/sis/ui/people/${id}/account/sign-in/`, "POST", {
                    ...formData(form, fields), sign_in_enabled: enabled,
                    version: record.version, operation_id: operation,
                });
                notify("Sign-in decision saved.");
                await account(person);
            }, save);
        });
        body.append(form);
    }
    async function history(person) {
        const id = personId(person);
        const body = openDrawer("Profile history", `${person.givenName} ${person.familyName}`, { personId: id });
        body.append(button("Back to person", () => openPerson(id), "btn-link"));
        await historyPanel({
            body, endpoint: `/sis/ui/people/${id}/history/`, label: "Recorded profile changes",
            description: "Review recorded changes, newest first. Earlier personal values, private reasons and sign-in credentials are excluded. Recorder names are current account names; original account attribution is retained.",
            unknownText: "Earlier profile history is unknown. Existing details were first observed when tracking began; this does not establish when those details originally became valid.",
            emptyText: "No profile changes have been recorded yet. Existing details remain in the person record; earlier changes are unknown.",
            verify: (data, query) => {
                if (data?.person_id !== id || data.after !== query.after || !Number.isSafeInteger(data.through_version)
                    || data.through_version < query.after
                    || (query.through_version !== undefined && data.through_version !== query.through_version)
                    || typeof data.earlier_history_unknown !== 'boolean' || !Array.isArray(data.items)) return false;
                const available = data.through_version - query.after;
                return data.items.length === Math.min(20, available)
                    && data.next_after === (available > 20 ? query.after + 20 : null)
                    && data.items.every((item, index) => item?.sequence === available - index
                        && Array.isArray(item.fields) && item.fields.every(field => typeof field === 'string'));
            },
            render: item => item.earlier_details_unknown
                ? node("p", { class: "form-text" }, "Existing details were observed here. Earlier changes and their dates are unknown.")
                : node("p", {}, `Fields: ${item.fields.join(", ")}`),
        });
    }
    async function contact(person) {
        const pendingView = openDrawer("Contact information", "CONNECTED WORKSPACE", { skipPrivacy: true });
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading record details…"));
        const id = personId(person);
        const endpoint = `/sis/ui/people/${id}/contact/`;
        async function readContact() {
            const result = await request(endpoint);
            if (result?.person_id !== id || !Number.isSafeInteger(result.version) || result.version < 0
                || typeof result.mailing_managed !== 'boolean'
                || !['preferred_name', 'phone', 'address'].every(key => typeof result[key] === 'string' && result[key].length <= 2000)) {
                throw Object.assign(new Error(), { status: 403 });
            }
            return result;
        }
        let record;
        try { record = await readContact(); }
        catch (error) {
            if (!window.privateWorkflowActive(pendingView)) return;
            if (![401, 403, 404].includes(error.status)) throw error;
            ui.invalidate(pendingView, { retiredTitle: ui.privacyLabels.record_unavailable });
            const message = node('p', { role: 'alert', tabindex: '-1' }, ui.privacyLabels.record_unavailable);
            pendingView.replaceChildren(message); message.focus();
            return;
        }
        if (!window.privateWorkflowActive(pendingView)) return;
        const body = openDrawer(
            "Contact information",
            `${person.givenName} ${person.familyName}`,
            { personId: id },
        );
        body.append(button("Back to person", () => openPerson(id), "btn-link"));
        const fields = [
            ["preferred_name", "Preferred name", "text", "", false],
            ["phone", "Phone number", "tel", "", false],
            ["address", "Mailing address", "textarea", "", false],
        ];
        const form = await buildForm(fields, record);
        for (const [key, length, autocomplete] of [
            ["preferred_name", 80, "nickname"],
            ["phone", 40, "tel"],
            ["address", 500, "street-address"],
        ]) {
            form.elements[key].maxLength = length;
            form.elements[key].autocomplete = autocomplete;
        }
        form.elements.address.readOnly = !!record.mailing_managed;
        const addressHelp = node("p", { class: "form-text", hidden: !record.mailing_managed },
            "This mailing address comes from dated addresses. Use Manage addresses to change it.");
        form.append(addressHelp);
        form.append(
            node(
                "p",
                { class: "form-text" },
                "These details stay connected to this person throughout their studies and employment. Use Manage sign-in account to change their sign-in email.",
            ),
        );
        const save = node(
            "button",
            { type: "submit", class: "btn btn-primary" },
            "Save contact information",
        );
        form.append(save);
        const receipts = { node, person: id, staff: true };
        const contactWriter = window.createPrivateProfileAction({ root: form, request, task, onDenied: () => {
            ui.invalidate(body, { retiredTitle: ui.privacyLabels.record_unavailable });
            body.replaceChildren(form);
        } });
        contactWriter.attachReceipts(receipts, 'contact', () => record.version);
        form.addEventListener("submit", event => {
            event.preventDefault();
            if (!form.reportValidity()) return;
            contactWriter.submit({ preferred_name: "", phone: "", address: "", ...formData(form, fields), version: record.version },
                save, async (original, checking) => {
                    if (!checking) await request(endpoint, "POST", original);
                    try {
                        const saved = await readContact();
                        if (saved.version < original.version + (checking ? 1 : 0)) {
                            throw new Error();
                        }
                        return { submitted: original, saved };
                    } catch (error) {
                        if (![401, 403, 404].includes(error.status)) throw Object.assign(new Error(), { status: 503 });
                        throw error;
                    }
                }, ({ submitted, saved }) => {
                    if (!window.privateWorkflowActive(form)) return;
                    record = saved;
                    form.elements.address.readOnly = !!saved.mailing_managed;
                    addressHelp.hidden = !saved.mailing_managed;
                    for (const key of ["preferred_name", "phone", "address"]) {
                        if (form.elements[key].value === submitted[key]) form.elements[key].value = saved[key];
                    }
                    notify("Contact information saved.");
                });
        });
        const contactPanel = (title, description, glyph, content) => node(
            "section",
            { class: "record-contact-panel", "aria-label": title },
            node("div", { class: "record-task-heading" },
                node("span", { class: "icon-soft", "aria-hidden": "true" },
                    node("i", { class: `bi bi-${glyph}` })),
                node("h3", {}, title)),
            node("p", { class: "form-text" }, description),
            content,
        );
        body.append(contactPanel("Contact details", "Maintain the current contact details for this person.", "person-lines-fill", form));
        const addresses = node("div");
        addresses.append(button("Manage addresses", () => window.createPersonAddresses({ node, request, task, notify, receipts, labels: ui.addressRecoveryLabels })
            .open(addresses, `/sis/ui/people/${id}/addresses/`, saved => {
                const revision = saved.contact_revision;
                if (revision && revision.preferred_name === record.preferred_name && revision.phone === record.phone) {
                    record.version = revision.version;
                    contactWriter.refreshRevision();
                }
                if (saved.mailing_managed) {
                    record.address = saved.mailing_address;
                    record.mailing_managed = true;
                    form.elements.address.value = saved.mailing_address;
                    form.elements.address.readOnly = true;
                    addressHelp.hidden = false;
                }
            })));
        body.append(contactPanel("Addresses", "Maintain dated mailing, home and other addresses without changing the contact draft above.", "geo-alt", addresses));
        const emergency = node("div");
        emergency.append(button("Emergency contacts", () =>
            window.createPersonEmergencyContacts({ node, request, task, notify, receipts, labels: ui.emergencyContactRecoveryLabels })
                .open(emergency, `/sis/ui/people/${id}/emergency-contacts/`)));
        body.append(contactPanel("Emergency contacts", "Maintain the people to contact in an emergency.", "telephone", emergency));
        const photo = node('div');
        let photoEditor = null;
        let contactBody = body;
        const requests = node("div");
        body.append(photo);
        body.append(contactPanel("Profile update requests", "Request missing information and review the person's replies. Profile edits are saved separately.", "chat-left-text", requests));
        window.createPersonProfileRequests({ node, request, task, notify }).mount(
            requests, `/sis/ui/people/${id}/update-requests/`, { personId: id,
                staff: true, showHeading: false,
                onDenied: () => { photoEditor?.dispose(); photoEditor = null; photo.replaceChildren(); },
                openEditor: (area, host, callbacks) => {
                    if (area === 'photo') {
                        if (!photoEditor?.live()) {
                            photo.replaceChildren();
                            photoEditor = window.createPersonPhotos({ node, request, labels: ui.photoLabels })
                                .mount(photo, `/sis/people/${id}/photo/`, { staff: true });
                        }
                        return photoEditor.focus();
                    }
                    if (area === 'identity') return editIdentityNames(person, host, callbacks);
                    // The sign-in email changes only through the sign-in account, after the request is confirmed.
                    if (area === 'email') return account(person);
                    if (area === 'education') {
                        const content = [...contactBody.childNodes];
                        return education(person, () => {
                            contactBody = openDrawer('Contact information', `${person.givenName} ${person.familyName}`, { personId: id });
                            contactBody.append(button('Back to person', () => openPerson(id), 'btn-link'), ...content);
                        });
                    }
                    if (area === 'contact') form.elements.preferred_name.focus();
                    else {
                        const host = area === 'addresses' ? addresses : emergency;
                        const editor = host.querySelector('form');
                        if (editor) (editor.querySelector('input:enabled, textarea:enabled, select:enabled, button:enabled')
                            || editor.querySelector('[role="status"]'))?.focus();
                        else host.querySelector('button')?.click();
                    }
                },
            },
        );


    }
    function educationWorkflow(body, person, open = false, beforeNavigate = () => true) {
        const id = personId(person);
        const area = node('div', { class: 'record-section mt-3' });
        const requests = node('section', { class: 'mt-4', 'aria-label': 'Profile update requests' });
        body.append(area, requests);
        let editor, followUp = null;
        function openRequests() {
            if (followUp) return followUp;
            requests.replaceChildren();
            followUp = window.createPersonProfileRequests({ node, request, task, notify }).mount(
                requests, `/sis/ui/people/${id}/update-requests/`, { personId: id, staff: true, area: 'education', openEditor: requestedArea => {
                    if (requestedArea === 'education') return editor.open();
                    if (beforeNavigate() && editor.beforeLeave() && followUp.beforeLeave()) return contact(person);
                } },
            );
            return followUp;
        }
        requests.append(button('Education update requests', openRequests));
        editor = window.createPersonEducation({ node, request, task, notify, labels: ui.educationRecoveryLabels }).mount(
            area, `/sis/ui/people/${id}/education/`, {
                personId: id, canReview: can('sis:admissions:manage'), open,
                requestUpdate: () => openRequests().compose('education'),
            },
        );
        return { beforeLeave: () => editor.beforeLeave() && (followUp?.beforeLeave() ?? true) };
    }
    function education(person, back = null) {
        const body = openDrawer('Educational background', 'PERSON', { personId: personId(person) });
        let workflow;
        body.append(button(back ? 'Back to contact information' : 'Back to person', () => {
            if (workflow.beforeLeave()) return back ? back() : openPerson(personId(person));
        }, 'btn-link'));
        workflow = educationWorkflow(body, person, true);
    }
    async function password(person, record) {
        const id = personId(person);
        const body = openDrawer(
            record.is_self ? "Change my password" : "Reset sign-in password",
            "ACCOUNT SECURITY",
            { personId: id },
        );
        body.append(
            button("Back to account", () => account(person), "btn-link"),
        );
        body.append(
            node(
                "p",
                { class: "form-text" },
                "Saving invalidates existing sign-in sessions for this account. Use your institution’s approved process to share a reset password; this screen does not email it.",
            ),
        );
        const fields = [
            ...(record.is_self
                ? [["current_password", "Current password", "password"]]
                : []),
            [
                "password",
                `New password (at least ${record.minimum_password_length} characters)`,
                "password",
            ],
            ["confirm_password", "Confirm new password", "password"],
        ];
        const form = await buildForm(fields);
        for (const key of ["password", "confirm_password"]) {
            form.elements[key].minLength = record.minimum_password_length;
            form.elements[key].maxLength = 4096;
            form.elements[key].autocomplete = "new-password";
        }
        if (record.is_self)
            form.elements.current_password.autocomplete = "current-password";
        const save = node(
            "button",
            { type: "submit", class: "btn btn-primary" },
            "Save new password",
        );
        form.append(save);
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                form.elements.confirm_password.setCustomValidity(
                    form.elements.password.value ===
                        form.elements.confirm_password.value
                        ? ""
                        : "The passwords must match.",
                );
                if (!form.reportValidity()) return;
                await request(
                    `/sis/ui/people/${id}/account/password/`,
                    "POST",
                    { ...formData(form, fields), version: record.version },
                );
                form.reset();
                notify(
                    "Password updated. Previous sign-in sessions are invalid.",
                );
                if (record.is_self) location.assign(ui.loginUrl);
                else await account(person);
            }, save);
        });
        form.elements.confirm_password.addEventListener("input", () =>
            form.elements.confirm_password.setCustomValidity(""),
        );
        body.append(form);
    }
    async function application(row, observed = null) {
        const fromQueue = typeof row.followUpBack === 'function' || typeof row.withdrawalBack === 'function';
        const pendingView = openDrawer(queueLabels.review_title, queueLabels.review_eyebrow, fromQueue ? { record: null, skipPrivacy: true } : { skipPrivacy: true });
        pendingView.append(node("p", { role: "status", class: "form-text" }, queueLabels.review_loading));
        let review;
        try {
            review = observed || await request(`/sis/applications/${row.id}/review/`);
            if (!window.privateWorkflowActive(pendingView)) return;
            if (review?.application?.id?.value !== row.id
                || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(review.person?.id?.value)
                || (row.receiptPerson && (row.receiptPerson !== review.person.id.value
                    || row.receiptSubmission !== review.submission?.id))
                || (review.application.personId && review.application.personId.value !== review.person.id.value)
                || (review.linked_student_id !== undefined && !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(review.linked_student_id))
                || typeof review.person.givenName !== 'string' || typeof review.person.familyName !== 'string'
                || typeof review.person.institutionalId?.value !== 'string') {
                throw { status: 403 };
            }
        } catch (error) {
            if (!window.privateWorkflowActive(pendingView)) return;
            const denied = [401,403,404].includes(error.status);
            const notice = node('p', { role: 'alert', tabindex: '-1', class: 'alert alert-warning' },
                denied ? JSON.parse(document.getElementById('workflow-recovery-labels').textContent).denied : queueLabels.review_failed);
            pendingView.replaceChildren(notice);
            if (denied) ui.invalidate(pendingView, { retiredTitle: queueLabels.review_title });
            if (typeof row.reportBack === "function") {
                throw Object.assign(new Error(notice.textContent), { status: error.status });
            }
            if (!denied) {
                const local = (label, run) => button(label, () => window.privateWorkflowActive(pendingView) && run());
                pendingView.append(local(queueLabels.review_retry, () => application(row)));
                if (row.followUpBack) pendingView.append(local(queueLabels.follow_back, row.followUpBack));
                if (row.withdrawalBack) pendingView.append(local(queueLabels.withdrawal_back, row.withdrawalBack));
            }
            const focus = () => { if (window.privateWorkflowActive(pendingView)) notice.focus(); };
            const surface = pendingView.closest('.offcanvas');
            if (surface?.matches('.showing')) surface.addEventListener('shown.bs.offcanvas', focus, { once: true });
            else focus();
            return;
        }
        const app = review.application;
        const person = review.person;
        if (!window.privateWorkflowActive(pendingView)) return;
        const body = openDrawer(
            `${person.givenName} ${person.familyName}`,
            "APPLICATION REVIEW",
            { record: {
                key: `application:${row.id}`, label: `${person.givenName} ${person.familyName}`, run: () => application(row),
                applicant: person.id.value, linkedStudent: can('sis:student:read') ? review.linked_student_id : undefined,
            } },
        );
        body.append(
            recordSummary([
                ["Institutional ID", person.institutionalId.value],
                ["Application status", badge(app.status)],
                [
                    "Program",
                    review.labels
                        ? `${review.labels.program_code} · ${review.labels.program_title}`
                        : "Not available",
                ],
                ["Entry term", review.labels?.term_code ?? "Not available"],
            ]),
        );
        const actions = node("div", {
            class: "inline-actions",
            role: "group",
            "aria-label": "Application tasks",
        });
        const extra = [button("Application history", () => mayLeave() && decisionHistory(row))];
        if (can('sis:admissions:manage') && can('sis:audit:read') && can('sis:history:verify')) {
            const label = ui.historyCheckLabels?.check_application || 'Check application history';
            extra.push(button(label, () => mayLeave() && ui.historyChecks().open('application', row.id, () => application(row))));
        }
        if (can("sis:person:manage"))
            extra.push(button("Open person record", () => mayLeave() && openPerson(person.id.value)));
        if (app.status === "submitted")
            actions.append(
                button("Accept application", () => mayLeave() && decide(row, person.id.value, true), "btn-primary"),
                button("Reject application", () => mayLeave() && decide(row, person.id.value, false), "btn-outline-danger"),
            );
        if (app.status === "accepted")
            actions.append(button("Matriculate student", () => mayLeave() && matriculate(row, person.id.value), "btn-primary"));
        if (
            ["accepted", "rejected"].includes(app.status) &&
            can("sis:admissions:manage") &&
            can("sis:admissions:correct")
        )
            extra.push(button("Correct admissions decision", () => mayLeave() && correctDecision(row, person.id.value, app.status)));
        if (can('sis:admissions:withdraw')) {
            if (['submitted', 'accepted', 'rejected'].includes(app.status)) {
                extra.push(button('Withdraw application', () => mayLeave() && reviewState(row, true)));
            } else if (app.status === 'withdrawn') {
                const returnToReview = button('Return to review', () => mayLeave() && reviewState(row, false), 'btn-primary');
                returnToReview.dataset.recordAction = '';
                actions.append(returnToReview);
            }
        }
        if (app.status === 'submitted' && can('sis:admissions:manage') && can('sis:admissions:correct'))
            extra.push(button(ui.admissionProgramLabels?.title || 'Correct application program', () => mayLeave() && programCorrection(row)));
        if ((app.status === 'accepted' && can('sis:admissions:defer'))
            || (app.status === 'submitted' && can('sis:admissions:correct')))
            extra.push(button(ui.admissionEntryLabels?.entry_title || 'Entry term', () => mayLeave() && entryTerm(row)));
        if (app.status === "matriculated")
            extra.push(button("Matriculation history", () => mayLeave() && matriculationHistory(row, person.id.value)));
        actions.append(
            extra.length === 1
                ? extra[0]
                : actionMenu("More", extra, { context: "More application actions" }),
        );
        body.append(actions);
        const submission = review.submission;
        const casework = node('div', { class: 'record-section mt-3' });
        const workbench = window.createAdmissionCasework({ node, request, task, notify }).mount(casework, row.id,
            { managePresets: can('sis:forms:manage') });
        const documents = node('div', { class: 'record-section mt-3' });
        const documentEditor = window.createAdmissionDocuments({ node, request, task, notify, holdLabels: ui.documentHoldLabels, retentionLabels: ui.documentRetentionLabels,
            uploadLabels: ui.documentUploadRecoveryLabels }).mount(documents, row.id, { staff: true });
        body.append(documents);
        const offerArea = node('div'), withdrawalArea = node('div'); body.append(offerArea, withdrawalArea);
        let background = null, identityUpdates = null, withdrawalEditor = null, answerEditor = null, correctionEditor = null;
        const otherForms = (keepCorrectionDraft = false) => workbench.beforeLeave() && documentEditor.beforeLeave()
            && (background?.beforeLeave() ?? true) && (identityUpdates?.beforeLeave() ?? true)
            && (keepCorrectionDraft || (correctionEditor?.beforeLeave() ?? true));
        const offerEditor = window.createAdmissionOffers({ node, request, task, notify }).mount(offerArea, row.id,
            { staff: true, canIssue: can('sis:admissions:offers'), canPolicy: can('sis:admissions:policy'),
                beforeChange: () => otherForms(true) && (withdrawalEditor?.beforeLeave() ?? true)
                    && (correctionEditor?.beforeLeave(true) ?? true),
                onOutcome: () => { void correctionEditor?.refresh(); } });
        withdrawalEditor = window.createAdmissionWithdrawals({ node, request, task, notify }).mount(withdrawalArea, row.id,
            { staff: true, canResolve: can('sis:admissions:withdraw'), initiallyOpen: row.openWithdrawal === true,
                beforeChange: () => otherForms() && offerEditor.beforeLeave(),
                onOutcome: async result => {
                    if (result.application_status !== app.status && body.isConnected && mayLeave()) await application(row);
                    else { try { await offerEditor.refresh(); } catch { notify('Request saved. Reopen the offer to refresh its status.'); } }
                } });
        function mayLeave(keepCorrectionDraft = false, readingCorrection = false) {
            return otherForms(keepCorrectionDraft) && offerEditor.beforeLeave() && (withdrawalEditor?.beforeLeave() ?? true)
                && ((readingCorrection ? answerEditor?.beforeSiblingRead() : answerEditor?.beforeLeave()) ?? true);
        }
        const correctionArea = node('div', { class: 'record-section mt-3' }); body.append(correctionArea);
        row.changeRequestState ||= {};
        const correctionReturn = () => { row.openChangeRequests = true; };
        correctionEditor = window.createAdmissionChangeRequests({ node, request, task }).mount(correctionArea, row.id,
            { staff: true, state: row.changeRequestState, initiallyOpen: row.openChangeRequests === true,
                beforeOpen: () => mayLeave(true),
                beforeRead: () => mayLeave(true, true),
                correctProgram: app.status === 'submitted' && can('sis:admissions:correct')
                    ? () => { correctionReturn(); return programCorrection(row); } : null,
                correctEntry: app.status === 'submitted' && can('sis:admissions:correct')
                    ? () => { correctionReturn(); return entryTerm(row); } : null,
                deferEntry: app.status === 'accepted' && can('sis:admissions:defer')
                    ? () => { correctionReturn(); return entryTerm(row); } : null,
                reviewChecklist: () => workbench.open(),
                reviewDocuments: () => documentEditor.open(),
                reviewHistory: () => { correctionReturn(); return decisionHistory(row); },
                reviewMatriculation: app.status === 'matriculated'
                    ? () => { correctionReturn(); return matriculationHistory(row, person.id.value); } : null,
                reviewOffer: () => offerEditor.open(),
                reviewAnswers: submission ? () => answerEditor?.focus() : null });
        if (typeof row.followUpBack === "function") body.prepend(
            button(queueLabels.follow_back, () => mayLeave() && row.followUpBack()),
        );
        if (typeof row.withdrawalBack === 'function') body.prepend(
            button(queueLabels.withdrawal_back, () => mayLeave() && row.withdrawalBack()),
        );
        if (typeof row.reportBack === "function") body.prepend(
            button("Back to report", () => mayLeave() && row.reportBack()),
        );
        if (can('sis:communications:manage') && can('sis:person:manage')) actions.prepend(
            button('Message applicant', () => ui.messageRecord('application', row.id, () => application(row), body,
                mayLeave)),
        );
        body.append(window.createReviewGuidance({ node }, window.capturedReviewGuidance.admissions(review), {
            checklist: { label: 'Go to checklist', find: () => casework.querySelector('button') },
            documents: { label: 'Go to documents', find: () => documents.querySelector('button') },
            offer: { label: 'Go to admission offer', find: () => offerArea.querySelector('button') },
        }));
        body.append(casework);
        if (can('sis:person:manage')) {
            background = educationWorkflow(body, person, false, mayLeave);
            identityUpdates = identityWorkflow(body, person);
        }
        if (submission) {
            const section = node('section', { class: 'record-section' });
            body.append(section);
            answerEditor = window.createApplicationRevisions({ node, request, task, notify }).mount(section, row.id,
                { staff: true, canAmend: can('sis:admissions:amend'), initiallyOpen: true, submissionId: submission.id,
                    onReadDenied: () => {
                        if (!window.privateWorkflowActive(body)) return;
                        const labels = JSON.parse(document.getElementById('workflow-recovery-labels').textContent);
                        const warning = node('p', { role: 'alert', tabindex: '-1', class: 'alert alert-warning' }, labels.denied);
                        ui.invalidate(body, { retiredTitle: queueLabels.review_title });
                        body.replaceChildren(warning);
                        warning.focus();
                    },
                    beforeChange: () => otherForms(true) && offerEditor.beforeLeave() && (withdrawalEditor?.beforeLeave() ?? true) });
        } else
            body.append(
                node(
                    "p",
                    { class: "record-section" },
                    "This application was entered directly. No application-form answers are attached.",
                ),
            );
    }
    function programCorrection(row) {
        const labels = ui.admissionProgramLabels;
        const body = openDrawer(labels.title, labels.context);
        let editor = null;
        body.append(button(labels.back, () => (editor?.beforeLeave() ?? true) && application(row)));
        editor = window.createAdmissionProgram({ node, request, task, notify, labels }).mount(body, row.id,
            { onComplete: observed => application(row, observed) });
    }
    function entryTerm(row) {
        const body = openDrawer(ui.admissionEntryLabels?.entry_title || 'Entry term', ui.admissionEntryLabels?.entry_context || 'ADMISSIONS INTAKE');
        let editor = null;
        body.append(button(ui.admissionEntryLabels?.back_application || 'Back to application', () => (editor?.beforeLeave() ?? true) && application(row)));
        editor = window.createAdmissionEntry({ node, request, task, notify, labels: ui.admissionEntryLabels }).mount(body, row.id,
            { onComplete: observed => application(row, observed) });
    }
    function admissionOutcome(row, person, accept, preset = {}, previous = null) {
        return window.createAdmissionOutcome({ node, request, task, notify, openDrawer, buildForm, formData,
            labels: ui.admissionDecisionLabels, evidenceLabels: ui.admissionEvidenceLabels, onReturn: () => application(row),
            onComplete: observed => application(row, observed) }).open(row.id, person, accept, preset, previous);
    }
    function decide(row, person, accept, preset = {}) {
        return admissionOutcome(row, person, accept, preset);
    }
    function correctDecision(row, person, currentStatus, preset = {}) {
        return admissionOutcome(row, person, currentStatus !== 'accepted', preset, currentStatus);
    }
    async function reviewState(row, withdraw, preset = {}) {
        const title = withdraw ? 'Withdraw application' : 'Return to review';
        const description = withdraw
            ? 'Close this application before matriculation. Earlier decisions and documents remain in history.'
            : 'Return this withdrawn application for a fresh decision. This does not restore an earlier acceptance or reopen submitted answers.';
        const body = openDrawer(title, 'ADMISSIONS REVIEW');
        body.append(button('Back to application', () => application(row)), node('p', {}, description));
        const status = node('p', { role: 'status' }); body.append(status);
        const decisions = window.createPrivateDecisionControls({ node, task, root: body, status });
        const fields = [['reason', 'Reason for this change', 'textarea']];
        const form = await buildForm(fields, preset, { layout: 'decision_reason' });
        if (!window.privateWorkflowActive(body)) return;
        form.elements.reason.required = true; form.elements.reason.maxLength = 10000;
        const controls = node('fieldset', {}, node('legend', { class: 'visually-hidden' }, title));
        controls.append(...form.childNodes); form.append(controls);
        const review = node('button', { type: 'submit', class: 'btn btn-primary' }, 'Review change');
        controls.append(review); body.append(form);
        form.addEventListener('submit', event => { event.preventDefault(); task(async () => {
            if (controls.disabled || !form.reportValidity()) return;
            const data = formData(form, fields); controls.disabled = true;
            try {
                const preview = await decisions.guard(() => request(`/sis/applications/${row.id}/review-state/review/`, 'POST', { ...data, withdraw }));
                if (!window.privateWorkflowActive(form)) return;
                const confirmation = openDrawer(withdraw ? 'Confirm withdrawal' : 'Confirm return to review', 'REVIEWED CHANGE');
                const heading = node('h3', { tabindex: '-1' }, `${preview.person.given_name} ${preview.person.family_name}`);
                const revise = button('Revise change', () => reviewState(row, withdraw, data));
                const confirmationStatus = node('p', { role: 'status' }); confirmation.append(confirmationStatus);
                const confirmationActions = window.createPrivateDecisionControls({ node, task, root: confirmation, status: confirmationStatus });
                confirmation.append(revise, heading,
                    node('p', {}, `Institutional ID: ${preview.person.institutional_id}`),
                    node('p', {}, `${preview.source.program_code} · ${preview.source.program_title} · ${preview.source.entry_term_code}`),
                    node('p', {}, `${preview.previous_status} → ${preview.status}. Effective on confirmation: ${preview.effective_on}.`),
                    node('p', {}, description),
                    node('p', { class: 'form-text' }, 'The person account and any separate student record remain unchanged.'));
                const confirm = confirmationActions.mount(confirmation, { label: withdraw ? 'Confirm withdrawal' : 'Confirm return to review', revise: [revise],
                    commit: async () => {
                        await request(`/sis/applications/${row.id}/review-state/commit/`, 'POST', { review_token: preview.review_token });
                        if (!window.privateWorkflowActive(confirmation)) return null;
                        return request(`/sis/applications/${row.id}/review/`);
                    }, saved: async observed => {
                        notify(withdraw ? 'Application withdrawn.' : 'Application returned for a fresh review.');
                        if (window.privateWorkflowActive(confirmation)) await application(row, observed);
                    },
                });
                if (withdraw) { confirm.classList.remove('btn-primary'); confirm.classList.add('btn-danger'); }
                heading.focus();
            } finally { controls.disabled = false; }
        }, review); });
    }
    function decisionHistory(row) {
        const labels = JSON.parse(document.getElementById('admission-history-labels').textContent);
        const body = openDrawer(labels.title, labels.context, { record: null, skipPrivacy: true });
        return window.createAdmissionHistory({ node, request, task, container: body, application: row.id,
            onReturn: () => application(row) });
    }
    function matriculationEditor(row) {
        return window.createAdmissionMatriculation({ node, request, task, notify, openDrawer, buildForm, formData,
            labels: matriculationLabels, onReturn: () => application(row), onComplete: observed => application(row, observed) });
    }
    function matriculate(row, person, preset = {}) {
        return matriculationEditor(row).open(row.id, person, preset);
    }
    function matriculationHistory(row, person) {
        return matriculationEditor(row).history(row.id, person);
    }
    function documentRetention() {
        const labels = ui.documentRetentionLabels || {};
        const body = openDrawer(labels.retention || 'Document retention', labels.settings_heading || 'ADMISSIONS SETTINGS');
        let editor = null;
        body.append(button(labels.back_admissions || 'Back to Admissions', () => (editor?.beforeLeave() ?? true) && ui.closeDrawer(), 'btn-link'));
        editor = window.createAdmissionRetention({ node, request, task, notify, labels }).mountPolicy(body);
    }
    function admissionPolicy() {
        const body = openDrawer('Admissions policy', 'INSTITUTIONAL SETUP');
        let editor = null;
        body.append(button('Back to Admissions', () => (editor?.beforeLeave() ?? true) && ui.closeDrawer(), 'btn-link'));
        editor = window.createAdmissionPolicy({ node, request, task, notify }).mount(body);
    }
    function withdrawalQueue(state = null) {
        const body = openDrawer(queueLabels.withdrawal_title, queueLabels.queue_eyebrow, { skipPrivacy: true, record: null });
        body.append(button(queueLabels.admissions_back, ui.closeDrawer, 'btn-link'));
        window.createAdmissionWithdrawals({ node, request, task, notify }).queue(body,
            (row, accepted) => application({ ...row, withdrawalBack: () => withdrawalQueue(accepted) }), state, { can, privacyLabels: ui.privacyLabels });
    }
    function caseQueue(state = null) {
        const body = openDrawer(queueLabels.follow_title, queueLabels.queue_eyebrow, { skipPrivacy: true, record: null });
        body.append(button(queueLabels.admissions_back, ui.closeDrawer, 'btn-link'));
        window.createAdmissionCasework({ node, request, task, notify }).queue(body,
            (row, accepted) => application({ ...row, followUpBack: () => caseQueue(accepted) }), state, { can, privacyLabels: ui.privacyLabels });
    }
    // Requests ready for staff review across people: routing details only; the wording stays on the person.
    function profileReviewQueue(before = null) {
        const labels = window.profileRequestLabels;
        const body = openDrawer(labels.review_queue, 'PEOPLE', { skipPrivacy: true, record: null });
        const status = node('p', { role: 'status', class: 'form-text', tabindex: '-1' }, labels.identity_loading);
        const list = node('ul', { class: 'list-unstyled', 'aria-label': labels.review_queue });
        const pages = node('nav', { class: 'd-flex flex-wrap gap-2', 'aria-label': labels.profile_pages });
        body.append(node('p', { class: 'form-text' }, labels.review_queue_help), status, list, pages);
        // One listed person's directory notice at a time, only for readers who also hold student read.
        const privacy = window.createStudentPrivacyChecks({ node, request, can, privacyLabels: ui.privacyLabels }, body,
            root => window.privateWorkflowActive(root));
        if (privacy) body.append(privacy.panel);
        const validId = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
        const text = value => typeof value === 'string' && value.length > 0 && value.length <= 191;
        const valid = result => result && result.before === before && Array.isArray(result.items) && result.items.length <= 10
            && (result.next_before === null || validId(result.next_before))
            && result.items.every((row, index) => validId(row?.id) && (!before || row.id < before)
                && (!index || row.id < result.items[index - 1].id) && text(row.area_label)
                && ['owner', 'staff'].includes(row.origin) && typeof row.owner_changed === 'boolean'
                && validId(row.person?.id) && text(row.person.given_name) && text(row.person.family_name)
                && text(row.person.institutional_id));
        return task(async () => {
            let result;
            try {
                result = await request('/sis/ui/profile-review-requests/' + (before ? `?before=${encodeURIComponent(before)}` : ''));
            } catch (error) {
                if (!window.privateWorkflowActive(body)) return;
                status.setAttribute('role', 'alert');
                status.textContent = [401, 403, 404].includes(error.status) ? ui.privacyLabels.record_unavailable : labels.review_failed;
                if (![401, 403, 404].includes(error.status)) pages.append(button(labels.review_retry, () => profileReviewQueue(before)));
                status.focus();
                return;
            }
            if (!window.privateWorkflowActive(body)) return;
            if (!valid(result)) {
                ui.invalidate(body, { retiredTitle: ui.privacyLabels.record_unavailable });
                return;
            }
            privacy?.clear();
            list.replaceChildren(...result.items.map(row => node('li', { class: 'border rounded p-3 mb-2' },
                node('h3', { class: 'h6 mb-1' }, `${row.person.given_name} ${row.person.family_name}`),
                node('p', { class: 'mb-1 text-break' }, [row.person.institutional_id, row.area_label,
                    labels.review_origin[row.origin], ...(row.owner_changed ? [labels.review_account_changed] : []),
                    row.ready_at ? new Date(row.ready_at).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }) : '']
                    .filter(Boolean).join(' · ')),
                node('div', { class: 'd-flex flex-wrap gap-2' },
                    button(labels.review_open, () => contact({ id: { value: row.person.id },
                        givenName: row.person.given_name, familyName: row.person.family_name })),
                    ...(privacy ? [privacy.button(row.person.id, `${row.person.given_name} ${row.person.family_name}`,
                        { profileReview: true })] : [])))));
            if (!result.items.length) list.append(node('li', {}, labels.review_empty));
            if (before) pages.append(button(labels.review_first, () => profileReviewQueue(null)));
            if (result.next_before) pages.append(button(labels.review_older, () => profileReviewQueue(result.next_before)));
            status.textContent = labels.review_loaded;
        });
    }
    return { editProfile, account, contact, education, history, application, caseQueue, admissionPolicy, documentRetention, withdrawalQueue, profileReviewQueue };
};
