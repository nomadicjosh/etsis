/* Retain one reviewed proof until the saved billing result is known. */
window.createBillingBatchRecovery = function (ui, body, chosen, restart) {
    'use strict';
    const { node, request, money, openRecord, billingLabels: L } = ui;
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const count = value => Number.isSafeInteger(value) && value >= 0;
    const label = (key, field, value) => L[key].replace('{' + field + '}', () => value);
    const button = (text, primary = false) => node('button', {
        type: 'button', class: 'btn text-wrap ' + (primary ? 'btn-primary' : 'btn-outline-primary'),
    }, text);
    const message = () => node('p', { role: 'status', tabindex: '-1', class: 'form-text text-break' });
    const notice = message();
    const input = node('input', { id: 'billing-reference', class: 'form-control', required: true,
        autocomplete: 'off', spellcheck: 'false', maxlength: 26 });
    const lookup = node('button', { type: 'submit', class: 'btn btn-outline-primary mt-2' }, L.lookup);
    const finder = node('form', { class: 'mt-2' },
        node('label', { for: input.id, class: 'form-label' }, L.reference), input, lookup, notice);
    body.append(node('details', { class: 'mb-3' }, node('summary', {}, L.find), finder));
    let state = 'editing', pending = null;
    const live = () => window.privateWorkflowActive(body);
    const editing = () => live() && state === 'editing';
    const announce = (host, text, error = true) => {
        host.textContent = text;
        host.setAttribute('role', error ? 'alert' : 'status');
        if (error) host.focus();
    };
    function retire() {
        pending = null;
        state = 'retired';
        input.value = '';
        chosen.clear();
        body.removeAttribute('data-private-confirmation-pending');
        body.replaceChildren(notice);
        ui.invalidate?.(body, { retiredTitle: L.denied });
        announce(notice, L.denied);
    }
    function totals(values) {
        return Array.isArray(values) && values.length <= 25
            && values.every(row => row && /^[A-Z]{3}$/.test(row.currency) && count(row.minor))
            && new Set(values.map(row => row.currency)).size === values.length;
    }
    function validReview(data, term) {
        return id(data?.operation_id) && data.term?.id === term && typeof data.review_token === 'string'
            && data.review_token.length > 0 && data.review_token.length <= 600000
            && count(data.blocked) && count(data.new_charges) && totals(data.totals)
            && Array.isArray(data.rules) && Array.isArray(data.students) && data.students.length === chosen.size
            && new Set(data.students.map(row => row?.student_id)).size === chosen.size
            && data.students.every(row => row && chosen.has(row.student_id) && id(row.student_id)
                && typeof row.name === 'string' && typeof row.institutional_id === 'string'
                && count(row.new_charges) && Array.isArray(row.items) && Array.isArray(row.problems))
            && data.students.reduce((n, row) => n + row.new_charges, 0) === data.new_charges
            && data.students.filter(row => row.problems.length).length === data.blocked
            && consistentCharges(data);
    }
    function consistentCharges(data) {
        if (data.rules.length > 500 || data.rules.some(rule => !id(rule?.id) || typeof rule.name !== 'string'
            || !count(rule.minor) || !rule.minor || !/^[A-Z]{3}$/.test(rule.currency))) return false;
        const rules = new Map(data.rules.map(rule => [rule.id, rule]));
        if (rules.size !== data.rules.length) return false;
        const sums = new Map();
        let lines = 0;
        for (const row of data.students) {
            const seen = new Set();
            let charges = 0, amount = 0;
            if (row.account_id !== null && !id(row.account_id)) return false;
            for (const item of row.items) {
                const rule = rules.get(item?.rule_id);
                if (!rule || ++lines > 2000 || seen.has(rule.id)
                    || !['new', 'reversed', 'posted', 'registration'].includes(item.status)
                    || (item.status === 'registration') !== (rule.basis === 'registered_credit')) return false;
                seen.add(rule.id);
                if (item.status !== 'new') continue;
                if (!row.problems.length && rule.currency !== row.currency) return false;
                charges++;
                amount += rule.minor;
            }
            if (charges !== row.new_charges) return false;
            if (row.problems.length) continue;
            if (row.charge_minor !== amount || !Number.isSafeInteger(row.balance_before_minor)
                || !Number.isSafeInteger(row.balance_after_minor)
                || row.balance_before_minor + amount !== row.balance_after_minor) return false;
            if (charges) sums.set(row.currency, (sums.get(row.currency) || 0) + amount);
        }
        return sums.size === data.totals.length && data.totals.every(row => sums.get(row.currency) === row.minor);
    }
    function verified(data, reference, review) {
        if (data?.batch_id !== reference || !id(data.term_id) || !count(data.posted) || !count(data.accounts_created)
            || !totals(data.totals) || !Array.isArray(data.students) || !data.students.length || data.students.length > 25
            || !data.students.every(row => row && id(row.student_id) && typeof row.created === 'boolean'
                && count(row.posted) && (id(row.account_id) || row.account_id === null && !row.created && !row.posted))
            || new Set(data.students.map(row => row.student_id)).size !== data.students.length
            || data.students.reduce((sum, row) => sum + row.posted, 0) !== data.posted
            || data.students.filter(row => row.created).length !== data.accounts_created) return false;
        const accounts = data.students.filter(row => row.account_id).map(row => row.account_id);
        if (new Set(accounts).size !== accounts.length) return false;
        if (!review) return true;
        return data.term_id === review.term.id && data.posted === review.new_charges
            && data.students.length === review.students.length && data.totals.length === review.totals.length
            && data.totals.every(row => review.totals.some(t => t.currency === row.currency && t.minor === row.minor))
            && data.students.every(row => review.students.some(item => item.student_id === row.student_id
                && item.new_charges === row.posted && (item.account_id === null
                    ? row.created === (row.posted > 0) : item.account_id === row.account_id && !row.created)));
    }
    function saved(data, reviewed) {
        pending = null;
        state = 'saved';
        body.removeAttribute('data-private-confirmation-pending');
        const result = ui.openDrawer(L.completed, L.reference);
        const status = message();
        const charges = data.posted === 1 ? L.one_charge : label('charges', 'count', data.posted);
        const accounts = data.accounts_created === 1 ? L.one_account : label('accounts', 'count', data.accounts_created);
        announce(status, charges + ' ' + accounts, false);
        result.append(status, node('p', { class: 'text-break' }, L.reference + ' ', node('code', {}, data.batch_id)),
            ...data.totals.map(t => node('p', {}, label('total', 'amount', money(t.minor, t.currency)))),
            node('p', {}, L.original));
        const list = node('ul');
        data.students.forEach((row, index) => {
            if (!row.account_id) return;
            const name = reviewed ? chosen.get(row.student_id) : label('student', 'number', index + 1);
            const action = button(label('account', 'student', name));
            action.addEventListener('click', () => {
                if (!window.privateWorkflowActive(result)) return;
                void ui.task(() => openRecord('accounts', {
                    id: row.account_id, student_id: row.student_id, term_id: data.term_id,
                }), action);
            });
            list.append(node('li', { class: 'mb-2 text-break' }, action));
        });
        const again = button(L.again, true);
        again.addEventListener('click', () => {
            if (window.privateWorkflowActive(result)) void ui.task(() => restart(), again);
        });
        result.append(list, again);
        chosen.clear();
        status.focus();
        if (reviewed) void ui.task(() => ui.refreshDirectory());
    }
    const read = reference => request('/sis/billing-batches/receipts/' + reference + '/');
    finder.addEventListener('submit', async event => {
        event.preventDefault();
        if (!editing() || lookup.disabled) return;
        const reference = input.value.trim().toUpperCase();
        if (!id(reference)) return announce(notice, L.invalid);
        input.value = reference;
        input.disabled = lookup.disabled = true;
        announce(notice, L.checking, false);
        try {
            const result = await read(reference);
            if (!editing()) return;
            if (!verified(result, reference, null)) return announce(notice, L.unverified);
            saved(result, false);
        } catch (error) {
            if (!editing()) return;
            if ([401, 403].includes(error.status)) return retire();
            announce(notice, error.status === 404 ? L.missing : L.failed);
        } finally {
            if (editing()) input.disabled = lookup.disabled = false;
        }
    });
    const stale = message();
    body.append(stale);
    window.createPrivateDecisionControls({ ...ui, root: body, status: stale })
        .protect(() => pending === null, { navigation: true });
    function mount(panel, review, editor, reviewButton, invalidate, privacy) {
        const confirm = button(L.confirm, true), check = button(L.lookup), status = message();
        const actions = node('div', { class: 'inline-actions my-3' }, confirm, check);
        const current = () => live() && body.contains(panel) && panel.contains(actions);
        check.hidden = true;
        panel.append(node('p', { class: 'text-break' }, L.reference + ' ', node('code', {}, review.operation_id)),
            node('p', {}, L.help), actions, status);
        function uncertain(text) {
            state = 'uncertain';
            confirm.textContent = L.retry;
            confirm.disabled = check.disabled = check.hidden = false;
            announce(status, text);
        }
        async function run(checkOnly) {
            if (!current() || !['editing', 'uncertain'].includes(state) || checkOnly && !pending) return;
            if (!pending) {
                if (lookup.disabled) { notice.focus(); return; }
                pending = { review_token: review.review_token };
                body.setAttribute('data-private-confirmation-pending', '');
                privacy?.clear();
            }
            state = 'waiting';
            editor.disabled = reviewButton.disabled = input.disabled = lookup.disabled = true;
            check.disabled = confirm.disabled = true;
            announce(status, checkOnly ? L.checking : L.posting, false);
            let result;
            try {
                result = await (checkOnly ? read(review.operation_id) : request('/sis/billing-batches/', 'POST', pending));
            } catch (error) {
                if (!current()) return;
                if ([401, 403].includes(error.status)) return retire();
                if (!checkOnly && error.status === 409) {
                    try {
                        const receipt = await read(review.operation_id);
                        if (!current()) return;
                        if (!verified(receipt, review.operation_id, review)) return uncertain(L.unverified);
                        return saved(receipt, true);
                    } catch (failure) {
                        if (!current()) return;
                        if ([401, 403].includes(failure.status)) return retire();
                        if (failure.status !== 404) return uncertain(L.uncertain);
                    }
                }
                if (!checkOnly && [400, 409, 410, 422].includes(error.status)) {
                    pending = null;
                    body.removeAttribute('data-private-confirmation-pending');
                    state = 'editing';
                    editor.disabled = reviewButton.disabled = input.disabled = lookup.disabled = false;
                    invalidate();
                    announce(stale, L.stale);
                    return;
                }
                return uncertain(checkOnly && error.status === 404 ? L.missing : L.uncertain);
            }
            if (!current()) return;
            if (!verified(result, review.operation_id, review)) return uncertain(L.unverified);
            saved(result, true);
        }
        confirm.addEventListener('click', () => void run(false));
        check.addEventListener('click', () => void run(true));
    }
    return { editing, validReview, mount, retire, clearStatus: () => stale.replaceChildren() };
};
