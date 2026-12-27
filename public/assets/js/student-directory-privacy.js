window.createStudentDirectoryPrivacyNotice = function (ui) {
    "use strict";
    const { node, request, labels: L } = ui;
    let generation = 0;
    let activeHost = null;
    function clear() {
        generation++;
        activeHost?.replaceChildren();
        activeHost = null;
    }
    function frame(host, message) {
        clear();
        activeHost = host;
        const heading = node("h3", { class: "h6 mb-2" }, L.title);
        const identity = node("p", { class: "mb-2 text-break" });
        const status = node("p", { role: "status", class: "fw-semibold mb-2" }, message);
        const general = node("p", { class: "mb-2" });
        const date = node("p", { class: "small mb-2" });
        const refresh = node("button", { type: "button", class: "btn btn-outline-secondary btn-sm", "data-directory-privacy-refresh": "" }, L.refresh);
        const panel = node("section", { class: "alert alert-warning text-break", "aria-label": L.title },
            heading, identity, status, general, date, node("p", { class: "small mb-2" }, L.help), refresh);
        host.replaceChildren(panel);
        return { identity, status, general, date, refresh, panel };
    }
    function waiting(host) { frame(host, L.loading).refresh.disabled = true; }
    function unavailable(host) { frame(host, L.unavailable).refresh.disabled = true; }
    function mount(host, student, person = null, {
        application = null, account = null, holdSubject = false, photoImport = false, profileReview = false,
        onDenied = ui.onDenied,
    } = {}) {
        const { identity, status, general, date, refresh, panel } = frame(host, L.loading);
        const selected = generation;
        const current = () => selected === generation && activeHost === host
            && host.isConnected && host.contains(panel) && (!ui.active || ui.active());
        let verified = false;
        let manage = null;
        const intake = student === null && person !== null;
        if (ui.manage && student !== null) {
            manage = node("button", { type: "button", disabled: true,
                class: "btn btn-outline-secondary btn-sm ms-2" }, L.staff_title);
            manage.addEventListener("click", () => {
                if (verified && current() && panel.contains(manage) && !manage.disabled) ui.manage(student);
            });
            panel.append(manage);
        }
        let pending = false;
        async function load() {
            if (pending || !current() || !panel.contains(refresh)) return;
            const returnFocus = document.activeElement === refresh;
            pending = true; verified = false; refresh.disabled = true;
            if (manage) manage.disabled = true;
            identity.textContent = ""; general.textContent = ""; date.textContent = "";
            status.textContent = L.loading;
            try {
                const query = person === null ? '' : '?person_id=' + encodeURIComponent(person);
                let path = `/sis/students/${encodeURIComponent(student)}/directory-privacy/${query}`;
                if (intake) path = holdSubject ? `/sis/offices/people/${encodeURIComponent(person)}/directory-privacy/`
                    : `/sis/people/${encodeURIComponent(person)}/admissions/directory-privacy/`;
                if (photoImport) path = `/sis/people/${encodeURIComponent(person)}/photo-import/directory-privacy/`;
                if (profileReview) path = `/sis/ui/people/${encodeURIComponent(person)}/profile-review/directory-privacy/`;
                if (application) path = `/sis/applications/${encodeURIComponent(application)}/directory-privacy/`;
                if (account) {
                    const expected = student === null ? '' : '?student_id=' + encodeURIComponent(student);
                    path = `/sis/accounts/${encodeURIComponent(account)}/directory-privacy/${expected}`;
                }
                const data = await request(path);
                if (!current()) return;
                if (account && data?.account_id !== account) throw new Error();
                if (application && (data.application_id !== application || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(data.person_id))) {
                    throw new Error();
                }
                if (application && data.student_id === null) {
                    status.textContent = L.unlinked;
                    return;
                }
                if (intake && data?.person_id === person && data.student_id === null) {
                    if (photoImport) status.textContent = L.unlinked_photo;
                    else if (profileReview) status.textContent = L.unlinked_person;
                    else clear();
                    return;
                }
                if (onDenied && student !== null && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(data?.student_id)
                    && data.student_id !== student) throw Object.assign(new Error(), { status: 403 });
                if ((student === null ? !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(data.student_id) : data.student_id !== student)
                    || (person !== null && data.person_id !== person)
                    || typeof data.name !== "string"
                    || typeof data.institutional_id !== "string" || typeof data.directory_sharing_restricted !== "boolean"
                    || !["restricted", "needs_review", "not_current", "none_recorded"].includes(data.status)
                    || typeof data.as_of !== "string" || typeof data.timezone !== "string") throw new Error();
                identity.textContent = `${data.name} · ${data.institutional_id}`;
                status.textContent = L[data.status];
                general.textContent = data.directory_sharing_restricted ? L.general : "";
                date.textContent = `${L.as_of}: ${data.as_of} (${data.timezone})`;
                verified = true;
                if (manage) manage.disabled = false;
            } catch (error) {
                if (!current()) return;
                identity.textContent = ""; general.textContent = ""; date.textContent = "";
                status.textContent = [401, 403, 404].includes(error.status) ? L.denied : L.unavailable;
                if ([401, 403, 404].includes(error.status)) onDenied?.();
            } finally {
                pending = false;
                if (current()) {
                    refresh.disabled = false;
                    if (returnFocus && [document.body, refresh].includes(document.activeElement)) refresh.focus();
                }
            }
        }
        refresh.addEventListener("click", load);
        void load();
    }
    return { mount, clear, waiting, unavailable };
};

// Read one current notice at a time. It is never included in an academic decision.
window.createStudentPrivacyChecks = function (ui, root, active) {
    "use strict";
    if (!ui.can?.("sis:student:read")) return null;
    const { node, privacyLabels: labels } = ui;
    const host = node("div", { tabindex: "-1" });
    const close = node("button", { type: "button", class: "btn btn-outline-secondary mb-3", hidden: true },
        labels.privacy_close);
    const panel = node("div", {}, host, close);
    let selected = null;
    const current = control => active(root) && root.isConnected && root.contains(control)
        && root.contains(panel) && panel.contains(host) && !root.closest("[hidden], [inert]");
    const notice = window.createStudentDirectoryPrivacyNotice({ node, request: ui.request, labels,
        active: () => selected !== null && current(selected) });
    function collapse(restoreFocus = true) {
        if (!selected) return;
        notice.clear();
        close.hidden = true;
        selected.setAttribute("aria-expanded", "false");
        if (restoreFocus && current(selected)) selected.focus();
        selected = null;
    }
    close.addEventListener("click", () => { if (current(close)) collapse(); });
    function button(reference, name, {
        application = false, person = null, account = false, photoImport = false, profileReview = false, expectedStudent = null,
    } = {}) {
        const check = node("button", { type: "button", class: "btn btn-link btn-sm text-wrap",
            "aria-expanded": "false", "aria-label": labels.privacy_check.replace("{name}", () => name) },
            labels.check);
        check.addEventListener("click", () => {
            if (!current(check) || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(reference)) return;
            if (selected === check) return collapse();
            collapse(false);
            selected = check;
            selected.setAttribute("aria-expanded", "true");
            if (application) notice.mount(host, null, null, { application: reference });
            else if (photoImport) notice.mount(host, null, reference, { photoImport: true });
            else if (profileReview) notice.mount(host, null, reference, { profileReview: true });
            else if (account) notice.mount(host, expectedStudent, null, { account: reference });
            else notice.mount(host, reference, person);
            close.hidden = false;
            host.focus();
        });
        return check;
    }
    return { panel, button, clear: () => collapse(false) };
};

window.studentPrivacyRoster = function (ui, title, headers, cells, students, active) {
    "use strict";
    const { node, table, gradeDecisionLabels: labels } = ui;
    const region = node("div", { class: "table-responsive", tabindex: "0", role: "region", "aria-label": title });
    const panel = node("div", {}, region);
    const checks = window.createStudentPrivacyChecks(ui, panel, active);
    if (!checks) {
        region.append(table(headers, cells, title));
        return region;
    }
    panel.clearPrivacy = checks.clear;
    panel.append(checks.panel);
    const rows = cells.map((row, index) => {
        const student = students[index];
        const name = student.current_name ?? `${student.given_name} ${student.family_name}`;
        return [...row, checks.button(student.student_id, name)];
    });
    region.append(table([...headers, labels.privacy], rows, title));
    return panel;
};
