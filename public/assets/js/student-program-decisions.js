/* Pursuit status and primary selection share recovery, while retaining distinct authoritative decisions. */
window.createStudentProgramDecisions = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, recordSummary, table } = ui;
    const labels = JSON.parse(
        document.getElementById('student-program-decision-labels').textContent,
    );
    const T = (message, values = {}) =>
        (labels[message] || message).replace(/\{([a-z_]+)\}/g, (_, key) =>
            String(values[key] ?? ''),
        );
    const id = (value) =>
        typeof value === 'string' &&
        /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = (value) =>
        typeof value === 'string' && value.length > 0 && value.length <= 2000;
    const revision = (value) =>
        typeof value === 'string' && /^[a-f0-9]{64}$/.test(value);
    const integer = (value) => Number.isSafeInteger(value) && value >= 0;
    const date = (value) =>
        typeof value === 'string' &&
        /^\d{4}-\d{2}-\d{2}$/.test(value) &&
        Number.isFinite(Date.parse(value)) &&
        new Date(value).toISOString().slice(0, 10) === value;
    const instant = (value) =>
        typeof value === 'string' &&
        value.length <= 64 &&
        date(value.slice(0, 10)) &&
        /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/.test(
            value,
        ) &&
        Number.isFinite(Date.parse(value));
    const cursor = (value) =>
        value === null ||
        (typeof value === 'string' &&
            value.length > 0 &&
            value.length <= 10000 &&
            !/[\x00-\x1f\x7f]/.test(value));
    const state = (value) =>
        value === 'active'
            ? T('Active')
            : value === 'closed'
              ? T('Closed')
              : T('Unknown');
    const selection = (value) =>
        value &&
        ['assignment_id', 'program_id', 'entry_term_id'].every((key) =>
            id(value[key]),
        ) &&
        ['program_code', 'program_title', 'entry_term_code'].every((key) =>
            text(value[key]),
        );
    const same = (a, b) =>
        ['assignment_id', 'program_id', 'entry_term_id'].every(
            (key) => a[key] === b[key],
        );
    const describe = (value) =>
        `${value.program_code} · ${value.program_title} · ${value.entry_term_code}`;
    const actions = (...controls) =>
        node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    const heading = (value) =>
        node('h3', { class: 'h5 text-break', tabindex: '-1' }, value);
    const kinds = {
        initial: T('Initial primary program'),
        observation: T('Observed existing state'),
        selection: T('Primary-program selection'),
        assignment: T('Program assignment'),
        program_change: T('Program replacement'),
        decision: T('Program status decision'),
        cohort: T('Catalog cohort decision'),
    };
    let session = null;
    function open(record, item, back, primary = false, historyOnly = false) {
        if (
            !id(record?.id) ||
            !id(record.person_id) ||
            (!primary && !id(item?.id)) ||
            (!historyOnly && !id(item?.id)) ||
            (session && !session.beforeLeave())
        )
            return;
        session?.dispose();
        const student = record.id,
            person = record.person_id,
            assignment = item?.id;
        const desired = primary
            ? null
            : item.status === 'active'
              ? 'closed'
              : 'active';
        const title = primary
            ? T('Primary-program selection')
            : T('Program status decision');
        const historyTitle = primary
            ? T('Primary-program history')
            : T('Program status history');
        const targetBase = `/sis/students/${student}/programs/${assignment}/status/`;
        const base = primary
            ? `/sis/students/${student}/primary-program/`
            : targetBase;
        let source = null,
            reason = '',
            acknowledged = null,
            needsRead = true,
            accepted = { cursor: null, trail: [] };
        session = window.createRegistrationChangeSession(
            {
                node,
                request,
                task: (run) => task(run),
                open: () =>
                    openDrawer(
                        historyOnly ? historyTitle : title,
                        T('REGISTRAR DECISION'),
                        { record: null, studentId: student },
                    ),
                clear: () => {
                    source = acknowledged = accepted = null;
                    reason = '';
                },
                onDenied: () => {
                    ui.invalidate?.(s.root);
                    document.getElementById('drawer-title').textContent = title;
                    const root = s.root;
                    const exit = node(
                        'button',
                        { type: 'button', class: 'btn btn-outline-primary' },
                        T('Back to student'),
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
            value && value.student_id === student && value.person_id === person;
        const target = (value) =>
            selection(value) &&
            value.assignment_id === assignment &&
            (!item.program_id || value.program_id === item.program_id) &&
            (!item.entry_term_id ||
                value.entry_term_id === item.entry_term_id) &&
            ['active', 'closed'].includes(value.status) &&
            revision(value.revision) &&
            typeof value.is_primary === 'boolean';
        const cohort = (value) =>
            value &&
            id(value.catalog_id) &&
            id(value.year_id) &&
            text(value.year_code) &&
            integer(value.revision) &&
            value.revision > 0;
        const catalog = (value) =>
            cohort(value) &&
            id(value.program_id) &&
            text(value.program_code) &&
            text(value.program_title);
        const assignmentSource = (value) =>
            value &&
            ['program_code', 'program_title', 'entry_term_code'].every((key) =>
                text(value[key]),
            ) &&
            (value.cohort === null || cohort(value.cohort));
        function validHistory(
            value,
            isPrimary = primary,
            after = null,
            trail = [],
        ) {
            return (
                bound(value) &&
                date(value.today) &&
                integer(value.version) &&
                typeof value.history_recorded === 'boolean' &&
                value.history_recorded === value.version > 0 &&
                typeof value.earlier_history_unknown === 'boolean' &&
                (isPrimary
                    ? selection(value.current_selection) &&
                      revision(value.record_revision)
                    : value.assignment_id === assignment &&
                      target(value.current_assignment) &&
                      value.status === value.current_assignment.status &&
                      (value.assignment_source === null ||
                          assignmentSource(value.assignment_source))) &&
                Array.isArray(value.items) &&
                value.items.length <= 10 &&
                value.items.length <= value.version &&
                cursor(value.next_cursor) &&
                (value.next_cursor === null ||
                    (value.next_cursor !== after &&
                        !trail.includes(value.next_cursor))) &&
                value.items.every(
                    (row) =>
                        row &&
                        instant(row.recorded_at) &&
                        (row.effective_at === null ||
                            instant(row.effective_at)) &&
                        (isPrimary
                            ? ['initial', 'observation', 'selection'].includes(
                                  row.kind,
                              ) && selection(row.selection)
                            : row.kind === 'cohort'
                              ? row.status === null &&
                                catalog(row.catalog) &&
                                (row.previous_catalog === null ||
                                    catalog(row.previous_catalog)) &&
                                typeof row.earlier_history_unknown === 'boolean'
                              : [
                                    'assignment',
                                    'observation',
                                    'program_change',
                                    'decision',
                                ].includes(row.kind) &&
                                ['active', 'closed'].includes(row.status) &&
                                (row.replacement_assignment_id === null ||
                                    id(row.replacement_assignment_id))),
                )
            );
        }
        async function receipt(operation, current) {
            try {
                const response = await request(base + 'receipt/', 'POST', { operation_id: operation });
                if (!current()) return;
                const saved = response?.receipt;
                if (saved === null) throw new Error(labels.receipt_missing);
                if (!bound(saved) || saved.operation_id !== operation || !instant(saved.effective_at)
                    || !integer(saved.version) || saved.version < 2
                    || (primary ? !selection(saved.selection)
                        : saved.assignment_id !== assignment || !['active', 'closed'].includes(saved.status))) {
                    s.deny();
                    return;
                }
                if (primary && assignment && saved.selection.assignment_id !== assignment) throw new Error(labels.receipt_missing);
                return saved;
            } catch (error) {
                if (current() && [401, 403, 404].includes(error.status)) s.deny();
                throw error;
            }
        }
        function finder(turn) {
            return window.privateReceiptFinder({
                node, task, body: s.root, labels,
                read: operation => receipt(operation, () => s.current(turn)),
                show: saved => {
                    if (!s.current(turn)) return;
                    acknowledged = saved;
                    needsRead = true;
                    if (!historyOnly) return load(true);
                    const view = s.next();
                    if (view === null) return;
                    const comparison = node('div');
                    const compare = button(view, T('Compare current program decision'), async () => {
                        compare.disabled = true;
                        comparison.replaceChildren();
                        s.announce(T('Reading current program decisions…'));
                        try {
                            const current = await request(base + 'history/', 'POST', {});
                            if (!s.current(view)) return;
                            if (!validHistory(current) || current.version < saved.version) { s.deny(); return; }
                            const title = heading(primary ? T('Current primary program') : T('Current pursuit status'));
                            comparison.append(title, recordSummary(primary
                                ? [[T('Selected pursuit'), describe(current.current_selection)]]
                                : [[T('Selected pursuit'), describe(current.current_assignment)],
                                    [T('Current pursuit status'), state(current.current_assignment.status)]]));
                            s.announce(''); title.focus();
                        } catch (error) {
                            if (!s.current(view)) return;
                            if ([401, 403, 404].includes(error.status)) s.deny();
                            else s.announce(T('The current program decision could not be read. Try the same comparison again.'), true);
                        } finally { if (s.current(view)) compare.disabled = false; }
                    });
                    s.root.replaceChildren(s.status, ...acknowledgement(), actions(compare, button(view, historyTitle, () => history())), comparison);
                    s.announce('');
                    s.root.querySelector('h3').focus();
                },
            });
        }
        const acknowledgement = () =>
            acknowledged
                ? [
                      node(
                          'section',
                          {
                              'aria-label': T('Accepted program decision'),
                              class: 'border rounded bg-white p-3 my-3',
                          },
                          heading(T('Program decision recorded.')),
                          node('p', { class: 'text-break' }, labels.receipt_reference + ' · ' + acknowledged.operation_id),
                          recordSummary(
                              primary
                                  ? [
                                        [
                                            T('Accepted primary program'),
                                            describe(acknowledged.selection),
                                        ],
                                        [
                                            T('Effective time'),
                                            new Date(
                                                acknowledged.effective_at,
                                            ).toLocaleString(),
                                        ],
                                    ]
                                  : [
                                        [
                                            T('Accepted status'),
                                            state(acknowledged.status),
                                        ],
                                        [
                                            T('Effective time'),
                                            new Date(
                                                acknowledged.effective_at,
                                            ).toLocaleString(),
                                        ],
                                    ],
                          ),
                          node(
                              'p',
                              { class: 'form-text' },
                              T(
                                  'This is the original accepted result. Current pursuit status and primary selection are read separately; later decisions may differ.',
                              ),
                          ),
                      ),
                  ]
                : [];
        async function load(saved = false) {
            const turn = s.next();
            if (turn === null || !s.live()) return;
            needsRead = true;
            const retry = button(turn, T('Retry program source'), () =>
                load(saved),
            );
            retry.disabled = true;
            s.root.replaceChildren(
                s.status,
                ...acknowledgement(),
                actions(
                    retry,
                    ...(source && !saved
                        ? [button(turn, T('Resume program draft'), edit)]
                        : []),
                    button(turn, T('Back to student'), leave),
                ),
            );
            s.announce(T('Reading current program decisions…'));
            s.status.focus();
            try {
                const statusPage = await request(
                    targetBase + 'history/',
                    'POST',
                    {},
                );
                if (!s.current(turn)) return;
                if (!validHistory(statusPage, false)) {
                    s.deny();
                    return;
                }
                let primaryPage = null;
                if (primary) {
                    primaryPage = await request(base + 'history/', 'POST', {});
                    if (!s.current(turn)) return;
                    if (!validHistory(primaryPage, true)) {
                        s.deny();
                        return;
                    }
                    if (
                        statusPage.today !== primaryPage.today ||
                        statusPage.current_assignment.is_primary !==
                            (primaryPage.current_selection.assignment_id ===
                                assignment)
                    ) {
                        s.announce(
                            T(
                                'Program decisions changed during this read. Retry the source; your reason is retained.',
                            ),
                            true,
                        );
                        return;
                    }
                }
                source = {
                    target: statusPage.current_assignment,
                    statusVersion: statusPage.version,
                    primary: primaryPage?.current_selection,
                    version: primary ? primaryPage.version : statusPage.version,
                    revision: primary
                        ? primaryPage.record_revision
                        : statusPage.current_assignment.revision,
                    today: statusPage.today,
                    unknown: primary
                        ? primaryPage.earlier_history_unknown
                        : statusPage.earlier_history_unknown,
                };
                needsRead = false;
                if (saved && source.version < acknowledged.version) {
                    s.deny();
                    return;
                }
                if (saved) savedView();
                else edit();
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else
                    s.announce(
                        T(
                            'Program source could not be read. Retry this read; your reason and any accepted result are retained.',
                        ),
                        true,
                    );
            } finally {
                if (s.current(turn)) retry.disabled = false;
            }
        }
        const currentSummary = () =>
            recordSummary([
                [T('Selected pursuit'), describe(source.target)],
                [T('Current pursuit status'), state(source.target.status)],
                [
                    T('Current primary program'),
                    primary
                        ? describe(source.primary)
                        : source.target.is_primary
                          ? T('This pursuit is primary')
                          : T('This pursuit is not primary'),
                ],
                [T('As of'), source.today],
            ]);
        function savedView() {
            const turn = s.next();
            if (turn === null || !s.live()) return;
            s.root.replaceChildren(
                s.status,
                ...acknowledgement(),
                node(
                    'section',
                    {
                        'aria-label': T('Current program decisions'),
                        class: 'border rounded p-3 my-3',
                    },
                    heading(T('Current program decisions')),
                    currentSummary(),
                ),
                actions(
                    button(turn, T('Refresh current program decisions'), () =>
                        load(true),
                    ),
                    ...(reason ? [button(turn, T('Resume program draft'), () => {
                        acknowledged = null;
                        edit();
                    })] : []),
                    button(turn, historyTitle, () => history(true)),
                    button(turn, T('Back to student'), leave),
                ),
            );
            s.announce(
                T(
                    'The accepted decision and current program decisions are shown separately.',
                ),
            );
            s.root.querySelector('h3').focus();
        }
        function edit() {
            const turn = s.next();
            if (turn === null || !s.live() || !source) return;
            const blocked = primary
                ? source.target.status !== 'active' || source.target.is_primary
                : source.target.status === desired ||
                  (desired === 'closed' && source.target.is_primary);
            const input = node('textarea', {
                id: 'student-program-reason',
                class: 'form-control',
                rows: 4,
                maxlength: 20000,
                required: true,
                'aria-describedby': 'student-program-error',
            });
            input.value = reason;
            const error = node('p', {
                id: 'student-program-error',
                role: 'status',
                'aria-live': 'polite',
                tabindex: '-1',
                class: 'form-text text-break',
            });
            const submit = node(
                'button',
                { type: 'submit', class: 'btn btn-primary' },
                primary
                    ? T('Review primary selection')
                    : T('Review program status'),
            );
            submit.disabled = needsRead || blocked;
            const form = node(
                'form',
                { class: 'record-form', novalidate: true },
                node(
                    'label',
                    { for: input.id, class: 'form-label' },
                    T('Reason for this program decision'),
                ),
                input,
                error,
                submit,
            );
            form.addEventListener('input', () => {
                if (s.current(turn) && form.isConnected) {
                    reason = input.value;
                    input.removeAttribute('aria-invalid');
                    error.textContent = '';
                }
            });
            form.addEventListener('submit', (event) => {
                event.preventDefault();
                if (!s.current(turn) || !form.isConnected || submit.disabled)
                    return;
                reason = input.value;
                if (
                    !reason.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, '') ||
                    [...reason].length > 10000 ||
                    /[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/.test(reason)
                ) {
                    input.setAttribute('aria-invalid', 'true');
                    error.setAttribute('role', 'alert');
                    error.textContent = T(
                        'Enter a reason of up to 10,000 characters.',
                    );
                    error.focus();
                    return;
                }
                task(review, submit);
            });
            s.root.replaceChildren(
                s.status,
                heading(title),
                currentSummary(),
                node(
                    'p',
                    { class: 'alert alert-info' },
                    primary
                        ? T(
                              'Requested decision: make this active pursuit primary.',
                          )
                        : desired === 'closed'
                          ? T('Requested decision: close this pursuit.')
                          : T('Requested decision: reopen this pursuit.'),
                ),
                node(
                    'p',
                    { class: 'form-text' },
                    T(
                        'This decision preserves the person, original institutional entry term, other pursuits, coursework, degree requirements and charges. Closing a pursuit does not record graduation or withdraw courses.',
                    ),
                ),
                ...(needsRead
                    ? [
                          node(
                              'p',
                              { role: 'status', class: 'alert alert-warning' },
                              T(
                                  'Refresh the program source before another review. Your selected pursuit, intended action and reason are retained.',
                              ),
                          ),
                      ]
                    : []),
                ...(blocked
                    ? [
                          node(
                              'p',
                              { role: 'status', class: 'alert alert-warning' },
                              T(
                                  'The requested action is unavailable in the current state. A primary pursuit must remain active. Review current decisions or return to the student.',
                              ),
                          ),
                      ]
                    : []),
                form,
                finder(turn),
                actions(
                    button(turn, T('Refresh program source'), () => load()),
                    button(turn, historyTitle, () => history(false)),
                    button(turn, T('Back to student'), leave),
                ),
            );
            s.announce('');
            s.root.querySelector('h3').focus();
        }
        function review() {
            if (!source || needsRead) return;
            const context = structuredClone(source),
                input = reason;
            needsRead = true;
            return s.review({
                read: async () => {
                    s.status.focus();
                    const value = await request(
                        base + 'review/',
                        'POST',
                        primary
                            ? {
                                  assignment_id: assignment,
                                  reason: input,
                                  revision: context.revision,
                              }
                            : {
                                  reason: input,
                                  active: desired === 'active',
                                  revision: context.revision,
                              },
                    );
                    if (
                        bound(value) &&
                        value.assignment_id === assignment &&
                        (value.version !== context.version ||
                            value.effective_on !== context.today ||
                            (primary &&
                                value.target_version !== context.statusVersion))
                    )
                        throw Object.assign(new Error(), { status: 409 });
                    return value;
                },
                valid: (value) =>
                    bound(value) &&
                    value.assignment_id === assignment &&
                    id(value.operation_id) &&
                    integer(value.version) &&
                    value.version === context.version &&
                    typeof value.review_token === 'string' &&
                    value.review_token.length > 0 &&
                    value.review_token.length <= 100000 &&
                    value.effective_on === context.today &&
                    (primary
                        ? selection(value.before) &&
                          same(value.before, context.primary) &&
                          selection(value.after) &&
                          same(value.after, context.target) &&
                          integer(value.target_version) &&
                          value.target_version === context.statusVersion
                        : value.before === context.target.status &&
                          value.after === desired &&
                          value.program?.id === context.target.program_id &&
                          text(value.program.code) &&
                          text(value.program.title) &&
                          value.entry_term?.id ===
                              context.target.entry_term_id &&
                          text(value.entry_term.code)),
                present: (value, guard) => {
                    const h = heading(
                        primary
                            ? T('Review primary selection')
                            : T('Review program status'),
                    );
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
                        node('p', { class: 'text-break' }, labels.receipt_reference + ' · ',
                            node('code', { class: 'text-body' }, value.operation_id)),
                        node('p', { class: 'form-text' }, labels.receipt_help),
                        recordSummary(
                            primary
                                ? [
                                      [T('Before'), describe(value.before)],
                                      [T('After'), describe(value.after)],
                                      [T('Effective date'), value.effective_on],
                                  ]
                                : [
                                      [
                                          T('Selected pursuit'),
                                          describe(context.target),
                                      ],
                                      [T('Before'), state(value.before)],
                                      [T('After'), state(value.after)],
                                      [T('Effective date'), value.effective_on],
                                  ],
                        ),
                        node(
                            'p',
                            {
                                class: 'text-break',
                                style: 'white-space: pre-wrap',
                            },
                            input,
                        ),
                        node(
                            'p',
                            { class: 'form-text' },
                            context.unknown
                                ? T(
                                      'Earlier history before tracking began is unknown. This decision retains its recording time and protected reason.',
                                  )
                                : T(
                                      'The existing recorded history is retained with this decision.',
                                  ),
                        ),
                    ];
                },
                command: (value) =>
                    primary
                        ? {
                              assignment_id: assignment,
                              review_token: value.review_token,
                          }
                        : { review_token: value.review_token },
                binding: (value) => ({
                    operation: value.operation_id,
                    version: value.version === 0 ? 2 : value.version + 1,
                    selection: primary ? value.after : null,
                }),
                submit: (command) => request(base + 'commit/', 'POST', command),
                checkReceipt: (command, binding) => receipt(binding.operation, s.live),
                checkLabel: labels.receipt_check,
                checkingLabel: labels.receipt_reading,
                checkFailed: labels.receipt_missing,
                validReceipt: (value, command, binding) =>
                    bound(value) &&
                    value.operation_id === binding.operation &&
                    value.version === binding.version &&
                    instant(value.effective_at) &&
                    value.effective_at.slice(0, 10) === context.today &&
                    (primary
                        ? selection(value.selection) &&
                          same(value.selection, binding.selection) &&
                          [
                              'program_code',
                              'program_title',
                              'entry_term_code',
                          ].every(
                              (key) =>
                                  value.selection[key] ===
                                  binding.selection[key],
                          )
                        : value.assignment_id === assignment &&
                          value.status === desired),
                label: primary
                    ? T('Confirm primary selection')
                    : T('Confirm program status'),
                refresh: () => load(),
                returns: [
                    [T('Revise decision'), edit],
                    [historyTitle, () => history(false)],
                    [T('Back to student'), leave],
                ],
                done: (value) => {
                    acknowledged = structuredClone(value);
                    reason = '';
                    return load(true);
                },
            });
        }
        async function history(fromSaved = false) {
            const turn = s.next();
            if (turn === null || !s.live()) return;
            let serial = 0,
                busy = false,
                failed = null,
                next = null,
                hasPage = false,
                after = accepted.cursor,
                trail = [...accepted.trail];
            const message = node('p', {
                    role: 'status',
                    'aria-live': 'polite',
                    tabindex: '-1',
                    class: 'form-text text-break',
                }),
                metadata = node('div'),
                content = node('div');
            const previous = button(
                    turn,
                    T('Previous program history page'),
                    () => read(trail.at(-1) ?? null, trail.slice(0, -1)),
                ),
                following = button(turn, T('Next program history page'), () =>
                    read(next, [...trail, after]),
                ),
                refresh = button(turn, T('Refresh program history page'), () =>
                    read(after, trail),
                ),
                retry = button(
                    turn,
                    T('Retry program history page'),
                    () => failed && read(failed.cursor, failed.trail),
                ),
                first = button(turn, T('First program history page'), () =>
                    read(null, []),
                );
            retry.hidden = true;
            s.root.replaceChildren(
                s.status,
                actions(
                    button(
                        turn,
                        historyOnly
                            ? T('Back to student')
                            : fromSaved
                              ? T('Back to accepted program decision')
                              : T('Back to program draft'),
                        historyOnly
                            ? leave
                            : fromSaved
                              ? () => load(true)
                              : edit,
                    ),
                ),
                finder(turn),
                metadata,
                node(
                    'p',
                    { class: 'form-text' },
                    T(
                        'Current decisions are read now. Continuation pages retain their original history cutoff. First program history page starts current discovery. Protected reasons are not included.',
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
            async function read(candidate = null, stack = []) {
                if (!s.current(turn) || busy) return;
                if (!cursor(candidate) || stack.length > 49) {
                    s.deny();
                    return;
                }
                const token = ++serial;
                busy = true;
                failed = null;
                retry.hidden = true;
                sync();
                message.setAttribute('role', 'status');
                message.textContent = T('Reading program history…');
                try {
                    const result = await request(
                        base + 'history/',
                        'POST',
                        candidate === null ? {} : { cursor: candidate },
                    );
                    if (!s.current(turn) || token !== serial) return;
                    if (!validHistory(result, primary, candidate, stack)) {
                        s.deny();
                        return;
                    }
                    after = candidate;
                    trail = [...stack];
                    accepted = { cursor: after, trail: [...trail] };
                    next = result.next_cursor;
                    hasPage = true;
                    metadata.replaceChildren(
                        heading(historyTitle),
                        recordSummary(
                            primary
                                ? [
                                      [
                                          T('Current primary program'),
                                          describe(result.current_selection),
                                      ],
                                  ]
                                : [
                                      [
                                          T('Selected pursuit'),
                                          describe(result.current_assignment),
                                      ],
                                      [
                                          T('Current pursuit status'),
                                          state(result.status),
                                      ],
                                  ],
                        ),
                        node(
                            'p',
                            { class: 'form-text' },
                            result.earlier_history_unknown
                                ? T(
                                      'Earlier history is unknown; the observation records the state seen when tracking began.',
                                  )
                                : T(
                                      'This timeline includes the recorded initial decision.',
                                  ),
                        ),
                        ...(!primary && result.assignment_source
                            ? [
                                  node(
                                      'p',
                                      { class: 'form-text' },
                                      T(
                                          'Retained assignment: {program} · {term}',
                                          {
                                              program:
                                                  result.assignment_source
                                                      .program_code +
                                                  ' · ' +
                                                  result.assignment_source
                                                      .program_title,
                                              term: result.assignment_source
                                                  .entry_term_code,
                                          },
                                      ),
                                  ),
                              ]
                            : []),
                    );
                    if (!primary && result.assignment_source?.cohort)
                        metadata.append(
                            node(
                                'p',
                                { class: 'form-text' },
                                T(
                                    'Retained cohort: {year}, revision {revision}.',
                                    {
                                        year: result.assignment_source.cohort
                                            .year_code,
                                        revision:
                                            result.assignment_source.cohort
                                                .revision,
                                    },
                                ),
                            ),
                        );
                    content.replaceChildren(
                        result.items.length
                            ? node(
                                  'div',
                                  {
                                      class: 'table-responsive',
                                      tabindex: '0',
                                      role: 'region',
                                      'aria-label': historyTitle,
                                  },
                                  table(
                                      [
                                          T('Source'),
                                          primary
                                              ? T('Program')
                                              : T('Status or catalog'),
                                          T('Effective time'),
                                          T('Recorded'),
                                      ],
                                      result.items.map((row) => [
                                          kinds[row.kind],
                                          primary
                                              ? describe(row.selection)
                                              : row.kind === 'cohort'
                                                ? T(
                                                      'Catalog {year}, revision {revision} · {program}',
                                                      {
                                                          year: row.catalog
                                                              .year_code,
                                                          revision:
                                                              row.catalog
                                                                  .revision,
                                                          program:
                                                              row.catalog
                                                                  .program_code +
                                                              ' · ' +
                                                              row.catalog
                                                                  .program_title,
                                                      },
                                                  )
                                                : state(row.status),
                                          row.effective_at === null
                                              ? T('Unknown')
                                              : new Date(
                                                    row.effective_at,
                                                ).toLocaleString(),
                                          new Date(
                                              row.recorded_at,
                                          ).toLocaleString(),
                                      ]),
                                      historyTitle,
                                  ),
                              )
                            : node(
                                  'p',
                                  {},
                                  T(
                                      'No program decisions have been recorded yet.',
                                  ),
                              ),
                    );
                    message.textContent =
                        T('Decisions on this page: {count}.', {
                            count: result.items.length,
                        }) +
                        (next && trail.length >= 49
                            ? T(
                                  ' This browse reached fifty pages. Start from the first page or contact the records office.',
                              )
                            : '');
                } catch (error) {
                    if (!s.current(turn) || token !== serial) return;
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
                              'This history cursor is unavailable. Retry it or start from the first page for current discovery.',
                          )
                        : hasPage
                          ? T(
                                'Program history could not be read. The accepted page remains displayed; retry the same requested page.',
                            )
                          : T(
                                'Program history could not be read. Retry the same page; no decision was submitted.',
                            );
                } finally {
                    if (s.current(turn) && token === serial) {
                        busy = false;
                        sync();
                        message.focus();
                    }
                }
            }
            sync();
            await read(after, trail);
        }
        s.begin(() => (historyOnly ? history() : load()));
    }
    return {
        status: (record, item, back) => open(record, item, back),
        statusHistory: (record, item, back) =>
            open(record, item, back, false, true),
        primary: (record, item, back) => open(record, item, back, true),
        primaryHistory: (record, back) => open(record, null, back, true, true),
    };
};
