/* Current work pages and independent comparisons recover reads without retaining stale academic results. */
window.createStudentAcademicReads = function (ui) {
    'use strict';
    const {
        node,
        screen,
        post,
        active,
        deny,
        button,
        renderWork,
        renderVerification,
        renderCalculations,
    } = ui;
    const labels = JSON.parse(
        document.getElementById('academic-read-labels').textContent,
    );
    const T = (message, values = {}) =>
        (labels[message] || message).replace(/\{([a-z_]+)\}/g, (_, key) =>
            String(values[key] ?? ''),
        );
    const id = (value) =>
        typeof value === 'string' &&
        /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const integer = (value) => Number.isSafeInteger(value);
    const count = (value) => integer(value) && value >= 0;
    const nullable = (value) => value === null || integer(value);
    const text = (value, max = 2000) =>
        typeof value === 'string' && value.length > 0 && value.length <= max;
    const actions = (...items) =>
        node('div', { class: 'audit-actions' }, ...items);
    const target = (base) =>
        base.match(
            /^\/sis\/students\/([0-7][0-9A-HJKMNP-TV-Z]{25})\/programs\/([0-7][0-9A-HJKMNP-TV-Z]{25})\/degree-requirements\/$/,
        );
    const bound = (value, scope, mode) =>
        value?.student_id === scope[1] &&
        value.assignment_id === scope[2] &&
        value.read_mode === mode;
    const record = (value) =>
        value &&
        id(value.id) &&
        id(value.course_id) &&
        text(value.course_code) &&
        text(value.course_title) &&
        ['institutional', 'transfer'].includes(value.credit_type) &&
        ['A', 'N', 'W', 'V'].includes(value.status) &&
        count(value.attempted_milli) &&
        count(value.completed_milli) &&
        nullable(value.quality_points_milli) &&
        typeof value.grade_recorded === 'boolean' &&
        typeof value.history_recorded === 'boolean' &&
        typeof value.earlier_history_unknown === 'boolean' &&
        (value.grade === null ||
            (text(value.grade?.code) &&
                integer(value.grade.points_milli) &&
                typeof value.grade.passes === 'boolean' &&
                typeof value.grade.counts_gpa === 'boolean'));
    const context = (value) =>
        value &&
        id(value.requirements_version_id) &&
        count(value.version) &&
        value.version > 0 &&
        text(value.name) &&
        text(value.academic_year_code) &&
        typeof value.cohort_changed === 'boolean';
    const state = () =>
        node('p', {
            role: 'status',
            tabindex: '-1',
            'aria-live': 'polite',
            class: 'text-break',
        });
    function failed(body, status) {
        if (!active(body)) return;
        if ([401, 403, 404].includes(status)) {
            deny();
            return;
        }
        return T(
            'The academic read could not be verified. Try this read again or return; no earlier or partial results are displayed.',
        );
    }
    async function work(
        base,
        back,
        after = null,
        stack = [],
        matching = false,
    ) {
        const scope = target(base);
        if (!scope || (after !== null && !id(after)) || stack.length > 49)
            return;
        const body = screen(
            matching ? T('Requirement matches') : T('Academic work'),
            T('STUDENT ACADEMIC RECORDS'),
        );
        const message = state(),
            summary = node('p', { class: 'form-text' }),
            content = node('div');
        let busy = false,
            acceptedAfter = after,
            trail = [...stack],
            next = null,
            hasPage = false,
            failedPage = null;
        const previous = button(body, T('Previous page'), () =>
            read(trail.at(-1) ?? null, trail.slice(0, -1)),
        );
        const following = button(body, T('Next page'), () =>
            read(next, [...trail, acceptedAfter]),
        );
        const retry = button(body, T('Try academic read again'), () =>
            read(failedPage.after, failedPage.trail),
        );
        const refresh = button(
            body,
            matching
                ? T('Refresh requirement matches')
                : T('Refresh academic work'),
            () => read(acceptedAfter, trail),
        );
        const first = button(body, T('First academic work page'), () =>
            read(null, []),
        );
        const toggle = button(
            body,
            matching
                ? T('View academic work only')
                : T('Check requirement matches'),
            () => work(base, back, acceptedAfter, trail, !matching),
        );
        body.append(
            message,
            summary,
            actions(previous, following, refresh, retry, first, toggle),
            content,
            button(body, T('Back to degree requirements'), back),
        );
        function update() {
            previous.disabled = busy || !trail.length;
            following.disabled =
                busy || !hasPage || next === null || trail.length >= 49;
            refresh.disabled = first.disabled = busy;
            retry.hidden = failedPage === null;
            retry.disabled = busy;
        }
        async function read(wanted = acceptedAfter, prior = trail) {
            if (!active(body) || busy) return;
            busy = true;
            failedPage = null;
            update();
            content.replaceChildren();
            summary.textContent = '';
            message.setAttribute('role', 'status');
            message.textContent = T('Loading academic records…');
            message.focus();
            try {
                const value = await post(
                    base + 'academic-work/' + (matching ? 'matches/' : ''),
                    wanted ? { after: wanted } : {},
                );
                if (!active(body)) return;
                if (
                    !bound(
                        value,
                        scope,
                        matching ? 'requirement_matches' : 'academic_work',
                    ) ||
                    !Array.isArray(value.items) ||
                    value.items.length > 20 ||
                    (value.next_after !== null &&
                        (!id(value.next_after) ||
                            (wanted !== null && value.next_after === wanted) ||
                            prior.includes(value.next_after))) ||
                    new Set(value.items.map((item) => item.id)).size !==
                        value.items.length ||
                    value.items.some(
                        (item) => !record(item) || item.id === wanted,
                    ) ||
                    (matching &&
                        value.matches_context !== null &&
                        (!context(value.matches_context) ||
                            !count(value.match_limit) ||
                            value.match_limit < 1 ||
                            value.match_limit > 25 ||
                            value.items.some(
                                (item) =>
                                    !Array.isArray(item.requirement_matches) ||
                                    item.requirement_matches.length >
                                        value.match_limit,
                            )))
                ) {
                    deny();
                    return;
                }
                acceptedAfter = wanted;
                trail = [...prior];
                next = value.next_after;
                hasPage = true;
                const resume = () =>
                    work(base, back, acceptedAfter, trail, matching);
                try {
                    renderWork(content, base, value, matching, resume);
                } catch {
                    deny();
                    return;
                }
                summary.textContent = T(
                    'Current records on this page: {count}. These pages are current reads, not a frozen historical inventory.',
                    { count: value.items.length },
                );
                message.textContent =
                    trail.length >= 49 && next !== null
                        ? T(
                              'Fifty academic work pages have been reached. Start from the first page to continue browsing.',
                          )
                        : T('Academic page read.');
            } catch (error) {
                if (!active(body) || error.inactiveDegreeSurface) return;
                const value = failed(body, error.status);
                if (!value) return;
                failedPage = { after: wanted, trail: [...prior] };
                message.setAttribute('role', 'alert');
                message.textContent = value;
                message.focus();
            } finally {
                if (active(body)) {
                    busy = false;
                    update();
                }
            }
        }
        update();
        await read();
    }
    const calculation = (value) => {
        if (!['review', 'needs_selection', 'limited'].includes(value.status))
            return false;
        if (value.status !== 'review')
            return value.totals === undefined && value.records === undefined;
        const totals = value.totals;
        return (
            context(value.context) &&
            ['verified', 'history_gaps'].includes(value.input_status) &&
            count(value.current_record_count) &&
            value.current_record_count <= 200 &&
            value.policy &&
            Array.isArray(value.issues) &&
            value.issues.length <= 200 &&
            Array.isArray(value.records) &&
            value.records.length <= 200 &&
            value.records.every(
                (item) =>
                    id(item.id) &&
                    text(item.course_code) &&
                    text(item.course_title) &&
                    text(item.credit) &&
                    text(item.gpa),
            ) &&
            totals &&
            [
                'earned_milli',
                'institutional_minimum_milli',
                'institutional_maximum_milli',
                'gpa_milli',
                'gpa_credits_milli',
                'quality_points_milli',
            ].every((key) => nullable(totals[key])) &&
            typeof totals.credit_ready === 'boolean' &&
            totals.credit_ready === (totals.earned_milli !== null) &&
            typeof totals.gpa_ready === 'boolean' &&
            (totals.gpa_ready ||
                (totals.gpa_milli === null &&
                    totals.gpa_credits_milli === null &&
                    totals.quality_points_milli === null))
        );
    };
    async function single(base, back, kind) {
        const scope = target(base);
        if (!scope) return;
        const verify = kind === 'verify';
        const body = screen(
            verify ? T('Academic input verification') : T('Credits & GPA'),
            T('STUDENT ACADEMIC RECORDS'),
        );
        const message = state();
        let busy = false;
        const retry = button(body, T('Try academic read again'), read);
        body.append(
            message,
            actions(
                retry,
                button(
                    body,
                    verify
                        ? T('Back to academic work')
                        : T('Back to previous screen'),
                    back,
                ),
            ),
        );
        async function read() {
            if (!active(body) || busy) return;
            busy = true;
            retry.disabled = true;
            message.setAttribute('role', 'status');
            message.textContent = T('Loading academic records…');
            message.focus();
            try {
                const value = await post(
                    base +
                        'academic-work/' +
                        (verify ? 'verify/' : 'calculations/'),
                    {},
                );
                if (!active(body)) return;
                const valid = verify
                    ? ['verified', 'history_gaps', 'limited'].includes(
                          value.status,
                      ) &&
                      (value.status === 'limited'
                          ? value.current_record_count === null
                          : count(value.current_record_count)) &&
                      value.items === undefined &&
                      value.references === undefined
                    : calculation(value);
                if (
                    !bound(
                        value,
                        scope,
                        verify
                            ? 'academic_verification'
                            : 'academic_calculations',
                    ) ||
                    !valid
                ) {
                    deny();
                    return;
                }
                try {
                    if (verify) renderVerification(base, back, value);
                    else renderCalculations(base, back, value);
                } catch {
                    deny();
                }
            } catch (error) {
                if (!active(body) || error.inactiveDegreeSurface) return;
                const value = failed(body, error.status);
                if (!value) return;
                message.setAttribute('role', 'alert');
                message.textContent = value;
                message.focus();
            } finally {
                if (active(body)) {
                    busy = false;
                    retry.disabled = false;
                }
            }
        }
        await read();
    }
    return {
        work,
        verify: (base, back) => single(base, back, 'verify'),
        calculations: (base, back) => single(base, back, 'calculations'),
    };
};
