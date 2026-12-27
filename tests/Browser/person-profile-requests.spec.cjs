const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
async function accessible(page) {
    const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations.map(item => ({ id: item.id, targets: item.nodes.map(node => node.target) }))).toEqual([]);
}
async function fixture(page, owner = false, { stale = false, delayed = null, area = 'addresses', denyRefresh = false, workspace = 'contact', identityRows = false, identityDelay = null, denyIdentity = false, profileFailure = false, denyProfile = null, initialRows = null, reviewQueue = null, askFailure = null, reviewPrivacy = null } = {}) {
    const calls = [], errors = [], fetches = [], person = id(10), user = id(11);
    const endpoint = owner ? '/portal/api/profile-update-requests/' : `/sis/ui/people/${person}/update-requests/`;
    let rows = initialRows ? initialRows.map(row => ({ ...row })) : (owner || identityRows) ? [{ id: id(30), area, status: 'requested', version: 0,
        instructions: 'Fictional <script>unsafe()</script> address correction', response: null, resolution: null,
        created_at: '2026-11-20T12:00:00Z' }] : [];
    let reads = 0;
    let emergency = { contacts: [], version: 0 };
    let profileConflicts = profileFailure ? 1 : 0;
    let names = { givenName: 'Fictional', familyName: 'Person', directoryRestricted: true };
    let education = { version: 1, entries: [{key:'school_one',institution:'Fictional School',
        start_date:'2020-08-01',end_date:'2024-05-01',review_status:'changes_requested',feedback:'Correct the final attendance date.'}] };
    const educationReceipts = new Map();
    const contact = { preferred_name: 'Fictional', phone: '001234', address: '', version: 0, mailing_managed: false };
    page.on('pageerror', e => errors.push(e.message));
    await page.route(/\/(?:sis\/|portal\/api\/).*/, async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname;
        const raw = req.postData();
        const data = !raw ? null : req.headers()['content-type']?.includes('application/json') ? JSON.parse(raw)
            : JSON.parse(new URLSearchParams(raw).get('_workspace_json'));
        if (!data) fetches.push(path);
        let result = {};
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/profile-review-requests/') {
            if (!reviewQueue) return route.fulfill({ status: 403, json: { error: 'Access denied.' } });
            result = reviewQueue(url.searchParams.get('before'));
        }
        else if (/^\/sis\/ui\/people\/[^/]+\/profile-review\/directory-privacy\/$/.test(path)) {
            if (!reviewPrivacy) return route.fulfill({ status: 403, json: { error: 'Access denied.' } });
            result = reviewPrivacy(path.split('/')[4]);
        }
        else if (path.startsWith('/sis/ui/data/')) result = { items: [{ id: person, owner_user_id: user,
            given_name: 'Fictional', family_name: 'Person', institutional_id: 'S-FICTIONAL' }], next_after: null };
        else if (path === `/sis/ui/people/${person}/`) result = { person: { id: { value: person },
            ownerUserId: { value: user }, givenName: 'Fictional', familyName: 'Person', institutionalId: { value: 'S-FICTIONAL' } },
            students: [], employees: [], accounts: [], applications: [] };
        else if (path === '/portal/api/profile-context/') result = { person: { id: person, given_name: 'Fictional', family_name: 'Person',
            institutional_id: 'S-FICTIONAL' }, contact, students: [], programs: [], applications: [], holds: [],
            accounts: [], transcript: [], registrations: [], transcript_requests: [] };
        else if (path.endsWith('/update-requests/identity/') || path === '/portal/api/profile-update-requests/identity/') {
            if (identityDelay) await identityDelay();
            if (denyIdentity) return route.fulfill({ status: 403, json: { error: 'Access removed.' } });
            result = { person_id: person, channel: owner ? 'owner' : 'staff', given_name: names.givenName,
                family_name: names.familyName, institutional_id: 'S-FICTIONAL' };
        }
        else if (path === `/sis/ui/people/${person}/profile/`) {
            if (denyProfile === (data ? 'write' : 'read')) return route.fulfill({ status: 403, json: { error: 'Access removed.' } });
            if (data) {
                calls.push({ path, data, csrf: req.headers()['x-csrf-token'] });
                if (profileConflicts-- > 0) return route.fulfill({ status: 409, json: { error: 'Fictional name save conflict.' } });
                names = { givenName: data.given_name, familyName: data.family_name, directoryRestricted: data.directory_restricted };
                result = { status: 'saved' };
            } else result = { person: { ...names, id: { value: person } }, version: 1, revision: 'a'.repeat(64) };
        }
        else if (path === '/portal/api/contact/' + person + '/') result = { person_id: person,
                contact: { mailing_managed: false, ...contact } };
            else if (path.endsWith('/contact/')) {
            if (data) { calls.push({ path, data, csrf: req.headers()['x-csrf-token'] }); Object.assign(contact, data, { version: contact.version + 1 }); }
            result = data ? { status: 'saved' } : { person_id: person, ...contact };
        }
        else if (path.endsWith('/addresses/')) result = { person_id: person, addresses: [], version: 0, mailing_managed: false,
            new_ids: Array.from({ length: 10 }, (_, n) => id(100 + n)), today: '2026-11-20',
            purposes: { mailing: 'Mailing' }, countries: { US: 'United States' }, earlier_mailing_address: '', mailing_address: '' };
        else if (path.endsWith('/emergency-contacts/')) {
            if (data) { calls.push({ path, data, csrf: req.headers()['x-csrf-token'] }); emergency = { contacts: data.contacts, version: emergency.version + 1 }; }
            result = data ? { status: 'saved' } : { person_id: person, ...emergency };
        }
        else if (path.endsWith('/education/review/')) {
            calls.push({path,data,csrf:req.headers()['x-csrf-token']});
            education={version:education.version+1,entries:education.entries.map(entry=>({...entry,
                review_status:data.review_status,feedback:data.reason}))};
            result = { status: 'saved', version: education.version };
        }
        else if (path === `/sis/applications/${person}/review/`) result={
            application:{id:{value:person},status:'submitted',version:0},
            person:{id:{value:person},givenName:'Fictional',familyName:'Person',institutionalId:{value:'S-FICTIONAL'}},
            labels:{program_code:'ARTS.UG',program_title:'Fictional Arts',term_code:'26/FA'},
        };
        else if (path.endsWith('/education/')) {
            if (data) {
                calls.push({ path, data, csrf: req.headers()['x-csrf-token'] });
                const confirmation = JSON.stringify(data);
                if (!educationReceipts.has(confirmation)) {
                    education = { version: education.version + 1,
                        entries: data.entries.map(entry => ({ ...entry, review_status: 'unreviewed', feedback: '' })) };
                    educationReceipts.set(confirmation, education.version);
                }
                result = { status: 'saved', version: educationReceipts.get(confirmation) };
            } else {
                result = { person_id: person, ...education };
            }
        }
        else if (path.startsWith(endpoint)) {
            if (data) {
                calls.push({ path, data, csrf: req.headers()['x-csrf-token'] });
                if (delayed) await delayed();
                if (stale) return route.fulfill({ status: 409, json: { error: 'This request changed. Refresh requests and review its current status.' } });
                if (askFailure && path === endpoint && owner) return route.fulfill(askFailure);
                if (path === endpoint && owner) rows.unshift({ id: data.request_id, area: data.area, origin: 'owner',
                    requested_email: data.area === 'email' ? data.requested_email.trim().toLowerCase() : null,
                    instructions: null, response: data.message, resolution: null, status: 'responded', version: 0,
                    created_at: '2026-11-20T12:00:00Z' });
                else if (path === endpoint) rows.unshift({ id: data.request_id, area: data.area, instructions: data.message,
                    status: 'requested', version: 0, created_at: '2026-11-20T12:00:00Z' });
                else {
                    const row = rows.find(row => path.includes(row.id));
                    row.version++;
                    if (owner) { row.status = 'responded'; row.response = data.message; }
                    else { row.status = data.action === 'close' ? 'closed' : 'cancelled'; row.resolution = data.message; }
                }
                const accepted = rows.find(row => row.id === data.request_id || path.includes(row.id));
                result = { id: accepted.id, status: accepted.status, version: accepted.version, area: accepted.area,
                    person_id: person, channel: owner ? 'owner' : 'staff',
                    action: owner ? (path === endpoint ? 'ask' : 'respond') : path === endpoint ? 'request' : data.action };
            } else if (denyRefresh && reads++ > 0) return route.fulfill({status:403,json:{error:'Access removed.'}});
            else result = { person_id: person, channel: owner ? 'owner' : 'staff', area: url.searchParams.get('area'),
                finished: url.searchParams.get('finished') === '1', after: url.searchParams.get('after'),
                items: rows.map(row => ({ owner_changed: false, ...row })).filter(row => ['closed', 'cancelled'].includes(row.status) === (url.searchParams.get('finished') === '1') && (!url.searchParams.get('area') || row.area === url.searchParams.get('area'))),
                next_after: null, new_id: id(50 + calls.length), areas: {} };
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    if (owner) await page.goto('/portal/student/profile/');
    else {
        await page.goto('/admin/');
        await page.locator(`.workspace-nav-link[data-workspace="${workspace === 'application' ? 'applications':'people'}"]`).click();
        if (workspace !== 'none') {
            await page.getByLabel('Search this workspace').fill('Fictional');
            await page.getByLabel('Search this workspace').press('Enter');
            await page.getByRole('button', { name: 'Fictional Person', exact: true }).click();
        }
        if (workspace !== 'application' && workspace !== 'none') await page.getByRole('button', { name: workspace === 'education' ? 'Educational background':'Contact information', exact: true }).click();
    }
    return { calls, errors, fetches, panel: page.getByRole('region', { name: 'Profile update requests', exact: true }) };
}
for (const area of ['identity', 'contact', 'addresses', 'emergency_contacts', 'education']) test(`staff requests and closes ${area} follow-up while contact drafts survive`, async ({ page }) => {
    const f = await fixture(page);
    await page.getByLabel('Phone number', { exact: true }).fill('Draft phone');
    await f.panel.getByRole('button', { name: 'Request a profile update', exact: true }).click();
    await f.panel.getByLabel('Information to update', { exact: true }).selectOption(area);
    await f.panel.getByLabel('Instructions visible to the owner').fill('Fictional <img src=x onerror=unsafe()> next step');
    await f.panel.getByRole('button', { name: 'Send profile update request', exact: true }).click();
    await expect(f.panel.getByRole('article')).toHaveCount(1);
    await expect(f.panel.locator('img, script')).toHaveCount(0);
    await f.panel.getByLabel('Resolution note visible to the owner').fill('Fictional current details reviewed.');
    await f.panel.getByRole('button', { name: 'Save request outcome', exact: true }).click();
    await expect(f.panel).toContainText('No active profile update requests.');
    await f.panel.getByRole('button', { name: 'Finished requests', exact: true }).click();
    await expect(f.panel).toContainText('Closed');
    await expect(page.getByLabel('Phone number', { exact: true })).toHaveValue('Draft phone');
    expect(f.calls.map(call => call.data.area || call.data.action)).toEqual([area, 'close']);
    expect(f.calls.every(call => call.csrf === 'fictional-test-token')).toBe(true);
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(f.errors).toEqual([]);
});
test('owner opens the dated editor, preserves an unsent reply across refresh, and responds without staff authority', async ({ page }) => {
    const f = await fixture(page, true);
    await expect(f.panel.getByRole('article')).toHaveCount(1);
    await expect(f.panel.locator('script')).toHaveCount(0);
    await f.panel.getByLabel('Update for staff', { exact: true }).fill('Fictional reply draft');
    await f.panel.getByRole('button', { name: 'Refresh requests', exact: true }).click();
    await expect(f.panel.getByLabel('Update for staff', { exact: true })).toHaveValue('Fictional reply draft');
    await f.panel.getByRole('button', { name: 'Open dated addresses', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Add address', exact: true })).toBeVisible();
    await f.panel.getByRole('button', { name: 'Send update for review', exact: true }).click();
    await expect(f.panel).toContainText('Ready for staff review');
    await expect(f.panel.getByRole('button', { name: 'Save request outcome', exact: true })).toHaveCount(0);
    expect(f.calls[0].data).toEqual({ version: 0, message: 'Fictional reply draft' });
    expect(f.calls[0].csrf).toBe('fictional-test-token');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(f.errors).toEqual([]);
});
test('stale owner response leaves the private draft available for a deliberate refresh', async ({ page }) => {
    const f = await fixture(page, true, { stale: true });
    await f.panel.getByLabel('Update for staff', { exact: true }).fill('Fictional stale reply');
    await f.panel.getByRole('button', { name: 'Send update for review', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('This request changed');
    await expect(f.panel.getByLabel('Update for staff', { exact: true })).toHaveValue('Fictional stale reply');
    await f.panel.getByRole('button', { name: 'Refresh requests', exact: true }).click();
    await expect(f.panel.getByLabel('Update for staff', { exact: true })).toHaveValue('Fictional stale reply');
    expect(f.calls).toHaveLength(1);
    expect(f.errors).toEqual([]);
});


test('owner education follow-up opens the existing draft and keeps edits separate from the reply', async ({page}) => {
    const f=await fixture(page,true,{area:'education'});
    await f.panel.getByRole('button',{name:'Open educational background',exact:true}).click();
    const editor=page.getByRole('region',{name:'Institutions attended editor',exact:true});
    await expect(editor.locator('summary').first()).toBeFocused();
    await editor.getByText('Fictional School',{exact:true}).click();
    await editor.getByLabel('Attended through',{exact:true}).fill('2024-06-01');
    await f.panel.getByLabel('Update for staff',{exact:true}).fill('Fictional reply draft');
    await f.panel.getByRole('button',{name:'Open educational background',exact:true}).click();
    await expect(editor.getByLabel('Attended through',{exact:true})).toHaveValue('2024-06-01');
    await expect(f.panel.getByLabel('Update for staff',{exact:true})).toHaveValue('Fictional reply draft');
    await editor.getByLabel('Reason for update',{exact:true}).fill('Fictional corrected attendance.');
    await editor.getByRole('button',{name:'Save background',exact:true}).click();
    await expect(editor).toContainText('Not yet reviewed');
    await expect(f.panel).toContainText('Update requested');
    expect(f.calls.filter(c=>c.path.endsWith('/respond/'))).toHaveLength(0);
    await f.panel.getByRole('button',{name:'Send update for review',exact:true}).click();
    await expect(f.panel).toContainText('Ready for staff review');
    expect(f.calls.find(c=>c.path.endsWith('/education/')).data.entries[0].end_date).toBe('2024-06-01');
    expect(f.calls.find(c=>c.path.endsWith('/respond/')).data.message).toBe('Fictional reply draft');
    await page.setViewportSize({width:320,height:1000}); await accessible(page);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

for (const denied of [false, true]) test(`education comparison ${denied ? 'clears denied details' : 'adopts a saved removal without posting the draft'}`, async ({ page }) => {
    const f = await fixture(page, true, { area: 'education' });
    await f.panel.getByRole('button', { name: 'Open educational background', exact: true }).click();
    const editor = page.getByRole('region', { name: 'Institutions attended editor', exact: true });
    await editor.getByText('Fictional School', { exact: true }).click();
    await editor.getByLabel('Attended through', { exact: true }).fill('2024-06-01');
    await editor.getByLabel('Reason for update', { exact: true }).fill('Fictional unsent education reason.');
    let writes = 0;
    await page.route('**/portal/api/education/', route => {
        if (route.request().method() === 'POST') {
            writes++;
            return route.fulfill({ status: 409, json: { error: 'Background changed.' } });
        }
        return denied ? route.fulfill({ status: 403, json: { error: 'Fictional private diagnostic' } })
            : route.fulfill({ json: { person_id: id(10), entries: [], version: 2 } });
    });
    await editor.getByRole('button', { name: 'Save background', exact: true }).click();
    await editor.getByRole('button', { name: 'Compare saved educational background', exact: true }).press('Enter');
    if (denied) {
        await expect(editor.getByRole('alert')).toBeFocused();
        await expect(editor).not.toContainText('Fictional private diagnostic');
        await expect(editor.getByRole('textbox')).toHaveCount(0);
    } else {
        await expect(editor.getByRole('list', { name: 'Institutions changed in both versions' })).toContainText('Entry removed');
        await editor.getByRole('button', { name: 'Use saved educational background', exact: true }).press('Enter');
        await expect(editor).toContainText('No institutions have been provided.');
        await expect(editor.getByLabel('Reason for update', { exact: true })).toHaveValue('');
    }
    expect(writes).toBe(1);
});

test('denied education-request refresh clears private instructions and unfinished replies', async ({page}) => {
    const f=await fixture(page,true,{area:'education',denyRefresh:true});
    await f.panel.getByLabel('Update for staff',{exact:true}).fill('Fictional private draft');
    await f.panel.getByRole('button',{name:'Refresh requests',exact:true}).click();
    await expect(f.panel).toContainText('Private request details cleared');
    await expect(f.panel.getByRole('article')).toHaveCount(0);
    await expect(f.panel.getByRole('textbox')).toHaveCount(0);
    expect(f.errors).toEqual([]);
});


test('staff education follow-up preserves request instructions and education drafts', async ({page}) => {
    const f=await fixture(page,false,{workspace:'education'});
    const editor=page.getByRole('region',{name:'Institutions attended editor',exact:true});
    await editor.getByRole('button',{name:'Request an education update',exact:true}).click();
    await expect(f.panel.getByLabel('Information to update',{exact:true})).toHaveValue('education');
    await f.panel.getByLabel('Instructions visible to the owner',{exact:true}).fill('Fictional education draft');
    await editor.getByRole('button',{name:'Request an education update',exact:true}).click();
    await expect(f.panel.getByLabel('Information to update',{exact:true})).toHaveValue('education');
    await expect(f.panel.getByLabel('Instructions visible to the owner',{exact:true})).toHaveValue('Fictional education draft');
    await editor.getByText('Fictional School',{exact:true}).click();
    await editor.getByLabel('Attended through',{exact:true}).fill('2024-06-01');
    await editor.getByRole('button',{name:'Request an education update',exact:true}).click();
    await expect(editor).toContainText('Your draft is still here');
    await expect(editor.getByLabel('Attended through',{exact:true})).toHaveValue('2024-06-01');
    expect(f.calls).toHaveLength(0);
    await page.setViewportSize({width:320,height:1000}); await accessible(page);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('admissions education review hands off to an explicit request without deciding admission', async ({page}) => {
    const f=await fixture(page,false,{workspace:'application'});
    expect(f.fetches.some(path=>path.endsWith('/update-requests/'))).toBe(false);
    const editor=page.getByRole('region',{name:'Institutions attended editor',exact:true});
    await page.getByRole('button',{name:'Institutions attended',exact:true}).click();
    await editor.getByText('Fictional School',{exact:true}).click();
    await editor.getByText('Review entry',{exact:true}).click();
    await editor.getByLabel('Message to applicant',{exact:true}).fill('Fictional education dates need correction.');
    await editor.getByRole('button',{name:'Request changes',exact:true}).click();
    await expect(editor).toContainText('Fictional education dates need correction.');
    await editor.getByRole('button',{name:'Request an education update',exact:true}).click();
    await expect(f.panel.getByLabel('Information to update',{exact:true})).toHaveValue('education');
    await f.panel.getByLabel('Instructions visible to the owner',{exact:true}).fill('Review the attendance dates, then reply here.');
    await f.panel.getByRole('button',{name:'Send profile update request',exact:true}).click();
    await expect(f.panel).toContainText('Update requested');
    expect(f.calls.map(c=>c.data.area||c.data.review_status)).toEqual(['changes_requested','education']);
    await page.setViewportSize({width:320,height:1000}); await accessible(page);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    expect(f.errors).toEqual([]);
});


test('pending education reply locks refresh and a denied saved-result read clears private details', async ({page}) => {
    let release;
    const pending=new Promise(resolve=>{release=resolve;});
    const f=await fixture(page,true,{area:'education',denyRefresh:true,delayed:()=>pending});
    await f.panel.getByLabel('Update for staff',{exact:true}).fill('Fictional pending reply');
    await f.panel.getByRole('button',{name:'Send update for review',exact:true}).click();
    await expect(f.panel.getByRole('button',{name:'Send update for review',exact:true})).toBeDisabled();
    await expect(f.panel.getByRole('button',{name:'Refresh requests',exact:true})).toBeDisabled();
    const response=page.waitForResponse(response=>response.url().includes('/respond/')&&response.status()===200);
    release();await response;
    await expect(f.panel).toContainText('Private request details cleared');
    await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
    await expect(f.panel.getByRole('article')).toHaveCount(0);
    await expect(f.panel.getByRole('textbox')).toHaveCount(0);
    await expect(f.panel).toContainText('Private request details cleared');
    expect(f.errors).toEqual([]);
});


test('owner identity review keeps replies separate and clears private names after access is lost', async ({ page }) => {
    const f = await fixture(page, true, { area: 'identity', denyRefresh: true });
    await f.panel.getByLabel('Update for staff', { exact: true }).fill('Fictional corrected spelling.');
    await f.panel.getByRole('button', { name: 'Review recorded identity', exact: true }).click();
    const identity = f.panel.getByRole('region', { name: 'Current recorded identity', exact: true });
    await expect(identity).toContainText('S-FICTIONAL');
    await expect(f.panel).toContainText('Sending a reply does not change identity details');
    await expect(identity.getByRole('textbox')).toHaveCount(0);
    await expect(identity.locator('id')).toHaveCount(0);
    await identity.getByRole('button', { name: 'Close identity review', exact: true }).click();
    await expect(f.panel.getByLabel('Update for staff', { exact: true })).toHaveValue('Fictional corrected spelling.');
    await f.panel.getByRole('button', { name: 'Review recorded identity', exact: true }).click();
    await page.setViewportSize({ width: 320, height: 1000 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await f.panel.getByRole('button', { name: 'Refresh requests', exact: true }).click();
    await expect(f.panel).toContainText('Private request details cleared');
    await expect(f.panel).not.toContainText('S-FICTIONAL');
    await expect(f.panel.getByRole('textbox')).toHaveCount(0);
    expect(f.calls).toHaveLength(0);
    expect(f.errors).toEqual([]);
});

test('staff applies canonical name edits inside identity follow-up without losing reply or contact drafts', async ({ page }) => {
    const f = await fixture(page, false, { area: 'identity', identityRows: true, profileFailure: true });
    await page.getByLabel('Phone number', { exact: true }).fill('Preserved contact draft');
    const note = f.panel.getByLabel('Resolution note visible to the owner', { exact: true });
    await note.fill('Fictional evidence reviewed; name correction pending.');
    await f.panel.getByRole('button', { name: 'Review recorded identity', exact: true }).click();
    await f.panel.getByRole('button', { name: 'Edit person names', exact: true }).click();
    await f.panel.getByRole('textbox', { name: 'Given name', exact: true }).fill('Fictional Revised <name>');
    await f.panel.getByRole('textbox', { name: 'Reason for profile correction', exact: true }).fill('Fictional reviewed name evidence.');
    await f.panel.getByRole('button', { name: 'Finished requests', exact: true }).click();
    await expect(f.panel.getByRole('button', { name: 'Finished requests', exact: true })).toBeVisible();
    await f.panel.getByRole('button', { name: 'Save request outcome', exact: true }).click();
    expect(f.calls).toHaveLength(0);
    await f.panel.getByRole('button', { name: 'Refresh recorded identity', exact: true }).click();
    await expect(f.panel.getByRole('textbox', { name: 'Given name', exact: true })).toHaveValue('Fictional Revised <name>');
    await f.panel.getByRole('button', { name: 'Save person names', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('Fictional name save conflict');
    await expect(f.panel.getByRole('textbox', { name: 'Given name', exact: true })).toHaveValue('Fictional Revised <name>');
    await expect(note).toHaveValue('Fictional evidence reviewed; name correction pending.');
    await f.panel.getByRole('button', { name: 'Save person names', exact: true }).click();
    await expect(f.panel.getByRole('region', { name: 'Current recorded identity', exact: true })).toContainText('Fictional Revised <name>');
    await page.setViewportSize({ width: 375, height: 1000 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    for (const toast of await page.getByRole('button', { name: 'Dismiss notification', exact: true }).all()) await toast.click();
    await f.panel.getByRole('region', { name: 'Current recorded identity', exact: true }).scrollIntoViewIfNeeded();
    await page.screenshot({ path: '/tmp/etsis-identity-staff-mobile.png' });
    await expect(page.getByLabel('Phone number', { exact: true })).toHaveValue('Preserved contact draft');
    await expect(f.panel).toContainText('Update requested');
    expect(f.calls.filter(call => call.path.endsWith('/resolve/'))).toHaveLength(0);
    await f.panel.getByRole('button', { name: 'Save request outcome', exact: true }).click();
    expect(f.calls.map(call => call.path.endsWith('/profile/') ? call.data.given_name : call.data.action)).toEqual(['Fictional Revised <name>', 'Fictional Revised <name>', 'close']);
    expect(f.calls[1].data.directory_restricted).toBe(true);
    expect(f.calls.every(call => call.csrf === 'fictional-test-token')).toBe(true);
    await page.setViewportSize({ width: 375, height: 1000 }); await accessible(page);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('admissions opens an identity-only follow-up and keeps admission decisions separate', async ({ page }) => {
    const f = await fixture(page, false, { workspace: 'application', area: 'identity', identityRows: true });
    await page.getByRole('button', { name: 'Identity correction requests', exact: true }).click();
    const panel = page.getByRole('region', { name: 'Identity correction requests', exact: true });
    await expect(panel.getByRole('article')).toHaveCount(1);
    await panel.getByRole('button', { name: 'Review recorded identity', exact: true }).click();
    await panel.getByRole('button', { name: 'Edit person names', exact: true }).click();
    await panel.getByRole('textbox', { name: 'Family name', exact: true }).fill('Revised fictional family');
    await panel.getByRole('button', { name: 'Back to identity review', exact: true }).click();
    await expect(panel.getByRole('region', { name: 'Current recorded identity', exact: true })).toContainText('Person');
    await panel.getByLabel('Resolution note visible to the owner', { exact: true }).fill('Fictional original identity remains correct.');
    await panel.getByRole('button', { name: 'Save request outcome', exact: true }).click();
    expect(f.calls.map(call => call.data.action)).toEqual(['close']);
    expect(f.fetches.some(path => path.endsWith('/identity/'))).toBe(true);
    await page.setViewportSize({ width: 320, height: 1000 }); await accessible(page);
    expect(f.errors).toEqual([]);
});

test('late identity reads cannot restore a denied request panel', async ({ page }) => {
    let release;
    const pending = new Promise(resolve => { release = resolve; });
    const f = await fixture(page, true, { area: 'identity', denyRefresh: true, identityDelay: () => pending });
    await f.panel.getByRole('button', { name: 'Review recorded identity', exact: true }).click();
    await expect(f.panel).toContainText('Loading recorded identity');
    await f.panel.getByRole('button', { name: 'Refresh requests', exact: true }).click();
    await expect(f.panel).toContainText('Private request details cleared');
    const response = page.waitForResponse(value => value.url().includes('/identity/') && value.status() === 200);
    release(); await response;
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(f.panel).not.toContainText('S-FICTIONAL');
    await expect(f.panel.getByRole('article')).toHaveCount(0);
    expect(f.errors).toEqual([]);
});


for (const stage of ['read', 'write']) test(`denied staff identity ${stage} clears the whole private follow-up`, async ({ page }) => {
    const f = await fixture(page, false, { area: 'identity', identityRows: true, denyProfile: stage });
    await f.panel.getByLabel('Resolution note visible to the owner', { exact: true }).fill('Fictional unfinished resolution.');
    await f.panel.getByRole('button', { name: 'Review recorded identity', exact: true }).click();
    await f.panel.getByRole('button', { name: 'Edit person names', exact: true }).click();
    if (stage === 'write') {
        await f.panel.getByRole('textbox', { name: 'Family name', exact: true }).fill('Fictional private change');
        await f.panel.getByRole('textbox', { name: 'Reason for profile correction', exact: true }).fill('Fictional correction evidence.');
        await f.panel.getByRole('button', { name: 'Save person names', exact: true }).click();
    }
    await expect(f.panel).toContainText('Private request details cleared');
    await expect(f.panel.getByRole('textbox')).toHaveCount(0);
    await expect(f.panel).not.toContainText('S-FICTIONAL');
    await expect(f.panel).not.toContainText('Fictional unfinished resolution');
    expect(f.errors).toEqual([]);
});


async function interruptProfileAction(page, pattern) {
    const commands = [];
    await page.route(pattern, async route => {
        if (route.request().method() !== 'POST') return route.fallback();
        commands.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
        if (commands.length === 1) return route.fulfill({ status: 503, json: { error: 'Fictional upstream private details.' } });
        expect(commands[1]).toEqual(commands[0]); await route.fallback();
    });
    return commands;
}

test('uncertain identity name corrections lock names and the original reason until exact retry', async ({ page }) => {
    const f = await fixture(page, false, { area: 'identity', identityRows: true });
    await f.panel.getByRole('button', { name: 'Review recorded identity', exact: true }).click();
    await f.panel.getByRole('button', { name: 'Edit person names', exact: true }).click();
    await f.panel.getByRole('textbox', { name: 'Given name', exact: true }).fill('Fictional Revised');
    await f.panel.getByRole('textbox', { name: 'Reason for profile correction', exact: true }).fill('Fictional original verified correction.');
    const commands = await interruptProfileAction(page, '**/profile/');
    await f.panel.getByRole('button', { name: 'Save person names', exact: true }).click();
    const retry = f.panel.getByRole('button', { name: 'Retry original request', exact: true });
    await expect(retry).toBeEnabled();
    await expect(f.panel.getByRole('textbox', { name: 'Given name', exact: true })).toBeDisabled();
    await expect(f.panel.getByRole('textbox', { name: 'Reason for profile correction', exact: true })).toBeDisabled();
    await expect(f.panel.getByRole('button', { name: 'Back to identity review', exact: true })).toBeDisabled();
    await f.panel.getByRole('button', { name: 'Refresh recorded identity', exact: true }).click();
    await expect(f.panel.getByRole('textbox', { name: 'Reason for profile correction', exact: true })).toHaveValue('Fictional original verified correction.');
    await retry.focus(); await retry.press('Space'); await expect(retry).toHaveCount(0);
    await expect(f.panel.getByRole('region', { name: 'Current recorded identity', exact: true })).toContainText('Fictional Revised');
    expect(commands).toHaveLength(2); expect(f.errors).toEqual([]);
});

async function identityNameDraft(page) {
    const f = await fixture(page, false, { area: 'identity', identityRows: true });
    await f.panel.getByRole('button', { name: 'Review recorded identity', exact: true }).click();
    await f.panel.getByRole('button', { name: 'Edit person names', exact: true }).click();
    await f.panel.getByRole('textbox', { name: 'Given name', exact: true }).fill('Fictional Corrected');
    await f.panel.getByRole('textbox', { name: 'Reason for profile correction', exact: true }).fill('Fictional verified original correction.');
    return f;
}

test('an accepted name correction retains its form and exact retry when the current identity read fails', async ({ page }) => {
    const f = await identityNameDraft(page);
    await f.panel.getByLabel('Resolution note visible to the owner', { exact: true }).fill('Fictional separate resolution draft.');
    let unavailable = true;
    await page.route('**/update-requests/identity/', async route => {
        if (unavailable) { unavailable = false; return route.fulfill({ status: 503, json: { error: 'Fictional upstream identity details.' } }); }
        await route.fallback();
    });
    await f.panel.getByRole('button', { name: 'Save person names', exact: true }).click();
    const retry = f.panel.getByRole('button', { name: 'Retry original request', exact: true });
    await expect(retry).toBeEnabled();
    await expect(f.panel.getByRole('textbox', { name: 'Reason for profile correction', exact: true })).toBeDisabled();
    await expect(f.panel).not.toContainText('Fictional upstream identity details.');
    await page.setViewportSize({ width: 320, height: 1000 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    await accessible(page); expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await retry.scrollIntoViewIfNeeded(); await page.screenshot({ path: '/tmp/etsis-identity-retry-phone.png' });
    await retry.focus(); await retry.press('Space'); await expect(retry).toHaveCount(0);
    await expect(f.panel.getByRole('region', { name: 'Current recorded identity', exact: true })).toContainText('Fictional Corrected');
    await expect(f.panel.getByLabel('Resolution note visible to the owner', { exact: true })).toHaveValue('Fictional separate resolution draft.');
    const writes = f.calls.filter(call => call.path.endsWith('/profile/'));
    expect(writes).toHaveLength(2); expect(writes[1].data).toEqual(writes[0].data); expect(f.errors).toEqual([]);
});

test('a denied current identity read after a name save clears the whole private follow-up', async ({ page }) => {
    const f = await identityNameDraft(page);
    await f.panel.getByLabel('Resolution note visible to the owner', { exact: true }).fill('Fictional private resolution draft.');
    await page.route('**/update-requests/identity/', route => route.fulfill({ status: 403, json: { error: 'Fictional denied identity.' } }));
    await f.panel.getByRole('button', { name: 'Save person names', exact: true }).click();
    await expect(f.panel).toContainText('Private request details cleared');
    await expect(f.panel.getByRole('textbox')).toHaveCount(0);
    await expect(f.panel).not.toContainText('Fictional Corrected');
    await expect(f.panel).not.toContainText('Fictional private resolution draft.');
    await expect(f.panel).not.toContainText('S-FICTIONAL');
    expect(f.errors).toEqual([]);
});

for (const stage of ['read', 'write']) test(`late identity editor ${stage} does not restore a closed drawer`, async ({ page }) => {
    const f = await fixture(page, false, { area: 'identity', identityRows: true });
    await f.panel.getByRole('button', { name: 'Review recorded identity', exact: true }).click();
    let release, arrived;
    const pending = new Promise(resolve => { release = resolve; });
    const entered = new Promise(resolve => { arrived = resolve; });
    await page.route('**/profile/', async route => {
        if (route.request().method() !== (stage === 'read' ? 'GET' : 'POST')) return route.fallback();
        arrived(); await pending;
        await route.fulfill({ json: stage === 'read'
            ? { person: { givenName: 'Fictional', familyName: 'Person', directoryRestricted: true }, revision: 'a'.repeat(64) }
            : { status: 'saved' } });
    });
    await f.panel.getByRole('button', { name: 'Edit person names', exact: true }).click();
    if (stage === 'write') {
        await f.panel.getByRole('textbox', { name: 'Given name', exact: true }).fill('Fictional Delayed');
        await f.panel.getByRole('textbox', { name: 'Reason for profile correction', exact: true }).fill('Fictional delayed correction.');
        await f.panel.getByRole('button', { name: 'Save person names', exact: true }).click();
    }
    await entered;
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    await expect(page.locator('#record-drawer')).not.toBeVisible();
    const response = page.waitForResponse(r => r.url().endsWith('/profile/') && r.request().method() === (stage === 'read' ? 'GET' : 'POST'));
    release(); await response;
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    if (stage === 'read') await expect(page.locator('#record-drawer input[name="given_name"]')).toHaveCount(0);
    expect(f.fetches.filter(path => path.endsWith('/update-requests/identity/'))).toHaveLength(1);
    await expect(page.getByText('Person names saved. Review the details before resolving the request.', { exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});

test('uncertain education saves keep the original dates, reason and editor locked for exact retry', async ({ page }) => {
    const f = await fixture(page, true, { area: 'education' });
    await f.panel.getByRole('button', { name: 'Open educational background', exact: true }).click();
    const editor = page.getByRole('region', { name: 'Institutions attended editor', exact: true });
    await editor.getByText('Fictional School', { exact: true }).click();
    await editor.getByLabel('Attended through', { exact: true }).fill('2024-06-30');
    await editor.getByLabel('Reason for update', { exact: true }).fill('Fictional original education correction.');
    const commands = await interruptProfileAction(page, '**/portal/api/education/');
    await editor.getByRole('button', { name: 'Save background', exact: true }).click();
    await expect(editor.getByLabel('Attended through', { exact: true })).toBeDisabled();
    await expect(editor.getByLabel('Reason for update', { exact: true })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Close institutions', exact: true })).toBeDisabled();
    const retry = editor.getByRole('button', { name: 'Retry original request', exact: true });
    await retry.focus(); await retry.press('Space');
    await expect(retry).toHaveCount(0);
    expect(commands).toHaveLength(2); expect(f.errors).toEqual([]);
});

test('an uncertain education review locks its original outcome and applicant message', async ({ page }) => {
    const f = await fixture(page, false, { workspace: 'application' });
    await page.getByRole('button', { name: 'Institutions attended', exact: true }).click();
    const editor = page.getByRole('region', { name: 'Institutions attended editor', exact: true });
    await editor.getByText('Fictional School', { exact: true }).click();
    await editor.getByText('Review entry', { exact: true }).click();
    await editor.getByLabel('Message to applicant', { exact: true }).fill('Fictional exact review feedback.');
    const commands = await interruptProfileAction(page, '**/education/review/');
    await editor.getByRole('button', { name: 'Request changes', exact: true }).click();
    const retry = editor.getByRole('button', { name: 'Retry original request', exact: true });
    await expect(retry).toBeEnabled();
    await expect(editor.getByLabel('Message to applicant', { exact: true })).toBeDisabled();
    await expect(editor.getByRole('button', { name: 'Mark reviewed', exact: true })).toBeDisabled();
    await expect(editor.getByRole('button', { name: 'Add institution', exact: true })).toBeDisabled();
    await page.setViewportSize({ width: 320, height: 1000 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await retry.scrollIntoViewIfNeeded();
    await page.screenshot({ path: '/tmp/etsis-education-review-retry-phone.png', fullPage: true });
    await retry.focus(); await retry.press('Space'); await expect(retry).toHaveCount(0);
    expect(commands).toHaveLength(2);
    expect(commands[0]).toEqual({ entry_key: 'school_one', review_status: 'changes_requested', version: 1, reason: 'Fictional exact review feedback.' });
    expect(f.errors).toEqual([]);
});

test('an accepted education save with a failed current-record read retains the original retry', async ({ page }) => {
    const f = await fixture(page, true, { area: 'education' });
    await f.panel.getByRole('button', { name: 'Open educational background', exact: true }).click();
    const editor = page.getByRole('region', { name: 'Institutions attended editor', exact: true });
    await editor.getByText('Fictional School', { exact: true }).click();
    await editor.getByLabel('Attended through', { exact: true }).fill('2024-06-30');
    await editor.getByLabel('Reason for update', { exact: true }).fill('Fictional original date correction.');
    const commands = []; let lost = false;
    await page.route('**/portal/api/education/', async route => {
        if (route.request().method() === 'POST') {
            commands.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
            return route.fallback();
        }
        if (!lost) { lost = true; return route.fulfill({ status: 503, json: { error: 'Fictional private refresh failure.' } }); }
        await route.fallback();
    });
    await editor.getByRole('button', { name: 'Save background', exact: true }).click();
    const retry = editor.getByRole('button', { name: 'Retry original request', exact: true });
    await expect(retry).toBeEnabled();
    await expect(editor.getByLabel('Reason for update', { exact: true })).toBeDisabled();
    await expect(editor).not.toContainText('Fictional private refresh failure.');
    await retry.click(); await expect(retry).toHaveCount(0);
    expect(commands).toHaveLength(2); expect(commands[1]).toEqual(commands[0]);
    expect(commands[1].version).toBe(1); expect(f.errors).toEqual([]);
});

test('a delayed education save cannot restore a closed staff drawer', async ({ page }) => {
    const f = await fixture(page, false, { workspace: 'education' });
    const editor = page.getByRole('region', { name: 'Institutions attended editor', exact: true });
    await editor.getByText('Fictional School', { exact: true }).click();
    await editor.getByLabel('Attended through', { exact: true }).fill('2024-06-30');
    await editor.getByLabel('Reason for update', { exact: true }).fill('Fictional delayed correction.');
    let release; const pending = new Promise(resolve => { release = resolve; });
    await page.route('**/education/', async route => {
        if (route.request().method() !== 'POST') return route.fallback();
        await pending; await route.fulfill({ json: { status: 'saved', version: 2 } });
    });
    await editor.getByRole('button', { name: 'Save background', exact: true }).click();
    await expect(editor.getByLabel('Reason for update', { exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    await expect(page.locator('#record-drawer')).not.toBeVisible();
    const response = page.waitForResponse(r => r.url().endsWith('/education/') && r.request().method() === 'POST');
    release(); await response;
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    expect(f.fetches.filter(path => path.endsWith('/education/'))).toHaveLength(1);
    await expect(page.getByText('Educational background saved.', { exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});

for (const owner of [true, false]) for (const area of ['addresses', 'emergency_contacts']) {
    test(`${owner ? 'owner' : 'staff'} returns to an existing ${area} draft without adding an entry`, async ({ page }) => {
        const f = await fixture(page, owner, { area, identityRows: !owner });
        const addresses = area === 'addresses';
        const opener = f.panel.getByRole('button', { name: addresses ? 'Open dated addresses' : 'Open emergency contacts', exact: true });
        await opener.click();
        await page.getByRole('button', { name: addresses ? 'Add address' : 'Add emergency contact', exact: true }).click();
        const cards = page.locator(addresses ? '[data-address-list] fieldset' : '[data-emergency-list] fieldset');
        const input = cards.getByLabel(addresses ? 'Street or postal address' : 'Name', { exact: true });
        await input.fill('Fictional retained profile draft');
        await opener.click();
        await expect(cards).toHaveCount(1);
        await expect(input).toHaveValue('Fictional retained profile draft');
        const editor = cards.locator('..');
        expect(await editor.evaluate(element => element.contains(document.activeElement))).toBe(true);
        expect(f.calls).toHaveLength(0); expect(f.errors).toEqual([]);
    });
}

test('an uncertain profile request locks its area and instructions while preserving the separate contact draft', async ({ page }) => {
    const f = await fixture(page);
    await page.getByLabel('Phone number', { exact: true }).fill('Fictional separate phone draft');
    await f.panel.getByRole('button', { name: 'Request a profile update', exact: true }).click();
    await f.panel.getByLabel('Information to update', { exact: true }).selectOption('contact');
    await f.panel.getByLabel('Instructions visible to the owner', { exact: true }).fill('Fictional original profile request.');
    const commands = await interruptProfileAction(page, '**/update-requests/');
    await f.panel.getByRole('button', { name: 'Send profile update request', exact: true }).click();
    await expect(f.panel.getByLabel('Information to update', { exact: true })).toBeDisabled();
    await expect(f.panel.getByLabel('Instructions visible to the owner', { exact: true })).toBeDisabled();
    await expect(f.panel.getByRole('button', { name: 'Refresh requests', exact: true })).toBeDisabled();
    await expect(f.panel).not.toContainText('Fictional upstream private details.');
    await f.panel.getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(f.panel.getByRole('article')).toHaveCount(1);
    await expect(page.getByLabel('Phone number', { exact: true })).toHaveValue('Fictional separate phone draft');
    expect(commands).toHaveLength(2); expect(f.errors).toEqual([]);
});

test('an uncertain owner profile reply locks refresh and the original wording until exact retry', async ({ page }) => {
    const f = await fixture(page, true, { area: 'contact' });
    const commands = await interruptProfileAction(page, '**/profile-update-requests/*/respond/');
    await f.panel.getByLabel('Update for staff', { exact: true }).fill('Fictional original owner reply.');
    await f.panel.getByRole('button', { name: 'Send update for review', exact: true }).click();
    await expect(f.panel.getByLabel('Update for staff', { exact: true })).toBeDisabled();
    await expect(f.panel.getByRole('button', { name: 'Refresh requests', exact: true })).toBeDisabled();
    await expect(f.panel.getByRole('button', { name: 'Finished requests', exact: true })).toBeDisabled();
    await f.panel.getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(f.panel).toContainText('Ready for staff review');
    expect(commands).toHaveLength(2); expect(f.errors).toEqual([]);
});

test('a staff contact save retains its original fields through a lost response', async ({ page }) => {
    const f = await fixture(page);
    const commands = await interruptProfileAction(page, '**/contact/');
    await page.getByLabel('Phone number', { exact: true }).fill('5550109000');
    await page.getByRole('button', { name: 'Save contact information', exact: true }).click();
    await expect(page.getByLabel('Phone number', { exact: true })).toBeDisabled();
    await expect(page.getByLabel('Preferred name', { exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(page.getByLabel('Phone number', { exact: true })).toBeEnabled();
    await expect(page.getByLabel('Phone number', { exact: true })).toHaveValue('5550109000');
    expect(commands).toHaveLength(2); expect(f.errors).toEqual([]);
});

test('emergency priority and field controls recover with the original list and correct ordering limits', async ({ page }) => {
    const f = await fixture(page, true);
    await page.getByRole('button', { name: 'Manage emergency contacts', exact: true }).click();
    for (const [name, phone] of [['Fictional first contact', '5550101000'], ['Fictional second contact', '5550102000']]) {
        await page.getByRole('button', { name: 'Add emergency contact', exact: true }).click();
        const card = page.locator('[data-emergency-list] fieldset').last();
        await card.getByLabel('Name', { exact: true }).fill(name);
        await card.getByLabel('Phone number', { exact: true }).fill(phone);
    }
    await page.getByRole('button', { name: 'Move earlier: contact 2', exact: true }).click();
    const commands = await interruptProfileAction(page, '**/emergency-contacts/');
    await page.getByRole('button', { name: 'Save emergency contacts', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Add emergency contact', exact: true })).toBeDisabled();
    await expect(page.locator('[data-emergency-list] fieldset').first().getByLabel('Name', { exact: true })).toBeDisabled();
    await page.setViewportSize({ width: 320, height: 900 }); await accessible(page);
    await page.screenshot({ path: '/tmp/etsis-profile-recovery-phone.png', fullPage: true });
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true });
    await retry.focus(); await expect(retry).toBeFocused(); await retry.press('Space');
    await expect(page.locator('[data-emergency-list] fieldset').first().getByLabel('Name', { exact: true })).toHaveValue('Fictional second contact');
    await expect(page.getByRole('button', { name: 'Move earlier: contact 1', exact: true })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Move later: contact 2', exact: true })).toBeDisabled();
    expect(commands).toHaveLength(2); expect(f.errors).toEqual([]);
});

test('a saved response with a failed refresh permits only read recovery', async ({ page }) => {
    const f = await fixture(page, true, { area: 'contact' });
    const panel = f.panel;
    const button = name => panel.getByRole('button', { name, exact: true });
    await expect(panel.getByLabel('Update for staff', { exact: true })).toBeVisible();
    const base = '**/portal/api/profile-update-requests/';
    await page.route(base + '?*', route => route.fulfill({ status: 409, json: { error: 'Private diagnostic' } }), { times: 1 });
    await page.route(base + 'receipts/', async route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        expect(data).toEqual({ request_id: id(30), action: 'respond', version: 0, area: 'contact', message: 'Fictional reply' });
        await route.fulfill({ json: { items: [{ person_id: id(10), channel: 'owner', id: id(30), action: 'respond', area: 'contact',
            version: 1, status: 'responded', at: '2026-12-01T12:00:00Z' }] } });
    });
    await panel.getByLabel('Update for staff', { exact: true }).fill('Fictional reply');
    await button('Send update for review').click();
    await expect(panel.getByRole('alert')).toContainText('Your action was saved');
    await expect(button('Send update for review')).toBeDisabled();
    await expect(button('Retry original request')).toHaveCount(0);
    await button('Check saved profile request action').press('Enter');
    await expect(panel).toContainText('Ready for staff review');
    await expect(panel).not.toContainText('Private diagnostic');
    expect(f.calls.filter(c => c.path.endsWith('/respond/'))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test('an unverified check retains the owner draft and a mismatched receipt clears it', async ({ page }) => {
    const f = await fixture(page, true, { area: 'contact' });
    const commands = await interruptProfileAction(page, '**/profile-update-requests/*/respond/');
    const edit = f.panel.getByLabel('Update for staff', { exact: true });
    await edit.fill('Fictional protected owner response');
    await f.panel.getByRole('button', { name: 'Send update for review', exact: true }).click();
    const check = f.panel.getByRole('button', { name: 'Check saved profile request action', exact: true });
    let reads = 0;
    await page.route('**/profile-update-requests/receipts/', route => route.fulfill({ json: { items: ++reads === 1 ? []
        : [{ person_id: id(10), channel: 'owner', id: id(999), action: 'respond', area: 'contact', status: 'responded', version: 1, at: '2026-12-01T12:00:00Z' }] } }));
    await check.press('Enter');
    await expect(f.panel.getByRole('alert')).toContainText('No matching profile request receipt');
    await expect(edit).toBeDisabled();
    await expect(edit).toHaveValue('Fictional protected owner response');
    await check.press('Enter');
    await expect(f.panel).toContainText('Private request details cleared');
    await expect(f.panel).not.toContainText(id(30));
    await expect(f.panel.getByRole('article')).toHaveCount(0);
    await expect(edit).toHaveCount(0);
    expect(commands).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test('a profile response receipt clears an impossible current request status', async ({ page }) => {
    const f = await fixture(page, true, { area: 'contact' });
    await page.route('**/profile-update-requests/receipts/', route => route.fulfill({ json: { items: [{
        person_id: id(10), channel: 'owner', id: id(30), action: 'respond', area: 'contact',
        status: 'responded', version: 1, at: '2026-12-01T12:00:00Z', current: { status: 'closed', version: 1 },
    }] } }));
    const finder = f.panel.locator('details').filter({ hasText: 'Find my profile request receipts' });
    await finder.locator('summary').press('Enter');
    const reference = finder.getByLabel('Profile request reference', { exact: true });
    await reference.fill(id(30));
    await reference.press('Enter');
    await expect(f.panel).toContainText('Private request details cleared');
    await expect(f.panel).not.toContainText('Current request status');
    expect(f.errors).toEqual([]);
});

for (const problem of ['different area', 'lost access']) {
    test('an unsent profile reply stays private after ' + problem, async ({ page }) => {
        const f = await fixture(page, true, { area: 'contact' });
        const draft = f.panel.getByLabel('Update for staff', { exact: true });
        await draft.fill('Fictional private <b>draft</b>');
        await f.panel.getByRole('button', { name: 'Finished requests', exact: true }).click();
        const unsent = f.panel.getByRole('region', { name: 'Unsent profile request drafts' });
        await expect(unsent).toContainText('Fictional private <b>draft</b>');
        await expect(unsent.locator('b')).toHaveCount(0);
        await page.setViewportSize({ width: 320, height: 900 });
        await accessible(page);
        await page.route('**/profile-update-requests/?*', route => problem === 'lost access'
            ? route.fulfill({ status: 403, json: {} })
            : route.fulfill({ json: {
                person_id: id(10), channel: 'owner', area: null, finished: false, after: null, next_after: null,
                new_id: id(50), items: [{ id: id(30), area: 'addresses', owner_changed: false, version: 0,
                    status: 'requested', instructions: 'Wrong instructions', created_at: '2026-11-20T12:00:00Z' }],
            } }));
        await f.panel.getByRole('button', { name: 'Active requests', exact: true }).press('Enter');
        await expect(f.panel).toContainText('Private request details cleared');
        await expect(f.panel).not.toContainText('Fictional private');
        await expect(f.panel).not.toContainText('Wrong instructions');
        await expect(f.panel.getByRole('button', { name: 'Discard unsent draft' })).toHaveCount(0);
        expect(f.errors).toEqual([]);
    });
}

test('request list failure hides upstream diagnostics and keeps the active page until switching succeeds', async ({ page }) => {
    const f = await fixture(page, true, { area: 'contact' });
    const draft = f.panel.getByLabel('Update for staff', { exact: true });
    await draft.fill('Fictional retained response');
    const finished = f.panel.getByRole('button', { name: 'Finished requests', exact: true });
    await page.route('**/profile-update-requests/?*', route =>
        route.fulfill({ status: 503, json: { error: 'Private diagnostic' } }), { times: 1 });
    await finished.click();
    await expect(f.panel.getByRole('alert')).toHaveText('Profile requests could not be loaded. Try again.');
    await expect(page.locator('body')).not.toContainText('Private diagnostic');
    await expect(draft).toHaveValue('Fictional retained response');
    await finished.press('Enter');
    await expect(f.panel).toContainText('No finished requests.');
    await f.panel.getByRole('button', { name: 'Active requests', exact: true }).click();
    await expect(draft).toHaveValue('Fictional retained response');
});

test('an interrupted education receipt read keeps the draft locked and a different person clears the editor', async ({ page }) => {
    const f = await fixture(page, true, { area: 'education' });
    await f.panel.getByRole('button', { name: 'Open educational background', exact: true }).click();
    const editor = page.getByRole('region', { name: 'Institutions attended editor', exact: true });
    await editor.getByText('Fictional School', { exact: true }).click();
    await editor.getByLabel('Attended through', { exact: true }).fill('2024-06-30');
    const reason = editor.getByLabel('Reason for update', { exact: true });
    await reason.fill('Fictional protected change.');
    const commands = await interruptProfileAction(page, '**/portal/api/education/');
    await editor.getByRole('button', { name: 'Save background', exact: true }).click();
    let attempts = 0;
    await page.route('**/education/receipt/', route => ++attempts === 1
        ? route.fulfill({ status: 409, json: { error: 'Fictional private diagnostic' } })
        : route.fulfill({ json: { receipt: { version: 2, person_id: id(99), action: 'details_updated',
            recorded_at: '2026-12-01T12:00:00Z' } } }));
    const check = editor.getByRole('button', { name: 'Check saved education action', exact: true });
    await check.press('Enter');
    await expect(editor.getByRole('alert')).toContainText('No matching education receipt');
    await expect(editor).not.toContainText('Fictional private diagnostic');
    await expect(reason).toBeDisabled();
    await expect(reason).toHaveValue('Fictional protected change.');
    await check.press('Enter');
    await expect(editor).toContainText('Private workflow details have been cleared');
    await expect(reason).toHaveCount(0);
    await expect(editor).not.toContainText('Fictional School');
    expect(commands).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test('staff contact checks keep an unverified edit locked and clear it on a wrong-person receipt', async ({ page }) => {
    const f = await fixture(page);
    const commands = await interruptProfileAction(page, '**/contact/');
    const phone = page.getByLabel('Phone number', { exact: true });
    await phone.fill('5550109000');
    await page.getByRole('button', { name: 'Save contact information', exact: true }).click();
    let reads = 0;
    await page.route('**/contact-receipts/', route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        expect(data.submission).toEqual(commands[0]);
        return ++reads === 1
            ? route.fulfill({ status: 503, json: { error: 'Fictional private diagnostic' } })
            : route.fulfill({ json: { receipt: { version: 1, area: 'contact', person_id: id(99),
                recorded_at: '2026-12-01T12:00:00Z' } } });
    });
    const check = page.getByRole('button', { name: 'Check saved change', exact: true });
    await check.press('Enter');
    await expect(page.getByText('No matching change could be verified.', { exact: true })).toBeVisible();
    await expect(page.locator('body')).not.toContainText('Fictional private diagnostic');
    await expect(phone).toBeDisabled();
    await expect(phone).toHaveValue('5550109000');
    await check.press('Space');
    await expect(page.locator('body')).toContainText('Private workflow details have been cleared');
    await expect(phone).toHaveCount(0);
    expect(commands).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test('an account change cannot silently turn an unsent closure into cancellation', async ({ page }) => {
    const f = await fixture(page, false, { identityRows: true, area: 'contact' });
    const note = f.panel.getByLabel('Resolution note visible to the owner');
    const outcome = f.panel.getByLabel('Request outcome');
    await note.fill('Fictional closure draft.');
    await expect(outcome).toHaveValue('close');
    await page.route('**/update-requests/?*', route => route.fulfill({ json: {
        person_id: id(10), channel: 'staff', area: null, finished: false, after: null, next_after: null, new_id: id(60),
        items: [{ id: id(30), area: 'contact', owner_changed: true, status: 'requested', version: 0,
            instructions: 'Fictional profile request.', created_at: '2026-11-20T12:00:00Z' }],
    } }));
    const refresh = f.panel.getByRole('button', { name: 'Refresh requests' });
    await refresh.press('Enter');
    await expect(outcome).toHaveValue('');
    await expect(note).toHaveValue('Fictional closure draft.');
    await f.panel.getByRole('button', { name: 'Save request outcome' }).press('Enter');
    await expect(outcome).toBeFocused();
    await note.fill('Fictional revised draft.');
    await refresh.press('Enter');
    await expect(outcome).toHaveValue('');
    await expect(note).toHaveValue('Fictional revised draft.');
    expect(f.calls).toEqual([]);
    await outcome.selectOption('cancel');
    await expect(outcome).toHaveValue('cancel');
});

for (const [field, value] of Object.entries({ person_id: id(99), channel: 'staff', area: 'contact',
    after: id(33), finished: true, next_after: id(30) })) {
    test('owner profile refresh clears private requests on a mismatched ' + field, async ({ page }) => {
        const f = await fixture(page, true);
        await f.panel.getByLabel('Update for staff').fill('Fictional private response.');
        await page.route('**/profile-update-requests/?*', route => route.fulfill({ json: {
            person_id: id(10), channel: 'owner', area: null, after: null, finished: false, next_after: null,
            new_id: id(90), [field]: value, items: [{ id: id(30), owner_changed: false, status: 'requested', version: 0,
                area: 'addresses', instructions: 'Fictional unrelated request.', created_at: '2026-11-20T12:00:00Z' }],
        } }));
        await f.panel.getByRole('button', { name: 'Refresh requests' }).press('Enter');
        await expect(f.panel.getByRole('alert')).toContainText('Private request details cleared');
        await expect(f.panel.getByRole('article')).toHaveCount(0);
        await expect(f.panel.locator('textarea')).toHaveCount(0);
        expect(f.calls).toEqual([]);
    });
}

for (const owner of [true, false]) {
    for (const field of ['person_id', 'channel', 'given_name', 'family_name', 'institutional_id']) {
        test(`${owner ? 'owner' : 'staff'} recorded identity rejects a substituted ${field}`, async ({ page }) => {
            const f = await fixture(page, owner, { area: 'identity', identityRows: true });
            const item = { person_id: id(10), channel: owner ? 'owner' : 'staff', given_name: 'Fictional borrowed',
                family_name: 'Record', institutional_id: 'OTHER-99' };
            item[field] = { person_id: id(99), channel: owner ? 'staff' : 'owner', given_name: ' ', family_name: 'a'.repeat(192),
                institutional_id: '../unexpected' }[field];
            await page.route('**/*update-requests/identity/', route => route.fulfill({ json: item }));
            await f.panel.getByRole('button', { name: 'Review recorded identity', exact: true }).click();
            await expect(f.panel).toContainText('Private request details cleared');
            await expect(f.panel).not.toContainText('Fictional borrowed');
            await expect(f.panel.getByRole('button', { name: 'Edit person names', exact: true })).toHaveCount(0);
            expect(f.errors).toEqual([]);
        });
    }
}

test('a profile correction cannot accept the current identity of another person as confirmation', async ({ page }) => {
    const f = await identityNameDraft(page);
    await page.route('**/update-requests/identity/', route => route.fulfill({ json: {
        person_id: id(99), channel: 'staff', given_name: 'Fictional unrelated', family_name: 'Record', institutional_id: 'OTHER-99',
    } }));
    await f.panel.getByRole('button', { name: 'Save person names', exact: true }).click();
    await expect(f.panel).toContainText('Private request details cleared');
    await expect(f.panel).not.toContainText('Fictional unrelated');
    await expect(f.panel.getByRole('textbox')).toHaveCount(0);
    expect(f.calls.filter(call => call.path.endsWith('/profile/'))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

for (const [field, value] of [['person_id', id(19)], ['channel', 'staff'], ['area', 'education'], ['action', 'close']]) {
    test(`an owner reply with a different ${field} clears private details without confirming the write`, async ({ page }) => {
        const f = await fixture(page, true, { area: 'contact' });
        let writes = 0;
        await page.route('**/profile-update-requests/*/respond/', async route => {
            writes++;
            await route.fulfill({ json: { id: id(30), person_id: id(10), channel: 'owner', action: 'respond',
                area: 'contact', status: 'responded', version: 1, [field]: value } });
        });
        const edit = f.panel.getByLabel('Update for staff', { exact: true });
        await edit.fill('Fictional private reply');
        await f.panel.getByRole('button', { name: 'Send update for review', exact: true }).press('Enter');
        await expect(f.panel.getByRole('alert')).toContainText('Private request details cleared');
        await expect(f.panel).not.toContainText('Response recorded');
        await expect(f.panel).not.toContainText(id(30));
        await expect(edit).toHaveCount(0);
        expect(writes).toBe(1);
        expect(f.errors).toEqual([]);
    });
}

test('an owner asks the office to correct their recorded identity without changing it', async ({ page }) => {
    const f = await fixture(page, true, { initialRows: [] });
    await expect(f.panel).toContainText('No active profile update requests.');
    await f.panel.getByRole('button', { name: 'Ask the office to correct a record', exact: true }).click();
    const form = f.panel.getByRole('form', { name: 'Ask the office to correct a record' });
    await expect(form.getByLabel('Record to correct', { exact: true })).toBeFocused();
    await expect(form.getByLabel('Record to correct', { exact: true }).locator('option')).toHaveText(['Recorded identity', 'Profile photo', 'Sign-in email address']);
    await form.getByLabel('What needs correcting?', { exact: true }).fill('Fictional <img src=x onerror=unsafe()> family name spelling');
    await form.getByRole('button', { name: 'Send correction request', exact: true }).click();
    await expect(f.panel.getByRole('article')).toHaveCount(1);
    await expect(f.panel.getByRole('article')).toContainText('Ready for staff review');
    await expect(f.panel.getByRole('article')).toContainText('Your request: Fictional <img src=x onerror=unsafe()> family name spelling');
    await expect(f.panel.locator('img')).toHaveCount(0);
    await expect(f.panel.getByLabel('Update for staff', { exact: true })).toHaveCount(0);
    await expect(f.panel.getByRole('button', { name: 'Review recorded identity', exact: true })).toBeVisible();
    const ask = f.calls.find(call => call.path === '/portal/api/profile-update-requests/');
    expect(ask.data).toEqual({ request_id: id(50), area: 'identity', message: 'Fictional <img src=x onerror=unsafe()> family name spelling' });
    expect(ask.csrf).toBe('fictional-test-token');
    expect(f.calls.some(call => call.path.includes('/profile/') || call.path.includes('/contact/'))).toBe(false);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(f.errors).toEqual([]);
});

test('an owner request for an area that is already open keeps the draft and explains why', async ({ page }) => {
    const f = await fixture(page, true, { initialRows: [], stale: true });
    await f.panel.getByRole('button', { name: 'Ask the office to correct a record', exact: true }).click();
    const form = f.panel.getByRole('form', { name: 'Ask the office to correct a record' });
    await form.getByLabel('Record to correct', { exact: true }).selectOption('photo');
    await form.getByLabel('What needs correcting?', { exact: true }).fill('Fictional photo is outdated');
    await form.getByRole('button', { name: 'Send correction request', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('There is already an open request for this record');
    await expect(form.getByLabel('What needs correcting?', { exact: true })).toHaveValue('Fictional photo is outdated');
    expect(f.calls).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test('staff find an owner request in the review list, open the person and close it', async ({ page }) => {
    const person = id(10);
    const initialRows = [{ id: id(31), area: 'identity', origin: 'owner', status: 'responded', version: 0,
        instructions: null, response: 'Fictional: my given name is Fictionel.', resolution: null,
        created_at: '2026-11-21T09:00:00Z' }];
    const queued = [{ id: id(31), area: 'identity', area_label: 'Recorded identity', origin: 'owner',
        ready_at: '2026-11-21T09:00:00Z', owner_changed: false,
        person: { id: person, given_name: 'Fictional', family_name: 'Person', institutional_id: 'S-FICTIONAL' } }];
    const f = await fixture(page, false, { initialRows, workspace: 'none', reviewQueue: before => ({
        items: before ? [] : queued, before, next_before: null }) });
    await page.getByRole('button', { name: 'Profile requests to review' }).first().click();
    const list = page.getByRole('list', { name: 'Profile requests to review' });
    await expect(list.getByRole('listitem')).toHaveCount(1);
    await expect(list).toContainText('Fictional Person');
    await expect(list).toContainText('S-FICTIONAL · Recorded identity · Asked by the person');
    await expect(list).not.toContainText('Fictionel');
    await accessible(page);
    await list.getByRole('button', { name: 'Open profile requests', exact: true }).click();
    await expect(f.panel.getByRole('article')).toContainText('Request from the person: Fictional: my given name is Fictionel.');
    await f.panel.getByLabel('Resolution note visible to the owner').fill('Fictional: we corrected the spelling.');
    await f.panel.getByRole('button', { name: 'Save request outcome', exact: true }).click();
    await expect(f.panel).toContainText('No active profile update requests.');
    expect(f.calls.map(call => [call.path, call.data.action, call.data.version])).toEqual([
        [`/sis/ui/people/${person}/update-requests/${id(31)}/resolve/`, 'close', 0]]);
    expect(f.errors).toEqual([]);
});


test('staff check one listed person\'s directory privacy from the review list', async ({ page }) => {
    const person = id(10), unlinked = id(12), student = id(13);
    const row = (key, who, given, family) => ({ id: key, area: 'identity', area_label: 'Recorded identity', origin: 'owner',
        ready_at: '2026-11-21T09:00:00Z', owner_changed: false,
        person: { id: who, given_name: given, family_name: family, institutional_id: `S-${family.toUpperCase()}` } });
    const f = await fixture(page, false, { initialRows: [], workspace: 'none',
        reviewQueue: before => ({ items: before ? [row(id(31), unlinked, 'Fictional', 'Applicant')]
            : [row(id(33), person, 'Fictional', 'Person')], before, next_before: before ? null : id(33) }),
        reviewPrivacy: who => who === person ? { person_id: person, student_id: student, name: 'Fictional Person',
            institutional_id: 'S-PERSON', directory_sharing_restricted: false, status: 'restricted', as_of: '2026-11-21',
            timezone: 'America/Chicago' } : { person_id: unlinked, student_id: null } });
    await page.getByRole('button', { name: 'Profile requests to review' }).first().click();
    const list = page.getByRole('list', { name: 'Profile requests to review' });
    await expect(list.getByRole('listitem')).toHaveCount(1);
    expect(f.fetches.filter(path => path.includes('/directory-privacy/'))).toEqual([]);
    const check = list.getByRole('button', { name: 'Check directory privacy for Fictional Person', exact: true });
    await check.click();
    await expect(check).toHaveAttribute('aria-expanded', 'true');
    const notice = page.getByRole('region', { name: 'Student directory privacy', exact: true });
    await expect(notice).toContainText('Fictional Person · S-PERSON');
    await expect(notice).toContainText('FERPA directory restriction recorded');
    await accessible(page);
    await page.getByRole('button', { name: 'Close privacy notice', exact: true }).click();
    await expect(notice).toHaveCount(0);
    await expect(check).toBeFocused();
    await expect(check).toHaveAttribute('aria-expanded', 'false');
    await check.click();
    await expect(notice).toContainText('FERPA directory restriction recorded');
    await page.getByRole('button', { name: 'Older requests to review', exact: true }).click();
    await expect(page.getByRole('list', { name: 'Profile requests to review' })).toContainText('Fictional Applicant');
    await expect(page.getByRole('region', { name: 'Student directory privacy', exact: true })).toHaveCount(0);
    await page.getByRole('list', { name: 'Profile requests to review' })
        .getByRole('button', { name: 'Check directory privacy for Fictional Applicant', exact: true }).click();
    await expect(page.getByText('No student record is linked to this person.')).toBeVisible();
    expect(f.fetches.filter(path => path.includes('/directory-privacy/'))).toEqual([
        `/sis/ui/people/${person}/profile-review/directory-privacy/`,
        `/sis/ui/people/${person}/profile-review/directory-privacy/`,
        `/sis/ui/people/${unlinked}/profile-review/directory-privacy/`]);
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('a denied directory notice in the review list clears its identity', async ({ page }) => {
    const person = id(10);
    const f = await fixture(page, false, { initialRows: [], workspace: 'none',
        reviewQueue: before => ({ items: [{ id: id(31), area: 'photo', area_label: 'Profile photo', origin: 'owner',
            ready_at: '2026-11-21T09:00:00Z', owner_changed: false, person: { id: person, given_name: 'Fictional',
                family_name: 'Person', institutional_id: 'S-FICTIONAL' } }], before, next_before: null }) });
    await page.getByRole('button', { name: 'Profile requests to review' }).first().click();
    await page.getByRole('button', { name: 'Check directory privacy for Fictional Person', exact: true }).click();
    const notice = page.getByRole('region', { name: 'Student directory privacy', exact: true });
    await expect(notice).toContainText('Student privacy status is no longer available to this account.');
    await expect(notice).not.toContainText('S-FICTIONAL');
    expect(f.errors).toEqual([]);
});


test('an owner asks to move their sign-in to a new email address without changing it', async ({ page }) => {
    const f = await fixture(page, true, { initialRows: [] });
    await f.panel.getByRole('button', { name: 'Ask the office to correct a record', exact: true }).click();
    const form = f.panel.getByRole('form', { name: 'Ask the office to correct a record' });
    const email = form.getByLabel('New sign-in email address', { exact: true });
    await expect(email).toBeHidden();
    await form.getByLabel('Record to correct', { exact: true }).selectOption('email');
    await expect(email).toBeVisible();
    await expect(email).toHaveAttribute('type', 'email');
    await expect(email).toHaveAttribute('required', '');
    await expect(email).toHaveAccessibleDescription(/Staff confirm the request with you before changing anything/);
    await form.getByLabel('What needs correcting?', { exact: true }).fill('Fictional: I no longer use my school address.');
    await form.getByRole('button', { name: 'Send correction request', exact: true }).click();
    expect(f.calls).toHaveLength(0);
    await email.fill(' Fictional.New@Example.Invalid ');
    await form.getByRole('button', { name: 'Send correction request', exact: true }).click();
    const card = f.panel.getByRole('article');
    await expect(card).toHaveCount(1);
    await expect(card).toContainText('Sign-in email address');
    await expect(card).toContainText('Requested sign-in email: fictional.new@example.invalid');
    await expect(card).not.toContainText('Confirm this request with the person');
    await expect(card.getByRole('button')).toHaveCount(0);
    const ask = f.calls.find(call => call.path === '/portal/api/profile-update-requests/');
    expect(ask.data).toEqual({ request_id: id(50), area: 'email', message: 'Fictional: I no longer use my school address.',
        requested_email: 'Fictional.New@Example.Invalid' });
    expect(ask.csrf).toBe('fictional-test-token');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(f.errors).toEqual([]);
});

test('an owner switching away from a sign-in email request sends no address', async ({ page }) => {
    const f = await fixture(page, true, { initialRows: [] });
    await f.panel.getByRole('button', { name: 'Ask the office to correct a record', exact: true }).click();
    const form = f.panel.getByRole('form', { name: 'Ask the office to correct a record' });
    await form.getByLabel('Record to correct', { exact: true }).selectOption('email');
    await form.getByLabel('New sign-in email address', { exact: true }).fill('fictional.new@example.invalid');
    await form.getByLabel('Record to correct', { exact: true }).selectOption('photo');
    await expect(form.getByLabel('New sign-in email address', { exact: true })).toBeHidden();
    await form.getByLabel('What needs correcting?', { exact: true }).fill('Fictional photo is outdated');
    await form.getByRole('button', { name: 'Send correction request', exact: true }).click();
    await expect(f.panel.getByRole('article')).toHaveCount(1);
    const ask = f.calls.find(call => call.path === '/portal/api/profile-update-requests/');
    expect(ask.data).toEqual({ request_id: id(50), area: 'photo', message: 'Fictional photo is outdated' });
    expect(f.errors).toEqual([]);
});

test('a refused sign-in email address keeps the draft and says to choose another', async ({ page }) => {
    const f = await fixture(page, true, { initialRows: [], askFailure: { status: 422, json: {
        error: 'This is already your sign-in email address.',
        errors: [{ field: 'requested_email', message: 'This is already your sign-in email address.' }] } } });
    await f.panel.getByRole('button', { name: 'Ask the office to correct a record', exact: true }).click();
    const form = f.panel.getByRole('form', { name: 'Ask the office to correct a record' });
    await form.getByLabel('Record to correct', { exact: true }).selectOption('email');
    await form.getByLabel('New sign-in email address', { exact: true }).fill('fictional.current@example.invalid');
    await form.getByLabel('What needs correcting?', { exact: true }).fill('Fictional request');
    await form.getByRole('button', { name: 'Send correction request', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('Enter a different address.');
    await expect(form.getByLabel('New sign-in email address', { exact: true })).toHaveValue('fictional.current@example.invalid');
    await expect(form.getByLabel('What needs correcting?', { exact: true })).toHaveValue('Fictional request');
    expect(f.errors).toEqual([]);
});

test('staff see a proposed sign-in email with an identity warning and open the sign-in account', async ({ page }) => {
    const initialRows = [{ id: id(32), area: 'email', origin: 'owner', status: 'responded', version: 0,
        instructions: null, response: 'Fictional: please move my sign-in.', resolution: null,
        requested_email: 'fictional.taken@example.invalid', requested_email_in_use: true,
        created_at: '2026-11-21T09:00:00Z' }];
    const f = await fixture(page, false, { initialRows });
    const card = f.panel.getByRole('article');
    await expect(card).toContainText('Requested sign-in email: fictional.taken@example.invalid');
    await expect(card).toContainText('Confirm this request with the person through contact details already on file');
    await expect(card).toContainText('Another sign-in account already uses this address.');
    await expect(card.getByRole('button', { name: 'Open sign-in account', exact: true })).toBeVisible();
    await accessible(page);
    await page.setViewportSize({ width: 375, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(f.errors).toEqual([]);
});

test('an owner listing that reveals whether a proposed address is taken is refused', async ({ page }) => {
    const initialRows = [{ id: id(33), area: 'email', origin: 'owner', status: 'responded', version: 0,
        instructions: null, response: 'Fictional: please move my sign-in.', resolution: null,
        requested_email: 'fictional.taken@example.invalid', requested_email_in_use: true,
        created_at: '2026-11-21T09:00:00Z' }];
    const f = await fixture(page, true, { initialRows });
    await expect(f.panel).not.toContainText('fictional.taken@example.invalid');
    await expect(f.panel.getByRole('article')).toHaveCount(0);
    expect(f.errors).toEqual([]);
});
