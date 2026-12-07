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
        flow,
        buildForm,
        formData,
        notify,
        showAudit,
        recordSummary,
        actionMenu,
    } = ui;
    const button = (label, callback, style = "btn-outline-primary", accessibleName = label) =>
        node(
            "button",
            {
                type: "button",
                class: `btn ${style}`,
                "aria-label": accessibleName,
                onclick: (event) => task(callback, event.currentTarget),
            },
            label,
        );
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
    async function pages(
        container,
        kind,
        fetchPage,
        render,
        { initial = null, remember = () => {}, onDenied = null } = {},
    ) {
        let after = initial?.after || "";
        let nextAfter = null;
        let serial = 0;
        let busy = false;
        let previousCursors = [...(initial?.trail || [])];
        const content = node("div");
        const status = node("p", {
            class: "form-text",
            role: "status",
            "aria-live": "polite",
            tabindex: "-1",
        });
        const readButton = (label, run) =>
            node(
                "button",
                {
                    type: "button",
                    class: "btn btn-outline-primary",
                    onclick: () => {
                        if (!busy) task(run);
                    },
                },
                label,
            );
        const previous = readButton(`Previous ${kind} page`, () => {
            return load(previousCursors.at(-1) || "", previousCursors.slice(0, -1), true);
        });
        const next = readButton(`Next ${kind} page`, () =>
            load(nextAfter, [...previousCursors, after], true),
        );
        const refresh = readButton(`Refresh ${kind} page`, () =>
            load(after, previousCursors, true),
        );
        previous.disabled = true;
        next.disabled = true;
        container.append(
            status,
            node(
                "nav",
                { class: "inline-actions mb-3", "aria-label": `${kind} pages` },
                previous,
                next,
                refresh,
            ),
            content,
        );
        function controls(pending) {
            busy = pending;
            previous.disabled = pending || !previousCursors.length;
            next.disabled = pending || !nextAfter;
            refresh.disabled = pending;
            content.inert = pending;
            content.setAttribute("aria-busy", String(pending));
        }
        async function load(
            candidateAfter = after,
            candidateTrail = previousCursors,
            focus = false,
        ) {
            const token = ++serial;
            controls(true);
            let result;
            try {
                result = await fetchPage(candidateAfter);
            } catch (error) {
                if (container.isConnected && token === serial) {
                    status.textContent =
                        "This page could not be refreshed. The previous page remains displayed. Try again.";
                    if (error.status === 403) {
                        content.replaceChildren();
                        nextAfter = null;
                        previousCursors = [];
                        status.textContent = "Access to this list is no longer available.";
                        onDenied?.();
                    }
                }
                throw error;
            } finally {
                if (container.isConnected && token === serial) controls(false);
            }
            if (!container.isConnected || token !== serial) return;
            after = candidateAfter;
            previousCursors = [...candidateTrail];
            nextAfter = result.next_after;
            remember({ after, trail: [...previousCursors] });
            previous.disabled = !previousCursors.length;
            next.disabled = !nextAfter;
            status.textContent = `${result.items.length} records on this page.${nextAfter ? " More are available." : ""}`;
            content.replaceChildren(render(result.items, result));
            if (focus) status.focus({ preventScroll: true });
        }
        await load();
    }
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
        placementEditor ??= window.createHoldPlacement({ node, request, task, openDrawer, officeSetup });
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
                    button(T("Review hold history"), () => history(id, student)),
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
                            () => handoff(id, student),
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
                            followUp(id, student),
                        ),
                    );
                }
                if (!record.office_id && can("admin:access:manage"))
                    actions.append(
                        button(T("Set owning office"), () =>
                            initialRouting(id, record.person_id, student),
                        ),
                    );
                if (record.state !== "ended" && record.office_id)
                    actions.append(
                        button(
                            T("End date"),
                            () => decision("end", id, student, record.person_id),
                            "btn-outline-primary",
                            T("Set or shorten end date"),
                        ),
                    );
                actions.prepend(
                    button(T("Add staff note"), () =>
                        decision("note", id, student, record.person_id),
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
        );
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
                await holdReads().page(
                    body,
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
        );
    }
    let routingEditor = null;
    function initialRouting(id, person, student) {
        routingEditor ??= window.createHoldInitialRouting({ node, request, task, openDrawer });
        return routingEditor.open(id, person, () => view(id, student));
    }
    let decisionEditor = null;
    function decision(kind, id, student, person) {
        decisionEditor ??= window.createRestrictionDecisionEditor({ node, request, task, openDrawer });
        return decisionEditor.open(kind, id, person, () => view(id, student));
    }
    let followUpEditor = null;
    function followUp(id, student) {
        followUpEditor ??= window.createRestrictionFollowUp({ node, request, task, openDrawer });
        return followUpEditor.open(id, () => view(id, student));
    }
    let handoffEditor = null;
    function handoff(id, student) {
        handoffEditor ??= window.createHoldHandoff({ node, request, task, openDrawer });
        return handoffEditor.open(id, () => view(id, student));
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
            await holdReads().page(
                results,
                'hold',
                (after) =>
                    request('/sis/restrictions/queue/', 'POST', {
                        ...filters,
                        after,
                    }),
                (rows, guard) =>
                    rows.length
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
                                          return view(row.id, {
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
                                      review,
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
                          ),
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
    async function personSearch(
        accountsOnly,
        title,
        choose,
        { back = null, backLabel = "Back to office delegates", context = "" } = {},
    ) {
        const body = openDrawer(title, accountsOnly ? "OFFICE DELEGATION" : "PLACE A HOLD");
        if (back) body.append(button(backLabel, back, "btn-link mb-3"));
        if (context) body.append(node("p", { class: "form-text" }, context));
        const search = node("input", {
            type: "search",
            class: "form-control",
            minlength: 2,
            maxlength: 80,
            required: true,
            "aria-label": accountsOnly ? "Find an enabled account" : "Find a person for a hold",
        });
        const form = node(
            "form",
            { class: "office-person-search mb-3" },
            search,
            node("button", { class: "btn btn-primary", type: "submit" }, "Search people"),
        );
        const results = node("div"),
            status = node(
                "p",
                { class: "form-text", role: "status" },
                "Enter at least two characters of a name or institutional ID.",
            );
        body.append(form, status, results);
        let serial = 0;
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!form.reportValidity()) return;
                const token = ++serial;
                results.inert = true;
                let result;
                try {
                    result = await request(
                        `/sis/offices/${accountsOnly ? "accounts" : "people"}/`,
                        "POST",
                        { search: search.value.trim() },
                    );
                } catch (error) {
                    if (body.isConnected && token === serial && error.status === 403) {
                        results.replaceChildren();
                        status.textContent = "Access to this search is no longer available.";
                    }
                    throw error;
                } finally {
                    if (body.isConnected && token === serial) results.inert = false;
                }
                if (!body.isConnected || token !== serial) return;
                status.textContent = `${result.items.length} matches. Up to 25 are shown; narrow your search to find another person.`;
                results.replaceChildren(
                    ...result.items.map((person) =>
                        node(
                            "div",
                            { class: "office-person-match" },
                            button(
                                `${person.given_name} ${person.family_name}${person.institutional_id ? ` · ${person.institutional_id}` : ""}`,
                                () => choose(person, body),
                            ),
                        ),
                    ),
                );
            }, form.querySelector("button"));
        });
        search.focus();
    }
    async function officeSetup(origin = null) {
        const back = () => officeSetup(origin);
        const body = openDrawer("Offices & delegation", "WORK SCOPE", { record: null });
        const returnButton = button(
            origin?.label || "Back to holds",
            origin?.run ||
                (async () => {
                    ui.closeDrawer();
                    await load();
                }),
            "btn-link mb-3",
        );
        const status = node("p", { role: "status" }, "Loading offices…");
        body.append(returnButton, status);
        let result;
        try {
            result = await request("/sis/offices/", "POST", {});
        } catch (error) {
            if (body.isConnected)
                status.textContent =
                    error.status === 403
                        ? "Office setup access is no longer available."
                        : "Office setup could not be loaded. Return to the workspace and try again.";
            throw error;
        }
        if (!body.isConnected) return;
        body.replaceChildren(returnButton);
        body.append(
            node(
                "p",
                { class: "form-text" },
                "Office delegation narrows access. Staff also need the separate hold-management permission through Roles & access. It does not grant registration, grades, finance or general student-record access.",
            ),
        );
        if (result.can_administer) body.append(button("Add office", () => officeForm(null, back)));
        body.append(
            node(
                "p",
                { class: "form-text mt-3", role: "status" },
                `${result.items.length} offices.`,
            ),
        );
        const cards = node("ul", {
            class: "office-record-list",
            "aria-label": "Institution offices",
        });
        for (const row of result.items) {
            const actions = node("div", { class: "inline-actions office-record-actions" });
            if (result.can_administer)
                actions.append(
                    button("Manage delegates", () => delegates(row.id, { offices: back })),
                    actionMenu(
                        "Office actions",
                        [button("Edit office", () => officeForm(row, back))],
                        { context: `Office actions for ${row.name}` },
                    ),
                );
            cards.append(
                node(
                    "li",
                    { class: "office-record-card" },
                    node(
                        "div",
                        { class: "office-record-heading" },
                        node("h3", {}, row.name),
                        badge(Number(row.active) === 1 ? "Active" : "Retired"),
                    ),
                    node("p", { class: "form-text" }, row.code),
                    actions,
                ),
            );
        }
        body.append(
            result.items.length
                ? cards
                : node(
                      "p",
                      {},
                      "No offices have been added. Add an office before configuring delegation.",
                  ),
        );
    }
    async function officeForm(row = null, back = officeSetup) {
        const loading = openDrawer(row ? "Edit office" : "Add office", "OFFICE SETUP");
        loading.append(node("p", { role: "status" }, "Preparing office details…"));
        const operation = row ? null : await request("/sis/ui/operation-id/");
        if (!loading.isConnected) return;
        await flow(
            row ? "Save office" : "Create office",
            [
                ["code", "Office code"],
                ["name", "Office name"],
                ["active", "Active office", "checkbox"],
            ],
            `/sis/offices/${row?.id || operation.id}/save/`,
            (data) => ({ ...data, revision: row ? Number(row.revision) : -1 }),
            back,
            row ? { ...row, active: Number(row.active) === 1 } : { active: true },
            "Retirement prevents delegated work and new holds. Existing holds keep their registration effects and remain available to authorized administrators. No records are deleted.",
            { backLabel: "Back to offices" },
        );
    }
    async function delegates(officeId, { initial = null, offices = officeSetup } = {}) {
        let state = initial;
        let officeName = "";
        const back = () => delegates(officeId, { initial: state, offices });
        const body = openDrawer("Office delegates", "DATED ACCESS", {
            record: { key: `office:${officeId}`, label: "Office delegates", run: back },
        });
        const officeLabel = node("div", { class: "office-delegation-context" });
        body.append(
            button("Back to offices", offices, "btn-link mb-3"),
            officeLabel,
            node(
                "p",
                { class: "form-text" },
                "Delegation limits which office holds a staff member may work with. It adds no roles or permissions. Enabled delegates still need hold-management permission and an eligible date range.",
            ),
            button("Add delegate", () =>
                personSearch(
                    true,
                    "Choose a delegate",
                    async (person, searchBody) => {
                        const context = await request(
                            `/sis/offices/${officeId}/delegates/`,
                            "POST",
                            {},
                        );
                        if (!searchBody.isConnected) return;
                        await delegationForm(
                            officeId,
                            {
                                user_id: person.owner_user_id,
                                first_name: person.given_name,
                                last_name: person.family_name,
                                starts_on: context.today,
                                active: true,
                                revision: -1,
                            },
                            back,
                            context.office,
                        );
                    },
                    { back, context: officeName },
                ),
            ),
        );
        await pages(
            body,
            "delegate",
            async (after) => {
                const result = await request(`/sis/offices/${officeId}/delegates/`, "POST", {
                    after,
                });
                return result;
            },
            (rows, result) => {
                officeName = result.office.name;
                officeLabel.replaceChildren(
                    node("h3", {}, result.office.name),
                    node(
                        "p",
                        { class: "form-text mb-0" },
                        `${result.office.code} · ${Number(result.office.active) === 1 ? "Active office" : "Retired office"}`,
                    ),
                );
                return rows.length
                    ? node(
                          "ul",
                          { class: "office-record-list", "aria-label": "Office delegates" },
                          ...rows.map((row) =>
                              node(
                                  "li",
                                  { class: "office-record-card" },
                                  node(
                                      "div",
                                      { class: "office-record-heading" },
                                      node("h3", {}, `${row.first_name} ${row.last_name}`),
                                      badge(Number(row.active) === 1 ? "Enabled" : "Disabled"),
                                  ),
                                  recordSummary([
                                      ["Starts", row.starts_on],
                                      ["Ends (inclusive)", row.ends_on || "Open-ended"],
                                  ]),
                                  node(
                                      "div",
                                      { class: "inline-actions office-record-actions" },
                                      button("Edit delegation", () =>
                                          delegationForm(officeId, row, back, result.office),
                                      ),
                                  ),
                              ),
                          ),
                      )
                    : node("p", {}, "No delegates have been added.");
            },
            {
                initial,
                remember: (value) => {
                    state = value;
                },
                onDenied: () => {
                    body.replaceChildren(
                        button("Back to offices", offices, "btn-link mb-3"),
                        node(
                            "p",
                            { role: "status" },
                            "Office delegation access is no longer available.",
                        ),
                    );
                },
            },
        );
    }
    async function delegationForm(officeId, row, back, office) {
        const form = await flow(
            "Save office delegation",
            [
                ["starts_on", "Delegation starts", "date"],
                ["ends_on", "Delegation ends", "date", "", false],
                ["active", "Enable this delegation", "checkbox"],
            ],
            `/sis/offices/${officeId}/delegates/save/`,
            (data) => ({
                ...data,
                user_id: row.user_id,
                revision: Number(row.revision),
            }),
            back,
            { ...row, active: row.active === true || Number(row.active) === 1 },
            `${row.first_name} ${row.last_name} · ${office.name}. Both dates are inclusive and follow the institution calendar. Disable access to revoke it now. This does not add roles or permissions; each action still checks current authority.`,
            { backLabel: "Back to office delegates" },
        );
        const dates = () => {
            form.elements.ends_on.min = form.elements.starts_on.value;
        };
        form.elements.starts_on.addEventListener("input", dates);
        dates();
    }
    return { list, load, officeSetup };
};
