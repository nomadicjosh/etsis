const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
const student = id(1), section = id(2), enrollment = id(99), operation = id(4), term = id(5);
function choicePage(data, first, more = !data.after) {
    const items = [first];
    if (more) {
        for (let i = 1; i < 20; i++) {
            const ref = Number(first.enrollment_id) - i;
            items.push({ id: id(10000 + ref), enrollment_id: id(ref), code: 'OPT.' + ref + '.A',
                course_code: 'OPT.' + ref, course_title: 'Optional course ' + ref, term_code: '26/FA' });
        }
    }
    return { student_id: student, search: data.search, after: data.after || null,
        items, next_after: more ? items.at(-1).enrollment_id : null };
}
async function accessible(page) {
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
}
async function fixture(page, late = false, courseCharge = late ? 'kept' : 'reversed') {
    const sent = [], errors = []; let committed = false;
    page.on('pageerror', error => errors.push(error.message));
    const plan = { student_id: student, section_id: section, enrollment_id: enrollment, version: 0,
        has_earned_ceus: late,
        ...(late ? { withdrawal_credit: { basis_points: 5000, minor: 5001, currency: 'USD', charge_count: 1 } } : {}),
        operation_id: operation, revision: 'a'.repeat(64), effective_on: '2026-08-10',
        section_code: 'MATH.101.A', given_name: 'Alex', family_name: 'Example', institutional_id: 'S-FICTIONAL',
        outcome: { delete_records: !late, grade_code: late ? 'D' : null, counts_gpa: late, term_code: '26/FA', grace_ends_on: '2026-08-15' } };
    const receipt = { ...plan, academic_records_removed: !late, grade_code: late ? 'D' : null, course_charge: courseCharge, cash_refund_issued: false };
    await page.route(/\/(?:sis|portal\/api)\//, async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData(); const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        if (data) sent.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
        let result = {}, status = 200;
        if (path.includes('/drop-plans/') || path.includes('/drop-plan/')) {
            const second = id(6);
            if (path.endsWith('/choices/')) result = choicePage(data, { id: data.after ? second : section, enrollment_id: data.after ? id(11) : enrollment,
                code: data.after ? 'CHEM.101L.A' : 'CHEM.101.A', course_code: data.after ? 'CHEM.101L' : 'CHEM.101',
                course_title: 'Fictional <b>course</b>', term_code: '26/FA' });
            else if (path.endsWith('/review/')) result = { student_id: student, operation_id: operation, revision: 'a'.repeat(64),
                review_token: 'fictional-drop-plan-proof', student: { given_name: 'Alex', family_name: 'Example', institutional_id: 'S-FICTIONAL' }, courses: [
                    { ...plan, section_code: 'CHEM.101.A', outcome: { ...plan.outcome, delete_records: true } },
                    { ...plan, section_id: second, enrollment_id: id(11), section_code: 'CHEM.101L.A', has_earned_ceus: true,
                        withdrawal_credit: { basis_points: 5000, minor: 5001, currency: 'USD', charge_count: 1 },
                        outcome: { ...plan.outcome, delete_records: false, grade_code: 'W' } },
                ] };
            else if (path.endsWith('/commit/')) { status = 500; result = { error: 'Fictional interrupted confirmation. Check saved drops.' }; }
            else result = { drop_plan_id: operation, student_id: student, removed: 1, withdrawn: 1, drops: [{ section_id: section, operation_id: id(14) }, { section_id: second, operation_id: id(15) }] };
        }
        else if (path.endsWith('/drop-review/')) result = plan;
        else if (path === '/sis/registrations/drop/' || path === '/portal/api/drop/') {
            committed = true; status = 500; result = { error: 'Fictional interrupted connection. Check saved drop.' };
        } else if (path.includes('/course-drops/') || path.includes('/drop-receipts/')) result = receipt;
        else if (path.endsWith('/drop-policy/review/')) result = { publication_id: operation, version: 0, definition: { term_id: term, grace_ends_on: '2026-08-15', timezone: 'America/Los_Angeles', windows: data.windows }, review_token: 'fictional-review' };
        else if (path.endsWith('/drop-policy/commit/')) result = { publication_id: operation, version: 0 };
        else if (path.endsWith('/drop-policy/')) result = data ? { status: 'saved' } : { term: { code: '26/FA', add_drop_ends_on: '2026-08-15' }, can_manage_credits: true, version: -1, default_policy: true, windows: [{ through: null, grade_code: 'W' }] };
        else if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/students/') result = { items: [{ id: student, given_name: 'Alex', family_name: 'Example', institutional_id: 'S-FICTIONAL', active: 1 }], next_after: null };
        else if (path === '/sis/ui/data/terms/') result = { items: [{ id: term, code: '26/FA', starts_on: '2026-08-01', ends_on: '2026-12-20', add_drop_ends_on: '2026-08-15' }], next_after: null };
        else if (path === `/sis/students/${student}/record/`) result = { id: student, person_id: id(9), given_name: 'Alex', family_name: 'Example', active: true, institutional_id: 'S-FICTIONAL', primary_program: { code: 'BS.CS', title: 'Computing' }, entry_term: { code: '26/FA' } };
        else if (path === `/sis/ui/context/enrollments/${student}/`) result = { items: committed && !late ? [] : [{ id: enrollment, course_code: 'MATH.101', section_code: 'MATH.101.A', section_id: section, status: committed ? 'W' : 'N' }], next_after: null };
        else if (path.startsWith('/sis/')) result = { items: [], next_after: null };
        else if (['/portal/api/student-links/', '/portal/api/registration-context/'].includes(path)) result = { person: { id: id(9), given_name: 'Alex', family_name: 'Example', institutional_id: 'S-FICTIONAL' }, students: [{ id: student, enrollments: committed && !late ? [] : [{ id: enrollment, section_id: section, course_code: 'MATH.101', section_code: 'MATH.101.A', status: committed ? 'W' : 'N' }] }], applications: [], restrictions: [], accounts: [], news: [], transcript_requests: [] };
        else if (path.endsWith('/degree-programs/')) result = { student_id: path.split('/')[4], after: null, items: [], next_after: null };
        else if (path === '/portal/api/courses/') result = { items: [], next_after: null };
        await route.fulfill({ status, json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    return { sent, errors, plan };
}

for (const charge of ['reversed', 'none']) test(`registrar recovers a committed early drop with charge outcome ${charge} without another write`, async ({ page }) => {
    const f = await fixture(page, false, charge);
    await page.goto('/admin/registration-plan-fixture/');
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.locator('#directory-search').fill('a');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('original course charge');
    await expect(page.locator('#drawer-body')).toContainText('Alex Example');
    await page.setViewportSize({ width: 375, height: 812 }); await accessible(page);
    await page.getByRole('button', { name: 'Confirm course drop' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'The result is uncertain.' })).toBeFocused();
    await page.getByRole('button', { name: 'Check saved drop' }).click();
    await expect(page.locator('#workspace-status')).toContainText('Course removed');
    await expect(page.locator('#workspace-status')).toContainText(charge === 'reversed'
        ? 'The original course charge was reversed.' : 'There was no course charge to reverse.');
    await expect(page.locator('#workspace-status')).toContainText('This decision did not issue a cash refund.');
    await expect(page.locator('#drawer-body').getByRole('heading', { name: 'Saved course drop' })).toBeFocused();
    await expect(page.getByRole('button', { name: 'View this enrollment in registration history' })).toBeVisible();
    expect(f.sent.filter(r => r.path === '/sis/registrations/drop/')).toHaveLength(1);
    expect(f.sent.find(r => r.path === '/sis/registrations/drop/')).toMatchObject({ csrf: 'fictional-test-token', data: { enrollment_id: enrollment, operation_id: operation, revision: 'a'.repeat(64), effective_on: '2026-08-10', version: 0 } });
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('catalog staff build dated grade periods in a responsive term policy editor', async ({ page }) => {
    const f = await fixture(page);
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="courses"]').click();
    await page.getByRole('link', { name: 'Terms', exact: true }).click();
    await page.getByRole('button', { name: '26/FA', exact: true }).click();
    await page.getByRole('button', { name: 'Drop / withdrawal policy' }).click();
    await page.getByRole('button', { name: 'Add grade period' }).click();
    await page.getByLabel('Through date (inclusive)').fill('2026-09-01');
    await page.getByLabel('Catalog grade code').first().fill('D');
    await page.getByLabel('Account credit (% of original registration charges)').first().fill('50.25');
    await page.getByLabel('Account credit (% of original registration charges)').last().fill('0');
    await page.setViewportSize({ width: 320, height: 812 }); await accessible(page);
    await page.getByLabel('Reason for policy change').fill('Fictional institutional approval');
    await page.getByRole('button', { name: 'Review policy', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Completed drops');
    await expect(page.locator('#drawer-body')).toContainText('50.25% registration-charge account credit');
    await page.getByRole('button', { name: 'Revise', exact: true }).click();
    await expect(page.getByLabel('Account credit (% of original registration charges)').first()).toHaveValue('50.25');
    await page.getByRole('button', { name: 'Review policy', exact: true }).click();
    await page.getByRole('button', { name: 'Publish policy', exact: true }).click();
    await expect(page.locator('#workspace-status')).toContainText('Term drop policy published');
    expect(f.sent.find(r => r.path.endsWith('/drop-policy/review/'))?.data).toEqual({ reason: 'Fictional institutional approval', version: -1, windows: [{ through: '2026-09-01', grade_code: 'D', credit_basis_points: 5025 }, { through: null, grade_code: 'W', credit_basis_points: 0 }] });
    expect(f.errors).toEqual([]);
});

for (const [late, charge, description] of [
    [false, 'reversed', 'early reversal'], [true, 'kept', 'late D with retained charge'], [false, 'none', 'early drop with no charge'],
]) test(`student reviews ${description} and recovers an interrupted drop`, async ({ page }) => {
    const f = await fixture(page, late, charge);
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    await expect(page.locator('#campus-dialog')).toContainText(late ? 'grade D' : 'does not issue a cash refund');
    if (late) {
        await expect(page.locator('#campus-dialog')).toContainText('Keep its charge');
        await expect(page.locator('#campus-dialog')).toContainText('preserves the independently recorded CEUs');
        await expect(page.locator('#campus-dialog')).toContainText('Scheduled account credit: $50.01');
        await expect(page.locator('#campus-dialog')).toContainText('does not issue a cash refund');
    }
    await page.setViewportSize({ width: 375, height: 812 }); await accessible(page);
    await page.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'The result is uncertain.' })).toBeFocused();
    await page.getByRole('button', { name: 'Check saved drop' }).click();
    const confirmation = page.locator('.student-registration-workspace').getByRole('status')
        .filter({ hasText: late ? 'grade D' : 'course was removed' });
    await expect(confirmation).toBeVisible();
    await expect(page.getByRole('button', { name: 'View dropped or withdrawn enrollment status', exact: true })).toBeVisible();
    if (late) await expect(confirmation).toContainText('$50.01');
    await expect(confirmation).toContainText({
        reversed: 'The original course charge was reversed.',
        none: 'There was no course charge to reverse.',
        kept: 'The withdrawal did not reverse a course charge.',
    }[charge]);
    await expect(confirmation).toContainText('This decision did not issue a cash refund.');
    expect(f.sent.filter(r => r.path === '/portal/api/drop/')).toHaveLength(1);
    expect(f.sent.every(r => r.csrf === 'fictional-test-token')).toBe(true);
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});


for (const owner of [false, true]) test(`${owner ? 'student' : 'staff'} selects courses across pages and confirms one accessible drop plan`, async ({ page }) => {
    const f = await fixture(page);
    if (owner) await page.goto('/portal/student/registration/');
    else {
        await page.goto('/admin/registration-plan-fixture/');
        await page.locator('.workspace-nav-link[data-workspace="students"]').click();
        await page.locator('#directory-search').fill('a'); await page.locator('#directory-search').press('Enter');
        await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
    }
    await page.getByRole('button', { name: 'Drop selected courses', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Review selected drops', exact: true })).toBeDisabled();
    const first = page.getByRole('checkbox', { name: /CHEM.101 ·/ });
    await first.check(); await expect(first).toBeFocused();
    await page.getByRole('button', { name: 'More courses', exact: true }).click();
    await page.getByRole('checkbox', { name: /CHEM.101L ·/ }).check();
    await page.getByRole('button', { name: 'Review selected drops', exact: true }).click();
    const body = page.locator(owner ? '#campus-dialog-body' : '#drawer-body');
    await expect(body).toContainText('Reverse the original course charge');
    await expect(body).toContainText('grade W');
    await expect(body).toContainText('preserves the independently recorded CEUs');
    await expect(body).toContainText('Scheduled account credit: $50.01');
    await expect(body.locator('b')).toHaveCount(0);
    await page.getByRole('button', { name: 'Change selection', exact: true }).click();
    await expect(page.getByRole('checkbox', { name: /CHEM.101L ·/ })).toBeChecked();
    await page.getByRole('button', { name: 'Previous courses', exact: true }).click();
    await expect(page.getByRole('checkbox', { name: /CHEM.101 ·/ })).toBeChecked();
    await expect(body).toContainText('2 of 10 courses selected');
    await page.getByRole('button', { name: 'Review selected drops', exact: true }).click();
    await page.setViewportSize({ width: 375, height: 812 }); await accessible(page);
    await page.getByRole('button', { name: 'Confirm selected drops', exact: true }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'The result is uncertain.' })).toBeFocused();
    await page.getByRole('button', { name: 'Check saved drops', exact: true }).click();
    await expect(body).toContainText('1 removed during drop/add; 1 withdrawn');
    if (!owner) {
        const actions = body.getByRole('button', { name: /^View original charge outcome for / });
        await expect(actions).toHaveCount(2);
        await page.route(`**/sis/course-drops/${id(14)}/`, route => route.fulfill({ json: {
            operation_id: id(14), student_id: student, section_id: section, enrollment_id: enrollment,
            academic_records_removed: true, course_charge: 'none', cash_refund_issued: false,
        } }));
        await page.route(`**/sis/course-drops/${id(15)}/`, route => route.fulfill({ json: {
            operation_id: id(15), student_id: student, section_id: id(6), enrollment_id: id(11),
            academic_records_removed: false, course_charge: 'kept', cash_refund_issued: false,
            withdrawal_credit: { minor: 5001, currency: 'USD' },
        } }));
        await actions.nth(0).press('Enter');
        await expect(body).toContainText('There was no course charge to reverse.');
        await page.getByRole('button', { name: 'Back to grouped drop confirmation', exact: true }).press('Enter');
        await expect(actions.nth(0)).toBeFocused();
        await actions.nth(1).press('Enter');
        await expect(body).toContainText('The withdrawal did not reverse a course charge.');
        await expect(body).toContainText('Registration-charge account credit recorded: $50.01.');
        await expect(body).toContainText('This decision did not issue a cash refund.');
    }
    const commit = f.sent.filter(call => call.path.endsWith('/commit/'));
    expect(commit).toHaveLength(1);
    expect(commit[0].data).toMatchObject({ student_id: student, section_ids: [section, id(6)], review_token: 'fictional-drop-plan-proof' });
    expect(commit[0].csrf).toBe('fictional-test-token');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('staff see that a late withdrawal preserves separately recorded CEUs', async ({ page }) => {
    const f = await fixture(page, true);
    await page.goto('/admin/registration-plan-fixture/');
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.locator('#directory-search').fill('a');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('preserves the independently recorded CEUs');
    await expect(page.locator('#drawer-body')).toContainText('Scheduled account credit: $50.01');
    await expect(page.locator('#drawer-body')).toContainText('does not issue a cash refund');
    await page.setViewportSize({ width: 320, height: 812 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    await accessible(page);
    await page.getByRole('button', { name: 'Confirm course drop', exact: true }).click();
    await page.getByRole('button', { name: 'Check saved drop', exact: true }).click();
    await expect(page.locator('#workspace-status')).toContainText('The withdrawal did not reverse a course charge.');
    await expect(page.locator('#workspace-status')).toContainText('Registration-charge account credit recorded: $50.01.');
    await expect(page.locator('#workspace-status')).toContainText('This decision did not issue a cash refund.');
    expect(f.errors).toEqual([]);
});


test('a pending drop review cannot replace later choices or enable an empty selection', async ({ page }) => {
    await fixture(page);
    let release, seen;
    const blocked = new Promise(resolve => { release = resolve; });
    const requested = new Promise(resolve => { seen = resolve; });
    await page.route('**/sis/drop-plans/review/', async route => { seen(); await blocked; await route.fallback(); });
    await page.goto('/admin/registration-plan-fixture/');
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.locator('#directory-search').fill('a'); await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
    await page.getByRole('button', { name: 'Drop selected courses', exact: true }).click();
    await page.getByRole('checkbox', { name: /CHEM.101 ·/ }).check();
    await page.getByRole('button', { name: 'Review selected drops', exact: true }).click();
    await requested;
    await page.getByRole('checkbox', { name: /CHEM.101 ·/ }).uncheck();
    release();
    await expect(page.getByRole('button', { name: 'Review selected drops', exact: true })).toBeDisabled();
    await expect(page.locator('#drawer-body')).toContainText('Your selection changed');
    await expect(page.getByRole('button', { name: 'Confirm selected drops', exact: true })).toHaveCount(0);
});


for (const owner of [false, true]) test(`${owner ? 'owner' : 'staff'} deliberately includes linked courses after a blocked co-requisite drop review`, async ({ page }) => {
    const f = await fixture(page);
    await page.route(owner ? '**/portal/api/drop-plan/review/' : '**/sis/drop-plans/review/', async route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json') || route.request().postData());
        const blocked = !data.section_ids.includes(id(6));
        await route.fulfill({ json: { student_id: student, operation_id: operation, revision: 'b'.repeat(64), review_token: 'fictional-linked-drop',
            student: { given_name: 'Alex', family_name: 'Example', institutional_id: 'S-FICTIONAL' },
            courses: data.section_ids.map(section_id => ({ ...f.plan, section_id, enrollment_id: data.enrollment_ids[section_id], section_code: section_id === section ? 'CHEM.101.A' : 'CHEM.101L.A',
                corequisites: { blocked, warning: blocked, required_sections: blocked ? [id(6)] : [], required_enrollments: { [id(6)]: id(11) } } })) } });
    });
    if (owner) await page.goto('/portal/student/registration/');
    else {
        await page.goto('/admin/registration-plan-fixture/');
        await page.locator('.workspace-nav-link[data-workspace="students"]').click();
        await page.locator('#directory-search').fill('a'); await page.locator('#directory-search').press('Enter');
        await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
    }
    await page.getByRole('button', { name: 'Drop selected courses', exact: true }).click();
    await page.getByRole('checkbox', { name: /CHEM.101 ·/ }).check();
    await page.getByRole('button', { name: 'Review selected drops', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm selected drops', exact: true })).toBeDisabled();
    await page.setViewportSize({ width: 375, height: 812 }); await accessible(page);
    await page.getByRole('button', { name: 'Include linked courses', exact: true }).click();
    await expect(page.locator(owner ? '#campus-dialog-body' : '#drawer-body')).toContainText('2 of 10 courses selected');
    await page.getByRole('button', { name: 'Review selected drops', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm selected drops', exact: true })).toBeEnabled();
    expect(f.sent.filter(call => call.path.endsWith('/commit/'))).toHaveLength(0);
    expect(f.errors).toEqual([]);
});


test('a blocked individual portal drop opens the linked selection in the same visible dialog', async ({ page }) => {
    const f = await fixture(page);
    f.plan.corequisites = { blocked: true, warning: true, required_sections: [id(6)], required_enrollments: { [id(6)]: id(11) } };
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review linked drops', exact: true }).click();
    await expect(page.locator('#campus-dialog')).toBeVisible();
    await expect(page.locator('#campus-dialog-body')).toContainText('2 of 10 courses selected');
    await expect(page.getByRole('button', { name: 'Review selected drops', exact: true })).toBeEnabled();
    expect(f.errors).toEqual([]);
});


test('catalog staff review a section deadline override and can restore term inheritance without losing drafts', async ({ page }) => {
    const f = await fixture(page);
    const base = `/sis/terms/${term}/sections/${section}/drop-policy/`;
    let inherited = true, version = -1;
    const requests = [];
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        if (path === '/sis/ui/data/sections/') return route.fulfill({ json: { items: [{ id: section,
            term_id: term, course_id: id(8), code: 'MATH.101.A', course_code: 'MATH.101', term_code: '26/FA',
            course_title: 'Fictional Algebra', capacity: 20, active: true }], next_after: null } });
        if (!path.startsWith(base)) return route.fallback();
        if (data) requests.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
        const windows = [{ through: null, grade_code: 'W' }];
        let result = { term: { code: '26/FA', add_drop_ends_on: '2026-08-15' }, section: { id: section, code: 'MATH.101.A' },
            version, windows, uses_term_policy: inherited, grace_ends_on: '2026-08-15', default_policy: false, published: null };
        if (path.endsWith('review/')) result = { publication_id: operation, version: version + 1, definition: { term_id: term, section_id: section, uses_term_policy: data.uses_term_policy,
            grace_ends_on: data.grace_ends_on || '2026-08-15', timezone: 'America/Los_Angeles', windows }, review_token: 'fictional-section-policy' };
        if (path.endsWith('commit/')) { inherited = !inherited; version++; result = { publication_id: operation, version }; }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="courses"]').click();
    await page.getByRole('link', { name: 'Sections', exact: true }).click();
    await page.getByRole('button', { name: 'MATH.101.A', exact: true }).click();
    await page.getByRole('button', { name: 'Drop policy', exact: true }).click();
    await expect(page.getByLabel('Section drop/add deadline')).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Add grade period', exact: true })).toBeDisabled();
    await page.getByLabel('Policy source', { exact: true }).selectOption('override');
    await page.getByLabel('Section drop/add deadline').fill('2026-08-09');
    await page.getByLabel('Reason for policy change').fill('Fictional intensive section');
    await page.setViewportSize({ width: 375, height: 812 }); await accessible(page);
    await page.getByRole('button', { name: 'Review policy', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Drop/add ends 2026-08-09');
    await page.getByRole('button', { name: 'Revise', exact: true }).click();
    await expect(page.getByLabel('Section drop/add deadline')).toHaveValue('2026-08-09');
    await expect(page.getByLabel('Reason for policy change')).toHaveValue('Fictional intensive section');
    await page.getByLabel('Policy source', { exact: true }).selectOption('inherit');
    await page.getByRole('button', { name: 'Review policy', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Follow the term policy');
    await page.getByRole('button', { name: 'Publish policy', exact: true }).click();
    await expect(page.locator('#workspace-status')).toContainText('Section drop policy published');
    expect(requests.filter(item => item.path.endsWith('review/')).map(item => item.data.uses_term_policy)).toEqual([false, true]);
    expect(requests.every(item => item.csrf === 'fictional-test-token')).toBe(true);
    expect(f.errors).toEqual([]);
});

const waitGate = () => { let release; const pending = new Promise(resolve => { release = resolve; }); return { pending, release }; };
async function recoveryFixture(page, owner, options = {}) {
    const f = await fixture(page), prefix = owner ? '/portal/api/drop-plan/' : '/sis/drop-plans/';
    const calls = [], saved = new Map(); let reads = 0, reviews = 0, commits = 0, receiptReads = 0;
    const rows = after => [{ id: after ? id(6) : section, enrollment_id: after ? id(11) : enrollment, code: after ? 'CHEM.101L.A' : 'CHEM.101.A',
        course_code: after ? 'CHEM.101L' : 'CHEM.101', course_title: 'Fictional private coursework', term_code: '26/FA' }];
    const result = data => ({ drop_plan_id: data.operation_id, student_id: student,
        removed: data.section_ids.includes(section) ? 1 : 0, withdrawn: data.section_ids.includes(id(6)) ? 1 : 0,
        drops: data.section_ids.map((section_id, i) => ({ section_id, operation_id: id(80 + i) })) });
    await page.route('**' + prefix + '**', async route => {
        const path = new URL(route.request().url()).pathname, data = route.request().postData()
            ? JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')) : null;
        calls.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
        if (path.endsWith('/choices/')) {
            reads++; if (options.choiceGate && data.search === 'old') { await options.choiceGate.pending; return route.fulfill({ status: 403, json: { error: 'Fictional obsolete private refusal.' } }); }
            if (options.choiceFailures && reads <= options.choiceFailures) return route.fulfill({ status: 503, json: { error: 'Fictional private choices trace.' } });
            if (options.pageFails && data.after && reads === 2) return route.fulfill({ status: 409, json: { error: 'Fictional private cursor trace.' } });
            const reply = choicePage(data, rows(data.after)[0]);
            options.changeChoices?.(reply, reads);
            return route.fulfill({ json: reply });
        }
        if (path.endsWith('/review/')) {
            const packet = { student_id: student, operation_id: id(40 + ++reviews), revision: 'a'.repeat(64), review_token: 'fictional-reviewed-drop-' + reviews,
                student: { given_name: 'Alex', family_name: 'Example', institutional_id: 'S-FICTIONAL' },
                courses: data.section_ids.map(section_id => ({ ...f.plan, section_id, enrollment_id: data.enrollment_ids[section_id], section_code: section_id === section ? 'CHEM.101.A' : 'CHEM.101L.A',
                    outcome: { ...f.plan.outcome, delete_records: section_id === section, grade_code: section_id === section ? null : 'W' } })) };
            if (options.badPlan) packet.student_id = id(90);
            if (options.swappedEnrollment) packet.courses[0].enrollment_id = id(90);
            return route.fulfill({ json: packet });
        }
        if (path.endsWith('/commit/')) {
            commits++;
            if (options.refusal && commits === 1) return route.fulfill({ status: options.refusal, json: { error: 'Fictional private confirmation refusal.' } });
            if (!options.unknown || commits > 1) saved.set(data.operation_id, result(data));
            if (options.commitGate) await options.commitGate.pending;
            if ((options.lose || options.unknown) && commits === 1) return route.abort('failed');
            return route.fulfill({ json: result(data) });
        }
        receiptReads++;
        if (options.readDenial) return route.fulfill({ status: options.readDenial, json: { error: 'Fictional private saved-result refusal.' } });
        if (options.readFailures && receiptReads <= options.readFailures) return route.fulfill({ status: 409, json: { error: 'Fictional private required-read trace.' } });
        const value = saved.get(path.split('/').at(-2));
        if (!value) return route.fulfill({ status: 404, json: { error: 'Fictional original result unavailable.' } });
        const packet = { ...value, ...(options.badReceipt === 'owner' ? { student_id: id(90) } : {}),
            ...(options.badReceipt === 'operation' ? { drop_plan_id: id(91) } : {}), ...(options.badReceipt === 'children' ? { drops: [] } : {}) };
        return route.fulfill({ json: packet });
    });
    if (owner) await page.goto('/portal/student/registration/' + (options.theme ? '?theme=' + options.theme : ''));
    else {
        await page.goto('/admin/registration-plan-fixture/'); await page.locator('.workspace-nav-link[data-workspace="students"]').click();
        await page.locator('#directory-search').fill('a'); await page.locator('#directory-search').press('Enter');
        await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
    }
    await page.getByRole('button', { name: 'Drop selected courses', exact: true }).click();
    return { ...f, calls, prefix, saved, counts: () => ({ reads, reviews, commits, receiptReads }), body: page.locator('.registration-drops') };
}
async function selectDrop(page, second = false) {
    if (second) await page.getByRole('button', { name: 'More courses', exact: true }).click();
    await page.getByRole('checkbox', { name: second ? /CHEM.101L ·/ : /CHEM.101 ·/ }).check();
    await page.getByRole('button', { name: 'Review selected drops', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm selected drops', exact: true })).toBeEnabled();
}

for (const owner of [false, true]) {
    test(`drop recovery ${owner ? 'owner' : 'staff'} retries unavailable choices before allowing a reviewed command`, async ({ page }) => {
        const s = await recoveryFixture(page, owner, { choiceFailures: 1 });
        await expect(page.getByRole('button', { name: 'Review selected drops', exact: true })).toBeDisabled();
        await page.getByRole('button', { name: 'Retry course choices', exact: true }).click();
        await selectDrop(page); expect(s.counts().reads).toBe(2); expect(s.counts().commits).toBe(0);
        expect(await s.body.innerText()).not.toContain('private choices trace');
    });
    test(`drop recovery ${owner ? 'owner' : 'staff'} freezes the original uncertain proof and recovers exactly`, async ({ page }) => {
        const s = await recoveryFixture(page, owner, { lose: true }); await selectDrop(page);
        await page.getByRole('button', { name: 'Confirm selected drops', exact: true }).click();
        const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
        await expect(page.getByRole('button', { name: 'Change selection', exact: true })).toBeDisabled();
        await expect(page.getByRole('button', { name: 'Refresh drop choices', exact: true })).toBeDisabled();
        await page.keyboard.press('Escape'); await expect(s.body).toBeVisible();
        await retry.focus(); await page.keyboard.press('Enter'); await expect(s.body).toContainText('1 removed during drop/add; 0 withdrawn');
        const commands = s.calls.filter(call => call.path.endsWith('/commit/'));
        expect(commands).toHaveLength(2); expect(commands[1].data).toEqual(commands[0].data);
        expect(commands.every(call => call.csrf === 'fictional-test-token')).toBe(true); expect(s.counts().receiptReads).toBe(1);
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    });
    test(`drop recovery ${owner ? 'owner' : 'staff'} retains the accepted command through conflicting required receipt reads`, async ({ page }) => {
        const s = await recoveryFixture(page, owner, { readFailures: 1 }); await selectDrop(page);
        await page.getByRole('button', { name: 'Confirm selected drops', exact: true }).click();
        await page.getByRole('button', { name: 'Retry original request', exact: true }).click();
        await expect(s.body).toContainText('Course drops completed');
        const commands = s.calls.filter(call => call.path.endsWith('/commit/')); expect(commands).toHaveLength(2); expect(commands[1].data).toEqual(commands[0].data);
        expect(s.counts().receiptReads).toBe(2); expect(await s.body.innerText()).not.toContain('private required-read trace');
    });
    test(`drop recovery ${owner ? 'owner' : 'staff'} requires current choices and a new explicit review after definite refusal`, async ({ page }) => {
        const s = await recoveryFixture(page, owner, { refusal: 409 }); await selectDrop(page);
        await page.getByRole('button', { name: 'Confirm selected drops', exact: true }).click();
        await expect(page.getByRole('button', { name: 'Confirm selected drops', exact: true })).toBeDisabled();
        await page.getByRole('button', { name: 'Refresh drop choices', exact: true }).click();
        await expect(page.getByRole('checkbox', { name: /CHEM.101 ·/ })).toBeChecked();
        await page.getByRole('button', { name: 'Review selected drops', exact: true }).click();
        await page.getByRole('button', { name: 'Confirm selected drops', exact: true }).click(); await expect(s.body).toContainText('Course drops completed');
        const commands = s.calls.filter(call => call.path.endsWith('/commit/')); expect(commands).toHaveLength(2);
        expect(commands[1].data.section_ids).toEqual(commands[0].data.section_ids); expect(commands[1].data.operation_id).not.toBe(commands[0].data.operation_id);
    });
    test(`drop recovery ${owner ? 'owner' : 'staff'} clears private selected and reviewed data after revoked command access`, async ({ page }) => {
        const s = await recoveryFixture(page, owner, { refusal: 403 }); await selectDrop(page);
        await page.getByRole('button', { name: 'Confirm selected drops', exact: true }).click();
        await expect(page.getByRole('alert').filter({ hasText: /Private .*details.*cleared/ }).last()).toBeVisible();
        if (!owner) {
            await expect(page.locator('#drawer-title')).toHaveText('Registration record unavailable');
            await expect(page.locator('#drawer-body .record-task-navigation')).toHaveCount(0);
        }
        expect(await page.locator(owner ? '#campus-dialog-body' : '#drawer-body').innerText()).not.toMatch(/Alex Example|CHEM.101|S-FICTIONAL|fictional-reviewed-drop|private confirmation refusal/);
        await expect(page.getByRole('button', { name: 'Confirm selected drops', exact: true })).toHaveCount(0); expect(s.counts().commits).toBe(1);
    });
    for (const error of ['badPlan', 'swappedEnrollment']) test(`drop recovery ${owner ? 'owner' : 'staff'} rejects ${error} before confirmation`, async ({ page }) => {
        const s = await recoveryFixture(page, owner, { [error]: true });
        await page.getByRole('checkbox', { name: /CHEM.101 ·/ }).check(); await page.getByRole('button', { name: 'Review selected drops', exact: true }).click();
        await expect(page.getByRole('alert').filter({ hasText: /Private .*details.*cleared/ }).last()).toBeVisible(); expect(s.counts().commits).toBe(0);
    });
}

test('drop recovery retries the exact failed page while preserving earlier choices and unsubmitted search edits', async ({ page }) => {
    const s = await recoveryFixture(page, true, { pageFails: true }); await page.getByRole('checkbox', { name: /CHEM.101 ·/ }).check();
    await page.getByRole('button', { name: 'More courses', exact: true }).click(); await page.getByLabel('Find a registered course', { exact: true }).fill('Unsubmitted private wording');
    await page.getByRole('button', { name: 'Retry course choices', exact: true }).click();
    await expect(page.getByRole('checkbox', { name: /CHEM.101L ·/ })).toBeVisible(); await expect(s.body).toContainText('1 of 10 courses selected');
    const choices = s.calls.filter(call => call.path.endsWith('/choices/')); expect(choices[2].data).toEqual(choices[1].data);
    await expect(page.getByLabel('Find a registered course', { exact: true })).toHaveValue('Unsubmitted private wording');
});

test('drop recovery keeps the original proof when no completion receipt exists yet and current ownership still verifies', async ({ page }) => {
    const s = await recoveryFixture(page, true, { unknown: true }); await selectDrop(page);
    await page.getByRole('button', { name: 'Confirm selected drops', exact: true }).click();
    await page.getByRole('button', { name: 'Check saved drops', exact: true }).click(); await expect(s.body).toContainText('The saved result could not be verified');
    await expect(page.getByRole('button', { name: 'Change selection', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Retry original request', exact: true }).click(); await expect(s.body).toContainText('Course drops completed');
    const commands = s.calls.filter(call => call.path.endsWith('/commit/')); expect(commands[1].data).toEqual(commands[0].data);
});

test('drop recovery cannot let a superseded choice refusal erase a newer successful search', async ({ page }) => {
    const old = waitGate(), s = await recoveryFixture(page, false, { choiceGate: old }); await page.getByRole('checkbox', { name: /CHEM.101 ·/ }).check();
    await page.getByLabel('Find a registered course', { exact: true }).fill('old'); await page.getByRole('button', { name: 'Search courses', exact: true }).click();
    await page.getByLabel('Find a registered course', { exact: true }).fill('current'); await page.getByRole('button', { name: 'Search courses', exact: true }).click();
    await expect(page.getByRole('checkbox', { name: /CHEM.101 ·/ })).toBeChecked(); old.release(); await page.waitForTimeout(100);
    await expect(page.getByRole('checkbox', { name: /CHEM.101 ·/ })).toBeChecked(); await expect(s.body).not.toContainText('have been cleared');
});

for (const badReceipt of ['owner', 'operation', 'children']) test(`drop recovery rejects mismatched ${badReceipt} in accepted or saved results`, async ({ page }) => {
    const s = await recoveryFixture(page, true, { badReceipt }); await selectDrop(page);
    await page.getByRole('button', { name: 'Confirm selected drops', exact: true }).click();
    await expect(page.getByRole('alert').filter({ hasText: /Private .*details.*cleared/ }).last()).toBeVisible();
    expect(s.counts().commits).toBe(1); await expect(page.getByRole('button', { name: 'Retry original request', exact: true })).toHaveCount(0);
});

test('a grouped confirmation cannot open an enrollment from a mismatched child receipt', async ({ page }) => {
    const s = await recoveryFixture(page, true); await selectDrop(page);
    let statusReads = 0;
    await page.route('**/enrollment-outcomes/**', route => { statusReads++; return route.abort(); });
    await page.route(`**/portal/api/drop-receipts/${id(80)}/`, route => route.fulfill({ json: {
        operation_id: id(80), student_id: student, section_id: id(6), enrollment_id: enrollment,
    } }));
    await page.getByRole('button', { name: 'Confirm selected drops', exact: true }).click();
    await s.body.getByRole('button', { name: 'View dropped or withdrawn enrollment status for CHEM.101.A', exact: true }).press('Enter');
    await expect(page.getByRole('alert').filter({ hasText: /Private .*details.*cleared/ }).last()).toBeVisible();
    await expect(s.body.getByRole('button', { name: /^View dropped or withdrawn enrollment status for / })).toHaveCount(0);
    expect(statusReads).toBe(0);
    expect(s.counts().commits).toBe(1);
});

for (const mode of ['pagehide', 'hidden', 'detached', 'staff_hidden']) test(`drop recovery ${mode} suppresses accepted late results and retained controls`, async ({ page }) => {
    const gate = waitGate(), s = await recoveryFixture(page, mode !== 'staff_hidden', { commitGate: gate }); await selectDrop(page);
    await page.getByRole('button', { name: 'Confirm selected drops', exact: true }).click(); await expect.poll(() => s.counts().commits).toBe(1);
    await s.body.evaluate((root, mode) => {
        window.retiredDropChange = [...root.querySelectorAll('button')].find(button => button.textContent === 'Change selection');
        window.retiredDropConfirm = [...root.querySelectorAll('button')].find(button => button.textContent === 'Confirm selected drops');
        window.retiredDropPreview = window.retiredDropConfirm.parentElement;
        if (mode === 'pagehide') dispatchEvent(new Event('pagehide')); else if (mode.endsWith('hidden')) root.hidden = true; else root.remove();
    }, mode);
    gate.release(); await page.waitForTimeout(100); await page.evaluate(() => {
        window.retiredDropChange.click(); document.body.append(window.retiredDropPreview); window.retiredDropConfirm.click();
    }); await page.waitForTimeout(50); await page.evaluate(() => window.retiredDropPreview.remove());
    expect(s.counts().commits).toBe(1); expect(s.counts().receiptReads).toBe(0);
    expect(await page.locator(mode === 'staff_hidden' ? '#drawer-body' : '#campus-dialog-body').innerText()).not.toMatch(/Alex Example|CHEM.101|S-FICTIONAL/);
});

for (const theme of ['campus-harbor', 'campus-quad', 'campus-horizon', 'staff']) test(`drop recovery ${theme} supports keyboard retry, doubled text and 320px reflow`, async ({ page }) => {
    const s = await recoveryFixture(page, theme !== 'staff', { readFailures: 1, theme });
    await selectDrop(page); await page.getByRole('button', { name: 'Confirm selected drops', exact: true }).click();
    await page.setViewportSize({ width: 320, height: 950 });
    const original = await page.locator('html').evaluate(element => parseFloat(getComputedStyle(element).fontSize));
    await page.addStyleTag({ content: `html { font-size: ${original * 2}px !important; }` });
    await accessible(page); const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await retry.focus(); await page.keyboard.press('Enter');
    await expect(s.body).toContainText('Course drops completed'); await accessible(page);
    await page.screenshot({ path: `test-results/drop-recovery-${theme}-320-double.png`, fullPage: true });
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('drop recovery explains dependencies beyond the selection limit without permitting an incomplete confirmation', async ({ page }) => {
    const s = await recoveryFixture(page, true);
    await page.route('**/portal/api/drop-plan/review/', route => route.fulfill({ json: {
        student_id: student, operation_id: operation, revision: 'c'.repeat(64), review_token: 'fictional-large-dependency-proof',
        student: { given_name: 'Alex', family_name: 'Example', institutional_id: 'S-FICTIONAL' },
        courses: [{ ...s.plan, corequisites: { blocked: true, warning: true, required_sections: Array.from({ length: 11 }, (_, i) => id(100 + i)) } }],
    } }));
    await page.getByRole('checkbox', { name: /CHEM.101 ·/ }).check(); await page.getByRole('button', { name: 'Review selected drops', exact: true }).click();
    await expect(s.body).toContainText('This exceeds the ten-course selection limit');
    await expect(page.getByRole('button', { name: 'Include linked courses', exact: true })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Confirm selected drops', exact: true })).toBeDisabled(); expect(s.counts().commits).toBe(0);
});

test('drop recovery bounds manual choice paging and preserves the draft when a narrower search is required', async ({ page }) => {
    let reads = 0; await fixture(page);
    await page.route('**/portal/api/drop-plan/choices/', route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        const offset = data.after ? (2001 - Number(data.after)) / 20 : 0; reads++;
        return route.fulfill({ json: choicePage(data, { id: id(300 + offset), enrollment_id: id(2000 - offset * 20), course_code: 'PAGE.' + offset,
            course_title: 'Fictional bounded choices', code: 'PAGE.' + offset + '.A', term_code: '26/FA' }, true) });
    });
    await page.goto('/portal/student/registration/'); await page.getByRole('button', { name: 'Drop selected courses', exact: true }).click();
    await page.getByRole('checkbox').first().check();
    for (let i = 0; i < 49; i++) {
        await page.getByRole('button', { name: 'More courses', exact: true }).click();
        await expect(page.getByRole('checkbox').first()).toHaveAttribute('id', 'drop-course-' + id(301 + i));
    }
    await page.getByRole('button', { name: 'More courses', exact: true }).click();
    await expect(page.locator('.registration-drops')).toContainText('The course page limit was reached'); expect(reads).toBe(50);
    await expect(page.getByRole('region', { name: 'Selected courses', exact: true })).toContainText('PAGE.0');
    await page.getByLabel('Find a registered course', { exact: true }).fill('narrow'); await page.getByRole('button', { name: 'Search courses', exact: true }).click();
    await expect(page.getByRole('checkbox').first()).toHaveAttribute('id', 'drop-course-' + id(300)); expect(reads).toBe(51);
});

for (const [issue, mutate, owner] of [
    ['another student', reply => { reply.student_id = id(87); }, true],
    ['another search', reply => { reply.search = 'Other'; }, false],
    ['a stale cursor', reply => { reply.after = null; }, true],
    ['a repeated enrollment', reply => { reply.items[0].enrollment_id = enrollment; }, false],
    ['an invalid continuation', reply => { reply.next_after = id(98); }, true],
]) {
    test('grouped drops clear earlier selections on ' + issue, async ({ page }) => {
        const session = await recoveryFixture(page, owner, {
            changeChoices(reply, read) { if (read === 2) mutate(reply); },
        });
        await page.getByRole('checkbox', { name: /CHEM.101 ·/ }).check();
        await page.getByRole('button', { name: 'More courses', exact: true }).press('Enter');
        await expect(page.getByRole('alert').filter({ hasText: /Private .*details.*cleared/ }).last()).toBeVisible();
        await expect(session.body.getByRole('checkbox')).toHaveCount(0);
        expect(session.counts()).toMatchObject({ reads: 2, reviews: 0, commits: 0 });
    });
}
