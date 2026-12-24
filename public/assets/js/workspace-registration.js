/* Staff batch registration: explicit review, atomic confirmation and durable retry receipts. */
window.createWorkspaceRegistration = function (ui) {
    "use strict";
    const {
        node,
        request,
        task,
        table,
        money,
        recordSummary,
        buildForm,
        openDrawer,
        refreshDirectory,
    } = ui;
    const configNode = document.getElementById('workspace-config');
    const creditLabels = configNode ? JSON.parse(configNode.textContent).credit_policy_labels || {} : {};
    const auditLabels = configNode ? JSON.parse(configNode.textContent).course_auditing_labels || {} : {};
    const creditText = (key, fallback) => creditLabels[key] || fallback;
    const notificationLabels = configNode ? JSON.parse(configNode.textContent).notification_labels || {} : {};
    const waitlistLabels = configNode ? JSON.parse(configNode.textContent).waitlist_labels || {} : {};
    const offerLabels = configNode ? JSON.parse(configNode.textContent).waitlist_staff_labels || {} : {};
    const openRegistration = (title, eyebrow, studentId = null) => {
        const body = node("div", { class: "registration-workbench" });
        openDrawer(title, eyebrow, { studentId }).append(body);
        return body;
    };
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
    const grid = (headers, rows, caption) =>
        node(
            "div",
            {
                class: "table-responsive",
                tabindex: "0",
                role: "region",
                "aria-label": caption,
            },
            table(headers, rows, caption),
        );
    const schedule = window.createRegistrationSchedule({ node });
    const change = window.createSectionChange({
        onDenied: ui.onDenied,
        node, task,
        request,
        money,
        button: (label, action, primary) =>
            button(label, action, primary ? "btn-primary" : "btn-outline-primary"),
        open: (title, student) => openRegistration(title, "REVIEWED SECTION CHANGE", student),
    });
    const sectionChangeLabels = () => JSON.parse(document.getElementById('registration-change-labels').textContent);
    const receiptId = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    function savedSectionChange(result, back, selected = null, recovered = false) {
        const labels = sectionChangeLabels();
        const body = openRegistration(labels.staff_change_saved, "REGISTRATION RECEIPT", result.student_id);
        const links = [
            [result.removed_enrollment_id, labels.staff_change_original_history],
            [result.enrollment_id, labels.staff_change_replacement_history],
        ].map(([attempt, label]) => button(label, () => {
            if (!window.privateWorkflowActive(body)) return;
            return history(result.student_id, () => savedSectionChange(result, back, attempt), '', [], attempt, attempt,
                { backLabel: labels.staff_change_back_receipt });
        }));
        const status = node("p", { role: "status", tabindex: "-1" }, labels.staff_change_together);
        body.append(
            status,
            node('p', {}, window.describeSavedSectionChangeCredits(result, labels)),
            node('section', { 'aria-label': labels.saved_change_charges },
                node('h3', { class: 'h6' }, labels.saved_change_charges),
                node('ul', {}, ...window.describeSavedSectionChangeCharges(result.financial, labels, money)
                    .map(line => node('li', {}, line)))),
            node("p", {}, labels.change_reference, " ", node("code", {}, result.change_id)),
            node("div", { class: "d-flex flex-wrap gap-2" }, ...links, button(labels.staff_drop_back, back)),
        );
        if (selected !== null) links[selected === result.removed_enrollment_id ? 0 : 1].focus({ preventScroll: true });
        else if (recovered) status.focus({ preventScroll: true });
    }
    function findStudentRegistrationReceipt(student, back, kind) {
        const labels = sectionChangeLabels();
        const types = {
            registration: {
                title: labels.staff_registration_find, reference: labels.registration_reference, check: labels.registration_check,
                loading: labels.registration_lookup_loading, missing: labels.staff_registration_missing, failed: labels.registration_lookup_failed,
                path: id => `/sis/students/${student}/registration-receipts/${id}/`,
                matches: (result, id) => window.validSingleRegistrationReceipt(result, student, id),
                show: result => savedSingleRegistration(result, back),
            },
            schedule: {
                title: labels.staff_schedule_find, reference: labels.schedule_reference, check: labels.schedule_check,
                loading: labels.schedule_lookup_loading, missing: labels.staff_schedule_missing, failed: labels.schedule_lookup_failed,
                path: id => `/sis/students/${student}/schedule-receipts/${id}/`,
                matches: (result, id) => window.validRegistrationPlanReceipt(result, student, id),
                show: result => savedSchedule(result, back),
            },
            change: {
                title: labels.staff_change_find, reference: labels.change_reference, check: labels.change_check,
                loading: labels.loading, missing: labels.staff_change_not_found, failed: labels.staff_change_read_failed,
                path: id => `/sis/students/${student}/section-change-receipts/${id}/`,
                matches: (result, id) => result?.change_id === id && result.student_id === student
                    && receiptId(result.removed_enrollment_id) && receiptId(result.enrollment_id)
                    && result.removed_enrollment_id !== result.enrollment_id
                    && result.cash_refund_issued === false && window.validSavedSectionChangeCredits(result)
                    && window.validSavedSectionChangeCharges(result.financial),
                show: result => savedSectionChange(result, back, null, true),
            },
        };
        const type = types[kind];
        const body = openRegistration(type.title, "REGISTRATION RECEIPT", student);
        window.mountStudentRegistrationReceipt(ui, body, type, back);
    }
    const findSectionChange = (student, back) => findStudentRegistrationReceipt(student, back, 'change');
    const findSchedule = (student, back) => findStudentRegistrationReceipt(student, back, 'schedule');
    const findSingle = (student, back) => findStudentRegistrationReceipt(student, back, 'registration');
    function savedSingleRegistration(result, back, focusHistory = false, returnLabel = null) {
        const labels = sectionChangeLabels(), row = result.registrations[0];
        const body = openRegistration(labels.staff_registration_saved, "REGISTRATION RECEIPT", row.student_id);
        const status = node('p', { role: 'status', tabindex: '-1' },
            row.created ? labels.staff_registration_created : labels.staff_registration_existing);
        const action = button(labels.staff_registration_history, () => {
            if (!window.privateWorkflowActive(body)) return;
            return history(row.student_id, () => savedSingleRegistration(result, back, true, returnLabel),
                '', [], row.enrollment_id, row.enrollment_id, { backLabel: labels.staff_registration_back });
        });
        body.append(status, row.registered_milli === undefined ? null : node('p', {}, window.registeredQuantityText(row, labels)),
            node('p', { class: 'text-break' }, labels.registration_reference + ' ',
            node('code', {}, result.batch_id)), node('div', { class: 'd-flex flex-wrap gap-2' },
            action, button(returnLabel || labels.staff_drop_back, back)));
        (focusHistory ? action : status).focus({ preventScroll: true });
    }
    function savedSchedule(result, back, sectionLabels = null, again = null, selected = null, returnLabel = null) {
        const labels = sectionChangeLabels();
        const body = receipt(result, again || back, again ? labels.staff_schedule_another : returnLabel ?? labels.staff_drop_back);
        const actions = result.registrations.map((row, index) => {
            const section = sectionLabels?.get(row.section_id) ?? labels.staff_schedule_number.replace('{number}', index + 1);
            return button(labels.staff_schedule_history.replace('{section}', section), () => {
                if (!window.privateWorkflowActive(body)) return;
                return history(result.student_id, () => savedSchedule(result, back, sectionLabels, again, index, returnLabel),
                    '', [], row.enrollment_id, row.enrollment_id, { backLabel: labels.staff_schedule_back });
            });
        });
        const summary = node('p', { role: 'status', tabindex: '-1' }, labels.schedule_receipt_ready);
        body.prepend(summary);
        body.append(node('ul', {}, ...actions.map((action, index) => node('li', { class: 'mb-2' },
            action, ' ', window.registeredQuantityText(result.registrations[index], labels)))),
            again ? button(labels.staff_drop_back, back, 'btn-link') : null);
        (selected === null ? summary : actions[selected]).focus({ preventScroll: true });
        return body;
    }
    async function changeSection(student, from, enrollment, back) {
        await change({
            student,
            from,
            enrollment,
            baseUrl: "/sis/section-changes/",
            readReceipt: id => request(`/sis/students/${student}/section-change-receipts/${id}/`),
            onBack: back,
            onComplete: async result => {
                savedSectionChange(result, back);
                await refreshDirectory();
            },
        });
    }
    async function windowPolicy(term, back) {
        const body = openRegistration("Term registration policy", "DETAILS → REVIEW → PUBLISH");
        const base = `/sis/terms/${term}/registration-window/`;
        const saved = await request(base);
        if (!body.isConnected) return;
        const local = (value) => {
            if (!value) return "";
            const date = new Date(value.replace(" ", "T") + (value.includes("T") ? "" : "Z")),
                pad = (number) => String(number).padStart(2, "0");
            return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}:${pad(date.getSeconds())}`;
        };
        const fields = [
            ["opens_at", "Registration opens", "datetime-local"],
            ["closes_at", "Registration closes", "datetime-local"],
            ["course_limit", "Maximum registered courses", "number"],
            ["reason", "Reason for publication", "textarea"],
        ];
        const form = await buildForm(
            fields,
            {
                opens_at: local(saved.definition?.opens_at),
                closes_at: local(saved.definition?.closes_at),
                course_limit: saved.definition?.course_limit ?? "",
            },
            { layout: "registration_window" },
        );
        if (!body.isConnected) return;
        form.elements.opens_at.step = "1";
        form.elements.closes_at.step = "1";
        form.elements.course_limit.min = "1";
        form.elements.course_limit.max = "1000";
        form.elements.reason.maxLength = 1000;
        const status = node("p", { role: "status", class: "form-text" });
        let view = 0;
        const summary = (definition) =>
            recordSummary([
                ["Term", definition.term_code],
                ["Opens", new Date(definition.opens_at.replace(" ", "T") + "Z").toLocaleString()],
                ["Closes", new Date(definition.closes_at.replace(" ", "T") + "Z").toLocaleString()],
                ["Course limit", definition.course_limit],
                ["Publication timezone", definition.timezone],
            ]);
        const instant = value => typeof value === "string" && /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(value)
            ? Date.parse(value.replace(" ", "T") + "Z") : NaN;
        const receipts = window.createRegistrationPolicyReceipts(ui, body, base,
            ({ definition: d, version }) => version > 0 && d?.term_id === term
                && typeof d.term_code === "string" && d.term_code.trim() && typeof d.timezone === "string" && d.timezone.trim()
                && Number.isInteger(d.course_limit) && d.course_limit > 0 && d.course_limit <= 1000
                && instant(d.opens_at) <= instant(d.closes_at),
            receipt => summary(receipt.definition), () => windowPolicy(term, back), {
                sameDefinition: (first, second) => ["term_id", "term_code", "timezone", "opens_at", "closes_at", "course_limit"]
                    .every(field => first[field] === second[field]),
            });
        function edit() {
            view++;
            body.replaceChildren(
                node("h3", { class: "h5" }, saved.term.code),
                node('p', { class: 'alert alert-info' }, notificationLabels.window_policy_help),
                node(
                    "p",
                    { class: "form-text" },
                    `Times use your browser timezone: ${Intl.DateTimeFormat().resolvedOptions().timeZone}. Exact UTC instants are retained. Authorized staff keep their existing registration-window override; course limits still apply.`,
                ),
                node(
                    "p",
                    { class: "alert alert-info" },
                    saved.published
                        ? `Published revision ${saved.version}. New publications govern future registrations; earlier enrollment decisions stay unchanged.`
                        : "No publication is recorded. Existing setup, if present, has unknown earlier approval history.",
                ),
                form,
                status,
                receipts.finder(),
                button("Policy history", history),
                button(
                    "Back to term",
                    () => {
                        view++;
                        return back();
                    },
                    "btn-link",
                ),
            );
        }
        function history() {
            const version = ++view;
            const entries = node("div");
            const notice = node("p", { role: "status", tabindex: "-1", class: "form-text" });
            const add = (data) => {
                for (const item of data.items)
                    entries.append(
                        node(
                            "section",
                            { class: "border rounded p-3 mb-3" },
                            node("h3", { class: "h5" }, `Revision ${item.version}`),
                            summary(item.definition),
                            node("p", { class: "form-text" }, `Recorded ${item.recorded_at}`),
                            item.observed_previous
                                ? node(
                                      "p",
                                      {},
                                      "Earlier setup was observed here. Its original approval time and author are unknown.",
                                  )
                                : null,
                        ),
                    );
            };
            let cursor = null, through = null, last = 0;
            const more = button("More history", load);
            const retry = button(notificationLabels.window_history_retry, load);
            more.hidden = retry.hidden = true;
            async function load() {
                more.disabled = retry.disabled = true;
                try {
                    const page = await receipts.guard(async () => receipts.verifyHistory(
                        await request(base + "page/", "POST", cursor === null ? {} : { cursor }),
                        { term_id: term }, cursor, through, last,
                    ));
                    if (!receipts.active() || view !== version) return;
                    add(page);
                    through = page.through_version;
                    last += page.items.length;
                    cursor = page.next_cursor;
                    notice.textContent = last === 0 ? "No published policy history." : "";
                    more.hidden = cursor === null;
                    retry.hidden = true;
                } catch (error) {
                    if (!receipts.active() || view !== version) return;
                    notice.textContent = notificationLabels.window_history_unavailable;
                    more.hidden = true;
                    retry.hidden = false;
                    notice.focus();
                } finally {
                    more.disabled = retry.disabled = false;
                }
            }
            body.replaceChildren(
                node("h3", {}, "Registration policy history"),
                notice,
                entries,
                more,
                retry,
                button("Back to policy", edit),
            );
            return load();
        }
        const review = node(
            "button",
            { type: "submit", class: "btn btn-primary" },
            "Review policy",
        );
        form.append(node("div", { class: "record-form-actions" }, review));
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!form.reportValidity()) return;
                const version = ++view;
                const input = () => ({
                    opens_at: new Date(form.elements.opens_at.value)
                        .toISOString()
                        .replace(".000Z", "+00:00"),
                    closes_at: new Date(form.elements.closes_at.value)
                        .toISOString()
                        .replace(".000Z", "+00:00"),
                    course_limit: Number(form.elements.course_limit.value),
                    reason: form.elements.reason.value,
                    version: saved.version,
                });
                const sent = input();
                const result = await receipts.guard(() => request(base + "review/", "POST", sent));
                if (!receipts.active() || view !== version) return;
                if (JSON.stringify(input()) !== JSON.stringify(sent)) {
                    status.textContent = "Your fields changed. Review the current values again.";
                    return;
                }
                const matches = ({ definition: d }) => d.term_code === saved.term.code
                    && instant(d.opens_at) === Date.parse(sent.opens_at)
                    && instant(d.closes_at) === Date.parse(sent.closes_at) && d.course_limit === sent.course_limit
                    && d.timezone === result.definition.timezone;
                if (!receipts.reviewable(result) || result.version !== saved.version + 1 || !matches(result)) {
                    status.textContent = notificationLabels.publication_missing;
                    return;
                }
                body.replaceChildren(
                    node("h3", {}, "Review registration policy"),
                    summary(result.definition),
                    node("p", {}, "Completed registrations and charges keep their original facts."),
                    node("p", {}, `Reason: ${sent.reason}`),
                );
                receipts.confirm(result, button("Revise", edit), "Publish policy", matches);
            }, review);
        });
        edit();
    }
    /** A term's waitlist seat offer windows: steps, reason, review, publish, receipts and history. */
    async function offerWindows(term, back) {
        const w = offerLabels;
        const body = openRegistration(w.term_windows_title, w.term_windows_eyebrow);
        const base = `/sis/terms/${term}/waitlist-offer-windows/`;
        const saved = await request(base);
        if (!body.isConnected) return;
        const utc = value => typeof value === "string" && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(value)
            && Number.isFinite(Date.parse(value));
        const validSteps = steps => Array.isArray(steps) && steps.length >= 1 && steps.length <= 5
            && steps.every((step, index) => step && Number.isInteger(step.offer_hours) && step.offer_hours >= 1
                && step.offer_hours <= 336 && Object.keys(step).length === (index === 0 ? 1 : 2)
                && (index === 0 || utc(step.starts_at) && (index === 1 || step.starts_at > steps[index - 1].starts_at)));
        const validDefinition = d => d && d.term_id === term && typeof d.term_code === "string" && d.term_code.trim()
            && typeof d.timezone === "string" && d.timezone.trim() && validSteps(d.steps);
        const zoned = (value, zone) => {
            try {
                return new Intl.DateTimeFormat(undefined, { dateStyle: "medium", timeStyle: "short", timeZone: zone,
                    timeZoneName: "short" }).format(new Date(value));
            } catch {
                return new Date(value).toLocaleString();
            }
        };
        const local = value => {
            const date = new Date(value), pad = number => String(number).padStart(2, "0");
            return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
        };
        const stepText = (step, index, zone) => (index === 0 ? w.term_step_first : w.term_step_from
            .replace("{date}", zoned(step.starts_at, zone))).replace("{hours}", step.offer_hours);
        const summary = definition => node("div", {},
            recordSummary([[w.term_windows_term, definition.term_code], [w.term_windows_zone, definition.timezone]]),
            node("ol", { class: "mt-2" }, ...definition.steps.map((step, index) =>
                node("li", {}, stepText(step, index, definition.timezone)))));
        const receipts = window.createRegistrationPolicyReceipts(ui, body, base,
            ({ definition, version }) => version > 0 && validDefinition(definition),
            receipt => summary(receipt.definition), () => offerWindows(term, back), {
                sameDefinition: (first, second) => JSON.stringify(first) === JSON.stringify(second),
            });
        let view = 0;
        const state = {
            steps: (saved.definition?.steps || [{ offer_hours: 48 }]).map(step => ({
                hours: String(step.offer_hours), start: step.starts_at ? local(step.starts_at) : "" })),
            reason: "",
        };
        const status = node("p", { role: "status", class: "form-text" });
        function edit(focus = null) {
            const version = ++view;
            const list = node("ol", { class: "list-unstyled", "aria-label": w.term_steps });
            const add = node("button", { type: "button", class: "btn btn-outline-primary" }, w.term_step_add);
            const render = (target = null) => {
                list.replaceChildren(...state.steps.map((step, index) => {
                    const prefix = `waitlist-offer-step-${index + 1}`;
                    const hours = node("input", { id: `${prefix}-hours`, type: "number", class: "form-control", min: 1,
                        max: 336, step: 1, required: true, value: step.hours, "aria-describedby": `${prefix}-hours-help` });
                    hours.addEventListener("input", () => { step.hours = hours.value; });
                    const start = node("input", { id: `${prefix}-start`, type: "datetime-local", class: "form-control",
                        required: true, value: step.start });
                    start.addEventListener("input", () => { step.start = start.value; });
                    const move = (label, offset, key) => node("button", { type: "button", class: "btn btn-outline-secondary btn-sm",
                        "data-step-action": key, disabled: index + offset < 0 || index + offset >= state.steps.length,
                        onclick: () => {
                            const [item] = state.steps.splice(index, 1);
                            state.steps.splice(index + offset, 0, item);
                            render(`#waitlist-offer-step-${index + offset + 1}-${key === "up" ? "up" : "down"}`);
                            status.textContent = w.term_step_moved.replace("{rank}", index + offset + 1);
                        } }, label);
                    const up = move(w.term_step_up, -1, "up"), down = move(w.term_step_down, 1, "down");
                    up.id = `${prefix}-up`; down.id = `${prefix}-down`;
                    const remove = node("button", { type: "button", class: "btn btn-outline-danger btn-sm",
                        disabled: state.steps.length === 1, onclick: () => {
                            state.steps.splice(index, 1);
                            render(`#waitlist-offer-step-${Math.max(1, index)}-hours`);
                            status.textContent = w.term_step_removed;
                        } }, w.term_step_remove);
                    return node("li", { class: "border rounded p-3 mb-2" }, node("fieldset", {},
                        node("legend", { class: "h6" }, w.term_step.replace("{rank}", index + 1)),
                        node("label", { for: hours.id, class: "form-label" }, w.term_step_hours), hours,
                        node("p", { id: `${prefix}-hours-help`, class: "form-text" }, w.offer_hours_help),
                        index === 0 ? node("p", { class: "form-text" }, w.term_step_from_start)
                            : node("div", {}, node("label", { for: start.id, class: "form-label" }, w.term_step_start), start),
                        node("div", { class: "d-flex flex-wrap gap-2 mt-2" }, up, down, remove)));
                }));
                add.disabled = state.steps.length >= 5;
                if (target) list.querySelector(target)?.focus({ preventScroll: true });
            };
            add.addEventListener("click", () => {
                if (state.steps.length >= 5) return;
                state.steps.push({ hours: "24", start: "" });
                render(`#waitlist-offer-step-${state.steps.length}-hours`);
            });
            const reason = node("textarea", { id: "waitlist-offer-windows-reason", class: "form-control", rows: 3,
                maxlength: 1000, required: true });
            reason.value = state.reason;
            reason.addEventListener("input", () => { state.reason = reason.value; });
            const review = node("button", { type: "submit", class: "btn btn-primary" }, w.term_windows_review);
            const form = node("form", { class: "record-form", "aria-label": w.term_windows_title },
                node("fieldset", { class: "record-form-section" }, node("legend", { class: "h6" }, w.term_steps),
                    node("p", { class: "form-text" }, w.term_steps_help), list, add),
                node("fieldset", { class: "record-form-section" }, node("legend", { class: "h6" }, w.policy_decision),
                    node("label", { for: reason.id, class: "form-label" }, w.term_windows_reason), reason),
                node("div", { class: "record-form-actions" }, review));
            render();
            body.replaceChildren(
                node("h3", { class: "h5" }, saved.term.code),
                node("p", { class: "form-text" }, w.term_windows_help),
                node("p", { class: "form-text" }, w.term_windows_times
                    .replace("{browser}", Intl.DateTimeFormat().resolvedOptions().timeZone).replace("{institution}", saved.timezone)),
                node("div", { class: "alert alert-info" }, saved.published
                    ? w.term_windows_published.replace("{version}", saved.version)
                        .replace("{step}", saved.current_step.step).replace("{hours}", saved.current_step.offer_hours)
                    : w.term_windows_none),
                ...(saved.published ? [summary(saved.definition)] : []),
                form, status, receipts.finder(),
                button(w.term_windows_history, history),
                button(w.term_windows_back, () => { view++; return back(); }, "btn-link"),
            );
            if (focus) body.querySelector(focus)?.focus({ preventScroll: true });
            form.addEventListener("submit", event => {
                event.preventDefault();
                task(async () => {
                    if (!form.reportValidity() || version !== view) return;
                    const sent = {
                        steps: state.steps.map((step, index) => ({ offer_hours: Number(step.hours),
                            ...(index === 0 ? {} : { starts_at: new Date(step.start).toISOString().replace(/\.\d{3}Z$/, "Z") }) })),
                        reason: state.reason, version: saved.version,
                    };
                    if (!validSteps(sent.steps)) { status.textContent = w.term_steps_invalid; return; }
                    const turn = ++view;
                    const result = await receipts.guard(() => request(base + "review/", "POST", sent));
                    if (!receipts.active() || view !== turn) return;
                    const matches = ({ definition }) => validDefinition(definition)
                        && JSON.stringify(definition.steps) === JSON.stringify(sent.steps);
                    if (!receipts.reviewable(result) || result.version !== saved.version + 1 || !matches(result)) {
                        status.textContent = notificationLabels.publication_missing;
                        return;
                    }
                    body.replaceChildren(node("h3", {}, w.term_windows_review_title), summary(result.definition),
                        node("p", {}, w.term_windows_effect), node("p", {}, `${w.term_windows_reason}: ${result.reason}`));
                    receipts.confirm(result, button(w.term_windows_revise, () => edit()), w.term_windows_publish, matches);
                }, review);
            });
        }
        function history() {
            const version = ++view;
            const entries = node("div");
            const notice = node("p", { role: "status", tabindex: "-1", class: "form-text" });
            let cursor = null, through = null, last = 0;
            const more = button(w.term_windows_more, load);
            const retry = button(receipts.historyLabels.retry, load);
            more.hidden = retry.hidden = true;
            async function load() {
                more.disabled = retry.disabled = true;
                try {
                    const page = await receipts.guard(async () => receipts.verifyHistory(
                        await request(base + "page/", "POST", cursor === null ? {} : { cursor }),
                        { term_id: term }, cursor, through, last));
                    if (!receipts.active() || view !== version) return;
                    for (const item of page.items) entries.append(node("section", { class: "border rounded p-3 mb-3" },
                        node("h4", { class: "h6" }, w.term_windows_revision.replace("{version}", item.version)),
                        summary(item.definition), node("p", {}, `${w.term_windows_reason}: ${item.reason ?? ""}`),
                        node("p", { class: "form-text" }, w.term_windows_recorded.replace("{date}", item.recorded_at))));
                    through = page.through_version; last += page.items.length; cursor = page.next_cursor;
                    notice.textContent = last === 0 ? w.term_windows_history_empty : "";
                    more.hidden = cursor === null; retry.hidden = true;
                } catch {
                    if (!receipts.active() || view !== version) return;
                    notice.textContent = receipts.historyLabels.unavailable;
                    more.hidden = true; retry.hidden = false; notice.focus();
                } finally {
                    more.disabled = retry.disabled = false;
                }
            }
            body.replaceChildren(node("h3", {}, w.term_windows_history), notice, entries, more, retry,
                button(w.term_windows_back_edit, () => edit()));
            return load();
        }
        edit();
    }
    async function policy(back = null) {
        const body = openRegistration("Registration policy", "REGISTRATION SETTINGS");
        const value = await request("/sis/registration-policy/");
        if (!body.isConnected) return;
        const choices = ["block — Block confirmed overlaps", "warn — Warn and allow registration"];
        const facultyChoices = [
            "block — Block overlapping classes",
            "warn — Warn and allow publication",
        ];
        const dropChoices = [
            "block — Require linked courses to be dropped together",
            "warn — Warn and allow individual drops",
        ];
        const form = await buildForm(
            [
                ["mode", "When a student’s published meetings overlap", "choice", choices],
                [
                    "faculty_mode",
                    "When a faculty member’s published classes overlap",
                    "choice",
                    facultyChoices,
                ],
                [
                    "prior_completion",
                    "Allow qualifying prior completion to satisfy co-requisites",
                    "checkbox",
                ],
                [
                    "drop_mode",
                    "When a drop leaves a co-requisite unsupported",
                    "choice",
                    dropChoices,
                ],
            ],
            {
                mode: choices.find((item) => item.startsWith(value.mode)),
                faculty_mode: facultyChoices.find((item) =>
                    item.startsWith(value.faculty_mode || "block"),
                ),
                prior_completion: value.corequisites.prior_completion,
                drop_mode: dropChoices.find((item) =>
                    item.startsWith(value.corequisites.drop_mode),
                ),
            },
            { layout: "registration_policy" },
        );
        if (!body.isConnected) return;
        const save = node("button", { type: "submit", class: "btn btn-primary" }, "Save policy");
        form.append(node("div", { class: "record-form-actions" }, save));
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!form.reportValidity()) return;
                await request("/sis/registration-policy/", "POST", {
                    mode: form.elements.mode.value.split(" — ")[0],
                    revision: value.revision,
                    faculty_mode: form.elements.faculty_mode.value.split(" — ")[0],
                    prior_completion: form.elements.prior_completion.checked,
                    drop_mode: form.elements.drop_mode.value.split(" — ")[0],
                    coreq_revision: value.corequisites.revision,
                });
                if (body.isConnected) await policy(back);
            }, save);
        });
        body.append(
            node(
                "p",
                {},
                "Student overlap policy applies to student and staff registration, including planned schedules. Faculty overlap policy applies when publishing a section meeting plan; earlier publications keep their reviewed policy. Turn off prior completion to require co-requisites in the same academic term. Accepted registrations retain their original requirement and prior-completion policy; the current drop policy controls whether an unsupported drop is blocked or warned.",
            ),
            form,
            back || ui.closeDrawer
                ? button("Back to registration", back || ui.closeDrawer, "btn-link")
                : null,
        );
    }
    async function plan(student, back, identity = null) {
        let creditDraft = null;
        const selected = new Map();
        let body = openRegistration(
            "Plan registration",
            "SELECT SECTIONS → REVIEW SCHEDULE → CONFIRM",
            student,
        );
        const form = await buildForm(
            [["section_id", "Add a course section", "lookup", "sections"]],
            {},
            { layout: "registration_section" },
        );
        if (!body.isConnected) return;
        const list = node("div", { "aria-live": "polite" });
        const add = node(
            "button",
            { type: "submit", class: "btn btn-outline-primary" },
            "Add section",
        );
        (form.querySelector("fieldset") || form).append(
            node("div", { class: "record-form-actions" }, add),
        );
        function draw() {
            list.replaceChildren(
                node("p", { role: "status" }, `${selected.size} of 10 sections selected.`),
            );
            if (selected.size)
                list.append(
                    grid(
                        ["Section", "Action"],
                        [...selected].map(([id, label]) => [
                            label,
                            button("Remove section", () => {
                                selected.delete(id);
                                delete creditDraft?.creditChoices[id];
                                delete creditDraft?.unfinished[id];
                                draw();
                            }),
                        ]),
                        "Selected course sections",
                    ),
                );
            review.disabled = !selected.size;
        }
        function edit(initial = false) {
            if (!initial) body = openRegistration(
                "Plan registration",
                "SELECT SECTIONS → REVIEW SCHEDULE → CONFIRM",
                student,
            );
            body.append(
                identity
                    ? recordSummary([
                          ["Student", `${identity.given_name} ${identity.family_name}`],
                          ["Institutional ID", identity.institutional_id],
                      ])
                    : null,
                node(
                    "p",
                    {},
                    "Select up to ten sections. Review prerequisites, timetable and actual charges together before anything is saved.",
                ),
                form,
                list,
                review,
                button("Back to student", back, "btn-link"),
            );
            draw();
        }
        const reviewSchedule = window.createRegistrationPlanReview({
            node,
            request, task,
            money,
            open: (title) => openRegistration(title, "REVIEWED REGISTRATION", student),
            approvals: ui.graduate && {
                label: ui.graduateLabels.plan_approvals,
                open: (row, resume) => ui.graduate.open(student, row.section.id, resume,
                    row.student.assignment_id, null, ui.graduateLabels.back_schedule),
            },
            button: (label, action, primary) =>
                button(label, action, primary ? "btn-primary" : "btn-outline-primary"),
        });
        const review = button(
            "Review schedule",
            () =>
                reviewSchedule({
                    ...creditDraft,
                    student,
                    waitlist: ui.can('sis:registration:waitlist') && {
                        label: waitlistLabels.plan_options,
                        open: (row, credits, resume) => window.createSectionWaitlist(ui).place(student, row.section,
                            resume, false, credits, row.student.waitlist?.entry_id ?? null, waitlistLabels.back_schedule),
                    },
                    sections: [...selected.keys()],
                    reviewUrl: "/sis/registration-plans/review/",
                    commitUrl: "/sis/registration-plans/commit/",
                    recoveryOptions: {
                        labels: sectionChangeLabels(),
                        path: id => `/sis/students/${student}/schedule-receipts/${id}/`,
                    },
                    onRevise: draft => { creditDraft = draft; edit(); },
                    onDenied: root => {
                        selected.clear();
                        ui.onDenied?.(root);
                    },
                    onComplete: async (result, sectionLabels) => {
                        savedSchedule(result, back, sectionLabels, () => plan(student, back, identity));
                    },
                }),
            "btn-primary",
        );
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(() => {
                if (!form.reportValidity()) return;
                const control = form.elements.section_id;
                if (selected.has(control.value))
                    throw new Error("This section is already selected.");
                if (selected.size >= 10) throw new Error("Select at most ten sections.");
                selected.set(control.value, control.selectedOptions[0].textContent);
                draw();
            }, add);
        });
        edit(true);
    }

    async function single(student, back, draft = {}) {
        const historyLabels = ui.reinstatementLabels;
        const pinned = draft.removedAttempt;
        const waitlistEntry = draft.waitlist_entry_id;
        const fixedSection = Boolean(pinned || waitlistEntry);
        const backLabel = pinned ? historyLabels.new_registration_back
            : waitlistEntry ? waitlistLabels.revise : sectionChangeLabels().staff_drop_back;
        const requestChanged = data => waitlistEntry && data.students[0].waitlist?.entry_id !== waitlistEntry;
        let body = openRegistration(pinned ? historyLabels.new_registration_title : "Register student",
            "SECTION → ELIGIBILITY & FEES → CONFIRM", student);
        const form = await buildForm(
            [fixedSection ? ["section_id", historyLabels.new_registration_section, "choice",
                [{ value: draft.section_id, label: pinned?.section_code ?? draft.waitlist_section_code }]] : ["section_id", "Course section", "lookup", "sections"]],
            draft,
            { layout: "registration_section" },
        );
        if (!body.isConnected) return;
        if (fixedSection) form.elements.section_id.disabled = true;
        if (pinned) {
            body.append(node('p', { class: 'text-break' }, historyLabels.new_registration_help),
                node('p', { class: 'text-break' }, historyLabels.new_registration_reference.replace('{reference}', pinned.enrollment_id)));
        }
        const basis = node('select', { id: 'registration-basis', name: 'basis', class: 'form-select' },
            node('option', { value: 'standard' }, auditLabels.standard),
            node('option', { value: 'audit' }, auditLabels.audit));
        basis.value = draft.basis || 'standard';
        form.append(node('label', { for: basis.id, class: 'form-label' }, auditLabels.basis), basis,
            node('p', { class: 'form-text' }, auditLabels.change_help));
        const labels = sectionChangeLabels();
        let creditControl = null, creditChoices = {};
        function reviewSelection(section, expectedPursuit = null) {
            body = openRegistration("Review registration", "SECTION → ELIGIBILITY & FEES → CONFIRM", student);
            const session = window.createRegistrationChangeSession({ node, request, task, open: () => body, onDenied: ui.onDenied }, 'Review registration');
            function round() {
                if (creditControl) creditChoices = { [student]: creditControl.read() };
                const selection = { student_id: student, section_id: section, by_staff: true,
                    credit_choices: { ...creditChoices }, basis: basis.value };
                const removeReference = () => body.querySelector('[data-registration-reference]')?.remove();
                return session.review({
                    label: 'Confirm registration',
                    refresh: round,
                    read: () => request('/sis/registrations/review/', 'POST', selection),
                    valid: data => data?.section?.id === section && Array.isArray(data.students)
                        && data.students.length === 1 && data.students[0].id === student
                        && (data.basis ?? 'standard') === selection.basis
                        && window.matchesRegistrationCredits(data.section, data.students[0], selection.credit_choices[student])
                        && (!expectedPursuit || data.students[0].assignment_id === expectedPursuit)
                        && receiptId(data.operation_id) && typeof data.review_token === 'string'
                        && /^[a-f0-9]{64}$/.test(data.revision),
                    blocked: data => !schedule.canConfirm(data) || Boolean(pinned && data.students[0].enrollment_id)
                        || Boolean(requestChanged(data)),
                    command: data => ({ ...selection, operation_id: data.operation_id, revision: data.revision,
                        review_token: data.review_token }),
                    submit: proof => request('/sis/registrations/', 'POST', proof),
                    checkReceipt: proof => request(`/sis/students/${student}/registration-receipts/${proof.operation_id}/`),
                    checkLabel: labels.registration_check,
                    checkingLabel: labels.registration_lookup_loading,
                    checkFailed: labels.registration_check_uncertain,
                    validReceipt: (saved, proof) => window.validSingleRegistrationReceipt(saved, student, proof.operation_id, selection.credit_choices[student])
                        && saved.section_id === section && (saved.registrations[0].basis ?? 'standard') === selection.basis,
                    onRefused: removeReference,
                    present: (reviewed, { current, invalidate }) => {
                        if (requestChanged(reviewed)) return [node('p', { role: 'alert' }, waitlistLabels.request_changed)];
                        const candidate = reviewed.students[0];
                        const continueFrom = open => {
                            if (!current() || !session.beforeLeave()) return;
                            if (creditControl) creditChoices = { [student]: creditControl.read() };
                            creditControl = null;
                            return open(() => reviewSelection(section, candidate.assignment_id));
                        };
                        creditControl = reviewed.students[0].enrollment_id ? null : window.createRegistrationCreditInput(ui,
                            reviewed.section, creditChoices[student] ?? reviewed.students[0].credits_milli,
                            () => { invalidate(); removeReference(); }, '', candidate.waitlist);
                        return [
                            creditControl?.card || null,
                            schedule.registration(reviewed, money),
                            ...(pinned ? [node('p', {}, historyLabels.new_registration_help),
                                node('p', { class: 'text-break' },
                                    historyLabels.new_registration_reference.replace('{reference}', pinned.enrollment_id)),
                                ...(reviewed.students[0].enrollment_id
                                    ? [node('p', { role: 'status' }, historyLabels.new_registration_already)] : [])] : []),
                            ...(schedule.canConfirm(reviewed) && !(pinned && reviewed.students[0].enrollment_id) ? [node('section', {
                                'aria-label': labels.registration_reference, 'data-registration-reference': '',
                            }, node('h3', { class: 'h6' }, labels.registration_reference),
                            node('p', { class: 'text-break' }, node('code', {}, reviewed.operation_id)),
                            node('p', {}, labels.receipt_reference_help))] : []),
                            ui.graduate && receiptId(candidate.assignment_id)
                                && candidate.readiness?.some(check => check.code.startsWith('graduate_'))
                                ? button(ui.graduateLabels.open_approvals, () => continueFrom(resume =>
                                    ui.graduate.open(student, section, resume, candidate.assignment_id, null,
                                        ui.graduateLabels.back_registration))) : null,
                            basis.value !== 'audit' && (reviewed.students[0].waitlist?.enabled || reviewed.students[0].waitlist?.entry_id)
                                && ui.can('sis:registration:waitlist')
                                ? button(waitlistLabels.options, () => continueFrom(resume =>
                                    window.createSectionWaitlist(ui).place(student, { id: section }, resume, false,
                                        creditChoices[student] ?? candidate.credits_milli ?? null,
                                        candidate.waitlist.entry_id ?? null, waitlistLabels.back_registration))) : null,
                        ].filter(Boolean);
                    },
                    returns: [[fixedSection ? historyLabels.new_registration_edit : 'Change section',
                        () => single(student, back, { ...draft, section_id: section, basis: basis.value })],
                        [backLabel, back]],
                    done: async result => {
                        savedSingleRegistration(result, back, false, fixedSection ? backLabel : null);
                        await refreshDirectory();
                    },
                });
            }
            session.begin(round);
        }
        const review = node(
            "button",
            { type: "submit", class: "btn btn-primary" },
            "Review registration",
        );
        form.append(node("div", { class: "record-form-actions" }, review));
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (form.reportValidity()) await reviewSelection(fixedSection ? draft.section_id : form.elements.section_id.value);
            }, review);
        });
        body.append(form, button(backLabel, back, "btn-link"));
    }
    function receipt(result, again, againLabel = "Start another group") {
        const planned = !!result.plan_id;
        const body = openRegistration(
            planned ? "Schedule registered" : "Batch completed",
            "REGISTRATION RECEIPT",
            planned ? result.student_id : null,
        );
        body.append(
            node(
                "p",
                { role: "status" },
                planned
                    ? `${result.created} registrations created together.`
                    : `${result.created} ${result.created === 1 ? "registration" : "registrations"} created. ${result.existing} existing ${result.existing === 1 ? "registration" : "registrations"} kept.`,
            ),
            node("p", {}, "The registrations, applicable charges and receipt were saved together."),
            node(
                "p",
                { class: "registration-reference" },
                planned ? "Schedule reference: " : "Batch reference: ",
                node("code", {}, result.plan_id || result.batch_id),
            ),
            button(againLabel, again, "btn-primary"),
        );
        return body;
    }
    function validBatchReceipt(result, operation, expected = null) {
        if (result?.batch_id !== operation || !receiptId(operation) || !receiptId(result.section_id)
            || !Array.isArray(result.registrations) || !result.registrations.length || result.registrations.length > 25) return false;
        const rows = result.registrations;
        return (expected === null || result.section_id === expected.section_id && rows.length === expected.student_ids.length)
            && new Set(rows.map(row => row?.student_id)).size === rows.length
            && new Set(rows.map(row => row?.enrollment_id)).size === rows.length
            && rows.every(row => row && receiptId(row.student_id) && receiptId(row.enrollment_id)
                && typeof row.created === 'boolean' && ['A', 'N'].includes(row.status)
                && window.validRegisteredQuantity(row, expected?.credit_choices?.[row.student_id])
                && (expected === null || expected.student_ids.includes(row.student_id)))
            && result.created === rows.filter(row => row.created).length && result.existing === rows.length - result.created;
    }
    function groupPrivacy(root) {
        return window.createStudentPrivacyChecks(ui, root, window.privateWorkflowActive);
    }
    function savedBatch(result, again, againLabel, back = null, studentLabels = null, selected = null) {
        const labels = sectionChangeLabels(), body = receipt(result, again, againLabel);
        const status = node('p', { role: 'status', tabindex: '-1' }, labels.staff_batch_saved);
        const privacy = groupPrivacy(body);
        const studentLabel = (row, index) => studentLabels?.get(row.student_id)
            ?? labels.staff_batch_number.replace('{number}', index + 1);
        const actions = result.registrations.map((row, index) => {
            const student = studentLabel(row, index);
            return button(labels.staff_batch_history.replace('{student}', student), () => {
                if (!window.privateWorkflowActive(body)) return;
                return history(row.student_id, () => savedBatch(result, again, againLabel, back, studentLabels, index),
                    '', [], row.enrollment_id, row.enrollment_id, { backLabel: labels.staff_batch_back });
            });
        });
        body.prepend(status);
        body.append(node('ul', {}, ...actions.map((action, index) => {
            const row = result.registrations[index];
            return node('li', { class: 'mb-2' }, action, ' ', window.registeredQuantityText(row, labels),
                privacy?.button(row.student_id, studentLabel(row, index)));
        })), privacy?.panel,
            back ? button("Back to registration", back) : null);
        (selected === null ? status : actions[selected]).focus({ preventScroll: true });
    }
    function findReceipt(back, clear) {
        const labels = sectionChangeLabels();
        const body = openRegistration(labels.staff_batch_find, labels.staff_batch_context);
        body.append(node("p", { class: "form-text" }, labels.staff_batch_help));
        window.mountStudentRegistrationReceipt(ui, body, {
            reference: labels.staff_batch_reference,
            check: labels.staff_batch_lookup,
            loading: labels.staff_batch_checking,
            missing: labels.staff_batch_unverified,
            failed: labels.staff_batch_read_failed,
            backLabel: labels.staff_batch_return,
            clear,
            path: id => `/sis/registration-batches/${id}/`,
            matches(result, id) {
                if (!result || typeof result !== "object") return false;
                const kinds = ["batch_id", "plan_id", "drop_plan_id"].filter(key => Object.hasOwn(result, key));
                if (kinds.length !== 1) return false;
                if (kinds[0] === "batch_id") return validBatchReceipt(result, id);
                if (!receiptId(result.student_id)) return false;
                return kinds[0] === "plan_id"
                    ? window.validRegistrationPlanReceipt(result, result.student_id, id)
                    : window.validRegistrationDropPlanReceipt(result, result.student_id, id);
            },
            show(result) {
                if (result.batch_id) return savedBatch(result, () => start(), undefined, back);
                if (result.plan_id) return savedSchedule(result, back, null, null, null, labels.staff_batch_return);
                return ui.showSavedDrops(result, back, labels.staff_batch_return);
            },
        }, back);
    }
    async function start(presetSection = "", presetStudents = [], back = null, backLabel = "Back to report selection") {
        if (presetStudents.length > 25) throw new Error("Select no more than 25 students.");
        const chosen = new Map(
            presetStudents.map((student) => [
                student.id,
                `${student.institutional_id || "ID not assigned"} · ${student.name}`,
            ]),
        );
        const allocationText = (key, fallback) => ui.allocationLabels?.[key] || fallback;
        async function groupRequest(body, ...args) {
            try { return await request(...args); }
            catch (error) {
                if (!body.isConnected) return;
                if ([401, 403].includes(error.status)) {
                    chosen.clear();
                    body.replaceChildren(node('p', { class: 'alert alert-warning', role: 'alert' },
                        allocationText('access_changed', 'Access to this registration group changed. Reopen the task after checking access.')));
                }
                throw error;
            }
        }
        let sectionId = presetSection;
        async function selection() {
            const body = openRegistration("Register a group", "BATCH REGISTRATION");
            let selectionForm = null;
            const rememberSection = () => {
                if (selectionForm) sectionId = selectionForm.elements.section_id.value;
            };
            const tools = node(
                "div",
                {
                    class: "inline-actions mb-3",
                    role: "group",
                    "aria-label": "Registration tools",
                },
                button(
                    "Find a completed batch",
                    () => {
                        rememberSection();
                        return findReceipt(selection, () => chosen.clear());
                    },
                    "btn-outline-secondary",
                ),
            );
            if (ui.can?.("sis:registration:policy"))
                tools.append(
                    button("Registration policy", () => {
                        rememberSection();
                        return policy(selection);
                    }),
                );
            body.append(
                node(
                    "p",
                    { class: "form-text" },
                    "Choose one section and up to 25 students. Review before confirming. Eligibility and capacity are checked on confirmation; one failure rolls back the entire batch.",
                ),
                tools,
            );
            if (back) tools.append(button(backLabel, back));
            const form = await buildForm(
                [
                    ["section_id", "Course section", "lookup", "sections"],
                    ["student_id", "Find a student", "lookup", "registrationstudents", false],
                ],
                { section_id: sectionId },
                { layout: "registration_group" },
            );
            if (!body.isConnected) return;
            selectionForm = form;
            const selected = node("section", {
                class: "record-section",
                "aria-label": "Selected students",
                "aria-live": "polite",
            });
            const add = button("Add student to group", async () => {
                const control = form.elements.student_id;
                if (!control.value) throw new Error("Choose a student to add.");
                if (!chosen.has(control.value) && chosen.size >= 25)
                    throw new Error("Select no more than 25 students.");
                chosen.set(control.value, control.selectedOptions[0].textContent);
                render();
            });
            function render(focusIndex = null) {
                const privacy = chosen.size ? groupPrivacy(selected) : null;
                selected.replaceChildren(
                    node(
                        "h3",
                        {},
                        `${chosen.size} selected ${chosen.size === 1 ? "student" : "students"}`,
                    ),
                    node(
                        "ul",
                        { class: "registration-selection" },
                        ...[...chosen].map(([id, label], index) => {
                            const remove = button(
                                "Remove",
                                async () => {
                                    chosen.delete(id);
                                    render(index);
                                },
                                "btn-outline-secondary btn-sm",
                            );
                            remove.setAttribute("aria-label", `Remove ${label}`);
                            remove.dataset.removeStudent = "";
                            return node("li", {}, node("span", {}, label), privacy?.button(id, label), remove);
                        }),
                    ),
                );
                if (privacy) selected.append(privacy.panel);
                if (!chosen.size)
                    selected.append(
                        node("p", { class: "form-text" }, "Add students to build this group."),
                    );
                if (focusIndex !== null) {
                    const controls = selected.querySelectorAll("[data-remove-student]");
                    (controls[Math.min(focusIndex, controls.length - 1)] || add).focus();
                }
            }
            render();
            const review = node(
                "button",
                { type: "submit", class: "btn btn-primary" },
                "Review selected group",
            );
            const groups = form.querySelectorAll("fieldset");
            (groups[groups.length - 1] || form).append(
                node("div", { class: "record-form-actions" }, add),
                selected,
            );
            form.append(node("div", { class: "record-form-actions" }, review));
            form.addEventListener("submit", (event) => {
                event.preventDefault();
                task(async () => {
                    if (!form.reportValidity()) return;
                    if (!chosen.size) throw new Error("Add at least one student to the group.");
                    sectionId = form.elements.section_id.value;
                    const payload = {
                        section_id: sectionId,
                        student_ids: [...chosen.keys()],
                    };
                    const reviewed = await groupRequest(body,
                        "/sis/registration-batches/review/",
                        "POST",
                        payload,
                    );
                    if (!window.privateWorkflowActive(body)) return;
                    if (payload.section_id !== form.elements.section_id.value || chosen.size !== payload.student_ids.length
                        || payload.student_ids.some(id => !chosen.has(id))) {
                        throw new Error(sectionChangeLabels().staff_batch_review_invalid);
                    }
                    await confirmation(reviewed, payload);
                }, review);
            });
            body.append(form);
        }
        async function confirmation(reviewed, payload) {
            if (reviewed?.section?.id !== payload.section_id || !Array.isArray(reviewed.students)
                || reviewed.students.length !== payload.student_ids.length
                || new Set(reviewed.students.map(row => row?.id)).size !== payload.student_ids.length
                || reviewed.students.some(row => !receiptId(row?.id) || !payload.student_ids.includes(row.id)
                    || !window.matchesRegistrationCredits(reviewed.section, row, payload.credit_choices?.[row.id])
                    || typeof row.given_name !== "string" || typeof row.family_name !== "string")) {
                throw new Error(sectionChangeLabels().staff_batch_review_invalid);
            }
            const section = reviewed.section;
            const body = openRegistration("Review group registration", "CONFIRM THE SELECTION");
            const creditControls = new Map();
            const privacy = groupPrivacy(body);
            const reviewedStudents = new Map(reviewed.students.map(row => [row.id, `${row.given_name} ${row.family_name}`]));
            function showSavedBatch(result) {
                if (!window.privateWorkflowActive(body)) return;
                if (!validBatchReceipt(result, reviewed.operation_id, payload))
                    throw new Error(sectionChangeLabels().staff_batch_unverified);
                savedBatch(result, back || (() => start(sectionId)), back ? backLabel : undefined, null, reviewedStudents);
            }
            body.append(
                button("Change selection", selection, "btn-link"),
                ...(back ? [button(backLabel, back, 'btn-link')] : []),
                node("h3", {}, section.code),
                recordSummary([
                    ["Course", `${section.course_code} · ${section.course_title}`],
                    [section.student_selectable_credits ? creditText("default", "Default academic credits") : "Credits",
                        Number(section.credits_milli) / 1000],
                    ["Seats remaining", section.seats_remaining],
                    [
                        "Section fee",
                        `${money(section.fee_minor, section.currency)} per new registration`,
                    ],
                ]),
                node(
                    "p",
                    { class: "form-text" },
                    "Review each student’s proposed charges below. Existing active enrollments are kept without a second charge. This review expires after 20 minutes; confirmation rechecks the selection and saves the group atomically.",
                ),
            );
            if (reviewed.students.some(student => student.waitlist?.queue_version != null))
                body.append(node('p', { class: 'alert alert-info' }, allocationText('review_help',
                    'Waiting students are processed in accepted queue order. Every earlier request must be included before a later request can register in this group.')));
            if (!section.active)
                body.append(
                    node(
                        "p",
                        { class: "alert alert-warning" },
                        "This section or course is inactive. New registrations cannot be added.",
                    ),
                );
            const students = node(
                "section",
                {
                    class: "registration-review-roster",
                    "aria-label": "Reviewed registration group",
                    tabindex: "0",
                },
                node("h3", { class: "h6" }, "Review each student"),
                ...reviewed.students.map((student) =>
                    node(
                        "article",
                        { class: "registration-review-card" },
                        node("h4", { class: "h6" }, `${student.given_name} ${student.family_name}`),
                        node("p", { class: "form-text" }, student.institutional_id),
                        privacy?.button(student.id, reviewedStudents.get(student.id)),
                        recordSummary([
                            [
                                "Activity",
                                node(
                                    "div",
                                    {},
                                    student.active ? "Active" : "Inactive",
                                    schedule.readiness(student.readiness),
                                ),
                            ],
                            [
                                "Prerequisites",
                                node(
                                    "div",
                                    {},
                                    student.prerequisites?.status === "missing"
                                        ? `Missing ${student.prerequisites.missing_count} ${student.prerequisites.missing_count === 1 ? "prerequisite" : "prerequisites"}`
                                        : {
                                              permission: "Prerequisite exception approved",
                                              met: "Verified for this pursuit",
                                              not_required: "No course prerequisites",
                                              not_rechecked: ["A", "N"].includes(
                                                  student.enrollment_status,
                                              )
                                                  ? "Existing registration — unchanged"
                                                  : "Not checked — closed enrollment",
                                          }[student.prerequisites?.status] ||
                                              "Checked on confirmation",
                                    schedule.prerequisites(
                                        student.prerequisites,
                                        reviewed.section.prerequisite_courses,
                                    ),
                                    schedule.corequisites(
                                        student.corequisites,
                                        reviewed.section.corequisite_courses,
                                    ),
                                ),
                            ],
                            ["Timetable", schedule.text(student.schedule)],
                            [
                                "Registration",
                                ["A", "N"].includes(student.enrollment_status)
                                    ? "Already enrolled — keep"
                                    : student.enrollment_id
                                      ? "Closed enrollment — registrar review required"
                                      : "New registration",
                            ],
                        ]),
                    ),
                ),
            );
            body.append(
                node(
                    "p",
                    { class: "registration-reference" },
                    "Batch reference: ",
                    node("code", {}, reviewed.operation_id),
                ),
                node(
                    "p",
                    { class: "form-text" },
                    "If a response is interrupted, check this receipt or retry this same confirmation. Keep the reference to find a completed batch later.",
                ),
            );
            for (const student of reviewed.students) {
                if (student.schedule?.conflict_count)
                    body.append(
                        node("h3", { class: "h6" }, `${student.given_name} ${student.family_name}`),
                        schedule.panel(student.schedule),
                    );
            }
            for (const student of reviewed.students) {
                if (student.issues.length)
                    body.append(
                        node(
                            "div",
                            { class: "alert alert-warning" },
                            node("strong", {}, `${student.given_name} ${student.family_name}`),
                            node(
                                "ul",
                                { class: "mb-0" },
                                student.issues.map((issue) => node("li", {}, issue)),
                            ),
                        ),
                    );
                const details = node(
                    "details",
                    {
                        class: "mb-3",
                        "data-charge-review": "",
                        "data-charges-attention": String(
                            student.charges.total_minor == null ||
                                student.charges.problems.length > 0,
                        ),
                    },
                    node(
                        "summary",
                        { class: "fw-semibold" },
                        `${student.given_name} ${student.family_name} · ${student.charges.total_minor == null ? "Pricing needs review" : money(student.charges.total_minor, student.charges.currency)}`,
                    ),
                );
                const content = node("div", { class: "mt-2" });
                details.append(content);
                details.addEventListener("toggle", () =>
                    content.replaceChildren(
                        ...(details.open ? [schedule.charges(student.charges, money)] : []),
                    ),
                );
                body.append(details);
            }
            const labels = sectionChangeLabels();
            const status = node('p', { role: 'status', tabindex: '-1', class: 'form-text' });
            const submit = node('button', { type: 'button', class: 'btn btn-primary' }, labels.staff_batch_confirm);
            const check = node('button', { type: 'button', class: 'btn btn-outline-primary' }, labels.staff_batch_check);
            let pendingCommand = null, busy = false, stale = false, creditRevision = 0;
            const locked = new Map();
            const active = () => window.privateWorkflowActive(body);
            function announce(message, alert = false) {
                status.textContent = message; status.setAttribute('role', alert ? 'alert' : 'status');
                if (alert) status.focus();
            }
            function unlock() {
                pendingCommand = null;
                body.removeAttribute('data-private-confirmation-pending');
                for (const [control, disabled] of locked) control.disabled = disabled;
                locked.clear();
            }
            function clearPrivate() {
                unlock();
                stale = true; chosen.clear();
                body.replaceChildren(status); announce(labels.staff_batch_denied, true);
                ui.onDenied?.(body);
            }
            function uncertain(message = labels.staff_batch_uncertain) {
                submit.textContent = labels.staff_batch_retry;
                submit.disabled = check.disabled = false;
                announce(message, true);
            }
            function finish(result) {
                if (!validBatchReceipt(result, reviewed.operation_id, payload)) {
                    if (pendingCommand) uncertain(labels.staff_batch_unverified);
                    else announce(labels.staff_batch_unverified, true);
                    return;
                }
                unlock();
                showSavedBatch(result);
            }
            submit.addEventListener('click', () => {
                if (busy || stale || submit.disabled || !active()) return;
                void task(async () => {
                    if (busy || stale || !active()) return;
                    if (pendingCommand === null) {
                        privacy?.clear();
                        pendingCommand = structuredClone({ ...payload, operation_id: reviewed.operation_id,
                            revision: reviewed.revision, review_token: reviewed.review_token });
                        for (const control of body.querySelectorAll('button, input, select, textarea')) {
                            if (control === submit || control === check) continue;
                            locked.set(control, control.disabled); control.disabled = true;
                        }
                        body.setAttribute('data-private-confirmation-pending', '');
                    }
                    busy = true; submit.disabled = check.disabled = true;
                    announce(labels.staff_batch_saving);
                    let result;
                    try {
                        result = await request('/sis/registration-batches/commit/', 'POST', pendingCommand);
                    } catch (error) {
                        if (!active()) return;
                        if ([401, 403, 404].includes(error.status)) { clearPrivate(); return; }
                        if ([400, 409, 410, 422].includes(error.status)) {
                            unlock(); stale = true;
                            submit.hidden = check.hidden = true;
                            body.querySelector('.registration-reference')?.remove();
                            announce(labels.staff_batch_stale, true);
                        } else uncertain();
                        return;
                    } finally { busy = false; }
                    if (!active()) return;
                    finish(result);
                    if (!active()) await refreshDirectory();
                });
            });
            check.addEventListener('click', () => {
                if (busy || stale || !active()) return;
                void task(async () => {
                    if (busy || stale || !active()) return;
                    busy = true;
                    const priorDisabled = submit.disabled, priorRevision = creditRevision;
                    submit.disabled = check.disabled = true;
                    announce(labels.staff_batch_checking);
                    try {
                        const result = await request(`/sis/registration-batches/${reviewed.operation_id}/`);
                        if (!active()) return;
                        finish(result);
                    } catch (error) {
                        if (!active()) return;
                        if ([401, 403].includes(error.status)) { clearPrivate(); return; }
                        if (pendingCommand) uncertain(error.status === 404 ? labels.staff_batch_missing : labels.staff_batch_uncertain);
                        else announce(error.status === 404 ? labels.staff_batch_missing : labels.staff_batch_unverified, true);
                    } finally {
                        busy = false;
                        if (active() && !stale) {
                            check.disabled = false;
                            submit.disabled = !pendingCommand && (priorDisabled || priorRevision !== creditRevision);
                        }
                    }
                });
            });
            body.append(schedule.guidance(reviewed, false, body));
            submit.disabled = !schedule.canConfirm(reviewed);
            for (const student of reviewed.students) {
                if (student.enrollment_id) continue;
                const credit = window.createRegistrationCreditInput(ui, section,
                    payload.credit_choices?.[student.id] ?? student.credits_milli,
                    () => {
                        creditRevision++;
                        submit.disabled = true;
                        body.querySelector('.registration-reference')?.remove();
                    }, `${student.given_name} ${student.family_name}`, student.waitlist);
                if (credit) { creditControls.set(student.id, credit); body.append(credit.card); }
            }
            if (reviewed.students.some((student) => student.schedule?.blocked)) {
                submit.disabled = true;
                body.append(
                    node(
                        "p",
                        { class: "alert alert-warning", role: "status" },
                        "Resolve overlapping meetings or change the selected group before confirming.",
                    ),
                );
            }
            if (reviewed.students.some((student) => student.prerequisites?.status === "missing")) {
                submit.disabled = true;
                body.append(
                    node(
                        "p",
                        { class: "alert alert-warning", role: "status" },
                        "Some selected students do not meet the prerequisites. Change the selection or review their academic records before confirming.",
                    ),
                );
            }
            body.append(
                node(
                    "div",
                    {
                        class: "inline-actions my-3",
                        role: "group",
                        "aria-label": "Registration confirmation",
                    },
                    submit,
                    button("Refresh review", async () => {
                        if (busy || pendingCommand || !active()) return;
                        const revision = creditRevision;
                        const selection = creditControls.size ? { ...payload, credit_choices: Object.fromEntries(
                            [...creditControls].map(([id, credit]) => [id, credit.read()])) } : payload;
                        busy = true;
                        submit.disabled = check.disabled = true;
                        try {
                            const next = await groupRequest(body, "/sis/registration-batches/review/", "POST", selection);
                            if (!active()) return;
                            if (revision !== creditRevision) {
                                announce(labels.staff_batch_stale, true);
                                return;
                            }
                            await confirmation(next, selection);
                        } finally {
                            busy = false;
                            if (active() && !stale) check.disabled = false;
                        }
                    }),
                    check,
                ),
                status, students, privacy?.panel,
            );
        }
        await selection();
    }
    const archivedCreditCorrection = window.createRegisteredCreditCorrection(ui);
    const reinstatement = window.createEnrollmentReinstatement({
        ...ui, archivedCreditLookup: (student, record, back) => archivedCreditCorrection(
            openRegistration(ui.reinstatementLabels.archived_credit_lookup, "REGISTRATION RECEIPT", student),
            student, record, back, { archived: true }),
        findArchivedCorrection: (student, back) => archivedCreditCorrection(
            openRegistration(ui.reinstatementLabels.archived_credit_find, ui.reinstatementLabels.archived_credit_context, student),
            student, null, back, { archiveCorrection: true }),
        correctArchivedCredits: (student, record, back) => archivedCreditCorrection(
            openRegistration(ui.reinstatementLabels.archived_credit_correct, "REGISTRATION HISTORY", student),
            student, record, back, { archiveCorrection: true }),
        reRegister: (student, record, back) => single(student, back, {
            section_id: record.section_id, removedAttempt: record,
        }),
    });
    const history = (...args) => reinstatement.history(...args);
    return { single, plan, changeSection, findSectionChange, findSchedule, findSingle, policy, windowPolicy, offerWindows, start, history };
};

// A missing reference can be corrected. A mismatched response retires the private task.
window.mountStudentRegistrationReceipt = function (ui, body, type, back) {
    "use strict";
    const { node, task, request } = ui;
    const labels = JSON.parse(document.getElementById("registration-change-labels").textContent);
    const reference = node("input", { id: "staff-registration-reference", type: "text", class: "form-control",
        maxlength: 26, required: true, autocomplete: "off", spellcheck: "false" });
    const submit = node("button", { type: "submit", class: "btn btn-primary" }, type.check);
    const form = node("form", { class: "record-form" },
        node("label", { for: reference.id, class: "form-label" }, type.reference), reference, submit);
    const status = node("p", { role: "status", tabindex: "-1" });
    const leave = node("button", { type: "button", class: "btn btn-outline-primary" },
        type.backLabel ?? labels.staff_drop_back);
    body.append(form, status, leave);
    const active = () => window.privateWorkflowActive(body) && body.contains(form);
    function failure(message, retire = false) {
        if (retire) {
            reference.value = "";
            type.clear?.();
            body.replaceChildren(status);
            ui.onDenied?.(body);
        }
        status.setAttribute("role", "alert");
        status.textContent = message;
        status.focus();
    }
    leave.addEventListener("click", () => {
        if (active()) void task(back, leave);
    });
    form.addEventListener("submit", event => {
        event.preventDefault();
        if (submit.disabled || !active()) return;
        const id = reference.value.trim().toUpperCase();
        if (!/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(id)) {
            failure(labels.receipt_invalid_reference);
            return;
        }
        reference.value = id;
        submit.disabled = reference.disabled = true;
        status.setAttribute("role", "status");
        status.textContent = type.loading;
        void task(async () => {
            try {
                const result = await request(type.path(id));
                if (!active()) return;
                if (!type.matches(result, id)) {
                    failure(type.missing, true);
                    return;
                }
                type.show(result);
            } catch (error) {
                if (!active()) return;
                const denied = [401, 403].includes(error.status);
                failure(denied || error.status === 404 ? type.missing : type.failed, denied);
            } finally {
                if (active()) submit.disabled = reference.disabled = false;
            }
        });
    });
};
