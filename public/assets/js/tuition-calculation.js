/* Reconcile the applied bracket with the current estimate and earlier reviewed quotes. */
window.tuitionCalculation = (() => {
    'use strict';
    const nonnegative = value => Number.isSafeInteger(value) && value >= 0;
    const minor = value => nonnegative(value) && value <= 2000000000;
    const quantity = value => Number.isInteger(value) && value >= 0 && value <= 999999;
    const credits = milli => (milli / 1000).toLocaleString(undefined, { maximumFractionDigits: 3 });
    function validFees(lines) {
        return Array.isArray(lines) && lines.length <= 100 && lines.every(line => {
            if (!line) return false;
            const fee = line.credit_fee;
            if (!String(line.key).startsWith('credit:')) return fee === undefined;
            return fee && quantity(fee.credits_milli) && fee.credits_milli > 0
                && minor(fee.rate_minor) && fee.rate_minor > 0 && minor(fee.base_minor)
                && fee.base_minor === Math.floor((fee.credits_milli * fee.rate_minor + 500) / 1000)
                && minor(line.quoted_minor) && line.quoted_minor > 0 && line.quoted_minor <= fee.base_minor;
        });
    }
    function feeDetails(line, currency, node, money, labels) {
        const fee = line.credit_fee;
        if (!fee) return [];
        return [node('dl', { class: 'detail-list text-break' },
            node('dt', {}, labels.fee_credits), node('dd', {}, credits(fee.credits_milli)),
            node('dt', {}, labels.fee_rate), node('dd', {}, money(fee.rate_minor, currency)),
            node('dt', {}, labels.fee_base), node('dd', {}, money(fee.base_minor, currency)))];
    }
    function valid(data) {
        const c = data?.tuition_calculation;
        if (!c || typeof data.schedule_name !== 'string' || !data.schedule_name.trim()
            || !quantity(data.credits_milli) || !quantity(c.rated_milli)
            || !nonnegative(c.variable_minor) || ![c.quote_minor, c.covered_minor, data.pending_minor].every(minor)
            || ![c.increases_minor, c.reductions_minor, c.invoiced_minor].every(value => Number.isSafeInteger(value) && value >= 0)
            || c.reductions_minor > c.covered_minor || !Number.isSafeInteger(c.covered_minor + c.increases_minor)
            || c.covered_minor - c.reductions_minor + c.increases_minor !== c.invoiced_minor
            || (!c.covered_minor && c.invoiced_minor !== 0)
            || data.adjustment_minor !== Math.max(0, c.covered_minor - c.quote_minor)
            || !validFees(data.lines) || !data.lines.every(line => minor(line?.minor))
            || data.lines.reduce((sum, line) => sum + line.minor, 0) !== data.pending_minor) return false;
        const tuition = data.lines.filter(line => line.key === 'tuition');
        const pending = Math.max(0, c.quote_minor - c.covered_minor);
        if (pending ? tuition.length !== 1 || tuition[0].minor !== pending : tuition.length !== 0) return false;
        const b = c.bracket;
        if (!data.credits_milli) return b === null && !c.rated_milli && !c.variable_minor && !c.quote_minor;
        return b && [b.from_milli, b.through_milli, b.rate_from_milli].every(quantity)
            && b.from_milli <= data.credits_milli && b.through_milli >= data.credits_milli
            && b.rate_from_milli <= b.through_milli && minor(b.flat_minor) && minor(b.rate_minor)
            && c.rated_milli === (b.rate_minor ? Math.max(0, data.credits_milli - b.rate_from_milli) : 0)
            && c.variable_minor === Math.floor((c.rated_milli * b.rate_minor + 500) / 1000)
            && (b.cap_minor === undefined || minor(b.cap_minor))
            && c.quote_minor === Math.min(b.flat_minor + c.variable_minor, b.cap_minor ?? Infinity);
    }
    function render(data, node, money, labels) {
        const c = data.tuition_calculation, b = c.bracket;
        const amount = value => money(value, data.currency);
        const rows = [[labels.credits, credits(data.credits_milli)]];
        if (b) {
            rows.push([labels.credit_range, credits(b.from_milli) + ' – ' + credits(b.through_milli)],
                [labels.flat_minor, amount(b.flat_minor)]);
            if (b.rate_minor) rows.push([labels.rate_from_milli, credits(b.rate_from_milli)],
                [labels.rate_minor, amount(b.rate_minor)], [labels.rated_credits, credits(c.rated_milli)],
                [labels.variable_amount, amount(c.variable_minor)]);
            if (b.cap_minor !== undefined) {
                rows.push([labels.uncapped_tuition, amount(b.flat_minor + c.variable_minor)],
                    [labels.cap_minor, amount(b.cap_minor)]);
            }
        }
        rows.push([labels.tuition_quote, amount(c.quote_minor)],
            [labels.reviewed_quotes, amount(c.covered_minor)],
            ...(c.increases_minor ? [[labels.tuition_increases, amount(c.increases_minor)]] : []),
            ...(c.reductions_minor ? [[labels.tuition_reductions, amount(c.reductions_minor)]] : []),
            [labels.invoiced_tuition, amount(c.invoiced_minor)],
            [labels.tuition_pending, amount(Math.max(0, c.quote_minor - c.covered_minor))]);
        return node('details', { class: 'border rounded p-3 mb-3 text-break' },
            node('summary', { class: 'fw-semibold' }, labels.calculation),
            node('p', { class: 'mt-3' }, data.schedule_name),
            !b ? node('p', {}, labels.zero_credits) : null,
            node('dl', { class: 'detail-list' }, ...rows.flatMap(([label, value]) =>
                [node('dt', {}, label), node('dd', {}, value)])),
            node('p', { class: 'mb-0' }, labels.calculation_help));
    }
    function validInvoiceCaps(lines) {
        return lines.every(line => {
            if (line?.tuition_cap === undefined) return true;
            const cap = line.tuition_cap;
            return line.key === 'tuition' && cap
                && nonnegative(cap.uncapped_minor)
                && [cap.cap_minor, cap.quote_minor, cap.covered_minor, line.quoted_minor].every(minor)
                && Math.min(cap.uncapped_minor, cap.cap_minor) === cap.quote_minor
                && cap.covered_minor + line.quoted_minor === cap.quote_minor;
        });
    }
    function capDetails(line, currency, node, money, labels) {
        const cap = line.tuition_cap;
        if (!cap) return [];
        return [node('dl', { class: 'detail-list text-break' },
            node('dt', {}, labels.uncapped_tuition), node('dd', {}, money(cap.uncapped_minor, currency)),
            node('dt', {}, labels.cap_minor), node('dd', {}, money(cap.cap_minor, currency)),
            node('dt', {}, labels.capped_tuition_at_issue), node('dd', {}, money(cap.quote_minor, currency)),
            node('dt', {}, labels.previously_covered_tuition), node('dd', {}, money(cap.covered_minor, currency)))];
    }
    return { valid, render, validFees, feeDetails, validInvoiceCaps, capDetails };
})();
