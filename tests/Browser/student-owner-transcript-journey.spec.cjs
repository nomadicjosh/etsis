const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register, recoverNoticeAcknowledgment } = require('./student-workflows-helpers.cjs');
const { workspaceTool } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const street = '100 Fictional Records Way';
const address = (line1 = street) => JSON.stringify({ name: 'Fictional Records Reader', organization: '', line1, line2: '',
    city: 'Exampleton', region: '', postal_code: '', country: 'Fictionland' });
const recipient = address();
const streetField = page => page.getByLabel('Street address', { exact: true });
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
test.use({ timezoneId: 'UTC' });
async function json(page, path, data, headers = {}, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } }) : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store'); expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function setup(page, paid = false, extra = '') {
    const ids = await start(page, (paid ? '?fees=1' : '?transcript_routing=1') + extra); await register(page);
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff); await office.goto('/admin/');
    if (!paid) {
        const f = await facts(page), base = `/sis/sections/${ids.section}/`;
        const grades = await json(office, base + `students/${ids.student}/grade-choices/`, { enrollment_id: f.enrollment_id }, staff);
        const r = await json(office, base + 'final-grades/review/', { student_id: ids.student, enrollment_id: f.enrollment_id,
            grade_id: grades.items.find(item => item.code === 'P').id, version: 0, reason: 'Fictional verified original academic work.' }, staff);
        await json(office, base + 'final-grades/commit/', { student_id: ids.student, review_token: r.review_token }, staff);
    }
    const path = '/portal/api/transcript-context/';
    const loaded = page.waitForResponse('**' + path);
    await page.goto('/portal/student/transcripts/');
    const response = await loaded;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['cache-control']).toContain('private');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    const context = await response.json();
    expect(Object.keys(context).sort()).toEqual(['person', 'request_id', 'students', 'transcript_next_after', 'transcript_requests']);
    expect(Object.keys(context.person).sort()).toEqual(['family_name', 'given_name', 'id', 'institutional_id']);
    expect(context.students).toEqual([{ id: ids.student, primary_program_id: expect.anything() }]);
    await json(page, path, undefined, { 'X-Profile-Person': ids.student }, 403);
    await page.getByLabel('How should we deliver it?', { exact: true }).selectOption('mail');
    for (const [label, value] of [['Recipient name', 'Fictional Records Reader'], ['Street address', street],
        ['City or town', 'Exampleton'], ['Country', 'Fictionland']]) await page.getByLabel(label, { exact: true }).fill(value);
    return { ids, office, before: await facts(page) };
}
async function prepare(s, id) {
    const p = s.office; await p.goto('/admin/workspace/transcripts/'); await p.getByRole('button', { name: `Open Record ${id.slice(-6)}`, exact: true }).click();
    await p.getByRole('button', { name: 'Review preparation', exact: true }).click();
    await p.getByLabel('I reviewed the academic record and institutional release requirements', { exact: true }).check(); await p.getByRole('button', { name: 'Prepare transcript', exact: true }).click();
    await expect(p.locator('#drawer-title')).toHaveText('Prepared transcript');
    const base = `/sis/transcript-requests/${id}/`, current = await json(p, base + 'fulfillment/', undefined, staff), path = base + `documents/${current.document.id}/`;
    const pdf = await post(p, path + 'pdf/', {}, staff); expect(pdf.status()).toBe(200); const html = await p.request.get(path + 'view/', { headers: staff }); expect(html.status()).toBe(200);
    return { path, pdf: await pdf.body(), html: await html.body() };
}
async function requestRecovery(page, startRequest = true) {
    let instruction, count = 0, failRead = false, prepares = 0;
    await page.route('**/portal/api/service-fees/prepare/', route => { prepares++; return route.continue(); });
    await page.route('**/portal/api/transcript-context/', async route => {
        expect(route.request().headers()['x-profile-person']).toMatch(/^[A-Z0-9]{26}$/);
        if (failRead) { failRead = false; return route.abort('failed'); } return route.continue(); });
    await page.route('**/portal/api/transcripts/', async route => {
        const data = payload(route.request()); count++;
        if (!instruction) { instruction = data; const response = await route.fetch(); expect(response.status()).toBe(201); return route.abort('failed'); }
        expect(data).toEqual(instruction); if (count === 2) failRead = true; await route.continue();
    });
    if (startRequest) await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    else await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    await expect(streetField(page)).toBeDisabled(); await expect(page.getByRole('button', { name: 'Refresh transcript requests', exact: true })).toBeDisabled();
    const path = page.url(); await page.locator('a[href="/portal/student/"]').first().dispatchEvent('click'); expect(page.url()).toBe(path);
    expect(await page.evaluate(() => { const e = new Event('beforeunload', { cancelable: true }); window.dispatchEvent(e); return e.defaultPrevented; })).toBe(true);
    if (startRequest) {
        await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toBeEnabled();
        await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
    } else {
        await page.getByRole('button', { name: 'Check saved transcript request', exact: true }).press('Enter');
        await expect(page).toHaveURL('/portal/student/transcripts/requests/' + instruction.request_id + '/');
        await expect(page.getByRole('region', { name: 'Current status' })).toContainText('Mail');
        await page.unroute('**/portal/api/transcript-context/');
        await page.goto('/portal/student/transcripts/');
    }
    expect(count).toBe(startRequest ? 3 : 1); expect(prepares).toBe(startRequest ? 1 : 0); await page.unroute('**/portal/api/service-fees/prepare/'); await page.unroute('**/portal/api/transcripts/'); await page.unroute('**/portal/api/transcript-context/'); return instruction;
}
async function retained(s, artifact) {
    const html = await s.office.request.get(artifact.path + 'view/', { headers: staff });
    const pdf = await post(s.office, artifact.path + 'pdf/', {}, staff);
    for (const [response, bytes] of [[html, artifact.html], [pdf, artifact.pdf]]) {
        expect(response.status()).toBe(200);
        expect(response.headers()['cache-control']).toContain('no-store');
        expect(response.headers()['phpdebugbar-id']).toBeUndefined();
        expect(await response.body()).toEqual(bytes);
    }
}
test('the owner recovers one original mail request and reads an accepted cancellation before a fresh request preserves its prepared original', async ({ page }) => {
    test.setTimeout(150000); const s = await setup(page); const original = await requestRecovery(page);
    expect(original).toMatchObject({ student_id: s.ids.student, delivery: 'mail', recipient });
    expect((await json(page, '/portal/api/transcript-context/')).transcript_requests).toHaveLength(1); expect(await facts(page)).toEqual(s.before);
    let cancelWrites = 0, failRead = false;
    await page.route('**/portal/api/transcript-context/', route => { if (failRead) { failRead = false; return route.abort('failed'); } return route.continue(); });
    await page.route('**/portal/api/transcripts/*/status/', async route => { cancelWrites++; const response = await route.fetch(); expect(response.status()).toBe(200); failRead = true; return route.abort('failed'); });
    await page.getByRole('button', { name: 'Cancel request', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm cancellation', exact: true }).click();
    const check = page.getByRole('button', { name: 'Check cancellation status', exact: true });
    await expect(check).toBeEnabled();
    await check.click(); await expect(check).toBeEnabled(); await check.focus(); await page.keyboard.press('Enter'); await expect(check).toHaveCount(0);
    expect(cancelWrites).toBe(1); await page.unroute('**/portal/api/transcript-context/'); await page.unroute('**/portal/api/transcripts/*/status/');
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('cancelled');
    await json(page, '/portal/api/transcripts/', original, {}, 201); expect((await json(page, '/portal/api/transcript-context/')).transcript_requests[0].status).toBe('cancelled');
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click(); await expect(page.getByRole('button', { name: 'Cancel request', exact: true })).toHaveCount(1);
    const requests = (await json(page, '/portal/api/transcript-context/')).transcript_requests; expect(requests).toHaveLength(2); const fresh = requests.find(row => row.id !== original.request_id); expect(fresh.delivery).toBe('pickup');
    await page.getByRole('button', { name: 'Cancel request', exact: true }).click();
    const freshCancellation = page.getByRole('region', { name: 'Review transcript cancellation', exact: true });
    await expect(freshCancellation).toContainText(fresh.id);
    const artifact = await prepare(s, fresh.id);
    const staleCancellation = page.waitForResponse(response => response.url().endsWith(`/transcripts/${fresh.id}/status/`));
    await freshCancellation.getByRole('button', { name: 'Confirm cancellation', exact: true }).click();
    expect([409, 422]).toContain((await staleCancellation).status());
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('ready');
    expect(artifact.pdf.subarray(0, 5).toString()).toBe('%PDF-');
    await json(page, '/portal/api/transcripts/', original, {}, 201);
    await retained(s, artifact);
    expect((await json(page, '/portal/api/transcript-context/')).transcript_requests.find(row => row.id === fresh.id).status).toBe('ready'); expect(await facts(page)).toEqual(s.before);
    const target = `/portal/student/transcripts/requests/${fresh.id}/`;
    const statusPath = `/portal/api/transcripts/${fresh.id}/owner-status/`;
    expect((await json(page, '/portal/api/transcript-updates/')).items).toMatchObject([{ status: 'ready' }]);
    await page.locator('#campus-notifications-open').click();
    const bell = page.locator('.workspace-notification-dialog');
    await recoverNoticeAcknowledgment(page, 'transcript', 'View transcript request', 'Open this transcript request');
    const shortcut = bell.getByRole('link', { name: 'Open this transcript request', exact: true });
    await expect(shortcut).toHaveAttribute('href', target);
    const reads = [];
    page.on('request', request => reads.push(new URL(request.url()).pathname));
    let failure = true;
    await page.route(`**${statusPath}`, route => {
        if (!failure) return route.continue();
        failure = false;
        return route.fulfill({ status: 409, json: { error: 'Fictional private input' } });
    });
    await shortcut.click();
    const current = page.getByRole('region', { name: 'Current status', exact: true });
    await expect(current.getByRole('alert')).toContainText('could not be loaded');
    await current.getByRole('button', { name: 'Check transcript request status', exact: true }).press('Enter');
    await expect(current).toContainText('Registrar pickup');
    await expect(current).not.toContainText(street);
    expect(reads.filter(path => path === statusPath)).toHaveLength(2);
    expect(reads).not.toContain('/portal/api/me/');
    await page.unroute(`**${statusPath}`);
    await page.locator('#campus-notifications-open').click();
    await bell.getByRole('button', { name: 'View transcript request', exact: true }).click();
    await bell.getByRole('button', { name: 'Delete notification', exact: true }).click();
    await expect(bell.getByRole('link', { name: 'Open this transcript request', exact: true })).toHaveCount(0);
    const shell = await page.goto(target);
    expect(shell.headers()['referrer-policy']).toBe('no-referrer');
    await expect(current).toContainText('Registrar pickup');
    const status = await json(page, statusPath);
    expect(Object.keys(status).sort()).toEqual(['delivery', 'prepared_at', 'request_id', 'requested_at', 'status', 'version']);
    expect(status).toMatchObject({ request_id: fresh.id, delivery: 'pickup', status: 'ready' });
    await expect(current.locator('time')).toHaveAttribute('datetime', status.prepared_at);
    await expect(current).toContainText('Recorded preparation time (your local time)');
    await expect(current).toContainText('Your transcript is prepared. Contact the registrar for pickup instructions.');
    await json(s.office, statusPath, undefined, staff, 403);
    await page.setViewportSize({ width: 320, height: 900 });
    const scan = await new AxeBuilder({ page }).include('#campus-service-content')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    for (const mismatch of [
        { requested_at: '2026-02-30T12:00:00-07:00' },
        { requested_at: '2025-08-10T10:00:00-07:00' },
        { delivery: 'electronic' },
        { version: status.version - 1 },
        { version: status.version + 1, status: 'pending', prepared_at: undefined },
        { version: status.version + 1, status: 'cancelled', prepared_at: undefined },
        { student_id: original.request_id },
        { prepared_at: '2026-08-09T12:00:00+00:00' },
        { prepared_at: new Date(Date.parse(status.prepared_at) + 60000).toISOString().replace('.000Z', '+00:00') },
    ]) {
        await page.route(`**${statusPath}`, route => route.fulfill({ json: { ...status, ...mismatch } }), { times: 1 });
        await current.getByRole('button', { name: 'Check transcript request status', exact: true }).press('Enter');
        await expect(current.getByRole('alert')).toHaveText('This transcript request is unavailable to you.');
        await expect(current.locator('time')).toHaveCount(0);
        await page.reload();
        await expect(current.locator('time')).toHaveAttribute('datetime', status.prepared_at);
    }
    await page.route(`**${statusPath}`, route => route.fulfill({ json: { ...status, prepared_at: '2026-02-30T12:00:00+00:00' } }));
    await current.getByRole('button', { name: 'Check transcript request status', exact: true }).press('Enter');
    await expect(current.getByRole('alert')).toHaveText('This transcript request is unavailable to you.');
    await expect(current.locator('time')).toHaveCount(0);
    await page.unroute(`**${statusPath}`);
    await page.reload();
    await expect(current.locator('time')).toHaveAttribute('datetime', status.prepared_at);
    await page.route(`**${statusPath}`, route => route.fulfill({ json: { ...status, request_id: original.request_id } }));
    await current.getByRole('button', { name: 'Check transcript request status', exact: true }).press('Enter');
    await expect(current.getByRole('alert')).toHaveText('This transcript request is unavailable to you.');
    await expect(current).not.toContainText('Registrar pickup');
    await page.unroute(`**${statusPath}`);
    await retained(s, artifact);
    expect((await post(s.office, '/portal/api/transcripts/', original, staff)).status()).toBe(403);
    expect((await post(page, '/portal/api/transcripts/', original, { 'X-CSRF-Token': '' })).status()).toBe(403); expect(await facts(page)).toEqual(s.before);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    await page.goto('/portal/student/profile/');
    const choice = page.getByRole('region', { name: 'Your directory-information choice', exact: true });
    await choice.getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await choice.getByRole('checkbox').check();
    await choice.getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    await expect(choice).toContainText('Your online directory-information restriction is recorded.');
    const notice = s.office.getByRole('region', { name: 'Student directory privacy', exact: true });
    await notice.getByRole('button', { name: 'Refresh privacy status', exact: true }).click();
    await expect(notice).toContainText('FERPA directory restriction recorded');
    await retained(s, artifact);
    const evidence = 'Fictional private pickup receipt.';
    const delivery = await json(s.office, artifact.path + 'delivery-review/', {
        version: 1, delivered_at: '2026-08-10T17:00:00Z', evidence,
    }, staff);
    const accepted = await json(s.office, artifact.path + 'deliver/', {
        version: delivery.delivery.version, delivered_at: delivery.delivery.delivered_at,
        evidence: delivery.delivery.evidence, operation_id: delivery.operation_id, review_token: delivery.review_token,
    }, staff);
    await page.goto(target);
    const delivered = page.getByRole('region', { name: 'Current status', exact: true });
    await expect(delivered).toContainText('Transcript delivery recorded');
    const times = delivered.locator('time');
    await expect(times).toHaveCount(2);
    await expect(times.first()).toHaveAttribute('datetime', status.prepared_at);
    await expect(times.last()).toHaveAttribute('datetime', accepted.delivered_at);
    await expect(delivered).not.toContainText(evidence);
    const verified = await json(page, statusPath);
    expect(Object.keys(verified).sort()).toEqual(['delivered_at', 'delivery', 'prepared_at', 'request_id', 'requested_at', 'status', 'version']);
    expect(verified.delivered_at).toBe(accepted.delivered_at);
    expect(verified.prepared_at).toBe(status.prepared_at);
    await page.route(`**${statusPath}`, route => route.fulfill({ json: {
        ...verified, prepared_at: '2026-08-10T17:01:00+00:00',
    } }), { times: 1 });
    await delivered.getByRole('button', { name: 'Check transcript request status', exact: true }).press('Enter');
    await expect(delivered).toContainText('The recorded delivery time is earlier than preparation.');
    await page.route(`**${statusPath}`, route => {
        const { delivered_at, ...unverified } = verified;
        return route.fulfill({ json: unverified });
    }, { times: 1 });
    await delivered.getByRole('button', { name: 'Check transcript request status', exact: true }).press('Enter');
    await expect(delivered).toContainText('The delivery time could not be verified.');
    await expect(times).toHaveCount(1);
    await expect(times).toHaveAttribute('datetime', status.prepared_at);
    await expect(delivered).not.toContainText('The recorded delivery time is earlier than preparation.');
    await page.route(`**${statusPath}`, route => route.fulfill({ json: {
        ...status, version: verified.version + 1,
    } }), { times: 1 });
    await delivered.getByRole('button', { name: 'Check transcript request status', exact: true }).press('Enter');
    await expect(delivered.getByRole('alert')).toHaveText('This transcript request is unavailable to you.');
    await expect(times).toHaveCount(0);
});
test('a paid owner request keeps its assessed fee and changed recipient while an uncertain cancellation yields to a genuinely prepared transcript', async ({ page }) => {
    test.setTimeout(150000); const s = await setup(page, true);
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click(); await expect(page.getByRole('region', { name: 'Payment required', exact: true })).toContainText('$25.00');
    const fees = await json(page, '/portal/api/service-fees/page/', { purpose: 'transcript', person_id: s.ids.person }), fee = fees.items[0].fee_id;
    const correctedRecipient = address('200 Corrected Fictional Way');
    await streetField(page).fill('200 Corrected Fictional Way'); await expect(page.getByRole('region', { name: 'Payment required', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click(); await expect(page.getByRole('region', { name: 'Payment required', exact: true })).toContainText('$25.00');
    expect((await json(page, '/portal/api/service-fees/page/', { purpose: 'transcript', person_id: s.ids.person })).items).toHaveLength(1);
    const base = `/sis/service-fees/${fee}/`, reviewed = await json(s.office, base + 'review/', { action: 'payment', details: { minor: 2500, method: 'check', reference: 'Fictional separately received fee.' }, reason: 'Fictional verified external receipt.' }, staff);
    await json(s.office, base + 'confirm/', { operation_id: reviewed.operation_id, action: reviewed.action, details: reviewed.details, reason: reviewed.reason, revision: reviewed.revision, review_token: reviewed.review_token }, staff);
    const original = await requestRecovery(page, false); expect(original.request_id).toBe(fee); expect(original.recipient).toBe(correctedRecipient); const paid = await facts(page);
    const ownerFee = await json(page, `/portal/api/service-fees/${fee}/`); expect(ownerFee.applied_to).toBe(fee); expect(ownerFee.payments).toHaveLength(1);
    expect(JSON.stringify(ownerFee)).not.toMatch(/Fictional verified|separately received/);
    let writes = 0; await page.route('**/portal/api/transcripts/*/status/', route => { writes++; return route.abort('failed'); });
    const cancel = page.getByRole('button', { name: 'Cancel request', exact: true });
    await page.setViewportSize({ width: 320, height: 900 });
    await cancel.press('Enter');
    const cancellation = page.getByRole('region', { name: 'Review transcript cancellation', exact: true });
    await expect(cancellation).toContainText(original.request_id);
    await expect(cancellation).toContainText('It does not refund a fee.');
    const keep = cancellation.getByRole('button', { name: 'Keep request', exact: true });
    await expect(keep).toBeFocused();
    const scan = await new AxeBuilder({ page }).include('section[aria-label="Review transcript cancellation"]')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    await keep.press('Enter');
    await expect(cancel).toBeFocused();
    await page.setViewportSize({ width: 1280, height: 900 });
    expect(writes).toBe(0);
    await cancel.press('Enter');
    await cancellation.getByRole('button', { name: 'Confirm cancellation', exact: true }).press('Enter');
    const check = page.getByRole('button', { name: 'Check cancellation status', exact: true });
    await expect(check).toBeEnabled();
    const artifact = await prepare(s, fee); await check.focus(); await page.keyboard.press('Enter'); await expect(check).toHaveCount(0); await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('ready');
    expect(writes).toBe(1); await page.unroute('**/portal/api/transcripts/*/status/'); expect((await json(page, '/portal/api/transcript-context/')).transcript_requests).toHaveLength(1);
    const assessment = page.getByLabel('Fee assessment reference', { exact: true });
    await assessment.fill(fee);
    await assessment.press('Enter');
    await expect(page.getByRole('button', { name: 'Return to the previous fee page' })).toBeVisible();
    const open = page.getByRole('link', { name: 'View transcript request status in a new tab' });
    await expect(open).toHaveAttribute('rel', 'noopener noreferrer');
    const pending = page.context().waitForEvent('page');
    await open.press('Enter');
    const status = await pending;
    await expect(status).toHaveURL('/portal/student/transcripts/requests/' + original.request_id + '/');
    await expect(status.getByRole('link', { name: 'View fee assessment for this request', exact: true }))
        .toHaveAttribute('href', '/portal/student/transcripts/?fee=' + fee);
    await expect(status.getByRole('region', { name: 'Current status' })).toContainText(original.request_id);
    await expect(status.getByRole('region', { name: 'Current status' }))
        .toContainText('Your transcript is prepared. The registrar will seal it and mail it to the address you entered.');
    await expect(status.locator('body')).not.toContainText('200 Corrected Fictional Way');
    expect(await status.evaluate(() => !window.opener && document.referrer === '')).toBe(true);
    await status.close();
    await expect(open).toBeVisible();
    await json(page, '/portal/api/transcripts/', original, {}, 201); await retained(s, artifact); expect(await facts(page)).toEqual(paid);
    expect((await json(page, `/portal/api/service-fees/${fee}/`)).payments).toEqual(ownerFee.payments); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('a cancelled paid transcript opens its exact fee without preparing another charge', async ({ page }) => {
    const { ids, office } = await setup(page, true);
    const assessment = await json(page, '/portal/api/service-fees/prepare/', { purpose: 'transcript', student_id: ids.student });
    const fee = assessment.fee_id;
    const base = `/sis/service-fees/${fee}/`;
    const reviewed = await json(office, base + 'review/', {
        action: 'payment', details: { minor: 2500, method: 'check', reference: 'Fictional receipt for cancelled request.' },
        reason: 'Fictional verified payment for this request.',
    }, staff);
    await json(office, base + 'confirm/', {
        operation_id: reviewed.operation_id, action: reviewed.action, details: reviewed.details,
        reason: reviewed.reason, revision: reviewed.revision, review_token: reviewed.review_token,
    }, staff);
    await json(page, '/portal/api/transcripts/', {
        request_id: fee, student_id: ids.student, delivery: 'mail', recipient,
    }, {}, 201);
    const recorded = await json(page, `/portal/api/service-fees/${fee}/`);
    await page.goto(`/portal/student/transcripts/requests/${fee}/`);
    const status = page.getByRole('region', { name: 'Current status', exact: true });
    await status.getByRole('button', { name: 'Cancel request', exact: true }).click();
    await status.getByRole('button', { name: 'Confirm cancellation', exact: true }).click();
    await expect(status).toContainText('Cancelled');
    const statusPath = `/portal/api/transcripts/${fee}/owner-status/`;
    const cancelled = await json(page, statusPath);
    for (const change of [{ status: 'pending', version: cancelled.version + 1 }, { fee_id: ids.student }]) {
        await page.route(`**${statusPath}`, route => route.fulfill({ json: { ...cancelled, ...change } }), { times: 1 });
        await status.getByRole('button', { name: 'Check transcript request status', exact: true }).press('Enter');
        await expect(status.getByRole('alert')).toHaveText('This transcript request is unavailable to you.');
        await expect(status.getByRole('button', { name: 'Cancel request', exact: true })).toHaveCount(0);
        await expect(status.getByRole('link')).toHaveCount(0);
        await page.reload();
        await expect(status).toContainText('Cancelled');
    }
    const before = await facts(page);
    const lookup = '/portal/api/service-fees/page/';
    const prepares = [];
    page.on('request', req => { if (req.url().endsWith('/service-fees/prepare/')) prepares.push(req); });
    const read = page.waitForResponse(response => response.url().endsWith(lookup));
    await status.getByRole('link', { name: 'View fee assessment for this request', exact: true }).press('Enter');
    const response = await read;
    expect(response.status()).toBe(200);
    expect(payload(response.request())).toEqual({ purpose: 'transcript', person_id: ids.person, fee_id: fee });
    await expect(page.locator('.service-fee-summary')).toContainText('$25.00');
    await expect(page.locator('.service-fee-summary')).toContainText(fee);
    expect((await json(page, `/portal/api/service-fees/${fee}/`)).payments).toEqual(recorded.payments);
    expect(prepares).toHaveLength(0);
    expect(await facts(page)).toEqual(before);
});

test('a saved institutional transcript layout survives an interrupted publication and later revision', async ({ page }) => {
    await start(page, '?transcript_routing=1');
    const before = await facts(page);
    expect((await page.request.post('/fixture/transcript-layout-authority/?restore=1')).status()).toBe(200);
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    await json(page, '/sis/transcript-layouts/', undefined, staff);
    const open = async () => {
        await office.goto('/admin/workspace/transcripts/');
        await workspaceTool(office, 'Transcript layouts');
    };
    await open();
    await office.getByRole('button', { name: 'Create a layout', exact: true }).click();
    await office.getByLabel('Layout code (institution- prefix)', { exact: true }).fill('institution-fictional');
    await office.getByLabel('Layout name', { exact: true }).fill('Fictional original layout');
    await office.getByLabel('Publication reason', { exact: true }).fill('Fictional layout approval.');
    const review = office.waitForResponse('**/sis/transcript-layouts/review/');
    await office.getByRole('button', { name: 'Review layout', exact: true }).click();
    const original = await (await review).json();
    const id = original.proposal.id;
    let confirmations = 0;
    office.on('request', request => {
        if (request.url().endsWith('/sis/transcript-layouts/confirm/')) confirmations++;
    });
    await office.route('**/sis/transcript-layouts/confirm/', async route => {
        expect((await route.fetch()).status()).toBe(201);
        await route.abort('failed');
    }, { times: 1 });
    await office.getByRole('button', { name: 'Publish reviewed layout', exact: true }).click();
    const saved = office.waitForResponse('**/sis/transcript-layouts/*/receipt/');
    await office.getByRole('button', { name: 'Check saved layout publication', exact: true }).press('Enter');
    const response = await saved;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await response.json()).toMatchObject({ id, version: 1, operation_id: original.operation_id });
    expect(confirmations).toBe(1);
    await office.getByRole('button', { name: 'Revise layout', exact: true }).click();
    await office.getByLabel('Layout name', { exact: true }).fill('Fictional revised layout');
    await office.getByLabel('Publication reason', { exact: true }).fill('Fictional later approval.');
    await office.getByRole('button', { name: 'Review layout', exact: true }).click();
    await office.getByRole('button', { name: 'Publish reviewed layout', exact: true }).click();
    await expect(office.getByRole('heading', { name: 'Fictional revised layout', exact: true })).toBeVisible();
    await open();
    await office.getByRole('button', { name: 'Open layout', exact: true }).click();
    await office.getByLabel('Layout publication reference', { exact: true }).fill(original.operation_id);
    await office.getByRole('button', { name: 'Check saved layout publication', exact: true }).click();
    await expect(office.getByText('Original layout publication · Version 1 · Fictional original layout')).toBeVisible();
    expect(confirmations).toBe(2);
    const path = `/sis/transcript-layouts/${id}/receipt/`;
    await page.goto('/portal/student/transcripts/');
    expect((await post(page, path, { operation_id: original.operation_id })).status()).toBe(403);
    await page.request.post('/fixture/transcript-layout-authority/');
    expect((await post(page, path, { operation_id: original.operation_id }, staff)).status()).toBe(403);
    expect(await facts(page)).toMatchObject({ financial_digest: before.financial_digest, student_credits: before.student_credits });
});

test('an owner checks one uncertain request without resubmitting and returns by reference after tab closure', async ({ page }) => {
    test.setTimeout(120000);
    const s = await setup(page);
    let instruction, writes = 0, reads = 0;
    const lookup = '/portal/api/transcripts/receipt/';
    await page.route('**/portal/api/transcripts/', async route => {
        writes++;
        instruction = payload(route.request());
        const response = await route.fetch();
        expect(response.status()).toBe(201);
        await route.abort('failed');
    });
    await page.route('**' + lookup, async route => {
        reads++;
        expect(payload(route.request())).toEqual(instruction);
        if (reads === 1) return route.abort('failed');
        const result = await route.fetch();
        expect(await result.json()).toEqual({ receipt: { request_id: instruction.request_id,
            student_id: s.ids.student, delivery: 'mail' } });
        return route.fulfill({ response: result });
    });
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    const check = page.getByRole('button', { name: 'Check saved transcript request', exact: true });
    await expect(check).toBeEnabled();
    const id = instruction.request_id;
    await expect(page.locator('form code').filter({ hasText: id })).toBeVisible();
    expect(await json(page, lookup, { ...instruction, recipient: address('300 Different Fictional Way') })).toEqual({ receipt: null });
    expect((await post(page, lookup, instruction, { 'X-CSRF-Token': '' })).status()).toBe(403);
    await check.press('Enter');
    await expect(page.getByRole('alert').filter({ hasText: 'could not verify this request' })).toBeFocused();
    await expect(streetField(page)).toBeDisabled();
    const accepted = page.waitForResponse(response => response.url().endsWith(lookup));
    await check.press('Enter');
    const response = await accepted;
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    const path = '/portal/student/transcripts/requests/' + id + '/';
    await expect(page).toHaveURL(path);
    await expect(page.getByRole('region', { name: 'Current status' })).toContainText('Mail');
    await expect(page.locator('body')).not.toContainText(street);
    await page.goto('/portal/student/transcripts/');
    await expect(page.locator('table a[href="' + path + '"]')).toContainText(id);
    await page.locator('summary').filter({ hasText: 'Find a transcript request' }).press('Enter');
    const input = page.getByLabel('Transcript request reference', { exact: true });
    await input.fill('invalid');
    await input.press('Enter');
    await expect(input).toBeFocused();
    await input.fill(id.toLowerCase());
    await input.press('Enter');
    await expect(page).toHaveURL(path);
    await expect(page.getByRole('region', { name: 'Current status' })).toContainText('Mail');
    const region = page.getByRole('region', { name: 'Current status' });
    await expect(region).toContainText(id);
    await expect(region).toContainText('Check this page for updates while your request is pending.');
    let cancellations = 0;
    await page.route('**/portal/api/transcripts/' + id + '/status/', async route => {
        cancellations++;
        expect(payload(route.request())).toEqual({ status: 'cancelled', version: 0 });
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        await route.abort('failed');
    });
    await page.route('**/portal/api/transcripts/' + id + '/owner-status/', route => route.abort('failed'), { times: 1 });
    await region.getByRole('button', { name: 'Cancel request', exact: true }).press('Enter');
    const cancellation = region.getByRole('region', { name: 'Review transcript cancellation', exact: true });
    await expect(cancellation).toContainText(id);
    await expect(cancellation.getByRole('button', { name: 'Keep request', exact: true })).toBeFocused();
    expect(cancellations).toBe(0);
    await cancellation.getByRole('button', { name: 'Confirm cancellation', exact: true }).press('Enter');
    await expect(region.getByRole('alert')).toContainText('could not be loaded');
    await expect(region.getByRole('button', { name: 'Cancel request', exact: true })).toHaveCount(0);
    await region.getByRole('button', { name: 'Check transcript request status', exact: true }).press('Enter');
    await expect(region).toContainText('Cancelled');
    await expect(region).toContainText('Open transcript requests if you need to make a new request.');
    await expect(region.getByRole('button', { name: 'Cancel request', exact: true })).toHaveCount(0);
    expect(cancellations).toBe(1);
    expect(writes).toBe(1);
    expect(reads).toBe(2);
    expect(await facts(page)).toEqual(s.before);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('the owner browses older requests without a saved reference or another fee', async ({ page }) => {
    test.setTimeout(180000);
    const s = await setup(page);
    const path = '/portal/api/transcripts/';
    const key = n => String(n).padStart(26, '0');
    const olderTab = await page.context().newPage();
    for (let n = 1; n <= 51; n++) {
        if (n === 2) {
            await olderTab.goto('/portal/student/transcripts/');
            await expect(olderTab.getByRole('button', { name: 'Cancel request', exact: true })).toBeVisible();
        }
        await json(page, path, { request_id: key(n), student_id: s.ids.student, delivery: 'pickup', recipient: '' }, {}, 201);
    }
    const first = await json(page, path);
    expect(first.items).toHaveLength(50);
    expect(first.next_after).toBe(key(2));
    expect(JSON.stringify(first)).not.toMatch(/recipient|fee_id|owner_user_id|evidence/);
    const last = await json(page, path + '?after=' + first.next_after);
    expect(last.items.map(item => item.id)).toEqual([key(1)]);
    expect(last.next_after).toBeNull();
    await page.reload();
    const writes = [];
    page.on('request', req => {
        if (req.method() === 'POST' && [path, '/portal/api/service-fees/prepare/'].includes(new URL(req.url()).pathname)) {
            writes.push(req.method());
        }
    });
    const older = page.getByRole('button', { name: 'Older transcript requests', exact: true });
    await older.press('Enter');
    const table = page.getByRole('table', { name: 'Your transcript requests' });
    await expect(table).toContainText(key(1));
    await expect(table).not.toContainText(key(2));
    await page.getByRole('button', { name: 'Newer transcript requests', exact: true }).press('Enter');
    await expect(table).toContainText(key(51));
    await older.press('Enter');
    await table.getByRole('link', { name: 'View request status', exact: true }).press('Enter');
    const current = page.getByRole('region', { name: 'Current status' });
    await expect(current).toContainText(key(1));
    await expect(current.getByRole('button', { name: 'Cancel request', exact: true })).toBeEnabled();
    const decisions = [];
    olderTab.on('request', req => {
        if (req.method() === 'POST' && req.url().endsWith('/status/')) decisions.push(new URL(req.url()).pathname);
    });
    const statusPage = '/portal/student/transcripts/requests/' + key(1) + '/';
    const refreshed = olderTab.waitForResponse(response => response.url().endsWith(path + key(1) + '/owner-status/')
        && response.request().frame().url().endsWith(statusPage));
    await olderTab.getByRole('button', { name: 'Cancel request', exact: true }).click();
    await olderTab.getByRole('button', { name: 'Confirm cancellation', exact: true }).click();
    const statusRead = await refreshed;
    expect(statusRead.status()).toBe(200);
    expect(await statusRead.json()).toMatchObject({ request_id: key(1), status: 'cancelled' });
    await expect(olderTab.getByRole('region', { name: 'Current status' })).toContainText('Cancelled');
    expect(decisions).toEqual([path + key(1) + '/status/']);
    await olderTab.close();
    expect(writes).toEqual([]);
    expect(await facts(page)).toEqual(s.before);
});

test('a blocking hold keeps an accepted official request on hold, tells the owner whom to contact and needs a recorded staff release', async ({ page }) => {
    test.setTimeout(150000);
    const s = await setup(page);
    const accepted = page.waitForResponse(r => new URL(r.url()).pathname === '/portal/api/transcripts/' && r.request().method() === 'POST');
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    const response = await accepted;
    expect(response.status()).toBe(201);
    const id = payload(response.request()).request_id;
    const setupRead = await json(s.office, '/sis/transcript-policy/', undefined, staff);
    await json(s.office, '/sis/transcript-policy/', { revision: setupRead.revision, checks: [], include_standing: false,
        standing_definitions: null, standing_presentation: { periods: 'through_cutoff', show_dates: true },
        hold_rules: { hold_codes: ['FICTIONAL.LIB'], balance_limit: null } }, staff);
    const operation = await json(s.office, '/sis/ui/operation-id/', undefined, staff);
    await json(s.office, '/sis/restrictions/', { operation_id: operation.id, person_id: s.ids.person, office_id: s.ids.transcript_hold_office, code: 'fictional.lib',
        severity: 0, starts_on: '2026-08-01', ends_on: null, blocks_staff: false,
        note: 'Fictional private library hold note.' }, staff, 201);
    const status = await json(page, `/portal/api/transcripts/${id}/owner-status/`);
    expect(status.on_hold).toEqual([{ rule: 'hold', office: expect.any(String) }]);
    await page.goto(`/portal/student/transcripts/requests/${id}/`);
    const current = page.getByRole('region', { name: 'Current status' });
    await expect(current).toContainText('This official transcript is on hold.');
    await expect(current).toContainText(`Contact ${status.on_hold[0].office} to resolve a hold on your record.`);
    await expect(current).not.toContainText('FICTIONAL.LIB');
    await expect(current).not.toContainText('Fictional private library hold note.');
    await page.setViewportSize({ width: 375, height: 900 });
    const scan = await new AxeBuilder({ page }).include('#campus-service-content')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    const held = await json(s.office, '/sis/transcript-worklist/?scope=all&status=active&held=held&search=&after=', undefined, staff);
    expect(held.items.map(row => [row.id, row.on_hold])).toEqual([[id, ['hold']]]);
    const p = s.office;
    await p.goto('/admin/workspace/transcripts/');
    await p.getByRole('button', { name: `Open Record ${id.slice(-6)}`, exact: true }).click();
    await p.getByRole('button', { name: 'Review preparation', exact: true }).click();
    await expect(p.locator('#drawer-body')).toContainText('Student hold FICTIONAL.LIB');
    await p.getByLabel('I reviewed the academic record and institutional release requirements', { exact: true }).check();
    await expect(p.getByRole('button', { name: 'Prepare transcript', exact: true })).toBeDisabled();
    const reason = p.getByLabel('Reason for releasing despite the hold', { exact: true });
    await reason.focus();
    await p.keyboard.type('Fictional approval from the library director.');
    await p.getByRole('button', { name: 'Prepare transcript', exact: true }).click();
    await expect(p.locator('#drawer-title')).toHaveText('Prepared transcript');
    await expect(p.locator('#drawer-body')).toContainText('Released despite the hold: Fictional approval from the library director.');
    const ready = await json(page, `/portal/api/transcripts/${id}/owner-status/`);
    expect(ready.status).toBe('ready');
    expect(JSON.stringify(ready)).not.toContain('Fictional approval');
});
