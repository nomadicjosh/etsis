'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const { node } = require('./support/elements.cjs');
const window = {};
vm.runInNewContext(fs.readFileSync('public/assets/js/student-updates.js', 'utf8'), { window });
const { valid, facts } = window.academicRecordPresentation;
const credit = {
    credit_id: '0'.repeat(25) + '1', course_code: 'MATH.101', course_title: 'Fictional mathematics',
    term_code: '26/FA', term_label_retained: true, grade: 'A', status: 'A', completed_milli: 3000,
};
const summary = {
    mode: 'category', assignment_count: 500, score_display: '≈ 110.333333%', grading_display: '100%',
    cap_at_hundred: true, rounding: 'none', decimal_places: null,
};
const record = { ...credit, coursework_summary: summary };
const display = value => facts(node, key => key, value).textContent;

test('posted grade details distinguish the saved cap, exact comparison and manual grade', () => {
    assert.ok(valid(credit));
    assert.doesNotMatch(display(credit), /academic_average/);
    assert.ok(valid(record));
    assert.match(display(record), /≈ 110.333333%.*academic_cap100%.*academic_rounding_none/);
    assert.doesNotMatch(display(record), /academic_places/);
    for (const rounding of ['half_up', 'half_even', 'floor', 'ceiling']) {
        const item = { ...credit, coursework_summary: { ...summary, rounding, decimal_places: 0 } };
        assert.ok(valid(item));
        assert.match(display(item), /academic_places0/);
    }
});

test('invalid coursework cannot be displayed as a current grade explanation', () => {
    assert.ok(!valid({ ...record, grade: null }));
    for (const change of [
        { mode: 'unknown' }, { assignment_count: 0 }, { assignment_count: 501 }, { score_display: '90.5' },
        { grading_display: '90.1234567%' }, { cap_at_hundred: 1 }, { decimal_places: 2 }, { rounding: 'floor' },
        { rounding: 'other', decimal_places: 2 }, { rounding: 'half_even', decimal_places: 4 },
    ]) assert.ok(!valid({ ...credit, coursework_summary: { ...summary, ...change } }));
});
