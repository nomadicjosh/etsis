/* Posting terms and retained load observations are deliberate inputs to one standing draft. */
window.createStandingEvidence = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, presentLoad } = ui;
    const t = key => ui.labels[key];
    const R = JSON.parse(document.getElementById('standing-evidence-labels').textContent);
    const common = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = value => typeof value === 'string' && value.length <= 2000;
    const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) && Number.isFinite(Date.parse(value))
        && new Date(value).toISOString().slice(0, 10) === value;
    const cursor = (next, after, trail) => next === null || id(next) && next !== after && !trail.includes(next);
    let session = null;
    return { open({ base, student, pursuit, purpose, state, back, choose, denied, retire }) {
        if (session && !session.beforeLeave()) return;
        session?.dispose();
        let returned = false;
        session = window.createRegistrationChangeSession({ node, request, task,
            open: title => openDrawer(title, t('term_context')),
            clear: () => { if (!returned) retire(); }, onDenied: () => { returned = true; denied(); },
            labels: { ...common, pending: R.pending },
        }, t(purpose === 'load' ? 'load_choose' : 'choose_term'));
        const s = session;
        const finish = run => { if (s.beforeLeave()) { returned = true; s.dispose(); return run(); } };
        const action = (turn, label, run) => s.button(label, () => { if (s.current(turn)) return run(); });
        const actions = (...children) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...children);
        const heading = label => node('h3', { class: 'h5', tabindex: '-1' }, label);
        async function read(path, command, valid, present, retry, setup = () => []) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const again = action(turn, R.retry_evidence, retry);
            s.root.replaceChildren(s.status, ...setup(turn), actions(again, action(turn, t('back_standing'), () => finish(back))));
            s.announce(R.loading); again.disabled = true;
            try {
                const data = await request(path, 'POST', structuredClone(command));
                if (!s.current(turn)) return;
                if (!valid(data)) { s.deny(); return; }
                present(data, turn); s.announce('');
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else s.announce([400, 409, 410, 422].includes(error.status) ? R.fresh : R.read_failed, true);
            } finally { if (s.current(turn)) again.disabled = false; }
        }
        function terms(source = state.terms[purpose] || { search: '', draft: '', after: null, trail: [] }) {
            if (!s.live()) return;
            if (source.trail.length >= 50) { s.announce(R.page_limit, true); return; }
            const snapshot = { ...source, trail: [...source.trail] }; state.terms[purpose] = snapshot;
            let form, input;
            return read(base + 'proposal-terms/', { search: snapshot.search, after: snapshot.after }, data =>
                data?.student_id === student && data.pursuit_id === pursuit && data.after === snapshot.after
                && data.search === snapshot.search && Array.isArray(data.items) && data.items.length <= 20
                && data.items.every(term => term && id(term.id) && text(term.code) && date(term.starts_on) && date(term.ends_on) && term.starts_on <= term.ends_on)
                && new Set(data.items.map(term => term.id)).size === data.items.length && cursor(data.next_after, snapshot.after, snapshot.trail), (data, turn) => {
                    const title = heading(t(purpose === 'load' ? 'load_term' : 'choose_term'));
                    s.root.replaceChildren(s.status, title, node('p', { class: 'form-text' }, t(purpose === 'load' ? 'load_pick_help' : 'term_help')), form);
                    if (!data.items.length) s.root.append(node('p', {}, t('no_terms')));
                    for (const term of data.items) s.root.append(node('section', { class: 'record-section bg-white border rounded p-3 mb-3' },
                        node('h4', { class: 'h6 text-break' }, term.code), node('p', {}, `${term.starts_on} – ${term.ends_on}`),
                        action(turn, t('use_term'), () => purpose === 'load' ? loads(term) : finish(() => choose(term)))));
                    const navigation = actions();
                    if (snapshot.trail.length) navigation.append(action(turn, t('previous_terms'), () => terms({ ...snapshot, after: snapshot.trail.at(-1), trail: snapshot.trail.slice(0, -1) })));
                    if (data.next_after) navigation.append(action(turn, t('more_terms'), () => terms({ ...snapshot, after: data.next_after, trail: [...snapshot.trail, snapshot.after] })));
                    navigation.append(action(turn, t('back_standing'), () => finish(back))); s.root.append(navigation); input.focus({ preventScroll: true });
                }, () => terms(snapshot), turn => {
                    input = node('input', { id: 'standing-proposal-term-search', type: 'search', class: 'form-control', maxlength: '80', value: snapshot.draft });
                    input.addEventListener('input', () => { if (s.current(turn)) snapshot.draft = input.value; });
                    form = node('form', {}, node('label', { for: input.id, class: 'form-label' }, t('find_term')), input,
                        node('button', { type: 'submit', class: 'btn btn-primary mt-2' }, t('search_terms')));
                    form.addEventListener('submit', event => { event.preventDefault(); if (s.current(turn) && form.reportValidity()) task(() => {
                        if (s.current(turn)) return terms({ search: input.value.trim(), draft: input.value, after: null, trail: [] });
                    }); }); return [form];
                });
        }
        function loads(term, source = state.loads.get(term.id) || { after: null, trail: [] }) {
            if (!s.live()) return;
            if (source.trail.length >= 50) { s.announce(R.page_limit, true); return; }
            const snapshot = { ...source, trail: [...source.trail] }; state.loads.set(term.id, snapshot); state.loadTerm = term;
            return read(base.replace(/standing\/$/, 'load/') + 'determinations/', { term_id: term.id, after: snapshot.after }, data =>
                data?.student_id === student && data.pursuit_id === pursuit && data.term_id === term.id
                && data.after === snapshot.after && Array.isArray(data.items) && data.items.length <= 10
                && data.items.every(item => id(item?.id) && item.term?.id === term.id
                    && window.enrollmentLoadEvidence.recorded(item, term.id))
                && new Set(data.items.map(item => item.id)).size === data.items.length && cursor(data.next_after, snapshot.after, snapshot.trail), (data, turn) => {
                    const title = heading(t('load_choose')); s.root.replaceChildren(s.status, title, node('p', { class: 'form-text' }, t('load_pick_help')));
                    if (!data.items.length) s.root.append(node('p', {}, t('load_empty')));
                    for (const item of data.items) s.root.append(node('section', { class: 'record-section bg-white border rounded p-3 mb-3' },
                        presentLoad({ ...item, term_code: item.term.code }), action(turn, t('load_use'), () => finish(() => choose({ ...item, term_code: item.term.code })))));
                    const navigation = actions();
                    if (snapshot.trail.length) navigation.append(action(turn, t('load_previous'), () => loads(term, { after: snapshot.trail.at(-1), trail: snapshot.trail.slice(0, -1) })));
                    if (data.next_after) navigation.append(action(turn, t('load_more'), () => loads(term, { after: data.next_after, trail: [...snapshot.trail, snapshot.after] })));
                    navigation.append(action(turn, R.refresh_loads, () => loads(term, snapshot)), action(turn, t('load_term'), () => terms()),
                        action(turn, t('back_standing'), () => finish(back))); s.root.append(navigation); title.focus({ preventScroll: true });
                }, () => loads(term, snapshot));
        }
        s.begin(() => purpose === 'load' && state.loadTerm ? loads(state.loadTerm) : terms());
    } };
};
