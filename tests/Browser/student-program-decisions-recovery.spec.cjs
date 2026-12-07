const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const {
    fixture,
    entry,
    id,
} = require('./support/student-program-decisions-fixture.cjs');
const b = (p, name) => p.getByRole('button', { name, exact: true });
const reason = '  Fictional protected pursuit reason. <img src=x>\n';
const input = (p) =>
    p.getByLabel('Reason for this program decision', { exact: true });
const commits = (f) => f.calls.filter((c) => c.path.endsWith('/commit/'));
async function denied(p) {
    await expect(p.locator('#drawer-body')).toContainText(
        'Private workflow details have been cleared',
    );
    await expect(p.locator('#drawer-body textarea')).toHaveCount(0);
    await expect(p.locator('#drawer-body')).not.toContainText(
        'Fictional protected pursuit reason.',
    );
    await expect(p.locator('#drawer-body')).not.toContainText(
        'Fictional <b>Arts</b>',
    );
}
for (const primary of [false, true]) {
    const mode = primary ? 'primary' : 'status',
        review = primary ? 'Review primary selection' : 'Review program status',
        confirm = primary
            ? 'Confirm primary selection'
            : 'Confirm program status',
        history = primary
            ? 'Primary-program history'
            : 'Program status history';
    test.describe(mode, () => {
        test('unavailable source retries locally and keeps upstream text private', async ({
            page,
        }) => {
            const f = await fixture(page, primary, { sourceStatus: 503 });
            await expect(page.locator('#drawer-body')).toContainText(
                'Program source could not be read.',
            );
            await expect(page.locator('#drawer-body')).not.toContainText(
                'Fictional private upstream',
            );
            await b(page, 'Retry program source').click();
            await expect(input(page)).toBeVisible();
            expect(commits(f)).toEqual([]);
        });
        test('revision history and refused refresh retain the exact reason and require fresh source', async ({
            page,
        }) => {
            const f = await fixture(page, primary);
            await input(page).fill(reason);
            await b(page, review).click();
            await b(page, 'Revise decision').click();
            await expect(input(page)).toHaveValue(reason);
            await expect(b(page, review)).toBeDisabled();
            await b(page, history).click();
            await b(page, 'Back to program draft').click();
            await expect(input(page)).toHaveValue(reason);
            f.fault(f.phase, 503);
            await b(page, 'Refresh program source').click();
            await b(page, 'Resume program draft').click();
            await expect(input(page)).toHaveValue(reason);
            await expect(b(page, review)).toBeDisabled();
            await b(page, 'Refresh program source').click();
            await expect(b(page, review)).toBeEnabled();
            expect(commits(f)).toEqual([]);
        });
        for (const phase of ['review', 'commit'])
            test(`definite ${phase} refusal preserves draft and requires source refresh`, async ({
                page,
            }) => {
                const f = await fixture(page, primary);
                await input(page).fill(reason);
                f.fault(phase, 409, false);
                await b(page, review).click();
                if (phase === 'commit') {
                    await b(page, confirm).click();
                    await expect(b(page, confirm)).toBeDisabled();
                }
                await b(page, 'Revise decision').click();
                await expect(input(page)).toHaveValue(reason);
                await expect(b(page, review)).toBeDisabled();
                await b(page, 'Refresh program source').click();
                await expect(b(page, review)).toBeEnabled();
            });
        test('uncertain acceptance retries its exact proof after later decisions', async ({
            page,
        }) => {
            const f = await fixture(page, primary);
            await input(page).fill(reason);
            await b(page, review).click();
            f.fault('commit', 503);
            await b(page, confirm).click();
            await expect(b(page, 'Revise decision')).toBeDisabled();
            await b(page, 'Close record').click();
            await expect(page.locator('#record-drawer')).toHaveClass(/show/);
            f.later(primary ? 0 : 'active');
            if (primary) f.close();
            const later = structuredClone(f.events());
            await b(page, 'Retry original request').click();
            await expect(
                page.getByRole('region', {
                    name: 'Accepted program decision',
                    exact: true,
                }),
            ).toContainText(primary ? 'BA.ART' : 'Closed');
            const current = page.getByRole('region', {
                name: 'Current program decisions',
                exact: true,
            });
            await expect(current).toContainText(primary ? 'BS.CS' : 'Active');
            if (primary) await expect(current).toContainText('Closed');
            expect(commits(f)).toHaveLength(2);
            expect(commits(f)[0].data).toEqual(commits(f)[1].data);
            expect(f.events()).toEqual(later);
        });
        test('an uncertain unaccepted command remains frozen until exact retry succeeds', async ({
            page,
        }) => {
            const f = await fixture(page, primary);
            await input(page).fill(reason);
            await b(page, review).click();
            f.fault('commit', 503, false);
            await b(page, confirm).click();
            await b(page, 'Retry original request').click();
            await expect(
                page.getByRole('region', { name: 'Accepted program decision' }),
            ).toBeVisible();
            expect(commits(f)[0].data).toEqual(commits(f)[1].data);
            expect(f.events()[mode]).toHaveLength(2);
        });
        test('known acceptance and later history return retry only fresh reads', async ({
            page,
        }) => {
            const f = await fixture(page, primary);
            await input(page).fill(reason);
            await b(page, review).click();
            f.fault(f.phase, 503);
            await b(page, confirm).click();
            await expect(
                page.getByRole('region', { name: 'Accepted program decision' }),
            ).toBeVisible();
            await expect(page.locator('#drawer-body')).toContainText(
                'Program source could not be read.',
            );
            await b(page, 'Retry program source').click();
            await b(page, history).click();
            f.later(primary ? 0 : 'active');
            await b(page, 'Back to accepted program decision').click();
            await expect(
                page.getByRole('region', { name: 'Current program decisions' }),
            ).toContainText(primary ? 'BS.CS' : 'Active');
            expect(commits(f)).toHaveLength(1);
        });
        test('refresh never silently changes the selected pursuit or intended action', async ({
            page,
        }) => {
            const f = await fixture(page, primary);
            await input(page).fill(reason);
            f.later(primary ? 1 : 'closed');
            await b(page, 'Refresh program source').click();
            await expect(input(page)).toHaveValue(reason);
            await expect(b(page, review)).toBeDisabled();
            await expect(page.locator('#drawer-body')).toContainText(
                'The requested action is unavailable',
            );
            expect(commits(f)).toEqual([]);
        });
        test('version changes during review require a fresh source without discarding the draft', async ({
            page,
        }) => {
            const f = await fixture(page, primary);
            await input(page).fill(reason);
            f.damage('review', (v) => ({ ...v, version: v.version + 1 }));
            await b(page, review).click();
            await expect(b(page, confirm)).toHaveCount(0);
            await b(page, 'Revise decision').click();
            await expect(input(page)).toHaveValue(reason);
            await expect(b(page, review)).toBeDisabled();
        });
        test('failed continuation retries the exact cursor and preserves its accepted cutoff', async ({
            page,
        }) => {
            const f = await fixture(page, primary);
            f.seed(
                Array.from({ length: 23 }, (_, i) =>
                    entry(
                        primary,
                        primary
                            ? f.selection(i % 2)
                            : i % 2
                              ? 'active'
                              : 'closed',
                    ),
                ),
            );
            await input(page).fill(reason);
            await b(page, history).click();
            await expect(page.locator('#drawer-body')).toContainText(
                'Decisions on this page: 10.',
            );
            f.fault(f.phase, 503);
            await b(page, 'Next program history page').click();
            const failed = f.calls.at(-1).data;
            await expect(page.locator('#drawer-body')).toContainText(
                'The accepted page remains displayed',
            );
            await b(page, 'Retry program history page').click();
            expect(f.calls.at(-1).data).toEqual(failed);
            f.later(primary ? 1 : 'closed');
            await b(page, 'Next program history page').click();
            await expect(page.locator('#drawer-body')).toContainText(
                'Decisions on this page: 3.',
            );
            await b(page, 'Back to program draft').click();
            await expect(input(page)).toHaveValue(reason);
            await b(page, history).click();
            await expect(page.locator('#drawer-body')).toContainText(
                'Decisions on this page: 3.',
            );
            await b(page, 'First program history page').click();
            expect(f.calls.at(-1).data).toEqual({});
            await expect(page.locator('#drawer-body')).toContainText(
                'Decisions on this page: 10.',
            );
            expect(commits(f)).toEqual([]);
        });
        test('expired continuation keeps the accepted page and allows explicit first discovery', async ({
            page,
        }) => {
            const f = await fixture(page, primary);
            f.seed(
                Array.from({ length: 12 }, () =>
                    entry(primary, primary ? f.selection(0) : 'active'),
                ),
            );
            await b(page, history).click();
            f.fault(f.phase, 422);
            await b(page, 'Next program history page').click();
            await expect(page.locator('#drawer-body')).toContainText(
                'This history cursor is unavailable.',
            );
            await expect(page.locator('#drawer-body tbody tr')).toHaveCount(10);
            await b(page, 'First program history page').click();
            expect(f.calls.at(-1).data).toEqual({});
        });
        test('late history callbacks cannot replace a resumed draft', async ({
            page,
        }) => {
            const f = await fixture(page, primary);
            await input(page).fill(reason);
            const held = f.gate(f.phase);
            await b(page, history).click();
            await held.requested;
            await b(page, 'Back to program draft').click();
            held.release();
            await expect(input(page)).toHaveValue(reason);
            await expect(page.locator('#drawer-body table')).toHaveCount(0);
            expect(f.errors).toEqual([]);
        });
        test('closed drawer discards late source data and retained controls', async ({
            page,
        }) => {
            const f = await fixture(page, primary);
            const held = f.gate(f.phase);
            await b(page, 'Refresh program source').click();
            await held.requested;
            await b(page, 'Close record').click();
            held.release();
            await expect(page.locator('#record-drawer')).not.toHaveClass(
                /show/,
            );
            await expect(page.locator('#drawer-body')).toBeEmpty();
            expect(f.errors).toEqual([]);
        });
        for (const phase of ['source', 'review', 'commit', 'history'])
            test(`authority loss during ${phase} clears private details`, async ({
                page,
            }) => {
                const f = await fixture(page, primary);
                await input(page).fill(reason);
                f.fault(
                    phase === 'source' || phase === 'history' ? f.phase : phase,
                    403,
                    false,
                );
                if (phase === 'source')
                    await b(page, 'Refresh program source').click();
                else if (phase === 'history') await b(page, history).click();
                else {
                    await b(page, review).click();
                    if (phase === 'commit') await b(page, confirm).click();
                }
                await denied(page);
            });
        for (const [name, phase, damage] of [
            ['source person', 'source', (v) => ({ ...v, person_id: id(99) })],
            [
                'source target',
                'sourceTarget',
                (v) => ({
                    ...v,
                    current_assignment: {
                        ...v.current_assignment,
                        assignment_id: id(99),
                    },
                }),
            ],
            [
                'preview target',
                'review',
                (v) => ({ ...v, assignment_id: id(99) }),
            ],
            [
                'preview subject',
                'review',
                (v) => ({ ...v, student_id: id(99) }),
            ],
            [
                'receipt operation',
                'commit',
                (v) => ({ ...v, operation_id: id(99) }),
            ],
            ['receipt version', 'commit', (v) => ({ ...v, version: 999 })],
            [
                'history cursor',
                'history',
                (v) => ({ ...v, next_cursor: 'x'.repeat(10001) }),
            ],
        ])
            test(`malformed ${name} fails closed`, async ({ page }) => {
                const f = await fixture(page, primary);
                await input(page).fill(reason);
                f.damage(
                    phase === 'sourceTarget'
                        ? 'targetHistory'
                        : ['source', 'history'].includes(phase)
                          ? f.phase
                          : phase,
                    damage,
                );
                if (phase.startsWith('source'))
                    await b(page, 'Refresh program source').click();
                else if (phase === 'history') await b(page, history).click();
                else {
                    await b(page, review).click();
                    if (phase === 'commit') await b(page, confirm).click();
                }
                await denied(page);
            });
        test('curated original labels, source kinds and unknown effective times remain readable', async ({
            page,
        }) => {
            const f = await fixture(page, primary);
            const catalog = {
                catalog_id: id(91),
                year_id: id(92),
                year_code: '2026-2027',
                revision: 3,
                program_id: id(21),
                program_code: 'BA.ART',
                program_title: 'Retained catalog <b>Arts</b>',
            };
            if (primary)
                f.seed(
                    ['initial', 'observation', 'selection'].map((kind) =>
                        entry(
                            true,
                            {
                                ...f.selection(0),
                                program_title: 'Retained old <b>name</b>',
                            },
                            kind,
                        ),
                    ),
                );
            else {
                f.seed(
                    ['assignment', 'observation', 'decision', 'program_change']
                        .map((kind) => ({
                            ...entry(
                                false,
                                kind === 'program_change' ? 'closed' : 'active',
                                kind,
                            ),
                            effective_at: null,
                        }))
                        .concat({
                            kind: 'cohort',
                            status: null,
                            catalog,
                            previous_catalog: null,
                            earlier_history_unknown: true,
                            effective_at: null,
                            recorded_at: '2026-08-10T17:00:00Z',
                        }),
                );
                f.damage(f.phase, (v) => ({
                    ...v,
                    assignment_source: {
                        program_code: 'OLD',
                        program_title: 'Retained old <b>name</b>',
                        entry_term_code: '25/FA',
                        cohort: {
                            catalog_id: id(91),
                            year_id: id(92),
                            year_code: '2026-2027',
                            revision: 3,
                        },
                    },
                }));
            }
            await b(page, history).click();
            await expect(page.locator('#drawer-body')).toContainText(
                'Retained old <b>name</b>',
            );
            if (!primary) {
                await expect(page.locator('#drawer-body')).toContainText(
                    'Catalog 2026-2027, revision 3',
                );
                await expect(page.locator('#drawer-body')).toContainText(
                    'Retained cohort: 2026-2027, revision 3.',
                );
            }
            await expect(page.locator('#drawer-body b')).toHaveCount(0);
            expect(commits(f)).toEqual([]);
        });
        test('history browsing stops at fifty pages and preserves the draft', async ({
            page,
        }) => {
            const f = await fixture(page, primary);
            f.seed(
                Array.from({ length: 501 }, () =>
                    entry(primary, primary ? f.selection(0) : 'active'),
                ),
            );
            await input(page).fill(reason);
            await b(page, history).click();
            for (let i = 0; i < 49; i++) {
                await b(page, 'Next program history page').click();
                await expect(
                    b(page, 'Refresh program history page'),
                ).toBeEnabled();
            }
            await expect(b(page, 'Next program history page')).toBeDisabled();
            await expect(page.locator('#drawer-body')).toContainText(
                'This browse reached fifty pages',
            );
            await b(page, 'Back to program draft').click();
            await expect(input(page)).toHaveValue(reason);
            expect(commits(f)).toEqual([]);
        });
        test('changed primary relationship during source read cannot enable an unsafe decision', async ({
            page,
        }) => {
            const f = await fixture(page, primary);
            await input(page).fill(reason);
            f.damage('targetHistory', (v) => ({
                ...v,
                current_assignment: {
                    ...v.current_assignment,
                    is_primary: true,
                },
            }));
            await b(page, 'Refresh program source').click();
            if (primary) {
                await expect(page.locator('#drawer-body')).toContainText(
                    'Program decisions changed during this read',
                );
                await b(page, 'Resume program draft').click();
            }
            await expect(input(page)).toHaveValue(reason);
            await expect(b(page, review)).toBeDisabled();
            expect(commits(f)).toEqual([]);
        });
        test('a receipt for another outcome cannot acknowledge the proposal', async ({
            page,
        }) => {
            const f = await fixture(page, primary);
            await input(page).fill(reason);
            await b(page, review).click();
            f.damage('commit', (v) =>
                primary
                    ? { ...v, selection: f.selection(0) }
                    : { ...v, status: 'active' },
            );
            await b(page, confirm).click();
            await denied(page);
        });
        test('keyboard errors review and saved state reflow at phone width and 200 percent', async ({
            page,
        }) => {
            const f = await fixture(page, primary);
            await page.setViewportSize({ width: 320, height: 720 });
            await page.evaluate(() => {
                document.documentElement.style.fontSize = '200%';
            });
            await b(page, review).click();
            const error = page.locator('#student-program-error');
            await expect(error).toBeFocused();
            await expect(input(page)).toHaveAttribute('aria-invalid', 'true');
            await input(page).fill(reason);
            await b(page, review).click();
            await expect(
                page.getByRole('heading', { name: review, exact: true }),
            ).toBeFocused();
            await expect(page.locator('#drawer-body img')).toHaveCount(0);
            expect(
                await page.evaluate(() => {
                    const r = document.activeElement.getBoundingClientRect();
                    return r.top >= 0 && r.bottom <= innerHeight;
                }),
            ).toBe(true);
            expect(
                await page.locator('#drawer-title').evaluate((el) => {
                    const range = document.createRange();
                    range.selectNodeContents(el);
                    const header = el
                        .closest('.offcanvas-header')
                        .getBoundingClientRect();
                    return [...range.getClientRects()].every(
                        (r) =>
                            r.left >= header.left &&
                            r.right <= header.right &&
                            r.top >= header.top &&
                            r.bottom <= header.bottom,
                    );
                }),
            ).toBe(true);
            await page.evaluate(
                () =>
                    new Promise((resolve) =>
                        requestAnimationFrame(() =>
                            requestAnimationFrame(resolve),
                        ),
                    ),
            );
            await page.screenshot({
                path: `/tmp/etsis-program-${mode}-review.png`,
            });
            for (const stage of ['review', 'saved']) {
                if (stage === 'saved') await b(page, confirm).click();
                const scan = await new AxeBuilder({ page })
                    .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa'])
                    .analyze();
                expect(scan.violations.map((v) => v.id)).toEqual([]);
                expect(
                    await page.evaluate(
                        () =>
                            document.documentElement.scrollWidth <= innerWidth,
                    ),
                ).toBe(true);
            }
            expect(f.errors).toEqual([]);
            expect(
                await page.evaluate(
                    () => localStorage.length + sessionStorage.length,
                ),
            ).toBe(0);
            expect(
                f.calls
                    .filter((c) => c.data)
                    .every((c) => c.csrf === 'fictional-test-token'),
            ).toBe(true);
        });
    });
}
