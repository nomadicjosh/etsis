'use strict';
const path = require('node:path');
const labels = require('./admission-labels.cjs');
async function fixture(page, options = {}) {
    await page.route('**/fictional-load/', route => route.fulfill({ contentType: 'text/html', body: '<!doctype html><html lang="en"><head><title>Fictional enrollment load</title></head><body class="campus-site"><main class="container py-4"><h1>Fictional program progress</h1><div id="load-host"></div></main></body></html>' }));
    await page.goto('/fictional-load/');
    for (const file of ['vendor/bootstrap.min.css', 'css/portal.css']) await page.addStyleTag({ path: path.resolve('public/assets', file) });
    await page.addStyleTag({ path: path.resolve('public/themes', options.theme || 'campus-harbor', 'public/css/theme.css') });
    for (const name of ['enrollment-load-labels', 'workflow-recovery-labels']) await labels(page, name);
    for (const file of ['private-workflow-actions.js', 'academic-decision-controls.js', 'private-decision-controls.js', 'enrollment-load-evidence.js', 'enrollment-load.js']) await page.addScriptTag({ path: path.resolve('public/assets/js', file) });
    const errors = []; page.on('pageerror', error => errors.push(error.message));
    await page.evaluate(options => {
        const node = (tag, attrs = {}, ...children) => {
            const element = document.createElement(tag);
            for (const [key, value] of Object.entries(attrs)) {
                if (key.startsWith('on')) element.addEventListener(key.slice(2), value);
                else if (['hidden', 'disabled', 'required', 'value'].includes(key)) element[key] = value;
                else element.setAttribute(key, value);
            }
            element.append(...children.flat(Infinity).filter(value => value !== null && value !== undefined)); return element;
        };
        const id = n => String(n).padStart(26, '0');
        const term = n => ({ id: id(n), code: n === 5 ? '26/FA' : '27/SP', starts_on: '2026-08-01', ends_on: '2026-12-31' });
        const policy = { source: 'global', version_id: id(80), basis: 'current_policy', publication_version: 1, published_at: '2026-08-01T10:00:00Z',
            definition: { bands: [{ code: 'PART', label: 'Fictional part time', min_credits_milli: 0 }, { code: 'FULL', label: 'Fictional full time', min_credits_milli: 3000 }] } };
        const program = { code: 'FICT', title: 'Fictional computing <b>original</b>' };
        const s = window.loadState = { calls: [], faults: {}, gates: {}, release: {}, active: true, damage: null, status: 'ready',
            credits: 3000, many: null, sequence: 100, receipts: {}, lost: false, denied: 0, accepted: 0, pauses: {} };
        s.pause = stage => { s.gates[stage] = new Promise(resolve => { s.release[stage] = resolve; }); };
        const request = async (url, method, body) => {
            const stage = url.split('/').filter(Boolean).at(-1), fault = s.faults[stage], gate = s.gates[stage]; delete s.faults[stage];
            s.calls.push({ stage, body: structuredClone(body), url });
            let data;
            if (stage === 'terms') {
                const item = term(s.many === stage ? ++s.sequence : body.after ? 8 : 5);
                data = { student_id: id(1), pursuit_id: id(2), search: body.search, after: body.after, for_records: !!body.for_records,
                    items: [item], next_after: s.many === stage || !body.after ? item.id : null };
            }
            else if (stage === 'review') {
                const incomplete = ['needs_review', 'limited'].includes(s.status), empty = s.status === 'not_registered';
                const day = s.pastTerm ? '2027-01-01' : '2026-08-10';
                data = { status: s.status, student_id: id(1), pursuit_id: id(2), term: term(Number(body.term_id)),
                    term_timing: s.pastTerm ? 'past' : 'current', reviewed_at: day + 'T23:30:00-07:00', reviewed_on: day,
                    basis: 'active_registered_credits', official: false, program, policy,
                    enrollment_count: empty || s.status === 'limited' ? 0 : 1,
                    credits_milli: incomplete ? null : empty ? 0 : s.credits,
                    classification: incomplete || empty ? null : { ...policy.definition.bands[s.credits >= 3000 ? 1 : 0] },
                    items: empty || s.status === 'limited' ? [] : [{ course_code: 'FICT.101', course_title: 'Fictional course', credits_milli: incomplete ? null : s.credits }] };
            } else if (stage === 'determinations') data = { student_id: id(1), pursuit_id: id(2),
                term_id: body.term_id, after: body.after, items: [{ ...(options.staff ? { id: id(70) } : {}), term: term(Number(body.term_id)), program, policy,
                credits_milli: 3000, classification: { ...policy.definition.bands[1] }, enrollment_count: 1, as_of_date: '2026-08-10', recorded_at: '2026-08-10T10:00:00Z' }],
                next_after: s.many === stage ? id(++s.sequence) : body.after ? null : id(71) };
            else if (url.endsWith('/receipts/' + id(70) + '/')) data = {
                status: 'recorded', operation_id: id(70),
                item: { id: id(70), term: term(5), program, policy, credits_milli: 3000,
                    classification: { ...policy.definition.bands[1] }, enrollment_count: 1,
                    as_of_date: '2026-08-10', recorded_at: '2026-08-10T10:00:00Z' },
            };
            else if (stage === 'policy-choices') data = { student_id: id(1), pursuit_id: id(2), cursor: body.cursor, source: body.source, items: [{ version_id: id(80), publication_version: 1,
                published_at: policy.published_at, definition: policy.definition }], next_cursor: s.many === stage ? `opaque+${++s.sequence}/load==` : body.cursor ? null : 'opaque+retained/load==' };
            else if (stage === 'record-review') data = { ...body, operation_id: id(++s.sequence), revision: 'a'.repeat(64), review_token: 'fictional-load-proof',
                reason: body.reason.trim(), result: { term: term(Number(body.term_id)), program,
                    policy: body.policy_selection ? { ...policy, ...body.policy_selection, basis: 'selected_publication' } : policy,
                    as_of_date: '2026-08-10', credits_milli: 3000,
                    enrollment_count: 1, classification: { ...policy.definition.bands[1] }, items: [{ course_code: 'FICT.101', course_title: 'Fictional course', credits_milli: 3000 }] } };
            else if (stage === 'record-confirm') {
                if (!s.receipts[body.operation_id]) { s.accepted++; s.receipts[body.operation_id] = { status: 'recorded', operation_id: body.operation_id }; }
                data = s.receipts[body.operation_id];
                if (s.lost) { s.lost = false; throw Object.assign(new Error('Fictional lost accepted reply.'), { status: 503 }); }
            }
            data = structuredClone(data);
            if (s.damage?.stage === stage) {
                if (s.damage.key === 'cycle') data.next_after = body.after;
                else if (s.damage.key === 'wrongStudent') data.student_id = id(998);
                else if (s.damage.key === 'wrongSearch') data.search = 'OTHER';
                else if (s.damage.key === 'wrongMode') data.for_records = !data.for_records;
                else if (s.damage.key === 'wrongLast') data.next_after = id(997);
                else if (s.damage.key === 'wrongCursor') data.cursor = 'other';
                else if (s.damage.key === 'wrongDates') data.term.ends_on = '2026-12-30';
                else if (s.damage.key === 'historyTerm') data.term_id = id(999);
                else if (s.damage.key === 'historyAfter') data.after = id(999);
                else if (s.damage.key === 'wrongTerm') data.term.id = id(999);
                else if (s.damage.key === 'wrongPursuit') data.pursuit_id = id(999);
                else if (s.damage.key === 'wrongTiming') data.term_timing = 'past';
                else if (s.damage.key === 'wrongBand') data.classification.code = 'PART';
                else if (s.damage.key === 'wrongMinimum') data.classification.min_credits_milli++;
                else if (s.damage.key === 'wrongLabel') data.classification.label = 'Other label';
                else if (s.damage.key === 'wrongCount') data.enrollment_count++;
                else if (s.damage.key === 'missingBands') delete data.policy.definition;
                else if (s.damage.key === 'noPolicy') {
                    data.policy = { source: 'not_configured', version_id: null, definition: null };
                    data.classification = null;
                }
                else if (s.damage.key === 'total') data.credits_milli = 9999;
                else if (s.damage.key === 'classifiedUnknown') data.classification = { label: 'Fictional unsafe partial' };
                else if (s.damage.key === 'policy') data.items[0].policy.definition.bands = [];
                else if (s.damage.key === 'scope') data.source = body.source === 'global' ? 'program' : 'global';
                else if (s.damage.key === 'receipt') data.operation_id = id(999);
                else if (s.damage.key === 'recordTotal') data.result.credits_milli++;
                else if (s.damage.key === 'recordCount') data.result.enrollment_count++;
                else if (s.damage.key === 'recordDate') data.result.as_of_date = '2026-07-31';
                else if (s.damage.key === 'recordPolicy') data.result.policy.version_id = id(999);
                else if (s.damage.key === 'recordCode') data.result.classification.code = 'PART';
                else if (s.damage.key === 'recordMinimum') data.result.classification.min_credits_milli = 2999;
                else if (s.damage.key === 'historyCode') data.items[0].classification.code = 'PART';
                else if (s.damage.key === 'historyMinimum') data.items[0].classification.min_credits_milli = 2999;
                else if (s.damage.key === 'recordClassification') data.result.classification.label = 'Fictional part time';
            }
            if (gate) await gate;
            if (fault) throw Object.assign(new Error('Fictional private upstream details.'), { status: fault });
            return data;
        };
        const host = document.getElementById('load-host');
        window.loadMount = () => window.createEnrollmentLoadReview({ node, request, task: run => Promise.resolve().then(run), isCurrent: () => s.active,
            onDenied: () => { s.denied++; host.replaceChildren(node('p', { role: 'alert' }, 'Fictional parent private details cleared.')); }
        })(host, `/fictional/students/${id(1)}/programs/${id(2)}/load/`, { canDetermine: options.staff, canSelectPolicy: options.staff });
        window.loadRoot = loadMount();
    }, options);
    return { errors };
}
module.exports = { fixture };
