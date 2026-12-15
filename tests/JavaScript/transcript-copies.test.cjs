'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const { node, walk } = require('./support/elements.cjs');

function deferred() {
    let resolve, reject;
    const promise = new Promise((accept, refuse) => { resolve = accept; reject = refuse; });
    return { promise, resolve, reject };
}

function page(assignments = null) {
    return { assignment_ids: Array.isArray(assignments) ? [...assignments].sort() : assignments ? [assignments] : [],
        default: 'classic-letter',
        items: [{ code: 'classic-letter', label: 'Classic' }],
        calculation_profiles: [{ id: 'profile', code: 'FICT', label: 'Fictional rules' }],
        pursuits: [{ id: 'prior', code: 'OLD', title: 'Fictional earlier program', entry_term_code: '2026', status: 'closed' },
            { id: 'next', code: 'NEXT', title: 'Fictional later program', entry_term_code: '2027', status: 'active' }] };
}

function fixture(request) {
    const window = { privateWorkflowActive: element => element.isConnected };
    vm.runInNewContext(fs.readFileSync('public/assets/js/transcript-copies.js', 'utf8'), { window });
    const create = window.createTranscriptCopies({ node: (...args) => Object.assign(node(...args), { closest: () => null }), request, labels: {
        print: 'Print or download', loading: 'Loading', load_error: 'Unavailable', copy_retry: 'Reload choices', record_denied: 'Unavailable', posted_calculation: 'Posted',
        view_copy: 'Printable copy', download_pdf: 'PDF', choose_copy: 'Layout', copy_hint: 'Private copy',
        choose_calculation: 'Calculation', calculation_hint: 'Included work',
        pursuit: { all: 'All work', scope: 'Pursuit', help: 'Original ownership', current_choices: 'Current labels',
            active: 'Active', closed_status: 'Closed', group: 'Selected pursuits', choose: 'Choose',
            additional: 'Additional pursuit', add: 'Add pursuit', remove: 'Remove pursuit' },
    } });
    const host = create('student');
    return { host, button: walk(host).find(item => item.tag === 'button'),
        links: () => walk(host).filter(item => item.tag === 'a'),
        scope: () => walk(host).find(item => item.id === 'unofficial-pursuit-student') };
}

test('scope loading clears old links, resets calculations and ignores queued events from retired controls', async () => {
    const prior = deferred(), next = deferred();
    const calls = [];
    const f = fixture(path => {
        calls.push(path);
        return path.includes('assignment_ids[]=prior') ? prior.promise
        : path.includes('assignment_ids[]=next') ? next.promise : Promise.resolve(page());
    });
    await f.button.events.click();
    assert.equal(f.links().length, 2);
    const choice = f.scope();
    choice.value = 'prior';
    const first = choice.events.change();
    assert.equal(f.links().length, 0);
    // A queued event on the former control must not let its slower reply replace the later choice.
    choice.value = 'next';
    await choice.events.change();
    assert.equal(calls.length, 2);
    assert.equal(f.links().length, 0);
    prior.resolve(page('prior'));
    await first;
    assert.equal(f.scope().value, 'prior');
    f.scope().value = 'next';
    const second = f.scope().events.change();
    assert.equal(f.links().length, 0);
    next.resolve(page('next'));
    await second;
    assert.match(f.links()[0].getAttribute('href'), /assignment_ids\[\]=next/);
    assert.doesNotMatch(f.links()[0].getAttribute('href'), /calculation_profile_id/);
    assert.equal(f.scope().value, 'next');
    assert.match(f.links()[0].getAttribute('href'), /assignment_ids\[\]=next/);
});

test('failed or mismatched scope replies leave no private links or pursuit details', async () => {
    for (const [reply, denied] of [[() => Promise.reject(new Error('Unavailable')), false], [() => Promise.resolve(page('next')), true]]) {
        const f = fixture(path => path.includes('assignment_ids[]=prior') ? reply() : Promise.resolve(page()));
        await f.button.events.click();
        f.scope().value = 'prior';
        await f.scope().events.change();
        assert.equal(f.links().length, 0);
        assert.equal(f.scope(), undefined);
        assert.doesNotMatch(f.host.textContent, /Fictional earlier program/);
        assert.match(f.host.textContent, /Unavailable/);
        assert.equal(walk(f.host).filter(item => item.tag === 'button').length, denied ? 0 : 1);
    }
});

test('closing a private chooser discards a delayed response', async () => {
    const waiting = deferred();
    const f = fixture(() => waiting.promise);
    const opening = f.button.events.click();
    f.host.isConnected = false;
    waiting.resolve(page());
    await opening;
    assert.equal(f.links().length, 0);
    assert.equal(f.scope(), undefined);
    assert.doesNotMatch(f.host.textContent, /Fictional earlier program/);
});

test('adding and removing members retains an explicit set and never implicitly selects all work', async () => {
    const f = fixture(path => Promise.resolve(page(new URL(path, 'https://fixture.invalid').searchParams
        .getAll('assignment_ids[]'))));
    await f.button.events.click();
    f.scope().value = 'prior';
    await f.scope().events.change();
    const additional = walk(f.host).find(item => item.id === 'unofficial-additional-pursuit-student');
    const add = walk(f.host).find(item => item.tag === 'button' && item.textContent === 'Add pursuit');
    assert.equal(add.disabled, true);
    additional.value = 'next';
    additional.events.change();
    assert.equal(add.disabled, false);
    await add.events.click();
    assert.equal(f.scope().value, '__selected__');
    assert.match(f.links()[0].getAttribute('href'), /assignment_ids\[\]=next&assignment_ids\[\]=prior/);
    const remove = walk(f.host).find(item => item.tag === 'button'
        && item.getAttribute('aria-label')?.startsWith('Remove pursuit: OLD'));
    await remove.events.click();
    assert.equal(f.scope().value, 'next');
    const last = walk(f.host).find(item => item.tag === 'button' && item.textContent === 'Remove pursuit');
    assert.equal(last.disabled, true);
    assert.match(f.links()[0].getAttribute('href'), /assignment_ids\[\]=next/);
    assert.doesNotMatch(f.links()[0].getAttribute('href'), /assignment_ids\[\]=prior/);
});
