/* Shared owner billing read lifecycle and bounded cursor navigation. */
'use strict';
window.createOwnerBillingReader = function ({ node, request, task, labels: L, onDenied, prefix = '/portal/api/tuition/' }) {
    const views = new WeakMap();
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const first = () => ({ after: null, previous: [] });

    function page(items, next, source, row, ascending = false, limit = 20) {
        const follows = (value, before) => ascending ? value > before : value < before;
        return Array.isArray(items) && items.length <= limit && items.every(row)
            && items.every((item, index) => index ? follows(item.id, items[index - 1].id)
                : !source.after || follows(item.id, source.after))
            && (next === null || id(next) && items.length === limit && next === items.at(-1).id);
    }

    function view(body, back = null, backLabel = L.back, title = L.title) {
        views.get(body)?.retire();
        const modal = body.closest('.modal');
        const heading = modal?.querySelector('.modal-title');
        if (heading) heading.textContent = title;
        const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite', class: 'form-text' });
        const content = node('div');
        const controls = node('div', { class: 'd-flex flex-wrap gap-2 my-3' });
        let retired = false, busy = false, ready = !modal || modal.classList.contains('show'), lastRender = null;
        const current = () => !retired && body.isConnected && views.get(body) === api;
        const active = () => current() && ready && window.privateWorkflowActive(body) && !body.closest('[hidden], [inert]');
        const say = (message, error = false) => {
            status.textContent = message;
            status.setAttribute('role', error ? 'alert' : 'status');
            if (error) status.focus();
        };
        const button = (label, run, allowPending = false, attributes = {}) => {
            const control = node('button', { type: 'button', class: 'btn btn-outline-primary text-wrap', ...attributes }, label);
            control.addEventListener('click', () => {
                if (active() && control.isConnected && (allowPending || !busy)) void task(run);
            });
            return control;
        };
        const backControl = back ? button(backLabel, () => { retire(); return back(); }, true) : null;
        const api = { active, button, content, controls, deny, run, say, status, retire };
        views.set(body, api);
        body.replaceChildren(...(backControl ? [backControl] : []), status, content, controls);
        const opening = () => { ready = true; begin?.(); };
        const hiding = event => {
            if (event.type === 'hide.bs.modal') {
                // A private confirmation can veto the close later in this event's dispatch.
                queueMicrotask(() => { if (!event.defaultPrevented) retire(); });
            } else retire();
        };
        let begin = null;
        modal?.addEventListener('shown.bs.modal', opening);
        modal?.addEventListener('hide.bs.modal', hiding);
        window.addEventListener('pagehide', hiding);
        const observer = new MutationObserver(() => { if (!current()) retire(); });
        observer.observe(document.body, { childList: true, subtree: true });

        function retire() {
            if (retired) return;
            retired = true;
            begin = lastRender = null;
            modal?.removeEventListener('shown.bs.modal', opening);
            modal?.removeEventListener('hide.bs.modal', hiding);
            window.removeEventListener('pagehide', hiding);
            observer.disconnect();
            if (views.get(body) === api) {
                views.delete(body);
                body.replaceChildren();
            }
        }

        function deny(focus = true) {
            lastRender = null;
            if (heading) heading.textContent = L.title;
            content.replaceChildren();
            controls.replaceChildren();
            backControl?.remove();
            say(L.owner_denied, focus);
            if (!focus) status.setAttribute('role', 'alert');
            if (modal) onDenied?.();
        }

        async function run(url, verify, render, retry, data = undefined) {
            if (!active() || busy) return;
            busy = true;
            const focused = body.contains(document.activeElement);
            controls.querySelectorAll('button').forEach(control => { control.disabled = true; });
            content.querySelectorAll('button').forEach(control => { control.disabled = true; });
            say(L.owner_loading);
            if (focused) status.focus();
            try {
                const response = data === undefined ? await request(prefix + url) : await request(prefix + url, 'POST', data);
                if (!active()) return;
                if (!verify(response)) { deny(); return; }
                render(response);
                lastRender = () => render(response);
            } catch (error) {
                if (!active()) return;
                if ([401, 403, 404].includes(error.status)) deny();
                else {
                    controls.replaceChildren(button(L.owner_retry, retry),
                        ...(lastRender ? [button(L.owner_keep, () => { lastRender?.(); status.focus(); })] : []));
                    say(L.owner_failed, true);
                }
            } finally { busy = false; }
        }
        api.start = callback => {
            if (ready) void callback();
            else begin = () => { begin = null; void callback(); };
        };
        return api;
    }

    function navigation(v, source, next, open, moreLabel = L.more) {
        const previous = source.previous;
        v.controls.replaceChildren(
            ...(previous.length ? [v.button(L.owner_previous,
                () => open({ after: previous.at(-1), previous: previous.slice(0, -1) }))] : []),
            ...(next && previous.length < 49 ? [v.button(moreLabel,
                () => open({ after: next, previous: [...previous, source.after] }))] : []),
            v.button(L.owner_refresh, () => open(source)),
            ...(next && previous.length >= 49 ? [node('p', { class: 'form-text' }, L.owner_limit)] : []),
        );
    }
    function focusRow(v, value, message) {
        if (!value) { v.say(L.owner_loaded); return; }
        const control = v.content.querySelector(`[data-owner-billing-row="${value}"]`);
        if (control) { v.say(L.owner_loaded); control.focus(); }
        else v.say(message, true);
    }

    return { view, navigation, focusRow, page, first, id };
};
