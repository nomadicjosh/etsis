window.createOwnerDirectoryPrivacy = function (ui) {
    "use strict";
    const { node, request, labels: L } = ui;
    function mount(host, person, students) {
        let generation = 0, pending = false;
        const status = node("p", { role: "status", tabindex: "-1", class: "text-break" });
        const content = node("div", { class: "text-break" });
        const refresh = node("button", { type: "button", class: "btn campus-button-outline" }, L.refresh);
        host.replaceChildren(node("p", {}, L.owner_help), status, content, refresh);
        const current = ticket => ticket === generation && host.isConnected;
        function denied() {
            content.replaceChildren();
            status.textContent = L.owner_denied;
            status.focus();
        }
        function state(data) {
            if (data.person_id !== person || !students.includes(data.student_id)
                || !Number.isInteger(data.version) || !Number.isInteger(data.identity_version)
                || !/^[0-9A-HJKMNP-TV-Z]{26}$/.test(data.operation_id)
                || !/^[a-f0-9]{64}$/.test(data.legacy_revision)
                || !["none_recorded", "requested", "rescinded"].includes(data.choice)
                || !["none_recorded", "requested", "rescinded"].includes(data.external_status)
                || typeof data.can_request !== "boolean" || typeof data.can_rescind !== "boolean"
                || !["restricted", "needs_review", "not_current", "none_recorded"].includes(data.legacy_status)
                || typeof data.directory_sharing_restricted !== "boolean"
                || (data.effective_at !== null && typeof data.effective_at !== "string")) throw new Error();
            const summary = node("p", { class: "fw-semibold" }, data.choice === "none_recorded"
                ? L.owner_none : L[`owner_${data.choice}`]);
            content.replaceChildren(summary);
            if (data.effective_at) content.append(node("p", {}, `${L.as_of}: ${data.effective_at}`));
            if (data.external_status !== "none_recorded") content.append(node("p", { class: "alert alert-warning" },
                L[`owner_external_${data.external_status}`]));
            if (data.legacy_status !== "none_recorded") content.append(node("p", { class: "alert alert-warning" }, L.owner_legacy));
            if (data.directory_sharing_restricted) content.append(node("p", {}, L.general, " ", L.owner_general));
            for (const [action, available, label] of [["requested", data.can_request, L.owner_request],
                ["rescinded", data.can_rescind, L.owner_rescind]]) {
                if (!available) continue;
                const choose = node("button", { type: "button", class: "btn campus-button-outline" }, label);
                choose.addEventListener("click", () => confirm(data, action));
                content.append(choose);
            }
        }
        async function load(message = null, focus = false) {
            if (pending || !host.isConnected) return;
            const ticket = ++generation;
            const returnFocus = document.activeElement === refresh;
            pending = true; refresh.disabled = true; content.replaceChildren(); status.textContent = L.loading;
            try {
                const data = await request("/portal/api/directory-privacy/");
                if (!current(ticket)) return;
                state(data); status.textContent = message || L.owner_loaded;
                if (focus) status.focus();
            } catch (error) {
                if (!current(ticket)) return;
                content.replaceChildren();
                if ([401, 403, 404].includes(error.status)) denied();
                else status.textContent = L.owner_unavailable;
            } finally {
                pending = false;
                if (current(ticket)) {
                    refresh.disabled = false;
                    if (returnFocus && [document.body, refresh].includes(document.activeElement)) refresh.focus();
                }
            }
        }
        function confirm(data, action) {
            const ticket = generation;
            const form = node("form");
            const fields = node("fieldset");
            const legend = node("legend", { class: "h6" }, action === "requested" ? L.owner_request : L.owner_rescind);
            const check = node("input", { type: "checkbox", required: true, class: "form-check-input me-2" });
            const submit = node("button", { type: "submit", class: "btn campus-button" }, action === "requested"
                ? L.owner_confirm_request : L.owner_confirm_rescind);
            const cancel = node("button", { type: "button", class: "btn campus-button-outline" }, L.owner_cancel);
            const buttons = node("div", { class: "d-flex flex-wrap gap-2 mt-3" }, submit, cancel);
            fields.append(legend, node("p", {}, action === "requested" ? L.owner_request_explanation : L.owner_rescind_explanation),
                node("label", { class: "form-check-label d-block" }, check, L.owner_confirm));
            form.append(fields, buttons); content.replaceChildren(form); check.focus();
            let command = null;
            cancel.addEventListener("click", () => { if (!pending) void load(null, true); });
            form.addEventListener("submit", async event => {
                event.preventDefault();
                if (pending || !current(ticket) || (!command && !form.reportValidity())) return;
                command ||= { person_id: person, student_id: data.student_id, operation_id: data.operation_id,
                    identity_version: data.identity_version, version: data.version, legacy_revision: data.legacy_revision,
                    action, confirmed: true };
                pending = true; refresh.disabled = true; fields.disabled = true; submit.disabled = true; cancel.disabled = true;
                let saved = false;
                try {
                    const receipt = await request("/portal/api/directory-privacy/", "POST", command);
                    if (!current(ticket)) return;
                    if (receipt.person_id !== person || receipt.student_id !== command.student_id
                        || receipt.operation_id !== command.operation_id || receipt.action !== action
                        || receipt.version !== command.version + 1 || typeof receipt.effective_at !== "string") throw new Error();
                    saved = true; content.replaceChildren();
                } catch (error) {
                    if (!current(ticket)) return;
                    if ([401, 403, 404].includes(error.status)) denied();
                    else if ([409, 422].includes(error.status)) {
                        content.replaceChildren(); status.textContent = L.owner_changed; status.focus();
                    } else {
                        status.textContent = L.owner_uncertain; submit.textContent = L.owner_retry;
                    }
                } finally {
                    pending = false;
                    if (current(ticket)) {
                        refresh.disabled = false; submit.disabled = false; cancel.disabled = false;
                        if (form.isConnected && document.activeElement === document.body) submit.focus();
                    }
                }
                if (saved && current(ticket)) await load(L.owner_saved, true);
            });
        }
        refresh.addEventListener("click", () => void load());
        void load();
    }
    return { mount };
};
