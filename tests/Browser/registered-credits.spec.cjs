const part = { code: 'PART', label: 'Part time', min_credits_milli: 0 };
const full = { code: 'FULL', label: 'Full time', min_credits_milli: 4000 };
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction } = require('./support/workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
async function fixture(page, { readOnly = false, reject = false } = {}) {
    const calls = [], errors = [];
    const student = id(1), section = id(2), pursuit = id(3), program = id(4), term = id(5), enrollment = id(6);
    const base = `/sis/students/${student}/sections/${section}/enrollments/${enrollment}/registered-credits/`;
    let current = 3000, version = 0, prepared = null, rejected = !reject, operations = 0;
    const receipts = new Map();
    const view = () => ({ course_code: 'MATH.101', course_title: 'Fictional <b>Algebra</b>', term_code: '26/FA',
        original_registered_milli: 3000, current_registered_milli: current, awarded_attempted_milli: 3000,
        awarded_completed_milli: 0, expected_version: version, expected_position: version + 1, can_correct: true });
    const accept = data => {
        if (!receipts.has(data.operation_id)) {
            current = data.registered_milli; version++;
            receipts.set(data.operation_id, { operation_id: data.operation_id, first_version: data.expected_position + 1,
                last_version: data.expected_position + 1, event_ids: [id(100 + version)] });
        }
        return receipts.get(data.operation_id);
    };
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        calls.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/students/') result = { items: [{ id: student, person_id: id(10), given_name: 'Alex', family_name: 'Example', institutional_id: 'S-FICTIONAL', active: true }], next_after: null };
        else if (path === `/sis/students/${student}/record/`) result = { id: student, person_id: id(10), given_name: 'Alex', family_name: 'Example', active: true, institutional_id: 'S-FICTIONAL', primary_program: { id: program, code: 'BS.CS', title: 'Fictional computing' }, entry_term: { id: term, code: '26/FA' }, revision: 'student' };
        else if (path === `/sis/students/${student}/directory-privacy/`) result = { student_id: student, name: 'Alex Example',
            institutional_id: 'S-FICTIONAL', status: 'restricted', directory_sharing_restricted: false,
            as_of: '2026-08-10', timezone: 'UTC' };
        else if (path.endsWith('/programs/')) result = { items: [{ id: pursuit, program_id: program, program_code: 'BS.CS', program_title: 'Fictional computing', term_code: '26/FA', status: 'active', is_primary: true }], next_after: null };
        else if (path.endsWith('/load/terms/')) result = { student_id: student, pursuit_id: pursuit, search: data.search, after: data.after, for_records: !!data.for_records,
            items: [{ id: term, code: '26/FA', starts_on: '2026-08-01', ends_on: '2026-12-31' }], next_after: null };
        else if (path.endsWith('/load/review/')) result = { status: 'ready', student_id: student, pursuit_id: pursuit,
            term: { id: term, code: '26/FA', starts_on: '2026-08-01', ends_on: '2026-12-31' }, term_timing: 'current',
            reviewed_on: '2026-11-21', reviewed_at: '2026-11-21T12:00:00Z', basis: 'active_registered_credits', official: false,
            program: { code: 'BS.CS', title: 'Fictional computing' }, credits_milli: current,
            enrollment_count: 1, classification: current >= 4000 ? full : part,
            policy: { source: 'global', version_id: id(23), definition: { bands: [part, full] } },
            items: [{ enrollment_id: enrollment, section_id: section, course_code: 'MATH.101', course_title: 'Fictional <b>Algebra</b>', credits_milli: current }] };
        else if (path === base + 'view/') result = view();
        else if (path === base + 'review/') {
            prepared = { ...view(), ...data, reason: data.reason.trim(), operation_id: id(20 + ++operations), previous_registered_milli: current, review_token: `fictional-registered-credit-proof-${operations}` }; result = prepared;
        } else if (path === base + 'confirm/') {
            if (!rejected) { rejected = true; return route.fulfill({ status: 409, json: { error: 'Fictional registered-credit source conflict. Reload and review again.' } }); }
            result = accept(data);
        } else if (path === base + 'history/') result = { items: version ? [{ previous_registered_milli: 3000, registered_milli: current,
            version: version + 1, recorded_at: '2026-11-21T18:00:00Z', effective_at: '2026-11-21T18:00:00Z' }] : [], next_cursor: null };
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto(readOnly ? '/admin/student-read-fixture/' : '/admin/');
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.locator('#directory-search').fill('Alex'); await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
    await recordAction(page, 'Enrollment load');
    await page.getByRole('button', { name: 'Review enrollment load', exact: true }).click();
    await page.getByRole('button', { name: /26\/FA · 2026-08-01/ }).click();
    return { calls, errors, base, view, accept };
}
async function enter(page) {
    await page.getByRole('button', { name: 'Registered credits · MATH.101', exact: true }).click();
    await page.getByLabel('Corrected registered credits', { exact: true }).fill('4.5');
    await page.getByLabel('Reason and institutional evidence', { exact: true }).fill('Fictional documented registration evidence.');
    await page.getByRole('checkbox', { name: /I verified the institutional registration evidence/ }).check();
}

test('registered-credit review preserves drafts through history, revision and rejected confirmation before refreshing load', async ({ page }) => {
    const f = await fixture(page, { reject: true }); await enter(page);
    await page.getByRole('button', { name: 'Registered-credit history', exact: true }).click();
    await expect(page.getByText('No registered-credit corrections on this history page.', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Back to correction', exact: true }).click();
    await expect(page.getByLabel('Corrected registered credits', { exact: true })).toHaveValue('4.5');
    await expect(page.getByRole('checkbox', { name: /I verified the institutional registration evidence/ })).toBeChecked();
    await page.getByRole('button', { name: 'Review registered-credit correction', exact: true }).click();
    await page.getByRole('button', { name: 'Revise correction', exact: true }).click();
    await expect(page.getByLabel('Reason and institutional evidence', { exact: true })).toHaveValue('Fictional documented registration evidence.');
    await page.setViewportSize({ width: 375, height: 812 });
    expect((await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations.map(v => v.id)).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole('button', { name: 'Review registered-credit correction', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm registered-credit correction', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('This review is no longer current');
    await expect(page.getByRole('button', { name: 'Confirm registered-credit correction', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Reload registered-credit evidence', exact: true }).click();
    await expect(page.getByLabel('Corrected registered credits', { exact: true })).toHaveValue('4.5');
    await page.getByRole('button', { name: 'Review registered-credit correction', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm registered-credit correction', exact: true }).click();
    await page.getByRole('button', { name: 'Refresh enrollment load', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('4.5 registered credits · Full time');
    await page.getByRole('button', { name: 'Registered credits · MATH.101', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Original registered credits: 3. Current accepted registered credits: 4.5.');
    await expect(page.locator('#drawer-body')).toContainText('Awarded attempted credits: 3');
    await page.getByRole('button', { name: 'Registered-credit history', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('3 → 4.5 registered credits');
    expect(await page.locator('#drawer-body b').count()).toBe(0);
    expect(f.calls.filter(c => c.path === f.base + 'confirm/').every(c => c.data.registered_milli === 4500 && c.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('student-read permission does not expose registered-credit correction controls', async ({ page }) => {
    const f = await fixture(page, { readOnly: true });
    await expect(page.locator('#drawer-body')).toContainText('3 registered credits');
    await expect(page.getByRole('button', { name: 'Registered credits · MATH.101', exact: true })).toHaveCount(0);
    expect(f.calls.some(c => c.path.includes('/registered-credits/'))).toBe(false);
    expect(f.errors).toEqual([]);
});

test('registered-credit review locks input until the reviewed facts arrive and revision retains the draft', async ({ page }) => {
    const f = await fixture(page); await enter(page);
    let release, started;
    const waiting = new Promise(resolve => { release = resolve; }), pending = new Promise(resolve => { started = resolve; });
    await page.route(`**${f.base}review/`, async route => { started(); await waiting; await route.fallback(); });
    await page.getByRole('button', { name: 'Review registered-credit correction', exact: true }).click(); await pending;
    await expect(page.getByLabel('Reason and institutional evidence', { exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Corrected registered credits', { exact: true })).toHaveCount(0);
    const received = page.waitForResponse(response => new URL(response.url()).pathname === f.base + 'review/');
    release(); await received;
    await expect(page.getByRole('button', { name: 'Confirm registered-credit correction', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Revise correction', exact: true }).click();
    await expect(page.getByLabel('Reason and institutional evidence', { exact: true })).toHaveValue('Fictional documented registration evidence.');
    expect(f.calls.some(c => c.path === f.base + 'confirm/')).toBe(false);
    expect(f.errors).toEqual([]);
});

test('a late registered-credit confirmation cannot replace a newer task', async ({ page }) => {
    const f = await fixture(page); await enter(page);
    await page.getByRole('button', { name: 'Review registered-credit correction', exact: true }).click();
    let release, started;
    const waiting = new Promise(resolve => { release = resolve; }), pending = new Promise(resolve => { started = resolve; });
    await page.route(`**${f.base}confirm/`, async route => { started(); await waiting; await route.fallback(); });
    await page.getByRole('button', { name: 'Confirm registered-credit correction', exact: true }).click(); await pending;
    await expect(page.getByRole('button', { name: 'Revise correction', exact: true })).toBeDisabled();
    await page.locator('#drawer-body').evaluate(body => {
        const replacement = document.createElement('p'); replacement.id = 'newer-academic-task';
        replacement.textContent = 'Fictional newer task retained.'; body.replaceChildren(replacement);
    });
    const received = page.waitForResponse(response => new URL(response.url()).pathname === f.base + 'confirm/');
    release(); await received;
    await expect(page.locator('#newer-academic-task')).toHaveText('Fictional newer task retained.');
    await expect(page.getByRole('button', { name: 'Refresh enrollment load', exact: true })).toHaveCount(0);
    expect(f.calls.filter(call => call.path === f.base + 'view/')).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

async function reviewed(page) {
    const f = await fixture(page); await enter(page);
    await page.getByRole('button', { name: 'Review registered-credit correction', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm registered-credit correction', exact: true })).toBeEnabled();
    return f;
}
async function cleared(page) {
    await expect(page.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    expect(await page.locator('#drawer-body').innerText()).not.toMatch(/Fictional documented|Fictional <b>|→|Original registered credits:/);
    await expect(page.getByRole('button', { name: 'Confirm registered-credit correction', exact: true })).toHaveCount(0);
}
for (const amount of ['', '0']) test(`evidence recovery retains the raw ${amount === '' ? 'empty' : 'zero'} quantity, reason and acknowledgement`, async ({ page }) => {
    const f = await fixture(page); await enter(page);
    await page.getByLabel('Corrected registered credits', { exact: true }).fill(amount);
    let reads = 0;
    await page.route(`**${f.base}view/`, route => ++reads === 1
        ? route.fulfill({ status: 503, json: { error: 'Fictional source outage.' } }) : route.fallback());
    await page.getByRole('button', { name: 'Reload registered-credit evidence', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry registered-credit read', exact: true })).toBeEnabled();
    await page.getByRole('button', { name: 'Retry registered-credit read', exact: true }).press('Enter');
    await expect(page.getByLabel('Corrected registered credits', { exact: true })).toHaveValue(amount);
    await expect(page.getByLabel('Reason and institutional evidence', { exact: true })).toHaveValue('Fictional documented registration evidence.');
    await expect(page.getByRole('checkbox', { name: /I verified/ })).toBeChecked();
    expect(f.calls.filter(call => call.path.endsWith('/confirm/'))).toHaveLength(0); expect(f.errors).toEqual([]);
});

test('empty history pages retain opaque cursors through failures, draft returns and previous-page navigation', async ({ page }) => {
    const f = await fixture(page); await enter(page); const cursors = []; let fail = true;
    const cursor = 'fictional+opaque/retained=head==';
    await page.route(`**${f.base}history/`, route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')); cursors.push(data.cursor);
        if (data.cursor === cursor && fail) { fail = false; return route.fulfill({ status: 503, json: {} }); }
        return route.fulfill({ json: { items: [], next_cursor: data.cursor === null ? cursor : null } });
    });
    await page.getByRole('button', { name: 'Registered-credit history', exact: true }).click();
    await page.getByRole('button', { name: 'More credit history', exact: true }).click();
    await page.getByRole('button', { name: 'Retry registered-credit read', exact: true }).click();
    await page.getByRole('button', { name: 'Back to correction', exact: true }).click();
    await expect(page.getByLabel('Corrected registered credits', { exact: true })).toHaveValue('4.5');
    await page.getByRole('button', { name: 'Registered-credit history', exact: true }).click();
    await page.getByRole('button', { name: 'Previous credit history page', exact: true }).click();
    await expect(page.getByRole('button', { name: 'More credit history', exact: true })).toBeEnabled();
    expect(cursors).toEqual([null, cursor, cursor, cursor, null]); expect(f.errors).toEqual([]);
});

test('a failed correction review retries the same source and draft without a confirmation', async ({ page }) => {
    const f = await fixture(page); await enter(page); let fail = true; const attempts = [];
    await page.route(`**${f.base}review/`, route => {
        attempts.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
        if (fail) { fail = false; return route.fulfill({ status: 503, json: {} }); } return route.fallback();
    });
    await page.getByRole('button', { name: 'Review registered-credit correction', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry registered-credit review', exact: true })).toBeEnabled();
    await page.getByRole('button', { name: 'Retry registered-credit review', exact: true }).press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm registered-credit correction', exact: true })).toBeEnabled();
    expect(attempts).toHaveLength(2); expect(attempts[1]).toEqual(attempts[0]);
    expect(f.calls.filter(call => call.path.endsWith('/confirm/'))).toHaveLength(0);
    await page.getByRole('button', { name: 'Revise correction', exact: true }).click();
    await expect(page.getByLabel('Corrected registered credits', { exact: true })).toHaveValue('4.5'); expect(f.errors).toEqual([]);
});

for (const phase of ['view', 'review', 'history', 'confirm']) test(`denied registered-credit ${phase} clears private details and retained controls`, async ({ page }) => {
    const f = phase === 'confirm' ? await reviewed(page) : await fixture(page);
    if (phase !== 'confirm') await enter(page);
    await page.route(`**${f.base}${phase}/`, route => route.fulfill({ status: 403, json: { error: 'Fictional revoked duty.' } }));
    const label = { view: 'Reload registered-credit evidence', review: 'Review registered-credit correction', history: 'Registered-credit history', confirm: 'Confirm registered-credit correction' }[phase];
    await page.getByRole('button', { name: label, exact: true }).click(); await cleared(page); expect(f.errors).toEqual([]);
});
for (const [name, change] of [
    ['negative version', data => { data.expected_version = -1; }],
    ['unknown quantity allowed', data => { data.current_registered_milli = null; }],
    ['missing award', data => { delete data.awarded_attempted_milli; }],
]) test(`malformed current evidence with ${name} fails closed`, async ({ page }) => {
    const f = await fixture(page); const data = f.view(); change(data);
    await page.route(`**${f.base}view/`, route => route.fulfill({ json: data }));
    await page.getByRole('button', { name: 'Registered credits · MATH.101', exact: true }).click(); await cleared(page);
    expect(f.calls.filter(call => call.path.endsWith('/confirm/'))).toHaveLength(0); expect(f.errors).toEqual([]);
});
for (const key of ['expected_position', 'current_registered_milli', 'registered_milli', 'reason']) test(`review mismatched ${key} cannot authorize a correction`, async ({ page }) => {
    const f = await fixture(page); await enter(page);
    await page.route(`**${f.base}review/`, async route => {
        const input = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        const data = { ...f.view(), ...input, operation_id: id(999), previous_registered_milli: f.view().current_registered_milli, review_token: 'fictional-proof' };
        data[key] = key === 'reason' ? 'Fictional other draft.' : data[key] + 1;
        await route.fulfill({ json: data });
    });
    await page.getByRole('button', { name: 'Review registered-credit correction', exact: true }).click(); await cleared(page);
    expect(f.calls.filter(call => call.path.endsWith('/confirm/'))).toHaveLength(0); expect(f.errors).toEqual([]);
});
for (const key of ['operation_id', 'first_version', 'last_version', 'event_ids']) test(`a mismatched correction receipt ${key} cannot report success`, async ({ page }) => {
    const f = await reviewed(page);
    await page.route(`**${f.base}confirm/`, async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        const data = { ...f.accept(command) };
        data[key] = key === 'operation_id' ? id(999) : key === 'event_ids' ? [] : data[key] + 1;
        await route.fulfill({ json: data });
    });
    await page.getByRole('button', { name: 'Confirm registered-credit correction', exact: true }).click(); await cleared(page);
    await expect(page.getByRole('button', { name: 'Refresh enrollment load', exact: true })).toHaveCount(0); expect(f.errors).toEqual([]);
});

test('lost accepted reply locks dismissal and navigation, retries exactly, and keeps current evidence reads separate', async ({ page }) => {
    const f = await reviewed(page); let first = true; const commands = [];
    await page.route(`**${f.base}confirm/`, async route => {
        commands.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
        if (first) { first = false; f.accept(commands[0]); return route.abort('failed'); } return route.fallback();
    });
    await page.getByRole('button', { name: 'Confirm registered-credit correction', exact: true }).press('Enter');
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    for (const label of ['Revise correction', 'Reload registered-credit evidence', 'Back to enrollment load']) await expect(page.getByRole('button', { name: label, exact: true })).toBeDisabled();
    await page.keyboard.press('Escape'); await page.locator('#record-drawer .btn-close').click(); await expect(retry).toBeVisible();
    await page.locator('.workspace-nav-link[data-workspace="courses"]').evaluate(link => link.click()); await expect(retry).toBeVisible();
    const normalFont = await retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize));
    await page.setViewportSize({ width: 320, height: 1000 }); await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await expect.poll(() => retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(normalFont * 1.95);
    await retry.focus(); await retry.scrollIntoViewIfNeeded(); await expect(retry).toBeFocused();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    await page.locator('#record-drawer').screenshot({ path: '/tmp/etsis-registered-credit-recovery-phone.png' });
    await retry.press('Enter'); await expect(page.locator('#drawer-body')).toContainText('This result confirms the original correction.');
    expect(commands).toHaveLength(2); expect(commands[1]).toEqual(commands[0]);
    expect(f.calls.filter(call => call.path === f.base + 'view/')).toHaveLength(1);
    await page.route(`**${f.base}view/`, route => route.fulfill({ status: 503, json: {} }));
    await page.getByRole('button', { name: 'Review current registered credits', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry registered-credit read', exact: true })).toBeEnabled();
    expect(commands).toHaveLength(2); expect(f.errors).toEqual([]);
});

for (const invalid of ['cycle', 'oversized', 'missing effective time']) test(`invalid registered-credit history ${invalid} clears the private surface`, async ({ page }) => {
    const f = await fixture(page); await enter(page);
    await page.route(`**${f.base}history/`, route => route.fulfill({ json: {
        items: invalid === 'missing effective time' ? [{ version: 1, previous_registered_milli: 3000, registered_milli: 4500, recorded_at: '2026-12-06T12:00:00Z' }] : [],
        next_cursor: invalid === 'cycle' ? 'same' : invalid === 'oversized' ? 'x'.repeat(8193) : null,
    } }));
    await page.getByRole('button', { name: 'Registered-credit history', exact: true }).click();
    if (invalid === 'cycle') await page.getByRole('button', { name: 'More credit history', exact: true }).click();
    await cleared(page); expect(f.errors).toEqual([]);
});

test('an older history reply and reattached editor cannot replace or submit a newer read failure', async ({ page }) => {
    const f = await fixture(page); await enter(page);
    await page.getByLabel('Corrected registered credits', { exact: true }).evaluate(el => { window.retainedCreditForm = el.form; });
    let release, started; const held = new Promise(resolve => { release = resolve; }), pending = new Promise(resolve => { started = resolve; });
    await page.route(`**${f.base}history/`, async route => { started(); await held; await route.fulfill({ json: { items: [], next_cursor: null } }); });
    await page.getByRole('button', { name: 'Registered-credit history', exact: true }).click(); await pending;
    await page.route(`**${f.base}view/`, route => route.fulfill({ status: 403, json: {} }));
    await page.getByRole('button', { name: 'Back to correction', exact: true }).click();
    await page.getByRole('button', { name: 'Reload registered-credit evidence', exact: true }).click(); await cleared(page);
    const response = page.waitForResponse(r => r.url().endsWith(f.base + 'history/')); release(); await (await response).finished();
    await page.evaluate(() => { const form = window.retainedCreditForm; document.querySelector('#drawer-body').append(form); form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })); form.remove(); });
    await cleared(page); expect(f.calls.filter(call => call.path.endsWith('/review/') && call.path.includes('/registered-credits/'))).toHaveLength(0); expect(f.errors).toEqual([]);
});

test('history stops at fifty manual pages without requesting an unbounded continuation', async ({ page }) => {
    const f = await fixture(page); await enter(page); const cursors = [];
    await page.route(`**${f.base}history/`, route => {
        cursors.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')).cursor);
        return route.fulfill({ json: { items: [], next_cursor: `fictional-page-${cursors.length}` } });
    });
    await page.getByRole('button', { name: 'Registered-credit history', exact: true }).click();
    for (let index = 0; index < 49; index++) {
        await page.getByRole('button', { name: 'More credit history', exact: true }).click();
        await expect.poll(() => cursors.length).toBe(index + 2);
        await expect(page.getByRole('heading', { name: 'Registered-credit history', exact: true })).toBeFocused();
    }
    await page.getByRole('button', { name: 'More credit history', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('new bounded read'); expect(cursors).toHaveLength(50);
    await page.getByRole('button', { name: 'Back to correction', exact: true }).click();
    await expect(page.getByLabel('Corrected registered credits', { exact: true })).toBeFocused(); expect(f.errors).toEqual([]);
});

test('unknown earlier quantities remain a blocked resolution with readable history and no inferred editor', async ({ page }) => {
    const f = await fixture(page);
    await page.route(`**${f.base}view/`, route => route.fulfill({ json: { ...f.view(), current_registered_milli: null, original_registered_milli: null, can_correct: false } }));
    await page.getByRole('button', { name: 'Registered credits · MATH.101', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Original registered credits: Not recorded. Current accepted registered credits: Not recorded.');
    await expect(page.getByLabel('Corrected registered credits', { exact: true })).toHaveCount(0);
    await expect(page.getByRole('heading', { name: 'Correct registered credits', exact: true })).toBeFocused();
    await page.getByRole('button', { name: 'Registered-credit history', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('No registered-credit corrections');
    expect(f.calls.some(call => call.path.endsWith('/registered-credits/review/'))).toBe(false); expect(f.errors).toEqual([]);
});

for (const phase of ['view', 'review', 'history']) test(`closing a pending ${phase} retires its reply and retained controls`, async ({ page }) => {
    const f = await fixture(page); if (phase !== 'view') await enter(page);
    let release, started; const held = new Promise(resolve => { release = resolve; }), pending = new Promise(resolve => { started = resolve; });
    await page.route(`**${f.base}${phase}/`, async route => { started(); await held; await route.fallback(); });
    const label = { view: 'Registered credits · MATH.101', review: 'Review registered-credit correction', history: 'Registered-credit history' }[phase];
    await page.getByRole('button', { name: label, exact: true }).click(); await pending;
    await page.locator('#record-drawer .btn-close').click(); await expect(page.locator('#record-drawer')).toBeHidden();
    const response = page.waitForResponse(r => r.url().endsWith(f.base + phase + '/')); release(); await (await response).finished();
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    expect(await page.locator('.registered-credit-correction').evaluateAll(roots => roots.every(root => root.textContent === ''))).toBe(true);
    expect(f.calls.some(call => call.path.endsWith('/registered-credits/confirm/'))).toBe(false); expect(f.errors).toEqual([]);
});
