const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture } = require('./support/enrollment-load-fixture.cjs');
async function terms(page, records = false) {
    await page.getByRole('button', { name: records ? 'Recorded determinations' : 'Review enrollment load', exact: true }).click();
}
async function review(page) { await terms(page); await page.getByRole('button', { name: /^26\/FA ·/ }).click(); }
async function record(page) {
    await review(page); await page.getByLabel('Reason for recording load', { exact: true }).fill('Fictional retained reason and evidence.');
    await page.getByRole('button', { name: 'Review load determination', exact: true }).click();
}
for (const [stage, retry] of [['terms', 'Retry enrollment-load terms'], ['review', 'Retry current enrollment load'], ['determinations', 'Retry recorded determinations']]) {
    test(`${stage} failure retries the exact read and keeps its private parent usable`, async ({ page }) => {
        const f = await fixture(page);
        await page.evaluate(stage => { loadState.faults[stage] = 503; }, stage);
        await terms(page, stage === 'determinations');
        if (stage !== 'terms') await page.getByRole('button', { name: /^26\/FA ·/ }).click();
        await expect(page.getByRole('button', { name: retry, exact: true })).toBeEnabled();
        expect(await page.locator('#load-host').innerText()).not.toContain('private upstream');
        await page.getByRole('button', { name: retry, exact: true }).press('Enter');
        await expect(page.getByRole('button', { name: retry, exact: true })).toHaveCount(0);
        const calls = await page.evaluate(stage => loadState.calls.filter(call => call.stage === stage), stage);
        expect(calls).toHaveLength(2); expect(calls[1]).toEqual(calls[0]); expect(f.errors).toEqual([]);
    });
    test(`${stage} denial clears the parent and cannot be restored by an earlier accepted read`, async ({ page }) => {
        const f = await fixture(page);
        await page.evaluate(stage => { loadState.pause(stage); }, stage);
        await terms(page, stage === 'determinations');
        if (stage !== 'terms') await page.getByRole('button', { name: /^26\/FA ·/ }).click();
        await expect.poll(() => page.evaluate(stage => loadState.calls.filter(call => call.stage === stage).length, stage)).toBe(1);
        await page.getByRole('button', { name: 'Back to load options', exact: true }).click();
        await page.evaluate(stage => { delete loadState.gates[stage]; loadState.faults[stage] = 403; }, stage);
        await terms(page, stage === 'determinations');
        if (stage !== 'terms') await page.getByRole('button', { name: /^26\/FA ·/ }).click();
        await expect(page.locator('#load-host')).toHaveText('Fictional parent private details cleared.');
        await page.evaluate(stage => { loadState.release[stage](); }, stage);
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        await expect(page.locator('#load-host')).toHaveText('Fictional parent private details cleared.'); expect(f.errors).toEqual([]);
    });
}

test('term queries, entered search and page survive retry, review and both term-picker returns', async ({ page }) => {
    const f = await fixture(page); await terms(page);
    await page.getByLabel('Find a term', { exact: true }).fill('  27%_  '); await page.getByLabel('Find a term', { exact: true }).press('Enter');
    await page.getByRole('button', { name: 'More terms', exact: true }).click();
    await expect(page.getByRole('button', { name: /^27\/SP ·/ })).toBeVisible();
    await page.getByRole('button', { name: /^27\/SP ·/ }).click();
    await page.getByRole('button', { name: 'Change term', exact: true }).click();
    await expect(page.getByLabel('Find a term', { exact: true })).toHaveValue('  27%_  ');
    await expect(page.getByRole('button', { name: 'Previous terms', exact: true })).toBeEnabled();
    const calls = await page.evaluate(() => loadState.calls.filter(call => call.stage === 'terms'));
    expect(calls.at(-1).body).toEqual(calls.at(-2).body); expect(calls.at(-1).body.search).toBe('27%_');
    await page.getByRole('button', { name: 'Back to load options', exact: true }).click(); await terms(page, true);
    await expect(page.getByLabel('Find a term', { exact: true })).toHaveValue(''); expect(f.errors).toEqual([]);
});

test('history refresh retries the selected older page and returns to its current review with the registrar draft intact', async ({ page }) => {
    const f = await fixture(page, { staff: true }); await review(page);
    await page.getByLabel('Reason for recording load', { exact: true }).fill('Fictional retained reason.');
    await page.getByRole('button', { name: 'Choose a published policy', exact: true }).click();
    await page.getByRole('button', { name: 'Use publication 1', exact: true }).click();
    await page.getByRole('button', { name: 'Recorded determinations for this term', exact: true }).click();
    await page.getByRole('button', { name: 'Older determinations', exact: true }).click();
    await page.evaluate(() => { loadState.faults.determinations = 503; });
    await page.getByRole('button', { name: 'Refresh recorded determinations', exact: true }).click();
    await page.getByRole('button', { name: 'Retry recorded determinations', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Newer determinations', exact: true })).toBeEnabled();
    const calls = await page.evaluate(() => loadState.calls.filter(call => call.stage === 'determinations'));
    expect(calls.slice(-3).every(call => JSON.stringify(call.body) === JSON.stringify(calls.at(-1).body))).toBe(true);
    await page.getByRole('button', { name: 'Back to current load review', exact: true }).click();
    await expect(page.getByLabel('Reason for recording load', { exact: true })).toHaveValue('Fictional retained reason.');
    await expect(page.getByRole('status').filter({ hasText: 'Explicitly selected publication' })).toBeVisible(); expect(f.errors).toEqual([]);
});
for (const key of ['historyTerm', 'historyAfter']) {
    test(`recorded load clears a mismatched history ${key === 'historyTerm' ? 'term' : 'cursor'}`, async ({ page }) => {
        const f = await fixture(page, { staff: true });
        await review(page);
        await page.getByRole('button', { name: 'Recorded determinations for this term', exact: true }).click();
        await page.evaluate(key => { loadState.damage = { stage: 'determinations', key }; }, key);
        await page.getByRole('button', { name: 'Older determinations', exact: true }).click();
        await expect(page.locator('#load-host')).toHaveText('Fictional parent private details cleared.');
        await expect(page.getByRole('region', { name: 'Enrollment load', exact: true })).toHaveCount(0);
        expect(f.errors).toEqual([]);
    });
}

for (const status of ['not_registered', 'ready', 'needs_review', 'limited']) test(`${status} keeps zero-credit and unavailable totals distinct`, async ({ page }) => {
    const f = await fixture(page); await page.evaluate(status => { loadState.status = status; loadState.credits = 0; }, status); await review(page);
    const root = page.getByRole('region', { name: 'Enrollment load', exact: true });
    if (status === 'not_registered') { await expect(root).toContainText('No active registrations'); await expect(root).not.toContainText('0 registered credits'); }
    else if (status === 'ready') await expect(root).toContainText('0 registered credits');
    else await expect(root).not.toContainText('registered credits ·');
    await expect(page.getByRole('button', { name: 'Review load determination', exact: true })).toHaveCount(0); expect(f.errors).toEqual([]);
});
test('a past-term load shows the current institutional review date and links to retained observations', async ({ page }) => {
    await fixture(page, { staff: true });
    await page.evaluate(() => { loadState.pastTerm = true; });
    await review(page);
    const root = page.getByRole('region', { name: 'Enrollment load', exact: true });
    await expect(root).toContainText('Registrations checked on 2027-01-01.');
    await expect(root).toContainText('This term has ended.');
    await expect(root.getByRole('button', { name: 'Review load determination', exact: true })).toHaveCount(0);
    await root.getByRole('button', { name: 'Recorded determinations for this term', exact: true }).click();
    await expect(root).toContainText('2026-08-10');
    expect(await page.evaluate(() => loadState.accepted)).toBe(0);
});
for (const key of ['wrongStudent', 'wrongPursuit', 'wrongSearch', 'wrongMode', 'wrongLast', 'historyAfter']) {
    test(`recorded term page rejects ${key} before showing choices`, async ({ page }) => {
        const f = await fixture(page);
        await page.evaluate(key => { loadState.damage = { stage: 'terms', key }; }, key);
        await terms(page, true);
        await expect(page.locator('#load-host')).toHaveText('Fictional parent private details cleared.');
        expect(f.errors).toEqual([]);
    });
}

for (const [stage, key] of [['policy-choices', 'wrongStudent'], ['policy-choices', 'wrongPursuit'],
    ['policy-choices', 'wrongCursor'], ['review', 'wrongDates'], ['review', 'total'], ['review', 'wrongTerm'], ['review', 'wrongPursuit'],
    ['review', 'wrongTiming'], ['review', 'wrongBand'], ['review', 'wrongMinimum'], ['review', 'wrongLabel'],
    ['review', 'wrongCount'], ['review', 'missingBands'], ['review', 'classifiedUnknown'], ['determinations', 'policy'], ['determinations', 'historyCode'], ['determinations', 'historyMinimum'],
    ['policy-choices', 'scope'], ['record-confirm', 'receipt']]) {
    test(`invalid ${stage} ${key} clears private evidence without a follow-up decision`, async ({ page }) => {
        const f = await fixture(page, { staff: true });
        await page.evaluate(({ stage, key }) => { loadState.damage = { stage, key }; if (key === 'classifiedUnknown') loadState.status = 'needs_review'; }, { stage, key });
        if (stage === 'record-confirm') { await record(page); await page.getByRole('button', { name: 'Confirm load determination', exact: true }).click(); }
        else {
            await review(page);
            if (stage === 'determinations') await page.getByRole('button', { name: 'Recorded determinations for this term', exact: true }).click();
            if (stage === 'policy-choices') await page.getByRole('button', { name: 'Choose a published policy', exact: true }).click();
        }
        await expect(page.locator('#load-host')).toHaveText('Fictional parent private details cleared.');
        expect(await page.evaluate(() => loadState.accepted)).toBe(stage === 'record-confirm' ? 1 : 0); expect(f.errors).toEqual([]);
    });
}

for (const key of ['recordTotal', 'recordCount', 'recordDate', 'recordClassification', 'recordCode', 'recordMinimum', 'recordPolicy']) {
    test(`a mismatched ${key} clears a proposed load determination before confirmation`, async ({ page }) => {
        const f = await fixture(page, { staff: true });
        await review(page);
        if (key === 'recordPolicy') {
            await page.getByRole('button', { name: 'Choose a published policy', exact: true }).click();
            await page.getByRole('button', { name: 'Use publication 1', exact: true }).click();
        }
        await page.getByLabel('Reason for recording load', { exact: true }).fill('Fictional private reviewed reason.');
        await page.evaluate(key => { loadState.damage = { stage: 'record-review', key }; }, key);
        await page.getByRole('button', { name: 'Review load determination', exact: true }).click();
        await expect(page.locator('#load-host')).toHaveText('Fictional parent private details cleared.');
        await expect(page.getByRole('button', { name: 'Confirm load determination', exact: true })).toHaveCount(0);
        expect(await page.evaluate(() => loadState.calls.some(call => call.stage === 'record-confirm'))).toBe(false);
        expect(f.errors).toEqual([]);
    });
}

test('failed determination comparison and policy pages preserve the reason, selection and exact cursor', async ({ page }) => {
    const f = await fixture(page, { staff: true }); await review(page);
    await page.getByLabel('Reason for recording load', { exact: true }).fill('Fictional private retained reason.');
    await page.getByRole('button', { name: 'Choose a published policy', exact: true }).click();
    await page.evaluate(() => { loadState.faults['policy-choices'] = 503; });
    await page.getByRole('button', { name: 'More publications', exact: true }).click();
    await page.getByRole('button', { name: 'Retry publication list', exact: true }).click();
    await page.getByRole('button', { name: 'Back to determination', exact: true }).click();
    await page.getByRole('button', { name: 'Choose a published policy', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Previous publications', exact: true })).toBeVisible();
    const calls = await page.evaluate(() => loadState.calls.filter(call => call.stage === 'policy-choices'));
    expect(calls.slice(-3).every(call => call.body.cursor === 'opaque+retained/load==')).toBe(true);
    await page.getByRole('button', { name: 'Use publication 1', exact: true }).click();
    await page.evaluate(() => { loadState.faults['record-review'] = 503; });
    await page.getByRole('button', { name: 'Review load determination', exact: true }).click();
    await expect(page.getByLabel('Reason for recording load', { exact: true })).toHaveValue('Fictional private retained reason.');
    await page.getByRole('button', { name: 'Review load determination', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm load determination', exact: true })).toBeEnabled();
    const proposals = await page.evaluate(() => loadState.calls.filter(call => call.stage === 'record-review'));
    expect(proposals[1]).toEqual(proposals[0]); expect(f.errors).toEqual([]);
});

for (const stage of ['terms', 'determinations', 'policy-choices']) test(`${stage} stops after fifty manual pages`, async ({ page }) => {
    const f = await fixture(page, { staff: true }); await page.evaluate(stage => { loadState.many = stage; }, stage);
    if (stage === 'policy-choices') { await review(page); await page.getByRole('button', { name: 'Choose a published policy', exact: true }).click(); }
    else { await terms(page, stage === 'determinations'); if (stage === 'determinations') await page.getByRole('button', { name: /^26\/FA ·/ }).click(); }
    const more = { terms: 'More terms', determinations: 'Older determinations', 'policy-choices': 'More publications' }[stage];
    for (let index = 0; index < 49; index++) {
        await page.getByRole('button', { name: more, exact: true }).click();
        await expect.poll(() => page.evaluate(stage => loadState.calls.filter(call => call.stage === stage).length, stage)).toBe(index + 2);
    }
    await page.getByRole('button', { name: more, exact: true }).click();
    await expect(page.locator('#load-host')).toContainText('page limit was reached');
    expect(await page.evaluate(stage => loadState.calls.filter(call => call.stage === stage).length, stage)).toBe(50); expect(f.errors).toEqual([]);
});

for (const theme of ['campus-harbor', 'campus-quad', 'campus-horizon']) test(`${theme} load read recovery supports keyboard, doubled text and 320-pixel reflow`, async ({ page }) => {
    const f = await fixture(page, { theme }); await review(page); await page.evaluate(() => { loadState.faults.review = 503; });
    await page.getByRole('button', { name: 'Refresh review', exact: true }).click();
    const retry = page.getByRole('button', { name: 'Retry current enrollment load', exact: true }); await expect(retry).toBeEnabled();
    const normal = await retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize));
    await page.setViewportSize({ width: 320, height: 1000 }); await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await expect.poll(() => retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(normal * 1.95);
    await page.keyboard.press('Tab'); await retry.focus(); await expect(retry).toBeFocused();
    expect(await retry.evaluate(el => el.matches(':focus-visible'))).toBe(true); await retry.scrollIntoViewIfNeeded();
    expect((await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    if (theme === 'campus-quad') await page.screenshot({ path: '/tmp/etsis-load-read-recovery-phone.png', fullPage: true });
    await retry.press('Enter'); await expect(page.getByRole('heading', { name: 'Enrollment load · 26/FA', exact: true })).toBeFocused();
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(f.errors).toEqual([]);
});

for (const stage of ['terms', 'determinations']) test(`${stage} cursor cycles fail closed`, async ({ page }) => {
    const f = await fixture(page); await terms(page, stage === 'determinations');
    if (stage === 'determinations') await page.getByRole('button', { name: /^26\/FA ·/ }).click();
    await page.evaluate(stage => { loadState.damage = { stage, key: 'cycle' }; }, stage);
    await page.getByRole('button', { name: stage === 'terms' ? 'More terms' : 'Older determinations', exact: true }).click();
    await expect(page.locator('#load-host')).toHaveText('Fictional parent private details cleared.'); expect(f.errors).toEqual([]);
});

test('retired policy replies and reattached publication choices cannot replace the current effective choice', async ({ page }) => {
    const f = await fixture(page, { staff: true }); await review(page);
    await page.getByLabel('Reason for recording load', { exact: true }).fill('Fictional private current-policy choice.');
    await page.getByRole('button', { name: 'Choose a published policy', exact: true }).click();
    await page.getByRole('button', { name: 'Use publication 1', exact: true }).evaluate(el => { window.retiredLoadChoice = el; });
    await page.evaluate(() => { loadState.pause('policy-choices'); });
    await page.getByRole('button', { name: 'More publications', exact: true }).click();
    await page.getByRole('button', { name: 'Use the current effective policy', exact: true }).click();
    await page.evaluate(() => { loadState.release['policy-choices'](); loadRoot.append(retiredLoadChoice); retiredLoadChoice.click(); retiredLoadChoice.remove(); });
    await page.getByRole('button', { name: 'Review load determination', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm load determination', exact: true })).toBeEnabled();
    expect(await page.evaluate(() => loadState.calls.find(call => call.stage === 'record-review').body.policy_selection)).toBeNull(); expect(f.errors).toEqual([]);
});

test('reattaching a revised determination comparison cannot submit its obsolete proof', async ({ page }) => {
    const f = await fixture(page, { staff: true }); await record(page);
    await page.getByRole('region', { name: 'Confirm enrollment load determination', exact: true }).evaluate(el => { window.retiredLoadComparison = el; });
    await page.getByRole('button', { name: 'Back to determination editing', exact: true }).click();
    await expect(page.getByLabel('Reason for recording load', { exact: true })).toHaveValue('Fictional retained reason and evidence.');
    await expect(page.getByLabel('Reason for recording load', { exact: true })).toBeFocused();
    await page.evaluate(() => { loadRoot.append(retiredLoadComparison); retiredLoadComparison.querySelector('button.btn-primary').click(); retiredLoadComparison.remove(); });
    expect(await page.evaluate(() => loadState.calls.some(call => call.stage === 'record-confirm'))).toBe(false); expect(f.errors).toEqual([]);
});

for (const mode of ['hidden', 'pagehide']) test(`${mode} retires pending load reads and clears private state`, async ({ page }) => {
    const f = await fixture(page); await terms(page);
    await page.getByRole('button', { name: /^26\/FA ·/ }).evaluate(el => { window.retiredLoadTerm = el; });
    await page.evaluate(() => { loadState.pause('review'); }); await page.getByRole('button', { name: /^26\/FA ·/ }).click();
    await page.evaluate(mode => { if (mode === 'hidden') loadRoot.hidden = true; else window.dispatchEvent(new Event('pagehide')); }, mode);
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(resolve)));
    await page.evaluate(() => { loadRoot.hidden = false; loadState.release.review(); loadRoot.append(retiredLoadTerm); retiredLoadTerm.click(); retiredLoadTerm.remove(); });
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    expect(await page.locator('#load-host').innerText()).toBe('');
    expect(await page.evaluate(() => loadState.calls.filter(call => call.stage === 'review').length)).toBe(1); expect(f.errors).toEqual([]);
});

test('a current working review explains the fractional gap to the next band using only that response', async ({ page }) => {
    const f = await fixture(page);
    await page.evaluate(() => { loadState.credits = 2999; });
    await review(page);
    const summary = page.getByText('How your enrollment load is classified', { exact: true });
    await summary.press('Enter');
    const explanation = summary.locator('..');
    await expect(explanation).toContainText('The minimum for Fictional part time is 0 registered credits.');
    await expect(explanation).toContainText('Your current total is 0.001 credits below that threshold.');
    await expect(explanation.getByRole('listitem')).toHaveCount(2);
    await page.evaluate(() => { loadState.damage = { stage: 'review', key: 'noPolicy' }; });
    await page.getByRole('button', { name: 'Refresh review', exact: true }).click();
    await expect(summary).toHaveCount(0);
    await expect(page.locator('#load-host')).toContainText('No load classification configured');
    expect(f.errors).toEqual([]);
});

for (const status of ['not_registered', 'ready', 'needs_review', 'limited']) {
    test('saved load comparison requires a complete working review · ' + status, async ({ page }) => {
        const f = await fixture(page);
        await page.evaluate(status => { loadState.status = status; loadState.credits = 0; }, status);
        await review(page);
        await page.getByRole('button', { name: 'Recorded determinations for this term', exact: true }).click();
        const root = page.locator('#load-host');
        await expect(root).toContainText('3 credits · Fictional full time');
        const compare = root.getByText('Compare with the working review', { exact: true });
        if (['not_registered', 'ready'].includes(status)) {
            await compare.press('Enter');
            await expect(root).toContainText(status === 'ready'
                ? 'Active registrations: 1 · Credits: 0 · Fictional part time'
                : 'Active registrations: 0 · Credits: 0 · Not registered');
            await expect(root).toContainText('The working review shows 3 fewer credits.');
            await page.getByRole('button', { name: 'Back to load options', exact: true }).click();
            await terms(page, true);
            await page.getByRole('button', { name: /^26\/FA ·/ }).click();
            await expect(root).toContainText('3 credits · Fictional full time');
        }
        await expect(compare).toHaveCount(0);
        expect(f.errors).toEqual([]);
    });
}

for (const mode of ['current', 'incomplete', 'wrongPursuit', 'late response']) {
    test('a saved determination reads current registration independently · ' + mode, async ({ page }) => {
        const f = await fixture(page, { staff: true });
        const root = page.locator('#load-host');
        await terms(page, true);
        await root.getByRole('button', { name: /^26\/FA ·/ }).click();
        const find = root.getByRole('button', { name: 'Find saved load determination', exact: true });
        await find.click();
        await root.getByLabel('Load determination reference').fill('70'.padStart(26, '0'));
        await root.getByRole('button', { name: 'Check saved load determination', exact: true }).press('Enter');
        await expect(root).toContainText('3 credits · Fictional full time');
        expect(await page.evaluate(() => loadState.calls.some(call => call.stage === 'review'))).toBe(false);
        await page.evaluate(mode => {
            loadState.credits = 1250;
            if (mode === 'incomplete') loadState.status = 'needs_review';
            if (mode === 'wrongPursuit') loadState.damage = { stage: 'review', key: mode };
            if (mode === 'late response') loadState.pause('review');
        }, mode);
        await root.getByRole('button', { name: 'Compare with current registration', exact: true }).press('Enter');
        if (mode === 'current') {
            await expect(root).toContainText('The working review shows 1.75 fewer credits.');
            await expect(root.getByText('Compare with the working review', { exact: true })).toBeFocused();
        } else if (mode === 'incomplete') {
            await expect(root.getByRole('alert')).toContainText('Current registration needs review');
            await expect(root).toContainText('3 credits · Fictional full time');
        } else if (mode === 'wrongPursuit') {
            await expect(root).toHaveText('Fictional parent private details cleared.');
        } else {
            await root.getByRole('button', { name: 'Return to recorded determinations', exact: true }).press('Enter');
            await expect(find).toBeFocused();
            await page.evaluate(() => loadState.release.review());
            await expect(root).not.toContainText('1.75 fewer credits');
            await expect(find).toBeFocused();
        }
        expect(f.errors).toEqual([]);
    });
}

for (const key of ['wrongPursuit', 'historyTerm', 'historyAfter']) {
    test('a saved decision refuses a mismatched follow-up history page · ' + key, async ({ page }) => {
        const f = await fixture(page, { staff: true });
        await record(page);
        await page.evaluate(key => { loadState.damage = { stage: 'determinations', key }; }, key);
        await page.getByRole('button', { name: 'Confirm load determination', exact: true }).click();
        await expect(page.locator('#load-host')).toHaveText('Fictional parent private details cleared.');
        expect(await page.evaluate(() => loadState.accepted)).toBe(1);
        expect(f.errors).toEqual([]);
    });
}
