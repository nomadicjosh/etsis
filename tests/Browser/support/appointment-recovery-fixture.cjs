'use strict';
const path = require('node:path');
const labels = require('./admission-labels.cjs');
const { expect } = require('@playwright/test');
const names = { schedule: 'Schedule an appointment', reschedule: 'Reschedule appointment', cancel: 'Cancel appointment', held: 'Record as held', no_show: 'Record no-show', correct_held: 'Correct attendance to held', correct_no_show: 'Correct attendance to no-show' };
async function fixture(page, action = 'schedule', owner = false, selected = false) {
    await page.route('**/appointment-browser-fixture/', route => route.fulfill({ contentType: 'text/html', body: `<!doctype html><html lang="en"><head><title>Fictional appointments</title></head><body><main class="container py-4"><h1>Fictional student program</h1><button id="other">Another pursuit</button>${!owner ? '<aside id="record-drawer" class="record-drawer offcanvas offcanvas-end" tabindex="-1" aria-labelledby="record-title"><h2 id="record-title">Fictional advising</h2><button class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close record"></button>' : ''}<div id="appointments" class="offcanvas-body"></div>${!owner ? '</aside>' : ''}</main></body></html>` }));
    await page.goto('/appointment-browser-fixture/');
    for (const file of ['vendor/bootstrap.min.css','css/application-form.css',...(!owner ? ['css/workspace.css'] : [])]) await page.addStyleTag({ path: path.resolve('public/assets',file) });
    await page.addScriptTag({ path: path.resolve('public/assets/vendor/bootstrap.bundle.min.js') });
    await labels(page,'advising-appointment-labels');
    for (const file of ['private-workflow-actions.js','advising-booking-policy.js','advising-availability.js','advising-appointments.js']) await page.addScriptTag({ path: path.resolve('public/assets/js',file) });
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    await page.evaluate(({ action, owner, selected }) => {
        const node = (tag, attrs = {}, ...children) => {
            const e = document.createElement(tag);
            for (const [key,value] of Object.entries(attrs)) {
                if (key.startsWith('on')) e.addEventListener(key.slice(2),value);
                else if (['hidden','disabled','required','value'].includes(key)) e[key] = value; else e.setAttribute(key,value);
            }
            e.append(...children.flat(Infinity).filter(v => v !== null && v !== undefined)); return e;
        };
        const stamp = '2026-12-05T10:00:00Z';
        const scheduledTime = (start, end, timezone) => ({ start, end, timezone, starts_at: start + ':00Z', ends_at: end + ':00Z' });
        const time = scheduledTime('2026-12-06T10:00', '2026-12-06T10:30', 'America/Los_Angeles');
        const completed = action.startsWith('correct_');
        const row = { id:'original',version:completed ? 1 : 0, created_at: stamp, updated_at: completed ? time.ends_at : stamp, status:action === 'correct_held' ? 'no_show' : action === 'correct_no_show' ? 'held' : 'scheduled',time,
            message:'Fictional original appointment instructions.',host_name:'Fictional advisor',changes:[{ action:'schedule',time,at:'2026-12-05T10:00:00Z',message:'Fictional original scheduled details.' },
                ...(completed ? [{ action: action === 'correct_held' ? 'no_show' : 'held', time: null, at: time.ends_at,
                    message: 'Fictional original attendance.' }] : [])] };
        const s = window.appointmentState = { calls:[],faults:{},gates:{},release:{},receipts:{},items:action === 'schedule' ? [] : [row],older:[{ ...structuredClone(row),id:'older' }],canSchedule:!owner,newId:'new-appointment',lost:false,switched:false,operation:0 };
        s.advance = (item, version, finish = false) => {
            while (item.version < version) {
                let action = 'reschedule';
                if (item.status !== 'scheduled') {
                    item.status = item.status === 'held' ? 'no_show' : 'held';
                    action = 'correct_' + item.status;
                } else if (finish && item.version >= 10) {
                    item.status = action = 'held';
                }
                item.version++;
                item.updated_at = action === 'reschedule' ? stamp : item.time.ends_at;
                item.changes.push({ action, time: action === 'reschedule' ? item.time : null,
                    at: item.updated_at, message: `Fictional retained observation ${item.version + 1}.` });
            }
        };
        s.pause = stage => { s.gates[stage] = new Promise(resolve => { s.release[stage] = () => { delete s.gates[stage]; resolve(); }; }); };
        document.getElementById('other').onclick = () => { s.switched = true; };
        if (!owner) bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('record-drawer')).show();
        const controller = window.createAdvisingAppointments({ node,labels:JSON.parse(document.getElementById('advising-appointment-labels').textContent),request:async (url,method,body) => {
            const stage = url.endsWith('/list/') ? 'list' : 'write'; s.calls.push({ stage,url,body:structuredClone(body) });
            if (s.gates[stage]) await s.gates[stage];
            if (s.faults[stage]) throw Object.assign(new Error('Fictional private upstream diagnostic.'),{status:s.faults[stage]});
            if (stage === 'write') {
                const intent = JSON.stringify({url,body});
                if (!s.receipts[intent]) {
                    if (url.endsWith('/schedule/')) {
                        const edited = scheduledTime(body.start, body.end, body.timezone);
                        s.items.push({ ...structuredClone(row), id: body.appointment_id, time: edited, message: body.message,
                            changes: [{ action: 'schedule', time: edited, at: stamp, message: body.message }] });
                    }
                    else { const item = [...s.items,...s.older].find(item => item.id === body.appointment_id); item.version++; item.message = body.message;
                        if (body.action === 'reschedule') item.time = scheduledTime(body.start, body.end, body.timezone);
                        else item.status = body.action === 'cancel' ? 'cancelled' : body.action.replace(/^correct_/,'');
                        item.updated_at = ['held', 'no_show', 'correct_held', 'correct_no_show'].includes(body.action)
                            ? item.time.ends_at : stamp;
                        item.changes.push({ action: body.action, time: body.action === 'reschedule' ? item.time : null,
                            message: body.message, at: item.updated_at });
                    }
                    const {id, status, version} = [...s.items, ...s.older].find(item => item.id === body.appointment_id);
                    s.receipts[intent] = { id, status, version };
                }
                if (s.lost) { s.lost = false; throw Object.assign(new Error('Fictional lost accepted reply.'),{status:503}); }
                return { ...s.receipts[intent], ...s.replyOverride };
            }
            const rows = body.appointment_id ? s.items.filter(item => item.id === body.appointment_id) : (body.after ? s.older : s.items).filter(item => (item.status !== 'scheduled') === body.finished);
            const items = rows.map(item => ({...structuredClone(item),new_operation:`operation-${++s.operation}`,can_act:item.status === 'scheduled',can_reschedule:!owner && item.status === 'scheduled' && !s.cancelOnly,
                can_correct:!owner && ['held','no_show'].includes(item.status) && !s.noCorrect,cancel_only:owner || !!s.cancelOnly}));
            const paged = !body.after && !body.finished && !body.appointment_id && items.length === 1;
                if (paged) items.unshift(...Array.from({ length: 9 }, (_, i) => ({
                    ...items[0], id: 'z' + (9 - i), can_act: false, can_reschedule: false, message: 'Another booking.'
                })));
                return { finished: s.wrongFilter ? !body.finished : body.finished, after: s.wrongPage ? 'other' : body.after,
                    selected_id: s.wrongSelection ? null : body.appointment_id ?? null, student_id: s.foreignStudent ? 'other' : 'student',pursuit_id:s.foreignPursuit ? 'other' : 'pursuit',items:s.mismatch ? items.map(item => ({...item,id:'another-record'})) : items,new_id:s.newId,can_schedule:s.canSchedule,can_book:false,next_after:s.wrongNext ? 'other' : paged ? items.at(-1).id : null,timezone:'America/Los_Angeles',
                hosts:owner ? [] : [{advisor_person_id:'host-original',name:'Fictional advisor',starts_on:'2026-01-01',ends_on:null}]};
        } }).mount(document.getElementById('appointments'),'/fictional/appointments/',{student:'student',pursuit:'pursuit',owner,portal:owner,selectedAppointment:selected ? 'original' : null});
        window.appointmentEditor = controller;
    },{action,owner,selected});
    await expect(page.getByRole('button',{name:'Refresh appointments',exact:true})).toBeEnabled();
    if (action.startsWith('correct_') && !selected) await page.getByRole('button',{name:'Finished appointments',exact:true}).click();
    await page.getByRole('button',{name:names[action],exact:true}).click();
    if (['schedule','reschedule'].includes(action)) {
        await page.getByLabel('Starts at',{exact:true}).fill('2026-12-07T11:00'); await page.getByLabel('Ends at',{exact:true}).fill('2026-12-07T11:30');
    }
    await page.getByLabel('Appointment details or reason visible to the student',{exact:true}).fill('Fictional retained appointment proposal.');
    return { errors };
}
module.exports = { fixture,names };
