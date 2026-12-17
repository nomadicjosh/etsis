/* Exact retained requirement assignments share protected recovery; inspection keeps the same proof in memory. */
window.createStudentSpecializationRequirements = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, recordSummary } = ui;
    const labels = JSON.parse(
        document.getElementById('specialization-requirement-labels')
            .textContent,
    );
    const T = (message, values = {}) =>
        (labels[message] || message).replace(/\{([a-z_]+)\}/g, (_, key) =>
            String(values[key] ?? ''),
        );
    const id = (value) =>
        typeof value === 'string' &&
        /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const integer = (value) => Number.isSafeInteger(value) && value >= 0;
    const text = (value, max = 2000) =>
        typeof value === 'string' && value.length > 0 && value.length <= max;
    const revision = (value) =>
        typeof value === 'string' && /^[a-f0-9]{64}$/.test(value);
    const cursor = (value) =>
        value === null ||
        (text(value, 16384) && !/[\x00-\x1f\x7f]/.test(value));
    const trim = (value) =>
        value.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, '');
    const actions = (...controls) =>
        node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    const heading = (value) =>
        node('h3', { class: 'h5 text-break', tabindex: '-1' }, value);
    const describe = (value) =>
        value
            ? T('{name} · Assigned publication {version}', {
                  name: value.requirements_name,
                  version: value.requirements_version,
              })
            : T(
                  'No requirements publication has been assigned to this specialization.',
              );
    let session = null;
    function open(base, choice, back) {
        const match = base.match(
            /^\/sis\/students\/([0-7][0-9A-HJKMNP-TV-Z]{25})\/programs\/([0-7][0-9A-HJKMNP-TV-Z]{25})\/specializations\/$/,
        );
        if (
            !match ||
            !id(choice?.id) ||
            !text(choice.code) ||
            !text(choice.title) ||
            (session && !session.beforeLeave())
        )
            return;
        session?.dispose();
        const student = match[1],
            assignment = match[2],
            specialization = choice.id,
            path = base + specialization + '/requirements/',
            title = T('Specialization requirements');
        let source = null,
            person = null,
            program = null,
            draft = { publication: null, template: null, reason: '' },
            acknowledged = null,
            needsRead = true,
            inspection = null,
            accepted = { cursor: null, trail: [] };
        session = window.createRegistrationChangeSession(
            {
                node,
                request,
                task: (run) => task(run),
                open: () =>
                    openDrawer(title, T('RETAINED STUDENT REQUIREMENTS'), {
                        record: null,
                        studentId: student,
                    }),
                clear: () => {
                    inspection?.close();
                    inspection?.remove();
                    inspection = null;
                    source = draft = acknowledged = accepted = null;
                    person = program = null;
                },
                onDenied: () => {
                    ui.invalidate?.(s.root);
                    document.getElementById('drawer-title').textContent = title;
                    const root = s.root,
                        exit = node(
                            'button',
                            {
                                type: 'button',
                                class: 'btn btn-outline-primary',
                            },
                            T('Back to specialization choices'),
                        );
                    exit.addEventListener('click', () => {
                        if (
                            root.isConnected &&
                            exit.isConnected &&
                            window.privateWorkflowActive(exit)
                        )
                            task(back);
                    });
                    root.append(exit);
                },
            },
            title,
        );
        const s = session;
        const button = (turn, label, run, primary = false) =>
            s.button(
                label,
                () => {
                    if (s.current(turn) && !inspection) return run();
                },
                primary,
            );
        const leave = () => {
            if (s.beforeLeave()) {
                s.dispose();
                return back();
            }
        };
        const bound = (value) =>
            value &&
            value.student_id === student &&
            value.assignment_id === assignment &&
            value.specialization_id === specialization &&
            id(value.person_id) &&
            (person === null || person === value.person_id);
        const scope = (value) =>
            value &&
            value.student_id === student &&
            value.assignment_id === assignment &&
            id(value.program_id) &&
            (program === null || value.program_id === program) &&
            id(value.entry_term_id) &&
            ['active', 'closed'].includes(value.status) &&
            integer(value.status_position) &&
            (value.academic_year_id === null || id(value.academic_year_id)) &&
            (value.program_version_id === null ||
                id(value.program_version_id)) &&
            (value.cohort_binding_revision === null ||
                integer(value.cohort_binding_revision));
        const binding = (value) =>
            value &&
            [
                'decision_id',
                'previous_decision_id',
                'selection_decision_id',
                'program_id',
                'academic_year_id',
                'program_version_id',
                'template_id',
                'requirements_version_id',
            ].every((key) => id(value[key])) &&
            value.student_id === student &&
            value.assignment_id === assignment &&
            value.specialization_id === specialization &&
            (program === null || value.program_id === program) &&
            integer(value.cohort_binding_revision) &&
            integer(value.requirements_version) &&
            value.requirements_version > 0 &&
            text(value.requirements_name);
        const publication = (value) =>
            value &&
            [
                'template_id',
                'version_id',
                'program_id',
                'academic_year_id',
                'program_version_id',
            ].every((key) => id(value[key])) &&
            value.specialization_id === specialization &&
            (program === null || value.program_id === program) &&
            integer(value.version) &&
            value.version > 0 &&
            value.specialization?.id === specialization &&
            text(value.specialization.code) &&
            text(value.specialization.title) &&
            text(value.definition?.name) &&
            integer(value.definition.min_credits_milli) &&
            integer(value.definition.min_resident_milli) &&
            Array.isArray(value.definition.groups) &&
            value.definition.groups.length <= 25 &&
            value.program_publication?.version_id ===
                value.program_version_id &&
            text(value.program_publication.academic_year_code) &&
            text(value.program_publication.definition?.code) &&
            text(value.program_publication.definition.title);
        const matches = (requirements, selected) =>
            requirements.template_id === selected.template_id &&
            requirements.version_id === selected.requirements_version_id &&
            requirements.version === selected.requirements_version &&
            requirements.definition.name === selected.requirements_name &&
            requirements.program_version_id === selected.program_version_id &&
            requirements.academic_year_id === selected.academic_year_id;
        const validSource = (value) =>
            bound(value) &&
            scope(value.scope) &&
            integer(value.version) &&
            revision(value.revision) &&
            typeof value.cohort_changed === 'boolean' &&
            typeof value.can_manage === 'boolean' &&
            (value.selection === null
                ? value.requirements === null
                : binding(value.selection) &&
                  value.selection.program_id === value.scope.program_id &&
                  publication(value.requirements) &&
                  value.requirements.program_id === value.scope.program_id &&
                  matches(value.requirements, value.selection)) &&
            (!value.can_manage || value.scope.status === 'active');
        const row = (value) =>
            value &&
            id(value.version_id) &&
            id(value.program_version_id) &&
            value.specialization_id === specialization &&
            integer(value.version) &&
            value.version > 0 &&
            integer(value.schema_version) &&
            value.schema_version > 0 &&
            text(value.name) &&
            text(value.academic_year_code) &&
            typeof value.assignable === 'boolean';
        const validPage = (value, after, trail) =>
            bound(value) &&
            value.cursor === after &&
            scope(value.scope) &&
            integer(value.version) &&
            revision(value.revision) &&
            (value.template_id === null || id(value.template_id)) &&
            (value.current === null || binding(value.current)) &&
            value.specialization?.id === specialization &&
            text(value.specialization.code) &&
            text(value.specialization.title) &&
            Array.isArray(value.items) &&
            value.items.length <= 10 &&
            value.items.every(
                (item, i) =>
                    row(item) &&
                    (!i || item.version > value.items[i - 1].version) &&
                    item.assignable ===
                        (item.program_version_id ===
                            value.scope.program_version_id),
            ) &&
            (value.items.length === 0 || id(value.template_id)) &&
            cursor(value.next_cursor) &&
            (value.next_cursor === null ||
                (value.next_cursor !== after &&
                    !trail.includes(value.next_cursor)));
        const acknowledge = () =>
            acknowledged
                ? [
                      node(
                          'section',
                          {
                              'aria-label': T(
                                  'Accepted requirements assignment',
                              ),
                              class: 'border rounded bg-white p-3 my-3',
                          },
                          heading(T('Requirements assignment recorded.')),
                          node(
                              'p',
                              { class: 'text-break' },
                              T('{name} · Publication {version}', {
                                  name: acknowledged.definition.name,
                                  version: acknowledged.version,
                              }),
                          ),
                          node(
                              'p',
                              { class: 'form-text' },
                              T(
                                  'This is the original accepted assignment. Current requirements are read separately and may reflect a later assignment or removal.',
                              ),
                          ),
                      ),
                  ]
                : [];
        async function load(editor = false) {
            const turn = s.next();
            if (turn === null || !s.live()) return;
            needsRead = true;
            const retry = button(turn, T('Retry requirements source'), () =>
                load(editor),
            );
            retry.disabled = true;
            s.root.replaceChildren(
                s.status,
                ...acknowledge(),
                actions(
                    retry,
                    ...(source && editor
                        ? [button(turn, T('Resume requirements draft'), choose)]
                        : []),
                    button(turn, T('Back to specialization choices'), leave),
                ),
            );
            s.announce(T('Reading the current requirements assignment…'));
            s.status.focus();
            try {
                const value = await request(path);
                if (!s.current(turn)) return;
                if (!validSource(value)) {
                    s.deny();
                    return;
                }
                person ??= value.person_id;
                program ??= value.scope.program_id;
                source = value;
                needsRead = false;
                if (editor && source.can_manage) await choose();
                else overview();
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else
                    s.announce(
                        T(
                            'The requirements source could not be read. Retry only this read; your publication, reason and any accepted result are retained.',
                        ),
                        true,
                    );
            } finally {
                if (s.current(turn)) retry.disabled = false;
            }
        }
        function overview() {
            const turn = s.next();
            if (turn === null || !s.live()) return;
            s.root.replaceChildren(
                s.status,
                heading(choice.code + ' — ' + choice.title),
                ...acknowledge(),
                node(
                    'section',
                    {
                        'aria-label': T('Current requirements assignment'),
                        class: 'border rounded p-3 my-3',
                    },
                    heading(T('Current requirements assignment')),
                    node(
                        'p',
                        { class: 'text-break', role: 'status' },
                        describe(source.selection),
                    ),
                ),
                node(
                    'p',
                    { class: 'form-text' },
                    T(
                        'Assign an exact published requirements version. Later publications do not replace it. Degree requirements, earned work and financial records keep their separate decisions.',
                    ),
                ),
                ...(source.cohort_changed
                    ? [
                          node(
                              'p',
                              { role: 'alert', class: 'alert alert-warning' },
                              T(
                                  'The cohort changed after this assignment. Earlier requirements remain retained. Review specialization choices against the current cohort before assigning new requirements.',
                              ),
                          ),
                      ]
                    : []),
                ...(!source.can_manage
                    ? [
                          node(
                              'p',
                              { role: 'status', class: 'form-text' },
                              T(
                                  'A new assignment needs an active pursuit, current cohort selection and degree-assignment permission.',
                              ),
                          ),
                      ]
                    : []),
                actions(
                    ...(source.selection
                        ? [
                              button(
                                  turn,
                                  T('Inspect assigned requirements'),
                                  (event) => inspect(source.requirements, turn),
                              ),
                              button(
                                  turn,
                                  T('Review specialization progress'),
                                  () =>
                                      handoff(() =>
                                          ui.progress(path, () =>
                                              open(base, choice, back),
                                          ),
                                      ),
                              ),
                              button(turn, T('Specialization exceptions'), () =>
                                  handoff(() =>
                                      ui.exceptions(path, () =>
                                          open(base, choice, back),
                                      ),
                                  ),
                              ),
                          ]
                        : []),
                    ...(source.can_manage
                        ? [
                              button(
                                  turn,
                                  T('Choose a requirements publication'),
                                  choose,
                                  true,
                              ),
                          ]
                        : []),
                    button(turn, T('Refresh requirements source'), () =>
                        load(),
                    ),
                    button(turn, T('Back to specialization choices'), leave),
                ),
            );
            s.announce(
                acknowledged ? T('Requirements assignment recorded.') : '',
            );
            s.root.querySelector('h3').focus();
        }
        function handoff(run) {
            if (!s.beforeLeave()) return;
            s.dispose();
            return run();
        }
        function inspect(requirements, guard) {
            const active =
                typeof guard === 'function' ? guard : () => s.current(guard);
            if (!active() || inspection || !publication(requirements)) return;
            const controls = [
                ...s.root.querySelectorAll('button,input,select,textarea'),
            ].map((control) => [control, control.disabled]);
            controls.forEach(([control]) => {
                control.disabled = true;
            });
            const opener = document.activeElement;
            const modal = node('dialog', {
                class: 'report-workbench degree-audit-studio',
                'aria-labelledby': 'specialization-inspection-title',
            });
            inspection = modal;
            const close = () => {
                if (inspection !== modal) return;
                inspection = null;
                modal.close();
                modal.remove();
                if (active()) {
                    controls.forEach(([control, disabled]) => {
                        if (control.isConnected) control.disabled = disabled;
                    });
                    if (opener?.isConnected) opener.focus();
                }
            };
            const exit = node(
                'button',
                {
                    type: 'button',
                    class: 'btn btn-outline-primary',
                    onclick: close,
                },
                T('Back to builder'),
            );
            try {
                modal.append(
                    node(
                        'header',
                        { class: 'report-workbench-heading' },
                        node(
                            'h2',
                            { id: 'specialization-inspection-title' },
                            T('Requirements preview'),
                        ),
                    ),
                    node(
                        'div',
                        { class: 'report-workbench-body' },
                        ui.tree(requirements),
                        exit,
                    ),
                );
                modal.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape') {
                        event.preventDefault();
                        event.stopPropagation();
                        close();
                    }
                });
                modal.addEventListener('cancel', (event) => {
                    event.preventDefault();
                    close();
                });
                s.root.append(modal);
                modal.showModal();
                exit.focus();
            } catch {
                modal.remove();
                inspection = null;
                s.deny();
            }
        }
        async function choose() {
            const turn = s.next();
            if (turn === null || !s.live() || !source) return;
            let after = accepted.cursor,
                trail = [...accepted.trail],
                next = null,
                busy = false,
                failed = null,
                hasPage = false;
            const state = node('p', {
                    role: 'status',
                    'aria-live': 'polite',
                    tabindex: '-1',
                    class: 'form-text text-break',
                }),
                content = node('div'),
                selected = node('p', {
                    role: 'status',
                    class: 'form-text text-break',
                });
            const note = node('textarea', {
                id: 'specialization-requirement-reason',
                class: 'form-control',
                maxlength: 2000,
                rows: 4,
                required: true,
                'aria-describedby': 'specialization-requirement-error',
            });
            note.value = draft.reason;
            const error = node('p', {
                id: 'specialization-requirement-error',
                role: 'status',
                'aria-live': 'polite',
                tabindex: '-1',
                class: 'form-text text-break',
            });
            note.addEventListener('input', () => {
                if (s.current(turn) && note.isConnected) {
                    draft.reason = note.value;
                    note.removeAttribute('aria-invalid');
                    error.textContent = '';
                }
            });
            const review = button(
                turn,
                T('Review selected publication'),
                () => submit(draft.publication, draft.template),
                true,
            );
            const unavailable = () =>
                !source.can_manage ||
                draft.publication?.program_version_id !==
                    source.scope.program_version_id ||
                draft.publication?.version_id ===
                    source.selection?.requirements_version_id;
            function sync() {
                previous.disabled = busy || !trail.length;
                following.disabled = busy || !next || trail.length >= 49;
                refresh.disabled = retry.disabled = busy;
                first.disabled =
                    busy || (after === null && failed?.cursor == null);
                content.inert = busy;
                content.setAttribute('aria-busy', String(busy));
                review.disabled =
                    busy ||
                    !hasPage ||
                    needsRead ||
                    !draft.publication ||
                    unavailable();
                content
                    .querySelectorAll('button[data-requirement-review]')
                    .forEach((control) => {
                        control.disabled =
                            busy ||
                            needsRead ||
                            !source.can_manage ||
                            control.dataset.unavailable === 'true';
                    });
                selected.textContent = draft.publication
                    ? T('Selected: {name} · Publication {version}', {
                          name: draft.publication.name,
                          version: draft.publication.version,
                      }) +
                      (unavailable()
                          ? T(
                                ' This selection is already assigned or unavailable in the current context. Choose another publication or return to requirements.',
                            )
                          : '')
                    : T('Choose a matching publication below.');
            }
            const previous = button(turn, T('Previous requirements page'), () =>
                    read(trail.at(-1) ?? null, trail.slice(0, -1)),
                ),
                following = button(turn, T('Next requirements page'), () =>
                    read(next, [...trail, after]),
                ),
                refresh = button(turn, T('Refresh requirements page'), () =>
                    read(after, trail),
                ),
                retry = button(
                    turn,
                    T('Retry requirements page'),
                    () => failed && read(failed.cursor, failed.trail),
                ),
                first = button(turn, T('First requirements page'), () =>
                    read(null, []),
                );
            retry.hidden = true;
            function submit(publication, template) {
                if (
                    !s.current(turn) ||
                    busy ||
                    needsRead ||
                    !source.can_manage ||
                    !publication
                )
                    return;
                draft.reason = note.value;
                if (
                    !trim(draft.reason) ||
                    [...draft.reason].length > 1000 ||
                    /[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/.test(draft.reason)
                ) {
                    note.setAttribute('aria-invalid', 'true');
                    error.textContent = T(
                        'Enter a reason of up to 1,000 characters.',
                    );
                    error.setAttribute('role', 'alert');
                    error.focus();
                    return;
                }
                draft.publication = structuredClone(publication);
                draft.template = template;
                return confirm();
            }
            s.root.replaceChildren(
                s.status,
                heading(T('Choose specialization requirements')),
                node(
                    'p',
                    { class: 'text-break' },
                    choice.code + ' — ' + choice.title,
                ),
                ...(needsRead
                    ? [
                          node(
                              'p',
                              { role: 'status', class: 'alert alert-warning' },
                              T(
                                  'Refresh requirements source before another review. Your publication, reason and accepted page are retained.',
                              ),
                          ),
                      ]
                    : []),
                node(
                    'label',
                    { for: note.id, class: 'form-label' },
                    T('Reason for assigning these requirements'),
                ),
                note,
                error,
                selected,
                review,
                state,
                actions(previous, following, refresh, retry, first),
                content,
                actions(
                    button(turn, T('Refresh requirements source'), () =>
                        load(true),
                    ),
                    button(turn, T('Back to assigned requirements'), () =>
                        load(),
                    ),
                ),
            );
            async function read(candidate = after, stack = [...trail]) {
                if (!s.current(turn) || busy) return;
                if (!cursor(candidate) || stack.length > 49) {
                    s.deny();
                    return;
                }
                busy = true;
                failed = null;
                retry.hidden = true;
                sync();
                state.setAttribute('role', 'status');
                state.textContent = T('Reading published requirements…');
                try {
                    const value = await request(
                        path + 'choices/',
                        'POST',
                        candidate === null ? {} : { cursor: candidate },
                    );
                    if (!s.current(turn)) return;
                    if (!validPage(value, candidate, stack)) {
                        s.deny();
                        return;
                    }
                    if (
                        value.revision !== source.revision ||
                        value.version !== source.version
                    )
                        throw Object.assign(new Error(), { status: 409 });
                    after = candidate;
                    trail = [...stack];
                    accepted = { cursor: after, trail: [...trail] };
                    next = value.next_cursor;
                    hasPage = true;
                    content.replaceChildren();
                    for (const item of value.items) {
                        const unavailable =
                            !item.assignable ||
                            item.version_id ===
                                source.selection?.requirements_version_id;
                        const control = button(
                            turn,
                            T('Review publication {version}', {
                                version: item.version,
                            }),
                            () => submit(item, value.template_id),
                        );
                        control.dataset.requirementReview = '';
                        control.dataset.unavailable = String(unavailable);
                        content.append(
                            node(
                                'section',
                                { class: 'border rounded bg-white p-3 my-3' },
                                heading(
                                    T('{name} · Publication {version}', {
                                        name: item.name,
                                        version: item.version,
                                    }),
                                ),
                                node(
                                    'p',
                                    { class: 'form-text' },
                                    item.assignable
                                        ? T(
                                              'Matches this pursuit’s retained program revision.',
                                          )
                                        : T(
                                              'This publication belongs to a different program revision.',
                                          ),
                                ),
                                ...(!unavailable ? [control] : []),
                            ),
                        );
                    }
                    if (!value.items.length)
                        content.append(
                            node(
                                'p',
                                {},
                                T(
                                    'No requirements are published on this page for this specialization and academic year.',
                                ),
                            ),
                        );
                    state.textContent =
                        T('Publications on this page: {count}.', {
                            count: value.items.length,
                        }) +
                        (next && trail.length >= 49
                            ? T(
                                  ' This browse reached fifty pages. Start from the first page or contact the records office.',
                              )
                            : '');
                } catch (failure) {
                    if (!s.current(turn)) return;
                    if ([401, 403, 404].includes(failure.status)) {
                        s.deny();
                        return;
                    }
                    failed = { cursor: candidate, trail: [...stack] };
                    retry.hidden = false;
                    state.setAttribute('role', 'alert');
                    if ([400, 409, 410, 422].includes(failure.status)) {
                        needsRead = true;
                        state.textContent = T(
                            'This page or source changed. Retry the requested page or start from the first page, and refresh source before another review.',
                        );
                    } else
                        state.textContent = hasPage
                            ? T(
                                  'The accepted page remains displayed. Retry the same requested requirements page.',
                              )
                            : T(
                                  'Published requirements could not be read. Retry this page; no assignment was submitted.',
                              );
                } finally {
                    if (s.current(turn)) {
                        busy = false;
                        sync();
                        state.focus();
                    }
                }
            }
            sync();
            s.announce('');
            s.root.querySelector('h3').focus();
            if (source.can_manage) await read();
        }
        function confirm() {
            const context = structuredClone(source),
                input = structuredClone(draft);
            let reviewed = null;
            needsRead = true;
            return s.review({
                read: async () => {
                    s.status.focus();
                    const value = await request(path + 'review/', 'POST', {
                        revision: context.revision,
                        template_id: input.template,
                        requirements_version_id: input.publication.version_id,
                        reason: input.reason,
                    });
                    if (
                        bound(value) &&
                        (value.version !== context.version ||
                            value.revision !== context.revision)
                    )
                        throw Object.assign(new Error(), { status: 409 });
                    return value;
                },
                valid: (value) =>
                    bound(value) &&
                    id(value.operation_id) &&
                    value.version === context.version &&
                    value.revision === context.revision &&
                    value.reason === trim(input.reason) &&
                    text(value.review_token, 32768) &&
                    (value.before === null
                        ? context.selection === null
                        : binding(value.before) &&
                          context.selection !== null &&
                          Object.keys(context.selection).every(
                              (key) =>
                                  value.before[key] === context.selection[key],
                          )) &&
                    publication(value.requirements) &&
                    value.requirements.template_id === input.template &&
                    value.requirements.version_id ===
                        input.publication.version_id &&
                    value.requirements.version === input.publication.version &&
                    value.requirements.definition.name ===
                        input.publication.name &&
                    value.requirements.program_version_id ===
                        context.scope.program_version_id &&
                    value.requirements.academic_year_id ===
                        context.scope.academic_year_id,
                present: (value, guard) => {
                    const h = heading(value.requirements.definition.name);
                    requestAnimationFrame(() => {
                        if (
                            h.isConnected &&
                            guard.current() &&
                            s.root.contains(h)
                        )
                            h.focus();
                    });
                    const inspectButton = node(
                        'button',
                        { type: 'button', class: 'btn btn-outline-primary' },
                        T('Inspect reviewed requirements'),
                    );
                    inspectButton.addEventListener('click', () => {
                        if (
                            guard.current() &&
                            inspectButton.isConnected &&
                            !inspectButton.disabled
                        )
                            inspect(value.requirements, guard.current);
                    });
                    return [
                        h,
                        node('p', { class: 'text-break' }, T('receipt_reference'), ' ',
                            node('code', { class: 'text-reset' }, value.operation_id)),
                        node('p', { class: 'form-text' }, T('receipt_keep')),
                        recordSummary([
                            [T('Before'), describe(value.before)],
                            [
                                T('After'),
                                T('{name} · Publication {version}', {
                                    name: value.requirements.definition.name,
                                    version: value.requirements.version,
                                }),
                            ],
                        ]),
                        node(
                            'p',
                            {
                                class: 'text-break',
                                style: 'white-space: pre-wrap',
                            },
                            input.reason,
                        ),
                        inspectButton,
                    ];
                },
                command: (value) => ({ review_token: value.review_token }),
                binding: (value) => {
                    reviewed = structuredClone(value.requirements);
                    return {
                        operation: value.operation_id,
                        version: value.version + 1,
                    };
                },
                submit: (command) => request(path + 'commit/', 'POST', command),
                checkLabel: T('receipt_check'),
                checkFailed: T('receipt_missing'),
                checkReceipt: async (_, proof) => {
                    const result = await request(base + 'receipt/', 'POST', { operation_id: proof.operation });
                    const saved = result?.receipt;
                    if (!saved) throw new Error(T('receipt_missing'));
                    if (saved.kind !== 'requirements' || saved.specialization?.id !== specialization
                        || saved.requirements_version_id !== reviewed.version_id
                        || saved.requirements_version !== reviewed.version
                        || saved.requirements_name !== reviewed.definition.name
                        || saved.template_id !== reviewed.template_id
                        || saved.program_version_id !== reviewed.program_version_id) return null;
                    return saved;
                },
                validReceipt: (value, command, proof) =>
                    bound(value) &&
                    value.operation_id === proof.operation &&
                    value.first_version === proof.version &&
                    value.last_version === proof.version &&
                    Array.isArray(value.event_ids) &&
                    value.event_ids.length === 1 &&
                    value.event_ids.every(id),
                label: T('Confirm requirements assignment'),
                refresh: () => load(true),
                returns: [
                    [T('Revise requirements assignment'), choose],
                    [T('Back to assigned requirements'), () => load()],
                ],
                done: () => {
                    acknowledged = reviewed;
                    draft = { publication: null, template: null, reason: '' };
                    return load();
                },
            });
        }
        s.begin(() => load());
    }
    return { open };
};

/* Recover only the independent specialization reader; the existing renderer retains captured drilldowns. */
window.createSpecializationProgressRead = function (ui) {
    'use strict';
    const { node, screen, post, button, active, deny, render } = ui;
    const labels = JSON.parse(
        document.getElementById('specialization-requirement-labels')
            .textContent,
    );
    const T = (message) => labels[message] || message;
    async function open(base, back) {
        const match = base.match(
            /^\/sis\/students\/([0-7][0-9A-HJKMNP-TV-Z]{25})\/programs\/([0-7][0-9A-HJKMNP-TV-Z]{25})\/specializations\/([0-7][0-9A-HJKMNP-TV-Z]{25})\/requirements\/$/,
        );
        if (!match) return;
        const body = screen(
            T('Specialization progress review'),
            T('INDEPENDENT RETAINED REVIEW'),
        );
        let busy = false;
        const state = node('p', {
            role: 'status',
            'aria-live': 'polite',
            tabindex: '-1',
            class: 'text-break',
        });
        const retry = button(T('Retry specialization progress'), read),
            exit = button(T('Back to specialization requirements'), back);
        body.append(
            state,
            node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, retry, exit),
        );
        async function read() {
            if (!active(body) || busy) return;
            busy = true;
            retry.disabled = true;
            state.setAttribute('role', 'status');
            state.textContent = T('Reading current specialization progress…');
            state.focus();
            try {
                const data = await post(base + 'progress/', {});
                if (!active(body)) return;
                if (
                    !data ||
                    data.student_id !== match[1] ||
                    data.assignment_id !== match[2] ||
                    data.specialization_id !== match[3] ||
                    data.mode !== 'assigned_specialization' ||
                    ![
                        'review',
                        'needs_selection',
                        'needs_review',
                        'inconsistent',
                        'limited',
                    ].includes(data.status) ||
                    (data.status === 'review' &&
                        data.context?.specialization?.id !== match[3])
                ) {
                    deny();
                    return;
                }
                render(base, back, data);
            } catch (error) {
                if (!active(body) || error.inactiveDegreeSurface) return;
                if ([401, 403, 404].includes(error.status)) {
                    deny();
                    body.append(
                        button(T('Back to specialization requirements'), back),
                    );
                } else {
                    state.setAttribute('role', 'alert');
                    state.textContent = T(
                        'Specialization progress could not be verified. Retry this read; no earlier or partial totals are displayed.',
                    );
                    state.focus();
                }
            } finally {
                if (active(body)) {
                    busy = false;
                    retry.disabled = false;
                }
            }
        }
        await read();
    }
    return { open };
};
