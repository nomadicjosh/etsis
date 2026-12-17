'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const { Element, node, walk } = require('./support/elements.cjs');
const recovery = require('./support/admission-recovery.cjs');
const source = fs.readFileSync('public/assets/js/admission-entry.js', 'utf8');
const id = n => String(n).padStart(26, '0');
const oldTerm = id(1), newTerm = id(2), personId = id(80), decisionId = id(81), cursor = id(21);
const term = (id, code) => ({ id, code, name: 'Fictional fall', starts_on: '2027-08-15', ends_on: '2027-12-15', year_code: '2027-2028' });
const person = { given_name: '<img>', family_name: 'Fictional', institutional_id: 'F-123' };
const current = () => ({ application_id: 'application', person_id: personId, version: 1, answers_pending: false, person, current: term(oldTerm, '26/FA'), approved: null, application_status: 'accepted', withdrawal_pending: false, needs_review: false });
function fixture(callback, options = {}) {
    const root = new Element('root'), calls = [], errors = [], tasks = [], window = { confirm: () => false };
    recovery(window);
    vm.runInNewContext(source, { window, URLSearchParams }, { timeout: 500 });
    let reviewed, applicationStatus;
    const guard = window.createAdmissionEntry({ node, labels: options.labels || {}, notify() {},
        request: async (...args) => {
            calls.push(args);
            const [url, , body] = args;
            if (url === '/sis/applications/application/review/')
                return { application: { id: { value: 'application' } }, person: { id: { value: personId } } };
            const response = await callback(...args);
            if (url.includes('terms/?')) {
                const query = new URLSearchParams(url.split('?')[1]);
                return { application_id: 'application', version: 1, term_id: oldTerm,
                    search: query.get('search'), after: query.get('after'), ...response };
            }
            if (url.endsWith('/entry/review/'))
                return reviewed = { application_id: 'application', person_id: personId, version: 1,
                    decision_id: decisionId, kind: body.kind, ...response };
            if (url.endsWith('/entry/commit/'))
                return { ...reviewed, status: applicationStatus, ...response, version: 2 };
            applicationStatus = response.application_status;
            return response;
        },
        task: run => { const p = Promise.resolve().then(run).catch(e => errors.push(e)); tasks.push(p); return p; }
    }).mount(root, 'application', options);
    const flush = async () => { let n; do { n = tasks.length; await Promise.all(tasks); } while (n !== tasks.length); };
    const find = pred => walk(root).find(pred), button = label => find(e => e.tag === 'button' && e.textContent === label);
    const click = async label => { assert.ok(button(label), `Missing ${label}`); button(label).events.click(); await flush(); };
    const submit = async () => { find(e => e.tag === 'form').events.submit({ preventDefault() {} }); await flush(); };
    return { root, calls, errors, guard, flush, find, button, click, submit };
}
test('intake lookup stays on demand and offers labeled choices with bounded pagination', async () => {
    const f = fixture(async url => url.includes('terms/?') ? url.includes('&after=')
        ? { items: [], next: null }
        : { items: Array.from({ length: 20 }, (_, i) => term(id(i + 2), '27/FA')), next: cursor }
        : current());
    await f.flush(); assert.equal(f.calls.length, 1); assert.equal(f.guard.beforeLeave(), true);
    await f.click('Choose later intake');
    assert.equal(f.calls[1][0], '/sis/applications/application/entry/terms/?search=');
    const radio = f.find(e => e.tag === 'input' && e.attributes.type === 'radio');
    assert.equal(radio.attributes.value, newTerm); assert.equal(walk(f.root).some(e => e.tag === 'img'), false);
    const search = f.find(e => e.attributes.type === 'search'); search.value = '27/FA';
    await f.click('Find terms'); assert.ok(f.calls[2][0].endsWith('search=27%2FFA'));
    await f.click('More terms'); assert.ok(f.calls[3][0].endsWith('search=27%2FFA&after=' + cursor));
    assert.ok(f.button('First results')); assert.equal(f.errors.length, 0);
});
test('review freezes fields, preserves choices and reason on revise, and retries the original token', async () => {
    let commits = 0, completed = 0;
    const f = fixture(async (url, method, body) => {
        if (url.includes('terms/?')) return { items: [term(newTerm, '27/FA')], next: null };
        if (url.endsWith('/entry/review/')) {
            assert.equal(body.reason, '<img> Fictional reason.'); assert.equal(body.target_term, newTerm); assert.equal(body.kind, 'defer');
            return { person, before: term(oldTerm, '26/FA'), after: term(newTerm, '27/FA'), review_token: 'original-private-review' };
        }
        if (url.endsWith('/commit/')) {
            assert.equal(body.review_token, 'original-private-review');
            if (++commits === 1) throw new Error('Fictional interruption.'); return { kind: 'defer' };
        }
        return current();
    }, { onComplete: () => { completed++; } });
    await f.flush(); await f.click('Choose later intake');
    f.find(e => e.attributes.type === 'radio').events.change();
    const reason = f.find(e => e.tag === 'textarea'); reason.value = '<img> Fictional reason.'; reason.events.input();
    await f.submit(); assert.equal(f.guard.beforeLeave(), false);
    assert.equal(f.find(e => e.tag === 'fieldset').disabled, true);
    await f.click('Revise'); assert.equal(reason.value, '<img> Fictional reason.'); assert.equal(reason.focused, true);
    await f.submit(); await f.click('Approve intake'); assert.equal(f.errors.length, 0);
    assert.equal(f.button('Revise').disabled, true);
    await f.click('Retry original request'); assert.equal(completed, 1); assert.equal(f.guard.beforeLeave(), true);
    assert.equal(walk(f.root).some(e => e.tag === 'img'), false);
    assert.equal(f.calls.filter(c => c[0].endsWith('/entry/review/')).length, 2);
});
test('changed approved calendar uses reconfirmation without searching and pending withdrawal disables approval', async () => {
    const f = fixture(async (url, method, body) => {
        if (url.endsWith('/entry/review/')) { assert.equal(body.kind, 'reconfirm'); assert.equal(body.target_term, oldTerm); return { person, before: term(oldTerm, '26/FA'), after: term(oldTerm, '26/FA'), review_token: 'review' }; }
        return { ...current(), approved: term(oldTerm, '26/FA'), needs_review: true };
    });
    await f.flush(); await f.click('Review current intake');
    assert.equal(f.find(e => e.attributes.type === 'search'), undefined);
    f.find(e => e.tag === 'textarea').value = 'Fictional changed-calendar approval.';
    await f.submit(); assert.ok(f.button('Approve intake'));
    const pending = fixture(async () => ({ ...current(), withdrawal_pending: true })); await pending.flush();
    assert.equal(pending.button('Choose later intake'), undefined);
    assert.equal(pending.root.textContent.includes('Resolve the pending withdrawal request'), true);
});
test('detached late responses cannot mount a review into another application', async () => {
    let resolve;
    const f = fixture(async url => {
        if (url.includes('terms/?')) return { items: [term(newTerm, '27/FA')], next: null };
        if (url.endsWith('/entry/review/')) return new Promise(done => { resolve = done; });
        return current();
    });
    await f.flush(); await f.click('Choose later intake'); f.find(e => e.attributes.type === 'radio').events.change();
    f.find(e => e.tag === 'textarea').value = 'Fictional reason.';
    f.find(e => e.tag === 'form').events.submit({ preventDefault() {} });
    await new Promise(done => setImmediate(done)); assert.equal(f.guard.beforeLeave(), false);
    f.root.isConnected = false; resolve({ person, before: term(oldTerm, '26/FA'), after: term(newTerm, '27/FA'), review_token: 'private' });
    await f.flush(); assert.equal(f.button('Approve intake'), undefined); assert.equal(f.errors.length, 0);
});

test('submitted intake corrections use their own review, wording and preserved draft', async () => {
    let completed = false;
    const f = fixture(async (url, method, body) => {
        if (url.includes('terms/?')) return { items: [term(newTerm, '27/FA')], next: null };
        if (url.endsWith('/entry/review/')) {
            assert.equal(body.kind, 'correct'); assert.equal(body.reason, 'Fictional correction.');
            return { person, before: term(oldTerm, '26/FA'), after: term(newTerm, '27/FA'), review_token: 'correction-token' };
        }
        if (url.endsWith('/commit/')) { assert.equal(body.review_token, 'correction-token'); return { status: 'submitted' }; }
        return { ...current(), application_status: 'submitted' };
    }, { onComplete: () => { completed = true; } });
    await f.flush(); assert.equal(f.button('Choose later intake'), undefined);
    await f.click('Correct entry term');
    f.find(e => e.attributes.type === 'radio').events.change();
    const reason = f.find(e => e.tag === 'textarea'); reason.value = 'Fictional correction.';
    await f.submit(); await f.click('Revise'); assert.equal(reason.value, 'Fictional correction.');
    await f.submit(); assert.ok(f.root.textContent.includes('application stays awaiting a decision'));
    await f.click('Confirm entry-term correction'); assert.equal(completed, true);
    assert.equal(f.errors.length, 0);
});
test('pending answer corrections block intake changes and changed calendars use submitted recheck', async () => {
    const blocked = fixture(async () => ({ ...current(), application_status: 'submitted', answers_pending: true }));
    await blocked.flush(); assert.equal(blocked.button('Correct entry term'), undefined);
    assert.ok(blocked.root.textContent.includes('Resolve the answer correction request'));
    const f = fixture(async (url, method, body) => {
        if (url.endsWith('/entry/review/')) {
            assert.equal(body.kind, 'recheck'); assert.equal(body.target_term, oldTerm);
            return { person, before: term(oldTerm, '26/FA'), after: term(oldTerm, '26/FA'), review_token: 'recheck' };
        }
        return { ...current(), application_status: 'submitted', approved: term(oldTerm, '26/FA'), needs_review: true };
    });
    await f.flush(); await f.click('Review current intake');
    f.find(e => e.tag === 'textarea').value = 'Fictional calendar review.';
    await f.submit(); assert.ok(f.button('Confirm entry-term correction'));
    assert.equal(f.calls.some(c => c[0].includes('terms/?')), false);
});
test('permission loss clears private reasons, applicant details and confirmation and permits return', async () => {
    const f = fixture(async (url, method, body) => {
        if (url.includes('terms/?')) return { items: [term(newTerm, '27/FA')], next: null };
        if (url.endsWith('/entry/review/')) throw Object.assign(new Error('Fictional denial.'), { status: 403 });
        return { ...current(), application_status: 'submitted' };
    });
    await f.flush(); await f.click('Correct entry term');
    f.find(e => e.attributes.type === 'radio').events.change();
    f.find(e => e.tag === 'textarea').value = 'Private fictional reason.';
    await f.submit(); assert.equal(f.find(e => e.tag === 'textarea'), undefined);
    assert.equal(f.root.textContent.includes(person.family_name), false);
    assert.equal(f.button('Confirm entry-term correction'), undefined);
    assert.equal(f.guard.beforeLeave(), true);
    assert.ok(f.root.textContent.includes('Private details cleared'));
});

test('semantic translated labels and placeholders are inserted as text', async () => {
    const f = fixture(async () => ({ ...current(), application_status: 'submitted' }), {
        labels: { choose_term: '<img> Corriger', institutional_id: 'Identifiant : {id}', correction_help: 'Texte privé.' },
    });
    await f.flush(); assert.ok(f.button('<img> Corriger'));
    assert.ok(f.root.textContent.includes('Identifiant : F-123'));
    assert.ok(f.root.textContent.includes('Texte privé.'));
    assert.equal(walk(f.root).some(e => e.tag === 'img'), false);
});
