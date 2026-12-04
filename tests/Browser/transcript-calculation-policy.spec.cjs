const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => `01K000000000000000000000${String(n).padStart(2, '0')}`;

async function fixture(page, options = {}) {
    const calls = [], errors = [], accepted = new Map();
    let version = 0, definition = [], sequence = 50, rejected = false, interrupted = false, release;
    const pending = new Promise(resolve => { release = resolve; });
    const levels = [{ id: id(31), code: 'UG', title: 'Undergraduate', active: true },
        { id: id(32), code: 'GR', title: 'Graduate <script>fictional</script>', active: true }];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname, raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        calls.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
        let result = {}, status = 200;
        if (path.startsWith('/sis/ui/data/') || path === '/sis/transcript-worklist/') result = { items: [], next_after: null };
        else if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/transcript-calculations/editor/') result = { version, publication_id: version ? id(80) : null, definition, level_labels: levels };
        else if (path === '/sis/transcript-calculations/profile-id/') result = { id: id(++sequence) };
        else if (path === '/sis/transcript-calculations/levels/') {
            const more = new URL(route.request().url()).searchParams.has('after');
            result = { items: [levels[more ? 1 : 0]], next_after: more ? null : levels[0].id };
        } else if (path === '/sis/transcript-calculations/review/') {
            if (options.deferReview) await pending;
            result = { ...data, before: definition, operation_id: id(++sequence), revision: 'a'.repeat(64), review_token: 'fictional-policy-review' };
        } else if (path === '/sis/transcript-calculations/confirm/') {
            if (options.deferConfirm) await pending;
            if (options.denyConfirm) {
                status = 403; result = { error: 'Fictional policy authority lost.' };
            } else if (options.rejectOnce && !rejected) {
                rejected = true; version++;
                definition = [{ ...data.definition[0], id: id(99), code: 'OTHER', label: 'Fictional intervening publication' }];
                status = 409; result = { error: 'Fictional source change.' };
            } else if (accepted.has(data.operation_id)) {
                const old = accepted.get(data.operation_id);
                if (JSON.stringify(old.input) !== JSON.stringify(data)) {
                    status = 409; result = { error: 'Fictional changed original instruction.' };
                } else result = old.receipt;
            } else {
                version++; definition = data.definition;
                result = { publication_id: data.operation_id, version };
                accepted.set(data.operation_id, { input: JSON.parse(JSON.stringify(data)), receipt: result });
                if (options.interruptOnce && !interrupted) {
                    interrupted = true; status = 500; result = { error: 'Fictional interrupted reply.' };
                }
            }
        }
        await route.fulfill({ status, json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="transcripts"]').click();
    await page.getByRole('button', { name: 'Transcript calculation policies', exact: true }).click();
    return { calls, errors, release, accepted, later: () => {
        version++; definition = definition.map(p => ({ ...p, repeat_gpa: 'all_eligible' }));
    } };
}

async function fill(page) {
    await page.getByRole('button', { name: 'Add calculation profile', exact: true }).click();
    await page.getByLabel('Profile code', { exact: true }).fill('FICT');
    await page.getByLabel('Profile name', { exact: true }).fill('Fictional <script>policy</script>');
    await page.getByLabel('Earned credit for repeated courses', { exact: true }).selectOption('highest_earned');
    await page.getByLabel('GPA for repeated courses', { exact: true }).selectOption('highest_grade');
    await page.getByLabel('Transfer work in GPA', { exact: true }).selectOption('exclude');
    await page.getByLabel('Ordering for latest attempts', { exact: true }).selectOption('academic_period');
    await page.getByLabel('Reason for this publication', { exact: true }).fill('Fictional reviewed institutional approval.');
}

async function review(page) {
    await page.getByRole('button', { name: 'Review calculation publication', exact: true }).click();
    await page.getByLabel('I reviewed the complete proposed policy and its changes.', { exact: true }).check();
}

async function accessible(page) {
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
}

test('publish explicit profiles with paged level choices, escaped text and narrow keyboard access', async ({ page }) => {
    const f = await fixture(page);
    await fill(page);
    await page.getByRole('button', { name: 'Find levels', exact: true }).click();
    await page.getByLabel('UG · Undergraduate', { exact: true }).check();
    await page.getByRole('button', { name: 'Load more levels', exact: true }).click();
    await page.getByLabel('GR · Graduate <script>fictional</script>', { exact: true }).check();
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await accessible(page);
    await review(page);
    await expect(page.locator('#drawer-body script')).toHaveCount(0);
    await accessible(page);
    await expect(page.locator('#drawer-body')).toContainText('New transcript reviews and printable unofficial copies');
    await page.screenshot({ path: '/tmp/etsis-transcript-policy-review-phone.png' });
    await page.getByRole('button', { name: 'Publish calculation policy', exact: true }).focus();
    await page.keyboard.press('Enter');
    await expect(page.getByLabel('Profile code', { exact: true })).toHaveValue('FICT');
    await expect(page.getByLabel('Profile code', { exact: true })).toHaveAttribute('readonly', '');
    await expect(page.locator('#drawer-body')).toContainText('Published policy version: 1');
    const post = f.calls.find(x => x.path.endsWith('/confirm/'));
    expect(post.data.definition[0]).toMatchObject({ repeat_credit: 'highest_earned', repeat_gpa: 'highest_grade', transfer_gpa: 'exclude', levels: [id(31), id(32)] });
    expect(post.csrf).toBe('fictional-test-token');
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('a stale publication reloads its version while preserving and freshly reviewing the full draft', async ({ page }) => {
    const f = await fixture(page, { rejectOnce: true }); await fill(page); await review(page);
    await page.getByRole('button', { name: 'Publish calculation policy', exact: true }).click();
    await expect(page.locator('#drawer-body [role="status"]').filter({ hasText: 'The published policy changed.' })).toBeFocused();
    await expect(page.getByLabel('Profile code', { exact: true })).toHaveValue('FICT');
    await expect(page.getByLabel('Reason for this publication', { exact: true })).toHaveValue('Fictional reviewed institutional approval.');
    await page.getByRole('button', { name: 'Reload published version and keep draft', exact: true }).click();
    await review(page);
    await expect(page.getByRole('heading', { name: 'OTHER · Fictional intervening publication', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Publish calculation policy', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Published policy version: 2');
    expect(f.calls.filter(x => x.path.endsWith('/review/')).map(x => x.data.version)).toEqual([0, 1]);
    expect(f.errors).toEqual([]);
});

test('an interrupted policy publication freezes its original proof and preserves a later publication', async ({ page }) => {
    const f = await fixture(page, { interruptOnce: true }); await fill(page); await review(page);
    await page.getByRole('button', { name: 'Publish calculation policy', exact: true }).click();
    await expect(page.getByLabel('Reason for this publication', { exact: true })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Reload published version and keep draft', exact: true })).toBeDisabled();
    f.later();
    await page.getByRole('button', { name: 'Retry original publication', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Published policy version: 2');
    await expect(page.getByLabel('GPA for repeated courses', { exact: true })).toHaveValue('all_eligible');
    const calls = f.calls.filter(x => x.path.endsWith('/confirm/'));
    expect(calls).toHaveLength(2); expect(calls[0].data).toEqual(calls[1].data);
    expect(f.accepted.size).toBe(1); expect(f.errors).toEqual([]);
});

test('denied publication clears all private draft fields and proposal values', async ({ page }) => {
    const f = await fixture(page, { denyConfirm: true }); await fill(page); await review(page);
    await page.getByRole('button', { name: 'Publish calculation policy', exact: true }).click();
    await expect(page.locator('#drawer-body [role="status"]').filter({ hasText: 'Policy setup is no longer available.' })).toHaveText('Policy setup is no longer available. Private review details have been cleared.');
    await expect(page.locator('#drawer-body input, #drawer-body textarea, #drawer-body select')).toHaveCount(0);
    await expect(page.locator('#drawer-body')).not.toContainText('FICT');
    expect(f.accepted.size).toBe(0); expect(f.errors).toEqual([]);
});

test('a delayed calculation review cannot reopen a closed drawer', async ({ page }) => {
    const f = await fixture(page, { deferReview: true }); await fill(page);
    await page.getByRole('button', { name: 'Review calculation publication', exact: true }).click();
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    const response = page.waitForResponse(r => r.url().endsWith('/sis/transcript-calculations/review/'));
    f.release(); await response; await page.waitForLoadState('networkidle');
    await expect(page.locator('#drawer-body')).toBeEmpty(); expect(f.errors).toEqual([]);
});
