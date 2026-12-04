const path = require('node:path');

module.exports = async page => {
    await page.evaluate(() => {
        const script = document.createElement('script'); script.id = 'workflow-recovery-labels'; script.type = 'application/json';
        script.textContent = JSON.stringify({ retry: 'Retry original request',
            uncertain: 'The result is uncertain. Your original request is locked. Retry it before changing this workflow.',
            denied: 'Private workflow details have been cleared because access is unavailable.',
            confirmation_saving: 'Saving the original confirmation…',
            review_changed: 'This review is no longer current. Revise and review the details before confirming again.',
            saved_refresh: 'The confirmation was saved. Reopen the application to refresh its status.' });
        document.body.append(script);
    });
    for (const file of ['private-workflow-actions.js', 'academic-decision-controls.js', 'admission-decision-controls.js']) {
        await page.addScriptTag({ path: path.resolve('public/assets/js', file) });
    }
};
