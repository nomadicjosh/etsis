const id = n => String(n).padStart(26, '0');
const section = { id: id(1), code: 'SCI.101.A', section_code: 'SCI.101.A', course_id: id(2), term_id: id(3),
    course_code: 'SCI.101', course_title: 'Fictional science', title: 'Fictional science', term_code: '26/FA',
    credits_milli: 3000, capacity: 20, active: 1, enrolled: 0, web_registration: 1, fee_minor: 10000,
    currency: 'USD', auditing: { fee_minor: 2500, self_service: true } };
const student = { id: id(4), person_id: id(5), given_name: 'Fictional', family_name: 'Student',
    institutional_id: 'S-FICTIONAL', primary_program_id: id(6), active: true, enrollments: [] };

async function fixture(page, options = {}) {
    const state = { policy: null, revision: 'a'.repeat(64), failed: false, calls: [], errors: [], currency: 'USD', sequence: 1, faults: { ...options.faults }, damage: { ...options.damage }, gates: {}, lost: false };
    state.change = (policy, currency = state.currency) => { state.policy = policy; state.currency = currency; state.revision = (++state.sequence).toString(16).padStart(64, '0'); };
    const current = () => ({ policy: state.policy, revision: state.revision, section_code: section.code, currency: state.currency });
    page.on('pageerror', error => state.errors.push(error.message));
    await page.route(/\/(sis|portal\/api)\//, async route => {
        const request = route.request(), path = new URL(request.url()).pathname;
        const raw = request.postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json') || '{}') : {};
        state.calls.push({ path, data, csrf: request.headers()['x-csrf-token'] });
        let result = { items: [], next_after: null }, status = 200;
        const stage = path.split('/').at(-2);
        if (state.faults[stage]) return route.fulfill({ status: state.faults[stage], json: { error: 'Fictional private audit-rule source trace.' } });
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.startsWith('/sis/ui/data/')) result = {
            items: path.includes('/students/') ? [student] : path.includes('/sections/') ? [section] : [], next_after: null,
        };
        else if (path.endsWith('/record/')) result = { ...student,
            primary_program: { code: 'SCI.UG', title: 'Fictional science' }, entry_term: { code: '26/FA' } };
        else if (path.endsWith('/auditing/current/')) result = current();
        else if (path.endsWith('/auditing/save/')) {
            if (state.failed || data.revision !== state.revision) return route.fulfill({ status: 409, json: { error: 'Fictional stale policy.' } });
            state.change(data.allowed ? { fee_minor: data.fee_minor, self_service: data.self_service } : null);
            result = current();
            if (state.lost) { state.lost = false; return route.abort('failed'); }
        } else if (['/portal/api/me/', '/portal/api/registration-context/'].includes(path)) result = { person: student, students: [student],
            applications: [], accounts: [], news: [], restrictions: [], transcript_requests: [] };
        else if (path.endsWith('/degree-programs/')) result = { student_id: path.split('/')[4], after: null, items: [{ id: id(11), program_code: 'SCI',
            program_title: 'Fictional science', term_code: '26/FA', status: 'active' }], next_after: null };
        else if (path === '/portal/api/courses/') result = { items: [section], next_after: null };
        else if (path === '/sis/registrations/review/' || path === '/portal/api/registration/review/') result = {
            basis: data.basis, by_staff: data.by_staff === true,
            operation_id: id(9), revision: 'c'.repeat(64), review_token: 'fictional-audit-proof',
            section: { ...section, seats_remaining: 20, prerequisite_courses: [],
                term_starts_on: '2026-08-01', term_ends_on: '2026-12-20' },
            students: [{ ...student, assignment_id: data.assignment_id, enrollment_id: null, issues: [], readiness: [],
                prerequisites: { status: 'not_required', missing_count: 0, course_statuses: [] },
                schedule: { status: 'clear', blocked: false, conflict_count: 0, unpublished_count: 0, conflicts: [] },
                charges: { currency: 'USD', total_minor: 2500, problems: [],
                    items: [{ name: 'Section fee', basis: 'section', minor: 2500, currency: 'USD', status: 'new' }] } }],
        };
        else if (path === '/sis/registrations/' || path === '/portal/api/register/') {
            status = 201; result = { id: id(10), status: 'N', registrations: [{ basis: 'audit' }] };
        }
        result = structuredClone(result); state.damage[stage]?.(result);
        if (state.gates[stage]) await state.gates[stage];
        await route.fulfill({ status, json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    return state;
}


async function open(page) {
    await page.goto('/admin/workspace/sections/');
    await page.getByRole('button', { name: section.code, exact: true }).click();
    await page.getByRole('button', { name: 'Course auditing', exact: true }).click();
}

module.exports = { fixture, open, section, student, id };
