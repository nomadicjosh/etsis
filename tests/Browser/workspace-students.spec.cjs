const { recordAction, chooseAction } = require('./support/workspace-actions.cjs');
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');

test('registrars manage programs and student activity in one accessible record', async ({ page }) => {
    const student = id(1), person = id(2), term = id(3), original = id(4), added = id(5);
    let active = true, primary = original, version = 0;
    const calls = [], errors = [];
    let programDecision = null, primaryDecision = null, assignmentReviews = 0;
    const snap = row => ({ assignment_id: row.id, program_id: row.program_id, entry_term_id: term, program_code: row.program_code, program_title: row.program_title, entry_term_code: row.term_code });
    const envelope = { student_id: student, person_id: person };
    const stamp = '2026-08-10T17:00:00Z';
    const programs = Array.from({ length: 51 }, (_, index) => ({ id: id(100 + index),
        program_id: index === 0 ? original : id(200 + index), program_code: index === 0 ? 'BS.CS' : `FIX.${index}`,
        program_title: index === 0 ? 'Computer Science' : 'Fictional program', entry_term_id: term, term_code: '26/FA', status: 'active', statusVersion: 1 }));
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        if (data) calls.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
        const primaryRow = programs.find(row => row.program_id === primary);
        let result = {};
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/students/') result = { items: [{ id: student, person_id: person,
            given_name: 'Alex', family_name: 'Example', institutional_id: 'S-EXAMPLE', active }], next_after: null };
        else if (path === '/sis/ui/data/programs/') result = { items: [{ id: added, code: 'BA.ART', title: 'Fictional arts' }], next_after: null };
        else if (path === '/sis/ui/data/terms/') result = { items: [{ id: term, code: '26/FA' }], next_after: null };
        else if (path.includes('/persons/') && path.endsWith('/restrictions/')) result = { items: [], next_after: null };
        else if (path.startsWith('/sis/ui/data/') || path.startsWith('/sis/ui/context/')) result = { items: [], next_after: null };
        else if (path === `/sis/students/${student}/record/`) result = { id: student, person_id: person,
            given_name: 'Alex', family_name: 'Example', institutional_id: 'S-EXAMPLE', active,
            primary_program: { id: primary, code: primaryRow.program_code, title: primaryRow.program_title },
            entry_term: { id: term, code: '26/FA' }, revision: version.toString(16).padStart(64, '0') };
        else if (path === `/sis/students/${student}/programs/`) result = {
            items: (data.after ? programs.slice(50) : programs.slice(0, 50)).map(row => ({ ...row,
                is_primary: row.program_id === primary && row.status === 'active', revision: (row.status === 'active' ? 'a' : 'b').repeat(64) })),
            next_after: data.after ? null : programs[49].id,
        };
        else if (path.endsWith('/programs/assign/review/')) result = { operation_id: id(999), assignment_id: id(999),
            student_id: student, program_id: added, entry_term_id: term, source: { program_code: 'BA.ART', program_title: 'Fictional <b>Arts</b>',
            entry_term_code: '26/FA', cohort: assignmentReviews++ === 0 ? null : { year_code: '2026-2027', revision: 1, catalog_id: null } }, effective_on: '2026-08-10', review_token: 'fictional-assignment-token' };
        else if (path.endsWith('/programs/assign/commit/')) { programs.unshift({ id: id(999), program_id: added, program_code: 'BA.ART',
            program_title: 'Fictional <b>Arts</b>', entry_term_id: term, term_code: '26/FA', status: 'active', statusVersion: 1 }); result = { assignment_id: id(999), operation_id: id(999), status: 'active' }; }
        else if (path.endsWith('/primary-program/review/')) {
            const row = programs.find(row => row.id === data.assignment_id);
            primaryDecision = { ...envelope, assignment_id: row.id, operation_id: id(701), version: 1, target_version: row.statusVersion,
                before: snap(primaryRow), after: snap(row), effective_on: '2026-08-10', review_token: 'fictional-primary-token' };
            result = primaryDecision;
        } else if (path.endsWith('/primary-program/commit/')) {
            primary = programs.find(row => row.id === data.assignment_id).program_id; version++;
            result = { ...envelope, operation_id: id(701), version: 2, selection: primaryDecision.after, effective_at: stamp };
        } else if (path.endsWith('/primary-program/history/')) result = { ...envelope, current_selection: snap(primaryRow), next_cursor: null,
            today: '2026-08-10', record_revision: version.toString(16).padStart(64, '0'), history_recorded: true, earlier_history_unknown: true, version: primary === original ? 1 : 2,
            items: [{ kind: 'observation', selection: snap(programs.find(row => row.program_id === original)), effective_at: stamp, recorded_at: stamp }] };
        else if (path.endsWith('/activity/history/')) result = { student_id: student, person_id: person, active, today: '2026-08-10', history_recorded: true, earlier_history_unknown: true, version: active ? 1 : 2, items: [
            { kind: 'observation', active: true, effective_on: '2026-08-01', recorded_at: '2026-08-10T17:00:00Z', source: 'observed_existing' },
            ...(!active ? [{ kind: 'decision', active: false, effective_on: '2026-08-10', recorded_at: '2026-08-10T17:01:00Z', source: 'registrar' }] : [])], next_cursor: null };
        else if (path.endsWith('/activity/review/')) result = { student_id: student, person_id: person, operation_id: id(700), version: 1, earlier_history_unknown: true, current_active: active, active_on_date: true,
            requested_active: data.active, resulting_active: data.active, effective_on: data.effective_on, review_token: 'fictional-review-token' };
        else if (path.endsWith('/activity/commit/')) { active = false; version++; result = { student_id: student, person_id: person, operation_id: id(700), version: 2, effective_on: '2026-08-10', requested_active: false, resulting_active: false }; }
        else if (path.includes('/programs/') && path.endsWith('/status/review/')) {
            const row = programs.find(row => row.id === path.split('/')[5]);
            programDecision = { row, status: data.active ? 'active' : 'closed' };
            result = { ...envelope, assignment_id: row.id, operation_id: id(702), version: row.statusVersion, before: row.status, after: programDecision.status,
                program: { id: row.program_id, code: row.program_code, title: row.program_title }, entry_term: { id: term, code: row.term_code }, effective_on: '2026-08-10', review_token: 'fictional-program-token' };
        } else if (path.includes('/programs/') && path.endsWith('/status/commit/')) {
            programDecision.row.status = programDecision.status; programDecision.row.statusVersion++;
            result = { ...envelope, assignment_id: programDecision.row.id, operation_id: id(702), version: programDecision.row.statusVersion, status: programDecision.status, effective_at: stamp };
        } else if (path.endsWith('/status/history/')) {
            const row = programs.find(row => row.id === path.split('/')[5]);
            result = { ...envelope, assignment_id: row.id, status: row.status, next_cursor: null, today: '2026-08-10', history_recorded: true, version: row.statusVersion,
                current_assignment: { ...snap(row), status: row.status, is_primary: row.program_id === primary, revision: (row.status === 'active' ? 'a' : 'b').repeat(64) },
                earlier_history_unknown: false, assignment_source: { program_code: 'BA.ART', program_title: 'Fictional arts as assigned', entry_term_code: '26/FA', cohort: { catalog_id: id(901), year_id: id(902), year_code: '2026-2027', revision: 1 } },
                items: [{ kind: 'assignment', status: 'active', replacement_assignment_id: null, effective_at: stamp, recorded_at: stamp }] };
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    const accessible = async () => {
        const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
        expect(scan.violations.map(item => ({ id: item.id, targets: item.nodes.map(node => node.target) }))).toEqual([]);
    };
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.locator('#directory-search').fill('a');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
    const programSection = page.locator('section[aria-label="Student programs"]');
    await expect(programSection.getByRole('article')).toHaveCount(50);
    const failed = [];
    const failOnce = () => page.route('**/students/*/programs/', route => {
        failed.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
        return route.fulfill({ status: 503, json: { error: 'Private upstream details' } });
    }, { times: 1 });
    const retry = programSection.getByRole('button', { name: 'Retry program page' });
    const previous = programSection.getByRole('button', { name: 'Previous program page' });
    const next = programSection.getByRole('button', { name: 'Next program page' });
    await failOnce();
    await next.click();
    await expect(retry).toBeFocused();
    await expect(previous).toBeDisabled();
    await expect(programSection.getByRole('article')).toHaveCount(50);
    await retry.press('Enter');
    await expect(programSection.getByRole('article')).toHaveCount(1);
    await expect(next).toBeDisabled();
    await failOnce();
    await previous.click();
    await expect(retry).toBeFocused();
    await expect(programSection.getByRole('article')).toHaveCount(1);
    await expect(next).toBeDisabled();
    await retry.press('Enter');
    await expect(programSection.getByRole('article')).toHaveCount(50);
    await expect(previous).toBeDisabled();
    expect(failed).toEqual([{ after: programs[49].id }, { after: '' }]);
    expect(calls.filter(call => call.path.endsWith('/programs/')).slice(-2).map(call => call.data)).toEqual(failed);
    await page.getByRole('button', { name: 'Assign an additional program' }).click();
    await page.locator('#drawer-body').getByLabel('Academic program').selectOption(added);
    await page.locator('#drawer-body').getByLabel('Program entry term').selectOption(term);
    await page.getByLabel('Reason for this assignment').fill('Fictional additional program.');
    await page.getByRole('button', { name: 'Review program assignment', exact: true }).click();
    expect(calls.some(call => call.path.endsWith('/programs/assign/commit/'))).toBe(false);
    await expect(page.locator('#drawer-body')).toContainText('This entry term is not linked to an academic year.');
    await accessible();
    await page.getByRole('button', { name: 'Revise assignment' }).click();
    await expect(page.getByLabel('Reason for this assignment')).toHaveValue('Fictional additional program.');
    await expect(page.locator('#drawer-body').getByLabel('Academic program')).toHaveValue(added);
    await page.getByRole('button', { name: 'Review program assignment', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('2026-2027');
    await expect(page.locator('#drawer-body')).toContainText('created on confirmation');
    await page.getByRole('button', { name: 'Confirm program assignment', exact: true }).click();
    await expect(programSection).toContainText('Fictional <b>Arts</b>');
    expect(calls.find(call => call.path.endsWith('/programs/assign/review/'))?.data).toEqual({ program_id: added, entry_term_id: term,
        revision: '0'.padStart(64, '0'), reason: 'Fictional additional program.' });
    expect(calls.find(call => call.path.endsWith('/programs/assign/commit/'))?.data).toEqual({ review_token: 'fictional-assignment-token' });
    await expect(page.locator('#drawer-body b')).toHaveCount(0);
    const arts = programSection.getByRole('article').filter({ hasText: 'BA.ART' });
    await chooseAction(arts, 'Close assignment');
    await page.getByLabel('Reason for this program decision').fill('Fictional program closure.');
    await accessible();
    await page.getByRole('button', { name: 'Review program status' }).click();
    expect(calls.some(call => call.path.endsWith('/status/commit/'))).toBe(false);
    await accessible();
    await page.getByRole('button', { name: 'Revise decision' }).click();
    await expect(page.getByLabel('Reason for this program decision')).toHaveValue('Fictional program closure.');
    await page.getByRole('button', { name: 'Refresh program source', exact: true }).click();
    await page.getByRole('button', { name: 'Review program status' }).click();
    await page.getByRole('button', { name: 'Confirm program status' }).click();
    await expect(page.getByRole('region', { name: 'Current program decisions' })).toContainText('Closed');
    await page.getByRole('button', { name: 'Back to student', exact: true }).click();
    await expect(arts).toContainText('Closed');
    await chooseAction(arts, 'Reopen assignment');
    await page.getByLabel('Reason for this program decision').fill('Fictional program reopening.');
    await page.getByRole('button', { name: 'Review program status' }).click();
    await page.getByRole('button', { name: 'Confirm program status' }).click();
    await expect(page.getByRole('region', { name: 'Current program decisions' })).toContainText('Active');
    await page.getByRole('button', { name: 'Back to student', exact: true }).click();
    await expect(arts).toContainText('Active');
    await chooseAction(arts, 'Program status history');
    await expect(page.locator('#drawer-body')).toContainText('Program assignment');
    await expect(page.locator('#drawer-body')).toContainText('Fictional arts as assigned');
    await expect(page.locator('#drawer-body')).toContainText('This timeline includes the recorded initial decision.');
    await accessible();
    await page.getByRole('button', { name: 'Back to student', exact: true }).click();
    await chooseAction(arts, 'Make primary');
    await page.getByLabel('Reason for this program decision').fill('Fictional primary selection.');
    await page.getByRole('button', { name: 'Review primary selection' }).click();
    expect(calls.some(call => call.path.endsWith('/primary-program/commit/'))).toBe(false);
    await accessible();
    await page.getByRole('button', { name: 'Revise decision' }).click();
    await expect(page.getByLabel('Reason for this program decision')).toHaveValue('Fictional primary selection.');
    await page.getByRole('button', { name: 'Refresh program source', exact: true }).click();
    await page.getByRole('button', { name: 'Review primary selection' }).click();
    await page.getByRole('button', { name: 'Confirm primary selection', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Current program decisions' })).toContainText('BA.ART');
    await page.getByRole('button', { name: 'Back to student', exact: true }).click();
    await expect(arts).toContainText('Primary');
    await expect(arts.getByRole('button', { name: 'Close assignment', exact: true, includeHidden: true })).toHaveCount(0);
    expect(calls.find(call => call.path.endsWith('/primary-program/review/'))?.data).toEqual({ assignment_id: id(999),
        revision: '0'.padStart(64, '0'), reason: 'Fictional primary selection.' });
    expect(calls.find(call => call.path.endsWith('/primary-program/commit/'))?.data).toEqual({ assignment_id: id(999), review_token: 'fictional-primary-token' });
    await recordAction(page, 'Primary-program history');
    await expect(page.locator('#drawer-body')).toContainText('Observed existing state');
    await expect(page.locator('#drawer-body')).not.toContainText('Fictional primary selection.');
    await accessible();
    await page.getByRole('button', { name: 'Back to student', exact: true }).click();
    await recordAction(page, 'Change student activity');
    await page.getByLabel('Active student record').uncheck();
    await page.getByLabel('Reason for this decision').fill('Fictional registrar decision.');
    await accessible();
    await page.getByRole('button', { name: 'Review activity decision' }).click();
    expect(calls.some(call => call.path.endsWith('/activity/commit/'))).toBe(false);
    await expect(page.getByRole('heading', { name: 'Inactive from 2026-08-10' })).toBeFocused();
    await accessible();
    await page.getByRole('button', { name: 'Confirm activity decision' }).click();
    await expect(page.locator('#drawer-body')).toContainText('Inactive');
    await expect(page.getByRole('button', { name: 'Register for a section', exact: true })).toHaveCount(0);
    expect(calls.find(call => call.path.endsWith('/activity/review/'))?.data).toEqual({ active: false,
        effective_on: '2026-08-10', reason: 'Fictional registrar decision.', revision: '1'.padStart(64, '0') });
    expect(calls.find(call => call.path.endsWith('/activity/commit/'))?.data).toEqual({ review_token: 'fictional-review-token' });
    await page.getByRole('button', { name: 'Back to student', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('26/FA');
    await recordAction(page, 'Activity history');
    await expect(page.locator('#drawer-body')).toContainText('Observed current status');
    await expect(page.locator('#drawer-body')).not.toContainText('Fictional registrar decision.');
    await accessible();
    await page.setViewportSize({ width: 375, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await accessible();
    expect(errors).toEqual([]);
    expect(calls.every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});
