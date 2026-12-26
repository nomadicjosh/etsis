const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = number => String(number).padStart(26, '0');

async function openDocuments(page) {
    const application = id(1), person = id(2), upload = id(3), writes = [], errors = [];
    let uploaded = false, ready = false, statusReads = 0, firstInventoryAfterUpload = true;
    page.on('pageerror', error => errors.push(error.message));
    await page.route(/\/(?:portal\/api|sis\/forms)\//, async route => {
        const request = route.request(), path = new URL(request.url()).pathname;
        let json;
        if (/^\/portal\/api\/(admissions|academic|transcript|standing|registration|advising|enrollment|graduation)-updates\/$/.test(path)
            || ['/portal/api/announcements/', '/portal/api/registration-open/'].includes(path)) json = { items: [], unread_count: 0 };
        else if (path === '/portal/api/notification-preferences/') json = { preferences: { sound: false, sound_id: 'none', keep_visible: false } };
        else if (path === '/portal/api/service-fees/page/') json = { purpose: 'application', items: [], next_after: null, person_id: person, after: null };
        else if (path === '/portal/api/applications/') {
            statusReads++;
            json = { person_id: person, items: [{ id: application, person_id: person, status: 'submitted',
                program_id: id(4), entry_term_id: id(5), program_code: 'BA.ART', program_title: 'Fictional Arts', term_code: '26/FA', submission_id: null }] };
        } else if (path === `/portal/api/applications/${application}/documents/`) {
            if (request.method() === 'POST') {
                expect(request.headers()['content-type']).toMatch(/^multipart\/form-data; boundary=/);
                expect(request.headers()['x-csrf-token']).toBe('fictional-test-token');
                expect(request.postData()).toContain(upload);
                writes.push(path); uploaded = true; json = { id: upload, status: 'quarantined' };
            } else {
                if (uploaded && firstInventoryAfterUpload) {
                    firstInventoryAfterUpload = false;
                    return route.fulfill({ status: 503, json: { error: 'Fictional withheld inventory diagnostic' } });
                }
                json = { application_id: application, channel: 'owner', enabled: true, can_retain: false, upload_id: upload, max_bytes: 5242880, items: uploaded ? [{
                id: upload, applicant_visible: true, name: 'fictional.pdf', bytes: 50, status: ready ? 'ready' : 'quarantined', version: ready ? 3 : 1,
                created_at: '2026-11-17T00:00:00.000000Z', expires_at: '2027-11-17T00:00:00.000000Z', can_download: ready,
                }] : [] };
            }
        } else if (path.includes('/active/')) json = { id: id(9), fields: [], layout: [], submission_id: id(10) };
        else throw new Error(`Unexpected request: ${path}`);
        await route.fulfill({ json, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/portal/apply/');
    await page.getByRole('button', { name: /Documents for BA.ART/ }).click();
    return { application, upload, writes, errors, reads: () => statusReads, markReady: () => { ready = true; } };
}

test('applicants upload privately in a full-width panel while status refresh preserves their selection', async ({ page }) => {
    const { application, upload, writes, errors, reads: statusReads, markReady } = await openDocuments(page);
    const input = page.getByLabel('Choose a document', { exact: true });
    await input.setInputFiles({ name: 'fictional.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\nFictional document.\n%%EOF') });
    expect(await input.locator('xpath=ancestor::table').count()).toBe(0);
    const reads = statusReads();
    await page.getByRole('button', { name: 'Refresh status', exact: true }).click();
    await expect(page.getByText('Save or clear document changes before starting another task.', { exact: true })).toBeVisible();
    expect(statusReads()).toBe(reads);
    expect(await input.evaluate(element => element.files.length)).toBe(1);
    await page.getByRole('button', { name: 'Upload document', exact: true }).click();
    const panel = page.getByRole('region', { name: 'Application documents', exact: true });
    await expect(panel.getByRole('alert')).toBeFocused();
    await expect(panel).not.toContainText('Fictional withheld inventory diagnostic');
    await expect(input).toBeDisabled();
    await page.getByRole('button', { name: 'Refresh status', exact: true }).click();
    expect(statusReads()).toBe(reads);
    await panel.getByRole('button', { name: 'Retry document list', exact: true }).press('Enter');
    await expect(page.getByText('Waiting for safety scan', { exact: true })).toBeVisible();
    expect(writes).toHaveLength(1);
    expect(await page.getByRole('link', { name: 'Download', exact: true }).count()).toBe(0);
    markReady();
    await page.getByRole('button', { name: 'Refresh documents', exact: true }).click();
    await expect(page.getByRole('link', { name: 'Download', exact: true })).toHaveAttribute('href',
        `/portal/api/applications/${application}/documents/${upload}/download/`);
    // The upload time reads in the institution's named zone (the test router uses America/Los_Angeles).
    await expect(panel.locator('.admission-document-card')).toContainText(/Uploaded Nov 16, 2026, 4:00\sPM Pacific Standard Time/);
    await expect(page.getByText('Retention controls', { exact: true })).toHaveCount(0);
    await page.setViewportSize({ width: 390, height: 844 });
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => item.id)).toEqual([]); expect(errors).toEqual([]);

    const previous = await panel.getByRole('button', { name: 'Refresh documents' }).elementHandle();
    let attempts = 0;
    await page.route('**/applications/*/documents/', route => {
        attempts++;
        return route.fulfill({ status: 403, json: { error: 'Private upload diagnostic' } });
    });
    await input.setInputFiles({ name: 'another.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4') });
    const selected = await input.elementHandle();
    await panel.getByRole('button', { name: 'Upload document', exact: true }).click();
    await expect(panel.getByRole('status')).toBeFocused();
    await expect(panel).toHaveText('Application documents are no longer available with your current access.');
    expect(await selected.evaluate(field => field.files.length)).toBe(0);
    await expect(panel.locator('button, a, input')).toHaveCount(0);
    await previous.evaluate(button => button.click());
    await page.getByRole('button', { name: /Documents for BA.ART/ }).click();
    await expect(panel).toBeHidden();
    await page.unroute('**/applications/*/documents/');
    await page.getByRole('button', { name: /Documents for BA.ART/ }).click();
    await expect(panel.getByRole('link', { name: 'Download' })).toBeVisible();
    for (const mismatch of [{ application_id: id(31) }, { channel: 'staff' }, { applicant_visible: false }]) {
        await page.route('**/applications/*/documents/', route => route.fulfill({ json: {
            application_id: application, channel: 'owner', enabled: true, can_retain: false,
            ...mismatch, items: [{ id: upload, applicant_visible: mismatch.applicant_visible ?? true,
                name: 'Fictional unrelated.pdf', can_download: true, status: 'ready' }],
        } }), { times: 1 });
        await panel.getByRole('button', { name: 'Refresh documents' }).click();
        await expect(panel).toHaveText('Application documents are no longer available with your current access.');
        await expect(panel.locator('button, a, input')).toHaveCount(0);
        await page.getByRole('button', { name: /Documents for BA.ART/ }).click();
        await page.getByRole('button', { name: /Documents for BA.ART/ }).click();
        await expect(panel.getByRole('link', { name: 'Download' })).toBeVisible();
    }
    expect(attempts).toBe(1);
    expect(writes).toHaveLength(1);
    expect(errors).toEqual([]);
});

for (const changed of ['application_id', 'channel', 'upload_id', 'receipt', 'denied']) {
    test('a private document lookup clears the applicant panel on ' + changed, async ({ page }) => {
        const { application, writes, errors } = await openDocuments(page);
        const panel = page.getByRole('region', { name: 'Application documents', exact: true });
        const field = panel.getByLabel('Saved upload reference');
        const file = await panel.getByLabel('Choose a document').elementHandle();
        await file.setInputFiles({ name: 'private.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4') });
        const original = { application_id: application, channel: 'owner', upload_id: id(85),
            receipt: { status: 'ready', uploaded_at: '2026-11-17T00:00:00Z' } };
        let reads = 0;
        await page.route('**/documents/receipt/', route => {
            expect(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')))
                .toEqual({ upload_id: id(85) });
            if (++reads === 1) return route.fulfill({ status: 503, json: {} });
            if (reads === 2) return route.fulfill({ json: { ...original, receipt: null } });
            if (reads === 3) return route.fulfill({ json: original });
            if (changed === 'denied') return route.fulfill({ status: 403, json: {} });
            return route.fulfill({ json: { ...original, [changed]: changed === 'channel' ? 'staff' : id(47) } });
        });
        await field.fill('bad');
        await field.press('Enter');
        await expect(field).toBeFocused();
        expect(reads).toBe(0);
        await field.fill(id(85));
        await field.press('Enter');
        await expect(panel).toContainText('The upload could not be checked.');
        await field.press('Enter');
        await expect(panel).toContainText('No matching upload could be verified');
        await field.press('Enter');
        await expect(panel).toContainText('Upload confirmed');
        await expect(panel).toContainText('Current scan status · Available');
        await field.press('Enter');
        await expect(panel).toHaveText('Application documents are no longer available with your current access.');
        expect(await file.evaluate(input => input.files.length)).toBe(0);
        expect(writes).toHaveLength(0);
        expect(errors).toEqual([]);
    });
}
