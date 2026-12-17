const { expect } = require('@playwright/test');
const { chooseAction } = require('./workspace-actions.cjs');
const id = (n) => String(n).padStart(26, '0');
const stamp = '2026-08-10T17:00:00Z';
async function fixture(page, options = {}) {
    let counter = 1000,
        ids = [id(100)],
        canManage = true,
        status = 'active',
        programVersion = id(10),
        changed = false;
    let offered = Array.from({ length: 43 }, (_, n) => ({
        id: id(100 + n),
        code: `CHOICE.${n + 1}`,
        title: n === 0 ? 'Original <b>Art</b>' : `Fictional choice ${n + 1}`,
        description: n === 0 ? null : 'Fictional <script>description</script>',
        revision: 1,
        kind: 'specialization',
    }));
    const subject = {
            student_id: id(1),
            person_id: id(2),
            assignment_id: id(3),
        },
        base = `/sis/students/${id(1)}/programs/${id(3)}/specializations/`;
    const calls = [],
        errors = [],
        plans = new Map(),
        receipts = new Map(),
        faults = new Map(),
        damage = new Map(),
        gates = new Map(),
        cursors = new Map();
    const summary = (keys) => ({
        program_version_id: programVersion,
        program_code: 'BA.ART',
        program_title: 'Fictional Arts',
        academic_year_code: '2026-2027',
        catalog_revision: 1,
        limits: { minimum: 0, maximum: 2 },
        kind_limits: [],
        component_exclusions: [],
        specializations: offered.filter((row) => keys.includes(row.id)),
    });
    let selection = summary(ids),
        events = [
            {
                kind: 'choices',
                selection,
                version: 1,
                effective_at: stamp,
                recorded_at: stamp,
            },
        ];
    const source = () => ({
        ...subject,
        version: events.length,
        revision: events.length.toString(16).padStart(64, '0'),
        scope: {
            student_id: id(1),
            assignment_id: id(3),
            program_id: id(4),
            entry_term_id: id(5),
            status,
            status_position: 1,
            academic_year_id: id(9),
            program_version_id: programVersion,
            cohort_binding_revision: changed ? 1 : 0,
        },
        program: {
            program_id: id(4),
            academic_year_id: id(9),
            academic_year_code: '2026-2027',
            catalog_revision: 1,
            definition: { code: 'BA.ART', title: 'Fictional Arts' },
            specializations: {
                effective: { minimum: 0, maximum: 2 },
                kind_limits: [],
                component_exclusions: [],
                offered,
            },
        },
        selection,
        cohort_changed: changed,
        can_check_receipts: canManage,
        can_manage: canManage && status === 'active',
    });
    const later = (keys) => {
        ids = keys;
        selection = summary(keys);
        events.push({
            kind: 'choices',
            selection,
            version: events.length + 1,
            effective_at: stamp,
            recorded_at: stamp,
        });
    };
    const f = {
        calls,
        errors,
        base,
        source,
        later,
        summary,
        events: () => events,
        close: () => {
            status = 'closed';
        },
        readOnly: () => {
            canManage = false;
        },
        changed: (keys) => {
            programVersion = id(11);
            changed = true;
            offered = offered.filter((row) => keys.includes(row.id));
        },
        seed: (rows) => {
            events = rows;
        },
        fault: (phase, code, commit = code >= 500) =>
            faults.set(phase, { code, commit }),
        damage: (phase, fn) => damage.set(phase, fn),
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
    page.on('pageerror', (error) => errors.push(error.message));
    await page.route('**/sis/**', async (route) => {
        const req = route.request(),
            path = new URL(req.url()).pathname,
            data = req.postData()
                ? JSON.parse(
                      new URLSearchParams(req.postData()).get(
                          '_workspace_json',
                      ),
                  )
                : null;
        calls.push({ path, data, csrf: req.headers()['x-csrf-token'] });
        let result = { items: [], next_after: null },
            phase = null;
        if (path === '/sis/ui/metrics/')
            result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/students/')
            result = {
                items: [
                    {
                        id: id(1),
                        person_id: id(2),
                        given_name: 'Fictional Selection',
                        family_name: 'Student',
                        institutional_id: 'S-FICTIONAL',
                        active: true,
                    },
                ],
                next_after: null,
            };
        else if (path.endsWith('/record/'))
            result = {
                id: id(1),
                person_id: id(2),
                given_name: 'Fictional Selection',
                family_name: 'Student',
                institutional_id: 'S-FICTIONAL',
                active: true,
                primary_program: {
                    id: id(4),
                    code: 'BA.ART',
                    title: 'Fictional Arts',
                },
                entry_term: { id: id(5), code: '26/FA' },
                revision: 'a'.repeat(64),
            };
        else if (path === `/sis/students/${id(1)}/programs/`)
            result = {
                items: [
                    {
                        id: id(3),
                        program_id: id(4),
                        entry_term_id: id(5),
                        program_code: 'BA.ART',
                        program_title: 'Fictional Arts',
                        term_code: '26/FA',
                        status: 'active',
                        is_primary: true,
                    },
                ],
                next_after: null,
            };
        else if (path === base) {
            phase = 'source';
            result = source();
        } else if (path === base + 'review/') {
            phase = 'review';
            result = {
                ...subject,
                version: events.length,
                revision: source().revision,
                before: selection,
                after: summary(data.specialization_ids),
                reason: data.reason.trim(),
                operation_id: id(++counter),
                review_token: `fictional-specialization-${counter}`,
            };
            plans.set(result.review_token, {
                ...result,
                ids: structuredClone(data.specialization_ids),
            });
        } else if (path === base + 'commit/') {
            phase = 'commit';
            const plan = plans.get(data.review_token),
                fault = faults.get(phase);
            if (receipts.has(data.review_token))
                result = receipts.get(data.review_token);
            else if (
                plan &&
                plan.version === events.length &&
                status === 'active'
            ) {
                result = {
                    ...subject,
                    operation_id: plan.operation_id,
                    first_version: plan.version + 1,
                    last_version: plan.version + 1,
                    event_ids: [id(++counter)],
                };
                if (!fault || fault.commit) {
                    later(plan.ids);
                    receipts.set(data.review_token, result);
                }
            } else return route.fulfill({ status: 409, json: {} });
        } else if (path === base + 'history/') {
            phase = 'history';
            let head = events.length,
                offset = 0;
            if (data.cursor) {
                const position = cursors.get(data.cursor);
                if (!position) return route.fulfill({ status: 422, json: {} });
                ({ head, offset } = position);
            }
            let next = null;
            if (offset + 10 < head) {
                next = `fictional-selection-${head}-${offset + 10}`;
                cursors.set(next, { head, offset: offset + 10 });
            }
            result = {
                ...subject,
                version: events.length,
                through_version: head,
                cursor: data.cursor ?? null,
                items: events.slice(offset, Math.min(head, offset + 10)),
                next_cursor: next,
            };
        }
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
                    error: 'Fictional private upstream selection message. <img src=x>',
                },
            });
        if (corrupt) result = corrupt(result);
        await route.fulfill({
            json: result,
            headers: { 'Cache-Control': 'private, no-store' },
        });
    });
    await page.goto('/admin/specialization-fixture/');
    await page
        .locator('.workspace-nav-link[data-workspace="students"]')
        .click();
    await page.locator('#directory-search').fill('Fictional');
    await page.locator('#directory-search').press('Enter');
    await page
        .getByRole('button', {
            name: 'Fictional Selection Student',
            exact: true,
        })
        .click();
    if (options.sourceStatus) f.fault('source', options.sourceStatus);
    await chooseAction(
        page.getByRole('article').filter({ hasText: 'BA.ART' }),
        'Specializations',
    );
    if (!options.sourceStatus)
        await expect(
            page.getByLabel('Reason for this selection change', {
                exact: true,
            }),
        ).toBeVisible();
    return f;
}
module.exports = { fixture, id, stamp };
