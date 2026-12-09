/* Exact course-query recovery is independent of the private schedule draft. */
(() => {
    'use strict';
    window.createRegistrationDiscovery = ({ node, request, labels: t, eligibility: e, terms, control, selectOptions, card,
        active, denied }) => ({
        mount(container) {
            const root = node('section', { class: 'registration-discovery', 'aria-label': t.catalog_title });
            const form = node('form', { class: 'campus-catalog-filters' });
            const term = control(form, 'term', t.term, 'select');
            selectOptions(term, terms.map(item => ({ id: item.id, label: item.code })), t.all_terms);
            const params = new URLSearchParams(location.search);
            if (terms.some(item => item.id === params.get('term'))) term.value = params.get('term');
            const query = control(form, 'q', t.query, 'search', { maxlength: 80, placeholder: t.placeholder });
            const submit = node('button', { class: 'btn campus-button', type: 'submit' }, t.find); form.append(submit);
            const message = node('p', { role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true', tabindex: '-1', class: 'form-text text-break' });
            const grid = node('div', { class: 'campus-course-grid' });
            const retry = node('button', { type: 'button', class: 'btn campus-button-outline', hidden: true }, t.retry);
            const more = node('button', { type: 'button', class: 'btn campus-button-outline', hidden: true }, t.more);
            const selectedNote = node('p', { class: 'form-text' }, e.selected_section);
            const clear = node('button', { type: 'button', class: 'btn campus-button-outline' }, e.all_sections);
            const courseNote = node('p', { class: 'form-text' }, t.focused_course);
            const clearCourse = node('button', { type: 'button', class: 'btn campus-button-outline' }, e.all_courses);
            const inspectionNote = node('p', { class: 'form-text', hidden: true }, t.planned_section_note);
            const backToPlan = node('button', { type: 'button', class: 'btn campus-button-outline', hidden: true }, t.back_to_plan);
            const filtersHelp = node('p', { class: 'form-text' }, t.filters_help);
            let course = params.get('course') || '';
            let section = params.get('section') || '', disposed = false, source = null, job = null, failed = null, epoch = 0, after = '', count = 0;
            let inspection = null;
            const cursors = new Set(), ids = new Set();
            selectedNote.hidden = clear.hidden = !section;
            courseNote.hidden = clearCourse.hidden = !course;
            root.append(node('h2', { class: 'h4 mt-5 mb-4' }, t.catalog_title), form,
                filtersHelp, courseNote, selectedNote,
                node('div', { class: 'd-flex flex-wrap gap-2' }, clearCourse, clear), inspectionNote, backToPlan, message, retry, grid, more);
            container.append(root);
            const live = () => !disposed && active() && window.privateWorkflowActive(root) && !root.closest('[hidden], [inert]');
            const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
            const text = value => typeof value === 'string' && value.length <= 20000;
            const integer = value => (typeof value === 'number' || typeof value === 'string' && /^(0|[1-9][0-9]{0,9})$/.test(value))
                && Number.isSafeInteger(Number(value)) && Number(value) >= 0 && Number(value) <= 2000000000;
            if (section && !id(section)) { section = ''; selectedNote.hidden = clear.hidden = true; }
            const current = value => live() && value.epoch === epoch && source?.term === value.term && source?.q === value.q && source?.section === value.section && source?.course === value.course;
            function say(value, alert = false) { message.textContent = value; message.setAttribute('role', alert ? 'alert' : 'status'); if (alert && !document.querySelector('.modal.show')) message.focus({ preventScroll: true }); }
            function valid(data, value) {
                const next = data?.next_after || '';
                return data && Array.isArray(data.items) && data.items.length <= 24 && (!next || id(next) && next !== value.after && !cursors.has(next) && data.items.length > 0)
                    && (!inspection || !next && data.items.length <= 1)
                    && data.items.every(item => item && id(item.id) && id(item.term_id) && (!value.term || item.term_id === value.term)
                        && (!value.section || item.id === value.section) && (!value.course || item.course_id === value.course)
                        && text(item.course_code) && text(item.section_code) && text(item.title)
                        && text(item.term_code) && integer(item.capacity) && integer(item.enrolled) && integer(item.credits_milli)
                        && integer(item.fee_minor) && typeof item.currency === 'string' && /^[A-Z]{3}$/.test(item.currency)
                        && [0, 1, '0', '1', false, true].includes(item.web_registration)
                        && (!item.student_selectable_credits || item.credit_policy && integer(item.credit_policy.minimum_milli) && integer(item.credit_policy.maximum_milli)))
                    && new Set(data.items.map(item => item.id)).size === data.items.length
                    && (!value.append || data.items.every(item => !ids.has(item.id)));
            }
            function invalidate() { epoch++; job = failed = null; source = null; after = ''; count = 0; ids.clear(); cursors.clear(); grid.replaceChildren(); more.hidden = retry.hidden = true; }
            async function read(value) {
                if (!current(value) || job) return;
                const restoreFocus = [retry, more].includes(document.activeElement);
                const ticket = {}; job = ticket; failed = null; retry.hidden = true; more.disabled = true; say(t.loading);
                if (restoreFocus) message.focus({ preventScroll: true });
                try {
                    const data = await request(`/portal/api/courses/?${new URLSearchParams({
                        term: value.term, q: value.q, section: value.section, after: value.after,
                        ...(value.course ? { course: value.course } : {}),
                    })}`);
                    if (!current(value) || job !== ticket) return;
                    if (!valid(data, value)) { invalidate(); say(t.invalid, true); return; }
                    if (count + data.items.length > 1000) { more.hidden = true; say(t.limit, true); return; }
                    if (value.after) cursors.add(value.after);
                    if (!value.append) grid.replaceChildren();
                    let first = null;
                    for (const item of data.items) {
                        ids.add(item.id);
                        const result = card(item, !!inspection);
                        first ||= result;
                        result.addEventListener('click', event => {
                            if (!current(value) || !result.isConnected) { event.preventDefault(); event.stopImmediatePropagation(); }
                        }, true);
                        grid.append(result);
                    }
                    count += data.items.length; after = data.next_after || ''; more.hidden = !after;
                    if (!count) grid.append(node('h3', { class: 'h5' }, inspection ? t.planned_section_missing : t.empty),
                        node('p', {}, inspection ? t.planned_section_missing_help : value.course ? t.focused_empty_help : t.empty_help));
                    say(count === 1 ? t.count_one : t.count.replace('{count}', count));
                    if (document.activeElement === message) {
                        const destination = first?.querySelector('h3') || (inspection ? grid.querySelector('h3') : null) || grid;
                        destination.tabIndex = -1; destination.focus({ preventScroll: true });
                    }
                } catch (error) {
                    if (!current(value) || job !== ticket) return;
                    if ([401, 403, 404].includes(error.status)) { invalidate(); denied(); }
                    else { failed = value; retry.hidden = false; say(inspection ? t.planned_section_failed : t.failed, true); }
                } finally { if (job === ticket) { job = null; more.disabled = false; } }
            }
            function search(applied = null) {
                if (!live()) return;
                invalidate();
                if (course && (!id(course) || course !== course.toUpperCase())) {
                    courseNote.hidden = true;
                    say(t.invalid_course_filter, true);
                    return;
                }
                source = applied || { term: term.value, q: query.value, section, course };
                void read({ ...source, epoch, after: '', append: false });
            }
            function inspect(item, returnFocus) {
                if (!live() || !id(item?.id) || !id(item.term_id)) return;
                if (!inspection) inspection = { source, section, course, returnFocus };
                else inspection.returnFocus = returnFocus;
                filtersHelp.hidden = form.hidden = selectedNote.hidden = clear.hidden = courseNote.hidden = clearCourse.hidden = true;
                inspectionNote.hidden = backToPlan.hidden = false;
                section = item.id; course = '';
                message.focus();
                search({ term: item.term_id, q: '', section, course });
            }
            backToPlan.addEventListener('click', () => {
                if (!live() || !inspection) return;
                const saved = inspection; inspection = null;
                section = saved.section; course = saved.course;
                inspectionNote.hidden = backToPlan.hidden = true;
                filtersHelp.hidden = form.hidden = false;
                selectedNote.hidden = clear.hidden = !section;
                courseNote.hidden = clearCourse.hidden = !course;
                search(saved.source);
                saved.returnFocus();
            });
            form.addEventListener('submit', event => { event.preventDefault(); if (!inspection) search(); });
            retry.addEventListener('click', () => { if (failed && current(failed)) void read(failed); });
            more.addEventListener('click', () => { if (!more.hidden && !more.disabled && source && after && live() && !job && !failed) void read({ ...source, epoch, after, append: true }); });
            clear.addEventListener('click', () => { if (live() && !inspection) { section = ''; clear.hidden = selectedNote.hidden = true; search(); } });
            clearCourse.addEventListener('click', () => {
                if (!live() || inspection) return;
                course = '';
                clearCourse.hidden = courseNote.hidden = true;
                const url = new URL(location.href);
                url.searchParams.delete('course');
                window.history.replaceState(window.history.state, '', url);
                message.focus({ preventScroll: true });
                search();
            });
            function dispose() { if (disposed) return; disposed = true; inspection = null; invalidate(); root.replaceChildren(); observer.disconnect(); window.removeEventListener('pagehide', dispose); }
            const observer = new MutationObserver(() => { if (!live()) dispose(); });
            requestAnimationFrame(() => { if (!live()) dispose(); else { observer.observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'hidden', 'inert'] }); search(); } });
            window.addEventListener('pagehide', dispose);
            return { dispose, inspect };
        },
    });
})();
