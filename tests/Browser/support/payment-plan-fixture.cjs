const { expect } = require('@playwright/test');
const id = n => String(n).padStart(26, '0');
const drawer = page => page.locator('#drawer-body');
const template = { id: id(3), version: 1, event_id: id(4), definition: { name: 'Fictional installments', currency: 'USD',
    sources: ['term_tuition'], periods: [{ due_day: 30, basis_points: 5000 }, { due_day: 60, basis_points: 5000 }] } };
const installments = [{ due_on: '2026-08-31', minor: 15000 }, { due_on: '2026-09-30', minor: 15000 }];
const definition = () => ({ bill_id: id(2), account_id: id(6), currency: 'USD', status: 'active', template,
    remaining_minor: 30000, sources: [{ invoice_id: id(5), name: 'Fictional tuition', minor: 30000 }], installments });
async function fixture(page) {
    const state = { calls: [], errors: [], review: null, status: 'pending', active: false, stale: false, denied: false,
        faults:{},gates:{},alter:{},proofs:new Map(),accepted:new Map(),template:structuredClone(template),version:0 };
    const detail = () => ({ student_id: id(71), term_id: id(72), bill_id: id(2), account_id: state.accountId ?? id(6), version: state.active ? 1 : 0, currency: state.currency || 'USD', student_label: 'Fictional Student',
        term_label: 'Fictional August', today: '2026-08-10', has_retained_template: state.active, request: { request_id: state.requestId ?? id(7), version: 1,
            status: state.status, installment_count: 3, first_due_on: '2026-08-31', note: 'Fictional note <script>', decision_note: '' },
        plan: state.active ? { status: state.cancelled ? 'cancelled' : 'active', name: template.definition.name, scheduled_minor: 30000, current_minor: 30000,
            outside_plan_minor: 0, unscheduled_minor: 0, installments: installments.map(i => ({ ...i, covered_minor: 0, outstanding_minor: i.minor, status: 'upcoming' })),
            sources: definition().sources } : null });
    page.on('pageerror', e => state.errors.push(e.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : {};
        const stage = path.endsWith('/confirm/') ? 'commit' : path.endsWith('/quote/') ? 'quote'
            : /\/(review|cancel|decline)\/$/.test(path) ? 'review' : path === `/sis/tuition/plans/bills/${id(2)}/` ? 'bill'
            : path === `/sis/tuition/plans/templates/${id(3)}/` ? 'template' : path.includes('/plans/assignment/') ? 'assignment' : 'list';
        state.calls.push({ path, data, stage, query:url.search, csrf: req.headers()['x-csrf-token'] });
        if (state.gates[stage]) await state.gates[stage];
        if (state.faults[stage]) return route.fulfill({status:state.faults[stage],json:{error:'Fictional private upstream payment details.'}});
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/tuition/plans/requests/') {
            if (state.denied) return route.fulfill({ status: 403, json: { error: 'Fictional access changed.' } });
            result.after = url.searchParams.get('after');
            result.items = state.status === 'pending' ? [{ account_id: id(6), request_id: id(7), student_id: id(71), term_id: id(72), currency: state.currency || 'USD', bill_id: id(2), student_label: 'Fictional Student', term_label: 'Fictional August', installment_count: 3, first_due_on: '2026-08-31' }] : [];
        } else if (path === `/sis/tuition/plans/bills/${id(2)}/`) result = detail();
        else if (path.endsWith('/quote/')) result = { version: state.version, definition: {...definition(),currency:state.currency || 'USD'} };
        else if (path === '/sis/tuition/plans/templates/') {
            result.after = new URL(req.url()).searchParams.get('after');
            result.items = [state.template];
        }
        else if (path === `/sis/tuition/plans/templates/${id(3)}/`) result = state.template;
        else if (path === `/sis/tuition/plans/assignment/${id(9)}/`) result = { schedule_id:id(9),label: 'Fictional tuition', record: state.assignment || null };
        else if (path === '/sis/tuition/schedules/') result.items = [{ id: id(9), definition: { name: 'Fictional tuition', currency: 'USD' } }];
        else if (path === `/sis/tuition/invoices/${id(5)}/`) result = { id: id(5), bill_id: id(2), student_id: id(71), term_id: id(72), reference: 'INV-FICTIONAL', recipient: { name: 'Fictional Student' }, term_label: 'Fictional August', currency: 'USD',
            issued_at: '2026-08-10T12:00:00Z', due_on: '2026-08-31', total_minor: 30000, lines: [{ name: 'Fictional tuition', minor: 30000 }] };
        else if (path.includes('/tuition/plans/') && /\/(review|cancel|decline)\/$/.test(path)) {
            state.review = { path, data }; if (state.hold) await state.hold;
            if (state.reviewUnavailable) return route.fulfill({ status: 503, json: { error: 'Fictional current review unavailable.' } });
            result = { definition: path.endsWith('/template/review/') ? { name: data.name, currency: data.currency, periods: data.periods, sources: ['term_tuition'] }
                : path.endsWith('/assignment/review/') ? {schedule_id:id(9),template_id:data.template_id}
                : { ...definition(), currency:state.currency || 'USD', installments: data.installments || installments }, reason: data.reason, review_token: `fictional-proof-${state.proofs.size}` };
            state.proofs.set(result.review_token,{path,data,definition:result.definition});
        }
        else if (path === '/sis/tuition/plans/confirm/') {
            if (state.confirmHold) await state.confirmHold;
            if (state.stale) { state.stale = false; return route.fulfill({ status: 409, json: { error: 'Fictional source changed.' } }); }
            if (state.confirmDenied) return route.fulfill({ status: 403, json: { error: 'Fictional lost duty.' } });
            if (state.accepted.has(data.review_token)) return route.fulfill({json:state.accepted.get(data.review_token)});
            const original = state.proofs.get(data.review_token), kind = original.path.endsWith('/template/review/') ? 'templates'
                : original.path.endsWith('/assignment/review/') ? 'assignments' : original.path.endsWith('/decline/') ? 'decline'
                : original.path.endsWith('/cancel/') ? 'cancel' : 'plans';
            if (kind === 'templates') {state.template.version++;state.template.definition = original.definition;}
            else if (kind === 'assignments') state.assignment = {id:id(6),version:1,definition:original.definition};
            else if (kind === 'cancel') state.cancelled = true;
            else if (kind === 'decline') state.status = 'declined';
            else {state.status = 'accepted';state.active = true;state.version++;}
            result = {id:kind === 'templates' ? id(3) : id(6),kind,bill_id:['templates','assignments'].includes(kind) ? null : id(2)};
            state.accepted.set(data.review_token,result);
            state.afterCommit?.();
            if (state.confirmUncertain) return route.fulfill({ status: 503, json: { error: 'Fictional unknown reply.' } });
        }
        if (state.alter[stage]) result = state.alter[stage](result);
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/workspace/accounts/');
    await page.getByRole('button', { name: 'Tuition and invoices', exact: false }).click(); return state;
}
async function openRequest(page) {
    await drawer(page).getByRole('button', { name: 'Payment plan requests', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'View payment plan', exact: true }).click();
}
async function arrangement(page) {
    await drawer(page).getByRole('button', { name: 'Review an arrangement for this request', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Load current eligible charges', exact: true }).click();
    await expect(drawer(page).getByRole('group', { name: 'Installment', exact: true })).toHaveCount(2);
    await page.getByLabel('Reason for this payment plan decision').fill('Fictional reviewed acceptance.');
}

async function ownerFixture(page, configure = () => {}) {
    const state = {calls:[],errors:[],faults:{},gates:{},alter:{},accepted:new Map(),request:null};
    page.on('pageerror',error => state.errors.push(error.message));
    const bill = {id:id(2),student_label:'Fictional Student',term_label:'Fictional August',currency:'USD',
        schedule_name: 'Fictional estimate', credits_milli: 0, adjustment_minor: 0,
        tuition_calculation: { bracket: null, rated_milli: 0, variable_minor: 0, quote_minor: 0, covered_minor: 0,
            increases_minor: 0, reductions_minor: 0, invoiced_minor: 0 },
        pending_minor:0,lines:[],invoices:[],next_invoice_after:null};
    await page.route('**/portal/api/**',async route => {
        const request = route.request(), path = new URL(request.url()).pathname;
        const data = request.postData() ? JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')) : {};
        const stage = path.endsWith('/request/') ? 'request' : path === `/portal/api/tuition/plans/bills/${id(2)}/` ? 'bill' : 'other';
        state.calls.push({path,data,stage,csrf:request.headers()['x-csrf-token']});
        if (state.gates[stage]) await state.gates[stage];
        if (state.faults[stage]) return route.fulfill({status:state.faults[stage],json:{error:'Fictional private upstream account text.'}});
        let result = {items:[],next_after:null};
        if (path === '/portal/api/me/') result = {person:{id:id(8),given_name:'Fictional',family_name:'Student',institutional_id:'FICT.001'},
            contact:{preferred_name:'',phone:'',address:'',version:0},students:[],applications:[],restrictions:[],accounts:[],transcript_requests:[],news:[]};
        else if (path === '/portal/api/accounts/context/') result = {students:[],accounts:[],payment_id:id(20)};
        else if (path === '/portal/api/tuition/bills/') result.items = [bill];
        else if (path === `/portal/api/tuition/bills/${id(2)}/`) result = bill;
        else if (stage === 'bill') result = {...bill,bill_id:id(2),today:'2026-08-10',version:0,plan:null,request:state.request,
            request_operation_id:id(100 + state.calls.length),can_request:state.request?.status !== 'pending'};
        else if (stage === 'request') {
            if (!state.accepted.has(data.operation_id)) {
                state.request = {request_id:data.operation_id,version:1,status:'pending',installment_count:data.installment_count,
                    first_due_on:data.first_due_on,note:data.note,decision_note:''};
                state.accepted.set(data.operation_id,{status:'submitted'}); state.afterRequest?.();
            }
            result = state.accepted.get(data.operation_id);
        }
        if (state.alter[stage]) result = state.alter[stage](result);
        await route.fulfill({json:result,headers:{'Cache-Control':'private, no-store'}});
    });
    configure(state);
    await page.goto('/portal/student/accounts/'); await page.getByRole('button',{name:'Review term bill',exact:true}).click();
    await page.getByRole('button',{name:'Payment plan',exact:true}).click(); return state;
}
module.exports = { fixture, ownerFixture, openRequest, arrangement, id, template, installments, definition, drawer };
