const { expect } = require('@playwright/test');
const { fixture: parent, id } = require('./student-degree-fixture.cjs');
async function fixture(page, options = {}) {
    const p = await parent(page, {
        assigned: true,
        readOnly: Boolean(options.readOnly),
    });
    await expect(
        page.getByRole('button', {
            name: 'Refresh selected requirements',
            exact: true,
        }),
    ).toBeVisible();
    const templates = await page.evaluate(async (base) => {
        const result = {};
        for (const [phase, suffix] of [
            ['work', ''],
            ['matches', 'matches/'],
            ['verify', 'verify/'],
            ['calc', 'calculations/'],
        ]) {
            const response = await fetch(base + 'academic-work/' + suffix, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-CSRF-Token': 'fictional-test-token',
                    Accept: 'application/json',
                },
                body: new URLSearchParams({ _workspace_json: '{}' }),
            });
            result[phase] = await response.json();
        }
        return result;
    }, p.base);
    const calls = [],
        faults = new Map(),
        damages = new Map(),
        gates = new Map();
    let size = options.pages ? 1020 : 43,
        revision = 1;
    const record = (n, matching) => ({
        ...structuredClone(templates[matching ? 'matches' : 'work'].items[0]),
        id: id(1000 + n),
        course_code: `WORK.${n}`,
        course_title: `Fictional work ${n} <b>literal</b>`,
    });
    await page.route('**' + p.base + 'academic-work/**', async (route) => {
        const suffix = new URL(route.request().url()).pathname.slice(
                (p.base + 'academic-work/').length,
            ),
            phase = {
                '': 'work',
                'matches/': 'matches',
                'verify/': 'verify',
                'calculations/': 'calc',
            }[suffix];
        if (!phase) return route.fallback();
        const data = JSON.parse(
            new URLSearchParams(route.request().postData()).get(
                '_workspace_json',
            ),
        );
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
                json: { error: 'Fictional private upstream academic details.' },
            });
        let value = structuredClone(templates[phase]);
        if (phase === 'work' || phase === 'matches') {
            const offset = data.after ? Number(data.after) - 1000 : 0;
            value.items = Array.from(
                { length: Math.min(20, size - offset) },
                (_, index) => record(offset + index + 1, phase === 'matches'),
            );
            value.next_after = offset + 20 < size ? id(offset + 1020) : null;
            if (phase === 'matches')
                value.matches_context.name = `Retained match version ${revision}`;
        }
        if (phase === 'verify') value.current_record_count = size;
        if (phase === 'calc')
            value.context.name = `Retained calculation ${revision}`;
        const damage = damages.get(phase);
        damages.delete(phase);
        if (damage) damage(value);
        const gate = gates.get(phase);
        gates.delete(phase);
        if (gate) {
            gate.arrive();
            await gate.wait;
        }
        await route.fulfill({ json: value });
    });
    if (options.initialFailure) faults.set('work', options.initialFailure);
    await page
        .getByRole('button', { name: 'Academic work', exact: true })
        .click();
    return {
        ...p,
        calls,
        templates,
        fault(phase, code = 503) {
            faults.set(phase, code);
        },
        damage(phase, run) {
            damages.set(phase, run);
        },
        later() {
            revision++;
            size++;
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
