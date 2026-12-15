/* Keep each registration read bound to the student workspace that initiated it. */
(() => {
    'use strict';
    window.createStudentRegistrationContext = ({ node, request, person, labels: t, render, active, retain, release }) => ({
        mount(container) {
            const root = node('section', { class: 'student-registration-workspace', 'aria-label': t.title });
            const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite', 'aria-atomic': 'true', class: 'form-text' });
            const retry = node('button', { type: 'button', class: 'btn campus-button-outline', hidden: true }, t.retry_context), body = node('div');
            root.append(status, retry, body); container.append(root);
            let disposed = false, job = null, owned = null;
            const live = () => !disposed && active() && window.privateWorkflowActive(root) && !root.closest('[hidden], [inert]');
            const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
            const text = value => typeof value === 'string' && value.length <= 2000;
            function valid(data) {
                if (!id(data?.person?.id) || person && data.person.id !== person
                    || !Array.isArray(data.students) || data.students.length > 20) return false;
                const students = new Set(), enrollments = new Set();
                for (const student of data.students) {
                    if (!id(student?.id) || students.has(student.id) || !Array.isArray(student.enrollments)
                        || student.enrollments.length > 100) return false;
                    students.add(student.id);
                    if (student.next_after != null && (!id(student.next_after) || student.enrollments.length !== 100
                        || student.next_after !== student.enrollments.at(-1)?.id)) return false;
                    let previous = null;
                    for (const item of student.enrollments) {
                        if (!id(item?.id) || enrollments.has(item.id) || !id(item.section_id)
                            || item.student_id !== undefined && item.student_id !== student.id
                            || !text(item.section_code) || !text(item.course_code)
                            || !['A', 'N', 'C', 'D', 'W'].includes(item.status)) return false;
                        if (previous && item.id >= previous) return false;
                        previous = item.id;
                        enrollments.add(item.id);
                    }
                }
                return true;
            }
            function refreshedStudent(data, selected) {
                if (!live() || !owned || !valid(data) || data.person.id !== owned.person.id
                    || !owned.students.includes(selected) || data.students.length !== owned.students.length
                    || !owned.students.every(previous => data.students.some(student => student.id === previous.id
                        && student.primary_program_id === previous.primary_program_id))) return null;
                return data.students.find(row => row.id === selected.id);
            }
            const deny = () => { throw Object.assign(new Error(t.denied), { status: 403 }); };
            async function registeredPage(context, student, after, enrollment = null) {
                const owner = context.person.id;
                const page = await request('/portal/api/registered-sections/', 'POST', enrollment
                    ? { person_id: owner, enrollment_id: enrollment }
                    : { person_id: owner, student_id: student.id, after });
                if (!live()) return null;
                if (page?.person_id !== owner || page.after !== after || page.enrollment_id !== enrollment
                    || !Array.isArray(page.enrollments) || page.next_after === undefined) deny();
                if (enrollment) {
                    if (page.next_after !== null) deny();
                    if (page.student_id === null && !page.enrollments.length) return null;
                    student = context.students.find(row => row.id === page.student_id);
                    if (!student || page.enrollments.length !== 1 || page.enrollments[0]?.id !== enrollment) deny();
                } else if (page.student_id !== student.id || (after && page.enrollments.some(item => item?.id >= after))) deny();
                const updated = { ...student, enrollments: page.enrollments, next_after: page.next_after };
                if (!valid({ person: context.person, students: context.students.map(row => row === student ? updated : row) })) deny();
                return updated;
            }
            async function locateEnrollment(data) {
                const reference = /^#enrollment-([0-7][0-9A-HJKMNP-TV-Z]{25})$/.exec(location.hash)?.[1];
                if (!reference || !data.students.some(row => row.next_after)
                    || data.students.some(row => row.enrollments.some(item => item.id === reference))) return;
                const selected = await registeredPage(data, null, null, reference);
                if (!selected || location.hash !== '#enrollment-' + reference) return;
                const index = data.students.findIndex(row => row.id === selected.id);
                data.students[index] = { ...selected, selected_enrollment_id: reference };
            }
            async function load() {
                if (!live() || job) return;
                const retryFocused = document.activeElement === retry;
                const ticket = {}; job = ticket; retry.hidden = true; body.replaceChildren(); status.textContent = t.loading_context; status.setAttribute('role', 'status');
                if (retryFocused) status.focus({ preventScroll: true });
                try {
                    const data = await request('/portal/api/registration-context/');
                    if (!live() || job !== ticket) return;
                    if (!valid(data)) { status.textContent = t.denied; status.setAttribute('role', 'alert'); status.focus(); return; }
                    await locateEnrollment(data);
                    if (!live() || job !== ticket) return;
                    owned = data;
                    retain(data);
                    render(body, {
                        refreshedStudent,
                        olderPage: (student, after) => registeredPage(data, student, after),
                        exactEnrollment: reference => registeredPage(data, null, null, reference),
                    });
                    status.textContent = '';
                    if (document.activeElement === status) { const destination = body.querySelector('h2') || body; destination.tabIndex = -1; destination.focus({ preventScroll: true }); }
                } catch (error) {
                    if (!live() || job !== ticket) return;
                    body.replaceChildren(); release(owned); owned = null;
                    status.textContent = [401, 403, 404].includes(error.status) ? t.denied : t.failed_context;
                    retry.hidden = [401, 403, 404].includes(error.status); status.setAttribute('role', 'alert'); status.focus();
                } finally { if (job === ticket) job = null; }
            }
            retry.addEventListener('click', () => { if (retry.isConnected && !retry.hidden && !retry.disabled) void load(); });
            function dispose() { if (disposed) return; disposed = true; job = null; release(owned); owned = null; root.replaceChildren(); observer.disconnect(); window.removeEventListener('pagehide', dispose); }
            const observer = new MutationObserver(() => { if (!live()) dispose(); });
            requestAnimationFrame(() => { if (!live()) dispose(); else { observer.observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'hidden', 'inert'] }); void load(); } });
            window.addEventListener('pagehide', dispose);
            return {};
        },
    });
})();
