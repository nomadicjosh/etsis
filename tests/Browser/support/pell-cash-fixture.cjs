const { recordAction } = require('./workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
const drawer = page => page.locator('[data-pell-cash]');

async function fixture(page, options = {}) {
    const s = { calls: [], errors: [], accepted: new Map(), version: 2, items: [], deny: false, uncertain: false };
    const student = { id: id(1), name: 'Alex Example', given_name: 'Alex', family_name: 'Example',
        institutional_id: 'FICT.001', active: true, primary_program_id: id(2) };
    const period = { starts_on: '2027-01-05', ends_on: '2027-05-20' };
    const asset = { id: id(90), code: 'FICT.CASH', title: 'Fictional institutional cash asset' };
    const otherAsset = { id: id(91), code: 'FICT.OTHER', title: 'Fictional alternate cash asset' };
    const originalLot = { id: id(80), created_on: '2027-01-06', outstanding_minor: 10000, due_on: '2027-01-20' };
    if (options.failed || options.restored || options.unclaimed) {
        s.version = 3; s.items.push({ id: id(110), version: 2, amount_minor: 5000, restored_minor: 0,
            issued_on: '2027-01-06', received_on: null, method: 'eft', timezone: 'America/Los_Angeles',
            status: 'reconciliation_required', failed_on: '2027-01-06', retry_due_on: '2027-02-20',
            reference: 'FICTIONAL.PRIVATE.FAILED.PAYMENT' });
    }
    if (options.restored) Object.assign(s.items[0], { version: 3, restored_minor: 5000, reissued_minor: 0,
        status: 'restored_pending_resolution', method: 'check_mailed', unclaimed_due_on: '2027-09-03' });
    if (options.unclaimed) Object.assign(s.items[0], { version: 1, status: 'issued', method: 'check_pickup',
        failed_on: null, retry_due_on: null, pickup_due_on: '2027-01-27', unclaimed_due_on: '2027-09-03', voided_minor: 0 });
    s.release = () => {};
    const paused = new Promise(resolve => { s.release = resolve; });
    page.on('pageerror', error => s.errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const input = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json') || '{}') : {};
        s.calls.push({ path, input, csrf: req.headers()['x-csrf-token'] });
        let response = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') response = { cards: [], intake: [], pipeline: [], queue: [] };
        if (path === '/sis/ui/data/students/') response.items = [student];
        if (path === `/sis/students/${student.id}/record/`) response = { ...student, person_id: id(9),
            primary_program: { id: id(2), code: 'FICT.UG', title: 'Fictional program' }, entry_term: period };
        if (path === '/sis/aid-eligibility/') response = { items: [], next_after: null, years: [2026], calculation_years: [2026] };
        if (path === '/sis/pell-awards/') response = { id: id(40), version: s.version, selected_version: s.version,
            sources_current: false, summary: { year: 2026, action_on: '2027-01-06', status: options.paidRevision ? 'paid_revision_pending' : 'partially_disbursed',
                revision_target_minor: options.paidRevision ? 15000 : null, revision_effective_on: options.paidRevision ? '2027-01-06' : null,
                reserved_minor: options.paidRevision ? 0 : 349750, paid_minor: 20000, periods: [{ ...period, authorized_minor: 369750, paid_minor: 20000 }] },
            definition: { reference: 'FICTIONAL.PRIVATE.AUTHORIZATION', institution: { attended_routing_id: '22222222',
                participation_reference: 'FICTIONAL.PRIVATE.PARTICIPATION' } }, history: [], financial_blocked: true };
        if (path.startsWith('/sis/pell-cash/')) {
            if (s.deny) return route.fulfill({ status: 403, json: { error: 'Fictional cash permission revoked.' } });
            if (path === '/sis/pell-cash/') response = { version: s.version, items: s.items, gross_pell_minor: 20000,
                paid_revision_pending: Boolean(options.paidRevisionPending),
                program_reduced_minor: s.items.reduce((sum, p) => sum + (p.program_reduced_minor || 0), 0),
                net_pell_minor: 20000 - s.items.reduce((sum, p) => sum + (p.program_reduced_minor || 0), 0) };
            if (path.endsWith('/context/')) {
                const paid = s.items.reduce((sum, p) => sum + p.amount_minor, 0);
                response = { version: s.version, posted_on: '2027-01-06', timezone: 'America/Los_Angeles',
                    periods: [{ source_id: id(6), ...period }], assets: { items: [asset], next_after: options.paginated ? id(90) : null },
                    account_id: id(60), account_version: s.items.length + 3, balance_minor: paid - 10000,
                    entries: [{ id: id(70), type: 'charge', minor: 10000, net_minor: 10000, known_title_iv: null },
                        { id: id(71), type: 'payment', minor: 20000, net_minor: 20000, known_title_iv: true }],
                    lots: [{ ...originalLot, outstanding_minor: 10000 - paid }] };
            }
            if (path.endsWith('/assets/')) response = { items: [otherAsset], next_after: null };
            if (['/sis/pell-cash/review/', '/sis/pell-cash/reissues/review/'].includes(path)) {
                if (s.delayReview) await paused;
                const outstanding = options.newlyOwed ? 5000 : 10000;
                const before = { outstanding_minor: String(outstanding), lots: [{ ...originalLot, outstanding_minor: outstanding }], overdue_minor: '0' };
                response = { operation_id: id(101 + s.accepted.size), review_token: 'FICTIONAL.PRIVATE.CASH.PROOF', proposal: {
                    action: { ...input, posted_on: input.reissue ? '2027-01-09' : '2027-01-06',
                        reissue: input.reissue ? { ...input.reissue, on: '2027-01-09', retry_due_on: '2027-02-20', unclaimed_due_on: '2027-09-03' } : null, asset: input.asset_id === otherAsset.id ? otherAsset : asset, cash_before: before,
                        cash_after: { ...before, outstanding_minor: String(outstanding - input.amount_minor),
                            lots: outstanding > input.amount_minor ? [{ ...originalLot, outstanding_minor: outstanding - input.amount_minor }] : [] } } } };
            }
            if (['/sis/pell-cash/confirm/', '/sis/pell-cash/reissues/confirm/'].includes(path)) {
                if (!s.accepted.has(input.operation_id)) {
                    s.accepted.set(input.operation_id, { id: id(110 + s.items.length), version: 1, event_id: id(210 + s.items.length) });
                    const receipt = s.accepted.get(input.operation_id);
                    const previous = input.reissue ? s.items.find(p => p.id === input.reissue.payment_id) : null;
                    if (previous) { ++previous.version; previous.reissued_minor += input.amount_minor;
                        if (previous.reissued_minor === previous.amount_minor) previous.status = 'reissued'; }
                    s.items.push({ id: receipt.id, version: 1, amount_minor: input.amount_minor, issued_on: input.reissue ? '2027-01-09' : '2027-01-06',
                        timezone: 'America/Los_Angeles',
                        method: input.method, status: input.method === 'cash' ? 'received' : 'issued', reference: input.reference,
                        received_on: input.method === 'cash' ? '2027-01-06' : null, pickup_due_on: input.method === 'check_pickup' ? '2027-01-27' : null,
                        unclaimed_due_on: previous?.unclaimed_due_on || (input.method.startsWith('check_') ? '2027-09-03' : null), retry_due_on: null });
                    ++s.version;
                }
                if (s.uncertain) { s.uncertain = false; return route.abort('failed'); }
                response = s.accepted.get(input.operation_id);
            }
            if (path === '/sis/pell-cash/outcome/review/') response = { operation_id: id(150 + s.accepted.size),
                review_token: 'FICTIONAL.PRIVATE.OUTCOME.PROOF', proposal: { summary: { ...s.items[0], version: input.version + 1,
                    status: input.action.kind === 'received' ? 'received' : input.action.kind === 'failed' ? 'reconciliation_required' : 'issued',
                    received_on: input.action.kind === 'received' ? input.action.on : null,
                    failed_on: input.action.kind === 'failed' ? input.action.on : null,
                    retry_due_on: input.action.kind === 'failed' ? '2027-02-20' : null } } };
            if (path === '/sis/pell-cash/outcome/confirm/') {
                if (!s.accepted.has(input.operation_id)) {
                    const item = s.items.find(p => p.id === input.payment_id); ++item.version;
                    if (input.action.kind === 'mailed') item.pickup_due_on = null;
                    if (input.action.kind === 'received') { item.status = 'received'; item.received_on = input.action.on; }
                    if (input.action.kind === 'failed') { item.status = 'reconciliation_required'; item.failed_on = input.action.on; item.retry_due_on = '2027-02-20'; }
                    s.accepted.set(input.operation_id, { id: item.id, version: item.version, event_id: id(250 + item.version) });
                }
                if (s.uncertain) { s.uncertain = false; return route.abort('failed'); }
                response = s.accepted.get(input.operation_id);
            }
            if (path === '/sis/pell-cash/reissues/context/') response = { version: s.version,
                predecessor_id: s.items[0].id, predecessor_version: s.items[0].version, source_id: id(6),
                posted_on: '2027-01-09', timezone: 'America/Los_Angeles', reissue_on: '2027-01-09',
                original_timezone: 'America/Los_Angeles', retry_due_on: '2027-02-20', unclaimed_due_on: '2027-09-03',
                available_minor: 5000, allocations: { [id(80)]: 5000 },
                available_lots: [{ id: originalLot.id, created_on: originalLot.created_on, due_on: originalLot.due_on, amount_minor: 5000 }],
                account_id: id(60), account_version: 5, balance_minor: options.newlyOwed ? -5000 : -10000, assets: { items: [asset], next_after: null },
                entries: [{ id: id(70), type: 'charge', minor: options.newlyOwed ? 15000 : 10000, net_minor: options.newlyOwed ? 15000 : 10000, known_title_iv: null },
                    { id: id(71), type: 'payment', minor: 20000, net_minor: 20000, known_title_iv: true },
                    { id: id(72), type: 'refund', minor: 5000, net_minor: 0, known_title_iv: true }], lots: options.newlyOwed ? [] : [originalLot] };
            if (path === '/sis/pell-cash/check-voids/context/') response = { version: s.items[0].version,
                payment_id: s.items[0].id, source_id: id(6), posted_on: options.differentTimezone ? '2027-01-29' : '2027-01-28',
                timezone: options.differentTimezone ? 'Asia/Tokyo' : 'America/Los_Angeles',
                original_on: '2027-01-06', original_timezone: 'America/Los_Angeles', original_today: '2027-01-28',
                original_minor: 5000, restored_minor: 0, unclaimed_due_on: '2027-09-03', pickup_due_on: '2027-01-27',
                original_asset: asset, account_id: id(60), account_version: 4, balance_minor: -5000,
                assets: { items: [asset], next_after: null }, original_allocations: [{ ...originalLot, amount_minor: 5000 }],
                entries: [{ id: id(70), type: 'charge', minor: 10000, net_minor: 10000, known_title_iv: null },
                    { id: id(71), type: 'payment', minor: 20000, net_minor: 20000, known_title_iv: true },
                    { id: id(72), type: 'refund', minor: 5000, net_minor: 5000, known_title_iv: true }],
                lots: [{ ...originalLot, outstanding_minor: 5000 }] };
            if (path === '/sis/pell-cash/check-voids/review/') {
                if (s.delayReview) await paused;
                const deadline = input.policy_due_on && input.policy_due_on < '2027-01-27' ? input.policy_due_on : '2027-01-27';
                response = { operation_id: id(690 + s.accepted.size), review_token: 'FICTIONAL.PRIVATE.VOID.PROOF',
                    proposal: { action: { ...input, kind: 'void_check', asset, posted_on: options.differentTimezone ? '2027-01-29' : '2027-01-28', return_due_on: deadline,
                        cash_before: { outstanding_minor: '5000', lots: [{ ...originalLot, outstanding_minor: 5000 }] },
                        cash_after: { outstanding_minor: '10000', lots: [originalLot] } } } };
            }
            if (path === '/sis/pell-cash/check-voids/confirm/') {
                const item = s.items.find(p => p.id === input.payment_id);
                if (!s.accepted.has(input.operation_id)) {
                    ++item.version; item.voided_minor = input.amount_minor; item.unclaimed_on = input.unclaimed_on;
                    item.voided_on = input.on; item.status = 'unclaimed_pending_return'; item.pickup_due_on = null;
                    item.void_return_due_on = input.policy_due_on && input.policy_due_on < '2027-01-27' ? input.policy_due_on : '2027-01-27';
                    s.accepted.set(input.operation_id, { id: item.id, version: item.version, event_id: id(790 + item.version) });
                }
                if (s.uncertain) { s.uncertain = false; return route.abort('failed'); }
                response = s.accepted.get(input.operation_id);
            }
            if (path === '/sis/pell-cash/program-returns/context/') response = {
                version: s.items[0].version, award_version: s.version, payment_id: s.items[0].id, source_id: id(6),
                posted_on: s.items[0].voided_minor ? (options.differentTimezone ? '2027-01-29' : '2027-01-28') : '2027-01-09',
                timezone: options.differentTimezone ? 'Asia/Tokyo' : 'America/Los_Angeles', original_timezone: 'America/Los_Angeles',
                original_on: '2027-01-06', original_today: s.items[0].voided_minor ? '2027-01-28' : '2027-01-09',
                return_due_on: s.items[0].void_return_due_on || '2027-02-20',
                account_id: id(60), account_version: 5, balance_minor: -10000, assets: { items: [asset], next_after: null },
                available_minor: 5000, original_allocations: [{ ...originalLot, amount_minor: 5000 }],
                credit_choices: [{ id: id(81), original_minor: 20000, available_minor: 20000, posted_on: '2027-01-06',
                    counterpart: { id: id(92), code: 'FICT.PELL', title: 'Fictional original Pell liability' } }],
                entries: [{ id: id(70), type: 'charge', minor: 10000, net_minor: 10000, known_title_iv: null },
                    { id: id(71), type: 'payment', minor: 20000, net_minor: 20000, known_title_iv: true },
                    { id: id(72), type: 'refund', minor: 5000, net_minor: 0, known_title_iv: true }], lots: [originalLot] };
            if (path === '/sis/pell-cash/program-returns/review/') {
                if (s.delayReview) await paused;
                response = { operation_id: id(490 + s.accepted.size), review_token: 'FICTIONAL.PRIVATE.G5.PROOF', proposal: {
                    action: { ...input, kind: 'return_program', posted_on: s.items[0].voided_minor ? (options.differentTimezone ? '2027-01-29' : '2027-01-28') : '2027-01-09', asset,
                        return_due_on: s.items[0].void_return_due_on || '2027-02-20',
                        timeliness: input.on > (s.items[0].void_return_due_on || '2027-02-20') ? 'late' : 'within_window',
                        credit_allocations: input.credit_allocations.map(row => ({ ...row, original_minor: 20000,
                            counterpart: { id: id(92), code: 'FICT.PELL', title: 'Fictional original Pell liability' } })),
                        cash_before: { outstanding_minor: '10000', lots: [originalLot] },
                        cash_after: { title_iv_net_minor: String(20000 - input.amount_minor),
                            outstanding_minor: String(10000 - input.amount_minor),
                            lots: [{ ...originalLot, outstanding_minor: 10000 - input.amount_minor }] } } } };
            }
            if (path === '/sis/pell-cash/program-returns/confirm/') {
                const item = s.items.find(p => p.id === input.payment_id);
                if (!s.accepted.has(input.operation_id)) {
                    ++item.version; item.program_reduced_minor = (item.program_reduced_minor || 0) + input.amount_minor;
                    item.status = 'program_returned_pending_cod';
                    item.program_returns = [{ id: id(560), amount_minor: input.amount_minor, on: input.on, settled_on: input.settled_on,
                        cod_reconciliation_current: null, cod_reconciled_on: null,
                        bank: { current_attempt_minor: input.amount_minor, settled_minor: input.settled_on ? input.amount_minor : 0,
                            failed_unrecovered_minor: 0, held_minor: 0, attempts: [{ id: id(560), on: input.on,
                                amount_minor: input.amount_minor, settled_on: input.settled_on, failed_on: null,
                                recovered_minor: 0, never_debited: false }] } }];
                    s.accepted.set(input.operation_id, { id: item.id, version: item.version, event_id: id(590 + item.version) });
                }
                if (s.uncertain) { s.uncertain = false; return route.abort('failed'); }
                response = s.accepted.get(input.operation_id);
            }
            if (path === '/sis/pell-cash/restorations/context/') response = { version: s.items[0].version,
                payment_id: s.items[0].id, source_id: id(6), posted_on: '2027-01-09', timezone: 'America/Los_Angeles',
                original_on: '2027-01-06', original_timezone: 'America/Los_Angeles', original_today: '2027-01-09',
                original_minor: 5000, restored_minor: s.items[0].restored_minor, account_id: id(60), account_version: 4,
                balance_minor: -5000, assets: { items: [asset], next_after: null },
                entries: [{ id: id(70), type: 'charge', minor: 10000, net_minor: 10000, known_title_iv: null },
                    { id: id(71), type: 'payment', minor: 20000, net_minor: 20000, known_title_iv: true },
                    { id: id(72), type: 'refund', minor: 5000, net_minor: 5000, known_title_iv: true }],
                lots: [{ ...originalLot, outstanding_minor: 5000 }],
                original_allocations: [{ ...originalLot, amount_minor: 5000 }] };
            if (path === '/sis/pell-cash/restorations/review/') {
                if (s.delayReview) await paused;
                const before = { outstanding_minor: '5000', lots: [{ ...originalLot, outstanding_minor: 5000 }] };
                response = { operation_id: id(190 + s.accepted.size), review_token: 'FICTIONAL.PRIVATE.BANK.PROOF',
                    proposal: { action: { ...input, kind: 'restore', asset, posted_on: '2027-01-09', cash_before: before,
                        cash_after: { outstanding_minor: String(5000 + input.amount_minor),
                            lots: [{ ...originalLot, outstanding_minor: 5000 + input.amount_minor }] } } } };
            }
            if (path === '/sis/pell-cash/restorations/confirm/') {
                const item = s.items.find(p => p.id === input.payment_id);
                if (!s.accepted.has(input.operation_id)) {
                    ++item.version; item.restored_minor += input.amount_minor;
                    if (item.restored_minor === item.amount_minor) item.status = 'restored_pending_resolution';
                    s.accepted.set(input.operation_id, { id: item.id, version: item.version, event_id: id(390 + item.version) });
                }
                if (s.uncertain) { s.uncertain = false; return route.abort('failed'); }
                response = s.accepted.get(input.operation_id);
            }
        }
        return route.fulfill({ json: response, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto(`/admin/workspace/students/?pell_posting_role=${options.role || 'poster'}`, { waitUntil: 'domcontentloaded' });
    await page.getByRole('searchbox', { name: 'Search this workspace' }).fill('Alex');
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await page.locator('.record-link').first().click(); await recordAction(page, 'Federal aid eligibility');
    await page.getByRole('button', { name: 'Pell award authorization', exact: true }).click();
    await page.getByRole('button', { name: 'Load Pell award', exact: true }).click();
    if (!options.awardOnly && !['read', 'missing_ledger'].includes(options.role)) await page.getByRole('button', { name: 'Pell recipient payments', exact: true }).click();
    return s;
}
module.exports = { fixture, id, drawer };
