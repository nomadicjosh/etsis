/* Bounded private appointment periods, independent of class terms. No personal browser storage. */
(() => {
    'use strict';
    let sequence = 0;
    window.createAdvisingAppointmentCalendar = ({ node, request, labels: t }) => ({
        mount(container, endpoint, { owner = false, portal = false, detailEndpoint = null, initial = null, initialError = null, onBack = null, onDenied = null, exportEndpoint = null } = {}) {
            const identity = `appointment-calendar-${++sequence}`;
            const root = node('section', { class: 'advising-appointment-calendar mb-4' });
            const controls = node('form', { class: 'row g-3 mb-3' }), output = node('div');
            const status = node('p', { id: `${identity}-status`, role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true', tabindex: '-1', class: 'form-text text-break' });
            let generation = 0, current = null, currentQuery = null, failedQuery = null, readJob = null;
            let restore = null, selectedEditor = null, exportJob = null, disposed = false;
            const urls = new Map(), canExport = owner && Boolean(exportEndpoint);
            const live = () => !disposed && window.privateWorkflowActive(root) && !root.closest('[hidden], [inert]');
            const announce = (text, alert = false) => {
                status.textContent = text; status.setAttribute('role', alert ? 'alert' : 'status');
                if (alert) status.focus({ preventScroll: true });
            };
            const button = (label, run, icon = 'arrow-right') => {
                const control = node('button', { type: 'button', class: `btn mw-100 text-wrap ${portal ? 'campus-button-outline' : 'btn-outline-primary'}` },
                    node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
                control.addEventListener('click', () => {
                    if (!live() || !control.isConnected || control.disabled) return;
                    run();
                }); return control;
            };
            function control(label, key, element) {
                element.id = `${identity}-${key}`;
                controls.append(node('div', { class: 'col-12 col-sm-6 col-xl-3' }, node('label', { for: element.id, class: 'form-label' }, label), element));
            }
            const date = node('input', { name: 'date', type: 'date', class: 'form-control', required: true, min: '1000-01-06', max: '9998-12-27' });
            const view = node('select', { name: 'view', class: 'form-select' }, node('option', { value: 'week' }, t.week), node('option', { value: 'month' }, t.month));
            control(t.date, 'date', date); control(t.view, 'view', view);
            const cancelled = node('input', { id: `${identity}-cancelled`, name: 'include_cancelled', type: 'checkbox', class: 'form-check-input' });
            const refresh = node('button', { type: 'submit', class: `btn mw-100 text-wrap ${portal ? 'campus-button' : 'btn-primary'}` },
                node('i', { class: 'bi bi-arrow-clockwise me-2', 'aria-hidden': 'true' }), t.refresh_calendar);
            const retry = button(t.retry_calendar, () => failedQuery && load(failedQuery), 'arrow-clockwise');
            const previous = button(t.previous_period, () => current && load({ ...currentQuery, date: current.previous }), 'arrow-left');
            const next = button(t.next_period, () => current && load({ ...currentQuery, date: current.next }));
            controls.append(node('div', { class: 'col-12 d-flex flex-wrap gap-2 align-items-center' }, refresh,
                node('div', { class: 'form-check' }, cancelled, node('label', { for: cancelled.id, class: 'form-check-label' }, t.show_cancelled))));
            const navigation = node('div', { class: 'd-flex gap-2 flex-wrap mb-3' }, ...(onBack ? [button(t.back_list, () => {
                if (selectedEditor?.beforeLeave() === false) return;
                exit(); onBack();
            }, 'arrow-left')] : []), previous, next);
            const downloadStatus = node('p', { role: 'status', 'aria-live': 'polite', tabindex: '-1', class: 'form-text mb-0 mt-2 text-break' });
            const download = button(t.download_calendar, downloadCalendar, 'calendar2-plus');
            const downloadCard = node('section', { class: 'border rounded bg-white p-3 mb-3', 'aria-label': t.download_title, hidden: true },
                node('h4', { class: 'h6' }, t.download_title), node('p', {}, t.download_scope),
                node('p', { class: 'form-text' }, t.download_privacy), download, downloadStatus);
            root.append(node('h3', { class: 'h5' }, t.calendar), node('p', { class: 'form-text' }, t.calendar_help), controls, navigation, status, retry, downloadCard, output);
            container.append(root);
            function sync() {
                if (!live()) return;
                refresh.disabled = !!readJob;
                retry.hidden = !failedQuery; retry.disabled = !!readJob;
                previous.hidden = next.hidden = !current;
                previous.disabled = next.disabled = !!readJob;
                downloadCard.hidden = !canExport || !current || !!selectedEditor;
                download.disabled = !!exportJob || !!readJob || !current;
                output.setAttribute('aria-busy', readJob ? 'true' : 'false');
                date.min = view.value === 'month' ? '1000-01-01' : '1000-01-06';
                date.max = view.value === 'month' ? '9998-12-31' : '9998-12-27';
            }
            function stopExport() {
                const job = exportJob; exportJob = null; job?.controller.abort(); downloadStatus.textContent = '';
            }
            function clear() {
                generation++; readJob = null; stopExport(); current = null; currentQuery = null; failedQuery = null;
                output.replaceChildren(); previous.hidden = next.hidden = true; downloadCard.hidden = true; download.disabled = true;
            }
            function deny() {
                clear(); selectedEditor = null; restore = null; controls.hidden = navigation.hidden = false;
                announce(t.denied, true); sync();
                try { onDenied?.(); } catch { /* Private details have already been cleared. */ }
            }
            function invalidate() {
                if (!live() || selectedEditor) return;
                clear(); restore = null; announce(''); sync();
            }
            date.addEventListener('input', invalidate); view.addEventListener('change', invalidate); cancelled.addEventListener('change', invalidate);
            controls.addEventListener('submit', event => {
                event.preventDefault();
                if (!live() || selectedEditor || !controls.reportValidity()) return;
                void load({ date: date.value, view: view.value, include_cancelled: cancelled.checked });
            });
            const civilDate = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
                && Number.isFinite(Date.parse(`${value}T12:00:00Z`)) && new Date(`${value}T12:00:00Z`).toISOString().slice(0, 10) === value;
            const timezone = value => value === 'Z' ? 'UTC' : value;
            function valid(data, query) {
                if (!data || !['from', 'through', 'previous', 'next'].every(key => civilDate(data[key]))
                    || !['week', 'month'].includes(data.view) || data.view !== query.view || data.include_cancelled !== query.include_cancelled
                    || data.from > data.through || Date.parse(data.through) - Date.parse(data.from) > 30 * 86400000
                    || query.date && (query.date < data.from || query.date > data.through)
                    || typeof data.timezone !== 'string' || data.timezone.length > 100
                    || canExport && (typeof data.revision !== 'string' || !/^[a-f0-9]{64}$/.test(data.revision))
                    || !Array.isArray(data.items) || data.items.length > 100 || !Array.isArray(data.days) || data.days.length > 31) return false;
                const first = new Date(`${query.date || data.from}T12:00:00Z`), month = data.view === 'month';
                if (month) first.setUTCDate(1); else first.setUTCDate(first.getUTCDate() - (first.getUTCDay() + 6) % 7);
                const next = new Date(first), previous = new Date(first);
                if (month) { next.setUTCMonth(next.getUTCMonth() + 1); previous.setUTCMonth(previous.getUTCMonth() - 1); }
                else { next.setUTCDate(next.getUTCDate() + 7); previous.setUTCDate(previous.getUTCDate() - 7); }
                const last = new Date(next); last.setUTCDate(last.getUTCDate() - 1);
                const civil = day => day.toISOString().slice(0, 10);
                if (data.from !== civil(first) || data.through !== civil(last) || data.next !== civil(next) || data.previous !== civil(previous)) return false;
                let dateFormat;
                try {
                    dateFormat = new Intl.DateTimeFormat('en', {
                        timeZone: timezone(data.timezone), calendar: 'iso8601', numberingSystem: 'latn',
                        year: 'numeric', month: '2-digit', day: '2-digit',
                    });
                } catch { return false; }
                const localDate = instant => {
                    const parts = Object.fromEntries(dateFormat.formatToParts(instant).map(part => [part.type, part.value]));
                    return `${parts.year}-${parts.month}-${parts.day}`;
                };
                const instant = value => typeof value === 'string' && /(?:Z|[+-][0-9]{2}:[0-9]{2})$/.test(value)
                    ? Date.parse(value) : NaN;
                const id = value => typeof value === 'string' && /^[0-9A-HJKMNP-TV-Z]{26}$/i.test(value);
                const scope = endpoint.match(/\/students\/([^/]+)\/programs\/([^/]+)\/appointments\/calendar\/$/);
                const items = new Map(), seen = new Set();
                for (const item of data.items) {
                    if (!item || !['id', 'student_id', 'pursuit_id'].every(key => id(item[key])) || items.has(item.id)
                        || scope && (item.student_id !== scope[1] || item.pursuit_id !== scope[2])
                        || !['host_name', 'program_code', 'program_title'].every(key => typeof item[key] === 'string' && item[key].length <= 2000)
                        || !['scheduled', 'held', 'no_show', 'cancelled'].includes(item.status) || !query.include_cancelled && item.status === 'cancelled') return false;
                    const start = instant(item.starts_at), end = instant(item.ends_at);
                    if (!(start < end)) return false;
                    items.set(item.id, { start, end });
                }
                if (data.days.length !== (next - first) / 86400000) return false;
                const dayDate = new Date(first);
                let previousEnd;
                for (const day of data.days) {
                    if (!day || day.date !== civil(dayDate) || !Array.isArray(day.items) || day.items.length > items.size) return false;
                    dayDate.setUTCDate(dayDate.getUTCDate() + 1);
                    const start = instant(day.starts_at), end = instant(day.ends_at);
                    if (!(start < end) || (previousEnd !== undefined && start !== previousEnd)
                        || localDate(start - 1) === day.date || localDate(end - 1) !== day.date
                        || localDate(start) !== day.date || localDate(end) !== civil(dayDate)) return false;
                    previousEnd = end;

                    let index = 0;
                    for (const [id, interval] of items) {
                        if (interval.start >= end || interval.end <= start) continue;
                        const reference = day.items[index++];
                        if (reference?.id !== id || reference.continues_before !== (interval.start < start)
                            || reference.continues_after !== (interval.end > end)) return false;
                        seen.add(id);
                    }
                    if (index !== day.items.length) return false;
                }
                return seen.size === items.size;
            }
            async function load(query) {
                if (!live() || readJob || selectedEditor) return;
                clear();
                const job = { ticket: generation, query: Object.freeze({ ...query }) }; readJob = job;
                announce(t.calendar_loading); sync();
                try {
                    const data = await request(endpoint, 'POST', job.query);
                    if (!live() || readJob !== job || generation !== job.ticket) return;
                    if (!valid(data, job.query)) { deny(); return; }
                    current = data; currentQuery = Object.freeze({ date: data.from, view: data.view, include_cancelled: data.include_cancelled });
                    draw(); announce('');
                } catch (error) {
                    if (!live() || readJob !== job || generation !== job.ticket) return;
                    if ([401, 403].includes(error.status)) deny();
                    else { failedQuery = job.query; announce(t.calendar_failure, true); }
                } finally {
                    if (readJob === job) {
                        readJob = null; sync();
                        if (live() && current && restore) {
                            (output.querySelector(`[data-appointment-id="${CSS.escape(restore)}"]`) || refresh).focus(); restore = null;
                        }
                    }
                }
            }
            function draw() {
                date.value = current.from; view.value = current.view; cancelled.checked = current.include_cancelled;
                downloadStatus.textContent = '';
                const items = new Map(current.items.map(item => [item.id, item])), days = [];
                for (const day of current.days) {
                    if (!day.items.length) continue;
                    const section = node('section', { class: 'border rounded bg-white p-3 mb-3 text-break' }, node('h4', { class: 'h6' }, day.date));
                    for (const reference of day.items) {
                        const item = items.get(reference.id);
                        const clock = value => new Date(value).toLocaleTimeString(undefined, { timeZone: timezone(current.timezone), hour: '2-digit', minute: '2-digit', timeZoneName: 'shortOffset' });
                        const open = button(`${t.view_appointment} · ${item.host_name}`, () => inspect(item), 'box-arrow-in-right');
                        open.dataset.appointmentId = item.id;
                        section.append(node('article', { class: 'border-top pt-2 mt-2' },
                            node('p', { class: 'fw-semibold' }, `${clock(item.starts_at)} – ${clock(item.ends_at)} · ${current.timezone}`),
                            node('p', {}, `${item.program_code} · ${item.program_title}`), node('p', {}, `${item.host_name} · ${t.status[item.status]}`), open));
                    }
                    days.push(section);
                }
                output.replaceChildren(node('p', { class: 'form-text' }, `${current.from} – ${current.through} · ${current.timezone}`), ...days);
                if (!days.length) output.append(node('p', { role: 'status' }, t.calendar_empty));
            }
            function inspect(item) {
                if (!live() || readJob || !current?.items.includes(item)) return;
                const query = currentQuery;
                clear(); controls.hidden = navigation.hidden = true; announce(''); sync();
                const details = node('section'); output.append(details);
                const base = detailEndpoint ? detailEndpoint(item) : `/portal/api/students/${item.student_id}/programs/${item.pursuit_id}/appointments/`;
                selectedEditor = window.createAdvisingAppointments({ node, request, labels: t }).mount(details, base, {
                    student: item.student_id, pursuit: item.pursuit_id, owner, portal, selectedAppointment: item.id, onDenied: deny,
                    onBack: () => {
                        if (!live()) return;
                        selectedEditor = null; controls.hidden = navigation.hidden = false; restore = item.id; void load(query);
                    },
                });
            }
            function release(url) {
                clearTimeout(urls.get(url)); urls.delete(url); URL.revokeObjectURL(url);
            }
            async function downloadCalendar() {
                if (!live() || !canExport || exportJob || readJob || !current || selectedEditor) return;
                const job = { ticket: generation, source: current, query: currentQuery, controller: new AbortController() };
                exportJob = job; sync();
                const active = () => live() && exportJob === job && generation === job.ticket && current === job.source;
                const timeout = setTimeout(() => job.controller.abort(), 15000);
                downloadStatus.setAttribute('role', 'status'); downloadStatus.textContent = t.download_preparing;
                try {
                    const result = await request(exportEndpoint, 'POST', {
                        ...job.query, revision: job.source.revision,
                    }, job.controller.signal);
                    if (!active()) return;
                    if (job.controller.signal.aborted) throw new Error();
                    if (result?.revision !== job.source.revision || typeof result.calendar !== 'string'
                        || !result.calendar.startsWith('BEGIN:VCALENDAR\r\n')
                        || !result.calendar.endsWith('END:VCALENDAR\r\n')) throw new Error();
                    const file = new Blob([result.calendar], { type: 'text/calendar;charset=utf-8' });
                    if (file.size > 2097152) throw new Error();
                    const url = URL.createObjectURL(file); urls.set(url, setTimeout(() => release(url), 1000));
                    const link = node('a', { href: url, download: 'my-advising-appointments.ics', hidden: true });
                    root.append(link); link.click(); link.remove(); downloadStatus.textContent = t.download_started;
                } catch (error) {
                    if (!active()) return;
                    if ([401, 403].includes(error.status)) deny();
                    else if (error.status === 409) {
                        clear(); failedQuery = job.query;
                        announce(t.download_changed, true); sync();
                    }
                    else {
                        downloadStatus.setAttribute('role', 'alert'); downloadStatus.textContent = t.download_failed; downloadStatus.focus({ preventScroll: true });
                    }
                } finally {
                    clearTimeout(timeout);
                    if (exportJob === job) { exportJob = null; sync(); }
                }
            }
            const surface = root.closest('dialog, #record-drawer, .modal');
            function exit() {
                if (disposed) return;
                disposed = true; clear(); selectedEditor = null; restore = null; root.replaceChildren();
                for (const url of urls.keys()) release(url);
                observer.disconnect(); window.removeEventListener('pagehide', exit);
                surface?.removeEventListener('hidden.bs.offcanvas', exit); surface?.removeEventListener('hidden.bs.modal', exit); surface?.removeEventListener('close', exit);
            }
            const observer = new MutationObserver(() => { if (!live()) exit(); });
            observer.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'open', 'hidden', 'inert'] });
            window.addEventListener('pagehide', exit);
            surface?.addEventListener('hidden.bs.offcanvas', exit); surface?.addEventListener('hidden.bs.modal', exit); surface?.addEventListener('close', exit);
            const defaults = { view: 'week', include_cancelled: false };
            sync();
            if (initial) {
                if (valid(initial, defaults)) {
                    current = initial; currentQuery = Object.freeze({ date: initial.from, ...defaults }); draw(); sync();
                } else deny();
            } else if (initialError) {
                if ([401, 403].includes(initialError.status)) deny();
                else { failedQuery = Object.freeze(defaults); announce(t.calendar_failure, true); sync(); }
            } else void load(defaults);
            return { beforeLeave: () => selectedEditor?.beforeLeave() ?? true };
        },
    });
})();
