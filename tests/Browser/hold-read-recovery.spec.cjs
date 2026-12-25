const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const {
    fixture,
    id,
    note,
    facts,
    history,
} = require('./support/hold-read-fixture.cjs');
const b = (page, name) => page.getByRole('button', { name, exact: true }),
    notes = (page) =>
        page.getByRole('region', { name: 'Internal staff notes', exact: true });
const reads = (f, kind) => f.calls.filter((c) => c.path.endsWith(`/${kind}/`));
async function denied(page) {
    await expect(page.locator('#drawer-body')).toContainText(
        'Private workflow details have been cleared',
    );
    await expect(b(page, 'Add staff note')).toHaveCount(0);
    await expect(page.locator('#drawer-body article')).toHaveCount(0);
    await expect(page.locator('#drawer-title')).not.toHaveText(
        'FICTIONAL.READ',
    );
}

test('initial hold-detail failure retries only the read without exposing upstream text or task controls', async ({
    page,
}) => {
    const f = await fixture(page, { openingStatus: 503 });
    await expect(page.locator('#drawer-body')).toContainText(
        'Hold details could not be read',
    );
    await expect(page.locator('#drawer-body')).not.toContainText(
        'Fictional private upstream',
    );
    await expect(b(page, 'Add staff note')).toHaveCount(0);
    await b(page, 'Retry hold details').click();
    await expect(notes(page).locator('article')).toHaveCount(50);
    expect(f.errors).toEqual([]);
});
for (const status of [401, 403, 404])
    test(`initial hold ${status} clears the whole private context`, async ({
        page,
    }) => {
        const f = await fixture(page, { openingStatus: status });
        if (status === 401) await expect(page).toHaveURL(/\/login\//);
        else await denied(page);
        expect(reads(f, 'notes')).toHaveLength(0);
    });
test('detail refresh failure removes old metadata, notes and mutation controls until a successful retry', async ({
    page,
}) => {
    const f = await fixture(page);
    await expect(notes(page).locator('article')).toHaveCount(50);
    f.fault('source', 503);
    await b(page, 'Refresh hold details').click();
    await expect(page.locator('#drawer-body')).toContainText(
        'Hold details could not be read',
    );
    await expect(page.locator('#drawer-body')).not.toContainText(
        'Fictional private note',
    );
    await expect(b(page, 'Add staff note')).toHaveCount(0);
    await b(page, 'Retry hold details').click();
    await expect(notes(page).locator('article')).toHaveCount(50);
});
test('failed next note page preserves the accepted page and retries the exact cursor', async ({
    page,
}) => {
    const f = await fixture(page);
    await expect(notes(page).locator('article')).toHaveCount(50);
    f.fault('notes', 503);
    await b(page, 'Next note page').click();
    await expect(notes(page).locator('article')).toHaveCount(50);
    await expect(notes(page)).toContainText(
        'The accepted page remains displayed',
    );
    await b(page, 'Retry note page').click();
    await expect(notes(page).locator('article')).toHaveCount(1);
    expect(
        reads(f, 'notes')
            .slice(-2)
            .map((c) => c.data.after),
    ).toEqual([id(4951), id(4951)]);
    await b(page, 'Previous note page').click();
    await expect(notes(page).locator('article')).toHaveCount(50);
    await expect.poll(() => reads(f, 'notes').at(-1)?.data.after).toBe('');
});
test('initial note failure has a local retry and leaves independently read hold facts available', async ({
    page,
}) => {
    const f = await fixture(page, { notesStatus: 503 });
    await expect(notes(page)).toContainText(
        'This private page could not be read',
    );
    await expect(b(page, 'Add staff note')).toBeVisible();
    await b(page, 'Retry note page').click();
    await expect(notes(page).locator('article')).toHaveCount(50);
});
for (const phase of ['notes', 'history'])
    test(`${phase} access loss clears metadata, private content and every hold mutation`, async ({
        page,
    }) => {
        const f = await fixture(page);
        if (phase === 'history') {
            await history(page);
            await expect(b(page, 'Refresh history page')).toBeEnabled();
        }
        f.fault(phase, 403);
        await b(
            page,
            phase === 'notes' ? 'Refresh note page' : 'Refresh history page',
        ).click();
        await denied(page);
        await expect(page.locator('#drawer-body')).not.toContainText(
            'Fictional private note',
        );
    });
test('note and history accepted pages survive a deliberate return with fresh authorized reads', async ({
    page,
}) => {
    const f = await fixture(page);
    await b(page, 'Next note page').click();
    await expect(notes(page).locator('article')).toHaveCount(1);
    await history(page);
    await b(page, 'Next history page').click();
    await expect(
        page
            .getByRole('table', { name: 'Retained hold decisions' })
            .locator('tbody tr'),
    ).toHaveCount(20);
    await b(page, 'Back to restriction').click();
    await expect(notes(page).locator('article')).toHaveCount(1);
    await expect.poll(() => reads(f, 'notes').at(-1)?.data.after).toBe(id(4951));
    await history(page);
    await expect.poll(() => reads(f, 'history').at(-1)?.data.cursor).toBe(
        'fictional-cursor-41-20',
    );
});
test('sparse history pages can continue without inventing a selected-hold decision', async ({
    page,
}) => {
    const f = await fixture(page);
    f.sparse();
    await history(page);
    await expect(page.locator('#drawer-body')).toContainText(
        'No changes for this hold on this page',
    );
    await b(page, 'Next history page').click();
    await expect(
        page.getByRole('table', { name: 'Retained hold decisions' }),
    ).toHaveCount(0);
    await expect(b(page, 'Next history page')).toBeEnabled();
    await b(page, 'Next history page').click();
    await expect(
        page
            .getByRole('table', { name: 'Retained hold decisions' })
            .locator('tbody tr'),
    ).toHaveCount(1);
    expect(reads(f, 'history').map((c) => c.data.cursor)).toEqual([
        '',
        'fictional-cursor-41-20',
        'fictional-cursor-41-40',
    ]);
});
test('failed history continuation retries the same opaque cutoff cursor and first-page discovery is explicit', async ({
    page,
}) => {
    const f = await fixture(page);
    await history(page);
    await expect(b(page, 'Next history page')).toBeEnabled();
    f.fault('history', 503);
    await b(page, 'Next history page').click();
    await expect(
        page
            .getByRole('table', { name: 'Retained hold decisions' })
            .locator('tbody tr'),
    ).toHaveCount(20);
    await b(page, 'Retry history page').click();
    expect(
        reads(f, 'history')
            .slice(-2)
            .map((c) => c.data.cursor),
    ).toEqual(['fictional-cursor-41-20', 'fictional-cursor-41-20']);
    f.appendHistory();
    await b(page, 'Back to restriction').click();
    await history(page);
    await expect.poll(() => reads(f, 'history').at(-1)?.data.cursor).toBe(
        'fictional-cursor-41-20',
    );
    await b(page, 'First history page').click();
    await expect.poll(() => reads(f, 'history').at(-1)?.data.cursor).toBe('');
    await b(page, 'Next history page').click();
    await expect.poll(() => reads(f, 'history').at(-1)?.data.cursor).toBe(
        'fictional-cursor-42-20',
    );
});
for (const status of [400, 409, 410, 422])
    test(`unavailable ${status} history cursor permits first-page discovery without repeating a decision`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await history(page);
        await b(page, 'Next history page').click();
        f.fault('history', status);
        await b(page, 'Refresh history page').click();
        await expect(page.locator('#drawer-body')).toContainText(
            'This page or cursor is unavailable',
        );
        await b(page, 'First history page').click();
        await expect.poll(() => reads(f, 'history').at(-1)?.data.cursor).toBe('');
    });
for (const [name, change] of [
    ['hold', (r) => ({ ...r, id: id(99) })],
    ['person', (r) => ({ ...r, person_id: id(99) })],
    ['revision', (r) => ({ ...r, revision: 'unsafe' })],
    [
        'follow-up',
        (r) => ({
            ...r,
            follow_up: {
                assigned_user_id: 'unsafe',
                assignee_name: 'Other colleague',
                follow_up_on: null,
            },
        }),
    ],
])
    test(`changed or malformed ${name} cannot replace the selected private hold`, async ({
        page,
    }) => {
        const f = await fixture(page);
        f.damage('source', change);
        await b(page, 'Refresh hold details').click();
        await denied(page);
    });
for (const [name, change] of [
    [
        'duplicate notes',
        (r) => ({ ...r, items: [r.items[0], r.items[0]], next_after: null }),
    ],
    [
        'oversized notes',
        (r) => ({ ...r, items: Array(51).fill(r.items[0]), next_after: null }),
    ],
    [
        'note order',
        (r) => ({ ...r, items: [r.items[1], r.items[0]], next_after: null }),
    ],
    ['note cursor', (r) => ({ ...r, next_after: id(9999) })],
    [
        'actor',
        (r) => ({
            ...r,
            items: [{ ...r.items[0], actor_id: 'unsafe' }],
            next_after: null,
        }),
    ],
    [
        'timestamp',
        (r) => ({
            ...r,
            items: [{ ...r.items[0], created_at: '2026-02-30T12:00:00Z' }],
            next_after: null,
        }),
    ],
])
    test(`malformed ${name} clears the entire private record`, async ({
        page,
    }) => {
        const f = await fixture(page);
        f.damage('notes', change);
        await b(page, 'Refresh note page').click();
        await denied(page);
    });
for (const [name, change] of [
    [
        'action',
        (r) => ({ ...r, items: [{ ...r.items[0], action: 'raw_event' }] }),
    ],
    [
        'subject',
        (r) => ({
            ...r,
            items: [{ ...r.items[0], facts: { ...facts, person_id: id(99) } }],
        }),
    ],
    ['oversized page', (r) => ({ ...r, items: Array(21).fill(r.items[0]) })],
    ['empty cursor', (r) => ({ ...r, next_cursor: '' })],
    ['unbounded cursor', (r) => ({ ...r, next_cursor: 'x'.repeat(2001) })],
])
    test(`malformed history ${name} clears the private context`, async ({
        page,
    }) => {
        const f = await fixture(page);
        f.damage('history', change);
        await history(page);
        await denied(page);
    });
test('a repeated history cursor cannot loop the private stream browser', async ({
    page,
}) => {
    const f = await fixture(page);
    await history(page);
    await expect(b(page, 'Next history page')).toBeEnabled();
    f.damage('history', (r) => ({
        ...r,
        next_cursor: 'fictional-cursor-41-20',
    }));
    await b(page, 'Next history page').click();
    await denied(page);
});
test('unknown actor names show no account reference and do not invent a personal name', async ({
    page,
}) => {
    const f = await fixture(page);
    f.notes([{ ...note(8000), actor_name: '' }]);
    await b(page, 'Refresh note page').click();
    await expect(notes(page)).toContainText('Unavailable account');
    await expect(notes(page)).not.toContainText('00000008');
    await expect(notes(page).locator('article')).toHaveCount(1);
});
test('closed detail refresh ignores its held successful response and never starts notes', async ({
    page,
}) => {
    const f = await fixture(page);
    const count = reads(f, 'notes').length,
        gate = f.gate('source');
    await b(page, 'Refresh hold details').click();
    await gate.requested;
    await page.locator('#record-drawer [data-bs-dismiss="offcanvas"]').click();
    gate.release();
    await expect(page.locator('#record-drawer')).not.toHaveClass(/show/);
    expect(reads(f, 'notes')).toHaveLength(count);
    expect(f.errors).toEqual([]);
});
test('returning from a held history page retires it and prevents a later denial from clearing fresh details', async ({
    page,
}) => {
    const f = await fixture(page);
    await history(page);
    await expect(b(page, 'Next history page')).toBeEnabled();
    const gate = f.gate('history');
    f.fault('history', 403);
    await b(page, 'Next history page').click();
    await gate.requested;
    await b(page, 'Back to restriction').click();
    await expect(b(page, 'Add staff note')).toBeVisible();
    gate.release();
    await expect(notes(page).locator('article')).toHaveCount(50);
    await expect(page.locator('#drawer-body')).not.toContainText(
        'Private workflow details have been cleared',
    );
    expect(f.errors).toEqual([]);
});
test('reattached old hold task controls cannot reopen a closed private context', async ({
    page,
}) => {
    const f = await fixture(page);
    await page.evaluate(() => {
        window.fictionalRetiredHoldTask = [
            ...document.querySelectorAll('#drawer-body button'),
        ].find((el) => el.textContent === 'Add staff note');
    });
    f.fault('notes', 403);
    await b(page, 'Refresh note page').click();
    await denied(page);
    await page.evaluate(() => {
        document
            .getElementById('drawer-body')
            .append(window.fictionalRetiredHoldTask);
        window.fictionalRetiredHoldTask.click();
        window.fictionalRetiredHoldTask.remove();
        delete window.fictionalRetiredHoldTask;
    });
    await expect(page.getByLabel('Staff note', { exact: true })).toHaveCount(0);
    expect(
        f.calls.filter((c) => c.path === '/sis/ui/operation-id/'),
    ).toHaveLength(0);
    expect(f.errors).toEqual([]);
});
test('curated history supports keyboard paging, literal text, phone/zoom reflow and accessible read status', async ({
    page,
}) => {
    const f = await fixture(page);
    await expect(notes(page).locator('article')).toHaveCount(50);
    await expect(page.locator('#drawer-body b,#drawer-body img')).toHaveCount(
        0,
    );
    await page.setViewportSize({ width: 320, height: 900 });
    const detailScan = await new AxeBuilder({ page })
        .include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa'])
        .analyze();
    expect(detailScan.violations.map((v) => v.id)).toEqual([]);
    await page.screenshot({ path: '/tmp/etsis-hold-details-read-phone.png' });
    await history(page);
    await page.setViewportSize({ width: 320, height: 900 });
    await b(page, 'Next history page').focus();
    await page.keyboard.press('Enter');
    await expect(b(page, 'Previous history page')).toBeEnabled();
    expect(
        await page
            .locator('#drawer-body')
            .evaluate((el) => el.scrollWidth <= el.clientWidth + 1),
    ).toBe(true);
    const scan = await new AxeBuilder({ page })
        .include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa'])
        .analyze();
    expect(scan.violations.map((v) => v.id)).toEqual([]);
    await b(page, 'Refresh history page').scrollIntoViewIfNeeded();
    await page.screenshot({ path: '/tmp/etsis-hold-history-read-phone.png' });
    await page.setViewportSize({ width: 640, height: 900 });
    await page.evaluate(() => {
        document.body.style.zoom = '2';
    });
    expect(
        await page
            .locator('#drawer-body')
            .evaluate((el) => el.scrollWidth <= el.clientWidth + 1),
    ).toBe(true);
    expect(
        f.calls
            .filter((c) => c.data !== null)
            .every((c) => c.csrf === 'fictional-test-token'),
    ).toBe(true);
    expect(
        f.calls.some((c) =>
            /\/(end|handoff|office|append|save)\//.test(c.path),
        ),
    ).toBe(false);
    expect(
        await page.evaluate(() => localStorage.length + sessionStorage.length),
    ).toBe(0);
    expect(f.errors).toEqual([]);
});
test('fifty sparse history pages stop with an explicit bound and first-page discovery remains available', async ({
    page,
}) => {
    const f = await fixture(page);
    f.longHistory();
    await history(page);
    for (let i = 0; i < 49; i++) await b(page, 'Next history page').click();
    await expect(b(page, 'Next history page')).toBeDisabled();
    await expect(page.locator('#drawer-body')).toContainText(
        'This browse reached fifty pages',
    );
    expect(reads(f, 'history')).toHaveLength(50);
    await b(page, 'First history page').click();
    await expect(b(page, 'Next history page')).toBeEnabled();
    await expect.poll(() => reads(f, 'history').at(-1)?.data.cursor).toBe('');
});
test('closing a hold clears saved note/history cursors before the next opening', async ({
    page,
}) => {
    const f = await fixture(page);
    await b(page, 'Next note page').click();
    await expect(notes(page).locator('article')).toHaveCount(1);
    await history(page);
    await b(page, 'Next history page').click();
    await page.locator('#record-drawer [data-bs-dismiss="offcanvas"]').click();
    await expect(page.locator('#record-drawer')).not.toHaveClass(/show/);
    await b(page, 'Review hold').click();
    await expect(notes(page).locator('article')).toHaveCount(50);
    await expect.poll(() => reads(f, 'notes').at(-1)?.data.after).toBe('');
    await history(page);
    await expect(b(page, 'Next history page')).toBeEnabled();
    await expect.poll(() => reads(f, 'history').at(-1)?.data.cursor).toBe('');
});

test('handoff reference lookup retires edited replies and retries only the selected read', async ({ page }) => {
    const f = await fixture(page);
    await history(page);
    const finder = page.getByRole('form', { name: 'Your recorded handoffs' });
    const input = finder.getByLabel('Handoff decision reference');
    await input.fill('invalid');
    await input.press('Enter');
    await expect(input).toHaveAttribute('aria-invalid', 'true');
    expect(reads(f, 'find')).toHaveLength(0);
    const gate = f.gate('find');
    await input.fill(id(51));
    await input.press('Enter');
    await gate.requested;
    await input.fill(id(52));
    const released = page.waitForResponse(r => r.url().endsWith('/handoff/find/'));
    gate.release();
    await released;
    f.fault('find', 404);
    await input.press('Enter');
    await expect(finder).toContainText('No matching handoff');
    f.fault('find', 503);
    await input.press('Enter');
    await expect(finder).toContainText('Try the same reference');
    await input.press('Enter');
    await expect(finder).toContainText('Earlier Library');
    await expect(finder).toContainText(id(52));
    expect(reads(f, 'find').map(r => r.data.operation_id)).toEqual([id(51), id(52), id(52), id(52)]);
    await input.fill('');
    await expect(finder).not.toContainText('Earlier Library');
});

for (const fault of ['denied', 'different hold', 'different operation', 'different current hold']) {
    test('handoff reference clears private history on ' + fault, async ({ page }) => {
        const f = await fixture(page);
        await history(page);
        if (fault === 'denied') f.fault('find', 403);
        else if (fault === 'different current hold') f.damage('find', value => ({
            ...value, current: { ...value.current, id: id(91) },
        }));
        else f.damage('find', value => ({
            ...value, [fault === 'different hold' ? 'id' : 'operation_id']: id(91),
        }));
        const input = page.getByLabel('Handoff decision reference');
        await input.fill(id(51));
        await input.press('Enter');
        await denied(page);
    });
}
