const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const privacy = page => page.getByRole('region', { name: 'Student directory privacy', exact: true });

async function fixture(page, options = {}) {
    let release;
    const pending = new Promise(resolve => { release = resolve; });
    const id = suffix => `01K000000000000000000000${suffix}`;
    const institution = id('41'), external = id('42'), equivalency = id('43'), course = id('44'), student = id('45'), term = id('46');
    const publication = id('51'), olderPublication = id('52');
    const pursuit = id('61'), otherPursuit = id('62'), closedPursuit = id('63'), otherStudent = id('64');
    const sent = [], reads = [], errors = [], awards = new Map(), acceptedRequests = new Map();
    let operationSequence = 80;
    let name = 'Fictional College', revision = 'a'.repeat(64), credits = 3000,
        failAward = options.failAward ?? true, interrupted = false;
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        if (data) sent.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
        else reads.push(path);
        let result = {}, status = 200;
        const context = { id: equivalency, institution_id: institution, institution_code: 'EXT.1', institution_name: name,
            external_course_id: external, external_code: 'MATH.101', external_title: '<script>fictional</script>',
            course_id: course, course_code: 'MATH.101', course_title: 'College Algebra', starts_on: '2020-01-01',
            ends_on: null, credits_milli: credits, minimum_grade_rank: 2, awarded_grade: 'TR', counts_gpa: 0,
            points_milli: 0, passes: 1, revision };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.startsWith('/sis/ui/data/')) {
            const dataset = path.split('/')[4];
            const rows = {
                institutions: [{ id: institution, code: 'EXT.1', name }],
                external: [{ id: external, code: 'MATH.101', title: 'External algebra', institution_name: name }],
                equivalencies: [context],
                transferstudents: [{ id: student, given_name: 'Alex', family_name: 'Example', institutional_id: 'S-FICTIONAL' }, ...(options.multipleStudents ? [{ id: otherStudent, given_name: 'Sam', family_name: 'Example', institutional_id: 'S-SECOND' }] : [])],
                courses: [{ id: course, code: 'MATH.101', title: 'College Algebra' }],
                terms: [{ id: term, code: '26/FA' }],
            };
            result = { items: rows[dataset] || [], next_after: null };
        } else if (path === `/sis/ui/transfer/institutions/${institution}/`) {
            if (options.deferCatalog) await pending;
            result = { id: institution, code: 'EXT.1', name, revision };
        }
        else if (path === `/sis/ui/transfer/institutions/${institution}/edit/`) { name = data.name; revision = 'b'.repeat(64); }
        else if (path === `/sis/ui/transfer/institutions/${institution}/children/`) result = { items: [{ id: external, code: 'MATH.101', title: 'External algebra' }], next_after: data.after ? null : external };
        else if (path === `/sis/ui/transfer/external/${external}/`) result = { id: external, institution_id: institution, institution_code: 'EXT.1', institution_name: name, code: 'MATH.101', title: 'External algebra', revision };
        else if (path === `/sis/ui/transfer/external/${external}/children/`) result = { items: [context], next_after: null };
        else if (path === `/sis/ui/transfer/equivalencies/${equivalency}/`) result = context;
        else if (path === `/sis/ui/transfer/equivalencies/${equivalency}/edit/`) { credits = data.credits_milli; revision = 'c'.repeat(64); }
        else if (path === `/sis/transfer-equivalencies/${equivalency}/course-versions/`) {
            if (options.deferPublications) await pending;
            if (data.cursor && options.denyMorePublications) status = 403;
            result = { items: options.unpublished ? [] : [{ version_id: data.cursor ? olderPublication : publication, version: data.cursor ? 1 : 2, code: 'MATH.101', title: 'College Algebra', transcript_title: data.cursor ? 'Earlier <script>algebra</script>' : 'College Algebra', credits_milli: 3000 }], next_cursor: options.more && !data.cursor ? 'frozen-page' : null, completed_through: '2026-08-10', operation_id: options.missingOpeningReference ? null : id(String(++operationSequence)) };
        }
        else if (path === `/sis/students/${student}/programs/`) {
            if (options.deferPrograms) await pending;
            if (options.denyPrograms) { status = 403; result = { error: 'Fictional program read denied.' }; }
            else result = { items: data.after ? [{ id: otherPursuit, status: 'active', program_code: 'BS.OTHER', program_title: '<script>Fictional second program</script>', term_code: '26/FA', is_primary: false }]
                : options.closedPrograms ? [{ id: closedPursuit, status: 'closed', program_code: 'CLOSED', program_title: 'Fictional closed program', term_code: '25/FA', is_primary: false }]
                : [{ id: pursuit, status: 'active', program_code: 'BS.MATH', program_title: 'Mathematics', term_code: '26/FA', is_primary: true }],
                next_after: options.morePrograms && !data.after ? pursuit : null };
        }
        else if (path === `/sis/students/${otherStudent}/programs/`) result = { items: [{ id: otherPursuit, status: 'active', program_code: 'SECOND', program_title: 'Fictional second student program', term_code: '26/FA', is_primary: true }], next_after: null };
        else if (path.endsWith('/awards/')) result = { items: [...awards.values()], next_after: null };
        else if (path === '/sis/transfer-awards/') {
            if (options.deferAward) await pending;
            if (options.denyAward) {
                status = 403; result = { error: 'Fictional transfer authority lost.' };
            } else if (failAward) {
                status = 409; result = { error: 'This record changed. Reload it before trying again.' }; failAward = false;
                if (options.changeOnFailure) { credits = 4000; revision = 'd'.repeat(64); }
            } else if (acceptedRequests.has(data.operation_id)) {
                if (JSON.stringify(data) !== JSON.stringify(acceptedRequests.get(data.operation_id))) {
                    status = 409; result = { error: 'Fictional changed original instruction.' };
                } else result = { credit_id: id('72') };
            } else {
                acceptedRequests.set(data.operation_id, JSON.parse(JSON.stringify(data)));
                const key = `${data.student_id}:${data.equivalency_id}:${data.completed_on}`;
                if (!awards.has(key)) awards.set(key, { id: id('71'), credit_id: id('72'), student_id: student,
                    given_name: 'Alex', family_name: 'Example', institutional_id: 'S-FICTIONAL', status: 'A',
                    credits_milli: credits, grade_code: 'TR', completed_on: data.completed_on, term_code: '26/FA' });
                result = { credit_id: id('72') };
                if (options.interruptAward && !interrupted) {
                    interrupted = true; status = 500; result = { error: 'Fictional interrupted reply.' };
                    if (options.changeAfterInterruption) { credits = 4000; revision = 'e'.repeat(64); }
                }
            }
        }
        else if (path.endsWith('/directory-privacy/')) {
            const selected = path.split('/')[3];
            if (selected === student && options.deferPrivacy) await pending;
            status = options.privacyFailure || 200;
            result = { student_id: options.privacyStudent || selected,
                name: selected === student ? 'Current Alex <script>' : 'Current Sam',
                institutional_id: selected === student ? 'S-FICTIONAL' : 'S-SECOND',
                directory_sharing_restricted: false, status: selected === student ? 'restricted' : 'none_recorded',
                as_of: '2026-08-10', timezone: 'UTC' };
        }
        else if (path === `/sis/students/${student}/record/`) {
            if (options.deferAcademics) await pending;
            status = options.denyAcademics ? 403 : 200;
            result = { id: options.profileStudent || student, given_name: 'Alex', family_name: 'Example', institutional_id: 'S-FICTIONAL', active: true, primary_program: { code: 'BS.MATH', title: 'Mathematics' }, entry_term: { code: '26/FA' } };
        }
        else if (path === `/sis/students/${student}/transcript/`) {
            status = options.denyTranscript ? 403 : 200;
            result = { credits: [{ course_code: 'ENG.101', course_title: 'Writing', completed_milli: 3000, grade_code: 'A' }] };
        }
        await route.fulfill({ status, json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    return { institution, external, equivalency, course, student, term, publication, olderPublication,
        sent, reads, errors, release, awards, pursuit, otherPursuit, otherStudent };
}

async function accessible(page) {
    const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations.map(item => ({ id: item.id, targets: item.nodes.map(node => node.target) }))).toEqual([]);
}

test('registrar reviews connected catalog and student academics without leaving award form', async ({ page }) => {
    const f = await fixture(page);
    await page.goto('/admin/transfer-fixture/');
    await expect(page.locator('.workspace-nav-link[data-workspace="courses"]')).toHaveCount(0);
    await expect(page.locator('.workspace-nav-link[data-workspace="transcripts"]')).toHaveCount(0);
    await page.locator('.workspace-nav-link[data-workspace="institutions"]').click();
    await page.getByRole('button', { name: 'Fictional College', exact: true }).click();
    await page.getByRole('button', { name: 'Next catalog page', exact: true }).click();
    await expect.poll(() => f.sent.some(item => item.path.endsWith('/children/') && item.data.after === f.external)).toBe(true);
    await page.getByRole('button', { name: 'Previous catalog page', exact: true }).click();
    await page.getByRole('button', { name: 'Edit institution', exact: true }).click();
    await page.getByRole('textbox', { name: 'Institution name', exact: true }).fill('Updated Fictional College');
    await page.getByRole('button', { name: 'Save transfer catalog record', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Updated Fictional College');
    expect(f.sent.find(item => item.path.endsWith('/edit/'))).toMatchObject({ data: { code: 'EXT.1', name: 'Updated Fictional College', revision: 'a'.repeat(64) }, csrf: 'fictional-test-token' });
    await page.getByRole('button', { name: 'Open external course', exact: true }).click();
    await page.getByRole('button', { name: 'Define equivalency for this course', exact: true }).click();
    await expect(page.getByLabel('Institutional course', { exact: false }).first()).toHaveValue('');
    await expect(page.locator('#drawer-body [name="institution_id"]')).toHaveCount(0);
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await page.getByRole('button', { name: 'Review equivalency', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('<script>fictional</script>');
    await expect(page.locator('#drawer-body script')).toHaveCount(0);
    await page.getByRole('button', { name: 'Edit equivalency rules', exact: true }).click();
    await expect(page.getByLabel('Credits awarded', { exact: false })).toHaveValue('3');
    await page.getByLabel('Credits awarded', { exact: false }).fill('3.125');
    await page.getByRole('button', { name: 'Save equivalency rules', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('3.125 · TR');
    expect(f.sent.find(item => item.path.includes('/equivalencies/') && item.path.endsWith('/edit/')).data).toMatchObject({ credits_milli: 3125, revision: 'b'.repeat(64), minimum_grade_rank: 2 });
    await page.getByRole('button', { name: 'Award transfer credit', exact: true }).click();
    await expect(page.getByLabel('Accepted institutional course publication', { exact: false })).toHaveValue('');
    await page.getByLabel('Accepted institutional course publication', { exact: false }).selectOption(f.publication);
    await page.locator('#drawer-body').getByRole('combobox', { name: /^Student/ }).selectOption(f.student);
    await page.getByLabel('Posting term', { exact: false }).first().selectOption(f.term);
    await page.getByLabel('External course completion date').fill('2026-05-01');
    await page.getByLabel('External grade rank').fill('2');
    await page.getByRole('button', { name: 'Review student academics', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Existing academic credits', exact: true })).toContainText('ENG.101');
    await expect(page.getByRole('region', { name: 'Student academic review', exact: true })).toContainText('BS.MATH');
    await page.locator('#drawer-body').getByRole('combobox', { name: /^Student/ }).selectOption('');
    await expect(page.getByRole('region', { name: 'Student academic review', exact: true })).toBeEmpty();
    await page.locator('#drawer-body').getByRole('combobox', { name: /^Student/ }).selectOption(f.student);
    await page.getByLabel('Receiving program pursuit').selectOption(f.pursuit);
    await expect(page.getByLabel('External course completion date')).toHaveValue('2026-05-01');
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole('button', { name: 'Confirm transfer award', exact: true }).click();
    await expect(page.locator('#drawer-body [role="status"]').filter({ hasText: 'The transfer setup changed.' })).toBeVisible();
    await expect(page.getByLabel('External course completion date')).toHaveValue('2026-05-01');
    await expect(page.getByLabel('Accepted institutional course publication', { exact: false })).toHaveValue(f.publication);
    await expect(privacy(page)).toContainText('Current Alex');
    expect(f.reads.filter(path => path.endsWith(`/students/${f.student}/directory-privacy/`))).toHaveLength(2);
    expect(f.sent.find(item => item.path === '/sis/transfer-awards/')).toMatchObject({ data: { course_version_id: f.publication, student_id: f.student, institution_id: f.institution, equivalency_id: f.equivalency, revision: 'c'.repeat(64), grade_rank: 2 }, csrf: 'fictional-test-token' });
    expect(f.sent.some(item => item.path.includes('/ui/data/students/'))).toBe(false);
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('transfer catalog permission alone cannot start an award or fetch protected choices', async ({ page }) => {
    const f = await fixture(page);
    await page.goto('/admin/transfer-only-fixture/');
    await expect(page.locator('.workspace-nav-link[data-workspace="students"]')).toHaveCount(0);
    await page.locator('.workspace-nav-link[data-workspace="institutions"]').click();
    await page.locator('#directory-tabs [data-workspace="equivalencies"]').click();
    await page.getByRole('button', { name: 'Open MATH.101 → MATH.101', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Edit equivalency rules', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Award transfer credit', exact: true })).toHaveCount(0);
    await accessible(page);
    expect(f.reads.some(path => path.includes('/sis/students/'))).toBe(false);
    expect(f.sent.some(item => item.path.endsWith('/course-versions/'))).toBe(false);
    expect(f.errors).toEqual([]);
});

async function openEquivalency(page) {
    await page.goto('/admin/transfer-fixture/');
    await page.locator('.workspace-nav-link[data-workspace="institutions"]').click();
    await page.locator('#directory-tabs [data-workspace="equivalencies"]').click();
    await page.getByRole('button', { name: 'Open MATH.101 → MATH.101', exact: true }).click();
}

test('publication pages preserve deliberate selection and render published labels as text', async ({ page }) => {
    const f = await fixture(page, { more: true });
    await openEquivalency(page);
    await page.getByRole('button', { name: 'Award transfer credit', exact: true }).click();
    const choice = page.getByLabel('Accepted institutional course publication', { exact: false });
    await expect(choice).toHaveValue('');
    await page.getByRole('button', { name: 'Load more course publications', exact: true }).click();
    await expect(choice).toBeFocused();
    await expect(choice).toHaveValue('');
    await expect(choice.locator('option')).toHaveCount(3);
    await expect(choice).toContainText('Earlier <script>algebra</script>');
    await expect(page.locator('#drawer-body script')).toHaveCount(0);
    await choice.selectOption(f.olderPublication);
    await expect(choice).toHaveValue(f.olderPublication);
    expect(f.sent.find(item => item.data.cursor === 'frozen-page')).toMatchObject({ csrf: 'fictional-test-token' });
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test('unpublished receiving course explains the prerequisite without submitting an award', async ({ page }) => {
    const f = await fixture(page, { unpublished: true });
    await openEquivalency(page);
    await page.getByRole('button', { name: 'Award transfer credit', exact: true }).click();
    await expect(page.locator('#drawer-error')).toContainText('Catalog staff must publish the institutional course');
    await expect(page.getByRole('button', { name: 'Confirm transfer award', exact: true })).toHaveCount(0);
    expect(f.sent.some(item => item.path === '/sis/transfer-awards/')).toBe(false);
    expect(f.errors).toEqual([]);
});

test('closing a catalog read skips its related records and keeps the drawer closed', async ({ page }) => {
    const f = await fixture(page, { deferCatalog: true });
    await page.goto('/admin/transfer-fixture/');
    await page.locator('.workspace-nav-link[data-workspace="institutions"]').click();
    await page.getByRole('button', { name: 'Fictional College', exact: true }).click();
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    await expect(page.locator('#drawer-body')).toBeEmpty();
    const finished = page.waitForEvent('requestfinished', { predicate: request => new URL(request.url()).pathname === `/sis/ui/transfer/institutions/${f.institution}/` });
    f.release();
    await finished;
    // The isolated fixture has no polling; settle the released read before checking skipped requests.
    await page.waitForLoadState('networkidle');
    await expect(page.locator('#drawer-body')).toBeEmpty();
    expect(f.sent.some(call => call.path.endsWith('/children/'))).toBe(false);
    expect(f.errors).toEqual([]);
});

test('closing student academic review skips the follow-up transcript read', async ({ page }) => {
    const f = await fixture(page, { deferAcademics: true });
    await openEquivalency(page);
    await expect(page.getByRole('group', { name: 'Transfer catalog tasks', exact: true })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Transfer awards', exact: true })).toContainText('No credit awards');
    await page.screenshot({ path: 'test-results/workspace-polished-transfer-equivalency.png' });
    await page.getByRole('button', { name: 'Award transfer credit', exact: true }).click();
    await page.locator('#drawer-body').getByRole('combobox', { name: /^Student/u }).selectOption(f.student);
    await page.screenshot({ path: 'test-results/workspace-polished-transfer-award-form.png' });
    await page.getByRole('button', { name: 'Review student academics', exact: true }).click();
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    await expect(page.locator('#drawer-body')).toBeEmpty();
    const finished = page.waitForEvent('requestfinished', { predicate: request => new URL(request.url()).pathname === `/sis/students/${f.student}/record/` });
    f.release();
    await finished;
    await page.waitForLoadState('networkidle');
    await expect(page.locator('#drawer-body')).toBeEmpty();
    expect(f.reads.some(path => path === `/sis/students/${f.student}/transcript/`)).toBe(false);
    expect(f.sent.some(call => call.path === '/sis/transfer-awards/')).toBe(false);
    expect(f.errors).toEqual([]);
});


async function openingForm(page, options = {}) {
    const f = await fixture(page, options);
    await page.goto('/admin/transfer-fixture/');
    await page.locator('.workspace-nav-link[data-workspace="institutions"]').click();
    await page.getByRole('button', { name: 'Fictional College', exact: true }).click();
    await page.getByRole('button', { name: 'Open external course', exact: true }).click();
    await page.getByRole('button', { name: 'Review equivalency', exact: true }).click();
    await page.getByRole('button', { name: 'Award transfer credit', exact: true }).click();
    await page.locator('#drawer-body').getByRole('combobox', { name: /^Student/ }).selectOption(f.student);
    await page.getByLabel('Posting term', { exact: false }).selectOption(f.term);
    await page.getByLabel('External course completion date').fill('2026-05-01');
    await page.getByLabel('External grade rank').fill('3');
    await page.getByLabel('Accepted institutional course publication', { exact: false }).selectOption(f.publication);
    await page.getByLabel('Receiving program pursuit').selectOption(f.pursuit);
    return f;
}

test('changed transfer setup refreshes while preserving the recipient and deliberately selected publication', async ({ page }) => {
    const f = await openingForm(page, { changeOnFailure: true });
    await page.getByRole('button', { name: 'Confirm transfer award', exact: true }).click();
    const status = page.locator('#drawer-body [role="status"]').filter({ hasText: 'The transfer setup changed.' });
    await expect(status).toBeFocused();
    await expect(page.getByRole('button', { name: 'Confirm transfer award', exact: true })).toBeDisabled();
    await page.screenshot({ path: '/tmp/etsis-transfer-opening-changed-desktop.png' });
    await page.getByRole('button', { name: 'Refresh award setup', exact: true }).click();
    await expect(page.getByLabel('External course completion date')).toHaveValue('2026-05-01');
    await expect(page.getByLabel('External grade rank')).toHaveValue('3');
    await expect(page.locator('#drawer-body').getByRole('combobox', { name: /^Student/ })).toHaveValue(f.student);
    await expect(page.getByLabel('Accepted institutional course publication', { exact: false })).toHaveValue(f.publication);
    await expect(privacy(page)).toContainText('Current Alex');
    expect(f.reads.filter(path => path.endsWith(`/students/${f.student}/directory-privacy/`))).toHaveLength(2);
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByLabel('External course completion date').scrollIntoViewIfNeeded();
    await page.screenshot({ path: '/tmp/etsis-transfer-opening-refreshed-phone.png' });
    await page.getByRole('button', { name: 'Confirm transfer award', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Review award', exact: true })).toBeVisible();
    const posts = f.sent.filter(x => x.path === '/sis/transfer-awards/');
    expect(posts).toHaveLength(2);
    expect(posts[0].data.revision).toBe('a'.repeat(64));
    expect(posts[1].data.revision).toBe('d'.repeat(64));
    expect(posts[0].data.operation_id).not.toBe(posts[1].data.operation_id);
    expect(posts[1].data.student_id).toBe(posts[0].data.student_id);
    expect(f.awards.size).toBe(1);
    expect(f.errors).toEqual([]);
});

test('an interrupted award locks its draft and retries the exact original request once', async ({ page }) => {
    const f = await openingForm(page, { failAward: false, interruptAward: true, changeAfterInterruption: true });
    await page.getByRole('button', { name: 'Confirm transfer award', exact: true }).click();
    const status = page.locator('#drawer-body [role="status"]').filter({ hasText: 'The result is uncertain.' });
    await expect(status).toBeFocused();
    await expect(page.getByLabel('External course completion date')).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Refresh award setup', exact: true })).toBeDisabled();
    await expect(privacy(page)).toContainText('Current Alex');
    await expect(page.locator('#drawer-body').getByRole('combobox', { name: /^Student/ })).toBeDisabled();
    const reference = page.getByText('Original confirmation reference:', { exact: false });
    await expect(reference).toContainText(f.sent.find(x => x.path === '/sis/transfer-awards/').data.operation_id);
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await reference.scrollIntoViewIfNeeded();
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.screenshot({ path: '/tmp/etsis-transfer-receipt-uncertain-phone.png' });
    await page.getByRole('button', { name: 'Retry original confirmation', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Review award', exact: true })).toBeVisible();
    const posts = f.sent.filter(x => x.path === '/sis/transfer-awards/');
    expect(posts).toHaveLength(2);
    expect(posts[0].data).toEqual(posts[1].data);
    expect(f.awards.size).toBe(1);
    expect([...f.awards.values()][0].credits_milli).toBe(3000);
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('lost award authority clears recipient values and future completion is constrained by the server date', async ({ page }) => {
    const f = await openingForm(page, { failAward: false, denyAward: true });
    const completed = page.getByLabel('External course completion date');
    await expect(completed).toHaveAttribute('max', '2026-08-10');
    await completed.fill('2026-08-11');
    await page.getByRole('button', { name: 'Confirm transfer award', exact: true }).click();
    expect(f.sent.filter(x => x.path === '/sis/transfer-awards/')).toHaveLength(0);
    await completed.fill('2026-05-01');
    await page.getByRole('button', { name: 'Confirm transfer award', exact: true }).click();
    await expect(page.locator('#drawer-body [role="status"]').filter({ hasText: 'Private review details have been cleared.' })).toBeFocused();
    await expect(page.locator('#drawer-body input, #drawer-body select')).toHaveCount(0);
    await expect(privacy(page)).toContainText('Privacy status is unavailable');
    await expect(page.locator('#drawer-body')).not.toContainText('Alex');
    expect(f.awards.size).toBe(0);
    expect(f.errors).toEqual([]);
});

test('a late accepted award response cannot reopen a closed drawer', async ({ page }) => {
    const f = await openingForm(page, { failAward: false, deferAward: true });
    const response = page.waitForResponse(r => r.url().endsWith('/sis/transfer-awards/'));
    await page.getByRole('button', { name: 'Confirm transfer award', exact: true }).click();
    await expect(page.getByLabel('External course completion date')).toBeDisabled();
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    f.release();
    await response;
    await expect(page.locator('#record-drawer')).not.toHaveClass(/show/);
    expect(f.sent.filter(x => x.path === '/sis/transfer-awards/')).toHaveLength(1);
    expect(f.errors).toEqual([]);
});


test('receiving program choice is deliberate, paged, escaped and preserved through setup refresh', async ({ page }) => {
    const f = await openingForm(page, { morePrograms: true, changeOnFailure: true });
    const receiving = page.getByLabel('Receiving program pursuit');
    await receiving.selectOption('');
    await page.getByRole('button', { name: 'Confirm transfer award', exact: true }).click();
    expect(f.sent.filter(x => x.path === '/sis/transfer-awards/')).toHaveLength(0);
    await page.getByRole('button', { name: 'Load more receiving programs', exact: true }).click();
    await expect(receiving.locator('option')).toHaveCount(3);
    await expect(receiving).toContainText('<script>Fictional second program</script>');
    await expect(page.locator('#drawer-body script')).toHaveCount(0);
    await receiving.selectOption(f.otherPursuit);
    await page.getByRole('button', { name: 'Confirm transfer award', exact: true }).click();
    await page.getByRole('button', { name: 'Refresh award setup', exact: true }).click();
    await expect(receiving).toHaveValue('');
    await expect(page.getByText('The earlier receiving program is not in the loaded active choices.', { exact: false })).toBeVisible();
    await page.getByRole('button', { name: 'Load more receiving programs', exact: true }).click();
    await expect(receiving).toHaveValue(f.otherPursuit);
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await receiving.scrollIntoViewIfNeeded();
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.screenshot({ path: '/tmp/etsis-transfer-pursuit-phone.png' });
    await page.getByRole('button', { name: 'Confirm transfer award', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Review award', exact: true })).toBeVisible();
    const posts = f.sent.filter(x => x.path === '/sis/transfer-awards/');
    expect(posts).toHaveLength(2);
    expect(posts.every(x => x.data.assignment_id === f.otherPursuit)).toBe(true);
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('closed program pages cannot be selected and later active receiving choices can be loaded', async ({ page }) => {
    const f = await fixture(page, { closedPrograms: true, morePrograms: true });
    await openEquivalency(page);
    await page.getByRole('button', { name: 'Award transfer credit', exact: true }).click();
    await page.locator('#drawer-body').getByRole('combobox', { name: /^Student/ }).selectOption(f.student);
    const receiving = page.getByLabel('Receiving program pursuit');
    await expect(page.getByText('No active receiving programs are in this page.', { exact: false })).toBeVisible();
    await expect(receiving.locator('option')).toHaveCount(1);
    await page.getByRole('button', { name: 'Load more receiving programs', exact: true }).click();
    await receiving.selectOption(f.otherPursuit);
    await expect(receiving).toHaveValue(f.otherPursuit);
    await expect(receiving).not.toContainText('CLOSED');
    expect(f.sent.some(x => x.path.includes('/academic-work/'))).toBe(false);
    expect(f.errors).toEqual([]);
});

test('a late program page cannot contaminate a different selected student', async ({ page }) => {
    const f = await fixture(page, { multipleStudents: true, deferPrograms: true });
    await openEquivalency(page);
    await page.getByRole('button', { name: 'Award transfer credit', exact: true }).click();
    const student = page.locator('#drawer-body').getByRole('combobox', { name: /^Student/ });
    await student.selectOption(f.student);
    await expect(page.getByRole('button', { name: 'Confirm transfer award', exact: true })).toBeDisabled();
    await student.selectOption(f.otherStudent);
    const receiving = page.getByLabel('Receiving program pursuit');
    await receiving.selectOption(f.otherPursuit);
    const response = page.waitForResponse(r => r.url().endsWith(`/students/${f.student}/programs/`));
    f.release(); await response; await page.waitForLoadState('networkidle');
    await expect(receiving).toHaveValue(f.otherPursuit);
    await expect(receiving).not.toContainText('Mathematics');
    await expect(student).toHaveValue(f.otherStudent);
    expect(f.errors).toEqual([]);
});

test('denied receiving program reads clear the private award and late pages keep a closed drawer closed', async ({ page }) => {
    const f = await fixture(page, { denyPrograms: true });
    await openEquivalency(page);
    await page.getByRole('button', { name: 'Award transfer credit', exact: true }).click();
    await page.locator('#drawer-body').getByRole('combobox', { name: /^Student/ }).selectOption(f.student);
    await expect(page.locator('#drawer-body [role="status"]').filter({ hasText: 'Private review details have been cleared.' })).toBeFocused();
    await expect(page.locator('#drawer-body input, #drawer-body select')).toHaveCount(0);
    expect(f.sent.filter(x => x.path === '/sis/transfer-awards/')).toHaveLength(0);
    expect(f.errors).toEqual([]);
});

test('closing a receiving program read prevents a late page from reopening the form', async ({ page }) => {
    const f = await fixture(page, { deferPrograms: true });
    await openEquivalency(page);
    await page.getByRole('button', { name: 'Award transfer credit', exact: true }).click();
    await page.locator('#drawer-body').getByRole('combobox', { name: /^Student/ }).selectOption(f.student);
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    const response = page.waitForResponse(r => r.url().endsWith(`/students/${f.student}/programs/`));
    f.release(); await response; await page.waitForLoadState('networkidle');
    await expect(page.locator('#drawer-body')).toBeEmpty();
    expect(f.errors).toEqual([]);
});


test('a missing opening reference prevents an untracked initial confirmation', async ({ page }) => {
    const f = await fixture(page, { missingOpeningReference: true });
    await openEquivalency(page);
    await page.getByRole('button', { name: 'Award transfer credit', exact: true }).click();
    await expect(page.locator('#drawer-error')).toContainText('A transfer confirmation reference could not be prepared.');
    await expect(page.getByRole('button', { name: 'Confirm transfer award', exact: true })).toHaveCount(0);
    expect(f.sent.filter(x => x.path === '/sis/transfer-awards/')).toHaveLength(0);
    expect(f.errors).toEqual([]);
});

test('initial transfer privacy follows the selected recipient and clears with an empty selection', async ({ page }) => {
    const f = await fixture(page, { multipleStudents: true });
    await openEquivalency(page);
    await page.getByRole('button', { name: 'Award transfer credit', exact: true }).click();
    const student = page.locator('#drawer-body').getByRole('combobox', { name: /^Student/ });
    await expect(student).toHaveValue('');
    await expect(privacy(page)).toHaveCount(0);
    await student.selectOption(f.student);
    await expect(privacy(page)).toContainText('Current Alex <script>');
    await expect(privacy(page)).toContainText('FERPA directory restriction recorded');
    await expect(privacy(page).locator('script')).toHaveCount(0);
    await page.getByRole('button', { name: 'Review student academics', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Student academic review', exact: true })).toContainText('ENG.101');
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    expect((await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await student.focus();
    await student.press('ArrowDown');
    await student.press('Enter');
    await expect(student).toHaveValue(f.otherStudent);
    await expect(privacy(page)).toContainText('Current Sam');
    await expect(privacy(page)).not.toContainText('Current Alex');
    await expect(page.getByRole('region', { name: 'Student academic review', exact: true })).toBeEmpty();
    await student.selectOption('');
    await expect(privacy(page)).toHaveCount(0);
    await expect(page.getByLabel('Receiving program pursuit')).toHaveValue('');
    expect(f.sent.filter(call => call.path === '/sis/transfer-awards/')).toHaveLength(0);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

for (const selection of ['other', 'empty']) test(`a late privacy reply cannot restore the earlier transfer recipient after selecting ${selection}`, async ({ page }) => {
    const f = await fixture(page, { multipleStudents: true, deferPrivacy: true });
    await openEquivalency(page);
    await page.getByRole('button', { name: 'Award transfer credit', exact: true }).click();
    const student = page.locator('#drawer-body').getByRole('combobox', { name: /^Student/ });
    const response = page.waitForResponse(reply => reply.url().endsWith(`/students/${f.student}/directory-privacy/`));
    await student.selectOption(f.student);
    await expect(privacy(page)).toContainText('Checking the current FERPA');
    await student.selectOption(selection === 'other' ? f.otherStudent : '');
    if (selection === 'other') await expect(privacy(page)).toContainText('Current Sam');
    f.release(); await (await response).finished();
    if (selection === 'other') await expect(privacy(page)).toContainText('Current Sam');
    else await expect(privacy(page)).toHaveCount(0);
    await expect(page.locator('#drawer-body')).not.toContainText('Current Alex');
    expect(f.errors).toEqual([]);
});

for (const failure of ['denied', 'mismatched']) test(`an initial transfer privacy ${failure} stays explicit without granting disclosure or blocking academic access`, async ({ page }) => {
    const options = failure === 'denied' ? { privacyFailure: 403 } : { privacyStudent: '0'.repeat(26) };
    const f = await fixture(page, options);
    await openEquivalency(page);
    await page.getByRole('button', { name: 'Award transfer credit', exact: true }).click();
    await page.locator('#drawer-body').getByRole('combobox', { name: /^Student/ }).selectOption(f.student);
    await expect(privacy(page)).toContainText(failure === 'denied'
        ? 'Student privacy status is no longer available' : 'Privacy status is unavailable');
    await expect(privacy(page)).not.toContainText('Current Alex');
    await page.getByRole('button', { name: 'Review student academics', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Student academic review', exact: true })).toContainText('ENG.101');
    options.privacyFailure = null; options.privacyStudent = null;
    await page.getByRole('button', { name: 'Refresh privacy status', exact: true }).click();
    await expect(privacy(page)).toContainText('Current Alex');
    await expect(privacy(page)).toContainText('FERPA directory restriction recorded');
    expect(f.sent.filter(call => call.path === '/sis/transfer-awards/')).toHaveLength(0);
    expect(f.errors).toEqual([]);
});

for (const failure of ['profile_denied', 'profile_mismatched', 'transcript_denied']) test(`initial transfer ${failure} clears the private task and named privacy context`, async ({ page }) => {
    const options = { denyAcademics: failure === 'profile_denied',
        profileStudent: failure === 'profile_mismatched' ? '0'.repeat(26) : null,
        denyTranscript: failure === 'transcript_denied' };
    const f = await fixture(page, options);
    await openEquivalency(page);
    await page.getByRole('button', { name: 'Award transfer credit', exact: true }).click();
    await page.locator('#drawer-body').getByRole('combobox', { name: /^Student/ }).selectOption(f.student);
    await expect(privacy(page)).toContainText('Current Alex');
    await page.getByRole('button', { name: 'Review student academics', exact: true }).click();
    await expect(page.locator('#drawer-body input, #drawer-body select')).toHaveCount(0);
    await expect(privacy(page)).toContainText('Privacy status is unavailable');
    await expect(page.locator('#drawer-body')).not.toContainText('Current Alex');
    await expect(page.locator('#drawer-body')).not.toContainText('ENG.101');
    if (failure !== 'transcript_denied') expect(f.reads.some(path => path.endsWith('/transcript/'))).toBe(false);
    expect(f.sent.filter(call => call.path === '/sis/transfer-awards/')).toHaveLength(0);
    expect(f.errors).toEqual([]);
});

test('a late recipient academic review cannot appear under a different transfer student notice', async ({ page }) => {
    const f = await fixture(page, { multipleStudents: true, deferAcademics: true });
    await openEquivalency(page);
    await page.getByRole('button', { name: 'Award transfer credit', exact: true }).click();
    const student = page.locator('#drawer-body').getByRole('combobox', { name: /^Student/ });
    await student.selectOption(f.student);
    await expect(privacy(page)).toContainText('Current Alex');
    const response = page.waitForResponse(reply => reply.url().endsWith(`/students/${f.student}/record/`));
    await page.getByRole('button', { name: 'Review student academics', exact: true }).click();
    await student.selectOption(f.otherStudent);
    await expect(privacy(page)).toContainText('Current Sam');
    f.release(); await (await response).finished();
    await expect(page.getByRole('region', { name: 'Student academic review', exact: true })).toBeEmpty();
    expect(f.reads.some(path => path.endsWith('/transcript/'))).toBe(false);
    expect(f.errors).toEqual([]);
});

test('a late initial transfer publication reply cannot reopen a closing drawer', async ({ page }) => {
    const f = await fixture(page, { deferPublications: true });
    await openEquivalency(page);
    const response = page.waitForResponse(reply => reply.url().includes('/course-versions/'));
    await page.getByRole('button', { name: 'Award transfer credit', exact: true }).click();
    await page.addStyleTag({ content: '#record-drawer { transition-duration: 1s !important; }' });
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    f.release(); await (await response).finished();
    await expect(page.locator('#record-drawer')).not.toHaveClass(/show/);
    await expect(privacy(page)).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Confirm transfer award', exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});

test('a denied publication continuation clears the selected transfer recipient and private controls', async ({ page }) => {
    const f = await fixture(page, { more: true, denyMorePublications: true });
    await openEquivalency(page);
    await page.getByRole('button', { name: 'Award transfer credit', exact: true }).click();
    await page.locator('#drawer-body').getByRole('combobox', { name: /^Student/ }).selectOption(f.student);
    await expect(privacy(page)).toContainText('Current Alex');
    await page.getByRole('button', { name: 'Load more course publications', exact: true }).click();
    await expect(privacy(page)).toContainText('Privacy status is unavailable');
    await expect(page.locator('#drawer-body input, #drawer-body select')).toHaveCount(0);
    await expect(page.locator('#drawer-body')).not.toContainText('Current Alex');
    expect(f.sent.filter(call => call.path === '/sis/transfer-awards/')).toHaveLength(0);
    expect(f.errors).toEqual([]);
});
