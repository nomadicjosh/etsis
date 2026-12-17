const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
const student = id(1), person = id(3);
const drawer = page => page.locator('#record-drawer');

async function fixture(page, legacy = []) {
    const state = { version: 0, reads: 0, stack: [], posts: [], errors: [], failure: null, reviewFailure: null, hold: null };
    page.on('pageerror', error => state.errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const data = req.method() === 'POST' ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : null;
        if (data) { expect(req.headers()['x-csrf-token']).toBe('fictional-test-token'); state.posts.push({ path, data }); }
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/students/') result.items = [{ id: student, given_name: 'Fictional', family_name: 'Student', institutional_id: 'F-1', active: true }];
        else if (path.endsWith('/record/')) result = { id: student, person_id: person, given_name: 'Fictional', family_name: 'Student', institutional_id: 'F-1', active: true,
            primary_program: { code: 'FICT', title: 'Fictional program' }, entry_term: { code: '26/FA' } };
        else if (path.endsWith('/directory-privacy/')) result = { student_id: student, name: 'Fictional Student', institutional_id: 'F-1',
            status: state.stack.at(-1)?.action === 'requested' ? 'restricted' : 'none_recorded', directory_sharing_restricted: true,
            as_of: '2026-08-10', timezone: 'UTC' };
        else if (path.endsWith('/received/')) {
            state.reads++;
            if (state.readHold) await state.readHold;
            if (state.readFailure) return route.fulfill({status:state.readFailure,json:{error:'Fictional private current-read detail'}});
            result = { person_id: person, student_id: state.mismatch ? id(99) : student, name: 'Fictional Student', institutional_id: 'F-1',
                identity_version: 0, version: state.version, revision: 'a'.repeat(64), operation_id: id(10 + state.reads), today: '2026-08-10',
                online_status: 'none_recorded', legacy_status: legacy.length ? 'needs_review' : 'none_recorded', legacy_review_required: !!legacy.length, legacy_restriction_ids: legacy, legacy_restriction_revisions: Object.fromEntries(legacy.map(id => [id, 'b'.repeat(64)])),
                legacy_restriction_dates: Object.fromEntries(legacy.map(id => [id, { starts_on: '2026-08-01', ends_on: null }])),
                pending_legacy_holds: legacy.filter(id => !state.reviewedHolds?.[id]), reviewed_legacy_holds: state.reviewedHolds ?? {}, reviewed_legacy_operations: state.reviewedOperations ?? {}, external: state.stack.at(-1) || null };
        } else if (path.includes('/received/receipts/')) {
            const reference = path.split('/').at(-2), accepted = state.accepted?.get(reference);
            if (!accepted) return route.fulfill({status:404,json:{}});
            const info = state.posts.find(post => post.path.endsWith('/received/confirm/') && post.data.operation_id === reference);
            result = {...accepted, received_on:info.data.received_on, method:info.data.method};
        } else if (path.endsWith('/received/review/')) {
            if (state.reviewFailure) return route.fulfill({ status: state.reviewFailure, json: { error: 'Fictional private upstream detail' } });
            result = { command: data, review_token: `fictional-${data.operation_id}-${data.action}` };
        } else if (path.endsWith('/received/confirm/')) {
            if (state.hold) await state.hold;
            if (state.failure) return route.fulfill({ status: state.failure, json: { error: 'Fictional private upstream detail' } });
            state.accepted ||= new Map();
            if (state.accepted.has(data.operation_id)) return route.fulfill({json:state.accepted.get(data.operation_id)});
            if (data.action === 'voided') state.stack.pop();
            else if (data.action === 'hold_verified') {
                state.reviewedHolds ??= {};
                state.reviewedHolds[data.legacy_restriction_id] = data.received_on;
                state.reviewedOperations ??= {};
                state.reviewedOperations[data.legacy_restriction_id] = data.operation_id;
            } else if (data.action === 'hold_voided') {
                delete state.reviewedHolds[data.legacy_restriction_id];
                delete state.reviewedOperations[data.legacy_restriction_id];
            } else state.stack.push({ ...data, recorded_at: '2026-08-10T00:00:00+00:00' });
            state.version = data.version + 1;
            result = { person_id: person, student_id: student, action: data.action, operation_id: data.operation_id,
                version: state.version, effective_at: '2026-08-10T00:00:00+00:00' };
            if (data.legacy_restriction_id) result.legacy_restriction_id = data.legacy_restriction_id;
            state.accepted.set(data.operation_id,result);await state.afterCommit?.(data);
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/workspace/students/');
    await page.getByLabel('Search this workspace', { exact: true }).fill('Fictional');
    await page.getByLabel('Search this workspace', { exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Fictional Student', exact: true }).click();
    await page.getByRole('button', { name: 'Received directory requests', exact: true }).click();
    await expect(drawer(page)).toContainText('No received directory request is currently recorded.');
    expect(state.errors).toEqual([]);
    return state;
}

async function review(page, action = null) {
    const panel = drawer(page);
    if (action) await panel.getByRole('combobox', { name: 'Receipt action', exact: true }).selectOption(action);
    await panel.getByLabel('Private evidence reference', { exact: true }).fill('  Fictional private evidence <script>  ');
    await panel.getByLabel('Institutional policy reference', { exact: true }).fill('Fictional handbook §8');
    await panel.getByLabel('Reason for recording or correcting this receipt', { exact: true }).fill('Fictional verified request.');
    await panel.getByRole('checkbox', { name: 'I verified the student’s actual request or correction evidence and the applicable policy.', exact: true }).check();
    await panel.getByRole('button', { name: 'Review received record', exact: true }).click();
    await expect(panel.getByRole('button', { name: 'Confirm received record', exact: true })).toBeFocused();
}

test('staff record received requests, rescissions and reasoned voids while preserving private literal evidence', async ({ page }) => {
    const state = await fixture(page);
    for (const action of ['requested', 'rescinded', 'voided', 'voided']) {
        await review(page, action);
        await expect(drawer(page)).toContainText('Fictional private evidence <script>');
        await expect(drawer(page).locator('script')).toHaveCount(0);
        await drawer(page).getByRole('button', { name: 'Confirm received record', exact: true }).click();
        await expect(drawer(page)).toContainText('The receipt was recorded.');
    }
    expect(state.stack).toEqual([]);
    const commands = state.posts.filter(value => value.path.endsWith('/confirm/')).map(value => value.data);
    expect(commands.map(value => value.action)).toEqual(['requested', 'rescinded', 'voided', 'voided']);
    expect(commands.every(value => value.verified && value.person_id === person && value.student_id === student)).toBe(true);
    expect(commands[0].evidence_reference).toBe('Fictional private evidence <script>');
    expect(commands[2].target_operation_id).toBe(commands[1].operation_id);
    expect(commands[3].target_operation_id).toBe(commands[0].operation_id);
    expect(state.errors).toEqual([]);
});

test('review and void confirmations reflow with enlarged text and remain keyboard accessible', async ({ page }) => {
    await fixture(page);
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html {font-size:200%}' });
    for (const action of ['requested', 'voided']) {
        await review(page, action);
        const result = await new AxeBuilder({ page }).include('#record-drawer')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
        expect(result.violations).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        await page.keyboard.press('Enter');
        await expect(drawer(page)).toContainText('The receipt was recorded.');
    }
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('uncertain confirmation locks the draft and retries the exact reviewed command', async ({ page }) => {
    const state = await fixture(page); await review(page); state.failure = 503;
    await drawer(page).getByRole('button', { name: 'Confirm received record', exact: true }).click();
    await expect(drawer(page)).toContainText('result is uncertain');
    await expect(drawer(page).getByLabel('Private evidence reference', { exact: true })).toBeDisabled();
    const first = state.posts.at(-1).data; state.failure = null;
    await drawer(page).getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(drawer(page)).toContainText('The receipt was recorded.');
    expect(state.posts.at(-1).data).toEqual(first);
    await expect(drawer(page)).not.toContainText('upstream detail');
});

for (const failure of [409, 422, 403, 404]) test(`confirmation ${failure} removes its invalid proof and clears denied private details`, async ({ page }) => {
    const state = await fixture(page); await review(page); state.failure = failure;
    await drawer(page).getByRole('button', { name: 'Confirm received record', exact: true }).click();
    if (failure < 409) await expect(drawer(page).getByRole('button', { name: 'Confirm received record', exact: true })).toHaveCount(0);
    else await expect(drawer(page).getByRole('button', { name: 'Confirm received record', exact: true })).toBeDisabled();
    if (failure < 409) {
        await expect(drawer(page)).not.toContainText('Fictional private evidence');
        await expect(drawer(page)).toContainText('no longer available');
        await expect(drawer(page)).not.toContainText('Fictional Student');
        await expect(drawer(page).locator('.record-task-navigation')).toHaveCount(0);
    } else {
        await expect(drawer(page)).toContainText('This review is no longer current');
        await expect(drawer(page).getByLabel('Reason for recording or correcting this receipt', { exact: true })).toHaveValue('Fictional verified request.');
        await expect(drawer(page).getByRole('alert').last()).toBeFocused();
    }
    expect(state.errors).toEqual([]);
});

test('editing a reviewed field invalidates the proof and a failed replacement review retains the draft', async ({ page }) => {
    const state = await fixture(page); await review(page);
    await drawer(page).getByLabel('Private evidence reference', { exact: true }).fill('A changed fictional reference.');
    await expect(drawer(page).getByRole('button', { name: 'Confirm received record', exact: true })).toHaveCount(0);
    state.reviewFailure = 503;
    await drawer(page).getByRole('button', { name: 'Review received record', exact: true }).click();
    await expect(drawer(page)).toContainText('Your draft is retained');
    await expect(drawer(page).getByLabel('Private evidence reference', { exact: true })).toHaveValue('A changed fictional reference.');
    expect(state.posts.filter(value => value.path.endsWith('/confirm/'))).toHaveLength(0);
});

for (const failure of [null, 403]) test(`a closed ${failure || 'successful'} confirmation cannot restore private receipt context`, async ({ page }) => {
    const state = await fixture(page); await review(page);
    let release; state.hold = new Promise(resolve => { release = resolve; });
    await drawer(page).getByRole('button', { name: 'Confirm received record', exact: true }).click();
    await expect.poll(() => state.posts.filter(value => value.path.endsWith('/confirm/')).length).toBe(1);
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    await expect(drawer(page)).toHaveClass(/show/);
    await page.locator('#drawer-body').evaluate(el => el.replaceChildren());
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    await expect(drawer(page)).not.toHaveClass(/show/);
    const finished = page.waitForEvent('requestfinished', { predicate: request => request.method() === 'POST'
        && new URL(request.url()).pathname.endsWith('/received/confirm/') });
    const reads = state.reads; state.failure = failure; release(); await finished;
    expect(state.reads).toBe(reads);
    await expect(drawer(page)).not.toHaveClass(/show/);
    expect(state.errors).toEqual([]);
});

async function prepareRecovery(page,action) {
    const state = await fixture(page);
    if (action !== 'requested') {await review(page);await drawer(page).getByRole('button',{name:'Confirm received record',exact:true}).click();await expect(drawer(page)).toContainText('The receipt was recorded.');}
    await review(page,action);return state;
}
for (const action of ['requested','rescinded','voided']) {
    for (const accepted of [false,true]) test(`received ${action} protects its exact proof through ${accepted ? 'accepted command and failed current read' : 'unknown confirmation'}`,async ({page}) => {
        const state = await prepareRecovery(page,action);
        if (accepted) state.afterCommit = () => {state.readFailure = 409;};else state.failure = 503;
        const before = state.posts.length;await drawer(page).getByRole('button',{name:'Confirm received record',exact:true}).click();
        const retry = drawer(page).getByRole('button',{name:'Retry original request',exact:true});await expect(retry).toBeEnabled();
        await expect(drawer(page).getByRole('button',{name:'Refresh received-record context',exact:true})).toBeDisabled();
        await expect(drawer(page).getByRole('button',{name:'Review received record',exact:true})).toBeDisabled();
        await expect(drawer(page).getByLabel('Private evidence reference',{exact:true})).toBeDisabled();
        await page.keyboard.press('Escape');await page.getByRole('button',{name:'Close record',exact:true}).click();await expect(drawer(page)).toHaveClass(/show/);
        state.failure = null;state.readFailure = null;await retry.press('Enter');await expect(retry).toHaveCount(0);
        const commands = state.posts.slice(before).filter(p => p.path.endsWith('/confirm/'));expect(commands).toHaveLength(2);expect(commands[0].data).toEqual(commands[1].data);
        await expect(drawer(page)).toContainText('The receipt was recorded.');expect(state.errors).toEqual([]);
    });
    test(`received ${action} preserves raw fields through rejected confirmation and unavailable refresh`,async ({page}) => {
        const state = await prepareRecovery(page,action), raw = '  Fictional private multiline reason.\nKeep both lines.  ';
        await drawer(page).getByLabel('Reason for recording or correcting this receipt',{exact:true}).fill(raw);
        await drawer(page).getByRole('button',{name:'Review received record',exact:true}).click();state.failure = 409;
        await drawer(page).getByRole('button',{name:'Confirm received record',exact:true}).click();await expect(drawer(page).getByRole('button',{name:'Confirm received record',exact:true})).toBeDisabled();
        state.readFailure = 503;await drawer(page).getByRole('button',{name:'Refresh received-record context',exact:true}).click();
        await expect(drawer(page)).toContainText('current received-record context is unavailable');
        await expect(drawer(page).getByLabel('Reason for recording or correcting this receipt',{exact:true})).toHaveValue(raw);
        await expect(drawer(page).getByRole('button',{name:'Review received record',exact:true})).toBeDisabled();
        state.readFailure = null;state.failure = null;await drawer(page).getByRole('button',{name:'Refresh received-record context',exact:true}).click();
        await expect(drawer(page).getByRole('button',{name:'Review received record',exact:true})).toBeEnabled();
        await expect(drawer(page).getByLabel('Reason for recording or correcting this receipt',{exact:true})).toHaveValue(raw);
        await drawer(page).getByRole('button',{name:'Review received record',exact:true}).click();await drawer(page).getByRole('button',{name:'Confirm received record',exact:true}).click();
        await expect(drawer(page)).toContainText('The receipt was recorded.');expect(state.errors).toEqual([]);
    });
    test(`received ${action} clears private context after required-current-read denial`,async ({page}) => {
        const state = await prepareRecovery(page,action);state.afterCommit = () => {state.readFailure = 403;};
        await drawer(page).getByRole('button',{name:'Confirm received record',exact:true}).click();await expect(drawer(page)).toContainText('no longer available');
        await expect(drawer(page).getByLabel('Private evidence reference',{exact:true})).toHaveCount(0);await expect(drawer(page)).not.toContainText('Fictional private evidence');
        await expect(drawer(page).getByRole('button',{name:'Retry original request',exact:true})).toHaveCount(0);expect(state.errors).toEqual([]);
    });
}
test('a changed current received decision cannot silently redirect a void draft',async ({page}) => {
    const state = await prepareRecovery(page,'voided');state.failure = 409;await drawer(page).getByRole('button',{name:'Confirm received record',exact:true}).click();
    await expect(drawer(page).getByRole('button',{name:'Confirm received record',exact:true})).toBeDisabled();
    state.stack.push({...state.stack.at(-1),operation_id:id(90),action:'rescinded'});state.version++;
    await drawer(page).getByRole('button',{name:'Refresh received-record context',exact:true}).click();await expect(drawer(page)).toContainText('current received record changed');
    await expect(drawer(page).getByRole('button',{name:'Review received record',exact:true})).toBeDisabled();state.failure = null;
    await drawer(page).getByRole('button',{name:'Discard draft and read current received record',exact:true}).click();
    await expect(drawer(page).getByLabel('Reason for recording or correcting this receipt',{exact:true})).toBeEmpty();
    await review(page,'voided');await drawer(page).getByRole('button',{name:'Confirm received record',exact:true}).click();
    await expect(drawer(page)).toContainText('The receipt was recorded.');expect(state.posts.at(-1).data.target_operation_id).toBe(id(90));expect(state.errors).toEqual([]);
});
test('received recovery supports keyboard retry and 320px doubled-text reflow',async ({page}) => {
    const state = await prepareRecovery(page,'requested');state.failure = 503;await drawer(page).getByRole('button',{name:'Confirm received record',exact:true}).click();
    const retry = drawer(page).getByRole('button',{name:'Retry original request',exact:true}), size = await retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize));
    await page.setViewportSize({width:320,height:1000});await page.locator('html').evaluate(el => el.style.setProperty('font-size','200%','important'));
    await expect.poll(() => retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(size * 2);
    expect((await new AxeBuilder({page}).include('#record-drawer').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);await retry.scrollIntoViewIfNeeded();
    await page.screenshot({path:'/tmp/etsis-received-privacy-recovery-phone.png'});state.failure = null;await retry.press('Enter');await expect(retry).toHaveCount(0);expect(state.errors).toEqual([]);
});


test('saved received privacy lookup keeps unfinished review fields and supports enlarged keyboard access', async ({ page }) => {
    const state = await fixture(page), panel = drawer(page);
    await review(page, 'requested');
    await panel.getByRole('button',{name:'Confirm received record',exact:true}).click();
    await expect(panel).toContainText('Received directory restriction is recorded.');
    const command = state.posts.find(post => post.path.endsWith('/received/confirm/')).data;
    const evidence = panel.getByLabel('Private evidence reference',{exact:true});
    await evidence.fill('Fictional still-unfinished evidence');
    await panel.getByRole('button',{name:'Find saved received privacy decision',exact:true}).press('Enter');
    const input = panel.getByRole('textbox',{name:'Received privacy decision reference',exact:true});
    await expect(input).toBeFocused();
    await input.fill(id(99));await input.press('Enter');
    await expect(panel.getByRole('alert')).toContainText('Could not read a saved received decision');
    await input.fill(command.operation_id);await input.press('Enter');
    await expect(panel.getByRole('heading',{name:'Saved received privacy decision',exact:true})).toBeFocused();
    await expect(panel.getByRole('region',{name:'Find saved received privacy decision',exact:true}))
        .not.toContainText(command.reason);
    await expect(evidence).toHaveValue('Fictional still-unfinished evidence');
    expect(state.posts.filter(post => post.path.endsWith('/received/confirm/'))).toHaveLength(1);
    await page.setViewportSize({width:320,height:900});await page.addStyleTag({content:'html { font-size:200% }'});
    expect(await panel.evaluate(element => element.scrollWidth <= element.clientWidth + 1)).toBe(true);
    const scan = await new AxeBuilder({page}).include('#record-drawer').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
});

test('staff can review and retain the exact legacy restriction reference', async ({ page }) => {
    const reference = id(91);
    const state = await fixture(page, [reference, id(92)]);
    await page.setViewportSize({ width: 320, height: 780 });
    await page.locator('html').evaluate(element => element.style.setProperty('font-size', '200%', 'important'));
    const panel = drawer(page);
    await panel.getByRole('combobox', { name: 'Legacy restriction reference', exact: true }).selectOption(reference);
    await review(page);
    await expect(panel.getByRole("paragraph").filter({ hasText: reference })).toBeVisible();
    expect(await panel.evaluate(element => element.scrollWidth <= element.clientWidth + 1)).toBe(true);
    const accessibility = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(accessibility.violations).toEqual([]);
    await panel.getByRole('button', { name: 'Confirm received record', exact: true }).click();
    await expect(panel).toContainText('Received directory restriction is recorded.');
    expect(state.posts.filter(post => /\/(review|confirm)\/$/.test(post.path)).map(post => post.data.legacy_restriction_id))
        .toEqual([reference, reference]);
    expect(state.errors).toEqual([]);
});

test('staff verify a legacy hold decision separately from a student request', async ({ page }) => {
    const reference = id(91);
    const state = await fixture(page, [reference]);
    const panel = drawer(page);
    await panel.getByRole('combobox', { name: 'Receipt action', exact: true }).selectOption('hold_verified');
    await panel.getByRole('combobox', { name: 'Legacy restriction reference', exact: true }).selectOption(reference);
    await review(page);
    await panel.getByRole('button', { name: 'Confirm received record', exact: true }).click();
    await expect(panel).toContainText('Legacy hold decision verified');
    await expect(panel).toContainText('No received directory request is currently recorded.');
    expect(state.reviewedHolds).toEqual({ [reference]: '2026-08-10' });
    expect(state.errors).toEqual([]);
});
