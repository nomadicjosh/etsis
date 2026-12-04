/* Explicit institutional calculation publication; private drafts live only in this open editor. */
window.createTranscriptCalculationPolicies = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, notify, labels: text } = ui;
    const options = {
        repeat_credit: [['highest_earned', text.credit_highest], ['all_eligible', text.credit_all]],
        repeat_gpa: [['all_eligible', text.gpa_all], ['highest_grade', text.gpa_highest], ['latest_eligible', text.gpa_latest]],
        transfer_gpa: [['exclude', text.transfer_exclude], ['include_eligible', text.transfer_include]],
        attempt_order: [['academic_period', text.order_period], ['completion_date', text.order_completion]],
    };
    const button = (label, action, style = 'btn-outline-primary') => node('button', {
        type: 'button', class: `btn ${style}`, onclick: event => task(action, event.currentTarget),
    }, label);
    const field = (id, label, control) => {
        control.id = id;
        return node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), control);
    };
    const labelFor = (key, value) => options[key].find(row => row[0] === value)?.[1] || text.choose;
    const describe = (profiles, levelLabel) => node('div', {}, ...profiles.map(p => node('section', { class: 'record-section' },
        node('h4', {}, `${p.code} · ${p.label}`),
        node('p', {}, [labelFor('repeat_credit', p.repeat_credit), labelFor('repeat_gpa', p.repeat_gpa),
            labelFor('transfer_gpa', p.transfer_gpa), labelFor('attempt_order', p.attempt_order)].join(' · ')),
        node('p', { class: 'form-text text-break' }, p.levels.length ? `${text.levels}: ${p.levels.map(levelLabel).join(', ')}` : text.all_levels),
        node('p', {}, p.active ? text.active : text.inactive),
    )), profiles.length ? null : node('p', {}, text.empty));

    async function open() {
        const body = openDrawer(text.title, 'REGISTRAR');
        body.append(node('p', { role: 'status' }, text.loading));
        const saved = await request('/sis/transcript-calculations/editor/');
        if (!body.isConnected) return;
        body.replaceChildren();
        let source = saved, busy = false, uncertain = false, review = null, original = null, serial = 0;
        const models = [], levelLabels = new Map((saved.level_labels || []).map(row => [row.id, row]));
        const version = node('p', { class: 'form-text' }, `${text.version}: ${saved.version}`);
        const form = node('form', {}), fields = node('fieldset', {}), profiles = node('div', {});
        const reason = node('textarea', { class: 'form-control', required: true, maxLength: 10000, rows: 4 });
        const status = node('p', { role: 'status', 'aria-live': 'polite', tabindex: '-1' });
        const reference = node('p', { class: 'form-text text-break', hidden: true });
        const proposal = node('section', { class: 'mt-3', 'aria-label': text.review });
        const consent = node('input', { type: 'checkbox', id: 'transcript-calculation-consent', class: 'form-check-input' });
        const alive = () => body.isConnected && form.isConnected;
        const update = () => {
            fields.disabled = busy || uncertain;
            reviewButton.disabled = busy || uncertain;
            reload.disabled = busy || uncertain;
            confirm.disabled = busy || !review || !consent.checked;
            confirm.textContent = uncertain ? text.retry : text.confirm;
            reference.hidden = !uncertain;
            consent.disabled = busy || uncertain;
        };
        const invalidate = () => {
            ++serial;
            if (uncertain) return;
            review = original = null;
            consent.checked = false;
            proposal.replaceChildren();
            update();
        };
        const fail = (error, publication = false) => {
            if (!alive()) return;
            if (uncertain && !publication && ![401, 403, 404].includes(error.status)) return;
            if ([401, 403, 404].includes(error.status)) {
                review = original = null;
                body.replaceChildren(status);
                status.textContent = text.denied;
            } else if (publication && ![400, 409, 410, 422].includes(error.status)) {
                uncertain = true;
                status.textContent = text.uncertain;
                reference.textContent = `${text.reference}: ${original.operation_id}`;
            } else {
                invalidate();
                status.textContent = error.status === 409 ? text.changed : text.rejected;
                (error.fields || []).slice(0, 20).forEach(item => {
                    if (typeof item.message === 'string') status.append(node('span', { class: 'd-block' }, item.message.slice(0, 500)));
                });
            }
            status.focus();
        };
        const read = () => models.map(m => ({
            id: m.id, code: m.controls.code.value.trim(), label: m.controls.label.value.trim(),
            active: m.controls.active.checked, levels: [...m.selected].sort(),
            ...Object.fromEntries(Object.keys(options).map(key => [key, m.controls[key].value])),
        }));
        const levelLabel = id => {
            const row = levelLabels.get(id);
            return row?.code ? `${row.code} · ${row.title}` : `${text.unknown_level} · ${id}`;
        };

        function addProfile(p) {
            const controls = {}, selected = new Set(p.levels), id = p.id;
            const card = node('section', { class: 'record-section', 'aria-label': text.profile });
            controls.code = node('input', { class: 'form-control', required: true, maxLength: 32, pattern: '[A-Z][A-Z0-9._\\-]{0,31}', value: p.code });
            controls.code.readOnly = source.definition.some(item => item.id === id);
            controls.code.addEventListener('input', () => controls.code.setCustomValidity(''));
            controls.label = node('input', { class: 'form-control', required: true, maxLength: 120, value: p.label });
            controls.active = node('input', { type: 'checkbox', class: 'form-check-input' });
            controls.active.checked = p.active;
            const active = field(`${id}-active`, text.active, controls.active);
            card.append(node('h3', {}, text.profile), field(`${id}-code`, text.code, controls.code),
                field(`${id}-label`, text.label, controls.label), active);
            Object.keys(options).forEach(key => {
                controls[key] = node('select', { class: 'form-select', required: true }, node('option', { value: '' }, text.choose),
                    ...options[key].map(([value, label]) => node('option', { value }, label)));
                controls[key].value = p[key];
                card.append(field(`${id}-${key}`, text[{ repeat_credit: 'credit', repeat_gpa: 'gpa', transfer_gpa: 'transfer', attempt_order: 'order' }[key]], controls[key]));
            });
            const scope = node('fieldset', {}, node('legend', { class: 'h5' }, text.levels));
            const search = node('input', { type: 'search', class: 'form-control', maxLength: 80 });
            const selection = node('div', { 'aria-label': text.level_selected, role: 'group' });
            const results = node('div', {}), info = node('p', { role: 'status', class: 'form-text' });
            const loaded = new Map();
            let cursor = null, loadSerial = 0, searching = false;
            const renderSelection = () => {
                selection.replaceChildren(...[...selected].map(level => node('div', { class: 'mb-2 text-break' },
                    node('span', {}, levelLabel(level)), button(text.remove_level, () => {
                        selected.delete(level);
                        const checkbox = loaded.get(level)?.checkbox;
                        if (checkbox) {
                            checkbox.checked = false;
                            checkbox.disabled = !loaded.get(level).row.active;
                            checkbox.focus();
                        } else search.focus();
                        renderSelection(); invalidate();
                    }, 'btn-link'))));
            };
            const load = async (more = false) => {
                if (searching || !alive() || busy || uncertain) return;
                const token = ++loadSerial, query = search.value.trim();
                searching = true; find.disabled = next.disabled = true;
                try {
                    const page = await request(`/sis/transcript-calculations/levels/?search=${encodeURIComponent(query)}${more && cursor ? '&after=' + cursor : ''}`);
                    if (!alive() || token !== loadSerial || query !== search.value.trim()) return;
                    if (!more) { loaded.clear(); results.replaceChildren(); }
                    page.items.forEach(row => {
                        if (loaded.has(row.id) || loaded.size >= 200) return;
                        levelLabels.set(row.id, row);
                        const checkbox = node('input', { type: 'checkbox', id: `${id}-level-${row.id}`, class: 'form-check-input' });
                        checkbox.checked = selected.has(row.id);
                        checkbox.disabled = !row.active && !checkbox.checked;
                        checkbox.addEventListener('change', () => {
                            if (checkbox.checked) selected.add(row.id); else selected.delete(row.id);
                            if (!row.active && !checkbox.checked) checkbox.disabled = true;
                            renderSelection(); invalidate();
                        });
                        loaded.set(row.id, { row, checkbox });
                        results.append(node('div', { class: 'form-check text-break' }, checkbox,
                            node('label', { class: 'form-check-label', for: checkbox.id }, `${levelLabel(row.id)}${row.active ? '' : ' · ' + text.inactive}`)));
                    });
                    cursor = page.next_after;
                    next.hidden = !cursor || loaded.size >= 200;
                    info.textContent = loaded.size >= 200 && cursor ? text.levels_limit : text.levels_help;
                    renderSelection();
                } catch (error) { fail(error); }
                finally { searching = false; if (alive()) { find.disabled = next.disabled = false; } }
            };
            const find = button(text.find, () => load());
            const next = button(text.more, () => load(true)); next.hidden = true;
            search.addEventListener('input', () => { ++loadSerial; });
            scope.append(node('p', { class: 'form-text' }, text.levels_help), selection,
                field(`${id}-search`, text.level_search, search), node('div', { class: 'inline-actions' }, find, next), info, results);
            card.append(scope, button(text.remove, () => {
                models.splice(models.findIndex(m => m.id === id), 1);
                card.remove(); invalidate(); add.focus();
            }, 'btn-link'));
            models.push({ id, controls, selected, card }); profiles.append(card); renderSelection();
        }

        const add = button(text.add, async () => {
            if (busy || uncertain || models.length >= 20) { status.textContent = text.maximum; return; }
            busy = true; update();
            try {
                const result = await request('/sis/transcript-calculations/profile-id/');
                if (!alive()) return;
                addProfile({ id: result.id, code: '', label: '', active: true, levels: [],
                    repeat_credit: '', repeat_gpa: '', transfer_gpa: '', attempt_order: '' });
                invalidate(); models.at(-1).controls.code.focus();
            } catch (error) { fail(error); }
            finally { busy = false; if (alive()) update(); }
        });
        const reload = button(text.reload, async () => {
            if (busy || uncertain) return;
            busy = true; update();
            try {
                const current = await request('/sis/transcript-calculations/editor/');
                if (!alive()) return;
                source = current;
                (current.level_labels || []).forEach(row => levelLabels.set(row.id, row));
                version.textContent = `${text.version}: ${source.version}`;
                invalidate(); status.textContent = text.reloaded; status.focus();
            } catch (error) { fail(error); }
            finally { busy = false; if (alive()) update(); }
        });
        const reviewButton = button(text.review, async () => {
            if (busy || uncertain || !form.reportValidity()) return;
            const codes = new Set();
            for (const model of models) {
                const code = model.controls.code.value.trim();
                if (codes.has(code)) {
                    model.controls.code.setCustomValidity(text.duplicate_code);
                    model.controls.code.reportValidity(); return;
                }
                codes.add(code);
            }
            const ticket = serial;
            busy = true; update();
            try {
                const reviewed = await request('/sis/transcript-calculations/review/', 'POST', {
                    version: source.version, definition: read(), reason: reason.value.trim(),
                });
                if (!alive() || ticket !== serial) return;
                review = reviewed;
                consent.checked = false;
                proposal.replaceChildren(node('h3', {}, text.before), describe(review.before, levelLabel),
                    node('h3', {}, text.after), describe(review.definition, levelLabel),
                    node('div', { class: 'form-check mb-3' }, consent,
                        node('label', { class: 'form-check-label', for: consent.id }, text.consent)));
                proposal.append(confirm); consent.focus();
            } catch (error) { fail(error); }
            finally { busy = false; if (alive()) update(); }
        });
        const confirm = button(text.confirm, async () => {
            if (busy || !review || !consent.checked) return;
            original ??= { operation_id: review.operation_id, version: review.version, definition: review.definition,
                reason: review.reason, revision: review.revision, review_token: review.review_token };
            busy = true; update();
            try {
                await request('/sis/transcript-calculations/confirm/', 'POST', original);
                if (!alive()) return;
                notify(text.published); await open();
            } catch (error) { fail(error, true); }
            finally { busy = false; if (alive()) update(); }
        }, 'btn-primary');
        consent.addEventListener('change', update);
        fields.addEventListener('input', invalidate);
        fields.append(node('legend', { class: 'visually-hidden' }, text.title), profiles, add,
            field('transcript-calculation-reason', text.reason, reason));
        form.addEventListener('submit', event => event.preventDefault());
        form.append(fields, node('div', { class: 'inline-actions' }, reviewButton, reload), status, reference, proposal);
        body.append(node('p', {}, text.intro), node('p', { class: 'alert alert-info' }, text.setup_notice), version, form);
        source.definition.forEach(addProfile);
        update();
    }
    return { open };
};
