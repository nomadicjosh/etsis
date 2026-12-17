const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction } = require('./support/workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
async function fixture(page, owner = false) {
    const program = { id: id(2), code: 'FICT.UG', title: 'Fictional undergraduate program' };
    const student = { id: id(1), primary_program_id: program.id, name: 'Alex Example', given_name: 'Alex', family_name: 'Example', institutional_id: 'FICT.001', active: true };
    const term = { id: id(3), code: 'FICT.FALL', starts_on: '2026-08-01', ends_on: '2026-12-20' };
    const period = { id: id(7), code: 'FICT.SPRING', starts_on: '2027-01-05', ends_on: '2027-05-20' };
    const policy = { kind: 'policy', name: 'Fictional SAP policy', program, level: 'undergraduate', unit: 'semester',
        program_length_milli: 120000, minimum_gpa_milli: 2000, pace_numerator: 2, pace_denominator: 3, maximum_numerator: 3, maximum_denominator: 2,
        frequency: 'payment_period', active: true, policy_reference: 'FICTIONAL.PRIVATE.POLICY',
        outcomes: { warnings_allowed: true, student_instructions: 'Fictional notice: review your academic plan with the aid office. <script>plain text</script>' } };
    const assessment = { id: id(4), version: 2, definition: { kind: 'student', name: policy.name, program, student_id: student.id, pursuit_id: id(5), term,
        measures: { evaluated_on: '2026-12-21', gpa_milli: 1900, attempted_milli: 30000, completed_milli: 20000, remaining_milli: 100000 },
        result: { status: 'standards_not_met', gpa_met: false, pace_met: true, timeframe_met: true }, policy: { id: id(8), version: 2, definition: policy }, voided: false } };
    const s = { assessment, calls: [], errors: [], record: null, denied: false, stale: false, late: false };
    function summary(r) {
        const d = r.state.decision;
        return { outcome: r.state.voided ? 'voided' : d.outcome, program, assessment_period: term, period: d.period, decided_on: d.decided_on,
            instructions: policy.outcomes.student_instructions, notice_id: d.notice_id, source_current: true, period_elapsed: false,
            notice_pending: !r.state.voided && !r.state.deliveries.some(r => !r.voided) && !r.state.acknowledged, acknowledged: !!r.state.acknowledged };
    }
    function record(a) {
        const version = (s.record?.version || 0) + 1;
        const state = a.kind === 'decision' ? { decision: a, decision_version: version, voided: false, deliveries: [], acknowledged: false } : { ...s.record.state };
        if (a.kind === 'delivery') state.deliveries = [...state.deliveries, { version, receipt: a, voided: false }];
        if (a.kind === 'void') state.voided = true;
        if (a.kind === 'delivery_voided') state.deliveries = state.deliveries.map(r => r.version === a.receipt_version ? { ...r, voided: true } : r);
        if (a.kind === 'acknowledgment') state.acknowledged = true;
        return { id: id(6), version, state, today: '2026-12-21', history: [...(s.record?.history || []),
            { version, definition: a, recorded_at: '2026-12-21', reason: 'FICTIONAL.PRIVATE.REASON' }] };
    }
    function action(data) {
        if (data.kind !== 'decision') return { ...data, occurred_on: '2026-12-21' };
        return { kind: 'decision', student_id: student.id, pursuit_id: id(5), assessment,
            period, baseline: { status: data.prior_status, reference: data.prior_reference, decision_version: null },
            outcome: data.warning ? 'warning' : 'ineligible', notice_id: id(11), periods_reviewed: data.periods_reviewed, decided_on: data.occurred_on };
    }
    function visible(r) {
        const out = { ...r, summary: summary(r) };
        if (!owner) return { ...out, can_record_outcomes: !s.withdrawDecisionDuty };
        return { id: r.id, student_id: s.wrongStudent ? id(99) : student.id, version: r.version, summary: out.summary,
            history: r.history.map(h => ({ version: h.version, recorded_at: h.recorded_at, kind: h.definition.kind,
                occurred_on: '2026-12-21', ...(h.definition.kind === 'decision' ? { outcome: h.definition.outcome, period,
                    instructions: policy.outcomes.student_instructions } : {}) })) };
    }
    if (owner) s.record = record(action({ kind: 'decision', prior_status: 'first_evaluation', prior_reference: 'FICTIONAL.PRIVATE.PRIOR', warning: true, occurred_on: '2026-12-21' }));
    page.on('pageerror', e => s.errors.push(e.message));
    await page.route(/\/(sis|portal\/api)\//, async route => {
        const req = route.request(), u = new URL(req.url()), path = u.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json') || '{}') : {};
        s.calls.push({ path, url: path + u.search, data, csrf: req.headers()['x-csrf-token'] });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        if (path === '/sis/ui/data/students/') result.items = [student];
        if (path === `/sis/students/${student.id}/record/`) result = { ...student, person_id: id(10), primary_program: program, entry_term: term };
        if (['/portal/api/me/', '/portal/api/student-links/'].includes(path)) result = { person: { id: id(10), given_name: 'Alex', family_name: 'Example', institutional_id: 'FICT.001' }, contact: {}, students: [student], applications: [], restrictions: [], accounts: [], transcript_requests: [], news: [] };
        if (path === `/portal/api/students/${student.id}/degree-programs/`) {
            result = { student_id: student.id, after: null, items: [], next_after: null };
        }
        if (path.includes('/sap-assessments/')) {
            if (path.endsWith('/choices/')) result.items = [term, period];
            else if (path.endsWith(`/${assessment.id}/`)) result = assessment;
            else {
                result.items = owner ? [] : [assessment];
                Object.assign(result, { student_id: student.id, after: u.searchParams.get('after') });
            }
        }
        if (path.includes('/sap-outcomes/')) {
            if (owner && path === '/portal/api/sap-outcomes/' && s.listFault) {
                return route.fulfill({ status: s.listFault, json: { error: 'Fictional list conflict.' } });
            }
            if (s.denied) return route.fulfill({ status: 403, json: { error: 'Fictional access lost.' } });
            if (path.endsWith('/review/')) {
                if (s.late) await new Promise(resolve => setTimeout(resolve, 200));
                s.proposal = action(data); result = { proposal: { id: id(6), version: data.version, definition: s.proposal }, operation_id: id(11), review_token: 'fictional-outcome-proof' };
            } else if (path.endsWith('/confirm/')) {
                if (s.stale) { s.stale = false; return route.fulfill({ status: 409, json: { error: 'Fictional changed source.' } }); }
                s.record = record(s.proposal); result = { id: id(6), version: s.record.version, operation_id: data.operation_id };
            } else if (owner && s.paged && path !== '/portal/api/sap-outcomes/') {
                result = { ...visible(s.record), id: path.split('/').at(-2) };
            } else if (path.endsWith(`/${id(6)}/`)) {
                if (!s.record) return route.fulfill({ status: 404, json: { error: 'Fictional new case.' } });
                result = visible(s.record);
                if (owner && s.alterHistory) result = s.alterHistory(result);
            }
            else {
                result = { items: s.record ? [visible(s.record)] : [], next_after: null, today: '2026-12-21',
                    student_id: student.id, can_record_outcomes: !s.withdrawDecisionDuty };
                if (owner) {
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
    if (owner) { await page.goto('/portal/student/progress/'); await page.getByRole('button', { name: 'Satisfactory academic progress', exact: true }).click(); }
    else {
        await page.goto('/admin/workspace/students/'); await page.getByRole('searchbox', { name: 'Search this workspace' }).fill('Alex');
        await page.getByRole('button', { name: 'Search', exact: true }).click(); await page.locator('.record-link').first().click();
        await recordAction(page, 'Satisfactory academic progress');
    }
    await page.getByRole('button', { name: 'SAP decisions and notices', exact: true }).click();
    return s;
}
async function decision(page) {
    await page.getByRole('button', { name: 'Record SAP outcome', exact: true }).click();
    await page.getByLabel('Current SAP assessment', { exact: true }).selectOption(id(4));
    await page.getByLabel('Covered payment period', { exact: true }).selectOption(id(7));
    await page.getByLabel('Documented prior SAP position', { exact: true }).selectOption('first_evaluation');
    await page.getByLabel('Prior-position evidence reference', { exact: true }).fill('FICTIONAL.PRIOR');
    await page.getByLabel('Grant a single payment-period warning', { exact: false }).check();
    await page.getByLabel('I verified the policy applies', { exact: false }).check();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional actual outcome.');
}
async function accept(page) {
    await page.getByRole('button', { name: 'Review outcome action', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm outcome action', exact: true }).click();
}
test('staff records a one-period warning and actual notice delivery with exact retained period and contextual returns', async ({ page }) => {
    const s = await fixture(page); await decision(page); await accept(page);
    await expect(page.getByRole('heading', { name: 'One-period financial aid warning', exact: true }).first()).toBeVisible();
    await expect(page.getByText('Notice follow-up required', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Record completed notice delivery', exact: true }).click();
    await expect(page.getByText('Saving this receipt does not send a message.', { exact: false })).toBeVisible();
    await page.getByLabel('Delivery method', { exact: true }).selectOption('email');
    await page.getByLabel('Delivery evidence reference', { exact: true }).fill('FICTIONAL.DELIVERED');
    await page.getByLabel('The completed delivery matches this exact outcome', { exact: false }).check();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional verified delivery.'); await accept(page);
    await expect(page.getByText('Notice delivery or acknowledgment recorded', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Void mistaken delivery record · 2', exact: true }).click();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional receipt association correction.'); await accept(page);
    await expect(page.getByText('Notice follow-up required', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Review the next or corrected outcome', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Back to outcome', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Back to outcome', exact: true }).click();
    await page.getByRole('button', { name: 'Back to SAP decisions', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Record SAP outcome', exact: true })).toBeVisible();
    expect(s.calls.filter(c => c.path.endsWith('/sap-outcomes/confirm/')).every(c => c.csrf)).toBe(true);
    expect(await page.locator('script').filter({ hasText: 'plain text' }).count()).toBe(0); expect(s.errors).toEqual([]);
});
test('form changes invalidate proof, stale confirmation preserves input and access loss clears private fields', async ({ page }) => {
    const s = await fixture(page); await decision(page);
    await page.getByRole('button', { name: 'Review outcome action', exact: true }).click();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional updated reason.');
    await expect(page.getByRole('button', { name: 'Confirm outcome action', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review outcome action', exact: true }).click(); s.stale = true;
    await page.getByRole('button', { name: 'Confirm outcome action', exact: true }).click();
    await expect(page.getByLabel('Private staff reason', { exact: true })).toHaveValue('Fictional updated reason.');
    await expect(page.getByRole('button', { name: 'Review outcome action', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Refresh SAP decision details', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Review outcome action', exact: true })).toBeEnabled();
    await page.getByRole('button', { name: 'Review outcome action', exact: true }).click(); s.denied = true;
    await page.getByRole('button', { name: 'Confirm outcome action', exact: true }).click();
    await expect(page.getByLabel('Private staff reason', { exact: true })).toHaveCount(0);
    await expect(page.getByText('This SAP outcome is no longer available to your account.')).toBeVisible(); expect(s.errors).toEqual([]);
});
test('owner reads an accessible private notice and explicitly acknowledges it, without staff actions', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 850 }); const s = await fixture(page, true);
    await page.getByRole('button', { name: 'View outcome and notice', exact: true }).click();
    expect(s.calls.filter(c => c.path.endsWith('/sap-outcomes/confirm/'))).toHaveLength(0);
    expect(await page.locator('#campus-dialog').textContent()).not.toContain('PRIVATE');
    await expect(page.getByRole('button', { name: 'Record completed notice delivery', exact: true })).toHaveCount(0);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect((await new AxeBuilder({ page }).include('#campus-dialog').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    if (process.env.ETSIS_OUTCOME_SCREENSHOT) await page.screenshot({ path: process.env.ETSIS_OUTCOME_SCREENSHOT });
    await page.getByRole('button', { name: 'Acknowledge this notice', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm acknowledgment', exact: true }).click();
    await expect(page.getByText('You acknowledged this notice.', { exact: true })).toBeVisible();
    expect(s.calls.filter(c => c.path.endsWith('/sap-outcomes/confirm/'))).toHaveLength(1); expect(s.errors).toEqual([]);
});

for (const mismatch of ['invalid date', 'missing delivery']) {
    test(`owner notice rejects retained history with ${mismatch}`, async ({ page }) => {
        const state = await fixture(page, true);
        state.alterHistory = record => mismatch === 'invalid date'
            ? { ...record, history: [{ ...record.history[0], occurred_on: '2026-02-30' }] }
            : { ...record, version: 2, history: [...record.history, { version: 2, kind: 'delivery_voided',
                occurred_on: '2026-12-21', recorded_at: '2026-12-21', receipt_version: 1 }] };
        await page.getByRole('button', { name: 'View outcome and notice', exact: true }).click();
        const dialog = page.locator('#campus-dialog');
        await expect(dialog.getByRole('alert')).toContainText('This SAP outcome is no longer available to your account.');
        await expect(dialog.getByRole('button', { name: 'Acknowledge this notice', exact: true })).toHaveCount(0);
        expect(state.errors).toEqual([]);
    });
}

test('owner notice paging retries the same continuation and clears a record for a different student', async ({ page }) => {
    const s = await fixture(page, true);
    const modal = page.getByRole('dialog');
    const control = name => modal.getByRole('button', { name, exact: true });
    const records = control('View outcome and notice');
    s.paged = true;
    await control('Refresh this notice view').click();
    await expect(records).toHaveCount(20);
    s.listFault = 409;
    await control('More').click();
    await expect(modal.getByRole('alert')).toBeFocused();
    await expect(records.first()).toBeDisabled();
    await control('Keep the last loaded notice view').click();
    await expect(records.first()).toBeEnabled();
    await control('More').click();
    await expect(control('Retry SAP notice read')).toBeVisible();
    s.listFault = null;
    await control('Retry SAP notice read').click();
    await expect(records).toHaveCount(1);
    await records.click();
    await expect(control('Acknowledge this notice')).toBeVisible();
    await control('Back to SAP decisions').click();
    await expect(records).toBeFocused();
    expect(s.calls.filter(c => c.url.includes('after=')).map(c => c.url)).toEqual(
        Array(4).fill(`/portal/api/sap-outcomes/?student_id=${id(1)}&after=${id(40)}`),
    );
    s.wrongStudent = true;
    await records.click();
    await expect(modal.getByRole('alert')).toContainText('This SAP outcome is no longer available to your account.');
    await expect(control('Acknowledge this notice')).toHaveCount(0);
    await expect(control('Back to SAP decisions')).toHaveCount(0);
    expect(s.errors).toEqual([]);
});

test('a refused delivery review cannot carry an attestation onto a replacement notice', async ({ page }) => {
    const s = await fixture(page);
    await decision(page);
    await accept(page);
    const drawer = page.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    await button('Record completed notice delivery').click();
    await drawer.getByLabel('Delivery method', { exact: true }).selectOption('email');
    const evidence = drawer.getByLabel('Delivery evidence reference', { exact: true });
    await evidence.fill('FICTIONAL.PRIVATE.OBSOLETE');
    await drawer.getByLabel('The completed delivery matches this exact outcome', { exact: false }).check();
    await drawer.getByLabel('Private staff reason', { exact: true }).fill('Fictional old notice evidence.');
    await button('Review outcome action').click();
    s.stale = true;
    await button('Confirm outcome action').click();
    await expect(button('Review outcome action')).toBeDisabled();
    await expect(evidence).toHaveValue('FICTIONAL.PRIVATE.OBSOLETE');
    s.record.state.decision = { ...s.record.state.decision, notice_id: id(79) };
    s.record.version++;
    await button('Refresh SAP delivery details').click();
    await expect(button('Record completed notice delivery')).toBeVisible();
    await expect(evidence).toHaveCount(0);
    await expect(button('Confirm outcome action')).toHaveCount(0);
    expect(s.calls.filter(c => c.path.endsWith('/confirm/') && c.data.kind === 'delivery')).toHaveLength(1);
    expect(s.record.state.deliveries).toEqual([]);
    expect(s.errors).toEqual([]);
});

test('a changed assessment must be reselected before recording an outcome, and losing decision authority clears the draft', async ({ page }) => {
    const s = await fixture(page);
    await decision(page);
    const drawer = page.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    s.assessment.version++;
    await button('Review outcome action').click();
    await expect(page.getByText('The assessment changed. Refresh SAP decision details', { exact: false })).toBeVisible();
    await expect(button('Confirm outcome action')).toHaveCount(0);
    await button('Refresh SAP decision details').click();
    const source = drawer.getByLabel('Current SAP assessment', { exact: true });
    await expect(source).toHaveValue('');
    await expect(drawer.getByLabel('Private staff reason', { exact: true })).toHaveValue('Fictional actual outcome.');
    await source.selectOption(s.assessment.id);
    await drawer.getByLabel('I verified the policy applies', { exact: false }).check();
    await button('Review outcome action').click();
    await expect(button('Confirm outcome action')).toBeEnabled();
    s.stale = true;
    await button('Confirm outcome action').click();
    await expect(button('Review outcome action')).toBeDisabled();
    s.withdrawDecisionDuty = true;
    await button('Refresh SAP decision details').click();
    await expect(drawer.getByRole('alert').filter({ hasText: 'This SAP outcome is no longer available' })).toBeVisible();
    await expect(source).toHaveCount(0);
    await expect(drawer).not.toContainText('FICTIONAL.PRIOR');
    expect(s.record).toBeNull();
    expect(s.errors).toEqual([]);
});
