'use strict';

function calendarDays(from, next, items, offset = 'Z') {
    const date = new Date(`${from}T00:00:00Z`);
    const days = [];
    while (date.toISOString().slice(0, 10) < next) {
        const civilDate = date.toISOString().slice(0, 10);
        date.setUTCDate(date.getUTCDate() + 1);
        const starts_at = `${civilDate}T00:00:00${offset}`;
        const ends_at = `${date.toISOString().slice(0, 10)}T00:00:00${offset}`;
        const start = Date.parse(starts_at), end = Date.parse(ends_at);
        days.push({ date: civilDate, starts_at, ends_at, items: items.filter(item =>
            Date.parse(item.starts_at) < end && Date.parse(item.ends_at) > start).map(item => ({
            id: item.id, continues_before: Date.parse(item.starts_at) < start, continues_after: Date.parse(item.ends_at) > end,
        })) });
    }
    return days;
}

module.exports = { calendarDays };
