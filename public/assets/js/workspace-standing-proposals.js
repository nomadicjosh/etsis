/* Reviewed standing policies with program, cohort-level and institutional precedence. */
window.createStandingProposals = function (ui) {
    'use strict';
    const { node } = ui;
    const t = key => ui.labels[key];
    const number = value => (value / 1000).toFixed(3);
    const fact = (label, value) => node('div', { class: 'mb-2 text-break' },
        node('span', { class: 'fw-semibold' }, `${label}: `), String(value));
    const card = (...children) => node('section', { class: 'record-section bg-white border rounded p-3 mb-3' }, ...children);
    const scopeName = scope => scope ? `${t(scope.kind)}${scope.title ? ` · ${scope.code} · ${scope.title}` : ''}` : t('scope_unknown');

    function summary(data, historical = false, period = null) {
        return card(node('h3', { class: 'h6' }, t(historical ? 'history' : 'calculated')),
            fact(t('applied_scope'), scopeName(data.scope)),
            fact(t('gpa_basis'), t(data.assessment?.basis || 'cumulative')),
            data.assessment?.term_code ? fact(t('choose_term'), data.assessment.term_code) : null,
            fact(t('gpa'), number(data.gpa_milli)), fact(t('credits'), number(data.gpa_credits_milli)),
            fact(t('as_of'), data.as_of), fact(t('current_version'), data.policy_version),
            period ? fact(t('effective_from'), period.starts_on) : null,
            period?.starts_on < data.as_of ? node('p', { class: 'alert alert-info' }, t('earlier_effective_date')) : null,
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
    const evidence = window.createStandingEvidence({ ...ui, presentLoad: loadSummary });
    return { policy, summary, evidence, loadSummary, t };
};
