'use strict';
const { expect } = require('@playwright/test');
const path = require('node:path');
const labels = require('./admission-labels.cjs');
async function fixture(page, options = {}) {
    await page.route('**/advisee-workspace-fixture/', route => route.fulfill({ contentType: 'text/html', body: '<!doctype html><html lang="en"><head><title>Fictional advisees</title></head><body class="campus-site"><main class="container py-4"><h1>Fictional advising</h1><div id="advising"></div></main></body></html>' }));
    await page.goto('/advisee-workspace-fixture/');
    for (const file of ['vendor/bootstrap.min.css', 'css/portal.css', 'css/application-form.css']) await page.addStyleTag({ path: path.resolve('public/assets', file) });
    await page.addStyleTag({ path: path.resolve('public/themes', options.theme || 'campus-harbor', 'public/css/theme.css') });
    for (const id of ['advising-workspace-labels', 'advising-checkin-labels', 'advising-appointment-labels']) await labels(page, id);
    for (const file of ['private-workflow-actions.js', 'advising-availability.js', 'advising-appointments.js', 'advising-checkins.js', 'advising-workspace.js']) await page.addScriptTag({ path: path.resolve('public/assets/js', file) });
    const errors = []; page.on('pageerror', error => errors.push(error.message));
    await page.evaluate(options => {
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
        const s = window.adviseeState = { calls: [], gates: {}, release: {}, faults: { ...(options.initialFailure ? { list: options.initialFailure } : {}) }, damage: null, empty: false,
            checkins: [], receipts: {}, lost: false, version: 0, sequence: 100, active: true };
        s.pause = kind => { s.gates[kind] = new Promise(resolve => { s.release[kind] = () => { delete s.gates[kind]; resolve(); }; }); };
        for (const kind of options.paused || []) s.pause(kind);
        const row = n => ({ student_id: id(n), pursuit_id: id(n + 10), name: `Fictional Learner ${n}`, institutional_id: `S-FICTIONAL-${n}`,
            program: { code: `ARTS-${n}`, title: `Fictional Arts ${n}` }, entry_term: { code: '26/FA' } });
        const stamp = '2026-08-10T17:00:00Z';
        const appointmentTime = (start = '2026-08-11T13:00', end = '2026-08-11T13:30', timezone = 'UTC') =>
            ({ start, end, timezone, starts_at: start + ':00Z', ends_at: end + ':00Z' });
        const request = async (url, method, body) => {
            const stage = url.endsWith('/context/') ? 'capability' : url === '/portal/api/advising/' ? 'list' : url.includes('/checkins/') ? url.endsWith('/list/') ? 'checkinList' : 'checkinWrite'
                : url.includes('/appointments/') ? url.endsWith('/list/') ? 'appointmentList' : 'appointmentWrite' : url.endsWith('/progress/') ? 'progress' : 'standing';
            s.calls.push({ stage, url, body: structuredClone(body) });
            const gate = s.gates[stage], fault = s.faults[stage]; let data;
            if (stage === 'list') {
                data = { items: s.empty ? [] : body.after ? [row(3)] : [row(1), row(2)], next_after: body.after ? null : id(12) };
                if (s.damage === 'identity') data.items[0].student_id = '../another-student';
                if (s.damage === 'duplicate') data.items.push(data.items[0]);
                if (s.damage === 'cursor') data.next_after = '../other-page';
                if (s.damage === 'overflow') data.items = Array.from({ length: 21 }, (_, n) => row(n + 1));
                if (s.damage === 'labels') data.items[0].program = null;
            } else if (stage === 'capability') data = s.damage === 'capability' ? {} : { can_manage: true };
            else if (stage === 'progress') data = s.damage === 'progress' ? {} : { status: 'needs_selection', marker: `Fictional progress ${Number(url.match(/students\/([0-9]+)\//)[1])}` };
            else if (stage === 'standing') data = s.damage === 'standing' ? {} : { items: [{ code: 'GOOD', title: 'Fictional good standing', starts_on: '2026-08-01', ends_on: null }], as_of: '2026-08-10' };
            else if (stage === 'checkinList') data = { finished: false, after: null, selected_id: null, items: structuredClone(s.checkins), can_record: true, today: '2026-08-10', new_id: id(s.sequence++), next_after: null };
            else if (stage === 'appointmentList') data = { finished: false, after: null, selected_id: null, items: [{ id: id(200), version: s.appointmentVersion || 0, status: 'scheduled', time: appointmentTime(), created_at: stamp, updated_at: stamp,
                host_name: 'Fictional Advisor', message: 'Fictional original appointment.', can_act: true, can_reschedule: true, can_correct: false, cancel_only: false, new_operation: id(201), changes: [{ action: 'schedule', time: appointmentTime(), at: stamp,
                    message: 'Fictional original appointment.' }, ...(s.appointmentVersion ? [{ action: 'reschedule',
                    time: appointmentTime(), at: stamp, message: 'Fictional scheduled appointment.' }] : [])] }],
                hosts: [{ advisor_person_id: id(20), name: 'Fictional Advisor', starts_on: '2026-08-01', ends_on: null }], timezone: 'UTC', new_id: id(s.sequence++), next_after: null, can_schedule: false, can_book: false };
            if (['appointmentList', 'checkinList', 'progress', 'standing'].includes(stage)) {
                const [, student, pursuit] = url.match(/students\/([0-9]+)\/programs\/([0-9]+)\//);
                Object.assign(data, { student_id: student, pursuit_id: pursuit });
                if (s.damage === stage + '_scope') data.pursuit_id = id(999);
            }
            if (gate) await gate;
            if (fault) throw Object.assign(new Error('Fictional PRIVATE upstream evidence.'), { status: fault });
            if (stage === 'appointmentWrite') {
                const intent = JSON.stringify(body);
                if (!s.receipts[intent]) { s.appointmentVersion = 1; s.receipts[intent] = { id: body.appointment_id, version: body.version + 1, status: body.action === 'reschedule' ? 'scheduled' : 'cancelled' }; }
                if (s.lost) { s.lost = false; throw Object.assign(new Error('Fictional lost accepted response.'), { status: 503 }); }
                data = s.receipts[intent];
            }
            if (stage === 'checkinWrite') {
                const intent = JSON.stringify(body);
                if (!s.receipts[intent]) {
                    s.version++; s.checkins.push({ id: body.checkin_id, held_on: body.held_on, due_on: body.due_on, next_step: body.next_step, private_note: body.private_note,
                        status: 'open', version: 0, response: null, resolution: null, created_at: '2026-08-10T17:00:00Z', responded_at: null, resolved_at: null, owner_changed: false });
                    s.receipts[intent] = { id: body.checkin_id, status: 'open', version: 0 };
                }
                if (s.lost) { s.lost = false; throw Object.assign(new Error('Fictional lost accepted response.'), { status: 503 }); }
                data = s.receipts[intent];
            }
            return data;
        };
        const t = JSON.parse(document.getElementById('advising-workspace-labels').textContent);
        s.guards = {};
        window.adviseeOpen = () => {
            document.getElementById('advising').replaceChildren();
            window.adviseeEditor = window.createAdvisingWorkspace({ node, request, labels: t, active: () => s.active,
                renderProgress: (host, data, refresh) => host.replaceChildren(node('h3', {}, data.marker), node('button', { type: 'button', onclick: refresh }, 'Refresh degree progress')),
                renderStanding: (host, data) => host.replaceChildren(...data.items.map(item => node('p', {}, item.title))),
                actions: (host, item, guard) => {
                    for (const kind of ['checkins', 'appointments']) {
                        const label = kind === 'checkins' ? 'Advising check-ins' : 'Advising appointments', target = node('div');
                        const open = node('button', { type: 'button', class: 'btn campus-button-outline', onclick: () => {
                            open.remove();
                            const endpoint = `/portal/api/advising/students/${item.student_id}/programs/${item.pursuit_id}/${kind}/`;
                            if (kind === 'checkins') host.checkInEditor = window.createAdvisingCheckIns({ node, request }).mount(target, endpoint, { student: item.student_id, pursuit: item.pursuit_id, portal: true, onDenied: guard.denied });
                            else host.appointmentEditor = window.createAdvisingAppointments({ node, request, labels: JSON.parse(document.getElementById('advising-appointment-labels').textContent) }).mount(target, endpoint, { student: item.student_id, pursuit: item.pursuit_id, portal: true, onDenied: guard.denied });
                        } }, label); host.append(open, target);
                    }
                },
                afterProgress: (host, item, guard) => { s.guards[item.student_id] = guard; host.append(node('p', {}, 'Fictional enrollment load context.')); },
                mountAvailability: host => { host.append(node('p', {}, 'Fictional own availability.')); return { beforeLeave: () => true }; },
            }).mount(document.getElementById('advising'));
        };
        adviseeOpen();
    }, options);
    if (options.initialFailure) await expect(page.getByRole('button', { name: 'Retry advisee read', exact: true })).toBeVisible();
    else if (!(options.paused || []).includes('list')) await expect(page.getByRole('heading', { name: 'Fictional Learner 1', exact: true })).toBeVisible();
    return { errors };
}
module.exports = { fixture };
