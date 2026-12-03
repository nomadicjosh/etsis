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
        const refresh = node("button", { type: "button", class: "btn btn-outline-secondary btn-sm" }, L.refresh);
        const panel = node("section", { class: "alert alert-warning text-break", "aria-label": L.title },
            heading, identity, status, general, date, node("p", { class: "small mb-2" }, L.help), refresh);
        host.replaceChildren(panel);
        return { identity, status, general, date, refresh, panel };
    }
    function waiting(host) { frame(host, L.loading).refresh.disabled = true; }
    function unavailable(host) { frame(host, L.unavailable).refresh.disabled = true; }
    function mount(host, student) {
        const { identity, status, general, date, refresh, panel } = frame(host, L.loading);
        const selected = generation;
        const current = () => selected === generation && activeHost === host && host.isConnected;
        let manage = null;
        if (ui.manage) {
            manage = node("button", { type: "button", disabled: true,
                class: "btn btn-outline-secondary btn-sm ms-2" }, L.staff_title);
            manage.addEventListener("click", () => ui.manage(student));
            panel.append(manage);
        }
        let pending = false;
        async function load() {
            if (pending || !current()) return;
            const returnFocus = document.activeElement === refresh;
            pending = true; refresh.disabled = true;
            if (manage) manage.disabled = true;
            identity.textContent = ""; general.textContent = ""; date.textContent = "";
            status.textContent = L.loading;
            try {
                const data = await request(`/sis/students/${encodeURIComponent(student)}/directory-privacy/`);
                if (!current()) return;
                if (data.student_id !== student || typeof data.name !== "string"
                    || typeof data.institutional_id !== "string" || typeof data.directory_sharing_restricted !== "boolean"
                    || !["restricted", "needs_review", "not_current", "none_recorded"].includes(data.status)
                    || typeof data.as_of !== "string" || typeof data.timezone !== "string") throw new Error();
                identity.textContent = `${data.name} · ${data.institutional_id}`;
                status.textContent = L[data.status];
                general.textContent = data.directory_sharing_restricted ? L.general : "";
                date.textContent = `${L.as_of}: ${data.as_of} (${data.timezone})`;
                if (manage) manage.disabled = false;
            } catch (error) {
                if (!current()) return;
                identity.textContent = ""; general.textContent = ""; date.textContent = "";
                status.textContent = [401, 403, 404].includes(error.status) ? L.denied : L.unavailable;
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
