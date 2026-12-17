const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture } = require('./support/earned-ceu-fixture.cjs');
const body = page => page.locator('#drawer-body');
const click = (page, name) => page.getByRole('button', { name, exact: true }).click();
const id = n => String(n).padStart(26, '0');
const reason = '  Fictional independently verified CEU evidence.  ';
async function enter(page) {
    for (const [label, value] of [['Earned continuing education units (CEUs)', '1.234'], ['Verified CEU completion date', '2026-08-02'],
        ['Effective date of this CEU decision', '2026-08-03'], ['Reason and institutional completion evidence', reason]]) await page.getByLabel(label, { exact: true }).fill(value);
    await page.getByRole('checkbox').check();
}
async function review(page) { await click(page, 'Review earned CEUs'); await expect(page.getByRole('button', { name: 'Confirm CEU decision', exact: true })).toBeEnabled(); }
async function retained(page, raw = reason) {
    await expect(page.getByLabel('Earned continuing education units (CEUs)', { exact: true })).toHaveValue('1.234');
    await expect(page.getByLabel('Verified CEU completion date', { exact: true })).toHaveValue('2026-08-02');
    await expect(page.getByLabel('Effective date of this CEU decision', { exact: true })).toHaveValue('2026-08-03');
    await expect(page.getByLabel('Reason and institutional completion evidence', { exact: true })).toHaveValue(raw);
}

test('opening CEU evidence retries locally and never exposes provider detail', async ({ page }) => {
    const f = await fixture(page, { failure: { view: 503 } });
    await expect(body(page)).toContainText('CEU evidence could not be read.'); await expect(body(page)).not.toContainText('Fictional CEU source');
    expect(f.calls).toHaveLength(1); f.state.failure = {}; await click(page, 'Retry CEU evidence read');
    await expect(page.getByLabel('Verified CEU completion date', { exact: true })).toBeVisible();
    expect(f.calls.map(call => call.data)).toEqual([{}, {}]); expect(f.errors).toEqual([]);
});

for (const fault of ['enrollment', 'position', 'award']) {
    test(`original CEU receipt refuses a mismatched ${fault} in the current comparison`, async ({ page }) => {
        const f = await fixture(page);
        const operation = id(40);
        await page.route(url => url.pathname === f.base + `receipts/${operation}/` && url.searchParams.get('compare') === '1', route => {
            const originally = { earned_milli: 500, offered_milli: 1250, section_version_id: id(5), completed_on: '2026-08-02' };
            const current = { ...originally, earned_milli: 0 };
            return route.fulfill({ json: { student_id: id(1), section_id: id(2), enrollment_id: fault === 'enrollment' ? id(9) : id(3),
                operation_id: operation, first_version: 4, last_version: 4, event_ids: [id(41)], removed: false,
                original_award: originally, current_award: current, current_position: fault === 'position' ? 3 : fault === 'award' ? 4 : 5 } });
        });
        await click(page, 'Find saved CEU decision');
        await page.getByLabel('CEU decision reference', { exact: true }).fill(operation);
        await click(page, 'Check saved CEU decision');
        await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(body(page)).not.toContainText('0.5 CEUs');
        expect(f.errors).toEqual([]);
    });
}

test('attempt discovery retries the exact selected page and restores its original action focus', async ({ page }) => {
    const f = await fixture(page, { list: true, damage: { records: (result, input) => {
        result.items = [{ id: id(input.after ? 10 : 30), enrollment_id: id(3), section_id: id(2), course_code: 'CE.101', course_title: 'Fictional continuing education' }];
        result.next_after = input.after ? null : id(20);
    } } });
    await expect(page.getByRole('button', { name: 'More CEU records', exact: true })).toBeVisible();
    f.state.failure.records = 503; await click(page, 'More CEU records');
    await expect(body(page)).toContainText('CEU evidence could not be read.'); f.state.failure = {};
    await click(page, 'Retry CEU evidence read');
    const reads = f.requests.filter(call => call.path.endsWith('/earned-ceus/records/'));
    expect(reads.map(call => call.data)).toEqual([{}, { after: id(20) }, { after: id(20) }]);
    const course = page.getByRole('button', { name: 'CE.101 · Fictional continuing education', exact: true }); await course.click();
    await expect(page.getByLabel('Verified CEU completion date', { exact: true })).toBeVisible(); await click(page, 'Back to CEU records');
    await expect(course).toBeFocused(); expect(f.requests.filter(call => call.path.endsWith('/earned-ceus/records/')).at(-1).data).toEqual({ after: id(20) });
    expect(f.errors).toEqual([]);
});

test('CEU history retries its exact empty or populated source page and retains the raw decision draft', async ({ page }) => {
    const f = await fixture(page); await enter(page); await click(page, 'Earned CEU history');
    await expect(body(page)).toContainText('No earned CEU decisions appear on this history page.'); f.state.failure.history = 503;
    await click(page, 'Older history'); await expect(body(page)).toContainText('CEU evidence could not be read.'); f.state.failure = {};
    await click(page, 'Retry CEU evidence read'); await expect(body(page)).toContainText('Fictional earlier evidence.');
    expect(f.calls.filter(call => call.path.endsWith('/history/')).map(call => call.data)).toEqual([{}, { cursor: 'fictional-older' }, { cursor: 'fictional-older' }]);
    await click(page, 'Return to CEU decision'); await retained(page); await click(page, 'Earned CEU history');
    expect(f.calls.filter(call => call.path.endsWith('/history/')).at(-1).data).toEqual({ cursor: 'fictional-older' });
    expect(f.errors).toEqual([]);
});

test('an interrupted CEU comparison repeats the same raw instruction before a new confirmation', async ({ page }) => {
    const f = await fixture(page); await enter(page); f.state.failure.review = 503; await click(page, 'Review earned CEUs');
    await expect(body(page)).toContainText('The CEU review could not be read.'); f.state.failure = {}; await click(page, 'Retry earned CEU review');
    await expect(page.getByRole('button', { name: 'Confirm CEU decision', exact: true })).toBeEnabled();
    const reads = f.calls.filter(call => call.path.endsWith('/review/')); expect(reads).toHaveLength(2); expect(reads[0].data).toEqual(reads[1].data);
    await click(page, 'Change CEU decision'); await retained(page); expect(f.errors).toEqual([]);
});

test('cleared values and unchecked acknowledgement survive explicit current reads and history returns', async ({ page }) => {
    const f = await fixture(page); await enter(page);
    for (const label of ['Earned continuing education units (CEUs)', 'Verified CEU completion date', 'Effective date of this CEU decision', 'Reason and institutional completion evidence']) await page.getByLabel(label, { exact: true }).fill('');
    await page.getByRole('checkbox').uncheck(); await click(page, 'Earned CEU history'); await click(page, 'Return to CEU decision'); await click(page, 'Reload current academic evidence');
    for (const label of ['Earned continuing education units (CEUs)', 'Verified CEU completion date', 'Effective date of this CEU decision', 'Reason and institutional completion evidence']) await expect(page.getByLabel(label, { exact: true })).toHaveValue('');
    await expect(page.getByRole('checkbox')).not.toBeChecked(); await click(page, 'Review earned CEUs');
    expect(f.calls.filter(call => call.path.endsWith('/review/'))).toEqual([]); expect(f.errors).toEqual([]);
});

test('original CEU proof survives later revocation and a required current read failure without replacing later facts', async ({ page }) => {
    const f = await fixture(page); await enter(page); await review(page); f.state.lost = true; await click(page, 'Confirm CEU decision');
    await expect(page.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    f.state.record({ earned_milli: 0 }); f.state.failure.view = 409;
    const failed = page.waitForResponse(response => new URL(response.url()).pathname === f.base + 'view/' && response.status() === 409);
    await click(page, 'Retry original request'); await failed;
    await expect(page.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    await expect(page.getByRole('button', { name: 'Change CEU decision', exact: true })).toBeDisabled();
    f.state.record({ earned_milli: null }); const revision = f.state.revision; f.state.failure = {}; await click(page, 'Retry original request');
    await expect(body(page)).toContainText('The original CEU decision is confirmed.'); await expect(body(page)).toContainText('No earned CEUs');
    await expect(page.getByLabel('Reason and institutional completion evidence', { exact: true })).toHaveValue(''); await expect(page.getByRole('checkbox')).not.toBeChecked();
    const commands = f.calls.filter(call => call.path.endsWith('/confirm/')).map(call => call.data); expect(commands).toHaveLength(3);
    expect(commands.every(command => JSON.stringify(command) === JSON.stringify(commands[0]))).toBe(true); expect(f.state.revision).toBe(revision); expect(f.errors).toEqual([]);
});

const damaged = [
    ['view', 'calendar date', result => { result.today = '2026-02-30'; }],
    ['view', 'offering ceiling', result => { result.offered_milli = -1; }],
    ['view', 'missing prior decision', result => { delete result.earned_ceus; }],
    ['view', 'authority flags', result => { result.can_manage = false; result.can_record = true; }],
    ['review', 'prior award', result => { result.command.previous_award = { ...result.command.award }; }],
    ['review', 'quantity', result => { result.command.award.earned_milli = 1233; }],
    ['review', 'completion date', result => { result.command.award.completed_on = '2026-08-01'; }],
    ['view', 'different student', result => { result.student_id = id(99); }],
    ['review', 'different enrollment', result => { result.enrollment_id = id(99); }],
    ['review', 'effective date', result => { result.command.effective_on = '2026-08-04'; }],
    ['review', 'reason', result => { result.command.reason = 'Other instruction'; }],
    ['review', 'acknowledgement', result => { result.command.acknowledged = false; }],
    ['review', 'version', result => { result.command.expected_position++; }],
    ['review', 'extra command data', result => { result.command.unreviewed = 'Other instruction'; }],
    ['confirm', 'operation receipt', result => { result.operation_id = id(99); }],
    ['confirm', 'receipt position', result => { result.first_version++; }],
    ['confirm', 'duplicate receipt events', result => { result.event_ids.push(result.event_ids[0]); }],
    ['history', 'different section', result => { result.section_id = id(99); }],
    ['history', 'different source page', result => { result.cursor = 'different-page'; }],
    ['history', 'repeated cursor', result => { result.next_cursor = 'fictional-older'; }],
    ['history', 'missing award fields', result => { result.items[0].after = { earned_milli: 750 }; }],
    ['history', 'oversized page', result => { result.items = Array.from({ length: 11 }, (_, n) => ({ ...result.items[0], position: n + 1 })); }],
    ['history', 'duplicate position', result => { result.items.push(structuredClone(result.items[0])); }],
    ['records', 'invalid attempt identity', result => { result.items[0].enrollment_id = 'invalid'; }],
    ['records', 'oversized page', result => { result.items = Array.from({ length: 21 }, (_, n) => ({ ...result.items[0], id: id(100 - n), enrollment_id: id(200 - n) })); }],
    ['records', 'overlapping cursor', result => { result.next_after = id(11); }],
    ['records', 'duplicate attempt', result => { result.items.push(structuredClone(result.items[0])); }],
];
for (const [stage, label, damage] of damaged) test(`malformed CEU ${stage} ${label} clears private context before any follow-up write or read`, async ({ page }) => {
    const f = await fixture(page, stage === 'records' ? { list: true, damage: { records: damage } } : stage === 'view' ? { damage: { view: damage } } : {});
    if (!['view', 'records'].includes(stage)) {
        await enter(page);
        if (stage === 'confirm') await review(page);
        if (stage === 'history') {
            await click(page, 'Earned CEU history');
            const older = page.getByRole('button', { name:'Older history', exact:true });
            await expect(older).toBeEnabled();
            f.state.damage.history = damage;
            await older.click();
        }
        else { f.state.damage[stage] = damage; await click(page, stage === 'review' ? 'Review earned CEUs' : 'Confirm CEU decision'); }
    }
    await expect(body(page)).toContainText('Private workflow details have been cleared'); await expect(body(page)).not.toContainText(reason.trim());
    await expect(page.getByRole('region', { name: 'Student directory privacy', exact: true })).not.toContainText('Alex Example');
    if (stage === 'confirm') expect(f.calls.filter(call => call.path.endsWith('/view/'))).toHaveLength(1);
    await expect(page.getByRole('button', { name: 'Back to record', exact: true })).toBeEnabled(); expect(f.errors).toEqual([]);
});

for (const kind of ['records', 'history']) test(`fifty deliberate CEU ${kind} pages stop at a visible bounded-work alert`, async ({ page }) => {
    let sequence = 0;
    const f = await fixture(page, { list: kind === 'records', damage: { [kind]: result => {
        if (kind === 'records') { result.items = []; result.next_after = id(9999 - sequence++); }
        else { result.items = []; result.next_cursor = `fictional-page-${sequence++}`; }
    } } });
    if (kind === 'history') await click(page, 'Earned CEU history');
    for (let n = 0; n < 49; n++) await click(page, kind === 'history' ? 'Older history' : 'More CEU records');
    const count = f.requests.length; await click(page, kind === 'history' ? 'Older history' : 'More CEU records');
    await expect(body(page).getByRole('alert')).toContainText('The CEU page limit was reached.'); expect(f.requests).toHaveLength(count); expect(sequence).toBe(50); expect(f.errors).toEqual([]);
});


test('a minimized current view after CEU authority loss clears the unfinished private draft', async ({ page }) => {
    const f = await fixture(page); await enter(page);
    f.state.damage.view = result => { result.can_manage = result.can_record = false; };
    await click(page, 'Reload current academic evidence');
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(page.getByLabel('Reason and institutional completion evidence', { exact: true })).toHaveCount(0);
    await expect(page.getByRole('region', { name: 'Student directory privacy', exact: true })).not.toContainText('Alex Example');
    expect(f.errors).toEqual([]);
});

test('a malformed required current CEU result cannot report the accepted original decision as current evidence', async ({ page }) => {
    const f = await fixture(page); await enter(page); await review(page);
    f.state.damage.view = result => { result.expected_position = 1; };
    await click(page, 'Confirm CEU decision');
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page)).not.toContainText('Earned CEU decision recorded.'); expect(f.state.receipts.size).toBe(1);
    expect(f.errors).toEqual([]);
});

test('removed CEU evidence retries its selected record and older history without displaying a writer', async ({ page }) => {
    const f = await fixture(page, { list: true });
    await click(page, 'Removed attempts with CEU history');
    f.state.failure.view = 503;
    await body(page).locator('[data-ceu-record]').press('Enter');
    await expect(body(page)).toContainText('CEU evidence could not be read.');
    delete f.state.failure.view;
    await body(page).getByRole('button', { name:'Retry CEU evidence read', exact:true }).press('Enter');
    await expect(body(page)).toContainText('Award revoked before removal');
    await expect(body(page).locator('form')).toHaveCount(0);
    await page.setViewportSize({ width: 320, height: 900 });
    await page.locator('html').evaluate(el => el.style.setProperty('font-size', '200%', 'important'));
    const scan = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    expect(await body(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await click(page, 'Earned CEU history');
    await click(page, 'Older history');
    await expect(body(page)).toContainText('Fictional earlier evidence.');
    expect(f.calls.filter(call => call.path.endsWith('/view/')).map(call => call.data))
        .toEqual([{removed:true},{removed:true}]);
    expect(f.calls.filter(call => call.path.endsWith('/history/')).map(call => call.data))
        .toEqual([{removed:true},{removed:true,cursor:'fictional-older'}]);
    await click(page,'Return to removed attempt');
    await click(page,'Back to CEU records');
    await expect(body(page).locator('[data-ceu-record]')).toBeFocused();
    await click(page,'View current CEU records');
    await expect(body(page).getByRole('heading',{ name:'Earned CEU records', exact:true })).toBeVisible();
    expect(f.calls.filter(call => call.path.endsWith('/review/') || call.path.endsWith('/confirm/'))).toHaveLength(0);
    expect(f.errors).toEqual([]);
});

test('removed CEU scope mismatch clears the private record and its history control', async ({ page }) => {
    const f = await fixture(page,{ list:true });
    await click(page,'Removed attempts with CEU history');
    f.state.damage.view = result => { result.enrollment_id = id(88); };
    await body(page).locator('[data-ceu-record]').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page)).not.toContainText('Fictional continuing education');
    await expect(body(page).getByRole('button',{ name:'Earned CEU history', exact:true })).toHaveCount(0);
});

test('a removed CEU decision can be verified by reference without paging or resubmitting', async ({ page }) => {
    const f = await fixture(page, { list: true });
    await click(page, 'Removed attempts with CEU history');
    await body(page).locator('[data-ceu-record]').click();
    await click(page, 'Earned CEU history');
    await click(page, 'Find archived CEU decision by reference');
    await body(page).getByLabel('CEU decision reference', { exact: true }).fill(id(15));
    f.state.failure.history = 503;
    await click(page, 'Find archived CEU decision by reference');
    await expect(body(page)).toContainText('CEU evidence could not be read.');
    delete f.state.failure.history;
    await click(page, 'Retry CEU evidence read');
    await expect(body(page).getByRole('heading', { name: 'Archived CEU decision', exact: true })).toBeFocused();
    await expect(body(page)).toContainText('Fictional earlier evidence.');
    expect(f.calls.filter(call => call.path.endsWith('/history/')).map(call => call.data)).toEqual([
        { removed: true },
        { removed: true, decision_id: id(15) },
        { removed: true, decision_id: id(15) },
    ]);
    await expect(body(page).getByRole('button', { name: 'Older history', exact: true })).toHaveCount(0);
    expect(f.calls.filter(call => call.path.endsWith('/review/') || call.path.endsWith('/confirm/'))).toHaveLength(0);
    expect(f.errors).toEqual([]);
});

test('ordinary CEU readers do not receive a removed-attempt launcher', async ({ page }) => {
    await fixture(page,{ list:true, readOnly:true });
    await expect(body(page).getByRole('heading',{ name:'Earned CEU records', exact:true })).toBeVisible();
    await expect(body(page).getByRole('button',{ name:'Removed attempts with CEU history', exact:true })).toHaveCount(0);
});

const directPath = '**/earned-ceus/archived-corrections/receipt/';
function archivedReceipt() {
    const before = { earned_milli: 500, offered_milli: 1250, section_version_id: id(5), completed_on: '2026-08-02' };
    return { student_id: id(1), section_id: id(2), enrollment_id: id(17), award_decision_id: id(20),
        operation_id: id(21), version: 1, before, after: { ...before, earned_milli: 0 },
        effective_at: '2026-08-09T00:00:00-07:00', recorded_at: '2026-08-10T00:00:00-07:00' };
}

test('direct archived correction lookup keeps its reference during retry and returns to the selected CEU list', async ({ page }) => {
    const f = await fixture(page, { list: true });
    const requests = [];
    await page.route(directPath, route => {
        requests.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
        return requests.length === 1
            ? route.fulfill({ status: 503, json: { error: 'Fictional private failure' } })
            : route.fulfill({ json: archivedReceipt() });
    });
    await click(page, 'Removed attempts with CEU history');
    await click(page, 'Find saved archived CEU correction');
    const reference = page.getByLabel('CEU decision reference', { exact: true });
    await expect(reference).toBeFocused();
    await reference.fill('bad');
    await reference.press('Enter');
    expect(requests).toEqual([]);
    await reference.fill(id(21));
    await reference.press('Enter');
    await expect(body(page)).toContainText('The receipt could not be read.');
    await expect(body(page)).not.toContainText('Fictional private failure');
    await expect(reference).toHaveValue(id(21));
    await reference.press('Enter');
    await expect(body(page)).toContainText(id(17));
    await expect(body(page)).toContainText(id(20));
    expect(requests).toEqual([{ operation_id: id(21) }, { operation_id: id(21) }]);
    await page.setViewportSize({ width: 320, height: 860 });
    const result = await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations.map(item => item.id)).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await click(page, 'Back to CEU records');
    await expect(body(page).getByRole('heading', { name: 'Removed attempts with CEU history', exact: true })).toBeFocused();
    expect(f.errors).toEqual([]);
});

for (const fault of ['student', 'operation', 'offering', 'completion', 'denial']) {
    test(`direct CEU receipt clears the private drawer on ${fault} failure`, async ({ page }) => {
        await fixture(page, { list: true });
        await page.route(directPath, route => {
            const value = archivedReceipt();
            if (fault === 'denial') return route.fulfill({ status: 403, json: { error: 'Fictional private failure' } });
            if (fault === 'student') value.student_id = id(77);
            if (fault === 'operation') value.operation_id = id(77);
            if (fault === 'offering') value.after.section_version_id = id(77);
            if (fault === 'completion') value.after.completed_on = '2026-08-11';
            return route.fulfill({ json: value });
        });
        await click(page, 'Find saved archived CEU correction');
        await page.getByLabel('CEU decision reference', { exact: true }).fill(id(21));
        await click(page, 'Check saved CEU decision');
        await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(body(page)).not.toContainText(/Fictional private failure|Alex Example|2026-08-02/);
        await expect(body(page).locator('input')).toHaveCount(0);
    });
}

test('a reader without closed-record duties has no archive receipt lookup', async ({ page }) => {
    await fixture(page, { list: true, readOnly: true });
    await expect(body(page).locator('[data-ceu-record]').first()).toBeVisible();
    await expect(page.getByRole('button', { name: 'Find saved archived CEU correction' })).toHaveCount(0);
});
