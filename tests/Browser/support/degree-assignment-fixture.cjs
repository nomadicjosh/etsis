const { expect } = require('@playwright/test');
const { fixture: parent, id } = require('./student-degree-fixture.cjs');
async function fixture(page, options = {}) {
    const f = await parent(page, { ...options, requirementSchema: 4 });
    await expect(page.locator('dialog.degree-audit-studio')).toContainText(
        options.assigned
            ? 'MATH.101'
            : 'No published requirements have been assigned',
    );
    const calls = [],
        plans = new Map(),
        receipts = new Map(),
        faults = new Map(),
        damages = new Map(),
        gates = new Map();
    const scope = {
        student_id: id(1),
        program_id: id(3),
        entry_term_id: id(9),
        status: 'active',
        academic_year_id: id(10),
        cohort_catalog_id: id(20),
        cohort_binding_revision: 1,
    };
    const subject = {
        student_id: id(1),
        assignment_id: id(2),
        person_id: id(30),
    };
    let version = options.assigned ? 1 : 0,
        selected = options.assigned
            ? { ordinal: 1, started: '2026-08-01', decision: id(12) }
            : null,
        counter = 900;
    const publication = (n) => ({
        ...structuredClone(f.requirements),
        version_id: id(100 + n),
        version: n,
        definition: {
            ...structuredClone(f.requirements.definition),
            name: `Fictional degree requirements ${n}`,
        },
    });
    const binding = (n = selected) =>
        n && {
            student_id: id(1),
            program_id: id(3),
            decision_id: n.decision,
            template_id: f.template,
            requirements_version_id: id(100 + n.ordinal),
            academic_year_id: id(10),
            cohort_catalog_id: id(20),
            cohort_binding_revision: 1,
            pursuit_started_on: n.started,
        };
    const source = () => ({
        ...subject,
        version,
        scope: structuredClone(scope),
        selection: binding(),
        requirements: selected ? publication(selected.ordinal) : null,
        anticipated_completion_on: selected ? '2030-08-01' : null,
        cohort_changed: false,
    });
    const rows = Array.from({ length: options.pages ? 510 : 23 }, (_, n) => ({
        version_id: id(101 + n),
        version: n + 1,
        schema_version: 4,
        program_version_id: id(20),
        assignable: true,
        name: `Fictional degree requirements ${n + 1}`,
        academic_year_code: '2026-2027',
    }));
    await page.route('**' + f.base + '**', async (route) => {
        const path = new URL(route.request().url()).pathname;
        const phase =
            path === f.base
                ? 'source'
                : path.slice(f.base.length).split('/')[0];
        if (!['source', 'choices', 'review', 'assign'].includes(phase))
            return route.fallback();
        const data =
            route.request().method() === 'POST'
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
        if (fault && !fault.accepted) {
            if (fault.status === 'lost') return route.abort('failed');
            return route.fulfill({
                status: fault.status,
                json: {
                    error: 'Fictional private upstream message must never be displayed.',
                },
            });
        }
        let result;
        if (phase === 'source') result = source();
        if (phase === 'choices') {
            const offset = data.cursor ? Number(data.cursor.split(':')[1]) : 0;
            result = {
                template_id: f.template,
                items: rows.slice(offset, offset + 10),
                next_cursor:
                    offset + 10 < rows.length
                        ? `publication:${offset + 10}`
                        : null,
            };
        }
        if (phase === 'review') {
            const ordinal = Number(data.requirements_version_id) - 100,
                op = id(++counter),
                token = 'fictional-proof-' + op;
            result = {
                ...subject,
                operation_id: op,
                version,
                scope: structuredClone(scope),
                before: binding(),
                selection: binding({
                    ordinal,
                    started: data.pursuit_started_on,
                    decision: op,
                }),
                requirements: publication(ordinal),
                anticipated_completion_on: '2030-08-01',
                reason: data.reason.trim(),
                review_token: token,
            };
            plans.set(token, {
                ordinal,
                started: data.pursuit_started_on,
                decision: op,
                expected: version,
            });
        }
        if (phase === 'assign') {
            const plan = plans.get(data.review_token);
            if (receipts.has(data.review_token))
                result = receipts.get(data.review_token);
            else if (!plan || plan.expected !== version)
                return route.fulfill({
                    status: 409,
                    json: { error: 'Fictional stale proof.' },
                });
            else {
                version++;
                selected = plan;
                result = {
                    ...subject,
                    operation_id: plan.decision,
                    first_version: version,
                    last_version: version,
                    event_ids: [id(++counter)],
                };
                receipts.set(data.review_token, result);
            }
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
        if (fault) return route.abort('failed');
        await route.fulfill({ json: result });
    });
    // Reopen from the current real workspace entry so the assignment editor receives this source.
    await page
        .getByRole('button', { name: 'Back to student', exact: true })
        .click();
    await page
        .getByRole('button', { name: 'Degree requirements', exact: true })
        .click();
    await page
        .getByRole('button', {
            name: 'Assign published requirements',
            exact: true,
        })
        .click();
    await expect(
        page.getByRole('radio', { name: /Version 1 · Fictional degree/ }),
    ).toBeVisible();
    return {
        ...f,
        calls,
        rows,
        source,
        fault(phase, status = 503, accepted = false) {
            faults.set(phase, { status, accepted });
        },
        damage(phase, run) {
            damages.set(phase, run);
        },
        later(ordinal = 2) {
            version++;
            selected = {
                ordinal,
                started: '2026-02-01',
                decision: id(++counter),
            };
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
