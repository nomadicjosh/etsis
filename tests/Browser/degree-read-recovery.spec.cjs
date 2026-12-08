const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id } = require('./support/degree-read-fixture.cjs');
const b = (page, name) => page.getByRole('button', { name, exact: true });
const studio = (page) => page.locator('dialog.degree-audit-studio');
const decision = (page, n) =>
    page.getByRole('heading', { name: `Decision ${n}`, exact: true });
async function source(page) {
    await expect(b(page, 'Refresh selected requirements')).toBeVisible();
}
async function history(page) {
    await b(page, 'Assignment history').click();
    await expect(decision(page, 1)).toBeVisible();
}
async function denied(page) {
    await expect(studio(page)).toContainText(
        'Private workflow details have been cleared',
    );
    await expect(studio(page)).not.toContainText('MATH.101');
    await expect(studio(page)).not.toContainText('FICTIONAL-1');
    await expect(studio(page).getByRole('article')).toHaveCount(0);
}
test('initial source retries locally with a working student return and no upstream details', async ({
    page,
}) => {
    const f = await fixture(page, { sourceStatus: 503 });
    await expect(studio(page)).toContainText(
        'Selected requirements could not be verified',
    );
    await expect(studio(page)).not.toContainText('Fictional private upstream');
    await b(page, 'Retry selected requirements').click();
    await source(page);
    expect(f.calls.filter((row) => row.phase === 'source')).toHaveLength(2);
    await b(page, 'Back to student').click();
    await expect(page.locator('#record-drawer')).toContainText('Alex Example');
    expect(f.errors).toEqual([]);
});
test('refresh hides the earlier publication while retry reads a later genuine selection', async ({
    page,
}) => {
    const f = await fixture(page);
    await source(page);
    f.fault('source');
    await b(page, 'Refresh selected requirements').click();
    await expect(b(page, 'Retry selected requirements')).toBeEnabled();
    await expect(studio(page)).not.toContainText('MATH.101');
    f.later();
    await b(page, 'Retry selected requirements').click();
    await source(page);
    await expect(studio(page)).toContainText('Version 2');
    await expect(studio(page)).toContainText('Pursuit began 2026-07-01');
});
test('an empty verified selection remains explicit and does not infer a publication', async ({
    page,
}) => {
    const f = await fixture(page, { empty: true });
    await source(page);
    await expect(studio(page)).toContainText(
        'No published requirements have been assigned',
    );
    await b(page, 'Assignment history').click();
    await expect(studio(page)).toContainText(
        'No requirement assignment decisions on this page',
    );
    expect(
        f.calls.every((row) => ['source', 'history'].includes(row.phase)),
    ).toBe(true);
});
test('closed pursuits and reduced assignment duty preserve read-only source and history', async ({
    page,
}) => {
    const f = await fixture(page, { readOnly: true, changed: true });
    await source(page);
    f.closePursuit();
    await b(page, 'Refresh selected requirements').click();
    await source(page);
    await expect(b(page, 'Assign published requirements')).toHaveCount(0);
    await expect(studio(page)).toContainText('matriculation cohort changed');
    await history(page);
    expect(f.errors).toEqual([]);
});
test('initial history failure retries in the same surface without a partial empty-history claim', async ({
    page,
}) => {
    const f = await fixture(page);
    await source(page);
    f.fault('history');
    await b(page, 'Assignment history').click();
    await expect(b(page, 'Retry assignment history page')).toBeVisible();
    await expect(studio(page)).not.toContainText(
        'No requirement assignment decisions',
    );
    await b(page, 'Retry assignment history page').click();
    await expect(decision(page, 1)).toBeVisible();
    expect(
        f.calls.filter((row) => row.phase === 'history').map((row) => row.data),
    ).toEqual([{}, {}]);
});
test('failed continuation retains accepted records and retries exactly with current head metadata', async ({
    page,
}) => {
    const f = await fixture(page);
    await source(page);
    await history(page);
    f.fault('history');
    await b(page, 'Next page').click();
    await expect(decision(page, 1)).toBeVisible();
    await expect(decision(page, 11)).toHaveCount(0);
    f.later();
    await b(page, 'Retry assignment history page').click();
    await expect(decision(page, 11)).toBeVisible();
    const reads = f.calls.filter((row) => row.phase === 'history');
    expect(reads.at(-1).data).toEqual(reads.at(-2).data);
    await expect(studio(page)).toContainText(
        'Current verified history position: 24',
    );
    await b(page, 'Next page').click();
    await expect(decision(page, 23)).toBeVisible();
    await expect(decision(page, 24)).toHaveCount(0);
    await b(page, 'Refresh assignment history page').click();
    await expect(decision(page, 24)).toHaveCount(0);
    await b(page, 'First assignment history page').click();
    await expect(decision(page, 1)).toBeVisible();
    await b(page, 'Next page').click();
    await expect(decision(page, 11)).toBeVisible();
    await b(page, 'Next page').click();
    await expect(decision(page, 24)).toBeVisible();
});
test('history return rereads current selection and recovers an unavailable return without another write', async ({
    page,
}) => {
    const f = await fixture(page);
    await source(page);
    await history(page);
    f.later();
    f.fault('source');
    await b(page, 'Back to selected requirements').click();
    await expect(b(page, 'Retry selected requirements')).toBeVisible();
    await b(page, 'Retry selected requirements').click();
    await source(page);
    await expect(studio(page)).toContainText('Pursuit began 2026-07-01');
    expect(
        f.calls.every((row) => ['source', 'history'].includes(row.phase)),
    ).toBe(true);
});
for (const code of [409, 410, 422])
    test(`unavailable continuation ${code} retains accepted page and enables first-page recovery`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await source(page);
        await history(page);
        f.fault('history', code);
        await b(page, 'Next page').click();
        await expect(studio(page)).toContainText(
            'history continuation is unavailable',
        );
        await expect(decision(page, 1)).toBeVisible();
        await b(page, 'First assignment history page').click();
        await expect(decision(page, 1)).toBeVisible();
        await expect(b(page, 'Next page')).toBeEnabled();
    });
for (const phase of ['source', 'history'])
    for (const code of [401, 403, 404])
        test(`${phase} denial ${code} clears private publication, records and identity`, async ({
            page,
        }) => {
            const f = await fixture(page);
            await source(page);
            f.fault(phase, code);
            await b(
                page,
                phase === 'source'
                    ? 'Refresh selected requirements'
                    : 'Assignment history',
            ).click();
            if (code === 401) {
                await expect(page).toHaveURL(/\/login\//);
                await expect(studio(page)).toHaveCount(0);
            } else await denied(page);
        });
for (const [label, phase, mutate] of [
    ['source student', 'source', (value) => (value.student_id = id(99))],
    ['source person', 'source', (value) => (value.person_id = id(99))],
    ['source pursuit', 'source', (value) => (value.assignment_id = id(99))],
    [
        'source publication',
        'source',
        (value) => (value.requirements.version_id = id(99)),
    ],
    [
        'source year',
        'source',
        (value) => (value.requirements.academic_year_id = id(99)),
    ],
    ['source missing facts', 'source', (value) => (value.requirements = null)],
    [
        'source completion',
        'source',
        (value) => (value.anticipated_completion_on = '2030-02-31'),
    ],
    ['history subject', 'history', (value) => (value.person_id = id(99))],
    [
        'history program',
        'history',
        (value) => (value.items[0].program_id = id(99)),
    ],
    ['history order', 'history', (value) => (value.items[1].version = 1)],
    ['history version', 'history', (value) => (value.version = 0)],
    [
        'history cursor',
        'history',
        (value) => (value.next_cursor = 'x'.repeat(16385)),
    ],
])
    test(`malformed ${label} fails closed`, async ({ page }) => {
        const f = await fixture(page);
        await source(page);
        f.damage(phase, mutate);
        await b(
            page,
            phase === 'source'
                ? 'Refresh selected requirements'
                : 'Assignment history',
        ).click();
        await denied(page);
    });
test('repeated continuation cursors stop history rather than replaying a loop', async ({
    page,
}) => {
    const f = await fixture(page);
    await source(page);
    await history(page);
    f.damage('history', (value) => (value.next_cursor = 'history:23:10'));
    await b(page, 'Next page').click();
    await denied(page);
});
test('fifty accepted pages disable next without changing earlier records or facts', async ({
    page,
}) => {
    const f = await fixture(page, { pages: true });
    await source(page);
    await history(page);
    for (let n = 1; n < 50; n++) {
        await b(page, 'Next page').click();
        await expect(decision(page, n * 10 + 1)).toBeVisible();
    }
    await expect(b(page, 'Next page')).toBeDisabled();
    await expect(studio(page)).toContainText('Fifty history pages');
    expect(f.calls.filter((row) => row.phase === 'history')).toHaveLength(50);
});
for (const phase of ['source', 'history'])
    test(`dismissed ${phase} replies cannot reopen private work`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await source(page);
        const gate = f.gate(phase);
        await b(
            page,
            phase === 'source'
                ? 'Refresh selected requirements'
                : 'Assignment history',
        ).click();
        await gate.requested;
        await b(page, 'Close builder').click();
        gate.release();
        await expect(studio(page)).toHaveCount(0);
        expect(f.errors).toEqual([]);
    });
test('a retired source reply cannot replace returned history or current selection', async ({
    page,
}) => {
    const f = await fixture(page);
    await source(page);
    const gate = f.gate('history');
    await b(page, 'Assignment history').click();
    await gate.requested;
    await b(page, 'Back to selected requirements').click();
    await source(page);
    f.later();
    await b(page, 'Refresh selected requirements').click();
    await source(page);
    gate.release();
    await expect(studio(page)).toContainText('Pursuit began 2026-07-01');
    await expect(decision(page, 1)).toHaveCount(0);
});
test('captured source and history controls remain inert after reattachment to a new modal', async ({
    page,
}) => {
    const f = await fixture(page);
    await source(page);
    await b(page, 'Assignment history').evaluate(
        (button) => (window.oldDegreeSource = button),
    );
    await history(page);
    await b(page, 'Next page').evaluate(
        (button) => (window.oldDegreeHistory = button),
    );
    await b(page, 'Back to selected requirements').click();
    await source(page);
    const before = f.calls.length;
    await page.evaluate(() => {
        const body = document.querySelector(
            'dialog.degree-audit-studio .report-workbench-body',
        );
        body.append(window.oldDegreeSource, window.oldDegreeHistory);
        window.oldDegreeSource.click();
        window.oldDegreeHistory.click();
    });
    expect(f.calls).toHaveLength(before);
    await expect(
        studio(page).getByRole('heading', {
            name: 'Student degree requirements',
            exact: true,
        }),
    ).toBeVisible();
});
test('phone enlarged-text source, failed read and history preserve accessible keyboard returns', async ({
    page,
}) => {
    const f = await fixture(page);
    await source(page);
    await page.setViewportSize({ width: 320, height: 720 });
    await page.evaluate(
        () => (document.documentElement.style.fontSize = '200%'),
    );
    for (const stage of ['source', 'failed', 'history']) {
        if (stage === 'failed') {
            f.fault('source');
            await b(page, 'Refresh selected requirements').click();
            await expect(b(page, 'Retry selected requirements')).toBeEnabled();
        }
        if (stage === 'history') {
            await b(page, 'Retry selected requirements').click();
            await source(page);
            await history(page);
        }
        const scan = await new AxeBuilder({ page })
            .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa'])
            .analyze();
        expect(scan.violations.map((row) => row.id)).toEqual([]);
        expect(
            await page.evaluate(
                () => document.documentElement.scrollWidth <= innerWidth,
            ),
        ).toBe(true);
        if (stage === 'history')
            await page.screenshot({
                path: '/tmp/etsis-degree-history-phone.png',
            });
    }
    await b(page, 'Back to selected requirements').focus();
    await page.keyboard.press('Enter');
    await source(page);
    await page.keyboard.press('Escape');
    await expect(studio(page)).toHaveCount(0);
    expect(
        await page.evaluate(() => localStorage.length + sessionStorage.length),
    ).toBe(0);
    expect(f.calls.find((row) => row.phase === 'history').csrf).toBe(
        'fictional-test-token',
    );
    expect(f.errors).toEqual([]);
});
