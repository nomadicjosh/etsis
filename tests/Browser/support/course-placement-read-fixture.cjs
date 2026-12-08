const { fixture: parent, id } = require('./student-degree-fixture.cjs');
async function fixture(page, options = {}) {
    const f = await parent(page, { assigned: true, ...options });
    const reads = [], state = { fault: null, gate: null, alter: null };
    await page.route('**' + f.base + 'academic-work/allocation/', async route => {
        const body = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        reads.push({ path: new URL(route.request().url()).pathname, body, csrf: route.request().headers()['x-csrf-token'] });
        const fault = state.fault; state.fault = null;
        const data = { ...f.allocationReview(), student_id: id(1), assignment_id: id(2), read_mode: 'course_group_placement' };
        if (state.alter) state.alter(data);
        const gate = state.gate; state.gate = null;
        if (gate) await gate;
        await route.fulfill(fault ? { status: fault, json: { error: 'Private upstream placement diagnostic.' } } : { json: data });
    });
    return { ...f, reads, state,
        open: () => page.getByRole('button', { name: 'Review course placement', exact: true }).click() };
}
module.exports = { fixture, id };
