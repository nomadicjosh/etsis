const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id } = require('./support/academic-read-fixture.cjs');
const b = (page, name) => page.getByRole('button', { name, exact: true });
const studio = (page) => page.locator('dialog.degree-audit-studio');
const row = (page, n) =>
    page.getByRole('heading', {
        name: `WORK.${n} · Fictional work ${n} <b>literal</b>`,
        exact: true,
    });
async function loaded(page, n = 1) {
    await expect(row(page, n)).toBeVisible();
    await expect(b(page, 'Refresh academic work')).toBeEnabled();
}
async function open(page, phase) {
    if (phase === 'matches') await b(page, 'Check requirement matches').click();
    if (phase === 'verify') await b(page, 'Verify academic inputs').click();
    if (phase === 'calc') await b(page, 'Credits & GPA').click();
}
async function denied(page) {
    await expect(studio(page)).toContainText(
        'Private workflow details have been cleared',
    );
    await expect(studio(page)).not.toContainText('WORK.');
    await expect(studio(page)).not.toContainText('Alex Example');
    await expect(studio(page).getByRole('article')).toHaveCount(0);
}
test('self-registered academic work keeps its existing status and grade facts readable', async ({
    page,
}) => {
    const f = await fixture(page);
    await loaded(page);
    f.damage('work', (value) => (value.items[0].status = 'N'));
    await b(page, 'Refresh academic work').click();
    await loaded(page);
    await expect(studio(page)).toContainText('Grade recorded');
});
test('initial academic-work failure retries locally with no upstream output or inferred empty records', async ({
    page,
}) => {
    const f = await fixture(page, { initialFailure: 503 });
    await expect(b(page, 'Try academic read again')).toBeEnabled();
    await expect(studio(page)).not.toContainText('Fictional private upstream');
    await expect(studio(page)).not.toContainText('No current academic work');
    await b(page, 'Try academic read again').click();
    await loaded(page);
    expect(f.calls.map((call) => call.data)).toEqual([{}, {}]);
});
test('failed next work page repeats its exact cursor and preserves its accepted return position', async ({
    page,
}) => {
    const f = await fixture(page);
    await loaded(page);
    f.fault('work');
    await b(page, 'Next page').click();
    await expect(b(page, 'Try academic read again')).toBeEnabled();
    await expect(row(page, 1)).toHaveCount(0);
    await expect(row(page, 21)).toHaveCount(0);
    await b(page, 'Try academic read again').click();
    await loaded(page, 21);
    expect(f.calls.at(-1).data).toEqual(f.calls.at(-2).data);
    await b(page, 'Previous page').click();
    await loaded(page);
});
test('matching retries retain mode and current page while refresh rereads the accepted cursor', async ({
    page,
}) => {
    const f = await fixture(page);
    await loaded(page);
    await b(page, 'Next page').click();
    await loaded(page, 21);
    f.fault('matches');
    await open(page, 'matches');
    await expect(b(page, 'Try academic read again')).toBeEnabled();
    await b(page, 'Try academic read again').click();
    await expect(row(page, 21)).toBeVisible();
    await expect(studio(page)).toContainText('Candidate for allocation');
    await b(page, 'Refresh requirement matches').click();
    await expect(row(page, 21)).toBeVisible();
    expect(
        f.calls
            .filter((call) => call.phase === 'matches')
            .map((call) => call.data),
    ).toEqual([{ after: id(1020) }, { after: id(1020) }, { after: id(1020) }]);
});
test('a changed page anchor recovers from the first page without reusing old records', async ({
    page,
}) => {
    const f = await fixture(page);
    await loaded(page);
    f.fault('work', 409);
    await b(page, 'Next page').click();
    await expect(b(page, 'Try academic read again')).toBeEnabled();
    await expect(row(page, 1)).toHaveCount(0);
    await b(page, 'First academic work page').click();
    await loaded(page);
    expect(f.calls.at(-1).data).toEqual({});
});
test('current-page refresh discovers later work without treating earlier pages as a frozen inventory', async ({
    page,
}) => {
    const f = await fixture(page);
    await loaded(page);
    await b(page, 'Next page').click();
    await loaded(page, 21);
    await b(page, 'Next page').click();
    await loaded(page, 41);
    f.later();
    await b(page, 'Refresh academic work').click();
    await loaded(page, 41);
    await expect(row(page, 44)).toBeVisible();
    await b(page, 'First academic work page').click();
    await loaded(page);
    await expect(studio(page)).toContainText(
        'not a frozen historical inventory',
    );
});
test('empty pursuit-filtered pages keep a genuine continuation instead of claiming no student work', async ({
    page,
}) => {
    const f = await fixture(page);
    await loaded(page);
    f.damage('work', (value) => (value.items = []));
    await b(page, 'Refresh academic work').click();
    await expect(studio(page)).toContainText(
        'No current academic work on this page',
    );
    await expect(b(page, 'Next page')).toBeEnabled();
    await b(page, 'Next page').click();
    await loaded(page, 21);
});
for (const phase of ['verify', 'calc'])
    test(`${phase} local retry and return preserve the accepted matching page`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await loaded(page);
        await b(page, 'Next page').click();
        await loaded(page, 21);
        await open(page, 'matches');
        await expect(row(page, 21)).toBeVisible();
        f.fault(phase);
        await open(page, phase);
        await expect(b(page, 'Try academic read again')).toBeEnabled();
        await expect(row(page, 21)).toHaveCount(0);
        await b(page, 'Try academic read again').click();
        await expect(
            b(
                page,
                phase === 'verify'
                    ? 'Refresh verification'
                    : 'Refresh credits & GPA',
            ),
        ).toBeVisible();
        await b(
            page,
            phase === 'verify'
                ? 'Back to academic work'
                : 'Back to previous screen',
        ).click();
        await expect(row(page, 21)).toBeVisible();
        await expect(b(page, 'Refresh requirement matches')).toBeEnabled();
        const calls = f.calls.filter((call) => call.phase === phase);
        expect(calls.map((call) => call.data)).toEqual([{}, {}]);
    });
test('failed calculation refresh removes earlier totals and obtains a new independent review', async ({
    page,
}) => {
    const f = await fixture(page);
    await loaded(page);
    await open(page, 'calc');
    await expect(studio(page)).toContainText('Retained calculation 1');
    f.fault('calc');
    await b(page, 'Refresh credits & GPA').click();
    await expect(b(page, 'Try academic read again')).toBeEnabled();
    await expect(studio(page)).not.toContainText('Retained calculation 1');
    await expect(
        studio(page).getByRole('heading', {
            name: 'Earned credits',
            exact: true,
        }),
    ).toHaveCount(0);
    f.later();
    await b(page, 'Try academic read again').click();
    await expect(studio(page)).toContainText('Retained calculation 2');
});
test('a mode switch retires an earlier held plain-work response', async ({
    page,
}) => {
    const f = await fixture(page);
    await loaded(page);
    const gate = f.gate('work');
    await b(page, 'Refresh academic work').click();
    await gate.requested;
    await open(page, 'matches');
    await expect(studio(page)).toContainText('Candidate for allocation');
    gate.release();
    await expect(b(page, 'Refresh requirement matches')).toBeEnabled();
    await expect(studio(page)).toContainText('Retained match version 1');
});
for (const phase of ['work', 'matches', 'verify', 'calc'])
    test(`denied ${phase} clears private academic work and named privacy context`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await loaded(page);
        f.fault(phase, 403);
        if (phase === 'work') await b(page, 'Refresh academic work').click();
        else await open(page, phase);
        await denied(page);
    });
for (const phase of ['work', 'matches', 'verify', 'calc'])
    test(`expired ${phase} authentication follows sign-in and clears the private modal`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await loaded(page);
        f.fault(phase, 401);
        if (phase === 'work') await b(page, 'Refresh academic work').click();
        else await open(page, phase);
        await expect(page).toHaveURL(/\/login\//);
        await expect(studio(page)).toHaveCount(0);
    });
for (const [name, phase, mutate] of [
    ['work subject', 'work', (value) => (value.student_id = id(99))],
    ['matching pursuit', 'matches', (value) => (value.assignment_id = id(99))],
    [
        'calculation mode',
        'calc',
        (value) => (value.read_mode = 'academic_verification'),
    ],
    ['verification scope', 'verify', (value) => (value.assignment_id = id(99))],
    ['cursor loop', 'work', (value) => (value.next_after = id(1020))],
    [
        'duplicate work',
        'work',
        (value) => (value.items[1].id = value.items[0].id),
    ],
    [
        'partial calculation',
        'calc',
        (value) => (value.totals.gpa_ready = false),
    ],
    [
        'internal verification',
        'verify',
        (value) => (value.items = [{ secret: 'Fictional removed record.' }]),
    ],
])
    test(`malformed ${name} fails closed`, async ({ page }) => {
        const f = await fixture(page);
        await loaded(page);
        f.damage(phase, mutate);
        if (phase === 'work') await b(page, 'Next page').click();
        else await open(page, phase);
        await denied(page);
    });
for (const phase of ['work', 'matches', 'verify', 'calc'])
    test(`dismissed ${phase} response cannot reopen a private task`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await loaded(page);
        const gate = f.gate(phase);
        if (phase === 'work') await b(page, 'Refresh academic work').click();
        else await open(page, phase);
        await gate.requested;
        await b(page, 'Close builder').click();
        gate.release();
        await expect(studio(page)).toHaveCount(0);
        expect(f.errors).toEqual([]);
    });
test('old list and contribution controls stay inert when reattached to a new modal', async ({
    page,
}) => {
    const f = await fixture(page);
    await loaded(page);
    await b(page, 'Verify academic inputs').evaluate(
        (button) => (window.oldAcademicButton = button),
    );
    await open(page, 'calc');
    await expect(b(page, 'Next contributions')).toBeVisible();
    await b(page, 'Next contributions').evaluate(
        (button) => (window.oldContributionButton = button),
    );
    await b(page, 'Back to previous screen').click();
    await loaded(page);
    const before = f.calls.length;
    await page.evaluate(() => {
        const body = document.querySelector(
            'dialog.degree-audit-studio .report-workbench-body',
        );
        body.append(window.oldAcademicButton, window.oldContributionButton);
        window.oldAcademicButton.click();
        window.oldContributionButton.click();
    });
    expect(f.calls).toHaveLength(before);
    await expect(row(page, 1)).toBeVisible();
    await expect(studio(page)).not.toContainText('LAST.101');
});
test('fifty current-work pages bound browsing and keep first-page recovery available', async ({
    page,
}) => {
    const f = await fixture(page, { pages: true });
    await loaded(page);
    for (let n = 1; n < 50; n++) {
        await b(page, 'Next page').click();
        await loaded(page, n * 20 + 1);
    }
    await expect(b(page, 'Next page')).toBeDisabled();
    await expect(studio(page)).toContainText('Fifty academic work pages');
    expect(f.calls).toHaveLength(50);
});
test('work, matches, verification and calculation reflow with accessible errors and no browser persistence', async ({
    page,
}) => {
    const f = await fixture(page);
    await loaded(page);
    await page.setViewportSize({ width: 320, height: 720 });
    await page.evaluate(
        () => (document.documentElement.style.fontSize = '200%'),
    );
    for (const phase of ['work', 'failure', 'matches', 'verify', 'calc']) {
        if (phase === 'failure') {
            f.fault('work');
            await b(page, 'Refresh academic work').click();
            await expect(b(page, 'Try academic read again')).toBeEnabled();
        }
        if (phase === 'matches') {
            await b(page, 'Try academic read again').click();
            await loaded(page);
            await open(page, 'matches');
            await expect(row(page, 1)).toBeVisible();
        }
        if (phase === 'verify' || phase === 'calc') {
            if (phase === 'calc') {
                await b(page, 'Back to academic work').click();
                await expect(row(page, 1)).toBeVisible();
            }
            await open(page, phase);
            await expect(
                b(
                    page,
                    phase === 'verify'
                        ? 'Refresh verification'
                        : 'Refresh credits & GPA',
                ),
            ).toBeVisible();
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
        if (phase === 'matches')
            await page.screenshot({
                path: '/tmp/etsis-academic-read-phone.png',
            });
    }
    expect(f.calls.every((call) => call.csrf === 'fictional-test-token')).toBe(
        true,
    );
    expect(
        await page.evaluate(() => localStorage.length + sessionStorage.length),
    ).toBe(0);
    expect(f.errors).toEqual([]);
});
