/* Private, explicit unofficial output; no browser persistence or official release authority. */
window.createPrivateTranscriptRecord = function (ui) {
    'use strict';
    const { node, request, labels: l, active } = ui;
    return function ({ path, rows, render }) {
        const root = node('section', { tabindex: '-1' }), status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' });
        const retry = node('button', { type: 'button', class: 'btn btn-outline-primary' }, l.record_retry);
        let busy = false, closed = false, blocked = false, surface = null;
        const live = () => !closed && active() && window.privateWorkflowActive(root);
        const focus = () => { if (live() && status.isConnected) status.focus(); };
        const deny = () => {
            if (!live()) return;
            blocked = true;
            status.textContent = l.record_denied; status.setAttribute('role', 'alert'); root.replaceChildren(status); focus();
            surface?.addEventListener('shown.bs.modal', focus, { once: true });
            surface?.addEventListener('shown.bs.offcanvas', focus, { once: true }); ui.denied?.();
        };
        const close = () => {
            closed = true; root.replaceChildren(); surface?.removeEventListener('hide.bs.modal', close);
            surface?.removeEventListener('hide.bs.offcanvas', close);
        };
        async function load() {
            if (busy || blocked || closed || !active() || !root.isConnected) return;
            surface ??= root.closest('.modal, #record-drawer');
            surface?.addEventListener('hide.bs.modal', close, { once: true });
            surface?.addEventListener('hide.bs.offcanvas', close, { once: true });
            if (surface && !surface.classList.contains('show')) {
                surface.addEventListener('shown.bs.modal', load, { once: true });
                surface.addEventListener('shown.bs.offcanvas', load, { once: true }); return;
            }
            if (!live()) return;
            busy = true; status.setAttribute('role', 'status'); status.textContent = l.record_loading; root.replaceChildren(status);
            focus();
            try {
                const response = await request(path); if (!live()) return;
                const items = rows(response); if (!Array.isArray(items)) throw new Error();
                root.replaceChildren(); render(items, root, deny); root.focus();
            } catch (error) {
                if (!live()) return;
                if ([401, 403, 404].includes(error.status)) { deny(); return; }
                status.textContent = l.record_error; status.setAttribute('role', 'alert'); root.replaceChildren(status, retry); focus();
                surface?.addEventListener('shown.bs.modal', focus, { once: true });
                surface?.addEventListener('shown.bs.offcanvas', focus, { once: true });
            } finally { busy = false; }
        }
        status.textContent = l.record_loading; root.append(status);
        retry.addEventListener('click', load); return { root, load };
    };
};

window.createTranscriptCopies = function (ui) {
    'use strict';
    const { node, request, labels: l } = ui;
    return function (student, ceu = false, prefix = '/portal/api', onDenied = null) {
        const host = node('section', { class: 'record-section bg-white border rounded-3 p-3 my-3' });
        const button = node('button', { type: 'button', class: 'btn btn-outline-primary' },
            node('i', { class: 'bi bi-printer me-2', 'aria-hidden': 'true' }), ceu ? l.print_ceu : l.print);
        const status = node('p', { class: 'form-text', role: 'status', tabindex: '-1', 'aria-live': 'polite' });
        let generation = 0, closed = false, surface = null, selectedScope = [], preferredLayout = null;
        const live = () => !closed && window.privateWorkflowActive(host);
        const close = () => {
            closed = true; generation++; host.replaceChildren();
            surface?.removeEventListener('hide.bs.modal', close); surface?.removeEventListener('hide.bs.offcanvas', close);
        };
        async function open(assignments = []) {
            if (!live()) return;
            surface ??= host.closest('.modal, #record-drawer');
            surface?.addEventListener('hide.bs.modal', close, { once: true });
            surface?.addEventListener('hide.bs.offcanvas', close, { once: true });
            assignments = [...assignments].sort();
            selectedScope = assignments;
            const current = ++generation;
            button.disabled = true; status.setAttribute('role', 'status'); status.textContent = l.loading;
            host.replaceChildren(status); status.focus();
            try {
                const purpose = ceu ? 'continuing_education' : 'academic';
                const base = `${prefix}/students/${encodeURIComponent(student)}/transcript/`;
                const selected = assignments.map(id => `&assignment_ids[]=${encodeURIComponent(id)}`).join('');
                const page = await request(`${base}layouts/?purpose=${purpose}${selected}`);
                if (!live() || current !== generation) return;
                const text = value => typeof value === 'string' && value.trim() !== '';
                const choices = (items, valid) => Array.isArray(items) && (!ceu || !items.length)
                    && items.every(item => typeof item?.id === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(item.id)
                        && text(item.code) && valid(item))
                    && new Set(items.map(item => item.id)).size === items.length;
                if (page?.student_id !== student || page.purpose !== purpose
                    || page.audience !== (prefix === '/sis' ? 'staff' : 'owner')
                    || !choices(page.pursuits, item => text(item.title) && text(item.entry_term_code)
                        && ['active', 'closed'].includes(item.status))
                    || !choices(page.calculation_profiles, item => text(item.label))
                    || !Array.isArray(page.assignment_ids) || JSON.stringify(page.assignment_ids) !== JSON.stringify(assignments)
                    || assignments.some(id => !page.pursuits.some(item => item.id === id)))
                    throw Object.assign(new Error(), { status: 403 });
                if (!Array.isArray(page.items) || !page.items.every(item => text(item?.code) && text(item.label))
                    || new Set(page.items.map(item => item.code)).size !== page.items.length
                    || (page.items.length && !page.items.some(item => item.code === page.default))) throw new Error();
                const ready = () => live() && current === generation;
                const select = node('select', { id: `unofficial-layout-${student}-${purpose}`, class: 'form-select my-2' });
                page.items.forEach(item => select.append(node('option', { value: item.code }, item.label)));
                const needsChoice = preferredLayout !== null && !page.items.some(item => item.code === preferredLayout);
                if (needsChoice || !page.items.length) {
                    select.prepend(node('option', { value: '', disabled: true }, l.choose_copy));
                    select.value = '';
                    select.disabled = !page.items.length;
                } else if (page.items.some(item => item.code === (preferredLayout ?? page.default))) {
                    select.value = preferredLayout ?? page.default;
                }
                const layoutStatus = node('p', { id: `${select.id}-status`, class: 'form-text', role: 'status', tabindex: '-1' },
                    !page.items.length ? l.copy_no_layouts : needsChoice ? l.copy_layout_changed : '');
                select.setAttribute('aria-describedby', layoutStatus.id);
                const profile = node('select', { id: `unofficial-calculation-${student}-${purpose}`, class: 'form-select my-2' },
                    node('option', { value: '' }, l.posted_calculation));
                (page.calculation_profiles || []).forEach(item => profile.append(node('option', { value: item.id },
                    `${item.code} · ${item.label}`)));
                const links = node('div', { class: 'd-flex flex-wrap gap-2' });
                function update() {
                    if (!ready()) return;
                    if (!select.value) { links.replaceChildren(); return; }
                    const url = `${base}view/?purpose=${purpose}&layout_code=${encodeURIComponent(select.value)}`
                        + selected
                        + (profile.value ? `&calculation_profile_id=${encodeURIComponent(profile.value)}` : '');
                    links.replaceChildren(node('a', { href: url, target: '_blank', rel: 'noopener noreferrer', class: 'btn btn-outline-primary' }, l.view_copy),
                        node('a', { href: `${url}&format=pdf`, class: 'btn btn-outline-primary' }, l.download_pdf));
                }
                select.addEventListener('change', () => {
                    if (!ready() || !select.value) return;
                    preferredLayout = select.value;
                    layoutStatus.textContent = '';
                    update();
                });
                profile.addEventListener('change', update); update();
                const scope = node('div', {});
                if (page.pursuits?.length) {
                    const label = item => `${item.code} · ${item.title} · ${item.entry_term_code} · `
                        + (item.status === 'closed' ? l.pursuit.closed_status : l.pursuit.active);
                    const choice = node('select', { id: `unofficial-pursuit-${student}`, class: 'form-select my-2' },
                        node('option', { value: '' }, l.pursuit.all),
                        ...assignments.length > 1 ? [node('option', { value: '__selected__' }, l.pursuit.group)] : [],
                        ...page.pursuits.map(item => node('option', { value: item.id }, label(item))));
                    choice.value = assignments.length > 1 ? '__selected__' : assignments[0] || '';
                    choice.addEventListener('change', () => ready() && choice.value !== '__selected__'
                        ? open(choice.value ? [choice.value] : []) : undefined);
                    scope.append(node('label', { for: choice.id, class: 'form-label' }, l.pursuit.scope), choice,
                        node('p', { class: 'form-text' }, l.pursuit.help),
                        node('p', { class: 'form-text' }, l.pursuit.current_choices));
                    if (assignments.length) {
                        const members = node('ul', {});
                        for (const item of page.pursuits.filter(item => assignments.includes(item.id))) {
                            const remove = node('button', { type: 'button', class: 'btn btn-outline-secondary',
                                disabled: assignments.length === 1,
                                'aria-label': `${l.pursuit.remove}: ${label(item)}` }, l.pursuit.remove);
                            remove.addEventListener('click', () => ready() && assignments.length > 1
                                && open(assignments.filter(value => value !== item.id)));
                            members.append(node('li', {}, node('span', {}, label(item)), remove));
                        }
                        const additional = node('select', { id: `unofficial-additional-pursuit-${student}`,
                            class: 'form-select my-2' }, node('option', { value: '' }, l.pursuit.choose),
                            ...page.pursuits.filter(item => !assignments.includes(item.id))
                                .map(item => node('option', { value: item.id }, label(item))));
                        const add = node('button', { type: 'button', class: 'btn btn-outline-primary',
                            disabled: true }, l.pursuit.add);
                        additional.addEventListener('change', () => {
                            add.disabled = !additional.value || assignments.length >= 20;
                        });
                        add.addEventListener('click', () => ready() && additional.value && assignments.length < 20
                            ? open([...assignments, additional.value]) : undefined);
                        scope.append(members, node('label', { for: additional.id, class: 'form-label' },
                            l.pursuit.additional), additional, add);
                        if (assignments.length >= 20) scope.append(node('p', { role: 'status' }, l.pursuit.maximum));
                    }
                }
                host.replaceChildren(scope, node('label', { for: select.id, class: 'form-label' }, l.choose_copy), select,
                    layoutStatus, node('p', { class: 'form-text' }, l.copy_hint),
                    ...page.calculation_profiles?.length ? [node('label', { for: profile.id, class: 'form-label' },
                        l.choose_calculation), profile, node('p', { class: 'form-text' }, l.calculation_hint)] : [], links);
                (select.disabled ? layoutStatus : needsChoice ? select : scope.querySelector('select') || select).focus();
            } catch (error) {
                if (!live() || current !== generation) return;
                status.setAttribute('role', 'alert');
                if ([401, 403, 404].includes(error.status)) {
                    closed = true; status.textContent = l.record_denied; host.replaceChildren(status);
                    onDenied?.();
                } else {
                    status.textContent = l.load_error; button.disabled = false;
                    button.replaceChildren(node('i', { class: 'bi bi-printer me-2', 'aria-hidden': 'true' }), l.copy_retry);
                    host.replaceChildren(button, status);
                }
                status.focus();
            }
        }
        button.addEventListener('click', () => open(selectedScope));
        host.append(button, status); return host;
    };
};
