const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id } = require('./support/degree-assignment-fixture.cjs');
const b = (page, name) => page.getByRole('button', { name, exact: true });
const date = (page) =>
    page.getByLabel('Program pursuit start date', { exact: true });
const note = (page) =>
    page.getByLabel('Reason for requirement assignment', { exact: true });
const raw = '  Fictional protected assignment reason. <img src=x>\n';
async function draft(page) {
    await page
        .getByRole('radio', {
            name: /Version 1 · Fictional degree requirements 1/,
        })
        .check();
    await date(page).fill('2026-08-01');
    await note(page).fill(raw);
}
async function review(page) {
    await b(page, 'Review requirement assignment').click();
    await expect(b(page, 'Assign reviewed requirements')).toBeVisible();
}
const writes = (f) => f.calls.filter((row) => row.phase === 'assign');
for (const accepted of [false, true])
    test(`unknown ${accepted ? 'accepted' : 'unaccepted'} confirmation retains the exact proof and locks exits`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await draft(page);
        await review(page);
        f.fault('assign', 'lost', accepted);
        await b(page, 'Assign reviewed requirements').click();
        await expect(b(page, 'Retry original request')).toBeVisible();
        await expect(b(page, 'Change selection')).toBeDisabled();
        await expect(b(page, 'Back to selected requirements')).toBeDisabled();
        await b(page, 'Close builder').click();
        await page.keyboard.press('Escape');
        await expect(b(page, 'Retry original request')).toBeVisible();
        if (accepted) f.later(2);
        await b(page, 'Retry original request').click();
        await expect(
            page.getByRole('region', {
                name: 'Accepted degree requirement assignment',
            }),
        ).toContainText('Fictional degree requirements 1');
        await expect(
            page.getByRole('region', {
                name: 'Current degree requirement assignment',
            }),
        ).toContainText(`Fictional degree requirements ${accepted ? 2 : 1}`);
        expect(writes(f)).toHaveLength(2);
        expect(writes(f)[0].data).toEqual(writes(f)[1].data);
    });
test('known acceptance retries only unavailable current reads and never resends the write', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    await review(page);
    f.fault('source');
    await b(page, 'Assign reviewed requirements').click();
    await expect(
        page.getByRole('region', {
            name: 'Accepted degree requirement assignment',
        }),
    ).toContainText('Fictional degree requirements 1');
    await expect(page.getByRole('dialog')).toContainText(
        'retry only this read',
    );
    f.later(2);
    await b(page, 'Retry current degree assignment').click();
    await expect(
        page.getByRole('region', {
            name: 'Current degree requirement assignment',
        }),
    ).toContainText('Fictional degree requirements 2');
    expect(writes(f)).toHaveLength(1);
});
for (const phase of ['review', 'assign'])
    test(`${phase} refusal retains every draft field and requires fresh source`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await draft(page);
        if (phase === 'assign') await review(page);
        f.fault(phase, 409);
        await b(
            page,
            phase === 'assign'
                ? 'Assign reviewed requirements'
                : 'Review requirement assignment',
        ).click();
        if (phase === 'assign') await b(page, 'Change selection').click();
        else await b(page, 'Refresh degree assignment source').click();
        await expect(note(page)).toHaveValue(raw);
        await expect(date(page)).toHaveValue('2026-08-01');
        await expect(
            page.getByRole('radio', {
                name: /Version 1 · Fictional degree requirements 1/,
            }),
        ).toBeChecked();
        await review(page);
        expect(
            f.calls.filter((row) => row.phase === 'source').length,
        ).toBeGreaterThan(1);
    });
test('unavailable fresh source retains the draft with review disabled until a successful refresh', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    f.fault('source');
    await b(page, 'Refresh degree assignment source').click();
    await expect(b(page, 'Retry degree assignment source')).toBeEnabled();
    await b(page, 'Resume degree assignment draft').click();
    await expect(b(page, 'Review requirement assignment')).toBeDisabled();
    await expect(note(page)).toHaveValue(raw);
    await b(page, 'Refresh degree assignment source').click();
    await review(page);
});
test('failed publication continuation retries exactly and retains the accepted page and draft', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    f.fault('choices');
    await b(page, 'Next page').click();
    await b(page, 'Retry degree publication page').click();
    await expect(
        page.getByRole('radio', { name: /Version 11 ·/ }),
    ).toBeVisible();
    const reads = f.calls.filter((row) => row.phase === 'choices');
    expect(reads.at(-1).data).toEqual(reads.at(-2).data);
    await expect(note(page)).toHaveValue(raw);
    await expect(date(page)).toHaveValue('2026-08-01');
    await b(page, 'Previous page').click();
    await expect(
        page.getByRole('radio', {
            name: /Version 1 · Fictional degree requirements 1/,
        }),
    ).toBeChecked();
});
test('review transport failure retries the same draft without showing upstream text', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    f.fault('review');
    await b(page, 'Review requirement assignment').click();
    await expect(page.getByRole('dialog')).toContainText(
        'Retry review with the same draft',
    );
    await expect(page.getByRole('dialog')).not.toContainText(
        'Fictional private upstream',
    );
    await review(page);
    expect(writes(f)).toEqual([]);
});
for (const phase of ['choices', 'review', 'assign', 'source'])
    test(`denied ${phase} clears all private assignment details`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await draft(page);
        if (phase === 'assign') await review(page);
        f.fault(phase, 403);
        await b(
            page,
            {
                choices: 'Refresh degree publication page',
                review: 'Review requirement assignment',
                assign: 'Assign reviewed requirements',
                source: 'Refresh degree assignment source',
            }[phase],
        ).click();
        await expect(page.getByRole('dialog')).toContainText(
            'Private workflow details have been cleared',
        );
        await expect(note(page)).toHaveCount(0);
        await expect(page.getByRole('dialog')).not.toContainText(
            'Fictional protected assignment reason',
        );
    });
for (const [name, phase, mutate] of [
    ['student', 'review', (row) => (row.student_id = id(99))],
    ['person', 'review', (row) => (row.person_id = id(99))],
    ['publication', 'review', (row) => (row.requirements.version_id = id(99))],
    ['scope', 'review', (row) => (row.requirements.program_id = id(99))],
    ['receipt', 'assign', (row) => (row.operation_id = id(99))],
    ['version', 'assign', (row) => row.last_version++],
])
    test(`mismatched ${name} fails closed`, async ({ page }) => {
        const f = await fixture(page);
        await draft(page);
        if (phase === 'assign') await review(page);
        f.damage(phase, mutate);
        await b(
            page,
            phase === 'assign'
                ? 'Assign reviewed requirements'
                : 'Review requirement assignment',
        ).click();
        await expect(page.getByRole('dialog')).toContainText(
            'Private workflow details have been cleared',
        );
    });
test('a changed source during review requires a fresh read without losing fields', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    f.later(2);
    await b(page, 'Review requirement assignment').click();
    await expect(b(page, 'Review requirement assignment')).toBeDisabled();
    await expect(note(page)).toHaveValue(raw);
    await b(page, 'Refresh degree assignment source').click();
    await review(page);
});
test('edited drafts retire an earlier review response and retired controls stay inert', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    const gate = f.gate('review');
    await b(page, 'Review requirement assignment').click();
    await gate.requested;
    await note(page).fill('Fictional revised reason');
    gate.release();
    await expect(b(page, 'Review requirement assignment')).toBeEnabled();
    await expect(b(page, 'Assign reviewed requirements')).toHaveCount(0);
    await b(page, 'Refresh degree assignment source').evaluate(
        (button) => (window.retiredAssignmentButton = button),
    );
    await b(page, 'Back to selected requirements').click();
    await expect(b(page, 'Assign published requirements')).toBeVisible();
    const before = f.calls.length;
    await page.evaluate(() => {
        document
            .querySelector('dialog.degree-audit-studio .report-workbench-body')
            .append(window.retiredAssignmentButton);
        window.retiredAssignmentButton.click();
    });
    expect(f.calls).toHaveLength(before);
    await expect(
        page.getByRole('heading', {
            name: 'Student degree requirements',
            exact: true,
        }),
    ).toBeVisible();
});
test('closed review replies cannot reopen a dismissed task', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    const gate = f.gate('review');
    await b(page, 'Review requirement assignment').click();
    await gate.requested;
    await b(page, 'Close builder').click();
    gate.release();
    await expect(page.locator('dialog.degree-audit-studio')).toHaveCount(0);
});
test('fifty publication pages bound browsing without dropping the reason', async ({
    page,
}) => {
    await fixture(page, { pages: true });
    await draft(page);
    for (let n = 1; n < 50; n++) {
        await b(page, 'Next page').click();
        await expect(
            page.getByRole('radio', {
                name: new RegExp(`Version ${n * 10 + 1} ·`),
            }),
        ).toBeVisible();
    }
    await expect(b(page, 'Next page')).toBeDisabled();
    await expect(note(page)).toHaveValue(raw);
});
test('review and accepted states reflow at phone width and 200 percent with no private browser storage', async ({
    page,
}) => {
    const f = await fixture(page);
    await page.setViewportSize({ width: 320, height: 720 });
    await page.evaluate(
        () => (document.documentElement.style.fontSize = '200%'),
    );
    await b(page, 'Review requirement assignment').click();
    await expect(page.locator('#degree-assignment-error')).toBeFocused();
    await draft(page);
    for (const stage of ['draft', 'review', 'accepted']) {
        if (stage === 'review') await review(page);
        if (stage === 'accepted') {
            await b(page, 'Assign reviewed requirements').click();
            await expect(
                b(page, 'Retry current degree assignment'),
            ).toBeEnabled();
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
        if (stage === 'review')
            await page.screenshot({
                path: '/tmp/etsis-degree-assignment-review.png',
            });
    }
    expect(
        await page.evaluate(() => localStorage.length + sessionStorage.length),
    ).toBe(0);
    expect(writes(f)[0].csrf).toBe('fictional-test-token');
    expect(f.errors).toEqual([]);
});

for (const changed of ['person', 'student', 'pursuit', 'date', 'publication', 'reference', 'missing']) {
    test(`a ${changed} mismatch cannot settle an uncertain degree assignment`, async ({ page }) => {
        const f = await fixture(page);
        await draft(page);
        await review(page);
        const operation = await page.getByText('Degree assignment reference', { exact: false })
            .locator('code').textContent();
        f.fault('assign', 'lost', true);
        await b(page, 'Assign reviewed requirements').click();
        const check = b(page, 'Check saved assignment');
        await expect(check).toBeEnabled();
        await page.route('**/degree-requirements/receipt/', async route => {
            const source = f.source();
            const receipt = {
                ...source,
                operation_id: operation,
                recorded_at: '2026-08-01T10:30:00Z',
            };
            expect(route.request().method()).toBe('POST');
            expect(route.request().headers()['x-csrf-token']).toBeTruthy();
            expect(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')))
                .toEqual({ operation_id: operation });
            if (changed === 'person') receipt.person_id = id(999);
            if (changed === 'student') receipt.student_id = id(999);
            if (changed === 'pursuit') receipt.assignment_id = id(999);
            if (changed === 'date') receipt.selection.pursuit_started_on = '2026-08-02';
            if (changed === 'publication') receipt.requirements.version_id = id(999);
            if (changed === 'reference') receipt.operation_id = id(999);
            await route.fulfill({ json: { receipt: changed === 'missing' ? null : receipt } });
        });
        await check.press('Enter');
        if (['person', 'student', 'pursuit'].includes(changed)) {
            await expect(page.getByRole('dialog')).toContainText('Private workflow details have been cleared');
            await expect(page.getByRole('dialog')).not.toContainText(operation);
        } else {
            await expect(page.getByRole('dialog')).toContainText('No assignment could be verified');
            await expect(b(page, 'Retry original request')).toBeEnabled();
        }
        await expect(page.getByRole('region', { name: 'Accepted degree requirement assignment' })).toHaveCount(0);
        expect(writes(f)).toHaveLength(1);
        expect(f.errors).toEqual([]);
    });
}
