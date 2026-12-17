const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
async function fixture(page, awardYear = 2026) {
    const source = { year: awardYear, number: 1, given_name: 'Fictional', family_name: 'Applicant', birth_date: '2005-03-19',
        processed_on: '2026-08-09', sai: -1500, c_flag: true, verification: 'V5', rejects: ['13'],
        status: 'Processed with Action Required', source_reference: 'FICTIONAL <script>plain text</script>' };
    if (awardYear === 2027) source.processed_at = '2026-08-09T14:34:56-05:00';
    const state = { calls: [], errors: [], denied: false, matched: false, version: 1, disposition: 'pending', source,
        receipts: new Map(), loseConfirmation: false,
        exclusions: [], currentExclusion: null, requests: [], results: [], reports: [], issues: [], clearances: [], currentClearance: null };
    const summary = () => ({ ready: Boolean(state.results.at(-1)?.financial_complete && state.reports.length),
        exclusions: state.exclusions, current_exclusion: state.currentExclusion,
        requests: state.requests, results: state.results, reports: state.reports, current_result: state.results.at(-1) || null,
        reporting: { first_requested_on: state.requests.some(q => q.identity_requested) ? '2026-08-01' : null,
            due_on: state.requests.some(q => q.identity_requested) && !state.reports.length ? '2026-09-30' : null,
            pending: state.requests.some(q => q.identity_requested) && !state.reports.length,
            latest_identity: state.results.at(-1) || null, latest_report: state.reports.at(-1) || null } });
    const resolutionSummary = () => {
        const blockers = [];
        if (!state.matched) blockers.push('unmatched');
        if (source.rejects.length) blockers.push('rejects');
        if (source.status !== 'Processed') blockers.push('status');
        if (source.verification && !summary().ready) blockers.push('verification');
        if (source.c_flag && !state.currentClearance) blockers.push('c_flag_review');
        if (state.issues.some(i => i.status === 'open')) blockers.push('conflicts');
        if (state.issues.some(i => i.status !== 'voided') && !state.currentClearance) blockers.push('clearance_required');
        return { intake_ready: !blockers.length, blockers, issues: state.issues,
            clearances: state.clearances, current_clearance: state.currentClearance };
    };
    page.on('pageerror', error => state.errors.push(error.message));
    await page.route(/\/sis\//, async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json') || '{}') : {};
        state.calls.push({ path, data, csrf: req.headers()['x-csrf-token'] });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        if (path.startsWith('/sis/isir/') && state.denied) return route.fulfill({ status: 403, json: { error: 'Fictional access changed.' } });
        if (path === `/sis/isir/${id(1)}/decision/receipt/`) {
            const receipt = state.receipts.get(data.operation_id);
            return route.fulfill({ json: { receipt: receipt ? { ...receipt, current_version: state.version } : null } });
        }
        const person = { person_id: id(2), identity_version: 0, identity_verified: true,
            institutional_id: 'FICT.001', given_name: 'Fictional', family_name: 'Applicant' };
        if (path === `/sis/isir/people/${id(2)}/conflicts/`) return route.fulfill({ json: {
            person, after: new URL(req.url()).searchParams.get('after'),
            applications: [{ id: id(1), year: awardYear, number: 1, currently_matched: state.matched }],
            issues: state.issues.map(issue => ({ application_id: id(1), issue })), next_after: null, today: '2026-08-10'
        } });
        if (path.includes('/resolution/')) {
            const generated = { ...data, person_id: id(2), year: awardYear };
            if (data.action === 'conflict_opened') Object.assign(generated, { issue_id: id(20), status: 'open', opened_on: data.acted_on,
                ...(data.affected_years ? { years: Object.fromEntries(data.affected_years.map(year => [year,
                    { status: 'open', acted_on: data.acted_on, reference: data.reference }])) } : {}) });
            if (data.action === 'source_clearance') generated.clearance_id = id(21);
            if (path.endsWith('/confirm/')) {
                ++state.version; state.currentClearance = null; state.disposition = 'pending';
                if (data.action === 'conflict_opened') state.issues.push(generated);
                if (data.action === 'conflict_decided') {
                    const issue = state.issues.find(i => i.issue_id === data.issue_id);
                    if (issue.years && data.decision !== 'voided') {
                        issue.years[data.review_year] = { status: data.decision === 'reopened' ? 'open' : data.decision,
                            acted_on: data.acted_on, reference: data.reference };
                        issue.status = Object.values(issue.years).some(year => year.status === 'open') ? 'open' : 'resolved';
                    } else issue.status = data.decision === 'reopened' ? 'open' : data.decision;
                    Object.assign(issue, { acted_on: data.acted_on, decision_reference: data.reference });
                }
                if (data.action === 'conflict_year_added') {
                    const issue = state.issues.find(i => i.issue_id === data.issue_id);
                    issue.years[data.review_year] = { status: 'open', acted_on: data.acted_on, reference: data.reference };
                    issue.status = 'open';
                }
                if (data.action === 'source_clearance') { state.clearances.push(generated); state.currentClearance = generated; }
                return route.fulfill({ json: { id: id(1), version: state.version } });
            }
            if (path.endsWith('/review/')) return route.fulfill({ json: { proposal: { action: data.action, data: generated, reason: data.reason },
                resolution_summary: resolutionSummary(), operation_id: id(22), review_token: 'fictional-source-proof' } });
            return route.fulfill({ json: { id: id(1), version: state.version, state: { latest: 1, person: state.matched ? person : null,
                transactions: { 1: source } }, resolution_summary: resolutionSummary(), today: '2026-08-10' } });
        }
        if (path.includes('/verification/')) {
            const catalog = {
                unsubsidized_only: { scope: 'financial', facts: ['only_unsubsidized_eligible'] },
                verified_elsewhere: { scope: 'all', facts: ['transferred_after_verification', 'same_award_year', 'same_fafsa_information', 'school_letter_held'] },
                spouse_abroad: { scope: 'spouse', facts: ['independent_student', 'no_reason_inaccurate', 'spouse_abroad_uncontactable'] }
            };
            const action = data.action;
            const generated = action === 'verification_excluded' ? { ...data, exclusion_id: id(31), person_id: id(2),
                group: 'V5', scope: catalog[data.ground].scope, voided: false }
                : action === 'verification_request' ? { ...data, request_id: data.request_id || id(10), person_id: id(2), group: 'V5', voided: false }
                : action === 'verification_result' ? { ...data, result_id: id(11), person_id: id(2), group: 'V5' }
                : { ...data, person_id: id(2), code: 1, due_on: '2026-09-30' };
            if (path.endsWith('/confirm/')) {
                ++state.version;
                if (action === 'verification_excluded') { state.exclusions.push(generated); state.currentExclusion = generated; }
                if (action === 'exclusion_voided') {
                    const item = state.exclusions.find(e => e.exclusion_id === data.exclusion_id);
                    item.voided = true; item.voided_on = data.acted_on; item.void_reference = data.reference; state.currentExclusion = null;
                }
                if (action === 'verification_request') state.requests.push(generated);
                if (action === 'verification_result') state.results.push(generated);
                if (action === 'verification_report') state.reports.push(generated);
                return route.fulfill({ json: { id: id(1), version: state.version } });
            }
            if (path.endsWith('/review/')) return route.fulfill({ json: { proposal: { action, data: generated, reason: data.reason },
                summary: summary(), operation_id: id(12), review_token: 'fictional-verification-proof' } });
            return route.fulfill({ json: { id: id(1), version: state.version, state: { latest: 1, person: state.matched ? person : null,
                transactions: { 1: source } }, exclusion_catalog: catalog, summary: summary(), today: '2026-08-10' } });
        }
        if (path === '/sis/isir/') {
            result.after = new URL(req.url()).searchParams.get('after');
            result.items = [{ id: id(1), year: awardYear, latest: 1, given_name: 'Fictional',
                family_name: 'Applicant', disposition: state.disposition, matched: state.matched }];
        }
        if (path === `/sis/isir/${id(1)}/`) result = { id: id(1), version: state.version, verification_summary: summary(),
            resolution_summary: resolutionSummary(),
            state: { latest: 1, person: state.matched ? person : null, transactions: { 1: source }, disposition: state.disposition },
            history: [{ version: 1, action: 'received', actor_id: id(3), data: source, recorded_at: '2026-08-10T10:00:00Z', reason: 'Fictional received source.' }] };
        if (path.endsWith('/review/')) result = { operation_id: id(3 + state.version), review_token: 'fictional-isir-proof',
            proposal: { action: data.action, reason: data.reason, data: data.action === 'matched' ? person : { disposition: data.choice } } };
        if (path.endsWith('/confirm/')) {
            if (!state.receipts.has(data.operation_id)) {
                state.matched = data.action !== 'unmatched';
                ++state.version;
                if (data.action === 'reviewed') state.disposition = data.choice;
                state.receipts.set(data.operation_id, { application_id: id(1), operation_id: data.operation_id,
                    action: data.action, version: state.version, recorded_at: '2026-08-10T10:05:00Z' });
            }
            if (state.loseConfirmation) { state.loseConfirmation = false; return route.abort('failed'); }
            result = { id: id(1), version: state.receipts.get(data.operation_id).version };
        }
        await route.fulfill({ json: result });
    });
    await page.goto('/admin/workspace/accounts/');
    await page.getByRole('button', { name: 'ISIR intake and review', exact: true }).click();
    await page.getByRole('button', { name: 'View ISIR application', exact: true }).click();
    return state;
}
async function match(page) {
    await page.getByRole('button', { name: 'Match an existing person', exact: true }).click();
    await page.getByLabel('Existing institutional ID', { exact: true }).fill('FICT.001');
    await page.getByLabel('I verified at least two independent identifiers for this existing person').check();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional independent identifiers checked.');
    await page.getByRole('button', { name: 'Review ISIR decision', exact: true }).click();
}
test('a lost person-match reply can be verified in place and after opening the application again', async ({ page }) => {
    const state = await fixture(page);
    await match(page);
    state.loseConfirmation = true;
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).press('Enter');
    await expect(page.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    await page.getByRole('button', { name: 'Check saved ISIR decision', exact: true }).press('Enter');
    await expect(page.getByText(/Original ISIR decision verified · Person matched/)).toBeFocused();
    await expect(page.getByRole('button', { name: 'Retry original request', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    const receipt = state.receipts.get(id(4));
    await page.getByText('Find a saved ISIR decision', { exact: true }).press('Enter');
    await page.getByLabel('ISIR decision reference', { exact: true }).fill(receipt.operation_id);
    state.version++;
    await page.getByRole('button', { name: 'Check saved ISIR decision', exact: true }).press('Enter');
    await expect(page.getByText(/Original ISIR decision verified · Person matched/))
        .toContainText('Later history is recorded for this application.');
    expect(state.calls.filter(call => call.path.endsWith('/confirm/'))).toHaveLength(1);
    expect(state.calls.filter(call => call.path.endsWith('/decision/receipt/')).every(call => call.csrf)).toBe(true);
    expect(state.errors).toEqual([]);
});
test('staff reviews exact existing-person match and records follow-up without losing the return path', async ({ page }) => {
    const state = await fixture(page); await match(page);
    await expect(page.getByText('FICT.001 · Fictional Applicant', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).click();
    await page.getByRole('button', { name: 'Record intake review', exact: true }).click();
    await page.getByLabel('Intake disposition', { exact: true }).selectOption('needs_followup');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional verification follow-up assigned.');
    await page.getByRole('button', { name: 'Review ISIR decision', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).click();
    await expect(page.getByRole('paragraph').filter({ hasText: /^Follow-up required$/ })).toBeVisible();
    await page.getByRole('button', { name: 'Back to ISIR queue', exact: true }).click();
    await expect(page.getByRole('button', { name: 'View ISIR application', exact: true })).toBeVisible();
    const posts = state.calls.filter(call => call.path.endsWith('/confirm/'));
    expect(posts).toHaveLength(2); expect(posts.every(call => call.csrf)).toBe(true);
    expect(posts[0].data.verified).toBe(true); expect(posts[1].data.choice).toBe('needs_followup');
    expect(state.errors).toEqual([]);
});
test('editing the institutional person or reason invalidates the reviewed proof', async ({ page }) => {
    const state = await fixture(page); await match(page);
    await expect(page.getByRole('button', { name: 'Confirm ISIR decision', exact: true })).toBeVisible();
    await page.getByLabel('Existing institutional ID', { exact: true }).fill('FICT.002');
    await expect(page.getByRole('button', { name: 'Confirm ISIR decision', exact: true })).toHaveCount(0);
    expect(state.calls.filter(call => call.path.endsWith('/confirm/'))).toHaveLength(0);
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Matched institutional person', exact: true })).toBeVisible();
});
test('access loss clears sensitive record content during confirmation', async ({ page }) => {
    const state = await fixture(page); await match(page); state.denied = true;
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).click();
    await expect(page.getByText('This restricted ISIR record is no longer available to your account.')).toBeVisible();
    await expect(page.getByText('FICT.001 · Fictional Applicant', { exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Existing institutional ID', { exact: true })).toHaveCount(0);
});
test('source text stays inert and narrow-screen matching remains accessible', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    const state = await fixture(page);
    await expect(page.getByText('Institutional batch reference: FICTIONAL <script>plain text</script>', { exact: true }).first()).toBeVisible();
    expect(await page.locator('script').filter({ hasText: 'plain text' }).count()).toBe(0);
    await match(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(state.errors).toEqual([]);
});
test('staff can remove an incorrect person match without inventing a replacement', async ({ page }) => {
    const state = await fixture(page); await match(page);
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).click();
    await page.getByRole('button', { name: 'Remove person matching', exact: true }).click();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional incorrect association removed pending investigation.');
    await page.getByRole('button', { name: 'Review ISIR decision', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Match an existing person', exact: true })).toBeVisible();
    expect(state.calls.filter(call => call.path.endsWith('/confirm/')).at(-1).data.action).toBe('unmatched');
});
test('a future award year and its supplied timestamp remain visible through reviewed matching', async ({ page }) => {
    await fixture(page, 2027);
    await expect(page.getByText('Award year: 2027–28', { exact: true }).first()).toBeVisible();
    await expect(page.getByText('Source processed timestamp: 2026-08-09T14:34:56-05:00', { exact: true }).first()).toBeVisible();
    await match(page);
    const preview = page.getByRole('heading', { name: 'Review ISIR decision', exact: true }).locator('..');
    await expect(preview.getByText('Award year: 2027–28', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Correct person matching', exact: true })).toBeVisible();
    await expect(page.getByText('Award year: 2027–28', { exact: true }).first()).toBeVisible();
});

async function openVerification(page) {
    const state = await fixture(page); await match(page);
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).click();
    await page.getByRole('button', { name: 'Verification follow-up', exact: true }).click();
    return state;
}
async function actualAction(page, dateLabel, date, reference) {
    await page.getByLabel(dateLabel, { exact: true }).fill(date);
    if (reference) await page.getByLabel('Non-sensitive external case or receipt reference', { exact: true }).fill(reference);
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional verified external action.');
    await page.getByLabel('I verified that this records an actual action and its supporting external reference').check();
}
async function acceptVerification(page) {
    await page.getByRole('button', { name: 'Review ISIR decision', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).click();
}
test('verification request, result and reporting receipt retain context and leave other source flags blocked', async ({ page }) => {
    const state = await openVerification(page);
    await page.getByRole('button', { name: 'Record a request already sent', exact: true }).click();
    await actualAction(page, 'Actual request date', '2026-08-01', 'FICTIONAL.REQUEST');
    await page.getByLabel('Identity documentation was requested', { exact: true }).check();
    await acceptVerification(page);
    await expect(page.getByText('Identity reporting due date: 2026-09-30', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Record verification result', exact: true }).click();
    await actualAction(page, 'Actual verification review date', '2026-08-05', 'FICTIONAL.REVIEW');
    await page.getByLabel('Required financial verification items were verified in the approved system').check();
    await page.getByLabel('Identity verification result', { exact: true }).selectOption('1');
    await acceptVerification(page);
    await page.getByRole('button', { name: 'Record FPP reporting receipt', exact: true }).click();
    await actualAction(page, 'Actual FPP submission date', '2026-08-06', 'FICTIONAL.FPP');
    await acceptVerification(page);
    await expect(page.getByText('Recorded verification requirements are complete', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await page.getByRole('button', { name: 'Record intake review', exact: true }).click();
    await expect(page.getByRole('option', { name: 'Intake reviewed', exact: true })).toBeDisabled();
    const posts = state.calls.filter(call => call.path.includes('/verification/') && call.path.endsWith('/confirm/'));
    expect(posts).toHaveLength(3); expect(posts.every(call => call.csrf && call.data.confirmed)).toBe(true);
    expect(posts[1].data.identity_code).toBe(1); expect(posts[1].data.financial_complete).toBe(true);
    expect(state.errors).toEqual([]);
});
test('editing a verification reference invalidates proof and later permission loss clears the form', async ({ page }) => {
    const state = await openVerification(page);
    await page.getByRole('button', { name: 'Record a request already sent', exact: true }).click();
    await actualAction(page, 'Actual request date', '2026-08-01', 'FICTIONAL.REQUEST');
    await page.getByRole('button', { name: 'Review ISIR decision', exact: true }).click();
    await page.getByLabel('Non-sensitive external case or receipt reference', { exact: true }).fill('FICTIONAL.EDITED');
    await expect(page.getByRole('button', { name: 'Confirm ISIR decision', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review ISIR decision', exact: true }).click();
    state.denied = true;
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).click();
    await expect(page.getByText('This restricted ISIR record is no longer available to your account.')).toBeVisible();
    await expect(page.getByLabel('Non-sensitive external case or receipt reference', { exact: true })).toHaveCount(0);
});
test('verification forms reflow at 320px with accessible dates, identity controls and confirmation', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 850 });
    const state = await openVerification(page);
    await page.getByRole('button', { name: 'Record verification result', exact: true }).click();
    await actualAction(page, 'Actual verification review date', '2026-08-05', 'FICTIONAL.REVIEW');
    await page.getByLabel('Identity verification result', { exact: true }).selectOption('5');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(state.errors).toEqual([]);
});

async function openResolution(page) {
    const state = await fixture(page);
    Object.assign(state.source, { verification: '', rejects: [], status: 'Processed' });
    await match(page); await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).click();
    await page.getByRole('button', { name: 'Conflicts and C flags', exact: true }).click();
    return state;
}
test('conflict resolution and current C-flag review permit intake completion; reopening requires follow-up', async ({ page }) => {
    const state = await openResolution(page);
    await page.getByRole('button', { name: 'Open conflicting-information issue', exact: true }).click();
    await actualAction(page, 'Actual action date', '2026-08-10', 'FICTIONAL.OPEN');
    await page.getByLabel('Issue summary without sensitive details', { exact: true }).fill('Fictional eligibility discrepancy');
    await acceptVerification(page);
    await expect(page.getByRole('button', { name: 'Review current source completion', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Resolve issue', exact: true }).click();
    await actualAction(page, 'Actual action date', '2026-08-10', 'FICTIONAL.RESOLVED');
    await acceptVerification(page);
    await page.getByRole('button', { name: 'Review current source completion', exact: true }).click();
    await actualAction(page, 'Actual action date', '2026-08-10', 'FICTIONAL.COMPLETION');
    await page.getByLabel('I reviewed every applicable C-flag comment and documented its required resolution', { exact: true }).check();
    await acceptVerification(page);
    await expect(page.getByText('Current intake checks are complete', { exact: true })).toBeVisible();
    await expect(page.getByText('FPS C flag: Yes', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await page.getByRole('button', { name: 'Record intake review', exact: true }).click();
    await expect(page.getByRole('option', { name: 'Intake reviewed', exact: true })).toBeEnabled();
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await page.getByRole('button', { name: 'Conflicts and C flags', exact: true }).click();
    await page.getByRole('button', { name: 'Reopen issue', exact: true }).click();
    await actualAction(page, 'Actual action date', '2026-08-10', 'FICTIONAL.REOPENED');
    await acceptVerification(page);
    await expect(page.getByText('Issue remains open', { exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Review current source completion', exact: true })).toBeDisabled();
    const posts = state.calls.filter(c => c.path.includes('/resolution/') && c.path.endsWith('/confirm/'));
    expect(posts).toHaveLength(4); expect(posts.every(c => c.csrf && c.data.confirmed)).toBe(true);
    expect(state.errors).toEqual([]);
});
test('source blockers remain explicit and a changed reference invalidates confirmation before permission loss clears the form', async ({ page }) => {
    const state = await openResolution(page);
    await page.getByRole('button', { name: 'Open conflicting-information issue', exact: true }).click();
    await actualAction(page, 'Actual action date', '2026-08-10', 'FICTIONAL.REFERENCE');
    await page.getByLabel('Issue summary without sensitive details', { exact: true }).fill('Fictional discrepancy');
    await page.getByRole('button', { name: 'Review ISIR decision', exact: true }).click();
    await page.getByLabel('Non-sensitive external case or receipt reference', { exact: true }).fill('FICTIONAL.EDITED');
    await expect(page.getByRole('button', { name: 'Confirm ISIR decision', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review ISIR decision', exact: true }).click(); state.denied = true;
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).click();
    await expect(page.getByText('This restricted ISIR record is no longer available to your account.')).toBeVisible();
    await expect(page.getByLabel('Issue summary without sensitive details', { exact: true })).toHaveCount(0);
});
test('conflict form stays inert, keyboard accessible and within the viewport at 320px', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 850 });
    const state = await openResolution(page);
    await page.getByRole('button', { name: 'Open conflicting-information issue', exact: true }).click();
    await actualAction(page, 'Actual action date', '2026-08-10', 'FICTIONAL.A11Y');
    await page.getByLabel('Issue summary without sensitive details', { exact: true }).fill('Fictional <script>plain text</script>');
    await page.getByRole('button', { name: 'Review ISIR decision', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm ISIR decision', exact: true })).toBeFocused();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('script').filter({ hasText: 'plain text' }).count()).toBe(0);
    if (process.env.ETSIS_CASE_SCREENSHOT) await page.screenshot({ path: process.env.ETSIS_CASE_SCREENSHOT });
    expect(state.errors).toEqual([]);
});

async function exclusionProposal(page, ground = 'verified_elsewhere') {
    await page.getByRole('button', { name: 'Record a verification exclusion', exact: true }).click();
    await page.getByLabel('Exclusion basis', { exact: true }).selectOption(ground);
    const form = page.locator('#drawer-body form');
    for (const control of await form.locator('input[type=checkbox]').all()) await control.check();
    if (ground === 'verified_elsewhere') await page.getByLabel('Valid ISIR transaction number in the previous school letter', { exact: true }).fill('3');
    await actualAction(page, 'Actual action date', '2026-08-10', 'FICTIONAL.EXCLUSION');
}
test('exclusion review retains school-letter conditions and supports a reasoned void with contextual return', async ({ page }) => {
    const state = await openVerification(page);
    await exclusionProposal(page);
    await acceptVerification(page);
    await expect(page.getByText('Current source exclusion: Verified at the previous school', { exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Record a verification exclusion', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Void or replace exclusion', exact: true }).click();
    await actualAction(page, 'Actual action date', '2026-08-10', 'FICTIONAL.CORRECTION');
    await acceptVerification(page);
    await expect(page.getByRole('button', { name: 'Record a verification exclusion', exact: true })).toBeVisible();
    await expect(page.getByText('FICTIONAL.CORRECTION', { exact: true })).toBeVisible();
    const posts = state.calls.filter(c => c.path.endsWith('/verification/confirm/'));
    expect(posts.map(c => c.data.action)).toEqual(['verification_excluded', 'exclusion_voided']);
    expect(posts[0].data.external_transaction).toBe(3);
    expect(posts[0].data.facts).toHaveLength(4);
    expect(posts.every(c => c.csrf && c.data.confirmed)).toBe(true);
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Verification follow-up', exact: true })).toBeVisible();
    expect(state.errors).toEqual([]);
});
test('exclusion conditions reset on basis changes and edited or denied confirmation cannot be reused', async ({ page }) => {
    const state = await openVerification(page);
    await exclusionProposal(page);
    await page.getByRole('button', { name: 'Review ISIR decision', exact: true }).click();
    await page.getByLabel('Exclusion basis', { exact: true }).selectOption('unsubsidized_only');
    await expect(page.getByRole('button', { name: 'Confirm ISIR decision', exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Valid ISIR transaction number in the previous school letter', { exact: true })).toHaveCount(0);
    await expect(page.getByLabel('The student is eligible only for unsubsidized student assistance', { exact: true })).not.toBeChecked();
    await page.getByLabel('The student is eligible only for unsubsidized student assistance', { exact: true }).check();
    await expect(page.getByText('Financial verification only; V4/V5 identity verification remains required.', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Review ISIR decision', exact: true }).click();
    state.denied = true;
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).click();
    await expect(page.getByText('This restricted ISIR record is no longer available to your account.')).toBeVisible();
    await expect(page.getByLabel('Exclusion basis', { exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});
test('partial-exclusion controls preserve remaining work and reflow with keyboard focus at 320px', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 850 });
    const state = await openVerification(page);
    await exclusionProposal(page, 'spouse_abroad');
    await page.getByRole('button', { name: 'Review ISIR decision', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm ISIR decision', exact: true })).toBeFocused();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    if (process.env.ETSIS_EXCLUSION_SCREENSHOT) await page.screenshot({ path: process.env.ETSIS_EXCLUSION_SCREENSHOT });
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Record verification result', exact: true }).click();
    await expect(page.getByLabel('All required financial items outside the recorded exclusion were verified in the approved system', { exact: true })).toBeVisible();
    expect(state.errors).toEqual([]);
});

async function openYearCase(page) {
    const state = await openResolution(page);
    await page.getByRole('button', { name: 'Open conflicting-information issue', exact: true }).click();
    await actualAction(page, 'Actual action date', '2026-08-10', 'FICTIONAL.YEARS');
    await page.getByLabel('Issue summary without sensitive details', { exact: true }).fill('Fictional multi-year case');
    return state;
}
const yearPanel = (page, year) => page.getByRole('heading', { name: year, exact: true }).locator('..');
test('each affected year has its own findings; additional years and reopening preserve the full case', async ({ page }) => {
    const state = await openYearCase(page);
    await page.getByRole('button', { name: 'Add another award year', exact: true }).click();
    await page.getByLabel('Award-year start', { exact: true }).last().fill('2025');
    await acceptVerification(page);
    await yearPanel(page, '2025–26').getByRole('button', { name: 'Resolve issue', exact: true }).click();
    await actualAction(page, 'Actual action date', '2026-08-10', 'FICTIONAL.YEAR.2025');
    await acceptVerification(page);
    await expect(yearPanel(page, '2026–27').getByRole('button', { name: 'Resolve issue', exact: true })).toBeVisible();
    await yearPanel(page, '2026–27').getByRole('button', { name: 'Record no effect for this year', exact: true }).click();
    await actualAction(page, 'Actual action date', '2026-08-10', 'FICTIONAL.YEAR.2026');
    await acceptVerification(page);
    await expect(yearPanel(page, '2026–27').getByText('Reviewed; no effect for this year', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Add affected award year', exact: true }).click();
    await page.getByLabel('Award-year start', { exact: true }).fill('2024');
    await actualAction(page, 'Actual action date', '2026-08-10', 'FICTIONAL.YEAR.ADDED');
    await acceptVerification(page);
    await expect(yearPanel(page, '2024–25').getByRole('button', { name: 'Resolve issue', exact: true })).toBeVisible();
    await yearPanel(page, '2025–26').getByRole('button', { name: 'Reopen issue', exact: true }).click();
    await actualAction(page, 'Actual action date', '2026-08-10', 'FICTIONAL.YEAR.REOPENED');
    await acceptVerification(page);
    expect(state.issues[0].years[2025].status).toBe('open');
    const writes = state.calls.filter(c => c.path.endsWith('/resolution/confirm/'));
    expect(writes[0].data.affected_years).toEqual([2026, 2025]);
    expect(writes.map(c => c.data.review_year)).toEqual([undefined, 2025, 2026, 2024, 2025]);
    expect(writes.every(c => c.csrf && c.data.confirmed)).toBe(true);
    expect(state.errors).toEqual([]);
});
test('person coordination retains unmatched cases and provides contextual source and record returns', async ({ page }) => {
    const state = await openYearCase(page); await acceptVerification(page);
    state.matched = false;
    await page.getByRole('button', { name: 'Financial-aid conflicts across years', exact: true }).click();
    await expect(page.getByText('Earlier person association retained; the current match has changed', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Review issue and source record', exact: true }).first().click();
    await expect(page.getByRole('button', { name: 'Back to person conflicts', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Verification follow-up', exact: true }).click();
    await page.getByRole('button', { name: 'Back to conflicts and C flags', exact: true }).click();
    await page.getByRole('button', { name: 'Back to person conflicts', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Person conflicts and affected years', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Conflicts and C flags', exact: true })).toBeVisible();
    expect(state.errors).toEqual([]);
});
test('the private intake refuses another application, person or empty queue page', async ({ page }) => {
    const state = await openResolution(page);
    const denied = page.getByText('This restricted ISIR record is no longer available to your account.', { exact: true });
    await page.route(`**/sis/isir/people/${id(2)}/conflicts/`, route => route.fulfill({ json: {
        person: { person_id: id(3), institutional_id: 'Foreign reference' }, after: null,
        issues: [], applications: [], next_after: null,
    } }));
    await page.getByRole('button', { name: 'Financial-aid conflicts across years', exact: true }).click();
    await expect(denied).toBeFocused();
    await expect(page.getByText('Foreign reference')).toHaveCount(0);
    await page.goto('/admin/workspace/accounts/');
    await page.getByRole('button', { name: 'ISIR intake and review', exact: true }).click();
    await page.route(`**/sis/isir/${id(1)}/`, route => route.fulfill({ json: {
        id: id(3), state: { latest: 1, transactions: { 1: { given_name: 'Foreign source', family_name: 'Example' } } },
    } }));
    await page.getByRole('button', { name: 'View ISIR application', exact: true }).click();
    await expect(denied).toBeFocused();
    await expect(page.getByText('Foreign source')).toHaveCount(0);
    await page.goto('/admin/workspace/accounts/');
    await page.route('**/sis/isir/', route => route.fulfill({ json: { after: id(9), items: [], next_after: null } }));
    await page.getByRole('button', { name: 'ISIR intake and review', exact: true }).click();
    await expect(denied).toBeVisible();
    await expect(page.getByRole('button', { name: 'View ISIR application', exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});
test('adding or removing an affected year invalidates the exact reviewed confirmation', async ({ page }) => {
    const state = await openYearCase(page);
    await page.getByRole('button', { name: 'Review ISIR decision', exact: true }).click();
    await page.getByRole('button', { name: 'Add another award year', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm ISIR decision', exact: true })).toHaveCount(0);
    await page.getByLabel('Award-year start', { exact: true }).last().fill('2024');
    await page.getByRole('button', { name: 'Review ISIR decision', exact: true }).click();
    await page.getByRole('button', { name: 'Remove this award year', exact: true }).last().click();
    await expect(page.getByRole('button', { name: 'Confirm ISIR decision', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review ISIR decision', exact: true }).click();
    state.denied = true;
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).click();
    await expect(page.getByText('This restricted ISIR record is no longer available to your account.')).toBeVisible();
    await expect(page.getByLabel('Award-year start', { exact: true })).toHaveCount(0);
});
test('multi-year case controls reflow at 320px and remain keyboard accessible', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 850 });
    const state = await openYearCase(page);
    await page.getByRole('button', { name: 'Add another award year', exact: true }).click();
    await page.getByLabel('Award-year start', { exact: true }).last().fill('2025');
    await page.getByRole('button', { name: 'Review ISIR decision', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm ISIR decision', exact: true })).toBeFocused();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    if (process.env.ETSIS_COORDINATION_SCREENSHOT) await page.screenshot({ path: process.env.ETSIS_COORDINATION_SCREENSHOT });
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Financial-aid conflicts across years', exact: true }).click();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    expect(state.errors).toEqual([]);
});
