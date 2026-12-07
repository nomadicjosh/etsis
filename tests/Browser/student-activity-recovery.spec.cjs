const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const {
    fixture,
    id,
    entry,
} = require('./support/student-activity-fixture.cjs');
const b = (p, n) => p.getByRole('button', { name: n, exact: true });
const reason = '  Fictional activity <img src=x> evidence.\n';
const writes = (f) =>
    f.calls.filter((c) => c.path.endsWith('/activity/commit/'));
async function draft(page) {
    await page.getByLabel('Active student record', { exact: true }).uncheck();
    await page
        .getByLabel('Reason for this decision', { exact: true })
        .fill(reason);
}
async function denied(page) {
    await expect(page.locator('#drawer-body')).toContainText(
        'Private workflow details have been cleared',
    );
    await expect(page.locator('#drawer-body textarea')).toHaveCount(0);
    await expect(b(page, 'Confirm activity decision')).toHaveCount(0);
    await expect(page.locator('#drawer-body')).not.toContainText(
        'Fictional activity <img',
    );
}

test('source failures retry locally without revealing upstream text', async ({
    page,
}) => {
    const f = await fixture(page, { sourceStatus: 503 });
    await expect(page.locator('#drawer-body')).toContainText(
        'Activity source could not be read',
    );
    await expect(page.locator('#drawer-body')).not.toContainText(
        'Fictional private upstream',
    );
    await b(page, 'Retry activity source').click();
    await expect(
        page.getByLabel('Reason for this decision', { exact: true }),
    ).toBeVisible();
    expect(writes(f)).toEqual([]);
});
test('revision, history and source refreshes retain exact status date and reason drafts', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    await page.getByLabel('Effective date', { exact: true }).fill('2026-08-01');
    await b(page, 'Review activity decision').click();
    await b(page, 'Revise decision').click();
    await expect(
        page.getByLabel('Reason for this decision', { exact: true }),
    ).toHaveValue(reason);
    await expect(
        page.getByLabel('Effective date', { exact: true }),
    ).toHaveValue('2026-08-01');
    await expect(b(page, 'Review activity decision')).toBeDisabled();
    await b(page, 'Activity history').click();
    await b(page, 'Back to activity draft').click();
    await expect(
        page.getByLabel('Reason for this decision', { exact: true }),
    ).toHaveValue(reason);
    f.fault('source', 503);
    await b(page, 'Refresh student activity source').click();
    await b(page, 'Resume activity draft').click();
    await expect(
        page.getByLabel('Active student record', { exact: true }),
    ).not.toBeChecked();
    await expect(b(page, 'Review activity decision')).toBeDisabled();
    await b(page, 'Refresh student activity source').click();
    await expect(b(page, 'Review activity decision')).toBeEnabled();
    expect(writes(f)).toEqual([]);
});
test('a review refusal retains the proposal and requires a fresh source', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    f.fault('review', 422);
    await b(page, 'Review activity decision').click();
    await b(page, 'Revise decision').click();
    await expect(
        page.getByLabel('Reason for this decision', { exact: true }),
    ).toHaveValue(reason);
    await expect(b(page, 'Review activity decision')).toBeDisabled();
    await b(page, 'Refresh student activity source').click();
    await expect(b(page, 'Review activity decision')).toBeEnabled();
});
test('uncertain confirmation retries exactly after a later activation without replacing current facts', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    await b(page, 'Review activity decision').click();
    f.fault('commit', 503);
    await b(page, 'Confirm activity decision').click();
    await expect(b(page, 'Retry original request')).toBeVisible();
    await expect(b(page, 'Revise decision')).toBeDisabled();
    await page
        .getByRole('button', { name: 'Close record', exact: true })
        .click();
    await expect(page.locator('#record-drawer')).toHaveClass(/show/);
    f.later(true);
    await b(page, 'Retry original request').click();
    await expect(
        page.getByRole('region', { name: 'Accepted activity decision' }),
    ).toContainText('Inactive');
    await expect(
        page.getByRole('region', { name: 'Current student activity' }),
    ).toContainText('Active');
    expect(writes(f)).toHaveLength(2);
    expect(writes(f)[0].data).toEqual(writes(f)[1].data);
    expect(f.record().active).toBe(true);
});
test('an uncommitted uncertain confirmation retains one token until the exact retry succeeds', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    await b(page, 'Review activity decision').click();
    f.fault('commit', 503, false);
    await b(page, 'Confirm activity decision').click();
    await b(page, 'Retry original request').click();
    await expect(
        page.getByRole('region', { name: 'Current student activity' }),
    ).toContainText('Inactive');
    expect(writes(f)[0].data).toEqual(writes(f)[1].data);
    expect(f.events()).toHaveLength(2);
});
test('a known accepted decision survives a failed current read and retries only that read', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    await b(page, 'Review activity decision').click();
    f.fault('source', 503);
    await b(page, 'Confirm activity decision').click();
    await expect(
        page.getByRole('region', { name: 'Accepted activity decision' }),
    ).toContainText('Inactive');
    await expect(page.locator('#drawer-body')).toContainText(
        'Activity source could not be read',
    );
    await b(page, 'Retry activity source').click();
    await expect(
        page.getByRole('region', { name: 'Current student activity' }),
    ).toContainText('Inactive');
    expect(writes(f)).toHaveLength(1);
});
test('a definite confirmation refusal unlocks a retained proposal for fresh source and review', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    await b(page, 'Review activity decision').click();
    f.fault('commit', 409);
    await b(page, 'Confirm activity decision').click();
    await expect(b(page, 'Confirm activity decision')).toBeDisabled();
    await b(page, 'Revise decision').click();
    await expect(
        page.getByLabel('Reason for this decision', { exact: true }),
    ).toHaveValue(reason);
    await b(page, 'Refresh student activity source').click();
    await b(page, 'Review activity decision').click();
    await b(page, 'Confirm activity decision').click();
    expect(writes(f)).toHaveLength(2);
    expect(writes(f)[0].data.review_token).not.toBe(
        writes(f)[1].data.review_token,
    );
});
test('backdated activity explains a later controlling decision before confirmation', async ({
    page,
}) => {
    const f = await fixture(page);
    f.backdated(true);
    await draft(page);
    await page.getByLabel('Effective date', { exact: true }).fill('2026-08-01');
    await b(page, 'Review activity decision').click();
    await expect(page.locator('#drawer-body')).toContainText(
        "A later effective decision continues to control today's status",
    );
    await expect(
        page.getByRole('heading', {
            name: 'Inactive from 2026-08-01',
            exact: true,
        }),
    ).toBeFocused();
    await b(page, 'Confirm activity decision').click();
    await expect(
        page.getByRole('region', { name: 'Accepted activity decision' }),
    ).toContainText('Active');
    expect(f.record().active).toBe(true);
});
test('date and reason errors are associated and preserve raw values', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    await page.getByLabel('Effective date', { exact: true }).fill('2026-08-11');
    await b(page, 'Review activity decision').click();
    await expect(
        page.getByLabel('Effective date', { exact: true }),
    ).toHaveAttribute('aria-invalid', 'true');
    await expect(page.locator('#student-activity-error')).toBeFocused();
    await page.getByLabel('Effective date', { exact: true }).fill('2026-08-10');
    await page
        .getByLabel('Reason for this decision', { exact: true })
        .fill(' \n ');
    await b(page, 'Review activity decision').click();
    await expect(
        page.getByLabel('Reason for this decision', { exact: true }),
    ).toHaveAttribute('aria-invalid', 'true');
    expect(f.calls.filter((c) => c.path.endsWith('/review/'))).toHaveLength(0);
});
for (const phase of ['source', 'review', 'commit'])
    for (const status of [401, 403, 404])
        test(`${phase} ${status} clears the private activity context`, async ({
            page,
        }) => {
            const f = await fixture(page);
            await draft(page);
            if (phase === 'commit')
                await b(page, 'Review activity decision').click();
            f.fault(phase, status);
            await b(
                page,
                phase === 'source'
                    ? 'Refresh student activity source'
                    : phase === 'review'
                      ? 'Review activity decision'
                      : 'Confirm activity decision',
            ).click();
            if (status === 401) await expect(page).toHaveURL(/\/login\//);
            else await denied(page);
        });
for (const [phase, label, corrupt] of [
    ['source', 'wrong student', (r) => ({ ...r, id: id(90) })],
    ['source', 'wrong person', (r) => ({ ...r, person_id: id(90) })],
    ['review', 'wrong person', (r) => ({ ...r, person_id: id(90) })],
    ['review', 'changed date', (r) => ({ ...r, effective_on: '2026-08-01' })],
    [
        'review',
        'changed requested status',
        (r) => ({ ...r, requested_active: true }),
    ],
    [
        'review',
        'missing operation identity',
        (r) => ({ ...r, operation_id: null }),
    ],
    ['commit', 'wrong operation', (r) => ({ ...r, operation_id: id(90) })],
    ['commit', 'wrong result', (r) => ({ ...r, resulting_active: true })],
    ['commit', 'wrong person', (r) => ({ ...r, person_id: id(90) })],
])
    test(`${phase} rejects ${label}`, async ({ page }) => {
        const f = await fixture(page);
        await draft(page);
        if (phase === 'commit')
            await b(page, 'Review activity decision').click();
        f.damage(phase, corrupt);
        await b(
            page,
            phase === 'source'
                ? 'Refresh student activity source'
                : phase === 'review'
                  ? 'Review activity decision'
                  : 'Confirm activity decision',
        ).click();
        await denied(page);
    });
test('a changed timeline version requires source refresh without clearing the draft', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    f.later(false, '2026-08-01');
    await b(page, 'Review activity decision').click();
    await expect(page.locator('#drawer-body')).not.toContainText(
        'Private workflow details have been cleared',
    );
    await b(page, 'Revise decision').click();
    await expect(
        page.getByLabel('Reason for this decision', { exact: true }),
    ).toHaveValue(reason);
    await expect(b(page, 'Review activity decision')).toBeDisabled();
});
async function many(page, f) {
    f.history(Array.from({ length: 21 }, (_, i) => entry(i % 2 === 0)));
    await b(page, 'Activity history').click();
    await expect(
        page
            .getByRole('table', { name: 'Student activity decisions' })
            .locator('tbody tr'),
    ).toHaveCount(10);
}
test('history continuation retries its exact cutoff and accepted position survives a draft return', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    await many(page, f);
    f.fault('history', 503);
    await b(page, 'Next activity page').click();
    await expect(
        page
            .getByRole('table', { name: 'Student activity decisions' })
            .locator('tbody tr'),
    ).toHaveCount(10);
    await b(page, 'Retry activity page').click();
    const reads = f.calls.filter((c) => c.path.endsWith('/activity/history/'));
    expect(reads.slice(-2).map((c) => c.data.cursor)).toEqual([
        'fictional-activity-21-10',
        'fictional-activity-21-10',
    ]);
    await b(page, 'Back to activity draft').click();
    await expect(
        page.getByLabel('Reason for this decision', { exact: true }),
    ).toHaveValue(reason);
    await b(page, 'Activity history').click();
    expect(
        f.calls.filter((c) => c.path.endsWith('/activity/history/')).at(-1).data
            .cursor,
    ).toBe('fictional-activity-21-10');
});
test('accepted history cutoff excludes a later decision until explicit first-page discovery', async ({
    page,
}) => {
    const f = await fixture(page);
    await many(page, f);
    await b(page, 'Next activity page').click();
    await b(page, 'Next activity page').click();
    await expect(
        page
            .getByRole('table', { name: 'Student activity decisions' })
            .locator('tbody tr'),
    ).toHaveCount(1);
    f.later(false);
    await b(page, 'Refresh activity page').click();
    await expect(
        page
            .getByRole('table', { name: 'Student activity decisions' })
            .locator('tbody tr'),
    ).toHaveCount(1);
    await b(page, 'First activity page').click();
    await b(page, 'Next activity page').click();
    await b(page, 'Next activity page').click();
    await expect(
        page
            .getByRole('table', { name: 'Student activity decisions' })
            .locator('tbody tr'),
    ).toHaveCount(2);
});
for (const status of [400, 409, 410, 422])
    test(`history cursor ${status} offers explicit fresh discovery`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await many(page, f);
        await b(page, 'Next activity page').click();
        f.fault('history', status);
        await b(page, 'Refresh activity page').click();
        await expect(page.locator('#drawer-body')).toContainText(
            'history cursor is unavailable',
        );
        await b(page, 'First activity page').click();
        expect(
            f.calls.filter((c) => c.path.endsWith('/activity/history/')).at(-1)
                .data,
        ).toEqual({});
    });
for (const [label, corrupt] of [
    ['wrong subject', (r) => ({ ...r, student_id: id(90) })],
    [
        'oversized page',
        (r) => ({ ...r, items: Array.from({ length: 11 }, () => entry(true)) }),
    ],
    [
        'raw event kind',
        (r) => ({ ...r, items: [{ ...entry(true), kind: 'raw_event' }] }),
    ],
    [
        'unknown source',
        (r) => ({
            ...r,
            items: [{ ...entry(true), source: 'private_unsupported' }],
        }),
    ],
    [
        'invalid date',
        (r) => ({
            ...r,
            items: [{ ...entry(true), effective_on: '2026-02-30' }],
        }),
    ],
    [
        'repeated cursor',
        (r) => ({ ...r, next_cursor: 'fictional-activity-21-10' }),
    ],
])
    test(`history rejects ${label}`, async ({ page }) => {
        const f = await fixture(page);
        await many(page, f);
        if (label === 'repeated cursor')
            await b(page, 'Next activity page').click();
        f.damage('history', corrupt);
        await b(page, 'Refresh activity page').click();
        await denied(page);
    });
test('a closed source and a retired review control cannot reopen or submit a private task', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    await page.evaluate(() => {
        window.fictionalActivityForm =
            document.querySelector('#drawer-body form');
    });
    const gate = f.gate('source');
    await b(page, 'Refresh student activity source').click();
    await gate.requested;
    await page
        .getByRole('button', { name: 'Close record', exact: true })
        .click();
    await expect(page.locator('#record-drawer')).not.toHaveClass(/show/);
    gate.release();
    await page
        .getByRole('button', {
            name: 'Fictional Activity Student',
            exact: true,
        })
        .click();
    await page.evaluate(() => {
        document
            .getElementById('drawer-body')
            .append(window.fictionalActivityForm);
        window.fictionalActivityForm.dispatchEvent(
            new Event('submit', { cancelable: true }),
        );
    });
    expect(writes(f)).toEqual([]);
    expect(f.calls.filter((c) => c.path.endsWith('/activity/review/'))).toEqual(
        [],
    );
});
test('a later denied history read cannot clear a newly resumed draft', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    await many(page, f);
    const gate = f.gate('history');
    f.fault('history', 403);
    await b(page, 'Next activity page').click();
    await gate.requested;
    await b(page, 'Back to activity draft').click();
    gate.release();
    await expect(
        page.getByLabel('Reason for this decision', { exact: true }),
    ).toHaveValue(reason);
});
test('fifty history pages have an explicit bound and private first-page recovery', async ({
    page,
}) => {
    const f = await fixture(page);
    f.history(Array.from({ length: 501 }, (_, i) => entry(i % 2 === 0)));
    await b(page, 'Activity history').click();
    for (let i = 0; i < 49; i++) await b(page, 'Next activity page').click();
    await expect(b(page, 'Next activity page')).toBeDisabled();
    await expect(page.locator('#drawer-body')).toContainText(
        'This browse reached fifty pages',
    );
    await b(page, 'First activity page').click();
    await expect(b(page, 'Previous activity page')).toBeDisabled();
});
test('editor, review and history support keyboard, escaped private text, phone/zoom reflow and accessible status', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    await page.setViewportSize({ width: 320, height: 900 });
    for (const stage of ['editor', 'review', 'history']) {
        if (stage === 'review') {
            await b(page, 'Review activity decision').focus();
            await page.keyboard.press('Enter');
            await expect(b(page, 'Confirm activity decision')).toBeVisible();
        }
        if (stage === 'history') {
            await b(page, 'Revise decision').click();
            await many(page, f);
        }
        const scan = await new AxeBuilder({ page })
            .include('#record-drawer')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa'])
            .analyze();
        expect(
            scan.violations.map((v) => ({
                id: v.id,
                nodes: v.nodes.map((n) => n.target),
            })),
        ).toEqual([]);
        await expect(page.locator('#drawer-body img')).toHaveCount(0);
        expect(
            await page.evaluate(
                () => document.documentElement.scrollWidth <= innerWidth,
            ),
        ).toBe(true);
        await page.screenshot({
            path: `/tmp/etsis-activity-${stage}-phone.png`,
        });
        await page.evaluate(() => (document.documentElement.style.zoom = '2'));
        expect(
            await page.evaluate(
                () => document.documentElement.scrollWidth <= innerWidth,
            ),
        ).toBe(true);
        await page.evaluate(() => (document.documentElement.style.zoom = '1'));
    }
    expect(
        f.calls
            .filter((c) => c.method !== 'GET')
            .every((c) => c.csrf === 'fictional-test-token'),
    ).toBe(true);
    expect(
        await page.evaluate(() => localStorage.length + sessionStorage.length),
    ).toBe(0);
    expect(f.errors).toEqual([]);
});

test('returning from history rereads current activity while preserving the original accepted result', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    await b(page, 'Review activity decision').click();
    await b(page, 'Confirm activity decision').click();
    await b(page, 'Activity history').click();
    await expect(
        page.getByRole('table', { name: 'Student activity decisions' }),
    ).toBeVisible();
    f.later(true);
    await b(page, 'Back to accepted activity decision').click();
    await expect(
        page.getByRole('region', { name: 'Accepted activity decision' }),
    ).toContainText('Inactive');
    await expect(
        page.getByRole('region', { name: 'Current student activity' }),
    ).toContainText('Active');
    expect(writes(f)).toHaveLength(1);
});

test('phone and doubled zoom keep validation and reviewed decision focus visible', async ({
    page,
}) => {
    const f = await fixture(page);
    await page.setViewportSize({ width: 320, height: 900 });
    await page.evaluate(() => (document.documentElement.style.zoom = '2'));
    await draft(page);
    await page.getByLabel('Effective date', { exact: true }).fill('2026-08-11');
    await b(page, 'Review activity decision').click();
    await expect(page.locator('#student-activity-error')).toBeFocused();
    await expect(page.locator('#student-activity-error')).toBeInViewport();
    await page.getByLabel('Effective date', { exact: true }).fill('2026-08-10');
    await b(page, 'Review activity decision').click();
    await expect(
        page.getByRole('heading', {
            name: 'Inactive from 2026-08-10',
            exact: true,
        }),
    ).toBeFocused();
    await expect(
        page.getByRole('heading', {
            name: 'Inactive from 2026-08-10',
            exact: true,
        }),
    ).toBeInViewport();
    expect(writes(f)).toEqual([]);
});
