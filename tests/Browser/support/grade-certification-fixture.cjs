'use strict';
const { expect } = require('@playwright/test');
const { recordAction } = require('./workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
async function fixture(page, { stale = false, ready = true } = {}) {
    const section = { id: id(1), code: 'HIST 101.A', term_code: '26/FA' };
    const row = { student_id: id(2), current_name: 'Alex Example', current_institutional_id: 'FIC-100', course_code: 'HIST 101',
        course_title: 'Fictional History', status: 'A', grade_code: 'A', attempted_milli: 3000, completed_milli: 3000 };
    const state = { section, rows: [row], ready, gaps: true, matches: false, records: [], receipts: new Map(), reviews: new Map(), sequence: 20,
        requests: [], calls: [], errors: [], faults: {}, gates: {}, release: {}, damage: null, lost: false, many: false, historyPage: null };
    state.pause = stage => { state.gates[stage] = new Promise(resolve => { state.release[stage] = resolve; }); };
    const meta = (record, matches = null) => ({ operation_id: record.operation_id, version: record.version, recorded_at: record.recorded_at,
        student_count: record.rows.length, history_gaps: record.history_gaps, matches_current: matches });
    state.record = (changes = {}) => {
        const record = { operation_id: id(++state.sequence), version: state.records.length + 1, recorded_at: '2026-11-21T10:00:00+00:00',
            section, history_gaps: state.gaps, acknowledged_history_gaps: state.gaps, reason: 'Fictional retained class observation.', rows: structuredClone(state.rows), ...changes };
        state.records.push(structuredClone(record)); return record;
    };
    const view = () => ({ section, ready: state.ready, history_gaps: state.ready ? state.gaps : null, rows: state.rows,
        issues: state.ready ? [] : state.rows.map(item => ({ student_id: item.student_id, status: 'pending_grade_change' })) });
    page.on('pageerror', error => state.errors.push(error.message));
    let confirmations = 0;
    await page.route('**/sis/**', async route => {
        const request = route.request(), url = new URL(request.url()), path = url.pathname;
        const data = request.postData() ? JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')) : null;
        const stage = path.endsWith('/grade-certification/') ? 'readiness' : path.endsWith('/grade-certification/review/') ? 'review'
            : path.endsWith('/grade-certification/confirm/') ? 'confirm' : path.endsWith('/grade-certification/history/') ? 'history'
                : /\/grade-certification\/history\/[^/]+\/$/.test(path) ? 'detail'
                    : /\/grade-certification\/receipts\/[^/]+\/$/.test(path) ? 'receipt' : 'other';
        const call = { path, url: path + url.search, method: request.method(), data, stage, csrf: request.headers()['x-csrf-token'] };
        state.requests.push(call); if (data) state.calls.push(call);
        const fault = state.faults[stage], gate = state.gates[stage]; delete state.faults[stage];
        if (fault && [400, 401, 403, 404, 409, 410, 422].includes(fault)) {
            if (gate) await gate;
            return route.fulfill({ status: fault, json: { error: 'Fictional private upstream certification details.' } });
        }
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/teaching/') result = { items: [{ ...section, course_code: 'HIST 101', course_title: 'Fictional History', capacity: 20 }], next_after: null };
        else if (path.includes('/context/roster/')) result = { can_grade: true, items: [{ id: id(4), student_id: row.student_id,
            given_name: 'Alex', family_name: 'Example', institutional_id: 'FIC-100', status: 'A', grade_code: 'A' }], next_after: null };
        else if (stage === 'readiness') result = { ...view(), expected_version: state.records.length,
            latest: state.records.length ? meta(state.records.at(-1), state.ready ? state.matches : null) : null };
        else if (stage === 'review') {
            result = { ...view(), operation_id: id(++state.sequence), revision: 'a'.repeat(64), expected_version: state.records.length,
                reason: data.reason.trim(), acknowledged_history_gaps: data.acknowledged_history_gaps, review_token: `fictional-certification-${state.sequence}` };
            state.reviews.set(result.operation_id, structuredClone(result));
        } else if (stage === 'confirm') {
            confirmations++;
            if (stale && confirmations === 1 || !state.receipts.has(data.operation_id) && data.expected_version !== state.records.length) {
                return route.fulfill({ status: 409, json: { error: 'Fictional current grades or certification changed.' } });
            }
            if (!state.receipts.has(data.operation_id)) {
                const plan = state.reviews.get(data.operation_id);
                const record = state.record({ operation_id: data.operation_id, section: plan.section, reason: data.reason,
                    acknowledged_history_gaps: data.acknowledged_history_gaps, history_gaps: plan.history_gaps, rows: plan.rows });
                state.receipts.set(data.operation_id, { status: 'recorded', operation_id: data.operation_id, version: record.version });
            }
            result = state.receipts.get(data.operation_id);
            if (state.lost) { state.lost = false; return route.abort('failed'); }
        } else if (stage === 'receipt') {
            const record = state.records.find(record => record.operation_id === path.split('/').at(-2));
            if (!record) return route.fulfill({status:404,json:{}});
            result = {section_id:section.id, status:'recorded', operation_id:record.operation_id,
                version:record.version, recorded_at:record.recorded_at, student_count:record.rows.length};
        } else if (stage === 'history') {
            const before = Number(url.searchParams.get('before') || 0);
            const records = [...state.records].reverse().filter(record => before === 0 || record.version < before);
            result = state.historyPage ? state.historyPage(before) : { items: records.slice(0, 10).map(record => meta(record)), next_before: records.length > 10 ? records[9].version : null };
            if (state.many) {
                const start = before ? before - 1 : 1000;
                result = { items: Array.from({ length: 10 }, (_, n) => ({ operation_id: id(start - n), version: start - n, recorded_at: '2026-11-21T10:00:00+00:00',
                    student_count: 1, history_gaps: true, matches_current: null })), next_before: start - 9 };
            }
        } else if (stage === 'detail') {
            const record = state.records.find(record => record.operation_id === path.split('/').at(-2));
            result = { ...record, ...meta(record) };
        }
        result = structuredClone(result);
        if (state.damage?.stage === stage) state.damage.change(result, data);
        if (gate) await gate;
        if (fault) return route.fulfill({ status: fault, json: { error: 'Fictional private upstream certification outage.' } });
        if (path.includes('/context/roster/')) result.roster_scope = { section_id: path.split('/').at(-2),
            after: data?.after || null, search: data?.search || '', grade_status: data?.grade_status || 'all' };
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    return state;
}
async function open(page) {
    await page.goto('/admin/'); await page.locator('.workspace-nav-link[data-workspace="teaching"]').click();
    await page.getByRole('button', { name: 'HIST 101.A', exact: true }).click();
    await recordAction(page, 'Class grade certification');
}
async function review(page, reason = 'Fictional final review.') {
    await page.getByLabel('Certification reason', { exact: true }).fill(reason);
    const ack = page.getByRole('checkbox'); if (await ack.count()) await ack.check();
    await page.getByRole('button', { name: 'Review certification', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Review class grade certification', exact: true })).toBeVisible();
}
module.exports = { fixture, open, review, id };
