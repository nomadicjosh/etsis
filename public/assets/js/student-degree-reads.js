/* Private baseline and curated-history reads retire their controls with the originating modal. */
window.createStudentDegreeReads = function (ui) {
    'use strict';
    const { node, screen, request, post, task, active, deny, onError } = ui;
    const labels = JSON.parse(
        document.getElementById('degree-read-labels').textContent,
    );
    const T = (message, values = {}) =>
        (labels[message] || message).replace(/\{([a-z_]+)\}/g, (_, key) =>
            String(values[key] ?? ''),
        );
    const id = (value) =>
        typeof value === 'string' &&
        /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const number = (value) => Number.isSafeInteger(value) && value >= 0;
    const text = (value, limit = 2000) =>
        typeof value === 'string' && value.length > 0 && value.length <= limit;
    const cursor = (value) =>
        value === null ||
        (text(value, 16384) && !/[\x00-\x1f\x7f]/.test(value));
    const day = (value) =>
        typeof value === 'string' &&
        /^\d{4}-\d{2}-\d{2}$/.test(value) &&
        Number.isFinite(Date.parse(value + 'T00:00:00Z')) &&
        new Date(value + 'T00:00:00Z').toISOString().slice(0, 10) === value;
    const timestamp = (value) =>
        value === null ||
        (text(value, 50) && Number.isFinite(Date.parse(value)));
    const actions = (...items) =>
        node('div', { class: 'audit-actions' }, ...items);
    function button(owner, label, run, style = 'btn-outline-primary') {
        const origin = owner.closest('dialog');
        const control = node(
            'button',
            { type: 'button', class: `btn ${style}` },
            label,
        );
        const live = () =>
            origin &&
            active(owner) &&
            owner.closest('dialog') === origin &&
            control.isConnected &&
            control.closest('dialog') === origin &&
            !control.disabled;
        control.addEventListener('click', () => {
            if (!live()) return;
            return task(async () => {
                if (!live()) return;
                try {
                    return await run();
                } catch (error) {
                    if (!error.inactiveDegreeSurface) onError(error);
                }
            });
        });
        return control;
    }
    function target(base, expected = {}) {
        const parts = base.match(
            /^\/sis\/students\/([0-7][0-9A-HJKMNP-TV-Z]{25})\/programs\/([0-7][0-9A-HJKMNP-TV-Z]{25})\/degree-requirements\/$/,
        );
        if (!parts) return null;
        let person = expected.person ?? null,
            program = expected.program ?? null;
        const valid = (value) =>
            value?.student_id === parts[1] &&
            value.assignment_id === parts[2] &&
            id(value.person_id) &&
            (person === null || value.person_id === person) &&
            number(value.version) &&
            value.scope?.student_id === parts[1] &&
            id(value.scope.program_id) &&
            (program === null || program === value.scope.program_id) &&
            ['active', 'closed'].includes(value.scope.status);
        return {
            valid,
            student: parts[1],
            selection: (value) =>
                value?.student_id === parts[1] &&
                id(value.program_id) &&
                (program === null || value.program_id === program) &&
                [
                    'decision_id',
                    'template_id',
                    'requirements_version_id',
                    'academic_year_id',
                ].every((key) => id(value[key])) &&
                day(value.pursuit_started_on),
            pin(value) {
                person = value.person_id;
                program = value.scope.program_id;
            },
            expected: () => ({ person, program }),
        };
    }
    const focus = (state) => {
        if (state.isConnected) state.focus();
    };
    async function open(base, back, render, expected = {}) {
        const context = target(base, expected);
        if (!context) return;
        const body = screen(
            T('Student degree requirements'),
            T('RETAINED PROGRAM REQUIREMENTS'),
        );
        const state = node('p', {
            role: 'status',
            tabindex: '-1',
            'aria-live': 'polite',
        });
        let busy = false;
        const retry = button(body, T('Retry selected requirements'), read);
        body.append(
            state,
            actions(retry, button(body, T('Back to student'), back)),
        );
        async function read() {
            if (!active(body) || busy) return;
            busy = true;
            retry.disabled = true;
            state.setAttribute('role', 'status');
            state.textContent = T('Loading academic requirements…');
            focus(state);
            try {
                const value = await request(base);
                if (!active(body)) return;
                if (
                    !context.valid(value) ||
                    typeof value.cohort_changed !== 'boolean' ||
                    (value.anticipated_completion_on !== null &&
                        !day(value.anticipated_completion_on)) ||
                    (value.selection === null
                        ? value.requirements !== null || value.version !== 0
                        : !context.selection(value.selection) ||
                          value.selection.program_id !==
                              value.scope.program_id ||
                          value.requirements?.program_id !==
                              value.scope.program_id ||
                          value.requirements.academic_year_id !==
                              value.selection.academic_year_id ||
                          value.requirements.template_id !==
                              value.selection.template_id ||
                          value.requirements.version_id !==
                              value.selection.requirements_version_id ||
                          value.requirements.specialization_id != null ||
                          !number(value.requirements.version) ||
                          value.requirements.version < 1 ||
                          !text(value.requirements.definition?.name) ||
                          !Array.isArray(
                              value.requirements.definition.groups,
                          ) ||
                          value.requirements.definition.groups.length > 25 ||
                          !text(value.requirements.context?.program_title) ||
                          !text(value.requirements.context.academic_year_code))
                ) {
                    deny();
                    return;
                }
                context.pin(value);
                try {
                    const accepted = render(value);
                    if (!active(accepted)) return;
                    accepted.prepend(
                        actions(
                            button(
                                accepted,
                                T('Refresh selected requirements'),
                                () =>
                                    open(
                                        base,
                                        back,
                                        render,
                                        context.expected(),
                                    ),
                            ),
                        ),
                    );
                } catch {
                    deny();
                }
            } catch (error) {
                if (!active(body) || error.inactiveDegreeSurface) return;
                if ([401, 403, 404].includes(error.status)) {
                    deny();
                    return;
                }
                state.setAttribute('role', 'alert');
                state.textContent = T(
                    'Selected requirements could not be verified. Retry this read or return to the student; no earlier or partial requirements are displayed.',
                );
                focus(state);
            } finally {
                if (active(body)) {
                    busy = false;
                    retry.disabled = false;
                }
            }
        }
        await read();
    }
    async function history(base, back, expected = {}) {
        const context = target(base, expected);
        if (!context) return;
        const body = screen(
            T('Student requirement assignment history'),
            T('RETAINED ASSIGNMENT DECISIONS'),
        );
        const state = node('p', {
            role: 'status',
            tabindex: '-1',
            'aria-live': 'polite',
            class: 'text-break',
        });
        const summary = node('p', { class: 'form-text' });
        const cards = node('div', { class: 'audit-library-grid' });
        let after = null,
            trail = [],
            next = null,
            failed = null,
            busy = false,
            hasPage = false;
        const previous = button(body, T('Previous page'), () =>
            read(trail.at(-1) ?? null, trail.slice(0, -1)),
        );
        const following = button(body, T('Next page'), () =>
            read(next, [...trail, after]),
        );
        const retry = button(body, T('Retry assignment history page'), () =>
            read(failed.after, failed.trail),
        );
        const refresh = button(body, T('Refresh assignment history page'), () =>
            read(after, trail),
        );
        const first = button(body, T('First assignment history page'), () =>
            read(null, []),
        );
        body.append(
            node(
                'p',
                {},
                T(
                    'Each decision retains its exact requirement reference and pursuit start date. Later changes preserve earlier decisions.',
                ),
            ),
            node(
                'p',
                { class: 'form-text' },
                T(
                    'Continuations retain their original cutoff. Start from the first page to discover later decisions. Protected reasons, actors and raw events are excluded.',
                ),
            ),
            state,
            summary,
            actions(previous, following, refresh, retry, first),
            cards,
            button(body, T('Back to selected requirements'), back),
        );
        function update() {
            previous.disabled = busy || !trail.length;
            following.disabled =
                busy || !hasPage || next === null || trail.length >= 49;
            refresh.disabled = first.disabled = busy;
            retry.hidden = failed === null;
            retry.disabled = busy;
        }
        async function read(wanted = after, stack = trail) {
            if (!active(body) || busy) return;
            busy = true;
            failed = null;
            update();
            state.setAttribute('role', 'status');
            state.textContent = T('Reading degree assignment history…');
            focus(state);
            try {
                const value = await post(
                    base + 'history/',
                    wanted ? { cursor: wanted } : {},
                );
                if (!active(body)) return;
                if (
                    !context.valid(value) ||
                    !Array.isArray(value.items) ||
                    value.items.length > 10 ||
                    !cursor(value.next_cursor) ||
                    (value.next_cursor !== null &&
                        [wanted, ...stack].includes(value.next_cursor)) ||
                    value.items.some(
                        (item, index) =>
                            !context.selection(item) ||
                            item.program_id !== value.scope.program_id ||
                            !number(item.version) ||
                            item.version < 1 ||
                            item.version > value.version ||
                            (index > 0 &&
                                item.version <=
                                    value.items[index - 1].version) ||
                            !timestamp(item.effective_at) ||
                            !timestamp(item.recorded_at),
                    )
                ) {
                    cards.replaceChildren();
                    summary.textContent = '';
                    deny();
                    return;
                }
                context.pin(value);
                after = wanted;
                trail = [...stack];
                next = value.next_cursor;
                hasPage = true;
                cards.replaceChildren(
                    ...value.items.map((item) =>
                        node(
                            'article',
                            { class: 'audit-library-card text-break' },
                            node(
                                'h2',
                                { class: 'h5' },
                                T('Decision {version}', item),
                            ),
                            node(
                                'p',
                                {},
                                T(
                                    'Pursuit began {started}. Effective {effective}. Recorded {recorded}.',
                                    {
                                        started: item.pursuit_started_on,
                                        effective:
                                            item.effective_at ||
                                            T('Not recorded'),
                                        recorded:
                                            item.recorded_at ||
                                            T('Not recorded'),
                                    },
                                ),
                            ),
                            node(
                                'p',
                                { class: 'form-text' },
                                T('Requirement reference: {reference}', {
                                    reference: item.requirements_version_id,
                                }),
                            ),
                        ),
                    ),
                );
                if (!value.items.length)
                    cards.append(
                        node(
                            'p',
                            {},
                            T(
                                'No requirement assignment decisions on this page.',
                            ),
                        ),
                    );
                summary.textContent = T(
                    'Decisions on this page: {count}. Current verified history position: {version}.',
                    { count: value.items.length, version: value.version },
                );
                state.textContent =
                    trail.length >= 49 && next !== null
                        ? T(
                              'Fifty history pages have been reached. Start from the first page to continue browsing.',
                          )
                        : T('Assignment history page read.');
            } catch (error) {
                if (!active(body) || error.inactiveDegreeSurface) return;
                if ([401, 403, 404].includes(error.status)) {
                    cards.replaceChildren();
                    summary.textContent = '';
                    deny();
                    return;
                }
                failed = { after: wanted, trail: [...stack] };
                state.setAttribute('role', 'alert');
                state.textContent = [400, 409, 410, 422].includes(error.status)
                    ? T(
                          'This history continuation is unavailable. The accepted page is retained; refresh it or start from the first page.',
                      )
                    : T(
                          'The history page could not be read. Retry the same requested page; the accepted page and position are retained.',
                      );
                focus(state);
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
    return { open, history, button };
};
