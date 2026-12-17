const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture } = require('./support/admission-offer-fixture.cjs');
const region = page => page.getByRole('region', { name: 'Admission offer', exact: true });
const button = (page, name) => region(page).getByRole('button', { name, exact: true });
const toggle = page => page.getByRole('button', { name: 'Admission offer', exact: true });
const actions = [[false, 'accept', 'Accept offer'], [false, 'decline', 'Decline offer'], [true, 'issue', 'Issue offer'],
    [true, 'accept', 'Record acceptance'], [true, 'decline', 'Record decline'], [true, 'cancel', 'Cancel offer']];
async function open(page) { await toggle(page).click(); await expect(button(page, 'Refresh admission offer')).toBeVisible(); }
async function draft(page, action, label, staff) {
    await open(page); await button(page, label).click();
    if (action === 'issue') {
        await region(page).getByLabel('Letter title', { exact: true }).fill('Fictional retained letter title');
        await region(page).getByLabel('Offer letter', { exact: true }).fill('Fictional retained private letter.');
        await region(page).getByLabel('Response deadline', { exact: true }).fill('2027-01-01');
    }
    if (staff) await region(page).getByLabel(['accept', 'decline'].includes(action) ? 'Documented response and reason' : 'Reason', { exact: true }).fill('Fictional retained confidential reason.');
}
async function review(page) { await button(page, 'Review').click(); await expect(button(page, 'Confirm')).toBeEnabled(); }
async function calls(page, stage) { return page.evaluate(stage => window.offerState.calls.filter(c => c.stage === stage), stage); }
for (const [staff, action, label] of actions) for (const failure of ['lost reply', 'current conflict']) test(`${staff ? 'staff' : 'owner'} ${action} preserves its proof through ${failure}`, async ({ page }) => {
    const s = await fixture(page, action, staff); await draft(page, action, label, staff); await review(page);
    await page.evaluate(failure => { if (failure === 'lost reply') window.offerState.lost = true; else window.offerState.faults.current = 409; }, failure);
    await button(page, 'Confirm').click(); const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled();
    await expect(button(page, 'Revise')).toBeDisabled(); await expect(toggle(page)).toBeDisabled(); await expect(button(page, 'Refresh admission offer')).toBeDisabled();
    await expect(region(page)).not.toContainText('Review ready. Confirm to save.');
    const url = page.url(); await page.getByRole('link', { name: 'Another workflow', exact: true }).dispatchEvent('click'); expect(page.url()).toBe(url);
    expect(await page.evaluate(() => { const event = new Event('beforeunload', { cancelable: true }); dispatchEvent(event); return event.defaultPrevented; })).toBe(true);
    if (staff) { await page.keyboard.press('Escape'); await expect(page.locator('#record-drawer')).toBeVisible(); }
    await page.evaluate(() => { window.offerState.faults = {}; }); await retry.press('Enter'); await expect(retry).toHaveCount(0);
    const writes = await calls(page, 'commit'); expect(writes).toHaveLength(2); expect(writes[1].data).toEqual(writes[0].data); expect(await calls(page, 'review')).toHaveLength(1);
    expect(await page.evaluate(() => window.offerState.accepted.length)).toBe(1); expect(s.errors).toEqual([]);
});
test('a refused staff replacement retains its whole draft through failed refresh before a fresh review', async ({ page }) => {
    const s = await fixture(page, 'issue', true); await draft(page, 'issue', 'Issue offer', true); await review(page);
    await page.evaluate(() => { window.offerState.faults.commit = 409; }); await button(page, 'Confirm').click(); await expect(button(page, 'Confirm')).toBeDisabled();
    await page.evaluate(() => { window.offerState.faults.current = 503; }); await button(page, 'Revise').click();
    await expect(region(page)).toContainText('Your draft is retained'); await expect(button(page, 'Confirm')).toBeDisabled();
    await expect(region(page).getByLabel('Offer letter', { exact: true })).toHaveValue('Fictional retained private letter.');
    await page.evaluate(() => { window.offerState.faults = {}; }); await button(page, 'Revise').click();
    await expect(region(page).getByLabel('Letter title', { exact: true })).toHaveValue('Fictional retained letter title');
    await expect(region(page).getByLabel('Response deadline', { exact: true })).toHaveValue('2027-01-01');
    await expect(region(page).getByLabel('Reason', { exact: true })).toHaveValue('Fictional retained confidential reason.');
    await review(page); await button(page, 'Confirm').click(); const writes = await calls(page, 'commit'); expect(writes).toHaveLength(2);
    expect(writes[1].data.review_token).not.toBe(writes[0].data.review_token);
    const reviews = await calls(page, 'review'); expect(reviews).toHaveLength(2); expect(reviews[1].data).toEqual(reviews[0].data); expect(s.errors).toEqual([]);
});
for (const status of ['accepted', 'declined', 'cancelled']) test(`explicit refusal refresh resolves a now ${status} offer without restoring an obsolete response`, async ({ page }) => {
    const s = await fixture(page); await draft(page, 'accept', 'Accept offer', false); await review(page);
    await page.evaluate(status => { window.offerState.faults.commit = 409; window.offerState.data.offer.status = status; window.offerState.data.response_open = false; }, status);
    await button(page, 'Confirm').click(); await button(page, 'Revise').click(); await expect(region(page)).toContainText(`Offer ${status}`);
    await expect(region(page)).toContainText('This action is no longer available'); await expect(button(page, 'Confirm')).toHaveCount(0); expect(await calls(page, 'commit')).toHaveLength(1); expect(s.errors).toEqual([]);
});
for (const stage of ['initial', 'review', 'commit', 'current']) for (const code of [401, 403, 404]) test(`${stage} denial ${code} clears the private letter and draft`, async ({ page }) => {
    const s = await fixture(page, 'issue', true);
    if (stage === 'initial') { await page.evaluate(code => { window.offerState.faults.current = code; }, code); await toggle(page).click(); }
    else {
        await draft(page, 'issue', 'Issue offer', true);
        if (stage === 'review') { await page.evaluate(code => { window.offerState.faults.review = code; }, code); await button(page, 'Review').click(); }
        else { await review(page); await page.evaluate(({ stage, code }) => { window.offerState.faults[stage] = code; }, { stage, code }); await button(page, 'Confirm').click(); }
    }
    await expect(region(page)).toContainText('Private workflow details have been cleared'); await expect(region(page).getByRole('textbox')).toHaveCount(0);
    await expect(region(page)).not.toContainText('Fictional retained'); await expect(region(page)).not.toContainText('upstream'); expect(s.errors).toEqual([]);
});
test('original response recovery displays a newer letter without repeating the earlier decision over it', async ({ page }) => {
    const s = await fixture(page); await draft(page, 'accept', 'Accept offer', false); await review(page);
    await page.evaluate(() => { window.offerState.lost = true; }); await button(page, 'Confirm').click(); const retry = button(page, 'Retry original request');
    await expect(retry).toBeEnabled(); await page.evaluate(() => {
        window.offerState.data.offer = { ...window.offerState.data.offer, id: '4'.repeat(26), title: 'Fictional newer replacement', status: 'pending' };
        window.offerState.data.response_open = true;
    });
    await retry.press('Enter'); await expect(retry).toHaveCount(0); await expect(region(page)).toContainText('Fictional newer replacement');
    await expect(region(page)).toContainText('Offer pending'); expect(await page.evaluate(() => window.offerState.data.offer.id)).toBe('4'.repeat(26));
    expect(await page.evaluate(() => window.offerState.accepted.length)).toBe(1); expect(s.errors).toEqual([]);
});
for (const staff of [false, true]) for (const stage of ['review', 'commit', 'current']) test(`${staff ? 'staff' : 'owner'} late ${stage} cannot restore a replaced offer or start another read`, async ({ page }) => {
    const s = await fixture(page, staff ? 'issue' : 'accept', staff); await draft(page, staff ? 'issue' : 'accept', staff ? 'Issue offer' : 'Accept offer', staff);
    if (stage !== 'review') await review(page); await page.evaluate(stage => window.offerState.pause(stage), stage);
    await button(page, stage === 'review' ? 'Review' : 'Confirm').click(); await expect.poll(() => calls(page, stage).then(items => items.length)).toBeGreaterThan(stage === 'current' ? 1 : 0);
    const before = (await calls(page, 'current')).length; await page.locator('#offer').evaluate(element => element.replaceChildren());
    await page.evaluate(stage => window.offerState.release[stage](), stage); await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    expect(await calls(page, 'current')).toHaveLength(before); await expect(page.locator('#offer')).toBeEmpty(); expect(s.errors).toEqual([]);
});
test('pending refresh pauses an older confirmation until current sources and the draft return', async ({ page }) => {
    const s = await fixture(page, 'issue', true); await draft(page, 'issue', 'Issue offer', true); await review(page);
    await page.evaluate(() => window.offerState.pause('current')); await button(page, 'Revise').click();
    await expect(button(page, 'Confirm')).toBeDisabled(); await expect(toggle(page)).toBeDisabled();
    await page.evaluate(() => window.offerState.release.current()); await expect(button(page, 'Review')).toBeEnabled(); await expect(button(page, 'Confirm')).toHaveCount(0); expect(s.errors).toEqual([]);
});
test('a replaced comparison cannot submit its detached original confirmation', async ({ page }) => {
    const s = await fixture(page, 'issue', true); await draft(page, 'issue', 'Issue offer', true); await review(page);
    const old = await button(page, 'Confirm').elementHandle(); await button(page, 'Revise').click();
    await expect(button(page, 'Review')).toBeEnabled(); await old.evaluate(control => control.click());
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    expect(await calls(page, 'commit')).toEqual([]); expect(s.errors).toEqual([]);
});
test('refreshing an editable staff draft freezes its fields and restores the captured letter', async ({ page }) => {
    const s = await fixture(page, 'issue', true); await draft(page, 'issue', 'Issue offer', true);
    await page.evaluate(() => window.offerState.pause('current')); await button(page, 'Refresh admission offer').click();
    await expect(region(page).getByLabel('Letter title', { exact: true })).toBeDisabled();
    await expect(region(page).getByLabel('Offer letter', { exact: true })).toBeDisabled();
    await expect(region(page).getByLabel('Reason', { exact: true })).toBeDisabled();
    await page.evaluate(() => window.offerState.release.current()); await expect(button(page, 'Review')).toBeEnabled();
    await expect(region(page).getByLabel('Letter title', { exact: true })).toHaveValue('Fictional retained letter title');
    await expect(region(page).getByLabel('Reason', { exact: true })).toHaveValue('Fictional retained confidential reason.'); expect(s.errors).toEqual([]);
});
test('offer refresh respects an unfinished policy editor before replacing its private contents', async ({ page }) => {
    const s = await fixture(page, 'issue', true); await open(page);
    await page.evaluate(() => { window.createAdmissionPolicy = () => ({ mount: container => {
        container.textContent = 'Fictional unfinished institutional policy'; return { beforeLeave: () => false };
    } }); });
    await button(page, 'Admissions policy').click(); const before = (await calls(page, 'current')).length;
    await button(page, 'Refresh admission offer').click(); await expect(region(page)).toContainText('Fictional unfinished institutional policy');
    expect(await calls(page, 'current')).toHaveLength(before); expect(s.errors).toEqual([]);
});
test('a failed independent offer refresh retires the earlier letter and offers a read-only retry', async ({ page }) => {
    const s = await fixture(page);
    await open(page);
    await page.evaluate(() => {
        window.offerState.faults.current = 503;
        return window.offerEditor.refresh();
    });
    await expect(region(page).getByRole('alert')).toBeFocused();
    await expect(region(page)).not.toContainText('Fictional original letter');
    await expect(button(page, 'Accept offer')).toHaveCount(0);
    await page.evaluate(() => {
        delete window.offerState.faults.current;
        window.offerState.data.offer.title = 'Fictional current replacement letter';
    });
    await button(page, 'Retry admission offer read').press('Enter');
    await expect(region(page)).toContainText('Fictional current replacement letter');
    await expect(button(page, 'Accept offer')).toBeVisible();
    expect(await calls(page, 'review')).toEqual([]);
    expect(await calls(page, 'commit')).toEqual([]);
    expect(s.errors).toEqual([]);
});
test('uncertain owner response has keyboard recovery and 320-pixel reflow at twice the text size', async ({ page }) => {
    const s = await fixture(page); await draft(page, 'accept', 'Accept offer', false); await review(page);
    await page.evaluate(() => { window.offerState.faults.current = 409; }); await button(page, 'Confirm').click(); const retry = button(page, 'Retry original request');
    await expect(retry).toBeEnabled(); const size = await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize));
    await page.setViewportSize({ width: 320, height: 1000 }); await page.locator('html').evaluate(e => e.style.setProperty('font-size', '200%', 'important'));
    expect(await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(size * 2);
    expect((await new AxeBuilder({ page }).include('main').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true); await retry.scrollIntoViewIfNeeded();
    await page.screenshot({ path: '/tmp/etsis-admission-offer-recovery.png' }); await page.evaluate(() => { window.offerState.faults = {}; }); await retry.press('Enter');
    await expect(retry).toHaveCount(0); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
});

for (const [field, value] of [['application_id', 'different-application'], ['channel', 'staff']]) {
    test(`offer refresh clears the letter and editor on a mismatched ${field}`, async ({ page }) => {
        const s = await fixture(page);
        await draft(page, 'accept', 'Accept offer', false);
        await page.evaluate(([key, different]) => { window.offerState.data[key] = different; }, [field, value]);
        await button(page, 'Refresh admission offer').click();
        await expect(region(page)).toContainText('Private workflow details have been cleared');
        await expect(region(page)).not.toContainText('Fictional private offer wording.');
        await expect(button(page, 'Review')).toHaveCount(0);
        await expect(button(page, 'Accept offer')).toHaveCount(0);
        expect(s.errors).toEqual([]);
    });
}

for (const [staff, action, label] of actions) {
    test(`${staff ? 'staff' : 'owner'} checks a saved ${action} without resubmitting`, async ({ page }) => {
        const s = await fixture(page, action, staff);
        await draft(page, action, label, staff); await review(page);
        await page.evaluate(() => { window.offerState.lost = true; window.offerState.faults.current = 404; });
        await button(page, 'Confirm').click();
        const check = button(page, 'Check saved offer confirmation');
        await check.press('Enter');
        await expect(region(page)).toContainText('The offer confirmation could not be verified');
        await expect(button(page, 'Revise')).toBeDisabled();
        await page.evaluate(() => { window.offerState.faults = {}; });
        await check.press('Enter');
        await expect(button(page, 'Retry original request')).toHaveCount(0);
        await expect(region(page)).toContainText('Offer ' + ({ accept: 'accepted', decline: 'declined',
            cancel: 'cancelled', issue: 'pending' })[action]);
        expect(await calls(page, 'commit')).toHaveLength(1);
        expect(s.errors).toEqual([]);
    });
}
for (const key of ['channel', 'application_id', 'operation_id', 'offer_id']) {
    test(`a wrong ${key} clears an offer receipt and letter`, async ({ page }) => {
        const s = await fixture(page);
        await draft(page, 'accept', 'Accept offer', false); await review(page);
        await page.evaluate(key => { window.offerState.lost = true; window.offerState.receiptOverride = { [key]: '5'.repeat(26) }; }, key);
        await button(page, 'Confirm').click();
        await button(page, 'Check saved offer confirmation').press('Enter');
        await expect(region(page)).toContainText('Private workflow details have been cleared');
        await expect(region(page)).not.toContainText('Fictional private offer wording');
        expect(await calls(page, 'commit')).toHaveLength(1);
        expect(s.errors).toEqual([]);
    });
}

test('a saved offer finder verifies current application scope and allows a later cancellation', async ({ page }) => {
    const s = await fixture(page);
    await draft(page, 'accept', 'Accept offer', false);
    await review(page);
    await button(page, 'Confirm').click();
    await region(page).getByText('Find a saved offer confirmation', { exact: true }).click();
    const operation = await page.evaluate(() => {
        window.offerState.data.offer.status = 'cancelled';
        return Object.values(window.offerState.reviews)[0].operation_id;
    });
    await region(page).getByLabel('Offer confirmation reference').fill(operation);
    await button(page, 'Check saved offer confirmation').press('Enter');
    await expect(region(page).getByRole('heading', { name: 'Current application offer', exact: true })
        .locator('xpath=following-sibling::p[1]')).toContainText('cancelled');
    await page.evaluate(() => {
        window.offerState.receiptOverride = {
            current: { application_id: 'another-application', offer_id: '4'.repeat(26), status: 'accepted' },
        };
    });
    await button(page, 'Check saved offer confirmation').press('Enter');
    await expect(region(page)).toContainText('Private workflow details have been cleared');
    await expect(region(page)).not.toContainText('Fictional private offer wording');
    expect(await calls(page, 'commit')).toHaveLength(1);
    expect(s.errors).toEqual([]);
});

for (const [staff, action, label] of actions.filter(([, action]) => action !== 'issue')) {
    test(`${label} cannot carry a response or reason onto a replacement letter`, async ({ page }) => {
        const s = await fixture(page, action, staff);
        await draft(page, action, label, staff);
        await review(page);
        await page.evaluate(() => {
            Object.assign(window.offerState.data.offer, { id: '4'.repeat(26), title: 'Replacement letter' });
        });
        await button(page, 'Revise').press('Enter');
        await expect(region(page)).toContainText('Read the current letter before choosing a new action.');
        await expect(region(page)).toContainText('Replacement letter');
        await expect(button(page, 'Confirm')).toHaveCount(0);
        await expect(button(page, 'Review')).toHaveCount(0);
        await expect(region(page).getByRole('textbox')).toHaveCount(0);
        await button(page, label).press('Enter');
        if (staff) await expect(region(page).getByRole('textbox')).toHaveValue('');
        expect(await calls(page, 'commit')).toHaveLength(0);
        expect(s.errors).toEqual([]);
    });
}
