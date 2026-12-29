'use strict';

/** Staff term census dates and recorded census enrollment: a term list, the census date and the recorded snapshot. */
window.createTermCensus = function ({ node, request, labels, active, bind, clear }) {
    const root = node('section', { 'aria-label': labels.title, class: 'text-break mb-3', 'data-term-census': '' });
    const base = '/sis/census/terms/';
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const live = () => root.isConnected && active();
    const fill = (text, values) => Object.entries(values).reduce((out, [key, value]) => out.replace(`{${key}}`, () => String(value)), text);
    const credits = milli => milli === null ? '—' : (milli / 1000).toLocaleString(undefined, { maximumFractionDigits: 3 });
    const utc = value => new Date(String(value).replace(' ', 'T') + 'Z').toLocaleString(undefined, { year: 'numeric',
        month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZoneName: 'long' });
    const moment = (value, zone) => {
        try {
            return new Date(value).toLocaleString(undefined, { year: 'numeric', month: 'short', day: 'numeric',
                hour: 'numeric', minute: '2-digit', timeZone: zone, timeZoneName: 'long' });
        } catch {
            return utc(value);
        }
    };
    let busy = false, search = '';

    const notice = (message, role = 'status') => node('p', { role, tabindex: '-1', class: 'mt-2' }, message);
    const heading = text => node('h3', { class: 'h5', tabindex: '-1' }, text);
    function show(...children) {
        root.replaceChildren(...children);
        root.querySelector('[tabindex="-1"]')?.focus();
    }
    function button(label, handler, variant = 'outline-primary', type = 'button') {
        return node('button', { type, class: `btn btn-${variant} me-2 mb-2`, onclick(event) {
            if (type === 'submit') return;
            const control = event.currentTarget;
            if (live() && !busy && root.contains(control) && !control.disabled) handler(control);
        } }, label);
    }
    const messages = error => Array.isArray(error.fields) ? error.fields.map(field => field.message).filter(Boolean) : [];
    function failure(error, retry) {
        clear?.();
        show(notice(error.status === 409 ? labels.conflict : messages(error).join(' ') || labels.error, 'alert'),
            retry && ![401, 403, 404, 409].includes(error.status) ? button(labels.retry, retry) : '',
            button(labels.back, () => terms(0)));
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
    function table(caption, headings, rows) {
        return node('div', { class: 'table-responsive' }, node('table', { class: 'table table-sm align-middle' },
            node('caption', {}, caption),
            node('thead', {}, node('tr', {}, ...headings.map(text => node('th', { scope: 'col' }, text)))),
            node('tbody', {}, ...rows)));
    }

    function terms(offset) {
        clear?.();
        const query = new URLSearchParams();
        if (search !== '') query.set('search', search);
        if (offset > 0) query.set('offset', String(offset));
        return read(base + (query.size ? '?' + query : ''), data => {
            if (!Array.isArray(data.items) || data.items.length > 25 || !data.items.every(item => id(item.id))) throw new Error();
            const input = node('input', { class: 'form-control', type: 'search', maxlength: 22, value: search,
                autocomplete: 'off' });
            const form = node('form', { class: 'mb-3', role: 'search' },
                node('label', { class: 'form-label d-block' }, labels.search, input),
                button(labels.find, null, 'primary', 'submit'));
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!live() || busy) return;
                search = input.value.trim();
                terms(0);
            });
            const rows = data.items.map(item => node('tr', {},
                node('th', { scope: 'row' }, item.name, node('br'), node('span', { class: 'small text-body-secondary' }, item.code)),
                node('td', {}, `${item.starts_on} – ${item.ends_on}`),
                node('td', {}, item.census_on ?? labels.not_set),
                node('td', {}, button(labels.open, () => term(item.id, 0), 'outline-secondary'))));
            show(heading(labels.title), node('p', {}, labels.help), form,
                rows.length ? table(labels.terms_caption, [labels.term, labels.dates, labels.census_date, ''], rows)
                    : notice(labels.empty_terms),
                offset > 0 ? button(labels.previous, () => terms(Math.max(0, offset - 25))) : '',
                data.next_offset !== null ? button(labels.more, () => terms(data.next_offset)) : '');
        }, () => terms(offset));
    }

    function dateForm(data) {
        if (data.locked) return notice(labels.locked);
        if (!data.can_edit) return node('p', {}, labels.read_only);
        const input = node('input', { class: 'form-control', type: 'date', min: data.term.starts_on,
            max: data.term.ends_on, value: data.census_on ?? '', 'aria-describedby': 'census-date-help' });
        const status = node('p', { role: 'status', tabindex: '-1', class: 'mt-2' });
        const form = node('form', { class: 'mb-3' },
            node('label', { class: 'form-label d-block' }, labels.date_label, input),
            node('div', { id: 'census-date-help', class: 'form-text mb-2' }, labels.date_help),
            button(labels.save, null, 'primary', 'submit'),
            data.census_on ? button(labels.clear, control => send(control, null)) : '', status);
        async function send(control, value) {
            if (!live() || busy) return;
            busy = true;
            control.disabled = true;
            status.removeAttribute('aria-invalid');
            status.textContent = labels.loading;
            try {
                const body = { version: data.version };
                if (value !== null) body.census_on = value;
                const result = await request(base + data.term.id + '/', 'POST', body);
                busy = false;
                if (live()) render(result, 0, labels.saved);
            } catch (error) {
                busy = false;
                control.disabled = false;
                if (!live()) return;
                status.textContent = error.status === 409 ? labels.conflict : messages(error).join(' ') || labels.error;
                status.setAttribute('role', 'alert');
                input.setAttribute('aria-invalid', 'true');
                status.focus();
            }
        }
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (!input.value) {
                input.setAttribute('aria-invalid', 'true');
                input.reportValidity();
                return;
            }
            if (input.reportValidity()) send(form.querySelector('[type="submit"]'), input.value);
        });
        return form;
    }

    function snapshot(data) {
        const recorded = data.snapshot;
        if (!data.census_on && !recorded) return [notice(labels.status_none)];
        if (!recorded) return [notice(labels.status_waiting)];
        if (recorded.status !== 'complete') return [notice(labels.status_in_progress)];
        const content = [notice(fill(labels.status_complete, { date: recorded.census_on,
            moment: moment(recorded.census_at, recorded.timezone), completed: utc(recorded.completed_at) })),
        node('p', {}, fill(labels.headcount, { count: recorded.headcount }))];
        const counts = data.counts.map(row => node('tr', {},
            node('th', { scope: 'row' }, row.status === 'needs_review' ? labels.needs_review
                : row.classification_title ?? labels.unclassified),
            node('td', {}, String(row.students))));
        if (counts.length) content.push(table(labels.counts_caption, [labels.classification, labels.students], counts));
        return content;
    }

    function render(data, offset, message = null) {
        if (!data.term || !id(data.term.id) || !Array.isArray(data.items) || data.items.length > 25
            || !data.items.every(item => id(item.student_id) && id(item.person_id))) throw new Error();
        clear?.();
        const rows = data.items.map(item => node('tr', {},
            node('th', { scope: 'row' }, `${item.given_name} ${item.family_name}`, node('br'),
                node('span', { class: 'small text-body-secondary' }, item.institutional_id ?? '')),
            node('td', {}, item.program_code ?? '—'),
            node('td', {}, credits(item.credits_milli)),
            node('td', {}, String(item.enrollment_count)),
            node('td', {}, item.status === 'needs_review' ? labels.needs_review
                : item.classification_title ?? labels.unclassified),
            node('td', {}, button(labels.privacy, () => bind?.(item.student_id, item.person_id), 'outline-secondary'))));
        const content = [heading(`${data.term.name} (${data.term.code})`),
            node('p', {}, `${data.term.starts_on} – ${data.term.ends_on}`),
            message ? notice(message) : '', dateForm(data), ...snapshot(data)];
        if (data.snapshot?.status === 'complete') {
            content.push(rows.length ? table(fill(labels.list_caption, { page: offset / 25 + 1 }),
                [labels.student, labels.program, labels.credits, labels.registrations, labels.classification, ''], rows)
                : notice(labels.empty));
            if (data.items.some(item => item.status === 'needs_review')) content.push(node('p', { class: 'small' }, labels.review_help));
            if (offset > 0) content.push(button(labels.previous, () => term(data.term.id, Math.max(0, offset - 25))));
            if (data.next_offset !== null) content.push(button(labels.more, () => term(data.term.id, data.next_offset)));
        }
        content.push(button(labels.back, () => terms(0)));
        show(...content);
    }

    function term(termId, offset) {
        return read(base + termId + '/' + (offset > 0 ? '?offset=' + offset : ''), data => {
            if (data.term?.id !== termId || data.offset !== offset) throw new Error();
            render(data, offset);
        }, () => term(termId, offset));
    }

    return {
        mount(host) {
            host.append(root);
            terms(0);
        },
    };
};
