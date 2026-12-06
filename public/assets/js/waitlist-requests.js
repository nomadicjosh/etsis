/* Owned request reads and reviewed joins/withdrawals share exact private decision recovery. */
window.createWaitlistRequests = function (ui) {
    'use strict';
    const { node, request } = ui;
    const configNode = document.getElementById('workspace-config') || document.getElementById('campus-config');
    const config = JSON.parse(configNode.textContent), t = config.waitlist_labels;
    const creditLabel = config.credit_policy_labels?.student_choice || t.credits;
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = value => typeof value === 'string' && value.length <= 2000;
    const integer = value => Number.isSafeInteger(value) && value >= 0;
    const credits = value => value == null || integer(value) && value <= 999999;
    const validPolicy = policy => policy && typeof policy.enabled === 'boolean' && integer(policy.maximum_active)
        && policy.maximum_active >= 1 && policy.maximum_active <= 100 && policy.ordering === 'accepted_fifo' && policy.allocation === 'oldest_may_register';
    const validContext = (data, section) => data && data.section_id === section && text(data.section_code) && text(data.course_code)
        && validPolicy(data.policy) && integer(data.waiting_count) && data.waiting_count <= 100 && integer(data.seats_remaining)
        && (data.entry_id === null || id(data.entry_id)) && (data.entry_id === null ? data.rank === null : integer(data.rank) && data.rank >= 1 && data.rank <= data.waiting_count)
        && credits(data.credits_milli) && (data.student_selectable_credits === undefined || typeof data.student_selectable_credits === 'boolean')
        && (!data.student_selectable_credits || data.credit_policy && ['minimum_milli', 'maximum_milli', 'increment_milli'].every(key => integer(data.credit_policy[key]))
            && data.credit_policy.increment_milli > 0 && data.credit_policy.maximum_milli <= 999999 && data.credit_policy.minimum_milli <= data.credit_policy.maximum_milli);
    let session = null;
    function start(student, back, title) {
        if (!id(student) || session && !session.beforeLeave()) return null;
        session?.dispose();
        const parent = ui.context?.() || (() => true);
        let draft = null, draftSection = null;
        const s = window.createRegistrationChangeSession({ ...ui, isCurrent: parent,
            clear: () => { draft = draftSection = null; },
            labels: { pending: t.pending, refresh: t.refresh, loading: t.loading_review, fresh: t.stale,
                read_failed: t.review_failed, return: t.current, saved: t.saved, return_failed: t.return_failed },
        }, title);
        s.root.classList.add('waitlist-requests'); session = s;
        const message = value => node('p', { class: 'text-break' }, value);
        const explanation = () => message(t.explanation);
        function leave() { if (s.beforeLeave()) { s.dispose(); ui.close?.(); return back?.(); } }
        function validPage(data, source) {
            return data && Array.isArray(data.items) && data.items.length <= 10
                && (data.next_after == null || id(data.next_after) && data.next_after !== source.after && !source.previous.includes(data.next_after) && data.items.length > 0)
                && new Set(data.items.map(item => item?.entry_id)).size === data.items.length
                && data.items.every(item => item && id(item.entry_id) && id(item.section_id) && text(item.course_code) && text(item.section_code)
                    && ['active', 'cancelled', 'removed', 'registered'].includes(item.status) && credits(item.credits_milli)
                    && (item.status === 'active' ? integer(item.rank) && item.rank > 0 : item.rank === null));
        }
        function history(source = { after: null, previous: [] }, focus = null) {
            if (!s.live() || !s.beforeLeave()) return;
            if (source.previous.length >= 50) { s.announce(t.page_limit, true); return; }
            const turn = s.next(), frozen = { after: source.after, previous: [...source.previous] };
            const list = node('div'), paging = node('div', { class: 'd-flex flex-wrap gap-2 my-3' });
            const retry = s.button(t.retry_read, read), refresh = s.button(t.refresh_requests, () => history(frozen));
            let reading = false;
            retry.hidden = true;
            s.root.replaceChildren(explanation(), s.status, retry, list, paging, refresh, s.button(t.back, leave));
            async function read() {
                if (!s.current(turn) || reading) return;
                reading = true; retry.hidden = true; refresh.disabled = true; s.announce(t.loading);
                try {
                    const data = await request(`/portal/api/waitlists/${student}/${frozen.after ? '?after=' + encodeURIComponent(frozen.after) : ''}`);
                    if (!s.current(turn)) return;
                    if (!validPage(data, frozen)) { s.deny(); return; }
                    list.replaceChildren(...data.items.map(item => {
                        const heading = node('h3', { class: 'h5', tabindex: '-1' }, `${item.course_code} · ${item.section_code}`);
                        return node('section', { class: 'border rounded p-3 mb-3', 'data-waitlist-entry': item.entry_id }, heading,
                            message(item.status === 'active' ? t.waiting.replace('{rank}', item.rank) : t[item.status]),
                            ...(item.credits_milli == null ? [] : [message(`${creditLabel}: ${item.credits_milli / 1000}`)]),
                            ...(item.status === 'active' ? [s.button(t.options, () => {
                                if (s.current(turn)) showPlace(item.section_id, () => history(frozen, item.entry_id), true);
                            })] : []));
                    }));
                    if (!data.items.length) list.append(message(t.empty));
                    paging.replaceChildren(
                        ...(frozen.previous.length ? [s.button(t.previous, () => history({ after: frozen.previous.at(-1), previous: frozen.previous.slice(0, -1) }))] : []),
                        ...(data.next_after ? [s.button(t.more, () => history({ after: data.next_after, previous: [...frozen.previous, frozen.after] }))] : []));
                    s.announce('');
                    if (focus) list.querySelector(`[data-waitlist-entry="${focus}"] h3`)?.focus();
                } catch (error) {
                    if (!s.current(turn)) return;
                    if ([401, 403, 404].includes(error.status)) s.deny();
                    else { retry.hidden = false; s.announce(t.read_failed, true); }
                } finally { if (s.current(turn)) { reading = false; refresh.disabled = false; } }
            }
            void read();
        }
        function showPlace(section, returnTo = leave, owner = true, retained = undefined) {
            if (!s.live() || !s.beforeLeave()) return;
            const turn = s.next(), base = owner ? `/portal/api/waitlists/${student}/sections/${section}/` : `/sis/sections/${section}/waitlist/`;
            if (section !== draftSection) { draft = null; draftSection = section; }
            if (retained !== undefined) draft = retained;
            const retry = s.button(t.retry_options, read);
            let reading = false;
            const readContext = () => owner ? request(base) : request(base + 'context/', 'POST', { student_id: student });
            s.root.replaceChildren(s.status, retry, s.button(returnTo === leave ? t.back : t.revise, returnTo));
            async function read() {
                if (!s.current(turn) || reading) return;
                reading = true; retry.hidden = true; s.announce(t.checking);
                try {
                    const context = await readContext();
                    if (!s.current(turn)) return;
                    if (!validContext(context, section)) { s.deny(); return; }
                    const credit = !context.entry_id ? window.createRegistrationCreditInput(ui, context, typeof draft === 'number' ? draft : null, () => {}) : null;
                    const input = credit?.card.querySelector('input');
                    if (input) {
                        if (typeof draft === 'string') input.value = draft;
                        input.addEventListener('input', () => { if (s.current(turn)) draft = input.value; });
                    }
                    const heading = node('h3', { class: 'h5', tabindex: '-1' }, `${context.course_code} · ${context.section_code}`);
                    const actions = node('div', { class: 'd-flex flex-wrap gap-2 my-3' });
                    const refresh = s.button(t.refresh_options, () => { if (s.current(turn)) showPlace(section, returnTo, owner); });
                    s.root.replaceChildren(heading, explanation(), message(context.entry_id
                        ? t.place.replace('{rank}', context.rank).replace('{count}', context.waiting_count).replace('{seats}', context.seats_remaining)
                        : (context.policy.enabled ? t.enabled : t.disabled).replace('{count}', context.waiting_count)), s.status,
                    ...(credit ? [credit.card] : []),
                    ...(context.entry_id && context.credits_milli != null ? [message(`${creditLabel}: ${context.credits_milli / 1000}`)] : []), actions, refresh, s.button(returnTo === leave ? t.back : t.revise, returnTo));
                    if (context.entry_id) actions.append(s.button(t.withdraw, () => review('cancelled', context.entry_id, null)));
                    else if (context.policy.enabled && context.waiting_count < context.policy.maximum_active && (context.waiting_count > 0 || context.seats_remaining === 0))
                        actions.append(s.button(t.join, () => review('requested', null, credit?.read() ?? null), true));
                    else if (context.policy.enabled && context.waiting_count >= context.policy.maximum_active) actions.append(message(t.full));
                    else if (context.seats_remaining > 0 && !context.waiting_count) actions.append(message(t.available));
                    if (ui.register && context.seats_remaining > 0 && (context.rank === 1 || !context.entry_id && !context.waiting_count))
                        actions.append(s.button(t.register, () => { if (s.current(turn) && s.beforeLeave()) { s.dispose(); return ui.register(student, section, returnTo); } }, true));
                    s.announce('');
                } catch (error) {
                    if (!s.current(turn)) return;
                    if ([401, 403, 404].includes(error.status)) s.deny();
                    else { retry.hidden = false; s.announce(t.options_failed, true); }
                } finally { if (s.current(turn)) reading = false; }
            }
            function review(action, entry, chosen) {
                if (!s.current(turn)) return;
                if (chosen !== null) draft = chosen;
                return s.review({ label: t.confirm, returns: [[t.revise, () => showPlace(section, returnTo, owner)]],
                    refresh: () => showPlace(section, returnTo, owner),
                    read: async ({ current }) => {
                        const source = await readContext();
                        if (!current()) return null;
                        if (!validContext(source, section)) { s.deny(); return null; }
                        if (source.entry_id !== entry) throw Object.assign(new Error(t.stale), { status: 409 });
                        return request(base + 'review/', 'POST', { student_id: student, action, entry_id: entry, credits_milli: chosen });
                    },
                    valid: data => data && id(data.operation_id) && id(data.entry_id) && data.action === action
                        && (entry === null || data.entry_id === entry) && /^[a-f0-9]{64}$/.test(data.revision)
                        && typeof data.review_token === 'string' && data.review_token.length > 0 && data.review_token.length <= 8192
                        && (data.credits_milli ?? null) === chosen,
                    command: data => ({ operation_id: data.operation_id, entry_id: data.entry_id, revision: data.revision,
                        action, review_token: data.review_token, student_id: student, credits_milli: chosen }),
                    present: () => [node('h3', { class: 'h5' }, action === 'requested' ? t.review_join : t.review_withdraw),
                        explanation(), message(action === 'requested' ? t.join_effect : t.withdraw_effect),
                        ...(chosen === null ? [] : [message(`${creditLabel}: ${chosen / 1000}`)])],
                    submit: command => request(base + 'confirm/', 'POST', command),
                    validReceipt: (data, command) => data && data.status === 'recorded' && data.operation_id === command.operation_id
                        && data.entry_id === command.entry_id && data.action === command.action && integer(data.accepted_position),
                    done: receipt => {
                        if (!s.live()) return;
                        s.next();
                        s.root.replaceChildren(node('h3', { class: 'h5' }, t.saved), message(t[receipt.action]), message(t.original),
                            node('p', {}, t.reference, node('code', {}, receipt.operation_id)),
                            s.button(t.current, () => showPlace(section, returnTo, owner), true), s.button(returnTo === leave ? t.back : t.revise, returnTo));
                        s.root.querySelector('h3').tabIndex = -1; s.root.querySelector('h3').focus();
                    },
                });
            }
            void read();
        }
        return { s, history, showPlace };
    }
    return {
        mine(student, back, after = null, previous = []) {
            if (after !== null && !id(after) || previous.length > 49 || previous.some(value => value !== null && !id(value))) return;
            const work = start(student, back, t.title); work?.s.begin(() => work.history({ after, previous }));
        },
        place(student, section, back, owner = false, draft = null) {
            if (!id(section.id)) return;
            const work = start(student, back, t.options); work?.s.begin(() => work.showPlace(section.id, undefined, owner, draft));
        },
    };
};
