const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { workspaceTool, chooseAction } = require('./support/workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
async function fixture(page, kind = 'payment_fee', certifiable = false) {
    const asset = { id: id(1), code: 'CLEAR', title: 'Fictional clearing', kind: 'asset', currency: 'USD' };
    const expense = { id: id(2), code: 'COST', title: 'Fictional cost', kind: 'expense', currency: 'USD' };
    const bank = { id: id(3), code: 'BANK', title: 'Fictional bank', kind: 'asset', currency: 'USD' };
    const source = { transaction_id: 'txn_fictional', kind, currency: 'USD', gross_minor: 10000,
        fee_minor: 300, net_minor: 9700, payout_minor: 0, created_on: '2026-08-10', available_on: '2026-08-12' };
    if (kind === 'payout') Object.assign(source, { gross_minor: -9700, fee_minor: 0, net_minor: -9700, payout_minor: 9700 });
    const state = { calls: [], errors: [], source, asset, expense, bank, stale: false, denied: false, saved: false, late: false, version: 1,
        existingCurrent: true, grouped: false, close: null, closeHistory: [], closeVersion: 0, sourceCurrent: true, statement: false, complete: false, stopped: false };
    page.on('pageerror', e => state.errors.push(e.message));
    const lines = d => d.source.kind === 'payout' ? [{ account_id: bank.id, minor: 9700 }, { account_id: asset.id, minor: -9700 }]
        : [{ account_id: expense.id, minor: d.action === 'correct' ? -300 : 300 }, { account_id: asset.id, minor: d.action === 'correct' ? 300 : -300 }];
    const allocations = () => ({ complete: false, version: state.saved ? 1 : 0,
        remaining: [{ account_id: asset.id, code: asset.code, title: asset.title, minor: state.saved && state.preview?.action !== 'correct' ? -300 : -600 },
            { account_id: expense.id, code: expense.code, title: expense.title, minor: state.saved && state.preview?.action !== 'correct' ? 300 : 600 },
            ...(state.opposing ? [{ account_id: asset.id, code: asset.code, title: asset.title, minor: 200 },
                { account_id: expense.id, code: expense.code, title: expense.title, minor: -200 }] : [])],
        allocations: state.saved && state.preview?.action !== 'correct' ? [{ settlement_id: id(20), claim_version: 1, lines: lines(state.preview) }] : [] });
    await page.route('**/sis/**', async route => {
        const req = route.request(), u = new URL(req.url()), path = u.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : {};
        state.calls.push({ path, data, csrf: req.headers()['x-csrf-token'] });
        if ((path.startsWith('/sis/settlements/') || path.startsWith('/sis/processor-statements/') || path.startsWith('/sis/statement-certifications/')) && state.denied) return route.fulfill({ status: 403, json: { error: 'Fictional access lost.' } });
        let result = { items: [], next_after: null };
        if (path === '/sis/processor-statements/start/') { state.statement = true; result = { id: id(30), job: { id: id(31), state: 'queued' } }; }
        else if (path === '/sis/processor-statements/') result = { items: state.statement ? [{ id: id(30), payout_id: 'po_fictional', phase: state.complete ? 'complete' : 'collecting' }] : [], next_after: null };
        else if (path === `/sis/processor-statements/${id(30)}/remove/`) { state.statement = false; result = { removed: true }; }
        else if (path === `/sis/imports/jobs/${id(31)}/cancel/`) { state.stopped = true; result = { id: id(31), state: 'cancelled' }; }
        else if (path === `/sis/processor-statements/${id(30)}/`) result = { id: id(30), version: 3, connection_id: id(10), payout_id: 'po_fictional',
            phase: state.complete ? 'complete' : 'collecting', close_id: id(40), row_count: state.complete ? (certifiable ? 1 : 2) : 0, checked: state.complete ? (certifiable ? 1 : 2) : 0,
            net_minor: 9700, payout: { currency: 'USD', amount_minor: 9700 }, bank_match: { state: 'unmatched', id: null }, next_offset: null,
            job: { id: id(31), state: state.stopped ? 'cancelled' : state.complete ? 'completed' : 'queued' },
            items: state.complete ? [{ ...source, transaction_id: 'txn_fictional', type: 'charge', match: { state: 'unmatched', id: null } },
                { ...source, transaction_id: 'txn_refund', type: 'refund', match: { state: 'unsupported', id: null } }] : [] };
        else if (path === '/sis/statement-certifications/review/') {
            state.closePreview = { action: data.action, payout: { currency: 'USD', payout_id: 'po_fictional', amount_minor: 9700 },
                row_count: data.action === 'certify' ? 1 : 0, checked_on: data.action === 'certify' ? '2026-08-12' : null };
            result = { proposal: state.closePreview, operation_id: id(41), review_token: 'fictional-statement-close-proof' };
        } else if (path === '/sis/statement-certifications/confirm/') {
            if (state.stale) { state.stale = false; return route.fulfill({ status: 409, json: { error: 'Fictional source changed.' } }); }
            state.close = state.closePreview; ++state.closeVersion;
            state.closeHistory.push({ ...state.close, version: state.closeVersion, reason: 'Fictional retained certification reason.', recorded_at: '2026-08-12' });
            result = { id: id(40), version: state.closeVersion };
        } else if (path === `/sis/statement-certifications/${id(40)}/`) {
            const revision = Number(u.searchParams.get('revision') || state.closeVersion);
            result = { id: id(40), version: state.closeVersion, current: state.close,
                selected: state.closeHistory.find(h => h.version === revision) || null,
                selected_version: revision, is_latest: revision === state.closeVersion,
                source_current: state.sourceCurrent, history: state.closeHistory, items: [], bank_id: null, next_offset: null };
        }
        else if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/settlements/connections/') result = { items: [{ id: id(10), name: 'Fictional tuition', currency: 'USD', live: false, asset }], next_after: null };
        else if (path === '/sis/settlements/journals/') result = { items: [
            { id: id(21), reference: 'AUTOMATIC.JOURNAL', posted_on: '2026-08-10', currency: 'USD', available: false },
            { id: id(22), reference: 'FICTIONAL.MANUAL', posted_on: '2026-08-10', currency: 'USD', available: true,
                ...(state.grouped ? { allocation_summary: allocations() } : {}) }], next_after: null };
        else if (path === '/sis/settlements/accounts/') result = { items: u.searchParams.get('kind') === 'expense' ? [expense] : [asset, bank], next_after: null };
        else if (path === '/sis/settlements/inspect/') result = { id: id(20), source, asset, existing: null, source_token: 'fictional-source' };
        else if (path === '/sis/settlements/review/' || path.endsWith('/correct/')) {
            state.preview = { source, asset, expense: kind === 'payout' ? null : expense, bank: kind === 'payout' ? bank : null,
                posted_on: data.posted_on, bank_reference: data.bank_reference || null, journal_id: id(21), action: path.endsWith('/correct/') ? 'correct' : 'reconcile' };
            if (data.existing_journal_id || (path.endsWith('/correct/') && state.previewExisting)) {
                state.preview.existing_journal = { reference: 'FICTIONAL.MANUAL', event_id: id(23), link_version: 1 };
                state.preview.journal_id = id(22); state.previewExisting = true;
                if (data.allocate || state.grouped) state.preview.existing_journal.allocation = lines({ ...state.preview, action: 'reconcile' });
            }
            result = { definition: state.preview, lines: state.preview.existing_journal && state.preview.action === 'correct' ? [] : lines(state.preview),
                reason: data.reason, review_token: 'fictional-review' };
            if (state.late) { state.late = false; await new Promise(resolve => setTimeout(resolve, 180)); }
        } else if (path === '/sis/settlements/confirm/') {
            if (state.stale) { state.stale = false; return route.fulfill({ status: 409, json: { error: 'Fictional source changed.' } }); }
            state.saved = true; result = { id: id(20), journal_id: state.preview.journal_id, action: state.preview.action };
        } else if (path === `/sis/settlements/${id(20)}/`) result = { id: id(20), version: state.version, definition: state.preview,
            reason: 'Fictional actual processor cost.', existing_journal_current: state.existingCurrent, history: [], lines: lines(state.preview),
            ...(state.grouped ? { journal_allocations: allocations() } : {}) };
        else if (path === `/sis/journals/${id(21)}/`) result = { id: id(21), currency: 'USD', reference: 'SETTLE.FICTIONAL', position: 1, posted_on: '2026-08-10', reversed: false,
            accounting: { source: { kind: 'processor_settlement', settlement_id: id(20) } }, lines: [{ account_id: expense.id, amount_minor: 300, account_code: expense.code, account_title: expense.title }, { account_id: asset.id, amount_minor: -300 }] };
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/workspace/accounts/'); await workspaceTool(page, 'Processor reconciliation');
    return state;
}
async function inspect(page, kind = 'transaction') {
    await page.locator('#drawer-body').getByRole('button', { name: 'Inspect a provider item', exact: true }).click();
    await page.getByLabel('Payment connection', { exact: true }).selectOption(id(10));
    await page.getByLabel('Provider reference type', { exact: true }).selectOption(kind);
    await page.getByLabel('Provider reference', { exact: true }).fill(kind === 'payout' ? 'po_fictional' : 'txn_fictional');
    await page.getByRole('button', { name: 'Inspect provider item', exact: true }).click();
}
async function draft(page, payout = false) {
    if (payout) {
        await page.getByLabel('Matched bank asset', { exact: true }).selectOption(id(3));
        await page.getByLabel('Matched bank entry reference', { exact: true }).fill('FICTIONAL.BANK.001');
    } else await page.getByLabel('Processing expense account', { exact: true }).selectOption(id(2));
    await page.getByLabel('Accounting date', { exact: true }).fill('2026-08-10');
    await page.getByLabel('Reason for this reconciliation', { exact: true }).fill('Fictional reviewed accounting decision.');
    await page.getByLabel('I verified that this provider item has no other active accounting entry.', { exact: true }).check();
}
async function queueStatement(page) {
    await page.getByRole('button', { name: 'Automatic payout statements', exact: true }).click();
    await page.getByRole('button', { name: 'Import a payout statement', exact: true }).click();
    await page.getByLabel('Payment connection', { exact: true }).selectOption(id(10));
    await page.getByLabel('Automatic payout reference', { exact: true }).fill('po_fictional');
    await page.getByRole('button', { name: 'Queue server retrieval', exact: true }).click();
}
test('statement retrieval queues once and reconnects fresh entry review with a return path', async ({ page }) => {
    const state = await fixture(page); await queueStatement(page);
    await expect(page.getByText('Queued for the server worker. You can close this drawer.', { exact: true })).toBeVisible();
    expect(state.calls.filter(c => c.path === '/sis/processor-statements/start/')).toHaveLength(1);
    state.complete = true;
    await page.getByRole('button', { name: 'Refresh statement and matches', exact: true }).click();
    await expect(page.getByText('Inventory and payout total checked', { exact: true })).toBeVisible();
    await expect(page.getByText('This entry requires an unsupported reconciliation workflow', { exact: true })).toBeVisible();
    const entry = page.locator('section.card').filter({ has: page.getByRole('heading', { name: 'txn_fictional', exact: true }) });
    await entry.getByRole('button', { name: 'Inspect a provider item', exact: true }).click();
    await expect(page.getByLabel('Provider reference', { exact: true })).toHaveValue('txn_fictional');
    await expect(page.getByLabel('Payment connection', { exact: true })).toHaveValue(id(10));
    await page.getByRole('button', { name: 'Back to reconciliations', exact: true }).click();
    await expect(page.getByText('Inventory and payout total checked', { exact: true })).toBeVisible();
    expect(state.errors).toEqual([]);
});
test('staff can stop a queued statement and explicitly remove only its working inventory', async ({ page }) => {
    const state = await fixture(page); await queueStatement(page);
    await page.getByRole('button', { name: 'Stop statement retrieval', exact: true }).click();
    await expect(page.getByText('Retrieval stopped. Remove this working copy and queue a new retrieval if needed.', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Remove working statement', exact: true }).click();
    await page.getByRole('button', { name: 'Keep working statement', exact: true }).click();
    expect(state.statement).toBe(true);
    await page.getByRole('button', { name: 'Remove working statement', exact: true }).click();
    await page.getByRole('button', { name: 'Remove this working copy', exact: true }).click();
    await expect(page.getByText('No working payout statements yet.', { exact: true })).toBeVisible();
    expect(state.statement).toBe(false); expect(state.errors).toEqual([]);
});
test('completed statement cards reflow at 320px and clear after access loss', async ({ page }) => {
    const state = await fixture(page); await queueStatement(page); state.complete = true;
    await page.getByRole('button', { name: 'Refresh statement and matches', exact: true }).click();
    await page.setViewportSize({ width: 320, height: 900 });
    const audit = await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    if (process.env.ETSIS_STATEMENT_SCREENSHOT) await page.screenshot({ path: process.env.ETSIS_STATEMENT_SCREENSHOT });
    state.denied = true;
    await page.getByRole('button', { name: 'Refresh statement and matches', exact: true }).click();
    await expect(page.locator('#drawer-body')).not.toContainText('txn_fictional');
    expect(state.errors).toEqual([]);
});
test('reviewed fees show exact journal effects and return from the original journal', async ({ page }) => {
    const state = await fixture(page); await inspect(page); await draft(page);
    await page.getByRole('button', { name: 'Review reconciliation', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Reviewed journal lines' })).toContainText('COST');
    await expect(page.getByRole('table', { name: 'Reviewed journal lines' })).toContainText('$3.00');
    await page.getByRole('button', { name: 'Confirm reconciliation', exact: true }).click();
    await page.getByRole('button', { name: 'Open reconciliation journal', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Journal lines');
    await page.getByRole('button', { name: 'Back to reconciliation', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('txn_fictional');
    expect(state.calls.find(c => c.path === '/sis/settlements/confirm/').data).toEqual({ review_token: 'fictional-review' });
    expect(state.calls.find(c => c.path === '/sis/settlements/confirm/').csrf).toBe('fictional-test-token');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(state.errors).toEqual([]);
});
test('payouts require a matched bank reference and show separate bank and clearing entries', async ({ page }) => {
    const state = await fixture(page, 'payout'); await inspect(page, 'payout');
    await expect(page.locator('#drawer-body')).toContainText('Provider paid status alone does not establish bank reconciliation.');
    await draft(page, true); await page.getByRole('button', { name: 'Review reconciliation', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Reviewed journal lines' })).toContainText('BANK');
    await expect(page.getByRole('table', { name: 'Reviewed journal lines' })).toContainText('$97.00'); expect(state.errors).toEqual([]);
});
test('stale confirmation clears its proof and keeps the ordinary accounting draft', async ({ page }) => {
    const state = await fixture(page); await inspect(page); await draft(page);
    await page.getByRole('button', { name: 'Review reconciliation', exact: true }).click(); state.stale = true;
    await page.getByRole('button', { name: 'Confirm reconciliation', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm reconciliation', exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Reason for this reconciliation', { exact: true })).toHaveValue('Fictional reviewed accounting decision.'); expect(state.saved).toBe(false);
});
test('a late review cannot authorize a changed reason', async ({ page }) => {
    const state = await fixture(page); await inspect(page); await draft(page); state.late = true;
    const response = page.waitForResponse(r => r.url().endsWith('/sis/settlements/review/'));
    await page.getByRole('button', { name: 'Review reconciliation', exact: true }).click();
    await page.getByLabel('Reason for this reconciliation', { exact: true }).fill('Fictional amended reason during review.');
    await response; await expect(page.getByRole('button', { name: 'Confirm reconciliation', exact: true })).toHaveCount(0); expect(state.saved).toBe(false);
});
test('the narrow payout form reflows and passes focused accessibility checks', async ({ page }) => {
    const state = await fixture(page, 'payout'); await inspect(page, 'payout'); await draft(page, true);
    await page.getByRole('button', { name: 'Review reconciliation', exact: true }).click(); await page.setViewportSize({ width: 320, height: 850 });
    expect(await page.locator('#drawer-body').evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    if (process.env.ETSIS_SETTLEMENT_SCREENSHOT) await page.screenshot({ path: process.env.ETSIS_SETTLEMENT_SCREENSHOT, fullPage: true }); expect(state.errors).toEqual([]);
});
test('offset review and access-loss handling use the same protected record flow', async ({ page }) => {
    const state = await fixture(page); await inspect(page); await draft(page);
    await page.getByRole('button', { name: 'Review reconciliation', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm reconciliation', exact: true }).click();
    await chooseAction(page.locator('#drawer-body'), 'Offset this reconciliation');
    await expect(page.locator('#drawer-body')).toContainText('The original decision and journal remain unchanged.');
    await page.getByLabel('Reason for this reconciliation', { exact: true }).fill('Fictional deliberate offset.');
    await page.getByRole('button', { name: 'Review reconciliation', exact: true }).click();
    state.denied = true;
    await page.getByRole('button', { name: 'Confirm reconciliation', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Reconciliation access is unavailable.');
    await expect(page.getByRole('button', { name: 'Confirm reconciliation', exact: true })).toHaveCount(0); expect(state.errors).toEqual([]);
});

async function closeDraft(page) {
    await page.getByLabel('Private certification or reopening reason', { exact: true }).fill('Fictional reviewed whole-statement accounting.');
    await page.getByLabel('I reviewed the entire payout inventory', { exact: false }).check();
}
async function openClose(page) {
    const state = await fixture(page, 'payment_fee', true); await queueStatement(page); state.complete = true;
    await page.getByRole('button', { name: 'Refresh statement and matches', exact: true }).click();
    await page.getByRole('button', { name: 'View statement certification', exact: true }).click();
    await page.getByRole('button', { name: 'Certify complete statement accounting', exact: true }).click();
    await closeDraft(page); return state;
}
test('staff certifies whole accounting, sees changed sources and reopens with contextual return', async ({ page }) => {
    const state = await openClose(page);
    await page.getByRole('button', { name: 'Review statement accounting decision', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm statement accounting decision', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Complete statement accounting certified', exact: true }).first()).toBeVisible();
    state.sourceCurrent = false;
    await page.getByRole('button', { name: 'Back to working statement', exact: true }).click();
    await page.getByRole('button', { name: 'View statement certification', exact: true }).click();
    await expect(page.getByText('Accounting sources changed.', { exact: false })).toBeVisible();
    await page.getByRole('button', { name: 'Reopen statement accounting review', exact: true }).click();
    await closeDraft(page);
    await page.getByRole('button', { name: 'Review statement accounting decision', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm statement accounting decision', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Accounting review reopened', exact: true }).first()).toBeVisible();
    await page.getByText('Retained accounting certifications and reopenings', { exact: true }).click();
    await page.getByRole('button', { name: 'View retained certification 1', exact: true }).click();
    await expect(page.getByText('Viewing an earlier accounting certification.', { exact: false })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Reopen statement accounting review', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Back to current certification', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Accounting review reopened', exact: true }).first()).toBeVisible();
    const calls = state.calls.filter(c => c.path === '/sis/statement-certifications/confirm/');
    expect(calls[0].data.statement_id).toBe(id(30)); expect(calls[0].csrf).toBeTruthy();
    expect(calls[1].data.statement_id).toBeNull(); expect(state.errors).toEqual([]);
});
test('certification drafts invalidate, preserve stale input and clear after access loss', async ({ page }) => {
    const state = await openClose(page);
    await page.getByRole('button', { name: 'Review statement accounting decision', exact: true }).click();
    await page.getByLabel('Private certification or reopening reason', { exact: true }).fill('Fictional changed certification.');
    await expect(page.getByRole('button', { name: 'Confirm statement accounting decision', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review statement accounting decision', exact: true }).click(); state.stale = true;
    await page.getByRole('button', { name: 'Confirm statement accounting decision', exact: true }).click();
    await expect(page.getByLabel('Private certification or reopening reason', { exact: true })).toHaveValue('Fictional changed certification.');
    await expect(page.getByRole('button', { name: 'Confirm statement accounting decision', exact: true })).toHaveCount(0);
    state.denied = true;
    await page.getByRole('button', { name: 'Review statement accounting decision', exact: true }).click();
    await expect(page.getByLabel('Private certification or reopening reason', { exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});
test('complete accounting review reflows and supports keyboard review on narrow screens', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 850 }); const state = await openClose(page);
    const review = page.getByRole('button', { name: 'Review statement accounting decision', exact: true });
    await review.focus(); await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm statement accounting decision', exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    if (process.env.ETSIS_CLOSE_SCREENSHOT) await page.screenshot({ path: process.env.ETSIS_CLOSE_SCREENSHOT });
    expect(state.errors).toEqual([]);
});

async function manualDraft(page, allocated = false, opposing = false) {
    const state = await fixture(page); state.grouped = allocated; state.opposing = opposing; await inspect(page); await draft(page);
    await page.getByLabel('Accounting treatment', { exact: true }).selectOption(allocated ? 'allocate' : 'associate');
    await expect(page.getByLabel('Earlier manual journal', { exact: true })).toBeEnabled();
    await page.getByLabel('Earlier manual journal', { exact: true }).selectOption(id(22));
    await expect(page.getByLabel('Original journal date', { exact: true })).toHaveAttribute('readonly', '');
    await expect(page.getByLabel('Original journal date', { exact: true })).toHaveValue('2026-08-10');
    await page.getByLabel(allocated ? 'I verified this item belongs to the combined journal' : 'I verified this exact earlier journal', { exact: false }).check();
    return state;
}
test('staff associates an exact earlier journal and unlinks without proposing an offset journal', async ({ page }) => {
    const state = await manualDraft(page);
    await expect(page.getByRole('option', { name: 'AUTOMATIC.JOURNAL', exact: false })).toBeDisabled();
    await page.getByRole('button', { name: 'Review reconciliation', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Proposed journal association', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Confirm reconciliation', exact: true }).click();
    await chooseAction(page.locator('#drawer-body'), 'Remove journal association');
    await expect(page.getByLabel('Original journal date', { exact: true })).toHaveAttribute('readonly', '');
    await page.getByLabel('Reason for this reconciliation', { exact: true }).fill('Fictional association removed, original accounting preserved.');
    await page.getByRole('button', { name: 'Review reconciliation', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Journal association removed', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Confirm reconciliation', exact: true }).click();
    const call = state.calls.find(c => c.path === '/sis/settlements/review/');
    expect(call.data.existing_journal_id).toBe(id(22)); expect(call.data.existing_confirmed).toBe(true);
    expect(call.csrf).toBeTruthy(); expect(state.errors).toEqual([]);
});
test('manual journal selections invalidate review and lost access clears the private association draft', async ({ page }) => {
    const state = await manualDraft(page);
    await page.getByRole('button', { name: 'Review reconciliation', exact: true }).click();
    await page.getByLabel('Earlier manual journal', { exact: true }).selectOption('');
    await expect(page.getByRole('button', { name: 'Confirm reconciliation', exact: true })).toHaveCount(0);
    await page.getByLabel('Earlier manual journal', { exact: true }).selectOption(id(22));
    await page.getByLabel('I verified this exact earlier journal', { exact: false }).check();
    state.denied = true;
    await page.getByRole('button', { name: 'Review reconciliation', exact: true }).click();
    await expect(page.getByLabel('Reason for this reconciliation', { exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});
test('earlier journal review reflows and supports keyboard and accessible source amounts', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 850 }); const state = await manualDraft(page);
    const review = page.getByRole('button', { name: 'Review reconciliation', exact: true });
    await review.focus(); await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { name: 'Proposed journal association', exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    if (process.env.ETSIS_ASSOCIATION_SCREENSHOT) await page.screenshot({ path: process.env.ETSIS_ASSOCIATION_SCREENSHOT });
    expect(state.errors).toEqual([]);
});

test('combined journal allocation shows exact remaining amounts and saves only this item allocation', async ({ page }) => {
    const state = await manualDraft(page, true);
    await expect(page.getByText('Active allocations: 0', { exact: true })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Unallocated journal amounts', exact: true })).toContainText('$6.00');
    await page.getByRole('button', { name: 'Review reconciliation', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Amounts assigned to this provider item', exact: true })).toContainText('$3.00');
    await page.getByRole('button', { name: 'Confirm reconciliation', exact: true }).click();
    await expect(page.getByText('Active allocations: 1', { exact: true })).toBeVisible();
    await expect(page.getByText('Journal has unallocated amounts', { exact: true })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Unallocated journal amounts', exact: true })).toContainText('$3.00');
    const call = state.calls.find(c => c.path === '/sis/settlements/review/');
    expect(call.data.allocate).toBe(true); expect(call.data.existing_confirmed).toBe(true);
    expect(call.csrf).toBe('fictional-test-token');
    await chooseAction(page.locator('#drawer-body'), 'Remove journal association');
    await page.getByLabel('Reason for this reconciliation', { exact: true }).fill('Fictional release of one allocation.');
    await page.getByRole('button', { name: 'Review reconciliation', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm reconciliation', exact: true }).click();
    await expect(page.getByText('Active allocations: 0', { exact: true })).toBeVisible();
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(state.errors).toEqual([]);
});

test('changing allocation treatment clears review and requires a fresh allocation attestation', async ({ page }) => {
    const state = await manualDraft(page, true);
    await page.getByRole('button', { name: 'Review reconciliation', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm reconciliation', exact: true })).toBeVisible();
    await page.getByLabel('Accounting treatment', { exact: true }).selectOption('associate');
    await expect(page.getByRole('button', { name: 'Confirm reconciliation', exact: true })).toHaveCount(0);
    await page.getByLabel('Accounting treatment', { exact: true }).selectOption('allocate');
    await expect(page.getByLabel('I verified this item belongs to the combined journal', { exact: false })).not.toBeChecked();
    expect(state.errors).toEqual([]);
});

test('grouped journal allocation supports narrow enlarged-text keyboard review', async ({ page }) => {
    const state = await manualDraft(page, true);
    await page.setViewportSize({ width: 320, height: 850 });
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    const review = page.getByRole('button', { name: 'Review reconciliation', exact: true });
    await review.focus(); await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm reconciliation', exact: true })).toBeFocused();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.screenshot({ path: '/tmp/etsis-journal-allocations/phone.png' });
    expect(state.errors).toEqual([]);
});

test('opposing recorded amounts display separate debit and credit capacity per account', async ({ page }) => {
    const state = await manualDraft(page, true, true);
    const region = page.getByRole('region', { name: 'Unallocated journal amounts', exact: true });
    const cost = region.getByRole('row').filter({ hasText: 'COST · Fictional cost' });
    const clearing = region.getByRole('row').filter({ hasText: 'CLEAR · Fictional clearing' });
    await expect(cost).toHaveCount(1); await expect(clearing).toHaveCount(1);
    await expect(cost.getByRole('cell').nth(0)).toHaveText('$6.00');
    await expect(cost.getByRole('cell').nth(1)).toHaveText('$2.00');
    await expect(clearing.getByRole('cell').nth(0)).toHaveText('$2.00');
    await expect(clearing.getByRole('cell').nth(1)).toHaveText('$6.00');
    await expect(page.getByText('Each side is tracked independently', { exact: false })).toBeVisible();
    await page.getByRole('button', { name: 'Review reconciliation', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm reconciliation', exact: true }).click();
    await expect(page.getByText('Journal has unallocated amounts', { exact: true })).toBeVisible();
    await expect(region.getByRole('row').filter({ hasText: 'COST · Fictional cost' }).getByRole('cell').nth(0)).toHaveText('$3.00');
    await expect(region.getByRole('row').filter({ hasText: 'COST · Fictional cost' }).getByRole('cell').nth(1)).toHaveText('$2.00');
    expect(state.calls.filter(c => c.path === '/sis/settlements/confirm/')).toHaveLength(1);
    expect(state.errors).toEqual([]);
});

test('opposing-capacity review remains accessible at narrow width and doubled text', async ({ page }) => {
    const state = await manualDraft(page, true, true);
    await page.setViewportSize({ width: 320, height: 850 });
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    const remaining = page.getByRole('region', { name: 'Unallocated journal amounts', exact: true });
    await expect(remaining).toContainText('$2.00');
    await remaining.scrollIntoViewIfNeeded(); await remaining.focus(); await expect(remaining).toBeFocused();
    expect(await remaining.evaluate(el => el.scrollWidth > el.clientWidth)).toBe(true);
    await page.keyboard.press('ArrowRight');
    await expect.poll(() => remaining.evaluate(el => el.scrollLeft)).toBeGreaterThan(0);
    for (const cell of await remaining.getByRole('cell').all()) {
        if ((await cell.textContent()).includes('$')) {
            expect(await cell.evaluate(el => getComputedStyle(el).whiteSpace)).toBe('nowrap');
        }
    }
    expect(await remaining.evaluate(el => el.clientWidth)).toBeGreaterThan(180);
    await remaining.evaluate(el => { el.scrollLeft = el.scrollWidth; });
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.screenshot({ path: '/tmp/etsis-gross-journal-phone.png' });
    expect(state.errors).toEqual([]);
});
