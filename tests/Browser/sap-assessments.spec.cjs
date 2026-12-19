const { test, expect } = require('@playwright/test');
const { recordAction } = require('./support/workspace-actions.cjs');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
async function fixture(page, mode = 'student', recorded = false, extended = false, years = false) {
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
    if (extended) policy.definition.progression = { basis: 'attempted_milli', bands: [{ from_milli: 30000, minimum_gpa_milli: 2000, pace_numerator: 2, pace_denominator: 3 }] };
    if (years) { policy.definition.minimum_gpa_milli = 1500; policy.definition.academic_years = { program_length: 'over_two',
        second_year: { basis: 'c_equivalent', minimum_gpa_milli: 2000 } }; }
    const schedule = { id: id(15), version: 1, definition: { kind: 'schedule', name: 'Fictional program schedule', program, active: true,
        entries: [{ from: '2026-01-01', through: null, policy: { id: policy.id, version: 1, event_id: id(16) }, policy_name: policy.definition.name }] }, history: [] };
    policy.history = [{ version: 1, definition: policy.definition, recorded_at: '2026-12-21', reason: 'FICTIONAL.PRIVATE.POLICY.REASON' }];
    const s = { calls: [], errors: [], policy, record: null, schedule: null, denied: false, stale: false };
    function studentDefinition(data) {
        const measures = Object.fromEntries(['attempted_milli', 'completed_milli', 'remaining_milli', 'gpa_milli', 'evaluated_on', 'complete_review', 'evidence_reference'].map(k => [k, data[k]]));
        if (years) measures.academic_year_review = { stage: data.academic_year_stage || 'second_year_end_or_later',
            reference: data.academic_year_reference || 'FICTIONAL.PRIVATE.YEAR.REFERENCE', calendar_reviewed: true };
        const yearApplies = years && measures.academic_year_review.stage === 'second_year_end_or_later';
        const gpaMet = data.gpa_milli >= (yearApplies ? 2000 : policy.definition.minimum_gpa_milli);
        return { kind: 'student', voided: data.voided || false, name: policy.definition.name, program, term, student_id: student.id, pursuit_id: id(5),
            policy: { id: policy.id, version: data.policy_version ?? 1, definition: policy.definition }, measures,
            ...((data.selection_mode === 'automatic' || data.selection_mode === 'retained' || extended) ? { selection: { checked_on: '2026-12-21', schedule: s.schedule || schedule,
                ...(s.applicability ? { applicability: s.applicability } : {}) } } : {}),
            ...(data.coursework_hash ? { coursework: evidence } : {}),
            result: { status: data.voided ? 'voided' : gpaMet ? 'standards_met' : 'standards_not_met', gpa_met: gpaMet, pace_met: true, timeframe_met: true,
                ...(years ? { academic_years: { program_length: 'over_two', stage: measures.academic_year_review.stage,
                    second_year_applies: yearApplies, minimum_gpa_milli: yearApplies ? 2000 : null,
                    second_year_met: yearApplies ? gpaMet : null } } : {}),
                ...(policy.definition.progression ? { progression: { ...policy.definition.progression.bands[0], until_milli: null, basis: 'attempted_milli', credits_milli: measures.attempted_milli } } : {}) } };
    }
    function record(d) {
        const version = (s.record?.version || 0) + 1;
        return { id: id(6), version, definition: d, history: [...(s.record?.history || []),
            { version, definition: d, recorded_at: '2026-12-21', reason: 'FICTIONAL.PRIVATE.REASON' }] };
    }
    s.compete = () => { s.record = record(s.proposal); };
    function visible(r) {
        if (mode !== 'owner') return { ...r, can_evaluate: !s.withdrawEvaluate };
        const history = r.history.map(h => {
            const d = h.definition, standards = { ...d.policy.definition }, measures = { ...d.measures };
            delete standards.policy_reference; delete measures.evidence_reference; delete measures.complete_review;
            if (measures.academic_year_review) measures.academic_year_review = { stage: measures.academic_year_review.stage };
            return { ...d, selection: d.selection ? { checked_on: d.selection.checked_on, window: { from: '2026-01-01', through: null } } : undefined, policy: undefined, policy_version: d.policy.version, standards, measures, version: h.version, recorded_at: h.recorded_at };
        }); return { id: r.id, student_id: s.wrongStudent ? id(99) : student.id, current: history.at(-1), history };
    }
    if (mode === 'owner') s.record = record(studentDefinition({ attempted_milli: 30000, completed_milli: 20000, remaining_milli: 100000, gpa_milli: 2000, evaluated_on: '2026-12-21', evidence_reference: 'FICTIONAL.PRIVATE.REVIEW', complete_review: true }));
    page.on('pageerror', e => s.errors.push(e.message));
    await page.route(/\/(sis|portal\/api)\//, async route => {
        const req = route.request(), u = new URL(req.url()), path = u.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json') || '{}') : {};
        s.calls.push({ path, url: path + u.search, data, csrf: req.headers()['x-csrf-token'] });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        if (path.endsWith('/degree-programs/')) result = { student_id: student.id, after: data.after ?? null, items: [], next_after: null };
        if (path === '/sis/ui/data/students/') result.items = [student];
        if (path === `/sis/students/${student.id}/record/`) result = { ...student, person_id: id(8), primary_program: program, entry_term: term };
        if (['/portal/api/me/', '/portal/api/student-links/'].includes(path)) result = { person: { id: id(8), given_name: 'Alex', family_name: 'Example', institutional_id: 'FICT.001' }, contact: {}, students: [student], applications: [], restrictions: [], accounts: [], transcript_requests: [], news: [] };
        if (path.includes('/sap-assessments/')) {
            const stage = path === '/portal/api/sap-assessments/' ? 'list' : 'record';
            if (mode === 'owner' && s.faults?.[stage]) return route.fulfill({ status: s.faults[stage],
                json: { error: 'Fictional SAP read conflict.' } });
            if (s.denied) return route.fulfill({ status: 403, json: { error: 'Fictional access lost.' } });
            if (path.endsWith('/choices/')) {
                if (u.searchParams.has('student_id')) result.student_id = s.swap ? id(99) : student.id;
                result.items = u.searchParams.get('kind') === 'terms' ? [term] : u.searchParams.get('kind') === 'programs' ? [program] :
                    u.searchParams.get('kind') === 'cohorts' ? [{ id: id(17), code: '2026-2027' }] : [{ id: id(5), program_id: program.id, program, status: 'active' }];
            } else if (path.endsWith('/schedule/')) result = { ...(s.schedule || { id: schedule.id, version: 0, program, definition: null, history: [] }),
                can_manage_policies: !s.withdrawManage };
            else if (path.endsWith('/load-choices/')) result = { scope: Object.fromEntries(u.searchParams), items: [{ id: id(18), as_of_date: '2026-08-10', credits_milli: 3000,
                classification: { code: 'FULL', label: 'Full time' } }], next_after: null };
            else if (path.endsWith('/policy-match/')) result = { scope: { load_id: null, ...data }, policy, schedule: s.schedule || schedule, window: { from: '2026-01-01', through: null }, selection_hash: 'b'.repeat(64),
                ...(s.applicability ? { applicability: s.applicability } : {}) };
            else if (path.endsWith('/coursework/')) result = { ...evidence, scope: { ...data, ...(s.swap ? { term_id: id(99) } : {}) } };
            else if (path.endsWith('/review/')) {
                s.proposal = data.student_id ? studentDefinition(data) : { ...policy.definition, ...data, kind: 'policy', program };
                if (data.record_kind === 'schedule') s.proposal = { kind: 'schedule', program, name: data.name, active: data.active,
                    entries: data.entries.map(e => ({ from: e.from, through: e.through, policy: { id: e.policy_id, version: e.policy_version, event_id: id(16) }, policy_name: policy.definition.name,
                        ...(e.categories_enabled ? { categories: { cohort: e.cohort_year_id ? { id: e.cohort_year_id, code: '2026-2027' } : null, load_code: e.load_code } } : {}) })) };
                if (!data.student_id && data.progression_enabled) s.proposal.progression = { basis: data.progression_basis, bands: data.progression_bands };
                if (!data.student_id && data.academic_years_enabled) s.proposal.academic_years = { program_length: data.program_years,
                    second_year: data.program_years === 'over_two' ? { basis: data.second_year_basis, minimum_gpa_milli: data.second_year_gpa_milli } : null };
                if (!data.student_id && data.coursework_enabled) s.proposal.coursework = { repeat_completed: data.repeat_completed,
                    repeat_gpa: data.repeat_gpa, withdrawal_gpa: data.withdrawal_gpa };
                if (!data.student_id && data.outcomes_enabled) s.proposal.outcomes = { warnings_allowed: data.warnings_allowed, student_instructions: data.student_instructions };
                result = { proposal: { id: data.student_id ? id(6) : data.record_kind === 'schedule' ? schedule.id : policy.id, version: data.version, definition: s.proposal, reason: data.reason }, operation_id: !data.student_id && !data.record_kind && data.version === 0 ? policy.id : id(9), review_token: 'fictional-sap-proof' };
            } else if (path.endsWith('/confirm/')) {
                if (s.stale) { s.stale = false; return route.fulfill({ status: 409, json: { error: 'Fictional review changed.' } }); }
                if (data.student_id) s.record = record(s.proposal);
                else if (data.record_kind === 'schedule') s.schedule = { id: schedule.id, program, version: (s.schedule?.version || 0) + 1, definition: s.proposal, history: [] };
                else {
                    policy.definition = s.proposal;
                    policy.version = data.version + 1;
                    policy.history = [...(data.version ? policy.history : []),
                        { version: policy.version, definition: policy.definition, recorded_at: '2026-12-21', reason: data.reason }];
                }
                result = { id: data.student_id ? id(6) : data.record_kind === 'schedule' ? schedule.id : policy.id,
                    version: data.student_id ? s.record.version : data.record_kind === 'schedule' ? s.schedule.version : policy.version };
            } else if (mode === 'owner' && s.paged && path !== '/portal/api/sap-assessments/') {
                result = { ...visible(s.record), id: path.split('/').at(-2) };
            } else if (path.endsWith(`/${id(6)}/`)) {
                if (s.recordFault) return route.fulfill({ status: s.recordFault, json: { error: 'Fictional current assessment unavailable.' } });
                if (!s.record) return route.fulfill({ status: 404, json: { error: 'Fictional missing assessment.' } });
                result = visible(s.record);
            }
            else if (path.endsWith(`/${policy.id}/`)) {
                if (s.policyFault) return route.fulfill({ status: s.policyFault, json: { error: 'Fictional policy unavailable.' } });
                result = { ...policy, can_manage_policies: !s.withdrawManage };
            }
            else {
                result.items = u.searchParams.has('student_id') ? (s.record ? [visible(s.record)] : []) : [policy];
                if (!u.searchParams.has('student_id') && mode !== 'owner') result.can_manage_policies = !s.withdrawManage;
                if (u.searchParams.has('student_id') && mode !== 'owner') {
                    result.student_id = student.id;
                    result.can_evaluate = !s.withdrawEvaluate;
                }
                if (mode === 'owner') {
                    result.student_id = student.id;
                    result.after = u.searchParams.get('after');
                    if (s.paged) {
                        result.items = (result.after ? [41] : Array.from({ length: 20 }, (_, i) => 21 + i))
                            .map(i => ({ ...visible(s.record), id: id(i) }));
                        result.next_after = result.after ? null : id(40);
                    }
                }
            }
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
    await expect(page.getByRole('button', { name: 'Confirm SAP record', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Refresh SAP assessment details', exact: true }).click();
    await expect(page.getByLabel('I reviewed all applicable enrollment periods', { exact: false })).not.toBeChecked();
    await page.getByLabel('I reviewed all applicable enrollment periods', { exact: false }).check();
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
    await expect(page.getByRole('button', { name: 'Confirm SAP record', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Refresh SAP assessment details', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm SAP record', exact: true })).toHaveCount(0);
    await expect(page.getByLabel('I verified pursuit applicability', { exact: false })).not.toBeChecked();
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

test('progression standards retain exact credits and ratios, with explicit sorting and fresh review', async ({ page }) => {
    const s = await fixture(page, 'policy');
    await page.getByRole('button', { name: 'View SAP record', exact: true }).click();
    await page.getByRole('button', { name: 'Revise SAP policy', exact: true }).click();
    await page.getByLabel('Use credit-based progression standards', { exact: true }).check();
    await page.getByLabel('Progression credit basis', { exact: true }).selectOption('completed_milli');
    async function band(index, credits, gpa) {
        await page.getByLabel('Starting credits (inclusive)', { exact: true }).nth(index).fill(credits);
        await page.getByLabel('Band minimum GPA', { exact: true }).nth(index).fill(gpa);
        await page.getByLabel('Band pace numerator', { exact: true }).nth(index).fill('2');
        await page.getByLabel('Band pace denominator', { exact: true }).nth(index).fill('3');
    }
    await band(0, '60', '2.5');
    await page.getByRole('button', { name: 'Add progression band', exact: true }).click();
    await band(1, '30.001', '2');
    await page.getByRole('button', { name: 'Sort by starting credits', exact: true }).click();
    await expect(page.getByLabel('Starting credits (inclusive)', { exact: true }).first()).toHaveValue('30.001');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional progression publication.');
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    await page.getByLabel('Band minimum GPA', { exact: true }).first().fill('2.001');
    await expect(page.getByRole('button', { name: 'Confirm SAP record', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Remove progression band 2', exact: true }).click();
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm SAP record', exact: true }).click();
    const posted = s.calls.find(c => c.path.endsWith('/confirm/')).data;
    expect(posted.progression_basis).toBe('completed_milli');
    expect(posted.progression_bands).toEqual([{ from_milli: 30001, minimum_gpa_milli: 2001, pace_numerator: 2, pace_denominator: 3 }]);
    expect(s.errors).toEqual([]);
});

async function editSchedule(page) {
    await page.getByRole('button', { name: 'Program SAP schedules', exact: true }).click();
    await page.getByRole('button', { name: 'View program SAP schedule', exact: true }).click();
    await page.getByRole('button', { name: 'Publish program SAP schedule', exact: true }).click();
    await page.getByLabel('Program schedule name', { exact: true }).fill('Fictional <script>program schedule</script>');
    await page.getByLabel('Review-period end on or after', { exact: true }).fill('2026-01-01');
    await page.getByLabel('Scheduled policy publication', { exact: true }).selectOption(`${id(4)}:1`);
    await page.getByLabel('Private publication reason', { exact: true }).fill('Fictional approved program schedule.');
}

test('program schedules publish, revise and retire with contextual return and narrow-screen keyboard access', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 850 });
    const s = await fixture(page, 'policy'); await editSchedule(page);
    await page.getByRole('button', { name: 'Add schedule period', exact: true }).click();
    await page.getByRole('button', { name: 'Remove schedule period 2', exact: true }).click();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    if (process.env.ETSIS_POLICY_SCREENSHOT) await page.screenshot({ path: process.env.ETSIS_POLICY_SCREENSHOT });
    const review = page.getByRole('button', { name: 'Review program SAP schedule', exact: true });
    await review.focus(); await page.keyboard.press('Enter');
    await page.getByRole('button', { name: 'Confirm program SAP schedule', exact: true }).click();
    await page.getByRole('button', { name: 'Revise program SAP schedule', exact: true }).click();
    await page.getByLabel('Enable this program schedule', { exact: true }).uncheck();
    await page.getByLabel('Private publication reason', { exact: true }).fill('Fictional retired schedule.');
    await page.getByRole('button', { name: 'Review program SAP schedule', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm program SAP schedule', exact: true }).click();
    await expect(page.getByText('Retired schedule', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Back to program schedules', exact: true }).click();
    await page.getByRole('button', { name: 'Back to SAP policies', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Publish SAP policy', exact: true })).toBeVisible();
    expect(s.schedule.definition.active).toBe(false); expect(s.schedule.version).toBe(2);
    expect(await page.locator('script').filter({ hasText: '<script>program schedule' }).count()).toBe(0);
    expect(s.errors).toEqual([]);
});

test('schedule review invalidates after edits and access loss clears its private draft', async ({ page }) => {
    const s = await fixture(page, 'policy'); await editSchedule(page);
    await page.getByRole('button', { name: 'Review program SAP schedule', exact: true }).click();
    await page.getByLabel('Review-period end on or after', { exact: true }).fill('2026-02-01');
    await expect(page.getByRole('button', { name: 'Confirm program SAP schedule', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review program SAP schedule', exact: true }).click(); s.stale = true;
    await page.getByRole('button', { name: 'Confirm program SAP schedule', exact: true }).click();
    await expect(page.getByLabel('Program schedule name', { exact: true })).toHaveValue('Fictional <script>program schedule</script>');
    await expect(page.getByRole('button', { name: 'Confirm program SAP schedule', exact: true })).toBeDisabled();
    s.withdrawManage = true; await page.getByRole('button', { name: 'Refresh program SAP schedule', exact: true }).click();
    await expect(page.getByLabel('Private publication reason', { exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});

test('automatic matching pins the publication, invalidates with scope, and retains original selection on correction', async ({ page }) => {
    const s = await fixture(page, 'student', true, true); await measurements(page);
    await page.getByLabel('Policy selection method', { exact: true }).selectOption('automatic');
    await expect(page.getByLabel('Applicable SAP publication', { exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Find applicable SAP policy', exact: true }).click();
    await page.getByLabel('Completed review period', { exact: true }).selectOption('');
    await page.getByLabel('Completed review period', { exact: true }).selectOption(id(3));
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    expect(s.calls.filter(c => c.path.endsWith('/review/'))).toHaveLength(0);
    await page.getByRole('button', { name: 'Find applicable SAP policy', exact: true }).click();
    await page.getByLabel('Use recorded coursework totals', { exact: true }).check();
    await page.getByRole('button', { name: 'Calculate recorded coursework', exact: true }).click();
    await page.getByLabel('I verified pursuit applicability', { exact: false }).check();
    expect(s.calls.filter(c => c.path.endsWith('/coursework/')).at(-1).data.selection_hash).toBe('b'.repeat(64));
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm SAP record', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Applied SAP progression band', exact: true }).first()).toBeVisible();
    const posted = s.calls.find(c => c.path.endsWith('/confirm/')).data;
    expect(posted.selection_mode).toBe('automatic'); expect(posted.selection_hash).toBe('b'.repeat(64));
    await page.getByRole('button', { name: 'Correct SAP assessment', exact: true }).click();
    await expect(page.getByLabel('Policy selection method', { exact: true })).toHaveValue('retained');
    await page.getByLabel('Complete cumulative review reference', { exact: true }).fill('FICTIONAL.CORRECTED.REVIEW');
    await page.getByLabel('I reviewed all applicable enrollment periods', { exact: false }).check();
    await page.getByRole('button', { name: 'Calculate recorded coursework', exact: true }).click();
    await page.getByLabel('I verified pursuit applicability', { exact: false }).check();
    expect(s.calls.filter(c => c.path.endsWith('/coursework/')).at(-1).data.selection_mode).toBe('retained');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional correction retaining original matching.');
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm SAP record', exact: true }).click();
    expect(s.calls.filter(c => c.path.endsWith('/confirm/')).at(-1).data.selection_mode).toBe('retained');
    expect(s.errors).toEqual([]);
});

test('owners see applied standards and selection dates with no private schedule details', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 850 }); const s = await fixture(page, 'owner', false, true);
    await page.getByRole('button', { name: 'View SAP record', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Applied SAP progression band', exact: true }).first()).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Program schedule selection', exact: true }).first()).toBeVisible();
    expect(await page.locator('#campus-dialog').textContent()).not.toContain('Fictional program schedule');
    expect((await new AxeBuilder({ page }).include('#campus-dialog').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(s.errors).toEqual([]);
});

test('category schedule cards retain cohort and load selectors with keyboard review and proof invalidation', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await fixture(page, 'policy'); await editSchedule(page);
    await page.getByLabel('Limit this period to student categories', { exact: true }).check();
    await page.getByLabel('Catalog cohort', { exact: true }).selectOption(id(17));
    await page.getByLabel('Enrollment-load classification code', { exact: true }).fill('FULL');
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    if (process.env.ETSIS_CATEGORY_SCREENSHOT) await page.screenshot({ path: process.env.ETSIS_CATEGORY_SCREENSHOT });
    const review = page.getByRole('button', { name: 'Review program SAP schedule', exact: true });
    await review.focus(); await page.keyboard.press('Enter');
    await expect(page.getByText('Catalog cohort: 2026-2027', { exact: true })).toBeVisible();
    await page.getByLabel('Enrollment-load classification code', { exact: true }).fill('PART');
    await expect(page.getByRole('button', { name: 'Confirm program SAP schedule', exact: true })).toHaveCount(0);
    await review.click(); await page.getByRole('button', { name: 'Confirm program SAP schedule', exact: true }).click();
    const posted = s.calls.filter(c => c.path.endsWith('/confirm/')).at(-1).data.entries[0];
    expect(posted.categories_enabled).toBe(true); expect(posted.cohort_year_id).toBe(id(17)); expect(posted.load_code).toBe('PART');
    await expect(page.getByText('Enrollment-load classification code: PART', { exact: true })).toBeVisible();
    expect(s.errors).toEqual([]);
});

test('recorded load choices bind an automatic match and scope changes clear the evidence', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 1000 });
    const s = await fixture(page);
    s.applicability = { cohort: { position: 1, catalog: { catalog_id: id(19), year_id: id(17), year_code: '2026-2027', revision: 1 } },
        load: { id: id(18), event_id: id(20), definition: { as_of_date: '2026-08-10',
            policy: { definition: { bands: [{ code: 'FULL', label: 'Full time', min_credits_milli: 0 }] } }, sources: [{ credits_milli: 3000 }] } } };
    await measurements(page);
    await page.getByLabel('Policy selection method', { exact: true }).selectOption('automatic');
    await page.getByLabel('Use a recorded enrollment-load category', { exact: true }).check();
    await page.getByRole('button', { name: 'Load recorded determinations', exact: true }).click();
    const load = page.getByLabel('Recorded enrollment-load determination', { exact: true });
    await load.selectOption(id(18));
    await page.getByRole('button', { name: 'Find applicable SAP policy', exact: true }).click();
    await expect(page.getByText('Load determination date: 2026-08-10', { exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    await load.selectOption('');
    await expect(page.getByRole('button', { name: 'Confirm SAP record', exact: true })).toHaveCount(0);
    await load.selectOption(id(18));
    await page.getByRole('button', { name: 'Find applicable SAP policy', exact: true }).click();
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm SAP record', exact: true }).click();
    expect(s.calls.filter(c => c.path.endsWith('/confirm/')).at(-1).data.load_id).toBe(id(18));
    await expect(page.getByText('Retained registered credits: 3', { exact: true }).first()).toBeVisible();
    await page.getByRole('button', { name: 'Correct SAP assessment', exact: true }).click();
    await page.getByLabel('Policy selection method', { exact: true }).selectOption('automatic');
    await page.getByLabel('Use a recorded enrollment-load category', { exact: true }).check();
    await page.getByRole('button', { name: 'Load recorded determinations', exact: true }).click();
    await load.selectOption(id(18));
    // Correction scope controls are frozen, so switching selection methods must still clear a pending choice.
    await page.getByLabel('Policy selection method', { exact: true }).selectOption('manual');
    await page.getByLabel('Policy selection method', { exact: true }).selectOption('automatic');
    await expect(load).toHaveValue('');
    expect(s.errors).toEqual([]);
});

test('academic-year policy publication uses explicit numeric standards and accessible narrow controls', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await fixture(page, 'policy');
    await page.getByRole('button', { name: 'View SAP record', exact: true }).click();
    await page.getByRole('button', { name: 'Revise SAP policy', exact: true }).click();
    await page.getByLabel('Publish academic-year applicability', { exact: true }).check();
    await page.getByLabel('Evaluation frequency', { exact: true }).selectOption('annual');
    await page.getByLabel('Reviewed program length in academic years', { exact: true }).selectOption('one_or_less');
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    expect(s.calls.filter(c => c.path.endsWith('/review/'))).toHaveLength(0);
    await page.getByLabel('Evaluation frequency', { exact: true }).selectOption('payment_period');
    await page.getByLabel('Reviewed program length in academic years', { exact: true }).selectOption('over_two');
    await page.getByLabel('Second-year qualitative basis', { exact: true }).selectOption('graduation_consistent');
    await page.getByLabel('Second-year minimum GPA', { exact: true }).fill('2.001');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional approved academic-year rules.');
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    await page.getByLabel('Second-year minimum GPA', { exact: true }).fill('2');
    await expect(page.getByRole('button', { name: 'Confirm SAP record', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm SAP record', exact: true }).click();
    expect(s.calls.filter(c => c.path.endsWith('/confirm/')).at(-1).data.second_year_gpa_milli).toBe(2000);
    expect(s.policy.definition.academic_years.second_year.basis).toBe('graduation_consistent');
    expect(s.errors).toEqual([]);
});

test('actual year stage changes the reviewed GPA result and corrections require fresh calendar attestation', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 1000 });
    const s = await fixture(page, 'student', false, false, true); await measurements(page);
    await page.getByLabel('Cumulative GPA', { exact: true }).fill('1.9');
    const stage = page.getByLabel('Reviewed student academic-year stage', { exact: true });
    const reference = page.getByLabel('Private academic-year review reference', { exact: true });
    const attestation = page.getByLabel('I verified the actual academic-year stage and required evaluation calendar.', { exact: true });
    await stage.selectOption('before_second_year_end'); await reference.fill('FICTIONAL.YEAR.REVIEW'); await attestation.check();
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    await expect(page.getByText('The second-year GPA checkpoint does not apply at this review.', { exact: true })).toBeVisible();
    await stage.selectOption('second_year_end_or_later');
    await expect(attestation).not.toBeChecked();
    await expect(page.getByRole('button', { name: 'Confirm SAP record', exact: true })).toHaveCount(0);
    await attestation.check();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    if (process.env.ETSIS_YEAR_SCREENSHOT) await page.screenshot({ path: process.env.ETSIS_YEAR_SCREENSHOT });
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    await expect(page.getByText('Second-year GPA standard: Not met', { exact: true })).toBeVisible();
    const confirm = page.getByRole('button', { name: 'Confirm SAP record', exact: true }); await confirm.focus(); await page.keyboard.press('Enter');
    await expect(page.getByText('Measured standards not met', { exact: true }).first()).toBeVisible();
    expect(s.calls.filter(c => c.path.endsWith('/confirm/')).at(-1).data.academic_year_stage).toBe('second_year_end_or_later');
    await page.getByRole('button', { name: 'Correct SAP assessment', exact: true }).click();
    await expect(stage).toHaveValue('second_year_end_or_later'); await expect(attestation).not.toBeChecked();
    await page.getByRole('button', { name: 'Back to assessment', exact: true }).click();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(s.errors).toEqual([]);
});

test('recorded coursework requests retain explicit academic-year review inputs', async ({ page }) => {
    const s = await fixture(page, 'student', true, false, true); await measurements(page);
    await page.getByLabel('Reviewed student academic-year stage', { exact: true }).selectOption('second_year_end_or_later');
    await page.getByLabel('Private academic-year review reference', { exact: true }).fill('FICTIONAL.COURSEWORK.YEAR');
    await page.getByLabel('I verified the actual academic-year stage and required evaluation calendar.', { exact: true }).check();
    await page.getByLabel('Use recorded coursework totals', { exact: true }).check();
    await page.getByRole('button', { name: 'Calculate recorded coursework', exact: true }).click();
    const input = s.calls.filter(c => c.path.endsWith('/coursework/')).at(-1).data;
    expect(input.academic_year_stage).toBe('second_year_end_or_later'); expect(input.academic_year_confirmed).toBe(true);
    await page.getByLabel('I verified pursuit applicability', { exact: false }).check();
    await page.getByRole('button', { name: 'Review SAP assessment', exact: true }).click();
    await expect(page.getByText('Second-year GPA standard: Met', { exact: true })).toBeVisible();
    expect(s.errors).toEqual([]);
});

test('owners can read retained academic-year results without private review references', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await fixture(page, 'owner', false, false, true);
    await page.getByRole('button', { name: 'View SAP record', exact: true }).click();
    await expect(page.getByText('Second-year GPA standard: Met', { exact: true }).first()).toBeVisible();
    await expect(page.getByLabel('Private academic-year review reference', { exact: true })).toHaveCount(0);
    expect(await page.locator('#campus-dialog').textContent()).not.toContain('PRIVATE.YEAR');
    expect((await new AxeBuilder({ page }).include('#campus-dialog').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(s.errors).toEqual([]);
});

test('owner SAP paging keeps the last page on failure and rejects a record for another student', async ({ page }) => {
    const s = await fixture(page, 'owner');
    const modal = page.getByRole('dialog');
    const control = name => modal.getByRole('button', { name, exact: true });
    const records = control('View SAP record');
    s.paged = true;
    await control('Refresh this SAP view').click();
    await expect(records).toHaveCount(20);
    s.faults = { list: 503 };
    await control('More').click();
    await expect(modal.getByRole('alert')).toBeFocused();
    await expect(records.first()).toBeDisabled();
    await control('Keep the last loaded SAP view').click();
    await expect(records.first()).toBeEnabled();
    await control('More').click();
    await expect(control('Retry SAP read')).toBeVisible();
    s.faults = {};
    await control('Retry SAP read').click();
    await expect(records).toHaveCount(1);
    await records.click();
    await expect(modal.getByText('Retained SAP revisions', { exact: true })).toBeVisible();
    await control('Back to SAP assessments').click();
    await expect(records).toBeFocused();
    expect(s.calls.filter(c => c.url.includes('after=')).map(c => c.url)).toEqual(
        Array(4).fill(`/portal/api/sap-assessments/?student_id=${id(1)}&after=${id(40)}`),
    );
    s.wrongStudent = true;
    await records.click();
    await expect(modal.getByRole('alert')).toContainText('Private workflow details have been cleared');
    await expect(control('Back to SAP assessments')).toHaveCount(0);
    await expect(modal.getByText('Fictional SAP policy', { exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});

test('refused SAP correction preserves the draft on failed refresh and clears it when evaluation authority is lost', async ({ page }) => {
    const s = await fixture(page);
    await measurements(page);
    const drawer = page.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    await button('Review SAP assessment').click();
    await button('Confirm SAP record').click();
    await button('Correct SAP assessment').click();
    const gpa = drawer.getByLabel('Cumulative GPA', { exact: true });
    const evidence = drawer.getByLabel('Complete cumulative review reference', { exact: true });
    await gpa.fill('3.125');
    await evidence.fill('FICTIONAL.PRIVATE.CORRECTION');
    await drawer.getByLabel('I reviewed all applicable enrollment periods', { exact: false }).check();
    await drawer.getByLabel('Private staff reason', { exact: true }).fill('Fictional pending correction.');
    await button('Review SAP assessment').click();
    s.stale = true;
    await button('Confirm SAP record').click();
    await expect(button('Review SAP assessment')).toBeDisabled();
    s.recordFault = 503;
    await button('Refresh SAP assessment details').click();
    await expect(drawer.getByRole('alert').filter({ hasText: 'Current SAP assessment details could not be verified.' })).toBeFocused();
    await expect(gpa).toHaveValue('3.125');
    await expect(button('Review SAP assessment')).toBeDisabled();
    s.recordFault = null;
    s.withdrawEvaluate = true;
    await button('Refresh SAP assessment details').click();
    await expect(drawer.getByRole('alert')
        .filter({ hasText: 'This SAP information is no longer available to your account.' })).toBeFocused();
    await expect(evidence).toHaveCount(0);
    expect(s.record.version).toBe(1);
    expect(s.errors).toEqual([]);
});

test('a competing first assessment replaces the stale draft without a second confirmation', async ({ page }) => {
    const s = await fixture(page);
    await measurements(page);
    const drawer = page.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    await button('Review SAP assessment').click();
    await expect(button('Confirm SAP record')).toBeEnabled();
    s.compete();
    s.stale = true;
    await button('Confirm SAP record').click();
    await expect(button('Confirm SAP record')).toBeDisabled();
    await button('Refresh SAP assessment details').click();
    await expect(button('Correct SAP assessment')).toBeVisible();
    await expect(button('Confirm SAP record')).toHaveCount(0);
    expect(s.record.version).toBe(1);
    expect(s.calls.filter(c => c.path.endsWith('/confirm/'))).toHaveLength(1);
    expect(s.errors).toEqual([]);
});

test('a refused policy revision keeps its draft while reads fail and clears it when policy authority is lost', async ({ page }) => {
    const s = await fixture(page, 'policy');
    const drawer = page.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    await button('View SAP record').click();
    await button('Revise SAP policy').click();
    const gpa = drawer.getByLabel('Minimum cumulative GPA', { exact: true });
    await gpa.fill('2.125');
    await drawer.getByLabel('Private staff reason', { exact: true }).fill('Fictional pending policy revision.');
    await button('Review SAP assessment').click();
    s.stale = true;
    await button('Confirm SAP record').click();
    await expect(button('Review SAP assessment')).toBeDisabled();
    s.policyFault = 503;
    await button('Refresh SAP policy details').click();
    await expect(drawer.getByRole('alert').filter({ hasText: 'Current SAP policy details could not be verified.' })).toBeFocused();
    await expect(gpa).toHaveValue('2.125');
    await expect(button('Review SAP assessment')).toBeDisabled();
    s.policyFault = null;
    s.withdrawManage = true;
    await button('Refresh SAP policy details').click();
    await expect(drawer.getByRole('alert').filter({ hasText: 'This SAP information is no longer available to your account.' })).toBeFocused();
    await expect(gpa).toHaveCount(0);
    expect(s.policy.version).toBe(1);
    expect(s.errors).toEqual([]);
});

test('refreshing an unaccepted schedule draft requires selecting the current policy publication', async ({ page }) => {
    const s = await fixture(page, 'policy');
    await editSchedule(page);
    const drawer = page.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    const policy = drawer.getByLabel('Scheduled policy publication', { exact: true });
    const start = drawer.getByLabel('Review-period end on or after', { exact: true });
    await button('Review program SAP schedule').click();
    s.policy.version++;
    s.stale = true;
    await button('Confirm program SAP schedule').click();
    await expect(button('Review program SAP schedule')).toBeDisabled();
    await button('Refresh program SAP schedule').click();
    await expect(policy).toHaveValue('');
    await expect(start).toHaveValue('2026-01-01');
    await expect(policy.locator(`option[value="${id(4)}:1"]`)).toHaveCount(0);
    await policy.selectOption(`${id(4)}:2`);
    await button('Review program SAP schedule').click();
    await expect(button('Confirm program SAP schedule')).toBeEnabled();
    expect(s.schedule).toBeNull();
    expect(s.calls.filter(c => c.path.endsWith('/confirm/'))).toHaveLength(1);
    expect(s.errors).toEqual([]);
});

for (const source of ['pursuit', 'coursework']) test('SAP retires the editor after a mismatched ' + source + ' response', async ({ page }) => {
    const s = await fixture(page, 'student', true);
    if (source === 'pursuit') {
        s.swap = true;
        await page.getByRole('button', { name: 'Record SAP assessment', exact: true }).click();
    } else {
        await measurements(page);
        s.swap = true;
        await page.getByLabel('Use recorded coursework totals', { exact: true }).check();
        await page.getByRole('button', { name: 'Calculate recorded coursework', exact: true }).click();
    }
    const drawer = page.locator('#drawer-body');
    await expect(drawer.getByRole('alert').filter({ hasText: 'This SAP information is no longer available' })).toBeFocused();
    await expect(drawer.locator('form')).toHaveCount(0);
    await expect(drawer.getByRole('button', { name: 'Back to student record', exact: true })).toHaveCount(0);
    expect(s.calls.some(c => c.path.endsWith('/review/') || c.path.endsWith('/confirm/'))).toBe(false);
    expect(s.errors).toEqual([]);
});
