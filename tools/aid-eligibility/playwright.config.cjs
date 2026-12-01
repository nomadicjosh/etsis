const path = require('node:path');
const base = require('../../playwright.config.cjs');
module.exports = {
    ...base,
    testDir: path.resolve(__dirname, '../../tests/Browser'),
    testMatch: 'aid-eligibility.spec.cjs',
    outputDir: '/tmp/etsis-eligibility-browser/results',
    timeout: 20000,
    webServer: { ...base.webServer, cwd: path.resolve(__dirname, '../..'), stderr: 'ignore' },
};
