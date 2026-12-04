/* Private, explicit unofficial output; no browser persistence or official release authority. */
window.createTranscriptCopies = function (ui) {
    'use strict';
    const { node, request, labels: l } = ui;
    return function (student, ceu = false, prefix = '/portal/api') {
        const host = node('section', { class: 'record-section bg-white border rounded-3 p-3 my-3' });
        const button = node('button', { type: 'button', class: 'btn btn-outline-primary' },
            node('i', { class: 'bi bi-printer me-2', 'aria-hidden': 'true' }), ceu ? l.print_ceu : l.print);
        const status = node('p', { class: 'form-text', role: 'status' });
        let generation = 0;
        async function open(assignment = null) {
            const current = ++generation;
            button.disabled = true; status.textContent = l.loading;
            host.replaceChildren(status);
            try {
                const purpose = ceu ? 'continuing_education' : 'academic';
                const base = `${prefix}/students/${encodeURIComponent(student)}/transcript/`;
                const selected = assignment ? `&assignment_id=${encodeURIComponent(assignment)}` : '';
                const page = await request(`${base}layouts/?purpose=${purpose}${selected}`);
                if (!host.isConnected || current !== generation) return;
                if ((page.assignment_id || null) !== assignment) throw new Error('Changed transcript scope.');
                const select = node('select', { id: `unofficial-layout-${student}-${purpose}`, class: 'form-select my-2' });
                page.items.forEach(item => select.append(node('option', { value: item.code }, item.label)));
                if (page.items.some(item => item.code === page.default)) select.value = page.default;
                const profile = node('select', { id: `unofficial-calculation-${student}-${purpose}`, class: 'form-select my-2' },
                    node('option', { value: '' }, l.posted_calculation));
                (page.calculation_profiles || []).forEach(item => profile.append(node('option', { value: item.id },
                    `${item.code} · ${item.label}`)));
                const links = node('div', { class: 'd-flex flex-wrap gap-2' });
                function update() {
                    const url = `${base}view/?purpose=${purpose}&layout_code=${encodeURIComponent(select.value)}`
                        + selected
                        + (profile.value ? `&calculation_profile_id=${encodeURIComponent(profile.value)}` : '');
                    links.replaceChildren(node('a', { href: url, target: '_blank', rel: 'noopener noreferrer', class: 'btn btn-outline-primary' }, l.view_copy),
                        node('a', { href: `${url}&format=pdf`, class: 'btn btn-outline-primary' }, l.download_pdf));
                }
                select.addEventListener('change', update); profile.addEventListener('change', update); update();
                const scope = node('div', {});
                if (page.pursuits?.length) {
                    const choice = node('select', { id: `unofficial-pursuit-${student}`, class: 'form-select my-2' },
                        node('option', { value: '' }, l.pursuit.all),
                        ...page.pursuits.map(item => node('option', { value: item.id },
                            `${item.code} · ${item.title} · ${item.entry_term_code} · `
                                + (item.status === 'closed' ? l.pursuit.closed_status : l.pursuit.active))));
                    choice.value = assignment || '';
                    choice.addEventListener('change', () => open(choice.value || null));
                    scope.append(node('label', { for: choice.id, class: 'form-label' }, l.pursuit.scope), choice,
                        node('p', { class: 'form-text' }, l.pursuit.help),
                        node('p', { class: 'form-text' }, l.pursuit.current_choices));
                }
                host.replaceChildren(scope, node('label', { for: select.id, class: 'form-label' }, l.choose_copy), select,
                    node('p', { class: 'form-text' }, l.copy_hint),
                    ...page.calculation_profiles?.length ? [node('label', { for: profile.id, class: 'form-label' },
                        l.choose_calculation), profile, node('p', { class: 'form-text' }, l.calculation_hint)] : [], links);
            } catch {
                if (!host.isConnected || current !== generation) return;
                status.textContent = l.load_error; button.disabled = false;
                host.replaceChildren(button, status);
            }
        }
        button.addEventListener('click', () => open());
        host.append(button, status); return host;
    };
};
