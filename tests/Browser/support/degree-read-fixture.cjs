const { expect } = require('@playwright/test');
const { fixture: parent, id } = require('./student-degree-fixture.cjs');
async function fixture(page, options = {}) {
    const p = await parent(page, {
        assigned: !options.empty,
        readOnly: options.readOnly,
    });
    await expect(
        page.getByRole('button', {
            name: 'Refresh selected requirements',
            exact: true,
        }),
    ).toBeVisible();
    const calls = [],
        faults = new Map(),
        damages = new Map(),
        gates = new Map();
    const subject = {
        student_id: id(1),
        assignment_id: id(2),
        person_id: id(30),
    };
    const scope = {
        student_id: id(1),
        program_id: id(3),
        entry_term_id: id(9),
        status: 'active',
        academic_year_id: id(10),
        cohort_catalog_id: id(20),
        cohort_binding_revision: 1,
    };
    let version = options.empty ? 0 : options.pages ? 510 : 23;
    const publication = (ordinal) => ({
        ...structuredClone(p.requirements),
        version_id: id(100 + ordinal),
        version: ordinal,
        definition: {
            ...structuredClone(p.requirements.definition),
            name: `Retained degree ${ordinal}`,
        },
    });
    const row = (n) => ({
        student_id: id(1),
        program_id: id(3),
        decision_id: id(500 + n),
        template_id: p.template,
        requirements_version_id: id(100 + (n % 2 ? 1 : 2)),
        academic_year_id: id(10),
        cohort_catalog_id: id(20),
        cohort_binding_revision: 1,
        pursuit_started_on: n % 2 ? '2026-08-01' : '2026-07-01',
    });
    const source = () => ({
        ...subject,
        version,
        scope: structuredClone(scope),
        selection: version ? row(version) : null,
        requirements: version ? publication(version % 2 ? 1 : 2) : null,
        anticipated_completion_on: version ? '2030-08-01' : null,
        cohort_changed: Boolean(options.changed),
    });
    await page.route('**' + p.base + '**', async (route) => {
        const path = new URL(route.request().url()).pathname;
        if (![p.base, p.base + 'history/'].includes(path))
            return route.fallback();
        const phase = path === p.base ? 'source' : 'history',
            data =
                phase === 'history'
                    ? JSON.parse(
                          new URLSearchParams(route.request().postData()).get(
                              '_workspace_json',
                          ),
                      )
                    : {};
        calls.push({
            phase,
            data,
            csrf: route.request().headers()['x-csrf-token'],
        });
        const fault = faults.get(phase);
        faults.delete(phase);
        if (fault)
            return route.fulfill({
                status: fault,
                json: {
                    error: 'Fictional private upstream details must never be displayed.',
                },
            });
        let result;
        if (phase === 'source') result = source();
        else {
            let offset = 0,
                cutoff = version;
            if (data.cursor)
                [cutoff, offset] = data.cursor.split(':').slice(1).map(Number);
            result = {
                ...subject,
                version,
                scope: structuredClone(scope),
                items: Array.from(
                    { length: Math.min(10, cutoff - offset) },
                    (_, index) => {
                        const n = offset + index + 1;
                        return {
                            ...row(n),
                            version: n,
                            effective_at: '2026-08-10T17:00:00Z',
                            recorded_at: '2026-08-10T17:00:00Z',
                        };
                    },
                ),
                next_cursor:
                    offset + 10 < cutoff
                        ? `history:${cutoff}:${offset + 10}`
                        : null,
            };
        }
        const damage = damages.get(phase);
        damages.delete(phase);
        if (damage) damage(result);
        const gate = gates.get(phase);
        gates.delete(phase);
        if (gate) {
            gate.arrive();
            await gate.wait;
        }
        await route.fulfill({ json: result });
    });
    await page
        .getByRole('button', { name: 'Back to student', exact: true })
        .click();
    if (options.sourceStatus) faults.set('source', options.sourceStatus);
    await page
        .getByRole('button', { name: 'Degree requirements', exact: true })
        .click();
    return {
        ...p,
        calls,
        source,
        fault(phase, status = 503) {
            faults.set(phase, status);
        },
        damage(phase, run) {
            damages.set(phase, run);
        },
        later() {
            version++;
        },
        closePursuit() {
            scope.status = 'closed';
        },
        gate(phase) {
            let release, arrive;
            const wait = new Promise((resolve) => (release = resolve)),
                requested = new Promise((resolve) => (arrive = resolve));
            gates.set(phase, { wait, arrive });
            return { requested, release };
        },
    };
}
module.exports = { fixture, id };
