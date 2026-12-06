/* Reviewed standing policies with program, cohort-level and institutional precedence. */
window.createStandingProposals = function (ui) {
    'use strict';
    const { node, request, task, openDrawer } = ui;
    const t = key => ui.labels[key];
    const number = value => (value / 1000).toFixed(3);
    const action = (key, icon, run, style = 'btn-outline-primary') => node('button', {
        type: 'button', class: `btn ${style}`, onclick: event => task(run, event.currentTarget),
    }, node('i', { class: `bi bi-${icon}`, 'aria-hidden': 'true' }), ` ${t(key)}`);
    const field = (label, input, help = null) => node('div', { class: 'mb-3' },
        node('label', { for: input.id, class: 'form-label' }, label), input,
        help ? node('p', { id: `${input.id}-help`, class: 'form-text mb-0' }, help) : null);
    const fact = (label, value) => node('div', { class: 'mb-2 text-break' },
        node('span', { class: 'fw-semibold' }, `${label}: `), String(value));
    const card = (...children) => node('section', { class: 'record-section bg-white border rounded p-3 mb-3' }, ...children);
    const scopeName = scope => scope ? `${t(scope.kind)}${scope.title ? ` · ${scope.code} · ${scope.title}` : ''}` : t('scope_unknown');

    function summary(data, historical = false) {
        return card(node('h3', { class: 'h6' }, t(historical ? 'history' : 'calculated')),
            fact(t('applied_scope'), scopeName(data.scope)),
            fact(t('gpa_basis'), t(data.assessment?.basis || 'cumulative')),
            data.assessment?.term_code ? fact(t('choose_term'), data.assessment.term_code) : null,
            fact(t('gpa'), number(data.gpa_milli)), fact(t('credits'), number(data.gpa_credits_milli)),
            fact(t('as_of'), data.as_of), fact(t('current_version'), data.policy_version),
            data.load ? loadSummary(data.load) : null,
            historical ? null : node('p', { class: 'form-text mb-0' }, t('proposal_help')));
    }

    function loadSummary(load) {
        if (load.restricted) return node('p', { class: 'form-text' }, t('load_restricted'));
        return node('div', { class: 'border-top pt-3 mt-3' }, node('h4', { class: 'h6' }, t('load_evidence')),
            load.record_id || load.id ? fact(t('load_reference'), load.record_id || load.id) : null,
            fact(t('load_term'), load.term_code), fact(t('load_date'), load.determined_on || load.as_of_date),
            fact(t('load_credits'), number(load.credits_milli)),
            fact(t('load_classification'), load.classification
                ? `${load.classification.code} · ${load.classification.label}` : t('load_unclassified')));
    }

    const policy = window.createStandingPolicy(ui);
    async function termPicker(base, back, choose, deny = null, search = '', after = null, trail = [], purpose = 'gpa') {
        const body = openDrawer(t(purpose === 'load' ? 'load_term' : 'choose_term'), t('term_context'));
        let page;
        try { page = await request(base + 'proposal-terms/', 'POST', { search, after }); }
        catch (error) {
            if ([401, 403].includes(error.status)) {
                deny?.();
                if (body.isConnected) body.replaceChildren(node('p', { class: 'alert alert-warning', role: 'alert' }, error.message),
                    action('back_standing', 'arrow-left', back));
                return;
            }
            if (body.isConnected) body.append(node('p', { class: 'alert alert-warning', role: 'alert' }, error.message),
                action('back_standing', 'arrow-left', back));
            return;
        }
        if (!body.isConnected) return;
        const input = node('input', { id: 'standing-proposal-term-search', type: 'search', class: 'form-control',
            maxlength: 80, value: search });
        const form = node('form', {}, field(t('find_term'), input),
            node('button', { type: 'submit', class: 'btn btn-primary' }, t('search_terms')));
        form.addEventListener('submit', event => { event.preventDefault(); task(() => termPicker(base, back, choose, deny, input.value, null, [], purpose)); });
        body.append(action('back_standing', 'arrow-left', back), node('p', { class: 'form-text' }, t(purpose === 'load' ? 'load_pick_help' : 'term_help')), form);
        if (!page.items.length) body.append(node('p', { role: 'status' }, t('no_terms')));
        for (const item of page.items) body.append(card(node('h3', { class: 'h6 text-break' }, item.code),
            node('p', { class: 'form-text' }, `${item.starts_on} – ${item.ends_on}`),
            action('use_term', 'check2', () => choose(item))));
        body.append(node('div', { class: 'inline-actions' },
            trail.length ? action('previous_terms', 'arrow-left', () => termPicker(base, back, choose, deny, search,
                trail.at(-1), trail.slice(0, -1), purpose)) : null,
            page.next_after ? action('more_terms', 'arrow-right', () => termPicker(base, back, choose, deny, search,
                page.next_after, [...trail, after], purpose)) : null));
    }

    function loadPicker(base, back, choose, deny) {
        const history = async (term, after = null, trail = []) => {
            const body = openDrawer(t('load_choose'), t('term_context'));
            let page;
            try { page = await request(base.replace(/standing\/$/, 'load/') + 'determinations/', 'POST', { term_id: term.id, after }); }
            catch (error) {
                if (!body.isConnected) return;
                if ([401, 403].includes(error.status)) { deny(); body.replaceChildren(node('p', { class: 'alert alert-warning', role: 'alert' }, t('load_denied')),
                    action('back_standing', 'arrow-left', back)); return; }
                body.append(node('p', { class: 'alert alert-warning', role: 'alert' }, error.message), action('back_standing', 'arrow-left', back)); return;
            }
            if (!body.isConnected) return;
            body.append(action('back_standing', 'arrow-left', back), node('p', { class: 'form-text' }, t('load_pick_help')));
            if (!page.items.length) body.append(node('p', { role: 'status' }, t('load_empty')));
            for (const item of page.items) body.append(card(loadSummary({ ...item, term_code: item.term.code }),
                action('load_use', 'check2', () => choose({ id: item.id, ...item, term_code: item.term.code }))));
            body.append(node('div', { class: 'inline-actions' },
                trail.length ? action('load_previous', 'arrow-left', () => history(term, trail.at(-1), trail.slice(0, -1))) : null,
                page.next_after ? action('load_more', 'arrow-right', () => history(term, page.next_after, [...trail, after])) : null,
                action('load_term', 'calendar3', () => termPicker(base, back, term => history(term), deny, '', null, [], 'load'))));
        };
        return termPicker(base, back, term => history(term), deny, '', null, [], 'load');
    }
    return { policy, summary, termPicker, loadPicker, loadSummary, t };
};
