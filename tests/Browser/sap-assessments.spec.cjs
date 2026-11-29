const { test, expect } = require('@playwright/test');
const { recordAction } = require('./support/workspace-actions.cjs');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
async function fixture(page, mode = 'student', recorded = false) {
    const student = { id: id(1), primary_program_id: id(2), institutional_id: 'FICT.001', name: 'Alex Example', given_name: 'Alex', family_name: 'Example', active: true };
    const program = { id: id(2), code: 'FICT.UG', title: 'Fictional undergraduate program' };
    const term = { id: id(3), code: 'FICT.FALL', starts_on: '2026-08-01', ends_on: '2026-12-20' };
    const policy = { id: id(4), version: 1, definition: { kind: 'policy', name: 'Fictional SAP policy', program,
        level: 'undergraduate', unit: 'semester', program_length_milli: 120000, minimum_gpa_milli: 2000,
        pace_numerator: 2, pace_denominator: 3, maximum_numerator: 3, maximum_denominator: 2,
        frequency: 'payment_period', active: true, policy_reference: 'FICTIONAL.PRIVATE.POLICY' } };
    const evidence = { source_hash: 'a'.repeat(64), qualified: true, calculated_on: '2026-12-21', rows: [{ id: id(12), course_code: 'FICT.101',
        course_title: 'Fictional <script>plain text</script>', origin: 'institutional', disposition: 'included', period: term,
        attempted_milli: 3000, completed_milli: 3000, grade: { code: 'A' } }], references: [{ removed: false }],
        totals: { attempted_milli: 3000, completed_milli: 3000, gpa_milli: 4000, gpa_credits_milli: 3000,
            quality_points_milli: 12000, transfer_milli: 0, gpa_treatment: { [id(12)]: 'included' } } };
    if (recorded) policy.definition.coursework = { repeat_completed: 'highest_earned', repeat_gpa: 'highest_grade', withdrawal_gpa: 'exclude' };
    policy.history = [{ version: 1, definition: policy.definition, recorded_at: '2026-12-21', reason: 'FICTIONAL.PRIVATE.POLICY.REASON' }];
    const s = { calls: [], errors: [], policy, record: null, denied: false, stale: false };
    function studentDefinition(data) {
        const measures = Object.fromEntries(['attempted_milli', 'completed_milli', 'remaining_milli', 'gpa_milli', 'evaluated_on', 'complete_review', 'evidence_reference'].map(k => [k, data[k]]));
        return { kind: 'student', voided: data.voided || false, name: policy.definition.name, program, term, student_id: student.id, pursuit_id: id(5),
            policy: { id: policy.id, version: 1, definition: policy.definition }, measures,
            ...(data.coursework_hash ? { coursework: evidence } : {}),
            result: { status: data.voided ? 'voided' : 'standards_met', gpa_met: true, pace_met: true, timeframe_met: true } };
    }
    function record(d) {
        const version = (s.record?.version || 0) + 1;
        return { id: id(6), version, definition: d, history: [...(s.record?.history || []),
            { version, definition: d, recorded_at: '2026-12-21', reason: 'FICTIONAL.PRIVATE.REASON' }] };
    }
    function visible(r) {
        if (mode !== 'owner') return r;
        const history = r.history.map(h => {
            const d = h.definition, standards = { ...d.policy.definition }, measures = { ...d.measures };
            delete standards.policy_reference; delete measures.evidence_reference; delete measures.complete_review;
            return { ...d, policy: undefined, standards, measures, version: h.version, recorded_at: h.recorded_at };
        }); return { id: r.id, current: history.at(-1), history };
    }
    if (mode === 'owner') s.record = record(studentDefinition({ attempted_milli: 30000, completed_milli: 20000, remaining_milli: 100000, gpa_milli: 2000, evaluated_on: '2026-12-21', evidence_reference: 'FICTIONAL.PRIVATE.REVIEW', complete_review: true }));
    page.on('pageerror', e => s.errors.push(e.message));
    await page.route(/\/(sis|portal\/api)\//, async route => {
        const req = route.request(), u = new URL(req.url()), path = u.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json') || '{}') : {};
        s.calls.push({ path, data, csrf: req.headers()['x-csrf-token'] });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        if (path === '/sis/ui/data/students/') result.items = [student];
        if (path === `/sis/students/${student.id}/record/`) result = { ...student, primary_program: program, entry_term: term };
        if (path === '/portal/api/me/') result = { person: { id: id(8), given_name: 'Alex', family_name: 'Example', institutional_id: 'FICT.001' }, contact: {}, students: [student], applications: [], restrictions: [], accounts: [], transcript_requests: [], news: [] };
        if (path.includes('/sap-assessments/')) {
            if (s.denied) return route.fulfill({ status: 403, json: { error: 'Fictional access lost.' } });
            if (path.endsWith('/choices/')) {
                result.items = u.searchParams.get('kind') === 'terms' ? [term] : u.searchParams.get('kind') === 'programs' ? [program] : [{ id: id(5), program_id: program.id, program, status: 'active' }];
            } else if (path.endsWith('/coursework/')) result = evidence;
            else if (path.endsWith('/review/')) {
                s.proposal = data.student_id ? studentDefinition(data) : { ...policy.definition, ...data, kind: 'policy', program };
                if (!data.student_id && data.coursework_enabled) s.proposal.coursework = { repeat_completed: data.repeat_completed,
                    repeat_gpa: data.repeat_gpa, withdrawal_gpa: data.withdrawal_gpa };
                if (!data.student_id && data.outcomes_enabled) s.proposal.outcomes = { warnings_allowed: data.warnings_allowed, student_instructions: data.student_instructions };
                result = { proposal: { id: data.student_id ? id(6) : policy.id, definition: s.proposal, reason: data.reason }, operation_id: id(9), review_token: 'fictional-sap-proof' };
            } else if (path.endsWith('/confirm/')) {
                if (s.stale) { s.stale = false; return route.fulfill({ status: 409, json: { error: 'Fictional review changed.' } }); }
                if (data.student_id) s.record = record(s.proposal);
                else { policy.definition = s.proposal; ++policy.version; }
                result = { id: data.student_id ? id(6) : policy.id };
            } else if (path.endsWith(`/${id(6)}/`)) result = visible(s.record);
            else if (path.endsWith(`/${policy.id}/`)) result = policy;
            else result.items = u.searchParams.has('student_id') ? (s.record ? [visible(s.record)] : []) : [policy];
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    if (mode === 'owner') await page.goto('/portal/student/progress/');
    else await page.goto('/admin/workspace/students/');
    if (mode === 'policy') await page.getByRole('button', { name: 'SAP policies', exact: true }).click();
    else {
        if (mode === 'student') { await page.getByRole('searchbox', { name: 'Search this workspace' }).fill('Alex'); await page.getByRole('button', { name: 'Search', exact: true }).click(); await page.locator('.record-link').first().click(); }
        if (mode === 'student') await recordAction(page, 'Satisfactory academic progress');
        else await page.getByRole('button', { name: 'Satisfactory academic progress', exact: true }).click();
    }
    return s;
}
async function measurements(page) {
    await page.getByRole('button', { name: 'Record SAP assessment', exact: true }).click();
    await page.getByLabel('Program pursuit', { exact: true }).selectOption(id(5));
    await page.getByLabel('Completed review period', { exact: true }).selectOption(id(3));
    await page.getByLabel('Applicable SAP publication', { exact: true }).selectOption(`${id(4)}:1`);
    await page.getByLabel('Cumulative attempted credits', { exact: true }).fill('30');
    await page.getByLabel('Cumulative completed credits', { exact: true }).fill('20');
    await page.getByLabel('Credits still required to finish', { exact: true }).fill('100');
    await page.getByLabel('Cumulative GPA', { exact: true }).fill('2.001');
    await page.getByLabel('Evaluation date', { exact: true }).fill('2026-12-21');
    await page.getByLabel('Complete cumulative review reference', { exact: true }).fill('FICTIONAL.REVIEW');
    await page.getByLabel('I reviewed all applicable enrollment periods', { exact: false }).check();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional complete review.');
}
test('staff reviews exact measurements, retains standards, corrects and returns to the student', async ({ page }) => {
    const s = await fixture(page); await measurements(page);
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    await expect(page.getByText('Minimum completion pace: 2/3', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Confirm SAP record', exact: true }).click();
    await expect(page.getByText('Measured standards met', { exact: true }).first()).toBeVisible();
    expect(s.calls.find(c => c.path.endsWith('/confirm/')).data.gpa_milli).toBe(2001);
    expect(s.calls.find(c => c.path.endsWith('/confirm/')).csrf).toBeTruthy();
    await page.getByRole('button', { name: 'Correct SAP assessment', exact: true }).click();
    await expect(page.getByLabel('Cumulative GPA', { exact: true })).toHaveValue('2.001');
    await page.getByRole('button', { name: 'Back to assessment', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Correct SAP assessment', exact: true })).toBeVisible();
    expect(s.errors).toEqual([]);
});
test('staff voids a mistaken assessment while retaining its measurements and original revision', async ({ page }) => {
    const s = await fixture(page); await measurements(page);
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm SAP record', exact: true }).click();
    await page.getByRole('button', { name: 'Void mistaken assessment', exact: true }).click();
    await expect(page.getByLabel('Cumulative GPA', { exact: true })).toHaveAttribute('readonly', '');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional mistaken period assessment.');
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm SAP record', exact: true }).click();
    await expect(page.getByText('Voided assessment', { exact: true }).first()).toBeVisible();
    await expect(page.getByRole('button', { name: 'Correct SAP assessment', exact: true })).toHaveCount(0);
    expect(s.record.history).toHaveLength(2); expect(s.errors).toEqual([]);
});
test('changed form invalidates review, stale source preserves draft and lost access clears it', async ({ page }) => {
    const s = await fixture(page); await measurements(page);
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    await page.getByLabel('Cumulative GPA', { exact: true }).fill('2.5');
    await expect(page.getByRole('button', { name: 'Confirm SAP record', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click(); s.stale = true;
    await page.getByRole('button', { name: 'Confirm SAP record', exact: true }).click();
    await expect(page.getByLabel('Cumulative GPA', { exact: true })).toHaveValue('2.5');
    await expect(page.getByRole('button', { name: 'Confirm SAP record', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click(); s.denied = true;
    await page.getByRole('button', { name: 'Confirm SAP record', exact: true }).click();
    await expect(page.getByLabel('Cumulative GPA', { exact: true })).toHaveCount(0);
    await expect(page.getByText('This SAP information is no longer available to your account.')).toBeVisible();
    expect(s.errors).toEqual([]);
});
test('staff publishes a policy with explicit exact ratios and inert text', async ({ page }) => {
    const s = await fixture(page, 'policy');
    await page.getByRole('button', { name: 'Publish SAP policy', exact: true }).click();
    await page.getByLabel('SAP policy name', { exact: true }).fill('Fictional <script>plain text</script>');
    await page.getByLabel('Program', { exact: true }).selectOption(id(2));
    await page.getByLabel('Published program length (credits)', { exact: true }).fill('120');
    await page.getByLabel('Minimum cumulative GPA', { exact: true }).fill('2');
    await page.getByLabel('Pace numerator (for example, 2)', { exact: true }).fill('2');
    await page.getByLabel('Pace denominator (for example, 3)', { exact: true }).fill('3');
    await page.getByLabel('Maximum timeframe numerator (for example, 3)', { exact: true }).fill('3');
    await page.getByLabel('Maximum timeframe denominator (for example, 2)', { exact: true }).fill('2');
    await page.getByLabel('Enable outcome decisions and student notices for this publication', { exact: true }).check();
    await page.getByLabel('Permit one-period warnings after every-payment-period reviews', { exact: true }).check();
    await page.getByLabel('Student notice instructions for recovery, appeals and contacting the aid office', { exact: true }).fill('Fictional student-facing recovery instructions.');
    await page.getByLabel('Enable recorded coursework calculations', { exact: true }).check();
    await page.getByLabel('Completed institutional repeat credits', { exact: true }).selectOption('highest_earned');
    await page.getByLabel('Institutional repeat GPA', { exact: true }).selectOption('highest_grade');
    await page.getByLabel('Withdrawal GPA treatment', { exact: true }).selectOption('exclude');
    await page.getByLabel('Approved written policy reference', { exact: true }).fill('FICTIONAL.POLICY');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional approved standards.');
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm SAP record', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Revise SAP policy', exact: true })).toBeVisible();
    expect(await page.locator('script').filter({ hasText: 'plain text' }).count()).toBe(0);
    const posted = s.calls.find(c => c.path.endsWith('/sap-assessments/confirm/'));
    expect(posted.data.outcomes_enabled).toBe(true); expect(posted.data.warnings_allowed).toBe(true);
    expect(posted.data.coursework_enabled).toBe(true); expect(posted.data.repeat_gpa).toBe('highest_grade');
    expect(s.errors).toEqual([]);
});

test('staff reviews source coursework, explicitly qualifies it and retains calculated totals', async ({ page }) => {
    const s = await fixture(page, 'student', true); await measurements(page);
    await page.getByLabel('Use recorded coursework totals', { exact: true }).check();
    await page.getByRole('button', { name: 'Calculate recorded coursework', exact: true }).click();
    await expect(page.getByLabel('Cumulative attempted credits', { exact: true })).toHaveValue('3');
    await expect(page.getByLabel('Cumulative GPA', { exact: true })).toHaveValue('4');
    await expect(page.getByLabel('Cumulative GPA', { exact: true })).toHaveAttribute('readonly', '');
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    expect(s.calls.filter(c => c.path.endsWith('/review/'))).toHaveLength(0);
    await page.getByLabel('I verified pursuit applicability', { exact: false }).check();
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    await page.getByLabel('Credits still required to finish', { exact: true }).fill('99');
    await expect(page.getByRole('button', { name: 'Confirm SAP record', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm SAP record', exact: true }).click();
    const posted = s.calls.find(c => c.path.endsWith('/confirm/')).data;
    expect(posted.coursework_hash).toBe('a'.repeat(64)); expect(posted.source_qualified).toBe(true);
    expect(posted.attempted_milli).toBe(3000); expect(posted.remaining_milli).toBe(99000);
    await page.getByText('Review coursework and exclusions (1)', { exact: true }).first().click();
    await expect(page.getByText('GPA treatment: Included in GPA', { exact: true }).first()).toBeVisible();
    expect(await page.locator('script').filter({ hasText: 'plain text' }).count()).toBe(0);
    expect(s.errors).toEqual([]);
});

test('coursework source changes clear the calculation and lost access clears the private draft', async ({ page }) => {
    const s = await fixture(page, 'student', true); await measurements(page);
    await page.getByLabel('Use recorded coursework totals', { exact: true }).check();
    await page.getByRole('button', { name: 'Calculate recorded coursework', exact: true }).click();
    await page.getByLabel('Completed review period', { exact: true }).selectOption('');
    await expect(page.getByLabel('Cumulative attempted credits', { exact: true })).toHaveValue('');
    await page.getByLabel('Completed review period', { exact: true }).selectOption(id(3));
    await page.getByRole('button', { name: 'Calculate recorded coursework', exact: true }).click();
    await page.getByLabel('I verified pursuit applicability', { exact: false }).check();
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click(); s.stale = true;
    await page.getByRole('button', { name: 'Confirm SAP record', exact: true }).click();
    await expect(page.getByLabel('Private staff reason', { exact: true })).toHaveValue('Fictional complete review.');
    await expect(page.getByRole('button', { name: 'Confirm SAP record', exact: true })).toHaveCount(0);
    s.denied = true; await page.getByRole('button', { name: 'Calculate recorded coursework', exact: true }).click();
    await expect(page.getByLabel('Private staff reason', { exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});

test('source review reflows with keyboard access on a narrow screen', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 850 });
    const s = await fixture(page, 'student', true); await measurements(page);
    await page.getByLabel('Use recorded coursework totals', { exact: true }).check();
    await page.getByRole('button', { name: 'Calculate recorded coursework', exact: true }).click();
    const summary = page.getByText('Review coursework and exclusions (1)', { exact: true });
    await summary.focus(); await page.keyboard.press('Enter');
    await expect(page.getByText('GPA treatment: Included in GPA', { exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    if (process.env.ETSIS_COURSEWORK_SCREENSHOT) await page.screenshot({ path: process.env.ETSIS_COURSEWORK_SCREENSHOT });
    expect(s.errors).toEqual([]);
});
test('private owner assessment is readable and accessible on a narrow screen', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 850 }); const s = await fixture(page, 'owner');
    await page.getByRole('button', { name: 'View SAP record', exact: true }).click();
    await expect(page.getByText('Measured standards met', { exact: true }).first()).toBeVisible();
    await expect(page.getByRole('button', { name: 'Correct SAP assessment', exact: true })).toHaveCount(0);
    expect(await page.locator('#campus-dialog').textContent()).not.toContain('FICTIONAL.PRIVATE');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect((await new AxeBuilder({ page }).include('#campus-dialog').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    if (process.env.ETSIS_SAP_SCREENSHOT) await page.screenshot({ path: process.env.ETSIS_SAP_SCREENSHOT });
    expect(s.errors).toEqual([]);
});
