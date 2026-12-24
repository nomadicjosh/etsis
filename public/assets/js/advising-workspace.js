/* Current advisor scope owns its worklist, selected private reads and guarded child workflows. */
(() => {
    'use strict';
    let sequence = 0;
    window.createAdvisingWorkspace = ({ node, request, labels: t, renderProgress, renderStanding, actions,
        privacyCheck = null, afterProgress = null, mountAvailability, active = () => true }) => ({
        mount(container, { studentLink = false } = {}) {
            const root = node('section', { class: 'advising-workspace', 'aria-label': t.title });
            const availability = node('section', { class: 'mb-4', 'aria-label': t.availability }), availabilityBody = node('div');
            const status = (label = '') => node('p', { role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true', tabindex: '-1', class: 'form-text text-break' }, label);
            const listStatus = status(), availabilityStatus = status(t.availability_loading), list = node('div', { class: 'portal-progress-cards' });
            const selectedHost = node('section', { class: 'mt-4', 'aria-label': t.selected, hidden: true });
            let disposed = false, packet = null, committed = { search: '', after: null, stack: [] }, listJob = null, failedList = null, listGeneration = 0, restore = null;
            let selected = null, selectedGeneration = 0, availabilityJob = null, availabilityEditor = null;
            const live = () => !disposed && active() && window.privateWorkflowActive(root) && !root.closest('[hidden], [inert]');
            const announce = (target, value, alert = false) => { target.textContent = value; target.setAttribute('role', alert ? 'alert' : 'status'); if (alert) target.focus({ preventScroll: true }); };
            const button = (label, run, primary = false) => {
                const control = node('button', { type: 'button', class: `btn mw-100 text-wrap ${primary ? 'campus-button' : 'campus-button-outline'}` }, label);
                control.addEventListener('click', () => {
                    if (!live() || !control.isConnected || control.disabled) return;
                    Promise.resolve().then(run).catch(() => { if (live()) announce(listStatus, t.list_failed, true); });
                }); return control;
            };
            const retryAvailability = button(t.retry_availability, capability);
            availability.append(availabilityStatus, retryAvailability, availabilityBody);
            const input = node('input', { id: `advisee-search-${++sequence}`, type: 'search', maxlength: '80', class: 'form-control' });
            const search = node('button', { type: 'submit', class: 'btn campus-button mt-2 mw-100 text-wrap' }, t.search);
            const form = node('form', { class: 'mb-3' }, node('label', { for: input.id, class: 'form-label' }, t.find), input, search);
            const refresh = button(t.refresh, () => load({ search: input.value, after: null, stack: [] }));
            const retryList = button(t.retry_list, () => failedList && load(failedList));
            const previous = button(t.previous, () => load({ ...committed, after: committed.stack.at(-1), stack: committed.stack.slice(0, -1) }));
            const more = button(t.more, () => packet?.next_after && load({ ...committed, after: packet.next_after, stack: [...committed.stack, committed.after] }));
            const limit = status(t.limit);
            const navigation = node('nav', { class: 'd-flex gap-2 flex-wrap my-3', 'aria-label': t.pages }, previous, more);
            root.append(availability,
                ...(studentLink ? [node('p', {}, t.student_help), node('a', { href: '/portal/student/progress/', class: 'campus-button secondary' }, t.student_link)] : []),
                node('h2', {}, t.title), node('p', { class: 'campus-muted' }, t.intro), form,
                node('div', { class: 'd-flex gap-2 flex-wrap' }, refresh, retryList), listStatus, list, navigation, limit, selectedHost);
            container.append(root);
            const id = value => typeof value === 'string' && /^[0-9A-HJKMNP-TV-Z]{26}$/i.test(value);
            const text = value => typeof value === 'string' && value.length <= 2000;
            const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) && Number.isFinite(Date.parse(`${value}T12:00:00Z`))
                && new Date(`${value}T12:00:00Z`).toISOString().slice(0, 10) === value;
            const key = item => `${item.student_id}:${item.pursuit_id}`;
            function closeListPrivacy() {
                const disclosure = list.querySelector('[data-advisee-privacy][open]');
                if (disclosure) disclosure.open = false;
            }
            function validList(data) {
                return data && Array.isArray(data.items) && data.items.length <= 20 && (data.next_after === null || id(data.next_after))
                    && new Set(data.items.map(item => item && key(item))).size === data.items.length
                    && data.items.every(item => item && id(item.student_id) && id(item.pursuit_id) && text(item.name) && text(item.institutional_id)
                        && item.program && text(item.program.code) && text(item.program.title) && item.entry_term && text(item.entry_term.code));
            }
            function sync() {
                if (!live()) return;
                search.disabled = refresh.disabled = !!listJob;
                retryList.hidden = !failedList; retryList.disabled = !!listJob;
                previous.hidden = !packet || !committed.stack.length; previous.disabled = !!listJob || !!failedList;
                more.hidden = !packet?.next_after || committed.stack.length >= 50; more.disabled = !!listJob || !!failedList;
                limit.hidden = !packet?.next_after || committed.stack.length < 50;
                for (const control of list.querySelectorAll('button')) control.disabled = !!listJob || !!failedList;
                list.setAttribute('aria-busy', listJob ? 'true' : 'false');
            }
            function childrenMayLeave() {
                return (selected?.children.checkInEditor?.beforeLeave() ?? true) && (selected?.children.appointmentEditor?.beforeLeave() ?? true);
            }
            function beforeLeave() { return childrenMayLeave() && (availabilityEditor?.beforeLeave() ?? true); }
            function canReadCurrent() {
                if (!root.querySelector('[data-private-confirmation-pending]')) return true;
                beforeLeave(); return false;
            }
            function clearSelected() {
                selectedGeneration++; selected = null; selectedHost.replaceChildren(); selectedHost.hidden = true;
            }
            function deny() {
                listGeneration++; listJob = null; failedList = null; packet = null; restore = null;
                input.value = ''; committed = { search: '', after: null, stack: [] }; list.replaceChildren(); clearSelected(); sync(); announce(listStatus, t.denied, true);
            }
            function current(job) {
                if (!live()) { exit(); return false; }
                return listJob === job && job.ticket === listGeneration;
            }
            function selectedCurrent(context) {
                if (!live()) { exit(); return false; }
                return selected === context && context.ticket === selectedGeneration;
            }
            input.addEventListener('input', () => {
                if (!live()) return;
                listGeneration++; listJob = null; failedList = null; packet = null; list.replaceChildren(); announce(listStatus, ''); sync();
            });
            form.addEventListener('submit', event => { event.preventDefault(); if (live() && form.reportValidity()) void load({ search: input.value, after: null, stack: [] }); });
            async function load(target, focus = null) {
                if (!live() || listJob || !canReadCurrent() || !childrenMayLeave()) return;
                closeListPrivacy();
                clearSelected();
                const job = { ticket: ++listGeneration, target: { ...target, stack: [...target.stack] }, focus }; listJob = job; failedList = null;
                announce(listStatus, t.loading); sync();
                try {
                    const data = await request('/portal/api/advising/', 'POST', { search: job.target.search, ...(job.target.after ? { after: job.target.after } : {}) });
                    if (!current(job)) return;
                    if (!validList(data)) { deny(); return; }
                    packet = data; committed = job.target; input.value = committed.search; drawList(); announce(listStatus, '');
                } catch (error) {
                    if (!current(job)) return;
                    if ([401, 403, 404].includes(error.status)) deny();
                    else { failedList = job.target; restore = job.focus || restore; input.value = committed.search; announce(listStatus, t.list_failed, true); }
                } finally {
                    if (listJob === job) {
                        listJob = null; sync();
                        if (live() && packet && !failedList && (job.focus || restore)) {
                            (list.querySelector(`[data-advisee-key="${CSS.escape(job.focus || restore)}"]`) || search).focus(); restore = null;
                        }
                    }
                }
            }
            function drawList() {
                list.replaceChildren();
                for (const item of packet.items) {
                    const open = button(t.open, () => show(item), true); open.dataset.adviseeKey = key(item);
                    list.append(node('article', { class: 'portal-progress-card text-break' }, node('h3', {}, item.name),
                        node('p', { class: 'campus-muted' }, `${item.institutional_id} · ${item.program.code} · ${item.program.title} · ${item.entry_term.code}`),
                        open, privacyCheck?.(item, () => live() && list.contains(open) && !listJob && !failedList)));
                }
                if (!packet.items.length) list.append(node('p', { role: 'status' }, t.empty));
            }
            function show(item) {
                if (!live() || listJob || failedList || !(packet?.items.includes(item) || selected?.item === item) || !canReadCurrent() || !childrenMayLeave()) return;
                closeListPrivacy();
                clearSelected();
                const children = node('section'), progressBody = node('div'), standingBody = node('div'), extra = node('div');
                const progressStatus = status(t.reviewing), standingStatus = status(t.standing_loading);
                const context = { item, children, progressBody, standingBody, extra, progressStatus, standingStatus, ticket: selectedGeneration, jobs: {} }; selected = context;
                const refreshReview = () => { if (selectedCurrent(context)) show(item); };
                const back = button(t.back, () => load(committed, key(item)));
                context.retryProgress = button(t.retry_progress, () => readSelected(context, 'progress'));
                context.retryStanding = button(t.retry_standing, () => readSelected(context, 'standing'));
                selectedHost.hidden = false;
                selectedHost.replaceChildren(node('h2', { class: 'h4' }, `${item.name} · ${item.program.code}`),
                    node('div', { class: 'd-flex gap-2 flex-wrap mb-3' }, back, button(t.refresh_review, refreshReview)), children,
                    node('section', { class: 'mb-4', 'aria-label': t.standing }, standingStatus, context.retryStanding, standingBody),
                    node('section', { class: 'mb-4', 'aria-label': t.degree }, progressStatus, context.retryProgress, progressBody, extra));
                actions(children, item, { active: () => selectedCurrent(context), denied: () => { if (selectedCurrent(context)) deny(); } }); void readSelected(context, 'progress'); void readSelected(context, 'standing');
            }
            function validRead(data, kind, item) {
                if (data?.student_id !== item.student_id || data.pursuit_id !== item.pursuit_id) return false;
                if (kind === 'progress') return ['review', 'needs_selection', 'needs_review', 'limited', 'inconsistent'].includes(data.status);
                return Array.isArray(data.items) && data.items.length <= 50 && date(data.as_of)
                    && data.items.every(item => item && text(item.code) && text(item.title) && date(item.starts_on) && (item.ends_on === null || date(item.ends_on) && item.ends_on >= item.starts_on));
            }
            async function readSelected(context, kind) {
                if (!selectedCurrent(context) || context.jobs[kind] || !canReadCurrent()) return;
                const job = {}; context.jobs[kind] = job;
                const progress = kind === 'progress', output = progress ? context.progressBody : context.standingBody;
                const message = progress ? context.progressStatus : context.standingStatus, retry = progress ? context.retryProgress : context.retryStanding;
                retry.hidden = true; output.replaceChildren(); if (progress) context.extra.replaceChildren();
                announce(message, progress ? t.reviewing : t.standing_loading);
                const isCurrent = () => selectedCurrent(context) && context.jobs[kind] === job;
                try {
                    const data = await request(`/portal/api/advising/students/${context.item.student_id}/programs/${context.item.pursuit_id}/${kind}/`, 'POST', {});
                    if (!isCurrent()) return;
                    if (!validRead(data, kind, context.item)) { deny(); return; }
                    if (progress) {
                        // Advisor PDF of the same audited read (degree-audit-report.js shows the link).
                        const reportPdf = `/portal/api/advising/students/${context.item.student_id}/programs/${context.item.pursuit_id}/progress/pdf/`;
                        for (const view of [data, ...(Array.isArray(data.components) ? data.components.map(item => item?.progress) : [])])
                            if (view?.report) view.report_pdf_url = reportPdf;
                        // A combined review links the same PDF, which holds every component's report.
                        if (Array.isArray(data.components) && data.components.some(item => item?.progress?.report)) data.report_pdf_url = reportPdf;
                        renderProgress(output, data, () => { if (selectedCurrent(context)) void readSelected(context, 'progress'); });
                        afterProgress?.(context.extra, context.item, { active: () => selectedCurrent(context), refresh: () => { if (selectedCurrent(context)) show(context.item); }, denied: () => { if (selectedCurrent(context)) deny(); } });
                    } else renderStanding(output, data);
                    announce(message, '');
                } catch (error) {
                    if (!isCurrent()) return;
                    if ([401, 403, 404].includes(error.status)) deny();
                    else { output.replaceChildren(); if (progress) context.extra.replaceChildren(); retry.hidden = false; announce(message, progress ? t.progress_failed : t.standing_failed, true); }
                } finally { if (context.jobs[kind] === job) delete context.jobs[kind]; }
            }
            async function capability() {
                if (!live() || availabilityJob || availabilityEditor) return;
                const job = {}; availabilityJob = job; retryAvailability.hidden = true; availabilityBody.replaceChildren(); announce(availabilityStatus, t.availability_loading);
                try {
                    const data = await request('/portal/api/advising-availability/context/', 'POST', {});
                    if (!live()) { exit(); return; }
                    if (availabilityJob !== job) return;
                    if (typeof data?.can_manage !== 'boolean') throw new Error();
                    announce(availabilityStatus, '');
                    if (data.can_manage) availabilityBody.append(button(t.mine, () => {
                        if (!live() || availabilityEditor) return;
                        availabilityBody.replaceChildren(); availabilityEditor = mountAvailability(availabilityBody);
                    }, true));
                } catch {
                    if (!live()) { exit(); return; }
                    if (availabilityJob !== job) return;
                    announce(availabilityStatus, t.availability_failed, true); retryAvailability.hidden = false;
                } finally { if (availabilityJob === job) availabilityJob = null; }
            }
            function exit() {
                if (disposed) return;
                disposed = true; listGeneration++; listJob = null; failedList = null; packet = null; committed = { search: '', after: null, stack: [] }; restore = null;
                availabilityJob = null; availabilityEditor = null; clearSelected(); root.replaceChildren(); observer.disconnect(); window.removeEventListener('pagehide', exit);
            }
            const observer = new MutationObserver(() => { if (!root.isConnected || !active() || root.closest('[hidden], [inert]')) exit(); });
            observer.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['hidden', 'inert'] });
            window.addEventListener('pagehide', exit); retryAvailability.hidden = true; sync();
            requestAnimationFrame(() => { if (live()) { void capability(); void load(committed); } else exit(); });
            return { beforeLeave };
        },
    });
})();
