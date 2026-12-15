/* Protected activity decisions retain their original proof; curated history never exposes reasons. */
window.createStudentActivity = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, recordSummary, table } = ui;
    const labels = JSON.parse(
        document.getElementById('student-activity-labels').textContent,
    );
    const T = (message, values = {}) =>
        (labels[message] || message).replace(/\{([a-z_]+)\}/g, (_, key) =>
            String(values[key] ?? ''),
        );
    const id = (value) =>
        typeof value === 'string' &&
        /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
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
    const integer = (value) => Number.isSafeInteger(value) && value >= 0;
    const cursor = (value) =>
        value === null ||
        (typeof value === 'string' &&
            value.length > 0 &&
            value.length <= 10000 &&
            !/[\x00-\x1f\x7f]/.test(value));
    const status = (value) =>
        value === null ? T('Unknown') : value ? T('Active') : T('Inactive');
    const actions = (...controls) =>
        node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    const heading = (text) =>
        node('h3', { class: 'h5 text-break', tabindex: '-1' }, text);
    const stateSources = {
        matriculation: T('Initial activation at matriculation'),
        observed_existing: T('Observed current status'),
        registrar: T('Registrar decision'),
        hiatus: T('Hiatus'),
        hiatus_return: T('Return from hiatus'),
    };
    let session = null;
    function open(record, back, historyOnly = false) {
        if (
            !id(record?.id) ||
            !id(record.person_id) ||
            (session && !session.beforeLeave())
        )
            return;
        session?.dispose();
        const student = record.id,
            person = record.person_id,
            base = `/sis/students/${student}/activity/`;
        let source = null,
            draft = null,
            acknowledged = null,
            needsRead = false,
            accepted = { cursor: null, trail: [] };
        const title = historyOnly
            ? T('Activity history')
            : T('Review student activity');
        session = window.createRegistrationChangeSession(
            {
                node,
                request,
                task: (run) => task(run),
                open: () =>
                    openDrawer(title, T('REGISTRAR DECISION'), {
                        record: null,
                        studentId: student,
                    }),
                clear: () => {
                    source = draft = acknowledged = accepted = null;
                },
                onDenied: () => {
                    ui.invalidate?.(session.root);
                    document.getElementById('drawer-title').textContent = title;
                    const root = session.root;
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
        const s = session,
            button = (turn, label, run, primary = false) =>
                s.button(
                    label,
                    () => {
                        if (s.current(turn)) return run();
                    },
                    primary,
                ),
            leave = () => {
                if (s.beforeLeave()) {
                    s.dispose();
                    return back();
                }
            };
        const bound = (value) =>
            value && value.student_id === student && value.person_id === person;
        function validHistory(value, after = null, trail = []) {
            return (
                bound(value) &&
                typeof value.active === 'boolean' &&
                date(value.today) &&
                typeof value.history_recorded === 'boolean' &&
                typeof value.earlier_history_unknown === 'boolean' &&
                integer(value.version) &&
                value.history_recorded === value.version > 0 &&
                Array.isArray(value.items) &&
                value.items.length <= 10 &&
                cursor(value.next_cursor) &&
                (value.next_cursor === null ||
                    (value.next_cursor !== after &&
                        !trail.includes(value.next_cursor))) &&
                value.items.every(
                    (row) =>
                        row &&
                        ['initial', 'observation', 'decision'].includes(
                            row.kind,
                        ) &&
                        typeof row.active === 'boolean' &&
                        date(row.effective_on) &&
                        row.effective_on <= value.today &&
                        instant(row.recorded_at) &&
                        (row.kind === 'initial'
                            ? row.source === 'matriculation' && row.active
                            : row.kind === 'observation'
                              ? row.source === 'observed_existing'
                              : [
                                    'registrar',
                                    'hiatus',
                                    'hiatus_return',
                                ].includes(row.source)),
                )
            );
        }
        function validRecord(value) {
            return (
                value &&
                value.id === student &&
                value.person_id === person &&
                typeof value.active === 'boolean' &&
                typeof value.revision === 'string' &&
                /^[a-f0-9]{64}$/.test(value.revision)
            );
        }
        async function receipt(operation, current) {
            try {
                const response = await request(base + 'receipt/', 'POST', { operation_id: operation });
                if (!current()) return;
                const saved = response?.receipt;
                if (saved === null) throw new Error(labels.receipt_missing);
                if (!bound(saved) || saved.operation_id !== operation || !date(saved.effective_on)
                    || typeof saved.requested_active !== 'boolean' || typeof saved.resulting_active !== 'boolean'
                    || !integer(saved.version) || saved.version < 2) {
                    s.deny();
                    return;
                }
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
                    return load(true);
                },
            });
        }
        const acknowledgement = () =>
            acknowledged
                ? [
                      node(
                          'section',
                          {
                              'aria-label': T('Accepted activity decision'),
                              class: 'border rounded bg-white p-3 my-3',
                          },
                          heading(T('Activity decision recorded.')),
                          node('p', { class: 'text-break' }, labels.receipt_reference + ' · ' + acknowledged.operation_id),
                          recordSummary([
                              [
                                  T('Accepted status'),
                                  status(acknowledged.requested_active),
                              ],
                              [T('Effective date'), acknowledged.effective_on],
                              [
                                  T('Current status at acceptance'),
                                  status(acknowledged.resulting_active),
                              ],
                          ]),
                          node(
                              'p',
                              { class: 'form-text' },
                              T(
                                  'This is the original accepted result. Current student activity is read separately; a later decision may control today.',
                              ),
                          ),
                      ),
                  ]
                : [];
        async function load(saved = false) {
            const turn = s.next();
            if (turn === null || !s.live()) return;
            const retry = button(turn, T('Retry activity source'), () =>
                load(saved),
            );
            retry.disabled = true;
            s.root.replaceChildren(
                s.status,
                ...acknowledgement(),
                actions(
                    retry,
                    ...(draft
                        ? [button(turn, T('Resume activity draft'), edit)]
                        : []),
                    button(turn, T('Back to student'), leave),
                ),
            );
            s.announce(T('Reading current student activity…'));
            s.status.focus();
            try {
                const current = await request(
                    `/sis/students/${student}/record/`,
                );
                if (!s.current(turn)) return;
                if (!validRecord(current)) {
                    s.deny();
                    return;
                }
                const history = await request(base + 'history/', 'POST', {});
                if (!s.current(turn)) return;
                if (!validHistory(history) || (saved && history.version < acknowledged.version)) {
                    s.deny();
                    return;
                }
                if (current.active !== history.active) {
                    needsRead = true;
                    s.announce(
                        T(
                            'Student activity changed during this read. Retry the source; your draft is retained.',
                        ),
                        true,
                    );
                    return;
                }
                source = {
                    record: current,
                    today: history.today,
                    version: history.version,
                    earlier_history_unknown: history.earlier_history_unknown,
                };
                needsRead = false;
                if (saved) {
                    savedView();
                    return;
                }
                draft ??= {
                    active: current.active,
                    effective_on: history.today,
                    reason: '',
                };
                edit();
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else
                    s.announce(
                        T(
                            'Activity source could not be read. Retry this read; your draft and any accepted result are retained.',
                        ),
                        true,
                    );
            } finally {
                if (s.current(turn)) retry.disabled = false;
            }
        }
        function savedView() {
            const turn = s.next();
            if (turn === null || !s.live()) return;
            s.root.replaceChildren(
                s.status,
                ...acknowledgement(),
                node(
                    'section',
                    {
                        'aria-label': T('Current student activity'),
                        class: 'border rounded p-3 my-3',
                    },
                    heading(T('Current student activity')),
                    recordSummary([
                        [T('Current status'), status(source.record.active)],
                        [T('As of'), source.today],
                    ]),
                ),
                actions(
                    button(turn, T('Refresh current activity'), () =>
                        load(true),
                    ),
                    ...(draft ? [button(turn, T('Resume activity draft'), () => {
                        acknowledged = null;
                        edit();
                    })] : []),
                    button(turn, T('Record another activity decision'), () => {
                        draft = acknowledged = null;
                        return load();
                    }),
                    button(turn, T('Activity history'), () => history(true)),
                    button(turn, T('Back to student'), leave),
                ),
            );
            s.announce(
                T(
                    'The accepted decision and current status are shown separately.',
                ),
            );
            s.root.querySelector('h3').focus();
        }
        function edit() {
            const turn = s.next();
            if (turn === null || !s.live() || !draft || !source) return;
            const active = node('input', {
                type: 'checkbox',
                id: 'student-activity-active',
                class: 'form-check-input',
                checked: draft.active,
            });
            const on = node('input', {
                type: 'date',
                id: 'student-activity-date',
                class: 'form-control',
                value: draft.effective_on,
                max: source.today,
                required: true,
            });
            const reason = node('textarea', {
                id: 'student-activity-reason',
                class: 'form-control',
                rows: 4,
                maxlength: 20000,
                required: true,
            });
            reason.value = draft.reason;
            const error = node('p', {
                id: 'student-activity-error',
                role: 'status',
                'aria-live': 'polite',
                tabindex: '-1',
                class: 'form-text text-break',
            });
            for (const input of [active, on, reason])
                input.setAttribute('aria-describedby', error.id);
            const submit = node(
                'button',
                { type: 'submit', class: 'btn btn-primary' },
                T('Review activity decision'),
            );
            submit.disabled = needsRead;
            const form = node(
                'form',
                { class: 'record-form', novalidate: true },
                node(
                    'div',
                    { class: 'form-check' },
                    active,
                    node(
                        'label',
                        { for: active.id, class: 'form-check-label' },
                        T('Active student record'),
                    ),
                ),
                node(
                    'label',
                    { for: on.id, class: 'form-label' },
                    T('Effective date'),
                ),
                on,
                node(
                    'label',
                    { for: reason.id, class: 'form-label' },
                    T('Reason for this decision'),
                ),
                reason,
                error,
                submit,
            );
            const capture = () => {
                if (!s.current(turn) || !form.isConnected) return;
                draft = {
                    active: active.checked,
                    effective_on: on.value,
                    reason: reason.value,
                };
                for (const input of [active, on, reason])
                    input.removeAttribute('aria-invalid');
                error.textContent = '';
            };
            form.addEventListener('input', capture);
            form.addEventListener('change', capture);
            form.addEventListener('submit', (event) => {
                event.preventDefault();
                if (!s.current(turn) || !form.isConnected || submit.disabled)
                    return;
                capture();
                const invalidDate =
                        !date(draft.effective_on) ||
                        draft.effective_on > source.today,
                    invalidReason =
                        draft.reason.replace(
                            /^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g,
                            '',
                        ) === '' ||
                        [...draft.reason].length > 10000 ||
                        /[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/.test(draft.reason);
                if (invalidDate || invalidReason) {
                    (invalidDate ? on : reason).setAttribute(
                        'aria-invalid',
                        'true',
                    );
                    error.textContent = invalidDate
                        ? T('Choose a valid effective date today or earlier.')
                        : T('Enter a reason of up to 10,000 characters.');
                    error.setAttribute('role', 'alert');
                    error.focus();
                    return;
                }
                task(review, submit);
            });
            s.root.replaceChildren(
                s.status,
                heading(T('Review student activity')),
                recordSummary([
                    [T('Current status'), status(source.record.active)],
                    [T('Today'), source.today],
                ]),
                node(
                    'p',
                    { class: 'form-text' },
                    T(
                        'Record when the status takes effect and why. Inactive students cannot add registrations. Existing courses, credits, charges, sign-in and employment stay connected.',
                    ),
                ),
                ...(needsRead
                    ? [
                          node(
                              'p',
                              { role: 'status', class: 'alert alert-warning' },
                              T(
                                  'Refresh student activity before another review. Your status, date and reason are retained.',
                              ),
                          ),
                      ]
                    : []),
                form,
                finder(turn),
                actions(
                    button(turn, T('Refresh student activity source'), () => {
                        needsRead = true;
                        return load();
                    }),
                    button(turn, T('Activity history'), () => history(false)),
                    button(turn, T('Back to student'), leave),
                ),
            );
            s.announce('');
            s.root.querySelector('h3').focus();
        }
        function review() {
            if (!draft || !source) return;
            const input = structuredClone(draft),
                context = structuredClone(source);
            needsRead = true;
            return s.review({
                read: async () => {
                    s.status.focus();
                    const value = await request(base + 'review/', 'POST', {
                        ...input,
                        revision: context.record.revision,
                    });
                    if (
                        bound(value) &&
                        integer(value.version) &&
                        value.version !== context.version
                    )
                        throw Object.assign(new Error(), { status: 409 });
                    return value;
                },
                valid: (value) =>
                    bound(value) &&
                    id(value.operation_id) &&
                    typeof value.review_token === 'string' &&
                    value.review_token.length > 0 &&
                    value.review_token.length <= 100000 &&
                    integer(value.version) &&
                    value.version === context.version &&
                    value.current_active === context.record.active &&
                    (value.active_on_date === null ||
                        typeof value.active_on_date === 'boolean') &&
                    typeof value.earlier_history_unknown === 'boolean' &&
                    value.requested_active === input.active &&
                    value.effective_on === input.effective_on &&
                    typeof value.resulting_active === 'boolean',
                present: (value, guard) => {
                    const h = heading(
                        T('{status} from {date}', {
                            status: status(value.requested_active),
                            date: value.effective_on,
                        }),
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
                        recordSummary([
                            [
                                T('Previously known on that date'),
                                status(value.active_on_date),
                            ],
                            [
                                T('Current status before'),
                                status(value.current_active),
                            ],
                            [
                                T('Current status after'),
                                status(value.resulting_active),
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
                        ...(value.resulting_active !== value.requested_active
                            ? [
                                  node(
                                      'p',
                                      { class: 'alert alert-info' },
                                      T(
                                          "A later effective decision continues to control today's status. This decision changes the earlier period only.",
                                      ),
                                  ),
                              ]
                            : []),
                        node(
                            'p',
                            { class: 'form-text' },
                            T(
                                'Earlier history before tracking began is unknown. This decision retains its effective date, recording time and protected reason; it does not drop courses or reverse charges.',
                            ),
                        ),
                    ];
                },
                command: (value) => ({ review_token: value.review_token }),
                checkReceipt: (command, binding) => receipt(binding.operation, s.live),
                checkLabel: labels.receipt_check,
                checkingLabel: labels.receipt_reading,
                checkFailed: labels.receipt_missing,
                binding: (value) => ({
                    operation: value.operation_id,
                    version: value.version === 0 ? 2 : value.version + 1,
                    result: value.resulting_active,
                }),
                submit: (command) => request(base + 'commit/', 'POST', command),
                validReceipt: (value, command, binding) =>
                    bound(value) &&
                    value.operation_id === binding.operation &&
                    value.effective_on === input.effective_on &&
                    value.requested_active === input.active &&
                    value.resulting_active === binding.result &&
                    value.version === binding.version,
                label: T('Confirm activity decision'),
                refresh: () => load(),
                returns: [
                    [T('Revise decision'), edit],
                    [T('Activity history'), () => history(false)],
                    [T('Back to student'), leave],
                ],
                done: (value) => {
                    acknowledged = structuredClone(value);
                    draft = null;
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
            const state = node('p', {
                    role: 'status',
                    'aria-live': 'polite',
                    tabindex: '-1',
                    class: 'form-text text-break',
                }),
                metadata = node('div'),
                content = node('div');
            const previous = button(turn, T('Previous activity page'), () =>
                    read(trail.at(-1) ?? null, trail.slice(0, -1)),
                ),
                following = button(turn, T('Next activity page'), () =>
                    read(next, [...trail, after]),
                ),
                refresh = button(turn, T('Refresh activity page'), () =>
                    read(after, trail),
                ),
                retry = button(
                    turn,
                    T('Retry activity page'),
                    () => failed && read(failed.cursor, failed.trail),
                ),
                first = button(turn, T('First activity page'), () =>
                    read(null, []),
                );
            retry.hidden = true;
            const returnLabel = historyOnly
                ? T('Back to student')
                : fromSaved
                  ? T('Back to accepted activity decision')
                  : T('Back to activity draft');
            const returnRun = historyOnly
                ? leave
                : fromSaved
                  ? () => load(true)
                  : edit;
            s.root.replaceChildren(
                s.status,
                actions(button(turn, returnLabel, returnRun)),
                finder(turn),
                metadata,
                node(
                    'p',
                    { class: 'form-text' },
                    T(
                        'Current status is read now. Accepted continuation pages retain their original history cutoff. First activity page starts current discovery. Protected reasons are not included.',
                    ),
                ),
                state,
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
                state.setAttribute('role', 'status');
                state.textContent = T('Reading activity history…');
                try {
                    const result = await request(
                        base + 'history/',
                        'POST',
                        candidate === null ? {} : { cursor: candidate },
                    );
                    if (!s.current(turn) || token !== serial) return;
                    if (!validHistory(result, candidate, stack)) {
                        s.deny();
                        return;
                    }
                    after = candidate;
                    trail = [...stack];
                    accepted = { cursor: after, trail: [...trail] };
                    next = result.next_cursor;
                    hasPage = true;
                    metadata.replaceChildren(
                        heading(T('Activity history')),
                        node(
                            'p',
                            {},
                            T('Current status: {status}', {
                                status: status(result.active),
                            }),
                        ),
                        node(
                            'p',
                            { class: 'form-text' },
                            result.earlier_history_unknown
                                ? T(
                                      'Earlier history is unknown; an observation records the status seen when tracking began.',
                                  )
                                : T(
                                      'This timeline starts with initial activation at matriculation.',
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
                                      'aria-label': T(
                                          'Student activity decisions',
                                      ),
                                  },
                                  table(
                                      [
                                          T('Status'),
                                          T('Effective date'),
                                          T('Recorded'),
                                          T('Source'),
                                      ],
                                      result.items.map((row) => [
                                          status(row.active),
                                          row.effective_on,
                                          new Date(
                                              row.recorded_at,
                                          ).toLocaleString(),
                                          stateSources[row.source],
                                      ]),
                                      T('Student activity decisions'),
                                  ),
                              )
                            : node(
                                  'p',
                                  {},
                                  T(
                                      'No activity decisions have been recorded yet.',
                                  ),
                              ),
                    );
                    state.textContent =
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
                    state.setAttribute('role', 'alert');
                    state.textContent = [400, 409, 410, 422].includes(
                        error.status,
                    )
                        ? T(
                              'This history cursor is unavailable. Retry it or start from the first page for current discovery.',
                          )
                        : hasPage
                          ? T(
                                'Activity history could not be read. The accepted page remains displayed; retry the same requested page.',
                            )
                          : T(
                                'Activity history could not be read. Retry the same page; no decision was submitted.',
                            );
                } finally {
                    if (s.current(turn) && token === serial) {
                        busy = false;
                        sync();
                        state.focus();
                    }
                }
            }
            sync();
            await read(after, trail);
        }
        s.begin(() => (historyOnly ? history() : load()));
    }
    return { open, history: (record, back) => open(record, back, true) };
};
