const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const {
    fixture,
    id,
    catalog,
    entry,
    stamp,
} = require('./support/student-cohort-fixture.cjs');
const b = (page, name) => page.getByRole('button', { name, exact: true });
const reason = '  Fictional private cohort reason. <img src=x>\n';
const input = (p) => p.getByLabel('Reason for cohort change', { exact: true });
const historyReads = (f) =>
    f.calls.filter((row) => row.path.endsWith('/catalog/history/'));
const writes = (f) =>
    f.calls.filter((row) => row.path.endsWith('/catalog/commit/'));
async function draft(page) {
    await b(page, 'Review cohort change').click();
    await expect(b(page, 'Next Published curricula page')).toBeEnabled();
    await page.locator('#cohort-' + id(5000)).check();
    await input(page).fill(reason);
}
async function denied(page) {
    await expect(page.locator('#drawer-body')).toContainText(
        'Private workflow details have been cleared',
    );
    await expect(input(page)).toHaveCount(0);
    await expect(page.locator('#drawer-body')).not.toContainText(
        'Fictional private cohort reason.',
    );
    await expect(
        page.getByRole('button', { name: 'Confirm change', exact: true }),
    ).toHaveCount(0);
}
test('unavailable initial source has a private local retry without eager choices or history', async ({
    page,
}) => {
    const f = await fixture(page, { sourceStatus: 503 });
    await expect(page.locator('#drawer-body')).toContainText(
        'The cohort source could not be read.',
    );
    await expect(page.locator('#drawer-body')).not.toContainText(
        'Fictional private upstream',
    );
    await b(page, 'Retry cohort source').click();
    await expect(b(page, 'Review cohort change')).toBeVisible();
    expect(
        f.calls.filter((row) => /catalog\/(choices|history)\//.test(row.path)),
    ).toEqual([]);
});
test('an honestly absent opening cohort can receive its first genuine reviewed decision', async ({
    page,
}) => {
    const f = await fixture(page);
    f.unassigned();
    await b(page, 'Refresh cohort').click();
    await expect(page.locator('#drawer-body')).toContainText(
        'No cohort assigned',
    );
    await draft(page);
    await b(page, 'Review change').click();
    await b(page, 'Confirm change').click();
    await expect(
        page.getByRole('region', { name: 'Accepted cohort decision' }),
    ).toContainText('revision 5000');
    expect(writes(f)[0].data.version).toBe(-1);
    expect(f.source().stream_version).toBe(2);
    expect(f.source().version).toBe(0);
});
test('a refreshed closed pursuit retains its draft without active-only choice reads', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    const count = f.calls.filter((row) =>
        row.path.endsWith('/choices/'),
    ).length;
    f.close();
    await b(page, 'Refresh cohort').click();
    await expect(input(page)).toHaveValue(reason);
    await expect(b(page, 'Review change')).toBeDisabled();
    await expect(page.locator('#drawer-body')).toContainText(
        'This pursuit is closed.',
    );
    expect(
        f.calls.filter((row) => row.path.endsWith('/choices/')),
    ).toHaveLength(count);
    expect(writes(f)).toEqual([]);
});
test('choice retries, paging and revision retain the exact selected publication and reason', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    f.fault('choices', 503);
    await b(page, 'Next Published curricula page').click();
    const failed = f.calls.at(-1).data;
    await expect(input(page)).toHaveValue(reason);
    await b(page, 'Retry Published curricula page').click();
    expect(f.calls.at(-1).data).toEqual(failed);
    await b(page, 'Previous Published curricula page').click();
    await expect(page.locator('#cohort-' + id(5000))).toBeChecked();
    await b(page, 'Review change').click();
    await b(page, 'Revise change').click();
    await expect(input(page)).toHaveValue(reason);
    await expect(b(page, 'Review change')).toBeDisabled();
    await b(page, 'Refresh cohort').click();
    await expect(b(page, 'Review change')).toBeEnabled();
    await expect(page.locator('#cohort-' + id(5000))).toBeChecked();
    expect(writes(f)).toEqual([]);
});
for (const phase of ['review', 'commit'])
    test(`definite ${phase} refusal retains the reason and requires a new source`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await draft(page);
        f.fault(phase, 409, false);
        await b(page, 'Review change').click();
        if (phase === 'commit') {
            await b(page, 'Confirm change').click();
            await expect(b(page, 'Confirm change')).toBeDisabled();
        }
        await b(page, 'Revise change').click();
        await expect(input(page)).toHaveValue(reason);
        await expect(b(page, 'Review change')).toBeDisabled();
        f.fault('source', 503);
        await b(page, 'Refresh cohort').click();
        await b(page, 'Resume cohort draft').click();
        await expect(input(page)).toHaveValue(reason);
        await expect(b(page, 'Review change')).toBeDisabled();
        await b(page, 'Refresh cohort').click();
        await expect(b(page, 'Review change')).toBeEnabled();
    });
test('unknown accepted proof survives a later genuine cohort and closure', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    await b(page, 'Review change').click();
    f.fault('commit', 503);
    await b(page, 'Confirm change').click();
    await expect(b(page, 'Revise change')).toBeDisabled();
    await b(page, 'Close record').click();
    await expect(page.locator('#record-drawer')).toHaveClass(/show/);
    f.later(catalog(4999));
    f.close();
    const later = f.source();
    await b(page, 'Retry original request').click();
    await expect(
        page.getByRole('region', {
            name: 'Accepted cohort decision',
            exact: true,
        }),
    ).toContainText('revision 5000');
    await expect(
        page.getByRole('region', {
            name: 'Current matriculation cohort',
            exact: true,
        }),
    ).toContainText('revision 4999');
    await expect(page.locator('#drawer-body')).toContainText(
        'This pursuit is closed.',
    );
    expect(writes(f)).toHaveLength(2);
    expect(writes(f)[0].data).toEqual(writes(f)[1].data);
    expect(f.source()).toEqual(later);
});
test('an unknown unaccepted proof uses the same original command until accepted', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    await b(page, 'Review change').click();
    f.fault('commit', 503, false);
    await b(page, 'Confirm change').click();
    await b(page, 'Retry original request').click();
    await expect(
        page.getByRole('region', { name: 'Accepted cohort decision' }),
    ).toBeVisible();
    expect(writes(f)[0].data).toEqual(writes(f)[1].data);
    expect(f.source().version).toBe(1);
});
test('known acceptance survives failed current reads and history returns reread source', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    await b(page, 'Review change').click();
    f.fault('source', 503);
    await b(page, 'Confirm change').click();
    await expect(
        page.getByRole('region', { name: 'Accepted cohort decision' }),
    ).toContainText('revision 5000');
    await b(page, 'Retry cohort source').click();
    await b(page, 'Cohort history').click();
    f.later(catalog(4999));
    await b(page, 'Back to accepted cohort decision').click();
    await expect(
        page.getByRole('region', { name: 'Current matriculation cohort' }),
    ).toContainText('revision 4999');
    expect(writes(f)).toHaveLength(1);
});
test('refresh does not replace an intended publication that is now current', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    f.later(catalog(5000));
    await b(page, 'Refresh cohort').click();
    await expect(input(page)).toHaveValue(reason);
    await expect(b(page, 'Review change')).toBeDisabled();
    await expect(page.locator('#drawer-body')).toContainText(
        'The selected curriculum is already current.',
    );
    await page.locator('#cohort-' + id(4999)).check();
    await expect(b(page, 'Review change')).toBeEnabled();
    expect(writes(f)).toEqual([]);
});
test('changed shared pursuit versions during review require a fresh source', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    f.damage('review', (value) => ({
        ...value,
        stream_version: value.stream_version + 1,
    }));
    await b(page, 'Review change').click();
    await expect(b(page, 'Confirm change')).toHaveCount(0);
    await b(page, 'Revise change').click();
    await expect(input(page)).toHaveValue(reason);
    await expect(b(page, 'Review change')).toBeDisabled();
});
test('independent frozen history and sparse earlier receipt pages retain exact cursors across draft returns', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    f.seed(
        Array.from({ length: 23 }, (_, n) =>
            entry(catalog(100), catalog(5000 - n)),
        ),
    );
    f.receipts(
        Array.from({ length: 51 }, (_, n) => ({
            id: id(9000 - n),
            modern: n < 50,
            year_code: '2024-2025',
            catalog_revision: 1,
            recorded_at: stamp,
        })),
    );
    await b(page, 'Cohort history').click();
    const journal = page.getByRole('table', {
        name: 'Cohort decisions',
        exact: true,
    });
    await expect(journal.locator('tbody tr')).toHaveCount(10);
    await expect(page.locator('#drawer-body')).toContainText(
        'No earlier receipts on this page.',
    );
    await expect(b(page, 'Next Earlier cohort receipts page')).toBeEnabled();
    f.fault('history', 503);
    await b(page, 'Next Protected cohort decisions page').click();
    const failed = f.calls.at(-1).data;
    await b(page, 'Retry Protected cohort decisions page').click();
    expect(f.calls.at(-1).data).toEqual(failed);
    await b(page, 'Next Earlier cohort receipts page').click();
    const receiptsCursor = historyReads(f).at(-1).data.after;
    await expect(
        page
            .getByRole('table', { name: 'Earlier receipts', exact: true })
            .locator('tbody tr'),
    ).toHaveCount(1);
    f.later(catalog(4998));
    await b(page, 'Next Protected cohort decisions page').click();
    await expect(journal.locator('tbody tr')).toHaveCount(3);
    expect(historyReads(f).at(-1).data.after).toBeUndefined();
    await b(page, 'Back to cohort draft').click();
    await expect(input(page)).toHaveValue(reason);
    await b(page, 'Cohort history').click();
    await expect(journal.locator('tbody tr')).toHaveCount(3);
    await expect(
        page
            .getByRole('table', { name: 'Earlier receipts', exact: true })
            .locator('tbody tr'),
    ).toHaveCount(1);
    await b(page, 'First Protected cohort decisions page').click();
    expect(historyReads(f).at(-1).data).toEqual({ cursor: null });
    await b(page, 'Refresh Earlier cohort receipts page').click();
    await expect(b(page, 'Refresh Earlier cohort receipts page')).toBeEnabled();
    expect(historyReads(f).at(-1).data).toEqual({ after: receiptsCursor });
    expect(writes(f)).toEqual([]);
});
test('a protected page with only other pursuit decisions keeps its genuine continuation', async ({
    page,
}) => {
    const f = await fixture(page);
    f.seed([
        ...Array.from({ length: 10 }, () => ({ kind: 'decision' })),
        entry(catalog(100), catalog(5000)),
    ]);
    await b(page, 'Cohort history').click();
    await expect(page.locator('#drawer-body')).toContainText(
        'No cohort changes on this history page.',
    );
    await expect(b(page, 'Next Protected cohort decisions page')).toBeEnabled();
    await b(page, 'Next Protected cohort decisions page').click();
    await expect(
        page
            .getByRole('table', { name: 'Cohort decisions', exact: true })
            .locator('tbody tr'),
    ).toHaveCount(1);
    expect(writes(f)).toEqual([]);
});
test('a failed receipt request stays exact while the protected collection advances concurrently', async ({
    page,
}) => {
    const f = await fixture(page);
    f.seed(
        Array.from({ length: 23 }, () => entry(catalog(100), catalog(5000))),
    );
    f.receipts(
        Array.from({ length: 51 }, (_, n) => ({
            id: id(9000 - n),
            year_code: '2024-2025',
            catalog_revision: 1,
            recorded_at: stamp,
        })),
    );
    await b(page, 'Cohort history').click();
    await expect(b(page, 'Next Earlier cohort receipts page')).toBeEnabled();
    const held = f.gate('history');
    f.fault('history', 503);
    await b(page, 'Next Earlier cohort receipts page').click();
    await held.requested;
    await b(page, 'Next Protected cohort decisions page').click();
    await expect(
        b(page, 'Previous Protected cohort decisions page'),
    ).toBeEnabled();
    held.release();
    await b(page, 'Retry Earlier cohort receipts page').click();
    await expect(b(page, 'Refresh Earlier cohort receipts page')).toBeEnabled();
    const reads = historyReads(f).filter((row) => row.data.after);
    expect(reads).toHaveLength(2);
    expect(reads[1].data).toEqual(reads[0].data);
    expect(reads[0].data.cursor).toBeUndefined();
    expect(writes(f)).toEqual([]);
});
test('expired history cursor retains accepted evidence and permits explicit first discovery', async ({
    page,
}) => {
    const f = await fixture(page);
    f.seed(
        Array.from({ length: 12 }, () => entry(catalog(100), catalog(5000))),
    );
    await b(page, 'Cohort history').click();
    f.fault('history', 422);
    await b(page, 'Next Protected cohort decisions page').click();
    await expect(page.locator('#drawer-body')).toContainText(
        'This page is unavailable.',
    );
    await expect(
        page
            .getByRole('table', { name: 'Cohort decisions', exact: true })
            .locator('tbody tr'),
    ).toHaveCount(10);
    await b(page, 'First Protected cohort decisions page').click();
    expect(historyReads(f).at(-1).data.cursor).toBeNull();
});
for (const kind of ['choices', 'journal', 'receipts'])
    test(`${kind} browsing stops after fifty accepted pages`, async ({
        page,
    }) => {
        const f = await fixture(page);
        const title =
            kind === 'choices'
                ? 'Published curricula'
                : kind === 'journal'
                  ? 'Protected cohort decisions'
                  : 'Earlier cohort receipts';
        if (kind === 'choices') {
            f.choices(
                Array.from({ length: 2501 }, (_, n) => catalog(10000 - n)),
            );
            await b(page, 'Review cohort change').click();
        } else {
            if (kind === 'journal')
                f.seed(
                    Array.from({ length: 501 }, () =>
                        entry(catalog(100), catalog(5000)),
                    ),
                );
            else
                f.receipts(
                    Array.from({ length: 2501 }, (_, n) => ({
                        id: id(9000 - n),
                        year_code: '2024-2025',
                        catalog_revision: 1,
                        recorded_at: stamp,
                    })),
                );
            await b(page, 'Cohort history').click();
        }
        for (let n = 0; n < 49; n++) {
            await b(page, `Next ${title} page`).click();
            await expect(b(page, `Refresh ${title} page`)).toBeEnabled();
        }
        await expect(b(page, `Next ${title} page`)).toBeDisabled();
        await expect(page.locator('#drawer-body')).toContainText(
            'This browse reached fifty pages',
        );
        expect(writes(f)).toEqual([]);
    });
for (const phase of ['source', 'choices', 'review', 'commit', 'history'])
    test(`authority loss during ${phase} clears the whole private pane`, async ({
        page,
    }) => {
        const f = await fixture(page);
        if (!['source', 'history'].includes(phase)) await draft(page);
        f.fault(phase, 403, false);
        if (phase === 'source') await b(page, 'Refresh cohort').click();
        else if (phase === 'choices')
            await b(page, 'Next Published curricula page').click();
        else if (phase === 'history') await b(page, 'Cohort history').click();
        else {
            await b(page, 'Review change').click();
            if (phase === 'commit') await b(page, 'Confirm change').click();
        }
        await denied(page);
    });
for (const [name, phase, corrupt] of [
    ['source student', 'source', (value) => ({ ...value, student_id: id(99) })],
    [
        'source pursuit',
        'source',
        (value) => ({ ...value, assignment_id: id(99) }),
    ],
    [
        'choice program',
        'choices',
        (value) => ({ ...value, program_id: id(99) }),
    ],
    [
        'choice duplicate',
        'choices',
        (value) => ({
            ...value,
            items: [value.items[0], value.items[0]],
            next_after: null,
        }),
    ],
    [
        'choice direction',
        'choices',
        (value) => ({ ...value, items: value.items.reverse() }),
    ],
    [
        'preview pursuit',
        'review',
        (value) => ({ ...value, assignment_id: id(99) }),
    ],
    [
        'preview result',
        'review',
        (value) => ({ ...value, after: catalog(4999) }),
    ],
    [
        'receipt operation',
        'commit',
        (value) => ({ ...value, operation_id: id(99) }),
    ],
    [
        'receipt result',
        'commit',
        (value) => ({ ...value, catalog: catalog(4999) }),
    ],
    [
        'receipt version',
        'commit',
        (value) => ({ ...value, binding_version: 99 }),
    ],
    [
        'history cursor',
        'history',
        (value) => ({ ...value, next_cursor: 'x'.repeat(4097) }),
    ],
    [
        'history receipt',
        'history',
        (value) => ({
            ...value,
            earlier_receipts: [
                { year_code: '2024', catalog_revision: -1, recorded_at: stamp },
            ],
        }),
    ],
])
    test(`malformed ${name} fails closed`, async ({ page }) => {
        const f = await fixture(page);
        if (!['source', 'history', 'choices'].includes(phase))
            await draft(page);
        f.damage(phase, corrupt);
        if (phase === 'source') await b(page, 'Refresh cohort').click();
        else if (phase === 'choices')
            await b(page, 'Review cohort change').click();
        else if (phase === 'history') await b(page, 'Cohort history').click();
        else {
            await b(page, 'Review change').click();
            if (phase === 'commit') await b(page, 'Confirm change').click();
        }
        await denied(page);
    });
test('a late chooser cannot replace history or revive a closed task', async ({
    page,
}) => {
    const f = await fixture(page),
        held = f.gate('choices');
    await b(page, 'Review cohort change').click();
    await held.requested;
    await b(page, 'Cohort history').click();
    held.release();
    await expect(
        page.getByRole('heading', { name: 'Cohort history', exact: true }),
    ).toBeVisible();
    await expect(input(page)).toHaveCount(0);
    const source = f.gate('source');
    await b(page, 'Back to cohort draft').click();
    await b(page, 'Refresh cohort').click();
    await source.requested;
    await b(page, 'Close record').click();
    source.release();
    await expect(page.locator('#drawer-body')).toBeEmpty();
    expect(f.errors).toEqual([]);
});
test('keyboard errors comparisons history and accepted state remain accessible at phone width and 200 percent', async ({
    page,
}) => {
    const f = await fixture(page);
    await page.setViewportSize({ width: 320, height: 720 });
    await page.evaluate(() => {
        document.documentElement.style.fontSize = '200%';
    });
    await b(page, 'Review cohort change').click();
    await expect(b(page, 'Next Published curricula page')).toBeEnabled();
    await b(page, 'Review change').click();
    await expect(page.locator('#cohort-error')).toBeFocused();
    await page.locator('#cohort-' + id(5000)).check();
    await input(page).fill(reason);
    for (const stage of ['editor', 'review', 'accepted', 'history']) {
        if (stage === 'review') {
            await b(page, 'Review change').click();
            await expect(
                page.getByRole('heading', {
                    name: 'Confirm cohort change',
                    exact: true,
                }),
            ).toBeFocused();
        }
        if (stage === 'accepted') await b(page, 'Confirm change').click();
        if (stage === 'history') await b(page, 'Cohort history').click();
        const scan = await new AxeBuilder({ page })
            .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa'])
            .analyze();
        expect(
            scan.violations.map((v) => ({
                id: v.id,
                targets: v.nodes.map((n) => n.target),
            })),
        ).toEqual([]);
        expect(
            await page.evaluate(
                () => document.documentElement.scrollWidth <= innerWidth,
            ),
        ).toBe(true);
        await expect(page.locator('#drawer-body img')).toHaveCount(0);
        if (stage === 'review') {
            await page.evaluate(
                () =>
                    new Promise((resolve) =>
                        requestAnimationFrame(() =>
                            requestAnimationFrame(resolve),
                        ),
                    ),
            );
            await page.screenshot({ path: '/tmp/etsis-cohort-review.png' });
        }
    }
    expect(
        f.calls
            .filter((row) => row.data)
            .every((row) => row.csrf === 'fictional-test-token'),
    ).toBe(true);
    expect(
        await page.evaluate(() => localStorage.length + sessionStorage.length),
    ).toBe(0);
    expect(f.errors).toEqual([]);
});
