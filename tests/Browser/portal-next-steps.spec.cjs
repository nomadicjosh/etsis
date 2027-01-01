const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;

// Fictional people, programs and deadlines only; every portal read is mocked.
const id = n => `01K${String(n).padStart(23, '0')}`;
const person = id(1), student = id(2);
const shots = process.env.NEXT_STEPS_SCREENSHOTS;
const home = '/portal/student/';
const list = page => page.locator('.campus-next-steps');
// The device matches the institution's zone unless a test says otherwise, so no second time is shown.
test.use({ timezoneId: 'America/Los_Angeles' });

function me(students) {
    return { person: { id: person, given_name: 'Jordan', family_name: 'Rivera', institutional_id: 'S-FICTION' },
        contact: { preferred_name: 'Jordan', phone: '', address: '', version: 0 },
        students: students ? [{ id: student }] : [] };
}

function step(area, code, priority, params = {}, due = null, link = null) {
    const links = { applications: '/portal/student/applications/', holds: '/portal/student/grades/',
        waitlists: '/portal/student/registration/', registration: '/portal/student/registration/',
        accounts: '/portal/student/accounts/', aid: '/portal/student/accounts/', agreements: '/portal/student/agreements/',
        fees: '/portal/student/transcripts/', advising: '/portal/student/progress/',
        transcripts: '/portal/student/transcripts/', profile: '/portal/student/profile/' };
    return { area, code, priority, params, due, link: link ?? links[area] };
}

const studentSteps = [
    step('waitlists', 'waitlist_offer', 'deadline', { course: 'BIO-110', section: '02' }, { at: '2026-08-12T17:00:00Z' }),
    step('agreements', 'agreement_decide', 'deadline', { title: 'Fall housing terms', term: 'Fall 2026' }, { on: '2026-08-20' }),
    step('holds', 'hold_blocks_registration_office', 'action', { office: 'Fictional Records Office' }),
    step('accounts', 'balance_due', 'action', { amount_minor: 125000, currency: 'USD' }),
    step('registration', 'registration_open', 'info', { term: '2026FA' }, { at: '2026-08-31T07:00:00Z' }),
    step('waitlists', 'waitlist_place', 'info', { course: 'CHEM-201', section: '01', rank: 3 }),
    step('agreements', 'unavailable', 'info'),
];

const feeId = id(70), applicationFeeId = id(71);
const moreSteps = [
    step('advising', 'advising_checkin', 'deadline', { program: 'PSY-AA' }, { on: '2026-08-20' }),
    step('fees', 'fee_transcript_unpaid', 'action', { program: 'Fictional Psychology', amount_minor: 2500, currency: 'USD' },
        null, `/portal/student/transcripts/?fee=${feeId}`),
    step('fees', 'fee_application_ready', 'action', { program: 'Fictional Nursing' }, null, `/portal/apply/?fee=${applicationFeeId}`),
    step('waitlists', 'waitlist_lottery', 'info', { course: 'HIST-101', section: '01' }, { at: '2026-08-15T07:00:00Z' }),
    step('advising', 'advising_appointment', 'info', { program: 'PSY-AA', advisor: 'Avery Fictional' },
        { at: '2026-08-12T16:00:00Z' }),
    step('fees', 'unavailable', 'info'),
];

const applicantSteps = [
    step('applications', 'application_item', 'deadline', { program: 'BSN', term: '2027SP', item: 'Previous transcript' },
        { on: '2026-09-01' }),
    step('applications', 'application_item', 'action', { program: 'BSN', term: '2027SP', item: 'Personal statement' }),
    step('applications', 'application_request_pending', 'info', { program: 'BSN', term: '2027SP' }),
];

async function mock(page, { students = true, steps = [], more = 0, read = null } = {}) {
    const seen = [];
    await page.route(/\/portal\/api\//, async route => {
        const path = new URL(route.request().url()).pathname;
        seen.push(path);
        if (path === '/portal/api/me/') return route.fulfill({ json: me(students) });
        if (path === '/portal/api/campus-news/') return route.fulfill({ json: { person_id: person, items: [], next_after: null } });
        if (path === '/portal/api/next-steps/') {
            if (read) return read(route);
            return route.fulfill({ json: { person_id: person, timezone: 'America/Los_Angeles', students, items: steps, more } });
        }
        return route.fulfill({ status: 404, json: {} });
    });
    return seen;
}

async function accessible(page) {
    const scan = await new AxeBuilder({ page }).include('#campus-service-content')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => ({ id: item.id, nodes: item.nodes.map(node => node.target) }))).toEqual([]);
}

test('a student sees prioritized next steps with text priorities, institution-time deadlines and links', async ({ page }) => {
    const seen = await mock(page, { steps: studentSteps, more: 2 });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto(home);
    await expect(list(page).getByRole('heading', { name: 'Next steps', exact: true })).toBeVisible();
    const items = list(page).locator('ol > li');
    await expect(items).toHaveCount(7);
    await expect(items.nth(0)).toContainText('Action required by a deadline');
    await expect(items.nth(0)).toContainText('A seat is offered in BIO-110 02. Accept it before the offer ends.');
    await expect(items.nth(0).locator('time')).toHaveAttribute('datetime', '2026-08-12T17:00:00Z');
    await expect(items.nth(0).locator('time')).toContainText(/10:00\sAM\sPacific Daylight Time/);
    await expect(items.nth(1)).toContainText('Review and respond to “Fall housing terms” (Fall 2026).');
    await expect(items.nth(1)).toContainText('Due Aug 20, 2026');
    await expect(items.nth(2)).toContainText('Action required');
    await expect(items.nth(2)).toContainText('A hold prevents registration. Contact Fictional Records Office to resolve it.');
    await expect(items.nth(3)).toContainText('You have a balance of $1,250.00 due.');
    await expect(items.nth(4)).toContainText('For your information');
    // 07:00 UTC is midnight in Los Angeles: the window ends with Aug 30 there, and the zone is named.
    await expect(items.nth(4)).toContainText(/Closes at the end of Aug 30, 2026 \(midnight Pacific Daylight Time\)/);
    await expect(items.nth(4)).not.toContainText('12:00 AM');
    await expect(list(page)).not.toContainText('your time');
    await expect(items.nth(4).locator('time')).toHaveAttribute('datetime', '2026-08-31T07:00:00Z');
    await expect(items.nth(5)).toContainText('You are number 3 on the waitlist for CHEM-201 01.');
    await expect(items.nth(6)).toContainText('We couldn’t check enrollment agreements right now.');
    await expect(items.nth(6).getByRole('link')).toHaveCount(0);
    await expect(list(page)).toContainText('2 more in the pages below.');
    const offer = items.nth(0).getByRole('link', { name: 'Go to Registration', exact: true });
    await expect(offer).toHaveAttribute('href', '/portal/student/registration/');
    await expect(offer).toHaveAccessibleDescription('A seat is offered in BIO-110 02. Accept it before the offer ends.');
    await expect(items.nth(2).getByRole('link')).toHaveText('Go to Grades & academic status');
    await accessible(page);
    if (shots) await page.screenshot({ path: `${shots}/student-next-steps.png`, fullPage: true });
    expect(seen.filter(path => path === '/portal/api/next-steps/')).toHaveLength(1);
    expect(errors).toEqual([]);
});

test('aid offers awaiting a decision and unread progress notices appear with their own links', async ({ page }) => {
    await mock(page, { steps: [
        step('aid', 'aid_offer', 'deadline', { title: 'Fictional fall grant', term: '2026FA' }, { on: '2026-09-01' }),
        step('aid', 'aid_offer_expired', 'action', { title: 'Fictional summer grant', term: '2026SU' }),
        step('aid', 'sap_notices', 'action', { count: 2 }, null, '/portal/student/progress/'),
    ] });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto(home);
    const items = list(page).locator('ol > li');
    await expect(items).toHaveCount(3);
    await expect(items.nth(0)).toContainText('Accept or decline your aid offer “Fictional fall grant” (2026FA).');
    await expect(items.nth(0)).toContainText('Due Sep 1, 2026');
    await expect(items.nth(0).getByRole('link')).toHaveText('Go to Accounts');
    await expect(items.nth(1)).toContainText('has passed. Contact the financial aid office.');
    await expect(items.nth(2)).toContainText('Read your 2 satisfactory academic progress notices.');
    const progress = items.nth(2).getByRole('link', { name: 'Go to Degree progress', exact: true });
    await expect(progress).toHaveAttribute('href', '/portal/student/progress/');
    await accessible(page);
    expect(errors).toEqual([]);
});

test.describe('a student whose device is in another time zone', () => {
    test.use({ timezoneId: 'Asia/Tokyo' });
    test('also sees each deadline in their own time', async ({ page }) => {
        await mock(page, { steps: studentSteps, more: 2 });
        await page.goto(home);
        const items = list(page).locator('ol > li');
        await expect(items).toHaveCount(7);
        // 17:00 UTC is 10:00 AM in Los Angeles and 2:00 AM the next day in Tokyo.
        await expect(items.nth(0)).toContainText(/10:00\sAM\sPacific Daylight Time/);
        await expect(items.nth(0)).toContainText(/\(Aug 13, 2026, 2:00\sAM\sJapan Standard Time your time\)/);
        // Midnight in Los Angeles is 4:00 PM in Tokyo on Aug 31.
        await expect(items.nth(4)).toContainText(/Closes at the end of Aug 30, 2026 \(midnight Pacific Daylight Time\)/);
        await expect(items.nth(4)).toContainText(/\(Aug 31, 2026, 4:00\sPM\sJapan Standard Time your time\)/);
        // A calendar due date has no time of day, so it is not converted.
        await expect(items.nth(1)).not.toContainText('your time');
        await accessible(page);
    });
});

test('an applicant sees requested checklist items first and the list reflows at 320 pixels', async ({ page }) => {
    await mock(page, { students: false, steps: applicantSteps });
    await page.setViewportSize({ width: 320, height: 900 });
    await page.goto(home);
    const items = list(page).locator('ol > li');
    await expect(items).toHaveCount(3);
    await expect(items.nth(0)).toContainText('Send “Previous transcript” for your BSN application (2027SP).');
    await expect(items.nth(0)).toContainText('Due Sep 1, 2026');
    await expect(items.nth(2)).toContainText('Admissions is reviewing your request about your BSN application.');
    await expect(list(page)).not.toContainText('null');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    if (shots) await list(page).screenshot({ path: `${shots}/applicant-next-steps.png` });
    await page.locator('html').evaluate(el => el.style.setProperty('font-size', '200%', 'important'));
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    await accessible(page);
});

test('nothing outstanding shows the all-set message with useful links', async ({ page }) => {
    await mock(page, { students: true, steps: [] });
    await page.goto(home);
    await expect(list(page)).toContainText('You’re all set for now.');
    for (const [name, href] of [['Applications', 'applications'], ['Registration', 'registration'],
        ['Degree progress', 'progress'], ['Advising', 'advising'], ['Accounts', 'accounts'], ['Transcripts', 'transcripts']]) {
        await expect(list(page).getByRole('link', { name, exact: true })).toHaveAttribute('href', `/portal/student/${href}/`);
    }
    await accessible(page);
});

test('a failed read keeps the rest of My campus, and refresh by keyboard announces the result', async ({ page }) => {
    let reads = 0;
    await mock(page, { read: route => ++reads === 1
        ? route.fulfill({ status: 503, json: { error: 'Fictional private upstream detail.' } })
        : route.fulfill({ json: { person_id: person, timezone: 'America/Los_Angeles', students: true,
            items: [studentSteps[3]], more: 0 } }) });
    await page.goto(home);
    const status = list(page).getByRole('status');
    await expect(status).toHaveText('We couldn’t check your next steps right now. Try again in a moment.');
    await expect(page.locator('#campus-service-content')).toContainText('Your campus identity');
    await expect(page.locator('#campus-service-content')).not.toContainText('Fictional private upstream detail.');
    const refresh = list(page).getByRole('button', { name: 'Refresh next steps', exact: true });
    await refresh.focus();
    await expect(refresh).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(status).toHaveText('Next steps updated.');
    await expect(list(page).locator('ol > li')).toHaveCount(1);
    await expect(refresh).toBeFocused();
    await page.keyboard.press('Shift+Tab');
    await expect(page.locator(':focus')).not.toHaveCount(0);
});

test('a response for another person or with private keys is never shown', async ({ page }) => {
    let reads = 0;
    await mock(page, { read: route => route.fulfill({ json: ++reads === 1
        ? { person_id: id(9), timezone: 'UTC', students: true, items: [studentSteps[2]], more: 0 }
        : { person_id: person, timezone: 'UTC', students: true, more: 0,
            items: [{ ...studentSteps[2], params: { reason: 'Fictional private hold reason.' } }] } }) });
    await page.goto(home);
    await expect(list(page).getByRole('status')).toContainText('We couldn’t check your next steps');
    await expect(list(page).locator('ol > li')).toHaveCount(0);
    const second = page.waitForResponse(response => response.url().endsWith('/portal/api/next-steps/'));
    await list(page).getByRole('button', { name: 'Refresh next steps', exact: true }).click();
    await second;
    await expect(list(page).getByRole('status')).toContainText('We couldn’t check your next steps');
    expect(reads).toBe(2);
    await expect(list(page)).not.toContainText('Fictional private hold reason.');
    await expect(list(page).locator('ol > li')).toHaveCount(0);
});

test('advising, lottery and fee steps name the program, amount and moment, and link to the page that resolves them', async ({ page }) => {
    await mock(page, { steps: moreSteps });
    await page.goto(home);
    const items = list(page).locator('ol > li');
    await expect(items).toHaveCount(6);
    await expect(items.nth(0)).toContainText('Your advisor asked you to reply to a check-in for PSY-AA.');
    await expect(items.nth(0)).toContainText('Due Aug 20, 2026');
    await expect(items.nth(0).getByRole('link')).toHaveText('Go to Degree progress & advising');
    await expect(items.nth(0).getByRole('link')).toHaveAttribute('href', '/portal/student/progress/');
    await expect(items.nth(1)).toContainText('Pay the official transcript fee: $25.00 remaining.');
    await expect(items.nth(1).getByRole('link')).toHaveText('Go to Transcripts');
    await expect(items.nth(1).getByRole('link')).toHaveAttribute('href', `/portal/student/transcripts/?fee=${feeId}`);
    await expect(items.nth(2)).toContainText('Your application fee for Fictional Nursing is settled. Finish and submit your application.');
    await expect(items.nth(2).getByRole('link')).toHaveText('Go to your application');
    await expect(items.nth(2).getByRole('link')).toHaveAttribute('href', `/portal/apply/?fee=${applicationFeeId}`);
    await expect(items.nth(2).getByRole('link')).toHaveAccessibleDescription(
        'Your application fee for Fictional Nursing is settled. Finish and submit your application.');
    // A lottery drawn at midnight is a moment, not the end of a day.
    await expect(items.nth(3)).toContainText('You are in the waitlist lottery for HIST-101 01. Your place is set when the lottery is drawn.');
    await expect(items.nth(3)).toContainText(/Drawn Aug 15, 2026, 12:00\sAM\sPacific Daylight Time/);
    await expect(items.nth(3)).not.toContainText('end of');
    await expect(items.nth(4)).toContainText('You have an advising appointment with Avery Fictional for PSY-AA.');
    await expect(items.nth(4)).toContainText(/Starts Aug 12, 2026, 9:00\sAM\sPacific Daylight Time/);
    await expect(items.nth(4).locator('time')).toHaveAttribute('datetime', '2026-08-12T16:00:00Z');
    await expect(list(page)).not.toContainText('your time');
    await expect(items.nth(5)).toContainText('We couldn’t check fees right now.');
    await expect(items.nth(5).getByRole('link')).toHaveCount(0);
    await page.setViewportSize({ width: 320, height: 900 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    await accessible(page);
    if (shots) await list(page).screenshot({ path: `${shots}/more-next-steps.png` });
});

test.describe('advising and lottery moments on a device in another time zone', () => {
    test.use({ timezoneId: 'Asia/Tokyo' });
    test('also show the student\'s own time', async ({ page }) => {
        await mock(page, { steps: moreSteps });
        await page.goto(home);
        const items = list(page).locator('ol > li');
        await expect(items).toHaveCount(6);
        // 16:00 UTC is 9:00 AM in Los Angeles and 1:00 AM the next day in Tokyo.
        await expect(items.nth(4)).toContainText(/Starts Aug 12, 2026, 9:00\sAM\sPacific Daylight Time \(Aug 13, 2026, 1:00\sAM\sJapan Standard Time your time\)/);
        await expect(items.nth(3)).toContainText(/\(Aug 15, 2026, 4:00\sPM\sJapan Standard Time your time\)/);
        // A calendar due date is not converted.
        await expect(items.nth(0)).not.toContainText('your time');
        await accessible(page);
    });
});

test('a next step linking outside the owner portal is never shown', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await mock(page, { steps: [step('fees', 'fee_transcript_ready', 'action', { program: 'Fictional Psychology' }, null,
        'https://example.test/pay')] });
    await page.goto(home);
    await expect(list(page).getByRole('status')).toContainText('We couldn’t check your next steps');
    await expect(list(page).locator('a[href^="https://"]')).toHaveCount(0);
    expect(errors).toEqual([]);
});

const gapSteps = [
    step('applications', 'application_document_rejected', 'action', { program: 'BSN', term: '2027SP', count: 1 }),
    step('applications', 'application_documents_rejected_contact', 'action', { program: 'AA-ART', term: '2027SP', count: 2 }),
    step('transcripts', 'transcript_ready_pickup', 'action', { count: 1 }),
    step('profile', 'email_verify', 'action', {}, null, '/portal/verify-email/'),
    step('profile', 'profile_request', 'action', { area: 'emergency_contacts' }),
    step('transcripts', 'transcript_ready_electronic_many', 'info', { count: 2 }),
    step('transcripts', 'transcript_pending', 'info', { count: 1 }),
    step('profile', 'unavailable', 'info'),
];

test('document, transcript, profile and email steps read plainly and link to the page that resolves them', async ({ page }) => {
    await mock(page, { steps: gapSteps });
    await page.goto(home);
    const items = list(page).locator('ol > li');
    await expect(items).toHaveCount(8);
    await expect(items.nth(0)).toContainText(
        'A document you uploaded for BSN (2027SP) did not pass the safety scan. Upload a replacement.');
    await expect(items.nth(0).getByRole('link')).toHaveText('Go to Applications');
    await expect(items.nth(1)).toContainText(
        '2 documents you uploaded for AA-ART (2027SP) did not pass the safety scan. Contact admissions about sending replacements.');
    await expect(items.nth(2)).toContainText(
        'Your official transcript is prepared. Contact the registrar for pickup instructions.');
    await expect(items.nth(2).getByRole('link')).toHaveText('Go to Transcripts');
    await expect(items.nth(2).getByRole('link')).toHaveAttribute('href', '/portal/student/transcripts/');
    await expect(items.nth(3)).toContainText('Verify your sign-in email address before you submit an application.');
    await expect(items.nth(3).getByRole('link')).toHaveText('Go to email verification');
    await expect(items.nth(3).getByRole('link')).toHaveAttribute('href', '/portal/verify-email/');
    await expect(items.nth(3).getByRole('link')).toHaveAccessibleDescription(
        'Verify your sign-in email address before you submit an application.');
    await expect(items.nth(4)).toContainText('The office asked you to update your emergency contacts. Reply on your profile.');
    await expect(items.nth(4).getByRole('link')).toHaveText('Go to Profile');
    await expect(items.nth(4).getByRole('link')).toHaveAttribute('href', '/portal/student/profile/');
    await expect(items.nth(5)).toContainText('2 official transcripts are prepared and waiting to be delivered.');
    await expect(items.nth(5)).toContainText('For your information');
    await expect(items.nth(6)).toContainText('Your official transcript request is being prepared.');
    await expect(items.nth(7)).toContainText('We couldn’t check your profile right now.');
    await page.setViewportSize({ width: 320, height: 900 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    await accessible(page);
    if (shots) await list(page).screenshot({ path: `${shots}/gap-next-steps.png` });
});

test('a changed email verification link is never shown', async ({ page }) => {
    await mock(page, { steps: [step('profile', 'email_verify', 'action', {}, null, '/portal/verify-email/?next=/sis/')] });
    await page.goto(home);
    await expect(list(page).getByRole('status')).toContainText('We couldn’t check your next steps');
    await expect(list(page).locator('ol > li')).toHaveCount(0);
});

const accountSteps = [
    step('accounts', 'payment_plan_overdue', 'deadline', { amount_minor: 50000, currency: 'USD', term: 'Fall 2026' },
        { on: '2026-08-01' }),
    step('accounts', 'payment_plan_installment', 'deadline', { amount_minor: 50000, currency: 'USD', term: 'Spring 2027' },
        { on: '2026-09-30' }),
    step('accounts', 'payment_resume', 'action', { amount_minor: 12345, currency: 'USD' }),
    step('accounts', 'payment_plan_declined', 'action', { term: 'Summer 2026' }),
    step('accounts', 'tax_form_contact', 'action', { year: '2025' }),
    step('accounts', 'payment_processing', 'info', { amount_minor: 20000, currency: 'USD' }),
    step('accounts', 'payment_plan_pending', 'info', { term: 'Spring 2027' }),
    step('accounts', 'refund_pending_many', 'info', { count: 2 }),
    step('accounts', 'tax_form_open', 'info', { year: '2026' }),
    step('accounts', 'unavailable', 'info'),
];

test('payment plan, payment, refund and 1098-T steps read plainly with amounts and dates', async ({ page }) => {
    await mock(page, { steps: accountSteps });
    await page.goto(home);
    const items = list(page).locator('ol > li');
    await expect(items).toHaveCount(10);
    await expect(items.nth(0)).toContainText(
        'Your Fall 2026 payment plan installment of $500.00 is overdue. Pay it as soon as you can.');
    await expect(items.nth(0)).toContainText('Was due Aug 1, 2026');
    await expect(items.nth(0).locator('time')).toHaveAttribute('datetime', '2026-08-01');
    await expect(items.nth(0).getByRole('link')).toHaveText('Go to Accounts');
    await expect(items.nth(0).getByRole('link')).toHaveAttribute('href', '/portal/student/accounts/');
    await expect(items.nth(1)).toContainText('Pay the Spring 2027 payment plan installment of $500.00.');
    await expect(items.nth(1)).toContainText('Due Sep 30, 2026');
    await expect(items.nth(2)).toContainText('Finish the payment of $123.45 you started.');
    await expect(items.nth(2)).toContainText('Action required');
    await expect(items.nth(3)).toContainText(
        'Your payment plan request for Summer 2026 was declined. Check your account for other ways to pay.');
    await expect(items.nth(4)).toContainText('Contact Student Accounts about your 2025 1098-T request.');
    await expect(items.nth(5)).toContainText('Your payment of $200.00 is being processed.');
    await expect(items.nth(5)).toContainText('For your information');
    await expect(items.nth(6)).toContainText('Student Accounts is reviewing your payment plan request for Spring 2027.');
    await expect(items.nth(7)).toContainText('Student Accounts is reviewing 2 of your tuition refunds.');
    await expect(items.nth(8)).toContainText('Student Accounts is reviewing your 2026 1098-T request.');
    await expect(items.nth(9)).toContainText('We couldn’t check your student accounts right now.');
    await expect(list(page)).not.toContainText('your time');
    await page.setViewportSize({ width: 320, height: 900 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    await accessible(page);
    if (shots) await list(page).screenshot({ path: `${shots}/account-next-steps.png` });
});

test.describe('an installment date on a device in another time zone', () => {
    test.use({ timezoneId: 'Asia/Tokyo' });
    test('is a calendar date and is not shifted or given a second time', async ({ page }) => {
        await mock(page, { steps: accountSteps.slice(0, 2) });
        await page.goto(home);
        const items = list(page).locator('ol > li');
        await expect(items).toHaveCount(2);
        await expect(items.nth(1)).toContainText('Due Sep 30, 2026');
        await expect(items.nth(0)).toContainText('Was due Aug 1, 2026');
        await expect(list(page)).not.toContainText('your time');
        await accessible(page);
    });
});
