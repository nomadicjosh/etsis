'use strict';

/** Staff reviews of decided GPA standing after an academic correction: a work list, one review and its decision. */
window.createStandingCorrectionReviews = function ({ node, request, labels, active, bind, clear }) {
    const root = node('section', { 'aria-label': labels.title, class: 'text-break mb-3', 'data-standing-reviews': '' });
    const base = '/sis/standing/correction-reviews/';
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const live = () => root.isConnected && active();
    const fill = (text, values) => Object.entries(values).reduce((out, [key, value]) => out.replace(`{${key}}`, () => String(value)), text);
    const gpa = milli => milli === null || milli === undefined ? '—' : (milli / 1000).toFixed(3);
    const credits = milli => milli === null || milli === undefined ? '—' : (milli / 1000).toLocaleString(undefined, { maximumFractionDigits: 3 });
    const when = value => new Date(value).toLocaleString(undefined, { year: 'numeric', month: 'short', day: 'numeric',
        hour: 'numeric', minute: '2-digit', timeZoneName: 'long' });
    const label = standing => standing ? `${standing.title} (${standing.code})` : '—';
    let busy = false, status = 'open', counter = 0, current = '';

    const notice = (message, role = 'status') => node('p', { role, tabindex: '-1', class: 'mt-2' }, message);
    const heading = text => node('h3', { class: 'h5', tabindex: '-1' }, text);
    function show(...children) {
        root.replaceChildren(...children);
        root.querySelector('[tabindex="-1"]')?.focus();
    }
    function button(text, handler, variant = 'outline-primary', type = 'button', extra = {}) {
        return node('button', { type, class: `btn btn-${variant} me-2 mb-2`, ...extra, onclick(event) {
            if (type === 'submit') return;
            const control = event.currentTarget;
            if (live() && !busy && root.contains(control) && !control.disabled) handler(control);
        } }, text);
    }
    const messages = error => Array.isArray(error.fields) ? error.fields.map(field => field.message).filter(Boolean) : [];
    function failure(error, retry) {
        clear?.();
        show(notice(error.status === 409 ? labels.conflict : messages(error).join(' ') || labels.error, 'alert'),
            retry && ![401, 403, 404, 409].includes(error.status) ? button(labels.retry, retry) : '',
            button(labels.back, () => list(0)));
    }
    async function read(url, render, retry) {
        if (!live() || busy) return;
        busy = true;
        show(notice(labels.loading));
        try {
            const result = await request(url);
            busy = false;
            if (live()) render(result);
        } catch (error) {
            busy = false;
            if (live()) failure(error, retry);
        }
    }
    function statusText(item) {
        if (item.status === 'open') return labels.status_open;
        if (item.status === 'kept') return labels.status_kept;
        if (item.status === 'changed') return fill(labels.status_changed, { standing: label(item.resolved) });
        return labels.status_superseded;
    }
    function outcomeText(outcome) {
        if (outcome.status === 'proposed') return fill(labels.outcome_proposed, { standing: label(outcome) });
        return outcome.status === 'below_minimum' ? labels.outcome_below_minimum : labels.outcome_undefined;
    }

    function list(offset) {
        clear?.();
        const query = new URLSearchParams({ status });
        if (offset > 0) query.set('offset', String(offset));
        return read(base + '?' + query, data => {
            if (data.status !== status || data.offset !== offset || !Array.isArray(data.items) || data.items.length > 25
                || !data.items.every(item => id(item.id) && id(item.student_id) && id(item.person_id))) throw new Error();
            const tabs = node('div', { class: 'btn-group mb-3', role: 'group', 'aria-label': labels.title },
                ...[['open', labels.open_tab], ['resolved', labels.resolved_tab]].map(([value, text]) =>
                    button(text, () => { status = value; list(0); }, value === status ? 'primary' : 'outline-primary',
                        'button', { 'aria-pressed': String(value === status) })));
            const rows = data.items.map(item => node('tr', {},
                node('th', { scope: 'row' }, `${item.given_name} ${item.family_name}`, node('br'),
                    node('span', { class: 'small text-body-secondary' }, item.institutional_id ?? '')),
                node('td', {}, item.program_code),
                node('td', {}, label(item.original)),
                node('td', {}, `${gpa(item.original_gpa_milli)} → ${gpa(item.corrected_gpa_milli)}`),
                node('td', {}, item.outcome.status === 'proposed' ? label(item.outcome) : '—'),
                node('td', {}, status === 'open' ? when(item.opened_at) : statusText(item)),
                node('td', {}, button(labels.open, () => review(item.id, `${item.given_name} ${item.family_name}`), 'outline-secondary'),
                    button(labels.privacy, () => bind?.(item.student_id, item.person_id), 'outline-secondary'))));
            const table = node('div', { class: 'table-responsive' }, node('table', { class: 'table table-sm align-middle' },
                node('caption', {}, fill(labels.list_caption, { page: offset / 25 + 1 })),
                node('thead', {}, node('tr', {}, ...[labels.student, labels.program, labels.decided, labels.gpa_change,
                    labels.recalculated, status === 'open' ? labels.opened : labels.outcome_column, '']
                    .map(text => node('th', { scope: 'col' }, text)))),
                node('tbody', {}, ...rows)));
            show(heading(labels.title), node('p', {}, labels.help), tabs,
                rows.length ? table : notice(status === 'open' ? labels.empty_open : labels.empty_resolved),
                offset > 0 ? button(labels.previous, () => list(Math.max(0, offset - 25))) : '',
                data.next_offset !== null ? button(labels.more, () => list(data.next_offset)) : '');
        }, () => list(offset));
    }

    function decision(data) {
        if (data.status !== 'open') return '';
        if (!data.can_resolve) return notice(!data.period ? labels.period_removed
            : data.change_unavailable === 'closed_program_needs_correct_permission' ? labels.closed_needs_correct : labels.read_only);
        const prefix = 'standing-review-' + (++counter);
        const canChange = data.can_change === true;
        // Only Keep can succeed when the period is in a program that is no longer the student's main one.
        const why = canChange ? '' : node('p', { id: prefix + '-why', class: 'small' }, labels.not_primary);
        const keep = node('input', { class: 'form-check-input', type: 'radio', name: prefix, id: prefix + '-keep',
            value: 'keep', checked: true, ...canChange ? {} : { 'aria-describedby': prefix + '-why' } });
        const change = node('input', { class: 'form-check-input', type: 'radio', name: prefix, id: prefix + '-change',
            value: 'change' });
        const select = node('select', { class: 'form-select', id: prefix + '-standing', disabled: true },
            node('option', { value: '' }, labels.choose_standing),
            ...data.definitions.map(d => node('option', { value: d.id,
                selected: data.outcome.status === 'proposed' && data.outcome.code === d.code
                    && data.period && data.period.code !== d.code }, `${d.title} (${d.code})`)));
        const reason = node('textarea', { class: 'form-control', id: prefix + '-reason', rows: 3, maxlength: 2000,
            required: true, 'aria-describedby': prefix + '-reason-help' });
        const result = node('p', { role: 'status', tabindex: '-1', class: 'mt-2' });
        const sync = () => { select.disabled = !change.checked; };
        keep.addEventListener('change', sync);
        change.addEventListener('change', sync);
        const form = node('form', { class: 'mb-3', novalidate: true },
            node('fieldset', { class: 'mb-3' }, node('legend', { class: 'h6' }, labels.decision_heading),
                node('div', { class: 'form-check' }, keep, node('label', { class: 'form-check-label', for: prefix + '-keep' }, labels.keep)),
                ...canChange ? [
                    node('div', { class: 'form-check' }, change, node('label', { class: 'form-check-label', for: prefix + '-change' }, labels.change)),
                    node('label', { class: 'form-label mt-2', for: prefix + '-standing' }, labels.standing_label), select,
                ] : [why]),
            data.pursuit_closed && canChange ? node('p', { class: 'small' }, labels.closed_note) : '',
            node('label', { class: 'form-label', for: prefix + '-reason' }, labels.reason_label), reason,
            node('div', { id: prefix + '-reason-help', class: 'form-text mb-2' }, labels.reason_help),
            button(labels.confirm, null, 'primary', 'submit'), result);
        const invalid = (control, message) => {
            control.setAttribute('aria-invalid', 'true');
            result.setAttribute('role', 'alert');
            result.textContent = message;
            control.focus();
        };
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (!live() || busy) return;
            [select, reason].forEach(control => control.removeAttribute('aria-invalid'));
            if (change.checked && !id(select.value)) return invalid(select, labels.choose_standing);
            if (reason.value.trim() === '') return invalid(reason, labels.enter_reason);
            const control = form.querySelector('[type="submit"]');
            const changing = change.checked;
            const body = { version: data.version, reason: reason.value, operation_id: data.new_operation };
            if (changing) Object.assign(body, { standing_version: data.standing_version, definition_id: select.value });
            busy = true;
            control.disabled = true;
            result.setAttribute('role', 'status');
            result.textContent = labels.loading;
            try {
                const saved = await request(base + data.id + '/' + (changing ? 'change/' : 'keep/'), 'POST', body);
                busy = false;
                if (live()) render(saved, changing ? labels.saved_changed : labels.saved_kept);
            } catch (error) {
                busy = false;
                control.disabled = false;
                if (!live()) return;
                result.setAttribute('role', 'alert');
                result.textContent = error.status === 409 ? labels.conflict : messages(error).join(' ') || labels.error;
                result.focus();
            }
        });
        return form;
    }

    function render(data, message = null) {
        if (!id(data.id) || !id(data.student_id) || !id(data.person_id) || !Array.isArray(data.definitions)) throw new Error();
        bind?.(data.student_id, data.person_id);
        const policy = fill(labels.policy_text, { version: data.policy.version,
            basis: data.policy.basis === 'term' ? fill(labels.basis_term, { term: data.policy.term_code }) : labels.basis_cumulative });
        const corrected = data.corrected.gpa_milli === null ? labels.undefined_gpa
            : fill(labels.corrected_text, { gpa: gpa(data.corrected.gpa_milli), credits: credits(data.corrected.gpa_credits_milli) });
        show(heading(fill(labels.heading, { name: current || labels.student })),
            data.program ? node('p', {}, `${data.program.title} (${data.program.code})`) : '',
            message ? notice(message) : '',
            node('p', {}, statusText(data)),
            node('h4', { class: 'h6' }, labels.period),
            data.period ? node('p', {}, `${label(data.period)} — ` + fill(labels.period_dates, { start: data.period.starts_on,
                end: data.period.ends_on ?? labels.open_ended })) : notice(labels.period_removed),
            node('h4', { class: 'h6' }, labels.original_heading),
            node('p', {}, fill(labels.original_text, { standing: label(data.original), gpa: gpa(data.original.gpa_milli),
                credits: credits(data.original.gpa_credits_milli), date: data.original.calculated_on })),
            data.earlier_review ? node('p', {}, fill(labels.earlier_review, { gpa: gpa(data.earlier_review.gpa_milli),
                credits: credits(data.earlier_review.gpa_credits_milli) })) : '',
            node('h4', { class: 'h6' }, labels.corrected_heading),
            node('p', {}, corrected), node('p', {}, policy), node('p', {}, outcomeText(data.outcome)),
            node('p', { class: 'small text-body-secondary' }, fill(labels.opened_at, { time: when(data.opened_at),
                refreshed: when(data.refreshed_at) }) + (data.resolved_at ? ' ' + fill(labels.resolved_at, { time: when(data.resolved_at) }) : '')),
            decision(data),
            button(labels.back, () => list(0)));
    }

    function review(reviewId, name = current) {
        current = name;
        return read(base + reviewId + '/', data => {
            if (data.id !== reviewId) throw new Error();
            render(data);
        }, () => review(reviewId));
    }

    return {
        mount(host) {
            host.append(root);
            list(0);
        },
    };
};
