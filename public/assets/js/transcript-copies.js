/* Private, explicit unofficial output; no browser persistence or official release authority. */
window.createTranscriptCopies = function (ui) {
    'use strict';
    const { node, request, labels: l } = ui;
    return function (student, ceu = false, prefix = '/portal/api') {
        const host = node('section', { class: 'record-section bg-white border rounded-3 p-3 my-3' });
        const button = node('button', { type: 'button', class: 'btn btn-outline-primary' },
            node('i', { class: 'bi bi-printer me-2', 'aria-hidden': 'true' }), ceu ? l.print_ceu : l.print);
        const status = node('p', { class: 'form-text', role: 'status' });
        button.addEventListener('click', async () => {
            button.disabled = true; status.textContent = l.loading;
            try {
                const purpose = ceu ? 'continuing_education' : 'academic';
                const base = `${prefix}/students/${encodeURIComponent(student)}/transcript/`;
                const page = await request(`${base}layouts/?purpose=${purpose}`);
                if (!host.isConnected) return;
                const select = node('select', { id: `unofficial-layout-${student}-${purpose}`, class: 'form-select my-2' });
                page.items.forEach(item => select.append(node('option', { value: item.code }, item.label)));
                if (page.items.some(item => item.code === page.default)) select.value = page.default;
                const links = node('div', { class: 'd-flex flex-wrap gap-2' });
                function update() {
                    const url = `${base}view/?purpose=${purpose}&layout_code=${encodeURIComponent(select.value)}`;
                    links.replaceChildren(node('a', { href: url, target: '_blank', rel: 'noopener noreferrer', class: 'btn btn-outline-primary' }, l.view_copy),
                        node('a', { href: `${url}&format=pdf`, class: 'btn btn-outline-primary' }, l.download_pdf));
                }
                select.addEventListener('change', update); update();
                host.replaceChildren(node('label', { for: select.id, class: 'form-label' }, l.choose_copy), select,
                    node('p', { class: 'form-text' }, l.copy_hint), links);
            } catch {
                status.textContent = l.load_error; button.disabled = false;
            }
        });
        host.append(button, status); return host;
    };
};
