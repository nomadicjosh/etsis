const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = number => String(number).padStart(26, '0');
const locked = 'This record is temporarily locked while it is checked. Other work is unaffected. '
    + 'Try again later or contact the office that manages it.';
async function accessible(page) {
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => ({ id: item.id, nodes: item.nodes.map(node => node.target) }))).toEqual([]);
}

test('a contained record shows the calm locked message, keeps the typed values and other records still save', async ({ page }) => {
    const person = id(40), user = id(41);
    const current = { preferred_name: 'Avery', phone: '001234', address: 'Fictional campus', version: 3 };
    let emergency = { contacts: [], version: 0 };
    const saves = [], emergencySaves = [], errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const request = route.request(), path = new URL(request.url()).pathname;
        const data = request.postData() ? JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')) : null;
        let result = {};
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.startsWith('/sis/ui/data/')) result = { items: [{ id: person, owner_user_id: user, given_name: 'Alex', family_name: 'Example', institutional_id: 'S-EXAMPLE' }], next_after: null };
        else if (path === `/sis/ui/people/${person}/`) result = {
            person: { id: { value: person }, ownerUserId: { value: user }, givenName: 'Alex', familyName: 'Example', institutionalId: { value: 'S-EXAMPLE' } },
            students: [], employees: [], applications: [], accounts: [],
        };
        else if (path === `/sis/ui/people/${person}/contact/`) {
            if (data) {
                saves.push(data);
                // SisPrivacyMiddleware's response for a stream contained with sis:history:contain.
                return route.fulfill({ status: 409, json: { error: locked }, headers: { 'Cache-Control': 'private, no-store' } });
            }
            result = { person_id: person, mailing_managed: false, ...current };
        } else if (path === `/sis/ui/people/${person}/emergency-contacts/`) {
            if (data) { emergencySaves.push(data); emergency = { contacts: data.contacts, version: emergency.version + 1 }; }
            result = data ? { status: 'saved' } : { person_id: person, ...emergency };
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/person-contact-fixture/');
    await page.locator('.workspace-nav-link[data-workspace="people"]').click();
    await page.getByLabel('Search this workspace').fill('Alex');
    await page.getByLabel('Search this workspace').press('Enter');
    await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
    await page.getByRole('button', { name: 'Contact information', exact: true }).click();
    await page.getByLabel('Preferred name', { exact: true }).fill('Fictional typed name');
    await page.getByRole('button', { name: 'Save contact information', exact: true }).click();
    const alert = page.getByRole('alert').filter({ hasText: 'temporarily locked' });
    await expect(alert).toContainText('Other work is unaffected');
    await expect(page.getByText('Unable to complete the request')).toHaveCount(0);
    await expect(page.getByLabel('Preferred name', { exact: true })).toHaveValue('Fictional typed name');
    expect(saves).toHaveLength(1);
    await accessible(page);
    await page.setViewportSize({ width: 320, height: 800 });
    await expect(alert).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await accessible(page);
    await page.setViewportSize({ width: 1280, height: 800 });
    // Another record of the same person is unaffected.
    await page.getByRole('button', { name: 'Emergency contacts', exact: true }).click();
    await page.getByRole('button', { name: 'Add emergency contact', exact: true }).click();
    const card = page.locator('[data-emergency-list] fieldset').first();
    await card.getByLabel('Name', { exact: true }).fill('Fictional Relative');
    await card.getByLabel('Phone number', { exact: true }).fill('001234');
    await page.getByRole('button', { name: 'Save emergency contacts', exact: true }).click();
    await expect.poll(() => emergencySaves.length).toBe(1);
    expect(saves).toHaveLength(1);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(errors).toEqual([]);
});
