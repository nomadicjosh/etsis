'use strict';

/** Staff 1098-T figures: a paged list, one student's working, a printable copy, filer details and the filer file. */
window.createTaxFormFigures = function ({ node, request, requestFile, labels, active, canExport = false, bind, clear }) {
    const root = node('section', { 'aria-label': labels.title, class: 'text-break mb-3', 'data-tax-figures': '' });
    const base = '/sis/tax-forms/1098-t/';
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const live = () => root.isConnected && active();
    const money = minor => (minor / 100).toLocaleString('en-US', { style: 'currency', currency: 'USD' });
    const yes = flag => flag ? labels.yes : labels.no;
    const fill = (text, values) => Object.entries(values).reduce((out, [key, value]) => out.replace(`{${key}}`, () => String(value)), text);
    const when = value => new Date(value.replace(' ', 'T') + 'Z').toLocaleString(undefined, { year: 'numeric',
        month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZoneName: 'long' });
    let busy = false, year = new Date().getFullYear() - 1, trail = [];

    const notice = (message, role = 'status') => node('p', { role, tabindex: '-1', class: 'mt-2' }, message);
    function show(...children) {
        root.replaceChildren(...children);
        root.querySelector('[tabindex="-1"]')?.focus();
    }
    function button(label, handler, variant = 'outline-primary') {
        return node('button', { type: 'button', class: `btn btn-${variant} me-2 mb-2`, onclick(event) {
            const control = event.currentTarget;
            if (live() && !busy && root.contains(control) && !control.disabled) handler(control);
        } }, label);
    }
    const heading = text => node('h3', { class: 'h5', tabindex: '-1' }, text);
    function failure(error, retry) {
        clear?.();
        const fields = Array.isArray(error.fields) ? error.fields.map(field => field.message).filter(Boolean) : [];
        show(notice(error.status === 409 ? labels.conflict : fields.join(' ') || labels.error, 'alert'),
            retry && ![401, 403, 404, 409].includes(error.status) ? button(labels.retry, retry) : '',
            button(labels.back, start));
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
    async function save(control, url, data, after, status) {
        if (!live() || busy) return;
        busy = true;
        control.disabled = true;
        status.textContent = labels.loading;
        try {
            const result = await request(url, 'POST', data);
            busy = false;
            if (live()) after(result);
        } catch (error) {
            busy = false;
            control.disabled = false;
            if (!live()) return;
            const fields = Array.isArray(error.fields) ? error.fields.map(field => field.message).filter(Boolean) : [];
            status.textContent = error.status === 409 ? labels.conflict : fields.join(' ') || error.message || labels.error;
            status.setAttribute('role', 'alert');
            status.focus();
        }
    }
    function field(label, control, help = null) {
        const helpId = help ? 'tax-help-' + Math.random().toString(36).slice(2) : null;
        if (helpId) control.setAttribute('aria-describedby', helpId);
        return node('div', { class: 'mb-2' }, node('label', { class: 'form-label d-block' }, label, control),
            help ? node('div', { id: helpId, class: 'form-text' }, help) : '');
    }
    const reasonInput = () => node('textarea', { class: 'form-control', rows: 2, maxlength: 500, required: true });

    function start() {
        clear?.();
        const input = node('input', { class: 'form-control', type: 'number', min: 2000,
            max: new Date().getFullYear(), required: true, value: year });
        const form = node('form', { class: 'mb-3' }, field(labels.year, input),
            node('button', { type: 'submit', class: 'btn btn-primary me-2 mb-2' }, labels.show),
            button(labels.filer, filer), canExport ? button(labels.export, () => {
                if (input.reportValidity()) { year = input.valueAsNumber; exporter(); }
            }) : '');
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (!live() || busy || !input.reportValidity()) return;
            year = input.valueAsNumber;
            page([]);
        });
        show(heading(labels.title), node('p', {}, labels.help), form);
        input.focus();
    }

    function statusText(item) {
        const parts = [labels['status_' + item.status]];
        if (item.address_missing && item.status === 'form') parts.push(labels.address_missing);
        if (item.other_currency) parts.push(labels.other_currency);
        return parts.join(' · ');
    }

    function page(target, selected = null) {
        const after = target.at(-1) ?? null;
        return read(`${base}?year=${year}${after ? '&after=' + after : ''}`, data => {
            if (data.year !== year || !Array.isArray(data.items) || data.items.length > 25
                || !data.items.every(item => id(item.student_id))) throw new Error();
            trail = target;
            const head = node('tr', {}, ...[labels.student, labels.box1_short, labels.box4_short, labels.box5_short,
                labels.box6_short, labels.box7_short, labels.box8_short, labels.box9_short, labels.status, '']
                .map(text => node('th', { scope: 'col' }, text)));
            let restore = null;
            const rows = data.items.map(item => {
                const action = item.own ? node('span', { class: 'small' }, labels.own)
                    : button(labels.details, () => details(item.student_id), 'outline-secondary');
                if (item.student_id === selected && !item.own) restore = action;
                return node('tr', {}, node('th', { scope: 'row' }, item.name, node('br'),
                    node('span', { class: 'small text-body-secondary' }, item.institutional_id)),
                node('td', {}, money(item.box1_minor)), node('td', {}, money(item.box4_minor)),
                node('td', {}, money(item.box5_minor)), node('td', {}, money(item.box6_minor)),
                node('td', {}, yes(item.box7)), node('td', {}, yes(item.box8)), node('td', {}, yes(item.box9)),
                node('td', {}, statusText(item)), node('td', {}, action));
            });
            const content = [heading(fill(labels.page, { year, page: trail.length + 1 }))];
            if (!data.filer_ready) content.push(notice(labels.filer_missing));
            content.push(rows.length ? node('div', { class: 'table-responsive' }, node('table', { class: 'table table-sm align-middle' },
                node('caption', {}, fill(labels.caption, { year })), node('thead', {}, head), node('tbody', {}, ...rows)))
                : notice(labels.empty));
            if (trail.length) content.push(button(labels.previous, () => page(trail.slice(0, -1))));
            if (data.next_after) content.push(button(labels.more, () => page([...trail, data.next_after])));
            content.push(button(labels.back, start));
            show(...content);
            restore?.focus();
        }, () => page(target, selected));
    }

    function summary(data) {
        const entries = [['box1', money(data.box1_minor)], ['box4', money(data.box4_minor)],
            ['box5', money(data.box5_minor)], ['box6', money(data.box6_minor)], ['box7', yes(data.box7)],
            ['box8', `${yes(data.box8)} (${data.box8_source === 'staff' ? labels.from_staff : labels.from_records})`],
            ['box9', `${yes(data.box9)} (${data.box9_source === 'staff' ? labels.from_staff : labels.from_records})`],
            ['status', statusText(data)]];
        return node('dl', { class: 'row mb-3' }, ...entries.flatMap(([key, value]) => [
            node('dt', { class: 'col-sm-6' }, labels[key]), node('dd', { class: 'col-sm-6' }, value)]));
    }

    function working(data) {
        const s = data.summary;
        const rows = [['qualified_before', s.qualified_billed_before], ['qualified_through', s.qualified_billed_through],
            ['paid_before', s.paid_before], ['paid_through', s.paid_through],
            ['covered_before', s.covered_before], ['covered_through', s.covered_through]];
        return node('section', { class: 'mb-3' }, node('h4', { class: 'h6' }, labels.working),
            node('p', { class: 'small' }, labels.working_help),
            node('dl', { class: 'row' }, ...rows.flatMap(([key, value]) => [
                node('dt', { class: 'col-sm-8 fw-normal' }, labels[key]), node('dd', { class: 'col-sm-4' }, money(value))])));
    }

    function classifyForm(data, line) {
        const reason = reasonInput();
        const status = node('p', { class: 'small', tabindex: '-1' });
        const qualified = !line.classified_qualified;
        const form = node('form', { class: 'mt-2' }, node('p', { class: 'small' }, labels.classify_help),
            field(labels.reason, reason, labels.reason_help),
            node('button', { type: 'submit', class: 'btn btn-sm btn-outline-primary' },
                qualified ? labels.mark_qualified : labels.mark_not_qualified), status);
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (!reason.reportValidity()) return;
            save(form.querySelector('button[type="submit"]'), '/sis/tax-forms/1098-t-charges/', {
                year: data.year, student_id: data.student_id, account_id: line.account_id,
                operation_id: line.operation_id, sequence: line.classification_sequence + 1, qualified, reason: reason.value,
            }, result => render(result, labels.saved), status);
        });
        return node('details', { class: 'mt-1' }, node('summary', {}, labels.classify_open), form);
    }

    function postings(data) {
        if (!data.lines.length) return notice(labels.no_postings);
        const rows = data.lines.map(line => node('tr', {},
            node('td', {}, when(line.at)),
            node('td', {}, labels['type_' + line.type] ?? line.type, line.term_code ? ` · ${line.term_code}` : '',
                line.reversal ? ` (${labels.reversal})` : '', line.manual ? node('div', { class: 'small' }, labels.manual) : ''),
            node('td', { class: 'text-end' }, money(line.amount_minor)),
            node('td', {}, labels['kind_' + (line.kind ?? 'not_counted')] ?? labels.kind_not_counted,
                line.manual && !line.reversal ? classifyForm(data, line) : '')));
        return node('div', { class: 'table-responsive mb-3' }, node('table', { class: 'table table-sm' },
            node('caption', {}, fill(labels.postings, { year: data.year })),
            node('thead', {}, node('tr', {}, ...[labels.when, labels.posting, labels.amount, labels.counted]
                .map(text => node('th', { scope: 'col' }, text)))), node('tbody', {}, ...rows)),
            data.lines_truncated ? node('p', { class: 'small' }, labels.truncated) : '');
    }

    function adjustForm(data) {
        const option = (value, text, current) => node('option', { value, ...(current ? { selected: true } : {}) }, text);
        const exclusion = node('select', { class: 'form-select' }, option('', labels.exclusion_none, data.exclusion === null),
            ...['nonresident_alien', 'no_academic_credit', 'billing_arrangement', 'waived_or_scholarships']
                .map(key => option(key, labels['exclusion_' + key], data.exclusion === key)));
        const answer = (source, value) => node('select', { class: 'form-select' },
            option('', labels.answer_records, source === 'records'),
            option('yes', labels.yes, source === 'staff' && value), option('no', labels.no, source === 'staff' && !value));
        const half = answer(data.box8_source, data.box8), graduate = answer(data.box9_source, data.box9);
        const reason = reasonInput();
        const status = node('p', { class: 'small', tabindex: '-1' });
        const flag = select => select.value === '' ? null : select.value === 'yes';
        const form = node('form', {}, node('p', { class: 'small' }, labels.adjust_help),
            field(labels.exclusion, exclusion), field(labels.box8, half), field(labels.box9, graduate),
            field(labels.reason, reason, labels.reason_help),
            node('button', { type: 'submit', class: 'btn btn-outline-primary' }, labels.save), status);
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (!reason.reportValidity()) return;
            save(form.querySelector('button[type="submit"]'), `${base}${data.student_id}/adjustments/`, {
                year: data.year, sequence: data.adjustment_sequence + 1, exclusion: exclusion.value || null,
                half_time: flag(half), graduate: flag(graduate), reason: reason.value,
            }, result => render(result, labels.saved), status);
        });
        return node('section', { class: 'mb-3' }, node('h4', { class: 'h6' }, labels.adjust), form);
    }

    function render(data, message = null) {
        if (!id(data.student_id) || data.year !== year || !Array.isArray(data.lines)) throw new Error();
        if (data.person_id && bind && !bind(data.student_id, data.person_id)) throw new Error();
        show(heading(`${data.name} · ${data.institutional_id} · ${data.year}`),
            message ? notice(message) : '', summary(data),
            data.status === 'form' ? button(labels.copy, () => copy(data.student_id)) : '',
            button(labels.back, () => page(trail, data.student_id)),
            working(data), postings(data), adjustForm(data));
    }

    function details(student) {
        return read(`${base}${student}/?year=${year}`, data => render(data), () => details(student));
    }

    function copy(student, back = () => details(student)) {
        return read(`${base}${student}/copy/?year=${year}`, data => {
            if (data.student_id !== student || data.year !== year) throw new Error();
            const f = data.filer, s = data.student, b = data.boxes;
            const address = s.address ? [s.address.lines, [s.address.city, s.address.region, s.address.postal_code]
                .filter(Boolean).join(' '), s.address.country_code] : [labels.address_missing];
            const lines = values => values.filter(Boolean).flatMap(value => String(value).split(/\r?\n/))
                .map(text => node('div', {}, text));
            const box = (key, value) => node('div', { class: 'border rounded p-2' },
                node('div', { class: 'small' }, labels[key]), node('div', { class: 'fw-semibold' }, value));
            const article = node('article', { class: 'tax-form-copy border rounded p-3 mb-3', 'aria-labelledby': 'tax-copy-title' },
                node('h4', { id: 'tax-copy-title', class: 'h6' }, fill(labels.copy_title, { year: data.year })),
                node('div', { class: 'row g-3' },
                    node('div', { class: 'col-md-6' }, node('h5', { class: 'h6' }, labels.copy_filer),
                        ...lines([f.name, f.address_line1, f.address_line2,
                            [f.city, f.region, f.postal_code].filter(Boolean).join(' '), f.country_code]),
                        node('div', {}, `${labels.copy_phone}: ${f.contact_phone}`),
                        node('div', {}, `${labels.copy_filer_tin}: ${f.ein_formatted}`)),
                    node('div', { class: 'col-md-6' }, node('h5', { class: 'h6' }, labels.copy_student),
                        ...lines([s.name, ...address]),
                        node('div', {}, `${labels.copy_student_tin}: ${s.tin_masked ?? labels.copy_no_tin}`),
                        node('div', {}, `${labels.copy_account}: ${s.institutional_id}`))),
                node('div', { class: 'tax-form-copy-boxes mt-3' }, box('box1', money(b.box1_minor)),
                    box('box4', money(b.box4_minor)), box('box5', money(b.box5_minor)),
                    box('box6', money(b.box6_minor)), box('box7', yes(b.box7)), box('box8', yes(b.box8)),
                    box('box9', yes(b.box9))),
                node('p', { class: 'small mt-3 mb-0' }, labels.copy_notice));
            show(heading(labels.copy), article, button(labels.print, () => {
                document.documentElement.classList.add('tax-form-printing');
                article.classList.add('is-printing');
                const done = () => {
                    document.documentElement.classList.remove('tax-form-printing');
                    article.classList.remove('is-printing');
                };
                window.addEventListener('afterprint', done, { once: true });
                window.print();
            }), button(labels.back, back));
        }, () => copy(student, back));
    }

    function filer() {
        return read('/sis/tax-forms/1098-t-filer/', data => {
            const d = data.details ?? {};
            const inputs = {};
            const text = (key, attributes = {}) => (inputs[key] = node('input', { class: 'form-control',
                value: Array.isArray(d[key]) ? d[key].join(', ') : d[key] ?? '', ...attributes }));
            const status = node('p', { class: 'small', tabindex: '-1' });
            const form = node('form', {}, node('p', {}, labels.filer_help),
                node('p', {}, `${labels.institution_name}: ${data.institution_name ?? '—'}`),
                field(labels.ein, text('ein', { value: '', inputmode: 'numeric', autocomplete: 'off', maxlength: 10,
                    required: !d.ein_masked }), d.ein_masked ? fill(labels.ein_saved, { last: d.ein_masked.slice(-4) }) : null),
                field(labels.contact_phone, text('contact_phone', { required: true, maxlength: 40, autocomplete: 'tel' })),
                field(labels.address_line1, text('address_line1', { required: true, maxlength: 120 })),
                field(labels.address_line2, text('address_line2', { maxlength: 120 })),
                field(labels.city, text('city', { required: true, maxlength: 80 })),
                field(labels.region, text('region', { maxlength: 80 })),
                field(labels.postal_code, text('postal_code', { maxlength: 20 })),
                field(labels.country_code, text('country_code', { required: true, maxlength: 2 })),
                field(labels.half_time_bands, text('half_time_bands', { maxlength: 400 }), labels.half_time_help),
                field(labels.graduate_levels, text('graduate_levels', { maxlength: 400 }), labels.graduate_help),
                node('button', { type: 'submit', class: 'btn btn-primary me-2 mb-2' }, labels.save),
                button(labels.back, start), status);
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!form.reportValidity()) return;
                save(form.querySelector('button[type="submit"]'), '/sis/tax-forms/1098-t-filer/', {
                    version: data.version, ...Object.fromEntries(Object.entries(inputs).map(([key, input]) => [key, input.value])),
                }, () => { start(); root.prepend(notice(labels.saved)); }, status);
            });
            show(heading(labels.filer), form);
        }, filer);
    }

    function exporter() {
        clear?.();
        const reason = reasonInput();
        const confirm = node('input', { type: 'checkbox', class: 'form-check-input me-2', required: true });
        const status = node('p', { class: 'small', tabindex: '-1' });
        const form = node('form', {}, node('p', {}, labels.export_help),
            field(labels.reason, reason, labels.reason_help),
            node('label', { class: 'd-block mb-3' }, confirm, labels.export_confirm),
            node('button', { type: 'submit', class: 'btn btn-primary me-2 mb-2' }, labels.export),
            button(labels.back, start), status);
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (!live() || busy || !form.reportValidity()) return;
            busy = true;
            const control = form.querySelector('button[type="submit"]');
            control.disabled = true;
            status.textContent = labels.loading;
            try {
                await requestFile('/sis/tax-forms/1098-t-export/', { year, reason: reason.value, confirmed: true },
                    `1098-t-${year}.csv`, { maximum: 33554432, active: live });
                reason.value = '';
                confirm.checked = false;
                status.textContent = labels.export_done;
            } catch (error) {
                const fields = Array.isArray(error.fields) ? error.fields.map(field => field.message).filter(Boolean) : [];
                status.textContent = fields.join(' ') || error.message || labels.error;
                status.setAttribute('role', 'alert');
            } finally {
                busy = false;
                control.disabled = false;
                if (live()) status.focus();
            }
        });
        show(heading(fill(labels.export + ' · {year}', { year })), form);
    }

    return {
        mount(host) {
            host.append(root);
            start();
        },
        /** Opens the student copy for a 1098-T paper-copy request. */
        openCopy(host, student, taxYear) {
            host.append(root);
            year = taxYear;
            copy(student, start);
        },
    };
};
