const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const path = require('node:path');
const recovery = require('./admission-recovery-setup.cjs');
const labels = require('./support/admission-labels.cjs');

async function fixture(page, kind, staff, mode) {
    await page.setContent('<!doctype html><html lang="en"><head><title>Fictional admissions recovery</title></head><body><main><h1>Fictional application</h1></main><dialog aria-label="Private admissions task"><div id="task"></div></dialog></body></html>');
    await page.addStyleTag({ path: path.resolve('public/assets/vendor/bootstrap.min.css') });
    await page.addStyleTag({ path: path.resolve(staff ? 'public/assets/css/workspace.css' : 'public/themes/campus-harbor/public/css/theme.css') });
    await page.evaluate(() => document.querySelector('dialog').showModal());
    await recovery(page);
    await labels(page, kind === 'offers' ? 'admission-offer-labels' : 'admission-withdrawal-labels');
    await page.addScriptTag({ path: path.resolve(`public/assets/js/admission-${kind}.js`) });
    await page.evaluate(({ kind, staff, mode }) => {
        const node = (tag, attributes = {}, ...children) => {
            const element = document.createElement(tag);
            for (const [name, value] of Object.entries(attributes)) {
                if (value === null || value === undefined) continue;
                if (typeof value === 'boolean') element[name] = value; else element.setAttribute(name, value);
            }
            element.append(...children.flat()); return element;
        };
        const state = window.admissionRecovery = { commits: [], reviews: 0, reads: 0, applied: false, readFailed: false, notices: [] };
        const offer = { id: '3'.repeat(26), title: 'Fictional private letter', message: 'Fictional private wording.',
            status: 'pending', require_acceptance: true, respond_by: null };
        const item = { id: '1'.repeat(26), reason: 'Fictional private withdrawal instruction.', requested_at: '2026-11-17T12:00:00Z', status: 'pending', response: null };
        const request = async (url, method, body) => {
            if (url.endsWith('/review/')) {
                state.reviews++;
                if (kind === 'offers') return state.reviewed = {
                    application_id: 'fictional-application', channel: staff ? 'staff' : 'owner',
                    operation_id: '2'.repeat(26), action: body.action, review_token: 'fictional-proof-' + state.reviews,
                    offer: staff ? { ...offer, id: '2'.repeat(26), title: body.title, message: body.message }
                        : { ...offer, status: 'accepted' },
                };
                return { application_id: 'fictional-application', channel: staff ? 'staff' : 'owner',
                    request_id: item.id, operation_id: staff ? '2'.repeat(26) : item.id,
                    action: body.action, reason: body.reason, request: staff ? item : null, offer,
                    review_token: `fictional-proof-${state.reviews}` };
            }
            if (url.endsWith('/commit/')) {
                state.commits.push(structuredClone(body));
                if (mode === 'conflict' && state.commits.length === 1) throw Object.assign(new Error('Fictional stale review.'), { status: 409 });
                if (mode === 'deny_commit') throw Object.assign(new Error('Fictional denied confirmation.'), { status: 403 });
                state.applied = true;
                if (mode === 'uncertain' && state.commits.length === 1) throw new Error('Fictional private upstream detail.');
                if (mode === 'late') await new Promise(resolve => { window.releaseAdmission = resolve; });
                if (kind === 'offers') return state.reviewed;
                return { request_id: item.id, status: staff ? 'approved' : 'pending', application_status: staff ? 'withdrawn' : 'submitted' };
            }
            state.reads++;
            if (state.applied && mode === 'refresh' && !state.readFailed) {
                state.readFailed = true; throw Object.assign(new Error('Fictional private refresh detail.'), { status: 503 });
            }
            if (state.applied && mode === 'deny_read') throw Object.assign(new Error('Fictional denied current read.'), { status: 403 });
            if (kind === 'offers') return { application_id: 'fictional-application', channel: staff ? 'staff' : 'owner',
                offer: staff && !state.applied ? null : { ...offer, status: !staff && state.applied ? 'accepted' : 'pending' },
                application_status: 'accepted', entry_review_required: false, withdrawal_pending: false, response_open: !staff && !state.applied };
            return { application_id: 'fictional-application', channel: staff ? 'staff' : 'owner', after: null, items: staff || state.applied ? [{ ...item, status: staff && state.applied ? 'approved' : 'pending' }] : [], next: null,
                policy: { mode: 'request' }, application_status: staff && state.applied ? 'withdrawn' : 'submitted',
                has_pending: staff ? !state.applied : state.applied, pending_id: staff !== state.applied ? item.id : null };
        };
        const ui = { node, request, notify: message => state.notices.push(message), task: run => Promise.resolve().then(run).catch(() => {}) };
        (kind === 'offers' ? window.createAdmissionOffers(ui) : window.createAdmissionWithdrawals(ui))
            .mount(document.getElementById('task'), 'fictional-application', { staff, canIssue: staff, canResolve: staff });
    }, { kind, staff, mode });
    const toggle = page.getByRole('button', { name: kind === 'offers' ? 'Admission offer' : 'Withdrawal', exact: true });
    await toggle.click();
    await page.getByRole('button', { name: kind === 'offers' ? (staff ? 'Issue offer' : 'Accept offer') : (staff ? 'Approve withdrawal' : 'Request withdrawal'), exact: true }).click();
    const draft = kind === 'offers' ? (staff ? page.getByLabel('Reason', { exact: true }) : null)
        : page.getByLabel(staff ? 'Response to applicant' : 'Reason for withdrawal', { exact: true });
    if (kind === 'offers' && staff) await page.getByLabel('Offer letter', { exact: true }).fill('Fictional private letter draft.');
    if (draft) await draft.fill('Fictional original reason.');
    await page.getByRole('button', { name: 'Review', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm', exact: true })).toBeEnabled();
    return { toggle, draft };
}

for (const kind of ['offers', 'withdrawals']) for (const staff of [false, true]) {
    test(`${kind} ${staff ? 'staff' : 'owner'} retains the original uncertain confirmation`, async ({ page }) => {
        const f = await fixture(page, kind, staff, 'uncertain');
        await page.getByRole('button', { name: 'Confirm', exact: true }).click();
        const retry = page.getByRole('button', { name: 'Retry original request', exact: true });
        await expect(retry).toBeEnabled(); await expect(page.getByRole('button', { name: 'Revise', exact: true })).toBeDisabled();
        await expect(f.toggle).toBeDisabled(); if (f.draft) await expect(f.draft).toBeDisabled();
        await expect(page.getByRole('dialog')).not.toContainText('Fictional private upstream detail.');
        await page.setViewportSize({ width: 320, height: 1000 });
        if (staff) await page.addStyleTag({ content: 'html { font-size: 200%; }' });
        expect((await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
        if (kind === 'offers' && staff) {
            await retry.scrollIntoViewIfNeeded(); await page.screenshot({ path: '/tmp/etsis-admission-confirmation-retry-phone.png' });
        }
        const overflow = await page.evaluate(() => [...document.querySelectorAll('*')].filter(element => {
            const bounds = element.getBoundingClientRect(); return bounds.width > 0 && bounds.right > innerWidth + 1;
        }).map(element => ({ tag: element.tagName, type: element.getAttribute('type'), class: element.className })));
        expect(overflow).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        await retry.focus(); await retry.press('Space'); await expect(retry).toHaveCount(0); await expect(f.toggle).toBeEnabled();
        const writes = await page.evaluate(() => admissionRecovery.commits);
        expect(writes).toEqual([{ review_token: 'fictional-proof-1' }, { review_token: 'fictional-proof-1' }]);
    });
}

for (const kind of ['offers', 'withdrawals']) {
    test(`${kind} accepted confirmation keeps its original retry after a failed current read`, async ({ page }) => {
        const f = await fixture(page, kind, true, 'refresh');
        await page.getByRole('button', { name: 'Confirm', exact: true }).click();
        const retry = page.getByRole('button', { name: 'Retry original request', exact: true });
        await expect(retry).toBeEnabled(); await expect(page.getByRole('button', { name: 'Revise', exact: true })).toBeDisabled();
        await expect(f.draft).toHaveValue('Fictional original reason.');
        await retry.click(); await expect(retry).toHaveCount(0);
        const state = await page.evaluate(() => admissionRecovery);
        expect(state.commits).toHaveLength(2); expect(state.commits[1]).toEqual(state.commits[0]); expect(state.reviews).toBe(1);
    });
    test(`${kind} definite refusal retains the draft but requires a fresh review`, async ({ page }) => {
        const f = await fixture(page, kind, true, 'conflict');
        await page.getByRole('button', { name: 'Confirm', exact: true }).click();
        await expect(page.getByRole('button', { name: 'Confirm', exact: true })).toBeDisabled();
        await page.getByRole('button', { name: 'Revise', exact: true }).click();
        await expect(f.draft).toHaveValue('Fictional original reason.');
        await page.getByRole('button', { name: 'Review', exact: true }).click();
        await page.getByRole('button', { name: 'Confirm', exact: true }).click();
        await expect(f.toggle).toBeEnabled();
        expect(await page.evaluate(() => admissionRecovery.commits)).toEqual([{ review_token: 'fictional-proof-1' }, { review_token: 'fictional-proof-2' }]);
    });
    for (const mode of ['deny_commit', 'deny_read']) test(`${kind} ${mode} clears private summaries and drafts`, async ({ page }) => {
        await fixture(page, kind, true, mode);
        await page.getByRole('button', { name: 'Confirm', exact: true }).click();
        await expect(page.getByRole('alert')).toContainText('Private workflow details have been cleared');
        await expect(page.getByRole('textbox')).toHaveCount(0);
        await expect(page.getByRole('dialog')).not.toContainText('Fictional private');
        await expect(page.getByRole('button', { name: 'Confirm', exact: true })).toHaveCount(0);
    });
    test(`${kind} late confirmation does not read or restore a closed private task`, async ({ page }) => {
        await fixture(page, kind, true, 'late');
        await page.getByRole('button', { name: 'Confirm', exact: true }).click();
        await expect.poll(() => page.evaluate(() => typeof window.releaseAdmission)).toBe('function');
        await page.evaluate(() => { document.querySelector('dialog').close(); window.releaseAdmission(); });
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        expect(await page.evaluate(() => admissionRecovery.reads)).toBe(1);
        expect(await page.evaluate(() => admissionRecovery.notices)).toEqual([]);
    });
}
