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
    const { id, text, integer, date, instant, bands, policy, matchesClassification, recorded } = window.enrollmentLoadEvidence;
    const classification = value => value === null || value && text(value.label);
    function workingBand(data) {
        const source = data.policy;
        if (data.enrollment_count !== data.items.length) return false;
        if (source?.source === 'not_configured') {
            return source.definition === null && (source.version_id === null || id(source.version_id))
                && data.classification === null;
        }
        return policy(source) && id(source.version_id) && matchesClassification(data);
    }
    function explainBand(data) {
        const rows = data.policy.definition.bands;
        const index = rows.findIndex(row => row.code === data.classification.code);
        const next = rows[index + 1];
        return node('details', { class: 'mb-3 text-break' },
            node('summary', { class: 'fw-semibold' }, t('load_explain_band')),
            node('p', { class: 'mt-2' }, t('load_band_start', {
                label: rows[index].label, credits: credits(rows[index].min_credits_milli),
            })),
            next ? node('p', {}, t('load_band_next', {
                label: next.label, credits: credits(next.min_credits_milli),
                gap: credits(next.min_credits_milli - data.credits_milli),
            })) : node('p', {}, t('load_band_highest')),
            node('ul', {}, ...rows.map(row => node('li', {}, threshold(row)))));
    }
    function validDetermination(result, term, selection, echoedSelection) {
        if (!result || result.term?.id !== term.id || result.term.code !== term.code
            || result.term.starts_on !== term.starts_on || result.term.ends_on !== term.ends_on
            || !date(result.as_of_date) || result.as_of_date < term.starts_on || result.as_of_date > term.ends_on
            || !integer(result.credits_milli) || !policy(result.policy) || !id(result.policy.version_id)
            || !Array.isArray(result.items) || result.items.length > 50 || result.enrollment_count !== result.items.length
            || !result.items.every(item => item && text(item.course_code) && text(item.course_title) && integer(item.credits_milli))
            || result.items.reduce((total, item) => total + item.credits_milli, 0) !== result.credits_milli) return false;
        if (selection === null) {
            if (echoedSelection !== null || result.policy.basis !== 'current_policy') return false;
        } else if (echoedSelection?.source !== selection.source || echoedSelection?.version_id !== selection.version_id
            || result.policy.basis !== 'selected_publication' || result.policy.source !== selection.source
            || result.policy.version_id !== selection.version_id) return false;
        return matchesClassification(result);
    }
    const cursor = (next, after, stack) => next === null || id(next) && next !== after && !stack.includes(next);
    let sequence = 0;
    return function mount(container, base, { canDetermine = false, canSelectPolicy = false, canReadDeterminations = true, canFindDetermination = false, correctCredits = null, checkDetermination = null, initialHistory = null } = {}) {
        const [, student, pursuit] = base.match(/\/students\/([^/]+)\/programs\/([^/]+)\/load\/$/) ?? [];
        const root = node('section', { class: 'surface border rounded p-3 my-3 text-break', 'aria-label': t('load_title') });
        container.append(root);
        let serial = 0, disposed = false, seen = false, workingTerm = null, comparison = null;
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
            disposed = true; serial++; drafts.clear(); workingTerm = null; comparison = null;
            termViews.current = termViews.recorded = null; observer.disconnect();
            root.removeAttribute('data-private-confirmation-pending');
            if (clear) root.replaceChildren();
            surface?.removeEventListener('hide.bs.offcanvas', leaving); surface?.removeEventListener('hide.bs.modal', leaving);
            surface?.removeEventListener('hidden.bs.offcanvas', exited); surface?.removeEventListener('hidden.bs.modal', exited);
            document.removeEventListener('click', navigating, true); window.removeEventListener('pagehide', exited); window.removeEventListener('beforeunload', unloading);
        }
        function deny() {
            if (!live()) return;
            root.replaceChildren(status); announce(decisions.labels.denied, true); ui.onDenied?.(root); dispose(false);
        }
        const decisions = window.createPrivateDecisionControls({ node, task, root, status, onDenied: () => { ui.onDenied?.(root); dispose(false); } });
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
            ++serial; comparison = null;
            const title = heading(t('load_title'));
            root.replaceChildren(status, title, button(t('load_open'), () => choose())); announce('');
            if (canReadDeterminations) root.append(button(t('load_records'), () => choose(null, true)));
            title.focus({ preventScroll: true });
        }
        function choose(source = null, records = false) {
            if (!live() || !mayLeave()) return;
            comparison = null;
            source ??= termViews[records ? 'recorded' : 'current'];
            if (source.stack.length >= 50) { announce(t('load_page_limit'), true); return; }
            const snapshot = { ...source, stack: [...source.stack] }, mode = records ? 'recorded' : 'current';
            termViews[mode] = snapshot;
            let form, input;
            return read('terms/', { search: snapshot.search, after: snapshot.after, ...(records ? { for_records: true } : {}) }, data => data
                && data.student_id === student && data.pursuit_id === pursuit && data.for_records === records
                && data.search === snapshot.search && data.after === snapshot.after
                && Array.isArray(data.items) && data.items.length <= 20 && cursor(data.next_after, snapshot.after, snapshot.stack)
                && (data.next_after === null || data.next_after === data.items.at(-1)?.id)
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
            && id(student) && id(pursuit) && data.student_id === student && data.pursuit_id === pursuit
            && data.term?.id === term.id && data.term.code === term.code
            && data.term.starts_on === term.starts_on && data.term.ends_on === term.ends_on && text(data.term.code) && date(data.term.starts_on) && date(data.term.ends_on)
            && data.term.starts_on <= data.term.ends_on && instant(data.reviewed_at) && date(data.reviewed_on)
            && data.reviewed_at.slice(0, 10) === data.reviewed_on
            && data.term_timing === (data.term.ends_on < data.reviewed_on ? 'past'
                : data.term.starts_on > data.reviewed_on ? 'future' : 'current')
            && data.basis === 'active_registered_credits' && data.official === false
            && data.program && text(data.program.code) && text(data.program.title) && classification(data.classification)
            && Array.isArray(data.items) && data.items.length <= 200 && data.items.every(item => item && text(item.course_code) && text(item.course_title)
                && (item.credits_milli === null || integer(item.credits_milli)) && (item.enrollment_id === undefined || id(item.enrollment_id)) && (item.section_id === undefined || id(item.section_id)))
            && (['needs_review', 'limited'].includes(data.status) ? data.credits_milli === null && data.classification === null
                : integer(data.credits_milli) && data.items.every(item => integer(item.credits_milli))
                    && data.credits_milli === data.items.reduce((sum, item) => sum + item.credits_milli, 0)
                    && (data.status === 'not_registered' ? data.items.length === 0 : data.items.length > 0)
                    && workingBand(data));
        function workingComparison(term, data) {
            if (!['ready', 'not_registered'].includes(data.status)) return null;
            return {
                term: term.id, date: data.reviewed_on, total: data.credits_milli, count: data.enrollment_count,
                label: data.classification?.label || (data.status === 'not_registered'
                    ? policyLabels.not_registered : t('load_unclassified')),
            };
        }
        function compareLoad(term, item, compared = comparison, fresh = false) {
            if (compared?.term !== term.id) return null;
            const delta = compared.total - item.credits_milli;
            const explanation = delta === 0 ? t('load_same_total')
                : t(delta > 0 ? 'load_more_credits' : 'load_fewer_credits', { credits: credits(Math.abs(delta)) });
            return node('details', { class: 'mt-2', ...(fresh ? { open: true } : {}) },
                node('summary', {}, t('load_compare')),
                node('p', { class: 'mt-2' }, t('load_compare_saved', {
                    date: item.as_of_date, count: item.enrollment_count, credits: credits(item.credits_milli),
                    label: item.classification?.label || policyLabels.not_registered,
                })),
                node('p', {}, t('load_compare_review', { date: compared.date, count: compared.count,
                    credits: credits(compared.total), label: compared.label })),
                node('p', { class: 'fw-semibold' }, explanation),
                node('p', { class: 'form-text' }, t(fresh ? 'load_compare_current_help' : 'load_compare_help')));
        }
        function currentComparison(term, item) {
            const token = serial;
            const result = node('div', { 'aria-live': 'polite' });
            const check = button(t('load_compare_current'), async () => {
                result.replaceChildren();
                announce(t('load_loading'));
                try {
                    const current = await request(base + 'review/', 'POST', { term_id: term.id });
                    if (!alive(token)) return;
                    if (!validReview(current, term)) { deny(); return; }
                    const compared = workingComparison(term, current);
                    if (!compared) { announce(t('load_compare_unavailable'), true); return; }
                    const details = compareLoad(term, item, compared, true);
                    result.append(details);
                    announce('');
                    details.querySelector('summary').focus({ preventScroll: true });
                } catch (error) {
                    if (!alive(token)) return;
                    if ([401, 403, 404].includes(error.status)) deny();
                    else announce(t('load_compare_failed'), true);
                }
            });
            return node('div', { class: 'mt-2' }, check, result);
        }
        function reviewLoad(term, observed = null) {
            comparison = null;
            const present = data => {
                workingTerm = term;
                comparison = workingComparison(term, data);
                const title = heading(t('load_review_title', { term: data.term.code }));
                const message = data.status === 'limited' ? t('load_limited') : data.status === 'needs_review' ? t('load_needs_review')
                    : data.status === 'not_registered' ? t('load_not_registered') : t('load_total', { credits: credits(data.credits_milli), classification: data.classification?.label || t('load_unclassified') });
                root.replaceChildren(status, title, node('p', { class: 'fw-semibold' }, message),
                    node('p', { class: 'form-text campus-muted' }, t('load_program', { code: data.program.code, title: data.program.title })),
                    node('p', { class: 'form-text campus-muted' }, t('load_review_day', { date: data.reviewed_on })),
                    node('p', { class: 'form-text campus-muted' }, t('load_notice')),
                    data.term_timing === 'current' ? null : node('p', {}, t('load_term_' + data.term_timing)));
                if (['global', 'program'].includes(data.policy?.source)) root.append(node('p', { class: 'form-text campus-muted' }, t(data.policy.source === 'program' ? 'load_program_policy' : 'load_global_policy')));
                if (data.status === 'ready' && data.classification) root.append(explainBand(data));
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
            && data.items.every(item => recorded(item, term.id));
        const scopedHistory = (data, term, after, stack) => data?.student_id === student
            && data.pursuit_id === pursuit && data.term_id === term.id && data.after === after
            && validHistory(data, term, after, stack);
        async function savedDetermination(term, reference) {
            const view = canDetermine ? 'receipts' : 'determinations';
            const data = await request(base + `terms/${term.id}/${view}/${reference}/`);
            const page = { items: [data?.item], next_after: null };
            const correctScope = canDetermine ? data?.item?.id === reference && data.item.term?.id === term.id
                : data?.term_id === term.id;
            if (data?.status !== 'recorded' || data.operation_id !== reference
                || !correctScope || !validHistory(page, term, null, [])) {
                throw Object.assign(new Error(), { status: 403 });
            }
            return page;
        }
        function lookup(term, after, stack) {
            if (!live() || !mayLeave()) return;
            const token = ++serial;
            const input = node('input', { id: `load-reference-${++sequence}`, class: 'form-control', type: 'text',
                maxlength: 26, autocomplete: 'off', spellcheck: 'false', required: true });
            const submit = node('button', { type: 'submit', class: 'btn btn-primary mt-2' }, t('load_receipt_check'));
            const form = node('form', { class: 'record-section' },
                node('label', { for: input.id, class: 'form-label' }, t('load_receipt_reference')), input, submit);
            root.replaceChildren(status, heading(t('load_receipt_find')), form,
                actions(button(t('load_receipt_back'), () => history(term, after, stack, null, null, true))));
            announce('');
            input.focus({ preventScroll: true });
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!alive(token) || submit.disabled) return;
                const reference = input.value.trim().toUpperCase();
                if (!id(reference)) { announce(t('load_receipt_invalid'), true); return; }
                input.value = reference; input.disabled = true;
                announce(t('load_loading'));
                void task(async () => {
                    try {
                        const page = await savedDetermination(term, reference);
                        if (alive(token)) history(term, after, stack, page, reference);
                    } catch (error) {
                        if (!alive(token)) return;
                        if ([401, 403].includes(error.status)) deny();
                        else announce(t(error.status === 404 ? 'load_receipt_missing' : 'load_receipt_failed'), true);
                    } finally { input.disabled = false; }
                }, submit);
            });
        }
        function history(term, after = null, stack = [], observed = null, reference = null, focusLookup = false) {
            if (!live() || !mayLeave()) return;
            if (stack.length >= 50) { announce(t('load_page_limit'), true); return; }
            const snapshot = { term, after, stack: [...stack] };
            const present = data => {
                const title = heading(t(reference ? 'load_receipt_title' : 'load_history_title', { term: term.code }));
                root.replaceChildren(status, title, node('p', { class: 'form-text campus-muted' }, t('load_history_notice')));
                if (reference) root.append(node('p', {}, t('load_receipt_value', { reference })));
                for (const item of data.items) {
                    const details = node('details', {}, node('summary', {}, t('load_basis')),
                        node('p', {}, t('load_history_program', { code: item.program.code, title: item.program.title, scope: item.policy.source === 'program' ? policyLabels.program : policyLabels.global })),
                        policyBasis(item.policy), node('ul', {}, ...item.policy.definition.bands.map(band => node('li', {}, threshold(band)))), node('p', { class: 'form-text' }, t('load_sources_private')));
                    root.append(node('article', { class: 'border rounded p-3 my-2' },
                        node('h3', { class: 'h6' }, t('load_history_item', { date: item.as_of_date, credits: credits(item.credits_milli), classification: item.classification?.label || policyLabels.not_registered })),
                        node('p', {}, t('load_history_recorded', {
                            date: dates.format(new Date(item.recorded_at)), count: item.enrollment_count,
                        })), details, reference ? currentComparison(term, item) : compareLoad(term, item),
                        !reference && checkDetermination && item.id ? button(labels.check_load || t('load_check'), () => { ++serial; return checkDetermination(item.id, { ...snapshot, terms: structuredClone(termViews.recorded) }); }) : null));
                }
                if (!data.items.length) root.append(node('p', {}, t('load_history_empty')));
                if (reference) {
                    root.append(actions(button(t('load_receipt_back'), () => history(term, after, stack, null, null, true))));
                    title.focus({ preventScroll: true }); return;
                }
                const navigation = actions();
                const find = canDetermine || canFindDetermination ? button(t('load_receipt_find'), () => lookup(term, after, stack)) : null;
                if (find) navigation.append(find);
                if (stack.length) navigation.append(button(t('load_newer'), () => history(term, stack.at(-1), stack.slice(0, -1))));
                if (data.next_after) navigation.append(button(t('load_older'), () => history(term, data.next_after, [...stack, after])));
                navigation.append(button(t('load_history_refresh'), () => history(term, after, stack)), button(t('load_change_recorded_term'), () => choose(null, true)));
                if (workingTerm?.id === term.id) navigation.append(button(t('load_back_review'), () => reviewLoad(term)));
                navigation.append(button(t('load_home'), home)); root.append(navigation); (focusLookup && find || title).focus({ preventScroll: true });
            };
            if (observed) { ++serial; if (!validHistory(observed, term, after, stack)) return deny(); present(observed); announce(''); return; }
            return read('determinations/', { term_id: term.id, after }, data => scopedHistory(data, term, after, stack), present,
                () => history(term, after, stack, null, null, focusLookup), 'load_retry_history', [['load_change_recorded_term', () => choose(null, true)], ['load_home', home],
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
                if (!data || data.student_id !== student || data.pursuit_id !== pursuit || data.cursor !== cursor
                    || data.source !== source || !Array.isArray(data.items) || data.items.length > 20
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
                        || !validDetermination(review.result, term, reviewedSelection, review.policy_selection)) { deny(); return; }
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
                        node("p", { class: 'text-break', style: "white-space: pre-wrap" }, review.reason),
                        node('p', { class: 'text-break' }, t('load_receipt_value', { reference: review.operation_id })),
                        node('p', { class: 'form-text' }, t('load_receipt_keep')));
                    const revise = button(policyLabels.record_revise, () => {
                        reviewLoad(term, working); root.querySelector('textarea')?.focus({ preventScroll: true });
                    });
                    confirmation.append(revise); root.append(confirmation);
                    const command = structuredClone({ term_id: term.id, operation_id: review.operation_id, revision: review.revision,
                        reason: review.reason, review_token: review.review_token, policy_selection: reviewedSelection });
                    const confirm = decisions.mount(confirmation, { label: policyLabels.record_confirm,
                        beforeConfirm: () => alive(token) && confirmation.isConnected,
                        revise: [...root.querySelectorAll('button')],
                        checkSaved: { label: t('load_receipt_check'), failed: t('load_receipt_unresolved'),
                            read: async () => ({ exact: await savedDetermination(term, command.operation_id) }) },
                        commit: async () => {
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
                                    if (!scopedHistory(page, term, null, [])) throw Object.assign(new Error(), { status: 403 });
                                    return page;
                                } catch (error) { if (![401, 403, 404].includes(error.status)) error.status = 503; throw error; }
                            } catch (error) {
                                if (alive(token) && [400, 401, 403, 404, 409, 410, 422].includes(error.status)) root.removeAttribute('data-private-confirmation-pending');
                                throw error;
                            }
                        }, saved: observed => {
                            if (alive(token)) {
                                drafts.delete(term.id); comparison = null; root.removeAttribute('data-private-confirmation-pending');
                                return observed.exact
                                    ? history(term, null, [], observed.exact, command.operation_id)
                                    : history(term, null, [], observed);
                            }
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
    const { openDrawer, can } = ui;
    const mount = window.createEnrollmentLoadReview(ui);
    const registeredCredits = window.createRegisteredCreditCorrection(ui);
    const policy = window.createEnrollmentLoadPolicy(ui);

    function open(student, pursuit, initialHistory = null) {
        const body = openDrawer("Enrollment load", "STUDENT PROGRAM", { studentId: student });
        mount(body, `/sis/students/${student}/programs/${pursuit}/load/`, { canDetermine: can("sis:load:determine"), canSelectPolicy: can('sis:load:policy'), canReadDeterminations: can("sis:load:determine"),
            initialHistory,
            checkDetermination: can("sis:load:determine") && can("sis:student:read") && can("sis:history:verify") && can("sis:audit:read")
                ? (id, state) => ui.historyChecks().open('load', id, () => open(student, pursuit, state), { studentId: student }) : null,
            correctCredits: can("sis:registration:credits:amend") && can("sis:registration:manage")
                ? (container, item, back) => registeredCredits(container, student, item, back) : null });
    }
    return { policy, open };
};
