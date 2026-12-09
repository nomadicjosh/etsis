const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const requests = page => page.getByRole('region', { name: 'Profile update requests', exact: true });
const addressCard = page => page.locator('[data-address-list] fieldset');
const emergencyCard = page => page.locator('[data-emergency-list] fieldset');
async function read(page, path, headers = {}) {
    const response = await page.request.get(path, { headers: { Accept: 'application/json', ...headers } });
    expect(response.status()).toBe(200); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function officeView(page) {
    await page.setExtraHTTPHeaders(staff);
    await page.goto('/admin/workspace/people/');
    await page.locator('#directory-search').fill('Fictional'); await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await page.getByRole('button', { name: 'Contact information', exact: true }).click();
}
async function setup(page) {
    const ids = await start(page, '?profile_updates=1');
    await register(page);
    const registered = await facts(page);
    expect(registered).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10000 });
    const office = await page.context().newPage(); await officeView(office);
    await page.goto('/portal/student/profile/');
    return { ids, registered, office };
}
async function lose(page, pattern) {
    const state = { pattern, command: null, accepted: null, lost: false };
    await page.route(pattern, async route => {
        if (route.request().method() !== 'POST') return route.continue();
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (!state.lost) {
            state.lost = true; state.command = command;
            const response = await route.fetch(); expect(response.ok()).toBe(true); state.accepted = await response.json();
            return route.abort('failed');
        }
        expect(JSON.stringify(command) === JSON.stringify(state.command)).toBe(true);
        await route.continue();
    });
    return state;
}
async function compose(office, area) {
    await requests(office).getByRole('button', { name: 'Request a profile update', exact: true }).click();
    await requests(office).getByLabel('Information to update', { exact: true }).selectOption(area);
    await requests(office).getByLabel('Instructions visible to the owner', { exact: true }).fill(`Fictional ${area} follow-up.`);
}
async function send(office, area) {
    await compose(office, area);
    await requests(office).getByRole('button', { name: 'Send profile update request', exact: true }).click();
    await expect(requests(office).getByRole('article').filter({ hasText: `Fictional ${area} follow-up.` })).toBeVisible();
}
async function recover(page, control, locked) {
    await page.getByRole('button', { name: control, exact: true }).click();
    await expect(locked).toBeDisabled();
    await page.getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry original request', exact: true })).toHaveCount(0);
}

test('profile follow-up connects owner contact, dated mailing and emergency updates without changing registration or charges', async ({ page }) => {
    test.setTimeout(120000);
    const { ids, registered, office } = await setup(page);
    for (const area of ['contact', 'addresses', 'emergency_contacts']) await send(office, area);
    expect(await facts(page)).toEqual(registered);
    await page.reload();
    await requests(page).getByRole('button', { name: 'Open contact information', exact: true }).click();
    await page.getByLabel('What would you like us to call you?', { exact: true }).fill('Fictional Student');
    await page.getByLabel('Phone number', { exact: true }).fill('5550101000');
    await page.getByLabel('Mailing address', { exact: true }).fill('Fictional earlier mailing text.');
    const contact = await lose(page, '**/portal/api/contact/');
    await recover(page, 'Save personal information', page.getByLabel('Phone number', { exact: true }));
    await page.unroute(contact.pattern);
    const contacted = await facts(page);
    expect(contacted).toMatchObject({ enrollment_id: registered.enrollment_id, credit_id: registered.credit_id,
        financial_digest: registered.financial_digest, balance_minor: 10000, persons: 2, students: 1 });
    await page.getByLabel('Phone number', { exact: true }).fill('5550102000');
    await requests(page).getByRole('button', { name: 'Open dated addresses', exact: true }).click();
    await page.getByRole('button', { name: 'Add address', exact: true }).click();
    await addressCard(page).getByLabel('Street or postal address', { exact: true }).fill('Fictional current mailing address.');
    await addressCard(page).getByLabel('City or locality', { exact: true }).fill('Fictional City');
    await addressCard(page).getByLabel('Country', { exact: true }).selectOption('US');
    await addressCard(page).getByLabel('From date', { exact: true }).fill('2026-08-01');
    await requests(page).getByRole('button', { name: 'Open dated addresses', exact: true }).click();
    await expect(addressCard(page)).toHaveCount(1);
    const addresses = await lose(page, '**/portal/api/addresses/');
    await recover(page, 'Save addresses', addressCard(page).getByLabel('Street or postal address', { exact: true }));
    await page.unroute(addresses.pattern);
    await expect(page.getByLabel('Phone number', { exact: true })).toHaveValue('5550102000');
    await expect(page.getByLabel('Mailing address', { exact: true })).toBeEditable({ editable: false });
    await expect(page.getByLabel('Mailing address', { exact: true })).toHaveValue(/Fictional current mailing address/);
    await page.getByRole('button', { name: 'Save personal information', exact: true }).click();
    await expect.poll(async () => (await read(page, '/portal/api/me/')).contact.phone).toBe('5550102000');
    await requests(page).getByRole('button', { name: 'Open emergency contacts', exact: true }).click();
    await page.getByRole('button', { name: 'Add emergency contact', exact: true }).click();
    await emergencyCard(page).getByLabel('Name', { exact: true }).fill('Fictional Emergency Contact');
    await emergencyCard(page).getByLabel('Phone number', { exact: true }).fill('5550103000');
    await emergencyCard(page).getByLabel('Relationship', { exact: true }).fill('Fictional relative');
    await requests(page).getByRole('button', { name: 'Open emergency contacts', exact: true }).click();
    await expect(emergencyCard(page)).toHaveCount(1);
    const emergency = await lose(page, '**/portal/api/emergency-contacts/');
    await recover(page, 'Save emergency contacts', emergencyCard(page).getByLabel('Name', { exact: true }));
    await page.unroute(emergency.pattern);
    const profiles = await facts(page);
    expect(profiles).toMatchObject({ enrollment_id: registered.enrollment_id, credit_id: registered.credit_id,
        financial_digest: registered.financial_digest, balance_minor: 10000, persons: 2, students: 1, credits: 1 });
    const responding = requests(page).getByRole('article').filter({ has: page.getByRole('button', { name: 'Send update for review', exact: true }) });
    while (await responding.count()) {
        const before = await responding.count(), card = responding.first();
        await card.getByLabel('Update for staff', { exact: true }).fill('Fictional actual profile update completed.');
        await card.getByRole('button', { name: 'Send update for review', exact: true }).click();
        await expect(responding).toHaveCount(before - 1);
    }
    expect(await facts(page)).toEqual(profiles);
    await requests(office).getByRole('button', { name: 'Refresh requests', exact: true }).click();
    await expect(requests(office).getByText(/^Ready for staff review/)).toHaveCount(3);
    while (await requests(office).getByRole('article').count()) {
        const before = await requests(office).getByRole('article').count(), card = requests(office).getByRole('article').first();
        await card.getByLabel('Resolution note visible to the owner', { exact: true }).fill('Fictional current details reviewed separately.');
        await card.getByRole('button', { name: 'Save request outcome', exact: true }).click();
        await expect(requests(office).getByRole('article')).toHaveCount(before - 1);
    }
    expect(await facts(page)).toEqual(profiles);
    await page.reload();
    await requests(page).getByRole('button', { name: 'Finished requests', exact: true }).click();
    await expect(requests(page).getByRole('article')).toHaveCount(3);
    const latest = await read(page, '/portal/api/me/');
    expect(latest.contact.phone).toBe('5550102000');
    expect(latest.contact.address).toContain('Fictional current mailing address.');
    expect((await post(page, '/portal/api/contact/', contact.command)).status()).toBe(200);
    expect((await post(page, '/portal/api/addresses/', addresses.command)).status()).toBe(200);
    expect((await post(page, '/portal/api/emergency-contacts/', emergency.command)).status()).toBe(200);
    expect(await facts(page)).toEqual(profiles);
    expect((await read(page, '/portal/api/me/')).contact).toEqual(latest.contact);
    expect((await page.request.get(`/sis/students/${ids.student}/record/`, { headers: { ...staff, Accept: 'application/json' } })).status()).toBe(403);
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('main').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});


test('dated address conflict recovery keeps independent edits and does not replace a newer mailing address', async ({ page }) => {
    const { registered, office } = await setup(page);
    const path = '/portal/api/addresses/';
    const initial = await read(page, path);
    const row = (id, purpose, lines) => ({ id, purpose, lines, locality: '', region: '',
        postal_code: '00100', country_code: 'US', valid_from: '2026-08-01', valid_until: '' });
    const mailing = row(initial.new_ids[0], 'mailing', 'Fictional original mailing address');
    const home = row(initial.new_ids[1], 'home', 'Fictional original home address');
    expect((await post(page, path, { addresses: [mailing, home], version: 0 })).status()).toBe(200);
    await page.route(`**${path}`, route => route.fulfill({ status: 503 }), { times: 1 });
    await page.getByRole('button', { name: 'Manage addresses', exact: true }).click();
    await page.getByRole('button', { name: 'Retry dated address read', exact: true }).press('Enter');
    const edit = (id, label) => addressCard(page).filter({ has: page.getByLabel(label, { exact: true }) })
        .and(page.locator(`[data-address-id="${id}"]`)).getByLabel(label, { exact: true });
    const street = 'Street or postal address';
    await edit(mailing.id, street).fill('Fictional conflicting owner mailing edit');
    await edit(home.id, street).fill('Fictional independent owner home edit');
    await page.getByRole('button', { name: 'Add address', exact: true }).click();
    await addressCard(page).last().getByLabel('Purpose', { exact: true }).selectOption('campus');
    await addressCard(page).last().getByLabel(street, { exact: true }).fill('Fictional owner campus address');
    await addressCard(page).last().getByLabel('Country', { exact: true }).selectOption('US');
    const profile = await read(page, '/portal/api/me/');
    const staffPath = `/sis/ui/people/${profile.person.id}/addresses/`;
    const staffBook = await read(office, staffPath, staff);
    const billing = row(staffBook.new_ids[0], 'billing', 'Fictional new staff billing address');
    const currentMailing = { ...mailing, lines: 'Fictional newer staff mailing address' };
    expect((await post(office, staffPath, { addresses: [currentMailing, home, billing], version: staffBook.version }, staff)).status()).toBe(200);
    const recorded = await facts(page);
    const save = page.getByRole('button', { name: 'Save addresses', exact: true });
    await save.click();
    await expect(save).toBeDisabled();
    const compare = page.getByRole('button', { name: 'Compare saved addresses', exact: true });
    await page.route(`**${path}`, route => route.fulfill({ status: 503 }), { times: 1 });
    await compare.press('Enter');
    await expect(page.getByText('The saved addresses could not be checked. Your draft is still here.')).toBeFocused();
    await expect(edit(home.id, street)).toHaveValue('Fictional independent owner home edit');
    await compare.press('Enter');
    const clash = page.getByRole('list', { name: 'Addresses changed in both lists', exact: true });
    await expect(clash).toContainText('Fictional conflicting owner mailing edit');
    await expect(clash).toContainText(currentMailing.lines);
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('main').withTags(['wcag2a', 'wcag2aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    await page.getByRole('button', { name: 'Keep only my non-conflicting edits', exact: true }).press('Enter');
    await expect(save).toBeFocused();
    await expect(edit(mailing.id, street)).toHaveValue(currentMailing.lines);
    await expect(edit(home.id, street)).toHaveValue('Fictional independent owner home edit');
    await expect(edit(billing.id, street)).toHaveValue(billing.lines);
    await expect(addressCard(page)).toHaveCount(4);
    expect(await facts(page)).toEqual(recorded);
    await save.press('Enter');
    await expect.poll(async () => (await read(page, path)).addresses.map(address => address.lines).sort()).toEqual([
        currentMailing.lines, billing.lines, 'Fictional independent owner home edit', 'Fictional owner campus address',
    ].sort());
    await expect(page.getByLabel('Mailing address', { exact: true })).toHaveValue(/Fictional newer staff mailing address/);
    expect(await facts(page)).toMatchObject({ enrollment_id: registered.enrollment_id, credit_id: registered.credit_id,
        financial_digest: registered.financial_digest, balance_minor: registered.balance_minor });
});

test('emergency contact conflict recovery compares genuine saved order while preserving the unsent owner list', async ({ page }) => {
    const { registered, office } = await setup(page);
    const path = '/portal/api/emergency-contacts/';
    const fields = (name, phone) => ({ name, phone, relationship: '', email: '' });
    const earlier = [fields('Fictional original contact', '005501010000')];
    expect((await post(page, path, { contacts: earlier, version: 0 })).status()).toBe(200);
    await page.route(`**${path}`, route => route.fulfill({ status: 503 }), { times: 1 });
    await page.getByRole('button', { name: 'Manage emergency contacts', exact: true }).click();
    await page.getByRole('button', { name: 'Retry emergency contact read', exact: true }).press('Enter');
    await expect(emergencyCard(page).getByLabel('Name', { exact: true })).toHaveValue(earlier[0].name);
    await page.getByRole('button', { name: 'Add emergency contact', exact: true }).click();
    const proposed = fields('Fictional owner first choice', '000550102000');
    await emergencyCard(page).last().getByLabel('Name', { exact: true }).fill(proposed.name);
    await emergencyCard(page).last().getByLabel('Phone number', { exact: true }).fill(proposed.phone);
    await page.getByRole('button', { name: 'Move earlier: contact 2', exact: true }).click();
    const profile = await read(page, '/portal/api/me/');
    const staffPath = `/sis/ui/people/${profile.person.id}/emergency-contacts/`;
    const competing = fields('Fictional newly saved priority', '005501030000');
    expect((await post(office, staffPath, { contacts: [competing, ...earlier], version: 1 }, staff)).status()).toBe(200);
    const recorded = await facts(page);
    const save = page.getByRole('button', { name: 'Save emergency contacts', exact: true });
    await save.click();
    await expect(save).toBeDisabled();
    expect(await facts(page)).toEqual(recorded);
    await page.route(`**${path}`, route => route.fulfill({ status: 503 }), { times: 1 });
    const compare = page.getByRole('button', { name: 'Compare saved emergency contacts', exact: true });
    await compare.press('Enter');
    await expect(page.getByText('The saved contacts could not be checked. Your draft is still here.', { exact: true })).toBeFocused();
    await expect(emergencyCard(page).first().getByLabel('Phone number', { exact: true })).toHaveValue(proposed.phone);
    await compare.press('Enter');
    const saved = page.getByRole('list', { name: 'Saved emergency contacts in priority order' });
    await expect(saved.getByRole('listitem').first()).toContainText(competing.name);
    await expect(saved.getByRole('listitem').last()).toContainText(earlier[0].name);
    await expect(emergencyCard(page).first().getByLabel('Name', { exact: true })).toHaveValue(proposed.name);
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('main').withTags(['wcag2a', 'wcag2aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    await page.getByRole('button', { name: 'Keep my draft list', exact: true }).press('Enter');
    await expect(save).toBeFocused();
    expect(await facts(page)).toEqual(recorded);
    await save.press('Enter');
    await expect.poll(async () => (await read(page, path)).contacts).toEqual([proposed, ...earlier]);
    const denied = await page.request.get(path, { headers: { 'X-Fictional-Outsider': '1' } });
    expect(denied.status()).toBe(403);
    expect(await denied.text()).not.toContain(proposed.name);
    expect(denied.headers()['cache-control']).toContain('no-store');
    expect(await facts(page)).toMatchObject({ enrollment_id: registered.enrollment_id, credit_id: registered.credit_id,
        financial_digest: registered.financial_digest, balance_minor: registered.balance_minor });
});

test('profile requests recover original instructions and replies while stale and revoked staff writes preserve later facts', async ({ page }) => {
    test.setTimeout(120000);
    const { ids, registered, office } = await setup(page);
    await compose(office, 'contact');
    const requested = await lose(office, '**/update-requests/');
    await recover(office, 'Send profile update request', requests(office).getByLabel('Information to update', { exact: true }));
    await expect(requests(office).getByRole('article')).toHaveCount(1);
    await office.unroute(requested.pattern);
    expect(await facts(page)).toEqual(registered);
    await page.reload();
    await page.getByLabel('Phone number', { exact: true }).fill('5550104000');
    await office.getByLabel('Phone number', { exact: true }).fill('5550105000');
    const preferred = page.getByLabel('What would you like us to call you?', { exact: true });
    await office.getByLabel('Preferred name', { exact: true }).fill('Fictional staff preferred name');
    const staffSaved = await lose(office, '**/sis/ui/people/*/contact/');
    await recover(office, 'Save contact information', office.getByLabel('Phone number', { exact: true }));
    await office.unroute(staffSaved.pattern);
    const current = await facts(page);
    const stale = page.waitForResponse(r => r.url().endsWith('/portal/api/contact/') && r.request().method() === 'POST');
    await page.getByRole('button', { name: 'Save personal information', exact: true }).click();
    expect((await stale).status()).toBe(409);
    await expect(page.getByLabel('Phone number', { exact: true })).toBeEnabled();
    await expect(page.getByLabel('Phone number', { exact: true })).toHaveValue('5550104000');
    expect(await facts(page)).toEqual(current);
    const saveContact = page.getByRole('button', { name: 'Save personal information', exact: true });
    const compare = page.getByRole('button', { name: 'Compare saved contact information', exact: true });
    const contactPath = '**/portal/api/contact/*/';
    await page.route(contactPath, route => route.fulfill({ status: 503, json: { error: 'Fictional private diagnostic.' } }), { times: 1 });
    await expect(saveContact).toBeDisabled();
    await compare.press('Enter');
    await expect(page.getByText('The saved contact information could not be checked. Your edits are still here.')).toBeFocused();
    await expect(page.getByLabel('Phone number', { exact: true })).toHaveValue('5550104000');
    const narrow = page.waitForResponse(response => /\/portal\/api\/contact\/[^/]+\/$/.test(new URL(response.url()).pathname));
    await compare.press('Enter');
    const response = await narrow;
    expect(response.headers()['cache-control']).toContain('no-store');
    const packet = await response.json();
    expect(Object.keys(packet).sort()).toEqual(['contact', 'person_id']);
    expect(packet.contact.phone).toBe('5550105000');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    const outsider = await page.request.get(new URL(response.url()).pathname, { headers: { 'X-Fictional-Outsider': '1' } });
    expect(outsider.status()).toBe(403);
    expect(outsider.headers()['cache-control']).toContain('no-store');
    await expect(page.getByText('5550105000', { exact: true })).toBeVisible();
    await page.setViewportSize({ width: 320, height: 900 });
    const scan = await new AxeBuilder({ page }).include('main').withTags(['wcag2a', 'wcag2aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    await page.getByRole('button', { name: 'Keep my edits', exact: true }).press('Enter');
    await expect(saveContact).toBeFocused();
    await expect(preferred).toHaveValue('Fictional staff preferred name');
    await page.setViewportSize({ width: 1280, height: 900 });
    await expect(page.getByLabel('Phone number', { exact: true })).toHaveValue('5550104000');
    await page.getByLabel('Phone number', { exact: true }).fill('5550106000');
    await page.getByRole('button', { name: 'Save personal information', exact: true }).click();
    await expect.poll(async () => (await read(page, '/portal/api/me/')).contact.phone).toBe('5550106000');
    const updated = await facts(page);
    await requests(page).getByLabel('Update for staff', { exact: true }).fill('Fictional owner update for review.');
    const responded = await lose(page, '**/profile-update-requests/*/respond/');
    await recover(page, 'Send update for review', requests(page).getByLabel('Update for staff', { exact: true }));
    await expect(requests(page)).toContainText('Ready for staff review');
    await page.unroute(responded.pattern);
    expect(await facts(page)).toEqual(updated);
    await requests(office).getByRole('button', { name: 'Refresh requests', exact: true }).click();
    await expect(requests(office)).toContainText('Ready for staff review');
    await requests(office).getByLabel('Resolution note visible to the owner', { exact: true }).fill('Fictional private unaccepted resolution.');
    await page.request.post('/fixture/profile-authority/');
    await requests(office).getByRole('button', { name: 'Save request outcome', exact: true }).click();
    await expect(requests(office)).not.toContainText('Fictional contact follow-up.');
    await expect(requests(office).getByRole('textbox')).toHaveCount(0);
    await office.getByLabel('Phone number', { exact: true }).fill('Fictional denied phone draft');
    await office.getByRole('button', { name: 'Save contact information', exact: true }).click();
    await expect(office.getByLabel('Phone number', { exact: true })).toHaveCount(0);
    expect(await facts(page)).toEqual(updated);
    await page.request.post('/fixture/profile-authority/?restore=1');
    await officeView(office);
    await expect(requests(office)).toContainText('Ready for staff review');
    await requests(office).getByLabel('Resolution note visible to the owner', { exact: true }).fill('Fictional fresh staff resolution.');
    const resolved = await lose(office, '**/update-requests/*/resolve/');
    await recover(office, 'Save request outcome', requests(office).getByLabel('Resolution note visible to the owner', { exact: true }));
    await expect(requests(office).getByRole('article')).toHaveCount(0);
    await office.unroute(resolved.pattern);
    expect(await facts(page)).toEqual(updated);
    const base = `/sis/ui/people/${ids.person}/update-requests/`;
    expect((await post(office, base, requested.command, staff)).status()).toBe(200);
    expect((await post(page, `/portal/api/profile-update-requests/${requested.accepted.id}/respond/`, responded.command)).status()).toBe(200);
    expect((await post(office, `/sis/ui/people/${ids.person}/contact/`, staffSaved.command, staff)).status()).toBe(200);
    expect((await read(page, '/portal/api/me/')).contact.phone).toBe('5550106000');
    expect(await facts(page)).toEqual(updated);
    expect((await post(page, `/portal/api/profile-update-requests/${requested.accepted.id}/respond/`, responded.command,
        { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get('/portal/api/profile-update-requests/',
        { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
});
