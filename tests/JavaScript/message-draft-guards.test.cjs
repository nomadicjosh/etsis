const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const { Element, node: baseNode, walk } = require('./support/elements.cjs');
const node = (...args) => { const element = baseNode(...args); element.classList = { add() {} }; return element; };

async function fixture(module, record) {
    const personId = '01J00000000000000000000001';
    const window = { addEventListener() {}, removeEventListener() {} }, tasks = [];
    const document = { getElementById: id => ({ textContent: JSON.stringify(id === 'admission-casework-labels' ? require('./support/casework-labels.cjs') : {}) }), addEventListener() {}, removeEventListener() {}, body: {} };
    class MutationObserver { observe() {} disconnect() {} }
    const context = { window, document, MutationObserver, structuredClone };
    vm.runInNewContext(fs.readFileSync('public/assets/js/private-workflow-actions.js', 'utf8'), context, { timeout: 500 });
    window.privateWorkflowActive = element => element.isConnected;
    vm.runInNewContext(fs.readFileSync('public/assets/js/private-profile-actions.js', 'utf8'), context, { timeout: 500 });
    vm.runInNewContext(fs.readFileSync(`public/assets/js/${module}.js`, 'utf8'), context, { timeout: 500 });
    const root = new Element('root');
    const api = { node, labels: require('./support/workflows.cjs').messages('education-recovery-labels'),
        request: async () => module === 'person-education' ? { person_id: personId, ...record } : record, notify() {}, task: callback => {
        const pending = Promise.resolve().then(callback); tasks.push(pending); return pending;
    } };
    const controller = module === 'admission-casework' ? window.createAdmissionCasework(api) : window.createPersonEducation(api);
    const guard = controller.mount(root, 'fictional', { canReview: true, personId });
    const toggle = root.children[0];
    if (toggle.attributes.onclick) await toggle.attributes.onclick({ currentTarget: toggle }); else toggle.events.click();
    await Promise.all(tasks);
    return { guard, root, control(name) { return walk(root).find(element => element.name === name); } };
}

test('applicant messaging cannot discard edited casework or assignment choices', async () => {
    const f = await fixture('admission-casework', { assignee_name: 'Unassigned', program_id: 'program', new_preset_id: 'preset',
        case: { application_id: 'fictional', version: 0, office: '', work_status: 'open', follow_up_on: '', private_notes: '', next_step: '', items: [] } });
    assert.equal(f.guard.beforeLeave(), true);
    f.control('private_notes').value = 'Fictional unsaved staff note.';
    assert.equal(f.guard.beforeLeave(), false);
    assert.match(f.root.textContent, /Save casework before starting another task/);
    assert.equal(f.control('private_notes').value, 'Fictional unsaved staff note.');
    f.control('private_notes').value = '';
    assert.equal(f.guard.beforeLeave(), true);
    f.control('claim').value = 'me';
    assert.equal(f.guard.beforeLeave(), false);
});

test('applicant messaging cannot discard an unsaved educational-background reason', async () => {
    const f = await fixture('person-education', { version: 0, entries: [] });
    assert.equal(f.guard.beforeLeave(), true);
    f.control('reason').value = 'Fictional unfinished update.';
    assert.equal(f.guard.beforeLeave(), false);
    assert.match(f.root.textContent, /Your draft is still here/);
    assert.equal(f.control('reason').value, 'Fictional unfinished update.');
    assert.equal(f.control('reason').focused, true);
    f.control('reason').value = '';
    assert.equal(f.guard.beforeLeave(), true);
});


test('unfinished institution details and staff review feedback both remain available before messaging', async () => {
    const f = await fixture('person-education', { version: 1, entries: [{ key: 'school_a',
        institution: 'Fictional College', review_status: 'unreviewed', feedback: '' }] });
    assert.equal(f.guard.beforeLeave(), true);
    f.control('entries.0.institution').value = 'Fictional corrected college';
    assert.equal(f.guard.beforeLeave(), false);
    f.control('entries.0.institution').value = 'Fictional College';
    assert.equal(f.guard.beforeLeave(), true);
    const review = walk(f.root).find(element => element.tag === 'textarea' && !element.name);
    review.value = 'Fictional unfinished review feedback.';
    assert.equal(f.guard.beforeLeave(), false);
    assert.equal(review.value, 'Fictional unfinished review feedback.');
    assert.equal(review.focused, true);
    const disclosures = walk(f.root).filter(element => element.tag === 'details');
    const editing = disclosures.filter(element => walk(element).includes(review));
    assert.equal(editing.length, 2);
    assert.ok(editing.every(element => element.open));
    assert.ok(disclosures.filter(element => !editing.includes(element)).every(element => !element.open));
});
