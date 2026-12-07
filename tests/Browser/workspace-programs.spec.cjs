const {historyCheckResult}=require('./support/history-check-contract.cjs');
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = number => `01K000000000000000000000${String(number).padStart(2, '0')}`;

test('program publication support returns to the retained program page with focus', async ({ page }) => {
    const f = await fixture(page);
    const checks = [];
    const supportReceipts = [];
    await page.route('**/sis/history-checks/**', async route => {
        const path = new URL(route.request().url()).pathname;
        checks.push({ path, csrf: route.request().headers()['x-csrf-token'] });
        const payload = historyCheckResult(path, path.endsWith('/history/') ? { items: supportReceipts, next_after: null } : {
            result: { status: 'verified', events_checked: 1, records_checked: 1, issues: [], records_changed: false },
            receipt: { reference: id(50), status: 'verified', events_checked: 1, checked_at: '2026-11-25T12:00:00Z' },
        });
        if (payload.receipt) supportReceipts.unshift(payload.receipt);
        await route.fulfill({ json: payload });
    });
    await page.getByRole('button', { name: 'Published program details', exact: true }).click();
    const trigger = page.getByRole('button', { name: 'Check program publication history', exact: true });
    await expect(trigger.locator('.bi')).toHaveCount(1);
    await trigger.click();
    await expect(page.locator('#drawer-body')).toContainText('Program checks include recorded cohort definitions');
    await page.getByRole('button', { name: 'Run history check', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Current check result' })).toContainText('Retained publications checked: 1');
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(trigger).toBeFocused();
    expect(checks.find(call => call.path.endsWith('/run/')).csrf).toBe('fictional-test-token');
    expect(checks.every(call => call.path.includes(`/program/${id(1)}/`))).toBe(true);
    expect(f.calls.some(call => /\/(save|commit|review)\/$/.test(call.path))).toBe(false);
    expect(f.errors).toEqual([]);
});

test('program publication support stays hidden from catalog-only staff', async ({ page }) => {
    const f = await fixture(page);
    await page.goto('/admin/catalog-only-fixture/');
    await page.locator('.workspace-nav-link[data-workspace="courses"]').click();
    await page.getByRole('link', { name: 'Programs', exact: true }).click();
    await page.getByRole('button', { name: 'Computer Science', exact: true }).click();
    await page.getByRole('button', { name: 'Program details & publications', exact: true }).click();
    await page.getByRole('button', { name: 'Published program details', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Check program publication history', exact: true })).toHaveCount(0);
    expect(f.calls.some(call => call.path.includes('/history-checks/'))).toBe(false);
    expect(f.errors).toEqual([]);
});

async function fixture(page, options = {}) {
    const calls = [], errors = [], publications = [];
    let definition = { code: 'BSCS', title: 'Computer Science', description: options.description || null, classifications: { department: null, academic_level: null, award: null, school: null, field_of_study: null, campus: null, additional_campuses: [], department_school: null, additional_departments: [] } };
    const rows = [
        { id: id(3), kind: 'department', code: 'SCI', title: 'Sciences', active: true, school_id: id(7), school: { id: id(7), code: 'ARTS', title: 'College of Arts <b>fictional</b>' } },
        { id: id(4), kind: 'academic_level', code: 'UG', title: 'Undergraduate', active: true },
        { id: id(7), kind: 'school', code: 'ARTS', title: 'College of Arts <b>fictional</b>', active: true },
        { id: id(8), kind: 'field_of_study', code: '11.0701', title: 'Computer Science', active: true },
        { id: id(9), kind: 'campus', code: 'MAIN', title: 'Fictional Main <b>Campus</b>', active: true },
        { id: id(10), kind: 'campus', code: 'EAST', title: 'Fictional East <img src=x onerror=alert(1)>', active: true },
        { id: id(11), kind: 'campus', code: 'WEST', title: 'Fictional West Campus', active: true },
        { id: id(5), kind: 'award', code: 'BA', title: 'Bachelor of Arts <script>fictional</script>', active: true },
    ];
    if (options.jointOwners) for (let index = 0; index < 6; index++) rows.push({
        id: id(60 + index), kind: 'department', code: `JOINT.${index}`, title: `Fictional joint department ${index}`,
        active: true, school_id: id(70 + index), school: { id: id(70 + index), code: `COL.${index}`, title: `Fictional joint college ${index} <b>example</b>` },
    });
    let detailsFailure = !!options.detailsFailure;
    let reviews = 0, accepted = null;
    const specializations = options.specializations ? Array.from({length:23},(_,i)=>({id:id(30+i),program_id:id(1),code:`FOCUS.${String(i).padStart(2,'0')}`,title:`Fictional specialization ${i} <b>example</b>`,description:'A fictional description.',revision:1,active:true,kind:'specialization'})) : [];
    if (options.linked) specializations[0].kind = 'major';
    let specializationFailure = !!options.specializationFailure;
    let institutionFailure = !!options.institutionFailure;
    let institution = {revision:0,minimum:0,maximum:1,default_maximum:1};
    let programPolicy = {revision:0,minimum:0,maximum:null,default_maximum:null,component_sharing:"one_component",kind_limits:{}};
    if (options.linked) {
        institution = { ...institution, maximum: 3, default_maximum: 2 };
        programPolicy = { ...programPolicy, minimum: 1, maximum: 2, kind_limits: { major: { minimum: 1, maximum: 1 }, concentration: { minimum: 0, maximum: 1 } } };
    }
    const specializationSnapshot = () => ({program_id:id(1),component_sharing:programPolicy.component_sharing,component_exclusions:programPolicy.component_exclusions||[],kind_limits:programPolicy.kind_limits,institution:{revision:institution.revision,maximum:institution.maximum,default_maximum:institution.default_maximum},program:{revision:programPolicy.revision,minimum:programPolicy.minimum,maximum:programPolicy.maximum},effective:{minimum:programPolicy.minimum,maximum:programPolicy.maximum??institution.default_maximum},offered:specializations.filter(s=>s.active).map(({id,code,title,description,revision,kind,department,parent_major,additional_departments})=>({id,code,title,description,revision,kind,department:department??null,parent_major:parent_major??null,additional_departments:additional_departments??[]}))});
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        if (data) calls.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/programs/') result = { items: [{ id: id(1), code: definition.code, title: definition.title }], next_after: null };
        else if (path === `/sis/programs/${id(1)}/details/`) {
            if (data && detailsFailure) { detailsFailure = false; await route.fulfill({ status: 409, json: { error: 'Fictional draft conflict. Review and retry.' } }); return; }
            if (data) definition = { code: data.code, title: data.title, description: data.description, classifications: Object.fromEntries(['department', 'academic_level', 'award', 'school', 'field_of_study', 'campus'].map(kind => {
                const row = rows.find(row => row.id === data[`${kind}_id`]);
                return [kind, row ? { id: row.id, code: row.code, title: row.title } : null];
            })) };
            if (data) definition.classifications.additional_campuses = (data.additional_campus_ids || []).map(site => {
                const row = rows.find(value => value.id === site);
                return { id: row.id, code: row.code, title: row.title };
            });
            if (data) {
                definition.classifications.department_school = rows.find(row => row.id === data.department_id)?.school || null;
                definition.classifications.additional_departments = data.additional_department_ids.map(owner => {
                    const row = rows.find(row => row.id === owner);
                    return { id: row.id, code: row.code, title: row.title, school: row.school };
                });
            }
            result = { id: id(1), definition, revision: 'a'.repeat(64) };
        } else if (path === `/sis/programs/${id(1)}/specializations/page/`) {
            const matches = specializations.filter(row=>(!data.kind||row.kind===data.kind)&&(!data.after||row.id>data.after)&&`${row.code} ${row.title}`.toLowerCase().includes(data.search.toLowerCase())).sort((a,b)=>a.id.localeCompare(b.id));
            result={program:{id:id(1),code:definition.code,title:definition.title},items:matches.slice(0,20).map(({description,...row})=>row),next_after:matches.length>20?matches[19].id:null};
        } else if (path === `/sis/programs/${id(1)}/specializations/save/`) {
            if (specializationFailure) {specializationFailure=false;await route.fulfill({status:409,json:{error:'Reload this specialization before saving your changes.'}});return;}
            const previous=data.id?specializations.find(row=>row.id===data.id):null;
            result={...data,id:previous?.id||id(99),program_id:id(1),code:data.code.trim().toUpperCase(),revision:(previous?.revision||0)+1,parent_major:data.parent_major_id ? (({id,code,title})=>({id,code,title}))(specializations.find(row=>row.id===data.parent_major_id)) : null,department:data.department_id ? rows.find(row => row.id === data.department_id) : null,additional_departments:(data.additional_department_ids||[]).map(owner=>rows.find(row=>row.id===owner))};
            if(previous) Object.assign(previous,result);else specializations.push(result);
        } else if (path === `/sis/programs/${id(1)}/specializations/policy/`) {
            if(data){
                if((data.maximum??institution.default_maximum)>institution.maximum || data.minimum>(data.maximum??institution.default_maximum)) {
                    await route.fulfill({status:422,json:{error:'Please correct the highlighted fields.',errors:[{field:'minimum',message:'The required number must fit within the program maximum.'}]}});return;
                }
                programPolicy={...programPolicy,...data,revision:programPolicy.revision+1};result={status:'saved'};
            }else{
                const invalid=(programPolicy.maximum??institution.default_maximum)>institution.maximum||programPolicy.minimum>(programPolicy.maximum??institution.default_maximum);
                result={program:{id:id(1),code:definition.code,title:definition.title},institution,settings:programPolicy,offered:specializations.filter(choice=>choice.active),effective:invalid?null:specializationSnapshot().effective,errors:invalid?[{field:'maximum',message:'Outside institutional policy.'}]:[],can_manage_institution:!options.catalogOnly};
            }
        } else if(path==='/sis/catalog/specialization-policy/') {
            if (institutionFailure) { institutionFailure = false; await route.fulfill({status:409,json:{error:'Fictional institutional save conflict. Review the boundaries again.'}}); return; }
            institution={...institution,...data,revision:institution.revision+1};result={status:'saved'};
        } else if (path.startsWith(`/sis/programs/${id(1)}/specializations/`)) {
            result=specializations.find(row=>row.id===path.split('/').at(-2));
        } else if (path === `/sis/programs/${id(1)}/assistance/`) {
            if (data && options.assistanceFailure) {
                await route.fulfill({ status: 503, json: { error: 'The assistance provider rejected authentication. Ask an administrator to check the AI credential and authentication setting. Your draft is unchanged.' } }); return;
            }
            if (data && options.editWhileRunning) await page.getByRole('textbox', { name: 'Program description', exact: true }).fill('My later edit');
            result = data ? { task: data.task, advice: { summary: '<script>window.programAiExecuted = true</script> Review this suggestion.', suggestions: ['Verify the description.'], description: 'A fictional program <img src=x onerror=alert(1)>.' } } : {
                enabled: !options.assistanceDisabled, label: 'Fictional provider', tasks: options.tasks || ['description', ...(definition.description ? ['rewrite', 'expand'] : [])], revision: 'b'.repeat(64), saved_revision: 'a'.repeat(64),
                draft: { kind: 'academic_program', code: definition.code, title: definition.title, description: definition.description, classifications: Object.fromEntries(Object.entries(definition.classifications).map(([kind, row]) => [kind, Array.isArray(row) ? row.map(site => ({ code: site.code, title: site.title })) : row ? { code: row.code, title: row.title } : null])) },
            };
        } else if (path.startsWith('/sis/catalog/classifications/') && path.endsWith('/save/')) {
            const previous = data.id ? rows.find(row => row.id === data.id) : null;
            result = { ...data, id: data.id || id(88), kind: path.split('/')[4], revision: 'r'.repeat(64), school: rows.find(row => row.id === data.school_id) || null };
            if (previous) Object.assign(previous, result); else rows.push(result);
        } else if (path.startsWith('/sis/catalog/classifications/')) {
            result = { items: rows.filter(row => row.kind === path.split('/')[4] && `${row.code} ${row.title}`.toLowerCase().includes(data.search.toLowerCase())), next_after: null };
        } else if (path === '/sis/academic-years/') result = { items: [{ id: id(2), code: '2024-2025' }].filter(year => year.code.includes(data.search)), next_after: null };
        else if (path.endsWith('/publication/review/')) {
            accepted = { academic_year_id: data.academic_year_id, academic_year_code: '2024-2025', catalog_revision: publications.length + 1,
                definition: JSON.parse(JSON.stringify(definition)), specializations: JSON.parse(JSON.stringify(specializationSnapshot())), reason: data.reason, review_token: `fictional-program-proof-${++reviews}` };
            result = accepted;
        } else if (path.endsWith('/publication/commit/')) {
            publications.push({ ...accepted, version_id: id(6), version: publications.length + 1, effective_at: '2026-11-10T12:00:00Z' });
            result = { operation_id: id(6) };
        } else if (path.endsWith('/publication/page/')) result = { items: publications, next_cursor: null };
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="courses"]').click();
    await page.getByRole('link', { name: 'Programs', exact: true }).click();
    await page.getByRole('button', { name: 'Computer Science', exact: true }).click();
    await page.getByRole('button', { name: 'Program details & publications', exact: true }).click();
    return { calls, errors };
}

async function accessible(page) {
    await page.setViewportSize({ width: 375, height: 812 });
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => ({
        id: item.id,
        nodes: item.nodes.map(node => ({ target: node.target, summary: node.failureSummary })),
    }))).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
}

test('program details and classifications are edited together and explicitly reviewed for an academic year', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('textbox', { name: 'Program title', exact: true }).fill('Fictional Science');
    await page.getByRole('textbox', { name: 'Program description', exact: true }).fill('A fictional description <img src=x onerror=alert(1)>');
    for (const [category, code] of [['department', 'SCI'], ['academic level', 'UG'], ['award', 'BA'], ['school/college', 'ARTS'], ['field of study', '11.0701'], ['primary campus/site', 'MAIN']]) {
        await page.getByRole('button', { name: `Choose ${category}`, exact: true }).click();
        await page.getByRole('button', { name: `Choose ${code}`, exact: true }).click();
    }
    await expect(page.getByRole('textbox', { name: 'Program title', exact: true })).toHaveValue('Fictional Science');
    await expect(page.getByRole('button', { name: 'Publish for an academic year', exact: true })).toBeDisabled();
    await accessible(page);
    await page.getByRole('button', { name: 'Save program details', exact: true }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Program details saved.' })).toBeVisible();
    await page.getByRole('button', { name: 'Publish for an academic year', exact: true }).click();
    await page.getByLabel('Reason for program publication', { exact: true }).fill('Fictional reviewed 2024 requirements context');
    await page.getByRole('button', { name: 'Choose academic year', exact: true }).click();
    await page.getByRole('button', { name: 'Use academic year 2024-2025', exact: true }).click();
    await expect(page.getByLabel('Reason for program publication', { exact: true })).toHaveValue('Fictional reviewed 2024 requirements context');
    await page.getByRole('button', { name: 'Review program publication', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('2024-2025 · Catalog revision 1');
    await expect(page.locator('#drawer-body')).toContainText('BA — Bachelor of Arts <script>fictional</script>');
    await expect(page.locator('#drawer-body')).toContainText('ARTS — College of Arts <b>fictional</b>');
    await expect(page.locator('#drawer-body')).toContainText('11.0701 — Computer Science');
    await page.getByRole('button', { name: 'Revise program publication', exact: true }).click();
    await expect(page.getByLabel('Reason for program publication', { exact: true })).toHaveValue('Fictional reviewed 2024 requirements context');
    await page.getByRole('button', { name: 'Review program publication', exact: true }).click();
    await page.getByRole('button', { name: 'Refresh program review', exact: true }).click();
    await accessible(page);
    const confirm = page.getByRole('button', { name: 'Confirm program publication', exact: true });
    await confirm.focus(); await page.keyboard.press('Enter');
    await expect(page.getByRole('status').filter({ hasText: 'Catalog revision 1 published.' })).toBeVisible();
    expect(f.calls.find(call => call.path.endsWith('/publication/commit/'))).toMatchObject({ csrf: 'fictional-test-token', data: { review_token: 'fictional-program-proof-3' } });
    expect(f.calls.filter(call => call.path.endsWith('/publication/commit/'))).toHaveLength(1);
    await page.getByRole('button', { name: 'Published program details', exact: true }).click();
    await page.getByText('2024-2025 · Revision 1 · Fictional Science', { exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Sciences');
    await expect(page.locator('#drawer-body')).toContainText('ARTS — College of Arts <b>fictional</b>');
    await expect(page.locator('#drawer-body')).toContainText('MAIN — Fictional Main <b>Campus</b>');
    expect(f.calls.find(call => call.path.endsWith('/details/')).data).toMatchObject({ school_id: id(7), field_of_study_id: id(8), campus_id: id(9) });
    expect(await page.locator('#drawer-body img, #drawer-body script').count()).toBe(0);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('choosers and publication history preserve unsaved program text without saving or publishing', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('textbox', { name: 'Program title', exact: true }).fill('Unsaved fictional program');
    await page.getByRole('textbox', { name: 'Program description', exact: true }).fill('A private draft in page memory.');
    await page.getByRole('button', { name: 'Choose award', exact: true }).click();
    await page.getByRole('button', { name: 'Back to program details', exact: true }).click();
    await expect(page.getByRole('textbox', { name: 'Program title', exact: true })).toHaveValue('Unsaved fictional program');
    await page.getByRole('button', { name: 'Published program details', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('No program details have been published yet.');
    await page.getByRole('button', { name: 'Back to program details', exact: true }).click();
    await expect(page.getByRole('textbox', { name: 'Program description', exact: true })).toHaveValue('A private draft in page memory.');
    expect(f.calls.filter(call => call.path.endsWith('/details/') || call.path.endsWith('/publication/commit/'))).toHaveLength(0);
    expect(f.errors).toEqual([]);
});


test('program assistance requires consent, renders plain text and needs explicit copy and save', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('button', { name: 'Optional AI help', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Optional program assistance' })).toBeFocused();
    await page.getByText('Inspect exactly what will be sent', { exact: true }).click();
    await expect(page.locator('#drawer-body pre')).toContainText('academic_program');
    await page.getByRole('button', { name: 'Suggest a program description', exact: true }).click();
    expect(f.calls.filter(call => call.path.endsWith('/assistance/'))).toHaveLength(0);
    await accessible(page);
    await page.getByRole('checkbox').check();
    await page.getByRole('button', { name: 'Suggest a program description', exact: true }).click();
    await expect(page.getByText('Suggestions received. No text has been saved or published.', { exact: true })).toBeVisible();
    await expect(page.getByRole('checkbox')).not.toBeChecked();
    await expect(page.getByRole('textbox', { name: 'Program description', exact: true })).toHaveValue('');
    expect(f.calls.filter(call => call.path.endsWith('/assistance/'))).toEqual([{ path: `/sis/programs/${id(1)}/assistance/`, csrf: 'fictional-test-token', data: { task: 'description', consent: true, revision: 'b'.repeat(64) } }]);
    expect(f.calls.filter(call => call.path.endsWith('/details/'))).toHaveLength(0);
    expect(await page.evaluate(() => window.programAiExecuted)).toBeUndefined();
    expect(await page.locator('#drawer-body script, #drawer-body img').count()).toBe(0);
    await page.getByRole('button', { name: 'Use suggested text', exact: true }).click();
    await expect(page.getByRole('textbox', { name: 'Program description', exact: true })).toHaveValue('A fictional program <img src=x onerror=alert(1)>.');
    await expect(page.getByRole('button', { name: 'Publish for an academic year', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Save program details', exact: true }).click();
    expect(f.calls.filter(call => call.path.endsWith('/details/'))).toHaveLength(1);
    expect(f.calls.filter(call => call.path.endsWith('/publication/commit/'))).toHaveLength(0);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('program assistance protects unsaved edits and offers only granted text actions', async ({ page }) => {
    const f = await fixture(page, { description: 'Saved fictional program.', tasks: ['rewrite'], editWhileRunning: true });
    await page.getByRole('button', { name: 'Optional AI help', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Suggest a program description', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Expand description', exact: true })).toHaveCount(0);
    await page.getByRole('checkbox').check();
    await page.getByRole('button', { name: 'Rewrite description', exact: true }).click();
    await page.getByRole('button', { name: 'Use suggested text', exact: true }).click();
    await expect(page.getByRole('textbox', { name: 'Program description', exact: true })).toHaveValue('My later edit');
    await expect(page.getByRole('alert').filter({ hasText: 'Your program has changed' })).toBeVisible();
    expect(f.calls.filter(call => call.path.endsWith('/details/'))).toHaveLength(0);
    expect(f.errors).toEqual([]);
});

test('disabled and failed program assistance leave editing available with fresh consent', async ({ page }) => {
    for (const options of [{ assistanceDisabled: true }, { assistanceFailure: true }]) {
        const f = await fixture(page, options);
        await page.getByRole('button', { name: 'Optional AI help', exact: true }).click();
        if (options.assistanceFailure) {
            await page.getByRole('checkbox').check();
            await page.getByRole('button', { name: 'Suggest a program description', exact: true }).click();
            await expect(page.getByRole('alert').filter({ hasText: 'rejected authentication' })).toBeVisible();
            await expect(page.getByRole('checkbox')).not.toBeChecked();
        } else await expect(page.locator('#drawer-body')).toContainText('Optional assistance is disabled');
        await page.getByRole('textbox', { name: 'Program description', exact: true }).fill('Staff can still edit.');
        await expect(page.getByRole('button', { name: 'Save program details', exact: true })).toBeEnabled();
        expect(f.calls.filter(call => call.path.endsWith('/details/'))).toHaveLength(0);
        expect(f.errors).toEqual([]);
    }
});

test("program specialization setup preserves the program draft and saves literal text with explicit availability", async ({
    page,
}) => {
    const f = await fixture(page);
    await page.getByRole("textbox", { name: "Program title", exact: true }).fill("My unsaved program title");
    await page
        .getByRole("textbox", { name: "Program description", exact: true })
        .fill("My unsaved program description");
    await page.getByRole("button", { name: "Majors, minors & specializations", exact: true }).click();
    await expect(page.getByText("No specializations match this search.", { exact: true })).toBeVisible();
    await page.getByRole("button", { name: "Add a curriculum component", exact: true }).click();
    await page.getByRole("textbox", { name: "Component code", exact: true }).fill("DATA.SCI");
    await page
        .getByRole("textbox", { name: "Component title", exact: true })
        .fill("Data science <b>fictional</b>");
    await page
        .getByRole("textbox", { name: "Component description", exact: true })
        .fill("Fictional first paragraph.\nSecond paragraph.");
    await page.getByRole("checkbox", { name: "Active specialization", exact: true }).uncheck();
    await accessible(page);
    await page.getByRole("button", { name: "Save curriculum component", exact: true }).click();
    await expect(page.getByText("Specialization saved.", { exact: true })).toBeVisible();
    await expect(page.getByText("DATA.SCI — Data science <b>fictional</b>", { exact: true })).toBeVisible();
    await expect(page.getByText("Inactive — retained for reference", { exact: true })).toBeVisible();
    await page.getByRole("button", { name: "Edit specialization DATA.SCI", exact: true }).click();
    await expect(page.getByRole("textbox", { name: "Component description", exact: true })).toHaveValue(
        "Fictional first paragraph.\nSecond paragraph.",
    );
    await expect(
        page.getByRole("checkbox", { name: "Active specialization", exact: true }),
    ).not.toBeChecked();
    await page.getByRole("button", { name: "Cancel specialization changes", exact: true }).click();
    await page.getByRole("button", { name: "Back to program details", exact: true }).click();
    await expect(page.getByRole("textbox", { name: "Program title", exact: true })).toHaveValue(
        "My unsaved program title",
    );
    await expect(page.getByRole("textbox", { name: "Program description", exact: true })).toHaveValue(
        "My unsaved program description",
    );
    const saves = f.calls.filter((c) => c.path.endsWith("/specializations/save/"));
    expect(saves).toHaveLength(1);
    expect(saves[0].data).toMatchObject({ id: null, revision: null, active: false });
    expect(f.calls.some((c) => c.path.endsWith("/details/") || c.path.endsWith("/publication/commit/"))).toBe(
        false,
    );
    expect(f.calls.every((c) => c.csrf === "fictional-test-token")).toBe(true);
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test("specialization lists page and search within their program and rejected edits preserve entered values", async ({
    page,
}) => {
    const f = await fixture(page, { specializations: true, specializationFailure: true });
    await page.getByRole("button", { name: "Majors, minors & specializations", exact: true }).click();
    await expect(page.getByRole("button", { name: /^Edit specialization / })).toHaveCount(20);
    await page.getByRole("button", { name: "More specializations", exact: true }).click();
    await expect(page.getByRole("button", { name: /^Edit specialization / })).toHaveCount(3);
    await page.getByRole("button", { name: "Edit specialization FOCUS.22", exact: true }).click();
    await page
        .getByRole("textbox", { name: "Component title", exact: true })
        .fill("Updated focus <script>fictional</script>");
    await page.getByRole("checkbox", { name: "Active specialization", exact: true }).uncheck();
    await page.getByRole("button", { name: "Save curriculum component", exact: true }).click();
    await expect(
        page.getByText("Reload this specialization before saving your changes.", { exact: true }),
    ).toBeVisible();
    await expect(page.getByRole("textbox", { name: "Component title", exact: true })).toHaveValue(
        "Updated focus <script>fictional</script>",
    );
    await page.getByRole("button", { name: "Save curriculum component", exact: true }).click();
    await expect(page.getByRole("button", { name: /^Edit specialization / })).toHaveCount(3);
    await page.getByRole("button", { name: "Previous specializations", exact: true }).click();
    await expect(page.getByRole("button", { name: /^Edit specialization / })).toHaveCount(20);
    await page
        .getByRole("searchbox", { name: "Search this program's specializations", exact: true })
        .fill("FOCUS.03");
    await page.getByRole("button", { name: "Search specializations", exact: true }).click();
    await expect(page.getByRole("button", { name: /^Edit specialization / })).toHaveCount(1);
    await expect(
        page.getByRole("button", { name: "Edit specialization FOCUS.03", exact: true }),
    ).toBeVisible();
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(await page.locator("#record-drawer b,#record-drawer script").count()).toBe(0);
    expect(
        f.calls.filter((c) => c.path.endsWith("/specializations/save/")).map((c) => c.data.revision),
    ).toEqual([1, 1]);
    expect(f.errors).toEqual([]);
});

test('institutional ceilings and program specialization limits are reviewed with the exact publication choices',async({page})=>{
    const f=await fixture(page,{specializations:true});
    await page.getByRole('button',{name:'Majors, minors & specializations',exact:true}).click();
    await page.getByRole('button',{name:'Specialization selection policy',exact:true}).click();
    await expect(page.getByRole('spinbutton',{name:'Program maximum specializations',exact:true})).toBeDisabled();
    await expect(page.getByText(/Institutional ceiling: 1\./)).toBeVisible();
    const ceiling = page.getByRole('spinbutton', { name: 'Institution-wide maximum specializations', exact: true });
    await expect(ceiling).toBeVisible();
    await ceiling.focus();
    await page.keyboard.press('Tab');
    await expect(page.getByLabel('Default maximum for programs', { exact: true })).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(page.getByRole('button', { name: 'Save institutional specialization boundaries', exact: true })).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(page.getByLabel('Required specializations (zero means optional)', { exact: true })).toBeFocused();
    await page.getByRole('spinbutton',{name:'Institution-wide maximum specializations',exact:true}).fill('3');
    await page.getByRole('button',{name:'Save institutional specialization boundaries',exact:true}).click();
    await expect(page.getByText(/Institutional specialization boundaries saved\. The program maximum now allows up to 3\./)).toBeVisible();
    await page.getByRole('spinbutton',{name:'Required specializations (zero means optional)',exact:true}).fill('1');
    await page.getByRole('checkbox',{name:'Use institutional default maximum',exact:true}).uncheck();
    await page.getByRole('spinbutton',{name:'Program maximum specializations',exact:true}).fill('2');
    await page.getByLabel('Course sharing between degree and specializations',{exact:true}).selectOption('multiple_components');
    await page.getByRole('button',{name:'Save program specialization policy',exact:true}).click();
    await expect(page.getByRole('spinbutton',{name:'Program maximum specializations',exact:true})).toHaveValue('2');
    await page.getByRole('button',{name:'Back to specializations',exact:true}).click();
    await page.getByRole('button',{name:'Back to program details',exact:true}).click();
    await page.getByRole('button',{name:'Publish for an academic year',exact:true}).click();
    await page.getByLabel('Reason for program publication',{exact:true}).fill('Fictional reviewed specialization policy.');
    await page.getByRole('button',{name:'Choose academic year',exact:true}).click();
    await page.getByRole('button',{name:'Use academic year 2024-2025',exact:true}).click();
    await page.getByRole('button',{name:'Review program publication',exact:true}).click();
    const context=page.getByRole('region',{name:'Published specialization choices and policy',exact:true});
    await expect(context).toContainText('A completed course may satisfy degree and specialization requirements.');
    await expect(context).toContainText('Required: 1 · Maximum per pursuit: 2 · Institutional ceiling: 3.');
    await expect(context.getByRole('article')).toHaveCount(0);
    await context.locator('summary').filter({hasText:'23 offered specializations'}).click();
    await expect(context.getByRole('article')).toHaveCount(20);
    await page.setViewportSize({width:375,height:812});await accessible(page);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    await context.getByRole('button',{name:'More offered specializations',exact:true}).click();
    await expect(context.getByText('Offered specializations 21–23 of 23',{exact:true})).toBeFocused();
    await expect(context).toContainText('FOCUS.22');
    expect(await context.locator('b,script').count()).toBe(0);
    await page.getByRole('button',{name:'Confirm program publication',exact:true}).click();
    await page.getByRole('button',{name:'Published program details',exact:true}).click();
    await page.locator('summary').filter({hasText:'2024-2025 · Revision 1'}).click();
    await expect(page.getByRole('region',{name:'Published specialization choices and policy',exact:true})).toContainText('Maximum per pursuit: 2');
    expect(f.calls.find(c=>c.path==='/sis/catalog/specialization-policy/').data).toEqual({revision:0,maximum:3,default_maximum:1});
    expect(f.calls.find(c=>c.path.endsWith('/specializations/policy/')).data).toEqual({revision:0,minimum:1,maximum:2,component_sharing:"multiple_components",kind_limits:{},component_exclusions:[]});
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
});

test('catalog staff see institutional boundaries and retain rejected program policy edits without an institutional grant',async({page})=>{
    const f=await fixture(page,{catalogOnly:true});
    await page.getByRole('button',{name:'Majors, minors & specializations',exact:true}).click();
    await page.getByRole('button',{name:'Specialization selection policy',exact:true}).click();
    await expect(page.getByText('Institution-wide boundaries',{exact:true})).toHaveCount(0);
    const required=page.getByRole('spinbutton',{name:'Required specializations (zero means optional)',exact:true});
    await required.fill('2');
    await page.getByLabel('Course sharing between degree and specializations',{exact:true}).selectOption('multiple_components');
    await page.getByRole('button',{name:'Save program specialization policy',exact:true}).click();
    await expect(page.getByText(/The required number must fit within the program maximum\./)).toBeVisible();
    await expect(page.getByLabel('Course sharing between degree and specializations',{exact:true})).toHaveValue('multiple_components');
    await page.setViewportSize({width:390,height:844}); await accessible(page);
    await expect(required).toHaveValue('2');
    await required.fill('0');
    await page.getByRole('button',{name:'Save program specialization policy',exact:true}).click();
    await expect(page.getByRole('checkbox',{name:'Use institutional default maximum',exact:true})).toBeChecked();
    await page.setViewportSize({width:375,height:812});await accessible(page);
    expect(f.calls.some(c=>c.path==='/sis/catalog/specialization-policy/')).toBe(false);
    expect(f.calls.filter(c=>c.path.endsWith('/specializations/policy/')).map(c=>c.data.revision)).toEqual([0,0]);
    expect(f.errors).toEqual([]);
});

for (const starter of ['Program campuses', 'Cohort program sites', 'Program offering sites']) test(`program sites report ${starter} uses authorized sources without exposing markup`, async ({ page }) => {
    const calls = [], errors = [], current = starter === 'Program offering sites';
    const fields = current ? {
        program_code: ['Program code', 'string', 'program'],
        program_title: ['Program title', 'string', 'program'],
        primary_campus_title: ['Primary campus name', 'string', 'primary_campus'],
        additional_campus_code: ['Additional campus code', 'string', 'additional_campus'],
        additional_campus_title: ['Additional campus name', 'string', 'additional_campus'],
    } : {
        institutional_id: ['Institutional ID', 'string', 'identity'],
        full_name: ['Student full name', 'string', 'person'],
        published_program_title: ['Published program title', 'string', 'catalog'],
        catalog_year: ['Matriculation academic year', 'string', 'year'],
        program_campus_title: ['Published program campus/site name', 'string', 'program_definition'],
        current_program_campus_title: ['Current program campus/site name', 'string', 'current_campus'],
        program_campus_recorded: ['Program campus/site recorded', 'boolean', 'program_definition'],
        program_additional_campus_title: ['Published additional campus name', 'string', 'program_additional_site'],
        program_additional_campuses_recorded: ['Additional program sites recorded', 'boolean', 'program_definition'],
    };
    const dataset = { id: current ? 'catalog_program_sites' : 'programs', label: current ? 'Program offering sites' : 'Student programs & catalog cohorts', description: 'One row per program offering affiliation.',
        fields: Object.fromEntries(Object.entries(fields).map(([key, [label, type, relation]]) => [key, { label, type, relation }])),
        relationships: current ? {
            details: { label: 'Current program details', parent: 'program', many: false },
            primary_campus: { label: 'Primary campus', parent: 'details', many: false },
            site: { label: 'Additional offering sites', parent: 'program', many: true },
            additional_campus: { label: 'Additional campus definitions', parent: 'site', many: false },
        } : { student: { label: 'Student records', parent: 'assignment', many: false },
            person: { label: 'Student names', parent: 'student', many: false },
            identity: { label: 'Institutional IDs', parent: 'person', many: false },
            catalog: { label: 'Assigned catalog', parent: 'assignment', many: false },
            year: { label: 'Academic year', parent: 'catalog', many: false },
            program_definition: { label: 'Published program details', parent: 'catalog', many: false },
            program_additional_site: { label: 'Published additional offering sites', parent: 'program_definition', many: true },
            current_campus: { label: 'Current program campus/site', parent: 'assignment', many: false } } };
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname, raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        calls.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/report-studio/catalog/') result = { datasets: [dataset] };
        else if (path === '/sis/report-studio/graph/') result = { dataset };
        else if (path === '/sis/report-studio/preview/') {
            const values = { institutional_id: 'S-FICTIONAL', full_name: 'Alex Example', published_program_title: 'Fictional Computing', catalog_year: '2024-2025',
                program_campus_title: 'Original <b>Campus</b>', current_program_campus_title: 'Current Campus', program_campus_recorded: true,
                program_additional_campus_title: 'Original East <b>Campus</b>', program_additional_campuses_recorded: true,
                program_code: 'BSCS', program_title: 'Fictional Computing', primary_campus_title: 'Original <b>Campus</b>', additional_campus_code: 'EAST', additional_campus_title: 'Current East Campus' };
            result = { columns: data.definition.columns.map(c => c.label), items: [Object.fromEntries(data.definition.columns.map((column, i) => [`c${i}`, values[column.field]]))],
                next_offset: null, offset: 0, limit: 50, grouped: false };
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="reports"]').click();
    await page.getByRole('button', { name: 'Open Report Studio', exact: true }).click();
    await page.getByText('Start from a template', { exact: true }).click();
    await page.getByRole('button', { name: starter, exact: true }).click();
    await page.getByLabel('Report name', { exact: true }).fill('Fictional program campuses');
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const results = page.getByRole('region', { name: 'Relational report results', exact: true });
    await expect(results).toContainText(starter === 'Cohort program sites' ? 'Original East <b>Campus</b>' : 'Original <b>Campus</b>');
    await expect(results.locator('b')).toHaveCount(0);
    const definition = calls.find(c => c.path.endsWith('/preview/')).data.definition;
    expect(definition.dataset).toBe(dataset.id);
    expect(definition.columns.map(c => c.field)).toEqual(current ? Object.keys(fields) : starter === 'Program campuses' ? Object.keys(fields).slice(0,7) : [
        'institutional_id', 'full_name', 'published_program_title', 'catalog_year', 'program_campus_title', 'program_additional_campus_title', 'program_additional_campuses_recorded',
    ]);
    await accessible(page);
    expect(calls.filter(c => c.data).every(c => c.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(errors).toEqual([]);
});

test('a delayed campus chooser cannot replace a later program draft', async ({ page }) => {
    const f = await fixture(page);
    let release, entered;
    const gate = new Promise(resolve => { release = resolve; });
    const started = new Promise(resolve => { entered = resolve; });
    await page.route('**/sis/catalog/classifications/campus/page/', async route => {
        entered();
        await gate;
        await route.fulfill({ json: { items: [{ id: id(9), kind: 'campus', code: 'OLD', title: 'Delayed Campus', active: true }], next_after: null } });
    });
    await page.getByRole('button', { name: 'Choose primary campus/site', exact: true }).click();
    await started;
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    await expect(page.locator('#record-drawer')).not.toBeVisible();
    await page.getByRole('button', { name: 'Computer Science', exact: true }).click();
    await page.getByRole('button', { name: 'Program details & publications', exact: true }).click();
    await page.getByRole('textbox', { name: 'Program title', exact: true }).fill('Keep this unfinished draft');
    release();
    await page.waitForResponse(response => response.url().includes('/classifications/campus/page/'));
    await expect(page.getByRole('textbox', { name: 'Program title', exact: true })).toHaveValue('Keep this unfinished draft');
    await expect(page.locator('#drawer-body')).not.toContainText('Delayed Campus');
    expect(f.errors).toEqual([]);
});

test('program offering sites preserve draft text, reject duplicates and allow a site to become primary', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('textbox', { name: 'Program description', exact: true }).fill('A private unsaved program description.');
    for (const code of ['EAST', 'WEST']) {
        await page.getByRole('button', { name: 'Add offering site', exact: true }).click();
        await page.getByRole('button', { name: `Choose ${code}`, exact: true }).click();
    }
    await expect(page.getByRole('textbox', { name: 'Program description', exact: true })).toHaveValue('A private unsaved program description.');
    const sites = page.getByRole('region', { name: 'Additional offering sites', exact: true });
    await expect(sites.getByRole('button', { name: /^Remove offering site/ })).toHaveCount(2);
    await page.getByRole('button', { name: 'Add offering site', exact: true }).click();
    await page.getByRole('button', { name: 'Choose EAST', exact: true }).click();
    await expect(page.getByRole('status').filter({ hasText: 'This campus is already included.' })).toBeVisible();
    await expect(sites.getByRole('button', { name: /^Remove offering site/ })).toHaveCount(2);
    await page.getByRole('button', { name: 'Choose primary campus/site', exact: true }).click();
    await page.getByRole('button', { name: 'Choose WEST', exact: true }).click();
    await expect(sites.getByRole('button', { name: /^Remove offering site/ })).toHaveCount(1);
    await expect(sites).toContainText('Fictional East <img src=x onerror=alert(1)>');
    await expect(sites.locator('img')).toHaveCount(0);
    await accessible(page);
    await page.getByRole('button', { name: 'Save program details', exact: true }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Program details saved.' })).toBeVisible();
    expect(f.calls.find(call => call.path.endsWith('/details/')).data).toMatchObject({ campus_id: id(11), additional_campus_ids: [id(10)] });
    expect(f.errors).toEqual([]);
});

test('program offering sites are explicitly published and later draft removal preserves the frozen history', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('button', { name: 'Add offering site', exact: true }).click();
    await page.getByRole('button', { name: 'Choose EAST', exact: true }).click();
    await page.getByRole('button', { name: 'Save program details', exact: true }).click();
    await page.getByRole('button', { name: 'Publish for an academic year', exact: true }).click();
    await page.getByLabel('Reason for program publication', { exact: true }).fill('Fictional location review.');
    await page.getByRole('button', { name: 'Choose academic year', exact: true }).click();
    await page.getByRole('button', { name: 'Use academic year 2024-2025', exact: true }).click();
    await page.getByRole('button', { name: 'Review program publication', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Fictional East <img src=x onerror=alert(1)>');
    await page.getByRole('button', { name: 'Confirm program publication', exact: true }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Catalog revision 1 published.' })).toBeVisible();
    await page.getByRole('button', { name: 'Back to program details', exact: true }).click();
    await page.getByRole('button', { name: 'Remove offering site EAST', exact: true }).click();
    await page.getByRole('button', { name: 'Save program details', exact: true }).click();
    await page.getByRole('button', { name: 'Published program details', exact: true }).click();
    await page.getByText('2024-2025 · Revision 1 · Computer Science', { exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Fictional East <img src=x onerror=alert(1)>');
    await expect(page.locator('#drawer-body img')).toHaveCount(0);
    expect(f.calls.filter(call => call.path.endsWith('/details/')).map(call => call.data.additional_campus_ids)).toEqual([[id(10)], []]);
    expect(f.calls.filter(call => call.data).every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});


test('major authoring and typed selection policy are retained in reviewed program publication', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('button', { name: 'Majors, minors & specializations', exact: true }).click();
    await page.getByRole('button', { name: 'Add a curriculum component', exact: true }).click();
    await page.getByRole('combobox', { name: 'Curriculum component type', exact: true }).selectOption('major');
    await page.getByRole('textbox', { name: 'Component code', exact: true }).fill('HIST');
    await page.getByRole('textbox', { name: 'Component title', exact: true }).fill('History <b>major</b>');
    await page.getByRole('button', { name: 'Save curriculum component', exact: true }).click();
    await expect(page.getByText('Type: major', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Specialization selection policy', exact: true }).click();
    await page.getByLabel('Set major limits', { exact: true }).check();
    await page.getByLabel('Minimum major selections', { exact: true }).fill('1');
    await page.getByLabel('Maximum major selections', { exact: true }).fill('1');
    await page.getByRole('button', { name: 'Save program specialization policy', exact: true }).click();
    await expect(page.getByLabel('Set major limits', { exact: true })).toBeChecked();
    await expect(page.getByLabel('Minimum major selections', { exact: true })).toHaveValue('1');
    await page.getByRole('button', { name: 'Back to specializations', exact: true }).click();
    await page.getByRole('button', { name: 'Back to program details', exact: true }).click();
    await page.getByRole('button', { name: 'Publish for an academic year', exact: true }).click();
    await page.getByLabel('Reason for program publication', { exact: true }).fill('Fictional major requirements.');
    await page.getByRole('button', { name: 'Choose academic year', exact: true }).click();
    await page.getByRole('button', { name: 'Use academic year 2024-2025', exact: true }).click();
    await page.getByRole('button', { name: 'Review program publication', exact: true }).click();
    const context = page.getByRole('region', { name: 'Published specialization choices and policy', exact: true });
    await expect(context).toContainText('major: 1–1');
    await context.locator('summary').click();
    await expect(context).toContainText('Curriculum type: major');
    expect(await context.locator('b').count()).toBe(0);
    expect(f.calls.find(c => c.path.endsWith('/specializations/save/')).data.kind).toBe('major');
    expect(f.calls.find(c => c.path.endsWith('/specializations/policy/')).data.kind_limits).toEqual({ major: { minimum: 1, maximum: 1 } });
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(f.errors).toEqual([]);
});


test('unsaved ceiling keeps the old arrow limit and saving boundaries preserves the program draft', async ({ page }) => {
    const f = await fixture(page, { institutionFailure: true });
    await page.getByRole('button', { name: 'Majors, minors & specializations', exact: true }).click();
    await page.getByRole('button', { name: 'Specialization selection policy', exact: true }).click();
    await page.getByLabel('Use institutional default maximum', { exact: true }).uncheck();
    const maximum = page.getByLabel('Program maximum specializations', { exact: true });
    const required = page.getByLabel('Required specializations (zero means optional)', { exact: true });
    await required.fill('1');
    await page.getByLabel('Course sharing between degree and specializations', { exact: true }).selectOption('multiple_components');
    await page.getByLabel('Set major limits', { exact: true }).check();
    await page.getByLabel('Minimum major selections', { exact: true }).fill('1');
    await page.getByLabel('Maximum major selections', { exact: true }).fill('1');
    await expect(page.getByLabel('Institution-wide maximum specializations', { exact: true })).toBeVisible();
    await page.getByLabel('Institution-wide maximum specializations', { exact: true }).fill('2');
    await expect(page.locator('#specialization-policy-institution-pending')).toContainText('program maximum still uses the saved ceiling of 1');
    await expect(maximum).toHaveAttribute('max', '1');
    await maximum.press('ArrowUp');
    await expect(maximum).toHaveValue('1');
    await maximum.fill('2');
    expect(await maximum.evaluate(input => input.validity.rangeOverflow)).toBe(true);
    await page.getByRole('button', { name: 'Save program specialization policy', exact: true }).click();
    expect(f.calls.filter(c => c.path.endsWith('/specializations/policy/'))).toHaveLength(0);
    await page.getByRole('button', { name: 'Save institutional specialization boundaries', exact: true }).click();
    await expect(page.getByText('Fictional institutional save conflict. Review the boundaries again.', { exact: true })).toBeVisible();
    await expect(maximum).toHaveAttribute('max', '1');
    await expect(maximum).toHaveValue('2');
    await page.getByRole('button', { name: 'Save institutional specialization boundaries', exact: true }).click();
    await expect(maximum).toHaveAttribute('max', '2');
    await expect(page.locator('#specialization-policy-institution-pending')).toBeHidden();
    await expect(required).toHaveValue('1');
    await expect(maximum).toHaveValue('2');
    await expect(page.getByLabel('Course sharing between degree and specializations', { exact: true })).toHaveValue('multiple_components');
    await expect(page.getByLabel('Minimum major selections', { exact: true })).toHaveValue('1');
    await maximum.press('ArrowDown');
    await expect(maximum).toHaveValue('1');
    await maximum.press('ArrowUp');
    await expect(maximum).toHaveValue('2');
    expect(await maximum.evaluate(input => input.validity.valid)).toBe(true);
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole('button', { name: 'Save program specialization policy', exact: true }).click();
    await expect(page.getByLabel('Program maximum specializations', { exact: true })).toHaveValue('2');
    expect(f.calls.filter(c => c.path === '/sis/catalog/specialization-policy/').map(c => c.data.revision)).toEqual([0, 0]);
    expect(f.calls.find(c => c.path.endsWith('/specializations/policy/'))).toMatchObject({
        csrf: 'fictional-test-token',
        data: { revision: 0, minimum: 1, maximum: 2, component_sharing: 'multiple_components', kind_limits: { major: { minimum: 1, maximum: 1 } } },
    });
    expect(f.errors).toEqual([]);
});

test('saving a new institutional default updates an inherited program maximum in place', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('button', { name: 'Majors, minors & specializations', exact: true }).click();
    await page.getByRole('button', { name: 'Specialization selection policy', exact: true }).click();
    await expect(page.getByLabel('Institution-wide maximum specializations', { exact: true })).toBeVisible();
    await page.getByLabel('Institution-wide maximum specializations', { exact: true }).fill('3');
    await page.getByLabel('Default maximum for programs', { exact: true }).fill('2');
    await page.getByRole('button', { name: 'Save institutional specialization boundaries', exact: true }).click();
    const maximum = page.getByLabel('Program maximum specializations', { exact: true });
    await expect(maximum).toHaveAttribute('max', '3');
    await expect(maximum).toHaveValue('2');
    await expect(maximum).toBeDisabled();
    expect(f.calls.filter(c => c.path.endsWith('/specializations/policy/'))).toHaveLength(0);
    await page.getByRole('button', { name: 'Save program specialization policy', exact: true }).click();
    expect(f.calls.find(c => c.path.endsWith('/specializations/policy/')).data.maximum).toBeNull();
    expect(f.errors).toEqual([]);
});


test('component department selection preserves edits and publication retains its college', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('button', { name: 'Majors, minors & specializations', exact: true }).click();
    await page.getByRole('button', { name: 'Add a curriculum component', exact: true }).click();
    await page.getByRole('combobox', { name: 'Curriculum component type', exact: true }).selectOption('major');
    await page.getByRole('textbox', { name: 'Component code', exact: true }).fill('ENG');
    await page.getByRole('textbox', { name: 'Component title', exact: true }).fill('English major');
    await page.getByRole('button', { name: 'Choose responsible department', exact: true }).click();
    await page.getByRole('button', { name: 'Choose SCI', exact: true }).click();
    await expect(page.getByRole('textbox', { name: 'Component title', exact: true })).toHaveValue('English major');
    await expect(page.locator('#drawer-body')).toContainText('College of Arts <b>fictional</b>');
    await expect(page.locator('#drawer-body b')).toHaveCount(0);
    await page.getByRole('button', { name: 'Save curriculum component', exact: true }).click();
    expect(f.calls.find(c => c.path.endsWith('/specializations/save/')).data.department_id).toBe(id(3));
    await page.getByRole('button', { name: 'Back to program details', exact: true }).click();
    await page.getByRole('button', { name: 'Publish for an academic year', exact: true }).click();
    await page.getByLabel('Reason for program publication', { exact: true }).fill('Fictional department publication.');
    await page.getByRole('button', { name: 'Choose academic year', exact: true }).click();
    await page.getByRole('button', { name: 'Use academic year 2024-2025', exact: true }).click();
    await page.getByRole('button', { name: 'Review program publication', exact: true }).click();
    const context = page.getByRole('region', { name: 'Published specialization choices and policy', exact: true });
    await context.locator('summary').click();
    await expect(context).toContainText('Responsible department: SCI — Sciences');
    await expect(context).toContainText('College of Arts <b>fictional</b>');
    await accessible(page); expect(f.errors).toEqual([]);
});

test('joint owners preserve a linked draft, survive save failure and retain their own colleges in review', async ({ page }) => {
    const f = await fixture(page, { specializations: true, linked: true, jointOwners: true, specializationFailure: true });
    await page.getByRole('button', { name: 'Majors, minors & specializations', exact: true }).click();
    await page.getByRole('button', { name: 'Add a curriculum component', exact: true }).click();
    await page.getByRole('combobox', { name: 'Curriculum component type', exact: true }).selectOption('concentration');
    await page.getByRole('textbox', { name: 'Component code', exact: true }).fill('WRITING');
    await page.getByRole('textbox', { name: 'Component title', exact: true }).fill('Joint writing <b>draft</b>');
    await page.getByRole('button', { name: 'Choose required major', exact: true }).click();
    await page.getByRole('button', { name: 'Use major FOCUS.00', exact: true }).click();
    await page.getByRole('button', { name: 'Choose responsible department', exact: true }).click();
    await page.getByRole('button', { name: 'Choose SCI', exact: true }).click();
    await page.getByRole('button', { name: 'Add responsible department', exact: true }).click();
    await page.getByRole('button', { name: 'Back to curriculum component', exact: true }).click();
    for (const code of ['SCI', 'JOINT.0', 'JOINT.0', 'JOINT.1']) {
        await page.getByRole('button', { name: 'Add responsible department', exact: true }).click();
        await page.getByRole('button', { name: `Choose ${code}`, exact: true }).click();
        if (code === 'SCI') await expect(page.getByRole('status').filter({ hasText: 'That department is already selected' })).toBeVisible();
    }
    await expect(page.getByRole('textbox', { name: 'Component title', exact: true })).toHaveValue('Joint writing <b>draft</b>');
    await expect(page.getByRole('region', { name: 'Required major relationship', exact: true })).toContainText('Requires major: FOCUS.00');
    await expect(page.getByRole('button', { name: 'Remove department JOINT.0', exact: true })).toHaveCount(1);
    await page.getByRole('button', { name: 'Save curriculum component', exact: true }).click();
    await expect(page.getByRole('textbox', { name: 'Component title', exact: true })).toHaveValue('Joint writing <b>draft</b>');
    await expect(page.getByRole('button', { name: 'Remove department JOINT.1', exact: true })).toBeEnabled();
    await page.getByRole('button', { name: 'Save curriculum component', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Add a curriculum component', exact: true })).toBeVisible();
    const saves = f.calls.filter(c => c.path.endsWith('/specializations/save/'));
    expect(saves.map(c => c.data.additional_department_ids)).toEqual([[id(60), id(61)], [id(60), id(61)]]);
    expect(saves[1].data).toMatchObject({ parent_major_id: id(30), department_id: id(3), kind: 'concentration', title: 'Joint writing <b>draft</b>' });
    await page.getByRole('button', { name: 'Back to program details', exact: true }).click();
    await page.getByRole('button', { name: 'Publish for an academic year', exact: true }).click();
    await page.getByLabel('Reason for program publication', { exact: true }).fill('Fictional joint ownership review.');
    await page.getByRole('button', { name: 'Choose academic year', exact: true }).click();
    await page.getByRole('button', { name: 'Use academic year 2024-2025', exact: true }).click();
    await page.getByRole('button', { name: 'Review program publication', exact: true }).click();
    const context = page.getByRole('region', { name: 'Published specialization choices and policy', exact: true });
    await context.locator('summary').click();
    await context.getByRole('button', { name: 'More offered specializations', exact: true }).click();
    for (const number of [0, 1]) await expect(context).toContainText(`Fictional joint college ${number} <b>example</b>`);
    await expect(context.locator('b')).toHaveCount(0);
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test('joint owners have a five-choice bound, explicit removal and safe promotion at narrow enlarged text', async ({ page }) => {
    const f = await fixture(page, { jointOwners: true });
    await page.getByRole('button', { name: 'Majors, minors & specializations', exact: true }).click();
    await page.getByRole('button', { name: 'Add a curriculum component', exact: true }).click();
    await page.getByRole('textbox', { name: 'Component code', exact: true }).fill('JOINT');
    await page.getByRole('textbox', { name: 'Component title', exact: true }).fill('Joint curriculum');
    for (let number = 0; number < 5; number++) {
        await page.getByRole('button', { name: 'Add responsible department', exact: true }).click();
        await page.getByRole('button', { name: `Choose JOINT.${number}`, exact: true }).click();
    }
    await expect(page.getByRole('button', { name: 'Add responsible department', exact: true })).toBeDisabled();
    await page.setViewportSize({ width: 375, height: 812 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    await page.getByRole('button', { name: 'Remove department JOINT.4', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Add responsible department', exact: true })).toBeEnabled();
    await page.getByRole('button', { name: 'Choose responsible department', exact: true }).click();
    await page.getByRole('button', { name: 'Choose JOINT.0', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Remove department JOINT.0', exact: true })).toHaveCount(0);
    await expect(page.getByRole('region', { name: 'Additional responsible departments', exact: true })).toContainText('removed from the additional list');
    await page.getByRole('button', { name: 'Remove department JOINT.1', exact: true }).focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Remove department JOINT.1', exact: true })).toHaveCount(0);
    await accessible(page);
    await page.getByRole('region', { name: 'Additional responsible departments', exact: true }).scrollIntoViewIfNeeded();
    await page.screenshot({ path: '/tmp/etsis-joint-ownership-mobile.png' });
    await page.getByRole('button', { name: 'Save curriculum component', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Add a curriculum component', exact: true })).toBeVisible();
    expect(f.calls.find(c => c.path.endsWith('/specializations/save/')).data).toMatchObject({
        department_id: id(60), additional_department_ids: [id(62), id(63)], title: 'Joint curriculum',
    });
    expect(await page.evaluate(() => [...Object.keys(localStorage), ...Object.keys(sessionStorage)].some(key => /owner|department|curriculum/i.test(key)))).toBe(false);
    expect(f.errors).toEqual([]);
});

test('department school chooser preserves the reference draft and saves the explicit affiliation', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('button', { name: 'Choose department', exact: true }).click();
    await page.getByRole('button', { name: 'Edit SCI', exact: true }).click();
    await page.getByRole('textbox', { name: 'Department name', exact: true }).fill('Sciences edited draft');
    await page.getByRole('button', { name: 'Choose department school/college', exact: true }).click();
    await page.getByRole('button', { name: 'Choose ARTS', exact: true }).click();
    await expect(page.getByRole('textbox', { name: 'Department name', exact: true })).toHaveValue('Sciences edited draft');
    await page.getByRole('button', { name: 'Save classification', exact: true }).click();
    expect(f.calls.find(c => c.path.endsWith('/department/save/')).data.school_id).toBe(id(7));
    await expect(page.locator('#drawer-body')).toContainText('School/college: ARTS');
    await accessible(page); expect(f.errors).toEqual([]);
});


test('required major chooser preserves a concentration draft and retains its link in publication review', async ({ page }) => {
    const f = await fixture(page, { specializations: true, linked: true });
    await page.getByRole('button', { name: 'Majors, minors & specializations', exact: true }).click();
    await page.getByRole('button', { name: 'Add a curriculum component', exact: true }).click();
    await page.getByRole('combobox', { name: 'Curriculum component type', exact: true }).selectOption('concentration');
    await page.getByRole('textbox', { name: 'Component code', exact: true }).fill('WRITING');
    await page.getByRole('textbox', { name: 'Component title', exact: true }).fill('Creative writing <b>fictional</b>');
    await page.getByRole('button', { name: 'Choose required major', exact: true }).click();
    await page.getByRole('button', { name: 'Use major FOCUS.00', exact: true }).click();
    await expect(page.getByRole('textbox', { name: 'Component title', exact: true })).toHaveValue('Creative writing <b>fictional</b>');
    await expect(page.getByRole('region', { name: 'Required major relationship', exact: true })).toContainText('Requires major: FOCUS.00');
    await page.getByRole('button', { name: 'Choose responsible department', exact: true }).click();
    await page.getByRole('button', { name: 'Choose SCI', exact: true }).click();
    await expect(page.getByRole('combobox', { name: 'Curriculum component type', exact: true })).toHaveValue('concentration');
    await expect(page.getByRole('region', { name: 'Required major relationship', exact: true })).toContainText('Requires major: FOCUS.00');
    await page.getByRole('combobox', { name: 'Curriculum component type', exact: true }).selectOption('major');
    expect(await page.getByRole('combobox', { name: 'Curriculum component type', exact: true }).evaluate(input => input.validity.valid)).toBe(false);
    await page.getByRole('button', { name: 'Clear required major', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Required major relationship', exact: true })).toContainText('Required major: none');
    await expect(page.getByRole('button', { name: 'Choose required major', exact: true })).toBeDisabled();
    await page.getByRole('combobox', { name: 'Curriculum component type', exact: true }).selectOption('concentration');
    await page.getByRole('button', { name: 'Choose required major', exact: true }).click();
    await page.getByRole('button', { name: 'Back to curriculum component', exact: true }).click();
    await expect(page.getByRole('textbox', { name: 'Component title', exact: true })).toHaveValue('Creative writing <b>fictional</b>');
    await page.getByRole('button', { name: 'Choose required major', exact: true }).click();
    await page.getByRole('button', { name: 'Use major FOCUS.00', exact: true }).click();
    await page.getByRole('button', { name: 'Save curriculum component', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Add a curriculum component', exact: true })).toBeVisible();
    expect(f.calls.find(c => c.path.endsWith('/specializations/save/')).data).toMatchObject({ parent_major_id: id(30), department_id: id(3), kind: 'concentration' });
    expect(f.calls.find(c => c.path.endsWith('/specializations/page/') && c.data.kind === 'major')).toBeTruthy();
    await page.getByRole('button', { name: 'Back to program details', exact: true }).click();
    await page.getByRole('button', { name: 'Publish for an academic year', exact: true }).click();
    await page.getByLabel('Reason for program publication', { exact: true }).fill('Fictional linked major review.');
    await page.getByRole('button', { name: 'Choose academic year', exact: true }).click();
    await page.getByRole('button', { name: 'Use academic year 2024-2025', exact: true }).click();
    await page.getByRole('button', { name: 'Review program publication', exact: true }).click();
    const context = page.getByRole('region', { name: 'Published specialization choices and policy', exact: true });
    await context.locator('summary').click();
    await context.getByRole('button', { name: 'More offered specializations', exact: true }).click();
    await expect(context).toContainText('Requires major: FOCUS.00');
    await expect(context.locator('b')).toHaveCount(0);
    await accessible(page);
    expect(f.errors).toEqual([]);
});


test('whole program joint departments preserve draft entries and retain independent college labels through publication', async ({ page }) => {
    const f = await fixture(page, { jointOwners: true, detailsFailure: true });
    await page.getByRole('textbox', { name: 'Program title', exact: true }).fill('Fictional joint program');
    await page.getByRole('textbox', { name: 'Program description', exact: true }).fill('A preserved program draft.');
    await page.getByRole('button', { name: 'Choose department', exact: true }).click();
    await page.getByRole('button', { name: 'Choose SCI', exact: true }).click();
    await page.getByRole('button', { name: 'Add responsible department', exact: true }).click();
    await page.getByRole('button', { name: 'Back to program details', exact: true }).click();
    for (const code of ['SCI', 'JOINT.0', 'JOINT.0', 'JOINT.1']) {
        await page.getByRole('button', { name: 'Add responsible department', exact: true }).click();
        await page.getByRole('button', { name: `Choose ${code}`, exact: true }).click();
    }
    await expect(page.getByRole('region', { name: 'Program department ownership', exact: true })).toContainText('Fictional joint college 1 <b>example</b>');
    await expect(page.getByRole('button', { name: 'Remove department JOINT.0', exact: true })).toHaveCount(1);
    await page.getByRole('button', { name: 'Save program details', exact: true }).click();
    await expect(page.getByRole('textbox', { name: 'Program title', exact: true })).toHaveValue('Fictional joint program');
    await expect(page.getByRole('button', { name: 'Remove department JOINT.1', exact: true })).toBeEnabled();
    await page.getByRole('button', { name: 'Save program details', exact: true }).click();
    const saves = f.calls.filter(c => c.path.endsWith('/details/'));
    expect(saves.map(c => c.data.additional_department_ids)).toEqual([[id(60), id(61)], [id(60), id(61)]]);
    expect(saves[1].data).toMatchObject({ department_id: id(3), school_id: null, title: 'Fictional joint program', description: 'A preserved program draft.' });
    await page.getByRole('button', { name: 'Publish for an academic year', exact: true }).click();
    await page.getByLabel('Reason for program publication', { exact: true }).fill('Fictional reviewed program owners.');
    await page.getByRole('button', { name: 'Choose academic year', exact: true }).click();
    await page.getByRole('button', { name: 'Use academic year 2024-2025', exact: true }).click();
    await page.getByRole('button', { name: 'Review program publication', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Fictional joint college 0 <b>example</b>');
    await page.getByRole('button', { name: 'Confirm program publication', exact: true }).click();
    await page.getByRole('button', { name: 'Published program details', exact: true }).click();
    await page.getByText('2024-2025 · Revision 1 · Fictional joint program', { exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Fictional joint college 1 <b>example</b>');
    expect(await page.locator('#drawer-body b, #drawer-body img').count()).toBe(0);
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test('whole program owners enforce five choices, promote primary departments and remove with the keyboard', async ({ page }) => {
    const f = await fixture(page, { jointOwners: true });
    for (let number = 0; number < 5; number++) {
        await page.getByRole('button', { name: 'Add responsible department', exact: true }).click();
        await page.getByRole('button', { name: `Choose JOINT.${number}`, exact: true }).click();
    }
    await expect(page.getByRole('button', { name: 'Add responsible department', exact: true })).toBeDisabled();
    await page.setViewportSize({ width: 375, height: 812 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    await page.getByRole('button', { name: 'Remove department JOINT.4', exact: true }).focus();
    await page.keyboard.press('Enter');
    await page.getByRole('button', { name: 'Choose department', exact: true }).click();
    await page.getByRole('button', { name: 'Choose JOINT.0', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Remove department JOINT.0', exact: true })).toHaveCount(0);
    await expect(page.getByRole('region', { name: 'Program department ownership', exact: true })).toContainText('removed from the additional list');
    await accessible(page);
    await page.getByRole('region', { name: 'Program department ownership', exact: true }).scrollIntoViewIfNeeded();
    await page.screenshot({ path: '/tmp/etsis-program-owners-mobile.png' });
    await page.getByRole('button', { name: 'Save program details', exact: true }).click();
    expect(f.calls.find(c => c.path.endsWith('/details/')).data).toMatchObject({ department_id: id(60), additional_department_ids: [id(61), id(62), id(63)] });
    await page.getByRole('button', { name: 'Clear department', exact: true }).click();
    for (const number of [1, 2, 3]) await page.getByRole('button', { name: `Remove department JOINT.${number}`, exact: true }).click();
    await page.getByRole('button', { name: 'Save program details', exact: true }).click();
    expect(f.calls.filter(c => c.path.endsWith('/details/')).at(-1).data).toMatchObject({ department_id: null, additional_department_ids: [] });
    expect(f.errors).toEqual([]);
});


test('incompatible curriculum pairs retain failed drafts and appear in the reviewed program publication', async ({ page }) => {
    const f = await fixture(page, { specializations: true, linked: true });
    await page.getByRole('button', { name: 'Majors, minors & specializations', exact: true }).click();
    await page.getByRole('button', { name: 'Specialization selection policy', exact: true }).click();
    const first = page.getByLabel('First curriculum component', { exact: true });
    const second = page.getByLabel('Incompatible with', { exact: true });
    await first.selectOption(id(30));
    await second.selectOption(id(30));
    await page.getByRole('button', { name: 'Add incompatible pair', exact: true }).click();
    await expect(page.getByText('Choose two different components and list each pair only once.', { exact: true })).toBeVisible();
    await second.selectOption(id(31));
    await page.getByRole('button', { name: 'Add incompatible pair', exact: true }).click();
    await expect(first).toBeFocused();
    await expect(page.getByRole('button', { name: /^Remove incompatible pair:/ })).toHaveCount(1);
    await expect(page.getByRole('button', { name: 'Add incompatible pair', exact: true }).locator('i.bi')).toHaveCount(1);
    await expect(page.getByRole('button', { name: /^Remove incompatible pair:/ }).locator('i.bi')).toHaveCount(1);
    await first.selectOption(id(31)); await second.selectOption(id(30));
    await page.getByRole('button', { name: 'Add incompatible pair', exact: true }).click();
    await expect(page.getByRole('button', { name: /^Remove incompatible pair:/ })).toHaveCount(1);
    await first.selectOption(''); await second.selectOption('');
    await page.getByLabel('Required specializations (zero means optional)', { exact: true }).fill('3');
    await page.getByRole('button', { name: 'Save program specialization policy', exact: true }).click();
    await expect(page.getByText(/The required number must fit within the program maximum\./)).toBeVisible();
    await expect(page.getByRole('button', { name: /^Remove incompatible pair:/ })).toHaveCount(1);
    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.getByRole('group', { name: 'Incompatible curriculum choices', exact: true }).evaluate(element => element.scrollIntoView({ block: 'start' }));
    await page.screenshot({ path: '/tmp/etsis-component-exclusions-editor.png' });
    await page.setViewportSize({ width: 320, height: 812 });
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => item.id)).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole('group', { name: 'Incompatible curriculum choices', exact: true }).evaluate(element => element.scrollIntoView({ block: 'start' }));
    await page.screenshot({ path: '/tmp/etsis-component-exclusions-phone.png', fullPage: true });
    await page.evaluate(() => { document.documentElement.style.fontSize = ''; });
    await page.getByLabel('Required specializations (zero means optional)', { exact: true }).fill('1');
    await page.getByRole('button', { name: 'Save program specialization policy', exact: true }).click();
    await expect(page.getByRole('button', { name: /^Remove incompatible pair:/ })).toHaveCount(1);
    await page.getByRole('button', { name: 'Back to specializations', exact: true }).click();
    await page.getByRole('button', { name: 'Back to program details', exact: true }).click();
    await page.getByRole('button', { name: 'Publish for an academic year', exact: true }).click();
    await page.getByLabel('Reason for program publication', { exact: true }).fill('Fictional incompatible choices approval.');
    await page.getByRole('button', { name: 'Choose academic year', exact: true }).click();
    await page.getByRole('button', { name: 'Use academic year 2024-2025', exact: true }).click();
    await page.getByRole('button', { name: 'Review program publication', exact: true }).click();
    await page.getByText('Incompatible curriculum choices (1)', { exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Fictional specialization 0 <b>example</b> / FOCUS.01');
    await expect(page.locator('#drawer-body b')).toHaveCount(0);
    expect(f.calls.filter(call => call.path.endsWith('/specializations/policy/')).map(call => call.data.component_exclusions))
        .toEqual([[[id(30), id(31)]], [[id(30), id(31)]]]);
    expect(f.errors).toEqual([]);
});
