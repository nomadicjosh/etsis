/* Recover the existing owned overview without keeping an obsolete response alive. */
(() => {
    'use strict';
    window.createStudentRegistrationContext = ({ node, request, labels: t, render, active, retain, release }) => ({
        mount(container) {
            const root = node('section', { class: 'student-registration-workspace', 'aria-label': t.title });
            const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite', 'aria-atomic': 'true', class: 'form-text' });
            const retry = node('button', { type: 'button', class: 'btn campus-button-outline', hidden: true }, t.retry_context), body = node('div');
            root.append(status, retry, body); container.append(root);
            let disposed = false, job = null, owned = null;
            const live = () => !disposed && active() && window.privateWorkflowActive(root) && !root.closest('[hidden], [inert]');
            const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
            const text = value => typeof value === 'string' && value.length <= 2000;
            const valid = data => data && data.person && id(data.person.id) && Array.isArray(data.students) && data.students.length <= 20
                && new Set(data.students.map(student => student?.id)).size === data.students.length
                && data.students.every(student => student && id(student.id) && Array.isArray(student.enrollments) && student.enrollments.length <= 100
                    && student.enrollments.every(item => item && id(item.section_id) && text(item.section_code) && text(item.course_code) && text(item.status)));
            async function load() {
                if (!live() || job) return;
                const retryFocused = document.activeElement === retry;
                const ticket = {}; job = ticket; retry.hidden = true; body.replaceChildren(); status.textContent = t.loading_context; status.setAttribute('role', 'status');
                if (retryFocused) status.focus({ preventScroll: true });
                try {
                    const data = await request('/portal/api/me/');
                    if (!live() || job !== ticket) return;
                    if (!valid(data)) { status.textContent = t.denied; status.setAttribute('role', 'alert'); status.focus(); return; }
                    owned = data; retain(data); render(body); status.textContent = '';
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
