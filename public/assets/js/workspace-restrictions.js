/* Staff-only holds and encrypted append-only notes. Never persist private data in browser storage. */
window.createWorkspaceRestrictions = function (ui) {
    "use strict";
    const {
        node,
        request,
        task,
        can,
        openDrawer,
        openRecord,
        table,
        badge,
        showAudit,
        recordSummary,
        actionMenu,
    } = ui;
    const grid = (headers, rows, caption) =>
        node(
            "div",
            {
                class: "table-responsive",
                tabindex: "0",
                role: "region",
                "aria-label": caption,
            },
            table(headers, rows, caption),
        );
    const T = (message, values = {}) => holdReads().T(message, values);
    let studentList = null,
        studentTurn = 0,
        queueTurn = 0,
        queuePager = null;
    let queueState = null,
        queueDraft = { search: '', assignment: 'all', due: false };
    const validId = (value) =>
        typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    function forgetLists() {
        studentList = queueState = null;
        queueDraft = { search: '', assignment: 'all', due: false };
        studentTurn++;
        queueTurn++;
        queuePager?.dispose();
        queuePager = null;
    }
    window.addEventListener('etsis:workspace-navigation', forgetLists);
    window.addEventListener('pagehide', forgetLists);
    document
        .getElementById('record-drawer')
        .addEventListener('hidden.bs.offcanvas', () => {
            if (document.getElementById('record-drawer').matches('.show, .showing'))
                return;
            studentList = null;
            studentTurn++;
        });
    function collectionButton(
        root,
        current,
        label,
        run,
        style = 'btn-outline-primary',
    ) {
        const control = node(
            'button',
            { type: 'button', class: `btn ${style} mw-100 text-wrap` },
            label,
        );
        control.addEventListener('click', () => {
            if (
                !current() ||
                !root.contains(control) ||
                control.disabled ||
                control.closest('[hidden], [inert]')
            )
                return;
            task(async () => {
                if (current() && root.contains(control)) return run();
            }, control);
        });
        return control;
    }
    function returnFocus(state, content, label) {
        if (!state.selected) return;
        const selected = [...content.querySelectorAll('[data-hold-id]')].find(
            (control) => control.dataset.holdId === state.selected,
        );
        state.selected = null;
        if (selected) selected.focus({ preventScroll: true });
        else {
            const message = node(
                'p',
                { role: 'status', tabindex: '-1', class: 'form-text' },
                label,
            );
            content.prepend(message);
            message.focus({ preventScroll: true });
        }
    }
    async function list(container, student) {
        const turn = ++studentTurn;
        const current = () =>
            turn === studentTurn &&
            container.isConnected &&
            ui.studentActive(container) &&
            !container.closest('[hidden], [inert]');
        if (!current()) return;
        function denied() {
            if (!current()) return;
            studentList = null;
            studentTurn++;
            const status = node(
                'p',
                { role: 'alert', tabindex: '-1', class: 'alert alert-warning' },
                T(
                    'Private student details have been cleared. Reopen the student record to check current access.',
                ),
            );
            ui.denyStudent(
                container,
                status,
                T('Student holds unavailable'),
                T('PRIVATE RECORD'),
            );
            if (status.isConnected) status.focus({ preventScroll: true });
        }
        if (!validId(student.id) || !validId(student.person_id)) {
            denied();
            return;
        }
        if (
            !studentList ||
            studentList.student !== student.id ||
            studentList.person !== student.person_id
        ) {
            studentList = {
                student: student.id,
                person: student.person_id,
                restriction: null,
                selected: null,
            };
        }
        const state = studentList;
        const panel = node(
            'section',
            { class: 'record-section', 'aria-label': T('Restrictions and holds') },
            node('h3', {}, T('Restrictions & holds')),
            node(
                'p',
                { class: 'form-text' },
                T(
                    'Restrictions follow institutional calendar dates, including the whole end date. Staff notes are internal and encrypted at rest.',
                ),
            ),
        );
        container.append(panel);
        panel.append(
            collectionButton(panel, current, T('Place a restriction'), () =>
                create(student),
            ),
        );
        await holdReads().page(
            panel,
            'restriction',
            (after) =>
                request(`/sis/persons/${student.person_id}/restrictions/`, 'POST', {
                    after,
                }),
            (rows, guard) =>
                rows.length
                    ? grid(
                          [
                              T('Code'),
                              T('Severity'),
                              T('State'),
                              T('Starts'),
                              T('Ends'),
                              T('Action'),
                          ],
                          rows.map((row) => {
                              const review = guard.button(
                                  T('Review restriction'),
                                  () => {
                                      state.selected = row.id;
                                      return view(row.id, student);
                                  },
                              );
                              review.dataset.holdId = row.id;
                              return [
                                  row.code,
                                  row.severity,
                                  badge(row.state),
                                  row.starts_on,
                                  row.ends_on || T('Open'),
                                  review,
                              ];
                          }),
                          T('Student restrictions'),
                      )
                    : node('p', {}, T('No restrictions have been recorded.')),
            {
                state,
                current,
                deny: denied,
                valid: (row) => holdReads().collectionRow(row, state.person),
                accepted: (content) =>
                    returnFocus(
                        state,
                        content,
                        T(
                            'The selected hold is not on this page under current access.',
                        ),
                    ),
            },
        );
    }
    let placementEditor = null;
    function placement() {
        placementEditor ??= window.createHoldPlacement({ node, request, task, openDrawer, officeSetup,
            invalidate: ui.invalidate, holdSubjectPrivacy: ui.holdSubjectPrivacy });
        return placementEditor;
    }
    async function backToHolds() {
        queueTurn++;
        queuePager?.dispose();
        queuePager = null;
        document.getElementById('hold-queue').replaceChildren(
            node('p', { role: 'status' }, T('Reading this private page…')),
        );
        const drawer = document.getElementById('record-drawer');
        if (drawer.matches('.show, .showing, .hiding')) {
            await new Promise(resolve => {
                drawer.addEventListener('hidden.bs.offcanvas', resolve, { once: true });
                ui.closeDrawer();
            });
        }
        await load({ returning: true });
    }
    function create(student) {
        const fromStudent = student.id && can("sis:student:read");
        return placement().open(student.person_id, {
            name: [student.given_name, student.family_name].filter(Boolean).join(" "),
            reference: student.institutional_id || "",
            backLabel: fromStudent ? "student" : "holds",
        }, fromStudent ? () => openRecord("students", student) : backToHolds, id => view(id, student));
    }
    let readRecovery = null;
    function holdReads() {
        readRecovery ??= window.createHoldReadRecovery({
            setStudentPrivacy: ui.setStudentPrivacy,
            invalidate: ui.invalidate,
            node,
            request,
            task,
            openDrawer,
        });
        return readRecovery;
    }
    function view(id, student) {
        const back =
            student?.id && can("sis:student:read")
                ? () => openRecord("students", student)
                : backToHolds;
        return holdReads().open(
            id,
            student?.person_id,
            back,
            async (body, record, guard, context) => {
                const subject = { ...student, student_id: record.student_id };
                const button = guard.button,
                    T = holdReads().T;
                body.replaceChildren(
                    student?.id && can("sis:student:read")
                        ? button(
                              T("Back to student"),
                              () => openRecord("students", student),
                              "btn-link mb-3",
                          )
                        : button(
                              T("Back to holds"),
                              backToHolds,
                              "btn-link mb-3",
                          ),
                    recordSummary([
                        [T("Status"), badge(record.state)],
                        [T("Severity"), record.severity],
                        [T("Starts"), record.starts_on],
                        [T("Ends"), record.ends_on || T("Open-ended")],
                    ]),
                );
                const personName =
                    record.person_name ||
                    student?.person_name ||
                    [student?.given_name, student?.family_name]
                        .filter(Boolean)
                        .join(" ");
                if (personName)
                    body.insertBefore(
                        node(
                            "p",
                            { class: "hold-person-context" },
                            node("strong", {}, personName),
                            node(
                                "span",
                                {},
                                record.institutional_id ||
                                    student?.institutional_id ||
                                    "",
                            ),
                        ),
                        body.querySelector("dl"),
                    );
                body.append(
                    node(
                        "p",
                        { class: "form-text" },
                        T(
                            "Dates follow {timezone}. End dates include the entire day. A restriction ending today remains active today.",
                            { timezone: record.timezone },
                        ),
                    ),
                    node(
                        "p",
                        {},
                        T(
                            "When active: student registration {student}; staff registration {staff}.",
                            {
                                student:
                                    record.severity >= 99
                                        ? T("blocked")
                                        : T("not blocked"),
                                staff: record.blocks_staff
                                    ? T("blocked")
                                    : T("not blocked"),
                            },
                        ),
                    ),
                    node(
                        "p",
                        {},
                        T("Owning office: {office}", {
                            office: record.office_name || T("Not assigned"),
                        }),
                    ),
                );
                const actions = node("div", {
                    class: "inline-actions",
                    role: "group",
                    "aria-label": T("Hold tasks"),
                });
                const more = [
                    button(T("Review hold history"), () => history(id, subject)),
                ];
                body.append(actions);
                if (can("sis:audit:read"))
                    more.push(
                        button(T("View restriction audit"), () =>
                            showAudit(student?.id || record.person_id, id),
                        ),
                    );
                if (record.office_id && can("sis:restrictions:handoff"))
                    more.push(
                        button(
                            T("Hand off"),
                            () => handoff(id, subject),
                            "btn-outline-primary",
                            T("Hand off to another office"),
                        ),
                    );
                if (record.office_id) {
                    const followUpSummary = recordSummary([
                        [
                            T("Assigned to"),
                            record.follow_up?.assigned_user_id
                                ? record.follow_up.assignee_name ||
                                  T("Colleague name unavailable")
                                : T("Unassigned"),
                        ],
                        [
                            T("Follow-up date"),
                            record.follow_up?.follow_up_on || T("No date set"),
                        ],
                    ]);
                    body.insertBefore(followUpSummary, actions);
                    actions.append(
                        button(T("Follow-up & assignment"), () =>
                            followUp(id, subject),
                        ),
                    );
                }
                if (!record.office_id && can("admin:access:manage"))
                    actions.append(
                        button(T("Set owning office"), () =>
                            initialRouting(id, record.person_id, subject),
                        ),
                    );
                if (record.state !== "ended" && record.office_id)
                    actions.append(
                        button(
                            T("End date"),
                            () => decision("end", id, subject, record.person_id),
                            "btn-outline-primary",
                            T("Set or shorten end date"),
                        ),
                    );
                actions.prepend(
                    button(T("Add staff note"), () =>
                        decision("note", id, subject, record.person_id),
                    ),
                );
                if (more.length > 1)
                    actions.append(
                        actionMenu(T("More"), more, {
                            context: T("More hold actions"),
                        }),
                    );
                else actions.append(more[0]);
                const notes = node(
                    "section",
                    {
                        class: "record-section",
                        "aria-label": T("Internal staff notes"),
                    },
                    node("h3", {}, T("Internal staff notes")),
                    node(
                        "p",
                        { class: "form-text" },
                        T(
                            "Staff-only content. Timestamps below use your browser’s local timezone.",
                        ),
                    ),
                );
                body.append(notes);
                body.append(button(T("Refresh hold details"), guard.refresh));
                await holdReads().page(
                    notes,
                    "note",
                    (after) =>
                        request(`/sis/restrictions/${id}/notes/`, "POST", {
                            after,
                        }),
                    (rows) =>
                        rows.length
                            ? node(
                                  "div",
                                  {},
                                  rows.map((note) =>
                                      node(
                                          "article",
                                          { class: "surface p-3 mb-3" },
                                          node(
                                              "p",
                                              { class: "form-text" },
                                              T("{actor} · {time}", {
                                                  actor:
                                                      note.actor_name ||
                                                      T(
                                                          "Staff account …{reference}",
                                                          {
                                                              reference:
                                                                  note.actor_id.slice(
                                                                      -8,
                                                                  ),
                                                          },
                                                      ),
                                                  time: new Date(
                                                      note.created_at,
                                                  ).toLocaleString(),
                                              }),
                                          ),
                                          node(
                                              "p",
                                              {
                                                  class: "text-break mb-0",
                                                  style: "white-space: pre-wrap",
                                              },
                                              note.content,
                                          ),
                                      ),
                                  ),
                              )
                            : node(
                                  "p",
                                  {},
                                  T("No staff notes have been recorded."),
                              ),
                    { state: context, current: guard.current, deny: guard.deny },
                );
            },
            "detail",
            Boolean(student?.id && can("sis:student:read")),
            student?.id ?? student?.student_id,
        );
    }
    function handoffFinder(id, guard) {
        const input = node('input', {
            class: 'form-control', type: 'text', autocomplete: 'off', autocapitalize: 'characters',
            spellcheck: 'false', maxlength: '26',
        });
        const submit = node('button', { class: 'btn btn-outline-primary', type: 'submit' },
            T('Find recorded handoff'));
        const result = node('div', { role: 'status', 'aria-atomic': 'true', class: 'text-break' });
        const form = node('form', { class: 'my-3', 'aria-label': T('Your recorded handoffs') },
            node('label', { class: 'form-label d-block' }, T('Handoff decision reference'), input),
            submit, result);
        let serial = 0;
        input.addEventListener('input', () => {
            serial++;
            submit.disabled = false;
            result.replaceChildren();
            input.removeAttribute('aria-invalid');
        });
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (!guard.current() || !form.isConnected || submit.disabled) return;
            const reference = input.value.trim().toUpperCase();
            if (!validId(reference)) {
                result.textContent = T('Enter the 26-character handoff decision reference.');
                input.setAttribute('aria-invalid', 'true');
                input.focus();
                return;
            }
            const turn = ++serial;
            const current = () => guard.current() && form.isConnected && turn === serial;
            submit.disabled = true;
            result.textContent = T('Checking this handoff…');
            try {
                const value = await request(`/sis/restrictions/${id}/handoff/find/`, 'POST', {
                    operation_id: reference, compare: true,
                });
                if (!current()) return;
                if (value?.id !== id || value.operation_id !== reference
                    || !validId(value.from_office_id) || !validId(value.to_office_id)
                    || value.from_office_id === value.to_office_id
                    || ![value.from_office, value.to_office].every(name =>
                        typeof name === 'string' && name.trim() && name.length <= 1000)
                    || value.current?.id !== id || !validId(value.current.office_id)
                    || typeof value.current.office_name !== 'string'
                    || !value.current.office_name.trim() || value.current.office_name.length > 1000
                    || typeof value.recorded_at !== 'string' || !Number.isFinite(Date.parse(value.recorded_at))) {
                    guard.deny();
                    return;
                }
                result.replaceChildren(
                    node('p', {}, T('Recorded handoff {reference}', { reference })),
                    node('p', {}, T('At the time of this decision, {from} handed the hold to {to}.', {
                        from: value.from_office, to: value.to_office,
                    })),
                    node('time', { datetime: value.recorded_at }, value.recorded_at),
                    node('p', {}, T('Current owning office: {office}', { office: value.current.office_name })),
                );
            } catch (error) {
                if (!guard.current() || !form.isConnected) return;
                if ([401, 403].includes(error.status)) return guard.deny();
                if (current()) result.textContent = error.status === 404
                    ? T('No matching handoff of yours was found for this hold.')
                    : T('The handoff could not be read. Try the same reference again.');
            } finally {
                if (current()) submit.disabled = false;
            }
        });
        return form;
    }
    function history(id, student) {
        return holdReads().open(
            id,
            student?.person_id,
            () => view(id, student),
            async (body, record, guard, context) => {
                const button = guard.button,
                    T = holdReads().T;
                body.replaceChildren(
                    node("h3", { class: "h5 text-break" }, record.code),
                );
                body.append(
                    node(
                        "p",
                        { class: "form-text" },
                        T(
                            "Earlier decisions remain unchanged. An observed record describes the setup found at that time; it does not identify when or by whom an older hold was placed.",
                        ),
                    ),
                    button(T("Back to restriction"), () => view(id, student)),
                );
                body.append(
                    node(
                        "p",
                        { class: "form-text" },
                        T(
                            "Accepted continuation pages retain their committed history cutoff. First history page starts current discovery.",
                        ),
                    ),
                );
                if (record.office_id && can('sis:restrictions:handoff')) {
                    body.append(handoffFinder(id, guard));
                }
                const pages = node('div');
                body.append(pages);
                await holdReads().page(
                    pages,
                    "history",
                    (cursor) =>
                        request(`/sis/restrictions/${id}/history/`, "POST", {
                            cursor,
                        }),
                    (rows) =>
                        rows.length
                            ? grid(
                                  [
                                      T("Decision"),
                                      T("Effective"),
                                      T("Starts"),
                                      T("Ends"),
                                      T("Office"),
                                      T("Recorded"),
                                  ],
                                  rows.map((row) => [
                                      {
                                          observed: T("Existing record observed"),
                                          placed: T("Hold placed"),
                                          ended: T("End date changed"),
                                          office_changed: T("Office handoff"),
                                      }[row.action],
                                      row.effective_on || T("Not recorded"),
                                      row.facts?.starts_on || T("—"),
                                      row.facts
                                          ? row.facts.ends_on || T("Open")
                                          : T("—"),
                                      row.action === "office_changed"
                                          ? T("{from} → {to}", {
                                                from: row.from_office,
                                                to: row.to_office,
                                            })
                                          : row.office_name || T("—"),
                                      new Date(row.recorded_at).toLocaleString(),
                                  ]),
                                  T("Retained hold decisions"),
                              )
                            : node(
                                  "p",
                                  {},
                                  T(
                                      "No changes for this hold on this page. Other holds share the person's history; use Next history page if available.",
                                  ),
                              ),
                    { state: context, current: guard.current, deny: guard.deny },
                );
            },
            "history",
            false,
            student?.id ?? student?.student_id,
        );
    }
    const editor = {
        node, request, task, openDrawer,
        invalidate: root => ui.invalidate?.(root, { retiredTitle: T('Hold details') }),
    };
    let routingEditor = null;
    function initialRouting(id, person, student) {
        routingEditor ??= window.createHoldInitialRouting(editor);
        return routingEditor.open(id, person, () => view(id, student), student.student_id);
    }
    let decisionEditor = null;
    function decision(kind, id, student, person) {
        decisionEditor ??= window.createRestrictionDecisionEditor(editor);
        return decisionEditor.open(kind, id, person, () => view(id, student), student.student_id);
    }
    let followUpEditor = null;
    function followUp(id, student) {
        followUpEditor ??= window.createRestrictionFollowUp(editor);
        return followUpEditor.open(id, () => view(id, student), student.student_id);
    }
    let handoffEditor = null;
    function handoff(id, student) {
        handoffEditor ??= window.createHoldHandoff(editor);
        return handoffEditor.open(id, () => view(id, student), student.student_id);
    }
    async function load({ returning = false } = {}) {
        const container = document.getElementById('hold-queue');
        queuePager?.dispose();
        queuePager = null;
        const turn = ++queueTurn;
        const root = node('section', { 'aria-label': T('Your office holds') });
        container.replaceChildren(root);
        let available = false;
        const current = () =>
            turn === queueTurn &&
            root.isConnected &&
            !root.closest('[hidden], [inert]');
        const heading = node('div', { class: 'd-flex flex-wrap gap-2 my-3' });
        heading.append(
            collectionButton(
                root,
                current,
                T('Place a hold'),
                () =>
                    placement().find(backToHolds, (id, person) =>
                        view(id, {
                            person_id: person.id,
                            given_name: person.given_name,
                            family_name: person.family_name,
                            institutional_id: person.institutional_id,
                        }),
                    ),
                'btn-primary',
            ),
        );
        if (can('admin:access:manage'))
            heading.append(
                collectionButton(
                    root,
                    current,
                    T('Offices & delegation'),
                    officeSetup,
                ),
            );
        root.append(
            node('h2', {}, T('Your office holds')),
            node(
                'p',
                { class: 'form-text' },
                T(
                    'Work within your delegated offices. Ending a hold retains its decisions and notes. Registration checks all offices independently.',
                ),
            ),
            heading,
        );
        const search = node('input', {
            type: 'search',
            class: 'form-control',
            maxlength: 160,
            'aria-label': T('Find office holds'),
            value: queueDraft.search,
        });
        const assigned = node(
            'select',
            { class: 'form-select', 'aria-label': T('Assignment filter') },
            ...[
                ['all', T('All office work')],
                ['mine', T('Assigned to me')],
                ['unassigned', T('Unassigned')],
            ].map(([value, label]) => node('option', { value }, label)),
        );
        assigned.value = queueDraft.assignment;
        const dueInput = node('input', {
            type: 'checkbox',
            class: 'form-check-input',
            id: 'holds-due',
            checked: queueDraft.due,
        });
        const dueField = node(
            'div',
            { class: 'form-check' },
            dueInput,
            node(
                'label',
                { for: 'holds-due', class: 'form-check-label' },
                T('Due today or earlier'),
            ),
        );
        const error = node('p', {
            id: 'hold-search-error',
            class: 'form-text',
            role: 'status',
            tabindex: '-1',
        });
        search.setAttribute('aria-describedby', error.id);
        const form = node(
            'form',
            { class: 'hold-queue-search mb-3', novalidate: true },
            node('label', { class: 'form-label' }, T('Find office holds'), search),
            node(
                'label',
                { class: 'form-label' },
                T('Assignment filter'),
                assigned,
            ),
            node(
                'div',
                { class: 'hold-queue-options' },
                dueField,
                node(
                    'button',
                    { type: 'submit', class: 'btn btn-outline-primary' },
                    T('Find holds'),
                ),
            ),
        );
        const help = node(
            'p',
            { class: 'form-text' },
            T(
                'Results use your last submitted filters. Select Find holds to apply changes.',
            ),
        );
        const results = node('div');
        root.append(form, error, help, results);
        if (!queueState)
            queueState = {
                filters: { search: '', assignment: 'all', due: false },
                hold: null,
                selected: null,
            };
        function denied() {
            if (!current()) return;
            queueState = null;
            queueDraft = { search: '', assignment: 'all', due: false };
            queueTurn++;
            const status = node(
                'p',
                { role: 'alert', tabindex: '-1', class: 'alert alert-warning' },
                T(
                    'Private office hold results and filters have been cleared. Reopen Holds & restrictions to check current access.',
                ),
            );
            root.replaceChildren(status);
            status.focus({ preventScroll: true });
        }
        function capture() {
            queueDraft = {
                search: search.value,
                assignment: assigned.value,
                due: dueInput.checked,
            };
        }
        form.addEventListener('input', () => {
            if (current()) capture();
        });
        form.addEventListener('change', () => {
            if (current()) capture();
        });
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            if (!current()) return;
            capture();
            const raw = queueDraft.search;
            if (
                [...raw].length > 80 ||
                /[\x00-\x1f\x7f]/.test(raw) ||
                !['all', 'mine', 'unassigned'].includes(assigned.value)
            ) {
                search.setAttribute('aria-invalid', 'true');
                error.setAttribute('role', 'alert');
                error.textContent = T(
                    'Use up to 80 search characters without control characters.',
                );
                error.focus({ preventScroll: true });
                return;
            }
            search.removeAttribute('aria-invalid');
            error.textContent = '';
            error.setAttribute('role', 'status');
            queueState = {
                filters: { ...queueDraft, search: raw.trim() },
                hold: null,
                selected: null,
            };
            task(render);
        });
        async function render() {
            if (!current()) return;
            queuePager?.dispose();
            queuePager = null;
            results.replaceChildren();
            const state = queueState,
                filters = { ...state.filters };
            const active = () => current() && queueState === state;
            available = false;
            heading.inert = true;
            const privacy = window.createStudentPrivacyChecks(ui, results, active);
            if (privacy) results.append(privacy.panel);
            const pages = node('div');
            results.append(pages);
            await holdReads().page(
                pages,
                'hold',
                (after) =>
                    request('/sis/restrictions/queue/', 'POST', {
                        ...filters,
                        after,
                    }),
                (rows, guard) => {
                    privacy?.clear();
                    return rows.length
                        ? grid(
                              [
                                  T('Person'),
                                  T('Institutional ID'),
                                  T('Hold'),
                                  T('Office'),
                                  T('Follow-up'),
                                  T('State'),
                                  T('Action'),
                              ],
                              rows.map((row) => {
                                  const review = guard.button(
                                      T('Review hold'),
                                      () => {
                                          state.selected = row.id;
                                          privacy?.clear();
                                          return view(row.id, {
                                              student_id: row.student_id,
                                              person_id: row.person_id,
                                              person_name: row.person_name,
                                              institutional_id:
                                                  row.institutional_id,
                                          });
                                      },
                                  );
                                  review.dataset.holdId = row.id;
                                  return [
                                      row.person_name ||
                                          T('Person name unavailable'),
                                      row.institutional_id || T('—'),
                                      row.code,
                                      row.office_name || T('Not assigned'),
                                      T('{assignee} · {date}', {
                                          assignee: row.assigned_user_id
                                              ? row.assignee_name ||
                                                T('Colleague name unavailable')
                                              : T('Unassigned'),
                                          date:
                                              row.follow_up_on || T('No date set'),
                                      }),
                                      badge(row.state),
                                      privacy && row.student_id
                                          ? node('div', { class: 'd-flex flex-wrap gap-2' }, review,
                                              privacy.button(row.student_id, [row.person_name, row.code].join(' · ')))
                                          : review,
                                  ];
                              }),
                              T('Office hold worklist'),
                          )
                        : node(
                              'p',
                              {},
                              T(
                                  'No holds match your current office access and search.',
                              ),
                          );
                },
                {
                    state,
                    current: active,
                    deny: denied,
                    attach: (pager) => {
                        queuePager = pager;
                    },
                    valid: (row) =>
                        holdReads().queueRow(row) &&
                        (filters.assignment !== 'unassigned' ||
                            row.assigned_user_id === null) &&
                        (!filters.due ||
                            (row.follow_up_on !== null &&
                                row.follow_up_on <= row.today)),
                    accepted: (content) => {
                        available = true;
                        heading.inert = false;
                        if (returning) {
                            returnFocus(
                                state,
                                content,
                                T(
                                    'The selected hold is not on this page under current filters and access.',
                                ),
                            );
                            returning = false;
                        }
                    },
                },
            );
            if (active()) heading.inert = !available;
        }
        await render();
    }
    let officeStudio = null;
    function officeSetup(origin = null) {
        officeStudio ??= window.createOfficeSetup({
            node,
            request,
            task,
            openDrawer,
            badge,
            recordSummary,
            actionMenu,
            reader: holdReads(),
        });
        return officeStudio.open(origin, backToHolds);
    }
    return { list, load, officeSetup };
};
