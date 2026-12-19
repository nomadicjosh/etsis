const { recordAction, revealRecordAction } = require('./support/workspace-actions.cjs');
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = number => String(number).padStart(26, '0');
async function accessible(page) {
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => ({ id: item.id, nodes: item.nodes.map(node => node.target) }))).toEqual([]);
}

test('person managers maintain contact details without credential controls and keep failed form values', async ({ page }) => {
    const person = id(40), user = id(41);
    let current = { preferred_name: 'Avery', phone: '001234', address: 'Fictional campus\nFictional town', version: 3 };
    let reject = true;
    let emergency = { contacts: [], version: 0 };
    const emergencySaves = [];
    const saves = [], reads = [], errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const request = route.request(), path = new URL(request.url()).pathname;
        const data = request.postData() ? JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')) : null;
        let result = {};
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.startsWith('/sis/ui/data/')) result = { items: [{ id: person, owner_user_id: user, given_name: 'Alex', family_name: 'Example', institutional_id: 'S-EXAMPLE' }], next_after: null };
        else if (path === `/sis/ui/people/${person}/`) result = {
            person: { id: { value: person }, ownerUserId: { value: user }, givenName: 'Alex', familyName: 'Example', institutionalId: { value: 'S-EXAMPLE' } },
            students: [], employees: [], applications: [], accounts: []
        };
        else if (path === `/sis/ui/people/${person}/emergency-contacts/`) {
            if (data) { emergencySaves.push(data); emergency = { contacts: data.contacts, version: emergency.version + 1 }; }
            // Reads are shaped as EmergencyContactsQueryHandler returns them for staff.
            result = data ? { status: 'saved' } : { person_id: person, ...emergency };
        }
        else if (path === `/sis/ui/people/${person}/contact/`) {
            if (data) {
                expect(request.headers()['x-csrf-token']).toBe('fictional-test-token');
                saves.push(data);
                if (reject) {
                    reject = false;
                    return route.fulfill({ status: 409, json: { error: 'This record changed. Reload it before trying again.' } });
                }
                current = { ...data, version: current.version + 1 };
                result = { status: 'saved' };
            } else {
                reads.push(path);
                // Shaped as SisPersonEditorController::contact returns it.
                result = { person_id: person, mailing_managed: false, ...current };
            }
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/person-contact-fixture/');
    await page.locator('.workspace-nav-link[data-workspace="people"]').click();
    await page.getByLabel('Search this workspace').fill('Alex');
    await page.getByLabel('Search this workspace').press('Enter');
    await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
    expect(reads).toHaveLength(0);
    await expect(page.getByRole('button', { name: 'Manage sign-in account', exact: true, includeHidden: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Profile history', exact: true, includeHidden: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Contact information', exact: true }).click();
    await expect(page.getByLabel('Phone number', { exact: true })).toHaveValue('001234');
    await expect(page.getByLabel('Preferred name', { exact: true })).toHaveAttribute('maxlength', '80');
    await expect(page.getByLabel('Mailing address', { exact: true })).toHaveAttribute('maxlength', '500');
    await page.getByLabel('Preferred name', { exact: true }).fill('Updated preferred name');
    await page.getByLabel('Phone number', { exact: true }).fill('000555');
    await page.getByRole('button', { name: 'Save contact information', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('This record changed');
    await expect(page.getByLabel('Preferred name', { exact: true })).toHaveValue('Updated preferred name');
    await page.getByRole('button', { name: 'Save contact information', exact: true }).click();
    await expect.poll(() => reads.length).toBe(2);
    expect(saves[1]).toEqual({ preferred_name: 'Updated preferred name', phone: '000555', address: 'Fictional campus\nFictional town', version: 3 });
    await page.getByLabel('Mailing address', { exact: true }).fill('');
    await page.getByRole('button', { name: 'Save contact information', exact: true }).click();
    await expect.poll(() => saves.length).toBe(3);
    expect(saves[2]).toMatchObject({ address: '', version: 4 });
    await expect.poll(() => reads.length).toBe(3);
    await page.getByRole('button', { name: 'Emergency contacts', exact: true }).click();
    await page.getByRole('button', { name: 'Add emergency contact', exact: true }).click();
    const emergencyCard = page.locator('[data-emergency-list] fieldset').first();
    await emergencyCard.getByLabel('Name', { exact: true }).fill('Fictional Relative');
    await emergencyCard.getByLabel('Phone number', { exact: true }).fill('001234');
    await page.getByLabel('Preferred name', { exact: true }).fill('Another preferred name');
    await page.getByRole('button', { name: 'Save contact information', exact: true }).click();
    await expect.poll(() => reads.length).toBe(4);
    await expect(emergencyCard.getByLabel('Name', { exact: true })).toHaveValue('Fictional Relative');
    await page.getByRole('button', { name: 'Save emergency contacts', exact: true }).click();
    await expect.poll(() => emergencySaves.length).toBe(1);
    expect(emergencySaves[0].contacts[0]).toMatchObject({ name: 'Fictional Relative', phone: '001234' });
    await accessible(page);
    await page.setViewportSize({ width: 375, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await accessible(page);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(errors).toEqual([]);
});

test('person edits, linked account maintenance and bounded access controls', async ({ page }) => {
    const person = id(1); const user = id(2);
    const calls = []; const errors = []; let given = 'Alex'; let email = 'alex@example.invalid'; let version = 0; let enabled = true; let rejectSignIn = true;
    const grants = new Set();
    page.on('pageerror', error => errors.push(error.message));
    const profile = () => ({ id: { value: person }, ownerUserId: { value: user }, givenName: given, familyName: 'Example', institutionalId: { value: 'S-EXAMPLE' }, directoryRestricted: true, identityVersion: 0 });
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const body = route.request().postData();
        const data = body ? JSON.parse(new URLSearchParams(body).get('_workspace_json')) : null;
        if (data || route.request().method() !== 'GET') calls.push({ path, data, method: route.request().method() });
        let result = {};
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.startsWith('/sis/ui/data/')) result = { items: path.includes('/people/') ? [{ id: person, given_name: given, family_name: 'Example', institutional_id: 'S-EXAMPLE', owner_user_id: user }] : [], next_after: null };
        else if (path === `/sis/ui/people/${person}/`) result = { person: profile(), students: [], applications: [], employees: [], accounts: [] };
        else if (path === `/sis/ui/people/${person}/profile/`) {
            if (data) given = data.given_name;
            result = data ? { status: 'saved' } : { person: profile(), version: 1, revision: 'fictional-profile-revision' };
        } else if (path === `/sis/ui/people/${person}/account/`) result = { username: 'alex_example', email, version, minimum_password_length: 26, is_self: false, sign_in_enabled: enabled };
        else if (path.endsWith('/account/email/')) { email = data.email; version++; }
        else if (path.endsWith('/account/password/')) version++;
        else if (path === '/sis/ui/operation-id/') result = { id: id(800) };
        else if (path.endsWith('/account/sign-in/')) {
            expect(route.request().headers()['x-csrf-token']).toBe('fictional-test-token');
            if (rejectSignIn) {
                rejectSignIn = false;
                return route.fulfill({ status: 409, json: { error: 'Fictional conflict. Reload before changing access.' } });
            }
            enabled = data.sign_in_enabled; version++;
        }
        else if (path.startsWith('/sis/access/directory/')) {
            const roles = path.endsWith('/roles/');
            let items = Array.from({ length: 1000 }, (_, index) => ({ id: id(index + 100), name: roles ? `office-${index}` : `campus:permission:${index}`, description: 'Fictional definition', is_system: false, assigned: grants.has(id(index + 100)), effective: index === 1 || grants.has(id(index + 100)), assignable: true }));
            if (data.search) items = items.filter(item => item.name.includes(data.search));
            if (data.assigned_only) items = items.filter(item => item.assigned);
            if (data.after) items = items.filter(item => item.id > data.after);
            result = { items: items.slice(0, data.limit), next_after: items.length > data.limit ? items[data.limit - 1].id : null };
        } else if (/\/sis\/access\/roles\/[^/]+\/permissions\/[^/]+\/$/.test(path)) {
            const target = path.split('/').at(-2);
            if (route.request().method() === 'PUT') grants.add(target); else grants.delete(target);
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="people"]').click();
    await page.locator('#directory-search').fill('a');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
    expect(calls.filter(item => item.path.startsWith('/sis/access/directory/'))).toHaveLength(0);
    await page.getByRole('button', { name: 'Edit person profile', exact: true }).click();
    await page.getByLabel('Given name').fill('Alexandra');
    await page.getByLabel('Restrict public directory disclosure').uncheck();
    await page.getByRole('textbox', { name: 'Reason for profile correction', exact: true }).fill('Fictional profile correction.');
    await accessible(page);
    await page.getByRole('button', { name: 'Save person profile', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Alexandra Example');
    expect(calls.find(item => item.path.endsWith('/profile/'))?.data).toMatchObject({ given_name: 'Alexandra', directory_restricted: false, revision: 'fictional-profile-revision' });
    await recordAction(page, 'Manage sign-in account');
    await page.getByRole('button', { name: 'Change sign-in email', exact: true }).click();
    await page.getByLabel('Email address').fill('new@example.invalid');
    await page.getByRole('button', { name: 'Save sign-in email', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('new@example.invalid');
    await page.getByRole('button', { name: 'Reset password', exact: true }).click();
    await page.getByLabel('New password (at least 26 characters)', { exact: false }).fill('fictional-new-password-for-an-account');
    await page.getByLabel('Confirm new password').fill('fictional-new-password-for-an-account');
    await accessible(page);
    await page.getByRole('button', { name: 'Save new password', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('alex_example');
    expect(calls.find(item => item.path.endsWith('/account/password/'))?.data.version).toBe(1);
    await page.getByRole('button', { name: 'Disable sign-in', exact: true }).click();
    await page.getByLabel('Reason for sign-in change').fill('Fictional approved access review');
    await accessible(page);
    await page.getByRole('button', { name: 'Confirm disable sign-in', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Fictional conflict');
    await expect(page.getByLabel('Reason for sign-in change')).toHaveValue('Fictional approved access review');
    await page.getByRole('button', { name: 'Confirm disable sign-in', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Enable sign-in', exact: true })).toBeVisible();
    const decisions = calls.filter(item => item.path.endsWith('/account/sign-in/'));
    expect(decisions[0].data).toEqual({ sign_in_enabled: false, version: 2,
        operation_id: id(800), reason: 'Fictional approved access review' });
    expect(decisions[1].data).toEqual(decisions[0].data);
    await page.getByRole('button', { name: 'Enable sign-in', exact: true }).click();
    await page.getByLabel('Reason for sign-in change').fill('Fictional restored access');
    await page.getByRole('button', { name: 'Confirm enable sign-in', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Disable sign-in', exact: true })).toBeVisible();
    expect(calls.filter(item => item.path.endsWith('/account/sign-in/')).at(-1).data.sign_in_enabled).toBe(true);

    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    await page.locator('.workspace-nav-link[data-workspace="access"]').click();
    await expect(page.locator('#access-roles .role-card')).toHaveCount(50);
    await page.getByRole('button', { name: 'Next page', exact: true }).click();
    await expect(page.locator('#access-roles')).toContainText('office-50');
    await page.getByRole('button', { name: 'Previous page', exact: true }).click();
    await expect(page.locator('#access-roles')).toContainText('office-0');
    await page.locator('#access-roles .role-card').first().click();
    await expect(page.locator('#drawer-body .permission-picker input[type="checkbox"]')).toHaveCount(50);
    await expect(page.locator('#drawer-body')).toContainText('Effective through a role or permission group.');
    await page.getByRole('checkbox', { name: /^campus:permission:0\b/ }).check();
    await expect.poll(() => calls.filter(item => item.method === 'PUT').length).toBe(1);
    await expect(page.locator('#drawer-body .permission-picker input[type="checkbox"]')).toHaveCount(50);
    await page.getByLabel('Show direct assignments only').check();
    await expect(page.locator('#drawer-body .permission-picker input[type="checkbox"]')).toHaveCount(1);
    await accessible(page);
    expect(calls.filter(item => item.path.startsWith('/sis/access/directory/')).every(item => item.data.limit === 50)).toBe(true);
    await page.setViewportSize({ width: 375, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await accessible(page);
    expect(errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('staff review original application answers and revoke report sharing', async ({ page }) => {
    const app = id(20); const person = id(21); const report = id(22); const user = id(23);
    let status = 'submitted'; let shared = true; const sent = [];
    const submission = { form: { name: 'Original application revision', fields: [
        { key: 'returning', label: 'Returning student?', type: 'checkbox' },
        { key: 'statement', label: 'Personal statement', type: 'textarea' },
    ] }, answers: { returning: false, statement: '<script>fictional</script> A personal statement.' } };
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        if (data) sent.push({ path, data });
        let result = {};
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.startsWith('/sis/ui/data/')) result = { items: path.includes('/applications/') ? [{ id: app, given_name: 'Jamie', family_name: 'Example', status }] : path.includes('/reports/') ? [{ id: report, name: 'Fictional student report' }] : [], next_after: null };
        else if (path === `/sis/applications/${app}/review/`) result = { application: { id: { value: app }, status, version: 0 }, person: { id: { value: person }, givenName: 'Jamie', familyName: 'Example', institutionalId: { value: 'S-EXAMPLE' } }, labels: { program_code: 'BSCS', program_title: 'Computing', term_code: '26/FA' }, submission: { form_name: submission.form.name, form_version: 1 } };
        else if (path === `/sis/applications/${app}/answers/`) result = { ...submission,
            versions: [], revision_id: null, submitted_term_code: null,
            application_status: status, can_revise: false, can_request: false };
        else if (path.endsWith('/decision/review/')) result = {
            application_id: app, person_id: person, decision_id: id(25), version: 0, evidence: [],
            status: 'accepted', source: {program_code: 'BSCS', program_title: 'Computing', entry_term_code: '26/FA',
                submission: {form_name: 'Original application revision', form_version: 1}},
            person: {given_name: 'Jamie', family_name: 'Example', institutional_id: 'S-EXAMPLE'},
            effective_on: '2026-08-10', review_token: 'fictional-acceptance-token',
        };
        else if (path.endsWith('/decision/commit/')) {
            status = 'accepted';
            result = { application_id: app, decision_id: id(25), version: 1, status };
        }
        else if (path === `/sis/reports/${report}/`) result = { id: report, name: 'Fictional student report', active: null, can_manage: true, can_run: true };
        else if (path.endsWith('/shares/list/')) result = { items: shared ? [{ id: id(24), user_id: user, given_name: 'Alex', family_name: 'Example' }] : [], next_after: null };
        else if (path.endsWith('/revoke/')) shared = false;
        await route.fulfill({ json: result });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="applications"]').click();
    await page.getByRole('button', { name: 'Jamie Example', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Original application revision');
    await expect(page.locator('#drawer-body')).toContainText('No');
    await expect(page.locator('#drawer-body')).toContainText('<script>fictional</script>');
    expect(await page.locator('#drawer-body script').count()).toBe(0);
    await accessible(page);
    await page.getByRole('button', { name: 'Accept application', exact: true }).click();
    await page.getByLabel('Reason for admissions decision').fill('Fictional reviewed acceptance');
    await page.getByRole('button', { name: 'Review admissions decision', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm acceptance', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Matriculate student', exact: true })).toBeVisible();
    expect(sent.find(item => item.path.endsWith('/decision/review/'))?.data).toEqual({
        decision: 'accept', reason: 'Fictional reviewed acceptance', documents: [],
    });
    expect(sent.find(item => item.path.endsWith('/decision/commit/'))?.data).toEqual({ review_token: 'fictional-acceptance-token' });
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    await page.locator('.workspace-nav-link[data-workspace="reports"]').click();
    await page.getByRole('button', { name: 'Fictional student report', exact: true }).click();
    await page.getByRole('button', { name: 'Manage report sharing', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Alex Example');
    await accessible(page);
    await page.getByRole('button', { name: 'Revoke share', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm share revocation', exact: true }).click();
    await expect.poll(() => sent.filter(item => item.path.endsWith('/revoke/')).length).toBe(1);
    await page.getByRole('button', { name: 'Manage report sharing', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('This report has no explicit shares.');
});

test('My profile matches the campus workspace and submits only owner profile fields', async ({ page }) => {
    const posted = [];
    await page.route('**/admin/profile/update/', async route => {
        const body = new URLSearchParams(route.request().postData());
        posted.push(Object.fromEntries(body));
        await route.fulfill({ contentType: 'text/html', body: '<!doctype html><html lang="en"><title>Fictional saved profile</title><body><main><h1>Fictional profile saved</h1></main></body></html>' });
    });
    await page.goto('/admin/profile/');
    await expect(page.getByRole('heading', { name: 'My profile.' })).toBeVisible();
    await expect(page.getByLabel('Username')).toHaveValue('alex_example');
    await expect(page.getByLabel('Username')).toHaveAttribute('readonly', '');
    expect(await page.locator('[name="role"], [name="user_id"]').count()).toBe(0);
    await accessible(page);
    await page.getByLabel('New password', { exact: true }).fill('fictional-owner-profile-password');
    await page.getByLabel('Confirm new password').fill('different-fictional-owner-password');
    await page.getByRole('button', { name: 'Save my password', exact: true }).click();
    await expect(page.locator('#profile-password-error')).toBeVisible();
    expect(posted).toHaveLength(0);
    await page.setViewportSize({ width: 375, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await accessible(page);
    await page.getByLabel('Given name').fill('A');
    await page.getByRole('button', { name: 'Save my details', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Fictional profile saved' })).toBeVisible();
    expect(posted[0]).toMatchObject({ first_name: 'A', last_name: 'Example', email: 'alex@example.invalid', csrf_token: 'fictional-test-token', _method: 'PUT' });
    expect(posted[0].role).toBeUndefined(); expect(posted[0].user_id).toBeUndefined();
});

test('profile history loads on demand, pages a fixed review, and never replaces a later screen', async ({ page }) => {
    const person = id(90), user = id(91);
    const calls = [], errors = [];
    let head = 22, rejectOlder = true, substitutePerson = false, delay = false, release = null;
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const request = route.request(), path = new URL(request.url()).pathname;
        const data = request.postData() ? JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')) : null;
        let result = {};
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.startsWith('/sis/ui/data/')) result = { items: [{ id: person, owner_user_id: user,
            given_name: 'Fictional', family_name: 'Person', institutional_id: 'S-FICTIONAL' }], next_after: null };
        else if (path === `/sis/ui/people/${person}/`) result = {
            person: { id: { value: person }, ownerUserId: { value: user }, givenName: 'Fictional',
                familyName: 'Person', institutionalId: { value: 'S-FICTIONAL' } },
            students: [], employees: [], applications: [], accounts: []
        };
        else if (path === `/sis/ui/people/${person}/history/`) {
            expect(request.headers()['x-csrf-token']).toBe('fictional-test-token');
            calls.push(data);
            if (data.after && rejectOlder) {
                rejectOlder = false;
                return route.fulfill({ status: 409, json: { error: 'Fictional unavailable history. Try again.' } });
            }
            if (delay) await new Promise(resolve => { release = resolve; });
            const through = data.through_version ?? head;
            const first = through - data.after;
            const sequences = Array.from({ length: Math.min(20, first) }, (_, index) => first - index);
            result = { person_id: substitutePerson ? id(92) : person, after: data.after,
                items: sequences.map(sequence => ({ sequence, category: 'Contact information',
                action: sequence === 1 ? 'Existing details first recorded' : 'Updated',
                fields: sequence === 1 ? [] : ['Phone number'], earlier_details_unknown: sequence === 1,
                recorded_at: '2026-11-14T10:00:00.000000Z', effective_at: '2026-11-14T10:00:00.000000Z',
                recorded_by: '<script>' + 'FictionalRecorder'.repeat(12) + '</script>' })), through_version: through,
                next_after: first > 20 ? data.after + 20 : null, earlier_history_unknown: true };
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="people"]').click();
    await page.getByLabel('Search this workspace').fill('Fictional');
    await page.getByLabel('Search this workspace').press('Enter');
    await page.getByRole('button', { name: 'Fictional Person', exact: true }).click();
    expect(calls).toHaveLength(0);
    await (await revealRecordAction(page, 'Profile history')).focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('list', { name: 'Recorded profile changes' }).locator('li')).toHaveCount(20);
    await expect(page.locator('#drawer-body')).toContainText('Showing 20 of 22 recorded changes.');
    await expect(page.locator('#drawer-body')).toContainText('Earlier profile history is unknown');
    expect(await page.locator('#drawer-body script').count()).toBe(0);
    await accessible(page);
    head = 23;
    await page.getByRole('button', { name: 'Load older changes', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Fictional unavailable history');
    await expect(page.getByRole('list', { name: 'Recorded profile changes' }).locator('li')).toHaveCount(20);
    await page.getByRole('button', { name: 'Load older changes', exact: true }).click();
    await expect(page.getByRole('list', { name: 'Recorded profile changes' }).locator('li')).toHaveCount(22);
    expect(calls[1]).toEqual({ after: 20, through_version: 22 });
    expect(calls[2]).toEqual(calls[1]);
    await expect(page.getByRole('button', { name: 'Load older changes', exact: true })).toBeHidden();
    await page.getByRole('button', { name: 'Refresh history', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Showing 20 of 23 recorded changes.');
    await page.setViewportSize({ width: 375, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(await page.locator('#drawer-body').evaluate(element => element.scrollWidth <= element.clientWidth)).toBe(true);
    await accessible(page);
    substitutePerson = true;
    await page.getByRole('button', { name: 'Load older changes', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Recorded changes are unavailable for this account.');
    await expect(page.getByRole('list', { name: 'Recorded profile changes' }).locator('li')).toHaveCount(0);
    substitutePerson = false;
    delay = true;
    await page.getByRole('button', { name: 'Refresh history', exact: true }).click();
    await expect.poll(() => typeof release).toBe('function');
    await page.getByRole('button', { name: 'Back to person', exact: true }).click();
    release();
    await expect(page.getByRole('button', { name: 'Contact information', exact: true })).toBeVisible();
    await expect(page.getByRole('list', { name: 'Recorded profile changes' })).toHaveCount(0);
    expect(errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});
