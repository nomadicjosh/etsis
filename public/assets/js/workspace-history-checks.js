/* Explicit, bounded support observations. No polling, payload display or browser persistence. */
'use strict';
window.createWorkspaceHistoryChecks = ({ node, request, task, openDrawer, invalidate, labels = {} }) => {
    const R = JSON.parse(document.getElementById('history-check-recovery-labels').textContent);
    const message = (key, values = {}) => R[key].replace(/\{([a-z_]+)\}/g, (_, name) => String(values[name] ?? ''));
    const fallbackLabels = {
        waitlist: 'Waitlist request',
        waitlist_components: 'Retained request, queue projection and protected history',
        waitlist_count: 'Retained requests checked',
        waitlist_help: 'Compare this request with protected queue history using a 200-event allowance. This check allocates no seat and does not verify registration eligibility, academic or financial records, notifications or archive completeness.',
        academic_credit: 'Selected academic record',
        credit_count: 'Academic sources checked',
        credit_help: 'Compare this institutional or transfer credit with its available protected source, registration and projections. This uses a 200-event allowance and makes no correction. Earlier gaps, pursuit attribution, equivalence, finances and full archive completeness need separate review.',

        recorded_progress: "Recorded degree progress",
        progress_components: "Accepted progress observation, protected history and projection",
        progress_count: "Recorded progress observations checked",
        progress_help: "Compare this saved progress observation with its protected history and projection. This check does not recalculate progress, apply current policies or certify graduation.",
        program_standing: "Program standing",
        retained_load: "Retained enrollment load",
        advisor_assignments: "Advisor assignments",
        degree_selection: "Selected degree requirements",
        advisor_components: "Retained advisor assignments and projection",
        requirement_components: "Degree selection, projection and retained definitions",
        advisors_empty: "No recorded advisor assignment observed",
        advisors_empty_help: "No advisor decision was found for this pursuit. Earlier advising remains unknown.",
        requirements_empty: "No recorded degree selection observed",
        requirements_empty_help: "No degree selection was found for this pursuit. This does not assign requirements or establish earlier history.",
        advisor_count: "Retained advisor periods checked",
        requirement_count: "Selected requirement baselines checked",
        curriculum_help: "Compare retained advisor assignments or the selected degree baseline with history, using a 200-event allowance. Current advisor eligibility and degree completion need their own reviews; this check changes neither access nor academic requirements.",
        pursuit_identity: "Program pursuit identity",
        standing_components: "Standing periods and history",
        load_components: "Retained load decision and projection",
        standing_empty: "No recorded standing observed",
        standing_empty_help: "No standing decision was found for this pursuit. Earlier standing remains unknown.",
        standing_count: "Standing periods checked",
        load_count: "Retained determinations checked",
        application: "Admissions application",
        application_components: "Application facts and history",
        intake_component: "Application intake projection",
        receipt_saved: "Business records were not changed. A restricted support receipt was recorded.",
        check_help: "Run one selected-record observation with a 200-event allowance and bounded replay. It does not repair data, approve admissions, academic or financial decisions, verify external settlement, or certify archive completeness or restore readiness.",
        history_help: "Previous results describe their recorded observation, not a continuing guarantee about the current record. No event payloads, application answers, private profile values, financial amounts or credentials are displayed.",
    };
    const text = key => labels[key] || fallbackLabels[key];
    const kinds = { waitlist: text('waitlist'), credit: text('academic_credit'), progress: text('recorded_progress'), advisors: text('advisor_assignments'), requirements: text('degree_selection'), person: R.person, student: R.student, account: R.account, application: text('application'), standing: text('program_standing'), load: text('retained_load'), primary: text('primary_position'), position: text('position'), time: text('time_entry') };
    kinds.gradpolicy = text('graduate_policy'); kinds.graduate = text('graduate_approvals');
    kinds.ssn = text('ssn');
    kinds.meetingplan = text('meeting_plan');
    const graduateKinds = ['gradpolicy', 'graduate'];
    const employmentKinds = ['primary', 'position', 'time'];
    kinds.course = text('catalog_course'); kinds.section = text('catalog_section');
    for (const kind of ['program', 'group', 'curriculum']) kinds[kind] = text(`catalog_${kind}`);
    const catalogKinds = ['course', 'section', 'program', 'group', 'curriculum'];
    const curriculumKinds = ['program', 'group', 'curriculum'];
    const statuses = Object.fromEntries(['verified', 'history_gaps', 'observed_empty', 'unverified', 'changed', 'limited']
        .map(key => [key, [R[`${key}_title`], R[`${key}_help`]]]));
    const issues = { waitlist_entry: text('waitlist_components'), journal: R.journal, identity: R.identity, account_link: R.account_link, contact: R.contact,
        addresses: R.addresses, emergency_contacts: R.emergency_contacts, education: R.education,
        unavailable: R.unavailable, student_identity: R.student_identity, academic_sources: R.academic_sources,
        account_identity: R.account_identity, balance: R.balance, postings: R.postings,
        progress_record: text('progress_components'), advisors: text('advisor_components'), requirements: text('requirement_components'), application: text('application_components'), intake: text('intake_component'), pursuit_identity: text('pursuit_identity'), standing: text('standing_components'), load_decision: text('load_components'), primary_position: text('primary_components'), position: text('position_components'), time_decision: text('time_components'), earlier_decision: text('earlier_time') };
    Object.assign(issues, { catalog_identity: text('catalog_identity'), publication: text('catalog_publication'),
        course_reference: text('course_reference'), course_binding: text('course_binding'), offering_selection: text('offering_selection') });
    Object.assign(issues, { graduate_history: text('graduate_components'), retained_reference: text('graduate_references') });
    issues.ssn_projection = text('ssn_components');
    issues.offering_reference = text('meeting_plan_offerings');
    function observation(kind, state) {
        if (kind === 'meetingplan' && state === 'observed_empty') return [text('meeting_plan_empty'), text('meeting_plan_empty_help')];
        if (kind === 'meetingplan' && state === 'limited') return [statuses.limited[0], text('meeting_plan_limit_help')];
        if (kind === 'ssn' && state === 'observed_empty') return [text('ssn_empty'), text('ssn_empty_help')];
        if (kind === 'ssn' && state === 'limited') return [statuses.limited[0], text('ssn_limit_help')];
        if (graduateKinds.includes(kind) && state === 'limited') return [statuses.limited[0], text('graduate_limit_help')];
        if (graduateKinds.includes(kind) && state === 'observed_empty') return [text('graduate_empty'), text('graduate_empty_help')];
        if (catalogKinds.includes(kind) && state === 'limited') return [statuses.limited[0], text('catalog_limit_help')];
        if (catalogKinds.includes(kind) && state === 'observed_empty') return [text('catalog_empty'), text('catalog_empty_help')];
        if (kind === 'time' && state === 'history_gaps') return [text('earlier_time'), text('earlier_time_help')];
        if (state === 'observed_empty') {
            if (kind === 'standing') return [text('standing_empty'), text('standing_empty_help')];
            if (['advisors', 'requirements'].includes(kind)) return [text(`${kind}_empty`), text(`${kind}_empty_help`)];
            if (kind === 'primary') return [text('primary_empty'), text('primary_empty_help')];
            if (kind === 'time') return [text('time_empty'), text('time_empty_help')];
        }
        return statuses[state] || statuses.unverified;
    }
    const routes = {
        person: ['person_profile', 'person_reference'], ssn: ['person_ssn', 'person_reference'],
        student: ['student_academic_inputs', 'student_reference'], credit: ['academic_credit', 'credit_reference'],
        account: ['financial_account', 'account_reference'], application: ['admissions_application', 'application_reference'],
        standing: ['student_standing', 'pursuit_reference'], load: ['enrollment_load_determination', 'determination_reference'],
        advisors: ['student_advisors', 'pursuit_reference'], requirements: ['student_degree_requirements', 'pursuit_reference'],
        progress: ['recorded_degree_progress', 'progress_record_reference'], waitlist: ['waitlist_entry', 'waitlist_reference'],
        course: ['course_publication', 'course_reference'], section: ['section_publication', 'section_reference'],
        program: ['program_publication', 'program_reference'], group: ['group_publication', 'group_reference'],
        curriculum: ['curriculum_publication', 'curriculum_reference'], meetingplan: ['section_meeting_plan', 'section_reference'],
        gradpolicy: ['graduate_registration_policy', 'policy_reference'], graduate: ['graduate_course_approvals', 'pursuit_reference'],
        primary: ['employment_primary_position', 'primary_position_reference'], position: ['employment_position', 'position_reference'],
        time: ['timesheet_decision', 'time_entry_reference'],
    };
    const validId = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const integer = (value, maximum = 2147483646) => Number.isSafeInteger(value) && value >= 0 && value <= maximum;
    const stamp = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(value)
        && Number.isFinite(Date.parse(value)) && new Date(value).toISOString().replace('.000Z', 'Z') === value;
    const validReceipt = value => value && validId(value.reference) && Object.hasOwn(statuses, value.status)
        && integer(value.events_checked, 200) && stamp(value.checked_at);
    let session = null;
    function open(kind, id, back, { onDenied = null, studentId = null } = {}) {
        if (!Object.hasOwn(kinds, kind) || !validId(id) || session && !session.beforeLeave()) return;
        session?.dispose();
        let running = false, reading = false, canRun = false, uncertain = false, acknowledged = false, acceptedStatus = null, acceptedReference = null;
        let view = { after: null, stack: [] };
        const result = node('section', { 'aria-label': R.result, class: 'mb-4 text-break' });
        const history = node('section', { 'aria-label': R.history, class: 'text-break' });
        session = window.createRegistrationChangeSession({ node, request, task: run => task(run), open: () => openDrawer(R.title, kinds[kind].toUpperCase(), { studentId }),
            clear: () => { result.replaceChildren(); history.replaceChildren(); view = null; },
            onDenied: () => {
                invalidate?.(s.root, { retiredTitle: R.title });
                onDenied?.();
                if (!back) return;
                const control = node('button', { type: 'button', class: 'btn btn-outline-primary' }, R.back);
                control.addEventListener('click', event => { if (control.isConnected && window.privateWorkflowActive(control)) task(back, event.currentTarget); });
                s.root.append(control);
            },
        }, R.title);
        const s = session, base = `/sis/history-checks/${kind}/${id}/`;
        const controls = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' });
        const paging = node('div', { class: 'd-flex gap-2 flex-wrap' });
        const run = s.button(R.run, execute);
        const refresh = s.button(R.refresh, () => { if (!running) return load({ after: null, stack: [] }); });
        const retry = s.button(R.retry, () => { if (!running) return load(view); }); retry.hidden = true;
        controls.append(run, refresh);
        if (back) controls.append(s.button(R.back, () => { s.dispose(); return back(); }));
        s.root.append(node('h3', { class: 'h5 text-break', tabindex: '-1' }, kinds[kind]),
            node('p', {}, text(kind === 'meetingplan' ? 'meeting_plan_help' : graduateKinds.includes(kind) ? 'graduate_help' : curriculumKinds.includes(kind) ? 'catalog_curriculum_help' : catalogKinds.includes(kind) ? 'catalog_help' : employmentKinds.includes(kind) ? 'hr_help' :
                kind === 'ssn' ? 'ssn_help' : kind === 'waitlist' ? 'waitlist_help' : kind === 'credit' ? 'credit_help' : kind === 'progress' ? 'progress_help' : ['advisors', 'requirements'].includes(kind) ? 'curriculum_help' : 'check_help')),
            node('p', { class: 'form-text' }, text(employmentKinds.includes(kind) ? 'hr_history_help' : 'history_help')),
            controls, s.status, retry, result, history, paging);
        function sync() {
            run.disabled = running || reading || !canRun; refresh.disabled = running;
            run.textContent = uncertain ? R.new_run : R.run;
            for (const control of paging.querySelectorAll('button')) control.disabled = running || reading;
        }
        const validResult = data => data && data.event_limit === 200 && validReceipt(data.receipt) && data.result
            && data.result.status === data.receipt.status && data.result.events_checked === data.receipt.events_checked
            && data.result.scope === routes[kind][0] && data.result[routes[kind][1]] === id && data.result.records_changed === false
            && Array.isArray(data.result.issues) && data.result.issues.length <= 50 && data.result.issues.every(issue => typeof issue === 'string' && issue.length <= 100)
            && ['records_checked', 'position', 'current_records', 'expected_postings', 'publications_checked', 'current_meetings_checked']
                .every(key => data.result[key] == null || integer(data.result[key]));
        function present(data) {
            const check = data.result, receipt = data.receipt, [title, description] = observation(kind, check.status);
            result.replaceChildren(node('h3', { class: 'h5', tabindex: '-1' }, title), node('p', {}, description),
                node('p', {}, message('reference', { reference: receipt.reference })),
                node('p', {}, message('observed_events', { time: receipt.checked_at, events: check.events_checked, limit: data.event_limit })));
            if (check.records_checked != null) result.append(node('p', {}, message('count', {
                label: text(graduateKinds.includes(kind) ? 'graduate_count' : catalogKinds.includes(kind) ? 'catalog_count' : employmentKinds.includes(kind) ? 'hr_count' : kind === 'waitlist' ? 'waitlist_count' : kind === 'credit' ? 'credit_count' : kind === 'standing' ? 'standing_count' : kind === 'advisors' ? 'advisor_count' : kind === 'requirements' ? 'requirement_count' : kind === 'progress' ? 'progress_count' : 'load_count'), count: check.records_checked })));
            for (const key of ['position', 'current_records', 'expected_postings']) if (check[key] != null) result.append(node('p', {}, message(key, { count: check[key] })));
            if (kind === 'meetingplan') for (const [key, label] of [['publications_checked', 'meeting_plan_publications'], ['current_meetings_checked', 'meeting_plan_meetings']])
                if (check[key] != null) result.append(node('p', {}, message('count', { label: text(label), count: check[key] })));
            const components = check.issues.filter(key => Object.hasOwn(issues, key) || kind === 'meetingplan' && key === 'projection').map(key =>
                kind === 'meetingplan' && ['identity', 'projection'].includes(key) ? text(`meeting_plan_${key}`)
                    : key === 'identity' && employmentKinds.includes(kind) ? text('hr_identity') : issues[key]);
            if (components.length) result.append(node('p', {}, message('components', { components: components.join(', ') })));
        }
        async function execute() {
            if (!s.live() || running || reading || !canRun) return;
            const turn = s.next(); if (turn === null) return;
            running = true; canRun = false; acknowledged = false; uncertain = false; retry.hidden = true; sync(); result.replaceChildren(); s.announce(R.running);
            try {
                const data = await request(base + 'run/', 'POST', {});
                if (!s.current(turn)) return;
                if (!validResult(data)) { s.deny(); return; }
                present(data); acceptedStatus = data.result.status; acceptedReference = data.receipt.reference; acknowledged = true; running = false;
                await load({ after: null, stack: [] }, true);
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) { s.deny(); return; }
                uncertain = ![400, 409, 410, 422].includes(error.status); running = false; sync();
                s.announce(uncertain ? R.unknown : R.refused, true);
            }
        }
        async function load(next, afterRun = false) {
            if (!s.live() || running) return;
            const turn = s.next(); if (turn === null) return;
            view = structuredClone(next); reading = true; retry.hidden = true; history.replaceChildren(); history.setAttribute('aria-busy', 'true'); paging.replaceChildren(); sync(); s.announce(R.loading);
            try {
                const page = await request(base + 'history/', 'POST', { after: next.after });
                if (!s.current(turn)) return;
                if (!page || !Array.isArray(page.items) || page.items.length > 10 || !page.items.every((row, i) => validReceipt(row)
                    && (i ? row.reference < page.items[i - 1].reference : !next.after || row.reference < next.after))
                    || !(page.next_after === null || page.items.length === 10 && page.next_after === page.items.at(-1).reference)) { s.deny(); return; }
                const cleared = next.after === null && acceptedReference && !page.items.some(row => row.reference === acceptedReference);
                if (cleared) {
                    result.replaceChildren(); acknowledged = false; acceptedStatus = acceptedReference = null;
                }
                history.replaceChildren(node('h3', { class: 'h5', tabindex: '-1' }, R.previous_title));
                for (const item of page.items) history.append(node('article', { class: 'border rounded bg-white p-3 mb-3 text-break' },
                    node('h4', { class: 'h6' }, observation(kind, item.status)[0]), node('p', {}, message('previous_events', { time: item.checked_at, events: item.events_checked })),
                    node('p', {}, message('reference', { reference: item.reference }))));
                if (!page.items.length) history.append(node('p', {}, R.empty));
                if (next.stack.length) paging.append(s.button(R.previous, () => load({ after: next.stack.at(-1), stack: next.stack.slice(0, -1) })));
                if (page.next_after && next.stack.length < 49) paging.append(s.button(R.older, () => load({ after: page.next_after, stack: [...next.stack, next.after] })));
                if (next.after === null) canRun = true;
                reading = false; history.setAttribute('aria-busy', 'false'); sync(); s.announce(uncertain ? R.observed : cleared ? R.outside : page.next_after && next.stack.length >= 49 ? R.limit
                    : afterRun && acknowledged ? `${observation(kind, acceptedStatus)[0]}. ${text('receipt_saved')}` : '');
                if (afterRun) result.querySelector('h3')?.focus({ preventScroll: true });
                else if (next.after || next.stack.length) history.querySelector('h3').focus({ preventScroll: true });
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) { s.deny(); return; }
                reading = false; history.setAttribute('aria-busy', 'false'); canRun = false; retry.hidden = false; sync(); s.announce(acknowledged ? R.known_read_failed : R.read_failed, true);
            }
        }
        sync(); s.begin(() => load(view));
        return s.root;
    }
    function publicationAction(kind, id, reopen, beforeOpen = null) {
        const trigger = node('button', { type: 'button', class: 'btn btn-outline-primary',
            'data-publication-check': kind, onclick: event => task(async () => {
                beforeOpen?.();
                await open(kind, id, async () => {
                    await reopen();
                    document.querySelector(`[data-publication-check="${kind}"]`)?.focus();
                });
            }, event.currentTarget) }, text(`check_${kind}`));
        if (!trigger.querySelector('.bi')) trigger.prepend(node('i', {
            class: 'bi bi-shield-check me-2', 'aria-hidden': 'true',
        }));
        return trigger;
    }
    return { open, publicationAction };
};
