'use strict';
const path = require('node:path');
const { expect } = require('@playwright/test');
const labels = require('./admission-labels.cjs');
const { calendarDays } = require('./calendar-days.cjs');
async function fixture(page, channel = 'owner', options = {}) {
    await page.route('**/calendar-browser-fixture/', route => route.fulfill({ contentType: 'text/html', body: `<!doctype html><html lang="en"><head><title>Fictional calendar</title></head><body${channel === 'office' ? '' : ' class="campus-site"'}><main class="container py-4"><h1>Fictional student timetable</h1>${channel === 'office' ? '<aside id="record-drawer" class="record-drawer offcanvas offcanvas-end" tabindex="-1" aria-labelledby="record-title"><h2 id="record-title">Fictional advising</h2><button class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close record"></button>' : ''}<div id="calendar"${channel === 'office' ? ' class="offcanvas-body"' : ''}></div>${channel === 'office' ? '</aside>' : ''}</main></body></html>` }));
    await page.goto('/calendar-browser-fixture/');
    for (const file of ['vendor/bootstrap.min.css', ...(channel === 'office' ? ['css/workspace.css'] : ['css/portal.css']), 'css/application-form.css']) await page.addStyleTag({ path: path.resolve('public/assets', file) });
    await page.addScriptTag({ path: path.resolve('public/assets/vendor/bootstrap.bundle.min.js') });
    await labels(page, 'advising-appointment-labels');
    for (const file of ['private-workflow-actions.js', 'advising-booking-policy.js', 'advising-availability.js', 'advising-appointments.js', 'advising-appointment-calendar.js']) await page.addScriptTag({ path: path.resolve('public/assets/js', file) });
    const errors = []; page.on('pageerror', error => errors.push(error.message));
    await page.addScriptTag({ content: calendarDays.toString() });
    await page.evaluate(({ channel, options }) => {
        const node = (tag, attrs = {}, ...children) => {
            const e = document.createElement(tag);
            for (const [key, value] of Object.entries(attrs)) {
                if (key.startsWith('on')) e.addEventListener(key.slice(2), value);
                else if (['hidden', 'disabled', 'required', 'value'].includes(key)) e[key] = value;
                else e.setAttribute(key, value);
            }
            e.append(...children.flat(Infinity).filter(value => value !== null && value !== undefined)); return e;
        };
        const id = n => String(n).padStart(26, '0');
        const s = window.calendarState = { calls: [], faults: {}, gates: {}, release: {}, damage: null, gone: false, blobs: 0, revoked: 0, denied: 0, returned: false };
        s.pause = stage => { s.gates[stage] = new Promise(resolve => { s.release[stage] = () => { delete s.gates[stage]; resolve(); }; }); };
        const create = URL.createObjectURL.bind(URL), revoke = URL.revokeObjectURL.bind(URL);
        URL.createObjectURL = blob => { s.blobs++; return create(blob); };
        URL.revokeObjectURL = url => { s.revoked++; revoke(url); };
        const item = { id: id(10), student_id: id(1), pursuit_id: id(2), host_name: 'Fictional advisor', program_code: 'ARTS', program_title: 'Fictional Arts',
            status: 'scheduled', starts_at: '2026-08-11T13:00:00Z', ends_at: options.overnight ? '2026-08-12T00:30:00Z' : '2026-08-11T13:30:00Z' };
        const calendar = query => {
            const start = new Date(`${query.date || '2026-08-10'}T12:00:00Z`), month = query.view === 'month';
            if (month) start.setUTCDate(1); else start.setUTCDate(start.getUTCDate() - (start.getUTCDay() + 6) % 7);
            const from = start.toISOString().slice(0, 10), next = new Date(start), previous = new Date(start);
            if (month) { next.setUTCMonth(next.getUTCMonth() + 1); previous.setUTCMonth(previous.getUTCMonth() - 1); }
            else { next.setUTCDate(next.getUTCDate() + 7); previous.setUTCDate(previous.getUTCDate() - 7); }
            const last = new Date(next); last.setUTCDate(last.getUTCDate() - 1);
            const through = last.toISOString().slice(0, 10), items = !s.gone && from <= '2026-08-11' && through >= '2026-08-11' ? [structuredClone(item)] : [];
            const result = { from, through, next: next.toISOString().slice(0, 10), previous: previous.toISOString().slice(0, 10), view: query.view, timezone: 'UTC', include_cancelled: query.include_cancelled,
                revision: 'a'.repeat(64), items, days: calendarDays(from, next.toISOString().slice(0, 10), items) };
            if (s.damage === 'bounds') result.through = '2026-08-17';
            if (s.damage === 'navigation') result.next = '2026-08-18';
            if (s.damage === 'view') result.view = 'month';
            if (s.damage === 'timezone') result.timezone = 'Fictional/Private';
            if (s.damage === 'cancelled') result.items[0].status = 'cancelled';
            if (s.damage === 'period') result.from = '2026-09-01';
            if (s.damage === 'filter') result.include_cancelled = !query.include_cancelled;
            if (s.damage === 'reference') result.days[1].items[0].id = id(99);
            if (s.damage === 'wrong_day') result.days[2].items.push(result.days[1].items.pop());
            if (s.damage === 'missing_day') result.days.shift();
            if (s.damage === 'missing_continuation') result.days[2].items.pop();
            if (s.damage === 'continuation_flag') result.days[1].items[0].continues_after = false;
            if (s.damage === 'identity') result.items[0].pursuit_id = id(99);
            if (s.damage === 'duplicate') result.items.push(result.items[0]);
            if (s.damage === 'overflow') result.items = Array.from({ length: 101 }, (_, n) => ({ ...item, id: id(n + 100) }));
            return result;
        };
        const time = { start: '2026-08-11T13:00', end: '2026-08-11T13:30', timezone: 'UTC',
            starts_at: '2026-08-11T13:00:00Z', ends_at: '2026-08-11T13:30:00Z' };
        const at = '2026-08-10T12:00:00Z';
        const request = async (url, method, body, signal) => {
            const stage = url.endsWith('/export/') ? 'export' : url.endsWith('/list/') ? 'list' : 'calendar';
            s.calls.push({ stage, url, body: structuredClone(body) });
            const fault = s.faults[stage], gate = s.gates[stage];
            let result;
            if (stage === 'calendar') result = calendar(body);
            else if (stage === 'export') result = { revision: body.revision, calendar: 'BEGIN:VCALENDAR\r\nVERSION:2.0\r\nEND:VCALENDAR\r\n' };
            else result = { student_id: id(1), pursuit_id: id(2), finished: body.finished, after: body.after, selected_id: body.appointment_id, new_id: id(30), next_after: null, can_schedule: false, can_book: false, hosts: [], timezone: 'UTC', items: [{ id: body.appointment_id, version: 0,
                status: 'scheduled', time, created_at: at, updated_at: at, host_name: 'Fictional advisor', message: 'Fictional private appointment instructions.',
                new_operation: id(40), can_act: false, can_reschedule: false, can_correct: false, cancel_only: channel === 'owner', changes: [{ action: 'schedule', time, at, message: 'Fictional appointment.' }] }] };
            if (gate) {
                if (signal && !s.ignoreAbort) await Promise.race([gate, new Promise((resolve, reject) => signal.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')), { once: true }))]);
                else await gate;
            }
            if (fault) throw Object.assign(new Error('Fictional PRIVATE upstream diagnostic.'), { status: fault });
            return result;
        };
        if (channel === 'office') bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('record-drawer')).show();
        const endpoint = channel === 'owner' ? '/portal/api/advising-appointments/calendar/' : `/fictional/students/${id(1)}/programs/${id(2)}/appointments/calendar/`;
        window.calendarOpen = () => {
            document.getElementById('calendar').replaceChildren();
            window.calendarEditor = window.createAdvisingAppointmentCalendar({ node, request, labels: JSON.parse(document.getElementById('advising-appointment-labels').textContent) }).mount(document.getElementById('calendar'), endpoint, {
                owner: channel === 'owner', portal: channel !== 'office', exportEndpoint: '/fictional/export/',
                onBack: () => { s.returned = true; document.getElementById('calendar').replaceChildren(node('p', {}, 'Fictional appointment list.')); },
                onDenied: () => { s.denied++; },
                ...(options.initialError ? { initialError: Object.assign(new Error('Fictional PRIVATE initial error.'), { status: options.initialError }) } : {}),
            });
        };
        calendarOpen();
    }, { channel, options });
    if (!options.initialError) await expect(page.getByRole('button', { name: 'View appointment · Fictional advisor', exact: true }).first()).toBeVisible();
    return { errors };
}
module.exports = { fixture };
