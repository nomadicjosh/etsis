const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id, payment } = require('./support/payment-activity-fixture.cjs');
const root = page => page.locator('#drawer-body, #campus-dialog-body').filter({ visible: true });
const button = (page, name) => root(page).getByRole('button', { name, exact: true });
const reason = 'Fictional retained private resend evidence.';
const field = page => root(page).getByLabel('Reason for resending this receipt', { exact: true });
const gate = () => { let release; const promise = new Promise(resolve => { release = resolve; }); return { promise, release }; };
const count = (s, text) => s.calls.filter(c => c.path.includes(text)).length;
async function editor(page) {
    const s = await fixture(page, false, { phase: 'paid', receipt: true }); await button(page, 'Review receipt resend').click(); await field(page).fill(reason); return s;
}
async function review(page) { await button(page, 'Review receipt resend').click(); await expect(button(page, 'Confirm receipt resend')).toBeFocused(); }
for (const accepted of [false, true]) test(`receipt resend retains the original ${accepted ? 'accepted request through required-current-read conflict' : 'unknown request'} and protects its draft and native task`, async ({ page }) => {
    const s = await editor(page); await review(page); s.faults[accepted ? 'activity' : 'commit'] = accepted ? 409 : 503;
    await button(page, 'Confirm receipt resend').click(); const retry = button(page, accepted ? 'Retry current payment activity' : 'Retry original request'); await expect(retry).toBeEnabled();
    await expect(field(page)).toBeDisabled(); await expect(button(page, 'Refresh receipt details')).toBeDisabled(); await expect(button(page, 'Review receipt resend')).toBeDisabled(); await button(page, 'Back to record').click(); await expect(retry).toBeVisible();
    await page.keyboard.press('Escape'); await page.getByRole('button', { name: 'Close record', exact: true }).click(); await expect(retry).toBeVisible();
    await page.locator('[data-workspace="people"]').first().dispatchEvent('click'); await expect(retry).toBeVisible();
    if (accepted) {
        await page.setViewportSize({ width: 320, height: 1000 }); const size = await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize));
        await page.locator('html').evaluate(e => e.style.setProperty('font-size', '200%', 'important'));
        await expect.poll(() => retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(size * 2);
        expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
        expect(await root(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
        await retry.scrollIntoViewIfNeeded(); await page.screenshot({ path: '/tmp/etsis-receipt-recovery.png' });
    }
    s.faults = {}; await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0); await expect(root(page)).toContainText('Queued for email');
    const calls = s.calls.filter(c => c.path.endsWith('/payment-receipts/confirm/')); expect(calls).toHaveLength(accepted ? 1 : 2); if (!accepted) expect(calls[1].data).toEqual(calls[0].data); expect(s.accepted.size).toBe(1); expect(s.errors).toEqual([]);
});
test('definitely refused receipt changes keep reason and comparison through failed refresh before a fresh proof', async ({ page }) => {
    const s = await editor(page); await review(page); s.faults.commit = 409; await button(page, 'Confirm receipt resend').click(); await expect(button(page, 'Confirm receipt resend')).toBeDisabled();
    s.faults.activity = 503; await button(page, 'Refresh receipt details').click(); await expect(button(page, 'Refresh receipt details')).toBeEnabled();
    await expect(field(page)).toHaveValue(reason); await expect(button(page, 'Confirm receipt resend')).toBeDisabled(); await expect(button(page, 'Review receipt resend')).toBeDisabled();
    s.faults = {}; s.receiptVersion++; await button(page, 'Refresh receipt details').click(); await expect(field(page)).toHaveValue(reason);
    await review(page); await button(page, 'Confirm receipt resend').click(); await expect(root(page)).toContainText('Queued for email');
    const calls = s.calls.filter(c => c.path.endsWith('/payment-receipts/confirm/')); expect(calls[1].data).not.toEqual(calls[0].data); expect(s.errors).toEqual([]);
});
for (const missing of [false, true]) test(`fresh receipt read resolves a ${missing ? 'missing page item' : 'separately queued receipt'} without another resend`, async ({ page }) => {
    const s = await editor(page); await review(page); s.faults.commit = 409; await button(page, 'Confirm receipt resend').click(); await expect(button(page, 'Confirm receipt resend')).toBeDisabled();
    s.faults = {}; if (missing) s.receipt = false; else { s.receiptStatus = 'queued'; s.receiptVersion++; }
    await button(page, 'Refresh receipt details').click(); await expect(button(page, 'Refresh payment activity')).toBeVisible(); await expect(field(page)).toHaveCount(0);
    await expect(button(page, 'Confirm receipt resend')).toHaveCount(0); await expect(button(page, 'Review receipt resend')).toHaveCount(0); expect(s.accepted.size).toBe(0); expect(s.errors).toEqual([]);
});
for (const [index, alter] of [r => ({ ...r, target: { ...r.target, student_id: id(99) } }),
    r => ({ ...r, items: r.items.map(row => ({ ...row, id: id(99) })) }), r => ({ ...r, items: r.items.map(row => ({ ...row, receipts: row.receipts.map(item => ({ ...item, role: 'payer' })) })) })].entries()) {
    test(`receipt source mismatch ${index} clears the private comparison`, async ({ page }) => {
        const s = await editor(page); await review(page); s.alter = alter; await button(page, 'Confirm receipt resend').click();
        await expect(root(page)).toContainText('Private workflow details have been cleared'); await expect(field(page)).toHaveCount(0); expect(s.errors).toEqual([]);
    });
}
for (const stage of ['review', 'commit', 'activity']) test(`receipt ${stage} denial clears the private draft and unsafe diagnostics`, async ({ page }) => {
    const s = await editor(page); if (stage !== 'review') await review(page); s.faults[stage] = 403;
    await button(page, stage === 'review' ? 'Review receipt resend' : 'Confirm receipt resend').click();
    await expect(root(page)).toContainText('Private workflow details have been cleared'); await expect(field(page)).toHaveCount(0); await expect(root(page)).not.toContainText(reason);
    await expect(root(page)).not.toContainText('Fictional private provider diagnostic'); expect(s.errors).toEqual([]);
});
test('pending receipt refresh freezes confirmation and ignores an older review result', async ({ page }) => {
    const s = await editor(page), reviewGate = gate(), readGate = gate(); s.gates.review = reviewGate.promise;
    await button(page, 'Review receipt resend').click(); await expect.poll(() => count(s, '/review/')).toBe(1);
    s.gates.activity = readGate.promise; await button(page, 'Refresh receipt details').click(); await expect(field(page)).toBeDisabled();
    await root(page).locator('form').evaluate(f => f.requestSubmit()); const response = page.waitForResponse(r => r.url().endsWith('/review/')); reviewGate.release(); await response;
    await expect(button(page, 'Confirm receipt resend')).toHaveCount(0); await expect(button(page, 'Review receipt resend')).toBeDisabled(); expect(count(s, '/review/')).toBe(1);
    delete s.gates.activity; readGate.release(); await expect(field(page)).toBeEnabled(); await expect(field(page)).toHaveValue(reason); expect(s.errors).toEqual([]);
});
test('editing a receipt reason invalidates its earlier pending comparison', async ({ page }) => {
    const s = await editor(page), g = gate(); s.gates.review = g.promise; await button(page, 'Review receipt resend').click(); await expect.poll(() => count(s, '/review/')).toBe(1);
    await field(page).fill('Fictional changed private draft.'); const response = page.waitForResponse(r => r.url().endsWith('/review/')); g.release(); await response;
    await expect(button(page, 'Confirm receipt resend')).toHaveCount(0); expect(s.errors).toEqual([]);
});
test('a later activity page retains its cursor and private reason through refusal, explicit refresh and acceptance', async ({ page }) => {
    const s = await fixture(page, false, { phase: 'paid', receipt: true, next: true });
    await button(page, 'Next page').click();
    await expect(button(page, 'Review receipt resend')).toBeVisible();
    const afterPaging = s.calls.length;
    await button(page, 'Review receipt resend').click(); await field(page).fill(reason); await review(page);
    s.faults.commit = 409; await button(page, 'Confirm receipt resend').click(); await expect(button(page, 'Confirm receipt resend')).toBeDisabled();
    s.faults = {}; s.receiptVersion++; await button(page, 'Refresh receipt details').click(); await expect(field(page)).toHaveValue(reason);
    await review(page); await button(page, 'Confirm receipt resend').click(); await expect(root(page)).toContainText('Queued for email');
    const reads = s.calls.slice(afterPaging).filter(c => c.path.includes('/payment-activity/'));
    expect(reads).toHaveLength(2); expect(reads.every(c => c.query === `?after=${payment}`)).toBe(true); expect(s.errors).toEqual([]);
});
for (const stage of ['review', 'commit']) test(`late receipt ${stage} cannot restore a closed or replaced task`, async ({ page }) => {
    const s = await editor(page), g = gate(); if (stage === 'commit') await review(page); s.gates[stage] = g.promise;
    await button(page, stage === 'review' ? 'Review receipt resend' : 'Confirm receipt resend').click(); const ending = stage === 'review' ? '/review/' : '/confirm/';
    await expect.poll(() => count(s, ending)).toBeGreaterThan(0); const before = s.calls.length;
    if (stage === 'commit') await root(page).evaluate(e => e.replaceChildren()); else await page.getByRole('button', { name: 'Close record', exact: true }).click();
    const response = page.waitForResponse(r => r.url().endsWith(ending)); g.release(); await response; await page.waitForLoadState('networkidle');
    expect(s.calls.slice(before).every(c => c.path.endsWith('/notices/'))).toBe(true); await expect(page.locator('#drawer-body').getByRole('textbox')).toHaveCount(0); expect(s.errors).toEqual([]);
});
for (const owner of [false, true]) {
    for (const status of [401, 403, 404]) test(`${owner ? 'owner' : 'staff'} initial payment activity denial ${status} withholds all private amounts and controls`, async ({ page }) => {
        const s = await fixture(page, owner, { faults: { activity: status } });
        if (status === 401) await expect(page).toHaveURL(/\/login\/$/); else await expect(root(page)).toContainText('Private workflow details have been cleared');
        await expect(page.locator('#drawer-body, #campus-dialog-body')).not.toContainText('Fictional private provider diagnostic'); await expect(button(page, 'Request verification')).toHaveCount(0); expect(s.errors).toEqual([]);
    });
    test(`${owner ? 'owner' : 'staff'} unavailable activity can retry its original page without displaying diagnostics`, async ({ page }) => {
        const s = await fixture(page, owner, { faults: { activity: 503 } }); await expect(button(page, 'Refresh payment activity')).toBeEnabled();
        await expect(root(page)).not.toContainText('Fictional private provider diagnostic'); s.faults = {}; await button(page, 'Refresh payment activity').click();
        await expect(root(page)).toContainText('Maximum capture'); expect(s.errors).toEqual([]);
    });
    for (const stage of ['initial', 'refresh', 'verify']) test(`late ${owner ? 'owner' : 'staff'} activity ${stage} cannot reopen a closed private view`, async ({ page }) => {
        const g = gate(), s = await fixture(page, owner, stage === 'initial' ? { gates: { activity: g.promise } } : {});
        if (stage !== 'initial') { s.gates[stage === 'verify' ? 'verify' : 'activity'] = g.promise; await button(page, stage === 'verify' ? 'Request verification' : 'Refresh payment activity').click(); }
        await expect.poll(() => count(s, '/payment-activity/')).toBe(stage === 'initial' ? 1 : 2);
        await page.getByRole('button', { name: owner ? 'Close details' : 'Close record', exact: true }).click();
        const response = page.waitForResponse(r => r.url().includes('/payment-activity/')); g.release(); await response; await page.waitForLoadState('networkidle');
        const host = page.locator(owner ? '#campus-dialog-body' : '#drawer-body'); await expect(host).not.toContainText('Maximum capture'); await expect(host).not.toContainText('Verification is queued'); expect(s.errors).toEqual([]);
    });
    test(`${owner ? 'owner' : 'staff'} verification denial clears earlier payment details`, async ({ page }) => {
        const s = await fixture(page, owner); s.faults.verify = 403; await button(page, 'Request verification').click();
        await expect(root(page)).toContainText('Private workflow details have been cleared'); await expect(root(page)).not.toContainText('Maximum capture'); expect(s.errors).toEqual([]);
    });
}

for (const owner of [true,false]) test(`${owner ? 'owner' : 'staff'} retries and returns through exact payment activity pages`,async ({page}) => {
    const s = await fixture(page,owner,{phase:'paid',next:true});
    s.faults.activity = 503;
    await button(page,'Next page').press('Enter');
    await expect(root(page).getByRole('alert')).toContainText('last successfully loaded page');
    await expect(root(page).getByRole('heading',{name:'Payment recorded',exact:true})).toHaveCount(20);
    expect(s.calls.filter(c => c.path.includes('/payment-activity/')).at(-1).query).toBe(`?after=${payment}`);
    s.faults = {};
    await button(page,'Retry payment activity read').press('Enter');
    await expect(root(page).getByRole('heading',{name:'Payment recorded',exact:true})).toHaveCount(1);
    await expect(button(page,'Start from newest payment activity')).toBeVisible();
    await button(page,'Previous page').press('Enter');
    await expect(root(page).getByRole('heading',{name:'Payment recorded',exact:true})).toHaveCount(20);
    expect(s.calls.filter(c => c.path.includes('/payment-activity/')).map(c => c.query)).toEqual(['',`?after=${payment}`,`?after=${payment}`,'']);
    expect(s.errors).toEqual([]);
});

test('wrong payment activity scope clears private amounts during refresh',async ({page}) => {
    const s = await fixture(page,true);
    s.alter = result => ({...result,target:{...result.target,id:id(999)}});
    await button(page,'Refresh payment activity').press('Enter');
    await expect(root(page)).toContainText('Private workflow details have been cleared');
    await expect(root(page)).not.toContainText('Maximum capture');
    await expect(button(page,'Request verification')).toHaveCount(0);
});

test('returning from a receipt review restores its action on the accepted continuation page',async ({page}) => {
    const s = await fixture(page,false,{phase:'paid',receipt:true,next:true});
    await button(page,'Next page').press('Enter');
    await button(page,'Review receipt resend').press('Enter');
    await button(page,'Back to record').press('Enter');
    await expect(button(page,'Review receipt resend')).toBeFocused();
    expect(s.calls.filter(c => c.path.includes('/payment-activity/')).map(c => c.query)).toEqual(['',`?after=${payment}`,`?after=${payment}`]);
});

test('a confirmed resend never presents a pre-confirmation delivery revision',async ({page}) => {
    const s = await editor(page);
    const previous = s.receiptVersion;
    await review(page);
    s.alter = packet => ({...packet,items:packet.items.map(row => ({...row,
        receipts:row.receipts.map(receipt => ({...receipt,version:previous,status:'uncertain'})),
    }))});
    await button(page,'Confirm receipt resend').click();
    const retry = button(page,'Retry current payment activity');
    await expect(retry).toBeEnabled();
    await expect(field(page)).toBeDisabled();
    await expect(root(page)).not.toContainText('Queued for email');
    delete s.alter;
    await retry.press('Enter');
    await expect(root(page)).toContainText('Queued for email');
    expect(count(s,'/payment-receipts/confirm/')).toBe(1);
    expect(s.errors).toEqual([]);
});

test('a different attempt in the confirmation reply requires verification of the original resend', async ({ page }) => {
    const s = await editor(page);
    await review(page);
    s.wrongConfirmation = true;
    const reads = s.calls.filter(call => call.path.includes('/payment-activity/')).length;
    await button(page, 'Confirm receipt resend').click();
    await expect(button(page, 'Check receipt resend status')).toBeEnabled();
    await expect(field(page)).toBeDisabled();
    expect(s.calls.filter(call => call.path.includes('/payment-activity/'))).toHaveLength(reads);
    await button(page, 'Check receipt resend status').press('Enter');
    await expect(root(page)).toContainText('Queued for email');
    expect(count(s, '/payment-receipts/confirm/')).toBe(1);
    expect(s.errors).toEqual([]);
});

test('an accepted resend can retry the current page when its receipt is temporarily absent', async ({ page }) => {
    const s = await editor(page);
    await review(page);
    s.alter = result => ({ ...result, items: result.items.map(row => ({ ...row, receipts: [] })) });
    await button(page, 'Confirm receipt resend').click();
    const retry = button(page, 'Retry current payment activity');
    await expect(retry).toBeEnabled();
    delete s.alter;
    await retry.press('Enter');
    await expect(root(page)).toContainText('Queued for email');
    expect(count(s, '/payment-receipts/confirm/')).toBe(1);
    expect(s.errors).toEqual([]);
});

test('a resend status check verifies one attempt before retrying only the activity read', async ({ page }) => {
    const s = await editor(page);
    await review(page);
    s.faults.commit = 503;
    await button(page, 'Confirm receipt resend').click();
    const check = button(page, 'Check receipt resend status');
    await check.press('Enter');
    await expect(root(page)).toContainText('Could not verify this resend.');
    const proof = s.calls.find(c => c.path.endsWith('/confirm/')).data;
    s.accepted.add(proof.review_token);
    s.receiptVersion++;
    s.receiptStatus = 'queued';
    s.wrongAttempt = true;
    await check.press('Enter');
    await expect(root(page)).toContainText('Could not verify this resend.');
    await expect(field(page)).toBeDisabled();
    s.wrongAttempt = false;
    s.faults.activity = 503;
    await check.press('Enter');
    const retry = button(page, 'Retry current payment activity');
    await expect(retry).toBeVisible();
    await expect(check).toBeHidden();
    s.faults = {};
    await retry.press('Enter');
    await expect(root(page)).toContainText('Queued for email');
    expect(s.calls.filter(c => c.path.endsWith('/status/')).map(c => c.data)).toEqual([proof, proof, proof]);
    expect(count(s, '/confirm/')).toBe(1);
    expect(s.errors).toEqual([]);
});

test('loss of resend status access clears the payment and private reason', async ({ page }) => {
    const s = await editor(page);
    await review(page);
    s.faults = { commit: 503, status: 403 };
    await button(page, 'Confirm receipt resend').click();
    await button(page, 'Check receipt resend status').click();
    await expect(root(page)).toContainText('Private workflow details have been cleared');
    await expect(root(page)).not.toContainText(reason);
    await expect(field(page)).toHaveCount(0);
    await expect(button(page, 'Back to record')).toHaveCount(0);
    expect(s.accepted.size).toBe(0);
});
