const {test, expect} = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;

test.beforeEach(async ({page}) => {
    await page.route('**/*', route => new URL(route.request().url()).origin === 'http://127.0.0.1:8127'
        ? route.continue() : route.abort());
});

async function accessible(page) {
    const result = await new AxeBuilder({page})
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa'])
        .analyze();
    expect(result.violations.map(value => ({id: value.id, targets: value.nodes.map(node => node.target)}))).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
}

test('version 10 page has the requested destinations and local assets', async ({page}) => {
    const errors = [];
    const failures = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => {
        if (response.status() >= 400) failures.push(response.url());
    });
    await page.goto('/coming-soon/');
    await expect(page).toHaveTitle('eduTrac SIS 10 · A new beginning');
    await expect(page.locator('h1')).toHaveText('A new beginning.');
    await expect(page.locator('.eyebrow')).toHaveText('Version 10 · Coming soon');
    const navigation = page.getByRole('navigation', {name: 'Explore eduTrac SIS'});
    await expect(navigation.getByRole('link')).toHaveCount(3);
    for (const [name, href] of [
        ['Documentation', 'https://support.edutracsis.com/'],
        ['GitHub', 'https://github.com/nomadicjosh/etsis'],
        ['Forums', 'https://github.com/nomadicjosh/etsis/discussions'],
    ]) {
        const link = navigation.getByRole('link', {name, exact: true});
        await expect(link).toHaveAttribute('href', href);
        await expect(link.locator('svg')).toHaveAttribute('aria-hidden', 'true');
        expect((await link.boundingBox()).height).toBeGreaterThanOrEqual(44);
    }
    await expect(page.locator('script, form, input')).toHaveCount(0);
    await accessible(page);
    await page.screenshot({path: '/tmp/etsis-coming-soon-review/desktop.png'});
    expect(errors).toEqual([]);
    expect(failures).toEqual([]);
});

test('phone and enlarged-text layouts reflow with readable linked icons', async ({page}) => {
    await page.setViewportSize({width: 320, height: 900});
    await page.goto('/coming-soon/');
    await accessible(page);
    for (const label of await page.locator('.project-links a span').all()) {
        expect(await label.evaluate(element => element.getBoundingClientRect().height <= parseFloat(getComputedStyle(element).lineHeight) + 1)).toBe(true);
    }
    await page.screenshot({path: '/tmp/etsis-coming-soon-review/phone.png', fullPage: true});
    await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%'));
    await accessible(page);
    for (const link of await page.getByRole('navigation', {name: 'Explore eduTrac SIS'}).getByRole('link').all()) {
        await expect(link).toBeVisible();
    }
});

test('keyboard users can skip to the page and reach all three resources', async ({page}) => {
    await page.goto('/coming-soon/');
    await page.keyboard.press('Tab');
    await expect(page.getByRole('link', {name: 'Skip to content'})).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(page.locator('#main')).toBeFocused();
    for (const name of ['Documentation', 'GitHub', 'Forums']) {
        await page.keyboard.press('Tab');
        const link = page.getByRole('link', {name, exact: true});
        await expect(link).toBeFocused();
        expect(await link.evaluate(element => getComputedStyle(element).outlineStyle)).not.toBe('none');
    }
});

test('content and navigation work with JavaScript disabled and dark device preference', async ({browser}) => {
    const context = await browser.newContext({javaScriptEnabled: false, colorScheme: 'dark', viewport: {width: 375, height: 900}});
    const page = await context.newPage();
    await page.route('**/*', route => new URL(route.request().url()).origin === 'http://127.0.0.1:8127'
        ? route.continue() : route.abort());
    await page.goto('http://127.0.0.1:8127/coming-soon/');
    await expect(page.locator('h1')).toHaveText('A new beginning.');
    await expect(page.getByRole('navigation', {name: 'Explore eduTrac SIS'}).getByRole('link')).toHaveCount(3);
    expect(await page.locator('html').evaluate(element => getComputedStyle(element).colorScheme)).toBe('light');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await context.close();
});

test('tablet layout and reduced-motion preference remain usable', async ({page}) => {
    await page.setViewportSize({width: 800, height: 1000});
    await page.emulateMedia({reducedMotion: 'reduce'});
    await page.goto('/coming-soon/');
    await accessible(page);
    expect(await page.getByRole('link', {name: 'Documentation', exact: true}).evaluate(element => getComputedStyle(element).transitionDuration)).toBe('0s');
});
