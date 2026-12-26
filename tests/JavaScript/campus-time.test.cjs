'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('public/assets/js/campus-time.js', 'utf8');
const labels = { midnight_of: '{date} (midnight {zone})', your_time: '({time} your time)' };
const make = (tag, attributes = {}, ...children) => ({ tag, attributes, text: children.join('') });

// Loads the shared helper with a page config and a device time zone, without a browser.
function load(device, config = { timezone: 'America/Los_Angeles', labels }) {
    const document = { getElementById: id => id === 'campus-time-config' && config
        ? { textContent: JSON.stringify(config) } : null };
    const window = {};
    const Real = Intl.DateTimeFormat;
    const DateTimeFormat = function (locale, options) {
        return new Real(locale, options === undefined || options.timeZone === undefined
            ? { ...options, timeZone: device } : options);
    };
    DateTimeFormat.prototype = Real.prototype;
    const Shifted = class extends Date {
        toLocaleString(locale, options = {}) { return super.toLocaleString(locale, { timeZone: device, ...options }); }
    };
    vm.runInNewContext(source, { window, document, Intl: { ...Intl, DateTimeFormat }, Date: Shifted, Object, String });
    return window.campusTime;
}

test('a recorded moment names the institution zone and adds no second time on a device in that zone', () => {
    const clock = load('America/Los_Angeles');
    assert.equal(clock.institution(), 'America/Los_Angeles');
    assert.match(clock.recordText('2026-08-10T17:00:00Z'), /^Aug 10, 2026, 10:00\sAM Pacific Daylight Time$/);
    const nodes = clock.record(make, '2026-08-10T17:00:00Z');
    assert.equal(nodes.length, 1);
    assert.equal(nodes[0].tag, 'time');
    assert.equal(nodes[0].attributes.datetime, '2026-08-10T17:00:00Z');
});

test('a recorded moment adds the student\'s own time on a device in another zone', () => {
    const clock = load('Asia/Tokyo');
    assert.match(clock.recordText('2026-08-10T17:00:00Z'),
        /^Aug 10, 2026, 10:00\sAM Pacific Daylight Time \(Aug 11, 2026, 2:00\sAM Japan Standard Time your time\)$/);
    const nodes = clock.record(make, '2026-08-10T17:00:00Z');
    assert.equal(nodes[1].attributes.class, 'campus-local-time');
    assert.match(nodes[1].text, /your time\)$/);
});

test('a recorded midnight stays an exact time, unlike a deadline', () => {
    const clock = load('America/Los_Angeles');
    assert.match(clock.recordText('2026-08-31T07:00:00Z'), /^Aug 31, 2026, 12:00\sAM Pacific Daylight Time$/);
});

test('a payload zone takes precedence over the page, and a page without config uses the device zone', () => {
    assert.match(load('Asia/Tokyo').recordText('2026-08-10T17:00:00Z', 'Asia/Tokyo'), /^Aug 11, 2026, 2:00\sAM Japan Standard Time$/);
    const bare = load('Europe/Berlin', null);
    assert.equal(bare.institution(), 'Europe/Berlin');
    assert.match(bare.recordText('2026-08-10T17:00:00Z'), /^Aug 10, 2026, 7:00\sPM Central European Summer Time$/);
});

test('a deadline at the last second of a day reads as the end of that day, and midnight as the end of the one before', () => {
    const clock = load('America/Los_Angeles', { timezone: 'America/Los_Angeles',
        labels: { ...labels, end_of_day_at: '{date} ({time})' } });
    assert.match(clock.endOfDay('2026-08-12T23:59:59-07:00', 'America/Los_Angeles', labels.midnight_of),
        /^Aug 12, 2026 \(11:59\sPM Pacific Daylight Time\)$/);
    assert.equal(clock.endOfDay('2026-08-31T07:00:00Z', 'America/Los_Angeles', labels.midnight_of), 'Aug 30, 2026 (midnight Pacific Daylight Time)');
    assert.equal(clock.endOfDay('2026-08-12T17:00:00Z', 'America/Los_Angeles', labels.midnight_of), null);
    // Without the page's label the last second keeps its exact time.
    assert.equal(load('America/Los_Angeles').endOfDay('2026-08-12T23:59:59-07:00', 'America/Los_Angeles', labels.midnight_of), null);
});
