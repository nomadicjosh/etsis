const {expect}=require('@playwright/test');
const id = n => String(n).padStart(26, '0');

async function fixture(page) {
    const student = { id: id(30), person_id: id(29), given_name: 'Fictional', family_name: 'Student',
        institutional_id: 'S-FICTIONAL', active: true };
    const section = { id: id(1), code: 'SCI.501.A', course_id: id(2), term_id: id(3),
        course_code: 'SCI.501', course_title: 'Fictional research', term_code: '26/FA', capacity: 20,
        active: 1, web_registration: 1, fee_minor: 0, currency: 'USD', delivery_mode: 'online' };
    const programs = [{ id: id(11), code: 'ARTS.UG', title: 'Fictional <Arts>' },
        { id: id(12), code: 'SCI.UG', title: 'Fictional sciences' }];
    const levels = [{ id: id(21), code: 'UG', title: 'Undergraduate', active: true }, { id: id(22), code: 'GR', title: 'Graduate', active: true }];
    const faults=new Map(),gates=new Map(),damage=new Map(),observations=new Map();let counter=0;
    const state = { approvalVersion:0, advisorRecorded:false, registrarRecorded:false, programs, pages:new Map(), saved: [], campus: false, revision: 'a'.repeat(64), failure: 0, deny: false, requests: [], errors: [] };
    state.fault=(phase,status)=>faults.set(phase,status);
    state.damage=(phase,change)=>damage.set(phase,change);
    state.change=(saved,campus=false)=>{state.saved=[...saved].sort();state.campus=campus;state.revision=(++counter).toString(16).padStart(64,'0');};
    state.gate=phase=>{let release,arrive;const waiting=new Promise(resolve=>{release=resolve;}),requested=new Promise(resolve=>{arrive=resolve;});gates.set(phase,{waiting,arrive});return {release,requested};};
    page.on('pageerror', error => state.errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : {};
        state.requests.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
        const phase=path.endsWith('/eligible-programs/current/')?'current':path.endsWith('/eligible-programs/choices/')?'choices':path.endsWith('/eligible-programs/save/')?'save':null;
        const status=faults.get(phase);faults.delete(phase);
        let result = { items: [], next_after: null };
        if (path.startsWith('/sis/history-checks/')) {
            const kind = path.split('/')[3];
            const reference = path.split('/')[4];
            const receipt = { reference: id(90), status: kind === 'gradpolicy' ? 'observed_empty' : 'verified',
                events_checked: kind === 'gradpolicy' ? 0 : 12, checked_at: '2026-11-25T12:00:00Z' };
            if (!path.endsWith('/history/')) observations.set(`${kind}/${reference}`, [receipt]);
            result = path.endsWith('/history/') ? { items: observations.get(`${kind}/${reference}`) || [], next_after: null } : {
                result: { status: receipt.status, scope: kind === 'gradpolicy' ? 'graduate_registration_policy' : 'graduate_course_approvals',
                    [kind === 'gradpolicy' ? 'policy_reference' : 'pursuit_reference']: reference,
                    events_checked: receipt.events_checked, records_checked: kind === 'gradpolicy' ? 0 : 2, issues: [], records_changed: false },
                receipt, event_limit: 200,
            };
        } else if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === `/sis/students/${student.id}/record/`) result = {
            ...student, primary_program: { id: id(11), code: 'ARTS.UG', title: 'Fictional Arts' },
            entry_term: { id: id(3), code: '26/FA' }, revision: 'a'.repeat(64),
        };
        else if (path === `/sis/students/${student.id}/directory-privacy/`) result = {
            student_id: id(30), name: 'Fictional Student', institutional_id: 'S-FICTIONAL',
            status: 'restricted', directory_sharing_restricted: true, as_of: '2026-08-10', timezone: 'UTC',
        };
        else if (path.startsWith('/sis/ui/data/')) result = { items: path.includes('/sections/') ? [section] : path.includes('/students/') ? [student] : [], next_after: null };
        else if (path.endsWith('/eligible-programs/current/')) {
            if (state.deny) return route.fulfill({ status: 403, json: { error: 'Access denied.' } });
            result = { section_id: section.id, section_code: section.code, program_ids: state.saved, require_program_campus: state.campus, programs: state.programs.filter(p => state.saved.includes(p.id)).sort((a,b)=>a.id.localeCompare(b.id)), revision: state.revision };
        } else if (path.endsWith('/eligible-programs/choices/')) result = { section_id: section.id, search: data.search,
            after: data.after ?? null, ...(state.pages.get(`${data.search}|${data.after||''}`) || { items: state.programs, next_after: null }) };
        else if (path.endsWith('/eligible-programs/save/')) {
            if (state.failure) return route.fulfill({ status: state.failure, json: { error: 'The policy changed.' } });
            if(!status||status===503)state.change(data.program_ids,data.require_program_campus);
            result = { section_id: section.id, program_ids: state.saved, require_program_campus: state.campus, revision: state.revision };
        } else if (path === '/sis/graduate-registration-policy/' && state.policyDenied) return route.fulfill({ status: 403, json: { error: 'Access denied.' } });
        else if (path === '/sis/graduate-registration-policy/') result = { policy_reference: '01K00000000000000000000G31', publication_id: null, version: 0,
            rules: { enabled: false, undergraduate_level_id: null, graduate_level_id: null,
                minimum_gpa_milli: 2000, minimum_graduate_grade_milli: null }, levels: [] };
        else if (path.endsWith('/graduate-registration-policy/levels/')) result = { search: data.search, after: data.after ?? null,
            items: levels, next_after: null };
        else if (path.endsWith('/graduate-registration-policy/review/')) result = { ...data,
            publication_id: id(25), review_token: 'fictional-policy-proof' };
        else if (path.endsWith('/graduate-registration-policy/publish/')) result = { status: 'published', version: 1, publication_id: id(25) };
        else if (path.includes('/graduate-courses/') && path.endsWith('/current/') && state.approvalDenied) return route.fulfill({ status: 403, json: { error: 'Access denied.' } });
        else if (path.includes('/graduate-courses/') && path.endsWith('/current/')) result = {
            pursuit_id: id(31), version: state.approvalVersion, required: !state.noApprovalActions, can_advisor: !state.noApprovalActions, can_registrar: false,
            advisor_recorded: state.advisorRecorded, registrar_recorded: state.registrarRecorded,
            checks: [{ code: 'graduate_academic', label: 'Graduate-course academic eligibility', status: 'met', message: 'The current pursuit meets the academic policy.' },
                { code: 'graduate_advisor', label: 'Advisor approval', status: 'blocked', message: 'Assigned-advisor approval is required.' }],
        };
        else if (path.includes('/graduate-courses/') && path.endsWith('/review/')) result = { ...data, operation_id: id(40),
            revision: 'c'.repeat(64), effective_at: '2026-11-25T12:00:00.000000Z', review_token: 'fictional-approval-proof' };
        else if (path.includes('/graduate-courses/') && path.endsWith('/confirm/')) {
            state.approvalVersion=data.version+1;
            if(data.action.startsWith('advisor_'))state.advisorRecorded=data.action==='advisor_approve';
            else state.registrarRecorded=data.action==='registrar_override';
            result = { status: 'recorded', operation_id: data.operation_id, version: state.approvalVersion };
        }
        if (path.includes('/graduate-courses/')) result = {
            student_id: path.split('/')[3], section_id: path.split('/')[5],
            ...(path.endsWith('/confirm/') ? { pursuit_id: data.pursuit_id, action: data.action, effective_at: data.effective_at } : {}),
            ...result,
        };
        result=structuredClone(result);
        const held=gates.get(phase);if(held){gates.delete(phase);held.arrive();await held.waiting;}
        if(status)return route.fulfill({status,json:{error:'Fictional private eligibility upstream trace.'}});
        const change=damage.get(phase);if(change){damage.delete(phase);result=change(result);}
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.route('**/portal/api/courses/**', route => route.fulfill({ json: { items: [{ id: section.id,
        section_code: section.code, course_code: section.course_code, title: section.course_title, term_code: section.term_code }], next_after: null } }));
    return state;
}
async function sectionPolicy(page) {
    await page.goto('/admin/workspace/sections/');
    await page.getByRole('button', { name: 'SCI.501.A', exact: true }).click();
    await page.getByRole('button', { name: 'Eligible programs', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Selected programs' })).toBeVisible();
}
module.exports={fixture,sectionPolicy,id};
