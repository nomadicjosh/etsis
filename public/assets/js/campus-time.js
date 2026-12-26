/*
 * Shared deadline wording for student screens. An instant is always shown in the institution's time zone, named.
 * A deadline at exactly midnight there is the end of the previous day, said with the zone. When the device is set
 * to another time zone, the same instant is added in the student's own time: midnight at the institution is a
 * different moment for a student studying from another time zone or country. Calendar dates are never converted.
 *
 * Recorded moments (when something was registered, withdrawn, prepared or delivered) read the same way, without the
 * midnight wording: they happened at an exact time. A page gives the institution's zone and the two labels in a
 * <script id="campus-time-config" type="application/json"> element; payloads that name a zone take precedence.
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
        timeZoneName: 'long' };
    /** The instant in the institution's zone, with the zone named. */
    const instant = (at, timezone) => new Date(at).toLocaleString(undefined, { ...options, timeZone: zone(timezone) });
    /** A calendar date (YYYY-MM-DD), never shifted between zones. */
    const day = on => new Date(`${on}T12:00:00Z`).toLocaleDateString(undefined, {
        timeZone: 'UTC', year: 'numeric', month: 'short', day: 'numeric' });
    /**
     * The end of a day in the institution's zone, else null: "Aug 30, 2026 (midnight Pacific Daylight Time)" for an
     * instant at exactly midnight (the end of the previous day), or "Aug 12, 2026 (11:59 PM Pacific Daylight Time)"
     * for the day's last second, which is how a deadline chosen as a date is saved. The second form needs the page's
     * end_of_day_at label. Zones are named in full: an abbreviation such as "CST" is ambiguous across countries.
     */
    const endOfDay = (at, timezone, midnightLabel, lastSecondLabel = null) => {
        const parts = Object.fromEntries(new Intl.DateTimeFormat('en-US', { timeZone: zone(timezone), hourCycle: 'h23',
            year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit',
            timeZoneName: 'long' }).formatToParts(new Date(at)).map(part => [part.type, part.value]));
        if (parts.hour === '23' && parts.minute === '59' && parts.second === '59') {
            const label = lastSecondLabel ?? labels.end_of_day_at;
            if (typeof label !== 'string') return null;
            const date = new Date(Date.UTC(+parts.year, +parts.month - 1, +parts.day)).toLocaleDateString(undefined, {
                timeZone: 'UTC', year: 'numeric', month: 'short', day: 'numeric' });
            const time = new Date(at).toLocaleTimeString(undefined, { timeZone: zone(timezone), hour: 'numeric',
                minute: '2-digit', timeZoneName: 'long' });
            return fill(label, { date, time });
        }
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
    /**
     * "(Aug 31, 2026, 4:00 PM Japan Standard Time your time)" only when the device zone shows a different wall-clock
     * time.
     */
    const yourTime = (at, timezone, yourLabel) => {
        if (!device || device === zone(timezone)) return null;
        const same = value => new Date(at).toLocaleString('en-US', { timeZone: value, hour12: false });
        if (same(device) === same(zone(timezone))) return null;
        return fill(yourLabel, { time: new Date(at).toLocaleString(undefined, { ...options, timeZone: device }) });
    };
    const page = (() => {
        try {
            const element = typeof document === 'object' ? document.getElementById('campus-time-config') : null;
            const value = element ? JSON.parse(element.textContent) : null;
            return value && typeof value === 'object' ? value : {};
        } catch {
            return {};
        }
    })();
    const labels = page.labels && typeof page.labels === 'object' ? page.labels : {};
    /** The institution's zone from the page, else the device's zone, else UTC. */
    const institution = () => typeof page.timezone === 'string' && page.timezone ? zone(page.timezone) : (device ?? 'UTC');
    /**
     * A recorded moment as nodes: <time> in the institution's zone, named, then the student's own time when their
     * device differs. `make` is the caller's element factory, (tag, attributes, ...children).
     */
    const record = (make, at, timezone = null) => {
        const where = typeof timezone === 'string' && timezone ? timezone : institution();
        const local = typeof labels.your_time === 'string' ? yourTime(at, where, labels.your_time) : null;
        return [make('time', { datetime: at }, instant(at, where)),
            ...(local === null ? [] : [make('span', { class: 'campus-local-time' }, ` ${local}`)])];
    };
    /** The same recorded moment as plain text, for table cells and sentences. */
    const recordText = (at, timezone = null) => {
        const where = typeof timezone === 'string' && timezone ? timezone : institution();
        const local = typeof labels.your_time === 'string' ? yourTime(at, where, labels.your_time) : null;
        return local === null ? instant(at, where) : `${instant(at, where)} ${local}`;
    };
    return Object.freeze({ fill, zone, instant, day, endOfDay, yourTime, institution, labels, record, recordText });
}());
