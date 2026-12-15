const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id, row } = require('./support/hold-list-fixture.cjs');
const b = (p, n) => p.getByRole('button', { name: n, exact: true });
const table = (p, student = false) =>
    p.getByRole('table', {
        name: student ? 'Student restrictions' : 'Office hold worklist',
        exact: true,
    });
const reads = (f, student = false) =>
    f.calls.filter(
        (c) =>
            c.path ===
            (student
                ? `/sis/persons/${id(2)}/restrictions/`
                : '/sis/restrictions/queue/'),
    );
async function denied(page, student = false) {
    const target = page.locator(student ? '#drawer-body' : '#hold-queue');
    await expect(target).toContainText(
        student
            ? 'Private student details have been cleared'
            : 'Private office hold results and filters have been cleared',
    );
    await expect(table(page, student)).toHaveCount(0);
    await expect(
        b(page, student ? 'Place a restriction' : 'Place a hold'),
    ).toHaveCount(0);
    if (student) {
        await expect(page.locator('#record-drawer')).not.toContainText(
            'Fictional List Student',
        );
        await expect(page.locator('#drawer-title')).toHaveText(
            'Student holds unavailable',
        );
    }
}
for (const student of [false, true]) {
    const kind = student ? 'restriction' : 'hold',
        phase = student ? 'restriction' : 'queue';
    test(`${kind} initial failure has a local read-only retry`, async ({
        page,
    }) => {
        const f = await fixture(page, { student, openingStatus: 503 });
        await expect(
            page.locator(student ? '#drawer-body' : '#hold-queue'),
        ).toContainText('This private page could not be read');
        await expect(page.locator('#workspace-alert')).toBeHidden();
        await expect(page.locator('body')).not.toContainText(
            'Fictional private upstream list text',
        );
        await b(page, `Retry ${kind} page`).click();
        await expect(table(page, student).locator('tbody tr')).toHaveCount(50);
        expect(reads(f, student).map((c) => c.data.after)).toEqual(['', '']);
    });
    test(`${kind} failed continuation keeps the accepted page and retries the exact requested cursor`, async ({
        page,
    }) => {
        const f = await fixture(page, { student });
        f.fault(phase, 503);
        await b(page, `Next ${kind} page`).click();
        await expect(table(page, student).locator('tbody tr')).toHaveCount(50);
        await expect(
            page.locator(student ? '#drawer-body' : '#hold-queue'),
        ).toContainText('The accepted page remains displayed');
        await b(page, `Retry ${kind} page`).click();
        await expect(table(page, student).locator('tbody tr')).toHaveCount(1);
        expect(
            reads(f, student)
                .slice(-2)
                .map((c) => c.data.after),
        ).toEqual([id(8951), id(8951)]);
        await b(page, `Previous ${kind} page`).click();
        await expect(table(page, student).locator('tbody tr')).toHaveCount(50);
    });
    test(`${kind} return rereads its accepted page and restores the selected hold focus`, async ({
        page,
    }) => {
        const f = await fixture(page, { student });
        await b(page, `Next ${kind} page`).click();
        await expect(table(page, student).locator('tbody tr')).toHaveCount(1);
        await b(page, student ? 'Review restriction' : 'Review hold').click();
        await expect(b(page, 'Refresh hold details')).toBeVisible();
        await b(page, student ? 'Back to student' : 'Back to holds').click();
        await expect(table(page, student).locator('tbody tr')).toHaveCount(1);
        await expect(
            b(page, student ? 'Review restriction' : 'Review hold'),
        ).toBeFocused();
        expect(reads(f, student).at(-1).data.after).toBe(id(8951));
    });
    for (const status of [401, 403, 404])
        test(`${kind} ${status} clears private rows, actions and parent context`, async ({
            page,
        }) => {
            const f = await fixture(page, { student });
            f.fault(phase, status);
            await b(page, `Refresh ${kind} page`).click();
            if (status === 401) await expect(page).toHaveURL(/\/login\//);
            else await denied(page, student);
        });
    for (const [name, corrupt] of [
        ['duplicate rows', (r) => ({ ...r, items: [r.items[0], r.items[0]] })],
        ['ascending rows', (r) => ({ ...r, items: [...r.items].reverse() })],
        ['oversized pages', (r) => ({ ...r, items: [...r.items, row(8950)] })],
        [
            'inconsistent state',
            (r) => ({
                ...r,
                items: [{ ...r.items[0], state: 'ended' }],
                next_after: null,
            }),
        ],
        [
            'malformed continuation',
            (r) => ({ ...r, next_after: 'private-invalid-cursor' }),
        ],
        ['unbound continuation', (r) => ({ ...r, next_after: id(1) })],
    ])
        test(`${kind} rejects ${name} before displaying a partial page`, async ({
            page,
        }) => {
            const f = await fixture(page, { student });
            f.damage(phase, corrupt);
            await b(page, `Refresh ${kind} page`).click();
            await denied(page, student);
        });
    test(`${kind} cursor refusal offers exact retry and explicit first-page discovery`, async ({
        page,
    }) => {
        const f = await fixture(page, { student });
        await b(page, `Next ${kind} page`).click();
        f.fault(phase, 410);
        await b(page, `Refresh ${kind} page`).click();
        await expect(
            page.locator(student ? '#drawer-body' : '#hold-queue'),
        ).toContainText('This page or cursor is unavailable');
        await b(page, `First ${kind} page`).click();
        await expect(table(page, student).locator('tbody tr')).toHaveCount(50);
        expect(reads(f, student).at(-1).data.after).toBe('');
    });
}
test('student restriction pages reject another person and clear the whole profile', async ({
    page,
}) => {
    const f = await fixture(page, { student: true });
    f.damage('restriction', (r) => ({
        ...r,
        items: [{ ...r.items[0], person_id: id(88) }],
        next_after: null,
    }));
    await b(page, 'Refresh restriction page').click();
    await denied(page, true);
});
test('office filters and raw draft survive a return while exact retries use submitted filters', async ({
    page,
}) => {
    const f = await fixture(page);
    await page
        .getByRole('searchbox', { name: 'Find office holds' })
        .fill('  Fictional  ');
    await page
        .getByRole('combobox', { name: 'Assignment filter' })
        .selectOption('unassigned');
    await b(page, 'Find holds').click();
    await expect(b(page, 'Next hold page')).toBeEnabled();
    await b(page, 'Next hold page').click();
    await expect(table(page).locator('tbody tr')).toHaveCount(1);
    await page
        .getByRole('searchbox', { name: 'Find office holds' })
        .fill('Unsubmitted draft');
    await b(page, 'Review hold').click();
    await b(page, 'Back to holds').click();
    await expect(table(page).locator('tbody tr')).toHaveCount(1);
    await expect(
        page.getByRole('searchbox', { name: 'Find office holds' }),
    ).toHaveValue('Unsubmitted draft');
    await expect(
        page.getByRole('combobox', { name: 'Assignment filter' }),
    ).toHaveValue('unassigned');
    expect(reads(f).at(-1).data).toEqual({
        search: 'Fictional',
        assignment: 'unassigned',
        due: false,
        after: id(8951),
    });
    await expect(b(page, 'Review hold')).toBeFocused();
    f.fault('queue', 503);
    await b(page, 'Refresh hold page').click();
    await b(page, 'Retry hold page').click();
    expect(
        reads(f)
            .slice(-2)
            .map((c) => c.data),
    ).toEqual([reads(f).at(-1).data, reads(f).at(-1).data]);
});
test('a superseded successful search cannot restore cleared private results after a newer denial', async ({
    page,
}) => {
    const f = await fixture(page);
    const gate = f.gate('queue');
    await page
        .getByRole('searchbox', { name: 'Find office holds' })
        .fill('Fictional');
    await b(page, 'Find holds').click();
    await gate.requested;
    f.fault('queue', 403);
    await page
        .getByRole('searchbox', { name: 'Find office holds' })
        .fill('Different');
    await b(page, 'Find holds').click();
    await denied(page);
    gate.release();
    await expect(table(page)).toHaveCount(0);
    expect(f.errors).toEqual([]);
});
test('changed filter submission retires an older denied page instead of clearing newer accepted results', async ({
    page,
}) => {
    const f = await fixture(page);
    const gate = f.gate('queue');
    f.fault('queue', 403);
    await b(page, 'Refresh hold page').click();
    await gate.requested;
    await page
        .getByRole('searchbox', { name: 'Find office holds' })
        .fill('Fictional');
    await b(page, 'Find holds').click();
    await expect(table(page).locator('tbody tr')).toHaveCount(50);
    gate.release();
    await expect(table(page).locator('tbody tr')).toHaveCount(50);
    expect(f.errors).toEqual([]);
});
test('due and assignment filters stay explicit and a missing assigned name never becomes unassigned', async ({
    page,
}) => {
    const f = await fixture(page);
    f.rows([
        {
            ...row(9000),
            assigned_user_id: id(8),
            assignee_name: '',
            follow_up_on: '2026-08-10',
        },
    ]);
    await page
        .getByRole('combobox', { name: 'Assignment filter' })
        .selectOption('mine');
    await page.getByLabel('Due today or earlier', { exact: true }).check();
    await b(page, 'Find holds').click();
    await expect(table(page)).toContainText('Colleague name unavailable');
    expect(reads(f).at(-1).data).toMatchObject({
        assignment: 'mine',
        due: true,
        after: '',
    });
});
test('server rows inconsistent with explicit due/unassigned filters fail closed', async ({
    page,
}) => {
    const f = await fixture(page);
    await page
        .getByRole('combobox', { name: 'Assignment filter' })
        .selectOption('unassigned');
    await page.getByLabel('Due today or earlier', { exact: true }).check();
    f.damage('queue', () => ({
        items: [
            {
                ...row(9000),
                assigned_user_id: id(8),
                assignee_name: 'Fictional Staff',
                follow_up_on: '2026-08-11',
            },
        ],
        next_after: null,
    }));
    await b(page, 'Find holds').click();
    await denied(page);
});
test('search validation is associated, counts Unicode characters and preserves the draft', async ({
    page,
}) => {
    const f = await fixture(page),
        search = page.getByRole('searchbox', { name: 'Find office holds' });
    await search.fill('F'.repeat(81));
    const count = reads(f).length;
    await b(page, 'Find holds').click();
    await expect(search).toHaveAttribute('aria-invalid', 'true');
    await expect(page.locator('#hold-search-error')).toBeFocused();
    await expect(search).toHaveValue('F'.repeat(81));
    expect(reads(f)).toHaveLength(count);
    await search.fill('😀'.repeat(80));
    await b(page, 'Find holds').click();
    await expect(search).not.toHaveAttribute('aria-invalid');
    expect(reads(f).at(-1).data.search).toBe('😀'.repeat(80));
});
test('return from a hold that left the current filters explains absence without jumping pages', async ({
    page,
}) => {
    const f = await fixture(page);
    await page
        .getByRole('combobox', { name: 'Assignment filter' })
        .selectOption('unassigned');
    await b(page, 'Find holds').click();
    await expect(b(page, 'Next hold page')).toBeEnabled();
    await b(page, 'Next hold page').click();
    await expect(table(page).locator('tbody tr')).toHaveCount(1);
    await b(page, 'Review hold').click();
    f.rows(Array.from({ length: 50 }, (_, i) => row(9000 - i)));
    await b(page, 'Back to holds').click();
    await expect(table(page)).toHaveCount(0);
    await expect(page.locator('#hold-queue')).toContainText(
        'The selected hold is not on this page under current filters and access',
    );
    expect(reads(f).at(-1).data.after).toBe(id(8951));
});
test('closing a student list retires the pending reply and forgets accepted cursors', async ({
    page,
}) => {
    const f = await fixture(page, { student: true });
    await b(page, 'Next restriction page').click();
    const gate = f.gate('restriction');
    await b(page, 'Refresh restriction page').click();
    await gate.requested;
    await page.locator('#record-drawer [data-bs-dismiss="offcanvas"]').click();
    await expect(page.locator('#record-drawer')).not.toHaveClass(/show/);
    gate.release();
    await b(page, 'Fictional List Student').click();
    await expect(table(page, true).locator('tbody tr')).toHaveCount(50);
    expect(reads(f, true).at(-1).data.after).toBe('');
});
test('workspace navigation retires a pending office page and clears saved filters', async ({
    page,
}) => {
    const f = await fixture(page);
    const gate = f.gate('queue');
    await b(page, 'Refresh hold page').click();
    await gate.requested;
    await page.locator('[data-workspace="overview"]').first().click();
    gate.release();
    await page.locator('[data-workspace="holds"]').first().click();
    await expect(table(page).locator('tbody tr')).toHaveCount(50);
    await expect(
        page.getByRole('searchbox', { name: 'Find office holds' }),
    ).toHaveValue('');
    expect(reads(f).at(-1).data.after).toBe('');
});
test('retired row and placement controls remain inert when reattached after denial', async ({
    page,
}) => {
    const f = await fixture(page);
    await page.evaluate(() => {
        window.fictionalListControls = [
            ...document.querySelectorAll('#hold-queue button'),
        ].filter((el) =>
            ['Review hold', 'Place a hold'].includes(el.textContent),
        );
    });
    f.fault('queue', 403);
    await b(page, 'Refresh hold page').click();
    await denied(page);
    const count = f.calls.filter(
        (c) =>
            c.path.startsWith('/sis/restrictions/') ||
            c.path === '/sis/offices/' ||
            c.path === '/sis/ui/operation-id/',
    ).length;
    await page.evaluate(() => {
        for (const el of window.fictionalListControls) {
            document.getElementById('hold-queue').append(el);
            el.disabled = false;
            el.click();
        }
    });
    expect(
        f.calls.filter(
            (c) =>
                c.path.startsWith('/sis/restrictions/') ||
                c.path === '/sis/offices/' ||
                c.path === '/sis/ui/operation-id/',
        ),
    ).toHaveLength(count);
    await expect(page.locator('#record-drawer')).not.toHaveClass(/show/);
});
test('fifty keyset pages have a visible bound and explicit current discovery', async ({
    page,
}) => {
    const f = await fixture(page);
    f.rows(Array.from({ length: 2501 }, (_, i) => row(9000 - i)));
    await b(page, 'Refresh hold page').click();
    for (let i = 0; i < 49; i++) await b(page, 'Next hold page').click();
    await expect(b(page, 'Next hold page')).toBeDisabled();
    await expect(page.locator('#hold-queue')).toContainText(
        'This browse reached fifty pages',
    );
    await b(page, 'First hold page').click();
    await expect(b(page, 'Previous hold page')).toBeDisabled();
    await expect(b(page, 'Next hold page')).toBeEnabled();
});
for (const student of [false, true])
    test(`${student ? 'student' : 'office'} list supports keyboard, literal rendering, phone/zoom reflow and private transport`, async ({
        page,
    }) => {
        const f = await fixture(page, { student });
        await page.setViewportSize({ width: 320, height: 900 });
        const scope = student ? '#record-drawer' : '#hold-queue';
        await expect(page.locator(scope + ' b,' + scope + ' img')).toHaveCount(
            0,
        );
        const scan = await new AxeBuilder({ page })
            .include(scope)
            .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa'])
            .analyze();
        expect(
            scan.violations.map((v) => ({
                id: v.id,
                nodes: v.nodes.map((n) => n.target),
            })),
        ).toEqual([]);
        await b(
            page,
            student ? 'Next restriction page' : 'Next hold page',
        ).focus();
        await page.keyboard.press('Enter');
        await expect(table(page, student).locator('tbody tr')).toHaveCount(1);
        expect(
            await page.evaluate(
                () => document.documentElement.scrollWidth <= innerWidth,
            ),
        ).toBe(true);
        await page.screenshot({
            path: `/tmp/etsis-hold-${student ? 'student' : 'office'}-list-phone.png`,
        });
        await page.evaluate(() => (document.documentElement.style.zoom = '2'));
        expect(
            await page.evaluate(
                () => document.documentElement.scrollWidth <= innerWidth,
            ),
        ).toBe(true);
        expect(
            f.calls
                .filter((c) => c.method !== 'GET')
                .every((c) => c.csrf === 'fictional-test-token'),
        ).toBe(true);
        expect(
            f.calls.every(
                (c) =>
                    !c.path.endsWith('/append/') &&
                    !c.path.endsWith('/end/') &&
                    c.path !== '/sis/ui/operation-id/',
            ),
        ).toBe(true);
        expect(
            await page.evaluate(
                () => localStorage.length + sessionStorage.length,
            ),
        ).toBe(0);
        expect(f.errors).toEqual([]);
    });

test('a retired row action cannot be reattached to a newly accepted page', async ({
    page,
}) => {
    const f = await fixture(page);
    await page.evaluate(() => {
        window.fictionalOldHoldRow = [
            ...document.querySelectorAll('#hold-queue button'),
        ].find((el) => el.textContent === 'Review hold');
    });
    await b(page, 'Next hold page').click();
    await expect(table(page).locator('tbody tr')).toHaveCount(1);
    const count = f.calls.filter(
        (c) =>
            c.path.startsWith('/sis/restrictions/') ||
            c.path === '/sis/offices/' ||
            c.path === '/sis/ui/operation-id/',
    ).length;
    await page.evaluate(() => {
        const target = document.querySelector(
            '#hold-queue tbody td:last-child',
        );
        target.append(window.fictionalOldHoldRow);
        window.fictionalOldHoldRow.disabled = false;
        window.fictionalOldHoldRow.click();
    });
    expect(
        f.calls.filter(
            (c) =>
                c.path.startsWith('/sis/restrictions/') ||
                c.path === '/sis/offices/' ||
                c.path === '/sis/ui/operation-id/',
        ),
    ).toHaveLength(count);
    await expect(page.locator('#record-drawer')).not.toHaveClass(/show/);
});
test('student placement retained outside a denied parent cannot reopen a private task', async ({
    page,
}) => {
    const f = await fixture(page, { student: true });
    await page.evaluate(() => {
        window.fictionalOldPlacement = [
            ...document.querySelectorAll('#drawer-body button'),
        ].find((el) => el.textContent === 'Place a restriction');
    });
    f.fault('restriction', 403);
    await b(page, 'Refresh restriction page').click();
    await denied(page, true);
    const count = f.calls.filter(
        (c) =>
            c.path.startsWith('/sis/restrictions/') ||
            c.path === '/sis/offices/' ||
            c.path === '/sis/ui/operation-id/',
    ).length;
    await page.evaluate(() => {
        document
            .getElementById('drawer-body')
            .append(window.fictionalOldPlacement);
        window.fictionalOldPlacement.disabled = false;
        window.fictionalOldPlacement.click();
    });
    expect(
        f.calls.filter(
            (c) =>
                c.path.startsWith('/sis/restrictions/') ||
                c.path === '/sis/offices/' ||
                c.path === '/sis/ui/operation-id/',
        ),
    ).toHaveLength(count);
    await expect(b(page, 'Place restriction')).toHaveCount(0);
});
test('control characters in a search are refused without submitting or losing the draft', async ({
    page,
}) => {
    const f = await fixture(page),
        search = page.getByRole('searchbox', { name: 'Find office holds' });
    await search.fill('Fictional\tStudent');
    const count = reads(f).length;
    await b(page, 'Find holds').click();
    await expect(search).toHaveAttribute('aria-invalid', 'true');
    await expect(search).toHaveValue('Fictional\tStudent');
    expect(reads(f)).toHaveLength(count);
});

for (const student of [undefined, id(54)]) {
    test(`a ${student ? 'different' : 'missing'} student on hold detail cannot replace the queue identity`, async ({ page }) => {
        const f = await fixture(page);
        f.rows([{ ...row(77), student_id: id(1) }]);
        await b(page, 'Refresh hold page').click();
        await expect(table(page).locator('tbody tr')).toHaveCount(1);
        f.damage('detail', result => ({ ...result, student_id: student }));
        await b(page, 'Review hold').click();
        const drawer = page.locator('#drawer-body');
        await expect(drawer).toContainText('Private workflow details have been cleared');
        await expect(drawer).not.toContainText('FIC.77');
        await expect(b(page, 'Add staff note')).toHaveCount(0);
        expect(f.calls.filter(call => call.path.endsWith('/directory-privacy/'))).toHaveLength(0);
    });
}
