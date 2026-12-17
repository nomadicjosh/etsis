const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
const person = id(1), student = id(2);
const region = page => page.getByRole('region', { name: 'Your directory-information choice', exact: true });

async function fixture(page, options = {}) {
    const state = { choice: 'none_recorded', version: 0, reads: 0, writes: [], errors: [], failure: null,
        readFailure: null, legacy: options.legacy || 'none_recorded', hold: null };
    page.on('pageerror', error => state.errors.push(error.message));
    await page.route('**/portal/api/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        let data = {};
        if (path === '/portal/api/profile-context/') data = {
            person: { id: person, given_name: 'Fictional', family_name: 'Student', institutional_id: 'F-ONLY' },
            contact: { preferred_name: '', phone: '', address: '', version: 0 },
            students: options.prospect ? [] : [{ id: student, enrollments: [], active: 1 }],
            applications: [], restrictions: [], accounts: [], news: [], transcript_requests: [], request_id: id(3),
        };
        else if (path === '/portal/api/emergency-contacts/') data = { person_id: person, contacts: [], version: 0 };
        else if (path.startsWith('/portal/api/directory-privacy/receipts/')) {
            const accepted = state.accepted?.get(path.split('/').at(-2));
            if (!accepted) return route.fulfill({status:404,json:{}});
            data = state.lookupMismatch ? { ...accepted, student_id: id(99) } : accepted;
        }
        else if (path === '/portal/api/directory-privacy/') {
            if (req.method() === 'POST') {
                const command = JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json'));
                expect(req.headers()['x-csrf-token']).toBe('fictional-test-token');
                state.writes.push(command);
                if (state.hold) await state.hold;
                if (state.failure) return route.fulfill({ status: state.failure,
                    json: { error: 'Fictional private upstream detail <script>must not appear</script>' } });
                state.accepted ||= new Map();
                if (state.accepted.has(command.operation_id)) return route.fulfill({json:state.accepted.get(command.operation_id)});
                state.choice = command.action; state.version = command.version + 1;
                data = { person_id: state.receiptMismatch ? id(99) : person, student_id: student, operation_id: command.operation_id,
                    action: command.action, version: command.version + 1, effective_at: '2026-12-02T12:00:00-08:00' };
                if (!state.receiptMismatch) state.accepted.set(command.operation_id,data);
                await state.afterCommit?.(command);
            } else {
                state.reads++;
                if (state.readHold) await state.readHold;
                if (state.readFailure) return route.fulfill({ status: state.readFailure,
                    json: { error: 'Fictional private upstream read detail' } });
                data = { person_id: state.mismatch ? id(99) : person, student_id: student, identity_version: 0,
                    version: state.version, operation_id: id(10 + state.reads), legacy_revision: 'a'.repeat(64),
                    choice: state.choice, effective_at: state.version ? '2026-12-02T12:00:00-08:00' : null,
                    can_request: state.choice !== 'requested', can_rescind: state.choice === 'requested',
                    external_status: state.external || 'none_recorded',
                    legacy_status: state.legacy, legacy_review_required: options.unverified ?? state.legacy === 'needs_review',
                    directory_sharing_restricted: true };
            }
        }
        await route.fulfill({ json: data, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/portal/student/profile/');
    if (!options.prospect) await expect(region(page)).toContainText('no recorded online');
    expect(state.errors).toEqual([]);
    return state;
}

async function choose(page, rescind = false) {
    const panel = region(page);
    await panel.getByRole('button', { name: rescind ? 'Rescind my online request' : 'Request directory restriction', exact: true }).click();
    await expect(panel.getByRole('checkbox')).toBeFocused();
    await panel.getByRole('checkbox').check();
    return panel.getByRole('button', { name: rescind ? 'Confirm rescission of my online request' : 'Confirm directory restriction', exact: true });
}

test('the actual profile supports deliberate request and rescission with private refreshed status and narrow access', async ({ page }) => {
    const state = await fixture(page);
    await expect(region(page)).toContainText('not evidence of a student request');
    await region(page).getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await region(page).getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    expect(state.writes).toHaveLength(0);
    await region(page).getByRole('checkbox').check();
    await region(page).getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    await expect(region(page)).toContainText('Your online directory-information restriction is recorded.');
    await expect(region(page).locator('[role=status],[role=alert]').first()).toBeFocused();
    await (await choose(page, true)).click();
    await expect(region(page)).toContainText('You rescinded your online');
    expect(state.writes.map(value => value.action)).toEqual(['requested', 'rescinded']);
    expect(state.writes.every(value => value.confirmed && value.person_id === person && value.student_id === student)).toBe(true);
    expect(state.writes[1].operation_id).not.toBe(state.writes[0].operation_id);
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html {font-size:200%}' });
    const result = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(state.errors).toEqual([]);
});

test('an online rescission retains the notice for a separate registrar restriction', async ({ page }) => {
    const state = await fixture(page, { legacy: 'needs_review' });
    await expect(region(page)).toContainText('An earlier directory record needs review');
    await (await choose(page)).click();
    await expect(region(page)).toContainText('restriction is recorded');
    await (await choose(page, true)).click();
    await expect(region(page)).toContainText('You rescinded your online');
    await expect(region(page)).toContainText('will not change that earlier record');
    expect(state.errors).toEqual([]);
});

test('received-request status stays separate from online choices and exposes no private staff references', async ({ page }) => {
    const state = await fixture(page); state.external = 'requested';
    await region(page).getByRole('button', { name: 'Refresh privacy status', exact: true }).click();
    await expect(region(page)).toContainText('recorded a request received outside this portal');
    await (await choose(page)).click();
    await expect(region(page)).toContainText('restriction is recorded');
    await (await choose(page, true)).click();
    await expect(region(page)).toContainText('You rescinded your online');
    await expect(region(page)).toContainText('Your online choice does not remove it');
    state.external = 'rescinded';
    await region(page).getByRole('button', { name: 'Refresh privacy status', exact: true }).click();
    await expect(region(page)).toContainText('most recent request received outside this portal is recorded as rescinded');
    await expect(region(page)).not.toContainText('Private evidence reference');
    expect(state.errors).toEqual([]);
});

test('uncertain submissions retain the exact command for an explicit retry', async ({ page }) => {
    const state = await fixture(page); state.failure = 503;
    await (await choose(page)).click();
    await expect(region(page)).toContainText('result is uncertain');
    await expect(region(page).getByRole('checkbox')).toBeDisabled();
    const original = state.writes[0]; state.failure = null;
    await region(page).getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(region(page)).toContainText('restriction is recorded');
    expect(state.writes).toEqual([original, original]);
    await expect(region(page)).not.toContainText('upstream detail');
});

for (const status of [409, 422, 403, 404]) test(`choice failure ${status} clears invalid or denied confirmation with local focus`, async ({ page }) => {
    const state = await fixture(page); state.failure = status;
    await (await choose(page)).click();
    await expect(region(page)).toContainText(status < 409 ? 'unavailable to this account' : 'Privacy records changed');
    await expect(region(page).getByRole('checkbox')).toHaveCount(0);
    await expect(region(page).locator('[role=status],[role=alert]').first()).toBeFocused();
    await expect(region(page)).not.toContainText('upstream detail');
    if (status >= 409) {
        state.failure = null;
        await region(page).getByRole('button', { name: 'Refresh privacy status', exact: true }).click();
        await (await choose(page)).click();
        await expect(region(page)).toContainText('restriction is recorded');
        expect(state.writes[1].operation_id).not.toBe(state.writes[0].operation_id);
    }
});

test('refresh denial removes previously shown choice and mismatched owner responses remain unavailable', async ({ page }) => {
    const state = await fixture(page); state.readFailure = 403;
    await region(page).getByRole('button', { name: 'Refresh privacy status', exact: true }).click();
    await expect(region(page)).toContainText('unavailable to this account');
    await expect(region(page)).not.toContainText('no recorded online');
    state.readFailure = null; state.mismatch = true;
    await region(page).getByRole('button', { name: 'Refresh privacy status', exact: true }).click();
    await expect(region(page)).toContainText('unavailable to this account');
    await expect(region(page).getByRole('button', { name: 'Request directory restriction', exact: true })).toHaveCount(0);
});

test('a prospect does not receive a student privacy-election control', async ({ page }) => {
    const state = await fixture(page, { prospect: true });
    await expect(region(page)).toHaveCount(0);
    expect(state.reads).toBe(0);
});

for (const failure of [null, 403]) test(`a detached ${failure || 'successful'} choice reply cannot restore a privacy panel`, async ({ page }) => {
    const state = await fixture(page);
    let release; state.hold = new Promise(resolve => { release = resolve; });
    await (await choose(page)).click();
    await expect.poll(() => state.writes.length).toBe(1);
    await region(page).evaluate(panel => panel.remove());
    const finished = page.waitForEvent('requestfinished', { predicate: request =>
        request.method() === 'POST' && new URL(request.url()).pathname === '/portal/api/directory-privacy/' });
    state.failure = failure; release();
    await finished;
    await expect(region(page)).toHaveCount(0);
    expect(state.errors).toEqual([]);
});

test('both confirmation screens reflow at 320 pixels and doubled text with keyboard completion', async ({ page }) => {
    await fixture(page);
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html {font-size:200%}' });
    for (const rescind of [false, true]) {
        const confirm = await choose(page, rescind);
        const result = await new AxeBuilder({ page }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
        expect(result.violations).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        await confirm.focus(); await page.keyboard.press('Enter');
        await expect(region(page)).toContainText(rescind ? 'You rescinded your online' : 'restriction is recorded');
    }
});

test('a mismatched accepted receipt remains uncertain and never confirms another person choice', async ({ page }) => {
    const state = await fixture(page); state.receiptMismatch = true;
    await (await choose(page)).click();
    await expect(region(page)).toContainText('result is uncertain');
    await expect(region(page)).not.toContainText('Your online directory-information restriction is recorded.');
    const original = state.writes[0]; state.receiptMismatch = false;
    await region(page).getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(region(page)).toContainText('restriction is recorded');
    expect(state.writes).toEqual([original, original]);
});

async function recoveryChoice(page,rescind) {
    const state = await fixture(page);
    if (rescind) {await (await choose(page)).click();await expect(region(page)).toContainText('restriction is recorded');}
    return {state,confirm:await choose(page,rescind)};
}
for (const rescind of [false,true]) {
    for (const accepted of [false,true]) test(`${rescind ? 'rescission' : 'request'} protects its original command through ${accepted ? 'later choice and failed current read' : 'unknown submission'}`,async ({page}) => {
        const {state,confirm} = await recoveryChoice(page,rescind);
        if (accepted) state.afterCommit = () => {state.readFailure = 409;state.choice = rescind ? 'requested' : 'rescinded';state.version++;};
        else state.failure = 503;
        const writes = state.writes.length;await confirm.click();const retry = region(page).getByRole('button',{name:'Retry original request',exact:true});
        await expect(retry).toBeEnabled();await expect(region(page).getByRole('checkbox')).toBeDisabled();
        await expect(region(page).getByRole('button',{name:'Refresh privacy status',exact:true})).toBeDisabled();
        await expect(region(page).getByRole('button',{name:'Cancel this choice',exact:true})).toBeDisabled();
        const url = page.url();await page.getByRole('navigation',{name:'Campus services'}).getByRole('link',{name:'Applications',exact:true}).click();expect(page.url()).toBe(url);
        await expect(region(page).getByRole('alert')).toBeFocused();state.failure = null;state.readFailure = null;
        await retry.press('Enter');await expect(retry).toHaveCount(0);
        await expect(region(page)).toContainText(accepted ? rescind ? 'restriction is recorded' : 'You rescinded your online' : rescind ? 'You rescinded your online' : 'restriction is recorded');
        expect(state.writes.slice(writes)).toHaveLength(2);expect(state.writes.at(-1)).toEqual(state.writes.at(-2));
        expect(state.errors).toEqual([]);
    });
    for (const denied of [403,404]) test(`${rescind ? 'rescission' : 'request'} clears private choices on required current-read ${denied}`,async ({page}) => {
        const {state,confirm} = await recoveryChoice(page,rescind);state.afterCommit = () => {state.readFailure = denied;};await confirm.click();
        await expect(region(page)).toContainText('unavailable to this account');await expect(region(page).locator('input')).toHaveCount(0);
        await expect(region(page).getByRole('button',{name:'Retry original request',exact:true})).toHaveCount(0);
        await expect(region(page).locator('[role=alert]')).toBeFocused();expect(state.errors).toEqual([]);
    });
}
test('privacy recovery remains keyboard accessible at 320px and measured doubled text',async ({page}) => {
    const {state,confirm} = await recoveryChoice(page,false);state.failure = 503;await confirm.click();
    const retry = region(page).getByRole('button',{name:'Retry original request',exact:true});const size = await retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize));
    await page.setViewportSize({width:320,height:1000});await page.locator('html').evaluate(el => el.style.setProperty('font-size','200%','important'));
    await expect.poll(() => retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(size * 2);
    expect((await new AxeBuilder({page}).include('main').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);await retry.scrollIntoViewIfNeeded();
    await page.screenshot({path:'/tmp/etsis-owner-privacy-recovery-phone.png'});state.failure = null;await retry.press('Enter');await expect(retry).toHaveCount(0);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);expect(state.errors).toEqual([]);
});


test('saved online choice is keyboard readable at narrow width and a mismatched receipt clears private content', async ({ page }) => {
    const state = await fixture(page);
    await (await choose(page)).click();
    await expect(region(page)).toContainText('restriction is recorded');
    const reference = state.writes[0].operation_id;
    const find = region(page).getByRole('button', {name:'Find your saved online privacy choice',exact:true});
    const input = region(page).getByRole('textbox', {name:'Online privacy choice reference',exact:true});
    await find.press('Enter');await expect(input).toBeFocused();
    await input.fill(reference);await input.press('Enter');
    await expect(region(page).getByRole('heading', {name:'Saved online privacy choice',exact:true})).toBeFocused();
    await page.setViewportSize({ width:320, height:900 });
    await page.addStyleTag({ content:'html {font-size:200%}' });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    const scan = await new AxeBuilder({page}).include('main').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    await region(page).getByRole('button',{name:'Refresh privacy status',exact:true}).click();
    await find.click();state.lookupMismatch = true;
    await input.fill(reference);await input.press('Enter');
    await expect(region(page).getByRole('alert')).toContainText('Your directory-privacy record is unavailable to this account');
    await expect(input).toHaveCount(0);
    await expect(region(page)).not.toContainText(reference);
    expect(state.writes).toHaveLength(1);
});

test('a verified separate restriction and missing earlier evidence remain visible together', async ({ page }) => {
    const state = await fixture(page, { legacy: 'restricted', unverified: true });
    await expect(region(page)).toContainText('A separate directory restriction is active');
    await expect(region(page)).toContainText('An earlier directory record needs review');
    expect(state.writes).toEqual([]);
    expect(state.errors).toEqual([]);
});
