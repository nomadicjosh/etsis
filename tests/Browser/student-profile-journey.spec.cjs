const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const { revealRecordAction } = require('./support/workspace-actions.cjs');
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

test('staff profile history checks the selected person and clears previously loaded changes after duty loss', async ({ page }) => {
    const ids = await start(page, '?profile_updates=1');
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    const authority = '/fixture/history-check-authority/?duty=audit';
    expect((await office.request.post(authority + '&restore=1')).ok()).toBe(true);
    await officeView(office);
    const contactPath = `/sis/ui/people/${ids.person}/contact/`;
    const contactSaved = office.waitForResponse(response => response.url().endsWith(contactPath)
        && response.request().method() === 'POST');
    await office.getByLabel('Phone number', { exact: true }).fill('5550101111');
    await office.getByRole('button', { name: 'Save contact information', exact: true }).click();
    expect((await contactSaved).ok()).toBe(true);
    await office.goto('/admin/workspace/people/');
    await office.locator('#directory-search').fill('Fictional');
    await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    const path = `/sis/ui/people/${ids.person}/history/`;
    const read = office.waitForResponse(response => response.url().endsWith(path));
    await (await revealRecordAction(office, 'Profile history')).click();
    const response = await read;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await response.json()).toMatchObject({ person_id: ids.person, after: 0 });
    const changes = office.getByRole('list', { name: 'Recorded profile changes' });
    await expect(changes).toContainText('Phone number');
    await expect(changes).not.toContainText('5550101111');
    expect((await office.request.post(authority)).ok()).toBe(true);
    await office.getByRole('button', { name: 'Refresh history', exact: true }).click();
    await expect(office.getByText('Recorded changes are unavailable for this account.')).toBeVisible();
    await expect(changes.locator('li')).toHaveCount(0);
});

test('staff contact does not open an editor or student directory notice for a substituted person', async ({ page }) => {
    const ids = await start(page, '?profile_updates=1');
    const office = await page.context().newPage();
    const endpoint = `/sis/ui/people/${ids.person}/contact/`;
    const current = await read(office, endpoint, staff);
    expect(current.person_id).toBe(ids.person);
    await office.route(`**${endpoint}`, route => route.fulfill({ json: {
        ...current, person_id: '01J00000000000000000000007', phone: '555-010-1234', address: 'Fictional other private address',
    } }));
    await officeView(office);
    const drawer = office.locator('#drawer-body');
    await expect(drawer.getByRole('alert', { name: '' }).filter({ hasText: 'Student record unavailable' })).toBeVisible();
    await expect(drawer.getByRole('button', { name: 'Save contact information' })).toHaveCount(0);
    await expect(drawer).not.toContainText('Fictional other private address');
});

test('a substituted contact refresh clears staff details after the genuine save', async ({ page }) => {
    const ids = await start(page, '?profile_updates=1');
    const office = await page.context().newPage();
    await officeView(office);
    const endpoint = `/sis/ui/people/${ids.person}/contact/`;
    const drawer = office.locator('#drawer-body');
    await drawer.getByLabel('Preferred name', { exact: true }).fill('Fictional Contact Update');
    let writes = 0;
    await office.route(`**${endpoint}`, async route => {
        if (route.request().method() === 'POST') {
            writes++;
            return route.continue();
        }
        const real = await route.fetch();
        const saved = await real.json();
        expect(saved.person_id).toBe(ids.person);
        await route.fulfill({ response: real, json: {
            ...saved, person_id: '01J00000000000000000000007', address: 'Fictional other private address',
        } });
    });
    await drawer.getByRole('button', { name: 'Save contact information', exact: true }).click();
    await expect(office.locator('#drawer-title')).toHaveText('Student record unavailable');
    await expect(drawer.getByLabel('Preferred name', { exact: true })).toHaveCount(0);
    await expect(drawer.getByText('Profile update requests', { exact: true })).toHaveCount(0);
    await expect(drawer).not.toContainText('Fictional other private address');
    expect(writes).toBe(1);
    expect((await read(office, endpoint, staff)).preferred_name).toBe('Fictional Contact Update');
});

test('the profile editors refuse dated addresses and emergency contact details for another person', async ({ page }) => {
    const ids = await start(page, '?profile_updates=1');
    await page.goto('/portal/student/profile/');
    const office = await page.context().newPage();
    await officeView(office);
    const stranger = '01J00000000000000000000007';
    for (const [browser, prefix, headers, emergencyControl] of [
        [page, '/portal/api/', {}, 'Manage emergency contacts'],
        [office, `/sis/ui/people/${ids.person}/`, staff, 'Emergency contacts'],
    ]) {
        const addressPath = prefix + 'addresses/';
        const emergencyPath = prefix + 'emergency-contacts/';
        const address = await read(browser, addressPath, headers);
        const emergency = await read(browser, emergencyPath, headers);
        expect(address.person_id).toBe(ids.person);
        expect(emergency.person_id).toBe(ids.person);
        await browser.route(`**${addressPath}`, route => route.fulfill({ json: { ...address,
            person_id: stranger, earlier_mailing_address: 'Fictional private address for another person' } }));
        await browser.route(`**${emergencyPath}`, route => route.fulfill({ json: { ...emergency,
            person_id: stranger, contacts: [{ name: 'Fictional other private contact', phone: '5550123', email: '', relationship: '' }] } }));
        await browser.getByRole('button', { name: 'Manage addresses', exact: true }).click();
        await expect(browser.getByText('Dated address details are not available for this account.', { exact: true })).toBeVisible();
        await expect(browser.getByRole('button', { name: 'Add address', exact: true })).toHaveCount(0);
        await browser.getByRole('button', { name: emergencyControl, exact: true }).click();
        await expect(browser.getByText('Emergency contact details are not available for this account.', { exact: true })).toBeVisible();
        await expect(browser.getByRole('button', { name: 'Add emergency contact', exact: true })).toHaveCount(0);
    }
});
async function setup(page, fixture = '?profile_updates=1') {
    const ids = await start(page, fixture);
    await register(page);
    const registered = await facts(page);
    expect(registered).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10000 });
    const office = await page.context().newPage(); await officeView(office);
    const loading = page.waitForResponse('**/portal/api/profile-context/');
    await page.goto('/portal/student/profile/');
    const response = await loading;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    const profile = await response.json();
    expect(Object.keys(profile).sort()).toEqual(['contact', 'person', 'students']);
    expect(profile.students).toEqual([{ id: ids.student }]);
    return { ids, registered, office };
}

test('notification display preferences remain bound to the person selected in the portal tab', async ({ page }) => {
    const ids = await start(page, '?profile_updates=1');
    await page.goto('/portal/student/profile/');
    const endpoint = '/portal/api/notification-preferences/';
    const baseline = await read(page, endpoint);
    expect(baseline).toMatchObject({ person_id: ids.person, revision: 0, own: true });
    const wrongPerson = { 'X-Profile-Person': '01J00000000000000000000007' };
    const requested = { revision: 0, preferences: { sound: true, sound_id: 'bird', keep_visible: true } };
    expect((await page.request.get(endpoint, { headers: { Accept: 'application/json', ...wrongPerson } })).status()).toBe(403);
    expect((await post(page, endpoint, requested, wrongPerson)).status()).toBe(403);
    expect(await read(page, endpoint)).toEqual(baseline);
    const saved = await post(page, endpoint, requested, { 'X-Profile-Person': ids.person });
    expect(saved.status()).toBe(200);
    expect(await saved.json()).toMatchObject({ person_id: ids.person, revision: 1, preferences: requested.preferences });
    let writes = 0;
    await page.route('**/portal/api/notification-preferences/', async route => {
        if (route.request().method() !== 'POST') return route.continue();
        writes++;
        const accepted = await route.fetch();
        expect(accepted.ok()).toBe(true);
        await route.abort();
    });
    await page.getByRole('button', { name: 'Manage notification preferences', exact: true }).click();
    await page.getByLabel('Notification sound', { exact: true }).selectOption('piano');
    await page.getByRole('button', { name: 'Save notification preferences', exact: true }).click();
    await expect(page.getByLabel('Notification sound', { exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Check saved notification preferences', exact: true }).press('Enter');
    await expect(page.getByText('Notification preferences saved.', { exact: true })).toBeVisible();
    await expect(page.getByLabel('Notification sound', { exact: true })).toHaveValue('piano');
    expect(writes).toBe(1);
    expect(await read(page, endpoint)).toMatchObject({ person_id: ids.person, revision: 2,
        preferences: { ...requested.preferences, sound_id: 'piano' } });
});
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
    const refreshed = page.waitForResponse('**/portal/api/contact/*/');
    await recover(page, 'Save personal information', page.getByLabel('Phone number', { exact: true }));
    const currentContact = await refreshed;
    expect(currentContact.status()).toBe(200);
    expect(currentContact.request().headers()['x-profile-person']).toBe((await currentContact.json()).person_id);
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
    await expect.poll(async () => (await read(page, '/portal/api/profile-context/')).contact.phone).toBe('5550102000');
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
    const latest = await read(page, '/portal/api/profile-context/');
    expect(latest.contact.phone).toBe('5550102000');
    expect(latest.contact.address).toContain('Fictional current mailing address.');
    expect((await post(page, '/portal/api/contact/', contact.command)).status()).toBe(200);
    expect((await post(page, '/portal/api/addresses/', addresses.command)).status()).toBe(200);
    expect((await post(page, '/portal/api/emergency-contacts/', emergency.command)).status()).toBe(200);
    expect(await facts(page)).toEqual(profiles);
    expect((await read(page, '/portal/api/profile-context/')).contact).toEqual(latest.contact);
    expect((await page.request.get(`/sis/students/${ids.student}/record/`, { headers: { ...staff, Accept: 'application/json' } })).status()).toBe(403);
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('main').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});


test('dated address conflict recovery keeps independent edits and does not replace a newer mailing address', async ({ page }) => {
    const { ids, registered, office } = await setup(page);
    const path = '/portal/api/addresses/';
    const initial = await read(page, path);
    const row = (id, purpose, lines) => ({ id, purpose, lines, locality: '', region: '',
        postal_code: '00100', country_code: 'US', valid_from: '2026-08-01', valid_until: '' });
    const mailing = row(initial.new_ids[0], 'mailing', 'Fictional original mailing address');
    const home = row(initial.new_ids[1], 'home', 'Fictional original home address');
    expect((await post(page, path, { person_id: ids.person, addresses: [mailing, home], version: 0 })).status()).toBe(200);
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
    const profile = await read(page, '/portal/api/profile-context/');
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
    const { ids, registered, office } = await setup(page);
    const path = '/portal/api/emergency-contacts/';
    const fields = (name, phone) => ({ name, phone, relationship: '', email: '' });
    const earlier = [fields('Fictional original contact', '005501010000')];
    expect((await post(page, path, { person_id: ids.person, contacts: earlier, version: 0 })).status()).toBe(200);
    await page.route(`**${path}`, route => route.fulfill({ status: 503 }), { times: 1 });
    await page.getByRole('button', { name: 'Manage emergency contacts', exact: true }).click();
    await page.getByRole('button', { name: 'Retry emergency contact read', exact: true }).press('Enter');
    await expect(emergencyCard(page).getByLabel('Name', { exact: true })).toHaveValue(earlier[0].name);
    await page.getByRole('button', { name: 'Add emergency contact', exact: true }).click();
    const proposed = fields('Fictional owner first choice', '000550102000');
    await emergencyCard(page).last().getByLabel('Name', { exact: true }).fill(proposed.name);
    await emergencyCard(page).last().getByLabel('Phone number', { exact: true }).fill(proposed.phone);
    await page.getByRole('button', { name: 'Move earlier: contact 2', exact: true }).click();
    const profile = await read(page, '/portal/api/profile-context/');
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
    await expect.poll(async () => (await read(page, '/portal/api/profile-context/')).contact.phone).toBe('5550106000');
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
    expect((await read(page, '/portal/api/profile-context/')).contact.phone).toBe('5550106000');
    expect(await facts(page)).toEqual(updated);
    expect((await post(page, `/portal/api/profile-update-requests/${requested.accepted.id}/respond/`, responded.command,
        { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get('/portal/api/profile-update-requests/',
        { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
});

test('owner and staff page finished profile requests with exact retry and separate active replies', async ({ page }) => {
    test.setTimeout(120000);
    const { registered, office, ids } = await setup(page);
    const base = '/sis/ui/people/' + ids.person + '/update-requests/';
    const references = [];
    for (let index = 0; index < 11; index++) {
        const { new_id } = await read(office, base + '?finished=0', staff);
        references.push(new_id);
        expect((await post(office, base, { request_id: new_id, area: 'contact',
            message: 'Fictional earlier request ' + index }, staff)).status()).toBe(200);
        expect((await post(office, base + new_id + '/resolve/', { action: 'cancel', version: 0,
            message: 'Fictional earlier cancellation ' + index }, staff)).status()).toBe(200);
    }
    references.sort().reverse();
    await send(office, 'contact');
    await page.reload();
    for (const [actor, field] of [[page, 'Update for staff'], [office, 'Resolution note visible to the owner']]) {
        const panel = requests(actor);
        const draft = panel.getByLabel(field, { exact: true });
        await draft.fill('Fictional separate draft.');
        const action = name => panel.getByRole('button', { name, exact: true });
        await action('Finished requests').press('Enter');
        await expect(panel.getByRole('article')).toHaveCount(10);
        const attempts = [];
        await actor.route('**/*update-requests/?*after=*', async route => {
            attempts.push(new URL(route.request().url()).searchParams.get('after'));
            if (attempts.length === 1) return route.abort('failed');
            await route.continue();
        });
        await action('Older requests').press('Enter');
        await expect(panel.getByText(/Profile requests could not be loaded/)).toBeFocused();
        await expect(panel.getByRole('article')).toHaveCount(10);
        await action('Older requests').press('Enter');
        await expect(panel.getByRole('heading', { name: 'Finished requests, page 2' })).toBeFocused();
        await expect(panel.getByRole('article')).toHaveCount(1);
        await expect(panel.getByRole('article')).toContainText(references[10]);
        await action('Refresh requests').press('Enter');
        await expect(action('Refresh requests')).toBeEnabled();
        expect(attempts).toEqual(Array(3).fill(references[9]));
        await action('Newer requests').press('Enter');
        await expect(panel.getByRole('heading', { name: 'Finished requests, page 1' })).toBeFocused();
        await expect(panel.getByRole('article').first()).toContainText(references[0]);
        await action('Active requests').press('Enter');
        await expect(draft).toHaveValue('Fictional separate draft.');
    }
    expect(await facts(page)).toEqual(registered);
});

test('owner and staff keep unsent replies separate when another tab closes and replaces a profile request', async ({ page }) => {
    const { registered, office } = await setup(page);
    await send(office, 'contact');
    await page.reload();
    const other = await page.context().newPage();
    await officeView(other);
    const note = 'Fictional unsent outcome.';
    const response = 'Fictional unsent response.';
    await requests(page).getByLabel('Update for staff', { exact: true }).fill(response);
    await requests(other).getByLabel('Resolution note visible to the owner', { exact: true }).fill(note);
    await requests(office).getByLabel('Resolution note visible to the owner', { exact: true }).fill('Fictional saved closure.');
    await requests(office).getByRole('button', { name: 'Save request outcome' }).click();
    await expect(requests(office)).toContainText('No active profile update requests.');
    await send(office, 'contact');
    for (const [actor, message, field] of [[page, response, 'Update for staff'], [other, note, 'Resolution note visible to the owner']]) {
        const panel = requests(actor);
        const writes = [];
        actor.on('request', request => {
            if (request.method() === 'POST' && request.url().includes('update-requests/')) writes.push(request.method());
        });
        await panel.getByRole('button', { name: 'Refresh requests', exact: true }).press('Enter');
        const draft = panel.getByRole('region', { name: 'Unsent profile request drafts' });
        await expect(draft).toContainText(message);
        await expect(panel.getByLabel(field, { exact: true })).toHaveValue('');
        await panel.getByRole('button', { name: 'Finished requests', exact: true }).press('Enter');
        await expect(panel).toContainText('Fictional saved closure.');
        await expect(draft).toContainText(message);
        const discard = draft.getByRole('button', { name: 'Discard unsent draft' });
        actor.once('dialog', dialog => dialog.dismiss());
        await discard.press('Enter');
        await expect(draft).toContainText(message);
        actor.once('dialog', dialog => dialog.accept());
        await discard.press('Enter');
        await expect(panel.getByText(/Unsent draft discarded/)).toBeFocused();
        await expect(panel).not.toContainText(message);
        await expect(panel).toContainText('Fictional saved closure.');
        await panel.getByRole('button', { name: 'Active requests', exact: true }).press('Enter');
        await expect(panel.getByLabel(field, { exact: true })).toHaveValue('');
        expect(writes).toEqual([]);
    }
    expect(await facts(page)).toEqual(registered);
});

test('staff and owner recover their own profile request actions after lost replies and closure', async ({ page }) => {
    test.setTimeout(180000);
    const { ids, registered, office } = await setup(page);
    const writes = [];
    for (const browser of [office, page]) browser.on('request', request => {
        const path = new URL(request.url()).pathname;
        if (path.includes('update-requests/') && !path.endsWith('/receipts/') && request.method() === 'POST') {
            writes.push(path);
        }
    });
    async function check(browser, pattern, button, action) {
        const lost = await lose(browser, pattern);
        const panel = requests(browser);
        await panel.getByRole('button', { name: button, exact: true }).click();
        const control = panel.getByRole('button', { name: 'Check saved profile request action', exact: true });
        await expect(control).toBeVisible();
        await expect(panel).toContainText(lost.accepted.id);
        const response = browser.waitForResponse(r => r.url().endsWith('/receipts/'));
        await control.press('Enter');
        const result = await response;
        expect(result.status()).toBe(200);
        expect(result.headers()['cache-control']).toContain('no-store');
        expect(result.headers()['phpdebugbar-id']).toBeUndefined();
        const saved = await result.json();
        expect(saved.items).toMatchObject([{ ...lost.accepted, area: 'contact', action }]);
        expect(JSON.stringify(saved)).not.toMatch(/Fictional|instructions|intent|message|actor_id|resolution/);
        await expect(control).toBeHidden();
        await browser.unroute(pattern);
        return lost.accepted.id;
    }
    await compose(office, 'contact');
    const reference = await check(office, '**/update-requests/', 'Send profile update request', 'request');
    await page.reload();
    await requests(page).getByLabel('Update for staff', { exact: true }).fill('Fictional reviewed details.');
    expect(await check(page, '**/profile-update-requests/*/respond/', 'Send update for review', 'respond')).toBe(reference);
    await officeView(office);
    await requests(office).getByLabel('Resolution note visible to the owner', { exact: true }).fill('Fictional outcome.');
    expect(await check(office, '**/update-requests/*/resolve/', 'Save request outcome', 'close')).toBe(reference);
    async function lookup(browser, actions) {
        const panel = requests(browser);
        const finder = panel.locator('details').filter({ hasText: 'Find my profile request receipts' });
        await finder.locator('summary').press('Enter');
        const input = finder.getByLabel('Profile request reference', { exact: true });
        await input.fill(reference.toLowerCase());
        const response = browser.waitForResponse(r => r.url().endsWith('/receipts/'));
        await input.press('Enter');
        const items = (await (await response).json()).items;
        expect(items.map(item => item.action)).toEqual(actions);
        expect(items.every(item => item.current.status === 'closed' && item.current.version === 2)).toBe(true);
        await expect(finder).toContainText(reference);
        await expect(finder).toContainText('Current request status · Closed');
        await expect(finder).not.toContainText('Fictional');
        await expect(panel.getByRole('article')).toHaveCount(0);
        return finder;
    }
    await page.reload();
    const mine = await lookup(page, ['respond']);
    await expect(mine).toContainText('Response recorded');
    await expect(mine).not.toContainText('Request closed');
    await officeView(office);
    const theirs = await lookup(office, ['request', 'close']);
    await expect(theirs).toContainText('Request closed');
    const endpoint = '/portal/api/profile-update-requests/receipts/';
    expect((await post(page, endpoint, { request_id: reference }, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await post(page, '/sis/ui/people/' + ids.person + '/update-requests/receipts/',
        { request_id: reference })).status()).toBe(403);
    expect(writes).toHaveLength(3);
    expect(await facts(page)).toEqual(registered);
});

test('contact, address and emergency receipts verify the exact change independently of current information', async ({ page }) => {
    test.setTimeout(180000);
    const { ids, registered, office } = await setup(page);
    const click = label => page.getByRole('button', { name: label, exact: true }).click();
    const receiptPath = '/portal/api/contact-receipts/';
    async function checked(browser, pattern, save, area) {
        const lost = await lose(browser, pattern);
        const writes = [];
        const record = req => {
            if (req.method() === 'POST' && !req.url().endsWith('/contact-receipts/')) writes.push(req.method());
        };
        browser.on('request', record);
        await browser.getByRole('button', { name: save, exact: true }).click();
        const check = browser.getByRole('button', { name: 'Check saved change', exact: true });
        await expect(check).toBeVisible();
        const after = await facts(page);
        const response = browser.waitForResponse(r => r.url().endsWith('/contact-receipts/'));
        await check.press('Enter');
        const result = await response;
        expect(result.status()).toBe(200);
        expect(result.headers()['cache-control']).toContain('no-store');
        expect(result.headers()['phpdebugbar-id']).toBeUndefined();
        const { receipt } = await result.json();
        expect(receipt).toMatchObject({ person_id: ids.person, area, version: lost.command.version + 1 });
        expect(Object.keys(receipt).sort()).toEqual(['area', 'person_id', 'recorded_at', 'version']);
        await expect(check).toHaveCount(0);
        browser.off('request', record);
        expect(writes).toHaveLength(1);
        await browser.unroute(pattern);
        expect(await facts(page)).toEqual(after);
        return receipt.version;
    }
    const phone = page.getByLabel('Phone number', { exact: true });
    await phone.fill('5550100101');
    await page.getByLabel('Mailing address', { exact: true }).fill('Fictional earlier mailing text.');
    const contact = await checked(page, '**/portal/api/contact/', 'Save personal information', 'contact');
    await phone.fill('5550100102');
    await click('Manage addresses');
    await click('Add address');
    const card = addressCard(page);
    await card.getByLabel('Street or postal address', { exact: true }).fill('Fictional current mailing address.');
    await card.getByLabel('City or locality', { exact: true }).fill('Fictional City');
    await card.getByLabel('Country', { exact: true }).selectOption('US');
    await card.getByLabel('From date', { exact: true }).fill('2026-08-01');
    const address = await checked(page, '**/portal/api/addresses/', 'Save addresses', 'addresses');
    await expect(phone).toHaveValue('5550100102');
    await expect(page.getByText('Contact information revision · ' + (contact + 1), { exact: true })).toBeVisible();
    await click('Save personal information');
    await expect.poll(async () => (await read(page, '/portal/api/profile-context/')).contact.phone).toBe('5550100102');
    await click('Manage emergency contacts');
    await click('Add emergency contact');
    await emergencyCard(page).getByLabel('Name', { exact: true }).fill('Fictional Relative');
    await emergencyCard(page).getByLabel('Phone number', { exact: true }).fill('5550100103');
    const emergency = await checked(page, '**/portal/api/emergency-contacts/', 'Save emergency contacts', 'emergency');
    await page.reload();
    async function lookup(browser, label, version) {
        const input = browser.getByLabel(label, { exact: true });
        const panel = input.locator('xpath=ancestor::details[1]');
        await panel.locator('summary').press('Enter');
        await input.fill(String(version));
        await input.press('Enter');
        await expect(panel.getByRole('status')).toContainText('This is the original change.');
        await expect(panel.getByRole('status')).not.toContainText('Fictional');
    }
    await lookup(page, 'Contact information revision', contact);
    await click('Manage addresses');
    await lookup(page, 'Address book revision', address);
    await click('Manage emergency contacts');
    await lookup(page, 'Emergency contacts revision', emergency);
    const data = { area: 'contact', version: contact, person_id: ids.person };
    const staffPath = '/sis/ui/people/' + ids.person + '/contact-receipts/';
    expect(await (await post(office, staffPath, data, staff)).json()).toEqual({ receipt: null });
    expect((await post(page, receiptPath, data, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await post(page, staffPath, data)).status()).toBe(403);
    await officeView(office);
    await office.getByLabel('Phone number', { exact: true }).fill('5550100104');
    const staffVersion = await checked(office, '**/sis/ui/people/*/contact/', 'Save contact information', 'contact');
    await lookup(office, 'Contact information revision', staffVersion);
    expect(await (await post(page, receiptPath, { ...data, version: staffVersion })).json()).toEqual({ receipt: null });
    expect((await facts(page)).financial_digest).toEqual(registered.financial_digest);
});

test('photo follow-up reaches the applicant and the student without granting authority to replace a photo', async ({ page }) => {
    test.setTimeout(120000);
    const { office, registered } = await setup(page, '?identity=1');
    const photo = browser => browser.getByRole('region', { name: 'Profile photo', exact: true });
    const open = scope => scope.getByRole('button', { name: 'Open profile photo', exact: true }).press('Enter');
    const changes = [];
    for (const browser of [page, office]) browser.on('request', req => {
        if (req.method() === 'POST' && req.url().includes('/photo/')) changes.push(req.method());
    });
    await send(office, 'photo');
    await send(office, 'contact');
    await page.goto('/portal/apply/');
    await page.getByRole('button', { name: 'Profile photo requests', exact: true }).click();
    const applicant = page.getByRole('region', { name: 'Profile photo requests', exact: true });
    await expect(applicant).toContainText('Fictional photo follow-up.');
    await expect(applicant).not.toContainText('Fictional contact follow-up.');
    await expect(photo(page)).toHaveCount(0);
    const answer = applicant.getByLabel('Update for staff', { exact: true });
    await answer.fill('Fictional photo review requires staff assistance.');
    await open(applicant);
    await expect(photo(page)).toBeFocused();
    await expect(photo(page)).toContainText('No profile photo has been selected.');
    await expect(answer).toHaveValue('Fictional photo review requires staff assistance.');
    const lost = await lose(page, '**/profile-update-requests/*/respond/');
    await applicant.getByRole('button', { name: 'Send update for review', exact: true }).click();
    await applicant.getByRole('button', { name: 'Check saved profile request action', exact: true }).click();
    await expect(applicant).toContainText('Ready for staff review');
    await page.unroute(lost.pattern);
    await page.goto('/portal/student/profile/');
    await open(requests(page));
    await expect(photo(page)).toBeFocused();
    await expect(photo(page)).toHaveCount(1);
    await requests(office).getByRole('button', { name: 'Refresh requests', exact: true }).click();
    const row = requests(office).getByRole('article').filter({ hasText: 'Fictional photo follow-up.' });
    await expect(row).toContainText('Fictional photo review requires staff assistance.');
    const note = row.getByLabel('Resolution note visible to the owner', { exact: true });
    await note.fill('Fictional assistance arranged separately.');
    await open(row);
    await expect(photo(office)).toBeFocused();
    await expect(photo(office)).toContainText('No profile photo has been selected.');
    await expect(photo(office).locator('input[type=file]')).toHaveCount(0);
    await expect(note).toHaveValue('Fictional assistance arranged separately.');
    await row.getByRole('button', { name: 'Save request outcome', exact: true }).click();
    await expect(row).toHaveCount(0);
    await requests(page).getByRole('button', { name: 'Finished requests', exact: true }).click();
    await expect(requests(page)).toContainText('Fictional assistance arranged separately.');
    expect(changes).toEqual([]);
    expect(await facts(page)).toEqual(registered);
});

test('a photo confirmation can be verified after response loss and by reference after removal', async ({ page }) => {
    test.setTimeout(120000);
    const { office, ids, registered } = await setup(page, '?identity=1&photo_fixture=1');
    const photo = page.getByRole('region', { name: 'Profile photo', exact: true });
    const click = name => photo.getByRole('button', { name, exact: true }).click();
    await send(office, 'photo');
    await page.reload();
    await requests(page).getByRole('button', { name: 'Open profile photo', exact: true }).click();
    await photo.getByRole('checkbox', { name: /I agree to send a hash/ }).check();
    await click('Review my Gravatar');
    const lost = await lose(page, '**/portal/api/person/photo/confirm/');
    let writes = 0;
    page.on('request', req => { if (req.url().endsWith('/photo/confirm/')) writes++; });
    await click('Confirm photo change');
    await expect(photo.getByRole('button', { name: 'Check saved photo change' })).toBeEnabled();
    const accepted = await facts(page);
    expect(accepted.events).toBe(registered.events + 1);
    await click('Check saved photo change');
    await expect(photo).toContainText('Profile photo updated.');
    const current = photo.getByRole('img', { name: 'Current profile photo' });
    await expect.poll(() => current.evaluate(image => image.naturalWidth)).toBeGreaterThan(0);
    for (const path of ['','content/']) {
        const denied = await page.request.get('/portal/api/person/photo/' + path, {
            headers: { Accept: 'application/json', 'X-Profile-Person': ids.program },
        });
        expect(denied.status()).toBe(403);
        expect(denied.headers()['cache-control']).toContain('no-store');
    }
    expect(writes).toBe(1);
    expect(await facts(page)).toEqual(accepted);
    const proof = { draft_id: lost.command.draft_id };
    await page.unroute(lost.pattern);
    await click('Review removing the photo');
    await click('Confirm photo change');
    await expect(photo).toContainText('No profile photo has been selected.');
    const after = await facts(page);
    await page.reload();
    await photo.locator('summary').filter({ hasText: 'Find my photo receipt' }).click();
    const lookup = photo.getByLabel('Photo change reference', { exact: true });
    await lookup.fill(proof.draft_id);
    await lookup.press('Enter');
    await expect(photo).toContainText('Photo saved');
    await expect(photo).toContainText('No profile photo has been selected.');
    await expect(photo.locator('img')).toHaveCount(0);
    const response = await post(page, '/portal/api/person/photo/receipt/', proof);
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    expect(Object.keys((await response.json()).receipt).sort()).toEqual(['recorded_at', 'reference', 'removed', 'version']);
    expect((await post(office, '/sis/people/' + ids.person + '/photo/receipt/', proof, staff)).status()).toBe(403);
    expect(await facts(page)).toEqual(after);
    expect(writes).toBe(2);
    await expect(requests(page)).toContainText('Fictional photo follow-up.');
});

test('applicant handles contact follow-up without losing a draft or loading the student dashboard', async ({ page }) => {
    test.setTimeout(150000);
    const ids = await start(page, '?applicant=1&profile_updates=1');
    const office = await page.context().newPage();
    await officeView(office);
    for (const area of ['contact', 'addresses', 'emergency_contacts']) await send(office, area);
    let dashboard = 0;
    page.on('request', request => { if (new URL(request.url()).pathname === '/portal/api/me/') dashboard++; });
    await page.goto('/portal/apply/');
    await page.getByLabel('Choose your academic program').selectOption(ids.program);
    await page.getByLabel('When would you like to begin?').selectOption(ids.term);
    await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    const plans = page.getByRole('textbox', { name: 'Your study plans', exact: true });
    await plans.fill('Fictional unsaved application.');
    for (const [name, action] of [
        ['Contact information requests', 'Open contact information'],
        ['Address update requests', 'Open dated addresses'],
        ['Emergency contact requests', 'Open emergency contacts'],
    ]) {
        const panel = page.getByRole('region', { name, exact: true });
        await panel.getByRole('button', { name, exact: true }).click();
        await panel.getByRole('button', { name: action, exact: true }).click();
        if (action === 'Open contact information') {
            const phone = page.getByLabel('Phone number', { exact: true });
            await phone.fill('5550101000');
            const contact = await lose(page, '**/portal/api/contact/');
            await recover(page, 'Save personal information', phone);
            await page.unroute(contact.pattern);
            await expect(phone).toHaveValue('5550101000');
        } else {
            const add = action === 'Open dated addresses' ? 'Add address' : 'Add emergency contact';
            await expect(page.getByRole('button', { name: add, exact: true })).toBeVisible();
        }
        await panel.getByLabel('Update for staff', { exact: true }).fill('Fictional applicant reviewed these details.');
        await panel.getByRole('button', { name: 'Send update for review', exact: true }).click();
        await expect(panel.getByText(/^Ready for staff review/)).toBeVisible();
        await expect(plans).toHaveValue('Fictional unsaved application.');
    }
    await requests(office).getByRole('button', { name: 'Refresh requests', exact: true }).click();
    await expect(requests(office).getByText(/^Ready for staff review/)).toHaveCount(3);
    expect(await facts(page)).toMatchObject({ students: 0, credits: 0 });
    expect(dashboard).toBe(0);
});

test('stale applicant contact reads, writes and follow-up clear without changing either record', async ({ page }) => {
    test.setTimeout(90000);
    const ids = await start(page, '?applicant=1&profile_updates=1');
    const office = await page.context().newPage();
    await officeView(office);
    await send(office, 'contact');
    await page.goto('/portal/apply/');
    const baseline = await facts(page);
    const wrong = ids.program;
    for (const [path, data] of [
        ['contact', { preferred_name: 'Fictional stale owner', address: '', phone: '' }],
        ['addresses', { addresses: [] }],
        ['emergency-contacts', { contacts: [] }],
    ]) {
        const endpoint = '/portal/api/' + path + '/';
        expect((await post(page, endpoint, { ...data, version: 0, person_id: wrong })).status()).toBe(403);
        const denied = await page.request.get(endpoint + (path === 'contact' ? wrong + '/' : ''), {
            headers: { Accept: 'application/json', 'X-Profile-Person': wrong },
        });
        expect(denied.status()).toBe(403);
        expect(denied.headers()['cache-control']).toContain('no-store');
    }
    const panel = page.getByRole('region', { name: 'Contact information requests', exact: true });
    await panel.getByRole('button', { name: 'Contact information requests', exact: true }).click();
    await panel.getByRole('button', { name: 'Open contact information', exact: true }).click();
    const phone = page.getByLabel('Phone number', { exact: true });
    await phone.fill('5550102000');
    await page.route('**/portal/api/profile-update-requests/**', route => {
        expect(route.request().headers()['x-profile-person']).toBe(ids.person);
        return route.continue({ headers: { ...route.request().headers(), 'x-profile-person': wrong } });
    });
    await panel.getByRole('button', { name: 'Refresh requests', exact: true }).click();
    await expect(phone).toHaveCount(0);
    await expect(page.getByText('Fictional contact follow-up.', { exact: true })).toHaveCount(0);
    expect(await facts(page)).toEqual(baseline);
});
