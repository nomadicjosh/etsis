'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const { node: element, walk } = require('./support/elements.cjs');

function load() {
    const window = {};
    vm.runInNewContext(fs.readFileSync('public/assets/js/owner-transcript-requests.js', 'utf8'), { window });
    return window;
}
const labels = {
    on_hold_title: 'This official transcript is on hold.',
    on_hold_office: 'Contact {office} to resolve a hold on your record.',
    on_hold_contact: 'Contact the registrar to resolve a hold on your record.',
    on_hold_balance: 'Pay the balance due on your student account, or contact the registrar.',
    on_hold_help: 'Your request is kept.',
};

test('owner hold guidance accepts only curated office and balance steps on open requests', () => {
    const window = load();
    const valid = window.validOwnerTranscriptHolds;
    assert.equal(valid(undefined, 'pending'), true);
    assert.equal(valid([], 'fulfilled'), true);
    assert.equal(valid([{ rule: 'hold', office: 'Fictional Library' }, { rule: 'balance', office: null }], 'ready'), true);
    assert.equal(valid([{ rule: 'hold', office: null }], 'pending'), true);
    for (const holds of [
        [{ rule: 'hold', office: 'Fictional Library', code: 'LIB' }],
        [{ rule: 'hold', office: 'Fictional Library', note: 'Fictional private note.' }],
        [{ rule: 'balance', office: null, due_minor: 12550 }],
        [{ rule: 'balance', office: 'Fictional Bursar' }],
        [{ rule: 'unknown', office: null }],
        [{ rule: 'hold', office: '' }],
        'on hold',
    ]) assert.equal(valid(holds, 'pending'), false, JSON.stringify(holds));
    assert.equal(valid([{ rule: 'hold', office: null }], 'cancelled'), false);
    assert.equal(valid([{ rule: 'hold', office: null }], 'fulfilled'), false);
});

test('an owner status with private hold detail is rejected', () => {
    const window = load();
    window.validTranscriptRequestTime = value => typeof value === 'string';
    const record = { request_id: '01K00000000000000000000001', status: 'pending', version: 0, delivery: 'pickup',
        requested_at: '2026-11-01T12:00:00+00:00' };
    assert.equal(window.validOwnerTranscriptStatus(record, record.request_id), true);
    assert.equal(window.validOwnerTranscriptStatus({ ...record, on_hold: [{ rule: 'balance', office: null }] },
        record.request_id), true);
    assert.equal(window.validOwnerTranscriptStatus({ ...record, on_hold: [{ rule: 'hold', office: null, code: 'LIB' }] },
        record.request_id), false);
});

test('the owner notice names what to do without codes, notes or amounts', () => {
    const window = load();
    assert.equal(window.ownerTranscriptHoldNotice(element, labels, []), null);
    const notice = window.ownerTranscriptHoldNotice(element, labels, [
        { rule: 'hold', office: 'Fictional Library' }, { rule: 'hold', office: 'Fictional Library' },
        { rule: 'hold', office: null }, { rule: 'balance', office: null },
    ]);
    assert.equal(notice.attributes.role, 'status');
    const items = walk(notice).filter(e => e.tag === 'li').map(e => e.textContent);
    assert.deepEqual(items, [
        'Contact Fictional Library to resolve a hold on your record.',
        'Contact the registrar to resolve a hold on your record.',
        'Pay the balance due on your student account, or contact the registrar.',
    ]);
});
