/* Reviewed per-section queues. Browser timestamps and preview IDs do not establish accepted priority. */
window.createSectionWaitlist = function (ui) {
    "use strict";
    const { node, request, table } = ui;
    const portal = !!ui.portal;
    const configNode = document.getElementById("workspace-config") || document.getElementById("campus-config");
    const config = configNode ? JSON.parse(configNode.textContent) : {};
    const creditLabels = config.credit_policy_labels || {};
    const t = config.waitlist_labels;
    const attempts = new WeakMap();
    const creditLabel = (key, fallback) => creditLabels[key] || fallback;
    const render = (body, ...content) => body.replaceChildren(...content.filter(item => item != null));
    const bypassText = (key, fallback) => ui.bypassLabels?.[key] || fallback;
    const allocationDefaults = {
        title: 'Register oldest waiting requests', count: 'Number of oldest requests',
        help: 'Choose consecutive requests from the start of this queue, up to the available seats and this page. Review eligibility and fees before confirming. One failure rolls back the entire group; later requests are not skipped into a place.',
        review: 'Review oldest requests together', back: 'Back to waitlist',
    };
    const allocationText = key => ui.allocationLabels?.[key] || allocationDefaults[key];
    const open = ui.open || ((title) => ui.openDrawer(title, "SECTION WAITLIST"));
    const action = (label, run, primary = false) =>
        ui.button
            ? ui.button(label, run, primary)
            : node(
                  "button",
                  {
                      type: "button",
                      class: `btn ${primary ? "btn-primary" : "btn-outline-primary"}`,
                      onclick: (event) => ui.task(run, event.currentTarget),
                  },
                  label,
              );
    const notice = (text) =>
        node("p", { role: "status", class: portal ? "campus-notice" : "alert alert-info" }, text);
    function denied(body, error) {
        if (![401, 403, 404].includes(error.status) || !body.isConnected) return false;
        const message = notice(t.denied);
        message.setAttribute('tabindex', '-1');
        render(body, message);
        message.focus();
        return true;
    }
    async function send(body, ...args) {
        try {
            return await request(...args);
        } catch (error) {
            denied(body, error);
            throw error;
        }
    }
    const explanation = () =>
        node(
            "p",
            {},
            "Places are ordered by accepted server decisions. Joining records interest without enrollment or charges. Registration requires your turn, an available seat and the normal eligibility-and-fee confirmation. Existing places keep their priority when new requests are disabled.",
        );
    async function policy(section, back) {
        const body = open("Section waitlist policy");
        body.append(notice("Loading this section’s policy…"));
        const current = await send(body, `/sis/sections/${section.id}/waitlist/policy/`);
        if (!body.isConnected) return;
        const enabled = node("input", {
            type: "checkbox",
            id: "section-waitlist-enabled",
            class: "form-check-input",
            checked: current.policy.enabled,
        });
        const limit = node("input", {
            type: "number",
            id: "section-waitlist-limit",
            class: "form-control",
            min: 1,
            max: 100,
            step: 1,
            required: true,
            value: current.policy.maximum_active,
        });
        const reason = node("textarea", {
            id: "section-waitlist-reason",
            class: "form-control",
            maxlength: 1000,
            required: true,
        });
        const error = node("div", { role: "alert", class: "text-danger" });
        const availability = node(
            "fieldset",
            { class: "record-form-section" },
            node("legend", { class: "h6" }, "Section availability"),
            node(
                "div",
                { class: "form-check" },
                enabled,
                node(
                    "label",
                    { for: enabled.id, class: "form-check-label" },
                    "Allow waitlisting for this section",
                ),
            ),
            node("label", { for: limit.id, class: "form-label" }, "Maximum active requests"),
            limit,
        );
        const publication = node(
            "fieldset",
            { class: "record-form-section" },
            node("legend", { class: "h6" }, "Policy decision"),
            node(
                "label",
                { for: reason.id, class: "form-label" },
                "Reason for this section policy",
            ),
            reason,
        );
        const form = node(
            "form",
            { class: "record-form", "aria-label": "Section waitlist policy" },
            availability,
            publication,
            error,
        );
        const submit = node(
            "button",
            { type: "submit", class: "btn btn-primary" },
            "Review waitlist policy",
        );
        form.append(node("div", { class: "d-flex flex-wrap gap-2 my-3" }, submit));
        const edit = () =>
            render(body,
                explanation(),
                notice(
                    `${current.waiting_count} existing requests. This setting belongs to this section. Other sections keep their own settings.`,
                ),
                form,
                back ? action("Back to section", back) : null,
            );
        edit();
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            ui.task(async () => {
                error.textContent = "";
                try {
                    const review = await send(
                        body,
                        `/sis/sections/${section.id}/waitlist/policy/review/`,
                        "POST",
                        {
                            policy: {
                                enabled: enabled.checked,
                                maximum_active: Number(limit.value),
                                ordering: "accepted_fifo",
                                allocation: "oldest_may_register",
                            },
                            version: current.version,
                            reason: reason.value,
                        },
                    );
                    if (!body.isConnected) return;
                    const failure = node("div", { role: "alert", class: "text-danger" });
                    render(body,
                        node("h3", {}, "Review section waitlist policy"),
                        explanation(),
                        notice(
                            `${review.policy.enabled ? "Allow" : "Disable new"} waitlist requests · limit ${review.policy.maximum_active} · first accepted, first served. Existing requests retain their priority.`,
                        ),
                        node("p", {}, review.reason),
                        node("p", {}, "This review expires in twenty minutes."),
                        failure,
                        action(
                            "Confirm waitlist policy",
                            async () => {
                                try {
                                    await send(
                                        body,
                                        `/sis/sections/${section.id}/waitlist/policy/confirm/`,
                                        "POST",
                                        review,
                                    );
                                    if (body.isConnected)
                                        render(body,
                                            notice("Section waitlist policy recorded."),
                                            action("View policy", () => policy(section, back)),
                                            back ? action("Back to section", back) : null,
                                        );
                                } catch (e) {
                                    if (body.isConnected) {
                                        failure.textContent = e.message;
                                        if (e.status !== 403)
                                            failure.append(
                                                action("Reload section policy", () =>
                                                    policy(section, back),
                                                ),
                                            );
                                    }
                                }
                            },
                            true,
                        ),
                        action("Revise policy", edit),
                    );
                } catch (e) {
                    if (form.isConnected) error.textContent = e.message;
                }
            }, submit);
        });
    }
    async function place(student, section, back, owner = false, draftCredits = null) {
        const body = open("Waitlist options");
        body.append(notice("Checking your waitlist request…"));
        const base = owner
            ? `/portal/api/waitlists/${student}/sections/${section.id}/`
            : `/sis/sections/${section.id}/waitlist/`;
        const result = owner
            ? await send(body, base)
            : await send(body, `${base}context/`, "POST", { student_id: student });
        if (!body.isConnected) return;
        render(body,
            node("h3", {}, `${result.course_code} · ${result.section_code}`),
            explanation(),
            notice(
                result.rank
                    ? `Current place ${result.rank} of ${result.waiting_count}. ${result.seats_remaining} seats currently available.`
                    : `${result.policy.enabled ? "Waitlisting is allowed for this section." : "New waitlist requests are disabled for this section."} ${result.waiting_count} requests are waiting.`,
            ),
        );
        const credit = !result.entry_id ? window.createRegistrationCreditInput(ui, result, draftCredits, () => {}) : null;
        if (credit) body.append(credit.card);
        if (result.entry_id && result.credits_milli != null) body.append(node('p', {},
            `${result.credits_milli / 1000} ${creditLabel('student_choice', 'Academic credits for this registration')}`));
        if (result.entry_id)
            body.append(
                action("Withdraw waitlist request", () =>
                    change(
                        body,
                        base,
                        student,
                        "cancelled",
                        () => place(student, section, back, owner),
                        owner,
                        null,
                        result.entry_id,
                    ),
                ),
            );
        else if (
            result.policy.enabled &&
            result.waiting_count < result.policy.maximum_active &&
            (result.waiting_count > 0 || result.seats_remaining === 0)
        )
            body.append(
                action(
                    "Join section waitlist",
                    () => {
                        const chosen = credit?.read() ?? null;
                        return change(body, base, student, "requested",
                            () => place(student, section, back, owner, chosen), owner, null, null, chosen);
                    },
                    true,
                ),
            );
        else if (result.policy.enabled && result.waiting_count >= result.policy.maximum_active)
            body.append(
                notice(
                    "This section’s waitlist has reached its request limit. Refresh later or contact the registrar.",
                ),
            );
        else if (!result.entry_id && result.seats_remaining > 0 && !result.waiting_count)
            body.append(
                notice(
                    "A seat is available. Use the normal registration review to check eligibility and fees.",
                ),
            );
        if (
            ui.register &&
            result.seats_remaining > 0 &&
            (result.rank === 1 || (!result.waiting_count && !result.entry_id))
        )
            body.append(
                action(
                    "Review registration and fees",
                    () =>
                        ui.register(student, section.id, () =>
                            place(student, section, back, owner),
                        ),
                    true,
                ),
            );
        body.append(
            action("Refresh waitlist", () => place(student, section, back, owner)),
            back ? action("Back to registration", back) : null,
        );
    }
    async function change(
        body,
        base,
        student,
        actionName,
        back,
        owner = false,
        reason = null,
        entry = null,
        creditsMilli = null,
        reopen = null,
    ) {
        body.querySelector(':scope > [data-waitlist-review-recovery]')?.remove();
        const pending = notice(t.loading_review);
        const progress = node('div', { 'data-waitlist-review-recovery': '' }, pending);
        const attempt = (attempts.get(body) || 0) + 1;
        attempts.set(body, attempt);
        body.append(progress);
        const valid = anchor => body.isConnected && body.contains(anchor) && attempts.get(body) === attempt;
        let review;
        try {
            review = await request(`${base}review/`, "POST", {
                student_id: student, action: actionName, entry_id: entry, credits_milli: creditsMilli,
                ...(reason ? { reason } : {}),
            });
        } catch (failure) {
            if (!valid(pending) || denied(body, failure)) return;
            pending.textContent = t.review_failed;
            pending.setAttribute('tabindex', '-1');
            progress.append(action(t.refresh, () => reopen ? reopen(reason) : back()));
            pending.focus();
            return;
        }
        if (!valid(pending)) return;
        const reviewedReason = review.reason ?? reason;
        const reviewedCredits = review.credits_milli ?? creditsMilli;
        const error = node("div", {
            role: "alert", tabindex: -1, class: portal ? "campus-notice" : "text-danger",
        });
        let busy = false;
        const accept = action("Confirm waitlist change", async () => {
            if (busy || !valid(error)) return;
            busy = accept.disabled = true;
            try {
                await request(`${base}confirm/`, "POST", {
                    ...review, student_id: student, credits_milli: reviewedCredits,
                });
                if (!valid(error)) return;
                const completed = notice("Waitlist change recorded.");
                completed.setAttribute('tabindex', '-1');
                render(body, completed, action("View current waitlist", back));
                completed.focus();
            } catch (failure) {
                if (!valid(error) || denied(body, failure)) return;
                if ([409, 422].includes(failure.status)) {
                    accept.remove();
                    error.replaceChildren(node('p', {}, t.stale),
                        action(t.refresh, () => reopen ? reopen(reviewedReason) : back()));
                } else {
                    error.replaceChildren(node('p', {}, t.uncertain));
                }
                error.focus();
            } finally {
                busy = accept.disabled = false;
            }
        }, true);
        render(body,
            node("h3", {}, actionName === "requested" ? "Review waitlist request"
                : actionName === "removed" ? "Review waitlist removal" : "Review waitlist withdrawal"),
            explanation(),
            node("p", {}, actionName === "requested"
                ? "Your place will be assigned when confirmation is accepted. A browser click or this preview does not reserve a place."
                : "This closes the selected waiting request and preserves its history."),
            reviewedReason ? node("p", {}, reviewedReason) : null,
            reviewedCredits === null ? null : node("p", {},
                `${creditLabel("student_choice", "Academic credits for this registration")}: ${reviewedCredits / 1000}`),
            error, accept, action("Back to waitlist", back),
        );
    }
    async function staff(section, back, after = 0, previous = []) {
        const body = open("Section waitlist");
        body.append(notice("Loading accepted requests…"));
        const data = await send(
            body,
            `/sis/sections/${section.id}/waitlist/${after ? `?after=${after}` : ""}`,
        );
        if (!body.isConnected) return;
        const rows = data.items.map((item) => [
            String(item.rank),
            item.current_name,
            item.current_institutional_id,
            node(
                "div",
                { class: "inline-actions" },
                item.rank === 1 && data.seats_remaining > 0
                    ? action(
                          "Review registration for oldest request",
                          () =>
                              ui.register(item.student_id, section.id, () => staff(section, back)),
                          true,
                      )
                    : node(
                          "span",
                          {},
                          item.rank === 1 ? "Waiting for a seat" : "Earlier requests have priority",
                      ),
                item.rank > 1 && data.seats_remaining > 0 && ui.can?.('sis:registration:waitlist:bypass')
                    ? bypassAction(section, item, () => staff(section, back, after, previous)) : null,
                action("Review removal", () =>
                    remove(body, section, item, () => staff(section, back)),
                ),
                historyAction(item, () => staff(section, back, after, previous)),
            ),
        ]);
        render(body,
            node("h3", {}, data.section_code),
            explanation(),
            notice(
                `${data.policy.enabled ? "New requests allowed" : "New requests disabled"} · ${data.waiting_count} waiting · ${data.seats_remaining} available seats. Names and institutional IDs are current.`,
            ),
            after === 0 && ui.registerGroup && ui.can?.('sis:registration:manage') && data.items[0]?.rank === 1
                && data.seats_remaining > 0 ? allocation(section, data, back) : null,
            node(
                "div",
                {
                    class: "table-responsive",
                    tabindex: "0",
                    role: "region",
                    "aria-label": "Accepted waitlist order",
                },
                table(
                    ["Place", "Student (current)", "Institutional ID (current)", "Action"],
                    rows,
                    "Accepted waitlist order",
                ),
            ),
            !data.items.length ? node("p", {}, "No active waitlist requests.") : null,
            ui.can?.('sis:registration:waitlist:bypass') ? action(
                bypassText('history', 'Bypass decision history'),
                () => bypassHistory(section, () => staff(section, back, after, previous)),
            ) : null,
            previous.length
                ? action("Previous waitlist page", () =>
                      staff(section, back, previous.at(-1), previous.slice(0, -1)),
                  )
                : null,
            data.next_after
                ? action("Next waitlist page", () =>
                      staff(section, back, data.next_after, [...previous, after]),
                  )
                : null,
            ui.can?.("sis:registration:policy")
                ? action("Waitlist policy", () => policy(section, () => staff(section, back)))
                : null,
            back ? action("Back to section", back) : null,
        );
    }
    function historyAction(item, back) {
        if (!ui.historyChecks || !['sis:history:verify', 'sis:audit:read', 'sis:student:read',
            'sis:registration:waitlist', 'sis:registration:manage'].every(permission => ui.can?.(permission))) return null;
        const control = action(ui.historyCheckLabels?.check_waitlist || 'Check waitlist request history',
            () => ui.historyChecks().open('waitlist', item.entry_id, back));
        control.prepend(node('i', { class: 'bi bi-shield-check', 'aria-hidden': 'true' }));
        return control;
    }
    function allocation(section, data, back) {
        const count = node('input', { type: 'number', id: 'waitlist-allocation-count', class: 'form-control',
            min: '1', max: Math.min(20, data.items.length, data.seats_remaining), step: '1', value: '1', required: true,
            'aria-describedby': 'waitlist-allocation-help' });
        const review = action(allocationText('review'), () => {
            if (!count.reportValidity()) return;
            const chosen = data.items.slice(0, Number(count.value)).map(item => ({
                id: item.student_id, name: item.current_name, institutional_id: item.current_institutional_id,
            }));
            return ui.registerGroup(section.id, chosen, () => staff(section, back), allocationText('back'));
        }, true);
        review.prepend(node('i', { class: 'bi bi-people', 'aria-hidden': 'true' }));
        return node('section', { class: 'record-section mb-3', 'aria-labelledby': 'waitlist-allocation-heading' },
            node('h3', { id: 'waitlist-allocation-heading', class: 'h6' }, allocationText('title')),
            node('p', { id: 'waitlist-allocation-help', class: 'form-text' }, allocationText('help')),
            node('div', { class: 'mb-3', style: 'max-width: 16rem' },
                node('label', { for: count.id, class: 'form-label' }, allocationText('count')), count), review);
    }
    async function bypassHistory(section, back, before = null, through = null, previous = []) {
        const body = open(bypassText('history', 'Bypass decision history'));
        body.append(notice(bypassText('loading_history', 'Loading recorded bypass decisions…')));
        const query = new URLSearchParams();
        if (before !== null) query.set('before', String(before));
        if (through !== null) query.set('through', String(through));
        const data = await send(body, `/sis/sections/${section.id}/waitlist/bypass/history/${query.size ? `?${query}` : ''}`);
        if (!body.isConnected) return;
        const cards = data.items.map(item => {
            const details = node('dl', { class: 'row mb-0' });
            for (const [label, value] of [
                [bypassText('recorded_at', 'Recorded decision time'), item.effective_at],
                [bypassText('earlier', 'Earlier waiting requests'), String(item.earlier_requests)],
                [bypassText('reason', 'Reason'), item.reason],
                [bypassText('actor', 'Staff account reference'), item.actor_id],
                [bypassText('enrollment', 'Accepted registration reference'), item.enrollment_id],
            ]) details.append(node('dt', { class: 'col-sm-4' }, label), node('dd', { class: 'col-sm-8 text-break' }, value));
            return node('article', { class: 'record-section', 'aria-label': item.current_name },
                node('h3', { class: 'h6 text-break' }, item.current_name),
                node('p', { class: 'text-secondary text-break' }, item.current_institutional_id), details);
        });
        render(body,
            node('h3', { class: 'h5 text-break' }, data.section_code),
            node('p', {}, bypassText('history_help',
                'Recorded reasons and registration references remain unchanged after later queue changes or drops. Student names and institutional IDs below are current. Access to this history does not grant profile access.')),
            ...cards,
            !cards.length ? notice(bypassText('empty_history', 'No waitlist bypass decisions are recorded for this section.')) : null,
            node('div', { class: 'd-flex flex-wrap gap-2 my-3' },
                previous.length ? action(bypassText('newer', 'Newer bypass decisions'), () =>
                    bypassHistory(section, back, previous.at(-1), data.through, previous.slice(0, -1))) : null,
                data.next_before !== null ? action(bypassText('older', 'Older bypass decisions'), () =>
                    bypassHistory(section, back, data.next_before, data.through, [...previous, before])) : null,
                action(bypassText('refresh_history', 'Refresh bypass history'), () => bypassHistory(section, back)),
                action(bypassText('back_queue', 'Back to queue'), back)),
        );
    }

    function bypassAction(section, item, back) {
        const button = action(bypassText('open', 'Review priority bypass'), () => bypass(section, item, back));
        button.prepend(node('i', { class: 'bi bi-person-check', 'aria-hidden': 'true' }));
        return button;
    }

    function bypass(section, item, back) {
        const body = open(bypassText('title', 'Waitlist priority bypass'));
        const base = `/sis/sections/${section.id}/waitlist/bypass/`;
        let generation = 0;
        const active = version => body.isConnected && version === generation;
        const help = () => node('p', {}, bypassText('help',
            'Register this later request ahead of earlier waiting requests for a documented institutional reason. Earlier requests keep their places. Normal registration eligibility, capacity and charges still apply.'));
        const backButton = () => action(bypassText('back_queue', 'Back to queue'), back);
        const formatMoney = (minor, currency) => ui.money ? ui.money(minor, currency) : `${(minor / 100).toFixed(2)} ${currency}`;
        function edit(draft = '') {
            const version = ++generation;
            const reason = node('textarea', { id: 'waitlist-bypass-reason', class: 'form-control',
                required: true, maxlength: 1000, rows: 4 });
            reason.value = draft;
            const error = node('div', { role: 'alert', class: 'text-danger', tabindex: '-1' });
            const submit = node('button', { type: 'submit', class: 'btn btn-primary' },
                bypassText('review', 'Review bypass and registration'));
            const form = node('form', { class: 'record-form', 'aria-label': bypassText('title', 'Waitlist priority bypass') },
                node('fieldset', { class: 'record-form-section' },
                    node('legend', { class: 'h6' }, item.current_name),
                    node('p', { class: 'text-secondary text-break' }, item.current_institutional_id),
                    node('label', { for: reason.id, class: 'form-label' },
                        bypassText('reason_label', 'Institutional reason for this bypass')), reason),
                error, node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, submit, backButton()));
            render(body, help(), form);
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!form.reportValidity()) return;
                const captured = reason.value;
                ui.task(async () => {
                    try {
                        const reviewed = await send(body, `${base}review/`, 'POST', {
                            student_id: item.student_id, entry_id: item.entry_id, reason: captured,
                        });
                        if (!active(version)) return;
                        if (reason.value !== captured) {
                            error.textContent = bypassText('draft_changed',
                                'Your reason changed while the review loaded. Review your latest text again.');
                            error.focus();
                            return;
                        }
                        review(reviewed);
                    } catch (failure) {
                        if (active(version) && error.isConnected) {
                            error.textContent = failure.message;
                            error.focus();
                        }
                    }
                }, submit);
            });
        }
        function review(reviewed) {
            const version = ++generation;
            const details = node('dl', { class: 'row mb-0' });
            for (const [label, value] of [
                [bypassText('student', 'Student (current)'),
                    `${reviewed.student.given_name} ${reviewed.student.family_name} · ${reviewed.student.institutional_id}`],
                [bypassText('section', 'Section'), reviewed.section.code],
                [bypassText('course', 'Course'), `${reviewed.section.course_code} — ${reviewed.section.course_title}`],
                [bypassText('credits', 'Academic credits'), String((reviewed.student.credits_milli ?? reviewed.section.credits_milli) / 1000)],
                [bypassText('earlier', 'Earlier waiting requests'), String(reviewed.earlier_requests)],
                [bypassText('seats', 'Available seats'), String(reviewed.section.seats_remaining)],
                [bypassText('reason', 'Reason'), reviewed.reason],
            ]) details.append(node('dt', { class: 'col-sm-4' }, label),
                node('dd', { class: 'col-sm-8 text-break' }, value));
            const charges = reviewed.student.charges;
            const billing = node('section', { class: 'record-section', 'aria-label': bypassText('charges', 'Registration charges') },
                node('h3', { class: 'h6' }, bypassText('charges', 'Registration charges')),
                node('ul', {}, ...(charges.items || []).map(charge => node('li', {},
                    `${charge.name || ''} · ${formatMoney(charge.minor, charge.currency || charges.currency)} · ${charge.status === 'new'
                        ? bypassText('new_charge', 'New charge') : bypassText('not_due', 'Already assessed; no new charge')}`))),
                node('ul', { class: 'text-danger' }, ...(charges.problems || []).map(problem => node('li', {}, problem))),
                node('p', {}, `${bypassText('total', 'Total new charges')}: ${charges.total_minor === null
                    ? bypassText('unavailable', 'Unavailable') : formatMoney(charges.total_minor, charges.currency)}`));
            const error = node('div', { role: 'alert', class: 'text-danger', tabindex: '-1' });
            const command = Object.fromEntries(['operation_id', 'student_id', 'person_id', 'entry_id', 'version',
                'assessment_revision', 'reason', 'review_token'].map(key => [key, reviewed[key]]));
            const controls = node('div', { class: 'd-flex flex-wrap gap-2 my-3' });
            if (reviewed.can_confirm) controls.append(action(bypassText('confirm', 'Confirm bypass and register'), async () => {
                try {
                    await send(body, `${base}confirm/`, 'POST', command);
                    if (!active(version)) return;
                    ++generation;
                    render(body, notice(bypassText('success',
                        'Registration completed with the reviewed waitlist bypass.')), backButton());
                } catch (failure) {
                    if (active(version) && error.isConnected) {
                        error.textContent = failure.message;
                        error.focus();
                    }
                }
            }, true));
            controls.append(
                action(bypassText('refresh', 'Refresh bypass review'), async () => {
                    try {
                        const refreshed = await send(body, `${base}review/`, 'POST', {
                            student_id: item.student_id, entry_id: item.entry_id, reason: reviewed.reason,
                        });
                        if (active(version)) review(refreshed);
                    } catch (failure) {
                        if (active(version) && error.isConnected) {
                            error.textContent = failure.message;
                            error.focus();
                        }
                    }
                }),
                action(bypassText('revise', 'Revise reason'), () => edit(reviewed.reason)), backButton());
            render(body,
                node('p', {}, bypassText('review_help',
                    'Check the selected student, section, charges and reason. This review expires after twenty minutes and reserves no seat. A changed queue, registration source or price requires a fresh review.')),
                node('section', { class: 'record-section' }, details),
                billing,
                node('section', { class: 'record-section' },
                    node('h3', { class: 'h6' }, bypassText('checks', 'Registration checks')),
                    node('ul', {}, ...reviewed.student.readiness.map(check => node('li', {},
                        check.code === 'waitlist' ? bypassText('priority_notice',
                            'This review explicitly requests an exception to waitlist priority.') : check.message))),
                    ...(reviewed.student.issues.length ? [node('ul', { class: 'text-danger' },
                        ...reviewed.student.issues.map(issue => node('li', {}, issue)))] : [])),
                !reviewed.can_confirm ? notice(bypassText('blocked',
                    'Resolve the listed registration, seat or pricing issues, then refresh this review.')) : null,
                error, controls,
            );
        }
        edit();
    }

    function remove(body, section, item, back, draft = '') {
        const reason = node("textarea", {
            id: "waitlist-removal-reason",
            class: "form-control",
            required: true,
            maxlength: 1000,
        });
        reason.value = draft;
        const form = node(
            "form",
            { class: "record-form", "aria-label": "Remove waitlist request" },
            node(
                "label",
                { for: reason.id, class: "form-label" },
                "Reason for removing this request",
            ),
            reason,
        );
        const submit = node(
            "button",
            { type: "submit", class: "btn btn-primary" },
            "Review waitlist removal",
        );
        form.append(submit);
        render(body,
            node("h3", {}, `Remove request for ${item.current_name}`),
            form,
            action("Back to queue", back),
        );
        reason.focus();
        let busy = false;
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            if (busy || !form.reportValidity()) return;
            busy = reason.readOnly = true;
            ui.task(
                async () => {
                    try {
                        await change(
                            body,
                            `/sis/sections/${section.id}/waitlist/`,
                            item.student_id,
                            "removed",
                            back,
                            false,
                            reason.value,
                            item.entry_id,
                            null,
                            retained => remove(body, section, item, back, retained),
                        );
                    } finally { busy = reason.readOnly = false; }
                },
                submit,
            );
        });
    }
    async function mine(student, back, after = null, previous = []) {
        const body = open("Your waitlist requests");
        body.append(notice("Loading your requests…"));
        const page = await send(
            body,
            `/portal/api/waitlists/${student}/${after ? `?after=${encodeURIComponent(after)}` : ""}`,
        );
        if (!body.isConnected) return;
        render(body,
            explanation(),
            ...page.items.map((item) =>
                node(
                    "section",
                    { class: "campus-surface" },
                    node("h3", {}, `${item.course_code} · ${item.section_code}`),
                    node(
                        "p",
                        {},
                        item.status === "active"
                            ? `Waiting · current place ${item.rank}`
                            : {
                                  cancelled: "Withdrawn from waitlist",
                                  removed: "Removed by registrar review",
                                  registered: "Completed by registration",
                              }[item.status],
                    ),
                    item.credits_milli == null ? null : node("p", {},
                        `${creditLabel("student_choice", "Academic credits for this registration")}: ${item.credits_milli / 1000}`),
                    item.status === "active"
                        ? action("Waitlist options", () =>
                              place(
                                  student,
                                  { id: item.section_id },
                                  () => mine(student, back, after, previous),
                                  true,
                              ),
                          )
                        : null,
                ),
            ),
            !page.items.length ? node("p", {}, "You have no recorded waitlist requests.") : null,
            previous.length
                ? action("Previous request page", () =>
                      mine(student, back, previous.at(-1), previous.slice(0, -1)),
                  )
                : null,
            page.next_after
                ? action("Next request page", () =>
                      mine(student, back, page.next_after, [...previous, after]),
                  )
                : null,
            back ? action("Back to registration", back) : null,
        );
    }
    return { policy, place, staff, mine };
};
