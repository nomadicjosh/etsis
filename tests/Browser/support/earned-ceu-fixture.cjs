const { recordAction } = require('./workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');

async function fixture(page, options = {}) {
    const student = id(1), section = id(2), enrollment = id(3), calls = [], requests = [], errors = [];
    const base = `/sis/students/${student}/sections/${section}/enrollments/${enrollment}/earned-ceus/`;
    const state = { failure: { ...options.failure }, gates: {}, damage: { ...options.damage }, revision: 0, receipts: new Map(), lost: false };
    state.record = (changes = {}) => { award = { earned_milli: 500, offered_milli: 1250, section_version_id: id(5), completed_on: '2026-08-02', ...changes }; state.revision++; };
    const scope = { student_id: student, section_id: section, enrollment_id: enrollment };
    const view = () => ({ ...scope, removed: false, course_code: 'CE.101', course_title: 'Fictional continuing education', offered_milli: 1250,
        earned_ceus: award, completed_on: options.withdrawn || options.ungraded ? null : options.academicDate || '2026-08-01',
        expected_version: 2 + state.revision, expected_position: 3 + state.revision, withdrawn: !!options.withdrawn,
        can_record: !options.readOnly, can_manage: !options.readOnly, today: '2026-08-10' });
    let award = null, reject = options.reject, command = null, release, reviews = 0;
    const pending = new Promise(resolve => { release = resolve; });
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        let result = { items: [], next_after: null }, stage = null;
        requests.push({ path, data });
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/students/') result = { items: [{ id: student, person_id: id(9), given_name: 'Alex', family_name: 'Example', institutional_id: 'S-FICTIONAL', active: 1 }], next_after: null };
        else if ([ `/sis/students/${student}/`, `/sis/students/${student}/record/` ].includes(path)) result = { id: student, person_id: id(9), given_name: 'Alex', family_name: 'Example', institutional_id: 'S-FICTIONAL', active: true, primary_program: { id: id(8), code: 'ARTS-UG', title: 'Fictional Arts' }, entry_term: { id: id(7), code: '26/FA' }, revision: 'student' };
        else if (path.endsWith('/directory-privacy/')) result = { student_id: student, name: 'Alex Example',
            institutional_id: 'S-FICTIONAL', status: 'restricted', directory_sharing_restricted: false,
            as_of: '2026-08-10', timezone: 'UTC' };
        else if (path.includes('/context/enrollments/')) result = { items: [{ id: enrollment, section_id: section,
            course_code: 'CE.101', section_code: 'CE.101.A', status: 'A' }], next_after: null };
        else if (path.endsWith('/earned-ceus/records/')) {
            stage = 'records';
            if (state.failure.records) return route.fulfill({ status: state.failure.records,
                json: { error: 'Fictional CEU records unavailable.' } });
            result = { items: data.after ? [] : [{ id: id(10),
            enrollment_id: enrollment, section_id: section, course_code: 'CE.101', course_title: 'Fictional continuing education' }],
            next_after: data.after ? null : id(10), student_id: student, after: data.after ?? null,
            removed: !!data.removed, can_read_removed: !options.readOnly };
        }
        else if (path.startsWith(base)) {
            calls.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
            stage = path.split('/').at(-2);
            if (state.failure[stage]) return route.fulfill({ status: state.failure[stage], json: { error: 'Fictional CEU source unavailable.' } });
            if (path.endsWith('/view/')) {
                if (options.delayed) await pending;
                result = data.removed ? {...view(),removed:true,removed_at:'2026-08-10T00:00:00-07:00',student_id:student,section_id:section,enrollment_id:enrollment,
                    can_manage:false,can_record:false,earned_ceus:{earned_milli:null,offered_milli:1250,section_version_id:id(5),completed_on:'2026-08-02'}} : view();
            } else if (path.endsWith('/review/')) {
                if (options.denied) return route.fulfill({ status: 403, json: { error: 'Fictional authority ended.' } });
                command = { operation_id: id(40 + reviews), expected_version: data.expected_version, expected_position: data.expected_position,
                    previous_award: award, award: { earned_milli: data.earned_milli, offered_milli: 1250,
                        section_version_id: id(5), completed_on: data.completed_on || '2026-08-01' }, effective_on: data.effective_on,
                    reason: data.reason.trim(), acknowledged: data.acknowledged };
                result = { ...view(), command, review_token: `fictional-earned-ceu-review-${++reviews}` };
            } else if (path.endsWith('/confirm/')) {
                if (reject) { reject = false; return route.fulfill({ status: 409, json: { error: 'Fictional CEU review changed.' } }); }
                result = state.receipts.get(data.command.operation_id);
                if (!result) { award = data.command.award; state.revision++; result = { operation_id: data.command.operation_id,
                    first_version: data.command.expected_position + 1, last_version: data.command.expected_position + 1, event_ids: [id(100 + state.revision)] };
                    state.receipts.set(data.command.operation_id, result); }
                if (state.lost) { state.lost = false; return route.abort('failed'); }
            } else if (path.endsWith('/history/')) result = { items: data.cursor || data.decision_id === id(15) ? [{ before: null,
                after: { earned_milli: 750, offered_milli: 1250, section_version_id: id(5), completed_on: '2026-08-01' }, effective_at: '2026-08-01T00:00:00-07:00', recorded_at: '2026-08-10T17:00:00Z',
                actor_id: id(11), actor_name: 'Fictional Staff', position: 2, reason: 'Fictional earlier evidence.' }] : [], next_cursor: data.cursor || data.decision_id ? null : 'fictional-older',
                ...(data.decision_id ? { decision_id: data.decision_id } : {}),
                ...scope, removed: !!data.removed, cursor: data.cursor ?? null };
        }
        if (stage && state.damage[stage]) state.damage[stage](result, data);
        result = structuredClone(result);
        if (stage && state.gates[stage]) await state.gates[stage];
        return route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto(options.list && options.readOnly ? '/admin/student-read-fixture/' : '/admin/');
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.getByLabel('Search this workspace').fill('Alex');
    await page.getByLabel('Search this workspace').press('Enter');
    await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
    if (options.list) await recordAction(page, 'Earned CEU records');
    else await page.getByRole('button', { name: 'Earned CEUs', exact: true }).click();
    return { calls, requests, errors, release, state, base };
}

module.exports = { fixture };
