'use strict';
const { expect } = require('@playwright/test');
const path = require('node:path');
const labels = require('./admission-labels.cjs');
async function fixture(page, options = {}) {
    await page.route('**/student-progress-fixture/', route => route.fulfill({ contentType: 'text/html', body: '<!doctype html><html lang="en"><head><title>Fictional program progress</title></head><body class="campus-site"><main class="container py-4"><h1>Fictional degree progress</h1><div id="progress"></div></main></body></html>' }));
    await page.goto('/student-progress-fixture/');
    for (const file of ['vendor/bootstrap.min.css', 'css/portal.css', 'css/application-form.css']) await page.addStyleTag({ path: path.resolve('public/assets', file) });
    await page.addStyleTag({ path: path.resolve('public/themes', options.theme || 'campus-harbor', 'public/css/theme.css') });
    for (const id of ['student-progress-labels', 'advising-checkin-labels', 'advising-appointment-labels', 'advising-availability-labels']) await labels(page, id);
    for (const file of ['private-workflow-actions.js', 'advising-availability.js', 'advising-checkins.js', 'advising-appointments.js', 'student-progress-workspace.js']) await page.addScriptTag({ path: path.resolve('public/assets/js', file) });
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
        const s = window.studentProgressState = { calls: [], gates: {}, release: {}, faults: options.initialFailure ? { list: options.initialFailure } : {}, active: true,
            damage: null, empty: false, many: false, checkins: [], receipts: {}, response: null, lost: false, version: 0, guards: {}, sequence: 100 };
        s.pause = stage => { s.gates[stage] = new Promise(resolve => { s.release[stage] = () => { delete s.gates[stage]; resolve(); }; }); };
        if (options.paused) s.pause(options.paused);
        const row = n => ({ id: id(n), program_code: `ARTS-${n}`, program_title: `Fictional Arts ${n}`, term_code: '26/FA', status: n === 12 ? 'closed' : 'active', catalog_year: '2026-2027' });
        const stamp = '2026-08-10T17:00:00Z';
        const appointmentTime = (start = '2026-08-11T13:00', end = '2026-08-11T13:30', timezone = 'UTC') =>
            ({ start, end, timezone, starts_at: start + ':00Z', ends_at: end + ':00Z' });
        const request = async (url, method, body) => {
            const stage = url.endsWith('/degree-programs/') ? 'list' : url.includes('/checkins/') ? url.endsWith('/list/') ? 'checkinList' : 'checkinWrite'
                : url.includes('/appointments/') ? url.endsWith('/list/') ? 'appointmentList' : 'appointmentWrite' : url.includes('/graduation/') ? 'graduation'
                    : url.includes('/degree-progress-records/') ? 'records' : url.endsWith('/degree-progress/') ? 'progress' : url.endsWith('/advisors/') ? 'advisors' : 'standing';
            s.calls.push({ stage, url, body: structuredClone(body) }); const fault = s.faults[stage], gate = s.gates[stage]; let data;
            const pursuit = Number(url.match(/programs\/([0-9]+)\//)?.[1]);
            if (stage === 'list') {
                const first = body.after ? Number(body.after) + 1 : 11;
                data = { student_id: url.split('/')[4], after: body.after, items: s.empty ? [] : [row(first), row(first + 1)], next_after: !s.empty && (s.many || !body.after) ? id(first + 1) : null };
                if (s.damage === 'list.student') data.student_id = id(99);
                if (s.damage === 'list.page') data.after = null;
                if (s.damage === 'list.last') data.next_after = id(99);
                if (s.damage === 'identity') data.items[0].id = '../another-pursuit';
                if (s.damage === 'duplicate') data.items.push(data.items[0]);
                if (s.damage === 'cursor') data.next_after = '../another-page';
                if (s.damage === 'overflow') data.items = Array.from({ length: 21 }, (_, n) => row(n + 11));
            } else if (stage === 'progress') data = s.damage === 'progress' ? {} : { status: 'needs_selection', marker: `Fictional degree ${pursuit}` };
            else if (stage === 'advisors') data = s.damage === 'advisors' ? {} : { items: [{ name: `Fictional Advisor ${pursuit}`, role: 'primary', starts_on: '2026-08-01', ends_on: null }], as_of: '2026-08-10' };
            else if (stage === 'standing') data = s.damage === 'standing' ? {} : { items: [{ code: 'GOOD', title: `Fictional standing ${pursuit}`, starts_on: '2026-08-01', ends_on: null }], as_of: '2026-08-10' };
            else if (stage === 'graduation' || stage === 'records') data = { marker: `Fictional ${stage} ${pursuit}` };
            else if (stage === 'checkinList') data = { items: [{ id: id(200), status: s.response ? 'responded' : 'open', version: s.version, held_on: '2026-08-10', due_on: null,
                next_step: 'Fictional current student next step.', response: s.response, resolution: null, created_at: '2026-08-10T17:00:00Z', responded_at: s.response ? '2026-08-10T18:00:00Z' : null, resolved_at: null }],
                can_record: false, today: '2026-08-10', new_id: id(s.sequence++), next_after: null };
            else if (stage === 'appointmentList') data = { items: [{ id: id(300), status: s.cancelled ? 'cancelled' : 'scheduled', version: s.cancelled ? 1 : 0,
                time: appointmentTime(), created_at: stamp, updated_at: stamp, host_name: 'Fictional Advisor', message: 'Fictional student appointment.',
                can_act: !s.cancelled, can_reschedule: false, can_correct: false, cancel_only: true, new_operation: id(301), changes: [{ action: 'schedule', time: appointmentTime(), at: stamp,
                    message: 'Fictional student appointment.' }, ...(s.cancelled ? [{ action: 'cancel',
                    time: null, at: stamp, message: 'Fictional cancelled appointment.' }] : [])] }],
                hosts: [], timezone: 'UTC', new_id: id(s.sequence++), next_after: null, can_schedule: false, can_book: false };
            if (stage === 'appointmentList' || stage === 'checkinList') {
                const [, student, pursuit] = url.match(/students\/([0-9]+)\/programs\/([0-9]+)\//);
                Object.assign(data, { student_id: student, pursuit_id: pursuit, finished: body.finished,
                    after: body.after, selected_id: body.checkin_id ?? body.appointment_id ?? null });
                if (data.selected_id === null && body.finished !== (stage === 'appointmentList' && !!s.cancelled))
                    data.items = [];
            }
            const student = url.match(/students\/([0-9]+)\//)?.[1];
            if (stage === 'progress') {
                const input = new TextEncoder().encode(`degree-progress:${student}:${id(s.damage === 'progress.scope' ? 99 : pursuit)}`);
                const digest = new Uint8Array(await crypto.subtle.digest('SHA-256', input));
                data.review_scope = Array.from(digest, byte => byte.toString(16).padStart(2, '0')).join('');
            } else if (stage === 'standing' || stage === 'advisors') {
                Object.assign(data, { student_id: student, pursuit_id: id(pursuit), pursuit_status: row(pursuit).status });
                if (s.damage === stage + '.student') data.student_id = id(99);
                if (s.damage === stage + '.pursuit') data.pursuit_id = id(99);
                if (s.damage === stage + '.status') data.pursuit_status = 'closed';
            }
            if (gate) await gate;
            if (fault) throw Object.assign(new Error('Fictional PRIVATE upstream source evidence.'), { status: fault });
            if (['checkinWrite', 'appointmentWrite'].includes(stage)) {
                const intent = JSON.stringify(body);
                if (!s.receipts[intent]) {
                    if (stage === 'checkinWrite') { s.response = body.message; s.version++; } else s.cancelled = true;
                    s.receipts[intent] = { id: stage === 'checkinWrite' ? body.checkin_id : body.appointment_id,
                        version: body.version + 1, status: stage === 'checkinWrite' ? 'responded' : 'cancelled' };
                }
                if (s.lost) { s.lost = false; throw Object.assign(new Error('Fictional lost accepted reply.'), { status: 503 }); }
                data = s.receipts[intent];
            }
            return data;
        };
        const t = JSON.parse(document.getElementById('student-progress-labels').textContent);
        const view = kind => async (host, student, pursuit, guard) => {
            s.guards[kind] = guard; const data = await request(`/portal/api/students/${student}/programs/${pursuit}/${kind === 'records' ? 'degree-progress-records/page' : 'graduation'}/`, 'POST', {});
            if (guard.active()) host.append(node('p', {}, data.marker));
        };
        window.studentProgressOpen = () => {
            document.getElementById('progress').replaceChildren();
            window.studentProgressEditor = window.createStudentProgressWorkspace({ node, request, labels: t, active: () => s.active,
                graduationLabel: 'Graduation', views: { graduation: view('graduation'), records: view('records') },
                renderProgress: (host, data, refresh) => host.replaceChildren(node('h3', {}, data.marker), node('button', { type: 'button', onclick: refresh }, 'Refresh degree progress')),
                renderAdvisors: (host, data) => host.replaceChildren(...data.items.map(item => node('p', {}, item.name))),
                renderStanding: (host, data) => host.replaceChildren(...data.items.map(item => node('p', {}, item.title))),
                afterProgress: (host, student, pursuit, guard) => { s.guards[`load-${Number(pursuit)}`] = guard; host.append(node('p', {}, 'Fictional load context.')); },
                actions: (host, student, pursuit, guard) => {
                    const links = {};
                    for (const kind of ['checkins', 'appointments']) {
                        const label = kind === 'checkins' ? 'Advising check-ins' : 'Advising appointments', output = node('div');
                        const open = node('button', { type: 'button', class: 'btn campus-button-outline', onclick: () => {
                            open.remove(); const endpoint = `/portal/api/students/${student}/programs/${pursuit}/${kind}/`;
                            if (kind === 'checkins') host.checkInEditor = window.createAdvisingCheckIns({ node, request }).mount(output, endpoint, { student, pursuit, owner: true, portal: true, onDenied: guard.denied });
                            else host.appointmentEditor = window.createAdvisingAppointments({ node, request, labels: JSON.parse(document.getElementById('advising-appointment-labels').textContent) }).mount(output, endpoint, { student, pursuit, owner: true, portal: true, onDenied: guard.denied });
                        } }, label); host.append(open, output);
                        links[kind] = () => { if (open.isConnected) open.click(); return output; };
                    }
                    return links;
                },
            }).mount(document.getElementById('progress'), options.noStudent ? [] : [{ id: options.invalidOwner ? '../another-owner' : id(1), primary_program_id: id(10) }]);
        };
        studentProgressOpen();
    }, options);
    if (options.initialFailure) await expect(page.getByRole('button', { name: 'Retry program pursuit read', exact: true })).toBeVisible();
    else if (!options.noStudent && !options.invalidOwner && options.paused !== 'list') await expect(page.getByRole('button', { name: 'Review progress · ARTS-11 · 26/FA', exact: true })).toBeVisible();
    return { errors };
}
module.exports = { fixture };
