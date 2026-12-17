const { recordAction } = require('./workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
const student = id(1), pursuit = id(2), term = id(3), program = id(4);
const proposal = { title: 'Bachelor of Arts <b>fictional</b>', awarded_on: '2026-08-10', term_id: term, honors: '' };
const credential = { id: id(8), proposal, program: { id: program, code: 'ARTS.UG', title: 'Fictional arts' },
    term: { id: term, code: '26/FA' }, components: [{ kind: 'specialization', code: 'ENG', title: 'Fictional English' }] };

const retainedSummary = { as_of_date: '2026-08-10', outcome: 'feasible', current_record_count: 1,
    components: [{ label: 'Fictional English requirements', context: { name: 'Fictional retained curriculum',
        academic_year_code: '2026-27', version: 1 }, input_status: 'complete',
        minimums: [{ key: 'min_credits_milli', required_milli: 3000, actual_minimum_milli: 3000,
            actual_maximum_milli: 3000, status: 'satisfied' }],
        gpa: { cumulative: { ready: true, milli: 4000 }, overall: { ready: true, milli: 4000 } },
        groups: [{ name: 'Fictional capstone', requirement_type: 'courses', required_courses: 1,
            coverage: { applied_courses: 1, applied_credits_milli: 3000 } }] }] };

async function fixture(page, { eligible = true, awarded = false, stale = false } = {}) {
    const state = { eligible, awarded, calls: [], errors: [], stale, credential: structuredClone(credential), faults: {}, gates: {}, reviews: 0 };
    page.on('pageerror', error => state.errors.push(error.message));
    await page.route(/\/(sis|portal\/api)\//, async route => {
        const r = route.request(), path = new URL(r.url()).pathname;
        const raw = r.postData(), data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json') || '{}') : {};
        state.calls.push({ path, data, csrf: r.headers()['x-csrf-token'] });
        const stage = path.endsWith('/graduation/') ? 'current' : path === '/sis/graduation-conferral/page/' ? 'queue'
            : path.endsWith('/review/') ? 'review' : path.endsWith('/history/') ? 'history' : null;
        if (stage && state.gates[stage]) await state.gates[stage];
        if (stage && state.faults[stage]) return route.fulfill({ status: state.faults[stage], json: { error: 'Fictional unavailable private graduation source.' } });

        let result = { items: [], next_after: null };
        const review = (s = student, p = pursuit) => ({ student_id: s, pursuit_id: p, action: data.action || 'confer',
            operation_id: id(100 + ++state.reviews), revision: 'a'.repeat(64), review_token: `fictional-graduation-proof-${state.reviews}`,
            reason: data.reason, request: data.request || [], summary: { identity: { name: data.candidates
                ? `Fictional Graduate ${Number(s)}` : 'Fictional Learner', institutional_id: `S-FIX-${Number(s)}` }, eligible: data.action === 'eligibility' ? true : null,
                proposal: data.action === 'correct' ? { ...proposal, ...data.request }
                    : data.action === 'revoke' ? state.credential.proposal : data.request?.proposal || proposal, term: credential.term, closes_pursuit: data.action !== 'eligibility',
                progress: data.action === 'eligibility' ? { components: [{ context: { name: 'Fictional English requirements' } }] } : null } });
        if (path.endsWith('/directory-privacy/')) result = { student_id: student, name: 'Fictional Learner', institutional_id: 'S-FICTIONAL', status: 'none_recorded', directory_sharing_restricted: false, as_of: '2026-08-10', timezone: 'UTC' };
        else if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/students/') result = { items: [{ id: student, person_id: id(5), given_name: 'Fictional', family_name: 'Learner', institutional_id: 'S-FICTIONAL', active: true }], next_after: null };
        else if (path === '/sis/ui/data/terms/') result = { items: [credential.term], next_after: null };
        else if (path.endsWith('/record/')) result = { id: student, person_id: id(5), given_name: 'Fictional', family_name: 'Learner',
            institutional_id: 'S-FICTIONAL', active: true, primary_program: credential.program, entry_term: credential.term,
            primary_program_status: state.awarded ? 'closed' : 'active', revision: 'fictional-student' };
        else if (path === `/sis/students/${student}/programs/`) result = { items: [{ id: pursuit, program_id: program,
            program_code: 'ARTS.UG', program_title: 'Fictional arts', term_code: '26/FA', status: state.awarded ? 'closed' : 'active', is_primary: true }], next_after: null };
        else if (path.endsWith('/graduation/')) result = { student_id: path.split('/')[3 + (path.startsWith('/portal/') ? 1 : 0)],
            pursuit_id: path.split('/')[5 + (path.startsWith('/portal/') ? 1 : 0)], channel: path.startsWith('/sis/') ? 'staff' : 'owner',
            version: state.awarded || state.revoked ? 2 : state.eligible ? 1 : 0, ever_awarded: state.awarded || !!state.revoked,
            identity: { name: 'Fictional Learner', institutional_id: 'S-FICTIONAL' },
            pursuit_program: { code: credential.program.code, title: credential.program.title },
            credential: state.awarded ? state.credential : null,
            eligibility: state.eligible && !state.awarded ? { eligible: true, proposal, as_of_date: proposal.awarded_on } : null,
            can_review: path.startsWith('/sis/'), can_confer: path.startsWith('/sis/') };
        else if (path.endsWith('/graduation/review/')) result = review();
        else if (path.endsWith('/graduation/confirm/')) {
            if (state.confirmGate) await state.confirmGate;
            if (state.confirmStatus) return route.fulfill({ status: state.confirmStatus, json: { error: 'Fictional unavailable confirmation.' } });
            if (state.stale) return route.fulfill({ status: 409, json: { error: 'Fictional graduation inputs changed.' } });
            if (data.action === 'eligibility') state.eligible = true;
            else if (data.action === 'revoke') { state.awarded = false; state.eligible = false; state.revoked = true; }
            else { state.awarded = true; if (data.action === 'correct') Object.assign(state.credential.proposal, data.request); }
            result = { status: 'recorded' };
        } else if (path.endsWith('/graduation/history/')) {
            const rows = state.timeline || (state.eligible || state.awarded || state.revoked
                ? [{ action: 'eligibility', recorded_at: '2026-08-10T11:00:00Z', credential: null, eligible: true, evaluation_version: 1 },
                    ...(state.awarded || state.revoked ? [{ action: 'confer', recorded_at: '2026-08-10T12:00:00Z', credential, eligible: null, evaluation_version: null }] : [])]
                : []);
            const [after,through] = data.cursor ? data.cursor.split(':').map(Number) : [0,rows.length];
            result = { student_id: path.split('/')[3 + (path.startsWith('/portal/') ? 1 : 0)],
                pursuit_id: path.split('/')[5 + (path.startsWith('/portal/') ? 1 : 0)], channel: path.startsWith('/sis/') ? 'staff' : 'owner',
                cursor: data.cursor ?? null, current_version: rows.length, through_version: through,
                items: rows.slice(after,Math.min(after + 10,through)).map((item,n) => ({ ...item,position:after + n + 1 })),
                next_cursor: after + 10 < through ? `${after + 10}:${through}` : null };
            if (state.alterHistory) state.alterHistory(result);
        }
        else if (path.endsWith('/graduation/evaluation/')) {
            if (state.evaluationGate) await state.evaluationGate;
            if (state.evaluationStatus) return route.fulfill({ status: state.evaluationStatus, json: { error: 'Fictional unavailable evaluation.' } });
            result = { student_id: path.split('/').at(-6), pursuit_id: path.split('/').at(-4),
                channel: path.startsWith('/sis/') ? 'staff' : 'owner', version: 1, eligible: true, recorded_at: '2026-08-10T11:00:00Z', proposal, summary: structuredClone(retainedSummary),
                ...(path.startsWith('/sis/') ? { institutional_review: { attested: true, history_acknowledged: true } } : {}) };
        }
        else if (path === '/sis/graduation-conferral/page/') {
            const rows = state.awarded ? [] : state.queueRows || [1,2].map(n => ({
                student_id:id(n),pursuit_id:id(n + 10),name:`Fictional Graduate ${n}`,student_number:`S-FIX-${n}`,proposal}));
            const available = rows.filter(item => !data.after || item.pursuit_id > data.after);
            result = {after:data.after || null,items:available.slice(0,10),next_after:available.length > 10 ? available[9].pursuit_id : null};
            if (state.alterQueue) state.alterQueue(result);
        }
        else if (path === '/sis/graduation-conferral/review/') {
            result = { group_id: id(999), reviews: data.candidates.map(c => review(c.student_id, c.pursuit_id)) };
            if (state.reviewGate) await state.reviewGate;
        }
        else if (path === '/sis/graduation-conferral/confirm/') {
            if (state.confirmGate) await state.confirmGate;
            if (state.confirmStatus) return route.fulfill({ status: state.confirmStatus, json: { error: 'Fictional unavailable confirmation.' } });
            if (state.stale) return route.fulfill({ status: 409, json: { error: 'Fictional candidate changed. Review again.' } });
            state.awarded = true; result = { items: data.reviews.map(r => ({ operation_id: r.operation_id })) };
        } else if (['/portal/api/me/', '/portal/api/student-links/'].includes(path)) result = { person: { id: id(5), given_name: 'Fictional', family_name: 'Learner' },
            students: [{ id: student, primary_program_id: program }], applications: [], accounts: [], news: [], restrictions: [], transcript_requests: [] };
        else if (path.endsWith('/degree-programs/')) result = { student_id: path.split('/')[4], after: null, items: [{ id: pursuit, program_code: 'ARTS.UG', program_title: 'Fictional arts', term_code: '26/FA', status: 'closed' }], next_after: null };
        if (path.endsWith('/graduation/') && state.alterCurrent) state.alterCurrent(result);
        if (path.endsWith('/evaluation/') && state.alterEvaluation) state.alterEvaluation(result);
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    return state;
}
async function open(page) {
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.locator('#directory-search').fill('Fictional');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Learner', exact: true }).click();
    await recordAction(page, 'Graduation & credentials');
}

module.exports = { fixture, open, id, student, pursuit, term, proposal };
