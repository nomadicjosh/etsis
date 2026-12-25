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
    assert.match(clock.recordText('2026-08-10T17:00:00Z'), /^Aug 10, 2026, 10:00\sAM PDT$/);
    const nodes = clock.record(make, '2026-08-10T17:00:00Z');
    assert.equal(nodes.length, 1);
    assert.equal(nodes[0].tag, 'time');
    assert.equal(nodes[0].attributes.datetime, '2026-08-10T17:00:00Z');
});

test('a recorded moment adds the student\'s own time on a device in another zone', () => {
    const clock = load('Asia/Tokyo');
    assert.match(clock.recordText('2026-08-10T17:00:00Z'),
        /^Aug 10, 2026, 10:00\sAM PDT \(Aug 11, 2026, 2:00\sAM GMT\+9 your time\)$/);
    const nodes = clock.record(make, '2026-08-10T17:00:00Z');
    assert.equal(nodes[1].attributes.class, 'campus-local-time');
    assert.match(nodes[1].text, /your time\)$/);
});

test('a recorded midnight stays an exact time, unlike a deadline', () => {
    const clock = load('America/Los_Angeles');
    assert.match(clock.recordText('2026-08-31T07:00:00Z'), /^Aug 31, 2026, 12:00\sAM PDT$/);
});

test('a payload zone takes precedence over the page, and a page without config uses the device zone', () => {
    assert.match(load('Asia/Tokyo').recordText('2026-08-10T17:00:00Z', 'Asia/Tokyo'), /^Aug 11, 2026, 2:00\sAM GMT\+9$/);
    const bare = load('Europe/Berlin', null);
    assert.equal(bare.institution(), 'Europe/Berlin');
    assert.match(bare.recordText('2026-08-10T17:00:00Z'), /^Aug 10, 2026, 7:00\sPM GMT\+2$/);
});
