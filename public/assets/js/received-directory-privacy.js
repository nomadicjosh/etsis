window.createReceivedDirectoryPrivacy = function (ui) {
    "use strict";
    const { node, request, open: drawer, labels: L } = ui;
    let generation = 0;
    function clear() { generation++; }
    function open(student) {
        const host = drawer(L.staff_title, student);
        const ticket = ++generation;
        const current = () => ticket === generation && host.isConnected;
        const status = node("p", { role: "status", tabindex: "-1", class: "text-break" });
        const body = node("div", { class: "text-break" });
        const refresh = node("button", { type: "button", class: "btn btn-outline-secondary" }, L.refresh);
        host.append(node("p", {}, L.staff_help), status, body, refresh);
        let busy = false;
        const path = `/sis/students/${encodeURIComponent(student)}/directory-privacy/received/`;
        function deny() { body.replaceChildren(); status.textContent = L.denied; status.focus(); }
        function describe(label, value) {
            return node("div", { class: "mb-2" }, node("strong", {}, label),
                node("p", { class: "mb-0 text-break", style: "white-space: pre-wrap" }, value));
        }
        async function load(message = null, focus = false) {
            if (busy || !current()) return;
            busy = true; refresh.disabled = true; body.replaceChildren(); status.textContent = L.loading;
            try {
                const context = await request(path);
                if (!current()) return;
                if (context.student_id !== student || typeof context.person_id !== "string"
                    || typeof context.name !== "string" || typeof context.institutional_id !== "string"
                    || !Number.isInteger(context.version) || !Number.isInteger(context.identity_version)
                    || !/^[0-9A-HJKMNP-TV-Z]{26}$/.test(context.operation_id)
                    || !/^[a-f0-9]{64}$/.test(context.revision)
                    || typeof context.today !== "string"
                    || !["none_recorded", "requested", "rescinded"].includes(context.online_status)
                    || !["none_recorded", "restricted", "needs_review", "not_current"].includes(context.legacy_status)
                    || (context.external !== null && (!["requested", "rescinded"].includes(context.external.action)
                        || !["operation_id", "received_on", "method", "evidence_reference", "policy_reference", "reason", "recorded_at"]
                            .every(key => typeof context.external[key] === "string")))) throw new Error();
                render(context); status.textContent = message || L.staff_loaded;
                if (focus) status.focus();
            } catch (error) {
                if (!current()) return;
                body.replaceChildren();
                if ([401, 403, 404].includes(error.status)) deny();
                else status.textContent = L.staff_failed;
            } finally {
                busy = false; if (current()) refresh.disabled = false;
            }
        }
        function render(context) {
            const external = context.external;
            body.replaceChildren(node("p", { class: "fw-semibold" }, `${context.name} · ${context.institutional_id}`),
                describe(L.staff_online, L[`owner_${context.online_status === "none_recorded" ? "none" : context.online_status}`]),
                describe(L.staff_legacy, L[context.legacy_status]),
                node("p", { class: "alert alert-info" }, external ? L[`staff_${external.action}`] : L.staff_none));
            if (external) body.append(describe(L.staff_received_on, external.received_on),
                describe(L.staff_recorded_at, external.recorded_at), describe(L.staff_method, L[`staff_${external.method}`]),
                describe(L.staff_evidence, external.evidence_reference),
                describe(L.staff_policy, external.policy_reference), describe(L.staff_reason, external.reason));
            const form = node("form");
            const fields = node("fieldset");
            const action = node("select", { class: "form-select", required: true });
            for (const value of [external?.action === "requested" ? "rescinded" : "requested", ...(external ? ["voided"] : [])])
                action.append(node("option", { value }, L[value === "requested" ? "staff_request" : value === "rescinded" ? "staff_rescind" : "staff_void"]));
            const received = node("input", { type: "date", class: "form-control", required: true, value: context.today, max: context.today });
            const method = node("select", { class: "form-select", required: true });
            for (const value of ["paper", "secure_message", "verified_email", "institution_record"])
                method.append(node("option", { value }, L[`staff_${value}`]));
            const evidence = node("input", { type: "text", class: "form-control", maxlength: "200", required: true });
            const policy = node("input", { type: "text", class: "form-control", maxlength: "200", required: true });
            const reason = node("textarea", { class: "form-control", rows: "3", maxlength: "1000", required: true });
            const verified = node("input", { type: "checkbox", class: "form-check-input me-2", required: true });
            const voidHelp = node("p", { class: "alert alert-warning", hidden: true }, L.staff_void_help);
            const reviewButton = node("button", { type: "submit", class: "btn btn-primary" }, L.staff_review);
            const confirmation = node("div", { class: "mt-3" });
            const label = (text, control) => node("label", { class: "d-block mb-3" }, text, control);
            fields.append(label(L.staff_action, action), voidHelp, label(L.staff_received_on, received), label(L.staff_method, method),
                label(L.staff_evidence, evidence), label(L.staff_policy, policy), label(L.staff_reason, reason),
                label(L.staff_verified, verified), reviewButton);
            form.append(fields, confirmation); body.append(form);
            let reviewed = null, uncertain = false;
            function invalidate() {
                reviewed = null; confirmation.replaceChildren();
                received.required = action.value !== "voided"; received.disabled = action.value === "voided";
                voidHelp.hidden = action.value !== "voided";
            }
            form.addEventListener("input", invalidate); form.addEventListener("change", invalidate);
            form.addEventListener("submit", async event => {
                event.preventDefault();
                if (busy || !current() || uncertain || !form.reportValidity()) return;
                reviewed = null; confirmation.replaceChildren();
                const command = { person_id: context.person_id, student_id: student,
                    identity_version: context.identity_version, version: context.version, operation_id: context.operation_id,
                    revision: context.revision, action: action.value,
                    received_on: action.value === "voided" ? null : received.value,
                    target_operation_id: action.value === "voided" ? external.operation_id : null,
                    method: method.value, evidence_reference: evidence.value.trim(), policy_reference: policy.value.trim(),
                    reason: reason.value.trim(), verified: verified.checked };
                busy = true; fields.disabled = true; refresh.disabled = true;
                try {
                    const result = await request(path + "review/", "POST", command);
                    if (!current()) return;
                    if (!result.command || !Object.keys(command).every(key => result.command[key] === command[key])
                        || typeof result.review_token !== "string") throw new Error();
                    reviewed = result; confirmation.replaceChildren(node("p", { role: "status" }, L.staff_reviewed),
                        describe(L.staff_action, L[result.command.action === "requested" ? "staff_request"
                            : result.command.action === "rescinded" ? "staff_rescind" : "staff_void"]),
                        describe(L.staff_received_on, result.command.received_on || "—"),
                        describe(L.staff_method, L[`staff_${result.command.method}`]),
                        describe(L.staff_evidence, result.command.evidence_reference),
                        describe(L.staff_policy, result.command.policy_reference), describe(L.staff_reason, result.command.reason));
                    const confirm = node("button", { type: "button", class: "btn btn-primary me-2" }, L.staff_confirm);
                    const edit = node("button", { type: "button", class: "btn btn-outline-secondary" }, L.staff_edit);
                    edit.addEventListener("click", () => { if (!busy) { uncertain = false; fields.disabled = false; invalidate(); reason.focus(); } });
                    confirm.addEventListener("click", async () => {
                        if (busy || !current() || !reviewed) return;
                        busy = true; fields.disabled = true; confirm.disabled = true; edit.disabled = true; refresh.disabled = true;
                        let saved = false;
                        try {
                            const receipt = await request(path + "confirm/", "POST", { ...reviewed.command, review_token: reviewed.review_token });
                            if (!current()) return;
                            if (receipt.student_id !== student || receipt.person_id !== context.person_id
                                || receipt.operation_id !== reviewed.command.operation_id || receipt.action !== reviewed.command.action
                                || receipt.version !== reviewed.command.version + 1) throw new Error();
                            saved = true; body.replaceChildren();
                        } catch (error) {
                            if (!current()) return;
                            if ([401, 403, 404].includes(error.status)) deny();
                            else if ([409, 422].includes(error.status)) {
                                uncertain = false; reviewed = null; confirmation.replaceChildren();
                                status.textContent = L.owner_changed;
                            } else {
                                uncertain = true; confirm.textContent = L.owner_retry; status.textContent = L.owner_uncertain;
                            }
                        } finally {
                            busy = false;
                            if (current()) {
                                refresh.disabled = false; confirm.disabled = false; edit.disabled = false;
                                fields.disabled = uncertain;
                                if (form.isConnected && !reviewed) reason.focus();
                            }
                        }
                        if (saved && current()) await load(L.staff_saved, true);
                    });
                    confirmation.append(confirm, edit); confirm.focus();
                } catch (error) {
                    if (!current()) return;
                    if ([401, 403, 404].includes(error.status)) deny();
                    else status.textContent = [409, 422].includes(error.status) ? L.owner_changed : L.staff_review_failed;
                } finally {
                    busy = false;
                    if (current()) { refresh.disabled = false; fields.disabled = false; }
                }
            });
        }
        refresh.addEventListener("click", () => void load());
        void load();
    }
    return { open, clear };
};
