'use strict';

window.createTaxFormRequests = function ({ node, request, labels, active, student = null, bind, clear, openCopy = null }) {
    const office = student === null;
    const path = office ? '/sis/tax-form-requests/' : `/portal/api/students/${student}/tax-form-requests/`;
    const root = node('section', { 'aria-label': labels.title, class: 'text-break mb-3' });
    const recovery = window.createPrivateWorkflowAction({ root });
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const stamp = value => typeof value === 'string' && /^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/.test(value)
        && Number.isFinite(Date.parse(value)) && new Date(value).toISOString() === value.replace('Z', '.000Z');
    const valid = row => row && id(row.id) && id(row.student_id) && (office || row.student_id === student)
        && ['copy', 'correction'].includes(row.kind) && stamp(row.requested_at)
        && Number.isInteger(row.year) && row.year >= 1000 && row.year <= Number(row.requested_at.slice(0, 4))
        && (row.status === 'open' ? row.resolved_at === null
            : ['cancelled', 'contact', row.kind === 'copy' ? 'mailed' : 'reviewed'].includes(row.status)
              && stamp(row.resolved_at) && row.resolved_at >= row.requested_at);
    const same = (row, expected) => valid(row) && row.id === expected.id && row.student_id === expected.student_id
        && row.year === expected.year && row.kind === expected.kind;
    const live = () => root.isConnected && active();
    const notice = (message, role = 'status') => node('p', { role, tabindex: '-1', class: 'mt-2' }, message);
    let reading = false, trail = [];
    function show(...children) {
        root.replaceChildren(...children);
        root.querySelector('[tabindex="-1"]')?.focus();
    }
    function button(label, handler) {
        return node('button', { type: 'button', class: 'btn btn-outline-primary me-2 mb-2', onclick(event) {
            const control = event.currentTarget;
            if (live() && !reading && root.contains(control) && !control.disabled) handler(control);
        } }, label);
    }
    const reload = () => button(labels.reload, () => page());
    const title = row => `${row.year} · ${labels[row.kind]} · ${new Date(row.requested_at).toLocaleString()}`;
    function failure(error, retry = null) {
        clear?.();
        show(notice(error.status === 409 ? labels.conflict : labels.error, 'alert'),
            retry && ![401, 403, 404, 409].includes(error.status) ? button(labels.retry, retry) : reload());
    }
    async function read(url, render, retry) {
        if (!live() || reading || recovery.pending) return;
        reading = true;
        clear?.();
        show(notice(labels.loading));
        try {
            const response = await request(url);
            if (live()) render(response);
        } catch (error) {
            if (live()) failure(error, retry);
        } finally { reading = false; }
    }
    const reference = value => node('p', { class: 'text-break' }, labels.reference + ' · ',
        node('code', { class: 'text-body' }, value));
    async function checkReceipt(value, output, expected = null, action = null) {
        if (!live() || reading || !id(value) || !root.contains(output) || (!expected && recovery.pending)) return;
        reading = true;
        output.textContent = labels.loading;
        const current = () => live() && root.contains(output) && (expected || output.closest('details')?.open
            && output.closest('form')?.querySelector('input')?.value.toUpperCase() === value);
        try {
            const result = await request(path + 'receipts/', 'POST', { id: value });
            if (!current()) return;
            const saved = result?.receipt;
            if (result?.channel !== (office ? 'staff' : 'owner') || result.id !== value || !valid(saved)
                || saved.id !== value || (office && ['open', 'cancelled'].includes(saved.status))
                || (expected && (!same(saved, expected) || (action !== 'open'
                    && (saved.status !== action || saved.requested_at !== expected.requested_at))))) throw new Error();
            recovery.reset();
            recovery.sync();
            delete root.dataset.privateConfirmationPending;
            clear?.();
            show(notice(expected ? labels.saved : labels.found), summary(saved),
                button(labels.back, () => page(trail, saved.id)));
        } catch (error) {
            if (!live()) return;
            if ([401, 403, 404].includes(error.status)) {
                recovery.reset();
                recovery.sync();
                delete root.dataset.privateConfirmationPending;
                return failure(error);
            }
            if (!current()) return;
            output.textContent = labels.missing;
            output.focus();
        } finally { reading = false; }
    }
    function finder() {
        const input = node('input', { class: 'form-control', autocomplete: 'off', required: true, spellcheck: 'false',
            maxlength: 26, pattern: '[0-7][0-9A-Ha-hJ-Kj-kM-Nm-nP-Tp-tV-Zv-z]{25}' });
        const output = notice('');
        const form = node('form', { class: 'mt-2' }, node('p', {}, labels.lookup_help),
            node('label', { class: 'd-block mb-2' }, labels.reference, input),
            node('button', { type: 'submit', class: 'btn btn-outline-primary' }, labels.check), output);
        const details = node('details', { class: 'mb-3' }, node('summary', {}, office ? labels.office_lookup : labels.lookup), form);
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (!details.open || !live() || reading || recovery.pending || !form.reportValidity()) return;
            input.disabled = true;
            await checkReceipt(input.value.toUpperCase(), output);
            input.disabled = false;
        });
        input.addEventListener('input', () => { output.textContent = ''; });
        details.addEventListener('toggle', () => {
            if (!details.open) {
                input.value = '';
                output.textContent = '';
            }
        });
        return details;
    }
    async function save(control, row, action) {
        root.dataset.privateConfirmationPending = '';
        root.querySelector('[data-tax-check]')?.remove();
        const status = notice(labels.loading);
        root.append(status);
        status.focus();
        try {
            const data = { year: row.year, kind: row.kind, action, ...(office ? { student_id: row.student_id } : { id: row.id }) };
            const result = await recovery.submit(data, async original => {
                const saved = await request(office ? path + row.id + '/' : path, 'POST', original);
                if (!same(saved, row) || (action !== 'open' && (saved.status !== action
                    || saved.requested_at !== row.requested_at))) throw new Error();
                return saved;
            }, control);
            if (!live() || !result) return;
            clear?.();
            show(notice(labels.saved), summary(result), button(labels.back, () => page(trail, result.id)));
        } catch (error) {
            if (!live()) return;
            if (!recovery.pending) return failure(error);
            status.remove();
            const alert = notice(recovery.labels.uncertain, 'alert');
            const output = notice('');
            root.prepend(node('div', { 'data-tax-check': '' }, alert, reference(row.id),
                button(labels.check, () => checkReceipt(row.id, output, row, action)), output));
            alert.focus();
        } finally {
            if (!recovery.pending) delete root.dataset.privateConfirmationPending;
        }
    }
    function summary(row) {
        return node('article', { class: 'border-top pt-3 mb-3' }, node('h4', { class: 'h6', tabindex: '-1' }, title(row)), reference(row.id),
            node('p', {}, labels[row.status], row.resolved_at ? ' · ' + new Date(row.resolved_at).toLocaleString() : ''));
    }
    function review(row) {
        return read(path + row.id + '/', detail => {
            if (!same(detail, row) || detail.status !== 'open' || detail.requested_at !== row.requested_at
                || !id(detail.person_id) || typeof detail.institutional_id !== 'string'
                || !/^[A-Z0-9][A-Z0-9._-]{0,31}$/.test(detail.institutional_id)
                || !bind(detail.student_id, detail.person_id)) throw new Error();
            const outcome = detail.kind === 'copy' ? 'mailed' : 'reviewed';
            const confirmed = node('input', { type: 'checkbox', class: 'form-check-input me-2', required: true });
            show(node('h3', { class: 'h5', tabindex: '-1' }, title(detail)), reference(detail.id),
                node('p', {}, labels.identity, ' ', detail.institutional_id), node('p', {}, labels.instructions),
                node('label', { class: 'd-block mb-3' }, confirmed, labels['confirm_' + outcome]),
                button(labels['record_' + outcome], control => {
                    if (confirmed.reportValidity()) save(control, detail, outcome);
                }), button(labels.record_contact, control => save(control, detail, 'contact')),
                detail.kind === 'copy' && openCopy
                    ? button(labels.open_copy, () => openCopy(detail.student_id, detail.year)) : '',
                button(labels.back, () => page(trail, row.id)));
        }, () => review(row));
    }
    function compose(data) {
        const year = node('input', { class: 'form-control', type: 'number', min: 1000, max: data.current_year,
            required: true, value: data.current_year - 1 });
        const ask = kind => button(labels['ask_' + kind], control => {
            if (year.reportValidity()) save(control, {
                student_id: student, id: data.new_id, kind, year: year.valueAsNumber,
            }, 'open');
        });
        return node('div', {}, node('p', {}, labels.privacy),
            node('label', { class: 'd-block mb-2' }, labels.year, year), ask('copy'), ask('correction'));
    }
    function page(target = [], selected = null) {
        const after = target.at(-1) ?? null;
        return read(path + (after ? '?after=' + after : ''), data => {
            const rows = data.items;
            if (data.student_id !== student || data.after !== after || !Array.isArray(rows) || rows.length > 10
                || !Number.isInteger(data.current_year) || data.current_year < 1000 || data.current_year > 9999
                || (office ? data.new_id !== null : !id(data.new_id))
                || !rows.every((row, i) => {
                    const prior = i ? rows[i - 1].id : after;
                    return valid(row) && (!office || row.status === 'open')
                        && (!prior || (office ? prior < row.id : prior > row.id));
                }) || (data.next_after !== null && (rows.length !== 10 || data.next_after !== rows[9].id))) throw new Error();
            trail = target;
            let restored = null;
            const heading = labels.page.replace('{page}', () => trail.length + 1);
            const content = [node('h3', { class: 'h5', tabindex: '-1' }, heading)];
            if (!after) content.push(finder());
            if (!office && !after) content.push(compose(data));
            if (!rows.length) content.push(notice(labels.empty));
            for (const row of rows) {
                const item = summary(row);
                if (row.status === 'open') item.append(office
                    ? button(labels.review, () => review(row))
                    : button(labels.cancel, control => save(control, row, 'cancelled')));
                if (row.id === selected) restored = item.querySelector('button') || item.querySelector('h4');
                content.push(item);
            }
            if (trail.length) content.push(button(labels.previous, () => page(trail.slice(0, -1))));
            if (data.next_after) content.push(button(labels.more, () => page([...trail, data.next_after])));
            show(...content, reload());
            restored?.focus();
        }, () => page(target, selected));
    }
    return { mount(host) {
        host.append(root);
        if (office) return page();
        root.append(button(labels.title, () => page()), node('p', {}, labels.help));
    } };
};
