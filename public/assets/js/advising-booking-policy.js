/* Reviewed operational policy retains exact confirmation through its required current read. */
(() => {
    'use strict';
    let sequence = 0;
    window.createAdvisingBookingPolicy = ({ node, request, openDrawer, labels: t }) => {
        const endpoint = '/sis/advising-booking-policy/';
        let editor = null;
        function mount(container) {
            const root = node('section', { class: 'advising-booking-policy', 'aria-label': t.title });
            const status = node('p', { id: `booking-policy-status-${++sequence}`, role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true', tabindex: '-1', class: 'form-text text-break' });
            const output = node('div');
            let epoch = 0, busy = false, disposed = false, denied = false, current = null, draft = null, reviewed = null, pending = null, refused = false, needsRefresh = false;
            let historyPage = { before: null, stack: [] };
            const live = () => !disposed && !denied && window.privateWorkflowActive(root);
            const valid = ticket => live() && ticket === epoch;
            const announce = (key, alert = true) => { status.textContent = t[key]; status.setAttribute('role', alert ? 'alert' : 'status'); status.focus({ preventScroll: true }); };
            const button = (label, run, icon = 'arrow-right', primary = false) => {
                const control = node('button', { type: 'button', class: `btn mw-100 text-wrap ${primary ? 'btn-primary' : 'btn-outline-primary'}` }, node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
                control.addEventListener('click', () => {
                    if (!live() || !control.isConnected || control.disabled) return;
                    Promise.resolve().then(() => { if (live() && control.isConnected && !control.disabled) return run(); }).catch(() => { if (live()) announce('failure'); });
                }); return control;
            };
            const retry = button(t.retry, () => send(), 'arrow-clockwise');
            const check = button(t.check_receipt, () => readReceipt(pending.id, pending), 'search');
            root.append(node('h3', { class: 'h5' }, t.title), status, retry, check, output); container.append(root);
            function sync() {
                if (!live()) return;
                root.querySelectorAll('button').forEach(control => { control.disabled = busy || !!pending; });
                root.querySelectorAll('input,textarea,select').forEach(control => { control.disabled = !!pending; });
                if (refused) output.querySelector('[data-policy-confirm]')?.setAttribute('disabled', '');
                if (needsRefresh) output.querySelector('[data-policy-review]')?.setAttribute('disabled', '');
                retry.hidden = !pending; retry.disabled = busy; root.toggleAttribute('data-private-confirmation-pending', !!pending);
                check.hidden = !pending; check.disabled = busy;
            }
            function beforeLeave() {
                if (!live()) return true;
                if (pending) { announce('pending'); return false; }
                return !draft || window.confirm(t.leave);
            }
            function deny() {
                denied = true; epoch++; current = null; draft = null; reviewed = null; pending = null; historyPage = { before: null, stack: [] };
                root.replaceChildren(status); root.removeAttribute('data-private-confirmation-pending'); announce('denied');
            }
            const numeric = [['maximum_active', 1, 20], ['notice_minutes', 0, 43200], ['horizon_days', 1, 366]];
            const modes = ['student_class_mode', 'advisor_teaching_mode'];
            const reference = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
            const rulesValid = rules => rules && numeric.every(([key, min, max]) => Number.isInteger(rules[key]) && rules[key] >= min && rules[key] <= max) &&
                rules.notice_minutes < rules.horizon_days * 1440 && modes.every(key => !Object.hasOwn(rules, key) || ['allow', 'block'].includes(rules[key]));
            const rulesBody = rules => ({ maximum_active: rules.maximum_active, notice_minutes: rules.notice_minutes, horizon_days: rules.horizon_days,
                student_class_mode: rules.student_class_mode || 'allow', advisor_teaching_mode: rules.advisor_teaching_mode || 'allow' });
            const snapshotValid = snapshot => snapshot && Number.isSafeInteger(snapshot.revision) && snapshot.revision >= 0 && snapshot.revision <= 1000000 &&
                (snapshot.revision === 0 ? snapshot.publication_id === null : reference(snapshot.publication_id)) && rulesValid(snapshot.rules);
            const snapshotBody = snapshot => ({ publication_id: snapshot.publication_id, revision: snapshot.revision, rules: rulesBody(snapshot.rules) });
            const same = (left, right) => JSON.stringify(left) === JSON.stringify(right);
            const draftBody = value => ({ rules: rulesBody(value.rules), reason: value.reason });
            const reasonBody = value => value.replace(/^[ \t\r\n]+|[ \t\r\n]+$/g, '');
            const actions = (...controls) => node('div', { class: 'd-flex flex-wrap gap-2 mb-3' }, ...controls);
            const rules = (value, effective = false) => node('dl', { class: 'mb-0' }, ...numeric.flatMap(([key]) => [node('dt', { class: 'fw-semibold text-break' }, t[key]), node('dd', { class: 'mb-3' }, String(value[key]))]),
                ...modes.flatMap(key => effective || Object.hasOwn(value, key) ? [node('dt', { class: 'fw-semibold text-break' }, t[key]), node('dd', { class: 'mb-3' }, value[key] === 'block' ? t.class_block : t.class_allow)] : []));
            async function load(accepted = null) {
                if (!live() || busy || pending && pending !== accepted) return;
                const ticket = ++epoch; busy = true; sync(); status.textContent = t.loading; status.setAttribute('role', 'status');
                try {
                    const data = await request(endpoint + 'view/', 'POST', {});
                    if (!valid(ticket)) return;
                    if (!data || !snapshotValid(data.current) || !rulesValid(data.defaults)) { deny(); return; }
                    current = data; reviewed = null; refused = false; needsRefresh = false;
                    if (accepted) { pending = null; draft = null; }
                    render(accepted?.id);
                    if (accepted) announce('saved', false); else if (draft) announce('retained', false); else status.textContent = '';
                } catch (error) {
                    if (!valid(ticket)) return;
                    if ([401, 403, 404].includes(error.status)) deny(); else announce(accepted ? 'current_failed' : 'load_failed');
                } finally { busy = false; if (valid(ticket)) sync(); }
            }
            function render(savedId = null) {
                if (!live() || !current) return;
                const source = current;
                const values = draft?.rules || source.current.rules;
                const form = node('form', { class: 'border rounded bg-white p-3' }), inputs = {};
                for (const [key, min, max] of numeric) {
                    const id = `booking-policy-field-${++sequence}`;
                    const input = node('input', { id, name: key, type: 'number', min: String(min), max: String(max), step: '1', required: true, class: 'form-control' });
                    input.value = values[key]; inputs[key] = input;
                    form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, t[key]), input));
                }
                for (const [key, help] of [['student_class_mode', t.class_help], ['advisor_teaching_mode', t.teaching_help]]) {
                    const id = `booking-policy-mode-${++sequence}`, helpId = `${id}-help`;
                    const select = node('select', { id, name: key, class: 'form-select', 'aria-describedby': helpId, 'data-policy-help': helpId },
                        node('option', { value: 'allow' }, t.class_allow), node('option', { value: 'block' }, t.class_block)); select.value = values[key] || 'allow'; inputs[key] = select;
                    form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, t[key]), select, node('p', { id: helpId, class: 'form-text' }, help)));
                }
                const id = `booking-policy-reason-${++sequence}`;
                const reason = node('textarea', { id, name: 'reason', rows: '3', maxlength: '1000', required: true, class: 'form-control' }); reason.value = draft?.reason || '';
                const review = node('button', { type: 'submit', class: 'btn btn-primary', 'data-policy-review': '' }, t.review);
                form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, t.reason), reason), review);
                const capture = () => ({ rules: Object.fromEntries(Object.entries(inputs).map(([key, input]) => [key, input.tagName === 'SELECT' ? input.value : Number(input.value)])), reason: reason.value });
                form.addEventListener('input', event => {
                    if (!form.isConnected || !live() || current !== source) return;
                    event.target.removeAttribute('aria-invalid');
                    if (event.target.dataset.policyHelp) event.target.setAttribute('aria-describedby', event.target.dataset.policyHelp); else event.target.removeAttribute('aria-describedby');
                    draft = capture();
                });
                form.addEventListener('submit', event => { event.preventDefault(); if (form.isConnected && live() && current === source && form.reportValidity()) { draft = capture(); void reviewDraft(source, form, capture()); } });
                output.replaceChildren(node('p', { class: 'form-text' }, t.intro), node('p', { class: 'form-text' }, `${t.revision}: ${source.current.revision}`),
                    ...(savedId ? [referenceText(savedId)] : []),
                    ...(source.current.revision === 0 ? [node('p', { class: 'form-text' }, t.default_info)] : []), node('p', { class: 'form-text' }, t.ranges), actions(
                        button(t.refresh, () => load(), 'arrow-clockwise'), button(t.defaults, () => { draft = { rules: rulesBody(current.defaults), reason: reason.value }; render(); }, 'arrow-counterclockwise'),
                        button(t.history, () => history({ before: null, stack: [] }), 'clock-history'),
                        button(t.find_receipt, finder, 'search')),
                    ...(draft ? [node('aside', { class: 'border rounded bg-white p-3 mb-3', 'aria-label': t.before }, node('h4', { class: 'h6' }, t.before), rules(source.current.rules, true))] : []), form); sync();
            }
            async function reviewDraft(source, form, proposal) {
                if (!live() || busy || pending || needsRefresh) return;
                const original = structuredClone(draftBody(proposal)), ticket = ++epoch; busy = true; sync(); status.textContent = t.reviewing; status.setAttribute('role', 'status');
                try {
                    const data = await request(endpoint + 'review/', 'POST', { ...original.rules, reason: original.reason, version: source.current.revision });
                    if (!valid(ticket) || !form.isConnected || current !== source) return;
                    const captured = { rules: Object.fromEntries([...form.querySelectorAll('input,select')].map(input => [input.name, input.tagName === 'SELECT' ? input.value : Number(input.value)])), reason: form.querySelector('textarea').value };
                    if (!same(draftBody(captured), original)) { draft = captured; announce('changed'); return; }
                    if (!data || !reference(data.id) || data.version !== source.current.revision || !snapshotValid(data.before) || !same(snapshotBody(data.before), snapshotBody(source.current)) ||
                        !rulesValid(data.rules) || !same(rulesBody(data.rules), original.rules) || data.reason !== reasonBody(original.reason) || typeof data.review_token !== 'string' || !data.review_token) { deny(); return; }
                    reviewed = structuredClone(data); refused = false; drawConfirmation();
                } catch (error) {
                    if (!valid(ticket)) return;
                    if ([401, 403, 404].includes(error.status)) deny(); else {
                        needsRefresh = [409, 410].includes(error.status); announce(needsRefresh ? 'review_changed' : 'review_failed');
                        for (const field of Array.isArray(error.fields) ? error.fields : []) {
                            if (typeof field.field !== 'string') continue;
                            const input = form.querySelector(`[name="${CSS.escape(field.field)}"]`);
                            if (input) { input.setAttribute('aria-invalid', 'true'); input.setAttribute('aria-describedby', `${input.dataset.policyHelp || ''} ${status.id}`.trim()); }
                        }
                    }
                } finally { busy = false; if (live()) sync(); }
            }
            function drawConfirmation() {
                const proposal = reviewed;
                const confirm = button(t.confirm, () => {
                    if (busy || pending || refused || reviewed !== proposal) return;
                    pending = structuredClone({ id: proposal.id, version: proposal.version, ...rulesBody(proposal.rules), reason: proposal.reason, review_token: proposal.review_token }); sync(); void send();
                }, 'check2-circle', true); confirm.dataset.policyConfirm = '';
                const columns = node('div', { class: 'row g-3 mb-3' });
                for (const [title, value] of [[t.before, proposal.before.rules], [t.after, proposal.rules]]) columns.append(node('section', { class: 'col-12 col-lg-6' },
                    node('div', { class: 'border rounded bg-white p-3 h-100' }, node('h4', { class: 'h6' }, title), rules(value, true))));
                output.replaceChildren(node('h4', { class: 'h5' }, t.review), columns, referenceText(proposal.id),
                    node('p', { class: 'border rounded bg-white p-3 text-break', style: 'white-space:pre-wrap;overflow-wrap:anywhere' }, proposal.reason),
                    actions(confirm, button(t.keep, () => load(), 'arrow-left'))); status.textContent = ''; sync();
            }
            async function send() {
                if (!live() || busy || !pending) return;
                const command = pending, ticket = epoch; busy = true; sync(); status.textContent = t.saving; status.setAttribute('role', 'status');
                let accepted = false;
                try {
                    const saved = await request(endpoint + 'save/', 'POST', command);
                    if (!valid(ticket)) return;
                    if (saved?.id !== command.id || saved.revision !== command.version + 1) { deny(); return; }
                    accepted = true;
                }
                catch (error) {
                    if (!valid(ticket)) return;
                    if ([401, 403, 404].includes(error.status)) { deny(); return; }
                    if ([400, 409, 410, 422].includes(error.status)) { pending = null; refused = true; announce('refused'); } else announce('uncertain');
                } finally { busy = false; if (valid(ticket)) sync(); }
                if (accepted && valid(ticket)) await load(command);
            }
            const referenceText = id => node('p', { class: 'text-break' }, t.reference + ' ', node('code', {}, id));
            function finder() {
                if (!live() || busy || pending) return;
                const id = `booking-policy-reference-${++sequence}`;
                const input = node('input', { id, class: 'form-control', required: true, maxlength: '26',
                    autocomplete: 'off', spellcheck: 'false', pattern: '[0-7][0-9A-HJKMNP-TV-Z]{25}' });
                const form = node('form', { class: 'record-form' }, node('label', { for: id, class: 'form-label' }, t.reference),
                    input, actions(node('button', { type: 'submit', class: 'btn btn-primary' }, t.check_receipt),
                        button(t.back, render, 'arrow-left')));
                form.addEventListener('submit', event => {
                    event.preventDefault();
                    if (form.parentNode === output && form.reportValidity() && reference(input.value)) void readReceipt(input.value, null, input);
                });
                output.replaceChildren(node('h4', { class: 'h5' }, t.find_receipt), form);
                status.textContent = ''; input.focus();
            }
            async function readReceipt(id, command, input = null) {
                if (!live() || busy || pending !== command) return;
                const ticket = ++epoch; busy = true; sync();
                if (input) input.readOnly = true;
                status.textContent = t.loading_receipt; status.setAttribute('role', 'status');
                try {
                    const result = await request(endpoint + 'receipt/', 'POST', { id });
                    if (!valid(ticket)) return;
                    if (!snapshotValid(result) || result.publication_id !== id
                        || typeof result.at !== 'string' || !Number.isFinite(Date.parse(result.at))
                        || !snapshotValid(result.current) || result.current.revision < result.revision
                        || (result.current.revision === result.revision
                            ? !same(snapshotBody(result.current), snapshotBody(result)) : result.current.publication_id === id)
                        || command && (result.revision !== command.version + 1 || !same(rulesBody(result.rules), rulesBody(command)))) {
                        deny(); return;
                    }
                    if (command) { pending = draft = reviewed = null; refused = needsRefresh = false; }
                    const heading = node('h4', { class: 'h5', tabindex: '-1' }, t.saved_receipt);
                    output.replaceChildren(heading, referenceText(id), node('p', {}, result.at),
                        node('h5', { class: 'h6' }, `${t.original_rules} · ${t.revision} ${result.revision}`), rules(result.rules),
                        node('h5', { class: 'h6' }, `${t.before} · ${t.revision} ${result.current.revision}`), rules(result.current.rules),
                        actions(button(t.back, () => load(), 'arrow-left')));
                    status.textContent = ''; heading.focus();
                } catch (error) {
                    if (valid(ticket)) {
                        if ([401, 403].includes(error.status)) deny();
                        else announce('receipt_failed');
                    }
                } finally {
                    busy = false;
                    if (valid(ticket)) { if (input) input.readOnly = false; sync(); }
                }
            }
            async function history(target = historyPage) {
                if (!live() || busy || pending) return;
                const ticket = ++epoch; busy = true; sync(); status.textContent = t.loading_history; status.setAttribute('role', 'status');
                try {
                    const data = await request(endpoint + 'history/', 'POST', { before: target.before });
                    if (!valid(ticket)) return;
                    if (!data || data.before !== target.before || !Array.isArray(data.items) || data.items.length > 10 ||
                        (data.next_before !== null && (data.items.length !== 10 || data.next_before !== data.items.at(-1)?.revision)) ||
                        new Set(data.items.map(item => item?.id)).size !== data.items.length ||
                        !data.items.every((item, index) => item && reference(item.id) && Number.isSafeInteger(item.revision)
                            && item.revision >= 1 && item.revision < (data.items[index - 1]?.revision ?? target.before ?? 1000001)
                            && rulesValid(item.rules) && typeof item.reason === 'string' && typeof item.at === 'string')) { deny(); return; }
                    historyPage = { ...target, stack: [...target.stack] };
                    output.replaceChildren(node('h4', { class: 'h5' }, t.history), actions(button(t.back, () => load(), 'arrow-left'), button(t.refresh_history, () => history(), 'arrow-clockwise')));
                    for (const item of data.items) output.append(node('article', { class: 'border rounded bg-white p-3 mb-3 text-break' }, node('h5', { class: 'h6' }, `${t.revision} ${item.revision} · ${item.at}`), referenceText(item.id), rules(item.rules),
                        node('p', { style: 'white-space:pre-wrap;overflow-wrap:anywhere' }, item.reason)));
                    if (!data.items.length) output.append(node('p', {}, t.empty));
                    output.append(actions(...(historyPage.stack.length ? [button(t.previous, () => history({ before: historyPage.stack.at(-1), stack: historyPage.stack.slice(0, -1) }), 'arrow-left')] : []),
                        ...(data.next_before ? [button(t.more, () => history({ before: data.next_before, stack: [...historyPage.stack, historyPage.before] }))] : [])));
                    status.textContent = '';
                } catch (error) { if (valid(ticket)) { if ([401, 403, 404].includes(error.status)) deny(); else announce('history_failed'); } }
                finally { busy = false; if (valid(ticket)) sync(); }
            }
            const surface = root.closest('dialog, .offcanvas, .modal');
            const hiding = event => { if (live() && !beforeLeave()) event.preventDefault(); };
            const cancelling = event => { if (live() && !beforeLeave()) { event.preventDefault(); event.stopImmediatePropagation(); } };
            const navigation = event => { if (live() && pending && event.target.closest?.('button, a[href], input, select') && !root.contains(event.target)) { event.preventDefault(); event.stopImmediatePropagation(); announce('pending'); } };
            const unloading = event => { if (live() && (pending || draft)) { event.preventDefault(); event.returnValue = ''; } };
            function exit() {
                disposed = true; epoch++; current = null; draft = null; reviewed = null; pending = null; historyPage = { before: null, stack: [] }; root.replaceChildren(); root.removeAttribute('data-private-confirmation-pending');
                observer.disconnect(); surface?.removeEventListener('hide.bs.offcanvas', hiding); surface?.removeEventListener('hide.bs.modal', hiding); surface?.removeEventListener('cancel', cancelling, true);
                document.removeEventListener('click', navigation, true); window.removeEventListener('beforeunload', unloading); window.removeEventListener('pagehide', exit);
            }
            const observer = new MutationObserver(() => { if (!root.isConnected) exit(); }); observer.observe(document.body, { childList: true, subtree: true });
            surface?.addEventListener('hide.bs.offcanvas', hiding); surface?.addEventListener('hide.bs.modal', hiding); surface?.addEventListener('cancel', cancelling, true);
            document.addEventListener('click', navigation, true); window.addEventListener('beforeunload', unloading); window.addEventListener('pagehide', exit);
            output.append(button(t.refresh, () => load(), 'arrow-clockwise')); void load(); return { beforeLeave, destroy: exit };
        }
        return { open() {
            if (editor && !editor.beforeLeave()) return;
            editor?.destroy(); editor = mount(openDrawer(t.title));
        } };
    };
})();
