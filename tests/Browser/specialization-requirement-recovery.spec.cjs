const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const {
    fixture,
    id,
} = require('./support/specialization-requirement-fixture.cjs');
const b = (page, name) => page.getByRole('button', { name, exact: true });
const note = (page) =>
    page.getByLabel('Reason for assigning these requirements', { exact: true });
const raw = '  Fictional protected assignment reason. <img src=x>\n';
const writes = (f) => f.calls.filter((row) => row.path.endsWith('/commit/'));
async function choose(page) {
    await b(page, 'Choose a requirements publication').click();
    await expect(b(page, 'Next requirements page')).toBeEnabled();
    await note(page).fill(raw);
}
async function denied(page) {
    await expect(page.locator('#drawer-body')).toContainText(
        'Private workflow details have been cleared',
    );
    await expect(note(page)).toHaveCount(0);
    await expect(page.locator('#drawer-body')).not.toContainText(
        'Fictional protected assignment reason',
    );
}
test('unavailable source retries locally and never renders upstream text', async ({
    page,
}) => {
    const f = await fixture(page, { sourceStatus: 503 });
    await expect(page.locator('#drawer-body')).toContainText(
        'The requirements source could not be read.',
    );
    await expect(page.locator('#drawer-body')).not.toContainText(
        'Fictional private upstream',
    );
    await b(page, 'Retry requirements source').click();
    await expect(b(page, 'Choose a requirements publication')).toBeVisible();
    expect(writes(f)).toEqual([]);
});
test('failed publication pages retry exactly and keep the reason and accepted cursor', async ({
    page,
}) => {
    const f = await fixture(page);
    await choose(page);
    f.fault('choices', 503);
    await b(page, 'Next requirements page').click();
    await b(page, 'Retry requirements page').click();
    await expect(page.locator('#drawer-body')).toContainText(
        'Publications on this page: 10.',
    );
    const reads = f.calls.filter((row) => row.path.endsWith('/choices/'));
    expect(reads.at(-1).data).toEqual(reads.at(-2).data);
    await expect(note(page)).toHaveValue(raw);
    await b(page, 'Back to assigned requirements').click();
    await b(page, 'Choose a requirements publication').click();
    await expect(b(page, 'Review publication 11')).toBeVisible();
    await expect(note(page)).toHaveValue(raw);
    expect(writes(f)).toEqual([]);
});
test('an empty publication page for a different position retires the private requirements draft', async ({ page }) => {
    const f = await fixture(page);
    await choose(page);
    f.damage('choices', value => ({ ...value, cursor: null, items: [], next_cursor: null }));
    await b(page, 'Next requirements page').click();
    await denied(page);
    expect(writes(f)).toEqual([]);
});
for (const phase of ['review', 'commit'])
    test(`definite ${phase} refusal retains the selected publication and requires source refresh`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await choose(page);
        f.fault(phase, 409, false);
        await b(page, 'Review publication 1').click();
        if (phase === 'commit') {
            await b(page, 'Confirm requirements assignment').click();
            await expect(
                b(page, 'Confirm requirements assignment'),
            ).toBeDisabled();
        }
        await b(page, 'Revise requirements assignment').click();
        await expect(note(page)).toHaveValue(raw);
        await expect(page.locator('#drawer-body')).toContainText(
            'Selected: Fictional <b>requirements</b> 1',
        );
        await expect(b(page, 'Review selected publication')).toBeDisabled();
        f.fault('source', 503);
        await b(page, 'Refresh requirements source').click();
        await b(page, 'Resume requirements draft').click();
        await expect(note(page)).toHaveValue(raw);
        await expect(b(page, 'Review publication 1')).toBeDisabled();
        await b(page, 'Refresh requirements source').click();
        await expect(b(page, 'Review selected publication')).toBeEnabled();
    });
test('unknown accepted confirmation keeps one proof after later assignment and removal', async ({
    page,
}) => {
    const f = await fixture(page);
    await choose(page);
    await b(page, 'Review publication 1').click();
    f.fault('commit', 503);
    await b(page, 'Confirm requirements assignment').click();
    await expect(b(page, 'Revise requirements assignment')).toBeDisabled();
    await expect(b(page, 'Inspect reviewed requirements')).toBeDisabled();
    await b(page, 'Close record').click();
    await expect(page.locator('#record-drawer')).toHaveClass(/show/);
    f.later(2);
    f.remove();
    const later = f.source();
    await b(page, 'Retry original request').click();
    await expect(
        page.getByRole('region', { name: 'Accepted requirements assignment' }),
    ).toContainText('Publication 1');
    await expect(
        page.getByRole('region', { name: 'Current requirements assignment' }),
    ).toContainText('No requirements publication');
    expect(writes(f)[0].data).toEqual(writes(f)[1].data);
    expect(f.source()).toEqual(later);
});
test('unknown unaccepted confirmation uses the same token until acceptance', async ({
    page,
}) => {
    const f = await fixture(page);
    await choose(page);
    await b(page, 'Review publication 1').click();
    f.fault('commit', 503, false);
    await b(page, 'Confirm requirements assignment').click();
    await b(page, 'Retry original request').click();
    await expect(
        page.getByRole('region', { name: 'Accepted requirements assignment' }),
    ).toBeVisible();
    expect(writes(f)[0].data).toEqual(writes(f)[1].data);
    expect(f.source().version).toBe(2);
});
test('known acceptance preserves its acknowledgement while retrying only an unavailable source', async ({
    page,
}) => {
    const f = await fixture(page);
    await choose(page);
    await b(page, 'Review publication 1').click();
    f.fault('source', 503);
    await b(page, 'Confirm requirements assignment').click();
    await expect(
        page.getByRole('region', { name: 'Accepted requirements assignment' }),
    ).toContainText('Publication 1');
    f.later(2);
    await b(page, 'Retry requirements source').click();
    await expect(
        page.getByRole('region', { name: 'Current requirements assignment' }),
    ).toContainText('Assigned publication 2');
    expect(writes(f)).toHaveLength(1);
});
test('review inspection retains the same proof and blocks background confirmation until return', async ({
    page,
}) => {
    const f = await fixture(page);
    await choose(page);
    await b(page, 'Review publication 1').click();
    await b(page, 'Inspect reviewed requirements').click();
    const dialog = page.getByRole('dialog', {
        name: 'Requirements preview',
        exact: true,
    });
    await expect(dialog).toBeVisible();
    await expect(b(page, 'Confirm requirements assignment')).toBeDisabled();
    await dialog
        .getByRole('button', { name: 'Back to builder', exact: true })
        .click();
    await expect(b(page, 'Confirm requirements assignment')).toBeEnabled();
    await b(page, 'Confirm requirements assignment').click();
    expect(f.calls.filter((row) => row.path.endsWith('/review/'))).toHaveLength(
        1,
    );
    expect(writes(f)[0].data).toEqual({
        review_token: 'fictional-req-proof-1001',
    });
});
test('an assigned inspection closes on Escape and returns to the same source without a new read', async ({
    page,
}) => {
    const f = await fixture(page, { assigned: true });
    await b(page, 'Inspect assigned requirements').click();
    await expect(
        page.getByRole('dialog', { name: 'Requirements preview' }),
    ).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(
        page.getByRole('dialog', { name: 'Requirements preview' }),
    ).toHaveCount(0);
    await expect(b(page, 'Inspect assigned requirements')).toBeFocused();
    expect(f.calls.filter((row) => row.path === f.path)).toHaveLength(1);
});
test('a closed pursuit keeps current requirements readable and prevents publication selection', async ({
    page,
}) => {
    const f = await fixture(page, { assigned: true });
    f.close();
    await b(page, 'Refresh requirements source').click();
    await expect(b(page, 'Choose a requirements publication')).toHaveCount(0);
    await expect(b(page, 'Inspect assigned requirements')).toBeVisible();
    expect(writes(f)).toEqual([]);
});
test('changed page context requires fresh source and preserves the raw reason', async ({
    page,
}) => {
    const f = await fixture(page);
    await choose(page);
    f.later(2);
    await b(page, 'Refresh requirements page').click();
    await expect(page.locator('#drawer-body')).toContainText(
        'This page or source changed',
    );
    await expect(note(page)).toHaveValue(raw);
    await expect(b(page, 'Review publication 1')).toBeDisabled();
    await b(page, 'Refresh requirements source').click();
    await expect(b(page, 'Review publication 1')).toBeEnabled();
});
test('publication browsing stops at fifty accepted pages', async ({ page }) => {
    const f = await fixture(page);
    f.rows(
        Array.from({ length: 501 }, (_, n) => ({
            version_id: id(10000 + n),
            version: n + 1,
            schema_version: 4,
            name: 'Fictional publication',
            program_version_id: id(10),
            specialization_id: id(100),
            academic_year_code: '2026-2027',
            assignable: true,
        })),
    );
    await choose(page);
    for (let n = 0; n < 49; n++) {
        await b(page, 'Next requirements page').click();
        await expect(b(page, 'Refresh requirements page')).toBeEnabled();
    }
    await expect(b(page, 'Next requirements page')).toBeDisabled();
    await expect(page.locator('#drawer-body')).toContainText(
        'This browse reached fifty pages',
    );
    expect(writes(f)).toEqual([]);
});
for (const phase of ['source', 'choices', 'review', 'commit'])
    test(`authority loss during ${phase} clears private drafts and proof`, async ({
        page,
    }) => {
        const f = await fixture(page);
        if (phase !== 'source') await choose(page);
        f.fault(phase, 403, false);
        if (phase === 'source')
            await b(page, 'Refresh requirements source').click();
        else if (phase === 'choices')
            await b(page, 'Next requirements page').click();
        else {
            await b(page, 'Review publication 1').click();
            if (phase === 'commit')
                await b(page, 'Confirm requirements assignment').click();
        }
        await denied(page);
    });
for (const [name, phase, corrupt] of [
    ['source person', 'source', (value) => ({ ...value, person_id: id(99) })],
    [
        'source target',
        'source',
        (value) => ({ ...value, specialization_id: id(99) }),
    ],
    [
        'page target',
        'choices',
        (value) => ({ ...value, specialization_id: id(99) }),
    ],
    [
        'page duplicates',
        'choices',
        (value) => ({ ...value, items: [value.items[0], value.items[0]] }),
    ],
    [
        'preview target',
        'review',
        (value) => ({ ...value, specialization_id: id(99) }),
    ],
    [
        'preview publication',
        'review',
        (value) => ({
            ...value,
            requirements: { ...value.requirements, version_id: id(99) },
        }),
    ],
    [
        'receipt operation',
        'commit',
        (value) => ({ ...value, operation_id: id(99) }),
    ],
    ['receipt stream', 'commit', (value) => ({ ...value, last_version: 999 })],
])
    test(`malformed ${name} fails closed`, async ({ page }) => {
        const f = await fixture(page);
        if (phase !== 'source') await choose(page);
        f.damage(phase, corrupt);
        if (phase === 'source')
            await b(page, 'Refresh requirements source').click();
        else if (phase === 'choices')
            await b(page, 'Next requirements page').click();
        else {
            await b(page, 'Review publication 1').click();
            if (phase === 'commit')
                await b(page, 'Confirm requirements assignment').click();
        }
        await denied(page);
    });
test('late choice replies cannot replace a returned source and closed source replies stay retired', async ({
    page,
}) => {
    const f = await fixture(page),
        held = f.gate('choices');
    await b(page, 'Choose a requirements publication').click();
    await held.requested;
    await b(page, 'Back to assigned requirements').click();
    held.release();
    await expect(b(page, 'Choose a requirements publication')).toBeVisible();
    const source = f.gate('source');
    await b(page, 'Refresh requirements source').click();
    await source.requested;
    await b(page, 'Close record').click();
    source.release();
    await expect(page.locator('#drawer-body')).toBeEmpty();
    expect(f.errors).toEqual([]);
});
test('progress reads retry privately and obsolete progress controls cannot reopen captured data', async ({
    page,
}) => {
    const f = await fixture(page, { assigned: true });
    f.fault('progress', 503);
    await b(page, 'Review specialization progress').click();
    await expect(page.locator('dialog.degree-audit-studio')).toContainText(
        'Specialization progress could not be verified.',
    );
    await expect(page.locator('dialog.degree-audit-studio')).not.toContainText(
        'Fictional private upstream',
    );
    await page.evaluate(() => {
        window.retiredProgressRetry = [
            ...document.querySelectorAll('dialog button'),
        ].find((button) =>
            button.textContent.includes('Retry specialization progress'),
        );
    });
    await b(page, 'Retry specialization progress').click();
    await expect(
        page.getByRole('heading', {
            name: 'Specialization progress review',
            exact: true,
        }),
    ).toBeVisible();
    await b(page, 'Back to specialization requirements').click();
    await expect(b(page, 'Inspect assigned requirements')).toBeVisible();
    await page.evaluate(() => {
        const dialog = document.createElement('dialog');
        document.body.append(dialog);
        dialog.append(window.retiredProgressRetry);
        dialog.showModal();
        window.retiredProgressRetry.click();
        dialog.close();
        dialog.remove();
    });
    expect(
        f.calls.filter((row) => row.path.endsWith('/progress/')),
    ).toHaveLength(2);
    expect(writes(f)).toEqual([]);
});
for (const code of [403, 409])
    test(`progress ${code} refuses private or inconsistent source without old totals`, async ({
        page,
    }) => {
        const f = await fixture(page, { assigned: true });
        f.fault('progress', code);
        await b(page, 'Review specialization progress').click();
        await expect(page.locator('dialog.degree-audit-studio')).toContainText(
            code === 403
                ? 'Private workflow details have been cleared'
                : 'Specialization progress could not be verified',
        );
        await expect(
            page.locator('dialog.degree-audit-studio'),
        ).not.toContainText('Fictional private upstream');
        expect(writes(f)).toEqual([]);
    });
test('a mismatched progress response clears the private parent and a dismissed read cannot reopen its dialog', async ({
    page,
}) => {
    const f = await fixture(page, { assigned: true });
    f.damage('progress', (value) => ({ ...value, specialization_id: id(99) }));
    await b(page, 'Review specialization progress').click();
    await expect(page.locator('dialog.degree-audit-studio')).toContainText(
        'Private workflow details have been cleared',
    );
    await b(page, 'Close builder').click();
    await page
        .getByRole('button', {
            name: 'Fictional Selection Student',
            exact: true,
        })
        .click();
    await page
        .getByRole('button', { name: /Specializations/, includeHidden: true })
        .first()
        .evaluate((button) => button.click());
    await b(page, 'Requirements for CHOICE.1').click();
    const held = f.gate('progress');
    await b(page, 'Review specialization progress').click();
    await held.requested;
    await b(page, 'Close builder').click();
    held.release();
    await expect(page.locator('dialog.degree-audit-studio')).toHaveCount(0);
    expect(f.errors).toEqual([]);
});
test('reason errors review inspection and accepted result reflow at phone width and 200 percent', async ({
    page,
}) => {
    const f = await fixture(page);
    await page.setViewportSize({ width: 320, height: 720 });
    await page.evaluate(() => {
        document.documentElement.style.fontSize = '200%';
    });
    await b(page, 'Choose a requirements publication').click();
    await expect(b(page, 'Next requirements page')).toBeEnabled();
    await b(page, 'Review publication 1').click();
    await expect(
        page.locator('#specialization-requirement-error'),
    ).toBeFocused();
    await note(page).fill(raw);
    for (const stage of ['choose', 'review', 'inspect', 'accepted']) {
        if (stage === 'review') {
            await b(page, 'Review publication 1').click();
            await expect(
                page.getByRole('heading', {
                    name: 'Fictional <b>requirements</b> 1',
                    exact: true,
                }),
            ).toBeFocused();
        }
        if (stage === 'inspect')
            await b(page, 'Inspect reviewed requirements').click();
        if (stage === 'accepted') {
            await b(page, 'Back to builder').click();
            await b(page, 'Confirm requirements assignment').click();
        }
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
        if (stage === 'review') {
            await page.evaluate(
                () =>
                    new Promise((resolve) =>
                        requestAnimationFrame(() =>
                            requestAnimationFrame(resolve),
                        ),
                    ),
            );
            await page.screenshot({
                path: '/tmp/etsis-requirement-review.png',
            });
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
