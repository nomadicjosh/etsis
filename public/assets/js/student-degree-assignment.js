/* Retain one degree-assignment proof and separate its accepted result from current source reads. */
window.createStudentDegreeAssignment = function (ui) {
    'use strict';
    const {
        node,
        screen,
        post,
        request,
        task,
        active,
        controls,
        onDecision,
        deny,
        tree,
    } = ui;
    const history = ui.history;
    const labels = JSON.parse(
        document.getElementById('degree-assignment-labels').textContent,
    );
    const T = (key, values = {}) =>
        (labels[key] || key).replace(/\{([a-z_]+)\}/g, (_, name) =>
            String(values[name] ?? ''),
        );
    const id = (value) =>
        typeof value === 'string' &&
        /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const count = (value) => Number.isSafeInteger(value) && value >= 0;
    const text = (value, max = 2000) =>
        typeof value === 'string' && value.length > 0 && value.length <= max;
    const cursor = (value) =>
        value === null ||
        (text(value, 16384) && !/[\x00-\x1f\x7f]/.test(value));
    const trim = (value) =>
        value.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, '');
    const actions = (...items) =>
        node('div', { class: 'audit-actions' }, ...items);
    async function open(base, source, back, finderHost = null) {
        const match = base.match(
            /^\/sis\/students\/([0-7][0-9A-HJKMNP-TV-Z]{25})\/programs\/([0-7][0-9A-HJKMNP-TV-Z]{25})\/degree-requirements\/$/,
        );
        if (!match) return;
        let body,
            generation = 0,
            needsSource = false,
            acknowledged = null;
        let draft = {
            publication: null,
            template: null,
            started: source.selection?.pursuit_started_on || '',
            reason: '',
        };
        let accepted = { cursor: null, trail: [] };
        const person = source.person_id;
        const button = (label, run, style = 'btn-outline-primary') => {
            const owner = body,
                turn = generation;
            const control = node(
                'button',
                { type: 'button', class: `btn ${style}` },
                label,
            );
            const live = () =>
                body === owner &&
                generation === turn &&
                active(owner) &&
                control.isConnected &&
                control.closest('dialog') === owner.closest('dialog') &&
                !control.disabled;
            control.addEventListener('click', () => {
                if (!live()) return;
                return task(async () => {
                    if (live()) return run();
                });
            });
            return control;
        };
        const bound = (value) =>
            value?.student_id === match[1] &&
            value.assignment_id === match[2] &&
            value.person_id === person &&
            id(person);
        const validSource = (value) =>
            bound(value) &&
            count(value.version) &&
            value.scope?.student_id === match[1] &&
            id(value.scope.program_id) &&
            ['active', 'closed'].includes(value.scope.status) &&
            value.scope.program_id === source.scope.program_id &&
            (value.selection === null
                ? value.requirements === null
                : selection(value.selection) &&
                  value.requirements?.template_id ===
                      value.selection.template_id &&
                  value.requirements.version_id ===
                      value.selection.requirements_version_id &&
                  value.requirements.program_id === value.scope.program_id &&
                  value.requirements.academic_year_id ===
                      value.selection.academic_year_id &&
                  text(value.requirements.definition?.name) &&
                  count(value.requirements.version));
        const selection = (value) =>
            value?.student_id === match[1] &&
            value.program_id === source.scope.program_id &&
            [
                'decision_id',
                'template_id',
                'requirements_version_id',
                'academic_year_id',
            ].every((key) => id(value[key])) &&
            /^\d{4}-\d{2}-\d{2}$/.test(value.pursuit_started_on);
        const current = (turn) => active(body) && generation === turn;
        const alert = (message) => {
            const status = node(
                'p',
                { role: 'alert', tabindex: '-1', class: 'alert alert-warning' },
                message,
            );
            body.append(status);
            status.focus();
            return status;
        };
        const denied = () => {
            draft = acknowledged = accepted = null;
            generation++;
            deny();
        };
        function mount(title) {
            generation++;
            body = screen(T(title), T('REGISTRAR REVIEW'));
            return generation;
        }
        async function refresh() {
            needsSource = true;
            const turn = mount('Refresh degree assignment source');
            const retry = button(T('Retry degree assignment source'), refresh);
            retry.disabled = true;
            body.append(
                node(
                    'p',
                    { role: 'status' },
                    T('Reading the current degree assignment…'),
                ),
                retry,
                button(T('Resume degree assignment draft'), choose),
                button(T('Back to selected requirements'), back),
            );
            try {
                const value = await request(base);
                if (!current(turn)) return;
                if (!validSource(value)) return denied();
                source = value;
                needsSource = false;
                if (source.scope.status !== 'active') return back();
                return choose();
            } catch (error) {
                if (!current(turn) || error.inactiveDegreeSurface) return;
                if ([401, 403, 404].includes(error.status)) return denied();
                alert(
                    T(
                        'The current assignment could not be read. Retry this read; the publication, pursuit date and reason are retained.',
                    ),
                );
            } finally {
                if (current(turn)) retry.disabled = false;
            }
        }
        async function choose() {
            const turn = mount('Choose student degree requirements');
            const state = node('p', {
                role: 'status',
                tabindex: '-1',
                'aria-live': 'polite',
                class: 'audit-status',
            });
            const cards = node('div', { class: 'audit-library-grid' });
            const date = node('input', {
                id: 'degree-assignment-start',
                type: 'date',
                class: 'form-control',
                required: true,
            });
            const reason = node('textarea', {
                id: 'degree-assignment-reason',
                rows: '4',
                class: 'form-control',
                required: true,
            });
            date.value = draft.started;
            reason.value = draft.reason;
            const error = node('p', {
                id: 'degree-assignment-error',
                hidden: true,
                role: 'alert',
                tabindex: '-1',
                class: 'text-danger',
            });
            date.setAttribute('aria-describedby', error.id);
            reason.setAttribute('aria-describedby', error.id);
            let revision = 0,
                busy = false,
                after = accepted.cursor,
                trail = [...accepted.trail],
                next = null,
                failed = null,
                reviewing = false;
            date.addEventListener('input', () => {
                if (!current(turn) || !body.contains(date)) return;
                draft.started = date.value;
                revision++;
            });
            reason.addEventListener('input', () => {
                if (!current(turn) || !body.contains(reason)) return;
                draft.reason = reason.value;
                revision++;
            });
            const previous = button(T('Previous page'), () =>
                read(trail.at(-1) ?? null, trail.slice(0, -1)),
            );
            const following = button(T('Next page'), () =>
                read(next, [...trail, after]),
            );
            const retry = button(T('Retry degree publication page'), () =>
                read(failed.after, failed.trail),
            );
            const reload = button(T('Refresh degree publication page'), () =>
                read(after, trail),
            );
            const first = button(T('First degree publication page'), () =>
                read(null, []),
            );
            const refreshSource = button(
                T('Refresh degree assignment source'),
                refresh,
            );
            const review = button(
                T('Review requirement assignment'),
                reviewDraft,
                'btn-primary',
            );
            const selected = node('p', { class: 'text-break' });
            function update() {
                selected.textContent = draft.publication
                    ? T(
                          'Selected version {version}: {name}.',
                          draft.publication,
                      )
                    : '';
                review.disabled = reviewing || needsSource || busy;
                previous.disabled = busy || !trail.length;
                following.disabled =
                    busy || next === null || trail.length >= 49;
                reload.disabled = first.disabled = busy;
                retry.hidden = failed === null;
                retry.disabled = busy;
                refreshSource.disabled = reviewing;
            }
            body.append(
                node(
                    'p',
                    {},
                    T(
                        'Choose a specific published version for the current matriculation cohort. Record the actual pursuit start date; it is not inferred from the entry term. This replaces only the selected program’s requirement reference.',
                    ),
                ),
                ...(needsSource
                    ? [
                          node(
                              'p',
                              { role: 'status', class: 'alert alert-info' },
                              T(
                                  'Refresh degree assignment source before another review. Your draft is retained.',
                              ),
                          ),
                      ]
                    : []),
                cards,
                state,
                actions(previous, following, reload, retry, first),
                selected,
                node(
                    'label',
                    { for: date.id, class: 'form-label' },
                    T('Program pursuit start date'),
                ),
                date,
                node(
                    'label',
                    { for: reason.id, class: 'form-label' },
                    T('Reason for requirement assignment'),
                ),
                reason,
                error,
                actions(
                    review,
                    refreshSource,
                    button(T('Back to selected requirements'), back),
                ),
            );
            async function read(wanted = after, stack = trail) {
                if (!current(turn) || busy) return;
                busy = true;
                const locked = [...cards.querySelectorAll('input')].map(
                    (input) => [input, input.disabled],
                );
                locked.forEach(([input]) => {
                    input.disabled = true;
                });
                failed = null;
                update();
                state.textContent = T('Reading degree publications…');
                try {
                    const page = await post(
                        base + 'choices/',
                        wanted ? { cursor: wanted } : {},
                    );
                    if (!current(turn)) return;
                    if (
                        !Array.isArray(page.items) ||
                        page.items.length > 10 ||
                        !cursor(page.next_cursor) ||
                        (page.next_cursor !== null &&
                            [wanted, ...stack].includes(page.next_cursor)) ||
                        (page.template_id !== null && !id(page.template_id)) ||
                        page.items.some(
                            (item) =>
                                !id(item.version_id) ||
                                !count(item.version) ||
                                item.version < 1 ||
                                !text(item.name) ||
                                !text(item.academic_year_code),
                        )
                    )
                        return denied();
                    after = wanted;
                    trail = [...stack];
                    next = page.next_cursor;
                    accepted = { cursor: after, trail: [...trail] };
                    cards.replaceChildren();
                    for (const item of page.items) {
                        const input = node('input', {
                            type: 'radio',
                            name: 'student-requirement-version',
                            value: item.version_id,
                            checked:
                                draft.publication?.version_id ===
                                item.version_id,
                            disabled:
                                item.assignable === false ||
                                ![3, 4].includes(item.schema_version),
                        });
                        input.addEventListener('change', () => {
                            if (!current(turn) || busy || input.disabled)
                                return;
                            draft.publication = structuredClone(item);
                            draft.template = page.template_id;
                            revision++;
                            update();
                        });
                        cards.append(
                            node(
                                'article',
                                { class: 'audit-library-card' },
                                node(
                                    'label',
                                    { class: 'audit-source-choice' },
                                    input,
                                    node(
                                        'span',
                                        {},
                                        T(
                                            'Version {version} · {name} · {academic_year_code}',
                                            item,
                                        ),
                                    ),
                                ),
                                item.assignable === false
                                    ? node(
                                          'p',
                                          { class: 'form-text' },
                                          T(
                                              'This requirement version belongs to a different program catalog revision or needs an updated reusable-group composition.',
                                          ),
                                      )
                                    : null,
                            ),
                        );
                    }
                    if (!page.items.length)
                        cards.append(
                            node(
                                'p',
                                {},
                                T(
                                    'No published requirements for this matriculation cohort. Catalog staff must publish the degree composition first.',
                                ),
                            ),
                        );
                    state.textContent =
                        trail.length >= 49 && next !== null
                            ? T(
                                  'Fifty publication pages have been reached. Start from the first page to continue browsing.',
                              )
                            : T('Degree publications on this page: {count}.', {
                                  count: page.items.length,
                              });
                } catch (failure) {
                    if (!current(turn) || failure.inactiveDegreeSurface) return;
                    if ([401, 403, 404].includes(failure.status))
                        return denied();
                    failed = { after: wanted, trail: [...stack] };
                    state.setAttribute('role', 'alert');
                    state.textContent = T(
                        'The publication page could not be read. Retry the same page; your draft and accepted position are retained.',
                    );
                    state.focus();
                } finally {
                    if (current(turn)) {
                        busy = false;
                        locked.forEach(([input, disabled]) => {
                            if (input.isConnected) input.disabled = disabled;
                        });
                        update();
                    }
                }
            }
            async function reviewDraft() {
                if (!current(turn) || reviewing || busy || needsSource) return;
                const input = structuredClone(draft),
                    seq = revision;
                error.textContent = '';
                error.hidden = true;
                date.removeAttribute('aria-invalid');
                reason.removeAttribute('aria-invalid');
                if (
                    !input.publication ||
                    !input.started ||
                    !trim(input.reason) ||
                    [...input.reason].length > 1000 ||
                    /[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/.test(input.reason)
                ) {
                    error.hidden = false;
                    error.textContent = T(
                        'Choose a published version, the actual pursuit start date, and a reason of up to 1000 characters.',
                    );
                    (input.started ? reason : date).setAttribute(
                        'aria-invalid',
                        'true',
                    );
                    error.focus();
                    return;
                }
                reviewing = true;
                update();
                try {
                    const value = await post(base + 'review/', {
                        template_id: input.template,
                        requirements_version_id: input.publication.version_id,
                        pursuit_started_on: input.started,
                        reason: input.reason,
                    });
                    if (!current(turn) || revision !== seq) return;
                    if (
                        bound(value) &&
                        count(value.version) &&
                        value.scope &&
                        (value.version !== source.version ||
                            JSON.stringify(value.scope) !==
                                JSON.stringify(source.scope))
                    ) {
                        needsSource = true;
                        alert(
                            T(
                                'The assignment source changed. Refresh current source before reviewing the retained draft.',
                            ),
                        );
                        return;
                    }
                    if (
                        !bound(value) ||
                        !id(value.operation_id) ||
                        !count(value.version) ||
                        !selection(value.selection) ||
                        value.operation_id !== value.selection.decision_id ||
                        value.selection.template_id !== input.template ||
                        value.selection.requirements_version_id !==
                            input.publication.version_id ||
                        value.selection.pursuit_started_on !== input.started ||
                        value.reason !== trim(input.reason) ||
                        !text(value.review_token, 32768) ||
                        value.requirements?.version_id !==
                            input.publication.version_id ||
                        value.requirements.template_id !== input.template ||
                        value.requirements.version !==
                            input.publication.version ||
                        value.requirements.definition?.name !==
                            input.publication.name ||
                        value.requirements.academic_year_id !==
                            source.scope.academic_year_id ||
                        !Array.isArray(value.requirements.definition?.groups) ||
                        value.requirements.definition.groups.length > 25 ||
                        JSON.stringify(value.before) !==
                            JSON.stringify(source.selection) ||
                        value.requirements.program_id !==
                            source.scope.program_id ||
                        value.requirements.specialization_id != null ||
                        (value.before !== null && !selection(value.before))
                    )
                        return denied();
                    if (
                        value.version !== source.version ||
                        JSON.stringify(value.scope) !==
                            JSON.stringify(source.scope)
                    ) {
                        needsSource = true;
                        alert(
                            T(
                                'The assignment source changed. Refresh current source before reviewing the retained draft.',
                            ),
                        );
                        return;
                    }
                    return confirm(value, input);
                } catch (failure) {
                    if (!current(turn) || failure.inactiveDegreeSurface) return;
                    if ([401, 403, 404].includes(failure.status))
                        return denied();
                    needsSource = [400, 409, 410, 422].includes(failure.status);
                    alert(
                        needsSource
                            ? T(
                                  'The review was refused. Refresh degree assignment source before another review; your draft is retained.',
                              )
                            : T(
                                  'The assignment review could not be read. Retry review with the same draft.',
                              ),
                    );
                } finally {
                    if (current(turn)) {
                        reviewing = false;
                        update();
                    }
                }
            }
            update();
            await read();
        }
        const reference = operation => node('p', { class: 'text-break' }, T('receipt_reference'), ' ',
            node('code', { class: 'text-reset' }, operation));
        async function receipt(operation, reviewed = null) {
            const result = await post(base + 'receipt/', { operation_id: operation });
            const saved = result?.receipt;
            if (!saved) throw new Error(T('receipt_missing'));
            if (!bound(saved) || !selection(saved.selection)) {
                if (active(body)) denied();
                throw Object.assign(new Error(T('receipt_missing')), { status: 403 });
            }
            const publication = saved.requirements;
            if (saved.operation_id !== operation || saved.selection.decision_id !== operation
                || !count(saved.version) || saved.version < 1
                || !text(saved.recorded_at, 64) || !Number.isFinite(Date.parse(saved.recorded_at))
                || !text(publication?.definition?.name) || !count(publication.version) || publication.version < 1
                || publication.template_id !== saved.selection.template_id
                || publication.version_id !== saved.selection.requirements_version_id
                || (reviewed && (saved.version !== reviewed.version + 1
                    || publication.version !== reviewed.requirements.version
                    || publication.definition.name !== reviewed.requirements.definition.name
                    || Object.keys(reviewed.selection).some(key => reviewed.selection[key] !== saved.selection[key])))) {
                throw new Error(T('receipt_missing'));
            }
            return saved;
        }
        function confirm(value, input) {
            const turn = mount('Confirm student requirement assignment');
            const recovery = controls(body, () => {
                draft = acknowledged = null;
                generation++;
            });
            onDecision(body, recovery);
            const revise = button(T('Change selection'), async () => {
                if (!recovery.pending && current(turn)) {
                    needsSource = true;
                    return refresh();
                }
            });
            const cancel = button(T('Back to selected requirements'), back);
            body.append(
                node(
                    'p',
                    {},
                    T(
                        '{year} · Version {version}. Pursuit began {started}. Anticipated completion: {completion}.',
                        {
                            year: value.requirements.context.academic_year_code,
                            version: value.requirements.version,
                            started: input.started,
                            completion:
                                value.anticipated_completion_on ||
                                T('Not specified'),
                        },
                    ),
                ),
                node('p', {}, T('Reason: {reason}', { reason: input.reason })),
                node(
                    'p',
                    {},
                    value.before
                        ? T(
                              'Previously selected pursuit start: {started}. Requirement reference: {reference}.',
                              {
                                  started: value.before.pursuit_started_on,
                                  reference:
                                      value.before.requirements_version_id,
                              },
                          )
                        : T('No earlier degree requirement assignment.'),
                ),
                tree(value.requirements),
                reference(value.operation_id),
                node('p', { class: 'form-text' }, T('receipt_keep')),
                actions(revise, cancel),
            );
            recovery.mount(body, {
                label: T('Assign reviewed requirements'),
                revise: [revise, cancel],
                checkSaved: {
                    label: T('receipt_check'),
                    failed: T('receipt_missing'),
                    read: () => recovery.guard(() => receipt(value.operation_id, value)),
                },
                commit: () =>
                    recovery.guard(async () => {
                        const receipt = await post(base + 'assign/', {
                            review_token: value.review_token,
                        });
                        if (!current(turn)) return null;
                        if (
                            !bound(receipt) ||
                            receipt.operation_id !== value.operation_id ||
                            receipt.first_version !== value.version + 1 ||
                            receipt.last_version !== value.version + 1 ||
                            !Array.isArray(receipt.event_ids) ||
                            receipt.event_ids.length !== 1 ||
                            !receipt.event_ids.every(id)
                        ) {
                            denied();
                            return null;
                        }
                        return receipt;
                    }),
                saved: (receipt) => {
                    if (receipt && current(turn)) {
                        acknowledged = {
                            operation_id: value.operation_id,
                            requirements: value.requirements,
                            selection: value.selection,
                            version: value.version + 1,
                            recorded_at: receipt.recorded_at,
                        };
                        draft = {
                            publication: null,
                            template: null,
                            started: '',
                            reason: '',
                        };
                        return acceptedView();
                    }
                },
            });
        }
        async function acceptedView() {
            const turn = mount('Degree requirement assignment recorded');
            const acceptedResult = node(
                'section',
                {
                    'aria-label': T('Accepted degree requirement assignment'),
                    class: 'border rounded p-3 my-3',
                },
                node('h2', { class: 'h5' }, T('Original accepted assignment')),
                reference(acknowledged.operation_id),
                ...(acknowledged.recorded_at ? [node('p', {}, T('receipt_date', {
                    version: acknowledged.version, date: acknowledged.recorded_at,
                }))] : []),
                node(
                    'p',
                    {},
                    T('{name} · Version {version}', {
                        name: acknowledged.requirements.definition.name,
                        version: acknowledged.requirements.version,
                    }),
                ),
                node(
                    'p',
                    {},
                    T('Pursuit began {started}.', {
                        started: acknowledged.selection.pursuit_started_on,
                    }),
                ),
                node(
                    'p',
                    { class: 'form-text' },
                    T(
                        'This is the original accepted assignment. Current selection is read separately and may reflect a later decision.',
                    ),
                ),
            );
            const currentResult = node('section', {
                'aria-label': T('Current degree requirement assignment'),
                class: 'border rounded p-3 my-3',
            });
            const retry = button(T('Retry current degree assignment'), read);
            const onward = button(T('Back to selected requirements'), back);
            body.append(
                acceptedResult,
                currentResult,
                actions(
                    retry,
                    button(T('Assignment history'), () =>
                        history(base, back, {
                            person,
                            program: source.scope.program_id,
                        }),
                    ),
                    onward,
                ),
            );
            let busy = false;
            async function read() {
                if (!current(turn) || busy) return;
                busy = true;
                retry.disabled = true;
                currentResult.replaceChildren(
                    node(
                        'p',
                        { role: 'status' },
                        T('Reading the current degree assignment…'),
                    ),
                );
                try {
                    const value = await request(base);
                    if (!current(turn)) return;
                    if (
                        !validSource(value) ||
                        (value.selection !== null &&
                            (!value.requirements ||
                                value.requirements.version_id !==
                                    value.selection.requirements_version_id))
                    )
                        return denied();
                    currentResult.replaceChildren(
                        node(
                            'h2',
                            { class: 'h5' },
                            T('Current degree requirement assignment'),
                        ),
                        node(
                            'p',
                            {},
                            value.selection
                                ? T('{name} · Version {version}', {
                                      name: value.requirements.definition.name,
                                      version: value.requirements.version,
                                  })
                                : T(
                                      'No published requirements have been assigned.',
                                  ),
                        ),
                        ...(value.selection
                            ? [
                                  node(
                                      'p',
                                      {},
                                      T('Pursuit began {started}.', {
                                          started:
                                              value.selection
                                                  .pursuit_started_on,
                                      }),
                                  ),
                              ]
                            : []),
                    );
                } catch (failure) {
                    if (!current(turn) || failure.inactiveDegreeSurface) return;
                    if ([401, 403, 404].includes(failure.status))
                        return denied();
                    currentResult.replaceChildren(
                        node(
                            'p',
                            { role: 'alert' },
                            T(
                                'The accepted assignment is retained. Current source is unavailable; retry only this read.',
                            ),
                        ),
                    );
                } finally {
                    if (current(turn)) {
                        busy = false;
                        retry.disabled = false;
                    }
                }
            }
            await read();
        }
        if (!validSource(source)) {
            mount('Choose student degree requirements');
            return denied();
        }
        if (finderHost) {
            body = finderHost;
            finderHost.append(window.privateReceiptFinder({
                node, task, body, labels,
                read: operation => receipt(operation),
                show: saved => {
                    acknowledged = saved;
                    return acceptedView();
                },
            }));
            return;
        }
        await choose();
    }
    return { open };
};
