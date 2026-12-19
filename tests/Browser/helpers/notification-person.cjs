'use strict';
const { expect } = require('@playwright/test');
const installAudio = require('./notification-audio.cjs');
const person = '01K00000000000000000000010', user = '01K00000000000000000000011';
module.exports = async function notificationPerson(page, options = {}) {
    const errors = [], posts = [], emailPosts = [], smsPosts = [];
    let sms = { version: 0, own: !options.other || options.portal, available: Boolean(options.smsEnabled),
        enabled: false, state: 'off', blocked: false, phone_mask: null, sender_label: 'Eastbound', consent_days: 90,
        ...(options.sms || {}) };
    let preferences = { sound: false, sound_id: 'tone', keep_visible: false }, revision = 0;
    let email = { version: options.emailEnabled ? 1 : 0, own: !options.other || options.portal,
        enabled: Boolean(options.emailEnabled), current: Boolean(options.emailEnabled), verified: !options.unverified,
        available: !options.mailDisabled, verification_url: 'https://campus.example.invalid/portal/verify-email/', jobs: options.emailJobs || [], next: null };
    await installAudio(page, options);
    page.on('pageerror', error => errors.push(error.message));
    await page.route(/\/(?:sis\/|portal\/api\/).*/, async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const raw = req.postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        let result = { items: [], cards: [], intake: [], pipeline: [], queue: [] };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (/^\/portal\/api\/students\/[^/]+\/degree-programs\/$/.test(path)) {
            // A student's program pursuits, echoing the student and cursor as the real list does.
            result = { student_id: path.split('/')[4], after: data?.after ?? null, items: [], next_after: null };
        }
        else if (path.startsWith('/sis/ui/data/')) result = { items: [{ id: person, owner_user_id: user,
            given_name: 'Fictional', family_name: 'Person', institutional_id: 'S-FICTIONAL' }], next_after: null };
        else if (path === `/sis/ui/people/${person}/`) result = { person: { id: { value: person }, ownerUserId: { value: user },
            givenName: 'Fictional', familyName: 'Person', institutionalId: { value: 'S-FICTIONAL' } },
        students: [], employees: [], accounts: [], applications: [] };
        else if (['/portal/api/me/', '/portal/api/profile-context/', '/portal/api/transcript-context/'].includes(path)) result = { person: { id: person, given_name: 'Fictional', family_name: 'Person', institutional_id: 'S-FICTIONAL' },
            contact: { preferred_name: '', phone: '', address: '', version: 0 }, students: [], programs: [], applications: [], holds: [], accounts: [], transcript: [], registrations: [], transcript_requests: [], request_id: '01K00000000000000000000012' };
        else if (path.endsWith('/notification-preferences/sms/')) {
            if (data) {
                smsPosts.push({ path, data, csrf: req.headers()['x-csrf-token'] });
                if (options.smsStale) return route.fulfill({ status: 409, json: { error: 'Consent changed.' } });
                if (data.action === 'start') sms = { ...sms, version: sms.version + 2, state: 'pending', enabled: false, phone_mask: '•••• 0006' };
                if (data.action === 'confirm') sms = { ...sms, version: sms.version + 2, state: 'verified', enabled: true };
                if (data.action === 'stop') sms = { ...sms, version: sms.version + 1, state: 'off', enabled: false, phone_mask: null };
            }
            result = sms;
        }
        else if (path.endsWith('/notification-preferences/email/')) {
            if (data) {
                emailPosts.push({ path, data, csrf: req.headers()['x-csrf-token'] });
                if (options.emailStale) return route.fulfill({ status: 409, json: { error: 'Delivery changed.' } });
                if (data.action === 'save') email = { ...email, version: email.version + 1, enabled: data.enabled, current: data.enabled, jobs: [] };
                else if (data.action === 'retry') email.jobs = email.jobs.map(job => job.id === data.job ? { ...job, version: job.version + 1, state: 'queued' } : job);
                else if (data.action === 'cancel') email.jobs = email.jobs.filter(job => job.id !== data.job);
            }
            result = { ...email, jobs: email.own ? email.jobs : [], verification_url: email.own ? email.verification_url : null };
        }
        else if (path.endsWith('/notification-preferences/')) {
            if (data) {
                posts.push({ path, data, csrf: req.headers()['x-csrf-token'] });
                if (options.stale) return route.fulfill({ status: 409, json: { error: 'Preferences changed.' } });
                preferences = data.preferences; revision++;
            }
            result = { preferences: path.startsWith('/portal/') && options.other ? { sound: false, sound_id: 'tone', keep_visible: false } : preferences,
                revision, person_id: person, own: !options.other || path.startsWith('/portal/') };
        }
        await route.fulfill({ json: result });
    });
    async function open() {
        if (options.portal) {
            await page.goto('/portal/student/profile/');
            await page.getByRole('button', { name: 'Manage notification preferences', exact: true }).click();
        } else {
            if (await page.locator('.workspace-notification-dialog[open]').count()) await page.keyboard.press('Escape');
            await page.locator('.workspace-nav-link[data-workspace="people"]').click();
            await page.getByLabel('Search this workspace').fill('Fictional');
            await page.getByLabel('Search this workspace').press('Enter');
            await page.getByRole('button', { name: 'Fictional Person', exact: true }).click();
            await page.getByRole('button', { name: 'More person actions', exact: true }).click();
            await page.getByRole('button', { name: 'Notification preferences', exact: true }).click();
        }
        await expect(page.getByLabel('Play notification sounds', { exact: true })).toBeVisible();
    }
    async function save() {
        await page.getByRole('button', { name: 'Save notification preferences', exact: true }).click();
        if (!options.stale) await expect(page.getByText('Notification preferences saved.', { exact: true })).toBeVisible();
    }
    if (!options.portal) await page.goto('/admin/');
    return { errors, posts, emailPosts, smsPosts, open, save, values: () => preferences, sms: () => sms };
};
