/* Requests to correct one submitted answer. Private wording and answers stay in this page's memory only. */
(() => {
    'use strict';
    const config = document.getElementById('application-answer-correction-labels');
    const t = config ? JSON.parse(config.textContent) : {};
    const definite = [400, 409, 410, 422];
    let sequence = 0;
    window.createApplicationAnswerCorrections = ({ node, request, task, notify = () => {} }) => ({
        mount(container, applicationId, { staff = false, initiallyOpen = false, announce = '', onChanged = async () => {} } = {}) {
            const base = `${staff ? '/sis' : '/portal/api'}/applications/${applicationId}/answer-corrections/`;
            const region = `answer-corrections-${++sequence}`;
            const status = node('p', { role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true', class: 'form-text', tabindex: '-1' });
            const body = node('div', { id: region, hidden: true });
            let busy = false, denied = false, generation = 0, finished = false, after = '', packet = null;
            // Load on request so opening the answers does not read (or audit) the correction requests.
            const toggle = node('button', { type: 'button', class: 'btn btn-outline-secondary mw-100 text-wrap',
                'aria-expanded': 'false', 'aria-controls': region }, t.title);
            toggle.addEventListener('click', () => {
                if (busy || denied) return;
                const open = toggle.getAttribute('aria-expanded') !== 'true';
                toggle.setAttribute('aria-expanded', String(open)); body.hidden = !open;
                if (open) task(() => load(finished ? '?finished=1' : ''));
                else { generation++; packet = null; body.replaceChildren(); say(''); }
            });
            container.append(toggle, status, body);
            const live = () => !denied && container.isConnected;
            const say = (text, focus = false) => { status.textContent = text; if (focus) status.focus(); };
            const format = value => value === null || value === undefined || value === ''
                ? t.no_answer : typeof value === 'boolean' ? (value ? t.yes : t.no) : String(value);
            const button = (label, run, style = 'btn-outline-secondary', type = 'button') => {
                const control = node('button', { type, class: `btn ${style} mw-100 text-wrap` }, label);
                if (type === 'button') control.addEventListener('click', () => { if (!busy && live()) task(run); });
                return control;
            };
            function lock(state) {
                busy = state;
                body.querySelectorAll('button, input, select, textarea').forEach(control => { control.disabled = state; });
            }
            function deny() {
                denied = true; generation++; packet = null; body.replaceChildren(); toggle.disabled = true; say(t.denied, true);
            }
            async function load(query = '') {
                if (!live()) return;
                const ticket = ++generation; lock(true); say(t.loading);
                try {
                    const data = await request(base + query);
                    if (ticket !== generation || !live()) return;
                    if (data.application_id !== applicationId) { deny(); return; }
                    packet = data; render(); say('');
                } catch (error) {
                    if (ticket !== generation || !live()) return;
                    if ([401, 403, 404].includes(error.status)) { deny(); return; }
                    body.replaceChildren(button(t.retry_load, () => load(query)));
                    say(t.load_failed, true);
                } finally { if (ticket === generation && live()) lock(false); }
            }
            const question = key => (packet.questions || []).find(item => item.key === key);
            const labelFor = key => question(key)?.label ?? key;
            function answerInput(field, value) {
                const definition = { ...field, show_when: null };
                const instance = window.createApplicationForm({ fields: [definition] });
                instance.fill({ [field.key]: value });
                instance.form.setAttribute('aria-label', t.proposed_label);
                return { element: instance.form, valid: () => instance.reportValidity(),
                    value: () => { const answers = instance.answers(); return Object.hasOwn(answers, field.key) ? answers[field.key] : null; },
                    errors: fields => instance.showErrors((fields || []).map(item => ({ ...item, field: field.key }))) };
            }
            function reasonField(label) {
                const id = `${region}-reason-${++sequence}`;
                const input = node('textarea', { id, class: 'form-control', rows: 3, maxlength: 1000, required: true });
                return { input, element: node('div', { class: 'mb-3' }, node('label', { class: 'form-label', for: id }, label), input) };
            }
            /** Sends one captured action; an uncertain failure keeps it for an exact retry. */
            async function send(path, payload, done, area) {
                lock(true); say(t.saving);
                try {
                    const result = await request(base + path, 'POST', payload);
                    if (!live()) return;
                    if (result.application_id !== applicationId || result.id !== payload.request_id) { deny(); return; }
                    notify(t[done]);
                    // An approval changes the recorded answers, so the answer view reloads and reopens this list.
                    if (path === 'approve/') { await onChanged(t[done]); return null; }
                    await load(finished ? '?finished=1' : '');
                    if (live()) say(t[done], true);
                } catch (error) {
                    if (!live()) return;
                    if ([401, 403, 404].includes(error.status)) { deny(); return; }
                    lock(false);
                    if (definite.includes(error.status)) {
                        area.querySelectorAll('[data-retry]').forEach(item => item.remove());
                        say(error.fields?.length ? error.fields.map(item => item.message).join(' ') : `${error.message} ${t.refused}`, true);
                        return error;
                    }
                    area.querySelectorAll('[data-retry]').forEach(item => item.remove());
                    const again = button(t.try_again, () => send(path, payload, done, area), 'btn-primary');
                    again.dataset.retry = '1'; area.append(again);
                    say(t.uncertain, true);
                } finally { if (live() && busy) lock(false); }
                return null;
            }
            function composer() {
                // A group, not a form: the answer input below is itself an application form element.
                const form = node('div', { class: 'border rounded p-3 mb-3', role: 'group', 'aria-label': t.send });
                const selectId = `${region}-question`;
                const select = node('select', { id: selectId, class: 'form-select mb-2', required: true },
                    node('option', { value: '' }, t.choose),
                    (packet.questions || []).map(item => node('option', { value: item.key, disabled: packet.open_fields.includes(item.key) },
                        packet.open_fields.includes(item.key) ? t.open_request.replace('{label}', item.label) : item.label)));
                const recorded = node('p', { class: 'form-text private-text text-break', hidden: true });
                const slot = node('div', { class: 'mb-2' });
                const reason = reasonField(t.reason);
                let input = null;
                const submit = node('button', { type: 'button', class: 'btn btn-primary' }, t.send);
                select.addEventListener('change', () => {
                    const field = question(select.value);
                    slot.replaceChildren(); input = null; recorded.hidden = !field;
                    if (!field) return;
                    const value = packet.answers[field.key] ?? null;
                    recorded.textContent = `${t.recorded}: ${format(value)}`;
                    input = answerInput(field, value);
                    slot.append(input.element);
                    if (!field.required) slot.append(node('p', { class: 'form-text' }, t.proposed_help));
                });
                form.append(node('label', { class: 'form-label', for: selectId }, t.question), select, recorded, slot, reason.element, submit);
                submit.addEventListener('click', () => {
                    if (busy || !live()) return;
                    if (!select.value) { select.focus(); select.reportValidity(); return; }
                    if (!input?.valid()) return;
                    if (!reason.input.value.trim()) { reason.input.focus(); reason.input.reportValidity(); return; }
                    const payload = { request_id: packet.new_id, field: select.value, value: input.value(),
                        reason: reason.input.value, application_revision: packet.application_revision };
                    task(async () => {
                        const error = await send('request/', payload, 'sent', form);
                        if (error?.fields?.length) input?.errors(error.fields.filter(item => item.field === 'value'));
                    });
                });
                return form;
            }
            function decision(item, action, area) {
                area.replaceChildren();
                const form = node('div', { class: 'border rounded p-3 mt-2', role: 'group',
                    'aria-label': action === 'approve' ? t.approve : action === 'decline' ? t.decline : t.cancel });
                const field = question(item.field);
                const input = action === 'approve' && field ? answerInput(field, item.proposed) : null;
                const reason = reasonField(action === 'approve' ? t.approve_reason : action === 'decline' ? t.decline_reason : t.cancel_reason);
                const confirm = node('button', { type: 'button', class: 'btn btn-primary' },
                    action === 'approve' ? t.confirm_approve : action === 'decline' ? t.confirm_decline : t.confirm_cancel);
                const back = button(t.keep, () => { area.replaceChildren(); });
                if (input) form.append(node('p', { class: 'form-label mb-1' }, t.proposed_label), input.element);
                form.append(reason.element, node('div', { class: 'd-flex flex-wrap gap-2' }, confirm, back));
                confirm.addEventListener('click', () => {
                    if (busy || !live()) return;
                    if (input && !input.valid()) return;
                    if (!reason.input.value.trim()) { reason.input.focus(); reason.input.reportValidity(); return; }
                    const payload = { request_id: item.id, version: item.version, application_revision: packet.application_revision,
                        reason: reason.input.value, ...(action === 'approve' ? { value: input ? input.value() : item.proposed, operation_id: packet.new_id } : {}) };
                    const path = { approve: 'approve/', decline: 'decline/', cancel: 'cancel/' }[action];
                    const done = { approve: 'approved', decline: 'declined', cancel: 'cancelled' }[action];
                    task(async () => {
                        const error = await send(path, payload, done, form);
                        if (error?.fields?.length && input) input.errors(error.fields.filter(entry => entry.field === 'value'));
                    });
                });
                area.append(form);
                (input ? form.querySelector('input, select, textarea') : reason.input)?.focus();
            }
            function card(item) {
                const rows = [[t.recorded, item.original], [t.requested, item.proposed]];
                if (staff && item.status === 'requested') rows.splice(1, 0, [t.current, packet.answers[item.field] ?? null]);
                if (item.status === 'approved') rows.push([t.final, item.final_value]);
                const list = node('dl', { class: 'mb-2' }, ...rows.flatMap(([label, value]) => [node('dt', {}, label),
                    node('dd', { class: 'private-text text-break', style: 'white-space: pre-wrap' }, format(value))]));
                const article = node('article', { class: 'border rounded p-3 mb-2', tabindex: '-1', 'data-request-id': item.id },
                    node('h4', { class: 'h6' }, labelFor(item.field)),
                    node('p', { class: 'mb-2' }, node('span', { class: 'badge text-bg-secondary' }, t[`status_${item.status}`])),
                    list,
                    node('p', { class: 'mb-1 fw-semibold' }, t.applicant_reason),
                    node('p', { class: 'private-text text-break', style: 'white-space: pre-wrap' }, item.reason));
                if (item.reply) article.append(node('p', { class: 'mb-1 fw-semibold' }, t.reply),
                    node('p', { class: 'private-text text-break', style: 'white-space: pre-wrap' }, item.reply));
                if (item.status === 'requested' && item.application_changed) article.append(node('p', { class: 'form-text' }, t.changed_since));
                if (item.owner_changed) article.append(node('p', { class: 'form-text' }, t.owner_changed));
                if (item.status === 'requested') {
                    const area = node('div');
                    const actions = node('div', { class: 'd-flex flex-wrap gap-2' });
                    if (!staff) actions.append(button(t.cancel, () => decision(item, 'cancel', area)));
                    if (staff && packet.can_decide) actions.append(button(t.approve, () => decision(item, 'approve', area), 'btn-outline-primary'));
                    if (staff) actions.append(button(t.decline, () => decision(item, 'decline', area)));
                    article.append(actions, area);
                }
                return article;
            }
            /** The office flag opened when answers were corrected after a recorded decision (staff only). */
            function decisionReview(review) {
                const section = node('section', { class: 'alert alert-warning mt-2', 'aria-labelledby': `${region}-review` },
                    node('h4', { class: 'h6', id: `${region}-review` }, t.review_title),
                    node('p', {}, t.review_intro),
                    node('dl', { class: 'mb-2' },
                        node('dt', {}, t.review_decision), node('dd', {}, t[`outcome_${review.decision_status}`] ?? review.decision_status),
                        node('dt', {}, t.review_decided_at), node('dd', {}, format(review.decision_at))));
                review.items.forEach(item => section.append(node('article', { class: 'border rounded p-2 mb-2 bg-body' },
                    node('h5', { class: 'h6' }, item.label),
                    node('dl', { class: 'mb-0' }, ...[[t.review_at_decision, item.at_decision], [t.review_corrected, item.corrected],
                        [t.review_corrected_at, item.corrected_at]].flatMap(([label, value]) => [node('dt', {}, label),
                        node('dd', { class: 'private-text text-break', style: 'white-space: pre-wrap' }, format(value))])))));
                const area = node('div');
                if (packet.can_keep_decision) {
                    section.append(button(t.review_keep, () => {
                        area.replaceChildren();
                        const form = node('div', { class: 'border rounded p-3 mt-2 bg-body', role: 'group', 'aria-label': t.review_keep });
                        const reason = reasonField(t.review_keep_reason);
                        reason.input.maxLength = 2000;
                        const confirm = node('button', { type: 'button', class: 'btn btn-primary' }, t.review_confirm_keep);
                        form.append(reason.element, node('div', { class: 'd-flex flex-wrap gap-2' }, confirm, button(t.keep, () => area.replaceChildren())));
                        confirm.addEventListener('click', () => {
                            if (busy || !live()) return;
                            if (!reason.input.value.trim()) { reason.input.focus(); reason.input.reportValidity(); return; }
                            task(() => keepDecision({ review_id: review.id, version: review.version, reason: reason.input.value }, form));
                        });
                        area.append(form); reason.input.focus();
                    }, 'btn-outline-primary'), area);
                } else section.append(node('p', { class: 'form-text mb-0' }, t.review_read_only));
                return section;
            }
            /** One captured keep action; an uncertain failure offers an exact retry. */
            async function keepDecision(payload, area) {
                lock(true); say(t.saving);
                try {
                    const result = await request(`${base}decision-review/keep/`, 'POST', payload);
                    if (!live()) return;
                    if (result.application_id !== applicationId || result.id !== payload.review_id) { deny(); return; }
                    notify(t.review_kept);
                    await load(finished ? '?finished=1' : '');
                    if (live()) say(t.review_kept, true);
                } catch (error) {
                    if (!live()) return;
                    if ([401, 403, 404].includes(error.status)) { deny(); return; }
                    lock(false);
                    area.querySelectorAll('[data-retry]').forEach(item => item.remove());
                    if (definite.includes(error.status)) {
                        say(error.fields?.length ? error.fields.map(item => item.message).join(' ') : `${error.message} ${t.refused}`, true);
                        return;
                    }
                    const again = button(t.try_again, () => keepDecision(payload, area), 'btn-primary');
                    again.dataset.retry = '1'; area.append(again);
                    say(t.uncertain, true);
                } finally { if (live() && busy) lock(false); }
            }
            function render() {
                body.replaceChildren(node('p', { class: 'form-text mt-2' }, staff ? t.intro_staff : t.intro_owner));
                if (staff && packet.decision_review) body.append(decisionReview(packet.decision_review));
                if (!staff && !finished) {
                    if (packet.can_request) body.append(composer());
                    else if (packet.unavailable) body.append(node('p', { class: 'alert alert-info' }, t[`unavailable_${packet.unavailable}`] ?? t.unavailable_limit));
                }
                if (staff && !finished && packet.items.length) {
                    if (packet.unavailable) body.append(node('p', { class: 'form-text' }, t.staff_closed));
                    else if (!packet.can_decide) body.append(node('p', { class: 'form-text' }, t.staff_read_only));
                }
                const views = node('div', { class: 'd-flex flex-wrap gap-2 mb-2' },
                    button(finished ? t.show_open : t.show_closed, () => { finished = !finished; after = ''; return load(finished ? '?finished=1' : ''); }),
                    button(t.refresh, () => { after = ''; return load(finished ? '?finished=1' : ''); }));
                body.append(views);
                if (!packet.items.length) body.append(node('p', { class: 'form-text' }, finished ? t.none_closed : t.none_open));
                packet.items.forEach(item => body.append(card(item)));
                if (packet.next_after) body.append(button(t.more, () => {
                    after = packet.next_after;
                    return load(`?${finished ? 'finished=1&' : ''}after=${encodeURIComponent(after)}`);
                }));
            }
            if (initiallyOpen) {
                toggle.setAttribute('aria-expanded', 'true'); body.hidden = false;
                task(async () => { await load(); if (live() && announce) say(announce, true); });
            }
            /** Opens the closed requests and moves focus to one replied request (or the status when it is not listed). */
            async function openReply(id) {
                if (busy || !live()) return;
                toggle.setAttribute('aria-expanded', 'true'); body.hidden = false;
                finished = true; after = '';
                await load('?finished=1');
                if (!live()) return;
                const target = [...body.querySelectorAll('article[data-request-id]')].find(item => item.dataset.requestId === id);
                if (target) target.focus();
                else say(t.reply_not_listed, true);
            }
            return { refresh: () => load(finished ? '?finished=1' : ''), openReply };
        },
    });
})();
