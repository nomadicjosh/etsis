const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;

const id = n => String(n).padStart(26, '0');
const student = id(1), person = id(2), account = id(3), charge = id(4);

function figures(overrides = {}) {
    return {
        year: 2025, student_id: student, person_id: person, name: 'Alex Example', institutional_id: 'FICT.001',
        status: 'form', box1_minor: 80000, box4_minor: 0, box5_minor: 30000, box6_minor: 0, box7: false,
        box8: true, box8_source: 'records', box9: false, box9_source: 'records', exclusion: null,
        address_missing: false, other_currency: false, adjustment_sequence: 0, lines_truncated: false,
        summary: { qualified_billed_before: 0, qualified_billed_through: 120000, paid_before: 0,
            paid_through: 80000, covered_before: 0, covered_through: 80000 },
        lines: [{ operation_id: charge, account_id: account, type: 'charge', kind: null, at: '2025-09-02 16:00:00',
            amount_minor: 120000, reversal: false, this_year: true, term_code: 'FICT.FALL', manual: true, method: null,
            classification_sequence: 0, classified_qualified: null }],
        ...overrides,
    };
}

async function setup(page, options = {}) {
    const s = { calls: [], errors: [], current: figures() };
    page.on('pageerror', e => s.errors.push(e.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : null;
        s.calls.push({ path, method: req.method(), data, csrf: req.headers()['x-csrf-token'], query: url.search });
        const json = body => route.fulfill({ json: body, headers: { 'Cache-Control': 'private, no-store' } });
        if (path === '/sis/ui/metrics/') return json({ cards: [], intake: [], pipeline: [], queue: [] });
        if (path === '/sis/tax-forms/1098-t/') {
            const { lines, summary, ...item } = s.current;
            return json({ year: 2025, current_year: 2026, filer_ready: true, next_after: null,
                items: [{ ...item, own: false }, { ...item, student_id: id(9), name: 'Own Record', own: true }] });
        }
        if (path === `/sis/tax-forms/1098-t/${student}/`) return json(s.current);
        if (path === '/sis/tax-forms/1098-t-charges/') {
            if (options.stale) return route.fulfill({ status: 409, json: { error: 'Reload.' } });
            s.current = figures({ box1_minor: 80000, lines: [{ ...s.current.lines[0], kind: 'qualified_charge',
                classification_sequence: 1, classified_qualified: true }] });
            return json(s.current);
        }
        if (path === `/sis/tax-forms/1098-t/${student}/adjustments/`) {
            s.current = figures({ adjustment_sequence: 1, box9: true, box9_source: 'staff' });
            return json(s.current);
        }
        if (path === `/sis/tax-forms/1098-t/${student}/copy/`) {
            return json({ year: 2025, student_id: student,
                filer: { name: 'Fictional Harbor College', ein_formatted: '00-0000001', contact_phone: '555-0100',
                    address_line1: '1 College Road', address_line2: '', city: 'Exampleton', region: 'OR',
                    postal_code: '97000', country_code: 'US' },
                student: { name: 'Alex Example', institutional_id: 'FICT.001', tin_masked: '***-**-1234',
                    address: { lines: '12 Fictional Way', city: 'Exampleton', region: 'OR', postal_code: '97000', country_code: 'US' } },
                boxes: { box1_minor: 80000, box4_minor: 0, box5_minor: 30000, box6_minor: 0, box7: false, box8: true, box9: false } });
        }
        if (path === '/sis/tax-forms/1098-t-filer/' && req.method() === 'GET') {
            return json({ version: 1, institution_name: 'Fictional Harbor College', details: { ein_masked: '**-***0001',
                contact_phone: '555-0100', address_line1: '1 College Road', address_line2: '', city: 'Exampleton',
                region: 'OR', postal_code: '97000', country_code: 'US', half_time_bands: ['HT', 'FT'], graduate_levels: ['GR'] } });
        }
        if (path === '/sis/tax-forms/1098-t-filer/') return json({ version: 2 });
        if (path === '/sis/tax-forms/1098-t-export/') {
            return route.fulfill({ status: 200, body: '"student_tin"\n"000001234"\n',
                headers: { 'Content-Type': 'text/csv; charset=UTF-8', 'Cache-Control': 'private, no-store' } });
        }
        return json({ items: [], next_after: null });
    });
    await page.goto('/admin/workspace/students/');
    await page.getByRole('button', { name: '1098-T figures', exact: true }).click();
    return s;
}

async function accessible(page) {
    const result = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations.map(v => ({ id: v.id, nodes: v.nodes.map(n => n.target) }))).toEqual([]);
    const layout = await page.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth }));
    expect(layout.scroll).toBeLessThanOrEqual(layout.width);
}

const region = page => page.getByRole('region', { name: '1098-T figures' });

test('staff list a year, open the working, classify a manual charge with a reason and answer box 9', async ({ page }) => {
    const s = await setup(page);
    const r = region(page);
    await r.getByRole('spinbutton', { name: 'Tax year' }).fill('2025');
    await r.getByRole('button', { name: 'Show figures' }).click();
    await expect(r.getByRole('table', { name: 'Students with postings recorded in 2025' })).toBeVisible();
    await expect(r.getByText('Your own record: another staff member must review it.')).toBeVisible();
    await expect(r.getByRole('button', { name: 'Details' })).toHaveCount(1);
    await accessible(page);
    await r.getByRole('button', { name: 'Details' }).click();
    await expect(r.getByRole('heading', { name: 'Alex Example · FICT.001 · 2025' })).toBeFocused();
    await expect(r.getByText('Not counted')).toBeVisible();
    await accessible(page);
    await r.getByText('Change whether this charge qualifies', { exact: true }).click();
    await r.getByRole('textbox', { name: 'Reason' }).first().fill('Required laboratory fee.');
    await r.getByRole('button', { name: 'Mark as qualified tuition or fee' }).click();
    await expect(r.getByText('Saved.', { exact: true })).toBeVisible();
    await expect(r.getByRole('cell', { name: /^Qualified tuition or fee/ })).toBeVisible();
    const classify = s.calls.find(c => c.path === '/sis/tax-forms/1098-t-charges/');
    expect(classify.data).toEqual({ year: 2025, student_id: student, account_id: account, operation_id: charge,
        sequence: 1, qualified: true, reason: 'Required laboratory fee.' });
    expect(classify.csrf).toBeTruthy();

    await r.getByRole('combobox', { name: 'Box 9 graduate student' }).selectOption('yes');
    await r.getByRole('textbox', { name: 'Reason' }).last().fill('Admitted to the graduate certificate.');
    await r.getByRole('button', { name: 'Save' }).click();
    await expect(r.getByText('Yes (set by staff)')).toBeVisible();
    const adjust = s.calls.find(c => c.path.endsWith('/adjustments/'));
    expect(adjust.data).toEqual({ year: 2025, sequence: 1, exclusion: null, half_time: null, graduate: true,
        reason: 'Admitted to the graduate certificate.' });
    expect(s.errors).toEqual([]);
});

test('a stale classification is announced and nothing else changes', async ({ page }) => {
    const s = await setup(page, { stale: true });
    const r = region(page);
    await r.getByRole('button', { name: 'Show figures' }).click();
    await r.getByRole('button', { name: 'Details' }).click();
    await r.getByText('Change whether this charge qualifies', { exact: true }).click();
    await r.getByRole('textbox', { name: 'Reason' }).first().fill('Required laboratory fee.');
    await r.getByRole('button', { name: 'Mark as qualified tuition or fee' }).click();
    await expect(r.getByRole('alert')).toHaveText('Someone else changed this first. Reload and review it again.');
    expect(s.errors).toEqual([]);
});

test('the printable copy shows only the truncated TIN and reflows at 320 pixels', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    const s = await setup(page);
    const r = region(page);
    await r.getByRole('button', { name: 'Show figures' }).click();
    await r.getByRole('button', { name: 'Details' }).click();
    await r.getByRole('button', { name: 'Student copy (Copy B)' }).click();
    const copy = r.getByRole('article', { name: 'Form 1098-T Tuition Statement, 2025, Copy B for the student' });
    await expect(copy).toContainText('***-**-1234');
    await expect(copy).toContainText('00-0000001');
    await expect(copy).not.toContainText('000001234');
    await accessible(page);
    await page.evaluate(() => { window.print = () => { window.printed = document.documentElement.classList.contains('tax-form-printing'); }; });
    await r.getByRole('button', { name: 'Print' }).click();
    expect(await page.evaluate(() => window.printed)).toBe(true);
    expect(s.errors).toEqual([]);
});

test('the filer file needs a reason and confirmation, and the filer form never shows the whole EIN', async ({ page }) => {
    const s = await setup(page);
    const r = region(page);
    await r.getByRole('button', { name: 'Filer details' }).click();
    const ein = r.getByRole('textbox', { name: 'Employer identification number' });
    await expect(ein).toHaveValue('');
    await expect(r.getByText('Saved number ends 0001. Leave blank to keep it.')).toBeVisible();
    await expect(r.getByRole('textbox', { name: 'Load band codes that are at least half-time' })).toHaveValue('HT, FT');
    await accessible(page);
    await r.getByRole('button', { name: 'Back' }).click();
    await r.getByRole('button', { name: 'Download filer file' }).click();
    await r.getByRole('button', { name: 'Download filer file' }).click();
    expect(s.calls.some(c => c.path === '/sis/tax-forms/1098-t-export/')).toBe(false);
    await r.getByRole('textbox', { name: 'Reason' }).fill('Annual filing for the tax vendor.');
    await r.getByRole('checkbox', { name: 'I will give this file only to the institution\'s filer or tax vendor.' }).check();
    await accessible(page);
    const download = page.waitForEvent('download');
    await r.getByRole('button', { name: 'Download filer file' }).click();
    expect((await download).suggestedFilename()).toBe('1098-t-2025.csv');
    await expect(r.getByText('The filer file was downloaded.')).toBeVisible();
    const call = s.calls.find(c => c.path === '/sis/tax-forms/1098-t-export/');
    expect(call.data).toEqual({ year: 2025, reason: 'Annual filing for the tax vendor.', confirmed: true });
    expect(call.csrf).toBeTruthy();
    expect(await page.evaluate(() => JSON.stringify({ ...localStorage }) + JSON.stringify({ ...sessionStorage })))
        .not.toContain('000001234');
    expect(s.errors).toEqual([]);
});
