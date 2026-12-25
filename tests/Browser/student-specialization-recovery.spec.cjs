const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const {
    fixture,
    id,
    stamp,
} = require('./support/student-specialization-recovery-fixture.cjs');
const b = (page, name) => page.getByRole('button', { name, exact: true });
const reason = '  Fictional private selection reason. <img src=x>\n';
const input = (page) =>
    page.getByLabel('Reason for this selection change', { exact: true });
const checkbox = (page, n) => page.locator('#student-specialization-' + id(n));
const writes = (f) =>
    f.calls.filter((row) => row.path.endsWith('/specializations/commit/'));
const historyReads = (f) =>
    f.calls.filter((row) => row.path.endsWith('/specializations/history/'));
async function draft(page) {
    await checkbox(page, 101).check();
    await input(page).fill(reason);
}
async function denied(page) {
    await expect(page.locator('#drawer-body')).toContainText(
        'Private workflow details have been cleared',
    );
    await expect(input(page)).toHaveCount(0);
    await expect(page.locator('#drawer-body')).not.toContainText(
        'Fictional private selection reason.',
    );
    await expect(b(page, 'Confirm specialization selection')).toHaveCount(0);
}
test('an empty history page for a different position clears the private selection', async ({ page }) => {
    const f = await fixture(page);
    await draft(page);
    f.damage('history', value => ({ ...value, cursor: 'different-history-position', items: [], next_cursor: null }));
    await b(page, 'Specialization history').click();
    await denied(page);
    expect(writes(f)).toEqual([]);
});
test('source failure is locally retryable and no upstream private text is displayed', async ({
    page,
}) => {
    const f = await fixture(page, { sourceStatus: 503 });
    await expect(page.locator('#drawer-body')).toContainText(
        'The specialization source could not be read.',
    );
    await expect(page.locator('#drawer-body')).not.toContainText(
        'Fictional private upstream',
    );
    await b(page, 'Retry specialization source').click();
    await expect(input(page)).toBeVisible();
    expect(writes(f)).toEqual([]);
});
test('search page checked choices and raw reason survive revision history and refused refresh', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    await b(page, 'More choices').click();
    await checkbox(page, 121).check();
    await checkbox(page, 121).uncheck();
    await page
        .getByLabel('Find an offered specialization', { exact: true })
        .fill('Fictional');
    await b(page, 'More choices').click();
    await b(page, 'Review specialization selection').click();
    await b(page, 'Revise selection').click();
    await expect(input(page)).toHaveValue(reason);
    await expect(
        page.getByLabel('Find an offered specialization', { exact: true }),
    ).toHaveValue('Fictional');
    await expect(page.locator('#drawer-body')).toContainText('Choices 21–40');
    await expect(b(page, 'Review specialization selection')).toBeDisabled();
    await b(page, 'Specialization history').click();
    await b(page, 'Back to specializations').click();
    await expect(input(page)).toHaveValue(reason);
    await expect(page.locator('#drawer-body')).toContainText('Choices 21–40');
    f.fault('source', 503);
    await b(page, 'Refresh specialization source').click();
    await b(page, 'Resume selection draft').click();
    await expect(input(page)).toHaveValue(reason);
    await expect(b(page, 'Review specialization selection')).toBeDisabled();
    await b(page, 'Refresh specialization source').click();
    await expect(b(page, 'Review specialization selection')).toBeEnabled();
    expect(writes(f)).toEqual([]);
});
for (const phase of ['review', 'commit'])
    test(`definite ${phase} refusal retains choices and requires fresh source`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await draft(page);
        f.fault(phase, 409, false);
        await b(page, 'Review specialization selection').click();
        if (phase === 'commit') {
            await b(page, 'Confirm specialization selection').click();
            await expect(
                b(page, 'Confirm specialization selection'),
            ).toBeDisabled();
        }
        await b(page, 'Revise selection').click();
        await expect(input(page)).toHaveValue(reason);
        await expect(checkbox(page, 101)).toBeChecked();
        await expect(b(page, 'Review specialization selection')).toBeDisabled();
        await b(page, 'Refresh specialization source').click();
        await expect(b(page, 'Review specialization selection')).toBeEnabled();
    });
test('uncertain accepted proof retains the original selection after later empty removal and closure', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    await b(page, 'Review specialization selection').click();
    f.fault('commit', 503);
    await b(page, 'Confirm specialization selection').click();
    await expect(b(page, 'Revise selection')).toBeDisabled();
    await b(page, 'Close record').click();
    await expect(page.locator('#record-drawer')).toHaveClass(/show/);
    f.later([]);
    f.close();
    const later = f.events().length;
    await b(page, 'Retry original request').click();
    await expect(
        page.getByRole('region', {
            name: 'Accepted specialization selection',
            exact: true,
        }),
    ).toContainText('Fictional choice 2');
    await expect(
        page.getByRole('region', {
            name: 'Current specialization selection',
            exact: true,
        }),
    ).toContainText('No specializations selected.');
    await expect(page.locator('#drawer-body')).toContainText(
        'This pursuit is closed.',
    );
    expect(writes(f)[0].data).toEqual(writes(f)[1].data);
    expect(f.events()).toHaveLength(later);
});
test('unaccepted unknown proof retries the exact original token once the request is available', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    await b(page, 'Review specialization selection').click();
    f.fault('commit', 503, false);
    await b(page, 'Confirm specialization selection').click();
    await b(page, 'Retry original request').click();
    await expect(
        page.getByRole('region', { name: 'Accepted specialization selection' }),
    ).toBeVisible();
    expect(writes(f)[0].data).toEqual(writes(f)[1].data);
    expect(f.events()).toHaveLength(2);
});
test('known acceptance survives unavailable current reads and history return refreshes current choices', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    await b(page, 'Review specialization selection').click();
    f.fault('source', 503);
    await b(page, 'Confirm specialization selection').click();
    await expect(
        page.getByRole('region', { name: 'Accepted specialization selection' }),
    ).toContainText('Fictional choice 2');
    await b(page, 'Retry specialization source').click();
    await b(page, 'Specialization history').click();
    f.later([]);
    await b(page, 'Back to accepted selection').click();
    await expect(
        page.getByRole('region', { name: 'Current specialization selection' }),
    ).toContainText('No specializations selected.');
    expect(writes(f)).toHaveLength(1);
});
test('an optional empty set is a deliberate recorded removal', async ({
    page,
}) => {
    const f = await fixture(page);
    await checkbox(page, 100).uncheck();
    await input(page).fill(reason);
    await b(page, 'Review specialization selection').click();
    await expect(
        page.getByRole('region', { name: 'After', exact: true }),
    ).toContainText('No specializations selected.');
    await b(page, 'Confirm specialization selection').click();
    await expect(
        page.getByRole('region', { name: 'Accepted specialization selection' }),
    ).toContainText('No specializations selected.');
    expect(f.source().selection.specializations).toEqual([]);
});
test('a changed cohort keeps unavailable draft identities until explicit removal', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    f.changed([id(102), id(103)]);
    await b(page, 'Refresh specialization source').click();
    await expect(input(page)).toHaveValue(reason);
    await expect(page.locator('#drawer-body')).toContainText(
        'Some draft choices are no longer offered',
    );
    await expect(b(page, 'Review specialization selection')).toBeDisabled();
    await b(page, 'Remove unavailable draft choices').click();
    await checkbox(page, 102).check();
    await expect(b(page, 'Review specialization selection')).toBeEnabled();
    expect(writes(f)).toEqual([]);
});
test('a closed or reduced-duty source is read-only while the draft is retained', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    f.readOnly();
    await b(page, 'Refresh specialization source').click();
    await expect(input(page)).toHaveCount(0);
    await expect(page.locator('#drawer-body')).toContainText(
        'Your selection draft is retained.',
    );
    await expect(b(page, 'Specialization history')).toBeVisible();
    expect(writes(f)).toEqual([]);
});
test('a changed shared history position during review requires a fresh source', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    f.damage('review', (value) => ({ ...value, version: value.version + 1 }));
    await b(page, 'Review specialization selection').click();
    await expect(b(page, 'Confirm specialization selection')).toHaveCount(0);
    await b(page, 'Revise selection').click();
    await expect(input(page)).toHaveValue(reason);
    await expect(b(page, 'Review specialization selection')).toBeDisabled();
});
test('exact failed frozen pages and mixed requirement decisions retain their cursor through draft returns', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    f.seed(
        Array.from({ length: 23 }, (_, n) =>
            n === 10
                ? {
                      kind: 'requirements',
                      specialization:
                          f.source().program.specializations.offered[0],
                      requirements_name: 'Retained <b>requirements</b>',
                      requirements_version: 3,
                      version: n + 1,
                      effective_at: null,
                      recorded_at: stamp,
                  }
                : {
                      kind: 'choices',
                      selection: f.summary([id(100)]),
                      version: n + 1,
                      effective_at: stamp,
                      recorded_at: stamp,
                  },
        ),
    );
    await b(page, 'Specialization history').click();
    f.fault('history', 503);
    await b(page, 'Next specialization history page').click();
    await b(page, 'Retry specialization history page').click();
    await expect(page.locator('#drawer-body')).toContainText(
        'Retained <b>requirements</b>',
    );
    expect(historyReads(f).at(-1).data).toEqual(historyReads(f).at(-2).data);
    f.later([]);
    await b(page, 'Next specialization history page').click();
    await expect(page.locator('#drawer-body')).toContainText(
        'Decisions on this page: 3.',
    );
    await b(page, 'Back to specializations').click();
    await expect(input(page)).toHaveValue(reason);
    await b(page, 'Specialization history').click();
    await expect(page.locator('#drawer-body')).toContainText(
        'Decisions on this page: 3.',
    );
    await b(page, 'First specialization history page').click();
    expect(historyReads(f).at(-1).data).toEqual({});
    expect(writes(f)).toEqual([]);
});
test('a continuation with a substituted cutoff clears the private selection', async ({ page }) => {
    const f = await fixture(page);
    f.seed(
        Array.from({ length: 12 }, (_, n) => ({
            kind: 'choices',
            selection: f.summary([]),
            version: n + 1,
            effective_at: stamp,
            recorded_at: stamp,
        })),
    );
    await b(page, 'Specialization history').click();
    await expect(b(page, 'Next specialization history page')).toBeEnabled();
    f.later([]);
    f.damage('history', (value) => ({
        ...value,
        through_version: value.version,
        items: [...value.items, { ...value.items.at(-1), version: value.version }],
    }));
    await b(page, 'Next specialization history page').click();
    await expect(page.locator('#drawer-body')).toContainText(
        'Private workflow details have been cleared',
    );
    await expect(
        page.getByRole('region', { name: 'Decision 13', exact: true }),
    ).toHaveCount(0);
    expect(writes(f)).toEqual([]);
});

test('expired history retains accepted evidence and offers explicit first discovery', async ({
    page,
}) => {
    const f = await fixture(page);
    f.seed(
        Array.from({ length: 12 }, (_, n) => ({
            kind: 'choices',
            selection: f.summary([]),
            version: n + 1,
            effective_at: stamp,
            recorded_at: stamp,
        })),
    );
    await b(page, 'Specialization history').click();
    f.fault('history', 422);
    await b(page, 'Next specialization history page').click();
    await expect(page.locator('#drawer-body')).toContainText(
        'This history cursor is unavailable.',
    );
    await expect(
        page.getByRole('region', { name: 'Decision 1', exact: true }),
    ).toBeVisible();
    await b(page, 'First specialization history page').click();
    expect(historyReads(f).at(-1).data).toEqual({});
});
test('history browsing stops after fifty accepted pages', async ({ page }) => {
    const f = await fixture(page);
    f.seed(
        Array.from({ length: 501 }, (_, n) => ({
            kind: 'choices',
            selection: f.summary([]),
            version: n + 1,
            effective_at: stamp,
            recorded_at: stamp,
        })),
    );
    await b(page, 'Specialization history').click();
    for (let n = 0; n < 49; n++) {
        await b(page, 'Next specialization history page').click();
        await expect(
            b(page, 'Refresh specialization history page'),
        ).toBeEnabled();
    }
    await expect(b(page, 'Next specialization history page')).toBeDisabled();
    await expect(page.locator('#drawer-body')).toContainText(
        'This browse reached fifty pages',
    );
    expect(writes(f)).toEqual([]);
});
for (const phase of ['source', 'review', 'commit', 'history'])
    test(`authority loss during ${phase} clears private details`, async ({
        page,
    }) => {
        const f = await fixture(page);
        await draft(page);
        f.fault(phase, 403, false);
        if (phase === 'source')
            await b(page, 'Refresh specialization source').click();
        else if (phase === 'history')
            await b(page, 'Specialization history').click();
        else {
            await b(page, 'Review specialization selection').click();
            if (phase === 'commit')
                await b(page, 'Confirm specialization selection').click();
        }
        await denied(page);
    });
for (const [name, phase, corrupt] of [
    ['source person', 'source', (value) => ({ ...value, person_id: id(99) })],
    [
        'source scope',
        'source',
        (value) => ({
            ...value,
            scope: { ...value.scope, assignment_id: id(99) },
        }),
    ],
    [
        'duplicate choices',
        'source',
        (value) => {
            value.program.specializations.offered.push(
                value.program.specializations.offered[0],
            );
            return value;
        },
    ],
    [
        'oversized choices',
        'source',
        (value) => {
            value.program.specializations.offered = Array.from(
                { length: 101 },
                (_, n) => ({
                    ...value.program.specializations.offered[0],
                    id: id(10000 + n),
                }),
            );
            return value;
        },
    ],
    [
        'preview target',
        'review',
        (value) => ({ ...value, assignment_id: id(99) }),
    ],
    [
        'preview labels',
        'review',
        (value) => ({
            ...value,
            after: { ...value.after, program_title: 'Different result' },
        }),
    ],
    [
        'receipt operation',
        'commit',
        (value) => ({ ...value, operation_id: id(99) }),
    ],
    ['receipt version', 'commit', (value) => ({ ...value, last_version: 999 })],
    ['receipt event', 'commit', (value) => ({ ...value, event_ids: [] })],
    [
        'history cursor',
        'history',
        (value) => ({ ...value, next_cursor: 'x'.repeat(10001) }),
    ],
    [
        'history kind',
        'history',
        (value) => ({ ...value, items: [{ ...value.items[0], kind: 'raw' }] }),
    ],
])
    test(`malformed ${name} fails closed`, async ({ page }) => {
        const f = await fixture(page);
        await draft(page);
        f.damage(phase, corrupt);
        if (phase === 'source')
            await b(page, 'Refresh specialization source').click();
        else if (phase === 'history')
            await b(page, 'Specialization history').click();
        else {
            await b(page, 'Review specialization selection').click();
            if (phase === 'commit')
                await b(page, 'Confirm specialization selection').click();
        }
        await denied(page);
    });
test('a late history page cannot replace a resumed draft and a closed source cannot restore private details', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    const held = f.gate('history');
    await b(page, 'Specialization history').click();
    await held.requested;
    await b(page, 'Back to specializations').click();
    held.release();
    await expect(input(page)).toHaveValue(reason);
    const source = f.gate('source');
    await b(page, 'Refresh specialization source').click();
    await source.requested;
    await b(page, 'Close record').click();
    source.release();
    await expect(page.locator('#drawer-body')).toBeEmpty();
    expect(f.errors).toEqual([]);
});
test('retired checkbox and page controls remain inert even if reattached', async ({
    page,
}) => {
    const f = await fixture(page);
    await page.evaluate(() => {
        window.retiredChoice = document.querySelector(
            '#student-specialization-' + '100'.padStart(26, '0'),
        );
    });
    await b(page, 'More choices').click();
    await page.evaluate(() => {
        document.querySelector('#drawer-body').append(window.retiredChoice);
        window.retiredChoice.checked = false;
        window.retiredChoice.dispatchEvent(
            new Event('change', { bubbles: true }),
        );
    });
    await b(page, 'Previous choices').click();
    await expect(checkbox(page, 100).first()).toBeChecked();
    expect(writes(f)).toEqual([]);
});
test('search validation identifies the search field and clears when corrected', async ({
    page,
}) => {
    const f = await fixture(page);
    await draft(page);
    const search = page.getByLabel('Find an offered specialization', {
        exact: true,
    });
    await search.fill('x'.repeat(201));
    await b(page, 'Review specialization selection').click();
    await expect(search).toHaveAttribute('aria-invalid', 'true');
    await expect(input(page)).not.toHaveAttribute('aria-invalid', 'true');
    await expect(page.locator('#student-specialization-error')).toBeFocused();
    await expect(page.locator('#student-specialization-error')).toContainText(
        'Use search text of up to 200 characters',
    );
    await search.fill('Fictional');
    await expect(search).not.toHaveAttribute('aria-invalid', 'true');
    expect(writes(f)).toEqual([]);
});
test('keyboard errors review accepted results and mixed history reflow at phone width and 200 percent', async ({
    page,
}) => {
    const f = await fixture(page);
    await page.setViewportSize({ width: 320, height: 720 });
    await page.evaluate(() => {
        document.documentElement.style.fontSize = '200%';
    });
    await checkbox(page, 101).check();
    await b(page, 'Review specialization selection').click();
    await expect(page.locator('#student-specialization-error')).toBeFocused();
    await input(page).fill(reason);
    for (const stage of ['editor', 'review', 'accepted', 'history']) {
        if (stage === 'review') {
            await b(page, 'Review specialization selection').click();
            await expect(
                page.getByRole('heading', {
                    name: 'Confirm specialization selection',
                    exact: true,
                }),
            ).toBeFocused();
        }
        if (stage === 'accepted')
            await b(page, 'Confirm specialization selection').click();
        if (stage === 'history')
            await b(page, 'Specialization history').click();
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
                path: '/tmp/etsis-specialization-review.png',
            });
        }
    }
    await expect(
        page.locator('#drawer-body img, #drawer-body script'),
    ).toHaveCount(0);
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

for (const mismatch of [null, 'student_id', 'person_id', 'assignment_id', 'operation_id']) {
    test(`closed pursuit receipt checks retain read-only access and verify ${mismatch || 'original choices'}`, async ({ page }) => {
        const f = await fixture(page);
        f.close();
        await b(page, 'Refresh specialization source').click();
        await expect(page.locator('#drawer-body')).toContainText('This pursuit is closed.');
        await b(page, 'Specialization history').click();
        const operation = id(800);
        await page.route('**/specializations/receipt/', async route => {
            const receipt = {
                student_id: id(1), person_id: id(2), assignment_id: id(3), operation_id: operation,
                first_version: 1, last_version: 1, event_ids: [id(801)], recorded_at: stamp,
                kind: 'choices', selection: f.summary([id(101)]),
            };
            if (mismatch) receipt[mismatch] = id(802);
            await route.fulfill({ json: { receipt } });
        });
        // The first history page moves focus to its status when it loads; open the finder after that, or the
        // focus move can take the Enter key from the summary.
        await expect(page.getByRole('status').filter({ hasText: 'Decisions on this page' })).toBeFocused();
        await page.locator('summary').filter({ hasText: 'Find a specialization receipt' }).press('Enter');
        await page.getByLabel('Specialization decision reference', { exact: true }).fill(operation);
        await b(page, 'Find a specialization receipt').press('Enter');
        if (mismatch) {
            await denied(page);
            await expect(page.locator('#drawer-body')).not.toContainText(operation);
        } else {
            await expect(page.getByRole('heading', { name: 'Recorded specialization decision' })).toBeFocused();
            await expect(page.locator('#drawer-body')).toContainText('Fictional choice 2');
            await expect(input(page)).toHaveCount(0);
        }
        expect(writes(f)).toHaveLength(0);
        expect(f.errors).toEqual([]);
    });
}
