/* Institution-controlled presentation. Drafts remain in this drawer's memory. */
window.createTranscriptDesigner = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, labels: l } = ui;
    const base = '/sis/transcript-layouts/';
    const clone = value => JSON.parse(JSON.stringify(value));
    const action = (label, fn, glyph = 'arrow-right', style = 'btn-outline-primary') => node('button', {
        type: 'button', class: `btn ${style} text-start text-break mw-100`, onclick: event => task(fn, event.currentTarget),
    }, node('i', { class: `bi bi-${glyph} me-2`, 'aria-hidden': 'true' }), label);
    const message = () => node('p', { role: 'status', class: 'form-text' });
    const identifier = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    async function receipt(id, operation) {
        const saved = await request(base + id + '/receipt/', 'POST', { operation_id: operation });
        if (saved?.id !== id || saved.operation_id !== operation || !identifier(saved.event_id)
            || !Number.isSafeInteger(saved.version) || saved.version < 1 || typeof saved.definition?.label !== 'string') {
            throw new Error(l.publication_missing);
        }
        return saved;
    }
    async function list(after = null) {
        const body = openDrawer(l.title);
        const controls = window.createPrivateDecisionControls({ node, task, root: body, status: message() });
        const page = await controls.guard(async () => {
            const result = await request(base + (after ? '?after=' + encodeURIComponent(after) : ''));
            if (result?.after !== after || !Array.isArray(result.items)
                || result.items.some(item => !identifier(item?.id))) {
                throw Object.assign(new Error(l.load_error), { status: 403 });
            }
            return result;
        });
        if (!window.privateWorkflowActive(body) || !page) return;
        body.append(node('p', { class: 'form-text' }, l.intro), action(l.create, () => edit(null, page.defaults), 'plus-lg'));
        if (!page.items.length) body.append(node('p', { class: 'my-3' }, l.empty));
        page.items.forEach(item => body.append(node('section', { class: 'record-section bg-white border rounded-3 p-3 my-3' },
            node('h3', { class: 'h5' }, item.definition.label),
            node('p', { class: 'form-text' }, `${item.definition.code} · ${l[item.definition.purpose]} · ${l[item.definition.copies]} · ${item.definition.active ? l.active : l.retired}`),
            action(l.open, () => record(item.id, after)))));
        if (page.next) body.append(action(l.more, () => list(page.next), 'chevron-right'));
    }
    async function record(id, after = null, original = null) {
        const body = openDrawer(l.title);
        const controls = window.createPrivateDecisionControls({ node, task, root: body, status: message() });
        const r = await controls.guard(async () => {
            const result = await request(base + id + '/');
            if (result?.id !== id || !Array.isArray(result.history) || typeof result.definition?.label !== 'string') {
                throw Object.assign(new Error(l.load_error), { status: 403 });
            }
            return result;
        });
        if (!window.privateWorkflowActive(body) || !r) return;
        const finder = node('form', { class: 'my-3' });
        const reference = node('input', { class: 'form-control', required: true, maxlength: 26 });
        const answer = message();
        finder.append(node('label', { class: 'form-label d-block' }, l.publication_reference, reference),
            node('button', { type: 'submit', class: 'btn btn-outline-primary mt-2' }, l.publication_check), answer);
        let lookup = 0;
        reference.addEventListener('input', () => { lookup++; answer.replaceChildren(); });
        finder.addEventListener('submit', event => {
            event.preventDefault();
            const operation = reference.value.trim().toUpperCase(), current = ++lookup;
            return task(() => controls.guard(async () => {
                try {
                    if (!identifier(operation)) throw new Error(l.publication_missing);
                    const saved = await receipt(id, operation);
                    if (window.privateWorkflowActive(body) && current === lookup) {
                        answer.textContent = [l.publication_found, l.version + ' ' + saved.version, saved.definition.label].join(' · ');
                    }
                } catch (error) {
                    if ([401, 403].includes(error.status)) throw error;
                    if (window.privateWorkflowActive(body) && current === lookup) answer.textContent = l.publication_missing;
                }
            }), event.submitter);
        });
        body.append(action(l.back, () => list(after), 'arrow-left'),
            node('h3', { class: 'h5' }, r.definition.label),
            ...(original && original.version !== r.version
                ? [node('p', { role: 'status' }, l.publication_found + ' · ' + l.version + ' ' + original.version)] : []),
            node('p', { class: 'form-text' }, `${r.definition.code} · ${l.version} ${r.version}`),
            action(l.revise, () => edit(r, r.definition, after), 'pencil-square'), finder,
            node('h3', { class: 'h5 mt-4' }, l.history));
        [...r.history].reverse().forEach(v => body.append(node('section', { class: 'record-section bg-white border rounded-3 p-3 mb-3' },
            node('strong', {}, `${l.version} ${v.version} · ${v.definition.label}`),
            node('p', { class: 'form-text' }, v.recorded_at), node('p', {}, v.reason),
            action(l.export, () => download(v.definition), 'download'))));
    }
    function download(d) {
        const blob = new Blob([JSON.stringify(d, null, 4)], { type: 'application/json' });
        const url = URL.createObjectURL(blob);
        const link = node('a', { href: url, download: `${d.code}.json` });
        document.body.append(link); link.click(); link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }
    async function edit(record, initial, after = null) {
        const d = clone(initial); let reviewed = null;
        const body = openDrawer(record ? l.revise : l.create);
        const status = message(), form = node('form', { class: 'mt-3' });
        const controls = window.createPrivateDecisionControls({ node, task, root: body, status });
        controls.protect(undefined, { navigation: true });
        const preview = node('div', { class: 'mt-3' });
        const confirmation = node('div');
        const publish = action(l.publish, () => {}, 'check2-circle', 'btn-primary');
        publish.disabled = true;
        function invalidate() {
            if (controls.pending) return;
            reviewed = null; confirmation.replaceChildren(publish); preview.replaceChildren(); status.textContent = l.unsaved;
        }
        const back = action(record ? l.back_record : l.back,
            () => record ? openRecord(record.id, after) : list(after), 'arrow-left');
        body.append(back);
        const fields = node('div', { class: 'row g-3' });
        function field(key, label, type = 'text', options = null, parent = fields, source = d) {
            const id = `transcript-design-${key}`;
            const control = node(options ? 'select' : type === 'textarea' ? 'textarea' : 'input', {
                id, class: options ? 'form-select' : type === 'checkbox' ? 'form-check-input' : 'form-control',
                ...(options || type === 'textarea' ? {} : { type }),
            });
            if (options) options.forEach(([value, title]) => control.append(node('option', { value }, title)));
            if (type === 'checkbox') control.checked = source[key]; else control.value = source[key];
            if (['code', 'label'].includes(key)) control.required = true;
            if (key === 'code' && record) control.disabled = true;
            if (key === 'code') { control.maxLength = 39; control.pattern = 'institution-[a-z0-9][a-z0-9\\-]{0,26}'; }
            if (['label', 'heading', 'notes', 'footer'].includes(key)) control.maxLength = { label: 80, heading: 120, notes: 2000, footer: 1000 }[key];
            control.addEventListener('input', () => {
                source[key] = type === 'checkbox' ? control.checked : type === 'number' || ['size', 'margin'].includes(key) ? Number(control.value) : control.value;
                invalidate();
            });
            const wrap = type === 'checkbox'
                ? node('div', { class: 'col-12 col-md-6' }, node('div', { class: 'form-check' }, control, node('label', { for: id, class: 'form-check-label' }, label)))
                : node('div', { class: type === 'textarea' ? 'col-12' : 'col-12 col-md-6' }, node('label', { for: id, class: 'form-label' }, label), control);
            parent.append(wrap); return control;
        }
        const basics = node('section', { class: 'record-section bg-white border rounded-3 p-3' }, node('h3', { class: 'h5' }, l.scope), fields);
        field('code', l.code); field('label', l.label);
        field('purpose', l.purpose, 'select', [['academic', l.academic], ['continuing_education', l.continuing_education]]);
        field('copies', l.copies, 'select', ['both', 'official', 'unofficial'].map(k => [k, l[k]]));
        field('paper', l.paper, 'select', [['letter', l.letter], ['a4', l.a4]]);
        field('active', l.active, 'checkbox'); field('default', l.default, 'checkbox');
        basics.append(node('p', { class: 'form-text mt-3' }, l.scope_hint));
        const selected = node('div', { class: 'd-flex flex-wrap gap-2 my-3' });
        function selection() {
            selected.replaceChildren(...d.levels.map(level => action(`${level.code} · ${l.remove}`, () => {
                d.levels = d.levels.filter(v => v.id !== level.id); selection(); invalidate();
            }, 'x-lg')));
        }
        const levelList = node('div', { class: 'd-flex flex-wrap gap-2 my-2' });
        const search = node('input', { id: 'transcript-level-search', type: 'search', class: 'form-control', maxlength: 80 });
        const levelStatus = message(), levelActions = node('div', { class: 'd-flex gap-2 flex-wrap' });
        let levelRead = 0;
        search.addEventListener('input', () => {
            levelRead++; levelList.replaceChildren(); levelActions.replaceChildren(); levelStatus.textContent = '';
        });
        const lookup = async (query = search.value.trim(), after = null) => {
            const current = ++levelRead;
            if (after === null) levelList.replaceChildren();
            levelActions.replaceChildren();
            levelStatus.textContent = '';
            try {
                const p = await controls.guard(async () => {
                    const data = await request(base + 'levels/?' + new URLSearchParams({ search: query, after: after || '' }));
                    if (data?.search !== query || data.after !== after || !Array.isArray(data.items)
                        || data.items.some(item => !identifier(item?.id) || typeof item.active !== 'boolean')
                        || (data.next !== null && (!identifier(data.next) || data.next === after))) {
                        throw Object.assign(new Error(l.level_unavailable), { status: 403 });
                    }
                    return data;
                });
                if (!p || !window.privateWorkflowActive(body) || current !== levelRead) return;
                p.items.filter(item => item.active).forEach(item => {
                    const choice = action(item.code + ' · ' + item.title, () => {
                        if (window.privateWorkflowActive(body) && choice.isConnected && !controls.pending
                            && !d.levels.some(level => level.id === item.id) && d.levels.length < 32) {
                            d.levels.push({ id: item.id, code: item.code, title: item.title }); selection(); invalidate();
                        }
                    }, 'plus-lg');
                    levelList.append(choice);
                });
                if (p.next) levelActions.append(action(l.more, () => lookup(query, p.next), 'chevron-right'));
            } catch (error) {
                if (!window.privateWorkflowActive(body) || current !== levelRead || [401, 403].includes(error.status)) return;
                levelStatus.textContent = l.level_unavailable;
                levelActions.append(action(l.level_retry, () => lookup(query, after), 'arrow-clockwise'));
            }
        };
        basics.append(node('label', { for: search.id, class: 'form-label mt-3' }, l.levels), search,
            action(l.search, () => lookup(), 'search'), selected, levelStatus, levelList, levelActions);
        selection();
        const style = node('div', { class: 'row g-3' });
        field('font', l.font, 'select', [['sans', l.sans], ['serif', l.serif], ['mono', l.mono]], style, d.style);
        field('size', l.size, 'select', [10, 11, 12, 13, 14].map(v => [v, String(v)]), style, d.style);
        field('accent', l.accent, 'color', null, style, d.style);
        field('alignment', l.alignment, 'select', [['left', l.left], ['center', l.center]], style, d.style);
        field('density', l.density, 'select', [['compact', l.compact], ['comfortable', l.comfortable]], style, d.style);
        field('margin', l.margin, 'select', [12, 15, 18, 22].map(v => [v, `${v} mm`]), style, d.style);
        const presentation = node('section', { class: 'record-section bg-white border rounded-3 p-3 mt-3' }, node('h3', { class: 'h5' }, l.presentation), style);
        field('heading', l.heading, 'text', null, style); field('notes', l.notes, 'textarea', null, style); field('footer', l.footer, 'textarea', null, style);
        const order = node('ol', { class: 'list-unstyled' });
        function move(from, to) {
            if (from === to || to < 0 || to >= d.sections.length) return;
            const [v] = d.sections.splice(from, 1); d.sections.splice(to, 0, v); reorder(); invalidate();
            order.children[to]?.querySelector('button:not([disabled])')?.focus();
        }
        function reorder() {
            order.replaceChildren(...d.sections.map((section, index) => {
                const row = node('li', { class: 'record-section bg-white border rounded-3 p-3 d-flex flex-wrap align-items-center gap-2 mb-2', draggable: true },
                    node('i', { class: 'bi bi-grip-vertical', 'aria-hidden': 'true' }), node('span', { class: 'me-auto' }, l[section]));
                const up = action(`${l.up}: ${l[section]}`, () => move(index, index - 1), 'arrow-up');
                const down = action(`${l.down}: ${l[section]}`, () => move(index, index + 1), 'arrow-down');
                up.disabled = index === 0; down.disabled = index === d.sections.length - 1;
                row.append(up, down);
                row.addEventListener('dragstart', e => { e.dataTransfer.setData('text/plain', section); e.dataTransfer.effectAllowed = 'move'; });
                row.addEventListener('dragover', e => e.preventDefault());
                row.addEventListener('drop', e => { e.preventDefault(); const from = d.sections.indexOf(e.dataTransfer.getData('text/plain')); if (from >= 0) move(from, index); });
                return row;
            }));
        }
        reorder();
        presentation.append(node('h4', { class: 'h6 mt-3' }, l.sections), node('p', { class: 'form-text' }, l.order_hint), order);
        const reason = node('input', { id: 'transcript-design-reason', class: 'form-control', required: true, maxlength: 1000 });
        reason.addEventListener('input', invalidate);
        form.append(basics, presentation, node('label', { for: reason.id, class: 'form-label mt-3' }, l.reason), reason);
        form.addEventListener('submit', event => event.preventDefault());
        const review = action(l.review, async () => {
            if (!form.reportValidity()) return;
            const input = { id: record?.id ?? null, version: record?.version ?? 0, definition: clone(d), reason: reason.value.trim() };
            const signature = JSON.stringify(input);
            const r = await controls.guard(() => request(base + 'review/', 'POST', input));
            if (!window.privateWorkflowActive(body) || !r || controls.pending
                || signature !== JSON.stringify({ ...input, definition: d, reason: reason.value.trim() })) return;
            const p = r.proposal;
            if (!identifier(r.operation_id) || !identifier(p?.id) || (input.id && p.id !== input.id)
                || p.version !== input.version || p.reason !== input.reason || !r.review_token) {
                throw new Error(l.publication_missing);
            }
            reviewed = r; status.textContent = l.reviewed;
            const frame = node('iframe', { title: l.preview, sandbox: '', class: 'w-100 border rounded', style: 'height: 32rem', srcdoc: r.preview_html });
            preview.replaceChildren(node('h3', { class: 'h5' }, l.preview), frame);
            confirmation.replaceChildren(node('p', { class: 'text-break' }, l.publication_reference + ' · ' + r.operation_id));
            const checked = saved => {
                if (saved?.id !== p.id || saved.version !== p.version + 1 || !identifier(saved.event_id)) {
                    throw new Error(l.publication_missing);
                }
                return saved;
            };
            controls.mount(confirmation, {
                label: l.publish, revise: [back, review],
                beforeConfirm: () => reviewed === r,
                commit: async () => {
                    form.inert = transfer.inert = true;
                    try {
                        return checked(await request(base + 'confirm/', 'POST', {
                            ...p, operation_id: r.operation_id, review_token: r.review_token,
                        }));
                    } catch (error) {
                        if ([400, 409, 410, 422].includes(error.status)) form.inert = transfer.inert = false;
                        throw error;
                    }
                },
                checkSaved: { label: l.publication_check, failed: l.publication_missing,
                    read: async () => checked(await receipt(p.id, r.operation_id)) },
                saved: saved => openRecord(saved.id, after, saved),
            });
        }, 'eye');
        const file = node('input', { id: 'transcript-design-import', type: 'file', class: 'form-control', accept: '.json,application/json' });
        file.addEventListener('change', () => task(async () => {
            const f = file.files[0]; if (!f) return;
            if (f.size > 32768) throw new Error(l.invalid_import);
            let parsed; try { parsed = JSON.parse(await f.text()); } catch { throw new Error(l.invalid_import); }
            const keys = ['code', 'label', 'purpose', 'paper', 'copies', 'levels', 'active', 'default', 'heading', 'notes', 'footer', 'sections', 'style'];
            if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed) || Object.keys(parsed).length !== keys.length || keys.some(k => !Object.hasOwn(parsed, k))
                || !parsed.style || typeof parsed.style !== 'object' || Array.isArray(parsed.style) || Object.keys(parsed.style).length !== 6
                || ['font', 'size', 'accent', 'alignment', 'density', 'margin'].some(k => !Object.hasOwn(parsed.style, k))
                || !Array.isArray(parsed.sections) || parsed.sections.length !== 6 || new Set(parsed.sections).size !== 6
                || ['identity', 'credentials', 'standing', 'coursework', 'totals', 'notes'].some(k => !parsed.sections.includes(k))
                || !Array.isArray(parsed.levels) || parsed.levels.length > 32 || parsed.levels.some(v => !v || typeof v.id !== 'string' || typeof v.code !== 'string' || typeof v.title !== 'string')
                || ['code', 'label', 'purpose', 'paper', 'copies', 'heading', 'notes', 'footer'].some(k => typeof parsed[k] !== 'string')
                || typeof parsed.active !== 'boolean' || typeof parsed.default !== 'boolean') throw new Error(l.invalid_import);
            await edit(null, parsed);
        }, file));
        const transfer = node('section', { class: 'record-section bg-white border rounded-3 p-3 mt-3' }, node('h3', { class: 'h5' }, l.transfer),
            node('p', { class: 'form-text' }, l.import_hint), node('label', { for: file.id, class: 'form-label' }, l.import), file,
            action(l.export, () => download(d), 'download'));
        confirmation.append(publish);
        body.append(form, status, preview, node('div', { class: 'd-flex flex-wrap gap-2 mt-3' }, review, confirmation), transfer);
    }
    const openRecord = (id, after, original) => record(id, after, original);
    return { list };
};
