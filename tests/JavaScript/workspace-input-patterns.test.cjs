'use strict';

const fs = require('node:fs');
const assert = require('node:assert/strict');
const { test } = require('node:test');

const fixtures = [
    ['resources/views/backend/workspace/imports.phtml', /pattern="([^"]+)"/, ['course-catalog', 'a.b_c-9'], ['a/b', 'bad value', 'x'.repeat(81)]],
    ['public/assets/js/workspace-programs.js', /"code"\)\.pattern = "([^"]+)"/, ['BIO-101', 'a.b_c-9'], ['-BIO', 'BIO/101', 'x'.repeat(81)]],
    ['public/assets/js/workspace.js', /code\.pattern = '(\[a-z0-9\][^']+)'/, ['student-guide-1'], ['-guide', 'Student-guide', 'student/guide']],
    ['public/assets/js/transcript-designer.js', /control\.pattern = '([^']+)'/, ['institution-accessible-1'], ['institution--invalid', 'institution-accessible/1']],
];

for (const [file, find, valid, invalid] of fixtures) {
    test(`${file} emits valid HTML pattern syntax without changing allowed names`, () => {
        const match = fs.readFileSync(file, 'utf8').match(find);
        assert.ok(match, 'pattern declaration must exist');
        const pattern = file.endsWith('.js') ? match[1].replaceAll('\\\\', '\\') : match[1];
        const htmlPattern = new RegExp(`^(?:${pattern})$`, 'v');
        for (const value of valid) assert.equal(htmlPattern.test(value), true, value);
        for (const value of invalid) assert.equal(htmlPattern.test(value), false, value);
    });
}
