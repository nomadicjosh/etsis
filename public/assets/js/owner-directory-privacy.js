window.createOwnerDirectoryPrivacy = function (ui) {
    "use strict";
    const { node, request, labels: L } = ui;
    const key = value => typeof value === "string" && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const date = value => typeof value === "string" && /^\d{4}-\d{2}-\d{2}T/.test(value) && Number.isFinite(Date.parse(value));
    function mount(host, person, students) {
        let generation = 0, busy = false;
        const status = node("p", { role: "status", tabindex: "-1", class: "text-break" });
        const content = node("div", { class: "text-break" });
        const help = node("p", {}, L.owner_help);
        const refresh = node("button", { type: "button", class: "btn campus-button-outline mt-3" }, L.refresh);
        const current = ticket => ticket === generation && window.privateWorkflowActive(host) && ui.active?.() !== false;
        const recovery = window.createPrivateDecisionControls({node, root:host, status,deniedMessage:L.owner_denied,
            task:run => Promise.resolve().then(run).catch(() => {}),
            onDenied:() => {
                generation++;host.removeAttribute("data-private-confirmation-pending");
                content.replaceChildren();refresh.disabled = false;host.append(help,status,content,refresh);
                status.textContent = L.owner_denied;
            },
        });
        recovery.protect(undefined,{navigation:true});
        host.replaceChildren(help, status, content, refresh);
        async function read(minimum = 0) {
            return recovery.guard(async () => {
                const data = await request("/portal/api/directory-privacy/");
                if (data?.person_id !== person || !students.includes(data.student_id))
                    throw Object.assign(new Error(L.owner_denied),{status:403});
                if (!Number.isSafeInteger(data.version) || data.version < minimum
                    || !Number.isSafeInteger(data.identity_version) || data.identity_version < 0
                    || !key(data.operation_id) || !/^[a-f0-9]{64}$/.test(data.legacy_revision)
                    || !["none_recorded", "requested", "rescinded"].includes(data.choice)
                    || !["none_recorded", "requested", "rescinded"].includes(data.external_status)
                    || typeof data.can_request !== "boolean" || typeof data.can_rescind !== "boolean"
                    || typeof data.legacy_review_required !== "boolean"
                    || (data.legacy_status !== "restricted" && data.legacy_review_required !== (data.legacy_status === "needs_review"))
                    || !["restricted", "needs_review", "not_current", "none_recorded"].includes(data.legacy_status)
                    || typeof data.directory_sharing_restricted !== "boolean"
                    || (data.effective_at !== null && !date(data.effective_at))) throw new Error(L.owner_unavailable);
                return data;
            });
        }
        function validateReceipt(receipt, reference, command = null) {
            if (receipt?.person_id !== person || !students.includes(receipt.student_id)
                || receipt.operation_id !== reference || !["requested", "rescinded"].includes(receipt.action)
                || !Number.isSafeInteger(receipt.version) || receipt.version < 1 || !date(receipt.effective_at)
                || command && (receipt.student_id !== command.student_id || receipt.action !== command.action
                    || receipt.version !== command.version + 1)) throw Object.assign(new Error(), {status:403});
            return receipt;
        }
        async function readReceipt(reference, command = null) {
            return validateReceipt(await request(`/portal/api/directory-privacy/receipts/${reference}/`), reference, command);
        }
        function showReceipt(receipt) {
            const title = node("h3", {class:"h6",tabindex:"-1"}, L.owner_receipt_title);
            content.replaceChildren(title, node("p", {}, L[`owner_receipt_${receipt.action}`]),
                node("p", {}, `${L.as_of}: ${receipt.effective_at}`),
                node("p", {class:"text-break"}, L.owner_receipt_reference + " ", node("code", {}, receipt.operation_id)),
                node("p", {}, L.owner_receipt_help));
            status.setAttribute("role","status");status.textContent = "";title.focus();
        }
        function findReceipt() {
            if (recovery.pending || busy || !window.privateWorkflowActive(host)) return;
            const ticket = ++generation;
            const input = node("input", {id:"online-privacy-reference", class:"form-control", type:"text", required:true,
                maxlength:26, pattern:"[0-7][0-9A-HJKMNP-TV-Z]{25}", autocomplete:"off", spellcheck:"false"});
            const submit = node("button", {type:"submit",class:"btn campus-button-outline mt-3"}, L.owner_receipt_check);
            const form = node("form", {},node("label", {for:input.id,class:"form-label"},L.owner_receipt_reference), input, submit);
            content.replaceChildren(form);status.textContent = ""; input.focus();
            form.addEventListener("submit", async event => {
                event.preventDefault();
                if (!current(ticket) || busy || !form.reportValidity() || !key(input.value)) return;
                busy = true;input.readOnly = true;submit.disabled = true;refresh.disabled = true;
                status.setAttribute("role","status");status.textContent = L.loading;
                try {
                    const result = await recovery.guard(async () => {
                        try {return await readReceipt(input.value);}
                        catch (error) {if (error.status !== 404) throw error;return null;}
                    });
                    if (!current(ticket)) return;
                    if (result) showReceipt(result);
                    else {status.setAttribute("role","alert");status.textContent = L.owner_receipt_failed;status.focus();}
                } catch {
                    if (current(ticket)) {
                        status.setAttribute("role","alert");status.textContent = L.owner_receipt_failed;status.focus();
                    }
                } finally {
                    busy = false;input.readOnly = false;submit.disabled = false;
                    if (current(ticket)) refresh.disabled = false;
                }
            });
        }
        function state(data) {
            const summary = node("p", { class: "fw-semibold" }, data.choice === "none_recorded"
                ? L.owner_none : L[`owner_${data.choice}`]);
            content.replaceChildren(summary);
            if (data.effective_at) content.append(node("p", {}, `${L.as_of}: ${data.effective_at}`));
            if (data.external_status !== "none_recorded") content.append(node("p", { class: "alert alert-warning" },
                L[`owner_external_${data.external_status}`]));
            if (data.legacy_status === "restricted") content.append(node("p", { class: "alert alert-warning" }, L.owner_restricted));
            if (data.legacy_status === "not_current") content.append(node("p", { class: "alert alert-warning" }, L.owner_legacy));
            if (data.legacy_review_required) content.append(node("p", { class: "alert alert-warning" }, L.owner_unverified));
            if (data.directory_sharing_restricted) content.append(node("p", {}, L.general, " ", L.owner_general));
            for (const [action, available, label] of [["requested", data.can_request, L.owner_request],
                ["rescinded", data.can_rescind, L.owner_rescind]]) {
                if (!available) continue;
                const choose = node("button", { type: "button", class: "btn campus-button-outline" }, label);
                const ticket = generation;
                choose.addEventListener("click", () => {if (current(ticket) && content.contains(choose) && !busy) confirm(data,action);});
                content.append(choose);
            }
            const find = node("button", {type:"button",class:"btn campus-button-outline mt-3"},L.owner_receipt_find);
            find.addEventListener("click", () => {if (content.contains(find)) findReceipt();});
            content.append(find);
        }
        async function load(focus = false) {
            if (busy || recovery.pending || !window.privateWorkflowActive(host)) return;
            const ticket = ++generation, returnFocus = document.activeElement === refresh;
            busy = true;refresh.disabled = true;content.replaceChildren();status.setAttribute("role","status");status.textContent = L.loading;
            try {
                const data = await read();if (!current(ticket)) return;
                state(data);status.textContent = L.owner_loaded;if (focus) status.focus();
            } catch (error) {
                if (!current(ticket)) return;
                content.replaceChildren();status.textContent = L.owner_unavailable;status.focus();
            } finally {
                busy = false;
                if (current(ticket)) {refresh.disabled = false;if (returnFocus && document.activeElement === document.body) refresh.focus();}
            }
        }
        function confirm(data, action) {
            const ticket = generation, form = node("form"), fields = node("fieldset");
            const check = node("input", { type: "checkbox", required: true, class: "form-check-input me-2" });
            const cancel = node("button", { type: "button", class: "btn campus-button-outline mt-3" }, L.owner_cancel);
            const preview = node("div", {class:"d-flex flex-column gap-3 mt-3"});
            fields.append(node("legend", { class: "h6" }, action === "requested" ? L.owner_request : L.owner_rescind),
                node("p", {}, action === "requested" ? L.owner_request_explanation : L.owner_rescind_explanation),
                node("label", { class: "form-check-label d-block" }, check, L.owner_confirm),
                node("p", {class:"text-break mt-3"}, L.owner_receipt_reference + " ", node("code", {},data.operation_id)));
            form.append(fields,preview,cancel);content.replaceChildren(form);check.focus();
            let command = null;
            cancel.addEventListener("click", () => {if (current(ticket) && form.isConnected && !recovery.pending) void load(true);});
            const confirm = recovery.mount(preview, {
                label:action === "requested" ? L.owner_confirm_request : L.owner_confirm_rescind,
                revise:[refresh,cancel],beforeConfirm:() => current(ticket) && form.isConnected && (command !== null || form.reportValidity()),
                checkSaved:{label:L.owner_receipt_check,failed:L.owner_receipt_failed,
                    read:async () => ({receipt:await readReceipt(command.operation_id,command)})},
                commit:async () => {
                    command ||= {person_id:person,student_id:data.student_id,operation_id:data.operation_id,
                        identity_version:data.identity_version,version:data.version,legacy_revision:data.legacy_revision,action,confirmed:true};
                    fields.disabled = true;status.textContent = "";host.setAttribute("data-private-confirmation-pending","");
                    try {
                        return await recovery.guard(async () => {
                            const receipt = await request("/portal/api/directory-privacy/","POST",command);
                            if (!current(ticket)) return null;
                            if (receipt?.person_id !== person || receipt.student_id !== command.student_id
                                || receipt.operation_id !== command.operation_id || receipt.action !== action
                                || receipt.version !== command.version + 1 || !date(receipt.effective_at)) throw new Error();
                            try {return await read(receipt.version);}
                            catch (error) {if (![401,403,404].includes(error.status)) error.status = 503;throw error;}
                        });
                    } catch (error) {
                        if ([400,401,403,404,409,410,422].includes(error.status)) {
                            host.removeAttribute("data-private-confirmation-pending");
                            if (current(ticket) && ![401,403,404].includes(error.status)) {
                                content.replaceChildren();refresh.disabled = false;status.textContent = L.owner_changed;status.focus();
                            }
                        }
                        throw error;
                    }
                },
                saved:data => {
                    if (!current(ticket) || !data) return;
                    host.removeAttribute("data-private-confirmation-pending");generation++;
                    if (data.receipt) showReceipt(data.receipt);
                    else {state(data);status.textContent = L.owner_saved;status.focus();}
                    refresh.disabled = false;
                },
            });
            form.addEventListener("submit",event => {event.preventDefault();if (current(ticket) && !confirm.disabled) confirm.click();});
        }
        refresh.addEventListener("click", () => void load());void load();
    }
    return { mount };
};
