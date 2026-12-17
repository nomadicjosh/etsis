window.createReceivedDirectoryPrivacy = function (ui) {
    "use strict";
    const { node, request, open: drawer, labels: L } = ui;
    const key = value => typeof value === "string" && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    let generation = 0;
    function clear() { generation++; }
    function open(student) {
        const host = drawer(L.staff_title, student), ticket = ++generation;
        const current = () => ticket === generation && window.privateWorkflowActive(host);
        const status = node("p", { role: "status", tabindex: "-1", class: "text-break" });
        const body = node("div", { class: "text-break" });
        const task = (run,control) => ui.task ? ui.task(run,control) : Promise.resolve().then(run).catch(() => {});
        const recovery = window.createPrivateDecisionControls({node,task,root:host,status,deniedMessage:L.denied,
            onDenied: () => {
                clear();
                host.removeAttribute("data-private-confirmation-pending");
                ui.invalidate?.(host, { retiredTitle: L.staff_title });
            },
        });
        const help = node("p", {}, L.staff_help);host.append(help, status, body);
        let busy = false, person = null;
        const path = `/sis/students/${encodeURIComponent(student)}/directory-privacy/received/`;
        function button(label,run) {
            const control = node("button",{type:"button",class:"btn btn-outline-secondary me-2 mb-2"},label);
            control.addEventListener("click",() => {
                if (current() && host.contains(control) && !control.disabled && !recovery.pending) return task(run,control);
            });return control;
        }
        const calendarDate = value => typeof value === "string" && /^\d{4}-\d{2}-\d{2}$/.test(value)
            && Number.isFinite(Date.parse(value)) && new Date(value).toISOString().slice(0, 10) === value;
        async function read(minimum = 0) {
            return recovery.guard(async () => {
                const context = await request(path);
                if (context?.student_id !== student || !key(context.person_id) || person !== null && person !== context.person_id)
                    throw Object.assign(new Error(L.denied),{status:403});
                if (typeof context.name !== "string" || typeof context.institutional_id !== "string"
                    || !Number.isSafeInteger(context.version) || context.version < minimum
                    || !Number.isSafeInteger(context.identity_version) || context.identity_version < 0
                    || !key(context.operation_id) || !/^[a-f0-9]{64}$/.test(context.revision)
                    || !/^\d{4}-\d{2}-\d{2}$/.test(context.today)
                    || !["none_recorded", "requested", "rescinded"].includes(context.online_status)
                    || !Array.isArray(context.legacy_restriction_ids)
                    || !context.legacy_restriction_ids.every(key)
                    || new Set(context.legacy_restriction_ids).size !== context.legacy_restriction_ids.length
                    || !context.legacy_restriction_revisions
                    || Object.keys(context.legacy_restriction_revisions).length !== context.legacy_restriction_ids.length
                    || context.legacy_restriction_ids.some(id => !/^[a-f0-9]{64}$/.test(context.legacy_restriction_revisions[id]))
                    || !context.legacy_restriction_dates
                    || Object.keys(context.legacy_restriction_dates).length !== context.legacy_restriction_ids.length
                    || context.legacy_restriction_ids.some(id => {
                        const dates = context.legacy_restriction_dates[id];
                        return !calendarDate(dates?.starts_on)
                            || (dates.ends_on !== null && (!calendarDate(dates.ends_on) || dates.ends_on < dates.starts_on));
                    })
                    || !Array.isArray(context.pending_legacy_holds)
                    || context.pending_legacy_holds.some(id => !context.legacy_restriction_ids.includes(id))
                    || !context.reviewed_legacy_operations || !context.reviewed_legacy_holds
                    || Object.keys(context.reviewed_legacy_operations).length !== Object.keys(context.reviewed_legacy_holds).length
                    || Object.entries(context.reviewed_legacy_holds).some(([id, date]) =>
                        !context.legacy_restriction_ids.includes(id) || typeof date !== "string" || !/^\d{4}-\d{2}-\d{2}$/.test(date)
                        || !key(context.reviewed_legacy_operations[id]) || context.pending_legacy_holds.includes(id))
                    || typeof context.legacy_review_required !== "boolean"
                    || (context.legacy_status !== "restricted" && context.legacy_review_required !== (context.legacy_status === "needs_review"))
                    || !["none_recorded", "restricted", "needs_review", "not_current"].includes(context.legacy_status)
                    || (context.external !== null && (!key(context.external.operation_id)
                        || !["requested", "rescinded"].includes(context.external.action)
                        || !["paper","secure_message","verified_email","institution_record"].includes(context.external.method)
                        || !["received_on","evidence_reference","policy_reference","reason","recorded_at"]
                            .every(key => typeof context.external[key] === "string")))) throw new Error(L.staff_failed);
                person = context.person_id;return context;
            });
        }
        function describe(label, value) {
            return node("div", { class: "mb-2" }, node("strong", {}, label),
                node("p", { class: "mb-0 text-break", style: "white-space: pre-wrap" }, value));
        }
        const retry = button(L.staff_refresh,load);
        async function load() {
            if (busy || !current() || recovery.pending) return;
            busy = true;retry.disabled = true;body.replaceChildren();status.textContent = L.loading;
            try {
                const context = await read();if (!current()) return;
                render(context);status.textContent = L.staff_loaded;
            } catch (error) {
                if (!current()) return;body.replaceChildren(retry);status.textContent = L.staff_failed;status.focus();
            } finally {busy = false;if (current()) retry.disabled = false;}
        }
        function activePanel(panel) { return current() && host.contains(panel); }
        async function readReceipt(reference, command = null) {
            const receipt = await request(path + `receipts/${reference}/`);
            if (receipt?.student_id !== student || receipt.person_id !== person || receipt.operation_id !== reference
                || !Number.isSafeInteger(receipt.version) || receipt.version < 1
                || !["requested","rescinded","voided","hold_verified","hold_voided"].includes(receipt.action)
                || !["paper","secure_message","verified_email","institution_record"].includes(receipt.method)
                || typeof receipt.effective_at !== "string" || !/^\d{4}-\d{2}-\d{2}T/.test(receipt.effective_at)
                || !Number.isFinite(Date.parse(receipt.effective_at))
                || (receipt.action.endsWith("voided") ? receipt.received_on !== null : !/^\d{4}-\d{2}-\d{2}$/.test(receipt.received_on))
                || ((receipt.legacy_restriction_id !== undefined || receipt.action.startsWith("hold_"))
                    && !key(receipt.legacy_restriction_id))
                || command && (receipt.legacy_restriction_id !== command.legacy_restriction_id
                    || receipt.version !== command.version + 1 || receipt.action !== command.action
                    || receipt.method !== command.method || receipt.received_on !== command.received_on))
                throw Object.assign(new Error(L.denied),{status:403});
            return receipt;
        }
        function showReceipt(target, receipt) {
            const title = node("h3",{class:"h5",tabindex:"-1"},L.staff_receipt_title);
            target.replaceChildren(title, node("p",{class:"text-break"},L.staff_receipt_reference + " ",node("code",{},receipt.operation_id)),
                describe(L.staff_action,L[`staff_receipt_${receipt.action}`]),
                ...(receipt.legacy_restriction_id ? [describe(L.staff_legacy_reference,receipt.legacy_restriction_id)] : []),
                ...(receipt.received_on ? [describe(
                    receipt.action === "hold_verified" ? L.staff_hold_date : L.staff_received_on, receipt.received_on
                )] : []),
                describe(L.staff_recorded_at,receipt.effective_at),describe(L.staff_method,L[`staff_${receipt.method}`]),
                node("p",{},L.staff_receipt_help));
            title.focus();
        }
        function finder(target) {
            const box = node("section",{class:"border rounded p-3 my-3","aria-label":L.staff_receipt_find});
            const form = node("form"), input = node("input",{id:"received-privacy-reference",class:"form-control",type:"text",
                required:true,maxlength:26,pattern:"[0-7][0-9A-HJKMNP-TV-Z]{25}",autocomplete:"off",spellcheck:"false"});
            const submit = node("button",{class:"btn btn-primary mt-2",type:"submit"},L.staff_receipt_check);
            const notice = node("p",{role:"status",tabindex:"-1"});
            const result = node("div");
            form.append(node("label",{for:input.id,class:"form-label"},L.staff_receipt_reference),input,submit);
            box.append(form,notice,result); target.replaceChildren(box); input.focus();
            let checking = false;
            function missing() {
                notice.setAttribute("role","alert");notice.textContent = L.staff_receipt_failed;notice.focus();
            }
            form.addEventListener("submit", event => {
                event.preventDefault();
                if (!activePanel(box) || recovery.pending || checking || !form.reportValidity() || !key(input.value)) return;
                const reference = input.value;
                checking = true;input.readOnly = true;submit.disabled = true;
                result.replaceChildren();notice.setAttribute("role","status");notice.textContent = L.loading;
                task(async () => {
                    try {
                        const saved = await recovery.guard(async () => {
                            try {return await readReceipt(reference);}
                            catch (error) {
                                if (error.status === 404 || !activePanel(box) || recovery.pending) return null;
                                throw error;
                            }
                        });
                        if (!activePanel(box) || recovery.pending) return;
                        if (!saved) {missing();return;}
                        notice.textContent = "";showReceipt(result,saved);
                    } catch {
                        if (activePanel(box) && !recovery.pending) missing();
                    } finally {checking = false;input.readOnly = false;submit.disabled = false;}
                });
            });
        }
        function render(context) {
            host.replaceChildren(help,status,body);
            const summary = node("div"), form = node("form"), fields = node("fieldset");
            const external = context.external;
            function summarize(data) {
                const e = data.external;
                summary.replaceChildren(node("p", { class: "fw-semibold" }, `${data.name} · ${data.institutional_id}`),
                    describe(L.staff_online,L[`owner_${data.online_status === "none_recorded" ? "none" : data.online_status}`]),
                    describe(L.staff_legacy,L[data.legacy_status]),
                    ...(data.pending_legacy_holds.length
                        ? [
                            node('p', { class: 'alert alert-warning' }, L.staff_unverified),
                            node('p', { class: 'form-text' }, L.staff_legacy_evidence),
                        ] : []),
                    node("p",{class:"alert alert-info"},e ? L[`staff_${e.action}`] : L.staff_none));
                for (const [id, date] of Object.entries(data.reviewed_legacy_holds ?? {}))
                    summary.append(describe(L.staff_hold_verified, id + " · " + date));
                if (e) summary.append(describe(L.staff_received_on,e.received_on),describe(L.staff_recorded_at,e.recorded_at),
                    describe(L.staff_method,L[`staff_${e.method}`]),describe(L.staff_evidence,e.evidence_reference),
                    describe(L.staff_policy,e.policy_reference),describe(L.staff_reason,e.reason),
                    ...(e.legacy_restriction_id ? [describe(L.staff_legacy_reference,e.legacy_restriction_id)] : []));
            }
            const lookup = node("div");
            const find = button(L.staff_receipt_find,() => finder(lookup));
            summarize(context);body.replaceChildren(summary,find,lookup);
            const action = node("select", { class: "form-select", required: true });
            const actionLabel = value => L[`staff_${({ requested: "request", rescinded: "rescind", voided: "void",
                hold_verified: "verify_hold", hold_voided: "void_hold" })[value]}`];
            for (const value of [external?.action === "requested" ? "rescinded" : "requested",
                ...(external ? ["voided"] : []), ...(context.legacy_restriction_ids.length ? ["hold_verified"] : []),
                ...(Object.keys(context.reviewed_legacy_operations).length ? ["hold_voided"] : [])])
                action.append(node("option", { value }, actionLabel(value)));
            const legacy = node("select", { class: "form-select" });
            function legacyChoices(ids, selected = "") {
                legacy.replaceChildren(node("option", { value: "" }, L.staff_legacy_none),
                    ...ids.map(id => {
                        const dates = context.legacy_restriction_dates[id];
                        const range = dates.ends_on ? L.staff_legacy_range : L.staff_legacy_open_range;
                        return node("option", { value: id }, range.replace("{start}", dates.starts_on)
                            .replace("{end}", dates.ends_on ?? "").replace("{id}", id));
                    }));
                legacy.value = ids.includes(selected) ? selected : "";
            }
            legacyChoices(context.legacy_restriction_ids);
            const received = node("input", { type: "date", class: "form-control", required: true, value: context.today, max: context.today });
            const method = node("select", { class: "form-select", required: true });
            for (const value of ["paper", "secure_message", "verified_email", "institution_record"])
                method.append(node("option", { value }, L[`staff_${value}`]));
            const evidence = node("input", { type: "text", class: "form-control", maxlength: "200", required: true });
            const policy = node("input", { type: "text", class: "form-control", maxlength: "200", required: true });
            const reason = node("textarea", { class: "form-control", rows: "3", maxlength: "1000", required: true });
            const verified = node("input", { type: "checkbox", class: "form-check-input me-2", required: true });
            const voidHelp = node("p", { class: "alert alert-warning", hidden: true }, L.staff_void_help);
            const label = (text, control) => node("label", { class: "d-block mb-3" }, text, control);
            const legacyField = label(L.staff_legacy_reference, legacy);
            const dateLabel = node("span", {}, L.staff_received_on);
            fields.append(label(L.staff_action, action), legacyField, voidHelp, label(dateLabel, received), label(L.staff_method, method),
                label(L.staff_evidence, evidence), label(L.staff_policy, policy), label(L.staff_reason, reason), label(L.staff_verified, verified));
            form.append(fields);
            const synchronize = () => {
                if (!current() || recovery.pending) return;
                const voiding = action.value.endsWith("voided");
                const hold = action.value.startsWith("hold_");
                received.required = !voiding;
                received.disabled = voiding;
                const sourceIds = hold && voiding ? Object.keys(context.reviewed_legacy_operations) : context.legacy_restriction_ids;
                legacyChoices(sourceIds, legacy.value);
                legacyField.hidden = !context.legacy_restriction_ids.length || action.value === "voided";
                legacy.disabled = legacyField.hidden;
                legacy.required = hold;
                dateLabel.textContent = hold ? L.staff_hold_date : L.staff_received_on;
                voidHelp.hidden = !voiding;
                voidHelp.textContent = hold ? L.staff_void_hold_help : L.staff_void_help;
            };
            synchronize();
            form.addEventListener("change",synchronize);
            const restart = button(L.staff_restart,load);restart.hidden = true;body.append(restart);
            let reviewed = null;
            window.mountPrivateReviewForm({node,task,root:host,form,controls:recovery,
                button:(label,run) => {const control = button(label,run);body.append(control);return control;},
                labels:{review:L.staff_review,confirm:L.staff_confirm,refresh:L.staff_refresh},capture:() => null,
                refresh:async () => {
                    try {
                        const fresh = await read();if (!current()) return;
                        if ((fresh.external?.operation_id || null) !== (external?.operation_id || null)) {
                            restart.hidden = false;throw new Error(L.staff_source_changed);
                        }
                        if (legacy.value && fresh.legacy_restriction_revisions[legacy.value]
                            !== context.legacy_restriction_revisions[legacy.value]) {
                            restart.hidden = false;throw new Error(L.staff_source_changed);
                        }
                        if (action.value === "hold_voided" && fresh.reviewed_legacy_operations[legacy.value]
                            !== context.reviewed_legacy_operations[legacy.value]) {
                            restart.hidden = false;throw new Error(L.staff_source_changed);
                        }
                        context = fresh;synchronize();summarize(fresh);received.max = fresh.today;status.textContent = L.staff_draft_refreshed;
                    } catch (error) {
                        if (current()) {status.textContent = restart.hidden ? L.staff_failed : L.staff_source_changed;status.focus();}
                        throw error;
                    }
                },
                send:async () => recovery.guard(async () => {
                    lookup.replaceChildren();
                    const command = {person_id:context.person_id,student_id:student,identity_version:context.identity_version,
                        version:context.version,operation_id:context.operation_id,revision:context.revision,action:action.value,
                        received_on:action.value.endsWith("voided") ? null : received.value,
                        target_operation_id:action.value === "voided" ? external.operation_id
                            : action.value === "hold_voided" ? context.reviewed_legacy_operations[legacy.value] : null,method:method.value,
                        evidence_reference:evidence.value.trim(),policy_reference:policy.value.trim(),reason:reason.value.trim(),verified:verified.checked,
                        ...(!legacy.disabled && legacy.value ? { legacy_restriction_id: legacy.value } : {}),
                        ...(action.value.startsWith("hold_") ? { legacy_restriction_revision: context.legacy_restriction_revisions[legacy.value] } : {})};
                    try {
                        const result = await request(path + "review/","POST",command);
                        if (!current()) return null;
                        if (!result?.command || !Object.keys(command).every(key => result.command[key] === command[key])
                            || typeof result.review_token !== "string") throw new Error();
                        reviewed = result;return result;
                    } catch (error) {throw Object.assign(new Error(L.staff_review_failed),{status:error.status});}
                }),
                comparison:r => [node("p",{role:"status"},L.staff_reviewed),
                    describe(L.staff_receipt_reference,r.command.operation_id),
                    describe(L.staff_action,actionLabel(r.command.action)),
                    ...(r.command.legacy_restriction_id ? [describe(L.staff_legacy_reference,r.command.legacy_restriction_id)] : []),
                    describe(r.command.action === "hold_verified" ? L.staff_hold_date : L.staff_received_on,r.command.received_on || "—"),describe(L.staff_method,L[`staff_${r.command.method}`]),
                    describe(L.staff_evidence,r.command.evidence_reference),describe(L.staff_policy,r.command.policy_reference),describe(L.staff_reason,r.command.reason)],
                commit:async token => {
                    const receipt = await request(path + "confirm/","POST",{...reviewed.command,review_token:token});
                    if (!current()) return null;
                    if (receipt?.student_id !== student || receipt.person_id !== context.person_id
                        || receipt.operation_id !== reviewed.command.operation_id || receipt.action !== reviewed.command.action
                        || receipt.legacy_restriction_id !== reviewed.command.legacy_restriction_id
                        || receipt.version !== reviewed.command.version + 1) throw new Error();
                    return receipt;
                },
                checkSaved:{
                    label:L.staff_receipt_check,failed:L.staff_receipt_failed,
                    read:r => readReceipt(r.command.operation_id,r.command),
                    show:receipt => {
                        if (!current()) return;
                        host.replaceChildren(help,status,body);status.textContent = "";
                        showReceipt(body,receipt);
                        body.append(button(L.staff_receipt_current,load));
                    },
                },
                current:receipt => read(receipt.version),
                saved:fresh => {if (current()) {render(fresh);status.textContent = L.staff_saved;status.focus();}},
            });
        }
        void load();
    }
    return { open, clear };
};
