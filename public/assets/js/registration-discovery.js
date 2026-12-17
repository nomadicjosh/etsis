/* Exact course-query recovery is independent of the private schedule draft. */
(() => {
    'use strict';
    window.createTermFinder = ({ node, request, labels, select, terms, active }) => {
        const details = node('details', { class: 'mb-3', hidden: terms.length < 100 },
            node('summary', { class: 'campus-text-link mb-2' }, labels.search_terms));
        const input = node('input', { type: 'search', class: 'form-control', required: true, maxlength: 22 });
        const form = node('form', { class: 'd-flex flex-wrap gap-2 align-items-end' },
            node('label', { class: 'form-label mb-0' }, labels.term_code, input),
            node('button', { class: 'btn campus-button-outline', type: 'submit' }, labels.find_terms));
        const status = node('p', { role: 'status', tabindex: '-1', class: 'mt-2' });
        const results = node('div', { class: 'd-flex flex-wrap gap-2' });
        const more = node('button', { type: 'button', class: 'btn campus-button-outline mt-2', hidden: true }, labels.more_terms);
        details.append(form, status, results, more);
        let after = '', serial = 0;
        const live = () => details.open && active() && details.isConnected && !details.closest('[inert], [hidden]') && !select.disabled;
        function clear() {
            serial++;
            results.replaceChildren();
            status.textContent = after = '';
            more.hidden = true;
        }
        details.addEventListener('toggle', () => { if (!details.open) clear(); });
        input.addEventListener('input', clear);
        function choose(item) {
            if (!live()) return;
            if (!terms.some(term => term.id === item.id)) terms.push(item);
            if (![...select.options].some(option => option.value === item.id)) {
                select.append(node('option', { value: item.id }, item.code));
            }
            select.value = item.id;
            select.dispatchEvent(new Event('change', { bubbles: true }));
            details.open = false;
            select.focus();
        }
        async function search(cursor) {
            if (!live()) return;
            const q = input.value.trim();
            if (!q) { input.value = ''; input.reportValidity(); return; }
            const ticket = ++serial;
            const current = () => ticket === serial && live() && input.value.trim() === q;
            more.hidden = true;
            results.replaceChildren();
            status.textContent = labels.loading_terms;
            status.focus();
            try {
                const data = await request('/portal/api/terms/?' + new URLSearchParams({ q, after: cursor }));
                if (!current()) return;
                let last = cursor;
                if (!Array.isArray(data?.items) || data.items.length > 20 || !data.items.every(item => {
                    if (typeof item?.id !== 'string' || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(item.id)
                        || item.id <= last || typeof item.code !== 'string' || !item.code.trim()
                        || Array.from(item.code).length > 22 || !item.code.toLowerCase().includes(q.toLowerCase())) return false;
                    last = item.id;
                    return true;
                }) || !(data.next_after === null || data.items.length === 20 && data.next_after === last)) throw new Error();
                after = data.next_after || '';
                for (const item of data.items) {
                    const button = node('button', { type: 'button', class: 'btn campus-button-outline' },
                        labels.use_term.replace('{code}', () => item.code));
                    button.addEventListener('click', () => { if (current() && results.contains(button)) choose(item); });
                    results.append(button);
                }
                status.textContent = data.items.length ? labels.choose_term : labels.empty_terms;
                more.hidden = !after;
                if (document.activeElement === status) results.firstElementChild?.focus();
            } catch {
                if (!current()) return;
                status.textContent = labels.failed_terms;
                after = cursor;
                more.hidden = !after;
            }
        }
        form.addEventListener('submit', event => { event.preventDefault(); void search(''); });
        more.addEventListener('click', () => { if (after && !more.hidden) void search(after); });
        return details;
    };

    window.createRegistrationDiscovery = ({ node, request, labels: t, eligibility: e, terms, control, selectOptions, card,
        active, denied }) => ({
        mount(container, catalog = null) {
            const root = catalog ? container : node('section', { class: 'registration-discovery', 'aria-label': t.catalog_title });
            const form = catalog || node('form', { class: 'campus-catalog-filters' });
            const term = catalog ? form.elements.term : control(form, 'term', t.term, 'select');
            if (!catalog) selectOptions(term, terms.map(item => ({ id: item.id, label: item.code })), t.all_terms);
            const params = new URLSearchParams(location.search);
            const linkedTerms = params.getAll('term');
            if (linkedTerms.length === 1 && terms.some(item => item.id === linkedTerms[0])) term.value = linkedTerms[0];
            let unavailableTerm = linkedTerms.length > 1 || !!linkedTerms[0] && !term.value;
            const query = catalog ? form.elements.q : control(form, 'q', t.query, 'search', { maxlength: 80, placeholder: t.placeholder });
            if (!catalog) form.append(node('button', { class: 'btn campus-button', type: 'submit' }, t.find));
            const message = catalog ? root.querySelector('#campus-course-count') : node('p', { role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true', tabindex: '-1', class: 'form-text text-break' });
            const grid = catalog ? root.querySelector('#campus-course-results') : node('div', { class: 'campus-course-grid' });
            const retry = node('button', { type: 'button', class: 'btn campus-button-outline', hidden: true }, t.retry);
            const more = catalog ? root.querySelector('#campus-course-more') : node('button', { type: 'button', class: 'btn campus-button-outline', hidden: true }, t.more);
            const selectedNote = node('p', { class: 'form-text' }, e.selected_section);
            const clear = node('button', { type: 'button', class: 'btn campus-button-outline' }, e.all_sections);
            const courseNote = node('p', { class: 'form-text' }, catalog ? e.selected_course : t.focused_course);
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
            const filters = [filtersHelp, courseNote, selectedNote,
                node('div', { class: 'd-flex flex-wrap gap-2' }, clearCourse, clear)];
            if (catalog) {
                form.after(...filters);
                message.after(retry);
            } else {
                root.append(node('h2', { class: 'h4 mt-5 mb-4' }, t.catalog_title), form, ...filters,
                    inspectionNote, backToPlan, message, retry, grid, more);
                container.append(root);
            }
            const live = () => !disposed && active() && window.privateWorkflowActive(root) && !root.closest('[hidden], [inert]');
            const termFinder = window.createTermFinder({ node, request, labels: t, select: term, terms, active: live });
            form.before(termFinder);
            const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
            const text = value => typeof value === 'string' && value.length <= 20000;
            const integer = value => (typeof value === 'number' || typeof value === 'string' && /^(0|[1-9][0-9]{0,9})$/.test(value))
                && Number.isSafeInteger(Number(value)) && Number(value) >= 0 && Number(value) <= 2000000000;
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
                    if (!catalog && [401, 403, 404].includes(error.status)) { invalidate(); denied(); }
                    else { failed = value; retry.hidden = false; say(inspection ? t.planned_section_failed : t.failed, true); }
                } finally { if (job === ticket) { job = null; more.disabled = false; } }
            }
            function search(applied = null) {
                if (!live()) return;
                invalidate();
                if (unavailableTerm && !applied) {
                    say(catalog ? t.invalid_catalog_term_filter : t.invalid_term_filter, true);
                    return;
                }
                if (section && (!id(section) || section !== section.toUpperCase())) {
                    selectedNote.hidden = true;
                    say(t.invalid_section_filter, true);
                    return;
                }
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
                termFinder.hidden = true;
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
                termFinder.hidden = terms.length < 100;
                filtersHelp.hidden = form.hidden = false;
                selectedNote.hidden = clear.hidden = !section;
                courseNote.hidden = clearCourse.hidden = !course;
                search(saved.source);
                saved.returnFocus();
            });
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (inspection) return;
                if (unavailableTerm) {
                    unavailableTerm = false;
                    const url = new URL(location.href);
                    url.searchParams.delete('term');
                    if (term.value) url.searchParams.set('term', term.value);
                    window.history.replaceState(window.history.state, '', url);
                }
                search();
            });
            retry.addEventListener('click', () => { if (failed && current(failed)) void read(failed); });
            more.addEventListener('click', () => { if (!more.hidden && !more.disabled && source && after && live() && !job && !failed) void read({ ...source, epoch, after, append: true }); });
            function clearFilter(key) {
                if (!live() || inspection) return;
                if (key === 'course') {
                    course = '';
                    clearCourse.hidden = courseNote.hidden = true;
                } else {
                    section = '';
                    clear.hidden = selectedNote.hidden = true;
                }
                const url = new URL(location.href);
                url.searchParams.delete(key);
                window.history.replaceState(window.history.state, '', url);
                message.focus({ preventScroll: true });
                search();
            }
            clear.addEventListener('click', () => clearFilter('section'));
            clearCourse.addEventListener('click', () => clearFilter('course'));
            function dispose() { if (disposed) return; disposed = true; inspection = null; invalidate(); root.replaceChildren(); observer.disconnect(); window.removeEventListener('pagehide', dispose); }
            const observer = new MutationObserver(() => { if (!live()) dispose(); });
            requestAnimationFrame(() => { if (!live()) dispose(); else { observer.observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'hidden', 'inert'] }); search(); } });
            window.addEventListener('pagehide', dispose);
            return { dispose, inspect };
        },
    });
})();
