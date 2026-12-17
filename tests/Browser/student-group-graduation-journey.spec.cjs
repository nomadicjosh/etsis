const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const { recordAction } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' }, peer = { 'X-Fictional-Second-Graduate': '1' };
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const reason = 'Fictional confidential verified ceremony and clearance evidence.';
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const preserved = f => ({ persons: f.persons, students: f.students, enrollment: f.enrollment_id,
    credit: f.credit_id, credits: f.credits, balance: f.balance_minor, financial: f.financial_digest });
async function json(page, path, data, headers = staff, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } }) : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function setup(page, paging = false, linkedProgress = false) {
    const enrollments = new Map();
    async function registerCandidate(owner) {
        const saved = owner.waitForResponse(response => new URL(response.url()).pathname === '/portal/api/register/');
        await register(owner);
        const [row] = (await (await saved).json()).registrations;
        enrollments.set(row.student_id, row.enrollment_id);
    }
    const ids = await start(page, '?group_graduation=1' + (paging ? '&conferral_paging=1' : '')); await registerCandidate(page);
    const other = await page.context().newPage(); await other.setExtraHTTPHeaders(peer); await registerCandidate(other);
    const extra = [], candidatePage = paging ? await page.context().newPage() : null;
    if (paging) for (const [n,candidate] of ids.conferral_candidates.entries()) {
        const headers = {'X-Fictional-Ceremony-Candidate':String(n + 1)};
        await candidatePage.setExtraHTTPHeaders(headers); await registerCandidate(candidatePage);
        extra.push([candidatePage,headers,candidate.student,`Fictional candidate certificate ${n + 1}`]);
    }
    await page.request.post('/fixture/advance/');
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff); await office.goto('/admin/');
    const candidates = [];
    for (const [owner, headers, student, title] of [[page, {}, ids.student, 'Fictional first completion certificate'],
        [other, peer, ids.second_graduate_student, 'Fictional second completion certificate'], ...extra]) {
        const pursuit = (await json(office, `/sis/students/${student}/programs/`, {})).items[0].id;
        const programBase = `/sis/students/${student}/programs/${pursuit}/`;
        const requirements = await json(office, programBase + 'degree-requirements/review/', { template_id: ids.degree,
            requirements_version_id: ids.requirements_version, pursuit_started_on: '2027-08-10', reason });
        await json(office, programBase + 'degree-requirements/assign/', { review_token: requirements.review_token });
        const gradeBase = `/sis/sections/${ids.section}/`;
        const choices = await json(office, gradeBase + `students/${student}/grade-choices/`, { enrollment_id: enrollments.get(student) });
        const grade = await json(office, gradeBase + 'final-grades/review/', { student_id: student, enrollment_id: choices.enrollment_id,
            grade_id: choices.items.find(row => row.code === 'A').id, version: 0, initial_only: true });
        await json(office, gradeBase + 'final-grades/commit/', { student_id: student, review_token: grade.review_token });
        const completion = await json(office, gradeBase + `students/${student}/completion-date/review/`, {
            enrollment_id: choices.enrollment_id, completed_on: '2027-12-15', version: 1, reason });
        await json(office, gradeBase + `students/${student}/completion-date/commit/`, { review_token: completion.review_token });
        const base = programBase + 'graduation/';
        const request = { proposal: { title, awarded_on: '2027-12-20', term_id: ids.term, honors: '' },
            attested: true, history_acknowledged: true };
        if (linkedProgress && candidates.length === 0) {
            const progressPath = programBase + 'degree-requirements/records/';
            const progress = await json(office, progressPath + 'review/', { reason: 'Fictional final coursework review.' });
            await json(office, progressPath + 'confirm/', progress);
            request.progress_reference = progress.operation_id;
        } else if (linkedProgress) {
            await json(office, base + 'review/', { action: 'eligibility', request: {
                ...request, progress_reference: candidates[0].eligibility.request.progress_reference,
            }, reason }, staff, 404);
        }
        const review = await json(office, base + 'review/', { action: 'eligibility', request, reason });
        const receipt = await json(office, base + 'confirm/', review);
        const me = await json(owner, '/portal/api/accounts/context/', undefined, headers);
        expect(me.students).toHaveLength(1); expect(me.students[0].id).toBe(student);
        const account = me.accounts[0].id;
        const statement = await json(owner, `/portal/api/accounts/${account}/`, undefined, headers);
        const transcript = await json(owner, `/portal/api/students/${student}/transcript/`, undefined, headers);
        candidates.push({ owner, headers, student, pursuit, base, title, eligibility: review, receipt, account, statement, transcript });
    }
    const before = await facts(page); expect(before).toMatchObject({ persons: paging ? 12 : 3, students: paging ? 11 : 2, credits: paging ? 11 : 2, balance_minor: 10000 });
    return { ids, office, other, candidates, before };
}
async function record(s) {
    const { office } = s; await office.goto('/admin/workspace/students/');
    await office.locator('#directory-search').fill('Fictional'); await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click(); await recordAction(office, 'Graduation & credentials');
}
async function group(s) {
    const { office } = s; await record(s); await button(office, 'Group conferral queue').click();
    await expect(body(office).getByRole('checkbox')).toHaveCount(2);
    for (const check of await body(office).getByRole('checkbox').all()) await check.check();
    await body(office).getByLabel('Reason and supporting evidence', { exact: false }).fill(reason);
    await button(office, 'Review selected conferrals').click(); await expect(button(office, 'Confer selected group')).toBeVisible();
}
async function recover(s, path, label, readPath, lostRead = false, groupLookup = false) {
    const { office } = s; let command, receipt, attempts = 0, interrupt = false;
    if (lostRead) await office.route('**' + readPath, async route => {
        if (interrupt) { interrupt = false; return route.fulfill({ status: 409, json: { error: 'Fictional interrupted current graduation read.' } }); }
        await route.continue();
    });
    await office.route('**' + path, async route => {
        const data = payload(route.request());
        if (++attempts === 1) {
            command = data; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json();
            if (!lostRead) return route.abort('failed');
            interrupt = true; return route.fulfill({ response });
        }
        expect(data).toEqual(command); await route.continue();
    });
    await button(office, label).click(); const retry = button(office, 'Retry original request'); await expect(retry).toBeEnabled();
    await expect(button(office, 'Revise review')).toBeDisabled(); await expect(button(office, 'Check current graduation record')).toBeDisabled();
    await office.keyboard.press('Escape'); await expect(office.locator('#record-drawer')).toBeVisible();
    if (groupLookup) {
        const check = button(office, 'Check saved group conferral');
        await check.focus(); await office.keyboard.press('Enter');
        await expect(body(office).getByRole('heading', { name: 'Saved group conferral' })).toBeFocused();
        for (const candidate of s.candidates) await expect(body(office)).toContainText(candidate.title);
        await expect(body(office)).not.toContainText(reason);
        expect(attempts).toBe(1);
    } else {
        await retry.focus(); await office.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
        expect(attempts).toBe(2);
    } await office.unroute('**' + path); if (lostRead) await office.unroute('**' + readPath);
    return { command, receipt };
}
async function unchanged(s, page) {
    expect(preserved(await facts(page))).toEqual(preserved(s.before));
    for (const c of s.candidates) {
        expect(await json(c.owner, `/portal/api/accounts/${c.account}/`, undefined, c.headers)).toEqual(c.statement);
        expect(await json(c.owner, `/portal/api/students/${c.student}/transcript/`, undefined, c.headers)).toEqual(c.transcript);
    }
}
async function artifacts(s, path) {
    const html = await s.office.request.get(path + 'view/', { headers: staff }); expect(html.status()).toBe(200);
    expect(html.headers()['cache-control']).toContain('no-store');
    const pdf = await post(s.office, path + 'pdf/', {}, staff); expect(pdf.status()).toBe(200);
    const bytes = await pdf.body(); expect(bytes.subarray(0, 5).toString()).toBe('%PDF-'); return { html: await html.body(), pdf: bytes };
}

test('two owners retain separate credentials and academic accounts through recovered group conferral, wording correction and revocation', async ({ page }) => {
    test.setTimeout(180000); const s = await setup(page, false, true), { office, candidates } = s;
    await group(s); await office.setViewportSize({ width: 320, height: 1000 });
    const check = body(office).getByRole('button', { name: /^Check directory privacy for / }).first();
    const read = office.waitForResponse(response => response.url().endsWith('/directory-privacy/'));
    await check.press('Enter');
    const response = await read;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    const current = await response.json();
    expect(candidates.map(c => c.student)).toContain(current.student_id);
    expect(response.url()).toContain('/students/' + current.student_id + '/');
    const notice = body(office).getByRole('region', { name: 'Student directory privacy' });
    await expect(notice).toContainText(current.name);
    await expect(notice).toContainText(current.institutional_id);
    await button(office, 'Close privacy notice').press('Enter');
    await expect(check).toBeFocused();
    expect((await new AxeBuilder({ page: office }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await body(office).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
    const conferred = await recover(s, '/sis/graduation-conferral/confirm/', 'Confer selected group', '/sis/graduation-conferral/page/', true, true);
    expect(conferred.command.reviews).toHaveLength(2); expect(conferred.receipt.items).toHaveLength(2); await unchanged(s, page);
    const linked = candidates[0], progressReference = linked.eligibility.request.progress_reference;
    const saved = await json(office, linked.base + 'evaluation/', { version: 1 });
    expect(saved.progress_reference).toBe(progressReference);
    expect(await json(office, linked.base + 'verify-evaluation/', { version: 1 })).toMatchObject({ verified: true });
    const awards = [];
    for (const c of candidates) {
        const current = await json(c.owner, c.base.replace('/sis/', '/portal/api/'), undefined, c.headers);
        expect(current.credential.proposal.title).toBe(c.title); awards.push(current.credential.id);
        const evaluation = await json(c.owner, c.base.replace('/sis/', '/portal/api/') + 'evaluation/', { version: 1 }, c.headers);
        expect(evaluation).not.toHaveProperty('progress_reference');
        expect((await json(office, `/sis/students/${c.student}/programs/`, {})).items[0].status).toBe('closed');
    }
    expect(new Set(awards).size).toBe(2);
    await page.goto('/portal/student/transcripts/'); await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('pending');
    const requestId = (await json(page, '/portal/api/transcript-context/', undefined, {})).transcript_requests[0].id;
    const requestBase = `/sis/transcript-requests/${requestId}/`, review = await json(office, requestBase + 'review/', {});
    const prepare = { operation_id: review.operation_id, revision: review.revision, review_token: review.review_token, layout_code: review.layout.code, release_reviewed: true };
    const document = await json(office, requestBase + 'prepare/', prepare, staff, 201);
    const documentBase = requestBase + `documents/${document.id}/`, bytes = await artifacts(s, documentBase);
    expect(bytes.html.toString()).toContain(candidates[0].title);
    await office.setViewportSize({ width: 1280, height: 900 }); await record(s); await button(office, 'Correct title or honors').click();
    await body(office).getByLabel('Credential title', { exact: false }).fill('Fictional corrected first certificate');
    await body(office).getByLabel('Honors (optional)', { exact: true }).fill('Fictional distinction');
    await body(office).getByLabel('Reason and supporting evidence', { exact: false }).fill(reason);
    await button(office, 'Review decision').click(); const corrected = await recover(s, candidates[0].base + 'confirm/', 'Confirm decision', candidates[0].base, true);
    await button(office, 'Revoke credential').click(); await body(office).getByLabel('Reason and supporting evidence', { exact: false }).fill(reason);
    await button(office, 'Review decision').click(); const revoked = await recover(s, candidates[0].base + 'confirm/', 'Confirm decision', candidates[0].base);
    const final = await facts(page); await unchanged(s, page);
    expect((await json(page, candidates[0].base.replace('/sis/', '/portal/api/'), undefined, {})).credential).toBeNull();
    expect((await json(s.other, candidates[1].base.replace('/sis/', '/portal/api/'), undefined, peer)).credential.id).toBe(awards[1]);
    expect((await json(office, `/sis/students/${candidates[0].student}/programs/`, {})).items[0].status).toBe('closed');
    expect(await json(office, '/sis/graduation-conferral/confirm/', conferred.command)).toEqual(conferred.receipt);
    for (const accepted of [corrected, revoked]) expect(await json(office, candidates[0].base + 'confirm/', accepted.command)).toEqual(accepted.receipt);
    expect(await facts(page)).toEqual(final); expect(await artifacts(s, documentBase)).toEqual(bytes);
    await json(office, requestBase + 'prepare/', prepare, staff, 201); expect(await facts(page)).toEqual(final);
    await page.goto('/portal/student/progress/'); await page.getByRole('button', { name: 'Graduation & credentials', exact: true }).click();
    await page.getByRole('button', { name: 'Credential decision history', exact: true }).click();
    await page.getByRole('button', { name: 'View recorded evaluation', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Recorded graduation evaluation', exact: true })).toBeVisible();
    await expect(page.locator('main')).toContainText(candidates[0].title); await expect(page.locator('main')).not.toContainText('confidential');
    expect((await s.other.request.get(candidates[0].base.replace('/sis/', '/portal/api/'), { headers: { Accept: 'application/json', ...peer } })).status()).toBe(403);
    expect((await post(page, '/sis/graduation-conferral/confirm/', conferred.command)).status()).toBe(403);
    expect((await post(office, '/sis/graduation-conferral/confirm/', conferred.command, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    const receiptPath = `/sis/graduation-conferral/receipts/${conferred.receipt.group_id}/`;
    expect((await json(office, receiptPath)).items.map(item => item.credential.proposal.title)).toEqual(candidates.map(c => c.title));
    await json(page, receiptPath, undefined, {}, 403);
    await office.reload(); await record(s); await button(office, 'Group conferral queue').click();
    await button(office, 'Find saved group conferral').click();
    const reference = body(office).getByRole('textbox', { name: 'Group conferral reference' });
    await reference.fill('00000000000000000000000001'); await reference.press('Enter');
    await expect(body(office).getByRole('alert')).toContainText('Could not read a saved group');
    await reference.fill(conferred.receipt.group_id); await reference.press('Enter');
    await expect(body(office).getByRole('heading', { name: 'Saved group conferral' })).toBeFocused();
    for (const candidate of candidates) await expect(body(office)).toContainText(candidate.title);
    await expect(body(office)).not.toContainText('Fictional corrected first certificate');
    await expect(body(office)).not.toContainText(reason);
    await expect(notice).toHaveCount(0);
    for (const candidate of candidates) {
        const checkReceipt = body(office).getByRole('button', {
            name: new RegExp('^Check directory privacy for ' + candidate.title),
        });
        const privacyReply = office.waitForResponse(
            response => new URL(response.url()).pathname === `/sis/students/${candidate.student}/directory-privacy/`,
        );
        await checkReceipt.press('Enter');
        const privacy = await (await privacyReply).json();
        expect(privacy.student_id).toBe(candidate.student);
        await expect(notice).toContainText(privacy.institutional_id);
        await button(office, 'Close privacy notice').press('Enter');
        await expect(checkReceipt).toBeFocused();
    }
    await page.request.post('/fixture/graduation-authority/');
    await json(office, receiptPath, undefined, staff, 403);
    expect(await facts(page)).toEqual(final); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('one changed candidate and revoked conferral authority refuse the whole group while original eligibility receipts preserve later awards', async ({ page }) => {
    test.setTimeout(180000); const s = await setup(page), { office, candidates } = s; await group(s);
    const changed = await json(office, candidates[1].base + 'review/', { action: 'eligibility', request: {
        ...candidates[1].eligibility.request, proposal: { ...candidates[1].eligibility.request.proposal, honors: 'Fictional newly reviewed honors' } }, reason });
    const receipt = await json(office, candidates[1].base + 'confirm/', changed); const before = await facts(page);
    await button(office, 'Confer selected group').click(); await expect(button(office, 'Confer selected group')).toBeDisabled(); expect(await facts(page)).toEqual(before);
    for (const c of candidates) expect((await json(office, c.base)).credential).toBeNull();
    await button(office, 'Revise review').click(); await expect(body(office).getByLabel('Reason and supporting evidence', { exact: false })).toHaveValue(reason);
    for (const check of await body(office).getByRole('checkbox').all()) await expect(check).toBeChecked();
    await button(office, 'Review selected conferrals').click(); await page.request.post('/fixture/graduation-authority/');
    await button(office, 'Confer selected group').click(); await expect(body(office)).toContainText('Private workflow details have been cleared');
    await expect(body(office)).not.toContainText(reason); await expect(body(office)).not.toContainText(candidates[0].title); expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/graduation-authority/?restore=1'); await group(s);
    const accepted = await recover(s, '/sis/graduation-conferral/confirm/', 'Confer selected group', '/sis/graduation-conferral/page/');
    const final = await facts(page); await unchanged(s, page);
    expect(await json(office, candidates[1].base + 'confirm/', changed)).toEqual(receipt);
    for (const c of candidates) {
        expect(await json(office, c.base + 'confirm/', c.eligibility)).toEqual(c.receipt);
        expect((await json(office, c.base)).credential).not.toBeNull();
        expect((await json(office, `/sis/students/${c.student}/programs/`, {})).items[0].status).toBe('closed');
    }
    expect(await json(office, '/sis/graduation-conferral/confirm/', accepted.command)).toEqual(accepted.receipt);
    expect(await facts(page)).toEqual(final);
});

async function recordedEligibilityPages(s) {
    const c = s.candidates[0];
    for (let n = 0; n < 11; n++) {
        const reviewed = await json(s.office,c.base + 'review/',{action:'eligibility',request:{
            ...c.eligibility.request,proposal:{...c.eligibility.request.proposal,honors:`Fictional independently verified review ${n + 1}`}},reason});
        await json(s.office,c.base + 'confirm/',reviewed);
    }
}
async function prepareOriginal(s,page) {
    await page.goto('/portal/student/transcripts/'); await page.getByRole('button',{name:'Request official transcript',exact:true}).click();
    await expect(page.getByRole('table',{name:'Your transcript requests'})).toContainText('pending');
    const id = (await json(page,'/portal/api/transcript-context/',undefined,{})).transcript_requests[0].id, path = `/sis/transcript-requests/${id}/`;
    const reviewed = await json(s.office,path + 'review/',{}), command = {operation_id:reviewed.operation_id,revision:reviewed.revision,
        review_token:reviewed.review_token,layout_code:reviewed.layout.code,release_reviewed:true};
    const document = await json(s.office,path + 'prepare/',command,staff,201), base = path + `documents/${document.id}/`;
    return {base,bytes:await artifacts(s,base)};
}

test('real credential pages recover locally and preserve original eligibility and transcript bytes after correction and revocation',async ({page}) => {
    test.setTimeout(240000); const s = await setup(page), c = s.candidates[0], office = s.office, errors = [];
    for (const p of [page,office,s.other]) p.on('pageerror',e => errors.push(e.message));
    await recordedEligibilityPages(s); const before = await facts(page);
    await office.route('**' + c.base,route => route.fulfill({status:503,json:{error:'Fictional interrupted graduation source.'}}),{times:1});
    await record(s); await expect(button(office,'Retry graduation record')).toBeVisible();
    await button(office,'Retry graduation record').click(); await expect(button(office,'Review conferral')).toBeVisible();
    const path = c.base + 'history/', reads = []; let lose = true;
    await office.route('**' + path,async route => {
        const command = payload(route.request()); reads.push(command); const response = await route.fetch(); expect(response.status()).toBe(200);
        const page = await response.json();
        expect(page.cursor).toBe(command.cursor);
        expect(JSON.stringify(page)).not.toContain('confidential verified');
        if (lose && command.cursor) {lose = false;return route.abort('failed');}
        return route.fulfill({response});
    });
    await button(office,'Credential decision history').click(); await expect(body(office)).toContainText('History page 1 · Entries through 12');
    await button(office,'More decisions').click(); await expect(button(office,'Retry credential history page')).toBeVisible();
    await expect(body(office)).toContainText('History page 1'); await button(office,'Retry credential history page').press('Enter');
    await expect(body(office)).toContainText('History page 2'); expect(reads.at(-1)).toEqual(reads.at(-2)); const frozen = reads.at(-1);
    expect(await facts(page)).toEqual(before); await button(office,'Close credential history').click();
    await button(office,'Review conferral').click(); await body(office).getByLabel('Reason and supporting evidence',{exact:false}).fill(reason);
    await button(office,'Review decision').click(); const conferred = await recover(s,c.base + 'confirm/','Confirm decision',c.base,true);
    const original = await prepareOriginal(s,page); expect(original.bytes.html.toString()).toContain(c.title);
    for (const [action,request] of [['correct',{title:'Fictional corrected certificate after frozen history',honors:'Fictional distinction'}],['revoke',{}]]) {
        const reviewed = await json(office,c.base + 'review/',{action,request,reason}); await json(office,c.base + 'confirm/',reviewed);
    }
    const final = await facts(page), old = await json(office,path,frozen);
    expect(old).toMatchObject({cursor:frozen.cursor,through_version:12,current_version:15}); expect(old.items.every(row => row.action === 'eligibility')).toBe(true);
    expect(await json(office,c.base + 'confirm/',conferred.command)).toEqual(conferred.receipt);
    expect((await json(office,c.base)).credential).toBeNull(); await unchanged(s,page); expect(await artifacts(s,original.base)).toEqual(original.bytes);
    await page.goto('/portal/student/progress/'); const ownerPath = c.base.replace('/sis/','/portal/api/');
    await page.route('**' + ownerPath,route => route.fulfill({status:503,json:{error:'Fictional interrupted owner credential read.'}}),{times:1});
    await page.getByRole('button',{name:'Graduation & credentials',exact:true}).click(); await expect(page.getByRole('button',{name:'Retry graduation record',exact:true})).toBeEnabled();
    await page.getByRole('button',{name:'Retry graduation record',exact:true}).press('Enter'); await expect(page.locator('main')).toContainText('No current credential');
    await expect(page.locator('main')).toContainText('A previous award remains in credential decision history');
    await page.getByRole('button',{name:'Credential decision history',exact:true}).click(); await page.getByRole('button',{name:'More decisions',exact:true}).click();
    await expect(page.getByRole('heading',{name:'Credential revoked',exact:true})).toBeVisible();
    await page.getByRole('button',{name:'Previous credential history page',exact:true}).click();
    await page.getByRole('button',{name:'View recorded evaluation',exact:true}).first().click();
    await expect(page.getByRole('heading',{name:'Recorded graduation evaluation',exact:true})).toBeVisible();
    await expect(page.locator('main')).toContainText(`Credential title: ${c.title}`); await expect(page.locator('main')).not.toContainText('confidential verified');
    expect((await s.other.request.get(ownerPath,{headers:{Accept:'application/json',...peer}})).status()).toBe(403);
    expect((await post(office,path,frozen,{...staff,'X-CSRF-Token':''})).status()).toBe(403);
    expect(await facts(page)).toEqual(final); expect(errors).toEqual([]);
});

test('real student-read duty loss retires an accepted credential page while its owner retains the recorded award',async ({page}) => {
    test.setTimeout(180000); const s = await setup(page), c = s.candidates[0], office = s.office, errors = [];
    office.on('pageerror',e => errors.push(e.message));
    const reviewed = await json(office,c.base + 'review/',{action:'confer',request:{},reason}); await json(office,c.base + 'confirm/',reviewed);
    const before = await facts(page); await record(s); await button(office,'Credential decision history').click();
    await expect(button(office,'Refresh accepted credential history page')).toBeVisible();
    let arrive, release; const held = new Promise(resolve => {arrive = resolve;}), gate = new Promise(resolve => {release = resolve;});
    await office.route('**' + c.base + 'history/',async route => {
        const response = await route.fetch(); expect(response.status()).toBe(200); arrive(); await gate; return route.fulfill({response});
    });
    await button(office,'Refresh accepted credential history page').click(); await held;
    await page.request.post('/fixture/specialization-authority/?read=1');
    await button(office,'Refresh graduation record').click(); await expect(body(office)).toContainText('Private workflow details have been cleared');
    const replied = office.waitForResponse(r => r.url().endsWith(c.base + 'history/') && r.status() === 200); release(); await replied;
    await expect(office.locator('[data-graduation-current], [data-graduation-history]')).toHaveCount(0);
    await expect(body(office)).not.toContainText(c.title);
    await json(office,c.base,undefined,staff,403); await json(office,c.base + 'history/',{cursor:null},staff,403);
    const current = await json(page,c.base.replace('/sis/','/portal/api/'),undefined,{}); expect(current.credential.proposal.title).toBe(c.title);
    const history = await json(page,c.base.replace('/sis/','/portal/api/') + 'history/',{cursor:null},{}); expect(history.items.at(-1).action).toBe('confer');
    expect(await facts(page)).toEqual(before); expect(errors).toEqual([]);
});

test('eleven genuine candidates support cross-page selection exact recovery selected returns and only the two chosen conferrals',async ({page}) => {
    test.setTimeout(300000); const s = await setup(page,true), office = s.office, errors = [];
    for (const p of [page,s.other,office]) p.on('pageerror',e => errors.push(e.message));
    const reads = [], path = '/sis/graduation-conferral/page/'; let lose = true, first, last;
    await office.route('**' + path,async route => {
        const command = payload(route.request()); reads.push(command);
        const response = await route.fetch(); expect(response.status()).toBe(200);
        const result = await response.json();
        if (!command.after) first ||= result.items[0]; else last ||= result.items[0];
        expect(JSON.stringify(result)).not.toContain('confidential verified');
        if (command.after && lose) {lose = false;return route.abort('failed');}
        return route.fulfill({response});
    });
    await record(s); await button(office,'Group conferral queue').click();
    await expect(body(office).getByRole('checkbox')).toHaveCount(10);
    await office.locator(`[data-conferral-candidate="${first.pursuit_id}"]`).check();
    const raw = '  Fictional private ceremony selection across two pages.\nRetain the exact working reason.  ';
    await body(office).getByLabel('Reason and supporting evidence',{exact:false}).fill(raw);
    await button(office,'Next candidates').click(); await expect(button(office,'Retry conferral candidate page')).toBeVisible();
    await expect(body(office).getByRole('checkbox')).toHaveCount(10);
    await expect(body(office).getByLabel('Reason and supporting evidence',{exact:false})).toHaveValue(raw);
    await button(office,'Retry conferral candidate page').press('Enter'); await expect(body(office).getByRole('checkbox')).toHaveCount(1);
    expect(reads.at(-1)).toEqual(reads.at(-2)); const accepted = reads.at(-1);
    const shortlisted = body(office).getByRole('region', { name: 'Selected candidates' })
        .getByRole('button', { name: /^Check directory privacy for / });
    await shortlisted.press('Enter');
    await expect(body(office).getByRole('region', { name: 'Student directory privacy' }))
        .toContainText(first.student_number);
    await button(office, 'Close privacy notice').press('Enter');
    await expect(shortlisted).toBeFocused();
    await office.locator(`[data-conferral-candidate="${last.pursuit_id}"]`).check();
    await expect(body(office)).toContainText('Selected for review: 2 of 10');
    await button(office,'Credential details').click(); await expect(button(office,'Back to conferral queue')).toBeVisible();
    await button(office,'Back to conferral queue').click();
    await expect(office.locator(`[data-conferral-details="${last.pursuit_id}"]`)).toBeFocused(); expect(reads.at(-1)).toEqual(accepted);
    await expect(office.locator(`[data-conferral-candidate="${last.pursuit_id}"]`)).toBeChecked();
    await expect(body(office).getByLabel('Reason and supporting evidence',{exact:false})).toHaveValue(raw);
    await button(office,'Previous candidates').click(); await expect(body(office).getByRole('checkbox')).toHaveCount(10);
    await expect(office.locator(`[data-conferral-candidate="${first.pursuit_id}"]`)).toBeChecked();
    await button(office,'Next candidates').click(); await expect(body(office).getByRole('checkbox')).toHaveCount(1);
    const before = await facts(page); await button(office,'Review selected conferrals').click();
    await expect(button(office,'Confer selected group')).toBeVisible();
    const conferred = await recover(s,'/sis/graduation-conferral/confirm/','Confer selected group',path,true);
    expect(conferred.command.reviews.map(r => r.pursuit_id).sort()).toEqual([first.pursuit_id,last.pursuit_id].sort());
    expect(conferred.receipt.items).toHaveLength(2); await expect(body(office)).toContainText('Candidate page 2');
    await expect(body(office).getByRole('checkbox')).toHaveCount(0); await expect(body(office)).toContainText('Selected for review: 0 of 10');
    expect(preserved(await facts(page))).toEqual(preserved(before));
    for (const c of s.candidates) {
        const current = await json(office,c.base), chosen = [first.pursuit_id,last.pursuit_id].includes(c.pursuit);
        expect(current.credential !== null).toBe(chosen);
        expect((await json(office,`/sis/students/${c.student}/programs/`,{})).items[0].status).toBe(chosen ? 'closed' : 'active');
    }
    const selected = s.candidates.find(c => c.pursuit === first.pursuit_id);
    for (const [action,request] of [['correct',{title:'Fictional later corrected ceremony award',honors:''}],['revoke',{}]]) {
        const reviewed = await json(office,selected.base + 'review/',{action,request,reason}); await json(office,selected.base + 'confirm/',reviewed);
    }
    const final = await facts(page);
    expect(await json(office,'/sis/graduation-conferral/confirm/',conferred.command)).toEqual(conferred.receipt);
    expect((await json(office,selected.base)).credential).toBeNull();
    expect((await json(office,s.candidates.find(c => c.pursuit === last.pursuit_id).base)).credential).not.toBeNull();
    expect(await facts(page)).toEqual(final); await unchanged(s,page); expect(errors).toEqual([]);
});
