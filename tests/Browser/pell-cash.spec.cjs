const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id, drawer } = require('./support/pell-cash-fixture.cjs');

async function qualify(page) {
    for (const control of await drawer(page).locator('input[type=checkbox][required]:enabled').all()) await control.check();
}
async function fill(page, method = 'eft') {
    await page.getByRole('button', { name: 'Record an actual recipient payment', exact: true }).click();
    await page.getByLabel('Actual paid Pell payment period', { exact: true }).selectOption(id(6));
    await page.getByRole('button', { name: 'Load actual account and cash sources', exact: true }).click();
    await page.getByLabel('Actual recipient payment amount in USD', { exact: true }).fill('50.00');
    await page.getByLabel('Actual approved institutional cash asset', { exact: true }).selectOption(id(90));
    await page.getByLabel('Actual recipient payment method', { exact: true }).selectOption(method);
    await page.getByLabel('Private institution-wide payment allocation reference', { exact: true }).fill('FICTIONAL.PRIVATE.CASH.ALLOCATION');
    await page.getByLabel('Private actual recipient-payment requirements evidence', { exact: true }).fill('FICTIONAL.PRIVATE.REQUIREMENTS');
    await page.getByLabel('Qualified allowable amount in USD', { exact: true }).fill('100.00');
    await page.getByLabel('Amount of this payment allocated to this cash lot in USD', { exact: true }).fill('50.00');
    await page.getByLabel('Private complete cash-position evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.CASH.POSITION');
    await page.getByLabel('Private staff reason for recording this recipient payment', { exact: true }).fill('Fictional actual institution payment.');
    await qualify(page);
}
const review = page => page.getByRole('button', { name: 'Review actual recipient payment', exact: true }).click();
const confirm = page => page.getByRole('button', { name: 'Confirm actual recipient payment record', exact: true }).click();

test('Actual recipient payments use protected cash sources allocations and an independent cash asset', async ({ page }) => {
    const s = await fixture(page, { paginated: true }); await fill(page);
    await page.getByRole('button', { name: 'More cash asset choices', exact: true }).click();
    await page.getByLabel('Actual approved institutional cash asset', { exact: true }).selectOption(id(91));
    await qualify(page); await review(page);
    await expect(drawer(page)).toContainText('Title IV cash outstanding after this payment');
    await expect(drawer(page)).toContainText('2027-01-20');
    const input = s.calls.find(c => c.path === '/sis/pell-cash/review/').input;
    expect(input).toMatchObject({ version: 2, account_version: 3, source_id: id(6), amount_minor: 5000,
        method: 'eft', asset_id: id(91), allocations: [{ id: id(80), amount_minor: 5000 }],
        cash: { lots: [{ id: id(80), created_on: '2027-01-06', outstanding_minor: 10000 }], credits: [{ id: id(71), title_iv: true }] } });
    expect(input.notice).toBeUndefined(); expect(input.counterpart_id).toBeUndefined();
    await confirm(page); await expect(drawer(page)).toContainText('Actual recipient payment and balanced journal recorded');
    await page.getByRole('button', { name: 'Back to current recipient payments', exact: true }).click();
    await expect(drawer(page)).toContainText('Issued; actual receipt not yet confirmed');
    expect(s.items).toHaveLength(1); expect(s.items[0].received_on).toBeNull();
    expect(s.calls.filter(c => /review|confirm/.test(c.path)).every(c => Boolean(c.csrf))).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
});

test('Cash retries retain the exact operation after a lost response and cannot silently start another payment', async ({ page }) => {
    const s = await fixture(page); await fill(page); await review(page); s.uncertain = true; await confirm(page);
    await expect(page.getByRole('button', { name: 'Back to Pell award', exact: true })).toBeHidden();
    await expect(page.getByRole('button', { name: 'Reload current recipient payments', exact: true })).toBeHidden();
    await page.getByRole('button', { name: 'Check current recipient-payment records', exact: true }).click();
    await expect(drawer(page)).toContainText('Current totals do not prove this operation was accepted.');
    await page.getByRole('button', { name: 'Retry exact recipient-payment confirmation', exact: true }).click();
    await expect(drawer(page)).toContainText('Actual recipient payment and balanced journal recorded');
    const confirmations = s.calls.filter(c => c.path === '/sis/pell-cash/confirm/');
    expect(confirmations).toHaveLength(2); expect(confirmations[0].input).toEqual(confirmations[1].input);
    expect(s.items).toHaveLength(1); expect(s.errors).toEqual([]);
});

test('Check outcomes preserve the original payment and recover an exact uncertain failure receipt', async ({ page }) => {
    const s = await fixture(page); await fill(page, 'check_pickup'); await review(page); await confirm(page);
    await page.getByRole('button', { name: 'Back to current recipient payments', exact: true }).click();
    await expect(drawer(page)).toContainText('2027-01-27'); await expect(drawer(page)).toContainText('2027-09-03');
    await page.getByRole('button', { name: 'Record an actual payment outcome', exact: true }).click();
    await page.getByLabel('Actual payment outcome', { exact: true }).selectOption('failed');
    await page.getByLabel('Actual outcome date in institution timezone', { exact: true }).fill('2027-01-06');
    await page.getByLabel('Private actual outcome evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.REJECTION');
    await page.getByLabel('Private staff reason for this payment outcome', { exact: true }).fill('Fictional actual bank failure.');
    await qualify(page); await page.getByRole('button', { name: 'Review actual payment outcome', exact: true }).click();
    s.uncertain = true; await page.getByRole('button', { name: 'Confirm actual payment outcome', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Back to Pell award', exact: true })).toBeHidden();
    await page.getByRole('button', { name: 'Retry exact payment-outcome confirmation', exact: true }).click();
    await expect(drawer(page)).toContainText('Actual payment outcome recorded; original payment retained');
    await page.getByRole('button', { name: 'Back to current recipient payments', exact: true }).click();
    await expect(drawer(page)).toContainText('Failed delivery requires reconciliation');
    await expect(page.getByRole('button', { name: 'Record an actual recipient payment', exact: true })).toHaveCount(0);
    const confirmations = s.calls.filter(c => c.path === '/sis/pell-cash/outcome/confirm/');
    expect(confirmations).toHaveLength(2); expect(confirmations[0].input).toEqual(confirmations[1].input);
    expect(s.items).toHaveLength(1); expect(s.items[0].version).toBe(2); expect(s.errors).toEqual([]);
});

test('Changed delayed cash drafts discard proofs and denial clears private payment evidence', async ({ page }) => {
    const s = await fixture(page); await fill(page); s.delayReview = true; await review(page);
    await expect.poll(() => s.calls.some(c => c.path === '/sis/pell-cash/review/')).toBe(true);
    await page.getByLabel('Private institution-wide payment allocation reference', { exact: true }).fill('FICTIONAL.CHANGED');
    await expect(drawer(page).locator('input[type=checkbox][required]:enabled:checked')).toHaveCount(0);
    s.release(); await expect(page.getByRole('button', { name: 'Confirm actual recipient payment record', exact: true })).toHaveCount(0);
    await qualify(page); s.deny = true; await review(page);
    await expect(drawer(page)).not.toContainText('FICTIONAL.PRIVATE');
    await expect(page.getByLabel('Private institution-wide payment allocation reference', { exact: true })).toHaveCount(0);
    expect(s.accepted.size).toBe(0); expect(s.errors).toEqual([]);
});

test('Recipient cash supports enlarged narrow keyboard review and hides controls from incomplete duties', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await fixture(page); await page.addStyleTag({ content: 'html { font-size:200% !important; }' });
    await fill(page, 'cash');
    const qualified = page.getByLabel('I authorize recording this exact actual recipient payment and balanced accounting entry.', { exact: true });
    await qualified.focus(); await page.keyboard.press('Space'); await expect(qualified).not.toBeChecked(); await page.keyboard.press('Space');
    await review(page);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await confirm(page); await page.getByRole('button', { name: 'Back to current recipient payments', exact: true }).click();
    await expect(drawer(page)).toContainText('Actual receipt confirmed');
    await expect(page.getByRole('button', { name: 'Record an actual payment outcome', exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
    await fixture(page, { role: 'missing_ledger' });
    await expect(page.getByRole('button', { name: 'Pell recipient payments', exact: true })).toHaveCount(0);
});

async function fillRestoration(page) {
    await page.getByRole('button', { name: 'Record actually restored bank funds', exact: true }).click();
    await page.getByLabel('Actual restored bank amount in USD', { exact: true }).fill('50.00');
    await page.getByLabel('Actual institutional asset receiving the funds', { exact: true }).selectOption(id(90));
    await page.getByLabel('Private institution-wide bank restoration allocation reference', { exact: true }).fill('FICTIONAL.PRIVATE.BANK.ALLOCATION');
    await page.getByLabel('Actual bank restoration date in original institution timezone', { exact: true }).fill('2027-01-07');
    await page.getByLabel('Private settled bank restoration evidence', { exact: true }).fill('FICTIONAL.PRIVATE.SETTLED.BANK');
    await page.getByLabel('Qualified allowable amount in USD', { exact: true }).fill('100.00');
    await page.getByLabel('Actual bank funds restored from this original lot in USD', { exact: true }).fill('50.00');
    await page.getByLabel('Restored amount currently owed again from this lot in USD', { exact: true }).fill('50.00');
    await page.getByLabel('Private complete cash-position evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.CASH.POSITION');
    await page.getByLabel('Private reason for recording the actual bank restoration', { exact: true }).fill('Fictional actually settled bank restoration.');
    await qualify(page);
}

test('Bank restoration records original allocations and distinct actual bank and accounting dates', async ({ page }) => {
    const s = await fixture(page, { failed: true }); await fillRestoration(page);
    await page.getByRole('button', { name: 'Review actual bank restoration', exact: true }).click();
    await expect(drawer(page)).toContainText('2027-01-07'); await expect(drawer(page)).toContainText('2027-01-09');
    await expect(drawer(page)).toContainText('2027-01-20');
    const input = s.calls.find(c => c.path === '/sis/pell-cash/restorations/review/').input;
    expect(input).toMatchObject({ payment_id: id(110), version: 2, account_version: 4, amount_minor: 5000, on: '2027-01-07',
        allocations: [{ id: id(80), amount_minor: 5000 }], reinstated: [{ id: id(80), amount_minor: 5000 }],
        cash: { cash_payments: [{ id: id(72), title_iv: true }], lots: [{ id: id(80), created_on: '2027-01-06', outstanding_minor: 5000 }] } });
    expect(input.method).toBeUndefined(); expect(input.notice).toBeUndefined();
    await page.getByRole('button', { name: 'Confirm actual bank restoration', exact: true }).click();
    await expect(drawer(page)).toContainText('Actual bank funds and balanced restoration journal recorded');
    await page.getByRole('button', { name: 'Back to current recipient payments', exact: true }).click();
    await expect(drawer(page)).toContainText('Funds restored to institution; resolution pending');
    await expect(page.getByRole('button', { name: 'Record an actual recipient payment', exact: true })).toHaveCount(0);
    expect(s.items[0].restored_minor).toBe(5000);
    expect(s.calls.filter(c => c.path.includes('/restorations/') && /review|confirm/.test(c.path)).every(c => Boolean(c.csrf))).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
});

test('Bank restoration uncertainty keeps the exact operation and promoted return control frozen', async ({ page }) => {
    const s = await fixture(page, { failed: true }); await fillRestoration(page);
    await page.getByRole('button', { name: 'Review actual bank restoration', exact: true }).click();
    s.uncertain = true; await page.getByRole('button', { name: 'Confirm actual bank restoration', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Back to Pell award', exact: true })).toBeHidden();
    await page.getByRole('button', { name: 'Check current recipient-payment records', exact: true }).click();
    await expect(drawer(page)).toContainText('Current totals do not prove this operation was accepted.');
    await page.getByRole('button', { name: 'Retry exact bank-restoration confirmation', exact: true }).click();
    await expect(drawer(page)).toContainText('Actual bank funds and balanced restoration journal recorded');
    const calls = s.calls.filter(c => c.path === '/sis/pell-cash/restorations/confirm/');
    expect(calls).toHaveLength(2); expect(calls[0].input).toEqual(calls[1].input);
    expect(s.items[0].restored_minor).toBe(5000); expect(s.errors).toEqual([]);
});

test('Bank restoration clears changed delayed proofs and denied evidence with narrow enlarged keyboard review', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await fixture(page, { failed: true }); await page.addStyleTag({ content: 'html { font-size:200% !important; }' });
    await fillRestoration(page); s.delayReview = true;
    await page.getByRole('button', { name: 'Review actual bank restoration', exact: true }).click();
    await expect.poll(() => s.calls.some(c => c.path === '/sis/pell-cash/restorations/review/')).toBe(true);
    await page.getByLabel('Private settled bank restoration evidence', { exact: true }).fill('FICTIONAL.CHANGED.BANK');
    s.release(); await expect(page.getByRole('button', { name: 'Confirm actual bank restoration', exact: true })).toHaveCount(0);
    await qualify(page); const qualified = page.getByLabel('I authorize this exact incoming restoration and paired accounting entry.', { exact: true });
    await qualified.focus(); await page.keyboard.press('Space'); await expect(qualified).not.toBeChecked(); await page.keyboard.press('Space');
    await page.getByRole('button', { name: 'Review actual bank restoration', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm actual bank restoration', exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    s.deny = true; await page.getByRole('button', { name: 'Confirm actual bank restoration', exact: true }).click();
    await expect(drawer(page)).not.toContainText('FICTIONAL.PRIVATE');
    await expect(page.getByLabel('Private settled bank restoration evidence', { exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});


async function fillReissue(page) {
    await page.getByRole('button', { name: 'Record an actual recipient reissue', exact: true }).click();
    await page.getByLabel('Actual recipient reissue amount in USD', { exact: true }).fill('50.00');
    await page.getByLabel('Actual approved institutional cash asset', { exact: true }).selectOption(id(90));
    await page.getByLabel('Actual recipient payment method', { exact: true }).selectOption('eft');
    await page.getByLabel('Private institution-wide payment allocation reference', { exact: true }).fill('FICTIONAL.PRIVATE.NEW.REISSUE.ALLOCATION');
    await page.getByLabel('Private actual recipient-payment requirements evidence', { exact: true }).fill('FICTIONAL.PRIVATE.REISSUE.REQUIREMENTS');
    await page.getByLabel('Qualified allowable amount in USD', { exact: true }).fill('100.00');
    await page.getByLabel('Amount of this payment allocated to this cash lot in USD', { exact: true }).fill('50.00');
    await page.getByLabel('Private complete cash-position evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.REISSUE.POSITION');
    await page.getByLabel('Private staff reason for recording this recipient reissue', { exact: true }).fill('Fictional actual recipient reissue.');
    await qualify(page);
}

test('Recipient reissue binds the restored predecessor original allocations and deadlines to a separate actual payment', async ({ page }) => {
    const s = await fixture(page, { restored: true }); await fillReissue(page);
    await page.getByRole('button', { name: 'Review actual recipient reissue', exact: true }).click();
    const input = s.calls.find(c => c.path === '/sis/pell-cash/reissues/review/').input;
    expect(input).toMatchObject({ version: 3, account_version: 5, amount_minor: 5000, method: 'eft',
        reissue: { payment_id: id(110), version: 3 }, allocations: [{ id: id(80), amount_minor: 5000 }] });
    expect(Object.values(input.reissue.qualifications).every(value => value === true)).toBe(true);
    await expect(drawer(page)).toContainText('2027-02-20'); await expect(drawer(page)).toContainText('2027-09-03');
    await expect(drawer(page)).toContainText('2027-01-20');
    await page.getByRole('button', { name: 'Confirm actual recipient reissue', exact: true }).click();
    await expect(drawer(page)).toContainText('Actual recipient reissue and balanced journal recorded');
    await page.getByRole('button', { name: 'Back to current recipient payments', exact: true }).click();
    await expect(drawer(page)).toContainText('Original failed payment reissued');
    await expect(drawer(page)).toContainText('Restored funds actually reissued: $50.00');
    expect(s.items).toHaveLength(2); expect(s.items[0].restored_minor).toBe(5000);
    expect(s.calls.filter(c => c.path.includes('/reissues/') && /review|confirm/.test(c.path)).every(c => Boolean(c.csrf))).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
});

test('Recipient reissue uncertainty freezes the original operation and recovers one linked payment receipt', async ({ page }) => {
    const s = await fixture(page, { restored: true }); await fillReissue(page);
    await page.getByRole('button', { name: 'Review actual recipient reissue', exact: true }).click(); s.uncertain = true;
    await page.getByRole('button', { name: 'Confirm actual recipient reissue', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Back to Pell award', exact: true })).toBeHidden();
    await expect(page.getByRole('button', { name: 'Edit reissue and review again', exact: true })).toBeHidden();
    await page.getByRole('button', { name: 'Retry exact recipient-reissue confirmation', exact: true }).click();
    await expect(drawer(page)).toContainText('Accepted recipient-reissue receipt');
    const calls = s.calls.filter(c => c.path === '/sis/pell-cash/reissues/confirm/');
    expect(calls).toHaveLength(2); expect(calls[0].input).toEqual(calls[1].input);
    expect(s.items).toHaveLength(2); expect(s.items[0].reissued_minor).toBe(5000); expect(s.errors).toEqual([]);
});

test('Recipient reissue discards changed delayed proofs and clears denied evidence with accessible enlarged keyboard controls', async ({ page }) => {
    const s = await fixture(page, { restored: true }); await page.setViewportSize({ width: 320, height: 900 });
    await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%')); await fillReissue(page);
    s.delayReview = true; const pending = page.waitForRequest(r => new URL(r.url()).pathname === '/sis/pell-cash/reissues/review/');
    await page.getByRole('button', { name: 'Review actual recipient reissue', exact: true }).click(); await pending;
    await page.getByLabel('Private staff reason for recording this recipient reissue', { exact: true }).fill('Fictional changed reason.'); s.release();
    await expect(page.getByRole('button', { name: 'Confirm actual recipient reissue', exact: true })).toHaveCount(0);
    s.delayReview = false; await qualify(page);
    const review = page.getByRole('button', { name: 'Review actual recipient reissue', exact: true }); await review.focus(); await page.keyboard.press('Enter');
    const confirm = page.getByRole('button', { name: 'Confirm actual recipient reissue', exact: true }); await expect(confirm).toBeVisible();
    const results = await new AxeBuilder({ page }).include('[data-pell-cash]').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(results.violations).toEqual([]);
    s.deny = true; await confirm.click(); await expect(drawer(page)).not.toContainText('FICTIONAL.PRIVATE');
    await expect(drawer(page).locator('input, textarea, select')).toHaveCount(0); expect(s.errors).toEqual([]);
});


test('Recipient reissue offers a previously restored original allocation for explicit current-obligation review', async ({ page }) => {
    const s = await fixture(page, { restored: true, newlyOwed: true }); await fillReissue(page);
    const amount = page.getByLabel('Actual lot amount still outstanding in USD', { exact: true });
    await expect(amount).toHaveValue('');
    const date = page.getByLabel('Original credit-balance creation date', { exact: true });
    await expect(date).toHaveValue('2027-01-06'); await expect(date).toHaveJSProperty('readOnly', true);
    await expect(drawer(page)).toContainText('Restored funds alone do not establish a current obligation.');
    await amount.fill('50.00'); await page.getByLabel('Qualified allowable amount in USD', { exact: true }).fill('150.00');
    await qualify(page); await page.getByRole('button', { name: 'Review actual recipient reissue', exact: true }).click();
    const input = s.calls.find(c => c.path === '/sis/pell-cash/reissues/review/').input;
    expect(input.cash.lots).toEqual([{ id: id(80), created_on: '2027-01-06', outstanding_minor: 5000 }]);
    expect(input.allocations).toEqual([{ id: id(80), amount_minor: 5000 }]);
    await expect(drawer(page)).toContainText('2027-01-20');
    await page.getByRole('button', { name: 'Confirm actual recipient reissue', exact: true }).click();
    await expect(drawer(page)).toContainText('Actual recipient reissue and balanced journal recorded');
    expect(s.errors).toEqual([]);
});

async function fillProgramReturn(page, on = '2027-01-08') {
    await page.getByRole('button', { name: 'Record an actual Pell program return', exact: true }).click();
    await page.getByLabel('Actual Pell program return amount in USD', { exact: true }).fill('50.00');
    await page.getByLabel('Actual institutional cash asset used for the G5 return', { exact: true }).selectOption(id(90));
    await page.getByLabel('Private institution-wide G5 return allocation reference', { exact: true }).fill('FICTIONAL.PRIVATE.G5.ALLOCATION');
    await page.getByLabel('Actual G5 return initiation date in original institution timezone', { exact: true }).fill(on);
    await page.getByLabel('Private actual G5 transfer tracking reference', { exact: true }).fill('FICTIONAL.PRIVATE.G5.TRANSFER');
    await page.getByLabel('Private actual school and Pell award-year grant reference', { exact: true }).fill('FICTIONAL.PRIVATE.SCHOOL.PELL.2026');
    await page.getByLabel('Private actual Pell program-return requirements evidence', { exact: true }).fill('FICTIONAL.PRIVATE.G5.EVIDENCE');
    await page.getByLabel('Qualified allowable amount in USD', { exact: true }).fill('100.00');
    await page.getByLabel('Restored original cash allocated to this return in USD', { exact: true }).fill('50.00');
    await page.getByLabel('Amount of this original Pell credit to reduce in USD', { exact: true }).fill('50.00');
    await page.getByLabel('Private complete cash-position evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.G5.CASH.POSITION');
    await page.getByLabel('Private staff reason for recording this Pell program return', { exact: true }).fill('Fictional actual G5 return.');
    await qualify(page);
}
const reviewProgramReturn = page => page.getByRole('button', { name: 'Review actual Pell program return', exact: true }).click();
const confirmProgramReturn = page => page.getByRole('button', { name: 'Confirm actual Pell program return', exact: true }).click();

test('Pell program return binds genuine credits and original cash with unknown bank settlement and separate COD status', async ({ page }) => {
    const s = await fixture(page, { restored: true }); await fillProgramReturn(page);
    await expect(page.getByLabel('Actual confirmed bank settlement date', { exact: true })).toBeHidden();
    await reviewProgramReturn(page);
    const input = s.calls.find(c => c.path === '/sis/pell-cash/program-returns/review/').input;
    expect(input).toMatchObject({ payment_id: id(110), version: 3, award_version: 3, account_version: 5,
        amount_minor: 5000, on: '2027-01-08', settled_on: null, asset_id: id(90),
        allocations: [{ id: id(80), amount_minor: 5000 }], credit_allocations: [{ id: id(81), amount_minor: 5000 }] });
    expect(input.notice).toBeUndefined(); expect(input.method).toBeUndefined(); expect(input.counterpart_id).toBeUndefined();
    await expect(drawer(page)).toContainText('Bank settlement is not yet confirmed');
    await expect(drawer(page)).toContainText('2027-01-08'); await expect(drawer(page)).toContainText('2027-01-09');
    await expect(drawer(page)).toContainText('2027-01-20'); await expect(drawer(page)).toContainText('2027-02-20');
    await confirmProgramReturn(page);
    await expect(drawer(page)).toContainText('Actual Pell credit reduction and G5 return accounting recorded');
    await page.getByRole('button', { name: 'Back to current recipient payments', exact: true }).click();
    await expect(drawer(page)).toContainText('Pell program return initiated; COD reconciliation pending');
    await expect(drawer(page)).toContainText('Current net Pell credits after program returns');
    await expect(page.getByRole('button', { name: 'Record an actual recipient payment', exact: true })).toBeVisible();
    expect(s.version).toBe(3); expect(s.items).toHaveLength(1); expect(s.items[0].program_reduced_minor).toBe(5000);
    expect(s.calls.filter(c => c.path.includes('/program-returns/') && /review|confirm/.test(c.path)).every(c => Boolean(c.csrf))).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
});

test('Pell program return retries one exact operation after uncertain confirmation without another credit reduction', async ({ page }) => {
    const s = await fixture(page, { restored: true }); await fillProgramReturn(page);
    await page.getByLabel('The actual bank settlement date is independently confirmed', { exact: true }).check();
    await page.getByLabel('Actual confirmed bank settlement date', { exact: true }).fill('2027-01-09');
    await qualify(page); await reviewProgramReturn(page); s.uncertain = true; await confirmProgramReturn(page);
    await expect(page.getByRole('button', { name: 'Back to Pell award', exact: true })).toBeHidden();
    await expect(page.getByRole('button', { name: 'Edit program return and review again', exact: true })).toBeHidden();
    await page.getByRole('button', { name: 'Retry exact Pell program-return confirmation', exact: true }).click();
    await expect(drawer(page)).toContainText('Accepted Pell program-return receipt');
    const calls = s.calls.filter(c => c.path === '/sis/pell-cash/program-returns/confirm/');
    expect(calls).toHaveLength(2); expect(calls[0].input).toEqual(calls[1].input);
    expect(calls[0].input.settled_on).toBe('2027-01-09');
    expect(s.items[0].program_reduced_minor).toBe(5000); expect(s.items[0].version).toBe(4); expect(s.errors).toEqual([]);
});

test('Pell program return clears changed delayed proofs and denied private evidence with enlarged keyboard review', async ({ page }) => {
    const s = await fixture(page, { restored: true }); await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size:200% !important; }' }); await fillProgramReturn(page);
    s.delayReview = true; await reviewProgramReturn(page);
    await expect.poll(() => s.calls.some(c => c.path === '/sis/pell-cash/program-returns/review/')).toBe(true);
    await page.getByLabel('Private actual G5 transfer tracking reference', { exact: true }).fill('FICTIONAL.CHANGED.G5'); s.release();
    await expect(page.getByRole('button', { name: 'Confirm actual Pell program return', exact: true })).toHaveCount(0);
    s.delayReview = false; await qualify(page);
    const review = page.getByRole('button', { name: 'Review actual Pell program return', exact: true });
    await review.focus(); await page.keyboard.press('Enter');
    const confirm = page.getByRole('button', { name: 'Confirm actual Pell program return', exact: true }); await expect(confirm).toBeVisible();
    expect((await new AxeBuilder({ page }).include('[data-pell-cash]').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    s.deny = true; await confirm.click(); await expect(drawer(page)).not.toContainText('FICTIONAL.PRIVATE');
    await expect(drawer(page).locator('input, textarea, select')).toHaveCount(0); expect(s.errors).toEqual([]);
});

async function fillCheckVoid(page) {
    await page.getByRole('button', { name: 'Record an actual unclaimed-check cancellation', exact: true }).click();
    await page.getByLabel('Private institution-wide check cancellation allocation reference', { exact: true }).fill('FICTIONAL.PRIVATE.CHECK.VOID');
    await page.getByLabel('Actual effective check cancellation date in original institution timezone', { exact: true }).fill('2027-01-26');
    await page.getByLabel('Actual date this check was independently verified unclaimed', { exact: true }).fill('2027-01-25');
    await page.getByLabel('Actual check cancellation method', { exact: true }).selectOption('void_unpicked');
    await page.getByLabel('Private actual custody, clearing, cancellation and return-decision evidence', { exact: true }).fill('FICTIONAL.PRIVATE.CANCELLED.UNCLEARED.CHECK');
    await page.getByLabel('Qualified allowable amount in USD', { exact: true }).fill('100.00');
    await page.getByLabel('Original check allocation actually cancelled in USD', { exact: true }).fill('50.00');
    await page.getByLabel('Restored amount currently owed again from this lot in USD', { exact: true }).fill('50.00');
    await page.getByLabel('Private complete cash-position evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.VOID.POSITION');
    await page.getByLabel('Private reason for recording the actual unclaimed-check cancellation', { exact: true }).fill('Fictional actual unclaimed check cancellation.');
    await qualify(page);
}
const reviewCheckVoid = page => page.getByRole('button', { name: 'Review actual unclaimed-check cancellation', exact: true }).click();
const confirmCheckVoid = page => page.getByRole('button', { name: 'Confirm actual unclaimed-check cancellation', exact: true }).click();

test('Unclaimed check cancellation retains the original asset and complete amount then connects actual program return', async ({ page }) => {
    const s = await fixture(page, { unclaimed: true, differentTimezone: true }); await fillCheckVoid(page);
    await expect(drawer(page)).toContainText('Original payment timezone for actual dates');
    await expect(drawer(page)).toContainText('America/Los_Angeles');
    await expect(drawer(page)).toContainText('Asia/Tokyo');
    await expect(page.getByLabel('Entire original check amount in USD', { exact: true })).toHaveValue('50.00');
    await expect(page.getByLabel('Entire original check amount in USD', { exact: true })).toHaveJSProperty('readOnly', true);
    await expect(page.getByLabel('Original cash asset restored by check cancellation', { exact: true })).toBeDisabled();
    await expect(page.getByLabel('Actual earlier return deadline under applicable institutional policy', { exact: true })).toBeHidden();
    await reviewCheckVoid(page);
    const input = s.calls.find(c => c.path === '/sis/pell-cash/check-voids/review/').input;
    expect(input).toMatchObject({ payment_id: id(110), version: 1, account_version: 4, amount_minor: 5000,
        on: '2027-01-26', unclaimed_on: '2027-01-25', void_method: 'void_unpicked', policy_due_on: null, asset_id: id(90),
        allocations: [{ id: id(80), amount_minor: 5000 }], reinstated: [{ id: id(80), amount_minor: 5000 }] });
    expect(input.method).toBeUndefined(); expect(input.notice).toBeUndefined(); expect(input.settled_on).toBeUndefined();
    await expect(drawer(page)).toContainText('2027-01-26'); await expect(drawer(page)).toContainText('2027-01-29');
    await expect(drawer(page)).toContainText('2027-01-27'); await expect(drawer(page)).toContainText('2027-01-20');
    await confirmCheckVoid(page); await expect(drawer(page)).toContainText('Actual check cancellation and balanced book-cash restoration recorded');
    await page.getByRole('button', { name: 'Back to current recipient payments', exact: true }).click();
    await expect(drawer(page)).toContainText('Unclaimed check cancelled; actual program return pending');
    await expect(drawer(page)).not.toContainText('Actual bank funds restored');
    await expect(page.getByRole('button', { name: 'Record an actual recipient payment', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Record an actual recipient reissue', exact: true })).toHaveCount(0);
    expect(s.items[0].restored_minor).toBe(0); expect(s.items[0].failed_on).toBeNull();
    await fillProgramReturn(page, '2027-01-28'); await reviewProgramReturn(page);
    await expect(drawer(page)).toContainText('Actual initiation after the retained deadline; preserve the late fact');
    await confirmProgramReturn(page); await expect(drawer(page)).toContainText('Actual Pell credit reduction and G5 return accounting recorded');
    expect(s.items[0].status).toBe('program_returned_pending_cod'); expect(s.items[0].program_reduced_minor).toBe(5000);
    expect(s.calls.filter(c => c.path.includes('/check-voids/') && /review|confirm/.test(c.path)).every(c => Boolean(c.csrf))).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
});

test('Unclaimed check cancellation retries its exact operation and retains a separately confirmed earlier deadline', async ({ page }) => {
    const s = await fixture(page, { unclaimed: true }); await fillCheckVoid(page);
    await page.getByLabel('An earlier applicable return deadline is independently confirmed', { exact: true }).check();
    await page.getByLabel('Actual earlier return deadline under applicable institutional policy', { exact: true }).fill('2027-01-25');
    await qualify(page); await reviewCheckVoid(page); s.uncertain = true; await confirmCheckVoid(page);
    await expect(page.getByRole('button', { name: 'Back to Pell award', exact: true })).toBeHidden();
    await expect(page.getByRole('button', { name: 'Edit check cancellation and review again', exact: true })).toBeHidden();
    await page.getByRole('button', { name: 'Retry exact check-cancellation confirmation', exact: true }).click();
    await expect(drawer(page)).toContainText('Accepted actual check-cancellation receipt');
    const calls = s.calls.filter(c => c.path === '/sis/pell-cash/check-voids/confirm/');
    expect(calls).toHaveLength(2); expect(calls[0].input).toEqual(calls[1].input);
    expect(calls[0].input.policy_due_on).toBe('2027-01-25'); expect(s.items[0].version).toBe(2);
    expect(s.items[0].voided_minor).toBe(5000); expect(s.errors).toEqual([]);
});

test('Unclaimed check cancellation clears changed delayed proofs and denied evidence with enlarged keyboard controls', async ({ page }) => {
    const s = await fixture(page, { unclaimed: true }); await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size:200% !important; }' }); await fillCheckVoid(page);
    s.delayReview = true; await reviewCheckVoid(page);
    await expect.poll(() => s.calls.some(c => c.path === '/sis/pell-cash/check-voids/review/')).toBe(true);
    await page.getByLabel('Private reason for recording the actual unclaimed-check cancellation', { exact: true }).fill('Fictional changed cancellation reason.');
    s.release(); await expect(page.getByRole('button', { name: 'Confirm actual unclaimed-check cancellation', exact: true })).toHaveCount(0);
    s.delayReview = false; await qualify(page);
    const review = page.getByRole('button', { name: 'Review actual unclaimed-check cancellation', exact: true });
    await review.focus(); await page.keyboard.press('Enter');
    const confirm = page.getByRole('button', { name: 'Confirm actual unclaimed-check cancellation', exact: true }); await expect(confirm).toBeVisible();
    expect((await new AxeBuilder({ page }).include('[data-pell-cash]').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    s.deny = true; await confirm.click(); await expect(drawer(page)).not.toContainText('FICTIONAL.PRIVATE');
    await expect(drawer(page).locator('input, textarea, select')).toHaveCount(0); expect(s.errors).toEqual([]);
});
