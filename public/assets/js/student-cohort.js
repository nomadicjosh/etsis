/* Reviewed cohort changes retain original proofs and independently recover choices and historical evidence. */
window.createStudentCohort = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, recordSummary, table } = ui;
    const labels = JSON.parse(
        document.getElementById('student-cohort-labels').textContent,
    );
    const T = (message, values = {}) =>
        (labels[message] || message).replace(/\{([a-z_]+)\}/g, (_, key) =>
            String(values[key] ?? ''),
        );
    const id = (value) =>
        typeof value === 'string' &&
        /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const integer = (value) => Number.isSafeInteger(value) && value >= 0;
    const text = (value) =>
        typeof value === 'string' && value.length > 0 && value.length <= 2000;
    const instant = (value) =>
        typeof value === 'string' &&
        value.length <= 64 &&
        /^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})?$/.test(
            value,
        ) &&
        Number.isFinite(Date.parse(value));
    const cursor = (value) =>
        value === null ||
        (typeof value === 'string' &&
            value.length > 0 &&
            value.length <= 4096 &&
            !/[\x00-\x1f\x7f]/.test(value));
    const catalog = (value) =>
        value &&
        ['catalog_id', 'program_id', 'year_id'].every((key) =>
            id(value[key]),
        ) &&
        ['year_code', 'program_code', 'program_title'].every((key) =>
            text(value[key]),
        ) &&
        integer(value.revision) &&
        value.revision > 0;
    const same = (a, b) =>
        a === null || b === null
            ? a === b
            : [
                  'catalog_id',
                  'program_id',
                  'year_id',
                  'year_code',
                  'revision',
                  'program_code',
                  'program_title',
              ].every((key) => a[key] === b[key]);
    const describe = (value) =>
        value
            ? T('{year} · revision {revision}', {
                  year: value.year_code,
                  revision: value.revision,
              })
            : T('No cohort assigned');
    const actions = (...controls) =>
        node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    const heading = (value) =>
        node('h3', { class: 'h5 text-break', tabindex: '-1' }, value);
    const explanation = () =>
        node(
            'p',
            { class: 'form-text' },
            T(
                'Changing a cohort preserves earlier assignments and academic work. Degree requirements and specializations stay assigned until separately reviewed.',
            ),
        );
    let session = null;
    function open(record, item, back) {
        if (
            !id(record?.id) ||
            !id(record.person_id) ||
            !id(item?.id) ||
            !id(item.program_id) ||
            (session && !session.beforeLeave())
        )
            return;
        session?.dispose();
        const student = record.id,
            assignment = item.id,
            program = item.program_id,
            base = `/sis/students/${student}/programs/${assignment}/catalog/`;
        let source = null,
            selected = null,
            reason = '',
            acknowledged = null,
            needsRead = true,
            positions = {
                choices: { cursor: null, trail: [] },
                journal: { cursor: null, trail: [] },
                receipts: { cursor: null, trail: [] },
            };
        const title = T('Matriculation cohort');
        session = window.createRegistrationChangeSession(
            {
                node,
                request,
                task: (run) => task(run),
                open: () =>
                    openDrawer(title, T('STUDENT PROGRAM'), {
                        record: null,
                        studentId: student,
                    }),
                clear: () => {
                    source = selected = acknowledged = positions = null;
                    reason = '';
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
                            T('Back to student programs'),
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
            value.assignment_id === assignment;
        const validSource = (value) =>
            bound(value) &&
            value.program?.id === program &&
            text(value.program.code) &&
            text(value.program.title) &&
            id(value.entry_term?.id) &&
            (!item.entry_term_id ||
                value.entry_term.id === item.entry_term_id) &&
            text(value.entry_term.code) &&
            ['active', 'closed'].includes(value.status) &&
            Number.isSafeInteger(value.version) &&
            value.version >= -1 &&
            integer(value.stream_version) &&
            typeof value.history_recorded === 'boolean' &&
            typeof value.earlier_history_unknown === 'boolean' &&
            (value.current === null
                ? value.version === -1
                : catalog(value.current) &&
                  value.current.program_id === program &&
                  value.version >= 0);
        async function receipt(operation, current) {
            try {
                const response = await request(base + 'receipt/', 'POST', { operation_id: operation });
                if (!current()) return;
                const saved = response?.receipt;
                if (saved === null) throw new Error(labels.receipt_missing);
                if (!bound(saved) || saved.operation_id !== operation || !catalog(saved.catalog)
                    || saved.catalog.program_id !== program || !instant(saved.effective_at)
                    || !integer(saved.stream_version) || saved.stream_version < 2 || !integer(saved.binding_version)) {
                    s.deny();
                    return;
                }
                return saved;
            } catch (error) {
                if (current() && [401, 403, 404].includes(error.status)) s.deny();
                throw error;
            }
        }
        const acknowledgement = () =>
            acknowledged
                ? [
                      node(
                          'section',
                          {
                              'aria-label': T('Accepted cohort decision'),
                              class: 'border rounded bg-white p-3 my-3',
                          },
                          heading(T('Cohort change recorded.')),
                          node('p', { class: 'text-break' }, labels.receipt_reference + ' · ' + acknowledged.operation_id),
                          recordSummary([
                              [
                                  T('Accepted cohort'),
                                  describe(acknowledged.catalog),
                              ],
                              [
                                  T('Retained program'),
                                  acknowledged.catalog.program_code +
                                      ' · ' +
                                      acknowledged.catalog.program_title,
                              ],
                              [
                                  T('Effective time'),
                                  new Date(
                                      acknowledged.effective_at,
                                  ).toLocaleString(),
                              ],
                          ]),
                          node(
                              'p',
                              { class: 'form-text' },
                              T(
                                  'This is the original accepted decision. The current cohort is read separately and may reflect a later change.',
                              ),
                          ),
                      ),
                  ]
                : [];
        const summary = () =>
            recordSummary([
                [
                    T('Program'),
                    source.program.code + ' · ' + source.program.title,
                ],
                [T('Entry term'), source.entry_term.code],
                [T('Current cohort'), describe(source.current)],
                [
                    T('Pursuit status'),
                    source.status === 'active' ? T('Active') : T('Closed'),
                ],
            ]);
        async function load(destination = 'overview') {
            const turn = s.next();
            if (turn === null || !s.live()) return;
            needsRead = true;
            const retry = button(turn, T('Retry cohort source'), () =>
                load(destination),
            );
            retry.disabled = true;
            s.root.replaceChildren(
                s.status,
                ...acknowledgement(),
                actions(
                    retry,
                    ...(source && destination === 'editor'
                        ? [button(turn, T('Resume cohort draft'), editor)]
                        : []),
                    button(turn, T('Back to student programs'), leave),
                ),
            );
            s.announce(T('Reading current cohort…'));
            s.status.focus();
            try {
                const value = await request(base, 'POST', {});
                if (!s.current(turn)) return;
                if (!validSource(value) || (acknowledged && (value.version < acknowledged.binding_version
                    || value.stream_version < acknowledged.stream_version))) {
                    s.deny();
                    return;
                }
                source = value;
                needsRead = false;
                if (destination === 'editor') await editor();
                else overview();
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else
                    s.announce(
                        T(
                            'The cohort source could not be read. Retry this read; your selection, reason and any accepted result are retained.',
                        ),
                        true,
                    );
            } finally {
                if (s.current(turn)) retry.disabled = false;
            }
        }
        function overview() {
            const turn = s.next();
            if (turn === null || !s.live() || !source) return;
            s.root.replaceChildren(
                s.status,
                ...acknowledgement(),
                node(
                    'section',
                    {
                        'aria-label': T('Current matriculation cohort'),
                        class: 'border rounded p-3 my-3',
                    },
                    heading(title),
                    summary(),
                ),
                explanation(),
                node(
                    'p',
                    { class: 'form-text' },
                    source.earlier_history_unknown
                        ? T(
                              'Some earlier cohort decisions were not recorded in protected history. Existing receipts remain available.',
                          )
                        : T(
                              'The initial cohort was retained with the program assignment.',
                          ),
                ),
                window.privateReceiptFinder({
                    node, task, labels, body: s.root,
                    read: operation => receipt(operation, () => s.current(turn)),
                    show: saved => {
                        if (!s.current(turn)) return;
                        acknowledged = saved;
                        return load();
                    },
                }),
                ...(source.status === 'closed'
                    ? [
                          node(
                              'p',
                              { role: 'status', class: 'alert alert-info' },
                              T(
                                  'This pursuit is closed. Its cohort and history remain available.',
                              ),
                          ),
                      ]
                    : []),
                actions(
                    ...(source.status === 'active' && !acknowledged
                        ? [
                              button(
                                  turn,
                                  T('Review cohort change'),
                                  editor,
                                  true,
                              ),
                          ]
                        : []),
                    button(turn, T('Refresh cohort'), () => load()),
                    button(turn, T('Cohort history'), () =>
                        history('overview'),
                    ),
                    ...(acknowledged && source.status === 'active'
                        ? [
                              button(
                                  turn,
                                  T('Start another cohort decision'),
                                  () => {
                                      acknowledged = null;
                                      selected = null;
                                      reason = '';
                                      return load('editor');
                                  },
                              ),
                          ]
                        : []),
                    button(turn, T('Back to student programs'), leave),
                ),
            );
            s.announce('');
            s.root.querySelector('h3').focus();
        }
        function validChoices(value, after, trail) {
            return (
                bound(value) &&
                value.program_id === program &&
                value.after === after &&
                Array.isArray(value.items) &&
                value.items.length <= 50 &&
                (value.next_after === null || id(value.next_after)) &&
                (value.next_after === null ||
                    (value.next_after !== after &&
                        !trail.includes(value.next_after) &&
                        (!after || value.next_after < after))) &&
                value.items.every(
                    (row, index) =>
                        catalog(row) &&
                        row.program_id === program &&
                        (!after || row.catalog_id < after) &&
                        (!index ||
                            row.catalog_id < value.items[index - 1].catalog_id),
                ) &&
                (value.next_after === null ||
                    (value.items.length > 0 &&
                        value.next_after === value.items.at(-1).catalog_id))
            );
        }
        async function editor() {
            const turn = s.next();
            if (turn === null || !s.live() || !source) return;
            const title = heading(T('Choose a published curriculum'));
            const fieldset = node(
                    'fieldset',
                    { class: 'd-grid gap-2 my-3' },
                    node('legend', { class: 'h6' }, T('Available cohorts')),
                ),
                choices = node('div', { class: 'd-grid gap-2' });
            fieldset.append(choices);
            const picked = node('p', {
                class: 'form-text text-break',
                role: 'status',
                'aria-live': 'polite',
            });
            const availability = node('p', {
                role: 'status',
                'aria-live': 'polite',
                class: 'form-text text-break',
            });
            const note = node('textarea', {
                id: 'cohort-reason',
                class: 'form-control',
                required: true,
                maxlength: 2000,
                rows: 4,
                'aria-describedby': 'cohort-error',
            });
            note.value = reason;
            const error = node('p', {
                id: 'cohort-error',
                role: 'status',
                'aria-live': 'polite',
                tabindex: '-1',
                class: 'form-text text-break',
            });
            fieldset.setAttribute('aria-describedby', error.id);
            const review = node(
                'button',
                { type: 'submit', class: 'btn btn-primary' },
                T('Review change'),
            );
            let hasPage = false,
                loading = false;
            const unavailable = () =>
                source.status !== 'active' ||
                selected?.catalog_id === source.current?.catalog_id;
            function sync() {
                picked.textContent = selected
                    ? T('Selected: {cohort} · {program}.', {
                          cohort: describe(selected),
                          program:
                              selected.program_code +
                              ' · ' +
                              selected.program_title,
                      })
                    : T('Choose a curriculum above.');
                availability.textContent =
                    selected?.catalog_id === source.current?.catalog_id &&
                    selected
                        ? T(
                              'The selected curriculum is already current. Choose another publication or return to the cohort.',
                          )
                        : '';
                review.disabled =
                    needsRead || unavailable() || loading || !hasPage;
                fieldset.disabled = loading || source.status !== 'active';
            }
            note.addEventListener('input', () => {
                if (s.current(turn) && note.isConnected) {
                    reason = note.value;
                    note.removeAttribute('aria-invalid');
                    error.textContent = '';
                }
            });
            const form = node(
                'form',
                { class: 'record-form', novalidate: true },
                fieldset,
                picked,
                availability,
                node(
                    'label',
                    { for: note.id, class: 'form-label' },
                    T('Reason for cohort change'),
                ),
                note,
                error,
                review,
            );
            form.addEventListener('submit', (event) => {
                event.preventDefault();
                if (!s.current(turn) || !form.isConnected || review.disabled)
                    return;
                reason = note.value;
                if (
                    !selected ||
                    !reason.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, '') ||
                    [...reason].length > 1000 ||
                    /[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/.test(reason)
                ) {
                    (selected ? note : fieldset).setAttribute(
                        'aria-invalid',
                        'true',
                    );
                    error.setAttribute('role', 'alert');
                    error.textContent = selected
                        ? T(
                              'Enter a registrar reason of up to 1,000 characters.',
                          )
                        : T('Choose a published curriculum first.');
                    error.focus();
                    return;
                }
                task(confirm, review);
            });
            s.root.replaceChildren(
                s.status,
                title,
                summary(),
                explanation(),
                ...(needsRead
                    ? [
                          node(
                              'p',
                              { role: 'status', class: 'alert alert-warning' },
                              T(
                                  'Refresh the cohort source before another review. Your selected curriculum and reason are retained.',
                              ),
                          ),
                      ]
                    : []),
                ...(source.status === 'closed'
                    ? [
                          node(
                              'p',
                              { role: 'status', class: 'alert alert-info' },
                              T(
                                  'This pursuit is closed. Its cohort and history remain available.',
                              ),
                          ),
                      ]
                    : []),
                form,
                actions(
                    button(turn, T('Back to cohort'), () => load()),
                    button(turn, T('Refresh cohort'), () => load('editor')),
                    button(turn, T('Cohort history'), () => history('editor')),
                ),
            );
            const list = pager(
                turn,
                'choices',
                T('Published curricula'),
                async (candidate) =>
                    request(
                        base + 'choices/',
                        'POST',
                        candidate === null ? {} : { after: candidate },
                    ),
                validChoices,
                (value) => {
                    hasPage = true;
                    choices.replaceChildren();
                    fieldset.removeAttribute('aria-invalid');
                    for (const row of value.items) {
                        const control = node('input', {
                            id: `cohort-${row.catalog_id}`,
                            type: 'radio',
                            name: 'catalog_id',
                            class: 'form-check-input flex-shrink-0 mt-1',
                            checked: selected?.catalog_id === row.catalog_id,
                            disabled:
                                row.catalog_id === source.current?.catalog_id,
                        });
                        control.addEventListener('change', () => {
                            if (
                                !s.current(turn) ||
                                !control.isConnected ||
                                control.disabled ||
                                fieldset.disabled
                            )
                                return;
                            selected = structuredClone(row);
                            error.textContent = '';
                            fieldset.removeAttribute('aria-invalid');
                            sync();
                        });
                        choices.append(
                            node(
                                'label',
                                {
                                    for: control.id,
                                    class: 'surface calendar-cohort-choice d-flex align-items-start gap-2 text-break',
                                },
                                control,
                                node(
                                    'span',
                                    {},
                                    T('{cohort} · {program}', {
                                        cohort: describe(row),
                                        program:
                                            row.program_code +
                                            ' · ' +
                                            row.program_title,
                                    }) +
                                        (row.catalog_id ===
                                        source.current?.catalog_id
                                            ? T(' · Current')
                                            : ''),
                                ),
                            ),
                        );
                    }
                    if (!value.items.length)
                        choices.append(
                            node(
                                'p',
                                {},
                                T('No published curricula on this page.'),
                            ),
                        );
                    sync();
                },
                (value) => {
                    loading = value;
                    sync();
                },
                () => {
                    needsRead = true;
                    sync();
                },
            );
            fieldset.after(list.root);
            if (source.status === 'closed') {
                sync();
                s.announce('');
                title.focus();
                return;
            }
            sync();
            s.announce('');
            title.focus();
            await list.read();
        }
        function confirm() {
            if (!selected || !source || needsRead) return;
            const input = {
                    catalog_id: selected.catalog_id,
                    version: source.version,
                    note: reason,
                },
                picked = structuredClone(selected),
                context = structuredClone(source);
            needsRead = true;
            return s.review({
                read: async () => {
                    s.status.focus();
                    const value = await request(
                        base + 'review/',
                        'POST',
                        input,
                    );
                    if (
                        bound(value) &&
                        (value.version !== context.version ||
                            value.stream_version !== context.stream_version)
                    )
                        throw Object.assign(new Error(), { status: 409 });
                    return value;
                },
                valid: (value) =>
                    bound(value) &&
                    id(value.operation_id) &&
                    value.version === context.version &&
                    value.stream_version === context.stream_version &&
                    (value.before === null || catalog(value.before)) &&
                    same(value.before, context.current) &&
                    catalog(value.after) &&
                    same(value.after, picked) &&
                    typeof value.earlier_history_unknown === 'boolean' &&
                    typeof value.review_token === 'string' &&
                    value.review_token.length > 0 &&
                    value.review_token.length <= 100000,
                present: (value, guard) => {
                    const h = heading(T('Confirm cohort change'));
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
                            [T('Before'), describe(value.before)],
                            [T('After'), describe(value.after)],
                            [
                                T('Retained program'),
                                value.after.program_code +
                                    ' · ' +
                                    value.after.program_title,
                            ],
                        ]),
                        node(
                            'p',
                            {
                                class: 'text-break',
                                style: 'white-space: pre-wrap',
                            },
                            input.note,
                        ),
                        explanation(),
                    ];
                },
                command: (value) => ({
                    ...input,
                    operation_id: value.operation_id,
                    review_token: value.review_token,
                }),
                binding: (value) => ({
                    operation: value.operation_id,
                    stream:
                        value.stream_version === 0
                            ? 2
                            : value.stream_version + 1,
                }),
                submit: (command) => request(base + 'commit/', 'POST', command),
                checkReceipt: command => receipt(command.operation_id, s.live),
                checkLabel: labels.receipt_check,
                checkingLabel: labels.receipt_reading,
                checkFailed: labels.receipt_missing,
                validReceipt: (value, command, binding) =>
                    bound(value) &&
                    value.operation_id === binding.operation &&
                    value.binding_version === context.version + 1 &&
                    value.stream_version === binding.stream &&
                    catalog(value.catalog) &&
                    same(value.catalog, picked) &&
                    instant(value.effective_at),
                label: T('Confirm change'),
                refresh: () => load('editor'),
                returns: [
                    [T('Revise change'), editor],
                    [T('Cohort history'), () => history('editor')],
                    [T('Back to student programs'), leave],
                ],
                done: (value) => {
                    acknowledged = structuredClone(value);
                    selected = null;
                    reason = '';
                    return load();
                },
            });
        }
        function validHistory(value, candidate, trail, receipts = false) {
            return (
                bound(value) &&
                value.program_id === program &&
                integer(value.stream_version) &&
                Array.isArray(value.items) &&
                value.items.length <= 10 &&
                value.items.length <= value.stream_version &&
                value.items.every(
                    (row) =>
                        row &&
                        row.kind === 'cohort' &&
                        row.status === null &&
                        catalog(row.catalog) &&
                        row.catalog.program_id === program &&
                        (row.previous_catalog === null ||
                            (catalog(row.previous_catalog) &&
                                row.previous_catalog.program_id === program)) &&
                        typeof row.earlier_history_unknown === 'boolean' &&
                        (row.effective_at === null ||
                            instant(row.effective_at)) &&
                        instant(row.recorded_at),
                ) &&
                Array.isArray(value.earlier_receipts) &&
                value.earlier_receipts.length <= 50 &&
                value.earlier_receipts.every(
                    (row) =>
                        row &&
                        text(row.year_code) &&
                        integer(row.catalog_revision) &&
                        row.catalog_revision > 0 &&
                        instant(row.recorded_at),
                ) &&
                cursor(value.next_cursor) &&
                (value.next_after === null || id(value.next_after)) &&
                (receipts
                    ? value.next_after === null ||
                      (value.next_after !== candidate &&
                          !trail.includes(value.next_after) &&
                          (!candidate || value.next_after < candidate))
                    : value.next_cursor === null ||
                      (value.next_cursor !== candidate &&
                          !trail.includes(value.next_cursor)))
            );
        }
        async function history(destination) {
            const turn = s.next();
            if (turn === null || !s.live()) return;
            const read = (kind, candidate) =>
                request(
                    base + 'history/',
                    'POST',
                    kind === 'journal'
                        ? { cursor: candidate }
                        : { after: candidate },
                );
            const journal = pager(
                turn,
                'journal',
                T('Protected cohort decisions'),
                (candidate) => read('journal', candidate),
                (value, after, trail) => validHistory(value, after, trail),
                (value) => {
                    journal.content.replaceChildren(
                        value.items.length
                            ? table(
                                  [
                                      T('Before'),
                                      T('After'),
                                      T('Retained program'),
                                      T('Effective time'),
                                      T('Recorded'),
                                  ],
                                  value.items.map((row) => [
                                      describe(row.previous_catalog),
                                      describe(row.catalog),
                                      row.catalog.program_code +
                                          ' · ' +
                                          row.catalog.program_title,
                                      row.effective_at === null
                                          ? T('Unknown')
                                          : new Date(
                                                row.effective_at,
                                            ).toLocaleString(),
                                      new Date(
                                          row.recorded_at,
                                      ).toLocaleString(),
                                  ]),
                                  T('Cohort decisions'),
                              )
                            : node(
                                  'p',
                                  {},
                                  T('No cohort changes on this history page.'),
                              ),
                    );
                },
            );
            const receipts = pager(
                turn,
                'receipts',
                T('Earlier cohort receipts'),
                (candidate) => read('receipts', candidate),
                (value, after, trail) =>
                    validHistory(value, after, trail, true),
                (value) => {
                    receipts.content.replaceChildren(
                        value.earlier_receipts.length
                            ? table(
                                  [
                                      T('Academic year'),
                                      T('Revision'),
                                      T('Recorded'),
                                  ],
                                  value.earlier_receipts.map((row) => [
                                      row.year_code,
                                      row.catalog_revision,
                                      new Date(
                                          row.recorded_at,
                                      ).toLocaleString(),
                                  ]),
                                  T('Earlier receipts'),
                              )
                            : node(
                                  'p',
                                  {},
                                  T('No earlier receipts on this page.'),
                              ),
                    );
                },
            );
            s.root.replaceChildren(
                s.status,
                heading(T('Cohort history')),
                actions(
                    button(
                        turn,
                        destination === 'editor'
                            ? T('Back to cohort draft')
                            : acknowledged
                              ? T('Back to accepted cohort decision')
                              : T('Back to cohort'),
                        destination === 'editor' ? editor : () => load(),
                    ),
                ),
                node(
                    'p',
                    { class: 'form-text' },
                    T(
                        'Protected decisions retain their original labels. Reasons, actor details and raw events are excluded. Pages cover ten underlying pursuit decisions and can contain no cohort changes. Continuations retain their cutoff; the first page starts current discovery.',
                    ),
                ),
                journal.root,
                node(
                    'p',
                    { class: 'form-text' },
                    T(
                        'Earlier receipts are separate original records, not reconstructed events. Their calendar labels may reflect current reference data. Modern protected decisions are excluded; a receipt page can be empty and still have a continuation.',
                    ),
                ),
                receipts.root,
            );
            s.announce('');
            s.root.querySelector('h3').focus();
            await journal.read();
            if (s.current(turn)) await receipts.read();
        }
        function pager(
            turn,
            kind,
            title,
            fetch,
            valid,
            render,
            working = () => {},
            refused = () => {},
        ) {
            let after = positions[kind].cursor,
                trail = [...positions[kind].trail],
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
                content = node('div', {
                    class: 'table-responsive',
                    tabindex: '0',
                    role: 'region',
                    'aria-label': title,
                });
            const previous = button(
                    turn,
                    T('Previous {list} page', { list: title }),
                    () => read(trail.at(-1) ?? null, trail.slice(0, -1)),
                ),
                following = button(
                    turn,
                    T('Next {list} page', { list: title }),
                    () => read(next, [...trail, after]),
                ),
                refresh = button(
                    turn,
                    T('Refresh {list} page', { list: title }),
                    () => read(after, trail),
                ),
                retry = button(
                    turn,
                    T('Retry {list} page', { list: title }),
                    () => failed && read(failed.cursor, failed.trail),
                ),
                first = button(
                    turn,
                    T('First {list} page', { list: title }),
                    () => read(null, []),
                );
            retry.hidden = true;
            const root = node(
                'section',
                { class: 'my-3' },
                node('h4', { class: 'h6 text-break' }, title),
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
            async function read(candidate = after, stack = [...trail]) {
                if (!s.current(turn) || busy) return;
                if (
                    !(kind === 'journal'
                        ? cursor(candidate)
                        : candidate === null || id(candidate)) ||
                    stack.length > 49
                ) {
                    s.deny();
                    return;
                }
                busy = true;
                failed = null;
                retry.hidden = true;
                working(true);
                sync();
                state.setAttribute('role', 'status');
                state.textContent = T('Reading {list}…', { list: title });
                try {
                    const value = await fetch(candidate);
                    if (!s.current(turn)) return;
                    if (!valid(value, candidate, stack)) {
                        s.deny();
                        return;
                    }
                    after = candidate;
                    trail = [...stack];
                    positions[kind] = { cursor: after, trail: [...trail] };
                    next =
                        kind === 'journal'
                            ? value.next_cursor
                            : value.next_after;
                    hasPage = true;
                    render(value);
                    state.textContent =
                        T('This page is ready.') +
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
                    state.setAttribute('role', 'alert');
                    if ([400, 409, 410, 422].includes(error.status)) {
                        refused();
                        state.textContent = T(
                            'This page is unavailable. Retry the same request or start from the first page. Refresh source before another review.',
                        );
                    } else
                        state.textContent = hasPage
                            ? T(
                                  'This read failed. The accepted page remains displayed. Retry the same requested page.',
                              )
                            : T(
                                  'This read failed. Retry the same page; no decision was submitted.',
                              );
                } finally {
                    if (s.current(turn)) {
                        busy = false;
                        working(false);
                        sync();
                        state.focus();
                    }
                }
            }
            sync();
            return { root, content, read };
        }
        s.begin(() => load());
    }
    return { open };
};
