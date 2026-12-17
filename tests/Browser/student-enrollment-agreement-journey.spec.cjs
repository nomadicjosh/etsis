const {test,expect} = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const {start,facts,post,register} = require('./student-workflows-helpers.cjs');
const {recordAction} = require('./support/workspace-actions.cjs');
const staff = {'X-Fictional-Staff':'1'}, body = page => page.locator('#drawer-body, #campus-dialog-body').filter({visible:true});
const b = (page,name) => body(page).getByRole('button',{name,exact:true});
const reason = 'Fictional confidential institution-approved enrollment agreement decision.';
const terms = 'Fictional exact enrollment terms.\nNo charge is created by signing. Plain-text institutional agreement.';
const consent = 'Fictional consent: use electronic records for this agreement only. A modern browser can read and save HTML or PDF.';
const paper = 'Fictional registrar: request paper or alternative signing and withdraw electronic delivery consent before signing. No paper-copy fee.';
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
async function json(page,path,data,headers = staff,status = 200) {
    const response = data === undefined ? await page.request.get(path,{headers}) : await post(page,path,data,headers);
    expect(response.status(),path).toBe(status);expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();return response.json();
}
async function setup(page) {
    const ids = await start(page,'?enrollment_agreement=1'), office = await page.context().newPage();await office.setExtraHTTPHeaders(staff);
    const errors = [];for (const p of [page,office]) p.on('pageerror',error => errors.push(error.message));
    await office.goto('/admin/workspace/students/');await office.locator('#directory-search').fill('Fictional');await office.locator('#directory-search').press('Enter');
    expect(await office.locator('#workspace-config').evaluate(el => JSON.parse(el.textContent).permissions.includes('sis:agreements:read'))).toBe(true);
    await office.getByRole('button',{name:'Fictional Browser Student',exact:true}).click();
    await expect(office.locator('#record-drawer')).toBeVisible();expect(errors).toEqual([]);await recordAction(office,'Enrollment agreements');
    return {ids,office,errors};
}
async function publication(s,title = 'Fictional enrollment agreement') {
    const p = s.office;await b(p,'Agreement publications').click();await b(p,'Publish enrollment agreement terms').click();
    await expect(p.getByRole('region',{name:'Student directory privacy',exact:true})).toHaveCount(0);
    for (const [label,value] of [['Agreement title',title],['Exact agreement terms',terms],
        ['Electronic records consent and access requirements',consent],['Paper-copy, alternative-signing and consent-withdrawal instructions',paper],
        ['Private reason for this agreement decision',reason]]) await body(p).getByLabel(label,{exact:true}).fill(value);
    const response = p.waitForResponse(r => r.url().endsWith('/sis/agreements/review/'));
    await b(p,'Review agreement decision').click();expect((await response).status()).toBe(200);await b(p,'Confirm agreement decision').click();
    await expect(body(p)).toContainText(title);await b(p,'Back').click();
}
async function assign(s,deadline = null,term = s.ids.term,version = 1,retryTerm = false) {
    const p = s.office;await b(p,'Assign enrollment agreement').click();
    const options = body(p).getByLabel('Published agreement',{exact:true}).locator('option');await expect(options).toHaveCount(2);
    await expect(options.last()).toContainText(`Published version ${version}`);
    const value = await options.last().getAttribute('value');await body(p).getByLabel('Published agreement',{exact:true}).selectOption(value);
    if (retryTerm) {
        await body(p).getByLabel('Private reason for this agreement decision',{exact:true}).fill(reason);
        await b(p,'Retry choices for Agreement term').press('Enter');
        await expect(body(p).getByLabel('Published agreement',{exact:true})).toHaveValue(value);
        await expect(body(p).getByLabel('Private reason for this agreement decision',{exact:true})).toHaveValue(reason);
    }
    await body(p).getByLabel('Agreement term',{exact:true}).selectOption(term);
    if (deadline) await body(p).getByLabel('Signing deadline (optional)',{exact:true}).fill(deadline);
    await body(p).getByLabel('Private reason for this agreement decision',{exact:true}).fill(reason);
    await b(p,'Review agreement decision').click();await expect(body(p)).toContainText(`Published version ${version}`);
    const result = p.waitForResponse(r => r.url().endsWith('/sis/agreements/confirm/'));
    await b(p,'Confirm agreement decision').click();const receipt = await (await result).json();await expect(body(p)).toContainText('Awaiting your decision');return receipt;
}
async function owner(page) {
    await page.goto('/portal/student/agreements/');
    await page.getByRole('button',{name:/^Review agreement and respond/}).click();
    await expect(body(page)).toContainText(terms);
}
async function sign(page) {
    await b(page,'Sign enrollment agreement').click();await body(page).getByLabel('Type your name as your electronic signature',{exact:true}).fill('Fictional Browser Student');
    for (const label of ['I consent to electronic records and signatures under the displayed disclosures',
        'I intend my typed name to sign these exact enrollment terms','I can access and retain a copy of these terms and the signed record'])
        await body(page).getByLabel(label,{exact:true}).check();
    await b(page,'Review agreement decision').click();await expect(b(page,'Confirm agreement decision')).toBeVisible();
}
test('published enrollment terms reach the actual owner, recover signing, retain original copies and precede charged registration',async ({page}) => {
    test.setTimeout(180000);const s = await setup(page);
    await page.goto('/portal/student/agreements/');
    const privacyPath = '/portal/api/directory-privacy/';
    const choice = await json(page,privacyPath,undefined,{});
    const election = Object.fromEntries(['person_id','student_id','operation_id','identity_version','version','legacy_revision']
        .map(key => [key,choice[key]]));
    await json(page,privacyPath,{...election,action:'requested',confirmed:true},{});
    await publication(s);const assigned = await assign(s), before = await facts(page);
    const privacy = s.office.getByRole('region',{name:'Student directory privacy',exact:true});
    await expect(privacy).toContainText('FERPA directory restriction recorded');
    await b(s.office,'Back').click();await b(s.office,'Agreement publications').click();
    await b(s.office,'Revise agreement publication').click();
    const revisedTerms = 'Fictional revised terms for future assignments only.';
    await body(s.office).getByLabel('Exact agreement terms',{exact:true}).fill(revisedTerms);
    await body(s.office).getByLabel('Private reason for this agreement decision',{exact:true}).fill(reason);
    const reviewed = s.office.waitForResponse(r => r.url().endsWith('/sis/agreements/review/'));
    await b(s.office,'Review agreement decision').click();const revision = (await (await reviewed).json()).command;
    let revisionReads = 0, revisionWrites = 0;
    await s.office.route('**/sis/agreements/confirm/',route => {revisionWrites++;return route.continue();});
    await s.office.route(`**/sis/agreements/templates/${revision.id}/`,route => {
        if (++revisionReads === 1) return route.fulfill({status:503,json:{error:'Fictional unavailable publication read.'}});
        return route.continue();
    });
    await b(s.office,'Confirm agreement decision').click();await b(s.office,'Retry agreement read').press('Enter');
    await expect(b(s.office,'Revise agreement publication')).toBeVisible();expect(revisionWrites).toBe(1);expect(revisionReads).toBe(2);
    expect((await json(s.office,`/sis/agreements/templates/${revision.id}/`)).definition.body).toBe(revisedTerms);
    await owner(page);await expect(body(page).locator('script')).toHaveCount(0);await expect(body(page)).not.toContainText(revisedTerms);await sign(page);
    let command,receipt,attempts = 0,interrupt = false;
    await page.route('**/portal/api/agreements/confirm/',async route => {
        const value = payload(route.request());if (++attempts === 1) {
            command = value;const response = await route.fetch();expect(response.status()).toBe(200);receipt = await response.json();interrupt = true;return route.fulfill({response});
        }
        expect(value).toEqual(command);await route.continue();
    });
    await page.route(`**/portal/api/agreements/${assigned.id}/`,async route => {
        if (interrupt) {interrupt = false;return route.fulfill({status:409,json:{error:'Fictional unavailable current agreement read.'}});}
        await route.continue();
    });
    await b(page,'Confirm agreement decision').click();const retry = b(page,'Retry agreement read');await expect(retry).toBeEnabled();
    await expect(body(page).getByLabel('Type your name as your electronic signature',{exact:true})).toBeDisabled();
    await page.keyboard.press('Escape');await page.locator('#campus-dialog [data-bs-dismiss="modal"]').click();await expect(page.locator('#campus-dialog')).toBeVisible();
    await retry.press('Enter');await expect(body(page)).toContainText('Electronically signed');expect(attempts).toBe(1);
    const htmlPath = `/portal/api/agreements/${assigned.id}/copy/html/`, pdfPath = htmlPath.replace('/html/','/pdf/');
    const htmlResponse = await page.request.get(htmlPath), html = await htmlResponse.text(), pdf = await (await page.request.get(pdfPath)).body();
    expect(htmlResponse.headers()['content-disposition']).toContain('attachment');expect(html).toContain(terms);
    expect(pdf.subarray(0,5).toString()).toBe('%PDF-');expect((await facts(page)).financial_digest).toBe(before.financial_digest);
    for (const [path,bytes] of [[htmlPath,Buffer.from(html)],[pdfPath,pdf]]) {
        const staffCopy = await s.office.request.get(path.replace('/portal/api/','/sis/'),{headers:staff});
        expect(staffCopy.status()).toBe(200);
        expect(staffCopy.headers()['cache-control']).toContain('no-store');
        expect(staffCopy.headers()['phpdebugbar-id']).toBeUndefined();
        expect(await staffCopy.body()).toEqual(bytes);
        expect(bytes.includes('FERPA directory restriction recorded')).toBe(false);
    }
    await page.setViewportSize({width:320,height:1000});await page.locator('html').evaluate(el => el.style.setProperty('font-size','200%','important'));
    expect((await new AxeBuilder({page}).include('#campus-dialog').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);
    expect(await body(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);await page.screenshot({path:'/tmp/etsis-enrollment-agreement-signed-phone.png'});
    await b(page,'Back').click();
    await expect(page.getByRole('button',{name:/^View agreement and signed copies/})).toBeFocused();
    await register(page);const enrolled = await facts(page);expect(enrolled).toMatchObject({persons:2,students:1,credits:1,balance_minor:10000});
    await page.unroute('**/portal/api/agreements/confirm/');
    expect(await json(page,'/portal/api/agreements/confirm/',command,{})).toEqual(receipt);
    expect(await (await page.request.get(htmlPath)).text()).toBe(html);expect(await (await page.request.get(pdfPath)).body()).toEqual(pdf);
    await s.office.unroute('**/sis/agreements/confirm/');
    await b(s.office,'Back').click();
    const termReads = [];
    await s.office.route('**/sis/agreements/terms/', route => {
        termReads.push(route.request().url());
        return termReads.length === 1
            ? route.fulfill({status:409,json:{error:'Fictional unavailable term choices.'}}) : route.continue();
    });
    const next = await assign(s, null, s.ids.agreement_next_term, 2, true);
    expect(termReads).toHaveLength(2);
    expect(termReads[0]).toBe(termReads[1]);
    await page.goto('/portal/student/agreements/');
    await page.getByRole('button',{name:/^Review agreement and respond.*2027SP/}).click();
    await expect(body(page)).toContainText(revisedTerms);
    await expect(body(page)).toContainText('Published version 2');
    await sign(page);
    await b(page,'Confirm agreement decision').click();
    await expect(body(page)).toContainText('Electronically signed');
    const newHtml = await (await page.request.get(`/portal/api/agreements/${next.id}/copy/html/`)).text();
    expect(newHtml).toContain(revisedTerms);
    expect(newHtml).not.toContain(terms);
    const third = await json(s.office, '/sis/agreements/review/', {
        action: 'publish', id: revision.id, version: 2, reason,
        input: { title: 'Fictional enrollment agreement', body: 'Fictional third publication.',
            consent, paper_instructions: paper, active: true },
    });
    const republished = await json(s.office, '/sis/agreements/confirm/', { command: third.command });
    expect(republished.version).toBe(3);
    const futureAssignment = {action:'assign', id:null, version:0, reason,
        input:{student_id:s.ids.student, term_id:s.ids.agreement_next_term, template_id:revision.id, deadline:null, replaces_id:null}};
    const openAssignment = await json(s.office, '/sis/agreements/review/', futureAssignment);
    await b(s.office,'Back').click();
    await b(s.office,'Agreement publications').click();
    await b(s.office,'Revise agreement publication').click();
    await body(s.office).getByLabel('Available for new assignments',{exact:true}).uncheck();
    await body(s.office).getByLabel('Private reason for this agreement decision',{exact:true}).fill(reason);
    let retirement, retirementWrites = 0;
    await s.office.route('**/sis/agreements/confirm/', async route => {
        const command = payload(route.request()).command;
        if (++retirementWrites === 1) {
            retirement = command;
            expect(command.input.active).toBe(false);
            const accepted = await route.fetch();
            expect(accepted.status()).toBe(200);
            return route.abort('failed');
        }
        expect(command).toEqual(retirement);
        return route.continue();
    });
    await b(s.office,'Review agreement decision').click();
    await expect(body(s.office)).toContainText('Retired for new assignments. Existing agreements are unchanged.');
    await b(s.office,'Confirm agreement decision').click();
    await b(s.office,'Retry original request').press('Enter');
    await expect(b(s.office,'Revise agreement publication')).toBeVisible();
    await expect(body(s.office)).toContainText('Published version 4');
    await expect(body(s.office)).toContainText('Retired for new assignments. Existing agreements are unchanged.');
    expect(retirementWrites).toBe(2);
    await s.office.unroute('**/sis/agreements/confirm/');
    await b(s.office,'Back').click();
    await b(s.office,'Assign enrollment agreement').click();
    await expect(body(s.office)).toContainText('No published agreements are available for new assignments.');
    await expect(body(s.office).getByLabel('Published agreement',{exact:true}).locator('option')).toHaveCount(1);
    await json(s.office, '/sis/agreements/review/', futureAssignment,staff,409);
    await json(s.office, '/sis/agreements/confirm/', {command:openAssignment.command},staff,409);
    expect(await (await page.request.get(htmlPath)).text()).toBe(html);
    expect(await (await page.request.get(pdfPath)).body()).toEqual(pdf);
    expect(await (await page.request.get(`/portal/api/agreements/${next.id}/copy/html/`)).text()).toBe(newHtml);
    const latest = await json(s.office,`/sis/agreements/${assigned.id}/`), withdrawn = await json(s.office,'/sis/agreements/review/',{
        action:'withdraw',id:assigned.id,version:latest.version,input:{},reason});await json(s.office,'/sis/agreements/confirm/',{command:withdrawn.command});
    expect((await json(page,`/portal/api/agreements/${assigned.id}/`,undefined,{})).definition.status).toBe('withdrawn');
    expect(await json(page,'/portal/api/agreements/confirm/',command,{})).toEqual(receipt);
    expect(await (await page.request.get(htmlPath)).text()).toBe(html);expect(await (await page.request.get(pdfPath)).body()).toEqual(pdf);
    await json(page,`/portal/api/agreements/${assigned.id}/`,undefined,{'X-Fictional-Outsider':'1'},403);
    expect((await post(page,'/portal/api/agreements/confirm/',command,{'X-CSRF-Token':''})).status()).toBe(403);
    const final = await facts(page);expect(final.financial_digest).toBe(enrolled.financial_digest);expect(final.credit_id).toBe(enrolled.credit_id);expect(s.errors).toEqual([]);
});
test('a decline and a separately assigned replacement preserve original terms and refuse a staff signature proxy',async ({page}) => {
    test.setTimeout(180000);const s = await setup(page);await publication(s);const original = await assign(s);await owner(page);
    await b(page,'Decline agreement').click();await body(page).getByLabel('I confirm that I want to decline this agreement',{exact:true}).check();
    await b(page,'Review agreement decision').click();
    let declineCommand, declineReceipt, writes = 0, readUnavailable = true;
    await page.route('**/portal/api/agreements/confirm/',async route => {
        writes++;const command = payload(route.request());const response = await route.fetch();expect(response.status()).toBe(200);
        if (writes === 1) {
            declineCommand = command;declineReceipt = await response.json();
            return route.fulfill({status:503,json:{error:'Fictional lost decline reply.'}});
        }
        expect(command).toEqual(declineCommand);expect(await response.json()).toEqual(declineReceipt);
        await route.fulfill({response});
    });
    await page.route(`**/portal/api/agreements/${original.id}/`,async route => {
        if (readUnavailable) return route.fulfill({status:503,json:{error:'Fictional unavailable current decline read.'}});
        await route.continue();
    });
    await b(page,'Confirm agreement decision').click();await expect(b(page,'Retry original request')).toBeEnabled();
    await b(page,'Retry original request').press('Enter');await expect(b(page,'Retry agreement read')).toBeEnabled();
    const current = await json(s.office,`/sis/agreements/${original.id}/`);expect(current.definition.status).toBe('declined');
    await json(s.office,'/sis/agreements/review/',{action:'sign',id:original.id,version:current.version,input:{name:'Fictional Staff Proxy',
        consented:true,intended:true,copy_acknowledged:true},reason},staff,403);
    const withdrawal = await json(s.office,'/sis/agreements/review/',{action:'withdraw',id:original.id,version:current.version,input:{},reason});
    await json(s.office,'/sis/agreements/confirm/',{command:withdrawal.command});
    readUnavailable = false;await b(page,'Retry agreement read').press('Enter');
    await expect(body(page)).toContainText('Assignment withdrawn');await expect(body(page)).toContainText('Declined');
    expect(writes).toBe(2);
    await page.unroute('**/portal/api/agreements/confirm/');
    expect(await json(page,'/portal/api/agreements/confirm/',declineCommand,{})).toEqual(declineReceipt);
    await s.office.reload();await s.office.locator('#directory-search').fill('Fictional');await s.office.locator('#directory-search').press('Enter');await s.office.getByRole('button',{name:'Fictional Browser Student',exact:true}).click();await recordAction(s.office,'Enrollment agreements');
    let replacementTermReads = 0;
    await s.office.route('**/sis/agreements/terms/',route => {replacementTermReads++;return route.continue();});
    await b(s.office,'Read agreement').click();await b(s.office,'Assign replacement agreement').click();
    const choice = body(s.office).getByLabel('Published agreement',{exact:true});await expect(choice.locator('option')).toHaveCount(2);await choice.selectOption(await choice.locator('option').last().getAttribute('value'));
    await expect(body(s.office)).toContainText('Replacement term: 2026FA');
    await expect(body(s.office).getByLabel('Agreement term',{exact:true})).toHaveCount(0);
    await body(s.office).getByLabel('Private reason for this agreement decision',{exact:true}).fill(reason);
    const reviewed = s.office.waitForResponse(r => r.url().endsWith('/sis/agreements/review/'));
    await b(s.office,'Review agreement decision').click();const response = await reviewed;expect(response.status(),await response.text()).toBe(200);
    const command = (await response.json()).command;
    expect(command.input).toMatchObject({term_id:s.ids.term,replaces_id:original.id});
    expect(replacementTermReads).toBe(0);
    const duplicateReview = {action:'assign',id:null,version:0,input:command.input,reason};
    const competitor = (await json(s.office,'/sis/agreements/review/',duplicateReview)).command;
    expect(competitor.id).not.toBe(command.id);
    const replacementId = command.id;let replacementWrites = 0,replacementReads = 0;
    await s.office.route('**/sis/agreements/confirm/',route => {replacementWrites++;return route.continue();});
    await s.office.route(`**/sis/agreements/${replacementId}/`,route => {
        if (++replacementReads === 1) return route.fulfill({status:503,json:{error:'Fictional unavailable replacement read.'}});
        return route.continue();
    });
    await b(s.office,'Confirm agreement decision').click();await b(s.office,'Retry agreement read').press('Enter');
    await expect(body(s.office)).toContainText('Awaiting your decision');
    expect(replacementWrites).toBe(1);expect(replacementReads).toBe(2);
    await json(s.office,'/sis/agreements/confirm/',{command:competitor},staff,409);
    await json(s.office,'/sis/agreements/review/',duplicateReview,staff,409);
    expect(await json(s.office,'/sis/agreements/confirm/',{command})).toMatchObject({id:command.id,status:'pending'});
    await b(s.office,'Back').press('Enter');
    await expect(b(s.office,'Assign replacement agreement')).toHaveCount(0);
    const recorded = b(s.office,'View recorded replacement agreement');
    await expect(recorded).toBeEnabled();
    await s.office.route(`**/sis/agreements/${replacementId}/`, route => route.fulfill({status:503}),{times:1});
    await recorded.press('Enter');
    await expect(body(s.office).getByRole('alert')).toBeFocused();
    await b(s.office,'Retry agreement read').press('Enter');
    await expect(body(s.office)).toContainText('Awaiting your decision');
    await expect(b(s.office,'Back to withdrawn agreement')).toBeFocused();
    await b(s.office,'Back to withdrawn agreement').press('Enter');
    await expect(recorded).toBeFocused();
    await s.office.route(`**/sis/agreements/${replacementId}/`,async route => {
        const response = await route.fetch();
        const record = await response.json();
        record.definition.replaces_id = null;
        return route.fulfill({response,json:record});
    },{times:1});
    await recorded.press('Enter');
    await expect(body(s.office).getByRole('alert').filter({hasText:/Private workflow details have been cleared/})).toBeVisible();
    await expect(body(s.office).getByRole('link',{name:'Save accessible HTML copy'})).toHaveCount(0);
    const pageData = await json(page,`/portal/api/students/${s.ids.student}/agreements/`,undefined,{});expect(pageData.items).toHaveLength(2);
    const replacement = pageData.items.find(row => row.id !== original.id);expect(replacement.status).toBe('pending');
    const detail = await json(page,`/portal/api/agreements/${replacement.id}/`,undefined,{});expect(detail.definition.replaces_id).toBe(original.id);expect(detail.definition.signature).toBeNull();
    expect(await json(page,`/portal/api/agreements/${original.id}/`,undefined,{})).toHaveProperty('replacement_id', replacement.id);
    await page.goto('/portal/student/agreements/');
    await page.getByRole('button', { name: /^View recorded agreement/ }).press('Enter');
    const ownerReplacement = b(page, 'View recorded replacement agreement');
    await expect(ownerReplacement).toBeEnabled();
    await page.route(`**/portal/api/agreements/${replacement.id}/`, route => route.fulfill({ status: 503 }), { times: 1 });
    await ownerReplacement.press('Enter');
    await expect(body(page).getByRole('alert')).toBeFocused();
    await b(page, 'Retry agreement read').press('Enter');
    await expect(b(page, 'Sign enrollment agreement')).toBeVisible();
    await b(page, 'Back to withdrawn agreement').press('Enter');
    await expect(ownerReplacement).toBeFocused();
    await owner(page);
    const oldPath = `/portal/api/agreements/${original.id}/`;
    await page.route('**' + oldPath,route => route.fulfill({status:409,json:{error:'Fictional unavailable original read.'}}),{times:1});
    await b(page,'View original withdrawn agreement').press('Enter');
    await expect(body(page).getByRole('alert')).toBeFocused();
    await b(page,'Retry agreement read').press('Enter');
    await expect(body(page)).toContainText('Assignment withdrawn');
    await expect(b(page,'Sign enrollment agreement')).toHaveCount(0);
    await expect(body(page).getByRole('link',{name:'Save accessible HTML copy'})).toHaveAttribute('href',oldPath + 'copy/html/');
    await b(page,'Back to replacement agreement').press('Enter');
    await expect(b(page,'View original withdrawn agreement')).toBeFocused();
    await expect(b(page,'Sign enrollment agreement')).toBeEnabled();
    await page.route('**' + oldPath, async route => {
        const response = await route.fetch();
        const record = await response.json();
        record.definition.term_id = s.ids.agreement_next_term;
        return route.fulfill({response,json:record});
    },{times:1});
    await b(page,'View original withdrawn agreement').press('Enter');
    await expect(body(page).getByRole('alert').filter({hasText:/Private workflow details have been cleared/})).toBeVisible();
    await expect(body(page).getByRole('link',{name:'Save accessible HTML copy'})).toHaveCount(0);
    const before = await facts(page);await register(page);const after = await facts(page);expect(after.persons).toBe(before.persons);expect(after.students).toBe(before.students);expect(after.credits).toBe(1);
    expect(s.errors).toEqual([]);
});

test('campus agreements use only owner context and guide a student when the signing deadline passes',async ({page}) => {
    test.setTimeout(180000);const s = await setup(page);
    await page.goto('/portal/student/');
    const link = page.locator('.campus-service-grid').getByRole('link',{name:/Enrollment agreements/});
    await expect(link).toBeVisible();
    let fail = true; const contextReads = [], overviewReads = [];
    page.on('request',request => {if (new URL(request.url()).pathname === '/portal/api/me/') overviewReads.push(request.url());});
    await page.route(/\/portal\/api\/agreements\/(?:\?.*)?$/,route => {
        contextReads.push(new URL(route.request().url()).search);
        if (fail) {fail = false;return route.fulfill({status:503,json:{error:'Fictional private failed source.'}});}
        return route.continue();
    });
    await link.click();
    const main = page.locator('#campus-service-content');
    await main.getByRole('button',{name:'Retry agreement read',exact:true}).press('Enter');
    await expect(main).toContainText('No enrollment agreements on this page.');
    expect(contextReads).toEqual(['','']);expect(overviewReads).toEqual([]);
    await publication(s);const assigned = await assign(s,'2026-08-10');
    await main.getByRole('button',{name:'Refresh agreements',exact:true}).click();
    await expect(main).toContainText('Sign by · 2026-08-10');
    await expect(main.getByRole('button',{name:/^Review agreement and respond/})).toBeVisible();
    const before = await facts(page);
    expect((await page.request.post('/fixture/advance/?phase=withdrawal')).ok()).toBe(true);
    await main.getByRole('button',{name:/^Review agreement and respond/}).press('Enter');
    await expect(body(page)).toContainText('Signing deadline passed');
    await expect(b(page,'Sign enrollment agreement')).toHaveCount(0);
    await expect(b(page,'Decline agreement')).toHaveCount(0);
    await expect(body(page)).toContainText(terms);
    const copy = await page.request.get(`/portal/api/agreements/${assigned.id}/copy/html/`);
    expect(copy.ok()).toBe(true);expect(await copy.text()).toContain(terms);
    await b(page,'Back').press('Enter');
    await expect(main.getByRole('button',{name:/^View recorded agreement/})).toBeFocused();
    await expect(main).toContainText('Signing deadline passed');
    const context = await json(page,'/portal/api/agreements/',undefined,{});
    expect(Object.keys(context.items[0]).sort()).toEqual(['deadline','id','next_action','status','term_label','title','version']);
    expect(context.items[0]).toMatchObject({id:assigned.id,status:'pending',next_action:'deadline_passed'});
    const outsider = await page.request.get('/portal/api/agreements/',{headers:{'X-Fictional-Outsider':'1'}});
    expect(outsider.status()).toBe(403);
    expect(await outsider.text()).not.toContain(assigned.id);
    expect(await facts(page)).toMatchObject({financial_digest:before.financial_digest,credits:before.credits});
    expect(overviewReads).toEqual([]);expect(s.errors).toEqual([]);
});

test('staff refresh stale replacement forms into the exact recorded agreement without resubmitting',async ({page}) => {
    test.setTimeout(120000);
    const s = await setup(page);
    await publication(s);
    const original = await assign(s);
    const withdrawal = await json(s.office,'/sis/agreements/review/',{
        action:'withdraw',id:original.id,version:original.version,input:{},reason});
    await json(s.office,'/sis/agreements/confirm/',{command:withdrawal.command});
    const other = await page.context().newPage();
    await other.setExtraHTTPHeaders(staff);
    async function prepare(tab) {
        await tab.goto('/admin/workspace/students/');
        await tab.locator('#directory-search').fill('Fictional');
        await tab.locator('#directory-search').press('Enter');
        await tab.getByRole('button',{name:'Fictional Browser Student',exact:true}).click();
        await recordAction(tab,'Enrollment agreements');
        await b(tab,'Read agreement').click();
        await b(tab,'Assign replacement agreement').click();
        const choices = body(tab).getByLabel('Published agreement',{exact:true});
        await expect(choices.locator('option')).toHaveCount(2);
        await choices.selectOption(await choices.locator('option').last().getAttribute('value'));
        await body(tab).getByLabel('Private reason for this agreement decision',{exact:true}).fill(reason);
        return choices;
    }
    const choice = await prepare(s.office);
    await prepare(other);
    const pending = s.office.waitForResponse(r => r.url().endsWith('/sis/agreements/review/'));
    await b(s.office,'Review agreement decision').press('Enter');
    const {command:stale} = await (await pending).json();
    const {command:winner} = await json(s.office,'/sis/agreements/review/',{
        action:'assign',id:null,version:0,input:{...stale.input,template_id:await choice.inputValue()},reason});
    const receipt = await json(s.office,'/sis/agreements/confirm/',{command:winner});
    const confirmRequests = [];
    await s.office.route('**/sis/agreements/confirm/',route => {confirmRequests.push(payload(route.request()));return route.continue();});
    const rejected = s.office.waitForResponse(r => r.url().endsWith('/sis/agreements/confirm/'));
    await b(s.office,'Confirm agreement decision').press('Enter');
    expect((await rejected).status()).toBe(409);
    await expect(b(s.office,'Review agreement decision')).toBeDisabled();
    const rejectedReview = other.waitForResponse(r => r.url().endsWith('/sis/agreements/review/'));
    await b(other,'Review agreement decision').press('Enter');
    expect((await rejectedReview).status()).toBe(409);
    await expect(b(other,'Review agreement decision')).toBeDisabled();
    await s.office.route(`**/sis/agreements/${receipt.id}/`,route => route.fulfill({status:503}),{times:1});
    await b(s.office,'Refresh agreement context').press('Enter');
    await expect(body(s.office).getByRole('alert')).toBeFocused();
    await b(s.office,'Retry agreement read').press('Enter');
    await b(other,'Refresh agreement context').press('Enter');
    for (const tab of [s.office,other]) {
        await expect(b(tab,'Back to withdrawn agreement')).toBeFocused();
        await expect(body(tab).getByRole('link',{name:'Save accessible HTML copy'}))
            .toHaveAttribute('href',`/sis/agreements/${receipt.id}/copy/html/`);
        await expect(body(tab)).not.toContainText(reason);
        await expect(b(tab,'Confirm agreement decision')).toHaveCount(0);
        await b(tab,'Back to withdrawn agreement').press('Enter');
        await expect(b(tab,'View recorded replacement agreement')).toBeFocused();
    }
    expect(confirmRequests).toEqual([{command:stale}]);
    expect((await json(s.office,`/sis/students/${s.ids.student}/agreements/`)).items).toHaveLength(2);
});

for (const signing of [true, false]) test(`a saved agreement ${signing ? 'signature' : 'decline'} can be verified after withdrawal without repeating any action`, async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, ids } = state;
    const staffLookup = '/sis/students/' + ids.student + '/agreements/receipt/';
    const ownerLookup = '/portal/api/students/' + ids.student + '/agreements/receipt/';
    const references = {};
    let writes = 0;
    for (const p of [page, office]) p.on('request', req => {
        if (req.url().endsWith('/agreements/confirm/')) {
            const command = payload(req).command;
            references[command.action] = command.operation;
            writes++;
        }
    });
    await publication(state);
    const agreement = await assign(state);
    await owner(page);
    if (signing) await sign(page);
    else {
        await b(page, 'Decline agreement').click();
        await body(page).getByLabel('I confirm that I want to decline this agreement', { exact: true }).check();
        await b(page, 'Review agreement decision').click();
    }
    async function interrupted(p, path) {
        const reference = await body(p).locator('code').last().textContent();
        await p.route('**/agreements/confirm/', async route => {
            expect((await route.fetch()).status()).toBe(200);
            await route.abort('failed');
        }, { times: 1 });
        await b(p, 'Confirm agreement decision').press('Enter');
        const check = b(p, 'Check saved agreement decision');
        await p.route('**' + path, route => route.abort('failed'), { times: 1 });
        await check.press('Enter');
        await expect(body(p).getByText(/agreement decision could not be confirmed/)).toBeFocused();
        const response = p.waitForResponse('**' + path);
        await check.press('Enter');
        const reply = await response;
        expect(reply.status()).toBe(200);
        expect(payload(reply.request()).request_hash).toMatch(/^[a-f0-9]{64}$/);
        expect((await reply.json()).receipt.operation_id).toBe(reference);
        return reference;
    }
    const operation = await interrupted(page, ownerLookup);
    const outcome = signing ? 'Electronically signed' : 'Declined';
    await expect(body(page)).toContainText(outcome);
    await b(office, 'Back').click();
    await b(office, 'Read agreement').click();
    await b(office, 'Withdraw agreement assignment').click();
    await body(office).getByLabel('Private reason for this agreement decision', { exact: true }).fill(reason);
    await b(office, 'Review agreement decision').click();
    await interrupted(office, staffLookup);
    await expect(body(office)).toContainText('Assignment withdrawn');
    const after = await facts(page);
    const data = { operation_id: operation };
    const { receipt } = await json(page, ownerLookup, data, {});
    expect(receipt).toMatchObject({ student_id: ids.student, id: agreement.id, action: signing ? 'sign' : 'decline' });
    for (const key of ['signature', 'name', 'reason', 'owner_id', 'definition', 'request_hash']) expect(receipt).not.toHaveProperty(key);
    await json(page, ownerLookup, data, { 'X-Fictional-Outsider': '1' }, 403);
    await json(page, ownerLookup, data, { 'X-CSRF-Token': '' }, 403);
    expect(await json(office, staffLookup, data)).toEqual({ receipt: null });
    async function find(p, ref, title) {
        await p.locator('summary:visible').filter({ hasText: 'Find agreement receipt' }).click();
        const input = p.getByLabel('Agreement decision reference');
        await input.fill(ref.toLowerCase());
        await input.press('Enter');
        await expect(body(p).getByRole('heading', { name: title, exact: true })).toBeFocused();
        await expect(body(p)).toContainText(ref);
    }
    await page.goto('/portal/student/agreements/');
    await find(page, operation, outcome);
    await b(page, 'Open current agreement').click();
    await expect(body(page)).toContainText('Assignment withdrawn');
    if (signing) await expect(body(page).locator('a[href$="/copy/pdf/"]')).toBeVisible();
    await b(office, 'Back').click();
    await find(office, references.assign, 'Assigned');
    await b(office, 'Back').click();
    await find(office, references.withdraw, 'Assignment withdrawn');
    await b(office, 'Back').click();
    await b(office, 'Agreement publications').click();
    await find(office, references.publish, 'Agreement publication recorded');
    expect(writes).toBe(4);
    expect(await facts(page)).toEqual(after);
    expect(state.errors).toEqual([]);
});
