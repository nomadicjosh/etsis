/* Private fee views stay in page memory. Browser return URLs never grant payment clearance. */
window.createServiceFees = function (ui) {
    "use strict";
    const { node, request, task, labels: l } = ui;
    const gates = new WeakMap();
    const staffViews = new WeakMap();
    const active = host => window.privateWorkflowActive(host);
    function staffControls(host) {
        if (!staffViews.has(host)) staffViews.set(host, window.createPrivateDecisionControls({ node, task, root: host,
            status: node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' }),
            onDenied: () => { host.removeAttribute('data-private-confirmation-pending'); ui.invalidate?.(host, { retiredTitle: l.title }); },
        }));
        return staffViews.get(host);
    }
    let serial = 0;
    const button = (label, run, glyph = 'arrow-right') => node('button', { type: 'button',
        class: 'btn btn-outline-primary d-inline-flex align-items-center gap-2', onclick: event => task(run, event.currentTarget) },
        node('i', { class: `bi bi-${glyph}`, 'aria-hidden': 'true' }), node('span', {}, label));
    const money = (minor, currency) => {
        const f = new Intl.NumberFormat(undefined, { style: 'currency', currency });
        return f.format(minor / 10 ** f.resolvedOptions().maximumFractionDigits);
    };
    const validQuote = policy => Number.isSafeInteger(policy?.revision) && policy.revision >= 0
        && Number.isSafeInteger(policy.minor) && policy.minor >= 0 && policy.minor <= 2000000000
        && /^[A-Z]{3}$/.test(policy.currency) && typeof policy.waivers === 'boolean';
    const sameQuote = (a, b) => validQuote(a) && validQuote(b)
        && ['revision', 'minor', 'currency', 'waivers'].every(key => a[key] === b[key]);
    const revisedQuote = (item, net = item.net_minor) => validQuote(item.previous_policy) && validQuote(item.policy)
        && item.policy.revision > item.previous_policy.revision && Number.isSafeInteger(net) && net >= 0
        && (net === 0 || item.previous_policy.currency === item.policy.currency);
    const reassessmentBalance = (policy, net) => {
        const due = policy.minor - net;
        return (due < 0 ? l.reassess_excess : l.reassess_due) + ' · ' + money(Math.abs(due), policy.currency);
    };
    const quoteComparison = item => node('dl', { class: 'detail-list text-break' },
        ...[[l.reassess_previous, item.previous_policy], [l.reassess_new, item.policy]].map(([label, policy]) =>
            node('div', {}, node('dt', {}, label),
                node('dd', {}, money(policy.minor, policy.currency) + ' · ' +
                    (policy.waivers ? l.reassess_waivers_allowed : l.reassess_waivers_disallowed)))));
    /** Corrections of a staff payment, completed refund or account credit recorded in error. */
    const corrections = ['void_payment', 'void_refund', 'void_credit'];
    const adjustments = ['payment', 'refund', 'credit', 'bank_return', 'waive', 'void_waiver', ...corrections];
    const heading = (data) => `${l[data.purpose]} · ${data.labels.title}${data.labels.term ? ` · ${data.labels.term}` : ''}`;
    function activityAmount(items) {
        if (!Array.isArray(items) || items.length === 0 ||
            items.some(item => !Number.isSafeInteger(item?.minor) || item.minor <= 0)) return null;
        const total = items.reduce((amount, item) => amount + item.minor, 0);
        return Number.isSafeInteger(total) ? total : null;
    }
    const remainingPayment = (data, net) => data.waived || (data.applied_to && !data.bank_returns?.length)
        ? 0 : Math.max(0, data.policy.minor - net);
    const correctedEntries = data => Array.isArray(data?.corrected) ? data.corrected.filter(item =>
        ['payment', 'refund', 'credit'].includes(item?.action) && Number.isSafeInteger(item.minor) && item.minor > 0) : [];
    function summary(data, publishedPolicy = null) {
        const box = node('section', { class: 'service-fee-summary bg-white border rounded p-3 mb-3', 'aria-label': l.title });
        box.append(node('h3', { class: 'h5' }, heading(data)));
        const list = node('dl', { class: 'row mb-0' });
        const refunds = activityAmount(data.refunds);
        const credits = activityAmount(data.credits);
        const returns = activityAmount(data.bank_returns);
        const excess = Math.max(0, data.net_minor - data.policy.minor);
        const received = refunds !== null || credits !== null || returns !== null || excess > 0
            ? activityAmount(data.payments) : null;
        const remaining = remainingPayment(data, data.net_minor);
        for (const [label, amount] of [
            [l.quoted, data.policy.minor],
            [l.gross_payments, received],
            [l.completed_refund_total, refunds],
            [l.credit_total, credits],
            [l.bank_return_total, returns],
            [l.paid, data.net_minor],
            [l.excess_on_fee, excess > 0 ? excess : null],
            [l.remaining, remaining],
        ]) {
            if (amount === null) continue;
            list.append(node('dt', { class: 'col-sm-5' }, label),
                node('dd', { class: 'col-sm-7' }, money(amount, data.policy.currency)));
        }
        if (data.policy_changed === true && validQuote(publishedPolicy)) {
            list.append(node('dt', { class: 'col-sm-5' }, l.published_quote),
                node('dd', { class: 'col-sm-7' }, money(publishedPolicy.minor, publishedPolicy.currency) + ' · ' +
                    (publishedPolicy.waivers ? l.reassess_waivers_allowed : l.reassess_waivers_disallowed)));
        }
        list.append(node('dt', { class: 'col-sm-5' }, l.assessment_reference),
            node('dd', { class: 'col-sm-7 text-break' }, data.fee_id));
        box.append(list, node('p', { class: 'mb-0 fw-semibold' }, data.applied_to ? l.used : data.waived ? l.waived : data.cleared ? l.cleared : l.due));
        if (data.policy_changed === true && !data.applied_to) {
            box.append(node('p', { class: 'form-text mb-0 mt-2' }, l.retained_quote));
        }
        if ((refunds !== null || credits !== null) && data.applied_to) {
            box.append(node('p', { class: 'form-text mb-0 mt-2' }, l.applied_refund_help));
        }
        if (data.bank_returns?.length) box.append(node('p', { class: 'alert alert-warning mt-3 mb-0' }, l.return_help));
        if (credits !== null) box.append(node('p', { class: 'form-text mb-0 mt-2' }, l.credit_summary_help));
        const corrected = correctedEntries(data);
        if (corrected.length) {
            box.append(node('h4', { class: 'h6 mt-3' }, l.corrected),
                node('ul', { class: 'mb-1', 'aria-label': l.corrected }, ...corrected.map(item =>
                    node('li', {}, `${l['corrected_' + item.action]} · ${money(item.minor, data.policy.currency)}`))),
                node('p', { class: 'form-text mb-0' }, l.corrected_help));
        }
        if (excess > 0) box.append(node('p', { class: 'alert alert-warning mt-3' }, l.overpaid));
        return box;
    }
    async function ownerGate(host, data, onClear, matches, onDenied = null) {
        const generation = Symbol(); gates.set(host, generation);
        const current = () => host.isConnected && gates.get(host) === generation;
        const owned = async (...args) => {
            try { return await request(...args); }
            catch (error) {
                if (current() && [401, 403, 404].includes(error.status)) {
                    gates.set(host, Symbol());
                    if (onDenied) {
                        onDenied();
                        throw error;
                    }
                    host.replaceChildren(node('p', { role: 'status', class: 'alert alert-warning' }, l.denied));
                }
                throw error;
            }
        };
        host.replaceChildren(); host.removeAttribute('role'); host.removeAttribute('aria-label');
        function valid() {
            if (matches(data)) return true;
            gates.set(host, Symbol());
            if (onDenied) {
                onDenied();
                return false;
            }
            const deny = node('p', { role: 'alert', tabindex: '-1' }, l.owner_denied);
            host.replaceChildren(deny);
            deny.focus();
            return false;
        }
        if (!valid()) return;
        if (data.required && !Object.hasOwn(data, 'methods')) {
            data = await owned(`/portal/api/service-fees/${data.fee_id}/`);
            if (!current() || !valid()) return;
        }
        if (!data.required || data.cleared) { await onClear(data); return; }
        host.setAttribute('role', 'region'); host.setAttribute('aria-label', l.due);
        if (ui.activity) host.append(button(l.payment_activity, () => ui.activity('fee', data.fee_id), 'credit-card'));
        host.append(summary(data), node('p', {}, l.checkout_help), node('p', { class: 'form-text' }, l.contact));
        const refresh = button(l.refresh, async () => {
            const fresh = await owned(`/portal/api/service-fees/${data.fee_id}/`);
            if (current()) await ownerGate(host, fresh, onClear, matches, onDenied);
        }, 'arrow-clockwise');
        const send = async choices => {
            const result = await owned(`/portal/api/service-fees/${data.fee_id}/checkout/`, 'POST',
                { ...choices, ...(data.reassessed === true ? { policy_revision: data.policy.revision } : {}) });
            if (!current()) return null;
            if (result.cleared) {
                const fresh = await owned(`/portal/api/service-fees/${data.fee_id}/`);
                if (current()) await ownerGate(host, fresh, onClear, matches, onDenied);
                return null;
            }
            const url = new URL(result.url);
            if (url.protocol !== 'https:' || url.hostname !== 'checkout.stripe.com' || url.username || url.password) throw new Error(l.contact);
            return url.href;
        };
        if (data.pending) {
            host.append(node('section', { class: 'card card-body bg-white mb-3' },
                node('h4', { class: 'h6' }, l[`method_${data.pending.collection}`]),
                node('p', {}, money(data.pending.amount_minor, data.policy.currency)),
                node('p', { class: 'mb-0' }, l.waiting_payment)));
            if (data.pending.can_resume && !data.applied_to) host.append(button(l.resume_checkout, async () => {
                const url = await send({}); if (url && current()) location.assign(url);
            }, 'arrow-repeat'));
            host.append(refresh); return;
        }
        const methods = data.methods || [];
        if (data.applied_to || !methods.length) { host.append(node('p', {}, l.unavailable), refresh); return; }
        const key = `service-fee-checkout-${++serial}`;
        const form = node('form', { class: 'card card-body bg-white border mb-3' });
        const select = node('select', { class: 'form-select', id: `${key}-method`, required: true },
            ...(methods.length > 1 ? [node('option', { value: '' }, l.method_choose)] : []),
            ...methods.map(value => node('option', { value }, l[`method_${value}`])));
        const help = node('p', { class: 'form-text', id: `${key}-help` });
        select.setAttribute('aria-describedby', help.id);
        const explain = () => { help.textContent = select.value === 'ach' ? l.bank_help : select.value === 'card' ? l.card_help : l.method_help; };
        select.addEventListener('change', explain); explain();
        const review = node('button', { class: 'btn btn-outline-primary align-self-start d-inline-flex align-items-center gap-2', type: 'submit' },
            node('i', { class: 'bi bi-eye', 'aria-hidden': 'true' }), node('span', {}, l.review_payment));
        form.append(node('label', { class: 'form-label', for: select.id }, l.method), select, help, review);
        const preview = node('div', { 'aria-live': 'polite' }); let revision = 0;
        const clear = () => { revision++; preview.replaceChildren(); };
        form.addEventListener('input', clear); form.addEventListener('change', clear);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            const at = revision, collection = select.value;
            const confirm = button(l.pay, async () => {
                if (at !== revision) return;
                const url = await send({ collection });
                if (url && current() && at === revision) location.assign(url);
            }, 'shield-lock');
            preview.replaceChildren(node('section', { class: 'card card-body bg-white border mb-3' },
                node('h4', { class: 'h6' }, l.review_checkout), node('p', {}, l[`method_${collection}`]),
                node('p', {}, money(data.available_minor ?? data.policy.minor - data.net_minor, data.policy.currency)),
                node('p', {}, collection === 'ach' ? l.bank_help : l.card_help), confirm));
            confirm.focus();
        });
        host.append(form, preview, refresh);
    }
    function validAdjustmentBalance(item) {
        const balance = item.balance_after;
        if (!adjustments.includes(item.action)) return balance === undefined;
        if (['waive', 'void_waiver'].includes(item.action)
            && (balance?.basis !== (item.action === 'waive' ? 'waived' : 'quote')
                || balance.quote_minor - item.net_minor !== item.minor)) return false;
        if (item.action === 'bank_return' && balance?.basis === 'applied') return false;
        return balance && ['quote', 'waived', 'applied'].includes(balance.basis)
            && [balance.quote_minor, balance.due_minor, balance.excess_minor].every(n => Number.isSafeInteger(n) && n >= 0)
            && balance.quote_minor <= 2000000000
            && balance.due_minor === (balance.basis === 'quote' ? Math.max(0, balance.quote_minor - item.net_minor) : 0)
            && balance.excess_minor === Math.max(0, item.net_minor - balance.quote_minor);
    }
    function adjustmentBalanceText(item, currency) {
        const balance = item.balance_after;
        return [l[item.action + '_quote'], money(balance.quote_minor, currency),
            l[item.action + '_due'], money(balance.due_minor, currency),
            ...(balance.excess_minor ? [l[item.action + '_excess'], money(balance.excess_minor, currency)] : []),
            ...(balance.basis === 'quote' || item.action === 'waive' ? [] : [l['refund_' + balance.basis]])].join(' · ');
    }
    const historyItem = (item, before) => Number.isInteger(item?.version) && item.version >= 1 && item.version < before
        && ['assess', 'reassess', 'apply', 'capture_reserve', 'capture_progress', ...adjustments].includes(item.action)
        && (item.action !== 'assess' || item.version === 1 && validQuote(item.policy))
        && (item.action !== 'reassess' || revisedQuote(item))
        && Number.isSafeInteger(item.net_minor) && validAdjustmentBalance(item)
        && (adjustments.includes(item.action)
            ? Number.isSafeInteger(item.minor) && item.minor > 0
                && typeof item.currency === 'string' && /^[A-Z]{3}$/.test(item.currency)
            : item.minor === null)
        && (['refund', 'credit', 'bank_return', ...corrections].includes(item.action)
            ? Number.isInteger(item.payment_version) && item.payment_version > 1 && item.payment_version < item.version
            : item.payment_version === null)
        && (corrections.includes(item.action)
            ? Number.isInteger(item.corrects_version) && item.corrects_version >= item.payment_version
                && item.corrects_version < item.version
                && (item.action !== 'void_payment' || item.corrects_version === item.payment_version)
            : item.corrects_version === undefined)
        && (item.action === 'void_waiver'
            ? Number.isInteger(item.waiver_version) && item.waiver_version > 1 && item.waiver_version < item.version
            : item.waiver_version == null)
        && typeof item.recorded_at === 'string' && item.recorded_at.length <= 40 && Number.isFinite(Date.parse(item.recorded_at));
    const historyPage = (r, fee, before) => r?.fee_id === fee && r.before === before
        && Array.isArray(r.items) && r.items.length <= 20
        && r.items.every((item, i) => historyItem(item, i === 0 ? before : r.items[i - 1].version))
        && (r.next_before === null || r.items.length === 20 && r.next_before === r.items.at(-1).version && r.next_before > 1);
    // Account credits, like completed refunds, are taken from the original receipt.
    const credited = result => result.credit_minor ?? 0;
    const taken = result => result.refund_minor + credited(result);
    const validPaymentBreakdown = (result, fee, version, adjustmentVersion = undefined) => result?.fee_id === fee
        && result.adjustment?.version === adjustmentVersion
        && historyItem(result.payment, version + 1) && result.payment.action === 'payment'
        && result.payment.version === version
        && Number.isSafeInteger(result.refund_minor) && result.refund_minor >= 0
        && (result.credit_minor === undefined || Number.isSafeInteger(result.credit_minor) && result.credit_minor > 0)
        && [undefined, result.payment.minor].includes(result.corrected_minor)
        && taken(result) <= result.payment.minor
        && [0, result.payment.minor].includes(result.bank_return_minor)
        && verifiedAdjustments(result);
    function verifiedAdjustments(result) {
        const { payment, adjustments, adjustment } = result;
        if (!Array.isArray(adjustments) || adjustments.length > 200 - payment.version) return false;
        let previous = payment.version, refunded = 0, moved = 0, returned = 0, corrected = 0, selected = false;
        for (const entry of adjustments) {
            if (!Number.isInteger(entry?.version) || entry.version <= previous || entry.version > 200
                || entry.payment_version !== payment.version || entry.currency !== payment.currency
                || !Number.isSafeInteger(entry.minor) || entry.minor <= 0 || returned || corrected
                || typeof entry.recorded_at !== 'string' || entry.recorded_at.length > 40
                || !Number.isFinite(Date.parse(entry.recorded_at))) return false;
            previous = entry.version;
            if (entry.action === 'refund') refunded += entry.minor;
            else if (entry.action === 'credit') moved += entry.minor;
            else if (entry.action === 'void_refund') refunded -= entry.minor;
            else if (entry.action === 'void_credit') moved -= entry.minor;
            else if (entry.action === 'void_payment' && entry.minor === payment.minor && !refunded && !moved) corrected = entry.minor;
            else if (entry.action === 'bank_return') returned = entry.minor;
            else return false;
            if (refunded < 0 || moved < 0) return false;
            if (entry.version === adjustment?.version) {
                if (!['action', 'minor', 'currency', 'payment_version', 'recorded_at'].every(key => entry[key] === adjustment[key])
                    || result.payment_net_after_minor !== payment.minor - refunded - moved - returned - corrected) return false;
                selected = true;
            }
        }
        return selected === Boolean(adjustment) && refunded === result.refund_minor && moved === credited(result)
            && returned === result.bank_return_minor && corrected === (result.corrected_minor ?? 0);
    }
    const matchesDecision = (actual, expected) => historyItem(actual, 201)
        && ['version', 'action', 'recorded_at', 'minor', 'net_minor', 'payment_version', 'currency']
            .every(key => actual[key] === expected[key])
        && ['basis', 'quote_minor', 'due_minor', 'excess_minor']
            .every(key => actual.balance_after[key] === expected.balance_after[key]);
    const paymentQuery = item => item.payment_version
        ? { payment_version: item.payment_version, adjustment_version: item.version }
        : { payment_version: item.version };
    const matchesWaiver = (page, fee, item) => historyPage(page, fee, item.waiver_version + 1)
        && page.items[0]?.version === item.waiver_version && page.items[0].action === 'waive'
        && page.items[0].currency === item.currency
        && page.items[0].balance_after.quote_minor === item.balance_after.quote_minor;
    const sourceLabel = item => item.action === 'payment' ? l.payment_details + ' ' + item.version
        : item.waiver_version ? l.waiver_trace + ' ' + item.waiver_version
        : item.payment_version ? l.payment_trace + ' ' + item.payment_version : null;
    function matchesPayment(result, fee, item) {
        if (!validPaymentBreakdown(result, fee, item.payment_version ?? item.version, item.payment_version ? item.version : undefined)) return false;
        if (item.action === 'payment') return matchesDecision(result.payment, item);
        if (result.payment.currency !== item.currency || !matchesDecision(result.adjustment, item)) return false;
        const after = result.payment_net_after_minor;
        // A correction restores the receipt or removes it; the verified breakdown already fixes its amount.
        if (corrections.includes(item.action)) return Number.isSafeInteger(after) && after >= 0
            && after <= result.payment.minor && (item.action !== 'void_payment' || after === 0);
        const current = result.payment.minor - taken(result) - result.bank_return_minor;
        return Number.isSafeInteger(after) && (item.action === 'bank_return'
            ? result.bank_return_minor === item.minor && after === current
            : after >= result.payment.minor - taken(result) && after <= result.payment.minor - item.minor);
    }
    function paymentAmounts(result) {
        const totals = node('dl', { class: 'record-summary record-summary-paired' },
            ...[...(result.adjustment ? [[l.payment_then, result.payment_net_after_minor]] : []),
                [l.payment_refunds, result.refund_minor],
                ...(credited(result) ? [[l.payment_credits, credited(result)]] : []),
                [l.payment_returns, result.bank_return_minor],
                [l.payment_net, result.payment.minor - taken(result) - result.bank_return_minor - (result.corrected_minor ?? 0)]]
                .map(([label, minor]) => node('div', {}, node('dt', {}, label), node('dd', {}, money(minor, result.payment.currency)))));

        if (result.corrected_minor) totals.append(node('div', {}, node('dt', {}, l.payment_corrected),
            node('dd', {}, money(result.corrected_minor, result.payment.currency))));
        if (!result.adjustments.length) return totals;
        let remaining = result.payment.minor;
        const list = node('ol', { class: 'text-break', 'aria-label': l.payment_changes });
        for (const item of result.adjustments) {
            remaining += ['void_refund', 'void_credit'].includes(item.action) ? item.minor : -item.minor;
            list.append(node('li', { class: 'mb-2' }, [l.decision_number + ' ' + item.version,
                l['decision_' + item.action] || l[item.action], item.recorded_at.slice(0, 10),
                money(item.minor, item.currency), l.payment_left, money(remaining, item.currency)].join(' · ')));
        }
        return node('div', {}, totals, node('p', { class: 'fw-semibold' }, l.payment_changes), list);
    }

    function ownerPayment(host, fee, version, currency, back, backLabel) {
        const { view } = window.createOwnerBillingReader({ node, request, task, labels: l, prefix: '/portal/api/service-fees/' });
        const v = view(host, back, backLabel, l.payment_link);
        const load = () => v.run(`${fee}/history/`, result => validPaymentBreakdown(result, fee, version)
            && result.payment.currency === currency, result => {
            const title = node('h2', { class: 'h4', tabindex: '-1' }, l.payment_link);
            v.content.replaceChildren(title, node('p', {}, historyText(result.payment)), paymentAmounts(result));
            v.say(l.owner_loaded);
            title.focus();
        }, load, { payment_version: version });
        v.start(load);
    }
    function historyText(item) {
        const currency = item.currency;
        const label = l['decision_' + item.action] || l[item.action];
        const date = item.recorded_at.slice(0, 10);
        if (item.action === 'assess') return [label, date, money(item.policy.minor, item.policy.currency)].join(' · ');
        if (item.action === 'reassess') return [label, date,
            l.reassess_previous + ' ' + money(item.previous_policy.minor, item.previous_policy.currency),
            l.reassess_new + ' ' + money(item.policy.minor, item.policy.currency),
            l.decision_net + ' ' + money(item.net_minor, item.policy.currency),
            reassessmentBalance(item.policy, item.net_minor)].join(' · ');
        if (item.minor === null) return label + ' · ' + date;
        const number = item.action === 'payment' ? item.version : item.payment_version;
        const waiver = item.action === 'waive' ? item.version : item.waiver_version;
        return [label, date, money(item.minor, currency),
            ...(number ? [l.payment_number + ' ' + number] : []),
            ...(waiver ? [l.waiver_number + ' ' + waiver] : []),
            l.decision_net + ' ' + money(item.net_minor, currency),
            ...(item.balance_after ? [adjustmentBalanceText(item, currency)] : [])].join(' · ');
    }
    function assessmentFinder(key, available, find) {
        const input = node('input', { id: 'fee-search-' + key, type: 'text', autocomplete: 'off',
            spellcheck: 'false', required: true, class: 'form-control' });
        const form = node('form', { role: 'search', 'aria-label': l.find_assessment, class: 'mb-3' },
            node('label', { for: input.id, class: 'form-label' }, l.assessment_reference), input,
            node('button', { type: 'submit', class: 'btn btn-outline-primary mt-2' }, l.find_assessment));
        input.addEventListener('input', () => input.setCustomValidity(''));
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (!available() || !form.isConnected || form.querySelector('button').disabled) return;
            const value = input.value.trim().toUpperCase();
            if (!reference(value)) {
                input.setCustomValidity(l.assessment_invalid);
                input.reportValidity();
                return;
            }
            find(value);
        });
        return form;
    }
    function ownerList(host, purpose, resume, person, showApplication = null, initialFee = null) {
        const { view, navigation, focusRow, page, first, id } = window.createOwnerBillingReader({
            node, request, task, labels: l, prefix: '/portal/api/service-fees/',
        });
        const nonnegative = value => Number.isSafeInteger(value) && value >= 0;
        const label = value => typeof value === 'string' && value.length <= 500;
        const row = item => {
            const d = item.data;
            return id(item.id) && d.required === true && label(d.labels?.title) && label(d.labels?.term ?? '')
                && typeof d.cleared === 'boolean' && typeof d.waived === 'boolean' && (d.applied_to === null || id(d.applied_to))
                && typeof d.policy?.currency === 'string' && /^[A-Z]{3}$/.test(d.policy.currency)
                && nonnegative(d.policy.minor) && Number.isSafeInteger(d.net_minor)
                && (d.net_minor >= 0 || d.bank_returns?.length > 0)
                && (d.bank_returns === undefined || Array.isArray(d.bank_returns))
                && (d.purpose === 'application' ? id(d.target?.program_id) && id(d.target?.term_id)
                    : d.purpose === 'transcript' && id(d.target?.student_id));
        };
        const scope = { person_id: person, purpose };
        const validScope = response => response?.person_id === person && response.purpose === purpose;
        function feeCard(v, data, source) {
            const box = summary(data);
            const current = () => v.active() && box.isConnected;
            const applied = data.applied_to;
            const record = !applied ? null : purpose === 'transcript'
                ? node('a', { class: 'btn btn-outline-primary text-wrap', target: '_blank', rel: 'noopener noreferrer',
                    href: '/portal/student/transcripts/requests/' + applied + '/' }, l.open_request)
                : showApplication && v.button(l.open_application, () => showApplication(applied, current));
            box.append(node('div', { class: 'd-flex flex-wrap gap-2 mt-2' },
                ...(record ? [record] : []),
                ...(ui.activity ? [v.button(l.payment_activity, () => ui.activity('fee', data.fee_id))] : []),
                ...(!data.applied_to && resume ? [v.button(l.resume, () => resume(data, current))] : []),
                v.button(l.history, () => timeline(data, source), false, { 'data-owner-billing-row': data.fee_id })));
            return box;
        }
        function findFee(fee, source, focus = false) {
            const v = view(host, () => listView(source, null, true), l.assessment_return);
            const load = () => v.run('page/', response => validScope(response) && response.fee_id === fee
                && response.after === null && response.next_after === null && Array.isArray(response.items)
                && response.items.length <= 1 && response.items.every(data => data?.fee_id === fee
                    && data.purpose === purpose && row({ id: fee, data })), response => {
                v.controls.replaceChildren();
                const data = response.items[0];
                if (!data) {
                    v.content.replaceChildren();
                    v.say(l.assessment_missing, true);
                    return;
                }
                const card = feeCard(v, data, { fee, source });
                v.content.replaceChildren(card);
                if (focus) focusRow(v, fee, l.owner_missing);
                else {
                    v.say(l.owner_loaded);
                    const title = card.querySelector('h3');
                    title.tabIndex = -1;
                    title.focus();
                }
            }, load, { ...scope, fee_id: fee });
            v.start(load);
        }
        function listView(source = first(), selected = null, returning = false) {
            if (source.fee) return findFee(source.fee, source.source, true);
            const v = view(host);
            const load = (target = source, focus = null) => v.run('page/',
                r => validScope(r) && r.after === target.after && r.fee_id === undefined
                    && Array.isArray(r.items) && r.items.length <= 10 && r.items.every(item => item?.purpose === purpose)
                    && page(r.items.map(data => ({ id: data.fee_id, data })), r.next_after, target, row, false, 10),
                r => {
                    const search = assessmentFinder(purpose, () => v.active(), fee => findFee(fee, target));
                    v.content.replaceChildren(node('h2', { class: 'h4' }, l.title), search,
                        ...r.items.map(data => feeCard(v, data, target)),
                        ...(r.items.length ? [] : [node('p', {}, l.empty)]));
                    navigation(v, target, r.next_after, load);
                    focusRow(v, focus, l.owner_missing);
                    if (returning) {
                        returning = false;
                        search.querySelector('input').focus();
                    }
                }, () => load(target, focus), { ...scope, after: target.after });
            v.start(() => load(source, selected));
        }
        function timeline(data, source) {
            const fee = data.fee_id;
            const v = view(host, () => listView(source, fee), l.owner_back, l.history);
            const text = historyText;
            const payment = (item, target) => {
                const query = paymentQuery(item);
                return v.run(`${fee}/history/`, result => matchesPayment(result, fee, item), result => {
                    const title = node('h2', { class: 'h4', tabindex: '-1' }, l.payment_link);
                    v.content.replaceChildren(title, node('h3', { class: 'h5 text-break' }, heading(data)),
                        node('p', { class: 'text-break' }, text(result.payment)),
                        paymentAmounts(result),
                        ...(item.action === 'payment' ? [] : [node('p', { class: 'text-break' }, text(item))]));
                    v.controls.replaceChildren(v.button(l.history_return, () => load(target, item.version)));
                    v.say(l.owner_loaded);
                    title.focus();
                }, () => payment(item, target), query);
            };
            const original = (item, target) => {
                if (item.action !== 'void_waiver') return payment(item, target);
                const before = item.waiver_version + 1;
                return v.run(`${fee}/history/`, page => matchesWaiver(page, fee, item), page => {
                    const title = node('h2', { class: 'h4', tabindex: '-1' }, l.waiver_link);
                    v.content.replaceChildren(title, node('h3', { class: 'h5 text-break' }, heading(data)),
                        node('p', { class: 'text-break' }, text(page.items[0])), node('p', { class: 'text-break' }, text(item)));
                    v.controls.replaceChildren(v.button(l.history_return, () => load(target, item.version)));
                    v.say(l.owner_loaded);
                    title.focus();
                }, () => original(item, target), { before });
            };
            const load = (target = { after: 201, previous: [] }, focus = null) => v.run(`${fee}/history/`,
                page => historyPage(page, fee, target.after), page => {
                    let selected;
                    const entries = page.items.map(item => {
                        const row = node('li', { class: 'list-group-item text-break' }, node('p', {}, text(item)));
                        const label = sourceLabel(item);
                        if (label) {
                            const link = v.button(label, () => original(item, target));
                            row.append(link);
                            if (focus === item.version) selected = link;
                        }
                        return row;
                    });
                    v.content.replaceChildren(node('h2', { class: 'h4' }, l.history),
                        node('h3', { class: 'h5 text-break' }, heading(data)),
                        entries.length ? node('ol', { class: 'list-group list-group-flush' }, ...entries)
                            : node('p', {}, l.owner_no_history));
                    navigation(v, target, page.next_before, load, l.more_history);
                    v.say(focus && !selected ? l.owner_missing : l.owner_loaded);
                    (selected || v.status).focus();
                }, () => load(target, focus), { before: target.after });
            v.start(load);
        }
        if (id(person) && id(initialFee)) findFee(initialFee, first());
        else if (id(person)) listView();
        else view(host).deny(false);
    }
    async function staffPage(host, container, read, validate, render, focus = false) {
        const controls = staffControls(host);
        const status = node('p', { role: 'status', tabindex: '-1' }, l.owner_loading);
        // Keep transient controls inside the task so a retry cannot retire its return navigation.
        const feedback = node('div', {}, status);
        container.append(feedback);
        let loading = false;
        async function load(retry = null) {
            if (loading || !active(host) || !status.isConnected) return;
            loading = true;
            status.textContent = l.owner_loading;
            try {
                const page = await controls.guard(async () => {
                    const result = await read();
                    if (!validate(result)) throw Object.assign(new Error(controls.labels.denied), { status: 403 });
                    return result;
                });
                if (!active(host) || !status.isConnected) return;
                retry?.remove();
                status.textContent = l.owner_loaded;
                const rendered = render(page);
                if (focus || retry) status.focus();
                else status.remove();
                return rendered;
            } catch (error) {
                if (!active(host) || !status.isConnected || [401, 403, 404].includes(error.status)) return;
                status.textContent = l.owner_failed;
                if (!retry) {
                    const again = button(l.owner_retry, () => load(again), 'arrow-clockwise');
                    feedback.append(again);
                }
                if (focus || retry) status.focus();
            } finally {
                loading = false;
            }
        }
        await load();
    }
    function staffHistorySource(host, data, item, label) {
        const details = node('details', { class: 'mb-2' },
            node('summary', { class: 'text-break' }, label + ' · ' + l.decision_number + ' ' + item.version));
        const waiver = item.action === 'void_waiver';
        const query = waiver ? { before: item.waiver_version + 1 } : paymentQuery(item);
        details.addEventListener('toggle', () => {
            details.querySelector('div')?.remove();
            if (!details.open || !active(host)) return;
            const output = node('div', { class: 'pt-2 text-break' });
            details.append(output);
            void staffPage(host, output,
                () => request(`/sis/service-fees/${data.fee_id}/history/`, 'POST', query),
                result => waiver ? matchesWaiver(result, data.fee_id, item) : matchesPayment(result, data.fee_id, item),
                result => {
                    const source = waiver ? result.items[0] : result.payment;
                    output.append(node('p', {}, historyText(source)));
                    if (!waiver) output.append(paymentAmounts(result));
                });
        });
        return details;
    }
    async function history(host, data, before = 201, list = null) {
        if (!list) {
            list = node('section', { 'data-fee-history': '', class: 'mt-3', 'aria-label': l.history });
            list.append(node('h4', { class: 'h6' }, l.history)); host.append(list);
        }
        await staffPage(host, list,
            () => request(`/sis/service-fees/${data.fee_id}/history/`, 'POST', { before }),
            page => historyPage(page, data.fee_id, before) && page.items.length > 0,
            page => {
                for (const item of page.items) {
                    list.append(node('p', { class: 'border-top pt-2 text-break' },
                        `${historyText(item)}${item.reason ? ` · ${item.reason}` : ''}`));
                    const label = sourceLabel(item);
                    if (label) list.append(staffHistorySource(host, data, item, label));
                }
                if (page.next_before) {
                    const more = button(l.more_history, () => {
                        more.remove();
                        return history(host, data, page.next_before, list);
                    }, 'chevron-down');
                    list.append(more);
                }
            }, before !== 201);
    }
    async function policies() {
        const host = ui.openDrawer(l.policies); host.classList.add('service-fee-workbench');
        const kinds = ['application', 'transcript'];
        const opening = node('p', { role: 'status', tabindex: '-1' });
        const retry = button(l.policy_refresh, load, 'arrow-clockwise');
        host.append(opening, retry);
        async function readPolicies() {
            const response = await request('/sis/service-fees/policies/');
            if (!kinds.every(purpose => response?.[purpose]?.purpose === purpose && validQuote(response[purpose]))) {
                throw Object.assign(new Error(), { status: 403 });
            }
            return response;
        }
        function retire() {
            host.replaceChildren(opening);
            opening.textContent = l.policy_unavailable;
            opening.focus();
        }
        async function load() {
            retry.hidden = true;
            opening.textContent = '';
            try {
                const data = await readPolicies();
                if (!active(host)) return;
                host.replaceChildren(node('p', {}, l.policy_help));
                for (const purpose of kinds) await editor(purpose, data[purpose]);
            } catch (error) {
                if (active(host)) {
                    if ([401, 403, 404].includes(error.status)) retire();
                    else {
                        host.replaceChildren(opening, retry);
                        opening.textContent = l.policy_unavailable; retry.hidden = false; opening.focus();
                    }
                }
            }
        }
        async function editor(purpose, p) {
            let current = p, attempted = null, busy = false;
            const fields = [['minor', l.amount, 'money'], ['currency', l.currency, 'currency'], ['waivers', l.waivers, 'checkbox']];
            const digits = new Intl.NumberFormat(undefined, { style: 'currency', currency: p.currency })
                .resolvedOptions().maximumFractionDigits;
            const form = await ui.buildForm(fields, { ...p, minor: (p.minor / 10 ** digits).toFixed(digits) });
            if (!active(host)) return;
            const baseline = node('p', { class: 'form-text text-break' });
            const status = node('p', { role: 'status', tabindex: '-1' });
            const save = node('button', { type: 'submit', class: 'btn btn-primary' }, l.save);
            const refresh = button(l.policy_refresh, refreshPolicy, 'arrow-clockwise');
            function sync() {
                baseline.textContent = [l.policy_current, money(current.minor, current.currency),
                    current.waivers ? l.reassess_waivers_allowed : l.reassess_waivers_disallowed].join(' · ');
                save.disabled = busy || attempted !== null;
                refresh.disabled = busy;
                refresh.hidden = attempted === null;
            }
            async function refreshPolicy() {
                if (busy || attempted === null || !active(host) || !form.isConnected) return;
                busy = true; sync();
                try {
                    const next = (await readPolicies())[purpose];
                    if (!active(host) || !form.isConnected) return;
                    if (next.revision < current.revision ||
                        next.revision === current.revision && !sameQuote(next, current)) { retire(); return; }
                    current = next;
                    status.textContent = ['minor', 'currency', 'waivers'].every(key => current[key] === attempted[key])
                        ? l.policy_matches : l.policy_draft;
                    attempted = null;
                } catch (error) {
                    if (!active(host) || !form.isConnected) return;
                    if ([401, 403, 404].includes(error.status)) { retire(); return; }
                    status.textContent = l.policy_unavailable;
                } finally {
                    busy = false;
                    if (form.isConnected) { sync(); status.focus(); }
                }
            }
            form.elements.minor.min = '0';
            form.prepend(node('h3', { class: 'h5' }, l[purpose]), baseline);
            form.append(node('div', { class: 'd-flex flex-wrap gap-2' }, save, refresh), status);
            host.append(node('section', { class: 'bg-white border rounded p-3 mb-3' }, form));
            sync();
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (busy || attempted !== null || !active(host) || !form.isConnected || !form.reportValidity()) return;
                const draft = ui.formData(form, fields);
                const expected = { ...draft, revision: current.revision + 1 };
                busy = true; sync();
                void task(async () => {
                    try {
                        const saved = await request(`/sis/service-fees/policies/${purpose}/`, 'POST', {
                            ...draft, version: current.revision,
                        });
                        if (!active(host) || !form.isConnected) return;
                        if (saved?.purpose !== purpose || !sameQuote(saved, expected)) { retire(); return; }
                        current = saved; status.textContent = l.recorded;
                    } catch (error) {
                        if (!active(host) || !form.isConnected) return;
                        if ([401, 403, 404].includes(error.status)) { retire(); return; }
                        if ([400, 422].includes(error.status)) throw error;
                        attempted = draft;
                        status.textContent = l.policy_uncertain;
                        status.focus();
                    } finally {
                        busy = false;
                        if (form.isConnected) sync();
                    }
                });
            });
        }
        await load();
    }
    async function person(personId, back, after = null, host = null, privacy = null, fee = null, returning = false) {
        if (!host) {
            host = ui.openDrawer(l.title); host.append(button(l.back, back, 'arrow-left'), node('p', { class: 'mt-3' }, l.person_help));
            const actions = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' });
            for (const purpose of ['application', 'transcript']) actions.append(button(l[purpose], () => prepare(personId, purpose, back), 'plus-circle'));
            host.append(actions);
            privacy = window.createStudentPrivacyChecks(ui, host, active);
            if (privacy) host.append(privacy.panel);
        }
        const reset = () => person(personId, back, null, null, null, null, true);
        const lookup = value => person(personId, back, null, null, null, value);
        if (fee) host.append(button(l.back_fees, reset, 'arrow-left'));
        const list = node('div');
        host.append(list);
        await staffPage(host, list,
            () => request(`/sis/people/${personId}/service-fees/page/`, 'POST', fee ? { fee_id: fee } : { after }),
            page => page?.person_id === personId && page.after === after && Array.isArray(page.items)
                && (fee ? page.fee_id === fee && page.items.length <= 1 && page.next_after === null
                    && page.items.every(row => row?.fee_id === fee) : page.fee_id === undefined)
                && page.items.length <= 10 && page.items.every((row, i) =>
                    /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(row?.fee_id)
                    && row.person_id === personId && validTarget(row)
                    && (i ? row.fee_id < page.items[i - 1].fee_id : !after || row.fee_id < after))
                && (page.next_after === null || page.items.length === 10 && page.next_after === page.items.at(-1).fee_id),
            page => {
                if (!after && !fee) {
                    const search = assessmentFinder('staff', () => active(host), lookup);
                    list.append(search, findReceipt(host, { person_id: personId }, lookup, privacy));
                    if (returning) search.querySelector('input').focus();
                }
                for (const data of page.items) {
                    const box = summary(data);
                    box.append(button(l.open, () => detail(data, fee ? () => lookup(fee) : reset, back), 'receipt'));
                    if (privacy && noticeStudent(data)) {
                        box.append(privacy.button(noticeStudent(data), heading(data), { person: data.person_id }));
                    }
                    list.append(box);
                }
                if (!page.items.length && !after) list.append(node('p', {}, fee ? l.person_fee_missing : l.empty));
                if (fee) {
                    const target = list.querySelector('h3') || list.lastElementChild;
                    target.tabIndex = -1;
                    target.focus();
                }
                if (page.next_after) {
                    const more = button(l.more, () => {
                        more.remove();
                        return person(personId, back, page.next_after, host, privacy);
                    }, 'chevron-down');
                    list.append(more);
                }
            }, Boolean(after));
    }
    async function prepare(personId, purpose, back) {
        const host = ui.openDrawer(l.prepare); host.classList.add('service-fee-workbench');
        host.append(button(l.back_fees, () => person(personId, back), 'arrow-left'));
        const fields = purpose === 'application' ? [['program_id', l.program, 'lookup', 'programs'], ['term_id', l.term, 'lookup', 'terms']]
            : [['student_id', l.student, 'lookup', 'students']];
        const form = await ui.buildForm(fields);
        if (!active(host)) return;
        const save = node('button', { type: 'submit', class: 'btn btn-primary' }, l.prepare); form.append(save); host.append(form);
        form.addEventListener('submit', event => { event.preventDefault(); task(async () => {
            if (!active(host) || !form.isConnected || !form.reportValidity()) return;
            const target = ui.formData(form, fields);
            const data = await staffControls(host).guard(async () => {
                const result = await request(`/sis/people/${personId}/service-fees/prepare/`, 'POST', { purpose, ...target });
                if (result?.required === false && result.fee_id === null && result.cleared === true) return result;
                if (!sameTarget(result, { person_id: personId, purpose, target })) {
                    throw Object.assign(new Error(staffControls(host).labels.denied), { status: 403 });
                }
                return result;
            });
            if (!active(host)) return;
            if (data.required) return detail(data, () => person(personId, back), back);
            host.append(node('p', { role: 'status', class: 'alert alert-info' }, l.free));
        }, save); });
    }
    const studentOf = data => data.purpose === 'transcript' ? data.target?.student_id : null;
    const noticeStudent = data => studentOf(data) || data.linked_student_id;
    const reference = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const validTarget = data => reference(data?.person_id) && reference(data.fee_id)
        && (data.purpose === 'transcript' ? reference(data.target?.student_id)
            : data.purpose === 'application' && reference(data.target?.program_id) && reference(data.target?.term_id)
                && (data.linked_student_id === undefined || reference(data.linked_student_id)));
    const sameTarget = (data, expected) => validTarget(data) && data.person_id === expected.person_id
        && data.purpose === expected.purpose && (data.purpose === 'transcript'
            ? data.target.student_id === expected.target.student_id
            : data.target.program_id === expected.target.program_id && data.target.term_id === expected.target.term_id);
    function bindPrivacy(host, data) {
        const student = noticeStudent(data);
        if (student && ui.can('sis:student:read')) ui.setStudentPrivacy?.(host, student, data.person_id);
    }
    function refundable(data) {
        if (!validQuote(data?.policy) || !Array.isArray(data.payments) || !Array.isArray(data.refunds)
            || !Array.isArray(data.bank_returns) || typeof data.waived !== 'boolean'
            || (data.applied_to !== null && !reference(data.applied_to))) return [];
        const payments = new Map(), returned = new Set();
        const positive = amount => Number.isSafeInteger(amount) && amount > 0;
        let net = 0;
        for (const row of data.payments) {
            if (!reference(row?.payment_id) || payments.has(row.payment_id) || !positive(row.minor)
                || row.currency !== data.policy.currency) return [];
            payments.set(row.payment_id, { ...row, available: row.minor });
            net += row.minor;
            if (net > 2000000000) return [];
        }
        // Completed refunds and account credits both draw on the original receipt.
        for (const row of [...data.refunds, ...(Array.isArray(data.credits) ? data.credits : [])]) {
            const payment = payments.get(row?.payment_id);
            if (!payment || !positive(row.minor) || row.minor > payment.available) return [];
            payment.available -= row.minor;
            net -= row.minor;
        }
        // A full bank return can follow a partial refund, leaving a negative net.
        for (const row of data.bank_returns) {
            const payment = payments.get(row?.payment_id);
            if (!payment || returned.has(row.payment_id) || row.minor !== payment.minor) return [];
            returned.add(row.payment_id);
            net -= row.minor;
        }
        if (net !== data.net_minor) return [];
        return [...payments.values()].filter(row => row.available > 0 && !returned.has(row.payment_id));
    }
    function feeDrawer(back, recordBack, backLabel) {
        const host = ui.openDrawer(l.title); host.classList.add('service-fee-workbench');
        if (recordBack) host.append(button(l.back, recordBack, 'arrow-left'));
        host.append(node('section', { class: 'my-3', 'aria-label': backLabel }, button(backLabel, back, 'arrow-left')));
        return host;
    }
    function fromJournal(journal, back, backLabel) {
        const host = feeDrawer(back, null, backLabel);
        const fee = journal.accounting.source.fee_id;
        return staffPage(host, host, () => request(`/sis/service-fees/${fee}/`),
            data => validTarget(data) && data.fee_id === fee && validQuote(data.policy)
                && data.policy.currency === journal.currency && Array.isArray(data.payments)
                && Array.isArray(data.refunds) && Array.isArray(data.bank_returns),
            data => showFee(host, data, back, null, backLabel));
    }
    async function detail(expected, back, recordBack = null, backLabel = l.back_fees, observed = null) {
        const host = feeDrawer(back, recordBack, backLabel);
        const render = data => showFee(host, data, back, recordBack, backLabel);
        if (observed) return render(observed);
        return staffPage(host, host, () => currentFee(expected), data => data.fee_id === expected.fee_id, render);
    }
    function waiverCorrection(data) {
        if (!data?.waived || data.applied_to !== null || !data.cleared
            || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(data.correctable_waiver_id)
            || !Number.isSafeInteger(data.net_minor) || data.net_minor < 0
            || !Number.isSafeInteger(data.policy?.minor) || data.net_minor >= data.policy.minor) return null;
        return { waiver_id: data.correctable_waiver_id, minor: data.policy.minor - data.net_minor };
    }
    function correctionSummary(data, change) {
        return node('section', { class: 'alert alert-warning text-break' },
            node('p', {}, l.waiver_correction),
            node('p', {}, l.waiver_reference + ' ', node('code', {}, change.waiver_id)),
            node('p', { class: 'fw-semibold mb-0' }, l.waiver_reopen + ' · ' + money(change.minor, data.policy.currency)));
    }
    /** Staff entries the server says may be corrected as recorded in error now. */
    const correctable = data => Array.isArray(data?.correctable) ? data.correctable.filter(item =>
        corrections.includes(item?.action) && reference(item.id) && reference(item.payment_id)
        && Number.isSafeInteger(item.minor) && item.minor > 0
        && (item.action !== 'void_payment' || item.id === item.payment_id)) : [];
    const creditBlocks = ['no_student', 'no_account', 'accounting'];
    const creditAccounts = data => Array.isArray(data?.credit_accounts) ? data.credit_accounts.filter(a =>
        reference(a?.id) && reference(a.term_id) && typeof a.term_code === 'string' && a.term_code.length <= 40) : [];
    /** Guided choices for resolving excess: a completed refund or account credit of exactly the excess. */
    function excessChoices(data, receipts, excess, accounts, open) {
        const source = receipts.find(p => p.available >= excess) ?? receipts.reduce((a, b) => b.available > a.available ? b : a);
        const amount = Math.min(excess, source.available);
        const draft = { payment_id: source.payment_id, minor: amount };
        const box = node('section', { class: 'border rounded p-3 mb-3', 'aria-label': l.excess_title },
            node('h3', { class: 'h6' }, l.excess_title),
            node('p', {}, `${l.excess_help} ${money(amount, data.policy.currency)}`),
            ...(amount < excess ? [node('p', { class: 'form-text' }, l.excess_split)] : []));
        const choices = node('div', { class: 'd-flex flex-wrap gap-2' },
            button(l.excess_refund, () => open('refund', draft), 'arrow-return-left'));
        if (accounts.length) choices.append(button(l.excess_credit, () => open('credit', draft), 'wallet2'));
        box.append(choices);
        return box;
    }
    async function showFee(host, data, back, recordBack, backLabel) {
        const id = data.fee_id;
        bindPrivacy(host, data);
        host.append(summary(data, data.published_policy));
        if (data.accounting) host.append(node('p', { class: 'form-text' }, l[`accounting_${data.accounting}`]));
        const reassessmentBlock = {
            applied: l.reassess_block_applied,
            currency: l.reassess_block_currency,
            owner: l.reassess_block_owner,
            activity: l.reassess_block_activity,
            waiver: l.reassess_block_waiver,
            waiver_currency: l.reassess_block_waiver_currency,
        };
        if (Object.hasOwn(reassessmentBlock, data.reassessment_block)) {
            host.append(node('p', { class: 'alert alert-info' }, reassessmentBlock[data.reassessment_block]));
        }
        const receipts = refundable(data);
        if (['cancelled', 'withdrawn'].includes(data.service_ended) && data.applied_to) {
            host.append(node('p', { class: 'alert alert-info' },
                l[`service_${data.service_ended}`] + ' ' + (receipts.length ? l.service_ended_refundable : l.service_ended_settled)));
        }

        if (ui.activity) host.append(button(l.payment_activity, () => ui.activity('fee', id,
            () => detail(data, back, recordBack, backLabel), studentOf(data), data.person_id, data.linked_student_id), 'credit-card'));
        const actions = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' });
        if (data.can_reassess === true) actions.append(button(l.reassess,
            () => decision(data, 'reassess', back, {}, recordBack, backLabel), 'arrow-repeat'));
        if (!data.cleared && (!data.applied_to || data.bank_returns?.length)) actions.append(button(l.payment, () => decision(data, 'payment', back, {}, recordBack, backLabel), 'cash-coin'));
        if (!data.cleared && !data.applied_to && data.policy.waivers) actions.append(button(l.waive, () => decision(data, 'waive', back, {}, recordBack, backLabel), 'shield-check'));
        if (waiverCorrection(data)) actions.append(button(l.void_waiver,
            () => decision(data, 'void_waiver', back, {}, recordBack, backLabel), 'shield-x'));
        const accounts = creditAccounts(data);
        const excess = Math.max(0, data.net_minor - data.policy.minor);
        if (receipts.length) {
            actions.append(button(l.refund, () => decision(data, 'refund', back, {}, recordBack, backLabel), 'arrow-return-left'));
            if (accounts.length) actions.append(button(l.credit,
                () => decision(data, 'credit', back, {}, recordBack, backLabel), 'wallet2'));
        }
        host.append(actions);
        if (excess > 0 && receipts.length) host.append(excessChoices(data, receipts, excess, accounts,
            (action, draft) => decision(data, action, back, draft, recordBack, backLabel)));
        if (receipts.length && creditBlocks.includes(data.credit_block)) {
            host.append(node('p', { class: 'form-text' }, l[`credit_block_${data.credit_block}`]));
        }
        const fixes = correctable(data);
        if (fixes.length) {
            const section = node('section', { class: 'border rounded p-3 mb-3', 'aria-label': l.correctable },
                node('h3', { class: 'h6' }, l.correctable), node('p', { class: 'form-text' }, l.correctable_help));
            const list = node('ul', { class: 'list-unstyled mb-0' });
            for (const item of fixes) {
                const kind = item.action.slice(5);
                const text = `${l['corrected_' + kind]} · ${money(item.minor, data.policy.currency)}${item.reference ? ` · ${item.reference}` : ''} · ${item.id.slice(-6)}`;
                const fix = button(l['correct_' + kind], () => decision(data, item.action, back, { id: item.id }, recordBack, backLabel), 'x-circle');
                fix.setAttribute('aria-label', `${l['correct_' + kind]}: ${text}`);
                list.append(node('li', { class: 'd-flex flex-wrap align-items-center gap-2 mb-2' }, node('span', {}, text), fix));
            }
            section.append(list);
            host.append(section);
        }
        host.append(findReceipt(host, data));
        for (const key of ['payments', 'refunds', 'credits', 'bank_returns']) {
            if (!data[key]?.length) continue;
            const section = node('section', { class: 'bg-white border rounded p-3 mb-3' }, node('h3', { class: 'h5' }, l[key]));
            for (const item of data[key]) {
                const term = key === 'credits' ? accounts.find(a => a.id === item.account_id)?.term_code : null;
                section.append(node('p', {}, `${money(item.minor, data.policy.currency)}${item.method ? ` · ${l[item.method] || item.method}` : ''}${item.reference ? ` · ${item.reference}` : ''}${term ? ` · ${l.credit_account} ${term}` : ''}`));
            }
            host.append(section);
        }
        await history(host, data);
    }
    function findReceipt(host, data, openAssessment = null, privacy = null) {
        const path = openAssessment ? `/sis/people/${data.person_id}/service-fees/find-receipt/`
            : `/sis/service-fees/${data.fee_id}/find-receipt/`;
        const field = node('input', { class: 'form-control', required: true, maxlength: 26, autocomplete: 'off' });
        const submit = node('button', { type: 'submit', class: 'btn btn-outline-primary' }, l.decision_find);
        const result = node('div', { 'aria-live': 'polite', class: 'mt-2 text-break' });
        const form = node('form', { class: 'border-top py-3' },
            node('label', { class: 'form-label d-block' }, l.decision_reference, field), submit, result);
        const reference = /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/;
        const valid = (receipt, id) => receipt?.operation_id === id && reference.test(receipt.fee_id)
            && (openAssessment ? receipt.person_id === data.person_id && /^[A-Z]{3}$/.test(receipt.currency)
                && (receipt.linked_student_id === undefined || reference.test(receipt.linked_student_id))
                : receipt.fee_id === data.fee_id && (receipt.action === 'reassess' || receipt.currency === data.policy.currency))
            && ['waive', 'void_waiver', 'payment', 'refund', 'credit', 'reassess', ...corrections].includes(receipt.action)
            && Number.isSafeInteger(receipt.version) && receipt.version > 1
            && (receipt.action === 'reassess'
                ? revisedQuote(receipt) && receipt.minor === receipt.policy.minor && receipt.currency === receipt.policy.currency
                : Number.isSafeInteger(receipt.minor) && receipt.minor > 0)
            && Number.isSafeInteger(receipt.net_minor) && validAdjustmentBalance(receipt)
            && (receipt.action !== 'void_waiver' || reference.test(receipt.waiver_id))
            && (['refund', 'credit', ...corrections].includes(receipt.action) ? reference.test(receipt.payment_id) : receipt.payment_id === null)
            && (['credit', 'void_credit'].includes(receipt.action) ? reference.test(receipt.account_id) : receipt.account_id === undefined)
            && (['void_refund', 'void_credit'].includes(receipt.action) ? reference.test(receipt.corrected_id) : receipt.corrected_id === undefined)
            && typeof receipt.recorded_at === 'string' && Number.isFinite(Date.parse(receipt.recorded_at));
        const fail = text => result.replaceChildren(node('p', { role: 'alert' }, text));
        let revision = 0;
        const clear = () => {
            revision++;
            privacy?.clear();
            result.replaceChildren();
        };
        field.addEventListener('input', clear);
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (!active(host) || submit.disabled) return;
            clear();
            const id = field.value.trim().toUpperCase(), current = revision;
            if (!reference.test(id)) { fail(l.decision_missing); return; }
            result.append(node('p', { role: 'status' }, l.owner_loading));
            task(() => staffControls(host).guard(async () => {
                let receipt;
                try {
                    receipt = await request(path, 'POST', { operation_id: id });
                } catch (error) {
                    if ([401, 403].includes(error.status)) throw error;
                    if (active(host) && form.isConnected && current === revision)
                        fail(error.status === 404 ? l.decision_missing : l.decision_failed);
                    return;
                }
                if (!active(host) || !form.isConnected || current !== revision) return;
                if (!valid(receipt, id)) {
                    throw Object.assign(new Error(staffControls(host).labels.denied), { status: 403 });
                }
                const title = node('h3', { class: 'h5', tabindex: '-1' }, l.decision_saved);
                result.replaceChildren(title, node('p', {}, l.decision_reference + ' ' + id),
                    node('p', {}, l['decision_' + receipt.action] + ' · ' + money(receipt.minor, receipt.currency)),
                    node('p', {}, l.decision_date + ' ' + new Date(receipt.recorded_at).toLocaleString()),
                    node('p', {}, l.decision_net + ' · ' + money(receipt.net_minor, receipt.currency)));
                if (receipt.action === 'reassess') result.append(quoteComparison(receipt),
                    node('p', {}, reassessmentBalance(receipt.policy, receipt.net_minor)));
                if (receipt.action === 'void_waiver') result.append(node('p', {}, l.waiver_reference + ' ' + receipt.waiver_id));
                if (receipt.balance_after) result.append(node('p', {}, adjustmentBalanceText(receipt, receipt.currency)));
                if (receipt.payment_id) result.append(node('p', {}, l.receipt + ' ' + receipt.payment_id));
                if (receipt.account_id) result.append(node('p', {}, l.credit_account_reference + ' ' + receipt.account_id));
                if (receipt.corrected_id) result.append(node('p', {}, l.correction_entry + ' ' + receipt.corrected_id));
                if (openAssessment) result.append(node('p', {}, l.assessment_reference + ' ' + receipt.fee_id),
                    button(l.open_assessment, () => openAssessment(receipt.fee_id), 'receipt'));
                if (privacy && receipt.linked_student_id) {
                    result.append(privacy.button(receipt.linked_student_id, l.decision_saved, { person: data.person_id }));
                }
                const comparison = node('div', { 'aria-live': 'polite' });
                const compare = button(l.decision_compare, () => staffControls(host).guard(async () => {
                    const stillSelected = () => active(host) && current === revision && comparison.isConnected;
                    comparison.replaceChildren(node('p', { role: 'status' }, l.owner_loading));
                    let fee;
                    try {
                        fee = await request(`/sis/service-fees/${receipt.fee_id}/`);
                    } catch (error) {
                        if (!stillSelected()) return;
                        if ([401, 403, 404].includes(error.status)) throw error;
                        comparison.replaceChildren(node('p', { role: 'alert' }, l.owner_failed));
                        return;
                    }
                    if (!stillSelected()) return;
                    const totals = [fee?.payments, fee?.refunds, fee?.bank_returns, fee?.credits ?? []].map(items =>
                        Array.isArray(items) && items.length === 0 ? 0 : activityAmount(items));
                    const [gross, refunds, returns, credits] = totals;
                    if (!validTarget(fee) || fee.fee_id !== receipt.fee_id || fee.person_id !== data.person_id
                        || (!openAssessment && !sameTarget(fee, data)) || !validQuote(fee.policy)
                        || !Number.isSafeInteger(fee.version) || fee.version < receipt.version
                        || (fee.version === receipt.version && (fee.net_minor !== receipt.net_minor
                            || fee.policy.currency !== receipt.currency))
                        || totals.includes(null) || !Number.isSafeInteger(fee.net_minor)
                        || fee.net_minor !== gross - refunds - credits - returns
                        || typeof fee.waived !== 'boolean' || typeof fee.cleared !== 'boolean'
                        || (fee.applied_to !== null && !reference.test(fee.applied_to))) {
                        throw Object.assign(new Error(staffControls(host).labels.denied), { status: 403 });
                    }
                    const heading = node('h4', { class: 'h6', tabindex: '-1' }, l.decision_current);
                    const balances = node('dl', { class: 'detail-list text-break' }, ...[
                        [l.quoted, fee.policy.minor], [l.gross_payments, gross], [l.completed_refund_total, refunds],
                        ...(credits ? [[l.credit_total, credits]] : []),
                        [l.bank_return_total, returns], [l.paid, fee.net_minor],
                        [l.remaining, remainingPayment(fee, fee.net_minor)],
                    ].map(([label, amount]) => node('div', {}, node('dt', {}, label),
                        node('dd', {}, money(amount, fee.policy.currency)))));
                    comparison.replaceChildren(node('section', { 'aria-label': l.decision_current }, heading, balances,
                        node('p', {}, fee.applied_to ? l.used : fee.waived ? l.waived : fee.cleared ? l.cleared : l.due)));
                    heading.focus();
                }), 'arrow-repeat');
                result.append(node('p', { class: 'form-text' }, l.decision_original),
                    compare, comparison,
                    button(l.decision_clear, () => { clear(); field.value = ''; field.focus(); }, 'x-lg'));
                title.focus();
            }), submit);
        });
        return form;
    }
    function entrySummary(data, entry) {
        return node('section', { class: 'alert alert-warning text-break', 'aria-label': l.correction_entry },
            node('p', { class: 'fw-semibold' }, l.correction_entry),
            node('p', {}, `${l['corrected_' + entry.action.slice(5)]} · ${money(entry.minor, data.policy.currency)}${entry.reference ? ` · ${entry.reference}` : ''}`),
            node('p', { class: 'mb-0' }, l.receipt + ' ', node('code', {}, entry.payment_id)));
    }
    async function decision(data, action, back, draft = {}, recordBack = null, backLabel = l.back_fees) {
        const host = ui.openDrawer(l[action]); host.classList.add('service-fee-workbench'); host.append(button(l.edit, () => detail(data, back, recordBack, backLabel), 'arrow-left'), summary(data));
        bindPrivacy(host, data);
        function changedQuote(current, values) {
            const view = ui.openDrawer(l[action]);
            view.classList.add('service-fee-workbench');
            bindPrivacy(view, current);
            const warning = node('p', { role: 'alert', tabindex: '-1', class: 'alert alert-warning' }, l.draft_quote_changed);
            const original = node('section', { class: 'record-section text-break', 'aria-label': l.original_draft },
                node('h3', { class: 'h6' }, l.original_draft));
            if (Number.isSafeInteger(values.minor))
                original.append(node('p', {}, money(values.minor, data.policy.currency) + ' · ' + data.policy.currency));
            if (values.method) original.append(node('p', {}, l[values.method] || values.method));
            if (values.reference) original.append(node('p', {}, values.reference));
            original.append(node('p', {}, values.reason));
            view.append(button(l.edit, () => detail(current, back, recordBack, backLabel), 'arrow-left'),
                warning, quoteComparison({ previous_policy: data.policy, policy: current.policy }), original);
            warning.focus();
        }
        const correction = action === 'void_waiver' ? waiverCorrection(data) : null;
        const entry = corrections.includes(action) ? correctable(data).find(item => item.action === action && item.id === draft.id) : null;
        const entryKey = entry ? `${action.slice(5)}_id` : null;
        if (corrections.includes(action)) {
            if (!entry) {
                const notice = node('p', { role: 'alert', tabindex: '-1', class: 'alert alert-warning' }, l.correction_changed);
                host.append(notice);
                notice.focus();
                return;
            }
            host.append(entrySummary(data, entry), node('p', { class: 'alert alert-info' }, l.correction_help),
                ...(action === 'void_credit' ? [node('p', { class: 'form-text' }, l.correction_credit_help)] : []));
        } else if (action === 'void_waiver') {
            if (!correction || (draft.waiver_id && (draft.waiver_id !== correction.waiver_id || draft.minor !== correction.minor))) {
                host.append(node('p', { role: 'alert' }, l.waiver_changed));
                return;
            }
            host.append(correctionSummary(data, correction));
        } else if (action === 'reassess') {
            if (data.can_reassess !== true) {
                host.append(node('p', { role: 'alert' }, l.reassess_changed));
                return;
            }
            host.append(node('p', { class: 'form-text' }, l.reassess_help));
        } else if (action !== 'waive') host.append(node('p', { class: 'alert alert-info' },
            action === 'refund' ? l.refund_help : action === 'credit' ? l.credit_help : l.receipt_help));
        const takesReceipt = ['refund', 'credit'].includes(action);
        const receipts = takesReceipt ? refundable(data) : [];
        const accounts = action === 'credit' ? creditAccounts(data) : [];
        if (takesReceipt && (!receipts.length || draft.payment_id && !receipts.some(p => p.payment_id === draft.payment_id)
            || action === 'credit' && (!accounts.length || draft.account_id && !accounts.some(a => a.id === draft.account_id)))) {
            const notice = node('p', { role: 'alert', tabindex: '-1', class: 'alert alert-warning' },
                action === 'credit' ? l.credit_changed : l.refund_changed);
            host.append(notice);
            notice.focus();
            return;
        }
        const receiptChoice = ['payment_id', l.receipt, 'choice', receipts.map(p => ({ value: p.payment_id,
            label: `${money(p.minor, p.currency)}${p.reference ? ` · ${p.reference}` : ''} · ${p.payment_id.slice(-6)} · ${l.refundable} ${money(p.available, data.policy.currency)}` }))];
        const fields = action === 'payment' ? [['minor', l.amount, 'money'], ['method', l.method, 'choice', ['cash', 'check', 'card', 'bank_transfer', 'wire_transfer', 'money_order', 'paypal', 'other'].map(value => ({ value, label: l[value] }))], ['reference', l.reference, 'text', '', false]]
            : action === 'refund' ? [receiptChoice, ['minor', l.amount, 'money'], ['reference', l.refund_reference]]
            : action === 'credit' ? [receiptChoice, ['minor', l.amount, 'money'], ['account_id', l.credit_account, 'choice',
                accounts.map(a => ({ value: a.id, label: `${l.credit_account} ${a.term_code}` }))]] : [];
        fields.push(['reason', l.reason, 'textarea']);
        const digits = new Intl.NumberFormat(undefined, { style: 'currency', currency: data.policy.currency }).resolvedOptions().maximumFractionDigits;
        const preset = { ...draft };
        delete preset.id;
        if (preset.minor !== undefined) preset.minor = (preset.minor / 10 ** digits).toFixed(digits);
        const form = await ui.buildForm(fields, preset); form.dataset.currency = data.policy.currency;
        if (!active(host)) return;
        if (form.elements.minor) {
            const digits = new Intl.NumberFormat(undefined, { style: 'currency', currency: data.policy.currency }).resolvedOptions().maximumFractionDigits;
            form.elements.minor.min = form.elements.minor.step = String(10 ** -digits);
            form.elements.minor.max = String(2000000000 / 10 ** digits);
        }
        let updateLimit = () => {};
        if (takesReceipt) {
            const select = form.elements.payment_id, amount = form.elements.minor;
            if (draft.minor === undefined) amount.value = '';
            const limit = node('p', { id: 'fee-refund-available', role: 'status', class: 'form-text' });
            amount.setAttribute('aria-describedby', [amount.getAttribute('aria-describedby'), limit.id].filter(Boolean).join(' '));
            amount.after(limit);
            updateLimit = () => {
                const source = receipts.find(p => p.payment_id === select.value);
                limit.textContent = source ? `${l.refundable}: ${money(source.available, data.policy.currency)}` : '';
                if (source) amount.max = (source.available / 10 ** digits).toFixed(digits);
                else amount.removeAttribute('max');
            };
            select.addEventListener('change', () => updateLimit());
            updateLimit();
        }
        if (action === 'refund') {
            const select = form.elements.payment_id;
            const refundReference = form.elements.reference;
            const duplicate = node('p', { id: 'fee-refund-duplicate', role: 'status', class: 'form-text text-danger' });
            refundReference.setAttribute('aria-describedby',
                [refundReference.getAttribute('aria-describedby'), duplicate.id].filter(Boolean).join(' '));
            refundReference.after(duplicate);
            const checkReference = () => {
                const value = refundReference.value.trim();
                const repeated = data.refunds.some(item => item.payment_id === select.value && item.reference === value);
                duplicate.textContent = repeated ? l.refund_duplicate : '';
                refundReference.setCustomValidity(duplicate.textContent);
            };
            select.addEventListener('change', checkReference);
            refundReference.addEventListener('input', checkReference);
            checkReference();
        }
        form.elements.reason.maxLength = 1000;
        let revision = 0;
        form.addEventListener('input', () => { revision++; });
        form.addEventListener('change', () => { revision++; });
        const review = node('button', { type: 'submit', class: 'btn btn-primary' }, l.review); form.append(review); host.append(form);
        form.addEventListener('submit', event => { event.preventDefault(); task(async () => {
            if (!active(host) || !form.isConnected || !form.reportValidity()) return;
            const values = ui.formData(form, fields), reason = values.reason; delete values.reason;
            if (correction) Object.assign(values, correction);
            if (entry) values[entryKey] = entry.id;
            if (action === 'payment') values.reference ??= null;
            const ticket = ++revision, inputs = [...form.querySelectorAll('input, select, textarea')].map(input => [input, input.disabled]);
            inputs.forEach(([input]) => { input.disabled = true; });
            let result, reviewedPayment;
            try { result = await staffControls(host).guard(async () => {
                const reviewed = await request(`/sis/service-fees/${data.fee_id}/review/`, 'POST', { action, details: values, reason });
                if (takesReceipt) {
                    reviewedPayment = refundable(reviewed?.summary).find(row => row.payment_id === values.payment_id);
                }
                if (reviewed?.fee_id !== data.fee_id || reviewed.summary?.fee_id !== data.fee_id
                    || !sameTarget(reviewed.summary, data) || noticeStudent(reviewed.summary) !== noticeStudent(data)
                    || reviewed.action !== action || reviewed.reason !== reason.trim()
                    || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(reviewed.operation_id)
                    || !Number.isSafeInteger(reviewed.summary.version) || reviewed.summary.version < data.version
                    || !validQuote(reviewed.summary.policy) || !reviewed.review_token
                    || correction && (waiverCorrection(reviewed.summary)?.waiver_id !== correction.waiver_id
                        || waiverCorrection(reviewed.summary)?.minor !== correction.minor
                        || reviewed.summary.policy.currency !== data.policy.currency)
                    || entry && (reviewed.details.minor !== entry.minor || reviewed.details.payment_id !== entry.payment_id
                        || reviewed.summary.policy.currency !== data.policy.currency
                        || !correctable(reviewed.summary).some(item => item.action === action && item.id === entry.id))
                    || takesReceipt && (!reviewedPayment || reviewedPayment.available < values.minor
                        || reviewedPayment.currency !== data.policy.currency
                        || reviewed.summary.policy?.currency !== data.policy.currency)
                    || action === 'credit' && (reviewed.details.currency !== data.policy.currency
                        || !creditAccounts(reviewed.summary).some(a => a.id === values.account_id))
                    || action === 'reassess' && (reviewed.summary.net_minor !== data.net_minor
                        || !reviewed.details || !revisedQuote(reviewed.details, reviewed.summary.net_minor)
                        || !sameQuote(reviewed.details.previous_policy, reviewed.summary.policy)
                        || !sameQuote(reviewed.details.previous_policy, data.policy))
                    || !reviewed.details || Object.keys(values).some(key => reviewed.details[key] !== values[key]))
                    throw Object.assign(new Error(staffControls(host).labels.denied), { status: 403 });
                return reviewed;
            }); } finally { if (active(host) && form.isConnected) inputs.forEach(([input, disabled]) => { input.disabled = disabled; }); }
            if (!active(host) || !form.isConnected || ticket !== revision) return;
            if (!sameQuote(result.summary.policy, data.policy)) return changedQuote(result.summary, { ...values, reason });
            const confirmHost = ui.openDrawer(l.review); confirmHost.classList.add('service-fee-workbench');
            bindPrivacy(confirmHost, data);
            const controls = staffControls(confirmHost);
            controls.protect();
            const revise = button(l.edit, async () => {
                if (controls.pending || !active(confirmHost)) return;
                const current = await controls.guard(async () => {
                    const fresh = await currentFee(data);
                    if (noticeStudent(fresh) !== noticeStudent(data) || !validQuote(fresh.policy)
                        || !Number.isSafeInteger(fresh.version) || fresh.version < result.summary.version)
                        throw Object.assign(new Error(controls.labels.denied), { status: 403 });
                    return fresh;
                });
                if (!active(confirmHost)) return;
                if (!sameQuote(current.policy, data.policy)) return changedQuote(current, { ...values, reason });
                await decision(current, action, back, { ...values, reason }, recordBack, backLabel);
            }, 'arrow-left');
            confirmHost.append(revise, summary(result.summary),
                node('p', {}, l.review_help), node('p', { class: 'fw-semibold' }, l[action]), node('p', {}, result.reason));
            confirmHost.append(node('p', { class: 'text-break' }, l.decision_reference + ' ' + result.operation_id),
                node('p', { class: 'form-text' }, l.decision_keep));
            if (correction) confirmHost.append(correctionSummary(result.summary, correction));
            else if (entry) confirmHost.append(entrySummary(result.summary, entry),
                ...(action === 'void_credit' ? [node('p', { class: 'form-text' }, l.correction_credit_help)] : []));
            else if (action === 'reassess') {
                confirmHost.append(quoteComparison(result.details),
                    node('p', {}, reassessmentBalance(result.details.policy, result.summary.net_minor)));
            } else if (result.details.minor) confirmHost.append(node('p', {}, money(result.details.minor, data.policy.currency)));
            if (result.details.method) confirmHost.append(node('p', {}, `${l.method}: ${l[result.details.method] || result.details.method}`));
            if (takesReceipt) {
                const original = reviewedPayment;
                const net = result.summary.net_minor - result.details.minor;
                const account = action === 'credit' ? creditAccounts(result.summary).find(a => a.id === result.details.account_id) : null;
                if (account) confirmHost.append(node('p', { class: 'text-break' },
                    `${l.credit_account} ${account.term_code} · ${account.id}`));
                const excess = Math.max(0, net - result.summary.policy.minor);
                confirmHost.append(node('p', { class: 'text-break' },
                    `${l.receipt}: ${money(original.minor, data.policy.currency)}${original.reference ? ` · ${original.reference}` : ''} · ${original.payment_id}`),
                    node('p', {}, `${l[action + '_left']}: ${money(original.available - result.details.minor, data.policy.currency)}`),
                    node('dl', { class: 'record-summary record-summary-paired' },
                        ...[[l[action + '_net'], net], [l[action + '_due'], remainingPayment(result.summary, net)],
                            ...(excess > 0 ? [[l[action + '_excess'], excess]] : [])].map(([label, amount]) =>
                            node('div', {}, node('dt', {}, label), node('dd', {}, money(amount, data.policy.currency))))));
                if (result.summary.applied_to && !result.summary.refunds.length && !result.summary.credits?.length) {
                    confirmHost.append(node('p', { class: 'form-text' }, l.applied_refund_help));
                }
            }
            if (result.details.reference) confirmHost.append(node('p', {}, result.details.reference));
            if (takesReceipt) confirmHost.append(node('p', { class: 'alert alert-info' },
                action === 'credit' ? l.credit_help : l.refund_help));
            let recorded = false;
            const { summary: reviewedFee, ...command } = result;
            async function resolve(check) {
                if (!recorded) {
                    const path = check ? 'receipt' : 'confirm';
                    const saved = await request(`/sis/service-fees/${data.fee_id}/${path}/`, 'POST', command);
                    if (!active(confirmHost)) return null;
                    if (saved?.status !== 'recorded' || saved.fee_id !== data.fee_id
                        || saved.operation_id !== result.operation_id || saved.action !== action) {
                        throw new Error(l.unverified);
                    }
                    recorded = true;
                }
                try {
                    const fee = await currentFee(data);
                    if (!Number.isSafeInteger(fee.version) || fee.version <= reviewedFee.version) {
                        throw new Error(l.unverified);
                    }
                    return fee;
                } catch (error) {
                    if (error.status === 404) error.status = 403;
                    if (![401, 403].includes(error.status)) error.status = 503;
                    throw error;
                }
            }
            controls.mount(confirmHost, {
                label: l.confirm, revise: [revise],
                readRecovery: () => recorded ? { label: l.reload_fee, message: l.saved_fee } : null,
                checkSaved: {
                    label: l.check_saved, failed: l.unverified,
                    available: () => !recorded, read: () => resolve(true),
                },
                commit: () => controls.guard(async () => {
                    confirmHost.setAttribute('data-private-confirmation-pending', '');
                    try {
                        return await resolve(false);
                    } catch (error) {
                        if ([400, 401, 403, 404, 409, 410, 422].includes(error.status))
                            confirmHost.removeAttribute('data-private-confirmation-pending');
                        throw error;
                    }
                }),
                saved: async current => {
                    confirmHost.removeAttribute('data-private-confirmation-pending');
                    if (!active(confirmHost)) return;
                    ui.notify?.(l.recorded); await detail(data, back, recordBack, backLabel, current);
                },
            });
        }, review); });
    }
    async function currentFee(expected) {
        const id = expected.fee_id;
        const current = await request(`/sis/service-fees/${id}/`);
        if (current?.fee_id !== id || !sameTarget(current, expected) || !Array.isArray(current.payments) || !Array.isArray(current.refunds)) throw Object.assign(new Error(JSON.parse(document.getElementById('workflow-recovery-labels').textContent).denied), { status: 403 });
        return current;
    }
    return { policies, person, detail, fromJournal, ownerGate, ownerList, ownerPayment, summary };
};
