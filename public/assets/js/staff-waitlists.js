/* Bounded staff queue reads and exact policy/removal decisions share one private session. */
window.createStaffWaitlists = function (ui) {
    'use strict';
    const { node, request, task, labels: t, bypassLabels: b, allocationLabels: a } = ui;
    const common = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = value => typeof value === 'string' && value.length <= 2000;
    const integer = (value, max = 2000) => Number.isSafeInteger(value) && value >= 0 && value <= max;
    const token = value => typeof value === 'string' && value.length > 0 && value.length <= 8192;
    const trim = value => value.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, '');
    const drawTime = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(value)
        && Number.isFinite(Date.parse(value));
    const groupKeys = ['label', 'program_ids', 'minimum_earned_credits_milli', 'needed_for_degree'];
    const validGroup = group => group && typeof group === 'object' && !Array.isArray(group) && typeof group.label === 'string'
        && group.label !== '' && group.label.length <= 80 && trim(group.label) === group.label
        && Object.keys(group).length >= 2 && Object.keys(group).every(key => groupKeys.includes(key))
        && (group.program_ids === undefined || Array.isArray(group.program_ids) && group.program_ids.length >= 1
            && group.program_ids.length <= 20 && group.program_ids.every(id) && new Set(group.program_ids).size === group.program_ids.length)
        && (group.minimum_earned_credits_milli === undefined
            || integer(group.minimum_earned_credits_milli, 999000) && group.minimum_earned_credits_milli >= 1)
        && (group.needed_for_degree === undefined || group.needed_for_degree === true);
    const validOrdering = policy => policy.ordering === 'accepted_fifo'
        ? ['priority_groups', 'within', 'lottery_draw_at'].every(key => policy[key] === undefined)
        : policy.ordering === 'ranked' && Array.isArray(policy.priority_groups) && policy.priority_groups.length <= 5
            && policy.priority_groups.every(validGroup)
            && (policy.within === 'fifo' ? policy.lottery_draw_at === undefined && policy.priority_groups.length > 0
                : policy.within === 'lottery' && drawTime(policy.lottery_draw_at));
    const validPolicy = policy => policy && typeof policy.enabled === 'boolean' && integer(policy.maximum_active, 100)
        && policy.maximum_active >= 1 && validOrdering(policy)
        && (policy.allocation === 'oldest_may_register' ? policy.offer_hours === undefined && policy.offer_window === undefined
            : policy.allocation === 'timed_offer' && (policy.offer_window === 'term' ? policy.offer_hours === undefined
                : policy.offer_window === undefined && integer(policy.offer_hours, 336) && policy.offer_hours >= 1));
    const instant = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(value)
        && Number.isFinite(Date.parse(value));
    const validWindow = (view, policy) => view === undefined
        || policy.allocation === 'timed_offer' && view && zone(view.timezone)
            && (view.registration_closes_at === undefined || instant(view.registration_closes_at))
            && (view.source === 'section' ? policy.offer_window === undefined && view.offer_hours === policy.offer_hours
                : view.source === 'term' && policy.offer_window === 'term' && (view.published === false
                    || view.published === true && id(view.publication_id) && integer(view.version, 999) && view.version >= 1
                        && integer(view.step, 5) && view.step >= 1 && integer(view.offer_hours, 336) && view.offer_hours >= 1));
    const validLabels = labels => labels === undefined || labels && typeof labels === 'object' && !Array.isArray(labels)
        && Object.keys(labels).length <= 100 && Object.entries(labels).every(([key, value]) => id(key) && value
            && text(value.code) && text(value.title));
    const validLottery = (lottery, policy) => lottery === undefined ? policy.lottery_draw_at === undefined
        : lottery && lottery.draw_at === policy.lottery_draw_at && typeof lottery.drawn === 'boolean' && zone(lottery.timezone);
    const validContext = data => data && validPolicy(data.policy) && integer(data.version) && integer(data.waiting_count, 100)
        && validLabels(data.program_labels) && validLottery(data.lottery, data.policy)
        && validWindow(data.offer_window, data.policy);
    const canonical = value => Array.isArray(value) ? value.map(canonical) : value && typeof value === 'object'
        ? Object.fromEntries(Object.keys(value).sort().map(key => [key, canonical(value[key])])) : value;
    const samePolicy = (left, right) => JSON.stringify(canonical(left)) === JSON.stringify(canonical(right));
    const localDate = (value, timeZone = undefined) => new Intl.DateTimeFormat(undefined, { year: 'numeric', month: 'short',
        day: 'numeric', hour: 'numeric', minute: '2-digit', timeZoneName: 'short', ...(timeZone ? { timeZone } : {}) })
        .format(new Date(value));
    const policyText = policy => {
        const base = (policy.allocation !== 'timed_offer' ? t.policy_summary
            : policy.offer_window === 'term' ? t.policy_summary_term : t.policy_summary_timed)
            .replace('{state}', policy.enabled ? t.allow : t.disable)
            .replace('{limit}', policy.maximum_active).replace('{hours}', policy.offer_hours);
        if (policy.ordering !== 'ranked') return base;
        const groups = policy.priority_groups.map(group => group.label);
        return [base, ...(groups.length ? [t.policy_summary_ranked.replace('{groups}', groups.join(', '))] : []),
            policy.within === 'lottery' ? t.policy_summary_lottery.replace('{date}', localDate(policy.lottery_draw_at))
                : t.policy_summary_within_fifo].join(' ');
    };
    /** The window an offer issued now would receive, and its source; display only. */
    const windowFacts = view => {
        if (!view) return [];
        const facts = [view.source === 'section' ? t.window_effective_section.replace('{hours}', view.offer_hours)
            : view.published ? t.window_effective_term.replace('{hours}', view.offer_hours)
                .replace('{version}', view.version).replace('{step}', view.step)
            : t.window_unpublished];
        if (view.registration_closes_at) facts.push(t.window_cap.replace('{date}', localDate(view.registration_closes_at, view.timezone)));
        return facts.map(text => node('p', { class: 'form-text', 'data-offer-window': view.source }, text));
    };
    const zone = value => { try { return typeof value === 'string' && value.length <= 64
        && new Intl.DateTimeFormat(undefined, { timeZone: value }).resolvedOptions().timeZone.length > 0; } catch { return false; } };
    const validOffer = offer => offer === undefined || offer && typeof offer.expires_at === 'string'
        && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(offer.expires_at) && Number.isFinite(Date.parse(offer.expires_at))
        && typeof offer.open === 'boolean' && zone(offer.timezone) && Object.keys(offer).length === 3;
    const offerDate = offer => new Intl.DateTimeFormat(undefined, { year: 'numeric', month: 'short', day: 'numeric',
        hour: 'numeric', minute: '2-digit', timeZoneName: 'short', timeZone: offer.timezone }).format(new Date(offer.expires_at));
    const paragraph = value => node('p', { class: 'text-break' }, value);
    const validPriority = (priority, ranked, groups) => !ranked ? priority === undefined
        : priority && Object.keys(priority).length === 3 && integer(priority.rank, groups.length + 1) && priority.rank >= 1
            && priority.of === groups.length + 1 && priority.label === (groups[priority.rank - 1]?.label ?? null);
    const groupLabel = priority => priority?.label ?? t.everyone_else;
    const lotteryDue = lottery => Date.now() >= Date.parse(lottery.draw_at);
    let session = null;
    const bypass = window.createWaitlistBypass({ ...ui, open: ui.open, labels: b });
    function open(title, labels = {}, student = null) {
        if (session && !session.beforeLeave()) return null;
        session?.dispose();
        session = window.createRegistrationChangeSession({ node, request, task, open: label => ui.open(label, student),
            onDenied: ui.onDenied,
            labels: { ...common, pending: t.pending, loading: t.review_loading, fresh: t.fresh,
                read_failed: t.review_failed, saved: t.saved, return: t.current_queue, ...labels } }, title);
        return session;
    }
    function button(s, turn, label, run, primary = false) {
        return s.button(label, () => { if (s.current(turn)) return run(); }, primary);
    }
    function handoff(s, run) { s.dispose(); return run(); }
    function privacyButton(s, turn, student, label, back) {
        return button(s, turn, t.check_privacy, () => {
            const detail = open(ui.privacyLabels.title, {}, student);
            if (!detail) return;
            detail.root.append(detail.button(label, () => handoff(detail, back)));
        });
    }
    async function read(s, options) {
        const turn = s.next();
        if (turn === null || !s.live()) return;
        const restoreFocus = s.root.contains(document.activeElement);
        const retry = button(s, turn, options.retry, () => read(s, options)); retry.hidden = true;
        const controls = options.controls?.(turn) || [];
        s.root.replaceChildren(s.status, retry, ...controls); s.announce(options.loading);
        if (restoreFocus) s.status.focus({ preventScroll: true });
        try {
            const data = await options.load();
            if (!s.current(turn)) return;
            if (!options.valid(data)) { s.deny(); return; }
            s.root.replaceChildren(s.status, ...options.present(data, turn), ...controls); s.announce('');
            if (restoreFocus) {
                const destination = s.root.querySelector('[tabindex="0"]') || s.root.querySelector('h3') || s.status;
                if (!destination.hasAttribute('tabindex')) destination.tabIndex = -1;
                destination.focus({ preventScroll: true });
            }
            options.focus?.();
        } catch (error) {
            if (!s.current(turn)) return;
            if ([401, 403, 404].includes(error.status)) s.deny();
            else { retry.hidden = false; s.announce(options.failed, true); }
        }
    }
    function staff(section, back, after = 0, previous = [], focus = null) {
        if (!id(section.id) || !integer(after) || previous.length >= 50) return;
        const s = open(t.queue); if (!s) return;
        s.begin(() => queuePage(s, section, back, after, previous, focus));
    }
    function queuePage(s, section, back, after, previous, focus = null) {
        const returnHere = selected => staff(section, back, after, previous, selected);
        return read(s, {
            loading: t.queue_loading, retry: t.queue_retry, failed: t.queue_failed,
            load: () => request(`/sis/sections/${section.id}/waitlist/${after ? `?after=${after}` : ''}`),
            valid: data => {
                if (!data || data.section_id !== section.id || data.after !== after || !text(data.section_code) || !validPolicy(data.policy)
                    || !validLottery(data.lottery, data.policy)
                    || !integer(data.waiting_count, 100) || !integer(data.seats_remaining, 2000000000)
                    || data.seats_held !== undefined && (!integer(data.seats_held, 100) || data.seats_held < 1)
                    || !integer(data.active_before_page, Math.min(after, data.waiting_count))
                    || !Array.isArray(data.items) || data.items.length > 20 || data.items.length + data.active_before_page > data.waiting_count
                    || new Set(data.items.map(item => item?.entry_id)).size !== data.items.length
                    || new Set(data.items.map(item => item?.student_id)).size !== data.items.length) return false;
                // A ranked queue pages by place; first-accepted queues page by accepted position.
                const rankedQueue = data.policy.ordering === 'ranked';
                const groups = rankedQueue ? data.policy.priority_groups : [];
                if (rankedQueue && data.active_before_page !== after) return false;
                let position = after, rank = data.active_before_page;
                for (const item of data.items) {
                    if (!item || !id(item.entry_id) || !id(item.student_id) || !text(item.current_name) || !text(item.current_institutional_id)
                        || !integer(item.accepted_position) || !rankedQueue && item.accepted_position <= position || !integer(item.rank, data.waiting_count)
                        || item.rank !== rank + 1 || item.credits_milli !== undefined && !integer(item.credits_milli, 2000000000)
                        || !validOffer(item.offer) || !validPriority(item.priority_group, rankedQueue, groups)) return false;
                    position = rankedQueue ? after + item.rank - data.active_before_page : item.accepted_position; rank = item.rank;
                }
                return rank === data.waiting_count ? data.next_after === null
                    : data.items.length > 0 && data.next_after === position
                    && position > after && !previous.includes(position);
            },
            controls: turn => back ? [button(s, turn, t.back_section, () => handoff(s, back))] : [],
            present: (data, turn) => {
                const rankedQueue = data.policy.ordering === 'ranked';
                const pending = data.lottery && !data.lottery.drawn && data.waiting_count > 0;
                const rows = data.items.map(item => {
                    const actions = node('div', { class: 'inline-actions' });
                    if (ui.can?.('sis:student:read')) {
                        actions.append(privacyButton(s, turn, item.student_id, t.back_queue,
                            () => returnHere(item.entry_id)));
                    }
                    const held = data.seats_held ?? 0;
                    if (!pending && item.offer) actions.append(node('span', {}, item.offer.open
                        ? t.offer_until.replace('{date}', offerDate(item.offer)) : t.offer_lapsed));
                    if (pending) { /* Nobody registers from the queue until the lottery draw is recorded. */ }
                    else if (item.offer?.open) actions.append(button(s, turn, t.register_offer,
                        () => handoff(s, () => ui.register(item.student_id, section.id, () => returnHere(item.entry_id), item.entry_id, data.section_code)), true));
                    else if (!item.offer && item.rank === 1 && data.seats_remaining > held) actions.append(button(s, turn, t.register_oldest,
                        () => handoff(s, () => ui.register(item.student_id, section.id, () => returnHere(item.entry_id), item.entry_id, data.section_code)), true));
                    else if (!item.offer) actions.append(node('span', {}, item.rank === 1 ? t.waiting_seat : t.earlier_priority));
                    if (!pending && item.rank > 1 && data.seats_remaining > 0 && ui.can?.('sis:registration:waitlist:bypass'))
                        actions.append(button(s, turn, b.open, () => handoff(s, () => bypass.start(section, item, () => returnHere(item.entry_id)))));
                    actions.append(button(s, turn, t.remove, () => removal(section, item, () => returnHere(item.entry_id))));
                    if (ui.historyChecks && ['sis:history:verify', 'sis:audit:read', 'sis:student:read',
                        'sis:registration:waitlist', 'sis:registration:manage'].every(permission => ui.can?.(permission)))
                        actions.append(button(s, turn, ui.historyCheckLabels.check_waitlist, () => handoff(s,
                            () => ui.historyChecks().open('waitlist', item.entry_id, () => returnHere(item.entry_id),
                                { studentId: item.student_id }))));
                    return [String(item.rank), node('span', { tabindex: '-1', 'data-waitlist-entry': item.entry_id }, item.current_name),
                        item.current_institutional_id, ...(rankedQueue ? [groupLabel(item.priority_group)] : []), actions];
                });
                const content = [node('h3', { class: 'text-break' }, data.section_code), paragraph(t.explanation),
                    paragraph(t.queue_summary.replace('{state}', data.policy.enabled ? t.allowed : t.disabled)
                        .replace('{count}', data.waiting_count).replace('{seats}', data.seats_remaining)),
                    ...(data.seats_held ? [paragraph(t.seats_held.replace('{count}', data.seats_held))] : []),
                    ...(rankedQueue ? [paragraph(policyText(data.policy))] : []),
                    ...(data.lottery ? [paragraph(data.lottery.drawn ? t.lottery_drawn : lotteryDue(data.lottery)
                        ? t.lottery_due : t.lottery_pending.replace('{date}', localDate(data.lottery.draw_at, data.lottery.timezone)))] : [])];
                if (!pending && after === 0 && ui.registerGroup && ui.can?.('sis:registration:manage') && data.items[0]?.rank === 1 && data.seats_remaining > 0)
                    content.push(allocation(s, turn, section, data, () => returnHere(null)));
                content.push(node('div', { class: 'table-responsive', tabindex: '0', role: 'region', 'aria-label': t.order },
                    ui.table([t.place, t.student, t.institutional_id, ...(rankedQueue ? [t.priority_group] : []), t.action], rows, t.order)));
                if (!data.items.length) content.push(paragraph(t.queue_empty));
                const controls = node('div', { class: 'd-flex flex-wrap gap-2 my-3' });
                if (previous.length) controls.append(button(s, turn, t.previous, () => queuePage(s, section, back, previous.at(-1), previous.slice(0, -1))));
                if (data.next_after !== null && previous.length < 49) controls.append(button(s, turn, t.next,
                    () => queuePage(s, section, back, data.next_after, [...previous, after])));
                if (data.next_after !== null && previous.length >= 49) content.push(paragraph(t.page_limit));
                controls.append(button(s, turn, t.queue_refresh, () => queuePage(s, section, back, 0, [])));
                const findRemoval = button(s, turn, t.remove_find, () => removalLookup(section, () => returnHere('removal-lookup')));
                findRemoval.setAttribute('data-removal-lookup', '');
                controls.append(findRemoval);
                if (ui.can?.('sis:registration:waitlist:bypass')) {
                    const findBypass = button(s, turn, b.receipt_find, () => handoff(s,
                        () => bypass.find(section, () => returnHere('bypass-lookup'))));
                    findBypass.setAttribute('data-bypass-lookup', '');
                    controls.append(findBypass, button(s, turn, b.history, () => history(section, () => returnHere(focus))));
                }
                const drawNow = pending && lotteryDue(data.lottery);
                if ((drawNow || !pending && data.policy.allocation === 'timed_offer') && ui.can?.('sis:registration:manage')) {
                    controls.append(button(s, turn, drawNow ? t.lottery_draw : t.offers_issue, async () => {
                        s.announce(drawNow ? t.lottery_drawing : t.offers_issuing);
                        try {
                            const page = await request(`/sis/sections/${section.id}/waitlist/offers/`, 'POST', {});
                            if (!s.current(turn)) return;
                            if (page?.section_id !== section.id) { s.deny(); return; }
                            await queuePage(s, section, back, 0, []);
                            s.announce(drawNow ? t.lottery_drawn_now : t.offers_issued);
                        } catch (error) {
                            if (!s.current(turn)) return;
                            if ([401, 403].includes(error.status)) s.deny(); else s.announce(t.offers_failed, true);
                        }
                    }));
                }
                if (ui.can?.('sis:registration:policy')) controls.append(button(s, turn, t.policy, () => policy(section, () => returnHere(focus))));
                content.push(controls); return content;
            },
            focus: () => {
                const target = focus === 'removal-lookup' ? '[data-removal-lookup]' : focus === 'bypass-lookup'
                    ? '[data-bypass-lookup]' : focus && `[data-waitlist-entry="${focus}"]`;
                if (target) s.root.querySelector(target)?.focus({ preventScroll: true });
            },
        });
    }
    function allocation(s, turn, section, data, back) {
        const count = node('input', { type: 'number', id: 'waitlist-allocation-count', class: 'form-control',
            min: 1, max: Math.min(20, data.items.length, data.seats_remaining), step: 1, value: 1, required: true,
            'aria-describedby': 'waitlist-allocation-help' });
        return node('section', { class: 'record-section mb-3', 'aria-labelledby': 'waitlist-allocation-heading' },
            node('h3', { id: 'waitlist-allocation-heading', class: 'h6' }, a.title),
            node('p', { id: 'waitlist-allocation-help', class: 'form-text' }, a.help),
            node('label', { for: count.id, class: 'form-label' }, a.count), count,
            button(s, turn, a.review, () => {
                if (!count.reportValidity()) return;
                const selected = data.items.slice(0, Number(count.value)).map(item => ({ id: item.student_id,
                    name: item.current_name, institutional_id: item.current_institutional_id }));
                return handoff(s, () => ui.registerGroup(section.id, selected, back, a.back));
            }, true));
    }
    function policy(section, back) {
        if (!id(section.id)) return;
        const s = open(t.policy_title, { refresh: t.policy_refresh }); if (!s) return;
        const base = `/sis/sections/${section.id}/waitlist/policy/`;
        let knownSource = null;
        const receiptPath = operation => base + `receipts/${operation}/`;
        const reference = operation => node('p', { class: 'text-break' }, t.policy_reference + ' ',
            node('code', { class: 'text-body' }, operation));
        const validReceipt = (receipt, operation) => receipt?.status === 'recorded' && receipt.operation_id === operation
            && receipt.action === 'policy' && receipt.entry_id === null && integer(receipt.accepted_position, 1900)
            && receipt.accepted_position > 0;
        const validSaved = (receipt, operation) => validReceipt(receipt, operation) && receipt.section_id === section.id
            && validPolicy(receipt.policy) && typeof receipt.recorded_at === 'string'
            && Number.isFinite(Date.parse(receipt.recorded_at));
        function savedDecision(receipt, originalPolicy, draft = null) {
            const turn = s.next(); if (turn === null) return;
            const original = node('section', { class: 'record-section', 'aria-label': t.policy_receipt_title },
                node('h3', { class: 'h6' }, t.policy_receipt_title),
                paragraph(t.policy_original), reference(receipt.operation_id), paragraph(policyText(originalPolicy)),
                ...(receipt.recorded_at ? [node('time', { datetime: receipt.recorded_at },
                    new Date(receipt.recorded_at).toLocaleString())] : []));
            s.root.replaceChildren(s.status, original, button(s, turn, t.policy_view, () => load(draft)),
                ...back ? [button(s, turn, t.back_section, () => handoff(s, back))] : []);
            s.announce(t.policy_saved); s.status.focus({ preventScroll: true });
        }
        function lookup(draft) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const field = node('input', { id: 'staff-waitlist-policy-reference', class: 'form-control',
                maxlength: 26, required: true, autocomplete: 'off', spellcheck: 'false' });
            const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, t.policy_check);
            const form = node('form', { class: 'record-form' },
                node('label', { for: field.id, class: 'form-label' }, t.policy_reference), field, submit);
            s.root.replaceChildren(s.status, node('h3', { class: 'h5' }, t.policy_find), form,
                button(s, turn, t.policy_view, () => load(draft)));
            field.focus({ preventScroll: true });
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (!s.current(turn) || submit.disabled || !form.reportValidity()) return;
                const operation = field.value.trim().toUpperCase();
                if (!id(operation)) { s.announce(common.receipt_invalid_reference, true); return; }
                field.value = operation; field.disabled = submit.disabled = true;
                s.announce(t.policy_receipt_loading);
                try {
                    const receipt = await request(receiptPath(operation));
                    if (!s.current(turn)) return;
                    if (!validSaved(receipt, operation)) { s.deny(); return; }
                    savedDecision(receipt, receipt.policy, draft);
                } catch (error) {
                    if (!s.current(turn)) return;
                    if ([401, 403].includes(error.status)) s.deny();
                    else s.announce(error.status === 404 ? t.policy_receipt_missing : t.policy_receipt_failed, true);
                } finally { if (s.current(turn)) field.disabled = submit.disabled = false; }
            });
        }

        function load(draft = null) {
            return read(s, { loading: t.policy_loading, retry: t.policy_retry, failed: t.policy_failed,
                load: () => request(base), valid: validContext,
                controls: turn => [button(s, turn, t.policy_find, () => lookup(draft)),
                    ...(back ? [button(s, turn, t.back_section, () => handoff(s, back))] : [])],
                present: (data, turn) => { knownSource = data; requestAnimationFrame(() => { if (s.current(turn)) edit(data, draft); }); return []; },
            });
        }
        function edit(source, draft = null) {
            if (!s.live()) return;
            const turn = s.next(); if (turn === null) return;
            const enabled = node('input', { type: 'checkbox', id: 'section-waitlist-enabled', class: 'form-check-input', checked: draft?.enabled ?? source.policy.enabled });
            const limit = node('input', { type: 'number', id: 'section-waitlist-limit', class: 'form-control', min: 1, max: 100, step: 1, required: true,
                value: draft?.maximum_active ?? source.policy.maximum_active });
            const reason = node('textarea', { id: 'section-waitlist-reason', class: 'form-control', maxlength: 1000, required: true, rows: 4 });
            reason.value = draft?.reason ?? '';
            const timedNow = (draft?.allocation ?? source.policy.allocation) === 'timed_offer';
            const oldest = node('input', { type: 'radio', name: 'section-waitlist-allocation', id: 'section-waitlist-oldest',
                class: 'form-check-input', value: 'oldest_may_register', checked: !timedNow });
            const timed = node('input', { type: 'radio', name: 'section-waitlist-allocation', id: 'section-waitlist-timed',
                class: 'form-check-input', value: 'timed_offer', checked: timedNow, 'aria-describedby': 'section-waitlist-allocation-help' });
            const hours = node('input', { type: 'number', id: 'section-waitlist-offer-hours', class: 'form-control', min: 1, max: 336,
                step: 1, required: true, 'aria-describedby': 'section-waitlist-offer-hours-help',
                value: draft?.offer_hours ?? source.policy.offer_hours ?? 48 });
            const termNow = (draft?.offer_window ?? (source.policy.offer_window === 'term' ? 'term' : 'section')) === 'term';
            const windowTerm = node('input', { type: 'radio', name: 'section-waitlist-window', id: 'section-waitlist-window-term',
                class: 'form-check-input', value: 'term', checked: termNow, 'aria-describedby': 'section-waitlist-window-help' });
            const windowSection = node('input', { type: 'radio', name: 'section-waitlist-window', id: 'section-waitlist-window-section',
                class: 'form-check-input', value: 'section', checked: !termNow });
            const hoursField = node('div', {}, node('label', { for: hours.id, class: 'form-label' }, t.offer_hours), hours,
                node('p', { id: 'section-waitlist-offer-hours-help', class: 'form-text' }, t.offer_hours_help));
            const windowField = node('fieldset', { class: 'mt-2' }, node('legend', { class: 'h6' }, t.offer_window),
                node('p', { id: 'section-waitlist-window-help', class: 'form-text' }, t.window_help),
                node('div', { class: 'form-check' }, windowTerm, node('label', { for: windowTerm.id, class: 'form-check-label' }, t.window_term)),
                node('div', { class: 'form-check' }, windowSection, node('label', { for: windowSection.id, class: 'form-check-label' }, t.window_section)),
                hoursField, ...windowFacts(source.offer_window));
            const syncAllocation = () => {
                windowField.hidden = !timed.checked;
                windowTerm.disabled = windowSection.disabled = !timed.checked;
                hoursField.hidden = !timed.checked || windowTerm.checked;
                hours.disabled = hoursField.hidden;
            };
            for (const control of [oldest, timed, windowTerm, windowSection]) control.addEventListener('change', syncAllocation);
            syncAllocation();
            const ordering = orderingEditor(source, draft, turn);
            const form = node('form', { class: 'record-form', 'aria-label': t.policy_title },
                node('fieldset', { class: 'record-form-section' }, node('legend', { class: 'h6' }, t.availability),
                    node('div', { class: 'form-check' }, enabled, node('label', { for: enabled.id, class: 'form-check-label' }, t.enabled)),
                    node('label', { for: limit.id, class: 'form-label' }, t.maximum), limit),
                node('fieldset', { class: 'record-form-section' }, node('legend', { class: 'h6' }, t.allocation),
                    node('p', { id: 'section-waitlist-allocation-help', class: 'form-text' }, t.allocation_help),
                    node('div', { class: 'form-check' }, oldest, node('label', { for: oldest.id, class: 'form-check-label' }, t.allocation_oldest)),
                    node('div', { class: 'form-check' }, timed, node('label', { for: timed.id, class: 'form-check-label' }, t.allocation_timed)),
                    windowField),
                ordering.fieldset,
                node('fieldset', { class: 'record-form-section' }, node('legend', { class: 'h6' }, t.policy_decision),
                    node('label', { for: reason.id, class: 'form-label' }, t.policy_reason), reason));
            const capture = () => ({ enabled: enabled.checked, maximum_active: limit.value, reason: reason.value,
                allocation: timed.checked ? 'timed_offer' : 'oldest_may_register', offer_hours: hours.value,
                offer_window: windowTerm.checked ? 'term' : 'section', ...ordering.capture() });
            if (source.version < 1900) form.append(node('button', { type: 'submit', class: 'btn btn-primary mw-100 text-wrap' }, t.policy_review));
            else form.append(paragraph(t.policy_limit));
            s.root.replaceChildren(s.status, paragraph(t.explanation), paragraph(t.policy_existing.replace('{count}', source.waiting_count)),
                form, button(s, turn, t.policy_reload, () => load(capture())),
                button(s, turn, t.policy_find, () => lookup(capture())),
                ...back ? [button(s, turn, t.back_section, () => handoff(s, back))] : []);
            s.announce('');
            (draft ? reason : enabled).focus({ preventScroll: true });
            form.addEventListener('submit', event => { event.preventDefault();
                if (!s.current(turn) || source.version >= 1900 || !form.reportValidity()) return;
                if (!ordering.complete()) { s.announce(t.group_incomplete, true); return; }
                void compare(capture());
            });
        }
        /** Ranked priority groups and lottery choices; drafts keep raw values and the chosen program labels. */
        function orderingEditor(source, draft, turn) {
            const labels = { ...(source.program_labels || {}) };
            const fromPolicy = group => ({ label: group.label,
                programs: (group.program_ids || []).map(value => ({ id: value, code: labels[value]?.code || value,
                    title: labels[value]?.title || '' })),
                credits: group.minimum_earned_credits_milli === undefined ? '' : String(group.minimum_earned_credits_milli / 1000),
                needed: group.needed_for_degree === true });
            const policyNow = source.policy;
            const state = {
                ordering: draft?.ordering ?? policyNow.ordering,
                within: draft?.within ?? policyNow.within ?? 'fifo',
                drawAt: draft?.draw_at ?? (policyNow.lottery_draw_at ? toLocalInput(policyNow.lottery_draw_at) : ''),
                groups: draft?.groups ? draft.groups.map(group => ({ ...group, programs: [...group.programs] }))
                    : (policyNow.priority_groups || []).map(fromPolicy),
            };
            const fifo = node('input', { type: 'radio', name: 'section-waitlist-ordering', id: 'section-waitlist-ordering-fifo',
                class: 'form-check-input', value: 'accepted_fifo', checked: state.ordering !== 'ranked' });
            const ranked = node('input', { type: 'radio', name: 'section-waitlist-ordering', id: 'section-waitlist-ordering-ranked',
                class: 'form-check-input', value: 'ranked', checked: state.ordering === 'ranked',
                'aria-describedby': 'section-waitlist-ordering-help' });
            const withinFifo = node('input', { type: 'radio', name: 'section-waitlist-within', id: 'section-waitlist-within-fifo',
                class: 'form-check-input', value: 'fifo', checked: state.within !== 'lottery' });
            const withinLottery = node('input', { type: 'radio', name: 'section-waitlist-within', id: 'section-waitlist-within-lottery',
                class: 'form-check-input', value: 'lottery', checked: state.within === 'lottery',
                'aria-describedby': 'section-waitlist-within-help' });
            const drawAt = node('input', { type: 'datetime-local', id: 'section-waitlist-draw-at', class: 'form-control',
                required: true, 'aria-describedby': 'section-waitlist-draw-at-help', value: state.drawAt });
            const drawField = node('div', {}, node('label', { for: drawAt.id, class: 'form-label' }, t.draw_at), drawAt,
                node('p', { id: 'section-waitlist-draw-at-help', class: 'form-text' }, t.draw_at_help));
            const groupList = node('ol', { class: 'list-unstyled', 'aria-label': t.groups });
            const add = node('button', { type: 'button', class: 'btn btn-outline-primary' }, t.group_add);
            const rankedFields = node('div', {},
                node('fieldset', { class: 'record-form-section' }, node('legend', { class: 'h6' }, t.groups),
                    node('p', { id: 'section-waitlist-groups-help', class: 'form-text' }, t.groups_help), groupList, add,
                    node('p', { class: 'form-text' }, t.everyone_else)),
                node('fieldset', { class: 'record-form-section' }, node('legend', { class: 'h6' }, t.within),
                    node('p', { id: 'section-waitlist-within-help', class: 'form-text' }, t.within_help),
                    node('div', { class: 'form-check' }, withinFifo, node('label', { for: withinFifo.id, class: 'form-check-label' }, t.within_fifo)),
                    node('div', { class: 'form-check' }, withinLottery, node('label', { for: withinLottery.id, class: 'form-check-label' }, t.within_lottery)),
                    drawField));
            const sync = () => {
                rankedFields.hidden = !ranked.checked;
                drawField.hidden = !ranked.checked || !withinLottery.checked;
                drawAt.disabled = drawField.hidden;
                for (const control of groupList.querySelectorAll('input')) control.disabled = !ranked.checked;
                add.disabled = !ranked.checked || state.groups.length >= 5;
            };
            for (const control of [fifo, ranked, withinFifo, withinLottery]) control.addEventListener('change', sync);
            const render = (focus = null) => {
                groupList.replaceChildren(...state.groups.map((group, index) => groupItem(group, index)));
                sync();
                if (focus) groupList.querySelector(focus)?.focus({ preventScroll: true });
                else if (focus === null && !state.groups.length) add.focus?.({ preventScroll: true });
            };
            const groupItem = (group, index) => {
                const rank = index + 1;
                const prefix = `section-waitlist-group-${rank}`;
                const label = node('input', { id: `${prefix}-label`, class: 'form-control', maxlength: 80, required: true,
                    value: group.label, autocomplete: 'off' });
                label.addEventListener('input', () => { group.label = label.value; });
                const credits = node('input', { type: 'number', id: `${prefix}-credits`, class: 'form-control', min: 0.001,
                    max: 999, step: 'any', value: group.credits, 'aria-describedby': `${prefix}-credits-help` });
                credits.addEventListener('input', () => { group.credits = credits.value; });
                const needed = node('input', { type: 'checkbox', id: `${prefix}-needed`, class: 'form-check-input', checked: group.needed });
                needed.addEventListener('change', () => { group.needed = needed.checked; });
                const chosen = node('ul', { class: 'list-unstyled mb-2', 'aria-label': t.group_programs });
                const showChosen = () => {
                    chosen.replaceChildren(...(group.programs.length ? group.programs.map(program => {
                        const name = program.title ? `${program.code} — ${program.title}` : program.code;
                        const remove = node('button', { type: 'button', class: 'btn btn-link btn-sm p-0 ms-2',
                            'data-program-remove': program.id }, t.group_program_remove.replace('{program}', name));
                        remove.addEventListener('click', () => {
                            group.programs = group.programs.filter(item => item.id !== program.id);
                            showChosen(); search.focus({ preventScroll: true });
                        });
                        return node('li', {}, node('span', { class: 'text-break' }, name), remove);
                    }) : [node('li', { class: 'form-text' }, t.group_program_none)]));
                };
                const search = node('input', { type: 'search', id: `${prefix}-program-search`, class: 'form-control', maxlength: 80,
                    autocomplete: 'off' });
                const results = node('ul', { class: 'list-unstyled', 'aria-label': t.group_program_results });
                const searchStatus = node('p', { class: 'form-text', role: 'status', 'aria-live': 'polite' });
                const find = node('button', { type: 'button', class: 'btn btn-outline-secondary btn-sm' }, t.group_program_find);
                const runSearch = async () => {
                    if (!s.current(turn)) return;
                    searchStatus.textContent = t.group_program_loading; results.replaceChildren();
                    try {
                        const found = await request('/portal/api/programs/?' + new URLSearchParams({ q: search.value.trim() }));
                        if (!s.current(turn)) return;
                        const items = Array.isArray(found?.items) ? found.items.filter(item => id(item?.id) && text(item.code)
                            && text(item.title)).slice(0, 20) : [];
                        searchStatus.textContent = items.length ? '' : t.group_program_empty;
                        results.replaceChildren(...items.map(item => {
                            const name = `${item.code} — ${item.title}`;
                            const choose = node('button', { type: 'button', class: 'btn btn-link btn-sm p-0 text-start' },
                                t.group_program_add.replace('{program}', name));
                            choose.addEventListener('click', () => {
                                if (group.programs.some(program => program.id === item.id)) return;
                                if (group.programs.length >= 20) { searchStatus.textContent = t.group_program_limit; return; }
                                labels[item.id] = { code: item.code, title: item.title };
                                group.programs.push({ id: item.id, code: item.code, title: item.title });
                                showChosen(); choose.focus({ preventScroll: true });
                            });
                            return node('li', {}, choose);
                        }));
                    } catch {
                        if (s.current(turn)) searchStatus.textContent = t.group_program_failed;
                    }
                };
                find.addEventListener('click', runSearch);
                search.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); void runSearch(); } });
                showChosen();
                const move = (offset, labelText) => {
                    const button = node('button', { type: 'button', class: 'btn btn-outline-secondary btn-sm',
                        disabled: index + offset < 0 || index + offset >= state.groups.length }, labelText.replace('{rank}', rank));
                    button.addEventListener('click', () => {
                        const target = index + offset;
                        [state.groups[index], state.groups[target]] = [state.groups[target], state.groups[index]];
                        render(`#section-waitlist-group-${target + 1}-label`);
                        s.announce(t.group_moved.replace('{rank}', target + 1));
                    });
                    return button;
                };
                const remove = node('button', { type: 'button', class: 'btn btn-outline-danger btn-sm' },
                    t.group_remove.replace('{rank}', rank));
                remove.addEventListener('click', () => {
                    state.groups.splice(index, 1);
                    render(state.groups.length ? `#section-waitlist-group-${Math.min(rank, state.groups.length)}-label` : undefined);
                    if (!state.groups.length) add.focus({ preventScroll: true });
                    s.announce(t.group_removed);
                });
                return node('li', { class: 'record-section mb-3' }, node('fieldset', {},
                    node('legend', { class: 'h6' }, t.group_heading.replace('{rank}', rank)),
                    node('label', { for: label.id, class: 'form-label' }, t.group_label), label,
                    node('label', { for: search.id, class: 'form-label mt-2' }, t.group_program_search),
                    node('p', { class: 'form-text mb-1' }, t.group_programs), chosen,
                    node('div', { class: 'd-flex flex-wrap gap-2' }, search, find), searchStatus, results,
                    node('label', { for: credits.id, class: 'form-label mt-2' }, t.group_credits), credits,
                    node('p', { id: `${prefix}-credits-help`, class: 'form-text' }, t.group_credits_help),
                    node('div', { class: 'form-check' }, needed, node('label', { for: needed.id, class: 'form-check-label' }, t.group_needed)),
                    node('div', { class: 'd-flex flex-wrap gap-2 mt-2' }, move(-1, t.group_up), move(1, t.group_down), remove)));
            };
            add.addEventListener('click', () => {
                if (state.groups.length >= 5) return;
                state.groups.push({ label: '', programs: [], credits: '', needed: false });
                render(`#section-waitlist-group-${state.groups.length}-label`);
                s.announce(t.group_added.replace('{rank}', state.groups.length));
            });
            render(false);
            const fieldset = node('fieldset', { class: 'record-form-section' }, node('legend', { class: 'h6' }, t.ordering),
                node('p', { id: 'section-waitlist-ordering-help', class: 'form-text' }, t.ordering_help),
                node('div', { class: 'form-check' }, fifo, node('label', { for: fifo.id, class: 'form-check-label' }, t.ordering_fifo)),
                node('div', { class: 'form-check' }, ranked, node('label', { for: ranked.id, class: 'form-check-label' }, t.ordering_ranked)),
                rankedFields);
            sync();
            return {
                fieldset,
                capture: () => ({ ordering: ranked.checked ? 'ranked' : 'accepted_fifo', within: withinLottery.checked ? 'lottery' : 'fifo',
                    draw_at: drawAt.value, groups: state.groups.map(group => ({ ...group, programs: [...group.programs] })) }),
                complete: () => !ranked.checked || (state.groups.every(group => trim(group.label) !== ''
                    && (group.programs.length > 0 || group.credits !== '' || group.needed))
                    && (state.groups.length > 0 || withinLottery.checked)),
            };
        }
        function toLocalInput(value) {
            const date = new Date(value);
            const pad = number => String(number).padStart(2, '0');
            return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
        }
        function orderingPolicy(draft) {
            if (draft.ordering !== 'ranked') return {};
            const lottery = draft.within === 'lottery';
            const drawn = lottery ? new Date(draft.draw_at) : null;
            return { priority_groups: draft.groups.map(group => ({ label: trim(group.label),
                ...(group.programs.length ? { program_ids: group.programs.map(program => program.id).sort() } : {}),
                ...(group.credits !== '' ? { minimum_earned_credits_milli: Math.round(Number(group.credits) * 1000) } : {}),
                ...(group.needed ? { needed_for_degree: true } : {}) })),
                within: lottery ? 'lottery' : 'fifo',
                ...(lottery ? { lottery_draw_at: Number.isFinite(drawn?.getTime()) ? drawn.toISOString().replace(/\.\d{3}Z$/, 'Z') : '' } : {}) };
        }
        function compare(draft) {
            const proposed = { enabled: draft.enabled, maximum_active: Number(draft.maximum_active),
                ordering: draft.ordering === 'ranked' ? 'ranked' : 'accepted_fifo',
                allocation: draft.allocation === 'timed_offer' ? 'timed_offer' : 'oldest_may_register',
                ...(draft.allocation !== 'timed_offer' ? {} : draft.offer_window === 'term' ? { offer_window: 'term' }
                    : { offer_hours: Number(draft.offer_hours) }),
                ...orderingPolicy(draft) };
            let source = null;
            return s.review({ label: t.policy_confirm,
                read: async guard => {
                    source = await request(base);
                    if (!guard.current()) return null;
                    if (!validContext(source)) return null;
                    knownSource = source;
                    return request(base + 'review/', 'POST', { policy: proposed, version: source.version, reason: draft.reason });
                },
                valid: plan => validContext(source) && plan && id(plan.operation_id) && validPolicy(plan.policy) && samePolicy(plan.policy, proposed)
                    && plan.version === source.version && integer(plan.waiting_count, 100) && plan.waiting_count === source.waiting_count
                    && plan.reason === trim(draft.reason) && token(plan.review_token),
                present: plan => [node('h3', {}, t.policy_review_title), reference(plan.operation_id), paragraph(t.current_policy + ' ' + policyText(source.policy)),
                    paragraph(t.proposed_policy + ' ' + policyText(plan.policy)), paragraph(t.policy_existing.replace('{count}', plan.waiting_count)),
                    paragraph(plan.reason), paragraph(t.expires)],
                command: plan => ({ operation_id: plan.operation_id, policy: plan.policy, version: plan.version, reason: plan.reason, review_token: plan.review_token }),
                refresh: () => compare(draft), returns: [[t.policy_revise, () => edit(knownSource, draft)],
                    ...back ? [[t.back_section, () => handoff(s, back)]] : []],
                submit: proof => request(base + 'confirm/', 'POST', proof),
                checkReceipt: async proof => {
                    const receipt = await request(receiptPath(proof.operation_id));
                    return validSaved(receipt, proof.operation_id) && samePolicy(receipt.policy, proof.policy) ? receipt : null;
                },
                checkLabel: t.policy_check, checkingLabel: t.policy_receipt_loading, checkFailed: t.policy_receipt_failed,
                validReceipt: (receipt, proof) => validReceipt(receipt, proof.operation_id)
                    && receipt.accepted_position === proof.version + 1,
                done: receipt => savedDecision(receipt, proposed),
            });
        }
        s.begin(() => load());
    }
    function validRemovalReceipt(receipt, operation, entry = null) {
        return receipt?.status === 'recorded' && receipt.operation_id === operation && id(receipt.entry_id)
            && (entry === null || receipt.entry_id === entry) && receipt.action === 'removed'
            && integer(receipt.accepted_position) && receipt.accepted_position > 0;
    }
    function savedRemoval(s, receipt, back, lookup = null) {
        const turn = s.next(); if (turn === null) return;
        s.root.replaceChildren(s.status, paragraph(t.remove_original),
            node('p', { class: 'text-break' }, t.remove_reference + ' ', node('code', {}, receipt.operation_id)),
            node('p', { class: 'text-break' }, t.remove_entry_reference + ' ', node('code', {}, receipt.entry_id)),
            button(s, turn, t.current_queue, () => handoff(s, back)),
            ...(lookup ? [button(s, turn, t.remove_back_lookup, () => handoff(s, lookup))] : []));
        s.announce(t.remove_saved); s.status.focus({ preventScroll: true });
    }
    function removalLookup(section, back, savedReference = '') {
        const s = open(t.remove_find); if (!s) return;
        s.begin(() => {
            const turn = s.next(); if (turn === null) return;
            const field = node('input', { id: 'staff-waitlist-removal-reference', class: 'form-control',
                maxlength: 26, required: true, autocomplete: 'off', spellcheck: 'false' });
            field.value = savedReference;
            const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, t.remove_check);
            const form = node('form', { class: 'my-2' },
                node('label', { for: field.id, class: 'form-label' }, t.remove_reference), field, submit);
            s.root.replaceChildren(s.status, form, button(s, turn, t.back_queue, () => handoff(s, back)));
            field.focus();
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (!s.current(turn) || submit.disabled) return;
                const operation = field.value.trim().toUpperCase();
                if (!id(operation)) { s.announce(common.receipt_invalid_reference, true); return; }
                field.value = operation;
                field.disabled = submit.disabled = true;
                s.announce(t.remove_checking);
                try {
                    const receipt = await request(`/sis/sections/${section.id}/waitlist/removal-receipts/${operation}/`);
                    if (!s.current(turn)) return;
                    if (!validRemovalReceipt(receipt, operation)) { s.deny(); return; }
                    savedRemoval(s, receipt, back, () => removalLookup(section, back, operation));
                } catch (error) {
                    if (!s.current(turn)) return;
                    if ([401, 403].includes(error.status)) s.deny();
                    else s.announce(error.status === 404 ? t.remove_not_found : t.remove_read_failed, true);
                } finally { field.disabled = submit.disabled = false; }
            });
        });
    }
    function removal(section, item, back) {
        const s = open(t.remove_title, { refresh: t.remove_refresh }, item.student_id); if (!s) return;
        const base = `/sis/sections/${section.id}/waitlist/`;
        function edit(reasonText = '') {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const reason = node('textarea', { id: 'waitlist-removal-reason', class: 'form-control', required: true, maxlength: 1000, rows: 4 });
            reason.value = reasonText;
            const form = node('form', { class: 'record-form', 'aria-label': t.remove_title },
                node('label', { for: reason.id, class: 'form-label' }, t.remove_reason), reason,
                node('button', { type: 'submit', class: 'btn btn-primary mw-100 text-wrap' }, t.remove_review));
            s.root.replaceChildren(s.status, node('h3', { class: 'text-break' }, t.remove_person.replace('{name}', item.current_name)),
                paragraph(item.current_institutional_id), form, button(s, turn, t.back_queue, () => handoff(s, back)));
            s.announce(''); reason.focus({ preventScroll: true });
            form.addEventListener('submit', event => { event.preventDefault();
                if (s.current(turn) && form.reportValidity()) void compare(reason.value);
            });
        }
        function compare(reason) {
            let reviewedReason = reason;
            return s.review({ label: t.remove_confirm,
                read: () => request(base + 'review/', 'POST', { student_id: item.student_id, action: 'removed', entry_id: item.entry_id, reason, credits_milli: null }),
                valid: plan => plan && id(plan.operation_id) && plan.entry_id === item.entry_id && plan.action === 'removed'
                    && typeof plan.revision === 'string' && /^[a-f0-9]{64}$/.test(plan.revision) && token(plan.review_token)
                    && plan.reason === trim(reason) && (plan.credits_milli == null || integer(plan.credits_milli, 2000000000))
                    && (item.credits_milli === undefined || plan.credits_milli === item.credits_milli),
                present: plan => { reviewedReason = plan.reason; return [node('h3', {}, t.remove_review), paragraph(t.explanation), paragraph(t.remove_effect), paragraph(item.current_name), paragraph(plan.reason),
                    ...(plan.credits_milli == null ? [] : [paragraph(t.credits.replace('{credits}', plan.credits_milli / 1000))]),
                    node('section', { 'aria-label': t.remove_reference }, node('h3', { class: 'h6' }, t.remove_reference),
                        node('p', { class: 'text-break' }, node('code', {}, plan.operation_id)), paragraph(t.remove_reference_help))]; },
                command: plan => ({ operation_id: plan.operation_id, entry_id: plan.entry_id, revision: plan.revision, action: plan.action,
                    student_id: item.student_id, reason: plan.reason, review_token: plan.review_token, credits_milli: plan.credits_milli ?? null }),
                refresh: () => compare(reviewedReason), returns: [[t.remove_revise, () => edit(reviewedReason)], [t.back_queue, () => handoff(s, back)]],
                submit: proof => request(base + 'confirm/', 'POST', proof),
                checkReceipt: proof => request(base + `removal-receipts/${proof.operation_id}/`),
                checkLabel: t.remove_check,
                checkingLabel: t.remove_checking,
                checkFailed: t.remove_check_uncertain,
                validReceipt: (receipt, proof) => validRemovalReceipt(receipt, proof.operation_id, proof.entry_id),
                done: receipt => savedRemoval(s, receipt, back),
            });
        }
        s.begin(() => edit());
    }
    function history(section, back, resume = null) {
        const s = open(b.history); if (!s) return;
        function page(before = null, through = null, previous = [], focus = null) {
            const query = new URLSearchParams();
            if (before !== null) query.set('before', before);
            if (through !== null) query.set('through', through);
            return read(s, { loading: b.loading_history, retry: t.history_retry, failed: t.history_failed,
                load: () => request(`/sis/sections/${section.id}/waitlist/bypass/history/${query.size ? `?${query}` : ''}`),
                valid: data => {
                    if (!data || data.section_id !== section.id || data.before !== before
                        || !text(data.section_code) || !integer(data.through) || through !== null && data.through !== through
                        || !Array.isArray(data.items) || data.items.length > 20
                        || new Set(data.items.map(item => item?.operation_id)).size !== data.items.length) return false;
                    if (focus && !data.items.some(item => item?.operation_id === focus
                        && item.student_id === resume.student && item.enrollment_id === resume.enrollment
                        && item.entry_id === resume.entry && item.accepted_position === resume.position)) return false;
                    let position = before ?? data.through + 1;
                    for (const item of data.items) {
                        if (!item || !['operation_id', 'entry_id', 'student_id', 'actor_id', 'enrollment_id'].every(key => id(item[key]))
                            || !['current_name', 'current_institutional_id', 'reason', 'effective_at'].every(key => text(item[key]))
                            || !Number.isFinite(Date.parse(item.effective_at)) || !integer(item.earlier_requests, 99) || item.earlier_requests < 1
                            || !integer(item.accepted_position) || item.accepted_position < 1 || item.accepted_position >= position
                            || item.accepted_position > data.through) return false;
                        position = item.accepted_position;
                    }
                    return data.next_before === null || data.items.length > 0 && data.next_before === position && !previous.includes(position);
                },
                controls: turn => [button(s, turn, t.back_queue, () => handoff(s, back))],
                focus: () => {
                    if (focus) s.root.querySelector(`[data-bypass-operation="${focus}"]`)?.focus({ preventScroll: true });
                },
                present: (data, turn) => {
                    const cards = data.items.map(item => {
                        const details = node('dl', { class: 'row mb-0' });
                        for (const [label, value] of [[b.recorded_at, item.effective_at], [b.earlier, String(item.earlier_requests)],
                            [b.reason, item.reason], [b.actor, item.actor_name || b.actor_unknown], [b.enrollment, item.enrollment_id]])
                            details.append(node('dt', { class: 'col-sm-4' }, label), node('dd', { class: 'col-sm-8 text-break' }, value));
                        const card = node('article', { class: 'record-section', 'aria-label': item.current_name,
                            'data-bypass-operation': item.operation_id, tabindex: '-1' },
                            node('h3', { class: 'h6 text-break' }, item.current_name),
                            paragraph(item.current_institutional_id), details);
                        const selected = { before, through: data.through, previous, focus: item.operation_id,
                            student: item.student_id, enrollment: item.enrollment_id, entry: item.entry_id,
                            position: item.accepted_position };
                        const returnHere = () => history(section, back, selected);
                        if (ui.can?.('sis:student:read'))
                            card.append(privacyButton(s, turn, item.student_id, t.back_history, returnHere));
                        card.append(button(s, turn, b.enrollment_history, () => handoff(s, () =>
                            ui.openHistory(selected.student, selected.enrollment, returnHere, { backLabel: t.back_history }))));
                        return card;
                    });
                    const controls = node('div', { class: 'd-flex flex-wrap gap-2 my-3' });
                    if (previous.length) controls.append(button(s, turn, b.newer, () => page(previous.at(-1), data.through, previous.slice(0, -1))));
                    if (data.next_before !== null && previous.length < 49) controls.append(button(s, turn, b.older, () => page(data.next_before, data.through, [...previous, before])));
                    controls.append(button(s, turn, b.refresh_history, () => page()));
                    return [node('h3', { class: 'text-break' }, data.section_code), paragraph(b.history_help), ...cards,
                        ...cards.length ? [] : [paragraph(b.empty_history)],
                        ...data.next_before !== null && previous.length >= 49 ? [paragraph(t.page_limit)] : [], controls];
                },
            });
        }
        s.begin(() => resume ? page(resume.before, resume.through, resume.previous, resume.focus) : page());
    }
    return { staff, policy };
};
