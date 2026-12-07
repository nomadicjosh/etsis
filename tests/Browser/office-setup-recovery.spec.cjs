const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id, member } = require('./support/office-setup-fixture.cjs');
const b = (p, n) => p.getByRole('button', { name: n, exact: true });
const delegates = (p) =>
    p.getByRole('list', { name: 'Office delegates', exact: true });
const saves = (f) => f.calls.filter((c) => c.path.endsWith('/save/'));
async function denied(page) {
    await expect(page.locator('#drawer-body')).toContainText(
        'Private workflow details have been cleared',
    );
    await expect(page.locator('#drawer-body input')).toHaveCount(0);
    await expect(delegates(page)).toHaveCount(0);
}
async function officeDraft(page, f) {
    await f.editOffice();
    await page
        .getByLabel('Office name', { exact: true })
        .fill('  Fictional revised office  ');
    await page.getByLabel('Active office', { exact: true }).uncheck();
}
async function delegateDraft(page, f) {
    await f.editDelegate();
    await page
        .getByLabel('Delegation ends', { exact: true })
        .fill('2026-08-20');
    await page.getByLabel('Enable this delegation', { exact: true }).uncheck();
}

test('office library retries a temporary read locally without revealing upstream text', async ({
    page,
}) => {
    const f = await fixture(page, { openingStatus: 503 });
    await expect(page.locator('#drawer-body')).toContainText(
        'Offices could not be read',
    );
    await expect(page.locator('#drawer-body')).not.toContainText(
        'Fictional private upstream',
    );
    await b(page, 'Retry office list').click();
    await expect(
        page.getByRole('list', { name: 'Institution offices' }),
    ).toBeVisible();
    expect(saves(f)).toEqual([]);
});
for (const status of [401, 403, 404])
    test(`office library ${status} clears all private setup facts`, async ({
        page,
    }) => {
        const f = await fixture(page);
        f.fault('offices', status);
        await b(page, 'Refresh offices').click();
        if (status === 401) await expect(page).toHaveURL(/\/login\//);
        else await denied(page);
    });
test('nonadministrative office choices remain read-only', async ({ page }) => {
    const f = await fixture(page);
    f.damage('offices', (r) => ({ ...r, can_administer: false }));
    await b(page, 'Refresh offices').click();
    await expect(b(page, 'Add office')).toHaveCount(0);
    await expect(b(page, 'Manage delegates')).toHaveCount(0);
    await expect(
        page.getByRole('list', { name: 'Institution offices' }),
    ).toBeVisible();
});
test('office creation request-identity failure has a read retry and never submits a configuration', async ({
    page,
}) => {
    const f = await fixture(page);
    f.fault('operation', 503);
    await b(page, 'Add office').click();
    await expect(page.locator('#drawer-body')).toContainText(
        'Configuration could not be read',
    );
    await b(page, 'Retry configuration read').click();
    await expect(page.getByLabel('Office code', { exact: true })).toHaveValue(
        '',
    );
    expect(saves(f)).toEqual([]);
});
test('unknown office result retains exact draft and compares later configuration without resending or inventing acknowledgement', async ({
    page,
}) => {
    const f = await fixture(page);
    await officeDraft(page, f);
    f.fault('officeSave', 503);
    await b(page, 'Save office').click();
    await expect(page.locator('#drawer-body')).toContainText(
        'result is unknown',
    );
    await expect(page.getByLabel('Office name', { exact: true })).toHaveValue(
        '  Fictional revised office  ',
    );
    await expect(b(page, 'Save office')).toBeDisabled();
    f.officePatch({ name: 'Fictional later responsible office', active: 1 });
    await b(page, 'Compare current configuration').click();
    await expect(
        page.getByRole('region', { name: 'Current access configuration' }),
    ).toContainText('Fictional later responsible office');
    await expect(
        page.getByRole('region', { name: 'Your configuration proposal' }),
    ).toContainText('Fictional revised office');
    await expect(
        page.getByRole('region', { name: 'Acknowledged configuration' }),
    ).toHaveCount(0);
    expect(saves(f)).toHaveLength(1);
    await b(page, 'Resume configuration draft').click();
    await expect(page.getByLabel('Office name', { exact: true })).toHaveValue(
        '  Fictional revised office  ',
    );
    await expect(
        page.getByLabel('Active office', { exact: true }),
    ).not.toBeChecked();
    await expect(b(page, 'Save office')).toBeDisabled();
});
test('uncommitted unknown office save needs explicit source adoption before another ordinary save', async ({
    page,
}) => {
    const f = await fixture(page);
    await officeDraft(page, f);
    f.fault('officeSave', 503, false);
    await b(page, 'Save office').click();
    await b(page, 'Compare current configuration').click();
    await b(page, 'Use current source and keep my draft').click();
    await expect(page.getByLabel('Office code', { exact: true })).toBeFocused();
    await expect(page.getByLabel('Office name', { exact: true })).toHaveValue(
        '  Fictional revised office  ',
    );
    await b(page, 'Save office').click();
    await expect(
        page.getByRole('list', { name: 'Institution offices' }),
    ).toContainText('Fictional revised office');
    expect(saves(f)).toHaveLength(2);
    expect(saves(f).map((c) => c.data.revision)).toEqual([2, 2]);
});
test('matching current values after an unknown creation never acknowledge or recreate that office', async ({
    page,
}) => {
    const f = await fixture(page);
    await b(page, 'Add office').click();
    await page.getByLabel('Office code', { exact: true }).fill('NEW');
    await page
        .getByLabel('Office name', { exact: true })
        .fill('Fictional new office');
    f.fault('officeSave', 503);
    await b(page, 'Create office').click();
    await b(page, 'Compare current configuration').click();
    await expect(
        page.getByRole('region', { name: 'Acknowledged configuration' }),
    ).toHaveCount(0);
    await b(page, 'Use current source and keep my draft').click();
    await expect(b(page, 'Save office')).toBeDisabled();
    expect(saves(f)).toHaveLength(1);
});
for (const kind of ['office', 'delegate']) {
    const phase = kind === 'office' ? 'officeSave' : 'delegationSave',
        save = kind === 'office' ? 'Save office' : 'Save office delegation';
    test(`${kind} definite refusal keeps fields but requires a current comparison`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await (kind === 'office'
            ? officeDraft(page, f)
            : delegateDraft(page, f));
        f.fault(phase, 422);
        await b(page, save).click();
        await expect(page.locator('#drawer-body')).toContainText(
            'save was refused',
        );
        await expect(b(page, save)).toBeDisabled();
        await b(page, 'Compare current configuration').click();
        await b(page, 'Use current source and keep my draft').click();
        if (kind === 'office')
            await expect(
                page.getByLabel('Office name', { exact: true }),
            ).toHaveValue('  Fictional revised office  ');
        else {
            await expect(
                page.getByLabel('Delegation ends', { exact: true }),
            ).toHaveValue('2026-08-20');
            await expect(
                page.getByLabel('Enable this delegation', { exact: true }),
            ).not.toBeChecked();
        }
        await expect(b(page, save)).toBeEnabled();
    });
    test(`${kind} known acknowledgement survives a failed current read and retries only reads`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await (kind === 'office'
            ? officeDraft(page, f)
            : delegateDraft(page, f));
        const gate = f.gate(phase);
        await b(page, save).click();
        await gate.requested;
        f.fault(kind === 'office' ? 'offices' : 'source', 503);
        gate.release();
        await expect(
            page.getByRole('region', { name: 'Acknowledged configuration' }),
        ).toBeVisible();
        await expect(page.locator('#drawer-body')).toContainText(
            'Configuration could not be read',
        );
        await b(page, 'Retry configuration read').click();
        await expect(
            page.getByRole('list', {
                name:
                    kind === 'office'
                        ? 'Institution offices'
                        : 'Office delegates',
                exact: true,
            }),
        ).toBeVisible();
        expect(saves(f)).toHaveLength(1);
    });
    test(`${kind} pending save locks fields and ordinary closing until its response arrives`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await (kind === 'office'
            ? officeDraft(page, f)
            : delegateDraft(page, f));
        const gate = f.gate(phase);
        await b(page, save).click();
        await gate.requested;
        await expect(page.locator('#drawer-body input').first()).toBeDisabled();
        await page
            .getByRole('button', { name: 'Close record', exact: true })
            .click();
        await expect(page.locator('#record-drawer')).toHaveClass(/show/);
        gate.release();
        await expect(
            page.getByRole('list', {
                name:
                    kind === 'office'
                        ? 'Institution offices'
                        : 'Office delegates',
                exact: true,
            }),
        ).toBeVisible();
        expect(saves(f)).toHaveLength(1);
    });
}
test('a later delegation revocation survives uncertain-save comparison until explicit adoption', async ({
    page,
}) => {
    const f = await fixture(page);
    await delegateDraft(page, f);
    f.fault('delegationSave', 503);
    await b(page, 'Save office delegation').click();
    f.memberPatch(id(200), { active: 0, ends_on: '2026-08-09' });
    await b(page, 'Compare current configuration').click();
    await expect(
        page.getByRole('region', { name: 'Current access configuration' }),
    ).toContainText('2026-08-09');
    await expect(
        page.getByRole('region', { name: 'Your configuration proposal' }),
    ).toContainText('2026-08-20');
    await expect(
        page.getByRole('region', { name: 'Acknowledged configuration' }),
    ).toHaveCount(0);
    expect(saves(f)).toHaveLength(1);
    await b(page, 'Use current configuration').click();
    await expect(
        page.getByLabel('Delegation ends', { exact: true }),
    ).toHaveValue('2026-08-09');
    await expect(b(page, 'Save office delegation')).toBeDisabled();
});
test('disabled account configuration is inspectable and cannot author a save', async ({
    page,
}) => {
    const f = await fixture(page);
    f.enabled(false);
    await f.editDelegate();
    await expect(page.locator('#drawer-body')).toContainText(
        'This account is unavailable',
    );
    await page
        .getByLabel('Delegation ends', { exact: true })
        .fill('2026-08-11');
    await expect(b(page, 'Save office delegation')).toBeDisabled();
    expect(saves(f)).toEqual([]);
});
test('date and code errors stay associated with the retained proposal', async ({
    page,
}) => {
    const f = await fixture(page);
    await officeDraft(page, f);
    await page.getByLabel('Office code', { exact: true }).fill('invalid code');
    await b(page, 'Save office').click();
    await expect(
        page.getByLabel('Office code', { exact: true }),
    ).toHaveAttribute('aria-invalid', 'true');
    await expect(page.locator('#office-configuration-errors')).toBeFocused();
    expect(saves(f)).toEqual([]);
    await b(page, 'Back to offices').click();
    await f.editDelegate();
    await page
        .getByLabel('Delegation ends', { exact: true })
        .fill('2026-07-01');
    await b(page, 'Save office delegation').click();
    await expect(
        page.getByLabel('Delegation ends', { exact: true }),
    ).toHaveAttribute('aria-invalid', 'true');
    await expect(
        page.getByLabel('Delegation ends', { exact: true }),
    ).toHaveValue('2026-07-01');
});
for (const status of [401, 403, 404])
    test(`configuration ${status} clears drafts and retires old inputs`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await officeDraft(page, f);
        f.fault('officeSave', status);
        await b(page, 'Save office').click();
        if (status === 401) await expect(page).toHaveURL(/\/login\//);
        else await denied(page);
    });
test('failed delegate continuation retains its accepted page and retries the exact ascending cursor', async ({
    page,
}) => {
    const f = await fixture(page);
    await f.manage();
    await expect(delegates(page).locator('li')).toHaveCount(50);
    f.fault('delegates', 503);
    await b(page, 'Next delegate page').click();
    await expect(delegates(page).locator('li')).toHaveCount(50);
    await b(page, 'Retry delegate page').click();
    await expect(delegates(page).locator('li')).toHaveCount(1);
    const reads = f.calls.filter((c) => c.path.endsWith('/delegates/'));
    expect(reads.slice(-2).map((c) => c.data.after)).toEqual([
        id(149),
        id(149),
    ]);
    await b(page, 'Edit delegation').click();
    await b(page, 'Back to office delegates').click();
    await expect(delegates(page).locator('li')).toHaveCount(1);
});
for (const [label, corrupt] of [
    ['wrong office', (r) => ({ ...r, office: { ...r.office, id: id(99) } })],
    ['wrong user', (r) => ({ ...r, user_id: id(99) })],
    [
        'wrong relationship',
        (r) => ({ ...r, delegation: { ...r.delegation, user_id: id(99) } }),
    ],
    [
        'invalid date',
        (r) => ({
            ...r,
            delegation: { ...r.delegation, ends_on: '2026-02-30' },
        }),
    ],
])
    test(`delegation source rejects ${label} before exposing an editor`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await f.manage();
        f.damage('source', corrupt);
        await b(page, 'Edit delegation').first().click();
        await denied(page);
    });
for (const [label, corrupt] of [
    ['duplicate delegate', (r) => ({ ...r, items: [r.items[0], r.items[0]] })],
    [
        'descending delegate rows',
        (r) => ({ ...r, items: [...r.items].reverse() }),
    ],
    [
        'foreign office row',
        (r) => ({
            ...r,
            items: [{ ...r.items[0], office_id: id(99) }],
            next_after: null,
        }),
    ],
    ['repeated cursor', (r) => ({ ...r, next_after: id(1) })],
])
    test(`delegate pages reject ${label} and clear context`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await f.manage();
        await expect(delegates(page)).toBeVisible();
        f.damage('delegates', corrupt);
        await b(page, 'Refresh delegate page').click();
        await denied(page);
    });
test('account search retries the captured raw query and never submits delegation', async ({
    page,
}) => {
    const f = await fixture(page);
    await f.manage();
    await b(page, 'Add delegate').click();
    await page
        .getByRole('searchbox', { name: 'Find an enabled account' })
        .fill('  Jamie Example  ');
    f.fault('accounts', 503);
    await b(page, 'Search people').click();
    await expect(
        page.getByRole('searchbox', { name: 'Find an enabled account' }),
    ).toHaveValue('  Jamie Example  ');
    await b(page, 'Retry account search').click();
    await expect(b(page, 'Jamie Example · P-JAMIE')).toBeVisible();
    expect(
        f.calls
            .filter((c) => c.path === '/sis/offices/accounts/')
            .map((c) => c.data.search),
    ).toEqual(['Jamie Example', 'Jamie Example']);
    expect(saves(f)).toEqual([]);
});
test('editing a query retires an earlier successful account lookup before a newer denial', async ({
    page,
}) => {
    const f = await fixture(page);
    await f.manage();
    await b(page, 'Add delegate').click();
    const input = page.getByRole('searchbox', {
        name: 'Find an enabled account',
    });
    await input.fill('Jamie');
    const gate = f.gate('accounts');
    await b(page, 'Search people').click();
    await gate.requested;
    await input.fill('Different');
    f.fault('accounts', 403);
    await b(page, 'Search people').click();
    await denied(page);
    gate.release();
    await expect(b(page, 'Jamie Example · P-JAMIE')).toHaveCount(0);
});
for (const [label, corrupt] of [
    ['duplicate accounts', (r) => ({ items: [r.items[0], r.items[0]] })],
    [
        'missing canonical person',
        (r) => ({ items: [{ ...r.items[0], id: null }] }),
    ],
    [
        'too many accounts',
        (r) => ({
            items: Array.from({ length: 26 }, (_, i) => ({
                ...r.items[0],
                id: id(600 + i),
                owner_user_id: id(700 + i),
            })),
        }),
    ],
])
    test(`account lookup rejects ${label}`, async ({ page }) => {
        const f = await fixture(page);
        await f.manage();
        await b(page, 'Add delegate').click();
        f.damage('accounts', corrupt);
        await page
            .getByRole('searchbox', { name: 'Find an enabled account' })
            .fill('Jamie');
        await b(page, 'Search people').click();
        await denied(page);
    });
test('choosing an existing delegate loads the retained dates and revision rather than resetting access', async ({
    page,
}) => {
    const f = await fixture(page);
    f.accounts([
        {
            id: id(502),
            owner_user_id: id(200),
            given_name: 'Fictional',
            family_name: 'Colleague',
            institutional_id: null,
        },
    ]);
    await f.manage();
    await b(page, 'Add delegate').click();
    await page
        .getByRole('searchbox', { name: 'Find an enabled account' })
        .fill('Fictional');
    await b(page, 'Search people').click();
    await b(page, 'Fictional Colleague').click();
    await expect(
        page.getByLabel('Delegation starts', { exact: true }),
    ).toHaveValue('2026-08-01');
    await expect(b(page, 'Save office delegation')).toBeDisabled();
    expect(saves(f)).toEqual([]);
});
test('closed configuration reads and reattached old save inputs cannot repopulate or submit', async ({
    page,
}) => {
    const f = await fixture(page);
    await officeDraft(page, f);
    await page.evaluate(() => {
        window.fictionalOldConfiguration =
            document.querySelector('#drawer-body form');
    });
    const gate = f.gate('offices');
    await b(page, 'Compare current configuration').click();
    await gate.requested;
    await page
        .getByRole('button', { name: 'Close record', exact: true })
        .click();
    await expect(page.locator('#record-drawer')).not.toHaveClass(/show/);
    gate.release();
    await f.open();
    await page.evaluate(() => {
        document
            .getElementById('drawer-body')
            .append(window.fictionalOldConfiguration);
        window.fictionalOldConfiguration.dispatchEvent(
            new Event('submit', { cancelable: true }),
        );
    });
    expect(saves(f)).toEqual([]);
});
test('fifty delegate pages stop explicitly and first-page discovery remains available', async ({
    page,
}) => {
    const f = await fixture(page);
    f.setMembers(Array.from({ length: 2501 }, (_, i) => member(i)));
    await f.manage();
    for (let i = 0; i < 49; i++) await b(page, 'Next delegate page').click();
    await expect(b(page, 'Next delegate page')).toBeDisabled();
    await expect(page.locator('#drawer-body')).toContainText(
        'This browse reached fifty pages',
    );
    await b(page, 'First delegate page').click();
    await expect(b(page, 'Previous delegate page')).toBeDisabled();
});
test('actual office and delegation editors pass accessible errors, keyboard save, phone/zoom reflow and private transport', async ({
    page,
}) => {
    const f = await fixture(page);
    await officeDraft(page, f);
    await page.setViewportSize({ width: 320, height: 900 });
    for (const stage of ['office', 'delegate']) {
        if (stage === 'delegate') {
            await b(page, 'Back to offices').click();
            await delegateDraft(page, f);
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
        expect(
            await page.evaluate(
                () => document.documentElement.scrollWidth <= innerWidth,
            ),
        ).toBe(true);
        await page.screenshot({
            path: `/tmp/etsis-office-${stage}-recovery-phone.png`,
        });
        await page.evaluate(() => (document.documentElement.style.zoom = '2'));
        expect(
            await page.evaluate(
                () => document.documentElement.scrollWidth <= innerWidth,
            ),
        ).toBe(true);
        await page.evaluate(() => (document.documentElement.style.zoom = '1'));
    }
    await b(page, 'Save office delegation').focus();
    await page.keyboard.press('Enter');
    await expect(delegates(page)).toBeVisible();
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
