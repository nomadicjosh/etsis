/* Owned pursuit choices and selected readers share one private, guarded page context. */
(() => {
    'use strict';
    window.createStudentProgressWorkspace = ({ node, request, labels: t, renderProgress, renderAdvisors, renderStanding, actions,
        afterProgress, views, graduationLabel, otherActions, active = () => true }) => ({
        mount(container, students) {
            const root = node('section', { class: 'student-progress-workspace', 'aria-label': t.title });
            const notice = () => node('p', { role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true', tabindex: '-1', class: 'form-text text-break' });
            const status = notice(), choices = node('div', { class: 'portal-progress-cards' }), selectedHost = node('section', { 'aria-label': t.selected, hidden: true });
            let disposed = false, selected = null, generation = 0, owners = [];
            let returnHint = /^#pursuit-([0-7][0-9A-HJKMNP-TV-Z]{25})-([0-7][0-9A-HJKMNP-TV-Z]{25})$/.exec(window.location.hash);
            const live = () => !disposed && active() && window.privateWorkflowActive(root) && !root.closest('[hidden], [inert]');
            const say = (target, text, alert = false) => { target.textContent = text; target.setAttribute('role', alert ? 'alert' : 'status'); if (alert) target.focus({ preventScroll: true }); };
            const button = (label, run, primary = false) => {
                const control = node('button', { type: 'button', class: `btn mw-100 text-wrap ${primary ? 'campus-button' : 'campus-button-outline'}` }, label);
                control.addEventListener('click', () => {
                    if (!live() || !control.isConnected || control.disabled || control.closest('[hidden], [inert]')) return;
                    Promise.resolve().then(run).catch(() => { if (live()) say(status, t.view_failed, true); });
                }); return control;
            };
            const refresh = button(t.refresh, refreshAll);
            root.append(node('p', { class: 'campus-muted' }, t.intro), refresh, status, choices, selectedHost); container.append(root);
            const id = value => typeof value === 'string' && /^[0-9A-HJKMNP-TV-Z]{26}$/i.test(value);
            const text = value => typeof value === 'string' && value.length <= 2000;
            const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) && Number.isFinite(Date.parse(`${value}T12:00:00Z`))
                && new Date(`${value}T12:00:00Z`).toISOString().slice(0, 10) === value;
            const label = (key, row) => t[key].replace('{program}', row.program_code).replace('{term}', row.term_code);
            function childrenMayLeave() { return (selected?.children?.checkInEditor?.beforeLeave() ?? true) && (selected?.children?.appointmentEditor?.beforeLeave() ?? true); }
            function canRead() { if (!root.querySelector('[data-private-confirmation-pending]')) return true; childrenMayLeave(); return false; }
            function clearSelected() { generation++; selected = null; selectedHost.replaceChildren(); selectedHost.hidden = true; }
            function consumeReturn() {
                const hint = returnHint;
                returnHint = null;
                if (hint && window.location.hash === hint[0]) {
                    window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);
                }
            }
            function deny() {
                consumeReturn();
                clearSelected();
                for (const owner of owners) { owner.epoch++; owner.job = null; owner.failed = null; owner.pages = []; owner.trail.clear(); owner.content.replaceChildren(); owner.extras.replaceChildren(); sync(owner); say(owner.status, ''); }
                say(status, t.denied, true);
            }
            function current(context) {
                if (!live()) { exit(); return false; }
                return selected === context && context.ticket === generation;
            }
            function validList(data, student, after) {
                return data?.student_id === student && data.after === after && Array.isArray(data.items) && data.items.length <= 20
                    && (data.next_after === null || id(data.next_after) && data.next_after === data.items.at(-1)?.id)
                    && !data.items.some(item => item?.id === after)
                    && new Set(data.items.map(item => item?.id)).size === data.items.length && data.items.every(item => item && id(item.id)
                        && ['program_code', 'program_title', 'term_code'].every(key => text(item[key])) && ['active', 'closed'].includes(item.status)
                        && (item.catalog_year == null || text(item.catalog_year)));
            }
            function sync(owner) {
                if (!live()) return;
                owner.retry.hidden = !owner.failed; owner.retry.disabled = !!owner.job;
                owner.previous.hidden = !owner.pages[0]?.after; owner.previous.disabled = !!owner.job || !!owner.failed;
                owner.more.hidden = !owner.pages.at(-1)?.data.next_after; owner.more.disabled = !!owner.job || !!owner.failed;
                for (const control of owner.content.querySelectorAll('button')) control.disabled = !!owner.job || !!owner.failed;
                owner.content.setAttribute('aria-busy', owner.job ? 'true' : 'false');
            }
            async function refreshAll() {
                if (!live() || !canRead() || !childrenMayLeave()) return;
                clearSelected(); say(status, '');
                for (const owner of owners) {
                    owner.epoch++; owner.job = null; owner.pages = []; owner.trail.clear(); owner.content.replaceChildren();
                    void load(owner, { after: null, mode: 'reset', previous: null });
                }
            }
            async function load(owner, target, focus = null) {
                if (!live() || owner.job || !canRead()) return;
                const job = { ticket: ++owner.epoch, target: { ...target }, focus }; owner.job = job; owner.failed = null;
                say(owner.status, t.loading); sync(owner);
                const isCurrent = () => { if (!live()) { exit(); return false; } return owner.job === job && owner.epoch === job.ticket; };
                try {
                    const data = await request(`/portal/api/students/${owner.student.id}/degree-programs/`, 'POST', { after: job.target.after });
                    if (!isCurrent()) return;
                    if (!validList(data, owner.student.id, job.target.after)) { deny(); return; }
                    const page = { after: job.target.after, data };
                    const pages = job.target.mode === 'more' ? [...owner.pages, page].slice(-5) : job.target.mode === 'previous' ? [page, ...owner.pages].slice(0, 5) : [page];
                    const rows = pages.flatMap(page => page.data.items);
                    if (new Set(rows.map(row => row.id)).size !== rows.length) { deny(); return; }
                    owner.pages = pages; owner.trail.set(page.after, job.target.previous);
                    if (owner.trail.size > 100) owner.trail.delete(owner.trail.keys().next().value);
                    owner.extras.replaceChildren(); otherActions?.(owner.extras, owner.student, { active: live }); draw(owner); say(owner.status, ''); say(status, '');
                } catch (error) {
                    if (!isCurrent()) return;
                    if ([401, 403, 404].includes(error.status)) deny();
                    else { owner.failed = job.target; owner.restore = job.focus || owner.restore; say(owner.status, t.list_failed, true); }
                } finally {
                    if (owner.job === job) {
                        owner.job = null; sync(owner);
                        if (live() && !owner.failed && (job.focus || owner.restore)) {
                            consumeReturn();
                            (owner.content.querySelector(`[data-pursuit-id="${CSS.escape(job.focus || owner.restore)}"]`) || refresh).focus(); owner.restore = null;
                        } else if (live() && !owner.failed && returnHint && returnHint[1] === owner.student.id
                            && window.location.hash === returnHint[0] && owner.pages.length) {
                            const destination = owner.content.querySelector(`[data-pursuit-id="${returnHint[2]}"]`);
                            const focus = [document.body, owner.status, owner.retry, owner.more, owner.previous].includes(document.activeElement);
                            if (destination) {
                                consumeReturn();
                                if (focus) destination.focus();
                            } else {
                                const more = owner.pages.at(-1).data.next_after;
                                say(owner.status, more ? t.return_more : t.return_missing);
                                if (!more) consumeReturn();
                                if (focus) owner.status.focus();
                            }
                        }
                    }
                }
            }
            function draw(owner) {
                owner.content.replaceChildren();
                for (const page of owner.pages) for (const row of page.data.items) {
                    const review = button(label('review', row), () => show(owner, row, page.after), true); review.dataset.pursuitId = row.id;
                    owner.content.append(node('article', { class: 'mb-3 text-break' }, node('h3', {}, `${row.program_code} · ${row.program_title}`),
                        node('p', { class: 'campus-muted' }, `${row.status === 'closed' ? t.closed : t.active} · ${t.term} ${row.term_code} · ${row.catalog_year || t.catalog_unknown}`),
                        node('div', { class: 'd-flex gap-2 flex-wrap' }, review, button(graduationLabel, () => show(owner, row, page.after, 'graduation')),
                            button(label('records', row), () => show(owner, row, page.after, 'records')))));
                }
                if (!owner.pages.some(page => page.data.items.length)) owner.content.append(node('p', { role: 'status' }, t.empty));
            }
            function show(owner, row, origin, mode = 'review') {
                if (!live() || owner.job || owner.failed || !(owner.pages.some(page => page.data.items.includes(row)) || selected?.row === row) || !canRead() || !childrenMayLeave()) return;
                clearSelected();
                const context = { owner, row, origin, mode, ticket: generation, jobs: {}, children: node('section') }; selected = context;
                const guard = { active: () => current(context), denied: () => { if (current(context)) deny(); } };
                context.guard = guard;
                selectedHost.hidden = false;
                selectedHost.append(node('h2', { class: 'h4' }, `${row.program_code} · ${row.program_title}`),
                    node('div', { class: 'd-flex gap-2 flex-wrap my-3' }, button(t.back, () => {
                        if (!canRead() || !childrenMayLeave()) return;
                        clearSelected(); void load(owner, { after: origin, mode: 'reset', previous: owner.trail.get(origin) ?? null }, row.id);
                    }), button(t.refresh_review, () => show(owner, row, origin, mode))));
                if (mode !== 'review') { mountView(context); return; }
                selectedHost.append(context.children);
                context.advising = actions(context.children, owner.student.id, row.id, guard);
                for (const kind of ['advisors', 'standing', 'progress']) {
                    const title = kind === 'progress' ? t.degree : t[kind], output = node('div'), message = notice();
                    const retry = button(t[`retry_${kind}`], () => read(context, kind));
                    context[kind] = { output, message, retry };
                    selectedHost.append(node('section', { class: 'mb-4', 'aria-label': title }, message, retry, output));
                    void read(context, kind);
                }
            }
            function advisingLinks(context) {
                const links = node('div', { class: 'd-flex gap-2 flex-wrap my-3' });
                for (const [kind, open] of Object.entries(context.advising)) {
                    const link = button(t['progress_' + kind], () => {
                        if (!current(context) || !links.isConnected) return;
                        const host = open();
                        if (!host || !current(context)) return;
                        context.returnLink?.remove();
                        const back = button(t.return_progress, () => {
                            if (!current(context) || !link.isConnected) return;
                            back.remove();
                            link.focus();
                        });
                        context.returnLink = back;
                        host.prepend(back);
                        back.focus();
                    });
                    links.append(link);
                }
                return links;
            }
            async function validRead(data, kind, context) {
                const student = context.owner.student.id, pursuit = context.row.id;
                if (kind === 'progress') {
                    if (!data || !['review', 'needs_selection', 'needs_review', 'inconsistent', 'limited'].includes(data.status)) return false;
                    const input = new TextEncoder().encode(`degree-progress:${student}:${pursuit}`);
                    const digest = new Uint8Array(await crypto.subtle.digest('SHA-256', input));
                    return data.review_scope === Array.from(digest, byte => byte.toString(16).padStart(2, '0')).join('');
                }
                if (data?.student_id !== student || data.pursuit_id !== pursuit || data.pursuit_status !== context.row.status) return false;
                if (!data || !Array.isArray(data.items) || data.items.length > 50 || !date(data.as_of)) return false;
                if (kind === 'advisors') return data.items.every(row => row && text(row.name) && ['primary', 'additional'].includes(row.role) && date(row.starts_on) && (row.ends_on === null || date(row.ends_on) && row.ends_on >= row.starts_on));
                return data.items.every(row => row && text(row.code) && text(row.title) && date(row.starts_on) && (row.ends_on === null || date(row.ends_on) && row.ends_on >= row.starts_on));
            }
            async function read(context, kind) {
                if (!current(context) || context.jobs[kind] || !canRead()) return;
                if (kind === 'progress') {
                    context.returnLink?.remove();
                    context.links?.remove();
                }
                const job = {}; context.jobs[kind] = job;
                const panel = context[kind]; panel.retry.hidden = true; panel.output.replaceChildren();
                say(panel.message, kind === 'progress' ? t.reviewing : t[`${kind}_loading`]);
                const isCurrent = () => current(context) && context.jobs[kind] === job;
                try {
                    const path = kind === 'progress' ? 'degree-progress' : kind;
                    const data = await request(`/portal/api/students/${context.owner.student.id}/programs/${context.row.id}/${path}/`, 'POST', {});
                    if (!isCurrent()) return;
                    const valid = await validRead(data, kind, context);
                    if (!isCurrent()) return;
                    if (!valid) { deny(); return; }
                    if (kind === 'progress') {
                        const reportPdf = `/portal/api/students/${context.owner.student.id}/programs/${context.row.id}/degree-audit/pdf/`;
                        for (const view of [data, ...(Array.isArray(data.components) ? data.components.map(item => item?.progress) : [])])
                            if (view?.report) view.report_pdf_url = reportPdf;
                        // A combined review links the same PDF, which holds every component's report.
                        if (Array.isArray(data.components) && data.components.some(item => item?.progress?.report)) data.report_pdf_url = reportPdf;
                        renderProgress(panel.output, data, () => { if (current(context)) void read(context, kind); });
                        context.links = advisingLinks(context);
                        panel.output.after(context.links);
                        const extra = node('div'); panel.output.append(extra);
                        const dependency = { active: () => current(context) && panel.output.contains(extra),
                            denied: () => { if (current(context) && panel.output.contains(extra)) deny(); } };
                        afterProgress?.(extra, context.owner.student.id, context.row.id, dependency);
                    } else if (kind === 'advisors') {
                        renderAdvisors(panel.output, data);
                    } else {
                        renderStanding(panel.output, data, { student: context.owner.student.id, pursuit: context.row.id });
                    }
                    say(panel.message, '');
                } catch (error) {
                    if (!isCurrent()) return;
                    if ([401, 403, 404].includes(error.status)) deny();
                    else { panel.output.replaceChildren(); panel.retry.hidden = false; say(panel.message, t[`${kind}_failed`], true); }
                } finally { if (context.jobs[kind] === job) delete context.jobs[kind]; }
            }
            async function mountView(context) {
                if (!current(context) || context.jobs.view || !canRead()) return;
                const job = { failed: false }; context.jobs.view = job; context.viewToken = job;
                if (!context.view) {
                    context.view = { output: node('div'), message: notice(), retry: button(t.retry_view, () => mountView(context)) };
                    selectedHost.append(context.view.message, context.view.retry, context.view.output);
                }
                const view = context.view; view.output.replaceChildren(); view.retry.hidden = true; say(view.message, t.view_loading);
                const viewCurrent = () => current(context) && context.viewToken === job;
                const guard = { active: viewCurrent, denied: () => { if (viewCurrent()) deny(); }, failed: () => {
                    if (!viewCurrent()) return;
                    job.failed = true; say(view.message, t.view_failed, true); view.retry.hidden = false;
                } };
                try { await views[context.mode](view.output, context.owner.student.id, context.row.id, guard); if (current(context) && !job.failed) say(view.message, ''); }
                catch (error) { if (current(context)) { if ([401, 403, 404].includes(error.status)) deny(); else guard.failed(); } }
                finally { if (context.jobs.view === job) delete context.jobs.view; }
            }
            function exit() {
                if (disposed) return;
                disposed = true; clearSelected();
                for (const owner of owners) { owner.epoch++; owner.job = null; owner.failed = null; owner.pages = []; owner.trail.clear(); owner.restore = null; }
                owners = []; root.replaceChildren(); observer.disconnect(); window.removeEventListener('pagehide', exit);
            }
            const observer = new MutationObserver(() => { if (!live()) exit(); });
            observer.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'open', 'hidden', 'inert'] });
            window.addEventListener('pagehide', exit);
            if (!Array.isArray(students) || students.length > 50 || new Set(students.map(student => student?.id)).size !== students.length || students.some(student => !student || !id(student.id))) {
                consumeReturn();
                say(status, t.denied, true); refresh.disabled = true;
            } else if (!students.length) {
                consumeReturn();
                root.replaceChildren(node('h2', {}, t.no_student), node('p', {}, t.no_student_help));
            } else {
                if (returnHint && !students.some(student => student.id === returnHint[1])) consumeReturn();
                for (const student of students) {
                    const owner = { student, pages: [], trail: new Map(), job: null, failed: null, epoch: 0, restore: null, content: node('div'), extras: node('div'), status: notice() };
                    owner.retry = button(t.retry_list, () => owner.failed && load(owner, owner.failed));
                    owner.previous = button(t.previous, () => {
                        const after = owner.trail.get(owner.pages[0]?.after) ?? null;
                        return load(owner, { after, mode: 'previous', previous: owner.trail.get(after) ?? null });
                    });
                    owner.more = button(t.more, () => load(owner, { after: owner.pages.at(-1).data.next_after, mode: 'more', previous: owner.pages.at(-1).after }));
                    owner.retry.hidden = owner.previous.hidden = owner.more.hidden = true;
                    choices.append(node('section', { class: 'portal-progress-card' }, node('h2', {}, t.title), owner.extras, owner.status, owner.retry, owner.content,
                        node('nav', { class: 'd-flex gap-2 flex-wrap', 'aria-label': t.title }, owner.previous, owner.more)));
                    owners.push(owner);
                }
                requestAnimationFrame(() => { if (live()) void refreshAll(); else exit(); });
            }
            return { beforeLeave: childrenMayLeave };
        },
    });
})();
