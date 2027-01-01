const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register, drop } = require('./student-workflows-helpers.cjs');

// The actual application on the fixture server; every person, program and term is fictional.
const section = page => page.getByRole('region', { name: 'Enrollment verification letter' });
test.use({ timezoneId: 'UTC' });

async function accessible(page) {
    const scan = await new AxeBuilder({ page }).include('#campus-service-content')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => ({ id: item.id, nodes: item.nodes.map(node => node.target) }))).toEqual([]);
}

test('a registered student prints an enrollment verification letter from the actual registration and it changes nothing', async ({ page }) => {
    const ids = await start(page);
    await register(page);
    const before = await facts(page);
    const letterRead = page.waitForResponse(response => response.url().endsWith('/enrollment-verification/')
        && response.request().method() === 'POST');
    await page.goto('/portal/student/transcripts/');
    const term = section(page).getByRole('combobox', { name: 'Term', exact: true });
    await expect(term).toBeEnabled();
    await accessible(page);
    await section(page).getByRole('button', { name: 'Create letter', exact: true }).click();
    const response = await letterRead;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['cache-control']).toContain('private');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    const letter = await response.json();
    expect(Object.keys(letter).sort()).toEqual(['checked_at', 'classification', 'credits_milli', 'enrollment_count',
        'institution', 'institutional_id', 'name', 'note', 'program', 'student_id', 'term', 'term_timing']);
    expect(letter.student_id).toBe(ids.student);
    expect(letter.credits_milli).toBeGreaterThan(0);
    const article = section(page).getByRole('article', { name: 'Enrollment verification' });
    await expect(article).toBeFocused();
    await expect(article).toContainText(letter.name);
    await expect(article).toContainText(letter.institutional_id);
    await expect(article).toContainText(`for term ${letter.term.code}.`);
    await accessible(page);
    // Without the framework CSRF token the same read is refused, and another person's record is not served.
    const path = `/portal/api/students/${ids.student}/enrollment-verification/`;
    const unsafe = await page.request.post(path, { form: { _workspace_json: JSON.stringify({ term_id: letter.term.id }) },
        headers: { Accept: 'application/json' } });
    expect(unsafe.status()).toBe(403);
    const outsider = await post(page, path, { term_id: letter.term.id }, { 'X-Fictional-Outsider': '1' });
    expect(outsider.status()).toBe(403);
    expect(await facts(page)).toEqual(before);
});

test('after dropping the only course the letter is refused with an explanation', async ({ page }) => {
    await start(page);
    await register(page);
    await drop(page);
    await page.goto('/portal/student/transcripts/');
    await expect(section(page).getByRole('combobox', { name: 'Term', exact: true })).toBeEnabled();
    await section(page).getByRole('button', { name: 'Create letter', exact: true }).click();
    await expect(section(page).getByRole('status')).toContainText('no active registrations in this term');
    await expect(section(page).getByRole('article')).toHaveCount(0);
    await accessible(page);
});
