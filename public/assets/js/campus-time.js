/*
 * Shared deadline wording for student screens. An instant is always shown in the institution's time zone, named.
 * A deadline at exactly midnight there is the end of the previous day, said with the zone. When the device is set
 * to another time zone, the same instant is added in the student's own time: midnight at the institution is a
 * different moment for a student studying from another time zone or country. Calendar dates are never converted.
 */
window.campusTime = (function () {
    'use strict';
    const fill = (template, values) => String(template).replace(/\{([a-z_]+)\}/g, (match, key) =>
        Object.hasOwn(values, key) ? String(values[key]) : match);
    /** A valid IANA zone, or UTC when the recorded zone cannot be used. */
    const zone = value => {
        try {
            return new Intl.DateTimeFormat(undefined, { timeZone: value }).resolvedOptions().timeZone;
        } catch {
            return 'UTC';
        }
    };
    const options = { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit',
        timeZoneName: 'short' };
    /** The instant in the institution's zone, with the zone named. */
    const instant = (at, timezone) => new Date(at).toLocaleString(undefined, { ...options, timeZone: zone(timezone) });
    /** A calendar date (YYYY-MM-DD), never shifted between zones. */
    const day = on => new Date(`${on}T12:00:00Z`).toLocaleDateString(undefined, {
        timeZone: 'UTC', year: 'numeric', month: 'short', day: 'numeric' });
    /** "Aug 30, 2026 (midnight PDT)" when the instant is exactly midnight in the institution's zone, else null. */
    const endOfDay = (at, timezone, midnightLabel) => {
        const parts = Object.fromEntries(new Intl.DateTimeFormat('en-US', { timeZone: zone(timezone), hourCycle: 'h23',
            year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit',
            timeZoneName: 'short' }).formatToParts(new Date(at)).map(part => [part.type, part.value]));
        if (parts.hour !== '00' || parts.minute !== '00' || parts.second !== '00') return null;
        const previous = new Date(Date.UTC(+parts.year, +parts.month - 1, +parts.day) - 86400000);
        return fill(midnightLabel, { date: previous.toLocaleDateString(undefined, { timeZone: 'UTC', year: 'numeric',
            month: 'short', day: 'numeric' }), zone: parts.timeZoneName });
    };
    const device = (() => {
        try {
            return Intl.DateTimeFormat().resolvedOptions().timeZone;
        } catch {
            return null;
        }
    })();
    /** "(Aug 31, 2026, 4:00 PM GMT+9 your time)" only when the device zone shows a different wall-clock time. */
    const yourTime = (at, timezone, yourLabel) => {
        if (!device || device === zone(timezone)) return null;
        const same = value => new Date(at).toLocaleString('en-US', { timeZone: value, hour12: false });
        if (same(device) === same(zone(timezone))) return null;
        return fill(yourLabel, { time: new Date(at).toLocaleString(undefined, { ...options, timeZone: device }) });
    };
    return Object.freeze({ fill, zone, instant, day, endOfDay, yourTime });
}());
