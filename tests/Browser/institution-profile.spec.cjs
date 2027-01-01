const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;

async function setup(page, options = {}) {
    const calls = [], errors = [];
    let profile = { name: options.name ?? '', version: options.version ?? 0, updated_at: options.updated ?? null, maximum: 120,
        notify_new_browser: options.browser ?? true, notify_sign_in_access: options.access ?? true,
        moodle_hide_restricted_contact: options.moodle ?? true,
        enrollment_verification_enabled: options.verification ?? true, enrollment_verification_note: options.note ?? '', note_maximum: 500 };
    page.on('pageerror', e => errors.push(e.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : null;
        calls.push({ path, method: req.method(), data, csrf: req.headers()['x-csrf-token'] });
        if (path === '/sis/ui/institution/profile/' && req.method() === 'GET') return route.fulfill({ json: profile });
        if (path === '/sis/ui/institution/security-notices/') {
            if (options.denied) return route.fulfill({ status: 403, json: { error: 'FICTIONAL PRIVATE DETAIL' } });
            if (options.stale) return route.fulfill({ status: 409, json: {} });
            profile = { ...profile, notify_new_browser: data.notify_new_browser, notify_sign_in_access: data.notify_sign_in_access,
                version: profile.version + 1, updated_at: '2026-08-10T17:00:00Z' };
            return route.fulfill({ json: profile });
        }
        if (path === '/sis/ui/institution/moodle-privacy/') {
            if (options.denied) return route.fulfill({ status: 403, json: { error: 'FICTIONAL PRIVATE DETAIL' } });
            if (options.stale) return route.fulfill({ status: 409, json: {} });
            profile = { ...profile, moodle_hide_restricted_contact: data.moodle_hide_restricted_contact,
                version: profile.version + 1, updated_at: '2026-08-10T17:00:00Z' };
            return route.fulfill({ json: profile });
        }
        if (path === '/sis/ui/institution/enrollment-verification/') {
            if (options.denied) return route.fulfill({ status: 403, json: { error: 'FICTIONAL PRIVATE DETAIL' } });
            if (options.stale) return route.fulfill({ status: 409, json: {} });
            profile = { ...profile, enrollment_verification_enabled: data.enrollment_verification_enabled,
                enrollment_verification_note: data.note, version: profile.version + 1, updated_at: '2026-08-10T17:00:00Z' };
            return route.fulfill({ json: profile });
        }
        if (path === '/sis/ui/institution/profile/') {
            if (options.denied) return route.fulfill({ status: 403, json: { error: 'FICTIONAL PRIVATE DETAIL' } });
            if (options.stale) return route.fulfill({ status: 409, json: {} });
            if (options.invalid) return route.fulfill({ status: 422, json: { errors: [{ field: 'name', message: 'x' }] } });
            profile = { ...profile, name: data.name, version: profile.version + 1, updated_at: '2026-08-10T17:00:00Z' };
            return route.fulfill({ json: profile });
        }
        await route.fulfill({ json: path === '/sis/ui/metrics/' ? { cards: [], intake: [], pipeline: [], queue: [] } : {} });
    });
    await page.goto('/admin/workspace/institution/');
    await expect(page.getByRole('heading', { name: 'Institution settings', level: 1 })).toBeVisible();
    return { calls, errors };
}
async function accessible(page) {
    const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations.map(v => ({ id: v.id, nodes: v.nodes.map(n => n.target) }))).toEqual([]);
    const layout = await page.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth }));
    expect(layout.scroll).toBeLessThanOrEqual(layout.width);
}
const field = page => page.getByRole('textbox', { name: 'Institution name', exact: true });
const status = page => page.locator('#institution-profile-status');

test('an administrator names the institution once, with CSRF, and the saved name is announced', async ({ page }) => {
    const f = await setup(page);
    await expect(page.locator('#institution-profile-content')).toContainText('No institution name is saved.');
    await expect(field(page)).toHaveAttribute('maxlength', '120');
    await expect(field(page)).toHaveAttribute('aria-describedby', 'institution-profile-help');
    await accessible(page);
    await field(page).fill('  Fictional   Harbor College ');
    await page.getByRole('button', { name: 'Save institution name' }).click();
    await expect(status(page)).toHaveText('The institution name was saved.');
    await expect(status(page)).toBeFocused();
    await expect(page.locator('#institution-profile-summary')).toHaveText('Saved name: Fictional Harbor College');
    await expect(page.locator('#institution-profile-content')).toContainText('Last saved');
    const writes = f.calls.filter(call => call.method === 'POST');
    expect(writes).toHaveLength(1);
    expect(writes[0].csrf).toBe('fictional-test-token');
    expect(writes[0].data).toEqual({ version: 0, name: 'Fictional Harbor College' });
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test('clearing the name returns to general wording', async ({ page }) => {
    const f = await setup(page, { name: 'Fictional Harbor College', version: 3, updated: '2026-08-09T17:00:00Z' });
    await expect(field(page)).toHaveValue('Fictional Harbor College');
    await field(page).fill('   ');
    await page.getByRole('button', { name: 'Save institution name' }).click();
    await expect(status(page)).toHaveText('The institution name was cleared. Messages use general wording.');
    expect(f.calls.find(call => call.method === 'POST').data).toEqual({ version: 3, name: '' });
    await expect(page.locator('#institution-profile-summary')).toHaveText('No institution name is saved. Messages use general wording.');
});

test('a refused name is explained beside the field and keeps the draft', async ({ page }) => {
    await setup(page, { invalid: true });
    await field(page).fill('Fictional Harbor College');
    await page.getByRole('button', { name: 'Save institution name' }).click();
    const error = page.locator('#institution-profile-error');
    await expect(error).toHaveText('Use a single-line institution name of up to 120 characters.');
    await expect(field(page)).toHaveAttribute('aria-invalid', 'true');
    await expect(field(page)).toHaveAttribute('aria-describedby', 'institution-profile-help institution-profile-error');
    await expect(field(page)).toBeFocused();
    await expect(field(page)).toHaveValue('Fictional Harbor College');
    await accessible(page);
});

test('stale and denied saves say so without exposing server detail', async ({ page }) => {
    await setup(page, { stale: true });
    await field(page).fill('Fictional Harbor College');
    await page.getByRole('button', { name: 'Save institution name' }).click();
    await expect(status(page)).toHaveText(/changed in another window/);
    await expect(field(page)).toHaveValue('Fictional Harbor College');

    const denied = await page.context().newPage();
    await setup(denied, { denied: true });
    await field(denied).fill('Fictional Harbor College');
    await denied.getByRole('button', { name: 'Save institution name' }).click();
    await expect(status(denied)).toHaveText('You do not have access to the institution settings.');
    await expect(denied.locator('body')).not.toContainText('FICTIONAL PRIVATE DETAIL');
});

test('the form reflows and stays usable by keyboard on a narrow screen', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    const f = await setup(page);
    await field(page).focus();
    await page.keyboard.type('Fictional Harbor College');
    await page.keyboard.press('Enter');
    await expect(status(page)).toHaveText('The institution name was saved.');
    expect(f.calls.filter(call => call.method === 'POST')).toHaveLength(1);
    await accessible(page);
});

const browserBox = page => page.getByRole('checkbox', { name: 'Tell owners about sign-ins from a new browser' });
const accessBox = page => page.getByRole('checkbox', { name: 'Tell owners when staff change how they can sign in' });

test('security notices start on and can be switched off by keyboard, saved once with CSRF', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    const f = await setup(page, { version: 2 });
    await expect(page.getByRole('group', { name: 'Security notices' })).toBeVisible();
    await expect(browserBox(page)).toBeChecked();
    await expect(accessBox(page)).toBeChecked();
    await expect(browserBox(page)).toHaveAttribute('aria-describedby', 'institution-notify-browser-help');
    await accessible(page);
    await browserBox(page).focus();
    await page.keyboard.press('Space');
    await page.getByRole('button', { name: 'Save security notices' }).focus();
    await page.keyboard.press('Enter');
    await expect(status(page)).toHaveText('The security notice settings were saved.');
    await expect(status(page)).toBeFocused();
    await expect(browserBox(page)).not.toBeChecked();
    await expect(accessBox(page)).toBeChecked();
    const writes = f.calls.filter(call => call.method === 'POST');
    expect(writes).toHaveLength(1);
    expect(writes[0].path).toBe('/sis/ui/institution/security-notices/');
    expect(writes[0].csrf).toBe('fictional-test-token');
    expect(writes[0].data).toEqual({ version: 2, notify_new_browser: false, notify_sign_in_access: true });
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test('a stale or denied security notice save says so and shows no server detail', async ({ page }) => {
    await setup(page, { stale: true, access: false });
    await expect(accessBox(page)).not.toBeChecked();
    await accessBox(page).check();
    await page.getByRole('button', { name: 'Save security notices' }).click();
    await expect(status(page)).toHaveText(/changed in another window/);
    await expect(accessBox(page)).toBeChecked();

    const denied = await page.context().newPage();
    await setup(denied, { denied: true });
    await denied.getByRole('button', { name: 'Save security notices' }).click();
    await expect(status(denied)).toHaveText('You do not have access to the institution settings.');
    await expect(denied.locator('body')).not.toContainText('FICTIONAL PRIVATE DETAIL');
});

const moodleBox = page => page.getByRole('checkbox', { name: 'Hide contact details of people with a directory restriction' });

test('Moodle contact privacy starts on, explains that names stay visible and saves by keyboard with CSRF', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    const f = await setup(page, { version: 4 });
    const group = page.getByRole('group', { name: 'Moodle privacy' });
    await expect(group).toContainText('still appear by name in their own Moodle courses');
    await expect(moodleBox(page)).toBeChecked();
    await expect(moodleBox(page)).toHaveAttribute('aria-describedby', 'institution-moodle-privacy-help');
    await expect(page.locator('#institution-moodle-privacy-help')).toContainText('phone numbers and profile picture are removed');
    await accessible(page);
    await moodleBox(page).focus();
    await page.keyboard.press('Space');
    await page.getByRole('button', { name: 'Save Moodle privacy' }).focus();
    await page.keyboard.press('Enter');
    await expect(status(page)).toHaveText('The Moodle privacy setting was saved.');
    await expect(status(page)).toBeFocused();
    await expect(moodleBox(page)).not.toBeChecked();
    await expect(browserBox(page)).toBeChecked();
    const writes = f.calls.filter(call => call.method === 'POST');
    expect(writes).toHaveLength(1);
    expect(writes[0].path).toBe('/sis/ui/institution/moodle-privacy/');
    expect(writes[0].csrf).toBe('fictional-test-token');
    expect(writes[0].data).toEqual({ version: 4, moodle_hide_restricted_contact: false });
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test('a stale or denied Moodle privacy save says so and shows no server detail', async ({ page }) => {
    await setup(page, { stale: true, moodle: false });
    await expect(moodleBox(page)).not.toBeChecked();
    await moodleBox(page).check();
    await page.getByRole('button', { name: 'Save Moodle privacy' }).click();
    await expect(status(page)).toHaveText(/changed in another window/);
    await expect(moodleBox(page)).toBeChecked();

    const denied = await page.context().newPage();
    await setup(denied, { denied: true });
    await denied.getByRole('button', { name: 'Save Moodle privacy' }).click();
    await expect(status(denied)).toHaveText('You do not have access to the institution settings.');
    await expect(denied.locator('body')).not.toContainText('FICTIONAL PRIVATE DETAIL');
});

const letterBox = page => page.getByRole('checkbox', { name: 'Let students print enrollment verification letters' });
const letterNote = page => page.getByRole('textbox', { name: 'Note printed on each letter (optional)' });

test('enrollment verification letters start on and save a one-paragraph note once with CSRF', async ({ page }) => {
    const f = await setup(page, { version: 2 });
    await expect(letterBox(page)).toBeChecked();
    await expect(letterNote(page)).toHaveAttribute('maxlength', '500');
    await expect(letterNote(page)).toHaveAttribute('aria-describedby', 'institution-verification-note-help');
    await accessible(page);
    await letterBox(page).focus();
    await page.keyboard.press('Space');
    await letterNote(page).fill('Call the fictional registrar\n  at 555-0100.');
    await page.getByRole('button', { name: 'Save enrollment verification' }).click();
    await expect(status(page)).toHaveText('The enrollment verification setting was saved.');
    await expect(letterBox(page)).not.toBeChecked();
    await expect(letterNote(page)).toHaveValue('Call the fictional registrar at 555-0100.');
    const writes = f.calls.filter(c => c.method === 'POST');
    expect(writes).toHaveLength(1);
    expect(writes[0].path).toBe('/sis/ui/institution/enrollment-verification/');
    expect(writes[0].csrf).toBeTruthy();
    expect(writes[0].data).toEqual({ version: 2, enrollment_verification_enabled: false,
        note: 'Call the fictional registrar at 555-0100.' });
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test('an overlong letter note is explained beside the field and nothing is sent', async ({ page }) => {
    const f = await setup(page);
    await letterNote(page).evaluate(node => { node.removeAttribute('maxlength'); });
    await letterNote(page).fill('n'.repeat(501));
    await page.getByRole('button', { name: 'Save enrollment verification' }).click();
    await expect(page.locator('#institution-verification-note-error')).toHaveText(
        'Use a single paragraph of plain text of up to 500 characters for the letter note.');
    await expect(letterNote(page)).toHaveAttribute('aria-invalid', 'true');
    await expect(letterNote(page)).toBeFocused();
    expect(f.calls.filter(c => c.method === 'POST')).toEqual([]);
    await accessible(page);
});

test('a stale or denied letter setting save says so and shows no server detail', async ({ page }) => {
    await setup(page, { stale: true });
    await letterBox(page).uncheck();
    await page.getByRole('button', { name: 'Save enrollment verification' }).click();
    await expect(status(page)).toContainText('changed');
    await expect(page.locator('body')).not.toContainText('FICTIONAL PRIVATE DETAIL');
});
