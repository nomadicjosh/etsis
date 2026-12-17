/* Selection recovery keeps original protected proofs separate from current pursuit choices. */
window.createStudentSpecializations = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, recordSummary } = ui;
    const labels = JSON.parse(
        document.getElementById('student-specialization-labels').textContent,
    );
    const T = (message, values = {}) =>
        (labels[message] || message).replace(/\{([a-z_]+)\}/g, (_, key) =>
            String(values[key] ?? ''),
        );
    const id = (value) =>
        typeof value === 'string' &&
        /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const integer = (value) => Number.isSafeInteger(value) && value >= 0;
    const text = (value, max = 2000, empty = false) =>
        typeof value === 'string' &&
        value.length <= max &&
        (empty || value.length > 0);
    const revision = (value) =>
        typeof value === 'string' && /^[a-f0-9]{64}$/.test(value);
    const instant = (value) =>
        text(value, 64) &&
        /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/.test(
            value,
        ) &&
        Number.isFinite(Date.parse(value));
    const cursor = (value) =>
        value === null ||
        (text(value, 10000) && !/[\x00-\x1f\x7f]/.test(value));
    const kinds = [
        'major',
        'minor',
        'concentration',
        'track',
        'specialization',
    ];
    const typeLabels = {
        major: T('Major'),
        minor: T('Minor'),
        concentration: T('Concentration'),
        track: T('Track'),
        specialization: T('Specialization'),
    };
    const reference = (value) =>
        value && id(value.id) && text(value.code) && text(value.title);
    const department = (value) =>
        reference(value) &&
        (!Object.hasOwn(value, 'school') ||
            value.school === null ||
            reference(value.school));
    const choice = (value) =>
        reference(value) &&
        (value.description === null || text(value.description, 20000, true)) &&
        integer(value.revision) &&
        (!Object.hasOwn(value, 'kind') || kinds.includes(value.kind)) &&
        (!Object.hasOwn(value, 'department') ||
            value.department === null ||
            department(value.department)) &&
        (!Object.hasOwn(value, 'additional_departments') ||
            (Array.isArray(value.additional_departments) &&
                value.additional_departments.length <= 5 &&
                value.additional_departments.every(department))) &&
        (!Object.hasOwn(value, 'parent_major') ||
            value.parent_major === null ||
            reference(value.parent_major));
    const unique = (rows) =>
        new Set(rows.map((row) => row.id)).size === rows.length;
    const limits = (value) =>
        value &&
        integer(value.minimum) &&
        integer(value.maximum) &&
        value.minimum <= value.maximum &&
        value.maximum <= 100;
    const typed = (value) =>
        value === null ||
        (value &&
            (!Array.isArray(value) || value.length === 0) &&
            Object.entries(value).length <= 5 &&
            Object.entries(value).every(
                ([kind, rule]) => kinds.includes(kind) && limits(rule),
            ));
    const exclusions = (value, ids = null) =>
        value === undefined ||
        (Array.isArray(value) &&
            value.length <= 32 &&
            value.every(
                (pair) =>
                    Array.isArray(pair) &&
                    pair.length === 2 &&
                    pair.every(id) &&
                    pair[0] < pair[1] &&
                    (!ids || pair.every((key) => ids.has(key))),
            ) &&
            new Set(value.map((pair) => pair.join(':'))).size === value.length);
    const selection = (value) =>
        value &&
        id(value.program_version_id) &&
        text(value.program_code) &&
        text(value.program_title) &&
        text(value.academic_year_code) &&
        integer(value.catalog_revision) &&
        value.catalog_revision > 0 &&
        limits(value.limits) &&
        typed(value.kind_limits ?? null) &&
        Array.isArray(value.specializations) &&
        value.specializations.length <= 100 &&
        value.specializations.every(choice) &&
        unique(value.specializations) &&
        exclusions(value.component_exclusions);
    const equal = (a, b) => {
        if (a === b) return true;
        if (
            !a ||
            !b ||
            typeof a !== 'object' ||
            typeof b !== 'object' ||
            Array.isArray(a) !== Array.isArray(b)
        )
            return false;
        const keys = Object.keys(a).sort(),
            other = Object.keys(b).sort();
        return (
            keys.length === other.length &&
            keys.every((key, i) => key === other[i] && equal(a[key], b[key]))
        );
    };
    const actions = (...controls) =>
        node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    const heading = (value) =>
        node('h3', { class: 'h5 text-break', tabindex: '-1' }, value);
    const trim = (value) =>
        value.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, '');
    const majorText = (value) =>
        !Object.hasOwn(value, 'parent_major')
            ? T('Required-major relationship: not recorded in this publication')
            : value.parent_major
              ? T('Requires major: {major}', {
                    major:
                        value.parent_major.code +
                        ' — ' +
                        value.parent_major.title,
                })
              : T('Required major: none');
    let session = null;
    function open(student, assignment, back, context = 'student') {
        if (
            !id(student) ||
            !id(assignment) ||
            (session && !session.beforeLeave())
        )
            return;
        session?.dispose();
        const base = `/sis/students/${student}/programs/${assignment}/specializations/`,
            title = T('Student specializations'),
            exitLabel =
                context === 'report'
                    ? T('Back to report')
                    : T('Back to student');
        let source = null,
            person = null,
            programId = null,
            entryTerm = null,
            draft = null,
            acknowledged = null,
            needsRead = true,
            accepted = { cursor: null, trail: [], throughVersion: null };
        session = window.createRegistrationChangeSession(
            {
                node,
                request,
                task: (run) => task(run),
                open: () =>
                    openDrawer(title, T('ONE PROGRAM PURSUIT'), {
                        record: null,
                        studentId: student,
                    }),
                clear: () => {
                    source = draft = acknowledged = accepted = null;
                    person = programId = entryTerm = null;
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
                            exitLabel,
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
        const button = (turn, label, run, main = false) =>
            s.button(
                label,
                () => {
                    if (s.current(turn)) return run();
                },
                main,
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
            id(value.person_id) &&
            (person === null || value.person_id === person);
        const validSource = (value) => {
            const scope = value?.scope,
                publication = value?.program,
                snapshot = publication?.specializations;
            return (
                bound(value) &&
                integer(value.version) &&
                revision(value.revision) &&
                scope &&
                scope.student_id === student &&
                scope.assignment_id === assignment &&
                id(scope.program_id) &&
                (programId === null || scope.program_id === programId) &&
                id(scope.entry_term_id) &&
                (entryTerm === null || scope.entry_term_id === entryTerm) &&
                ['active', 'closed'].includes(scope.status) &&
                integer(scope.status_position) &&
                (scope.academic_year_id === null ||
                    id(scope.academic_year_id)) &&
                (scope.program_version_id === null ||
                    id(scope.program_version_id)) &&
                (scope.cohort_binding_revision === null ||
                    integer(scope.cohort_binding_revision)) &&
                typeof value.cohort_changed === 'boolean' &&
                typeof value.can_manage === 'boolean' &&
                (value.selection === null || selection(value.selection)) &&
                (!value.can_manage ||
                    (scope.status === 'active' && publication !== null)) &&
                (publication === null ||
                    (publication.program_id === scope.program_id &&
                        publication.academic_year_id ===
                            scope.academic_year_id &&
                        text(publication.academic_year_code) &&
                        integer(publication.catalog_revision) &&
                        publication.catalog_revision > 0 &&
                        text(publication.definition?.code) &&
                        text(publication.definition.title) &&
                        snapshot &&
                        limits(snapshot.effective) &&
                        typed(snapshot.kind_limits ?? null) &&
                        Array.isArray(snapshot.offered) &&
                        snapshot.offered.length <= 100 &&
                        snapshot.offered.every(choice) &&
                        unique(snapshot.offered) &&
                        exclusions(
                            snapshot.component_exclusions,
                            new Set(snapshot.offered.map((row) => row.id)),
                        ) &&
                        snapshot.offered.every(
                            (row) =>
                                !row.parent_major ||
                                snapshot.offered.some(
                                    (other) =>
                                        other.id === row.parent_major.id &&
                                        other.kind === 'major' &&
                                        other.code === row.parent_major.code &&
                                        other.title === row.parent_major.title,
                                ),
                        )))
            );
        };
        const snapshot = () => source.program?.specializations;
        function summarize(value, label, turn = null, handoff = false) {
            const section = node(
                'section',
                {
                    class: 'border rounded bg-white p-3 my-3',
                    'aria-label': label,
                },
                heading(label),
            );
            if (value === null) {
                section.append(
                    node(
                        'p',
                        {},
                        T('No specialization decision has been recorded.'),
                    ),
                );
                return section;
            }
            section.append(
                node(
                    'p',
                    { class: 'text-break' },
                    T('{code} · {title} · {year} · revision {revision}', {
                        code: value.program_code,
                        title: value.program_title,
                        year: value.academic_year_code,
                        revision: value.catalog_revision,
                    }),
                ),
            );
            if (!value.specializations.length)
                section.append(
                    node('p', {}, T('No specializations selected.')),
                );
            for (const row of value.specializations) {
                section.append(
                    node(
                        'p',
                        { class: 'mb-1 text-break' },
                        row.code + ' — ' + row.title,
                    ),
                    node(
                        'p',
                        { class: 'form-text' },
                        window.curriculumOrganizationText(row),
                    ),
                    node('p', { class: 'form-text' }, majorText(row)),
                );
                if (row.description)
                    section.append(
                        node(
                            'details',
                            {},
                            node(
                                'summary',
                                {},
                                T('About {code}', { code: row.code }),
                            ),
                            node(
                                'p',
                                { class: 'course-description-text text-break' },
                                row.description,
                            ),
                        ),
                    );
                if (handoff)
                    section.append(
                        button(
                            turn,
                            T('Requirements for {code}', { code: row.code }),
                            () => {
                                if (!s.beforeLeave()) return;
                                const target = structuredClone(row);
                                s.dispose();
                                return ui.requirements(base, target, () =>
                                    open(student, assignment, back, context),
                                );
                            },
                        ),
                    );
            }
            return section;
        }
        const acknowledgement = () =>
            acknowledged
                ? [
                      summarize(
                          acknowledged,
                          T('Accepted specialization selection'),
                      ),
                      node(
                          'p',
                          { class: 'form-text' },
                          T(
                              'This is the original accepted selection. Current choices are read separately and can reflect a later decision.',
                          ),
                      ),
                  ]
                : [];
        async function load(saved = false) {
            const turn = s.next();
            if (turn === null || !s.live()) return;
            needsRead = true;
            const retry = button(turn, T('Retry specialization source'), () =>
                load(saved),
            );
            retry.disabled = true;
            s.root.replaceChildren(
                s.status,
                ...acknowledgement(),
                actions(
                    retry,
                    ...(source && draft && !saved
                        ? [button(turn, T('Resume selection draft'), edit)]
                        : []),
                    button(turn, exitLabel, leave),
                ),
            );
            s.announce(T('Reading the retained curriculum…'));
            s.status.focus();
            try {
                const value = await request(base);
                if (!s.current(turn)) return;
                if (!validSource(value)) {
                    s.deny();
                    return;
                }
                person ??= value.person_id;
                programId ??= value.scope.program_id;
                entryTerm ??= value.scope.entry_term_id;
                source = value;
                needsRead = false;
                if (!saved && !draft && source.can_manage)
                    draft = {
                        ids: !source.cohort_changed
                            ? source.selection?.specializations.map(
                                  (row) => row.id,
                              ) || []
                            : [],
                        reason: '',
                        search: '',
                        offset: 0,
                    };
                if (saved) savedView();
                else edit();
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else
                    s.announce(
                        T(
                            'The specialization source could not be read. Retry this read; your choices, search, reason and any accepted result are retained.',
                        ),
                        true,
                    );
            } finally {
                if (s.current(turn)) retry.disabled = false;
            }
        }
        function sourceNotes() {
            return [
                ...(source.cohort_changed
                    ? [
                          node(
                              'p',
                              { role: 'alert', class: 'alert alert-warning' },
                              T(
                                  'The matriculation cohort changed after the recorded selection. Earlier choices remain retained. Review a new selection against this pursuit’s current cohort.',
                              ),
                          ),
                      ]
                    : []),
                ...(source.program === null
                    ? [
                          node(
                              'p',
                              { role: 'status', class: 'alert alert-info' },
                              T(
                                  'This pursuit has no retained program publication. Review its matriculation cohort before selecting specializations. Today’s catalog is not used to invent earlier choices.',
                              ),
                          ),
                      ]
                    : []),
                ...(!source.can_manage
                    ? [
                          node(
                              'p',
                              { role: 'status' },
                              source.scope.status === 'closed'
                                  ? T(
                                        'This pursuit is closed. Its recorded selections and history remain available.',
                                    )
                                  : T(
                                        'Changing selections requires degree-assignment permission and student-record access.',
                                    ),
                          ),
                      ]
                    : []),
            ];
        }
        function savedView() {
            const turn = s.next();
            if (turn === null || !s.live()) return;
            s.root.replaceChildren(
                s.status,
                ...acknowledgement(),
                summarize(
                    source.selection,
                    T('Current specialization selection'),
                    turn,
                    true,
                ),
                ...sourceNotes(),
                actions(
                    button(turn, T('Refresh current selections'), () =>
                        load(true),
                    ),
                    button(turn, T('Specialization history'), () =>
                        history(true),
                    ),
                    ...(source.can_manage
                        ? [
                              button(turn, T('Start another selection'), () => {
                                  draft = acknowledged = null;
                                  return load();
                              }),
                          ]
                        : []),
                    button(turn, exitLabel, leave),
                ),
            );
            s.announce(T('Specialization selection recorded.'));
            s.root.querySelector('h3').focus();
        }
        function edit() {
            const turn = s.next();
            if (turn === null || !s.live() || !source) return;
            s.root.replaceChildren(
                s.status,
                heading(title),
                node(
                    'p',
                    { class: 'form-text' },
                    T(
                        'Choose from this pursuit’s retained program publication. Later catalog edits preserve these choices. Degree requirements, credits and charges remain separate.',
                    ),
                ),
                summarize(
                    source.selection,
                    T('Recorded selection'),
                    turn,
                    true,
                ),
                ...sourceNotes(),
            );
            const nav = actions(
                button(turn, T('Refresh specialization source'), () => load()),
                button(turn, T('Specialization history'), () => history(false)),
                button(turn, exitLabel, leave),
            );
            if (!source.program || !source.can_manage || !draft) {
                if (draft)
                    s.root.append(
                        node(
                            'p',
                            { role: 'status', class: 'alert alert-info' },
                            T(
                                'Your selection draft is retained. Current access or pursuit state does not permit a new review.',
                            ),
                        ),
                    );
                s.root.append(nav);
                s.announce('');
                s.root.querySelector('h3').focus();
                return;
            }
            const offered = snapshot().offered,
                selected = new Set(draft.ids);
            const search = node('input', {
                id: 'student-specialization-search',
                type: 'search',
                class: 'form-control',
                maxlength: 500,
                value: draft.search,
                'aria-describedby': 'student-specialization-error',
            });
            const count = node('p', {
                role: 'status',
                'aria-live': 'polite',
                class: 'form-text text-break',
            });
            const list = node('div'),
                paging = node('div', { class: 'd-flex flex-wrap gap-2 my-3' }),
                choices = node(
                    'fieldset',
                    {
                        class: 'my-3',
                        'aria-describedby': 'student-specialization-error',
                    },
                    node(
                        'legend',
                        { class: 'h6' },
                        T('Offered specializations'),
                    ),
                    list,
                    paging,
                );
            const reason = node('textarea', {
                id: 'student-specialization-reason',
                class: 'form-control',
                required: true,
                maxlength: 2000,
                rows: 4,
                'aria-describedby': 'student-specialization-error',
            });
            reason.value = draft.reason;
            const error = node('p', {
                id: 'student-specialization-error',
                role: 'status',
                'aria-live': 'polite',
                tabindex: '-1',
                class: 'form-text text-break',
            });
            const review = node(
                'button',
                { type: 'submit', class: 'btn btn-primary' },
                T('Review specialization selection'),
            );
            const unavailable = () =>
                draft.ids.filter(
                    (key) => !offered.some((row) => row.id === key),
                );
            const invalid = () => {
                const rules = snapshot(),
                    types = Object.entries(rules.kind_limits || {});
                return (
                    selected.size < rules.effective.minimum ||
                    selected.size > rules.effective.maximum ||
                    unavailable().length > 0 ||
                    offered.some(
                        (row) =>
                            selected.has(row.id) &&
                            row.parent_major &&
                            !selected.has(row.parent_major.id),
                    ) ||
                    window.curriculumExclusionPairs(rules, selected).length >
                        0 ||
                    types.some(([kind, rule]) => {
                        const n = offered.filter(
                            (row) => selected.has(row.id) && row.kind === kind,
                        ).length;
                        return n < rule.minimum || n > rule.maximum;
                    })
                );
            };
            function sync() {
                const rules = snapshot(),
                    types = Object.entries(rules.kind_limits || {}),
                    missing = offered.filter(
                        (row) =>
                            selected.has(row.id) &&
                            row.parent_major &&
                            !selected.has(row.parent_major.id),
                    ),
                    incompatible = window.curriculumExclusionPairs(
                        rules,
                        selected,
                    );
                count.textContent =
                    T(
                        '{count} selected. Required {minimum}; maximum {maximum}. Selections on other pages are preserved.',
                        {
                            count: selected.size,
                            minimum: rules.effective.minimum,
                            maximum: rules.effective.maximum,
                        },
                    ) +
                    types
                        .map(([kind, rule]) =>
                            T(
                                ' {kind}: {count} selected ({minimum}–{maximum} required/allowed).',
                                {
                                    kind: typeLabels[kind],
                                    count: offered.filter(
                                        (row) =>
                                            selected.has(row.id) &&
                                            row.kind === kind,
                                    ).length,
                                    minimum: rule.minimum,
                                    maximum: rule.maximum,
                                },
                            ),
                        )
                        .join('') +
                    (missing.length
                        ? T(' Select required majors for: {choices}.', {
                              choices: missing
                                  .map((row) => row.code)
                                  .join(', '),
                          })
                        : '') +
                    (incompatible.length
                        ? ' ' +
                          window.curriculumChoiceLabels.conflict +
                          ' ' +
                          incompatible.join('; ')
                        : '') +
                    (unavailable().length
                        ? T(
                              ' Some draft choices are no longer offered by this retained publication. Explicitly remove unavailable draft choices before reviewing.',
                          )
                        : '');
                review.disabled = needsRead || invalid();
            }
            const remove = button(
                turn,
                T('Remove unavailable draft choices'),
                () => {
                    draft.ids = draft.ids.filter((key) =>
                        offered.some((row) => row.id === key),
                    );
                    selected.clear();
                    draft.ids.forEach((key) => selected.add(key));
                    remove.hidden = true;
                    sync();
                },
            );
            remove.hidden = unavailable().length === 0;
            let pageSerial = 0;
            function show(focus = false) {
                if (!s.current(turn)) return;
                const serial = ++pageSerial,
                    term = draft.search.trim().toLowerCase(),
                    matches = offered.filter((row) =>
                        (row.code + ' ' + row.title)
                            .toLowerCase()
                            .includes(term),
                    );
                draft.offset = Math.min(
                    draft.offset,
                    Math.max(0, Math.floor((matches.length - 1) / 20) * 20),
                );
                const summary = node(
                    'p',
                    { role: 'status', tabindex: '-1', class: 'text-break' },
                    matches.length
                        ? T('Choices {start}–{end} of {count}', {
                              start: draft.offset + 1,
                              end: Math.min(draft.offset + 20, matches.length),
                              count: matches.length,
                          })
                        : T('No offered choices match this search.'),
                );
                list.replaceChildren(summary);
                for (const row of matches.slice(
                    draft.offset,
                    draft.offset + 20,
                )) {
                    const input = node('input', {
                        type: 'checkbox',
                        id: `student-specialization-${row.id}`,
                        class: 'form-check-input flex-shrink-0 mt-1',
                        checked: selected.has(row.id),
                        'aria-describedby': `student-component-kind-${row.id}`,
                    });
                    input.addEventListener('change', () => {
                        if (
                            !s.current(turn) ||
                            serial !== pageSerial ||
                            !input.isConnected
                        )
                            return;
                        if (input.checked) selected.add(row.id);
                        else selected.delete(row.id);
                        draft.ids = [...selected].sort();
                        choices.removeAttribute('aria-invalid');
                        error.textContent = '';
                        sync();
                    });
                    list.append(
                        node(
                            'div',
                            { class: 'border-top py-2' },
                            node(
                                'label',
                                {
                                    for: input.id,
                                    class: 'd-flex align-items-start gap-2 form-check-label text-break',
                                },
                                input,
                                node('span', {}, row.code + ' — ' + row.title),
                            ),
                            node(
                                'p',
                                {
                                    id: `student-component-kind-${row.id}`,
                                    class: 'form-text',
                                },
                                T('Curriculum type: {kind}. {major}', {
                                    kind: row.kind
                                        ? typeLabels[row.kind]
                                        : T('Not recorded'),
                                    major: majorText(row),
                                }),
                            ),
                            node(
                                'p',
                                { class: 'form-text' },
                                window.curriculumOrganizationText(row),
                            ),
                            ...(row.description
                                ? [
                                      node(
                                          'details',
                                          {},
                                          node(
                                              'summary',
                                              {},
                                              T('About {code}', {
                                                  code: row.code,
                                              }),
                                          ),
                                          node(
                                              'p',
                                              {
                                                  class: 'course-description-text text-break',
                                              },
                                              row.description,
                                          ),
                                      ),
                                  ]
                                : []),
                        ),
                    );
                }
                paging.replaceChildren();
                const pageButton = (label, offset) =>
                    button(turn, label, () => {
                        if (serial !== pageSerial) return;
                        draft.offset = offset;
                        show(true);
                    });
                if (draft.offset)
                    paging.append(
                        pageButton(T('Previous choices'), draft.offset - 20),
                    );
                if (draft.offset + 20 < matches.length)
                    paging.append(
                        pageButton(T('More choices'), draft.offset + 20),
                    );
                if (focus) summary.focus();
            }
            search.addEventListener('input', () => {
                if (!s.current(turn) || !search.isConnected) return;
                draft.search = search.value;
                draft.offset = 0;
                search.removeAttribute('aria-invalid');
                error.textContent = '';
                show();
            });
            reason.addEventListener('input', () => {
                if (s.current(turn) && reason.isConnected) {
                    draft.reason = reason.value;
                    reason.removeAttribute('aria-invalid');
                    error.textContent = '';
                }
            });
            const form = node(
                'form',
                {
                    class: 'record-form border rounded p-3 my-3',
                    novalidate: true,
                },
                node(
                    'label',
                    { for: search.id, class: 'form-label' },
                    T('Find an offered specialization'),
                ),
                search,
                count,
                choices,
                remove,
                node(
                    'label',
                    { for: reason.id, class: 'form-label' },
                    T('Reason for this selection change'),
                ),
                reason,
                error,
                review,
            );
            form.addEventListener('submit', (event) => {
                event.preventDefault();
                if (!s.current(turn) || !form.isConnected || review.disabled)
                    return;
                draft.reason = reason.value;
                const invalidSearch =
                    [...draft.search].length > 200 ||
                    /[\x00-\x1f\x7f]/.test(draft.search);
                if (
                    invalid() ||
                    !trim(draft.reason) ||
                    [...draft.reason].length > 1000 ||
                    /[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/.test(draft.reason) ||
                    invalidSearch
                ) {
                    (invalid()
                        ? choices
                        : invalidSearch
                          ? search
                          : reason
                    ).setAttribute('aria-invalid', 'true');
                    error.setAttribute('role', 'alert');
                    error.textContent = invalidSearch
                        ? T(
                              'Use search text of up to 200 characters without control characters.',
                          )
                        : T(
                              'Choose offered specializations within the retained limits and enter a reason of up to 1,000 characters. Keep searches within 200 characters.',
                          );
                    error.focus();
                    return;
                }
                task(reviewSelection, review);
            });
            s.root.append(
                heading(
                    T('Program publication · {year} · revision {revision}', {
                        year: source.program.academic_year_code,
                        revision: source.program.catalog_revision,
                    }),
                ),
                node(
                    'p',
                    { class: 'form-text' },
                    snapshot().kind_limits == null
                        ? T(
                              'Curriculum types were not required by this earlier publication.',
                          )
                        : T(
                              'Type limits, required majors and incompatible choices come from this retained publication.',
                          ),
                ),
                window.curriculumExclusionSummary(node, snapshot()),
                ...(needsRead
                    ? [
                          node(
                              'p',
                              { role: 'status', class: 'alert alert-warning' },
                              T(
                                  'Refresh specialization source before another review. Your choices, search and reason are retained.',
                              ),
                          ),
                      ]
                    : []),
                form,
                nav,
            );
            show();
            sync();
            s.announce('');
            s.root.querySelector('h3').focus();
        }
        function reviewSelection() {
            if (!source || !draft || needsRead) return;
            const input = structuredClone(draft),
                context = structuredClone(source);
            let reviewed = null;
            needsRead = true;
            return s.review({
                read: async () => {
                    s.status.focus();
                    const value = await request(base + 'review/', 'POST', {
                        revision: context.revision,
                        specialization_ids: input.ids,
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
                    (value.before === null || selection(value.before)) &&
                    equal(value.before, context.selection) &&
                    selection(value.after) &&
                    value.after.program_version_id ===
                        context.scope.program_version_id &&
                    value.after.program_code ===
                        context.program.definition.code &&
                    value.after.program_title ===
                        context.program.definition.title &&
                    value.after.academic_year_code ===
                        context.program.academic_year_code &&
                    value.after.catalog_revision ===
                        context.program.catalog_revision &&
                    equal(
                        value.after.limits,
                        context.program.specializations.effective,
                    ) &&
                    equal(
                        value.after.kind_limits ?? null,
                        context.program.specializations.kind_limits ?? null,
                    ) &&
                    equal(
                        value.after.component_exclusions,
                        context.program.specializations.component_exclusions,
                    ) &&
                    value.after.specializations.length === input.ids.length &&
                    value.after.specializations.every(
                        (row) =>
                            input.ids.includes(row.id) &&
                            equal(
                                row,
                                context.program.specializations.offered.find(
                                    (choice) => choice.id === row.id,
                                ),
                            ),
                    ) &&
                    value.reason === trim(input.reason) &&
                    text(value.review_token, 100000),
                present: (value, guard) => {
                    const h = heading(T('Confirm specialization selection'));
                    requestAnimationFrame(() => {
                        if (
                            h.isConnected &&
                            guard.current() &&
                            s.root.contains(h)
                        )
                            h.focus();
                    });
                    return [
                        h,
                        node('p', { class: 'text-break' }, T('receipt_reference'), ' ',
                            node('code', { class: 'text-reset' }, value.operation_id)),
                        node('p', { class: 'form-text' }, T('receipt_keep')),
                        summarize(value.before, T('Before')),
                        summarize(value.after, T('After')),
                        node(
                            'p',
                            {
                                class: 'text-break',
                                style: 'white-space: pre-wrap',
                            },
                            input.reason,
                        ),
                        node(
                            'p',
                            { class: 'form-text' },
                            T(
                                'This records curriculum choices and retains earlier decisions. Assigned requirements, credentials, coursework and charges keep their separate decisions.',
                            ),
                        ),
                    ];
                },
                command: (value) => ({ review_token: value.review_token }),
                binding: (value) => {
                    reviewed = structuredClone(value.after);
                    return {
                        operation: value.operation_id,
                        version: value.version + 1,
                    };
                },
                submit: (command) => request(base + 'commit/', 'POST', command),
                checkLabel: T('receipt_check'),
                checkFailed: T('receipt_missing'),
                checkReceipt: async (_, proof) => {
                    const result = await request(base + 'receipt/', 'POST', { operation_id: proof.operation });
                    const saved = result?.receipt;
                    if (!saved) throw new Error(T('receipt_missing'));
                    if (saved.kind !== 'choices' || !equal(saved.selection, reviewed)) return null;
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
                label: T('Confirm specialization selection'),
                refresh: () => load(),
                returns: [
                    [T('Revise selection'), edit],
                    [T('Specialization history'), () => history(false)],
                    [exitLabel, leave],
                ],
                done: () => {
                    acknowledged = reviewed;
                    draft = null;
                    return load(true);
                },
            });
        }
        function receiptFinder(turn, saved) {
            return window.privateReceiptFinder({
                node, task, labels, body: s.root,
                read: async operation => {
                    let result;
                    try {
                        result = await request(base + 'receipt/', 'POST', { operation_id: operation });
                    } catch (error) {
                        if (s.current(turn) && [401, 403, 404].includes(error.status)) s.deny();
                        throw error;
                    }
                    const row = result?.receipt;
                    if (!row || !s.current(turn)) throw new Error(T('receipt_missing'));
                    if (!bound(row) || row.operation_id !== operation
                        || !integer(row.first_version) || row.first_version < 1
                        || row.first_version !== row.last_version || !instant(row.recorded_at)
                        || !Array.isArray(row.event_ids) || row.event_ids.length !== 1 || !id(row.event_ids[0])
                        || !(row.kind === 'choices' ? selection(row.selection)
                            : row.kind === 'requirements' && choice(row.specialization)
                                && row.specialization.id === row.specialization_id
                                && text(row.requirements_name) && integer(row.requirements_version)
                                && row.requirements_version > 0 && id(row.requirements_version_id))) {
                        s.deny();
                        throw new Error(T('receipt_missing'));
                    }
                    return row;
                },
                show: row => {
                    if (!s.current(turn)) return;
                    const next = s.next();
                    if (next === null) return;
                    const title = heading(T('receipt_heading'));
                    s.root.replaceChildren(s.status, title,
                        node('p', { class: 'text-break' }, T('receipt_reference'), ' ', node('code', {}, row.operation_id)),
                        node('p', {}, T('receipt_when', { version: row.first_version, date: row.recorded_at })),
                        row.kind === 'choices'
                            ? summarize(row.selection, T('Recorded selection'))
                            : node('p', { class: 'text-break' }, T('receipt_assignment', {
                                code: row.specialization.code, title: row.specialization.title,
                                name: row.requirements_name, version: row.requirements_version,
                            })),
                        node('p', {}, T('receipt_note')),
                        button(next, T('Specialization history'), () => history(saved)),
                        button(next, T('Refresh specialization source'), () => load(saved)),
                    );
                    title.focus();
                },
            });
        }

        async function history(saved = false) {
            const turn = s.next();
            if (turn === null || !s.live()) return;
            let after = accepted.cursor,
                throughVersion = accepted.throughVersion,
                trail = [...accepted.trail],
                next = null,
                busy = false,
                failed = null,
                hasPage = false;
            const message = node('p', {
                    role: 'status',
                    'aria-live': 'polite',
                    tabindex: '-1',
                    class: 'form-text text-break',
                }),
                content = node('div');
            const previous = button(
                    turn,
                    T('Previous specialization history page'),
                    () => read(trail.at(-1) ?? null, trail.slice(0, -1)),
                ),
                following = button(
                    turn,
                    T('Next specialization history page'),
                    () => read(next, [...trail, after]),
                ),
                refresh = button(
                    turn,
                    T('Refresh specialization history page'),
                    () => read(after, trail),
                ),
                retry = button(
                    turn,
                    T('Retry specialization history page'),
                    () => failed && read(failed.cursor, failed.trail),
                ),
                first = button(
                    turn,
                    T('First specialization history page'),
                    () => read(null, []),
                );
            retry.hidden = true;
            s.root.replaceChildren(
                s.status,
                heading(T('Specialization selection history')),
                ...(source?.can_check_receipts === true ? [receiptFinder(turn, saved)] : []),
                actions(
                    button(
                        turn,
                        saved
                            ? T('Back to accepted selection')
                            : T('Back to specializations'),
                        saved ? () => load(true) : edit,
                    ),
                ),
                node(
                    'p',
                    { class: 'form-text' },
                    T(
                        'These choices and labels are retained as recorded. Protected reasons and actors are excluded. Continuations retain their original cutoff; first-page discovery reads current history. Requirements assignments share this timeline.',
                    ),
                ),
                message,
                actions(previous, following, refresh, retry, first),
                content,
            );
            function sync() {
                previous.disabled = busy || !trail.length;
                following.disabled = busy || !next || trail.length >= 49;
                refresh.disabled = retry.disabled = busy;
                first.disabled =
                    busy || (after === null && failed?.cursor == null);
                content.inert = busy;
                content.setAttribute('aria-busy', String(busy));
            }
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
                message.setAttribute('role', 'status');
                message.textContent = T('Reading specialization history…');
                try {
                    const value = await request(
                        base + 'history/',
                        'POST',
                        candidate === null ? {} : { cursor: candidate },
                    );
                    if (!s.current(turn)) return;
                    const offset = stack.length * 10;
                    if (
                        !bound(value) ||
                        value.cursor !== candidate ||
                        !integer(value.version) ||
                        !integer(value.through_version) ||
                        value.through_version < offset ||
                        value.through_version > value.version ||
                        (candidate === null
                            ? value.through_version !== value.version
                            : value.through_version !== throughVersion) ||
                        !Array.isArray(value.items) ||
                        value.items.length !== Math.min(10, value.through_version - offset) ||
                        (value.next_cursor !== null) !== (offset + 10 < value.through_version) ||
                        !cursor(value.next_cursor) ||
                        (value.next_cursor !== null &&
                            (value.next_cursor === candidate ||
                                stack.includes(value.next_cursor))) ||
                        !value.items.every(
                            (row, i) =>
                                row &&
                                row.version === offset + i + 1 &&
                                (row.effective_at === null ||
                                    instant(row.effective_at)) &&
                                instant(row.recorded_at) &&
                                (row.kind === 'choices'
                                    ? selection(row.selection)
                                    : row.kind === 'requirements' &&
                                      choice(row.specialization) &&
                                      text(row.requirements_name) &&
                                      integer(row.requirements_version) &&
                                      row.requirements_version > 0),
                        )
                    ) {
                        s.deny();
                        return;
                    }
                    after = candidate;
                    trail = [...stack];
                    throughVersion = value.through_version;
                    accepted = { cursor: after, trail: [...trail], throughVersion };
                    next = value.next_cursor;
                    hasPage = true;
                    content.replaceChildren();
                    for (const row of value.items) {
                        content.append(
                            row.kind === 'choices'
                                ? summarize(
                                      row.selection,
                                      T('Decision {version}', {
                                          version: row.version,
                                      }),
                                  )
                                : node(
                                      'section',
                                      {
                                          class: 'border rounded p-3 my-3',
                                          'aria-label': T(
                                              'Decision {version}',
                                              { version: row.version },
                                          ),
                                      },
                                      heading(
                                          T(
                                              'Requirements assigned · {choice}',
                                              {
                                                  choice:
                                                      row.specialization.code +
                                                      ' — ' +
                                                      row.specialization.title,
                                              },
                                          ),
                                      ),
                                      node(
                                          'p',
                                          { class: 'text-break' },
                                          T('{name} · Publication {version}', {
                                              name: row.requirements_name,
                                              version: row.requirements_version,
                                          }),
                                      ),
                                  ),
                            recordSummary([
                                [
                                    T('Effective time'),
                                    row.effective_at === null
                                        ? T('Unknown')
                                        : new Date(
                                              row.effective_at,
                                          ).toLocaleString(),
                                ],
                                [
                                    T('Recorded'),
                                    new Date(row.recorded_at).toLocaleString(),
                                ],
                            ]),
                        );
                    }
                    if (!value.items.length)
                        content.append(
                            node(
                                'p',
                                {},
                                T(
                                    'No specialization decisions have been recorded.',
                                ),
                            ),
                        );
                    message.textContent =
                        T('Decisions on this page: {count}.', {
                            count: value.items.length,
                        }) +
                        (next && trail.length >= 49
                            ? T(
                                  ' This browse reached fifty pages. Start from the first page or contact the records office.',
                              )
                            : '');
                } catch (error) {
                    if (!s.current(turn)) return;
                    if ([401, 403, 404].includes(error.status)) {
                        s.deny();
                        return;
                    }
                    failed = { cursor: candidate, trail: [...stack] };
                    retry.hidden = false;
                    message.setAttribute('role', 'alert');
                    message.textContent = [400, 409, 410, 422].includes(
                        error.status,
                    )
                        ? T(
                              'This history cursor is unavailable. Retry it or start from the first page.',
                          )
                        : hasPage
                          ? T(
                                'History could not be read. The accepted page remains displayed; retry the same requested page.',
                            )
                          : T(
                                'History could not be read. Retry this page; no selection was submitted.',
                            );
                } finally {
                    if (s.current(turn)) {
                        busy = false;
                        sync();
                        message.focus();
                    }
                }
            }
            sync();
            await read();
        }
        s.begin(() => load());
    }
    return { open };
};
