/* One current, bounded owned-pursuit reader for planning and individual registration. */
(() => {
    'use strict';
    window.createRegistrationPursuitChoices = ({ node, request, labels: t, eligibility: e, select, status, more,
        student, active, changed, denied, preferred = '' }) => {
        const retry = node('button', { type: 'button', class: 'btn campus-button-outline text-wrap', hidden: true }, t.pursuit_retry);
        status.after(retry);
        const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
        const text = value => typeof value === 'string' && value.length <= 2000;
        let disposed = false, started = false, serial = 0, owner = '', rows = [], after = null, failed = null, job = null, verified = false;
        const cursors = new Set(), seen = new Set();
        const live = () => !disposed && active() && select.isConnected && window.privateWorkflowActive(select) && !select.closest('[hidden], [inert]');
        const current = source => live() && source.serial === serial && source.student === student();
        function say(message, alert = false) {
            status.textContent = message; status.setAttribute('role', alert ? 'alert' : 'status');
            const modal = document.querySelector('.modal.show');
            if (alert && (!modal || modal.contains(status))) status.focus({ preventScroll: true });
        }
        function options(previous = '') {
            select.replaceChildren(node('option', { value: '' }, e.pursuit_choose), ...rows.map(item => node('option', { value: item.id }, `${item.program_code} · ${item.program_title} · ${item.term_code}`)));
            if (rows.some(item => item.id === previous)) select.value = previous;
            else if (!previous && rows.length === 1 && !after) select.value = rows[0].id;
        }
        function invalidate() { verified = false; select.disabled = true; more.disabled = true; changed(); }
        function refuse() { failed = null; job = null; rows = []; after = null; options(); invalidate(); retry.hidden = more.hidden = true; denied(); }
        function valid(value, source) {
            const next = value?.next_after;
            return value?.student_id === source.student && value.after === source.after && Array.isArray(value.items) && value.items.length <= 20
                && (next === null || id(next) && next === value.items.at(-1)?.id && next !== source.after && !cursors.has(next))
                && value.items.every(item => item && id(item.id) && text(item.program_code) && text(item.program_title) && text(item.term_code) && ['active', 'closed'].includes(item.status))
                && new Set(value.items.map(item => item.id)).size === value.items.length
                && (!source.append || value.items.every(item => !seen.has(item.id)));
        }
        async function read(source) {
            if (!current(source) || job) return;
            const retryFocused = document.activeElement === retry;
            const ticket = {}; job = ticket; failed = null; retry.hidden = true; invalidate(); say(e.pursuit_loading);
            if (retryFocused) status.focus({ preventScroll: true });
            try {
                const value = await request(`/portal/api/students/${source.student}/degree-programs/`, 'POST', { after: source.after });
                if (!current(source) || job !== ticket) return;
                if (!valid(value, source)) { refuse(); return; }
                if ((source.append ? seen.size : 0) + value.items.length > 1000) { failed = null; say(t.pursuit_limit, true); return; }
                if (source.after) cursors.add(source.after);
                for (const item of value.items) seen.add(item.id);
                const previous = source.previous;
                rows = [...(source.append ? rows : []), ...value.items.filter(item => item.status === 'active')];
                after = value.next_after || null; options(previous); verified = true;
                select.disabled = !rows.length; more.hidden = !after; more.disabled = false;
                say(rows.length || after ? e.pursuit_choose : e.pursuit_empty); changed();
                if (document.activeElement === status && !select.disabled) select.focus({ preventScroll: true });
            } catch (error) {
                if (!current(source) || job !== ticket) return;
                if ([401, 403, 404].includes(error.status)) refuse();
                else { failed = source; retry.hidden = false; say(t.pursuit_failed, true); }
            } finally { if (job === ticket) job = null; }
        }
        function load(append = false) {
            if (!live()) return;
            if (started && owner !== student()) preferred = '';
            started = true;
            if (append && (job || !verified || !after || owner !== student())) return;
            if (!append) { serial++; job = null; failed = null; rows = []; after = null; cursors.clear(); seen.clear(); owner = student(); options(); more.hidden = true; }
            invalidate(); retry.hidden = true;
            if (!id(student())) { say(e.pursuit_choose); return; }
            void read({ serial, student: student(), after: append ? after : null, append, previous: select.value || preferred });
        }
        retry.addEventListener('click', () => { if (failed && current(failed) && !job) void read(failed); });
        more.addEventListener('click', () => load(true));
        select.addEventListener('change', () => { if (live() && verified) { preferred = ''; changed(); } });
        function dispose() {
            if (disposed) return;
            disposed = true; serial++; job = failed = null; rows = []; after = null; options(); select.disabled = true; more.hidden = retry.hidden = true; status.textContent = ''; observer.disconnect(); window.removeEventListener('pagehide', dispose);
        }
        const observer = new MutationObserver(() => { if (started && !live()) dispose(); else if (!started && live()) load(); });
        requestAnimationFrame(() => { if (!active() || !select.isConnected) dispose(); else { observer.observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'hidden', 'inert'] }); if (live()) load(); } });
        window.addEventListener('pagehide', dispose);
        return { load, ready: () => live() && verified && !select.disabled && rows.some(row => row.id === select.value), dispose };
    };
})();
