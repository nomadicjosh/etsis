"use strict";
/* Keep the publication reference visible before sending. Never persist the sealed review. */
window.createRegistrationPolicyReceipts = function (ui, body, base, valid, summary, refresh, options = {}) {
    const { node, task, request } = ui;
    const L = JSON.parse(document.getElementById("workspace-config").textContent).notification_labels;
    let denied = false;
    const active = () => !denied && window.privateWorkflowActive(body);
    const controls = window.createPrivateDecisionControls({
        node, task, root: body, status: node("p", {}), onDenied: () => { denied = true; },
    });
    controls.protect(undefined, { navigation: true });
    const reference = /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/;
    const action = (label, run) => node("button", {
        type: "button", class: "btn btn-outline-primary", onclick: event => task(run, event.currentTarget),
    }, label);
    const identity = receipt => node("p", { class: "text-break" },
        L.publication_reference + " " + receipt.publication_id + " · " + L.publication_revision + " " + (receipt.version + (options.offset ?? 0)));
    function verify(receipt, id) {
        if (!reference.test(id) || receipt?.publication_id !== id || !Number.isInteger(receipt.version)
            || !valid(receipt)) throw new Error(L.publication_missing);
        return receipt;
    }
    function verifyHistory(page, scope, cursor, through, shown) {
        const limit = page?.through_version, items = page?.items, next = page?.next_cursor;
        if (page?.cursor !== cursor || Object.entries(scope).some(([key, value]) => page?.[key] !== value)
            || !Number.isSafeInteger(limit) || limit < shown || (through !== null && limit !== through)
            || !Array.isArray(items) || items.length > 20
            || items.some((item, index) => item?.position !== shown + index + 1
                || !reference.test(item.publication_id) || !Number.isSafeInteger(item.version) || !valid(item))
            || (shown + items.length < limit
                ? typeof next !== "string" || !next || next === cursor || items.length === 0
                : next !== null || shown + items.length !== limit)) {
            throw Object.assign(new Error(L.publication_missing), { status: 403 });
        }
        return page;
    }
    async function read(id, compare = false) {
        const receipt = verify(await request(base + "receipt/", "POST",
            { publication_id: id, ...(compare ? { compare: true } : {}) }), id);
        if (compare) {
            const latest = verify(receipt.current, receipt.current?.publication_id);
            if (latest.version < receipt.version || (latest.version === receipt.version) !== (latest.publication_id === id)
                || latest.version === receipt.version && !options.sameDefinition(latest.definition, receipt.definition)) {
                throw new Error(L.publication_missing);
            }
        }
        return receipt;
    }
    function show(target, receipt, exit, compare = false) {
        const title = node("h3", { class: "h5", tabindex: "-1" }, L.publication_saved);
        target.replaceChildren(title, identity(receipt), summary(receipt), node("p", {}, L.publication_original),
            ...(compare ? [node("h4", { class: "h6" }, L.publication_current),
                identity(receipt.current), summary(receipt.current)] : []),
            exit);
        title.focus();
    }
    function finder() {
        const input = node("input", { class: "form-control", required: true, maxlength: 26, autocomplete: "off" });
        const result = node("div", { "aria-live": "polite" });
        const submit = node("button", { class: "btn btn-outline-primary", type: "submit" }, L.publication_find);
        const form = node("form", { class: "border-top mt-3 pt-3" },
            node("label", { class: "form-label d-block" }, L.publication_reference, input), submit, result);
        let revision = 0;
        input.addEventListener("input", () => { revision++; result.replaceChildren(); });
        form.addEventListener("submit", event => {
            event.preventDefault();
            const id = input.value.trim().toUpperCase(), current = ++revision;
            result.replaceChildren();
            task(() => controls.guard(async () => {
                try {
                    if (!reference.test(id)) throw new Error(L.publication_missing);
                    const compare = Boolean(options.sameDefinition);
                    const receipt = await read(id, compare);
                    if (!active() || current !== revision || !form.isConnected) return;
                    show(result, receipt, action(L.publication_clear, () => {
                        result.replaceChildren(); input.value = ""; input.focus();
                    }), compare);
                } catch (error) {
                    if ([401, 403].includes(error.status)) throw error;
                    if (active() && form.isConnected && current === revision)
                        result.replaceChildren(node("p", { role: "alert" }, L.publication_missing));
                }
            }), submit);
        });
        return form;
    }
    function confirm(review, revise, label, matches) {
        const id = review.publication_id;
        verify(review, id);
        const checked = receipt => {
            if (verify(receipt, id).version !== review.version || !matches(receipt)) throw new Error(L.publication_missing);
            return receipt;
        };
        body.append(identity(review), node("p", {}, L.publication_keep), revise);
        controls.mount(body, {
            label, revise: [revise],
            commit: async () => {
                const accepted = await request(base + (options.commitPath || "publish/"), "POST", { review_token: review.review_token });
                return checked({ ...review, publication_id: accepted.publication_id, version: accepted.version });
            },
            checkSaved: { label: L.publication_check, failed: L.publication_missing, read: async () => checked(await read(id)) },
            saved: receipt => {
                show(body, receipt, action(L.publication_refresh, refresh));
                options.announce?.();
            },
        });
    }
    function reviewable(review) {
        try {
            verify(review, review?.publication_id);
            return typeof review.review_token === "string" && review.review_token.length > 0;
        } catch {
            return false;
        }
    }
    return { finder, confirm, active, reviewable, verifyHistory, guard: controls.guard, missing: L.publication_missing,
        historyLabels: { retry: L.window_history_retry, unavailable: L.window_history_unavailable } };
};
