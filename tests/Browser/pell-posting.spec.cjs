const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction } = require('./support/workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
const drawer = page => page.locator('[data-pell-posting]');

async function fixture(page, options = {}) {
    const s = { calls: [], errors: [], generated: [], accepted: new Map(), paid: options.retained ? 20000 : 0,
        version: options.retained ? 2 : 1, uncertain: false, reloadFail: false, deny: false };
    const student = { id: id(1), name: 'Alex Example', given_name: 'Alex', family_name: 'Example',
        institutional_id: 'FICT.001', active: true, primary_program_id: id(2) };
    const period = { starts_on: '2027-01-05', ends_on: '2027-05-20' };
    const target = { id: id(90), code: 'FICT.PELL', title: 'Fictional approved federal liability' };
    const entries = [{ id: id(70), type: 'charge', minor: 10000, net_minor: 10000, known_title_iv: null },
        { id: id(71), type: 'payment', minor: 5000, net_minor: 5000, known_title_iv: false }];
    if (options.retained) entries.push({ id: id(72), type: 'payment', minor: 20000, net_minor: 20000, known_title_iv: true });
    if (options.unclassified) entries.push({ id: id(73), type: 'payment', minor: 20000, net_minor: 20000, known_title_iv: null });
    const knownLots = options.retained ? [{ id: id(80), created_on: '2027-01-05', outstanding_minor: 10000, due_on: '2027-01-19' }] : [];
    s.releaseReview = () => {};
    const paused = new Promise(resolve => { s.releaseReview = resolve; });
    const summary = () => ({ year: 2026, action_on: s.paid ? '2027-01-06' : '2026-12-21',
        status: s.paid ? 'partially_disbursed' : 'authorized', reserved_minor: 369750 - s.paid, paid_minor: s.paid,
        periods: [{ ...period, authorized_minor: 369750, paid_minor: s.paid }] });
    const award = () => ({ id: id(40), version: s.version, selected_version: s.version, sources_current: true,
        summary: summary(), definition: { reference: 'FICTIONAL.PRIVATE.AUTHORIZATION',
            institution: { attended_routing_id: '22222222', participation_reference: 'FICTIONAL.PRIVATE.PARTICIPATION' } },
        history: [], federal_blocked: false, financial_blocked: s.paid > 0 });
    page.on('pageerror', error => s.errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname;
        const input = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json') || '{}') : {};
        s.calls.push({ path, input, csrf: req.headers()['x-csrf-token'] });
        let response = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') response = { cards: [], intake: [], pipeline: [], queue: [] };
        if (path === '/sis/ui/data/students/') response.items = [student];
        if (path === `/sis/students/${student.id}/record/`) response = { ...student, person_id: id(9),
            primary_program: { id: id(2), code: 'FICT.UG', title: 'Fictional program' }, entry_term: period };
        if (path === '/sis/aid-eligibility/') response = { items: [], next_after: null, years: [2026], calculation_years: [2026] };
        if (path === '/sis/ui/operation-id/') { response = { id: id(300 + s.calls.length) }; s.generated.push(response.id); }
        if (path === '/sis/pell-awards/') {
            if (s.reloadFail) { s.reloadFail = false; return route.fulfill({ status: 503, json: { error: 'Fictional status unavailable.' } }); }
            response = award();
        }
        if (path.startsWith('/sis/pell-disbursements/')) {
            if (s.deny) return route.fulfill({ status: 403, json: { error: 'Fictional posting permission revoked.' } });
            if (path.endsWith('/context/')) response = { version: s.version, annual_minor: 369750, posted_on: '2027-01-06',
                timezone: 'America/Los_Angeles', periods: [{ source_id: id(6), ...period, remaining_minor: 369750 - s.paid,
                    issue: options.blocked ? 'missing_account' : null }],
                counterparts: { items: [target], next_after: options.paginated ? id(90) : null } };
            if (path.endsWith('/counterparts/')) response = { items: [{ id: id(91), code: 'FICT.OTHER.PELL', title: 'Fictional alternate approved liability' }], next_after: null };
            if (path.endsWith('/cash-context/')) {
                if (s.delayCash) await paused;
                response = { version: s.version, account_id: id(60), account_version: entries.length + 1,
                    balance_minor: 5000 - (options.retained || options.unclassified ? 20000 : 0), entries, lots: knownLots };
            }
            if (path.endsWith('/review/')) {
                if (s.delayReview) await paused;
                const oldIv = options.retained || options.unclassified ? 20000 : 0;
                const beforeOutstanding = options.retained || options.unclassified ? 10000 : 0;
                const originalLots = options.unclassified ? input.cash.lots.map(lot => ({ ...lot, due_on: '2027-01-19' })) : knownLots;
                const afterOutstanding = Math.max(0, oldIv + input.amount_minor - 10000);
                const position = { title_iv_net_minor: String(oldIv), allowable_charges_minor: '10000',
                    outstanding_minor: String(beforeOutstanding), overdue_minor: '0', due_on: originalLots[0]?.due_on ?? null, lots: originalLots };
                const afterLots = [...originalLots];
                if (afterOutstanding > beforeOutstanding) afterLots.push({ id: id(81), created_on: '2027-01-06',
                    outstanding_minor: afterOutstanding - beforeOutstanding, due_on: '2027-01-20' });
                response = { operation_id: id(100 + s.accepted.size), review_token: 'FICTIONAL.PRIVATE.POSTING.PROOF',
                    proposal: { reason: input.reason, action: { amount_minor: input.amount_minor, posted_on: '2027-01-06',
                        counterpart: input.counterpart_id === id(91) ? { id: id(91), code: 'FICT.OTHER.PELL', title: 'Fictional alternate approved liability' } : target,
                        notice: input.notice, funding_reference: input.funding_reference, requirements_reference: input.requirements_reference,
                        cod_reporting_due_on: '2027-01-21', cash_before: position, cash_after: { ...position,
                            title_iv_net_minor: String(oldIv + input.amount_minor), outstanding_minor: String(afterOutstanding),
                            due_on: afterLots[0]?.due_on ?? null, lots: afterLots } } } };
            }
            if (path.endsWith('/confirm/')) {
                if (!s.accepted.has(input.operation_id)) {
                    s.paid += input.amount_minor; ++s.version;
                    s.accepted.set(input.operation_id, { id: id(40), version: s.version, event_id: id(200 + s.version) });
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
    if (!['read', 'missing_ledger'].includes(options.role)) await page.getByRole('button', { name: 'Credit approved Pell to student account', exact: true }).click();
    return s;
}
async function source(page) {
    await page.getByLabel('Approved payment period and remaining amount', { exact: true }).selectOption(id(6));
    await page.getByRole('button', { name: 'Load actual account and cash sources', exact: true }).click();
}
async function qualify(page) {
    for (const checkbox of await drawer(page).locator('input[type=checkbox][required]').all()) await checkbox.check();
}
async function fill(page, amount = '150.00') {
    await source(page);
    await page.getByLabel('Pell amount to credit in USD', { exact: true }).fill(amount);
    await page.getByLabel('Approved Pell liability account', { exact: true }).selectOption(id(90));
    await page.getByLabel('Actual notice dispatch date in institution timezone', { exact: true }).fill('2026-12-21');
    await page.getByLabel('Private prior notice evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.PRIOR.NOTICE');
    await page.getByLabel('Private approved funding and cash-method reference', { exact: true }).fill('FICTIONAL.PRIVATE.FUNDING');
    await page.getByLabel('Private payment-day requirements review reference', { exact: true }).fill('FICTIONAL.PRIVATE.REQUIREMENTS');
    await page.getByLabel('Qualified allowable amount in USD', { exact: true }).fill('100.00');
    await page.getByLabel('Private complete cash-position evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.COMPLETE.CASH');
    await page.getByLabel('Private staff reason for this credit', { exact: true }).fill('Fictional actual partial Pell credit.');
    await qualify(page);
}
const review = page => page.getByRole('button', { name: 'Review actual Pell account credit', exact: true }).click();

test('Pell posting binds actual account choices notice and cash review without award-mutation authority', async ({ page }) => {
    const s = await fixture(page); await fill(page); await review(page);
    await expect(drawer(page)).toContainText('Title IV cash outstanding after posting');
    await expect(drawer(page)).toContainText('$50.00');
    const data = s.calls.find(c => c.path.endsWith('/review/')).input;
    expect(data).toMatchObject({ version: 1, account_version: 3, account_id: id(60), source_id: id(6),
        amount_minor: 15000, notice: { sent_at: null, sent_on: '2026-12-21', award_minor: 369750 },
        cash: { credits: [{ id: id(71), title_iv: false }], charges: [{ id: id(70), allowable_minor: 10000 }], lots: [] } });
    await page.getByRole('button', { name: 'Confirm actual Pell account credit', exact: true }).click();
    await expect(drawer(page)).toContainText('Actual Pell credit and balanced journal recorded');
    expect(s.paid).toBe(15000); expect(s.accepted.size).toBe(1);
    expect(s.calls.filter(c => c.path.endsWith('/review/') || c.path.endsWith('/confirm/')).every(c => Boolean(c.csrf))).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
});

test('Pell posting retries the exact credit after a lost response and failed following status read', async ({ page }) => {
    const s = await fixture(page); await fill(page); await review(page); s.uncertain = true;
    await page.getByRole('button', { name: 'Confirm actual Pell account credit', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Reload current posting sources', exact: true })).toBeHidden();
    await expect(page.getByRole('button', { name: 'Back to Pell award', exact: true })).toBeHidden();
    await expect(page.getByLabel('Approved payment period and remaining amount', { exact: true })).toBeHidden();
    s.reloadFail = true;
    await page.getByRole('button', { name: 'Retry exact Pell credit confirmation', exact: true }).click();
    await page.getByRole('button', { name: 'Check current saved Pell amounts', exact: true }).click();
    await expect(drawer(page)).toContainText('Current totals do not prove this operation was accepted.');
    await page.getByRole('button', { name: 'Retry exact Pell credit confirmation', exact: true }).click();
    await expect(drawer(page)).toContainText('Actual Pell credit and balanced journal recorded');
    const confirmations = s.calls.filter(c => c.path.endsWith('/confirm/'));
    expect(confirmations).toHaveLength(3); expect(confirmations[0].input).toEqual(confirmations[1].input);
    expect(confirmations[1].input).toEqual(confirmations[2].input); expect(s.paid).toBe(15000); expect(s.accepted.size).toBe(1);
});

test('Pell posting discards delayed changed-draft proofs and clears denied private sources', async ({ page }) => {
    const s = await fixture(page); await fill(page); s.delayReview = true; await review(page);
    await expect.poll(() => s.calls.some(c => c.path.endsWith('/review/'))).toBe(true);
    await page.getByLabel('Private approved funding and cash-method reference', { exact: true }).fill('FICTIONAL.CHANGED');
    await expect(drawer(page).locator('input[type=checkbox][required]:checked')).toHaveCount(0);
    s.releaseReview();
    await expect(page.getByRole('button', { name: 'Confirm actual Pell account credit', exact: true })).toHaveCount(0);
    await qualify(page); s.deny = true; await review(page);
    await expect(page.getByLabel('Private prior notice evidence reference', { exact: true })).toHaveCount(0);
    await expect(drawer(page)).not.toContainText('FICTIONAL.PRIVATE');
    await expect(drawer(page)).not.toContainText(id(70)); expect(s.errors).toEqual([]);
});

test('Pell posting preserves original independent lot deadlines and records a known precise prior time', async ({ page }) => {
    const s = await fixture(page, { retained: true }); await fill(page, '10.00');
    await page.getByLabel('The exact prior notice dispatch time is known', { exact: true }).check();
    await page.getByLabel('Recorded UTC offset at notice dispatch', { exact: true }).selectOption('-08:00');
    await page.getByLabel('Actual notice dispatch time', { exact: true }).fill('03:04');
    await qualify(page); await review(page);
    expect(s.calls.filter(c => c.path.endsWith('/review/'))).toHaveLength(0);
    await page.getByLabel('Actual notice dispatch time', { exact: true }).fill('03:04:05');
    await qualify(page); await review(page);
    const input = s.calls.find(c => c.path.endsWith('/review/')).input;
    expect(input.notice.sent_at).toBe('2026-12-21T03:04:05-08:00');
    expect(input.cash.lots).toEqual([{ id: id(80), created_on: '2027-01-05', outstanding_minor: 10000 }]);
    expect(input.cash.credits.find(c => c.id === id(72)).title_iv).toBe(true);
    await expect(drawer(page)).toContainText('2027-01-19'); await expect(drawer(page)).toContainText('2027-01-20');
    expect(s.errors).toEqual([]);
});

test('Pell posting qualifies an actual unclassified source and adds only explicit original cash-lot evidence', async ({ page }) => {
    const s = await fixture(page, { unclassified: true }); await fill(page, '50.00');
    await page.getByLabel('Qualified actual funding classification', { exact: true }).selectOption('true');
    await page.getByRole('button', { name: 'Add an actual existing cash lot', exact: true }).click();
    await page.getByRole('button', { name: 'Remove unsaved lot row', exact: true }).click();
    await expect(page.getByLabel('Original credit-balance creation date', { exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Add an actual existing cash lot', exact: true }).click();
    await page.getByLabel('Original credit-balance creation date', { exact: true }).fill('2027-01-01');
    await page.getByLabel('Actual lot amount still outstanding in USD', { exact: true }).fill('100.00');
    await qualify(page); await review(page);
    const input = s.calls.find(c => c.path.endsWith('/review/')).input;
    expect(input.cash.credits.find(c => c.id === id(73))).toEqual({ id: id(73), title_iv: true });
    expect(input.cash.lots).toHaveLength(1); expect(input.cash.lots[0]).toMatchObject({ created_on: '2027-01-01', outstanding_minor: 10000 });
    expect(input.cash.lots[0].id).toBe(s.generated.at(-1));
    await page.getByText('Review individual source classifications and allowable amounts', { exact: true }).click();
    await expect(drawer(page)).toContainText(id(73)); await expect(drawer(page)).toContainText('2027-01-19');
    expect(s.errors).toEqual([]);
});

test('Pell posting blocks unavailable account periods and clears a denied confirmation proof', async ({ page }) => {
    await fixture(page, { blocked: true });
    await expect(page.getByRole('option', { name: /Open the actual student account first/ })).toBeDisabled();
    const s = await fixture(page); await fill(page); await review(page); s.deny = true;
    await page.getByRole('button', { name: 'Confirm actual Pell account credit', exact: true }).click();
    await expect(drawer(page)).not.toContainText('FICTIONAL.PRIVATE');
    await expect(page.getByRole('button', { name: 'Confirm actual Pell account credit', exact: true })).toHaveCount(0);
    expect(s.accepted.size).toBe(0);
});

test('Pell posting pages liability choices and keeps denied roles out of the financial entry screen', async ({ page }) => {
    const s = await fixture(page, { paginated: true }); await fill(page);
    await page.getByRole('button', { name: 'More liability account choices', exact: true }).click();
    await page.getByLabel('Approved Pell liability account', { exact: true }).selectOption(id(91));
    await qualify(page); await review(page);
    expect(s.calls.find(c => c.path.endsWith('/review/')).input.counterpart_id).toBe(id(91));
    await fixture(page, { role: 'missing_ledger' });
    await expect(page.getByRole('button', { name: 'Credit approved Pell to student account', exact: true })).toHaveCount(0);
});

test('Pell posting detached cash reads cannot overwrite a different student drawer', async ({ page }) => {
    const s = await fixture(page); s.delayCash = true; await source(page);
    await expect.poll(() => s.calls.some(c => c.path.endsWith('/cash-context/'))).toBe(true);
    await page.evaluate(() => document.querySelector('#drawer-body').replaceChildren(Object.assign(document.createElement('p'), { textContent: 'Fictional different student record.' })));
    s.releaseReview();
    await expect(page.locator('#drawer-body')).toHaveText('Fictional different student record.');
    expect(s.errors).toEqual([]);
});

test('Pell posting supports narrow enlarged keyboard review and accessible monetary errors', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await fixture(page); await page.addStyleTag({ content: 'html { font-size:200% !important; }' });
    await fill(page);
    const qualified = page.getByLabel('I authorize this exact actual Pell account credit and balanced accounting entry.', { exact: true });
    await qualified.focus(); await page.keyboard.press('Space'); await expect(qualified).not.toBeChecked(); await page.keyboard.press('Space');
    await review(page);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await page.getByRole('button', { name: 'Edit credit and review again', exact: true }).click();
    await page.getByLabel('Pell amount to credit in USD', { exact: true }).fill('999999.99'); await qualify(page); await review(page);
    await expect(page.getByLabel('Pell amount to credit in USD', { exact: true })).toHaveAttribute('aria-invalid', 'true');
    expect(s.errors).toEqual([]);
});
