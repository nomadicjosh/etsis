const fs = require('node:fs');
const vm = require('node:vm');

module.exports = window => {
    const labels = { retry: 'Retry original request', uncertain: 'The result is uncertain.', denied: 'Private details cleared.',
        confirmation_saving: 'Saving the original confirmation…', review_changed: 'Revise and review again.' };
    window.privateWorkflowActive = element => {
        for (let current = element; current; current = current.parent) if (!current.isConnected) return false;
        return true;
    };
    const context = vm.createContext({ window, document: { getElementById: () => ({ textContent: JSON.stringify(labels) }) } });
    for (const file of ['academic-decision-controls.js', 'admission-decision-controls.js']) {
        vm.runInContext(fs.readFileSync(`public/assets/js/${file}`, 'utf8'), context, { timeout: 500 });
    }
};
