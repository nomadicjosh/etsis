'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const fixture = require('./helpers/notification-person.cjs');
const job = { id: '01K00000000000000000000020', version: 4, state: 'uncertain' };

test('owner explicitly opts in separately from display preferences and the bell stays settings-free', async ({ page }) => {
    const f = await fixture(page);
    await f.open();
    const email = page.getByLabel('Email me about new private campus updates', { exact: true });
    await expect(email).not.toBeChecked();
    await page.getByLabel('Notification sound', { exact: true }).selectOption('piano');
    await email.check();
    await page.getByRole('button', { name: 'Save email preference', exact: true }).click();
    await expect(page.getByText('Email delivery settings updated.', { exact: true })).toBeFocused();
    expect(f.emailPosts).toHaveLength(1);
    expect(f.emailPosts[0].csrf).toBe('fictional-test-token');
    expect(f.emailPosts[0].data).toEqual({ action: 'save', version: 0, enabled: true });
    expect(f.posts).toHaveLength(0);
    await expect(page.getByLabel('Notification sound', { exact: true })).toHaveValue('piano');
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    await page.locator('#workspace-notifications-open').click();
    await expect(page.getByLabel('Email me about new private campus updates', { exact: true })).toHaveCount(0);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('unverified account gets a separate verification link and cannot silently opt in', async ({ page }) => {
    const f = await fixture(page, { portal: true, unverified: true });
    await f.open();
    await expect(page.getByLabel('Email me about new private campus updates', { exact: true })).toBeDisabled();
    const verify = page.getByRole('link', { name: 'Verify email in a new tab', exact: true });
    await expect(verify).toHaveAttribute('href', 'https://campus.example.invalid/portal/verify-email/');
    await expect(verify).toHaveAttribute('rel', 'noopener');
    expect(f.emailPosts).toHaveLength(0);
    expect(f.errors).toEqual([]);
});

test('staff may disable someone else email but cannot see delivery work or enable it', async ({ page }) => {
    const f = await fixture(page, { other: true, emailEnabled: true, emailJobs: [job] });
    await f.open();
    await expect(page.getByRole('button', { name: 'Disable notification emails', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Retry this email', exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Email me about new private campus updates', { exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Disable notification emails', exact: true }).click();
    await expect(page.getByText('Notification emails are off.', { exact: true })).toBeVisible();
    expect(f.emailPosts[0].data).toEqual({ action: 'save', version: 1, enabled: false });
    expect(f.errors).toEqual([]);
});

test('uncertain retry requires explicit duplicate acknowledgment and returns focus to its outcome', async ({ page }) => {
    const f = await fixture(page, { portal: true, emailEnabled: true, emailJobs: [job] });
    await f.open();
    const retry = page.getByRole('button', { name: 'Retry this email', exact: true });
    await expect(retry).toBeDisabled();
    const ack = page.getByLabel('I understand that retrying may send a duplicate email.', { exact: true });
    await ack.focus(); await page.keyboard.press('Space');
    await retry.click();
    await expect(page.getByText('Email delivery settings updated.', { exact: true })).toBeFocused();
    expect(f.emailPosts[0].data).toEqual({ action: 'retry', job: job.id, version: 4, acknowledge_duplicate: true });
    await expect(page.getByText('Waiting to send', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Cancel this email', exact: true }).click();
    await expect(page.getByText('No pending notification emails.', { exact: true })).toBeVisible();
    expect(f.emailPosts[1].data.version).toBe(5);
    expect(f.errors).toEqual([]);
});

test('stale email save preserves independent display drafts and requires refresh', async ({ page }) => {
    const f = await fixture(page, { emailStale: true });
    await f.open();
    await page.getByLabel('Notification sound', { exact: true }).selectOption('bird');
    await page.getByLabel('Email me about new private campus updates', { exact: true }).check();
    await page.getByRole('button', { name: 'Save email preference', exact: true }).click();
    await expect(page.getByText('Email settings or delivery changed. Refresh before trying again.', { exact: true })).toBeFocused();
    await page.getByRole('button', { name: 'Refresh email settings', exact: true }).click();
    await expect(page.getByLabel('Email me about new private campus updates', { exact: true })).not.toBeChecked();
    await expect(page.getByLabel('Notification sound', { exact: true })).toHaveValue('bird');
    expect(f.posts).toHaveLength(0); expect(f.errors).toEqual([]);
});

test('email review reflows at 320 pixels with enlarged text and accessible keyboard controls', async ({ page }) => {
    const f = await fixture(page, { portal: true, emailEnabled: true, emailJobs: [job] });
    await f.open();
    await expect(page.getByText('Delivery outcome uncertain', { exact: true })).toBeVisible();
    await page.setViewportSize({ width: 320, height: 812 });
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => v.id)).toEqual([]);
    await page.getByRole('button', { name: 'Cancel this email', exact: true }).scrollIntoViewIfNeeded();
    await page.screenshot({ path: '/tmp/etsis-notification-email/phone.png' });
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('access loss clears both editors and a late email save cannot restore private controls', async ({ page }) => {
    const f = await fixture(page, { portal: true });
    await f.open();
    await expect(page.getByLabel('Email me about new private campus updates', { exact: true })).toBeVisible();
    let arrive, release;
    const arrived = new Promise(resolve => { arrive = resolve; });
    const gate = new Promise(resolve => { release = resolve; });
    await page.route('**/portal/api/notification-preferences/email/', async route => {
        if (route.request().method() !== 'POST') return route.fallback();
        arrive(); await gate;
        await route.fulfill({ json: { version: 1, own: true, enabled: true, current: true, verified: true,
            available: true, verification_url: null, jobs: [], next: null } });
    });
    await page.getByLabel('Email me about new private campus updates', { exact: true }).check();
    await page.getByRole('button', { name: 'Save email preference', exact: true }).click();
    await arrived;
    await page.route('**/portal/api/notification-preferences/', route => route.fulfill({ status: 403, json: { error: 'Denied.' } }));
    await page.getByRole('button', { name: 'Save notification preferences', exact: true }).click();
    await expect(page.getByLabel('Play notification sounds', { exact: true })).toHaveCount(0);
    const response = page.waitForResponse(reply => reply.url().endsWith('/notification-preferences/email/') && reply.request().method() === 'POST');
    release();
    await response;
    await page.evaluate(() => new Promise(requestAnimationFrame));
    await expect(page.getByText('Notification preferences are unavailable. Close and reopen this editor to try again.', { exact: true })).toBeVisible();
    await expect(page.getByLabel('Email me about new private campus updates', { exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});
