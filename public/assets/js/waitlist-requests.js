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
    const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/.test(value)
        && Number.isFinite(Date.parse(value));
    const zone = value => { try { return typeof value === 'string' && value.length <= 64
        && new Intl.DateTimeFormat(undefined, { timeZone: value }).resolvedOptions().timeZone.length > 0; } catch { return false; } };
    const validOffer = offer => offer === undefined || offer && date(offer.expires_at) && typeof offer.open === 'boolean'
        && zone(offer.timezone) && Object.keys(offer).length === 3;
    const validEntry = item => item && id(item.entry_id) && id(item.section_id) && text(item.course_code) && text(item.section_code)
        && ['active', 'cancelled', 'removed', 'registered', 'expired'].includes(item.status) && credits(item.credits_milli)
        && date(item.requested_at) && validOffer(item.offer) && (item.offer === undefined || item.status === 'active')
        && (item.status === 'active' ? integer(item.rank) && item.rank >= 1 && item.rank <= 100 : item.rank === null);
    const formatter = new Intl.DateTimeFormat(undefined, {
        year:'numeric', month:'short', day:'numeric', hour:'numeric', minute:'2-digit', timeZoneName:'short',
    });
    const time = value => node('time', {datetime:value}, formatter.format(new Date(value)));
    // Instants are shown in the institution's time zone as recorded by the server, with the student's own time
    // added when their device is set to another zone (campus-time.js).
    const clock = window.campusTime;
    const yours = (at, timezone) => {
        const local = clock.yourTime(at, timezone, t.your_time);
        return local === null ? [] : [node('span', { class: 'waitlist-local-time' }, ` ${local}`)];
    };
    const instant = (at, timezone) => [node('time', { datetime: at }, clock.instant(at, timezone)), ...yours(at, timezone)];
    // An offer that ends at midnight there ends the previous day, said with the zone named.
    const deadline = offer => {
        const ended = clock.endOfDay(offer.expires_at, offer.timezone, t.midnight_of);
        return ended === null ? [t.offer_deadline + ' ', ...instant(offer.expires_at, offer.timezone)]
            : [t.offer_deadline_end + ' ', node('time', { datetime: offer.expires_at }, ended),
                ...yours(offer.expires_at, offer.timezone)];
    };
    const drawDate = lottery => instant(lottery.draw_at, lottery.timezone);
    const lotteryPending = context => context.lottery !== undefined && !context.lottery.drawn && context.waiting_count > 0;
    const priorityFacts = context => [
        ...(context.priority_group ? [node('p', {}, t.priority_group.replace('{label}',
            context.priority_group.label ?? t.everyone_else))] : []),
        ...(context.lottery === undefined ? [] : [node('p', {}, ...(context.lottery.drawn ? [t.lottery_drawn]
            : [t.lottery_pending + ' ', ...drawDate(context.lottery)]))]),
    ];
    const offerFacts = offer => offer === undefined ? [] : offer.open
        ? [node('p', { class: 'fw-semibold' }, t.offer_open), node('p', {}, ...deadline(offer))]
        : [node('p', { class: 'fw-semibold' }, t.offer_lapsed)];
    const validRequest = (result, student, entry) => validEntry(result) && result.student_id === student
        && result.entry_id === entry && date(result.status_at) && Date.parse(result.status_at) >= Date.parse(result.requested_at)
        && (result.status === 'registered'
            ? id(result.enrollment_id) && result.enrollment_id === result.enrollment_id.toUpperCase()
            : !Object.hasOwn(result, 'enrollment_id'));
    const outcomeFacts = result => [
        node('p', { class: 'text-break fw-semibold' }, `${result.course_code} · ${result.section_code}`),
        node('p', {}, t.current_labels),
        node('p', {}, result.status === 'active' ? t.waiting.replace('{rank}', result.rank) : t[result.status]),
        ...offerFacts(result.offer),
        node('dl', { class: 'detail-list' }, node('dt', {}, t.requested_at), node('dd', {}, time(result.requested_at)),
            ...(result.status === 'active' ? [] : [node('dt', {}, t.status_at), node('dd', {}, time(result.status_at))])),
        ...(result.credits_milli == null ? [] : [node('p', {}, `${creditLabel}: ${result.credits_milli / 1000}`)]),
        ...(result.status === 'registered' ? [node('p', {}, t.historical_completion)] : []),
        ...(result.status === 'removed' ? [node('p', {}, t.outcome_removed)] : []),
    ];
    // Students see only their own group's label; other groups' facts are never shown.
    const validRanked = policy => Array.isArray(policy.priority_groups) && policy.priority_groups.length <= 5
        && policy.priority_groups.every(group => group && typeof group.label === 'string' && group.label.length <= 80)
        && (policy.within === 'fifo' ? policy.lottery_draw_at === undefined
            : policy.within === 'lottery' && date(policy.lottery_draw_at));
    const validPolicy = policy => policy && typeof policy.enabled === 'boolean' && integer(policy.maximum_active)
        && policy.maximum_active >= 1 && policy.maximum_active <= 100
        && (policy.ordering === 'accepted_fifo' ? policy.priority_groups === undefined && policy.within === undefined
            : policy.ordering === 'ranked' && validRanked(policy))
        && (policy.allocation === 'oldest_may_register' ? policy.offer_hours === undefined && policy.offer_window === undefined
            : policy.allocation === 'timed_offer' && (policy.offer_window === 'term' ? policy.offer_hours === undefined
                : policy.offer_window === undefined && integer(policy.offer_hours) && policy.offer_hours >= 1 && policy.offer_hours <= 336));
    const validContext = (data, section, student) => data && data.student_id === student && data.section_id === section
        && text(data.section_code) && text(data.course_code)
        && validPolicy(data.policy) && integer(data.waiting_count) && data.waiting_count <= 100 && integer(data.seats_remaining)
        && ['open', 'inactive', 'staff_only', 'window_closed', 'unverified'].includes(data.section_access)
        && ['open', 'inactive', 'enrolled', 'prior_enrollment', 'unverified'].includes(data.student_access)
        && (data.request_history_limit_reached === undefined || data.request_history_limit_reached === true)
        && (data.entry_id === null || id(data.entry_id)) && (data.entry_id === null ? data.rank === null : integer(data.rank) && data.rank >= 1 && data.rank <= data.waiting_count)
        && validOffer(data.offer) && (data.offer === undefined || data.entry_id !== null)
        && (data.seats_held === undefined || integer(data.seats_held) && data.seats_held >= 1 && data.seats_held <= 100)
        && typeof data.next_in_line === 'boolean'
        && (data.priority_group === undefined ? data.policy.ordering !== 'ranked' || data.entry_id === null
            : data.policy.ordering === 'ranked' && data.entry_id !== null && integer(data.priority_group.rank)
                && data.priority_group.rank >= 1 && data.priority_group.of === data.policy.priority_groups.length + 1
                && data.priority_group.rank <= data.priority_group.of
                && data.priority_group.label === (data.policy.priority_groups[data.priority_group.rank - 1]?.label ?? null))
        && (data.lottery === undefined ? data.policy.lottery_draw_at === undefined
            : data.lottery.draw_at === data.policy.lottery_draw_at && typeof data.lottery.drawn === 'boolean' && zone(data.lottery.timezone))
        && credits(data.credits_milli) && (data.student_selectable_credits === undefined || typeof data.student_selectable_credits === 'boolean')
        && (!data.student_selectable_credits || data.credit_policy && ['minimum_milli', 'maximum_milli', 'increment_milli'].every(key => integer(data.credit_policy[key]))
            && data.credit_policy.increment_milli > 0 && data.credit_policy.maximum_milli <= 999999 && data.credit_policy.minimum_milli <= data.credit_policy.maximum_milli);
    let session = null;
    function start(student, back, title, locate = null, backLabel = t.back) {
        if (!id(student) || session && !session.beforeLeave()) return null;
        session?.dispose();
        const parent = ui.context?.() || (() => true);
        let draft = null, draftSection = null;
        const s = window.createRegistrationChangeSession({ ...ui, isCurrent: parent,
            open: label => ui.open(label, student),
            clear: () => { draft = draftSection = null; },
            labels: { pending: t.pending, refresh: t.refresh, loading: t.loading_review, fresh: t.stale,
                read_failed: t.review_failed, return: t.current, saved: t.saved, return_failed: t.return_failed },
        }, title);
        s.root.classList.add('waitlist-requests'); session = s;
        const message = value => node('p', { class: 'text-break' }, value);
        const explanation = () => message(t.explanation);
        function leave() { if (s.beforeLeave()) { s.dispose(); ui.close?.(); return back?.(); } }
        function showSavedChange(receipt, section, returnTo, owner = true, focusRequest = false, returnLabel = null) {
            if (!s.live()) return;
            const turn = s.next();
            const heading = node('h3', { class: 'h5', tabindex: '-1' }, t.saved);
            const comparison = node('div');
            const compare = owner ? s.button(t.compare_saved_request, async () => {
                if (!s.current(turn)) return;
                comparison.replaceChildren();
                s.announce(t.request_loading);
                try {
                    const data = await request(`/portal/api/waitlists/${student}/requests/${receipt.entry_id}/`);
                    if (!s.current(turn)) return;
                    if (!matchesReceiptRequest(data, receipt, section)) return s.deny();
                    comparison.append(node('section', { 'aria-label': t.current_request_status, class: 'mb-3' },
                        node('h4', { class: 'h6' }, t.current_request_status), ...outcomeFacts(data)));
                    s.announce(t.current_request_verified);
                    s.status.focus();
                } catch (error) {
                    if (!s.current(turn)) return;
                    if ([401, 403, 404].includes(error.status)) return s.deny();
                    s.announce(t.current_request_failed, true);
                }
            }) : null;
            const exact = owner ? s.button(t.view_request_from_change, () => {
                if (s.current(turn)) showRequest({ entry_id: receipt.entry_id, section_id: section, receipt },
                    null, false, () => showSavedChange(receipt, section, returnTo, owner, true, returnLabel));
            }) : null;
            s.root.replaceChildren(heading, message(t[receipt.action]), message(t.original),
                node('p', {}, t.reference, node('code', {}, receipt.operation_id)), s.status,
                ...(exact ? [compare, comparison, exact] : []),
                s.button(t.current, () => showPlace(section, returnTo, owner), true),
                s.button(returnLabel || (returnTo === leave ? backLabel : t.revise), returnTo));
            s.announce('');
            (focusRequest && exact ? exact : heading).focus();
        }
        const matchesReceiptRequest = (result, receipt, section) => validRequest(result, student, receipt.entry_id)
            && result.section_id === section && (receipt.action !== 'cancelled' || result.status === 'cancelled');
        const receiptPath = (operation, owner) => owner
            ? `/portal/api/waitlists/${student}/receipts/${operation}/`
            : `/sis/students/${student}/waitlist/receipts/${operation}/`;
        function findSavedChange(owner, draftReference = '') {
            if (!s.live()) return;
            const turn = s.next();
            const field = node('input', { id: 'waitlist-change-reference', class: 'form-control',
                maxlength: 26, required: true, autocomplete: 'off', spellcheck: 'false' });
            field.value = draftReference;
            const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, t.check_saved_change);
            const form = node('form', { class: 'my-2' },
                node('label', { for: field.id, class: 'form-label' }, t.change_reference), field, submit);
            s.root.replaceChildren(s.status, ...(owner ? [] : [message(t.staff_lookup_help)]),
                form, s.button(backLabel, leave));
            s.announce('');
            field.focus();
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (!s.current(turn) || submit.disabled) return;
                const operation = field.value.trim().toUpperCase();
                if (!id(operation)) { s.announce(t.invalid_change_reference, true); return; }
                field.value = operation;
                submit.disabled = field.disabled = true;
                s.announce(t.checking_saved_change);
                try {
                    const receipt = await request(receiptPath(operation, owner));
                    if (!s.current(turn)) return;
                    if (receipt?.status !== 'recorded' || receipt.operation_id !== operation || receipt.student_id !== student
                        || !id(receipt.entry_id) || !id(receipt.section_id)
                        || !['requested', 'cancelled'].includes(receipt.action) || !integer(receipt.accepted_position)) {
                        s.deny(); return;
                    }
                    showSavedChange(receipt, receipt.section_id, () => findSavedChange(owner, operation), owner, false, t.back_to_saved_lookup);
                } catch (error) {
                    if (!s.current(turn)) return;
                    if ([401, 403].includes(error.status)) s.deny();
                    else s.announce(error.status === 404 ? t.missing_saved_change : t.saved_change_read_failed, true);
                } finally { submit.disabled = field.disabled = false; }
            });
        }
        function validPage(data, source) {
            return data?.student_id === student && data.after === source.after && Array.isArray(data.items) && data.items.length <= 10
                && data.items.every((item, index) => validEntry(item)
                    && (index > 0 ? item.entry_id < data.items[index - 1].entry_id
                        : source.after === null || item.entry_id < source.after))
                && (data.next_after === null || data.items.length === 10 && data.next_after === data.items.at(-1).entry_id);
        }
        function history(source = { after: null, previous: [] }, focus = null) {
            if (!s.live() || !s.beforeLeave()) return;
            if (source.previous.length >= 50) { s.announce(t.page_limit, true); return; }
            const turn = s.next(), frozen = { after: source.after, previous: [...source.previous] };
            const list = node('div'), paging = node('div', { class: 'd-flex flex-wrap gap-2 my-3' });
            const retry = s.button(t.retry_read, read), refresh = s.button(t.refresh_requests, () => history(frozen));
            const newest = s.button(t.first, () => history());
            const exact = s.button(t.open_saved_request, () => {
                if (s.current(turn) && locate) showRequest({ entry_id: locate, savedOutcome: true }, frozen);
            });
            exact.hidden = true;
            let reading = false;
            retry.hidden = true;
            s.root.replaceChildren(explanation(), s.status, retry, exact, list, paging, refresh,
                ...(frozen.after === null ? [] : [newest]), s.button(t.back, leave));
            async function read() {
                if (!s.current(turn) || reading) return;
                reading = true; retry.hidden = exact.hidden = true; refresh.disabled = true; s.announce(t.loading);
                try {
                    const data = await request(`/portal/api/waitlists/${student}/${frozen.after ? '?after=' + encodeURIComponent(frozen.after) : ''}`);
                    if (!s.current(turn)) return;
                    if (!validPage(data, frozen)) { s.deny(); return; }
                    list.replaceChildren(...data.items.map(item => {
                        const prefix = `waitlist-request-${item.entry_id}`;
                        const heading = node('h3', { id:prefix, class:'h5', tabindex:'-1' },
                            `${item.course_code} · ${item.section_code}`);
                        return node('section', { class:'border rounded p-3 mb-3', 'data-waitlist-entry':item.entry_id,
                            'aria-labelledby':`${prefix} ${prefix}-state ${prefix}-date` }, heading,
                            node('p',{id:`${prefix}-state`},item.status === 'active' ? t.waiting.replace('{rank}',item.rank) : t[item.status]),
                            node('p',{id:`${prefix}-date`},t.requested_at + ' · ',time(item.requested_at)),
                            ...offerFacts(item.offer),
                            ...(item.credits_milli == null ? [] : [message(`${creditLabel}: ${item.credits_milli / 1000}`)]),
                            s.button(t.view_request, () => {
                                if (s.current(turn)) showRequest(item, frozen);
                            }),
                            ...(item.status === 'active' ? [s.button(t.options, () => {
                                if (s.current(turn)) {
                                    showPlace(item.section_id, () => history(frozen, item.entry_id), true, undefined, item.entry_id);
                                }
                            })] : []));
                    }));
                    if (!data.items.length) list.append(message(t.empty));
                    paging.replaceChildren(
                        ...(frozen.previous.length ? [s.button(t.previous, () => history({ after: frozen.previous.at(-1), previous: frozen.previous.slice(0, -1) }))] : []),
                        ...(data.next_after ? [s.button(t.more, () => history({ after: data.next_after, previous: [...frozen.previous, frozen.after] }))] : []));
                    s.announce('');
                    const headingFor = entry => entry ? list.querySelector(`[data-waitlist-entry="${entry}"] h3`) : null;
                    const located = headingFor(locate);
                    exact.hidden = !locate || Boolean(located);
                    if (focus || locate) {
                        const heading = focus && focus !== locate ? headingFor(focus) : located;
                        if (heading) { if (!focus || focus === locate) locate = null; heading.focus(); }
                        else if (focus && focus !== locate) {
                            s.announce(t.request_missing); s.status.focus();
                        } else {
                            s.announce(data.next_after ? t.return_older : t.return_not_listed);
                            (focus && !exact.hidden ? exact : s.status).focus();
                        }
                    }
                } catch (error) {
                    if (!s.current(turn)) return;
                    if ([401, 403, 404].includes(error.status)) s.deny();
                    else { retry.hidden = false; s.announce(t.read_failed, true); }
                } finally { if (s.current(turn)) { reading = false; refresh.disabled = false; } }
            }
            void read();
        }
        function showRequest(item, position, returnFromEnrollment = false, returnToSaved = null) {
            if (!s.live() || !s.beforeLeave()) return;
            const turn = s.next();
            const back = () => {
                if (!s.current(turn)) return;
                if (returnToSaved) returnToSaved(); else history(position, item.entry_id);
            };
            const retry = s.button(t.retry_request, read);
            const returnButton = s.button(returnToSaved ? t.back_to_saved_change : t.back_requests, back);
            let reading = false;
            s.root.replaceChildren(s.status, retry, returnButton);
            async function read() {
                if (!s.current(turn) || reading) return;
                reading = true; retry.hidden = true; s.announce(t.request_loading);
                try {
                    const result = await request(`/portal/api/waitlists/${student}/requests/${item.entry_id}/`);
                    if (!s.current(turn)) return;
                    if (!validRequest(result, student, item.entry_id)
                        || (item.section_id && result.section_id !== item.section_id)
                        || (item.receipt && !matchesReceiptRequest(result, item.receipt, item.section_id))
                        || (item.savedOutcome && !['registered', 'removed', 'expired', 'cancelled'].includes(result.status))) {
                        s.deny(); return;
                    }
                    const verified = item.savedOutcome ? { ...item, section_id: result.section_id } : item;
                    const heading = node('h3', { class:'h5', tabindex:'-1' }, t.request_heading);
                    const enrollmentAction = result.status === 'registered' ? s.button(t.view_enrollment, () => {
                        if (!s.current(turn) || !s.beforeLeave()) return;
                        const enrollmentTurn = s.next();
                        const host = node('div');
                        s.root.replaceChildren(host, s.button(t.back_request, () => {
                            if (s.current(enrollmentTurn)) showRequest(verified, position, true, returnToSaved);
                        }));
                        void ui.enrollmentOutcome(host, { student_id: student, enrollment_id: result.enrollment_id },
                            { navigation: false, fromWaitlist: true, focus: true, active: () => s.current(enrollmentTurn) });
                    }) : null;
                    s.root.replaceChildren(heading, ...outcomeFacts(result), s.status,
                        ...(result.status === 'active' ? [s.button(t.options, () => {
                            if (s.current(turn)) {
                                showPlace(item.section_id, () => showRequest(item, position, false, returnToSaved), true, undefined, item.entry_id);
                            }
                        })] : []),
                        ...(enrollmentAction ? [enrollmentAction] : []),
                        s.button(t.refresh_request, () => { if (s.current(turn)) showRequest(verified, position, false, returnToSaved); }), returnButton);
                    s.announce(''); (returnFromEnrollment && enrollmentAction ? enrollmentAction : heading).focus();
                } catch (error) {
                    if (!s.current(turn)) return;
                    if ([401,403,404].includes(error.status)) s.deny();
                    else { retry.hidden = false; s.announce(t.request_failed,true); }
                } finally { if (s.current(turn)) reading = false; }
            }
            void read();
        }
        function showPlace(section, returnTo = leave, owner = true, retained = undefined, expectedEntry = null) {
            if (!s.live() || !s.beforeLeave()) return;
            const turn = s.next(), base = owner ? `/portal/api/waitlists/${student}/sections/${section}/` : `/sis/sections/${section}/waitlist/`;
            if (section !== draftSection) { draft = null; draftSection = section; }
            if (retained !== undefined) draft = retained;
            const retry = s.button(t.retry_options, read);
            let reading = false;
            const readContext = () => owner ? request(base) : request(base + 'context/', 'POST', { student_id: student });
            s.root.replaceChildren(s.status, retry, s.button(returnTo === leave ? backLabel : t.revise, returnTo));
            async function read() {
                if (!s.current(turn) || reading) return;
                reading = true; retry.hidden = true; s.announce(t.checking);
                try {
                    const context = await readContext();
                    if (!s.current(turn)) return;
                    if (!validContext(context, section, student)) { s.deny(); return; }
                    if (expectedEntry !== null && context.entry_id !== expectedEntry) {
                        s.root.replaceChildren(s.status, s.button(returnTo === leave ? backLabel : t.revise, returnTo));
                        s.announce(t.request_changed, true);
                        return;
                    }
                    const open = context.section_access === 'open' && context.student_access === 'open';
                    const canJoin = open && !context.entry_id && context.policy.enabled
                        && !context.request_history_limit_reached
                        && context.waiting_count < context.policy.maximum_active
                        && (context.waiting_count > 0 || context.seats_remaining === 0);
                    const credit = canJoin
                        ? window.createRegistrationCreditInput(ui, context, typeof draft === 'number' ? draft : null, () => {})
                        : null;
                    const input = credit?.card.querySelector('input');
                    if (input) {
                        if (typeof draft === 'string') input.value = draft;
                        input.addEventListener('input', () => { if (s.current(turn)) draft = input.value; });
                    }
                    const heading = node('h3', { class: 'h5', tabindex: '-1' }, `${context.course_code} · ${context.section_code}`);
                    const actions = node('div', { class: 'd-flex flex-wrap gap-2 my-3' });
                    const refresh = s.button(t.refresh_options, () => {
                        if (s.current(turn)) showPlace(section, returnTo, owner, undefined, expectedEntry);
                    });
                    const queueStatus = context.request_history_limit_reached && context.policy.enabled
                        ? t.history_capacity : (context.policy.enabled ? t.enabled : t.disabled);
                    const pending = lotteryPending(context);
                    s.root.replaceChildren(heading, explanation(), message(context.entry_id
                        ? (pending ? t.place_lottery : t.place).replace('{rank}', context.rank).replace('{count}', context.waiting_count)
                            .replace('{seats}', context.seats_remaining)
                        : queueStatus.replace('{count}', context.waiting_count)), ...priorityFacts(context), s.status,
                    ...(credit ? [credit.card] : []),
                    ...offerFacts(context.offer),
                    ...(context.entry_id && context.credits_milli != null ? [message(`${creditLabel}: ${context.credits_milli / 1000}`)] : []), actions, refresh, s.button(returnTo === leave ? backLabel : t.revise, returnTo));
                    const offered = context.offer?.open === true;
                    const held = context.seats_held ?? 0;
                    // An open offer holds one seat; other open seats follow accepted order among requests without one.
                    const priority = !pending && (offered || context.offer === undefined && context.next_in_line);
                    const unheld = context.seats_remaining > held;
                    if (context.entry_id) actions.append(s.button(offered ? t.decline_offer : t.withdraw,
                        () => review('cancelled', context.entry_id, null, offered)));
                    if (!offered && held > 0 && context.seats_remaining > 0 && !unheld) actions.append(message(t.seats_held));
                    if (context.student_access !== 'open') actions.append(message(t['student_' + context.student_access]));
                    if (context.section_access !== 'open') actions.append(message(t['section_' + context.section_access]));
                    else if (canJoin)
                        actions.append(s.button(t.join, () => review('requested', null, credit?.read() ?? null), true));
                    else if (open && !context.entry_id && context.policy.enabled && !context.request_history_limit_reached
                        && context.waiting_count >= context.policy.maximum_active) actions.append(message(t.full));
                    else if (open && pending && (context.entry_id || context.seats_remaining > 0)) actions.append(message(t.lottery_wait));
                    else if (open && (context.entry_id || context.seats_remaining > 0) && (offered || unheld || context.seats_remaining === 0))
                        actions.append(message(context.seats_remaining === 0 ? t.seat_waiting
                            : priority ? t.available : t.seat_earlier_priority));
                    if (open && ui.register && (offered || unheld && priority))
                        actions.append(s.button(offered ? t.accept_offer : t.register, () => { if (s.current(turn) && s.beforeLeave()) { s.dispose(); return ui.register(student, section, returnTo, context.entry_id, context.section_code); } }, true));
                    s.announce('');
                } catch (error) {
                    if (!s.current(turn)) return;
                    if ([401, 403, 404].includes(error.status)) s.deny();
                    else { retry.hidden = false; s.announce(t.options_failed, true); }
                } finally { if (s.current(turn)) reading = false; }
            }
            function review(action, entry, chosen, declining = false) {
                if (!s.current(turn)) return;
                if (chosen !== null) draft = chosen;
                return s.review({ label: t.confirm, returns: [[t.revise, () => showPlace(section, returnTo, owner, undefined, expectedEntry)]],
                    refresh: () => showPlace(section, returnTo, owner, undefined, expectedEntry),
                    read: async ({ current }) => {
                        const source = await readContext();
                        if (!current()) return null;
                        if (!validContext(source, section, student)) { s.deny(); return null; }
                        if (source.entry_id !== entry || action === 'requested'
                            && (source.section_access !== 'open' || source.student_access !== 'open'))
                            throw Object.assign(new Error(t.stale), { status: 409 });
                        return request(base + 'review/', 'POST', { student_id: student, action, entry_id: entry, credits_milli: chosen });
                    },
                    valid: data => data && id(data.operation_id) && id(data.entry_id) && data.action === action
                        && (entry === null || data.entry_id === entry) && /^[a-f0-9]{64}$/.test(data.revision)
                        && typeof data.review_token === 'string' && data.review_token.length > 0 && data.review_token.length <= 8192
                        && (data.credits_milli ?? null) === chosen,
                    command: data => ({ operation_id: data.operation_id, entry_id: data.entry_id, revision: data.revision,
                        action, review_token: data.review_token, student_id: student, credits_milli: chosen }),
                    present: data => [node('h3', { class: 'h5' }, action === 'requested' ? t.review_join
                        : declining ? t.review_decline : t.review_withdraw),
                        explanation(), message(action === 'requested' ? t.join_effect : declining ? t.decline_effect : t.withdraw_effect),
                        ...(chosen === null ? [] : [message(`${creditLabel}: ${chosen / 1000}`)]),
                        node('section', { 'aria-label': t.change_reference },
                            node('h3', { class: 'h6' }, t.change_reference), node('p', { class: 'text-break' }, node('code', {}, data.operation_id)),
                            message(t.change_reference_help))],
                    submit: command => request(base + 'confirm/', 'POST', command),
                    checkReceipt: async command => {
                        if (owner) return request(base + `receipts/${command.operation_id}/`);
                        const saved = await request(receiptPath(command.operation_id, false));
                        return saved?.student_id === student && saved.section_id === section ? saved : null;
                    },
                    checkLabel: t.check_saved_change,
                    checkingLabel: t.checking_saved_change,
                    checkFailed: t.saved_change_uncertain,
                    validReceipt: (data, command) => data && data.status === 'recorded' && data.operation_id === command.operation_id
                        && data.entry_id === command.entry_id && data.action === command.action && integer(data.accepted_position),
                    done: receipt => showSavedChange(receipt, section, returnTo, owner),
                });
            }
            void read();
        }
        return { s, history, showPlace, findSavedChange };
    }
    async function outcome(host, target) {
        const root = node('div'), status = node('p', { role: 'status', tabindex: '-1' });
        const current = () => ui.active() && root.isConnected && host.contains(root);
        const control = (message, run) => node('button', { type: 'button', class: 'btn campus-button-outline',
            onclick: () => void run(true) }, message);
        let busy = false, generation = 0;
        const registration = '/portal/student/registration/';
        host.replaceChildren(node('p', {}, node('a', { href: registration }, t.back)), root);
        async function load(focus = false, returnFromEnrollment = false) {
            if (!current() || busy) return;
            const turn = ++generation;
            busy = true; status.setAttribute('role', 'status'); status.textContent = t.request_loading;
            root.replaceChildren(status);
            if (focus) status.focus();
            const deny = () => { throw Object.assign(new Error(), { status: 403 }); };
            try {
                if (!id(target?.student_id) || !id(target?.entry_id)) deny();
                const result = await request(`/portal/api/waitlists/${target.student_id}/requests/${target.entry_id}/`);
                if (!current() || turn !== generation) return;
                if (!validRequest(result, target.student_id, target.entry_id)
                    || !['registered', 'removed', 'expired', 'cancelled'].includes(result.status)) deny();
                const facts = node('div', { tabindex: '-1' }, ...outcomeFacts(result));
                const enrollment = result.status === 'registered' ? node('a', {
                    href: `/portal/student/${result.student_id}/enrollments/${result.enrollment_id}/`,
                }, t.view_enrollment) : null;
                if (enrollment && ui.enrollmentOutcome) enrollment.addEventListener('click', event => {
                    if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey
                        || !current() || turn !== generation) return;
                    event.preventDefault();
                    const selection = ++generation, child = node('div');
                    root.replaceChildren(child, control(t.back_request, () => {
                        if (current() && selection === generation) return load(true, true);
                    }));
                    void ui.enrollmentOutcome(child, { student_id: result.student_id, enrollment_id: result.enrollment_id },
                        { navigation: false, fromWaitlist: true, focus: true, active: () => current() && selection === generation });
                });
                root.replaceChildren(facts, ...(enrollment ? [node('p', {}, enrollment)] : []), node('p', {}, node('a', {
                    href: `${registration}#waitlist-${result.student_id}-${result.entry_id}`,
                }, t.back_requests)), control(t.refresh_request, load));
                if (focus) (returnFromEnrollment && enrollment ? enrollment : facts).focus();
            } catch (error) {
                if (!current()) return;
                const denied = [401, 403, 404].includes(error.status);
                status.setAttribute('role', 'alert');
                status.textContent = denied ? t.outcome_unavailable : t.request_failed;
                if (!denied) root.append(control(t.retry_request, load));
                status.focus();
            } finally { busy = false; }
        }
        await load();
    }
    return {
        outcome,
        mine(student, back, locate = null) {
            if (locate !== null && !id(locate)) return;
            const work = start(student, back, t.title, locate); work?.s.begin(() => work.history());
        },
        recover(student, back, owner = true) {
            const work = start(student, back, owner ? t.find_saved_change : t.staff_find_change,
                null, owner ? t.back : t.staff_back);
            work?.s.begin(() => work.findSavedChange(owner));
        },
        place(student, section, back, owner = false, draft = null, expectedEntry = null, backLabel = t.back) {
            if (!id(section.id)) return;
            const work = start(student, back, t.options, null, backLabel);
            work?.s.begin(() => work.showPlace(section.id, undefined, owner, draft, expectedEntry));
        },
    };
};
