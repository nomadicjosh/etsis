'use strict';
const { expect } = require('@playwright/test');
const id = n => `01K${String(n).padStart(23, '0')}`;
const section = id(1), student = id(2), person = id(3), entry = id(4);
async function fixture(page, options = {}) {
    const calls = [], errors = [];
    let reviews = 0, confirmations = 0, historyReads = 0;
    page.on('pageerror', error => errors.push(error.stack || error.message));
    await page.route('**/sis/**', async route => {
        const url = new URL(route.request().url()), path = url.pathname, raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        calls.push({ path, search: url.search, data, csrf: route.request().headers()['x-csrf-token'] });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.startsWith('/sis/ui/data/')) result.items = path.includes('/sections/') ? [{
            id: section, code: 'HIST.101.A', course_id: id(8), term_id: id(9), term_code: '26/FA',
            course_title: 'Fictional History', capacity: 2, active: 1,
        }] : [];
        else if (path.endsWith('/waitlist/')) result = {
            section_id: section, section_code: 'HIST.101.A', policy: { enabled: true, maximum_active: 50, ordering: 'accepted_fifo', allocation: 'oldest_may_register' },
            after: Number(url.searchParams.get('after')), active_before_page: url.search ? 20 : 0,
            waiting_count: 21, seats_remaining: 1, next_after: url.search ? null : 20,
            items: [{ entry_id: url.search ? entry : id(5), student_id: url.search ? student : id(6),
                current_name: url.search ? 'Alex <script>Example</script>' : 'Jordan Example',
                current_institutional_id: 'S-FICTIONAL', accepted_position: url.search ? 22 : 20,
                rank: url.search ? 21 : 1 }],
        };
        else if (path.endsWith('/bypass/history/')) {
            ++historyReads;
            if (options.delayHistory) await options.delayHistory();
            if (options.denyHistory && historyReads > 1) return route.fulfill({ status: 403, json: { error: 'Access denied.' } });
            result = { section_id: section, before: Number(url.searchParams.get('before')) || null,
                section_code: 'HIST.101.A', through: Number(url.searchParams.get('through') || 25),
                next_before: url.searchParams.has('before') ? null : 22,
                items: [{ operation_id: id(20), entry_id: entry, student_id: student, current_name: 'Alex <script>Example</script>', current_institutional_id: 'S-FICTIONAL',
                    effective_at: '2026-11-23T12:00:00+00:00', earlier_requests: 20, reason: 'Recorded <b>institutional</b> reason',
                    actor_id: id(50), enrollment_id: id(99), accepted_position: url.searchParams.has('before') ? 21 : 22 }],
            };
        } else if (path.endsWith('/bypass/review/')) {
            ++reviews;
            if (options.delayReview) await options.delayReview(reviews);
            result = { operation_id: id(20 + reviews), student_id: student, person_id: person, entry_id: entry,
                version: 25, assessment_revision: 'a'.repeat(64), reason: data.reason,
                review_token: `fictional-bypass-proof-${reviews}`, earlier_requests: 20, can_confirm: !options.blocked,
                section: { id: section, code: 'HIST.101.A', course_code: 'HIST.101', course_title: 'Fictional History',
                    credits_milli: 3000, seats_remaining: options.blocked ? 0 : 1 },
                student: { id: student, given_name: 'Alex', family_name: '<script>Example</script>', institutional_id: 'S-FICTIONAL',
                    readiness: [{ code: 'activity', message: 'Student is active.' },
                        { code: 'waitlist', message: 'A separately authorized bypass is required.' }],
                    issues: [], charges: { currency: 'USD', total_minor: 15000, problems: [], items: [
                        { name: 'Section fee', minor: 10000, currency: 'USD', status: 'new' },
                        { name: 'Fictional term fee', minor: 5000, currency: 'USD', status: 'new' },
                        { name: 'Earlier assessment', minor: 3000, currency: 'USD', status: 'not_due' },
                    ] } },
            };
        } else if (path.endsWith('/bypass/confirm/')) {
            ++confirmations;
            if (options.confirmStatus && confirmations === 1) return route.fulfill({
                status: options.confirmStatus, json: { error: options.confirmStatus === 403
                    ? 'Access denied.' : 'Fictional confirmation needs review.' },
            });
            result = { enrollment_id: id(99), entry_id: entry, operation_id: data.operation_id, accepted_position: 26 };
        }
        if (path.endsWith('/bypass/review/') && options.reviewResult) result = options.reviewResult(result);
        if (path.endsWith('/bypass/confirm/') && options.confirmResult) result = options.confirmResult(result);
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto(options.noDuty ? '/admin/waitlist-office-fixture/' : '/admin/');
    await page.locator('.workspace-nav-link[data-workspace="courses"]').click();
    await page.getByRole('link', { name: 'Sections', exact: true }).click();
    await page.getByRole('button', { name: 'HIST.101.A', exact: true }).click();
    await page.getByRole('button', { name: 'Section waitlist', exact: true }).click();
    await page.getByRole('button', { name: 'Next waitlist page', exact: true }).click();
    if (!options.noDuty) await page.getByRole('button', { name: 'Review priority bypass', exact: true }).click();
    return { calls, errors, section, student, person, entry };
}
async function review(page, reason = 'Fictional <b>institutional</b> reason') {
    await page.getByLabel('Institutional reason for this bypass', { exact: true }).fill(reason);
    await page.getByRole('button', { name: 'Review bypass and registration', exact: true }).click();
}
module.exports = { fixture, review, id, section, student, person, entry };
