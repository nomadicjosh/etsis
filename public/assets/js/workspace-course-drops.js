/* Reviewed, version-bound course drops. Receipts survive early academic-row removal. */
window.createWorkspaceCourseDrops = function (ui) {
    "use strict";
    const { node, request, task, openDrawer, notify, buildForm, formData } = ui;
    const creditLabels = ui.creditLabels || {};
    const creditText = (key, fallback) => creditLabels[key] || fallback;
    const rateText = row => Object.hasOwn(row, 'credit_basis_points') ? ' · ' +
        creditText('period', '{rate}% registration-charge account credit').replace('{rate}',
            new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 }).format(row.credit_basis_points / 100)) : '';
    const button = (label, run, primary = false) =>
        node(
            "button",
            {
                type: "button",
                class: `btn ${primary ? "btn-primary" : "btn-outline-primary"}`,
                onclick: (event) => task(run, event.currentTarget),
            },
            label,
        );
    const dropLabels = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    function showReceipt(receipt, back, focusHistory = false, announce = false) {
        const result = (receipt.academic_records_removed
            ? dropLabels.staff_removed
            : dropLabels.staff_withdrawn.replace('{grade}', receipt.grade_code)) + ' '
            + window.describeRegistrationDropCharge(receipt, dropLabels, ui.money);
        if (announce) notify(result);
        const body = openDrawer(dropLabels.staff_drop_receipt, 'REGISTRATION');
        const heading = node('h3', { class: 'h5', tabindex: '-1' }, dropLabels.staff_drop_receipt);
        const history = button(dropLabels.staff_drop_history, () => {
            if (window.privateWorkflowActive(body)) {
                return ui.openHistory(receipt.student_id, receipt.enrollment_id, () => showReceipt(receipt, back, true),
                    { backLabel: dropLabels.staff_drop_back_receipt });
            }
        });
        body.append(heading, node('p', { class: 'text-break' }, result),
            node('p', { class: 'text-break' }, dropLabels.drop_reference + ' ', node('code', {}, receipt.operation_id)),
            node('div', { class: 'd-flex flex-wrap gap-2' }, history,
                button(dropLabels.staff_drop_back, () => { if (window.privateWorkflowActive(body)) return back(); })));
        (focusHistory ? history : heading).focus();
    }
    function findReceipt(student, back) {
        if (!id(student)) return;
        const body = openDrawer(dropLabels.staff_drop_find, 'REGISTRATION');
        const reference = node('input', { id: 'staff-drop-reference', class: 'form-control', maxlength: 26,
            required: true, autocomplete: 'off', spellcheck: 'false' });
        const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, dropLabels.owner_drop_lookup);
        const form = node('form', { class: 'record-form' },
            node('label', { for: reference.id, class: 'form-label' }, dropLabels.drop_reference), reference, submit);
        const status = node('p', { role: 'status', tabindex: '-1' });
        const active = () => window.privateWorkflowActive(body);
        function announce(message, alert = false) {
            status.setAttribute('role', alert ? 'alert' : 'status');
            status.textContent = message;
            if (alert) status.focus();
        }
        body.append(form, status, button(dropLabels.staff_drop_back, back));
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (!active() || submit.disabled) return;
            const operation = reference.value.trim().toUpperCase();
            if (!id(operation)) { announce(dropLabels.receipt_invalid_reference, true); return; }
            reference.value = operation;
            reference.disabled = submit.disabled = true;
            announce(dropLabels.checking);
            void task(async () => {
                try {
                    const saved = await request(`/sis/students/${student}/drop-receipts/${operation}/`);
                    if (!active()) return;
                    if (saved?.operation_id !== operation || saved.student_id !== student || !id(saved.enrollment_id)
                        || !window.validRegistrationDropCharge(saved)
                        || !saved.academic_records_removed && (typeof saved.grade_code !== 'string'
                            || saved.grade_code.length === 0 || saved.grade_code.length > 100)) {
                        form.remove(); announce(dropLabels.staff_drop_not_found, true); return;
                    }
                    showReceipt(saved, back);
                } catch (error) {
                    if (!active()) return;
                    if ([401, 403].includes(error.status)) form.remove();
                    announce([401, 403, 404].includes(error.status) ? dropLabels.staff_drop_not_found
                        : dropLabels.owner_drop_read_failed, true);
                } finally { reference.disabled = submit.disabled = false; }
            });
        });
    }
    const drops = window.createRegistrationDrop({
        ...ui, lookupByReference: true, open: title => openDrawer(title, "REGISTRATION"),
        reviewPath: (student, section) => `/sis/students/${student}/sections/${section}/drop-review/`,
        commitPath: '/sis/registrations/drop/', receiptPath: operation => `/sis/course-drops/${operation}/`,
        authorized: async student => (await request(`/sis/students/${student}/record/`))?.id === student,
        linked: (...args) => plans.start(...args),
        done: async (receipt, back) => showReceipt(receipt, back, false, true),
    });
    const review = (student, section, back) => drops.start(student, section, back);
    async function policy(term, back, offering = null) {
        const path = offering ? `/sis/terms/${term.id}/sections/${offering.id}/drop-policy/`
            : `/sis/terms/${term.id}/drop-policy/`;
        const drawer = openDrawer("Drop / withdrawal policy", offering ? "COURSE SECTION" : "ACADEMIC TERM");
        const body = node("div");
        drawer.append(body);
        const data = await request(path);
        if (body.isConnected === false) return;
        let view = 0;
        let active = true;
        const leave = async () => {
            active = false;
            await back();
        };
        const summary = (definition) =>
            node(
                "div",
                {},
                node(
                    "p",
                    {},
                    definition.uses_term_policy ? "Follow the term policy, including later term-policy publications." :
                        `Drop/add ends ${definition.grace_ends_on}. Dates use ${definition.timezone}.`,
                ),
                node(
                    "ul",
                    {},
                    ...definition.windows.map((w) =>
                        node(
                            "li",
                            {},
                            `${w.through ? `Through ${w.through}` : "All later dates"}: ${w.grade_code}${rateText(w)}`,
                        ),
                    ),
                ),
            );
        body.append(
            node("h3", {}, offering ? `${data.section.code} · ${data.term.code}` : data.term.code),
            node(
                "p",
                {},
                `Term drop/add deadline: ${data.term.add_drop_ends_on}. During drop/add, courses are removed and original course charges reversed. Later drops retain charges and receive the applicable grade, with zero earned credits.`,
            ),
            node(
                "p",
                { class: "form-text" },
                "Use catalog grade codes. Each student's retained grading scale determines GPA treatment. Cutoffs are inclusive; the final period covers all later dates.",
            ),
        );
        if (data.published && !data.uses_term_policy)
            body.append(
                node(
                    "section",
                    {
                        class: "border rounded-3 bg-white p-3 mb-3",
                        "aria-label": "Current published policy",
                    },
                    node("h4", {}, `Published revision ${data.version + 1}`),
                    summary(data.published),
                ),
            );
        if (data.calendar_changed)
            body.append(
                node(
                    "p",
                    { class: "alert alert-warning" },
                    "The term dates or timezone have changed. Date edits do not replace the published deadline. Review and publish the updated setup for future drops. A timezone change requires publication before new drops can proceed. Completed drops remain unchanged.",
                ),
            );
        if (data.default_policy)
            body.append(
                node(
                    "p",
                    { class: "alert alert-info" },
                    "The default W marker is excluded from GPA. Publish explicit periods to use catalog grade definitions.",
                ),
            );
        else if (!data.published && !offering)
            body.append(
                node(
                    "p",
                    { class: "alert alert-info" },
                    "These previously saved periods have no retained publication. Their earlier approval details are unknown. Publishing retains a new reviewed definition.",
                ),
            );
        const source = offering ? node("select", { id: "drop-policy-source", class: "form-select" },
            node("option", { value: "inherit" }, "Use term policy"),
            node("option", { value: "override" }, "Override for this section")) : null;
        if (source) source.value = data.uses_term_policy ? "inherit" : "override";
        const deadline = offering ? node("input", { id: "section-drop-deadline", type: "date", class: "form-control",
            value: data.grace_ends_on, required: true }) : null;
        const inherits = () => !!source && source.value === "inherit";
        if (offering) body.append(
            node("div", { class: "mb-3" }, node("label", { for: source.id, class: "form-label" }, "Policy source"), source),
            node("p", { class: "form-text" }, "An override controls this section's future drops only. Registration dates, teaching dates and completed decisions stay separate."),
            node("div", { class: "mb-3" }, node("label", { for: deadline.id, class: "form-label" }, "Section drop/add deadline"), deadline),
        );
        let windows = data.windows.map((w) => ({ ...w }));
        body.append(node('p', { class: 'form-text' }, creditText('help', 'Optional. Applies only to charges linked to this registration. Earlier charge credits count toward the scheduled reduction. Separate term fees and cash refunds require their own decisions.')),
            node('p', { class: 'form-text' }, creditText('authority', 'Publishing or replacing a policy with account credits also requires finance posting permission.')));
        const periods = node("div");
        const status = node("p", { role: "status", "aria-live": "polite" });
        const reason = node("textarea", {
            id: "drop-policy-reason",
            class: "form-control",
            rows: 3,
            maxlength: 1000,
            required: true,
        });
        const reasonField = node(
            "div",
            { class: "mb-3" },
            node(
                "label",
                { for: "drop-policy-reason", class: "form-label" },
                "Reason for policy change",
            ),
            reason,
        );
        let forms = [];
        const addPeriod = button("Add grade period", () => {
            if (forms.length >= 12 || inherits()) return;
            windows = collect();
            windows.splice(windows.length - 1, 0, { through: "", grade_code: "W" });
            return render();
        });
        const collect = () =>
            forms.map((form, i) => ({
                through:
                    i === forms.length - 1
                        ? null
                        : form.elements.namedItem("through").value,
                grade_code: form.elements
                    .namedItem("grade_code")
                    .value.trim()
                    .toUpperCase(),
                ...(() => {
                    const raw = form.elements.namedItem('withdrawal_percent').value.trim();
                    if (raw === '') return {};
                    if (!/^\d{1,3}(?:\.\d{1,2})?$/.test(raw) || Number(raw) > 100) throw new Error(
                        creditText('invalid', 'Use a percentage from 0 to 100 with at most two decimal places, or leave it blank.'));
                    const [whole, fraction = ''] = raw.split('.');
                    return { credit_basis_points: Number(whole) * 100 + Number(fraction.padEnd(2, '0')) };
                })(),
            }));
        async function render() {
            periods.replaceChildren();
            forms = [];
            for (const [index, window] of windows.entries()) {
                const last = index === windows.length - 1;
                const fields = [
                    ...(last
                        ? []
                        : [["through", "Through date (inclusive)", "date"]]),
                    ["grade_code", "Catalog grade code"],
                ];
                const form = await buildForm(fields, window);
                const creditId = `withdrawal-percent-${index}`;
                form.append(node('div', { class: 'mb-3' }, node('label', { for: creditId, class: 'form-label' },
                    creditText('rate', 'Account credit (% of original registration charges)')),
                node('input', { type: 'number', id: creditId, name: 'withdrawal_percent', class: 'form-control',
                    min: '0', max: '100', step: '0.01', inputmode: 'decimal', disabled: !data.can_manage_credits,
                    value: Object.hasOwn(window, 'credit_basis_points') ? String(window.credit_basis_points / 100) : '' })));
                form.addEventListener("submit", (e) => e.preventDefault());
                forms.push(form);
                const block = node(
                    "section",
                    {
                        class: "border rounded-3 p-3 mb-3",
                        "aria-label": `Grade period ${index + 1}`,
                    },
                    node(
                        "h4",
                        {},
                        last ? "All later dates" : `Period ${index + 1}`,
                    ),
                    form,
                );
                if (!last)
                    block.append(
                        button("Remove period", () => {
                            windows = collect();
                            windows.splice(index, 1);
                            return render();
                        }),
                    );
                periods.append(block);
            }
            updateSource();
        }
        function updateSource() {
            if (deadline) deadline.disabled = inherits();
            periods.hidden = inherits();
            addPeriod.disabled = inherits();
            status.textContent = inherits() ? `Currently follows the term deadline: ${data.grace_ends_on}. Future term-policy updates also apply.`
                : `${windows.length} grade period${windows.length === 1 ? "" : "s"}.`;
        }
        if (source) source.addEventListener("change", updateSource);
        await render();
        const edit = () => {
            view++;
            body.replaceChildren(...editor);
            reason.focus();
        };
        const heading = (text) => {
            const h = node("h3", { tabindex: "-1" }, text);
            return h;
        };
        async function history() {
            const currentView = ++view;
            const result = await request(path + "history/");
            if (!active || body.isConnected === false || currentView !== view)
                return;
            const title = heading("Policy history");
            const entries = node("div");
            const count = node("p", { role: "status", "aria-live": "polite" });
            let shown = 0;
            function append(page) {
                for (const item of page.items) {
                    const section = node(
                        "section",
                        { class: "border rounded-3 p-3 mb-3" },
                        node("h4", {}, `Revision ${item.version + 1}`),
                        node(
                            "p",
                            { class: "form-text" },
                            `Published ${item.recorded_at}`,
                        ),
                        summary(item.definition),
                    );
                    if (item.observed_previous_policy)
                        section.append(
                            node(
                                "p",
                                { class: "form-text" },
                                "Earlier saved periods were observed at this publication. Their original approval and dates are unknown.",
                            ),
                            node(
                                "ul",
                                {},
                                ...item.observed_previous_policy.windows.map(
                                    (w) =>
                                        node(
                                            "li",
                                            {},
                                            `${w.through ? `Through ${w.through}` : "All later dates"}: ${w.grade_code}${rateText(w)}`,
                                        ),
                                ),
                            ),
                        );
                    entries.append(section);
                    shown++;
                }
                count.textContent = shown
                    ? `${shown} retained publication${shown === 1 ? "" : "s"}.`
                    : "No retained publications yet.";
            }
            let cursor = result.next_cursor;
            const more = button("Load more", async () => {
                const next = await request(
                    path + "history/?cursor=" + encodeURIComponent(cursor),
                );
                if (
                    !active ||
                    body.isConnected === false ||
                    currentView !== view
                )
                    return;
                append(next);
                cursor = next.next_cursor;
                more.hidden = !cursor;
            });
            append(result);
            more.hidden = !cursor;
            body.replaceChildren(
                title,
                count,
                entries,
                more,
                button("Back to policy", edit),
            );
            title.focus();
        }
        body.append(
            periods,
            status,
            reasonField,
            node(
                "div",
                { class: "d-flex flex-wrap gap-2" },
                addPeriod,
                button(
                    "Review policy",
                    async () => {
                        if (
                            (!inherits() && !forms.every((f) => f.reportValidity())) ||
                            (!inherits() && deadline && !deadline.reportValidity()) || !reason.reportValidity()
                        )
                            return;
                        const currentView = ++view;
                        const reviewedReason = reason.value;
                        const input = () => ({ version: data.version, windows: inherits() ? data.windows : collect(),
                            reason: reason.value, ...(offering ? { uses_term_policy: inherits(),
                                grace_ends_on: inherits() ? null : deadline.value } : {}) });
                        const submitted = input();
                        const review = await request(path + "review/", "POST", submitted);
                        if (
                            !active ||
                            body.isConnected === false ||
                            currentView !== view
                        )
                            return;
                        if (JSON.stringify(submitted) !== JSON.stringify(input())) {
                            status.textContent = "Your fields changed. Review the current policy again.";
                            return;
                        }
                        const title = heading("Review drop policy");
                        const notes = node(
                            "p",
                            {},
                            "This definition applies to new drop decisions after publication. Completed drops, their grades and financial results remain unchanged.",
                        );
                        let saved = false;
                        body.replaceChildren(
                            title,
                            summary(review.definition),
                            notes,
                            node("p", {}, `Reason: ${reviewedReason}`),
                            node(
                                "div",
                                { class: "d-flex flex-wrap gap-2" },
                                button("Revise", edit),
                                button(
                                    "Publish policy",
                                    async () => {
                                        if (saved) return;
                                        await request(
                                            path + "commit/",
                                            "POST",
                                            {
                                                review_token:
                                                    review.review_token,
                                            },
                                        );
                                        saved = true;
                                        notify(offering ? "Section drop policy published." : "Term drop policy published.");
                                        await leave();
                                    },
                                    true,
                                ),
                            ),
                        );
                        title.focus();
                    },
                    true,
                ),
                button("Policy history", history),
                button(offering ? "Back to section" : "Back to term", leave),
            ),
        );
        const editor = Array.from(body.childNodes);
    }
    const planLabels = JSON.parse(document.getElementById('registration-drop-labels').textContent);
    const plans = window.createRegistrationDrops({ node, request, task, labels: planLabels, refundLabels: ui.refundLabels,
        ceuLabels: ui.ceuLabels, recoverByReference: true, recoverTitle: planLabels.staff_saved_find,
        recoverPath: (student, reference) => `/sis/students/${student}/drop-plan-receipts/${reference}/`,
        creditLabels, money: ui.money,
        readDrop: operation => request(`/sis/course-drops/${operation}/`),
        openDropHistory: ui.openHistory, dropHistoryLabel: dropLabels.staff_drop_history,
        dropChargeEvidence: receipt => node('p', { class: 'text-break' },
            window.describeRegistrationDropCharge(receipt, dropLabels, ui.money)),
        open: title => openDrawer(title, 'REGISTRATION'), prefix: '/sis/drop-plans/' });
    return { review, findReceipt, policy, plan: plans.start, recoverPlan: plans.recover };
};
