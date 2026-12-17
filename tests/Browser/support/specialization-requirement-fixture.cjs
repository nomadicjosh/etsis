const { expect } = require('@playwright/test');
const {
    fixture: parent,
    id,
} = require('./student-specialization-recovery-fixture.cjs');
async function fixture(page, options = {}) {
    const p = await parent(page),
        subject = {
            student_id: id(1),
            person_id: id(2),
            assignment_id: id(3),
            specialization_id: id(100),
        },
        path = p.base + id(100) + '/requirements/';
    const choice = p.source().program.specializations.offered[0];
    let version = 1,
        sequence = 1000,
        current = options.assigned ? 1 : null,
        available = true,
        closed = false;
    let rows = Array.from({ length: 23 }, (_, n) => ({
        version_id: id(70 + n),
        version: n + 1,
        schema_version: 4,
        name: `Fictional <b>requirements</b> ${n + 1}`,
        program_version_id: id(10),
        specialization_id: id(100),
        academic_year_code: '2026-2027',
        assignable: true,
    }));
    const calls = [],
        errors = p.errors,
        faults = new Map(),
        damage = new Map(),
        gates = new Map(),
        plans = new Map(),
        saved = new Map(),
        cursors = new Map();
    const scope = () => ({
        ...p.source().scope,
        status: closed ? 'closed' : 'active',
    });
    const requirements = (n) => ({
        template_id: id(50),
        version_id: id(69 + n),
        version: n,
        schema_version: 4,
        program_id: id(4),
        academic_year_id: id(9),
        program_version_id: id(10),
        specialization_id: id(100),
        specialization: choice,
        program_publication: {
            version_id: id(10),
            academic_year_code: '2026-2027',
            catalog_revision: 1,
            definition: {
                code: 'BA.ART',
                title: 'Fictional Arts',
                classifications: {
                    department: null,
                    academic_level: null,
                    award: null,
                },
            },
        },
        context: {
            program_code: 'BA.ART',
            program_title: 'Fictional Arts',
            academic_year_code: '2026-2027',
        },
        definition: {
            name: `Fictional <b>requirements</b> ${n}`,
            min_credits_milli: 6000,
            min_resident_milli: 0,
            groups: [],
            policies: { group_reuse: 'one_group' },
        },
    });
    const binding = () =>
        current === null
            ? null
            : {
                  decision_id: id(900 + version),
                  previous_decision_id: id(899 + version),
                  selection_decision_id: id(600),
                  student_id: id(1),
                  assignment_id: id(3),
                  specialization_id: id(100),
                  program_id: id(4),
                  academic_year_id: id(9),
                  program_version_id: id(10),
                  cohort_binding_revision: 0,
                  template_id: id(50),
                  requirements_version_id: id(69 + current),
                  requirements_version: current,
                  requirements_name: requirements(current).definition.name,
              };
    const source = () => ({
        ...subject,
        version,
        revision: version.toString(16).padStart(64, '0'),
        scope: scope(),
        selection: binding(),
        requirements: current === null ? null : requirements(current),
        cohort_changed: false,
        can_manage: available && !closed,
    });
    const f = {
        path,
        calls,
        errors,
        source,
        requirements,
        binding,
        rows: (value) => {
            rows = value;
        },
        later: (n) => {
            current = n;
            version++;
        },
        remove: () => {
            current = null;
            version++;
            available = false;
        },
        close: () => {
            closed = true;
        },
        fault: (phase, code, commit = code >= 500) =>
            faults.set(phase, { code, commit }),
        damage: (phase, run) => damage.set(phase, run),
        gate: (phase) => {
            let release, arrive;
            const waiting = new Promise((r) => {
                    release = r;
                }),
                requested = new Promise((r) => {
                    arrive = r;
                });
            gates.set(phase, { waiting, arrive });
            return { release, requested };
        },
    };
    await page.route('**' + path + '**', async (route) => {
        const req = route.request(),
            url = new URL(req.url()).pathname,
            data = req.postData()
                ? JSON.parse(
                      new URLSearchParams(req.postData()).get(
                          '_workspace_json',
                      ),
                  )
                : null;
        calls.push({ path: url, data, csrf: req.headers()['x-csrf-token'] });
        let result, phase;
        if (url === path) {
            phase = 'source';
            result = source();
        } else if (url === path + 'choices/') {
            phase = 'choices';
            let head = rows.length,
                offset = 0;
            if (data.cursor) {
                const position = cursors.get(data.cursor);
                if (!position) return route.fulfill({ status: 422, json: {} });
                ({ head, offset } = position);
            }
            let next = null;
            if (offset + 10 < head) {
                next = `fictional-req-${head}-${offset + 10}`;
                cursors.set(next, { head, offset: offset + 10 });
            }
            result = {
                ...subject,
                scope: scope(),
                version,
                revision: source().revision,
                template_id: id(50),
                specialization: choice,
                current: binding(),
                cursor: data.cursor ?? null,
                items: rows.slice(offset, Math.min(head, offset + 10)),
                next_cursor: next,
            };
        } else if (url === path + 'review/') {
            phase = 'review';
            const chosen = rows.find(
                (row) => row.version_id === data.requirements_version_id,
            );
            result = {
                ...subject,
                version,
                revision: source().revision,
                operation_id: id(++sequence),
                before: binding(),
                requirements: requirements(chosen.version),
                reason: data.reason.trim(),
                review_token: `fictional-req-proof-${sequence}`,
            };
            plans.set(result.review_token, result);
        } else if (url === path + 'commit/') {
            phase = 'commit';
            const plan = plans.get(data.review_token),
                fault = faults.get(phase);
            if (saved.has(data.review_token))
                result = saved.get(data.review_token);
            else if (plan && plan.version === version && available && !closed) {
                result = {
                    ...subject,
                    operation_id: plan.operation_id,
                    first_version: version + 1,
                    last_version: version + 1,
                    event_ids: [id(++sequence)],
                };
                if (!fault || fault.commit) {
                    current = plan.requirements.version;
                    version++;
                    saved.set(data.review_token, result);
                }
            } else return route.fulfill({ status: 409, json: {} });
        } else if (url === path + 'progress/') {
            phase = 'progress';
            result = {
                student_id: id(1),
                assignment_id: id(3),
                specialization_id: id(100),
                status: 'needs_selection',
                mode: 'assigned_specialization',
            };
        } else return route.fallback();
        const fault = faults.get(phase),
            corrupt = damage.get(phase),
            gate = gates.get(phase);
        faults.delete(phase);
        damage.delete(phase);
        gates.delete(phase);
        result = structuredClone(result);
        if (gate) {
            gate.arrive();
            await gate.waiting;
        }
        if (fault)
            return route.fulfill({
                status: fault.code,
                json: {
                    error: 'Fictional private upstream requirements body. <img src=x>',
                },
            });
        if (corrupt) result = corrupt(result);
        await route.fulfill({
            json: result,
            headers: { 'Cache-Control': 'private, no-store' },
        });
    });
    if (options.sourceStatus) f.fault('source', options.sourceStatus);
    await page
        .getByRole('button', { name: 'Requirements for CHOICE.1', exact: true })
        .click();
    if (!options.sourceStatus)
        await expect(
            page.getByRole('button', {
                name: 'Refresh requirements source',
                exact: true,
            }),
        ).toBeVisible();
    return f;
}
module.exports = { fixture, id };
