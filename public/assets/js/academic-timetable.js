/* Owner-only published class times. Private reads recover in place and reject obsolete work. */
window.createAcademicTimetable = function (ui) {
    'use strict';
    const { node, request, task, table, labels } = ui;
    const t = labels.workspace, base = '/portal/api/timetable/';
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = value => typeof value === 'string' && value.length <= 2000;
    const dateCode = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
        && Number.isFinite(Date.parse(value + 'T12:00:00Z')) && new Date(value + 'T12:00:00Z').toISOString().slice(0, 10) === value;
    const instant = value => typeof value === 'string' && value.length <= 50
        && /^\d{4}-\d{2}-\d{2}T(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/.test(value)
        && dateCode(value.slice(0, 10)) && Number.isFinite(Date.parse(value));
    const count = value => Number.isSafeInteger(value) && value >= 0;
    const zone = value => { try { return typeof value === 'string' && new Intl.DateTimeFormat(undefined, { timeZone: value }).resolvedOptions().timeZone.length > 0; } catch { return false; } };
    const validTerm = value => value && id(value.id) && text(value.code) && dateCode(value.starts_on) && dateCode(value.ends_on) && value.starts_on <= value.ends_on;
    const label = date => new Date(`${date}T12:00:00Z`).toLocaleDateString(undefined, { timeZone: 'UTC', weekday: 'long', month: 'short', day: 'numeric', year: 'numeric' });
    const role = item => item.learning && item.teaching ? t.both : item.teaching ? t.teaching : t.learning;
    function bounds(date, view) {
        const start = new Date(date + 'T12:00:00Z');
        if (view === 'month') start.setUTCDate(1); else start.setUTCDate(start.getUTCDate() - (start.getUTCDay() + 6) % 7);
        const next = new Date(start);
        if (view === 'month') next.setUTCMonth(next.getUTCMonth() + 1); else next.setUTCDate(next.getUTCDate() + 7);
        const end = new Date(next); end.setUTCDate(end.getUTCDate() - 1);
        return { from: start.toISOString().slice(0, 10), through: end.toISOString().slice(0, 10) };
    }
    function mount(container) {
        const root = node('div', { class: 'academic-timetable' }); container.append(root);
        const hint = /^#class-([0-7][0-9A-HJKMNP-TV-Z]{25})-([0-7][0-9A-HJKMNP-TV-Z]{25})-(\d{4}-\d{2}-\d{2})-(week|month)(?:-([0-7][0-9A-HJKMNP-TV-Z]{25}))?$/.exec(window.location.hash);
        let returned = hint && dateCode(hint[3]) && hint[3] >= '1000-01-06' && hint[3] <= '9998-12-27'
            ? { hash: hint[0], section: hint[1], term: hint[2], date: hint[3], view: hint[4], enrollment: hint[5] } : null;
        let disposed = false, generation = 0, searchGeneration = 0, displayGeneration = 0, context = null, current = null;
        let terms = [], selectedTerm = null, nextAfter = null, available = new Map(), termSource = { search: '', after: null, previous: [] };
        let day = null, dailyPage = 0, overlapsOnly = false, inspected = null, comparisonPage = 0, presentation = null;
        let exportJob = null, exportButton = null, exportStatus = null;
        const blobs = new Set();
        const live = () => !disposed && root.isConnected && !root.closest('[hidden], [inert]') && (!ui.active || ui.active());
        const isCurrent = serial => live() && serial === generation;
        const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite', class: 'form-text text-break' });
        const button = (value, run, style = 'campus-button-outline', concurrent = false) => {
            const control = node('button', { type: 'button', class: `btn ${style}` }, value);
            control.addEventListener('click', () => { if (live() && control.isConnected && !control.disabled) task(run, concurrent ? undefined : control); }); return control;
        };
        const announce = (target, value, alert = false) => {
            target.textContent = value; target.setAttribute('role', alert ? 'alert' : 'status');
            if (alert && live()) { target.tabIndex = -1; target.focus({ preventScroll: true }); }
        };
        function abortExport() { const job = exportJob; exportJob = null; job?.controller.abort(); }
        function dispose(clear = true) {
            if (disposed) return;
            disposed = true; generation++; searchGeneration++; abortExport();
            context = current = selectedTerm = presentation = returned = null; terms = []; available.clear();
            termSource = { search: '', after: null, previous: [] }; inspected = day = null;
            for (const cleanup of [...blobs]) cleanup();
            failedTerms = exportButton = exportStatus = null; output.replaceChildren();
            term.replaceChildren(); date.value = search.value = ''; searchStatus.textContent = help.textContent = '';
            if (clear) root.replaceChildren();
            observer.disconnect(); window.removeEventListener('pagehide', leaving);
        }
        function deny() { if (!live()) return; root.replaceChildren(status); announce(status, labels.denied, true); dispose(false); }
        const leaving = () => dispose();
        const observer = new MutationObserver(() => { if (!live()) dispose(); });
        window.addEventListener('pagehide', leaving);
        observer.observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'hidden', 'inert'] });
        const form = node('form', { class: 'academic-timetable-controls' });
        const term = node('select', { id: 'academic-term', name: 'term_id', class: 'form-select', required: true });
        const date = node('input', { id: 'academic-date', name: 'date', class: 'form-control', type: 'date', required: true, min: '1000-01-06', max: '9998-12-27' });
        const mode = node('div', { class: 'btn-group', role: 'group', 'aria-label': t.view });
        let view = 'week';
        const week = button(t.week, () => changeView('week')), month = button(t.month, () => changeView('month'));
        mode.append(week, month);
        const apply = node('button', { type: 'submit', class: 'btn campus-button' }, t.apply);
        const output = node('div', { class: 'mt-4', 'aria-live': 'polite' }), help = node('p', { class: 'form-text' });
        const search = node('input', { id: 'academic-term-search', name: 'search', type: 'search', maxlength: 80, class: 'form-control', placeholder: t.term_code, autocomplete: 'off' });
        const searchStatus = node('p', { class: 'form-text', role: 'status' });
        const more = button(t.more_terms, () => findTerms({ ...termSource, after: nextAfter, previous: [...termSource.previous, termSource.after] }), 'campus-button-outline', true);
        const previousTerms = button(t.previous_terms, () => findTerms({ ...termSource, after: termSource.previous.at(-1), previous: termSource.previous.slice(0, -1) }), 'campus-button-outline', true);
        const searchButton = button(t.find_terms, () => findTerms({ search: search.value.trim(), after: null, previous: [] }), 'campus-button-outline', true);
        const retryTerms = button(t.retry_terms, () => { if (failedTerms) return findTerms(failedTerms); }, 'campus-button-outline', true); let failedTerms = null;
        retryTerms.hidden = previousTerms.hidden = true;
        const searchPanel = node('details', { class: 'mt-3' }, node('summary', {}, t.another_term),
            node('label', { for: search.id, class: 'form-label mt-3' }, t.find_term), search, node('p', { class: 'form-text' }, t.search_help),
            node('div', { class: 'd-flex flex-wrap gap-2 mt-2' }, searchButton, retryTerms, previousTerms, more), searchStatus);
        form.append(node('div', {}, node('label', { for: term.id, class: 'form-label' }, t.academic_term), term),
            node('div', {}, node('label', { for: date.id, class: 'form-label' }, t.date), date), node('div', {}, mode), apply);
        const refreshContext = button(t.refresh_context, readContext);
        function options() {
            available = new Map([[selectedTerm.id, selectedTerm]]);
            for (const item of terms) if (!available.has(item.id)) available.set(item.id, item);
            term.replaceChildren(...Array.from(available.values(), item => node('option', { value: item.id }, item.code)));
            term.value = selectedTerm.id; more.hidden = !nextAfter; previousTerms.hidden = !termSource.previous.length;
        }
        const modes = () => { week.setAttribute('aria-pressed', String(view === 'week')); month.setAttribute('aria-pressed', String(view === 'month')); };
        function finishReturn() {
            const target = returned;
            returned = null;
            if (target && window.location.hash === target.hash) {
                window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);
            }
            return target;
        }
        function explainMissingClass(container) {
            const message = node('p', { class: 'alert alert-info', role: 'status', tabindex: '-1' }, t.coursework_return_missing);
            container.prepend(message);
            message.focus();
        }
        function invalidate() { finishReturn(); generation++; abortExport(); current = null; output.replaceChildren(node('p', { class: 'campus-muted', role: 'status' }, t.choose_dates)); }
        date.addEventListener('input', invalidate);
        term.addEventListener('change', () => task(async () => {
            if (!live()) return; selectedTerm = available.get(term.value);
            finishReturn();
            if (!selectedTerm) { deny(); return; }
            date.value = context.today < selectedTerm.starts_on || context.today > selectedTerm.ends_on ? selectedTerm.starts_on : context.today;
            await load();
        }));
        search.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); searchButton.click(); } });
        form.addEventListener('submit', event => { event.preventDefault(); if (live()) task(() => load(), apply); });
        function validTerms(data, source) {
            return data && Array.isArray(data.items) && data.items.length <= 20 && data.items.every(validTerm)
                && new Set(data.items.map(item => item.id)).size === data.items.length
                && (data.next_after === null || id(data.next_after) && data.items.length > 0 && data.next_after !== source.after && !source.previous.includes(data.next_after));
        }
        async function readContext() {
            if (!live()) return;
            const serial = ++generation; searchGeneration++; abortExport(); current = context = null; available.clear(); presentation = null;
            const retry = button(t.retry_context, () => { if (isCurrent(serial)) return readContext(); }); retry.hidden = true;
            root.replaceChildren(status, retry); announce(status, t.loading_context);
            try {
                const data = await request(base + 'context/');
                if (!isCurrent(serial)) return;
                if (!dateCode(data?.today) || !zone(data.timezone) || !validTerms({ items: data.terms, next_after: data.next_after }, { after: null, previous: [] })
                    || data.recommended_term !== null && !validTerm(data.recommended_term)) { deny(); return; }
                context = data; terms = data.terms; nextAfter = data.next_after; termSource = { search: '', after: null, previous: [] }; search.value = ''; failedTerms = null;
                selectedTerm = data.recommended_term || terms[0];
                if (!selectedTerm) {
                    root.replaceChildren(node('div', { class: 'campus-empty' }, node('h2', { class: 'h4' }, t.empty_title), node('p', {}, t.empty)), refreshContext);
                    if (finishReturn()) explainMissingClass(root);
                    return;
                }
                date.value = data.today < selectedTerm.starts_on || data.today > selectedTerm.ends_on ? selectedTerm.starts_on : data.today;
                view = 'week'; options();
                if (returned && available.has(returned.term)) {
                    selectedTerm = available.get(returned.term); date.value = returned.date; view = returned.view;
                    options();
                }
                modes(); help.textContent = t.timezone.replace('{timezone}', data.timezone);
                root.replaceChildren(help, form, searchPanel, refreshContext, output); await load();
            } catch (error) {
                if (!isCurrent(serial)) return;
                if ([401, 403, 404].includes(error.status)) deny(); else { retry.hidden = false; announce(status, t.context_failed, true); }
            }
        }
        async function findTerms(source) {
            if (!live()) return;
            if (source.previous.length >= 50) { announce(searchStatus, t.term_limit, true); return; }
            const serial = ++searchGeneration, frozen = { ...source, previous: [...source.previous] };
            failedTerms = null; retryTerms.hidden = true; more.disabled = previousTerms.disabled = true; announce(searchStatus, t.finding_terms);
            try {
                const result = await request(base + 'terms/', 'POST', { search: frozen.search, after: frozen.after });
                if (!live() || serial !== searchGeneration) return;
                if (!validTerms(result, frozen)) { deny(); return; }
                terms = result.items; nextAfter = result.next_after; termSource = frozen; options();
                announce(searchStatus, terms.length ? t.terms_found.replace('{count}', terms.length) : t.no_terms);
            } catch (error) {
                if (!live() || serial !== searchGeneration) return;
                if ([401, 403, 404].includes(error.status)) deny();
                else { failedTerms = frozen; retryTerms.hidden = false; announce(searchStatus, t.terms_failed, true); }
            } finally { if (live() && serial === searchGeneration) more.disabled = previousTerms.disabled = false; }
        }
        function validView(data, query) {
            const period = bounds(query.date, query.view);
            if (!data || data.view !== query.view || data.term?.id !== query.term_id || !validTerm(data.term) || data.timezone !== context.timezone
                || typeof data.revision !== 'string' || !/^[a-f0-9]{64}$/.test(data.revision)
                || data.from !== period.from || data.through !== period.through || !dateCode(data.previous) || !dateCode(data.next)
                || !Array.isArray(data.classes) || data.classes.length > 50 || new Set(data.classes.map(item => item?.id)).size !== data.classes.length
                || !data.classes.every(item => item && id(item.id) && text(item.code) && (item.title == null || text(item.title))
                    && (item.course_code == null || text(item.course_code)) && typeof item.learning === 'boolean' && typeof item.teaching === 'boolean'
                    && (item.instructor == null || text(item.instructor))
                    && (item.enrollment_id === undefined || (item.learning && id(item.enrollment_id)))
                    && (item.learning || item.teaching) && ['published', 'unpublished', 'unscheduled'].includes(item.schedule_status))
                || !Array.isArray(data.items) || data.items.length > 500 || new Set(data.items.map(item => item?.id)).size !== data.items.length
                || data.totals?.published !== data.items.length || !Array.isArray(data.days) || data.days.length !== (query.view === 'week' ? 7 : Number(data.through.slice(-2)))) return false;
            const classes = new Set(data.classes.map(item => item.id));
            const summary = (value, maximum) => value && count(value.pairs) && value.pairs <= 122500 && count(value.meetings) && value.meetings <= maximum && count(value.sections) && value.sections <= data.classes.length;
            if (!summary(data.overlaps, data.items.length) || !data.items.every(item => item && id(item.id) && classes.has(item.section_id)
                && text(item.section_code) && (item.title == null || text(item.title)) && (item.course_code == null || text(item.course_code))
                && typeof item.learning === 'boolean' && typeof item.teaching === 'boolean' && (item.learning || item.teaching)
                && item.status === 'published' && instant(item.starts_at) && instant(item.ends_at) && Date.parse(item.starts_at) < Date.parse(item.ends_at)
                && count(item.overlap_count) && item.overlap_count < 500 && ['room_code', 'room_name', 'building_code', 'building_name'].every(key => item[key] === null || text(item[key]))
                && (item.online_meeting === undefined || typeof item.online_meeting === 'boolean'))) return false;
            const rows = data.items.map(item => ({ id: item.id, start: Date.parse(item.starts_at), end: Date.parse(item.ends_at) }));
            const dates = new Intl.DateTimeFormat('en', {
                timeZone: data.timezone, calendar: 'iso8601', numberingSystem: 'latn',
                year: 'numeric', month: '2-digit', day: '2-digit',
            });
            const localDate = instant => {
                const parts = Object.fromEntries(dates.formatToParts(instant).map(part => [part.type, part.value]));
                return `${parts.year}-${parts.month}-${parts.day}`;
            };
            const expected = new Date(period.from + 'T12:00:00Z'), seen = new Set();
            let previousEnd = null;
            for (const day of data.days) {
                if (!day || day.date !== expected.toISOString().slice(0, 10)
                    || !instant(day.starts_at) || !instant(day.ends_at)
                    || !Array.isArray(day.items) || day.items.length > rows.length
                    || day.counts?.published !== day.items.length || !summary(day.overlaps, day.items.length)
                    || new Set(day.items.map(row => row?.id)).size !== day.items.length) return false;

                expected.setUTCDate(expected.getUTCDate() + 1);
                const start = Date.parse(day.starts_at), end = Date.parse(day.ends_at);
                if (start >= end || (previousEnd !== null && start !== previousEnd)
                    || localDate(start - 1) === day.date || localDate(end - 1) !== day.date
                    || localDate(start) !== day.date || localDate(end) !== expected.toISOString().slice(0, 10)) return false;
                previousEnd = end;

                const references = new Map(day.items.map(row => [row?.id, row]));
                let countOverlapping = 0;
                for (const meeting of rows) {
                    if (meeting.start >= end || meeting.end <= start) continue;
                    const reference = references.get(meeting.id);
                    if (!reference || !count(reference.overlap_count) || reference.overlap_count >= 500
                        || reference.continues_before !== (meeting.start < start)
                        || reference.continues_after !== (meeting.end > end)) return false;
                    seen.add(meeting.id);
                    countOverlapping++;
                }
                if (countOverlapping !== day.items.length) return false;
            }
            return seen.size === rows.length;
        }
        async function changeView(value) { if (!live()) return; finishReturn(); view = value; modes(); await load(); }
        async function load(submitted = null) {
            if (!live() || !submitted && !form.reportValidity()) return;
            const query = submitted ? { ...submitted } : { term_id: term.value, date: date.value, view };
            if (current) presentation = { key: `${current.term.id}|${current.from}|${current.view}`, day, dailyPage, inspected, comparisonPage };
            const serial = ++generation; abortExport(); current = null;
            output.replaceChildren(node('p', { role: 'status' }, t.loading));
            try {
                const result = await request(base + 'view/', 'POST', query);
                if (!isCurrent(serial) || term.value !== query.term_id || date.value !== query.date || view !== query.view) return;
                if (!validView(result, query)) { deny(); return; }
                current = result;
                const keep = presentation?.key === `${result.term.id}|${result.from}|${result.view}`;
                const target = finishReturn();
                const matchingPeriod = target && target.term === query.term_id && target.date === query.date && target.view === query.view;
                day = matchingPeriod ? target.date : keep ? presentation.day : null;
                dailyPage = keep ? presentation.dailyPage : 0; inspected = keep ? presentation.inspected : null; comparisonPage = keep ? presentation.comparisonPage : 0;
                const selected = current.days.find(item => item.date === day) || current.days.find(item => item.date === context.today) || current.days[0];
                const visible = selected.items.filter(item => !overlapsOnly || item.overlap_count > 0);
                dailyPage = Math.min(dailyPage, Math.max(0, Math.ceil(visible.length / 20) - 1));
                if (!visible.some(item => item.id === inspected && item.overlap_count > 0)) inspected = null;
                if (inspected) comparisonPage = Math.min(comparisonPage, Math.max(0, Math.ceil(visible.find(item => item.id === inspected).overlap_count / 20) - 1));
                draw(target ? null : 'period');
                if (target) {
                    const selectedClass = matchingPeriod && current.classes.find(item => item.id === target.section);
                    const link = selectedClass && (!target.enrollment || selectedClass.enrollment_id === target.enrollment)
                        && output.querySelector(`[data-coursework-section="${target.section}"]`);
                    if (link) link.focus();
                    else explainMissingClass(output);
                }
            } catch (error) {
                if (!isCurrent(serial)) return;
                if ([401, 403, 404].includes(error.status)) deny();
                else { const failure = node('p'); output.replaceChildren(failure, button(t.retry_view, () => { if (isCurrent(serial)) return load(query); })); announce(failure, t.failed, true); }
            }
        }
        const clock = value => new Date(value).toLocaleString(undefined, { timeZone: current.timezone, timeZoneName: 'shortOffset' });
        async function downloadCalendar() {
            if (exportJob || !current || !live()) return;
            const snapshot = current, serial = generation, control = exportButton, notice = exportStatus;
            const controller = new AbortController(), ticket = { controller };
            exportJob = ticket;
            control.disabled = true;
            const active = () => isCurrent(serial) && current === snapshot && exportJob === ticket && notice.isConnected;
            const timeout = setTimeout(() => controller.abort(), 15000);
            announce(notice, labels.preparing);
            try {
                const result = await request(base + 'export/', 'POST', {
                    term_id: snapshot.term.id, date: snapshot.from, view: snapshot.view, revision: snapshot.revision,
                }, controller.signal);
                if (!active()) return;
                if (controller.signal.aborted || result?.revision !== snapshot.revision || typeof result.calendar !== 'string'
                    || !result.calendar.startsWith('BEGIN:VCALENDAR\r\n') || !result.calendar.endsWith('END:VCALENDAR\r\n')) throw new Error(labels.failed);
                const file = new Blob([result.calendar], { type: 'text/calendar;charset=utf-8' });
                if (file.size > 2097152) throw new Error(labels.failed);
                const url = URL.createObjectURL(file);
                const cleanup = () => { URL.revokeObjectURL(url); clearTimeout(timer); blobs.delete(cleanup); };
                const timer = setTimeout(cleanup, 1000); blobs.add(cleanup);
                const link = node('a', { href: url, download: 'my-timetable.ics', hidden: true }); root.append(link); link.click(); link.remove(); announce(notice, labels.started);
            } catch (error) {
                if (!active()) return;
                if ([401, 403, 404].includes(error.status)) deny();
                else if (error.status === 409) {
                    current = null;
                    const failure = node('p');
                    output.replaceChildren(failure, button(t.retry_view, () => { if (isCurrent(serial)) return load(); }));
                    announce(failure, labels.failed, true);
                } else announce(notice, labels.failed, true);
            } finally { clearTimeout(timeout); if (exportJob === ticket) { exportJob = null; if (live() && control.isConnected) control.disabled = false; } }
        }
        function calendarDownload() {
            exportButton = button(labels.download, downloadCalendar);
            exportButton.prepend(node('i', { class: 'bi bi-calendar2-plus', 'aria-hidden': 'true' }));
            exportButton.disabled = !!exportJob;
            exportStatus = node('p', { role: 'status', class: 'form-text mt-2 mb-0' }, exportJob ? labels.preparing : '');
            return node('section', { class: 'border rounded bg-white p-3 my-4', 'aria-label': labels.title },
                node('h3', { class: 'h5' }, labels.title), node('p', {}, labels.scope),
                node('p', { class: 'form-text' }, labels.privacy), exportButton, exportStatus);
        }
        const classLabel = item => node('div', {}, node('strong', { class: 'd-block' }, item.section_code),
            node('span', {}, item.title || item.course_code || t.course_missing));
        const location = item => node('div', {}, node('span', { class: 'd-block' }, item.room_code
            ? `${item.room_code} · ${item.room_name}` : t.online_location),
            node('span', { class: 'small' }, [item.building_code, item.building_name].filter(Boolean).join(' · ')));
        function onlineMeeting(item) {
            const online = labels.online;
            if (!online || !item.online_meeting) return null;
            const snapshot = current, serial = generation, display = displayGeneration;
            const status = node('div', { class: 'small mt-2', role: 'status', 'aria-live': 'polite' });
            const active = () => isCurrent(serial) && display === displayGeneration && current === snapshot && status.isConnected;
            const check = button(online.join, async () => {
                if (!active()) return;
                status.replaceChildren(); announce(status, t.joining);
                try {
                    const result = await request(base + 'join/', 'POST', { term_id: snapshot.term.id, occurrence_id: item.id });
                    if (!active()) return;
                    status.replaceChildren();
                    if (result.state === 'available') {
                        if (result.launch === true) {
                            const token = document.querySelector('#campus-csrf input');
                            if (!token?.value || !token.name) { status.textContent = online.bbb_reload; return; }
                            const form = node('form', { method: 'post', action: '/portal/timetable/launch/', target: '_blank', rel: 'noopener noreferrer' },
                                node('input', { type: 'hidden', name: token.name, value: token.value }),
                                node('input', { type: 'hidden', name: 'term_id', value: snapshot.term.id }),
                                node('input', { type: 'hidden', name: 'occurrence_id', value: item.id }),
                                node('button', { type: 'submit', class: 'btn campus-button' }, online.join_open));
                            form.addEventListener('submit', event => { if (!active() || !status.contains(form)) event.preventDefault(); });
                            status.append(node('p', {}, online.bbb_join_privacy), form); return;
                        }
                        if (!/^https:\/\/(?:(?:[a-z0-9-]+\.)?zoom\.us\/j\/[1-9][0-9]{8,10}(?:\?[^\s#]*)?|meet\.google\.com\/[a-z]{3}-[a-z]{4}-[a-z]{3})$/.test(result.join_url || '')) throw new Error();
                        const link = node('a', { href: result.join_url, target: '_blank', rel: 'noopener noreferrer', referrerpolicy: 'no-referrer', class: 'btn campus-button' }, online.join_open);
                        link.addEventListener('click', event => { if (!active() || !status.contains(link)) event.preventDefault(); });
                        status.append(node('p', {}, online.join_help), link);
                    } else if (result.state === 'early' && instant(result.opens_at)) status.textContent = online.join_early.replace('{time}', clock(result.opens_at));
                    else if (['ended', 'pending', 'unavailable'].includes(result.state)) status.textContent = result.state === 'ended' ? online.join_ended : online.join_pending;
                    else throw new Error();
                } catch (error) {
                    if (!active()) return;
                    if ([401, 403, 404].includes(error.status)) deny(); else announce(status, t.join_failed, true);
                }
            });
            return node('div', { class: 'mt-2' }, check, status);
        }
        function overlapSummary() {
            const counts = current.overlaps;
            const section = node('section', { class: 'academic-overlap-summary mb-4', 'aria-label': t.overlap_review });
            section.append(node('h3', { class: 'h5' }, counts.pairs
                ? (counts.pairs === 1 ? t.overlap_one : t.overlap_many).replace('{count}', counts.pairs.toLocaleString())
                : t.overlap_title));
            section.append(node('p', {}, counts.pairs
                ? t.overlap_summary.replace('{meetings}', counts.meetings.toLocaleString()).replace('{sections}', counts.sections).replace('{period}', current.view === 'month' ? t.month_period : t.week_period)
                : current.items.length
                    ? t.no_overlap.replace('{period}', current.view === 'month' ? t.month_period : t.week_period)
                    : t.no_meetings_compare));
            if (current.classes.some(item => item.schedule_status === 'unpublished'))
                section.append(node('p', { class: 'form-text' }, t.unpublished));
            const filter = node('input', { id: 'academic-overlaps-only', type: 'checkbox', class: 'form-check-input', checked: overlapsOnly });
            filter.addEventListener('change', () => {
                overlapsOnly = filter.checked; dailyPage = 0; inspected = null; comparisonPage = 0; draw('day');
            });
            section.append(node('div', { class: 'form-check' }, filter,
                node('label', { for: filter.id, class: 'form-check-label' }, t.overlaps_only)));
            if (counts.pairs) section.append(button(t.review_overlaps, () => {
                overlapsOnly = true; day = current.days.find(item => item.overlaps.pairs)?.date || day;
                dailyPage = 0; inspected = null; comparisonPage = 0; draw('day');
            }));
            section.append(node('p', { class: 'form-text mt-2 mb-0' },
                t.advisory));
            return section;
        }
        function inspect(selected, byId) {
            const target = byId.get(inspected);
            const expected = selected.items.find(item => item.id === inspected)?.overlap_count;
            if (!target || !Number.isInteger(expected) || expected < 1)
                throw new Error(t.reload);
            const start = Math.max(Date.parse(target.starts_at), Date.parse(selected.starts_at));
            const end = Math.min(Date.parse(target.ends_at), Date.parse(selected.ends_at));
            const peers = current.items.filter(item => item.section_id !== target.section_id).map(item => ({
                ...item, sharedStart: Math.max(start, Date.parse(item.starts_at)), sharedEnd: Math.min(end, Date.parse(item.ends_at)),
            })).filter(item => item.sharedStart < item.sharedEnd);
            if (peers.length !== expected) throw new Error(t.reload);
            const heading = node('h4', { class: 'h5', tabindex: '-1' }, t.overlaps_for.replace('{section}', target.section_code));
            const panel = node('section', { class: 'academic-overlap-details mt-4', 'aria-label': t.overlap_details },
                heading, classLabel(target), node('p', {}, t.through.replace('{start}', clock(target.starts_at)).replace('{end}', clock(target.ends_at))),
                node('p', { class: 'form-text' }, t.shared.replace('{date}', label(selected.date))));
            const duration = (from, through) => {
                const seconds = (through - from) / 1000, minutes = Math.floor(seconds / 60), remaining = seconds % 60;
                if (!minutes) return t.seconds.replace('{count}', seconds);
                return remaining ? t.mixed_time.replace('{minutes}', minutes).replace('{seconds}', remaining) : (minutes === 1 ? t.minute : t.minutes).replace('{count}', minutes);
            };
            panel.append(table([t.other_class, t.role, t.shared_time, t.location],
                peers.slice(comparisonPage * 20, (comparisonPage + 1) * 20).map(item => [classLabel(item), role(item),
                    node('div', {}, node('span', { class: 'd-block' },
                        t.through.replace('{start}', clock(item.sharedStart)).replace('{end}', clock(item.sharedEnd))),
                    node('strong', {}, duration(item.sharedStart, item.sharedEnd))), location(item)]), t.overlap_table));
            const nav = node('nav', { class: 'd-flex flex-wrap align-items-center gap-2 mt-3', 'aria-label': t.comparison_pages });
            if (comparisonPage) nav.append(button(t.previous_comparisons, () => { comparisonPage--; draw('inspection'); }));
            nav.append(node('span', { role: 'status' },
                t.comparison_count.replace('{from}', comparisonPage * 20 + 1).replace('{through}', Math.min((comparisonPage + 1) * 20, peers.length)).replace('{count}', peers.length)));
            if ((comparisonPage + 1) * 20 < peers.length)
                nav.append(button(t.next_comparisons, () => { comparisonPage++; draw('inspection'); }));
            nav.append(button(t.back_meetings, () => {
                const id = inspected; inspected = null; comparisonPage = 0; draw();
                output.querySelector(`[data-overlap-meeting="${CSS.escape(id)}"]`)?.focus();
            }));
            panel.append(nav);
            return { panel, heading };
        }
        function draw(focus = null) {
            if (!live() || !current) return;
            displayGeneration++; abortExport();
            const selected = current.days.find(item => item.date === day)
                || current.days.find(item => item.date === context.today) || current.days[0];
            day = selected.date;
            const title = node('h2', { class: 'h4', tabindex: '-1' }, t.period_title.replace('{term}', current.term.code).replace('{from}', label(current.from)).replace('{through}', label(current.through)));
            const navigation = node('nav', { class: 'd-flex flex-wrap gap-2 mb-3', 'aria-label': t.dates },
                button(t.previous, () => { date.value = current.previous; return load(); }),
                button(t.this_week, () => { view = 'week'; modes(); date.value = context.today; return load(); }),
                button(t.next, () => { date.value = current.next; return load(); }));
            const days = node('div', { class: 'academic-timetable-days', 'data-view': view, role: 'group', 'aria-label': t.choose_day });
            if (view === 'month') {
                t.weekdays.forEach(text => days.append(
                    node('span', { class: 'academic-timetable-weekday', 'aria-hidden': 'true' }, text)));
                const leading = (new Date(`${current.from}T12:00:00Z`).getUTCDay() + 6) % 7;
                for (let i = 0; i < leading; i++) days.append(node('span', { class: 'academic-timetable-spacer', 'aria-hidden': 'true' }));
            }
            current.days.forEach(item => {
                const control = button('', () => { day = item.date; dailyPage = 0; inspected = null; comparisonPage = 0; draw('day'); });
                control.className = 'academic-timetable-day';
                control.setAttribute('aria-pressed', String(item.date === day));
                control.setAttribute('aria-label', t.day_label.replace('{date}', label(item.date)).replace('{count}', item.counts.published).replace('{overlaps}', item.overlaps.meetings));
                control.append(node('span', { class: 'd-block' }, label(item.date)),
                    node('strong', {}, t.meeting_count.replace('{count}', item.counts.published)));
                if (item.overlaps.meetings) control.append(node('span', { class: 'academic-overlap-note d-block' },
                    t.day_overlaps.replace('{count}', item.overlaps.meetings)));
                days.append(control);
            });
            const byId = new Map(current.items.map(item => [item.id, item]));
            const entries = selected.items.filter(item => !overlapsOnly || item.overlap_count > 0)
                .map(item => ({ ...byId.get(item.id), ...item }));
            const listing = entries.length ? table([t.class, t.role, t.starts, t.ends, t.location, t.overlap_column],
                entries.slice(dailyPage * 20, (dailyPage + 1) * 20).map(item => [
                    node('div', {}, classLabel(item), onlineMeeting(item)),
                    role(item), item.continues_before ? t.continues_before : clock(item.starts_at),
                    item.continues_after ? t.continues_after : clock(item.ends_at),
                    location(item), item.overlap_count ? node('button', { type: 'button', class: 'btn campus-button-outline',
                        'data-overlap-meeting': item.id, onclick: event => task(() => {
                            inspected = item.id; comparisonPage = 0; draw('inspection');
                        }, event.currentTarget) }, (item.overlap_count === 1 ? t.review_one : t.review_many).replace('{count}', item.overlap_count))
                        : node('span', { class: 'small' }, t.no_day_overlap),
                ]), t.class_table) : node('p', { class: 'campus-empty' }, overlapsOnly
                    ? t.no_day_overlaps : t.no_day_meetings);
            const dailyHeading = node('h3', { class: 'h5', tabindex: '-1' }, label(day));
            const details = node('section', { class: 'mt-4', 'aria-label': t.daily },
                dailyHeading, overlapsOnly ? node('p', { class: 'form-text' }, t.filtered) : null, listing);
            if (entries.length) {
                const paging = node('nav', { class: 'd-flex flex-wrap align-items-center gap-2 mt-3', 'aria-label': t.daily_pages });
                if (dailyPage) paging.append(button(t.previous_meetings, () => { dailyPage--; inspected = null; draw('day'); }));
                paging.append(node('span', { role: 'status' }, t.daily_count.replace('{from}', dailyPage * 20 + 1).replace('{through}', Math.min((dailyPage + 1) * 20, entries.length)).replace('{count}', entries.length)));
                if ((dailyPage + 1) * 20 < entries.length) paging.append(button(t.next_meetings, () => { dailyPage++; inspected = null; draw('day'); }));
                details.append(paging);
            }
            const classes = node('section', { class: 'mt-4', 'aria-label': t.my_classes }, node('h3', { class: 'h5' }, t.classes_title));
            const list = node('ul', { class: 'list-unstyled' });
            current.classes.forEach(item => list.append(node('li', { class: 'academic-timetable-class' },
                node('strong', {}, item.code), node('span', {}, ` · ${item.title || item.course_code || t.course_missing}`),
                item.instructor && t.instructor ? node('p', { class: 'small mb-0' }, t.instructor.replace('{name}', item.instructor)) : null,
                node('p', { class: 'small mb-0' }, `${role(item)} · ${item.schedule_status === 'unpublished'
                    ? t.not_published : item.schedule_status === 'unscheduled'
                        ? t.unscheduled : t.published}`),
                item.enrollment_id && ui.courseworkLinks ? node('a', { class: 'btn btn-sm campus-button-outline mt-2 text-wrap',
                    href: `/portal/student/coursework/${item.id}/#timetable-${current.term.id}-${day}-${current.view}-${item.enrollment_id}`,
                    'data-coursework-section': item.id,
                    onclick: event => { if (!live() || !event.currentTarget.isConnected) event.preventDefault(); },
                }, t.assignment_scores.replace('{section}', item.code)) : null)));
            classes.append(list);
            output.replaceChildren(title, node('p', { class: 'campus-muted' },
                t.period_total.replace('{count}', current.totals.published).replace('{period}', current.view === 'month' ? t.month_period : t.week_period).replace('{timezone}', current.timezone)),
                overlapSummary(), calendarDownload(), navigation, days, details, classes);
            const comparison = inspected ? inspect(selected, byId) : null;
            if (comparison) details.append(comparison.panel);
            if (focus === 'period') title.focus();
            if (focus === 'day') dailyHeading.focus();
            if (focus === 'inspection') comparison?.heading.focus();
        }
        void readContext();
        return { dispose };
    }
    return { mount };
};
