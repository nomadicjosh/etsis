/* Reconcile retained quantities against the publication saved with the decision. */
window.enrollmentLoadEvidence = (() => {
    'use strict';
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = value => typeof value === 'string' && value.length <= 2000;
    const integer = value => Number.isSafeInteger(value) && value >= 0 && value <= 2147483646;
    const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
        && Number.isFinite(Date.parse(value)) && new Date(value).toISOString().slice(0, 10) === value;
    const instant = value => text(value) && Number.isFinite(Date.parse(value));
    const bands = definition => definition && Array.isArray(definition.bands) && definition.bands.length > 0 && definition.bands.length <= 12
        && definition.bands.every((band, index, all) => band && text(band.label) && integer(band.min_credits_milli)
            && band.min_credits_milli <= 1000000 && (index === 0 ? band.min_credits_milli === 0 : band.min_credits_milli > all[index - 1].min_credits_milli));
    const policy = value => value && ['global', 'program'].includes(value.source) && bands(value.definition)
        && (value.basis === undefined || ['current_policy', 'selected_publication'].includes(value.basis)
            && integer(value.publication_version) && value.publication_version > 0 && instant(value.published_at));
    function matchesClassification(data) {
        const rows = data.policy.definition.bands;
        if (!rows.every(row => typeof row.code === 'string' && /^[A-Z0-9][A-Z0-9_./-]{0,31}$/.test(row.code)
            && row.label.trim() && row.label === row.label.trim())
            || new Set(rows.map(row => row.code)).size !== rows.length) return false;
        if (data.enrollment_count === 0) return data.credits_milli === 0 && data.classification === null;
        const band = rows.findLast(row => row.min_credits_milli <= data.credits_milli);
        return data.classification?.code === band.code && data.classification.label === band.label
            && data.classification.min_credits_milli === band.min_credits_milli;
    }
    function recorded(item, termId) {
        return item && (item.id === undefined || id(item.id)) && item.term && text(item.term.code)
            && (item.term.id === undefined || item.term.id === termId) && item.program && text(item.program.code) && text(item.program.title)
            && date(item.term.starts_on) && date(item.term.ends_on) && date(item.as_of_date)
            && item.term.starts_on <= item.as_of_date && item.as_of_date <= item.term.ends_on
            && instant(item.recorded_at) && integer(item.credits_milli) && integer(item.enrollment_count)
            && item.enrollment_count <= 50 && policy(item.policy) && matchesClassification(item);
    }
    return Object.freeze({ id, text, integer, date, instant, bands, policy, matchesClassification, recorded });
})();
