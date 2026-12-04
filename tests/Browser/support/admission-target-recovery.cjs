const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;

module.exports = ({ name, fixture, prepare, confirm, reason, reviewLabel, command }) => {
    const writes = f => f.posted.filter(item => item.path.endsWith(command));
    const currentReads = f => f.reads.filter(path => /^\/sis\/applications\/[^/]+\/review\/$/.test(path));
    test.describe(`${name} confirmation recovery`, () => {
        for (const failure of ['command', 'current read']) {
            test(`${failure} outage keeps the original confirmation and blocks leaving until retry`, async ({ page }) => {
                const f = await fixture(page, failure === 'command' ? { commitFailure: 503 } : { readFailure: 503 });
                await prepare(page);
                if (failure === 'current read') {
                    await page.setViewportSize({ width: 320, height: 1000 });
                    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
                }
                await page.getByRole('button', { name: confirm, exact: true }).press('Enter');
                const retry = page.getByRole('button', { name: 'Retry original request', exact: true });
                await expect(retry).toBeEnabled();
                await expect(page.locator('#drawer-body')).not.toContainText('Review ready. Confirm to save.');
                await expect(page.getByRole('button', { name: 'Revise', exact: true })).toBeDisabled();
                await page.getByRole('button', { name: 'Back to application', exact: true }).click();
                await expect(retry).toBeVisible();
                await page.keyboard.press('Escape');
                await expect(retry).toBeVisible();
                await page.locator('#record-drawer .btn-close').click();
                await expect(retry).toBeVisible();
                if (failure === 'current read') {
                    await retry.focus(); await retry.scrollIntoViewIfNeeded();
                    expect((await new AxeBuilder({ page }).include('#record-drawer')
                        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
                    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
                    await page.locator('#record-drawer').screenshot({ path: `/tmp/etsis-${command.includes('program') ? 'program' : 'intake'}-recovery-phone.png` });
                }
                await retry.press('Enter');
                await expect(page.getByRole('heading', { name: /Fictional Applicant/ })).toBeVisible();
                expect(writes(f)).toHaveLength(2);
                expect(writes(f)[1].data).toEqual(writes(f)[0].data);
                expect(f.posted.filter(item => item.path.endsWith(reviewLabel.path))).toHaveLength(1);
                expect(f.errors).toEqual([]);
                expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
            });
        }
        test('a known conflict requires a fresh review and retains the selected correction and reason', async ({ page }) => {
            const f = await fixture(page, { commitFailure: 409 });
            await prepare(page);
            const original = page.getByRole('button', { name: confirm, exact: true });
            await original.click();
            await expect(original).toBeDisabled();
            await expect(page.locator('#drawer-body')).toContainText('This review is no longer current');
            await page.getByRole('button', { name: 'Revise', exact: true }).click();
            await expect(page.getByLabel(reason, { exact: true })).toHaveValue(/Fictional/);
            await page.getByRole('button', { name: reviewLabel.text, exact: true }).click();
            await page.getByRole('button', { name: confirm, exact: true }).click();
            await expect(page.getByRole('heading', { name: /Fictional Applicant/ })).toBeVisible();
            expect(writes(f)).toHaveLength(2);
            expect(writes(f)[1].data.review_token).not.toBe(writes(f)[0].data.review_token);
            const reviews = f.posted.filter(item => item.path.endsWith(reviewLabel.path));
            expect(reviews).toHaveLength(2); expect(reviews[1].data).toEqual(reviews[0].data);
            expect(f.errors).toEqual([]);
        });
        for (const failure of ['confirmation', 'current read']) {
            test(`${failure} denial removes private choices, reasons and confirmation controls`, async ({ page }) => {
                const f = await fixture(page, failure === 'confirmation' ? { commitFailure: 403 } : { readFailure: 404 });
                await prepare(page);
                await page.getByRole('button', { name: confirm, exact: true }).click();
                await expect(page.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
                await expect(page.getByLabel(reason, { exact: true })).toHaveCount(0);
                await expect(page.getByRole('button', { name: confirm, exact: true })).toHaveCount(0);
                await expect(page.getByRole('button', { name: 'Retry original request', exact: true })).toHaveCount(0);
                expect(await page.locator('#drawer-body').innerText()).not.toContain('Fictional private reason.');
                expect(writes(f)).toHaveLength(1); expect(f.errors).toEqual([]);
            });
        }
        test('a late confirmation cannot reopen an inactive drawer or fetch its application', async ({ page }) => {
            const f = await fixture(page, { delayed: true });
            await prepare(page);
            await page.getByRole('button', { name: confirm, exact: true }).click();
            await expect.poll(() => writes(f).length).toBe(1);
            const before = currentReads(f).length;
            await page.locator('#record-drawer').evaluate(drawer => drawer.classList.remove('show', 'showing'));
            const response = page.waitForResponse(value => value.url().endsWith(command));
            f.release(); await (await response).finished();
            await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
            await expect(page.locator('#record-drawer')).not.toHaveClass(/\bshow\b/);
            expect(currentReads(f)).toHaveLength(before); expect(f.errors).toEqual([]);
        });
    });
};
