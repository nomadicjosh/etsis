/* Owned academic facts and working scores recover independently; private results stay in memory. */
(() => {
    'use strict';
    const text = value => typeof value === 'string' && value.length <= 2000;
    const quantity = value => value === null || Number.isSafeInteger(value) && value >= 0;
    function validScores(data) {
        return data && Array.isArray(data.items) && data.items.length <= 500 && data.summary && ['points', 'weighted', 'category'].includes(data.summary.mode)
            && quantity(data.summary.percent_hundredths) && quantity(data.summary.coverage_hundredths) && Number.isSafeInteger(data.summary.pending) && data.summary.pending >= 0
            && (data.summary.categories === undefined || Array.isArray(data.summary.categories) && data.summary.categories.length <= 100
                && data.summary.categories.every(item => item && text(item.title) && quantity(item.percent_hundredths)
                    && quantity(item.coverage_hundredths) && quantity(item.weight_hundredths)
                    && Number.isSafeInteger(item.graded) && item.graded >= 0 && Number.isSafeInteger(item.assignments) && item.assignments >= 0))
            && data.items.every(item => item && text(item.title) && quantity(item.earned_hundredths) && Number.isSafeInteger(item.possible_hundredths) && item.possible_hundredths >= 0);
    }
    function scoreContent({ node, labels: t, table, calculation }, data) {
        const assignments = data.items.length ? table(
            [t.assignment, t.earned, t.possible, t.calculation],
            data.items.map(item => [item.title, item.earned_hundredths === null ? t.not_graded : item.earned_hundredths / 100,
                item.possible_hundredths === 0 ? t.bonus_only : item.possible_hundredths / 100, calculation.assignmentLabel(item)]),
            t.scores_table,
        ) : node('div', {}, node('h3', {}, t.scores_empty), node('p', {}, t.scores_empty_help));
        return [calculation.panel(data.summary, 3), assignments];
    }

    window.mountStudentSectionCoursework = async function (ui, container, section, { navigation = true, focus = false } = {}) {
        const { node, labels: t, request, active } = ui;
        const output = node('div');
        const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite', class: 'form-text' });
        const current = () => active() && output.isConnected && container.contains(output) && window.privateWorkflowActive(output);
        const returnHint = /^#timetable-([0-7][0-9A-HJKMNP-TV-Z]{25})-(\d{4}-\d{2}-\d{2})-(week|month)$/.exec(location.hash);
        const timetable = node('a', { href: '/portal/timetable/' }, t.scores_back_timetable);
        const actions = node('div', { class: 'd-flex flex-wrap gap-3' },
            timetable,
            node('a', { href: '/portal/student/grades/' }, t.scores_open_grades));
        container.replaceChildren(...(navigation ? [actions] : []), output);
        let busy = false;
        async function load(focus = false) {
            if (!current() || busy) return;
            busy = true;
            timetable.href = '/portal/timetable/';
            status.setAttribute('role', 'status');
            status.textContent = t.scores_loading;
            output.replaceChildren(status);
            if (focus) status.focus();
            const button = label => node('button', { class: 'btn campus-button-outline', type: 'button',
                onclick: () => void load(true) }, label);
            const deny = () => { throw Object.assign(new Error(), { status: 403 }); };
            try {
                if (typeof section !== 'string' || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(section)) deny();
                const result = await request(`/portal/api/coursework/${section}/`);
                if (!current()) return;
                if (result?.section_id !== section || !text(result.course_code) || !text(result.section_code)
                    || !result.course_code || !result.section_code || !validScores(result)
                    || result.summary.mode === 'category' && !Array.isArray(result.summary.categories)) deny();
                const title = node('h2', { class: 'h5 text-break mt-3', tabindex: '-1' },
                    `${result.course_code} · ${result.section_code}`);
                if (navigation && returnHint) timetable.href = `/portal/timetable/#class-${section}-${returnHint[1]}-${returnHint[2]}-${returnHint[3]}`;
                const restoreFocus = focus && document.activeElement === status;
                output.replaceChildren(title, ...scoreContent(ui, result), button(t.scores_refresh_section));
                if (restoreFocus) title.focus();
            } catch (error) {
                if (!current()) return;
                const denied = [401, 403, 404].includes(error.status);
                status.setAttribute('role', 'alert');
                status.textContent = denied ? t.scores_section_denied : t.scores_failed;
                if (!denied) output.append(button(t.retry_scores));
                status.focus();
            } finally { busy = false; }
        }
        await load(focus);
    };
    window.createStudentGradesWorkspace = ({ node, request, labels: t, table, calculation, describe, openDialog, neutralDialog,
        refreshContext, active = () => true }) => ({
        mount(container, initial) {
            const root = node('section', { class: 'student-grades-workspace', 'aria-label': t.title }), body = node('div');
            const status = () => node('p', { role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true', tabindex: '-1', class: 'form-text text-break' });
            const message = status();
            let disposed = false, contextJob = null, generation = 0, owners = [], scores = null;
            let returnHint = /^#credit-([0-7][0-9A-HJKMNP-TV-Z]{25})$/.exec(window.location.hash);
            const live = () => !disposed && active() && window.privateWorkflowActive(root) && !root.closest('[hidden], [inert]');
            const say = (target, value, alert = false) => { target.textContent = value; target.setAttribute('role', alert ? 'alert' : 'status'); if (alert) target.focus({ preventScroll: true }); };
            const button = (label, run) => {
                const control = node('button', { type: 'button', class: 'btn campus-button-outline mw-100 text-wrap' }, label);
                control.addEventListener('click', () => {
                    if (!live() || !control.isConnected || control.disabled || control.closest('[hidden], [inert]')) return;
                    Promise.resolve().then(run).catch(() => { if (live()) say(message, t.context_failed, true); });
                }); return control;
            };
            const refresh = button(t.refresh, reload), retryContext = button(t.retry_context, reload); retryContext.hidden = true;
            root.append(refresh, message, retryContext, body); container.append(root);
            const id = value => typeof value === 'string' && /^[0-9A-HJKMNP-TV-Z]{26}$/i.test(value);
            const key = owner => owner.student.id;
            function focusResult(output, loading) {
                if (document.activeElement !== loading) return;
                const destination = output.querySelector('[tabindex="0"]') || output;
                if (destination === output) destination.tabIndex = -1;
                destination.focus({ preventScroll: true });
            }
            function validContext(data) {
                return data && Array.isArray(data.students) && data.students.length <= 20 && Array.isArray(data.restrictions) && data.restrictions.length <= 50
                    && new Set(data.students.map(student => student?.id)).size === data.students.length
                    && data.students.every(student => student && id(student.id) && Array.isArray(student.enrollments) && student.enrollments.length <= 100
                        && student.enrollments.every(item => item && id(item.section_id) && text(item.course_code) && text(item.section_code) && typeof item.status === 'string'))
                    && data.restrictions.every(item => item && text(item.code) && typeof item.starts_on === 'string' && (item.ends_on == null || typeof item.ends_on === 'string'));
            }
            function validRecord(data) {
                return data && Array.isArray(data.items) && data.items.length <= 1000 && data.items.every(item => item && text(item.course_code) && text(item.course_title)
                    && quantity(item.attempted_milli) && quantity(item.completed_milli) && (item.grade_code === null || text(item.grade_code)));
            }
            function discardOwners() { generation++; for (const owner of owners) owner.job = null; owners = []; body.replaceChildren(); }
            function consumeReturn() {
                const hint = returnHint;
                returnHint = null;
                if (!hint || window.location.hash !== hint[0]) return false;
                window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);
                return true;
            }
            function restoreRecordPosition() {
                if (!returnHint || owners.some(owner => !owner.recordReady) || !consumeReturn()) return false;
                const targets = owners.flatMap(owner => owner.returnTargets);
                let target = targets[0];
                if (targets.length !== 1) {
                    target = node('p', { class: 'alert alert-info', role: 'status', tabindex: '-1' }, t.record_return_missing);
                    body.prepend(target);
                }
                const focused = document.activeElement;
                if (focused === document.body || focused === message || owners.some(owner => focused === owner.status)) target.focus();
                return true;
            }
            function closeScores(context = scores, clear = true) {
                if (!context) return;
                if (scores === context) scores = null;
                context.job = null;
                context.surface?.removeEventListener('shown.bs.modal', context.shown);
                context.surface?.removeEventListener('hidden.bs.modal', context.closed);
                context.surface?.removeEventListener('close', context.closed);
                if (clear) {
                    if (context.host.isConnected) neutralDialog?.(t.scores_neutral);
                    context.host.replaceChildren();
                }
            }
            function deny(context = scores) {
                consumeReturn();
                contextJob = null; discardOwners(); refresh.disabled = false; retryContext.hidden = true;
                say(message, t.denied, !context?.host.isConnected);
                if (context?.host.isConnected && window.privateWorkflowActive(context.host)) {
                    closeScores(context); const denied = status(); context.host.append(denied); neutralDialog?.(t.scores_neutral); say(denied, t.denied, true);
                } else closeScores(context);
            }
            async function reload() {
                if (!live() || contextJob) return;
                closeScores(); discardOwners();
                const job = {}; contextJob = job; refresh.disabled = true; retryContext.hidden = true; say(message, t.context_loading);
                try {
                    const data = await refreshContext();
                    if (!live()) { exit(); return; }
                    if (contextJob !== job) return;
                    if (!validContext(data)) { deny(); return; }
                    render(data); say(message, '');
                } catch (error) {
                    if (!live()) { exit(); return; }
                    if (contextJob !== job) return;
                    if ([401, 403, 404].includes(error.status)) deny(); else { retryContext.hidden = false; say(message, t.context_failed, true); }
                } finally { if (contextJob === job) { contextJob = null; refresh.disabled = false; } }
            }
            function render(data) {
                if (!live()) return;
                discardOwners();
                if (!data.students.length) {
                    body.append(node('h2', {}, t.no_student), node('p', {}, t.no_student_help));
                    restoreRecordPosition(); return;
                }
                const today = new Date().toISOString().slice(0, 10);
                const restrictions = data.restrictions.filter(item => item.starts_on <= today && (!item.ends_on || item.ends_on >= today));
                for (const student of data.students) {
                    const meta = describe(student), output = node('div'), recordStatus = status();
                    const owner = { student, output, status: recordStatus, job: null, ticket: generation, enrolled: [],
                        recordReady: false, returnTargets: [] };
                    owner.retry = button(t.retry_record, () => readRecord(owner)); owner.retry.hidden = true;
                    const box = node('section', { class: 'surface portal-progress-card mb-4' }, node('h2', {}, meta.title),
                        node('p', { class: 'campus-muted' }, `${Number(student.active) ? t.active : t.inactive} · ${t.entry_term} ${meta.term}`),
                        node('p', { class: 'campus-muted' }, t.gpa_help, node('a', { href: '/portal/student/progress/' }, t.progress)),
                        restrictions.length ? node('div', { class: 'alert alert-warning' }, t.restrictions, node('ul', {}, ...restrictions.map(item => node('li', {}, item.code)))) : node('p', { class: 'campus-muted' }, t.no_restrictions),
                        recordStatus, owner.retry, output);
                    body.append(box); owners.push(owner);
                    const seen = new Set();
                    for (const item of student.enrollments) {
                        if (!['A', 'N'].includes(item.status) || seen.has(item.section_id)) continue;
                        seen.add(item.section_id); owner.enrolled.push(item);
                    }
                    if (owner.enrolled.length) body.append(node('section', { class: 'portal-progress-card mb-4' }, node('h2', {}, t.coursework),
                        ...owner.enrolled.map(item => button(t.scores_button.replace('{course}', item.course_code).replace('{section}', item.section_code), () => showScores(owner, item)))));
                    void readRecord(owner);
                }
            }
            function ownerCurrent(owner) {
                if (!live()) { exit(); return false; }
                return owners.includes(owner) && owner.ticket === generation;
            }
            async function readRecord(owner) {
                if (!ownerCurrent(owner) || owner.job) return;
                const retryFocused = document.activeElement === owner.retry;
                const job = {}; owner.job = job; owner.retry.hidden = true; owner.output.replaceChildren(); say(owner.status, t.record_loading);
                if (retryFocused) owner.status.focus({ preventScroll: true });
                try {
                    const data = await request(`/portal/api/students/${key(owner)}/transcript/`);
                    if (!ownerCurrent(owner) || owner.job !== job) return;
                    if (!validRecord(data)) { deny(); return; }
                    owner.returnTargets = [];
                    owner.output.replaceChildren(data.items.length ? table([t.course, t.course_title, t.attempted, t.earned_credits, t.grade], data.items.map(item => [
                        recordCode(owner, item), item.course_title, item.attempted_milli === null ? t.unknown : item.attempted_milli / 1000,
                        item.completed_milli === null ? t.unknown : item.completed_milli / 1000, item.grade_code || t.not_graded,
                    ]), t.record_title) : node('p', { role: 'status' }, t.record_empty));
                    owner.recordReady = true; say(owner.status, '');
                    if (!restoreRecordPosition() && !returnHint) focusResult(owner.output, owner.status);
                } catch (error) {
                    if (!ownerCurrent(owner) || owner.job !== job) return;
                    if ([401, 403, 404].includes(error.status)) deny(); else { owner.retry.hidden = false; say(owner.status, t.record_failed, true); }
                } finally { if (owner.job === job) owner.job = null; }
            }
            function recordCode(owner, item) {
                if (!returnHint || item.id !== returnHint[1]) return item.course_code;
                const target = node('span', { tabindex: '-1' }, item.course_code);
                owner.returnTargets.push(target);
                return target;
            }
            function showScores(owner, item) {
                if (!ownerCurrent(owner) || !owner.enrolled.includes(item)) return;
                if (scores?.host.isConnected) return;
                closeScores();
                const host = node('section', { class: 'student-score-reader' }), output = node('div'), scoreStatus = status();
                const context = { owner, item, host, output, status: scoreStatus, job: null, surface: null, closed: null, shown: null, started: false };
                context.retry = button(t.retry_scores, () => readScores(context)); context.retry.hidden = true;
                host.append(scoreStatus, context.retry, output);
                openDialog(t.scores_title.replace('{course}', item.course_code), host); scores = context;
                context.surface = host.closest('dialog, .modal'); context.ready = !context.surface?.matches('.modal');
                context.closed = () => closeScores(context); context.shown = () => { context.ready = true; startScores(context); };
                context.surface?.addEventListener('shown.bs.modal', context.shown);
                context.surface?.addEventListener('hidden.bs.modal', context.closed); context.surface?.addEventListener('close', context.closed);
                requestAnimationFrame(() => startScores(context));
            }
            function startScores(context) {
                if (!context.host.isConnected) { closeScores(context); return; }
                if (!context.ready || context.started || !scoreCurrent(context)) return;
                context.started = true; void readScores(context);
            }
            function scoreCurrent(context) { return ownerCurrent(context.owner) && scores === context && context.host.isConnected && window.privateWorkflowActive(context.host); }
            async function readScores(context) {
                if (!scoreCurrent(context) || context.job) return;
                const retryFocused = document.activeElement === context.retry;
                const job = {}; context.job = job; context.retry.hidden = true; context.output.replaceChildren(); say(context.status, t.scores_loading);
                if (retryFocused) context.status.focus({ preventScroll: true });
                try {
                    const data = await request(`/portal/api/students/${key(context.owner)}/sections/${context.item.section_id}/scores/`);
                    if (!scoreCurrent(context) || context.job !== job) return;
                    if (!validScores(data)) { deny(context); return; }
                    context.output.replaceChildren(...scoreContent({ node, labels: t, table, calculation }, data)); say(context.status, ''); focusResult(context.output, context.status);
                } catch (error) {
                    if (!scoreCurrent(context) || context.job !== job) return;
                    if ([401, 403, 404].includes(error.status)) deny(context); else { context.retry.hidden = false; say(context.status, t.scores_failed, true); }
                } finally { if (context.job === job) context.job = null; }
            }
            function exit() {
                if (disposed) return;
                disposed = true; contextJob = null; closeScores(); discardOwners(); root.replaceChildren(); observer.disconnect(); window.removeEventListener('pagehide', leaving);
            }
            const observer = new MutationObserver(() => {
                if (!live()) { exit(); return; }
                if (scores) {
                    if (!scores.host.isConnected || scores.started && !window.privateWorkflowActive(scores.host)) closeScores();
                    else if (!scores.started) startScores(scores);
                }
            });
            observer.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'open', 'hidden', 'inert'] });
            const leaving = () => { if (scores) neutralDialog?.(t.scores_neutral); exit(); };
            window.addEventListener('pagehide', leaving);
            requestAnimationFrame(() => { if (!live()) exit(); else if (!validContext(initial)) deny(); else render(initial); });
            return {};
        },
    });
})();
