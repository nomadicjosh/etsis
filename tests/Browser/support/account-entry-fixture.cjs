const id = n => `01K000000000000000000000${String(n).padStart(2, '0')}`;

async function fixture(page, options = {}) {
    const calls = [], errors = [];
    const state = options.recoveryState || { faults: {}, gates: {} };
    let position = 2, balance = options.charge ? 1000 : -1000 + (options.unlinkedRefundMinor || 0), corrected = false, reviewNumber = 0, interrupt = false, posted = null, sourceReversed = false, acceptedReversal = null;
    const refundCorrectionReviews = new Map(), corrections = new Map();
    const postingReviews = new Map(), receiptReviews = new Map(), reversalReviews = new Map(), creditReviews = new Map();
    const credits = [], linkedRefunds = [], refundReviews = new Map();
    const linkedRefundMinor = () => linkedRefunds.filter(r => !r.reversed).reduce((total, r) =>
        total + (r.refund_allocations || []).filter(p => p.payment_operation_id === id(4)).reduce((sum, p) => sum + p.amount_minor, 0), 0);
    const creditedMinor = () => credits.filter(c => !c.reversed).reduce((sum, c) => sum + c.minor, 0);
    balance -= (options.extraPayments || 0) * 1000;
    let receiptDetails = options.receipt || null;
    let historyHead = 26;
    const currency = options.currency || 'USD';
    page.on('pageerror', e => errors.push(e.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname, raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        calls.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
        const stage = path === `/sis/accounts/${id(1)}/` ? 'current' : path.endsWith('/review/') ? 'review' : path.endsWith('/commit/') ? 'commit' : path.endsWith('/receipt/') ? 'receipt' : path.endsWith('/history/') ? 'history' : null;
        if (stage && state.gates[stage]) await state.gates[stage];
        if (stage && state.faults[stage]) return route.fulfill({ status: state.faults[stage], json: { error: 'Fictional unavailable private account source.' } });
        let result = {}, status = 200;
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/accounts/') result = { items: [{ id: id(1), given_name: 'Alex',
            family_name: 'Example', institutional_id: 'S-FICTIONAL', currency }], next_after: null };
        else if (path === `/sis/accounts/${id(1)}/`) result = {
            id: id(1), student_id: id(2), term_id: id(3), institutional_id: 'S-FICTIONAL', currency,
            position, balance_minor: balance,
            entries: [{ operation_id: id(4), type: options.charge ? 'charge' : 'payment', minor: 1000, currency, reversed: corrected || sourceReversed,
                ...(options.registrationPrice ? { registration_price: options.registrationPrice } : {}),
                ...(options.chargeSource ? { charge_source_label: options.chargeSource } : {}),
                ...(options.serviceFee ? { service_fee_id: id(9) } : {}),
                can_correct_amount: options.eligible !== false && !corrected && !sourceReversed && creditedMinor() === 0,
                can_correct_payment_details: options.eligible !== false && !options.charge && !options.serviceFee,
                ...(!options.charge ? { can_refund_payment: !options.serviceFee && !corrected && !sourceReversed && balance < 0 && linkedRefundMinor() < 1000,
                    linked_refund_minor: linkedRefundMinor(), linked_refund_count: linkedRefunds.length,
                    remaining_refundable_minor: sourceReversed ? 0 : 1000 - linkedRefundMinor() } : {}),
                ...(options.charge ? { can_credit_charge: !sourceReversed && creditedMinor() < 1000,
                    credited_minor: creditedMinor(), remaining_charge_minor: 1000 - creditedMinor(),
                    linked_credit_count: credits.filter(c => !c.reversed).length } : {}),
                ...(corrected ? { corrected_by_operation_id: id(5) } : {}) },
                ...(corrected ? [{ operation_id: id(5), type: 'payment', minor: 1250, currency, reversed: false,
                    can_correct_amount: true, can_correct_payment_details: true, corrects_operation_id: id(4) }] : []),
                ...(posted ? [{ operation_id: id(6), type: posted.type, minor: posted.amount_minor, currency,
                    reversed: false, can_correct_amount: true, can_correct_payment_details: posted.type !== "charge", refund_allocations: posted.refund_allocations }] : []),
                ...Array.from({ length: options.extraPayments || 0 }, (_, n) => ({ operation_id: id(30 + n), type: 'payment',
                    minor: 1000, currency, reversed: false, remaining_refundable_minor: 1000,
                    linked_refund_minor: 0, linked_refund_count: 0 })),
                ...credits, ...linkedRefunds.map(({ token, result, ...entry }) => entry)],
        };
        else if (path.endsWith('/correction/review/')) {
            reviewNumber++;
            result = { operation_id: id(5), review_token: `fictional-correction-${reviewNumber}`, type: 'payment', original_minor: 1000,
                corrected_minor: Number(data.amount_minor), currency, balance_minor: balance,
                resulting_balance_minor: balance - (Number(data.amount_minor) - 1000), reason: data.reason };
            const refund = linkedRefunds.find(r => path.includes(r.operation_id));
            if (refund) {
                result = { ...result, operation_id: id(90), type: 'refund', original_minor: refund.minor,
                    resulting_balance_minor: balance + data.amount_minor - refund.minor,
                    refund_allocations: data.refund_allocations, position, source: refund.operation_id };
                refundCorrectionReviews.set(result.review_token, result);
            }
            corrections.set(result.review_token, result);
            if (options.delayReview) await options.delayReview();
        } else if (path.endsWith('/correction/commit/')) {
            if (refundCorrectionReviews.has(data.review_token)) {
                const r = refundCorrectionReviews.get(data.review_token);
                linkedRefunds.find(e => e.operation_id === r.source).reversed = true;
                linkedRefunds.push({ operation_id: id(90), type: 'refund', minor: r.corrected_minor,
                    currency, reversed: false, corrects_operation_id: r.source, refund_allocations: r.refund_allocations });
                position++; balance = r.resulting_balance_minor;
                result = { status: 'corrected', operation_id: id(90), source_operation_id: r.source, balance_minor: balance, position };
            } else if (data.review_token === 'fictional-correction-1' && options.stale) {
                status = 409; result = { error: 'This financial record changed. Review the account again.' };
            } else if (interrupt) {
                interrupt = false; status = 500; result = { error: 'Fictional interrupted response.' };
            } else {
                corrected = true; position++; balance = corrections.get(data.review_token).resulting_balance_minor;
                result = { status: 'corrected', operation_id: id(5), source_operation_id: id(4), balance_minor: balance, position };
            }
        } else if (path === `/sis/accounts/${id(1)}/entries/review/`) {
            reviewNumber++;
            if (data.type === 'refund' && data.amount_minor > -balance) {
                status = 422; result = { error: 'Please correct the highlighted fields.',
                    errors: [{ field: 'amount_minor', message: 'A refund cannot exceed available credit.' }] };
            } else {
                const next = balance + (data.type === 'payment' ? -data.amount_minor : data.amount_minor);
                result = { operation_id: id(6), review_token: `fictional-posting-${reviewNumber}`, type: data.type,
                    amount_minor: data.amount_minor, currency, balance_minor: balance, resulting_balance_minor: next,
                    available_credit_minor: Math.max(0, -balance), remaining_credit_minor: Math.max(0, -next),
                    reason: data.reason, position, refund_allocations: data.refund_allocations, payment_details: data.payment_method || data.payment_reference
                        ? { method: data.payment_method || null, reference: data.payment_reference || null } : null };
                postingReviews.set(result.review_token, result);
                if (options.delayReview) await options.delayReview();
            }
        } else if (path === `/sis/accounts/${id(1)}/entries/commit/`) {
            const reviewed = postingReviews.get(data.review_token);
            if (reviewed.position !== position && posted?.review_token !== data.review_token) {
                status = 409; result = { error: 'This financial record changed. Review the account again.' };
            } else {
                if (!posted) { posted = reviewed; position++; balance = reviewed.resulting_balance_minor; }
                result = { status: 'posted', operation_id: id(6), balance_minor: balance, position };
                if (interrupt) {
                    interrupt = false; status = 500; result = { error: 'Fictional interrupted response.' };
                }
            }
        } else if (path.endsWith('/refund/review/')) {
            reviewNumber++;
            const remaining = 1000 - linkedRefundMinor();
            const plan = data.refund_allocations || [{ payment_operation_id: id(4), amount_minor: data.amount_minor }];
            const sourceMinor = plan.filter(p => p.payment_operation_id === id(4)).reduce((sum, p) => sum + p.amount_minor, 0);
            if (sourceMinor > remaining || data.amount_minor > -balance) {
                status = 422; result = { error: 'Please correct the highlighted fields.', errors: [
                    { field: 'amount_minor', message: 'The refund must fit the remaining payment and available account credit.' }] };
            } else {
                result = { operation_id: id(70 + linkedRefunds.length), review_token: `fictional-payment-refund-${reviewNumber}`, type: 'refund', amount_minor: data.amount_minor,
                    currency, payment_minor: 1000, linked_refund_minor: linkedRefundMinor(),
                    refund_allocations: plan, allocation_receipts: plan.map(p => ({ ...p, payment_details: p.payment_operation_id === id(4) ? receiptDetails : null })),
                    unlinked_refund_minor: options.unlinkedRefundMinor || 0,
                    remaining_payment_minor: remaining - sourceMinor, balance_minor: balance,
                    resulting_balance_minor: balance + data.amount_minor,
                    available_credit_minor: -balance, remaining_credit_minor: -balance - data.amount_minor,
                    reason: data.reason, position,
                    payment_details: data.payment_method || data.payment_reference
                        ? { method: data.payment_method || null, reference: data.payment_reference || null } : null };
                refundReviews.set(result.review_token, result);
                if (options.delayReview) await options.delayReview();
            }
        } else if (path.endsWith('/refund/commit/')) {
            const reviewed = refundReviews.get(data.review_token), accepted = linkedRefunds.find(r => r.token === data.review_token);
            if (!accepted && reviewed.position !== position) {
                status = 409; result = { error: 'This financial record changed. Review the account again.' };
            } else {
                if (!accepted) {
                    balance = reviewed.resulting_balance_minor; position++;
                    const operation = id(70 + linkedRefunds.length);
                    linkedRefunds.push({ operation_id: operation, refund_allocations: reviewed.refund_allocations, can_correct_amount: true, type: 'refund',
                        minor: reviewed.amount_minor, currency, reversed: false, token: data.review_token,
                        result: { status: 'posted', operation_id: operation, balance_minor: balance, position } });
                }
                result = linkedRefunds.find(r => r.token === data.review_token).result;
                if (interrupt) {
                    interrupt = false; status = 500; result = { error: 'Fictional interrupted linked refund response.' };
                }
            }
        } else if (path.endsWith('/credit/review/')) {
            reviewNumber++;
            if (data.amount_minor > 1000 - creditedMinor()) {
                status = 422; result = { error: 'Please correct the highlighted fields.', errors: [
                    { field: 'amount_minor', message: 'The credit cannot exceed the remaining charge.' }] };
            } else {
                result = { operation_id: id(7 + credits.length), review_token: `fictional-credit-${reviewNumber}`, type: 'charge_credit', amount_minor: data.amount_minor,
                    charge_minor: 1000, credited_minor: creditedMinor(), remaining_charge_minor: 1000 - creditedMinor() - data.amount_minor,
                    currency, balance_minor: balance, resulting_balance_minor: balance - data.amount_minor,
                    reason: data.reason, position };
                creditReviews.set(result.review_token, result);
                if (options.delayReview) await options.delayReview();
            }
        } else if (path.endsWith('/credit/commit/')) {
            const reviewed = creditReviews.get(data.review_token), accepted = credits.find(c => c.token === data.review_token);
            if (!accepted && reviewed.position !== position) {
                status = 409; result = { error: 'This financial record changed. Review the account again.' };
            } else {
                if (!accepted) {
                    balance = reviewed.resulting_balance_minor; position++;
                    const op = id(7 + credits.length);
                    credits.push({ operation_id: op, type: 'charge_credit', minor: reviewed.amount_minor, currency,
                        reversed: false, source_operation_id: id(4), token: data.review_token,
                        result: { status: 'credited', operation_id: op, source_operation_id: id(4), balance_minor: balance, position } });
                }
                result = credits.find(c => c.token === data.review_token).result;
                if (interrupt) {
                    interrupt = false; status = 500; result = { error: 'Fictional interrupted credit response.' };
                }
            }
        } else if (path.endsWith('/reverse/review/')) {
            reviewNumber++;
            result = { operation_id: id(4), review_token: `fictional-reversal-${reviewNumber}`, type: options.charge ? 'charge' : 'payment', amount_minor: 1000,
                reversed_credit_count: options.charge ? credits.filter(c => !c.reversed).length : 0,
                reversed_credit_minor: options.charge ? creditedMinor() : 0,
                linked_refund_minor: linkedRefundMinor(), linked_refund_count: linkedRefunds.length,
                currency, balance_minor: balance, resulting_balance_minor: balance + (options.charge ? -(1000 - creditedMinor()) : 1000),
                reason: data.reason, position, payment_details: receiptDetails };
            reversalReviews.set(result.review_token, result);
            if (options.delayReview) await options.delayReview();
        } else if (path.endsWith('/reverse/commit/')) {
            const reviewed = reversalReviews.get(data.review_token);
            if ((options.staleReversal && data.review_token === 'fictional-reversal-1')
                || (reviewed.position !== position && acceptedReversal?.token !== data.review_token)) {
                status = 409; result = { error: 'This financial record changed. Review the account again.' };
            } else {
                if (!acceptedReversal) {
                    sourceReversed = true; balance = reviewed.resulting_balance_minor; position++;
                    credits.filter(c => !c.reversed).forEach(c => { c.reversed = true; c.reversed_with_operation_id = id(4); });
                    acceptedReversal = { token: data.review_token, result: { status: 'reversed', operation_id: id(4), balance_minor: balance, position } };
                }
                result = acceptedReversal.result;
                if (interrupt) {
                    interrupt = false; status = 500; result = { error: 'Fictional interrupted reversal response.' };
                }
            }
        } else if (path.endsWith('/receipt/')) {
            result = { payment_details: receiptDetails, position, entry_operation_id: id(4) };
            if (options.delayReceipt) await options.delayReceipt();
        } else if (path.endsWith('/receipt/review/')) {
            reviewNumber++;
            result = { operation_id: id(9), review_token: `fictional-receipt-${reviewNumber}`, type: 'payment', amount_minor: 1000,
                currency, balance_minor: balance, resulting_balance_minor: balance, reason: data.reason, position,
                previous_payment_details: receiptDetails,
                payment_details: { method: data.payment_method || null, reference: data.payment_reference || null } };
            receiptReviews.set(result.review_token, result);
        } else if (path.endsWith('/receipt/commit/')) {
            const accepted = receiptReviews.get(data.review_token);
            if (position === accepted.position) { receiptDetails = accepted.payment_details; position++; }
            result = { status: 'receipt_corrected', operation_id: id(9), entry_operation_id: id(4), balance_minor: balance, position };
            if (interrupt) {
                interrupt = false; status = 500; result = { error: 'Fictional interrupted receipt response.' };
            }
        } else if (path === `/sis/accounts/${id(1)}/entries/${id(4)}/history/`) {
            const through = data.through_position ?? historyHead, after = data.after || 0;
            const history = Array.from({ length: through - 1 }, (_, i) => ({
                sequence: i + 2, operation_id: i ? id(30 + i) : id(4),
                ...(i ? { source_operation_id: i === 1 ? id(4) : id(29 + i), previous_minor: 999 + i } : {}),
                action: i ? 'corrected' : 'posted', type: 'payment', currency, amount_minor: 1000 + i,
                recorded_by: 'Fictional Finance Reviewer', actor_source: i ? 'command' : 'earlier_event',
                recorded_at: '2026-11-16T12:00:00.000000Z', effective_at: i ? '2026-11-16T11:59:59.000000Z' : null,
                reason: i ? `Fictional action ${i} <script>literal only</script>` : null,
            })).reverse();
            result = { account_id: id(1), after, operation_id: id(4), entry: { operation_id: id(4), type: 'payment', minor: 1000,
                currency, reversed: true }, through_position: through, earlier_details_unknown: true,
                items: history.slice(after, after + 20), next_after: after + 20 < history.length ? after + 20 : null };
            if (linkedRefunds.length) {
                const original = { ...history.at(-1), operation_id: id(4), type: 'payment', action: 'posted' };
                result.items = [original, ...linkedRefunds.map(r => ({ ...original, operation_id: r.operation_id,
                    type: 'refund', amount_minor: r.minor, refund_allocations: [{ payment_operation_id: id(4), amount_minor: r.minor }], action: 'posted' }))].reverse();
                result.next_after = null;
            }
            if (options.charge) {
                const posted = { ...history.at(-1), operation_id: id(4), action: 'posted', type: 'charge', amount_minor: 1000 };
                result.entry = { operation_id: id(4), type: 'charge', minor: 1000, currency, reversed: sourceReversed };
                result.items = [posted, ...credits.map(c => ({ ...posted, operation_id: c.operation_id,
                    action: 'credited', type: 'charge_credit', amount_minor: c.minor, source_operation_id: id(4) })),
                    ...(sourceReversed ? [{ ...posted, action: 'reversed', reversed_credit_ids: credits.map(c => c.operation_id) }] : [])].reverse();
                result.next_after = null;
            }
            if (options.receiptHistory) result.items = [
                { ...result.items[0], operation_id: id(4), action: 'receipt_corrected', source_operation_id: undefined,
                    previous_payment_details: { method: 'check', reference: 'FICT-OLD' },
                    payment_details: { method: 'scholarship', reference: '<script>FICT-NEW</script>' } },
                { ...history.at(-1), payment_details: { method: 'check', reference: 'FICT-OLD' } },
            ];
            if (options.delayHistory) await options.delayHistory();
            if (state.historyPage) result = state.historyPage(result);
        }
        if (status === 200 && path.endsWith('/refund/review/') && options.recoveryState?.refundReview) {
            result = options.recoveryState.refundReview(result);
        }
        await route.fulfill({ status, json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto(options.readOnly ? '/admin/account-read-fixture/' : '/admin/');
    await page.locator('.workspace-nav-link[data-workspace="accounts"]').click();
    await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
    return { calls, errors, state, change: () => { position++; balance += 100; }, interrupt: () => interrupt = true,
        advanceHistory: () => historyHead++ };
}

module.exports = { fixture, id };
