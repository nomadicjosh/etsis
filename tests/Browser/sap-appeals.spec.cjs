const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction } = require('./support/workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
async function fixture(page, phase = 'initial', staff = false) {
    const program = { id: id(2), code: 'FICT.UG', title: 'Fictional program' };
    const student = { id: id(1), name: 'Alex Example', given_name: 'Alex', family_name: 'Example', institutional_id: 'FICT.001', primary_program_id: program.id, active: true };
    const term = { id: id(3), code: 'FICT.FALL', starts_on: '2026-08-01', ends_on: '2026-12-20' };
    const period = { id: id(7), code: 'FICT.SPRING', starts_on: '2027-01-05', ends_on: '2027-05-20' };
    const summer = { id: id(15), code: 'FICT.SUMMER', starts_on: '2027-06-01', ends_on: '2027-08-20' };
    const plan = { terms: 'Fictional plan: complete the agreed coursework. <script>plain text</script>', finish_on: '2027-08-20', finish_kind: 'standards' };
    const story = { why_failed: 'FICTIONAL.PRIVATE.STATEMENT: earlier circumstances affected my work.', what_changed: 'FICTIONAL.PRIVATE.CHANGE: my study arrangements have changed.' };
    const s = { calls: [], errors: [], denied: false, stale: false, phase, version: phase === 'initial' ? 1 : phase === 'pending' ? 2 : phase === 'offered' ? 3 : 4,
        plan: phase === 'active' ? { ...plan, id: id(20), accepted_version: 4, status: 'active' } : null, story };
    function summary() {
        const a = s.phase === 'initial' ? null : { id: id(20), status: ({ pending: 'pending', offered: 'offered', active: 'approved', continued: 'approved', denied: 'denied', withdrawn: 'withdrawn' })[s.phase], purpose: 'reconsideration', submitted_on: '2026-12-21', ...s.story };
        if (s.phase === 'offered') a.offer = { plan: s.offerPlan || plan, message: 'Fictional reviewed academic plan.' };
        return { outcome: ({ initial: 'ineligible', pending: 'ineligible', offered: 'plan_pending', active: 'probation', continued: 'plan', denied: 'ineligible', withdrawn: 'ineligible' })[s.phase],
            program, assessment_period: s.phase === 'continued' ? period : term, period: s.phase === 'continued' ? summer : period, decided_on: s.phase === 'continued' ? '2027-05-21' : '2026-12-21',
            instructions: 'Fictional student notice: contact the aid office for recovery and appeal guidance.', notice_id: s.notice || id(9), source_current: true, notice_pending: true, acknowledged: false, period_elapsed: false,
            appeal_options: { enabled: true, allow_plans: true, deadline_days: null }, ...(a ? { appeal: a } : {}), ...(s.plan ? { plan: s.plan } : {}) };
    }
    function record() {
        const summaryValue = summary();
        return { id: id(6), version: s.version, student_id: student.id, summary: summaryValue,
            history: Array.from({ length: s.version }, (_, i) => ({ version: i + 1,
                ...(staff ? { definition: { kind: 'decision', student_id: student.id, outcome: summaryValue.outcome, period } } : {}),
                kind: 'decision', outcome: summaryValue.outcome,
                occurred_on: '2026-12-21', recorded_at: '2026-12-21', period, instructions: summaryValue.instructions })), ...(staff ? { can_review_appeals: !s.withdrawDuty, can_record_outcomes: !s.withdrawOutcomeDuty, today: s.phase === 'active' ? '2027-05-21' : '2026-12-21',
            state: { decision: { student_id: student.id, pursuit_id: id(5), assessment: { id: id(4), definition: { term } }, period }, deliveries: [], appeal: summaryValue.appeal, plan: s.plan } } : {}) };
    }
    page.on('pageerror', e => s.errors.push(e.message));
    await page.route(/\/(sis|portal\/api)\//, async route => {
        const req = route.request(), u = new URL(req.url()), path = u.pathname;
        const d = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json') || '{}') : {};
        s.calls.push({ path, data: d, csrf: req.headers()['x-csrf-token'] });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        if (path === '/sis/ui/data/students/') result.items = [student];
        if (path === `/sis/students/${student.id}/record/`) result = { ...student, person_id: id(10), primary_program: program, entry_term: term };
        if (['/portal/api/me/', '/portal/api/student-links/'].includes(path)) result = { person: { id: id(10), given_name: 'Alex', family_name: 'Example', institutional_id: 'FICT.001' }, contact: {}, students: [student], applications: [], restrictions: [], accounts: [], transcript_requests: [], news: [] };
        if (path === `/portal/api/students/${student.id}/degree-programs/`) {
            result = { student_id: student.id, after: null, items: [], next_after: null };
        }
        if (path.includes('/sap-assessments/')) {
            if (path.endsWith('/choices/')) result.items = [term, period, summer];
            else result.items = staff ? [{ id: id(12), version: s.assessmentVersion ?? 1, definition: { kind: 'student', student_id: student.id, voided: false, term: period, program, name: 'Fictional current assessment', pursuit_id: id(5),
                policy: { definition: { outcomes: {} } }, measures: {}, result: {} } }] : [];
            Object.assign(result, { student_id: student.id, after: u.searchParams.get('after') });
        }
        if (path.includes('/sap-outcomes/')) {
            if (s.denied) return route.fulfill({ status: 403, json: { error: 'Fictional access loss.' } });
            if (path.endsWith('/review/')) {
                let action = { ...d, occurred_on: d.occurred_on ?? '2026-12-21' };
                if (d.kind === 'appeal_decided') action.plan = d.recovery === 'academic_plan' ? { terms: d.plan_terms, finish_on: d.finish_on, finish_kind: d.finish_kind } : null;
                if (d.kind === 'plan_reviewed') action.decision = {
                    period: d.complete ? period : summer, periods_reviewed: d.periods_reviewed,
                    assessment: { id: d.assessment_id, version: s.assessmentVersion ?? 1, definition: { term: period } },
                };
                s.action = action; result = { proposal: { id: id(6), version: d.version, definition: action }, operation_id: id(22), review_token: 'fictional-appeal-proof' };
            } else if (path.endsWith('/confirm/')) {
                if (s.stale) { s.stale = false; return route.fulfill({ status: 409, json: { error: 'Fictional stale review.' } }); }
                if (s.confirmed?.input === JSON.stringify(d)) return route.fulfill({ json: s.confirmed.result });
                ++s.version;
                if (d.kind === 'appeal_submitted') { s.phase = 'pending'; s.story = { why_failed: d.why_failed, what_changed: d.what_changed }; }
                if (d.kind === 'appeal_decided') { s.phase = d.approved ? 'offered' : 'denied'; s.offerPlan = s.action.plan; }
                if (d.kind === 'appeal_withdrawn') s.phase = 'withdrawn';
                if (d.kind === 'plan_agreed') { s.phase = d.accept ? 'active' : 'denied'; if (d.accept) s.plan = { ...(s.offerPlan || plan), id: id(20), accepted_version: s.version, status: 'active' }; }
                if (d.kind === 'plan_reviewed') s.phase = 'continued';
                result = { id: id(6), version: s.version, operation_id: d.operation_id };
                s.confirmed = { input: JSON.stringify(d), result };
                if (s.wrongOperation) result = { ...result, operation_id: id(99) };
            } else if (path.endsWith('/receipt/')) {
                if (s.confirmed?.input !== JSON.stringify(d)) return route.fulfill({ status: 409, json: {} });
                result = s.confirmed.result;
            } else if (path.endsWith(`/${id(6)}/`)) {
                if (s.currentFault) return route.fulfill({ status: s.currentFault, json: { error: 'Fictional status unavailable.' } });
                result = record();
            }
            else result = { items: [record()], next_after: null, today: '2026-12-21',
                student_id: student.id, after: u.searchParams.get('after') };
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    if (staff) {
        await page.goto('/admin/workspace/students/'); await page.getByRole('searchbox', { name: 'Search this workspace' }).fill('Alex');
        await page.getByRole('button', { name: 'Search', exact: true }).click(); await page.locator('.record-link').first().click(); await recordAction(page, 'Satisfactory academic progress');
    } else { await page.goto('/portal/student/progress/'); await page.getByRole('button', { name: 'Satisfactory academic progress', exact: true }).click(); }
    await page.getByRole('button', { name: 'SAP decisions and notices', exact: true }).click();
    await page.getByRole('button', { name: 'View outcome and notice', exact: true }).click(); return s;
}
async function accept(page) { await page.getByRole('button', { name: 'Review this action', exact: true }).click(); await page.getByRole('button', { name: 'Confirm this action', exact: true }).click(); }
test('owner submits actual explanations and can withdraw a pending appeal', async ({ page }) => {
    const s = await fixture(page); await page.getByRole('button', { name: 'Submit SAP appeal', exact: true }).click();
    await page.getByLabel('Why progress requirements were not met', { exact: true }).fill('Fictional earlier difficulty.');
    await page.getByLabel('What has changed and how progress can improve', { exact: true }).fill('Fictional changed study arrangement.'); await accept(page);
    await expect(page.getByText('Pending review', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Withdraw pending appeal', exact: true }).click(); await accept(page);
    await expect(page.getByText('Withdrawn', { exact: true })).toBeVisible();
    expect(s.calls.filter(c => c.path.endsWith('/confirm/')).every(c => c.csrf)).toBe(true); expect(s.errors).toEqual([]);
});

test('an appeal confirmation with a different operation recovers from the original receipt without a second submission', async ({ page }) => {
    const s = await fixture(page);
    await page.getByRole('button', { name: 'Submit SAP appeal', exact: true }).click();
    await page.getByLabel('Why progress requirements were not met', { exact: true }).fill('Fictional earlier difficulty.');
    await page.getByLabel('What has changed and how progress can improve', { exact: true }).fill('Fictional updated study arrangement.');
    s.wrongOperation = true;
    await accept(page);
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true });
    await expect(retry).toBeEnabled();
    await expect(page.getByText('Pending review', { exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Check saved SAP action', exact: true }).press('Enter');
    await expect(page.getByText('Pending review', { exact: true })).toBeVisible();
    const commands = s.calls.filter(call => call.path.endsWith('/confirm/')).map(call => call.data);
    expect(commands).toHaveLength(1);
    expect(s.calls.find(call => call.path.endsWith('/receipt/')).data).toEqual(commands[0]);
    expect(s.errors).toEqual([]);
});
test('staff publishes an explicit feasible plan offer and owner consent remains pending', async ({ page }) => {
    const s = await fixture(page, 'pending', true); await page.getByRole('button', { name: 'Review student appeal', exact: true }).click();
    await page.getByLabel('Approve this appeal', { exact: true }).check();
    await page.getByLabel('Approved recovery path', { exact: true }).selectOption('academic_plan');
    await page.getByLabel('I verified that the documented recovery', { exact: false }).check();
    await page.getByLabel('Agreed plan requirements', { exact: true }).fill('Fictional plan requirements.');
    await page.getByLabel('Plan completion date', { exact: true }).fill('2027-08-20');
    await page.getByLabel('Approved review evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.REVIEW');
    await page.getByLabel('Student-facing decision and next steps', { exact: true }).fill('Fictional reviewed plan notice.');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional feasible recovery review.'); await accept(page);
    await expect(page.getByRole('heading', { name: 'Academic plan awaiting student agreement', exact: true }).first()).toBeVisible();
    await expect(page.getByText('Awaiting student agreement', { exact: true })).toBeVisible(); expect(s.plan).toBeNull(); expect(s.errors).toEqual([]);
});
test('owner reviews finite terms and explicitly agrees on an accessible narrow screen', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 850 }); const s = await fixture(page, 'offered');
    await page.getByRole('button', { name: 'Agree to academic plan', exact: true }).click();
    await expect(page.getByText('Plan completion date: 2027-08-20', { exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#campus-dialog').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    if (process.env.ETSIS_APPEAL_SCREENSHOT) await page.screenshot({ path: process.env.ETSIS_APPEAL_SCREENSHOT });
    await accept(page); await expect(page.getByRole('heading', { name: 'One-period financial aid probation', exact: true }).first()).toBeVisible();
    expect(s.calls.filter(c => c.data.kind === 'plan_agreed' && c.path.endsWith('/confirm/'))).toHaveLength(1);
    expect(await page.locator('script').filter({ hasText: 'plain text' }).count()).toBe(0); expect(s.errors).toEqual([]);
});
test('staff reviews actual plan progress before covering another period', async ({ page }) => {
    const s = await fixture(page, 'active', true); await page.getByRole('button', { name: 'Review academic plan progress', exact: true }).click();
    await page.getByLabel('Completed-period SAP assessment', { exact: true }).selectOption(id(12));
    await page.getByLabel('Following enrolled payment period', { exact: true }).selectOption(id(15));
    await page.getByLabel('The student met the agreed plan requirements', { exact: false }).check();
    await page.getByLabel('I reviewed all applicable periods', { exact: false }).check();
    await page.getByLabel('Approved review evidence reference', { exact: true }).fill('FICTIONAL.PROGRESS');
    await page.getByLabel('Student-facing decision and next steps', { exact: true }).fill('Fictional reviewed progress notice.');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional verified academic plan progress.'); await accept(page);
    await expect(page.getByRole('heading', { name: 'Continuing under an agreed academic plan', exact: true }).first()).toBeVisible();
    const post = s.calls.find(c => c.path.endsWith('/confirm/') && c.data.kind === 'plan_reviewed'); expect(post.data.conditions_met).toBe(true); expect(post.data.plan_version).toBe(4); expect(s.errors).toEqual([]);
});
test('changed and stale appeals keep the draft while access loss clears private statements', async ({ page }) => {
    const s = await fixture(page); await page.getByRole('button', { name: 'Submit SAP appeal', exact: true }).click();
    await page.getByLabel('Why progress requirements were not met', { exact: true }).fill('Fictional explanation.');
    const changed = page.getByLabel('What has changed and how progress can improve', { exact: true }); await changed.fill('Fictional change.');
    await page.getByRole('button', { name: 'Review this action', exact: true }).click(); await changed.fill('Fictional revised change.');
    await expect(page.getByRole('button', { name: 'Confirm this action', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review this action', exact: true }).click(); s.stale = true;
    await page.getByRole('button', { name: 'Confirm this action', exact: true }).click(); await expect(changed).toHaveValue('Fictional revised change.');
    await expect(page.getByRole('button', { name: 'Review this action', exact: true })).toBeDisabled();
    s.currentFault = 503;
    const refresh = page.getByRole('button', { name: 'Refresh SAP appeal details', exact: true });
    await refresh.click();
    await expect(page.locator('#campus-dialog-body').getByRole('alert')
        .filter({ hasText: /^Current appeal information could not be verified\.$/ })).toBeFocused();
    await expect(page.getByRole('button', { name: 'Review this action', exact: true })).toBeDisabled();
    await expect(changed).toHaveValue('Fictional revised change.');
    s.currentFault = null;
    await refresh.click();
    await expect(page.getByRole('button', { name: 'Review this action', exact: true })).toBeEnabled();
    await expect(changed).toHaveValue('Fictional revised change.');
    s.denied = true; await refresh.click();
    await expect(changed).toHaveCount(0);
    await expect(page.locator('#campus-dialog-body').getByRole('alert')).toHaveText('This appeal is no longer available to your account.');
    expect(s.errors).toEqual([]);
});

test('refresh after a refused plan consent returns the new offer without carrying over consent', async ({ page }) => {
    const s = await fixture(page, 'offered');
    const button = name => page.getByRole('dialog').getByRole('button', { name, exact: true });
    await button('Agree to academic plan').click();
    await button('Review this action').click();
    s.notice = id(44);
    s.version++;
    s.offerPlan = { terms: 'Fictional replacement plan terms.', finish_on: '2027-09-01', finish_kind: 'standards' };
    s.stale = true;
    await button('Confirm this action').click();
    await expect(button('Confirm this action')).toBeDisabled();
    await button('Refresh SAP appeal details').click();
    await expect(page.getByRole('dialog')).toContainText('Fictional replacement plan terms.');
    await expect(button('Agree to academic plan')).toBeVisible();
    await expect(button('Confirm this action')).toHaveCount(0);
    expect(s.plan).toBeNull();
    expect(s.calls.filter(c => c.path.endsWith('/confirm/'))).toHaveLength(1);
    expect(s.errors).toEqual([]);
});

test('a refused staff appeal approval keeps the draft but loss of appeal-review duty clears private evidence', async ({ page }) => {
    const s = await fixture(page, 'pending', true);
    const drawer = page.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    await button('Review student appeal').click();
    const message = drawer.getByLabel('Student-facing decision and next steps', { exact: true });
    await message.fill('Fictional draft denial.');
    await drawer.getByLabel('Approved review evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.REVIEW');
    await drawer.getByLabel('Private staff reason', { exact: true }).fill('Fictional private reviewed circumstances.');
    await button('Review this action').click();
    s.stale = true;
    await button('Confirm this action').click();
    await expect(button('Review this action')).toBeDisabled();
    await expect(message).toHaveValue('Fictional draft denial.');
    s.withdrawDuty = true;
    await button('Refresh SAP appeal details').click();
    await expect(drawer.getByRole('alert')).toHaveText('This appeal is no longer available to your account.');
    await expect(message).toHaveCount(0);
    await expect(drawer).not.toContainText('FICTIONAL.PRIVATE');
    expect(s.phase).toBe('pending');
    expect(s.errors).toEqual([]);
});

test('a changed plan assessment requires explicit reselection before the draft can be confirmed', async ({ page }) => {
    const s = await fixture(page, 'active', true);
    const drawer = page.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    await button('Review academic plan progress').click();
    const choice = drawer.getByLabel('Completed-period SAP assessment', { exact: true });
    await choice.selectOption(id(12));
    await drawer.getByLabel('Following enrolled payment period', { exact: true }).selectOption(id(15));
    await drawer.getByLabel('The student met the agreed plan requirements', { exact: false }).check();
    await drawer.getByLabel('I reviewed all applicable periods', { exact: false }).check();
    await drawer.getByLabel('Approved review evidence reference', { exact: true }).fill('FICTIONAL.PROGRESS');
    await drawer.getByLabel('Student-facing decision and next steps', { exact: true }).fill('Fictional progress draft.');
    const reason = drawer.getByLabel('Private staff reason', { exact: true });
    await reason.fill('Fictional draft evidence.');
    s.assessmentVersion = 2;
    await button('Review this action').click();
    await expect(page.getByText('The selected assessment changed.', { exact: false })).toBeVisible();
    await expect(button('Confirm this action')).toHaveCount(0);
    await button('Refresh SAP appeal details').click();
    await expect(choice).toHaveValue('');
    await expect(reason).toHaveValue('Fictional draft evidence.');
    await choice.selectOption(id(12));
    await button('Review this action').click();
    await expect(button('Confirm this action')).toBeEnabled();
    s.stale = true;
    await button('Confirm this action').click();
    await expect(button('Review this action')).toBeDisabled();
    s.withdrawOutcomeDuty = true;
    await button('Refresh SAP appeal details').click();
    await expect(drawer.getByRole('alert')).toHaveText('This appeal is no longer available to your account.');
    await expect(reason).toHaveCount(0);
    expect(s.plan.status).toBe('active');
    expect(s.errors).toEqual([]);
});
