/* Current load and retained determinations share recoverable private reads. */
window.createEnrollmentLoadReview = function (ui) {
    'use strict';
    const { node, request, task, historyCheckLabels: labels = {} } = ui;
    const policyLabels = JSON.parse(document.getElementById('enrollment-load-labels').textContent);
    const t = (key, values = {}) => policyLabels[key].replace(/\{([a-z_]+)\}/g, (_, key) => String(values[key] ?? ''));
    const dates = new Intl.DateTimeFormat(undefined, { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZoneName: 'short' });
    const publication = policy => t('publication', { version: policy.publication_version, date: dates.format(new Date(policy.published_at)) });
    const threshold = band => t('threshold', { label: band.label, credits: credits(band.min_credits_milli) });
    const policyBasis = policy => node('div', { class: 'small mb-2' },
        node('p', { class: 'mb-1' }, policy.basis === 'selected_publication' ? policyLabels.selected
            : policy.basis === 'current_policy' ? policyLabels.effective : policyLabels.unrecorded),
        policy.publication_version ? node('p', { class: 'mb-1 text-break' }, publication(policy)) : null);
    const credits = milli => (milli / 1000).toLocaleString(undefined, { maximumFractionDigits: 3 });
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = value => typeof value === 'string' && value.length <= 2000;
    const integer = value => Number.isSafeInteger(value) && value >= 0 && value <= 2147483646;
    const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
        && Number.isFinite(Date.parse(value)) && new Date(value).toISOString().slice(0, 10) === value;
    const instant = value => text(value) && Number.isFinite(Date.parse(value));
    const bands = definition => definition && Array.isArray(definition.bands) && definition.bands.length > 0 && definition.bands.length <= 12
        && definition.bands.every((band, index, all) => band && text(band.label) && integer(band.min_credits_milli)
            && band.min_credits_milli <= 1000000 && (index === 0 ? band.min_credits_milli === 0 : band.min_credits_milli > all[index - 1].min_credits_milli));
    const classification = value => value === null || value && text(value.label);
    const policy = value => value && ['global', 'program'].includes(value.source) && bands(value.definition)
        && (value.basis === undefined || ['current_policy', 'selected_publication'].includes(value.basis)
            && integer(value.publication_version) && value.publication_version > 0 && instant(value.published_at));
    const cursor = (next, after, stack) => next === null || id(next) && next !== after && !stack.includes(next);
    let sequence = 0;
    return function mount(container, base, { canDetermine = false, canSelectPolicy = false, canReadDeterminations = true, correctCredits = null, checkDetermination = null, initialHistory = null } = {}) {
        const root = node('section', { class: 'surface border rounded p-3 my-3 text-break', 'aria-label': t('load_title') });
        container.append(root);
        let serial = 0, disposed = false, seen = false, workingTerm = null;
        const termViews = { current: { search: '', draft: '', after: null, stack: [] }, recorded: initialHistory?.terms || { search: '', draft: '', after: null, stack: [] } };
        const drafts = new Map();
        const status = node('p', { role: 'status', 'aria-live': 'polite', tabindex: '-1' });
        const surface = root.closest('.offcanvas, .modal, dialog');
        const live = () => {
            const active = !disposed && window.privateWorkflowActive(root) && !root.closest('[hidden], [inert]') && (!ui.isCurrent || ui.isCurrent());
            if (active) seen = true; return active;
        };
        const alive = token => live() && token === serial;
        function dispose(clear = true) {
            if (disposed) return;
            disposed = true; serial++; drafts.clear(); workingTerm = null;
            termViews.current = termViews.recorded = null; observer.disconnect();
            root.removeAttribute('data-private-confirmation-pending');
            if (clear) root.replaceChildren();
            surface?.removeEventListener('hide.bs.offcanvas', leaving); surface?.removeEventListener('hide.bs.modal', leaving);
            surface?.removeEventListener('hidden.bs.offcanvas', exited); surface?.removeEventListener('hidden.bs.modal', exited);
            document.removeEventListener('click', navigating, true); window.removeEventListener('pagehide', exited); window.removeEventListener('beforeunload', unloading);
        }
        function deny() {
            if (!live()) return;
            root.replaceChildren(status); announce(decisions.labels.denied, true); ui.onDenied?.(); dispose(false);
        }
        const decisions = window.createPrivateDecisionControls({ node, task, root, status, onDenied: () => { ui.onDenied?.(); dispose(false); } });
        function announce(message, alert = false) {
            status.textContent = message; status.setAttribute('role', alert ? 'alert' : 'status');
            if (alert && live()) status.focus({ preventScroll: true });
        }
        const button = (label, run, valid = () => true) => {
            const token = serial;
            const control = node('button', { type: 'button', class: 'btn btn-outline-primary campus-button secondary mw-100 text-wrap' }, label);
            control.addEventListener('click', () => {
                if (alive(token) && control.isConnected && !control.matches(':disabled') && !control.closest('[hidden], [inert]') && !decisions.pending && valid()) {
                    task(async () => { if (alive(token) && control.isConnected && valid()) return run(); }, control);
                }
            }); return control;
        };
        function mayLeave() { if (!live() || !decisions.pending) return true; announce(t('load_pending'), true); return false; }
        const leaving = event => { if (!mayLeave()) event.preventDefault(); };
        const navigating = event => { if (event.target.closest?.('a[href]') && !mayLeave()) { event.preventDefault(); event.stopImmediatePropagation(); } };
        const unloading = event => { if (!mayLeave()) { event.preventDefault(); event.returnValue = ''; } };
        const exited = () => dispose();
        const observer = new MutationObserver(() => { if (!root.isConnected || seen && !live()) dispose(); });
        observer.observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'hidden', 'inert', 'open'] });
        surface?.addEventListener('hide.bs.offcanvas', leaving); surface?.addEventListener('hide.bs.modal', leaving);
        surface?.addEventListener('hidden.bs.offcanvas', exited); surface?.addEventListener('hidden.bs.modal', exited);
        document.addEventListener('click', navigating, true); window.addEventListener('pagehide', exited); window.addEventListener('beforeunload', unloading);
        const heading = value => node('h2', { class: 'h5', tabindex: '-1' }, value);
        const actions = (...children) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...children);
        async function read(path, body, valid, present, retry, retryLabel, returns = [], setup = () => []) {
            if (!live() || !mayLeave()) return;
            const token = ++serial, again = button(t(retryLabel), retry);
            root.replaceChildren(status, ...setup(token), actions(again, ...returns.map(([label, run]) => button(t(label), run))));
            announce(t('load_loading')); again.disabled = true;
            try {
                const data = await request(base + path, 'POST', structuredClone(body));
                if (!alive(token)) return;
                if (!valid(data)) { deny(); return; }
                present(data, token); announce('');
            } catch (error) {
                if (!alive(token)) return;
                if ([401, 403, 404].includes(error.status)) deny();
                else announce(t([400, 409, 410, 422].includes(error.status) ? 'load_fresh' : 'load_failed'), true);
            } finally { if (alive(token)) again.disabled = false; }
        }
        function home() {
            if (!live() || !mayLeave()) return;
            ++serial;
            const title = heading(t('load_title'));
            root.replaceChildren(status, title, button(t('load_open'), () => choose())); announce('');
            if (canReadDeterminations) root.append(button(t('load_records'), () => choose(null, true)));
            title.focus({ preventScroll: true });
        }
        function choose(source = null, records = false) {
            if (!live() || !mayLeave()) return;
            source ??= termViews[records ? 'recorded' : 'current'];
            if (source.stack.length >= 50) { announce(t('load_page_limit'), true); return; }
            const snapshot = { ...source, stack: [...source.stack] }, mode = records ? 'recorded' : 'current';
            termViews[mode] = snapshot;
            let form, input;
            return read('terms/', { search: snapshot.search, after: snapshot.after, ...(records ? { for_records: true } : {}) }, data => data
                && Array.isArray(data.items) && data.items.length <= 20 && cursor(data.next_after, snapshot.after, snapshot.stack)
                && new Set(data.items.map(term => term?.id)).size === data.items.length
                && data.items.every(term => term && id(term.id) && text(term.code) && date(term.starts_on) && date(term.ends_on) && term.starts_on <= term.ends_on), data => {
                    const title = heading(t(records ? 'load_recorded_terms' : 'load_title'));
                    root.replaceChildren(status, title, form);
                    for (const term of data.items) root.append(node('div', { class: 'mb-2' }, button(`${term.code} · ${term.starts_on}–${term.ends_on}`, () => records ? history(term) : reviewLoad(term))));
                    if (!data.items.length) root.append(node('p', {}, t('load_no_terms')));
                    const navigation = actions();
                    if (snapshot.stack.length) navigation.append(button(t('load_previous_terms'), () => choose({ ...snapshot, after: snapshot.stack.at(-1), stack: snapshot.stack.slice(0, -1) }, records)));
                    if (data.next_after) navigation.append(button(t('load_more_terms'), () => choose({ ...snapshot, after: data.next_after, stack: [...snapshot.stack, snapshot.after] }, records)));
                    navigation.append(button(t('load_home'), home)); root.append(navigation); input.focus({ preventScroll: true });
                }, () => choose(snapshot, records), 'load_retry_terms', [['load_home', home]], token => {
                    const identity = `load-term-${++sequence}`;
                    input = node('input', { id: identity, type: 'search', maxlength: '80', class: 'form-control', value: snapshot.draft });
                    input.addEventListener('input', () => { if (alive(token)) snapshot.draft = input.value; });
                    form = node('form', { class: 'mb-3' }, node('label', { for: identity, class: 'form-label' }, t('load_find_term')), input,
                        node('button', { type: 'submit', class: 'btn btn-primary campus-button mt-2' }, t('load_search')));
                    form.addEventListener('submit', event => { event.preventDefault(); if (alive(token) && form.reportValidity()) task(() => { if (alive(token) && form.isConnected) return choose({ search: input.value.trim(), draft: input.value, after: null, stack: [] }, records); }); });
                    return [form];
                });
        }
        const validReview = (data, term) => data && ['ready', 'not_registered', 'needs_review', 'limited'].includes(data.status)
            && data.term && text(data.term.code) && (data.term.id === undefined || data.term.id === term.id)
            && data.program && text(data.program.code) && text(data.program.title) && classification(data.classification)
            && Array.isArray(data.items) && data.items.length <= 200 && data.items.every(item => item && text(item.course_code) && text(item.course_title)
                && (item.credits_milli === null || integer(item.credits_milli)) && (item.enrollment_id === undefined || id(item.enrollment_id)) && (item.section_id === undefined || id(item.section_id)))
            && (['needs_review', 'limited'].includes(data.status) ? data.credits_milli === null && data.classification === null
                : integer(data.credits_milli) && data.items.every(item => integer(item.credits_milli))
                    && data.credits_milli === data.items.reduce((sum, item) => sum + item.credits_milli, 0)
                    && (data.status === 'not_registered' ? data.items.length === 0 && data.classification === null : data.items.length > 0));
        function reviewLoad(term, observed = null) {
            const present = data => {
                workingTerm = term;
                const title = heading(t('load_review_title', { term: data.term.code }));
                const message = data.status === 'limited' ? t('load_limited') : data.status === 'needs_review' ? t('load_needs_review')
                    : data.status === 'not_registered' ? t('load_not_registered') : t('load_total', { credits: credits(data.credits_milli), classification: data.classification?.label || t('load_unclassified') });
                root.replaceChildren(status, title, node('p', { class: 'fw-semibold' }, message),
                    node('p', { class: 'form-text campus-muted' }, t('load_program', { code: data.program.code, title: data.program.title })),
                    node('p', { class: 'form-text campus-muted' }, t('load_notice')));
                if (['global', 'program'].includes(data.policy?.source)) root.append(node('p', { class: 'form-text campus-muted' }, t(data.policy.source === 'program' ? 'load_program_policy' : 'load_global_policy')));
                const list = node('ul', { class: 'list-unstyled' });
                for (const item of data.items) {
                    const row = node('li', { class: 'border-bottom py-2' }, t('load_item', { code: item.course_code, title: item.course_title,
                        credits: item.credits_milli === null ? t('load_unknown') : t('load_credits', { credits: credits(item.credits_milli) }) }));
                    if (correctCredits && item.enrollment_id && item.section_id) row.append(button(t('load_correct', { code: item.course_code }), () => { ++serial; return correctCredits(root, item, () => reviewLoad(term)); }));
                    list.append(row);
                }
                root.append(list, actions(button(t('load_refresh'), () => reviewLoad(term)), button(t('load_change_term'), () => choose())));
                if (canReadDeterminations) root.append(button(t('load_term_records'), () => history(term)));
                if (canDetermine && data.term_timing === 'current' && ['ready', 'not_registered'].includes(data.status)) determinationForm(term, data);
                title.focus({ preventScroll: true });
            };
            if (observed) {
                if (!live() || !mayLeave()) return; ++serial;
                if (!validReview(observed, term)) return deny(); present(observed); announce(''); return;
            }
            return read('review/', { term_id: term.id }, data => validReview(data, term), present, () => reviewLoad(term), 'load_retry_review',
                [['load_change_term', () => choose()], ...(canReadDeterminations ? [['load_term_records', () => history(term)]] : []), ['load_home', home]]);
        }
        const validHistory = (data, term, after, stack) => data && Array.isArray(data.items) && data.items.length <= 10 && cursor(data.next_after, after, stack)
            && new Set(data.items.filter(item => item?.id !== undefined).map(item => item.id)).size === data.items.filter(item => item?.id !== undefined).length
            && data.items.every(item => item && (item.id === undefined || id(item.id)) && item.term && text(item.term.code)
                && (item.term.id === undefined || item.term.id === term.id) && item.program && text(item.program.code) && text(item.program.title)
                && date(item.as_of_date) && instant(item.recorded_at) && integer(item.credits_milli) && integer(item.enrollment_count)
                && item.enrollment_count <= 50 && classification(item.classification) && policy(item.policy));
        function history(term, after = null, stack = [], observed = null) {
            if (!live() || !mayLeave()) return;
            if (stack.length >= 50) { announce(t('load_page_limit'), true); return; }
            const snapshot = { term, after, stack: [...stack] };
            const present = data => {
                const title = heading(t('load_history_title', { term: term.code }));
                root.replaceChildren(status, title, node('p', { class: 'form-text campus-muted' }, t('load_history_notice')));
                for (const item of data.items) {
                    const details = node('details', {}, node('summary', {}, t('load_basis')),
                        node('p', {}, t('load_history_program', { code: item.program.code, title: item.program.title, scope: item.policy.source === 'program' ? policyLabels.program : policyLabels.global })),
                        policyBasis(item.policy), node('ul', {}, ...item.policy.definition.bands.map(band => node('li', {}, threshold(band)))), node('p', { class: 'form-text' }, t('load_sources_private')));
                    root.append(node('article', { class: 'border rounded p-3 my-2' },
                        node('h3', { class: 'h6' }, t('load_history_item', { date: item.as_of_date, credits: credits(item.credits_milli), classification: item.classification?.label || policyLabels.not_registered })),
                        node('p', {}, t('load_history_recorded', { date: item.recorded_at, count: item.enrollment_count })), details,
                        checkDetermination && item.id ? button(labels.check_load || t('load_check'), () => { ++serial; return checkDetermination(item.id, { ...snapshot, terms: structuredClone(termViews.recorded) }); }) : null));
                }
                if (!data.items.length) root.append(node('p', {}, t('load_history_empty')));
                const navigation = actions();
                if (stack.length) navigation.append(button(t('load_newer'), () => history(term, stack.at(-1), stack.slice(0, -1))));
                if (data.next_after) navigation.append(button(t('load_older'), () => history(term, data.next_after, [...stack, after])));
                navigation.append(button(t('load_history_refresh'), () => history(term, after, stack)), button(t('load_change_recorded_term'), () => choose(null, true)));
                if (workingTerm?.id === term.id) navigation.append(button(t('load_back_review'), () => reviewLoad(term)));
                navigation.append(button(t('load_home'), home)); root.append(navigation); title.focus({ preventScroll: true });
            };
            if (observed) { ++serial; if (!validHistory(observed, term, after, stack)) return deny(); present(observed); announce(''); return; }
            return read('determinations/', { term_id: term.id, after }, data => validHistory(data, term, after, stack), present,
                () => history(term, after, stack), 'load_retry_history', [['load_change_recorded_term', () => choose(null, true)], ['load_home', home],
                    ...(workingTerm?.id === term.id ? [['load_back_review', () => reviewLoad(term)]] : [])]);
        }
        function determinationForm(term, working) {
            const identity = `load-determination-${++sequence}`;
            const draft = drafts.get(term.id) || { reason: '', selection: null, publication: null, page: { source: 'global', cursor: null, stack: [] } };
            drafts.set(term.id, draft);
            const editorToken = serial;
            let selection = draft.selection, selectionPage = 0;
            const input = node("textarea", { id: identity, class: "form-control", required: true, maxlength: "1000" });
            input.value = draft.reason;
            input.addEventListener('input', () => { if (alive(editorToken)) draft.reason = input.value; });
            const submit = node('button', { type: 'submit', class: 'btn btn-primary mt-2' }, t('load_record_review'));
            const chosen = node('div', { role: 'status', class: 'mb-2' });
            const chooser = node('div', { class: 'border rounded p-3 mb-3', hidden: true });
            const controls = node('fieldset', { class: 'border-0 p-0 m-0' },
                node('legend', { class: 'h6' }, policyLabels.policy), chosen);
            function currentPolicy(resetPage = true) {
                if (resetPage) draft.page = { source: 'global', cursor: null, stack: [] };
                ++selectionPage;
                selection = draft.selection = draft.publication = null;
                chooser.hidden = true;
                submit.disabled = false;
                chosen.replaceChildren(node('p', { class: 'mb-1' }, policyLabels.current),
                    node('p', { class: 'form-text' }, policyLabels.current_help));
            }
            async function publications(source = 'global', cursor = null, stack = []) {
                if (!alive(editorToken) || !controls.isConnected || form.hidden || decisions.pending) return;
                if (stack.length >= 50) { announce(t('load_page_limit'), true); return; }
                draft.page = { source, cursor, stack: [...stack] };
                const pageToken = ++selectionPage;
                const rootToken = serial;
                chooser.hidden = false;
                submit.disabled = true;
                const pageCurrent = () => alive(rootToken) && pageToken === selectionPage && chooser.isConnected && !chooser.hidden;
                const pageButton = (label, run) => button(label, run, pageCurrent);
                const close = () => {
                    if (!pageCurrent()) return;
                    ++selectionPage;
                    chooser.hidden = true;
                    submit.disabled = false;
                    input.focus();
                };
                chooser.replaceChildren(node('p', { role: 'status' }, policyLabels.loading), pageButton(policyLabels.close, close));
                let data;
                try {
                    data = await request(`${base}policy-choices/`, 'POST', { source, cursor });
                } catch (error) {
                    if (pageCurrent()) {
                        if ([401, 403, 404].includes(error.status)) { deny(); return; }
                        chooser.replaceChildren(node('p', { role: 'alert' }, policyLabels.failed),
                            pageButton(policyLabels.retry, () => publications(source, cursor, stack)), pageButton(policyLabels.close, close));
                    }
                    return;
                }
                if (!pageCurrent()) return;
                if (!data || data.source !== source || !Array.isArray(data.items) || data.items.length > 20
                    || !data.items.every(item => item && id(item.version_id) && integer(item.publication_version) && item.publication_version > 0
                        && instant(item.published_at) && (item.definition === null || bands(item.definition)))
                    || new Set(data.items.map(item => item.version_id)).size !== data.items.length
                    || !(data.next_cursor === null || typeof data.next_cursor === 'string' && data.next_cursor.length > 0 && data.next_cursor.length <= 8192
                        && data.next_cursor !== cursor && !stack.includes(data.next_cursor))) { deny(); return; }
                const scopeId = `${identity}-scope`;
                const scope = node('select', { id: scopeId, class: 'form-select mb-3' },
                    node('option', { value: 'global' }, policyLabels.global), node('option', { value: 'program' }, policyLabels.program));
                scope.value = source;
                scope.addEventListener('change', () => { if (pageCurrent()) task(() => { if (pageCurrent()) return publications(scope.value); }); });
                chooser.replaceChildren(node('label', { for: scopeId, class: 'form-label' }, policyLabels.source), scope,
                    node('p', { class: 'form-text' }, policyLabels.selection_help));
                for (const item of data.items) {
                    const card = node('article', { class: 'border rounded p-3 my-2 text-break' },
                        node('h4', { class: 'h6' }, publication(item)));
                    if (item.definition) {
                        card.append(node('ul', {}, ...item.definition.bands.map(band => node('li', {}, threshold(band)))),
                            pageButton(policyLabels.pick.replace('{version}', item.publication_version), () => {
                                ++selectionPage;
                                selection = draft.selection = { source, version_id: item.version_id };
                                draft.publication = structuredClone(item);
                                chosen.replaceChildren(node('p', { class: 'mb-1' }, policyLabels.selected),
                                    node('p', { class: 'mb-1 text-break' }, `${policyLabels[source]} · ${publication(item)}`),
                                    node('ul', {}, ...item.definition.bands.map(band => node('li', {}, threshold(band)))));
                                chooser.hidden = true;
                                submit.disabled = false;
                                input.focus();
                            }));
                    } else card.append(node('p', { class: 'form-text' }, policyLabels.cleared));
                    chooser.append(card);
                }
                if (!data.items.length) chooser.append(node('p', { role: 'status' }, policyLabels.empty));
                const navigation = node('div', { class: 'd-flex flex-wrap gap-2' });
                if (stack.length) navigation.append(pageButton(policyLabels.previous, () => publications(source, stack.at(-1), stack.slice(0, -1))));
                if (data.next_cursor) navigation.append(pageButton(policyLabels.more, () => publications(source, data.next_cursor, [...stack, cursor])));
                navigation.append(pageButton(policyLabels.close, close));
                chooser.append(navigation);
                scope.focus();
            }
            const pick = button(policyLabels.select, () => publications(draft.page.source, draft.page.cursor, draft.page.stack));
            if (canSelectPolicy) controls.append(node('div', { class: 'd-flex flex-wrap gap-2 mb-3' }, pick,
                button(policyLabels.current, () => { currentPolicy(); input.focus(); })));
            controls.append(chooser, node("label", { for: identity, class: "form-label" }, t('load_record_reason')), input,
                node("p", { class: "form-text" }, policyLabels.record_help), submit);
            const form = node("form", { class: "mt-3" }, controls);
            if (selection && draft.publication) {
                chosen.replaceChildren(node('p', {}, policyLabels.selected), node('p', {}, `${policyLabels[selection.source]} · ${publication(draft.publication)}`),
                    node('ul', {}, ...draft.publication.definition.bands.map(band => node('li', {}, threshold(band)))));
            } else currentPolicy(false);
            form.addEventListener("submit", event => {
                event.preventDefault();
                if (!alive(editorToken) || !form.isConnected || form.hidden || controls.disabled || !chooser.hidden || decisions.pending) return;
                task(async () => {
                    if (!alive(editorToken) || !form.isConnected || form.hidden || controls.disabled || !form.reportValidity()) return;
                    const token = serial;
                    ++selectionPage;
                    const reviewedSelection = selection ? { ...selection } : null;
                    controls.disabled = true;
                    let review;
                    try {
                        review = await request(`${base}record-review/`, 'POST', { term_id: term.id, reason: input.value, policy_selection: reviewedSelection });
                    } catch (error) {
                        if (alive(token)) {
                            if ([401, 403, 404].includes(error.status)) deny();
                            else announce(t('load_record_failed'), true);
                        }
                        return;
                    } finally {
                        if (alive(token)) controls.disabled = false;
                    }
                    if (!alive(token)) return;
                    if (!review || !id(review.operation_id) || typeof review.revision !== 'string' || !/^[a-f0-9]{64}$/.test(review.revision)
                        || !text(review.reason) || review.reason !== input.value.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, '')
                        || typeof review.review_token !== 'string' || !review.review_token || review.review_token.length > 8192
                        || !review.result || !date(review.result.as_of_date) || !integer(review.result.credits_milli)
                        || !integer(review.result.enrollment_count) || !classification(review.result.classification) || !policy(review.result.policy)
                        || !review.result.term || !text(review.result.term.code) || review.result.term.id !== undefined && review.result.term.id !== term.id
                        || !Array.isArray(review.result.items) || review.result.items.length > 50
                        || !review.result.items.every(item => item && text(item.course_code) && text(item.course_title) && integer(item.credits_milli))) { deny(); return; }
                    form.hidden = true;
                    const result = review.result;
                    const format = (key, values) => policyLabels[key].replace(/\{([a-z_]+)\}/g, (_, name) => String(values[name] ?? ''));
                    const confirmation = node("div", { class: "mt-3", role: "region", "aria-label": policyLabels.record_region },
                        node("h3", { class: "h6" }, policyLabels.record_heading),
                        node("p", {}, format('record_summary', { term: result.term.code, date: result.as_of_date,
                            credits: credits(result.credits_milli), classification: result.classification?.label || policyLabels.not_registered })),
                        node("p", {}, format('record_source', { scope: result.policy.source === 'program' ? policyLabels.program : policyLabels.global, count: result.enrollment_count })),
                        policyBasis(result.policy),
                        node("details", {}, node("summary", {}, policyLabels.record_details),
                            node("ul", {}, ...result.policy.definition.bands.map(band => node("li", {}, threshold(band)))),
                            node("ul", {}, ...result.items.map(item => node("li", {}, format('record_item', { code: item.course_code, title: item.course_title, credits: credits(item.credits_milli) }))))),
                        node("p", { class: 'text-break', style: "white-space: pre-wrap" }, review.reason));
                    const revise = button(policyLabels.record_revise, () => {
                        reviewLoad(term, working); root.querySelector('textarea')?.focus({ preventScroll: true });
                    });
                    confirmation.append(revise); root.append(confirmation);
                    const command = structuredClone({ term_id: term.id, operation_id: review.operation_id, revision: review.revision,
                        reason: review.reason, review_token: review.review_token, policy_selection: reviewedSelection });
                    const confirm = decisions.mount(confirmation, { label: policyLabels.record_confirm,
                        beforeConfirm: () => alive(token) && confirmation.isConnected,
                        revise: [...root.querySelectorAll('button')], commit: async () => {
                            if (!alive(token)) return null;
                            root.setAttribute('data-private-confirmation-pending', '');
                            try {
                                const accepted = await request(`${base}record-confirm/`, 'POST', structuredClone(command));
                                if (!alive(token)) return null;
                                if (!accepted || accepted.status !== 'recorded' || accepted.operation_id !== command.operation_id) {
                                    throw Object.assign(new Error(), { status: 403 });
                                }
                                try {
                                    const page = await request(`${base}determinations/`, 'POST', { term_id: term.id, after: null });
                                    if (!alive(token)) return null;
                                    if (!validHistory(page, term, null, [])) throw Object.assign(new Error(), { status: 403 });
                                    return page;
                                } catch (error) { if (![401, 403, 404].includes(error.status)) error.status = 503; throw error; }
                            } catch (error) {
                                if (alive(token) && [400, 401, 403, 404, 409, 410, 422].includes(error.status)) root.removeAttribute('data-private-confirmation-pending');
                                throw error;
                            }
                        }, saved: observed => {
                            if (alive(token)) { drafts.delete(term.id); root.removeAttribute('data-private-confirmation-pending'); return history(term, null, [], observed); }
                        },
                    });
                    confirm.focus();
                }, submit);
            });
            root.append(form);
        }
        root.append(status, heading(t('load_title')), button(t('load_open'), () => choose()));
        if (canReadDeterminations) root.append(button(t('load_records'), () => choose(null, true)));
        if (initialHistory) task(() => history(initialHistory.term, initialHistory.after, initialHistory.stack));
        return root;
    };
};

window.createWorkspaceEnrollmentLoad = function (ui) {
    "use strict";
    const { node, request, task, openDrawer, can } = ui;
    const mount = window.createEnrollmentLoadReview(ui);
    const button = (label, run, style = "btn-outline-primary") => node("button", { type: "button", class: `btn ${style}`,
        onclick: event => task(run, event.currentTarget) }, label);
    const field = (label, input) => node("div", { class: "mb-3" }, node("label", { for: input.id, class: "form-label" }, label), input);
    const showBands = definition => definition === null ? "No separate credit bands" : definition.bands.map((b, i, all) =>
        `${b.label}: ${b.min_credits_milli / 1000}${all[i + 1] ? ` to under ${all[i + 1].min_credits_milli / 1000}` : " or more"} credits`).join("; ");
    const registeredCredits = window.createRegisteredCreditCorrection(ui);

    async function programs(search = "", after = null, stack = []) {
        const body = openDrawer("Program load policies", "INSTITUTION SETUP");
        const page = await request("/sis/enrollment-load/policy/programs/", "POST", { search, after });
        if (!body.isConnected) return;
        const input = node("input", { id: "load-program-search", class: "form-control", type: "search", maxlength: "80", value: search });
        const form = node("form", {}, field("Find a program", input), node("button", { type: "submit", class: "btn btn-primary" }, "Search"));
        form.addEventListener("submit", event => { event.preventDefault(); task(() => programs(input.value)); });
        body.append(form);
        for (const item of page.items) body.append(node("div", { class: "my-2" }, button(`${item.code} · ${item.title}`, () => policy(item.id))));
        if (!page.items.length) body.append(node("p", { role: "status" }, "No programs match."));
        if (stack.length) body.append(button("Previous programs", () => programs(search, stack.at(-1), stack.slice(0, -1))));
        if (page.next_after) body.append(button("More programs", () => programs(search, page.next_after, [...stack, after])));
        body.append(button("Institution policy", () => policy()));
    }
    async function policy(program = null) {
        const waiting = openDrawer("Enrollment load policy", "INSTITUTION SETUP");
        const saved = await request("/sis/enrollment-load/policy/view/", "POST", { program_id: program });
        if (!waiting.isConnected) return;
        let enabled = saved.state.definition !== null;
        let rows = (saved.state.definition?.bands || saved.global.definition?.bands || [{ code: "", label: "", min_credits_milli: 0 }])
            .map(b => ({ code: b.code, label: b.label, minimum: String(b.min_credits_milli / 1000) }));
        let reason = "";
        function render() {
            const body = openDrawer("Enrollment load policy", saved.program ? `${saved.program.code} · ${saved.program.title}` : "INSTITUTION POLICY");
            const checkbox = node("input", { id: "load-enabled", type: "checkbox", class: "form-check-input", checked: enabled });
            const cards = node("div"), reasonInput = node("textarea", { id: "load-reason", class: "form-control", required: true, maxlength: "1000" }, reason);
            const form = node("form", {}, node("p", { class: "form-text" }, "Define your institution's credit bands. Start at zero; each next minimum ends the previous band. Published changes apply to working reviews and do not rewrite earlier academic decisions."),
                node("div", { class: "form-check mb-3" }, checkbox, node("label", { for: checkbox.id, class: "form-check-label" },
                    program ? "Use separate program bands" : "Classify enrollment load")), cards);
            if (program) form.append(node("p", { class: "form-text" }, `Otherwise inherit the institution policy: ${showBands(saved.global.definition)}.`));
            checkbox.addEventListener("change", () => { enabled = checkbox.checked; render(); });
            if (enabled) rows.forEach((row, i) => {
                const code = node("input", { id: `load-code-${i}`, class: "form-control", required: true, maxlength: "32", value: row.code });
                const label = node("input", { id: `load-label-${i}`, class: "form-control", required: true, maxlength: "120", value: row.label });
                const min = node("input", { id: `load-min-${i}`, class: "form-control", inputmode: "decimal", required: true, value: row.minimum });
                code.addEventListener("input", () => { row.code = code.value.toUpperCase().trim(); });
                label.addEventListener("input", () => { row.label = label.value; });
                min.addEventListener("input", () => { row.minimum = min.value; min.setCustomValidity(""); });
                cards.append(node("fieldset", { class: "surface border rounded p-3 mb-3" }, node("legend", { class: "h6" }, `Band ${i + 1}`),
                    field("Code", code), field("Name", label), field("Minimum credits", min),
                    button("Remove band", () => { rows.splice(i, 1); render(); }, "btn-outline-danger")));
            });
            if (enabled && rows.length < 12) form.append(button("Add band", () => { rows.push({ code: "", label: "", minimum: "" }); render(); }));
            reasonInput.addEventListener("input", () => { reason = reasonInput.value; });
            const submit = node("button", { type: "submit", class: "btn btn-primary" }, "Review policy");
            form.append(field("Reason for change", reasonInput), node("div", { class: "inline-actions" }, submit,
                button(program ? "Institution policy" : "Program policies", () => program ? policy() : programs()),
                can("sis:audit:read") ? button("Publication history", () => history(program, render)) : null));
            form.addEventListener("submit", event => { event.preventDefault(); task(async () => {
                if (!form.reportValidity()) return;
                const bands = (enabled ? rows : []).map((r, i) => {
                    if (!/^(?:0|[1-9]\d{0,3})(?:\.\d{1,3})?$/.test(r.minimum)) {
                        const input = form.querySelector(`#load-min-${i}`); input.setCustomValidity("Use credits with up to three decimal places."); input.reportValidity();
                        throw new Error("Review the credit minimums.");
                    }
                    const [whole, fraction = ""] = r.minimum.split(".");
                    return { code: r.code, label: r.label, min_credits_milli: Number(whole) * 1000 + Number(fraction.padEnd(3, "0")) };
                });
                const reviewed = await request("/sis/enrollment-load/policy/review/", "POST", { program_id: program, definition: enabled ? { bands } : null,
                    revision: saved.revision, reason });
                if (!body.isConnected) return;
                const confirmation = openDrawer("Review load policy", "REVIEW → PUBLISH");
                confirmation.append(node("h3", { class: "h6" }, "Current bands"), node("p", {}, showBands(reviewed.before)),
                    node("h3", { class: "h6" }, "Proposed bands"), node("p", {}, showBands(reviewed.after)),
                    node("p", {}, reviewed.after === null ? (program ? "Use the institution's policy." : "Stop assigning a load classification.") : "Use these credit bands for working reviews."),
                    node("p", {}, reviewed.reason), node("div", { class: "inline-actions" }, button("Publish policy", async () => {
                        await request("/sis/enrollment-load/policy/publish/", "POST", reviewed);
                        if (confirmation.isConnected) await policy(program);
                    }, "btn-primary"), button("Back to editing", render)));
            }, submit); });
            body.append(form);
        }
        render();
    }
    async function history(program, back, cursor = null) {
        const body = openDrawer("Load policy history", "PUBLISHED POLICIES");
        const page = await request("/sis/enrollment-load/policy/history/", "POST", { program_id: program, cursor });
        if (!body.isConnected) return;
        for (const row of page.items) body.append(node("article", { class: "surface border p-3 mb-3" },
            node("h3", { class: "h6" }, `Publication ${row.version}`), node("p", {}, row.published_at),
            node("p", {}, showBands(row.definition)), node("p", {}, row.reason)));
        if (!page.items.length) body.append(node("p", {}, "No published policy yet."));
        if (page.next_cursor) body.append(button("Earlier publications", () => history(program, back, page.next_cursor)));
        body.append(button("Back", back));
    }
    function open(student, pursuit, initialHistory = null) {
        const body = openDrawer("Enrollment load", "STUDENT PROGRAM");
        mount(body, `/sis/students/${student}/programs/${pursuit}/load/`, { canDetermine: can("sis:load:determine"), canSelectPolicy: can('sis:load:policy'), canReadDeterminations: can("sis:load:determine"),
            initialHistory,
            checkDetermination: can("sis:load:determine") && can("sis:student:read") && can("sis:history:verify") && can("sis:audit:read")
                ? (id, state) => ui.historyChecks().open('load', id, () => open(student, pursuit, state)) : null,
            correctCredits: can("sis:registration:credits:amend") && can("sis:registration:manage")
                ? (container, item, back) => registeredCredits(container, student, item, back) : null });
    }
    return { policy, open };
};
