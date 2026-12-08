/* A current placement read is transient; retry never records an academic decision. */
window.createStudentCoursePlacement = function (ui) {
    'use strict';
    const { node, screen, post, active, deny, button, render } = ui;
    const l = JSON.parse(document.getElementById('course-placement-read-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const count = value => Number.isSafeInteger(value) && value >= 0;
    const text = value => typeof value === 'string' && value.length > 0 && value.length <= 2000;
    const list = (value, maximum) => Array.isArray(value) && value.length <= maximum;
    const unique = values => new Set(values).size === values.length;
    function verified(data, scope) {
        if (data?.student_id !== scope[1] || data.assignment_id !== scope[2]
            || data.read_mode !== 'course_group_placement'
            || !['review', 'needs_selection', 'limited'].includes(data.status)) return false;
        if (data.status !== 'review') return true;
        if (!['feasible', 'infeasible', 'undetermined', 'needs_review', 'unsupported'].includes(data.outcome)
            || !['verified', 'history_gaps'].includes(data.input_status)
            || !count(data.current_record_count) || data.current_record_count > 200
            || !id(data.context?.requirements_version_id) || !count(data.context.version) || data.context.version < 1
            || !text(data.context.name) || !text(data.context.academic_year_code)
            || typeof data.context.cohort_changed !== 'boolean'
            || !['one_group', 'multiple_groups', null].includes(data.context.group_reuse)
            || !list(data.issues, 100) || !data.issues.every(text)
            || !list(data.records, 200) || !list(data.groups, 25)) return false;
        const recordIds = data.records.map(row => row?.id), groupIds = data.groups.map(group => group?.id);
        if (!recordIds.every(id) || !groupIds.every(id) || !unique(recordIds) || !unique(groupIds)) return false;
        for (const row of data.records) {
            if (!text(row.course_code) || !text(row.course_title) || !list(row.statuses, 100)
                || !row.statuses.every(text) || !list(row.uses, 25)
                || row.uses.some(use => !use || !groupIds.includes(use.group_id) || typeof use.alternative !== 'boolean')) return false;
        }
        let references = 0;
        for (const group of data.groups) {
            if (!text(group.name) || !id(group.version_id) || !['courses', 'credits'].includes(group.requirement_type)
                || !count(group.required_credits_milli) || !count(group.required_courses)
                || !list(group.waived_courses, 200) || !group.waived_courses.every(id)
                || !group.courses || Array.isArray(group.courses) || typeof group.courses !== 'object'
                || Object.keys(group.courses).length > 200 || !Object.keys(group.courses).every(id)
                || Object.values(group.courses).some(course => !text(course?.code) || !text(course.title))
                || !list(group.rules, 200) || !list(group.placements, 200)
                || data.outcome !== 'feasible' && group.placements.length > 0) return false;
            const rules = group.rules.map(rule => rule?.id);
            if (!rules.every(id) || !unique(rules)) return false;
            for (const rule of group.rules) {
                if (!['all', 'choose', 'credits', 'pool'].includes(rule.mode) || !list(rule.course_ids, 200)
                    || !rule.course_ids.every(course => id(course) && Object.hasOwn(group.courses, course))) return false;
            }
            for (const placement of group.placements) {
                if (!id(placement?.course_id) || !id(placement.target_course_id)
                    || !text(placement.course_code) || !text(placement.course_title)
                    || !text(placement.target_code) || !text(placement.target_title)
                    || !count(placement.credits_milli) || typeof placement.via_substitution !== 'boolean'
                    || !list(placement.work_options, 200) || !placement.work_options.length) return false;
                for (const option of placement.work_options) {
                    if (!list(option, 200) || !option.length || !unique(option)
                        || !option.every(reference => recordIds.includes(reference))) return false;
                    references += option.length;
                    if (references > 20000) return false;
                }
            }
        }
        return true;
    }
    async function open(base, back, offset = 0) {
        const scope = base.match(/^\/sis\/students\/([0-7][0-9A-HJKMNP-TV-Z]{25})\/programs\/([0-7][0-9A-HJKMNP-TV-Z]{25})\/degree-requirements\/$/i);
        if (!scope || !count(offset) || offset > 180 || offset % 20) return;
        const body = screen(l.title, l.eyebrow);
        const notice = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' }, l.loading);
        const actions = node('div', { class: 'audit-actions' });
        const backButton = button(back.returnLabel || l.back, back);
        body.append(notice, actions); actions.append(backButton);
        body.setAttribute('aria-busy', 'true');
        try {
            const data = await post(base + 'academic-work/allocation/', {});
            if (!active(body)) return;
            if (!verified(data, scope)) { deny(); return; }
            const acceptedOffset = data.status === 'review'
                ? Math.min(offset, Math.max(0, Math.floor((data.records.length - 1) / 20) * 20)) : offset;
            body.replaceChildren();
            render(base, back, data, acceptedOffset, body);
            if (acceptedOffset !== offset) body.prepend(node('p', { role: 'status' }, l.position_changed));
            const focus = [...body.querySelectorAll('[role="status"]')].at(-1) || body;
            focus.tabIndex = -1; focus.focus();
        } catch (error) {
            if (!active(body)) return;
            if ([401, 403, 404].includes(error.status)) { deny(); return; }
            body.replaceChildren(notice, actions);
            notice.setAttribute('role', 'alert'); notice.textContent = l.failed;
            actions.replaceChildren(button(l.retry, () => open(base, back, offset)), backButton);
            notice.focus();
        } finally { if (active(body)) body.removeAttribute('aria-busy'); }
    }
    return { open };
};
