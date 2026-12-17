'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const { Element, node, walk } = require('./support/elements.cjs');
const recovery = require('./support/admission-recovery.cjs');
const source = fs.readFileSync('public/assets/js/admission-withdrawals.js', 'utf8');
const requestId = '01J00000000000000000000001';
const requestedAt = '2026-01-15T12:00:00Z';
const pending = { id: requestId, status: 'pending', reason: 'Fictional pending request.', requested_at: requestedAt };
const packet = (mode = 'request') => ({ application_id: 'application', after: null, items: [], next: null, policy: { mode, revision: 0 }, application_status: 'submitted', has_pending: false, pending_id: null });
function fixture(callback = async () => packet(), options = {}) {
    const root = new Element('root'), calls = [], errors = [], tasks = [], window = { confirm: () => false };
    recovery(window);
    vm.runInNewContext(source, require('./support/workflows.cjs').workflows(window, ['admission-office-queue']), { timeout: 500 });
    const guard = window.createAdmissionWithdrawals({ node, notify() {},
        request: async (...args) => { calls.push(args); const response = await callback(...args);
            return { channel: options.staff ? 'staff' : 'owner', ...response }; },
        task: run => { const p = Promise.resolve().then(run).catch(e => errors.push(e)); tasks.push(p); return p; } }).mount(root, 'application', options);
    const flush = async () => { await new Promise(setImmediate); let n; do { n = tasks.length; await Promise.all(tasks); } while (n !== tasks.length); };
    const find = pred => walk(root).find(pred), button = label => find(e => e.tag === 'button' && e.textContent === label);
    const click = async label => { assert.ok(button(label), `Missing ${label}`); button(label).events.click(); await flush(); };
    const submit = async () => { find(e => e.tag === 'form').events.submit({ preventDefault() {} }); await flush(); };
    return { root, calls, errors, guard, flush, find, button, click, submit };
}
test('portal policy controls the owner action and loading stays on demand', async () => {
    for (const mode of ['request', 'direct', 'staff_only']) {
        const f = fixture(async () => packet(mode)); assert.equal(f.calls.length, 0);
        await f.click('Withdrawal');
        assert.equal(!!f.button('Request withdrawal'), mode === 'request');
        assert.equal(!!f.button('Withdraw application'), mode === 'direct');
        assert.equal(f.button('Approve withdrawal'), undefined);
        assert.equal(f.calls[0][0], '/portal/api/applications/application/withdrawal/');
    }
});
test('opening from application guidance clears a response for another application', async () => {
    const f = fixture(async () => ({ ...packet(), application_id: 'other-application',
        items: [{ reason: 'Fictional private reason from another application.' }] }));
    await f.guard.open();
    await f.flush();
    assert.match(f.root.textContent, /Private workflow details have been cleared/);
    assert.doesNotMatch(f.root.textContent, /Fictional private reason/);
    assert.equal(f.button('Request withdrawal'), undefined);
});
test('review preserves a private reason and retry uses its original confirmation token', async () => {
    let commits = 0, outcomes = 0;
    const f = fixture(async (url, method, body) => {
        if (url.endsWith('/review/')) { assert.equal(body.reason, '<img src=x> Fictional reason.'); return { application_id: 'application', action: 'request', request_id: requestId, operation_id: requestId, request: null, reason: body.reason, review_token: 'same-private-review' }; }
        if (url.endsWith('/commit/')) { assert.equal(body.review_token, 'same-private-review'); if (++commits === 1) throw new Error('Fictional interrupted response.'); return { request_id: requestId, status: 'pending', application_status: 'submitted' }; }
        return packet();
    }, { onOutcome: () => { outcomes++; } });
    await f.click('Withdrawal'); await f.click('Request withdrawal');
    const reason = f.find(e => e.tag === 'textarea'); reason.value = '<img src=x> Fictional reason.'; reason.events.input();
    await f.submit(); assert.equal(f.guard.beforeLeave(), false); assert.equal(walk(f.root).some(e => e.tag === 'img'), false);
    await f.click('Revise'); assert.equal(reason.value, '<img src=x> Fictional reason.');
    await f.submit();
    await f.click('Confirm'); assert.equal(f.errors.length, 0); assert.ok(f.button('Retry original request'));
    assert.equal(f.button('Revise').disabled, true);
    await f.click('Retry original request'); assert.equal(outcomes, 1); assert.equal(f.guard.beforeLeave(), true);
    assert.equal(f.calls.filter(call => call[0].endsWith('/review/')).length, 2);
    assert.equal(f.calls.filter(call => call[0].endsWith('/commit/')).length, 2);
});
test('staff approval controls are independent from a read-only staff panel', async () => {
    const data = { ...packet(), has_pending: true, pending_id: requestId, items: [pending] };
    for (const canResolve of [true, false]) {
        const f = fixture(async () => data, { staff: true, canResolve, initiallyOpen: true }); await f.flush();
        assert.equal(!!f.button('Approve withdrawal'), canResolve); assert.equal(!!f.button('Close request'), canResolve);
        assert.equal(f.button('Cancel request'), undefined);
    }
});
test('another unfinished form blocks a new withdrawal action', async () => {
    const f = fixture(async () => packet(), { beforeChange: () => false });
    await f.click('Withdrawal'); await f.click('Request withdrawal');
    assert.equal(f.find(e => e.tag === 'textarea'), undefined);
    assert.equal(f.calls.length, 1);
});

test('staff queue pages metadata and opens the application at its withdrawal panel', async () => {
    const root = new Element('root'), calls = [], tasks = [], errors = [], window = {}, opened = [];
    vm.runInNewContext(source, require('./support/workflows.cjs').workflows(window, ['admission-office-queue']), { timeout: 500 });
    window.createAdmissionWithdrawals({ node, notify() {},
        request: async url => {
            calls.push(url);
            if (url.includes('after=')) return { after: new URL(url, 'https://fictional.test').searchParams.get('after'), items: [], next: null };
            const items = Array.from({ length: 20 }, (_, index) => ({
                id: String(index + 1).padStart(26, '0'), application_id: String(index + 21).padStart(26, '0'),
                given_name: '<img>', family_name: 'Fictional', application_status: 'submitted', reason: 'Not for this queue.',
            }));
            return { after: null, items, next: items.at(-1).id };
        }, task: run => { const p = Promise.resolve().then(run).catch(e => errors.push(e)); tasks.push(p); return p; }
    }).queue(root, row => opened.push(row));
    const flush = async () => { await new Promise(setImmediate); let n; do { n = tasks.length; await Promise.all(tasks); } while (n !== tasks.length); };
    await flush();
    assert.ok(walk(root).some(e => e.tag === 'button' && e.textContent === 'Refresh requests'));
    assert.equal(root.textContent.includes('Not for this queue.'), false);
    assert.equal(walk(root).some(e => e.tag === 'img'), false);
    const click = async label => {
        walk(root).find(e => e.tag === 'button' && e.textContent === label).attributes.onclick();
        await flush();
    };
    await click('Next requests');
    assert.equal(calls[1], '/sis/admissions/withdrawal-requests/?after=' + '20'.padStart(26, '0'));
    await click('First requests');
    await click('Review application');
    assert.deepEqual(JSON.parse(JSON.stringify(opened)), [
        { id: '21'.padStart(26, '0'), openWithdrawal: true, openChangeRequests: false },
    ]);
    assert.equal(errors.length, 0);
});
