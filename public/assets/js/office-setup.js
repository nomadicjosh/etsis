/* Office access remains audited CRUD. Current reads never become historical save receipts. */
window.createOfficeSetup = function (ui) {
    'use strict';
    const {
        node,
        request,
        task,
        openDrawer,
        badge,
        recordSummary,
        actionMenu,
        reader,
    } = ui;
    const labels = JSON.parse(
        document.getElementById('office-setup-labels').textContent,
    );
    const T = (message, values = {}) =>
        (labels[message] || message).replace(/\{([a-z_]+)\}/g, (_, key) =>
            String(values[key] ?? ''),
        );
    const trim = (value) => value.replace(/^ +| +$/g, '');
    const id = (value) =>
        typeof value === 'string' &&
        /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = (value, max) =>
        typeof value === 'string' &&
        value.trim() !== '' &&
        [...value].length <= max &&
        !/[\x00-\x1f\x7f]/.test(value);
    const date = (value) =>
        typeof value === 'string' &&
        /^\d{4}-\d{2}-\d{2}$/.test(value) &&
        Number.isFinite(Date.parse(value)) &&
        new Date(value).toISOString().slice(0, 10) === value;
    const flag = (value) => [0, 1, '0', '1', true, false].includes(value);
    const revision = (value) =>
        (Number.isSafeInteger(value) ||
            (typeof value === 'string' && /^(?:0|[1-9]\d*)$/.test(value))) &&
        Number(value) >= 0 &&
        Number(value) <= 1000000000;
    const office = (value) =>
        value &&
        id(value.id) &&
        text(value.code, 22) &&
        /^[A-Z0-9][A-Z0-9._/-]{0,21}$/.test(value.code) &&
        text(value.name, 120) &&
        flag(value.active) &&
        revision(value.revision);
    const delegation = (value, officeId) =>
        value &&
        id(value.id) &&
        value.office_id === officeId &&
        id(value.user_id) &&
        date(value.starts_on) &&
        (value.ends_on === null ||
            (date(value.ends_on) && value.ends_on >= value.starts_on)) &&
        flag(value.active) &&
        revision(value.revision);
    const choices = (value) =>
        value &&
        typeof value.can_administer === 'boolean' &&
        date(value.today) &&
        Array.isArray(value.items) &&
        value.items.length <= 100 &&
        value.items.every(office) &&
        new Set(value.items.map((row) => row.id)).size === value.items.length;
    const person = (value) =>
        value &&
        id(value.id) &&
        id(value.owner_user_id) &&
        text(value.given_name, 2000) &&
        text(value.family_name, 2000) &&
        (value.institutional_id === null || text(value.institutional_id, 2000));
    const actions = (...controls) =>
        node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    const pages = new Map();
    let session = null,
        origin = null,
        exit = null,
        selectedOffice = null;
    function clear() {
        pages.clear();
        selectedOffice = null;
    }
    window.addEventListener('pagehide', clear);
    document
        .getElementById('record-drawer')
        .addEventListener('hidden.bs.offcanvas', () => {
            if (
                !document
                    .getElementById('record-drawer')
                    .matches('.show, .showing')
            )
                clear();
        });
    function start(title, eyebrow, backLabel, back, run) {
        if (session && !session.beforeLeave()) return;
        session?.dispose();
        session = window.createRegistrationChangeSession(
            {
                node,
                request,
                task: (run) => task(run),
                open: () =>
                    openDrawer(title, eyebrow, {
                        record: null,
                        skipPrivacy: true,
                    }),
                onDenied: () => {
                    clear();
                    document.getElementById('drawer-title').textContent = title;
                    const control = node(
                        'button',
                        { type: 'button', class: 'btn btn-outline-primary' },
                        backLabel,
                    );
                    const deniedRoot = session.root;
                    control.addEventListener('click', () => {
                        if (
                            deniedRoot.isConnected &&
                            control.isConnected &&
                            window.privateWorkflowActive(control)
                        )
                            task(back);
                    });
                    session.root.append(control);
                },
            },
            title,
        );
        const s = session;
        s.begin(() => run(s));
        return s;
    }
    const button = (s, turn, label, run) =>
        s.button(label, () => {
            if (s.current(turn)) return run();
        });
    const leave = (s, run) => {
        if (s.beforeLeave()) {
            s.dispose();
            return run();
        }
    };
    const name = (row) =>
        [row.first_name, row.last_name].filter(Boolean).join(' ') ||
        T('Account …{reference}', { reference: row.user_id.slice(-8) });
    function library() {
        const backLabel = origin?.label || T('Back to holds'),
            back = origin?.run || exit;
        return start(
            T('Offices & delegation'),
            T('WORK SCOPE'),
            backLabel,
            back,
            async (s) => {
                async function read() {
                    const turn = s.next();
                    if (turn === null || !s.live()) return;
                    const retry = button(s, turn, T('Retry office list'), read);
                    retry.disabled = true;
                    s.root.replaceChildren(
                        s.status,
                        actions(
                            retry,
                            button(s, turn, backLabel, () => leave(s, back)),
                        ),
                    );
                    s.announce(T('Reading current offices…'));
                    s.status.focus({ preventScroll: true });
                    try {
                        const result = await request(
                            '/sis/offices/',
                            'POST',
                            {},
                        );
                        if (!s.current(turn)) return;
                        if (!choices(result)) {
                            s.deny();
                            return;
                        }
                        const refresh = button(
                                s,
                                turn,
                                T('Refresh offices'),
                                read,
                            ),
                            cards = node('ul', {
                                class: 'office-record-list',
                                'aria-label': T('Institution offices'),
                            });
                        let focus = null;
                        for (const row of result.items) {
                            const controls = node('div', {
                                class: 'inline-actions office-record-actions',
                            });
                            if (result.can_administer) {
                                const manage = button(
                                    s,
                                    turn,
                                    T('Manage delegates'),
                                    () => {
                                        selectedOffice = row.id;
                                        return delegates(row.id);
                                    },
                                );
                                if (selectedOffice === row.id) focus = manage;
                                controls.append(
                                    manage,
                                    actionMenu(
                                        T('Office actions'),
                                        [
                                            button(
                                                s,
                                                turn,
                                                T('Edit office'),
                                                () => {
                                                    selectedOffice = row.id;
                                                    return edit(
                                                        'office',
                                                        row.id,
                                                        null,
                                                        row,
                                                    );
                                                },
                                            ),
                                        ],
                                        {
                                            context: T(
                                                'Office actions for {name}',
                                                { name: row.name },
                                            ),
                                        },
                                    ),
                                );
                            }
                            cards.append(
                                node(
                                    'li',
                                    { class: 'office-record-card' },
                                    node(
                                        'div',
                                        { class: 'office-record-heading' },
                                        node('h3', {}, row.name),
                                        badge(
                                            Number(row.active)
                                                ? T('Active')
                                                : T('Retired'),
                                        ),
                                    ),
                                    node('p', { class: 'form-text' }, row.code),
                                    controls,
                                ),
                            );
                        }
                        s.root.replaceChildren(
                            s.status,
                            actions(
                                button(s, turn, backLabel, () =>
                                    leave(s, back),
                                ),
                                refresh,
                                ...(result.can_administer
                                    ? [
                                          button(s, turn, T('Add office'), () =>
                                              edit('office'),
                                          ),
                                      ]
                                    : []),
                            ),
                            node(
                                'p',
                                { class: 'form-text' },
                                T(
                                    'Office delegation narrows access. Staff also need the separate hold-management permission through Roles & access. It does not grant registration, grades, finance or general student-record access.',
                                ),
                            ),
                            result.items.length
                                ? cards
                                : node(
                                      'p',
                                      {},
                                      T(
                                          'No offices have been added. Add an office before configuring delegation.',
                                      ),
                                  ),
                        );
                        s.announce(
                            T('Offices: {count}.', {
                                count: result.items.length,
                            }),
                        );
                        if (focus) {
                            selectedOffice = null;
                            focus.focus({ preventScroll: true });
                        }
                    } catch (error) {
                        if (!s.current(turn)) return;
                        if ([401, 403, 404].includes(error.status)) s.deny();
                        else
                            s.announce(
                                T(
                                    'Offices could not be read. Retry this read; no configuration was saved.',
                                ),
                                true,
                            );
                    } finally {
                        if (s.current(turn)) retry.disabled = false;
                    }
                }
                await read();
            },
        );
    }
    function delegates(officeId) {
        return start(
            T('Office delegates'),
            T('DATED ACCESS'),
            T('Back to offices'),
            library,
            async (s) => {
                const turn = s.next();
                if (turn === null || !s.live()) return;
                let currentOffice = null;
                const state = pages.get(officeId) || { delegate: null };
                pages.set(officeId, state);
                const label = node('div', {
                    class: 'office-delegation-context',
                });
                const add = button(
                    s,
                    turn,
                    T('Add delegate'),
                    () => currentOffice && search(officeId, currentOffice),
                );
                add.disabled = true;
                s.root.replaceChildren(
                    actions(
                        button(s, turn, T('Back to offices'), () =>
                            leave(s, library),
                        ),
                        add,
                    ),
                    label,
                    node(
                        'p',
                        { class: 'form-text' },
                        T(
                            'Delegation limits which office holds a staff member may work with. It adds no roles or permissions. Enabled delegates still need hold-management permission and an eligible date range.',
                        ),
                    ),
                );
                await reader.page(
                    s.root,
                    'delegate',
                    (after) =>
                        request(`/sis/offices/${officeId}/delegates/`, 'POST', {
                            after,
                        }),
                    (rows, guard, result) => {
                        currentOffice = result.office;
                        label.replaceChildren(
                            node('h3', {}, currentOffice.name),
                            node(
                                'p',
                                { class: 'form-text' },
                                T('{code} · {state}', {
                                    code: currentOffice.code,
                                    state: Number(currentOffice.active)
                                        ? T('Active office')
                                        : T('Retired office'),
                                }),
                            ),
                        );
                        return rows.length
                            ? node(
                                  'ul',
                                  {
                                      class: 'office-record-list',
                                      'aria-label': T('Office delegates'),
                                  },
                                  ...rows.map((row) =>
                                      node(
                                          'li',
                                          { class: 'office-record-card' },
                                          node(
                                              'div',
                                              {
                                                  class: 'office-record-heading',
                                              },
                                              node('h3', {}, name(row)),
                                              badge(
                                                  Number(row.active)
                                                      ? T('Enabled')
                                                      : T('Disabled'),
                                              ),
                                          ),
                                          recordSummary([
                                              [T('Starts'), row.starts_on],
                                              [
                                                  T('Ends (inclusive)'),
                                                  row.ends_on ||
                                                      T('Open-ended'),
                                              ],
                                          ]),
                                          actions(
                                              guard.button(
                                                  T('Edit delegation'),
                                                  () =>
                                                      edit(
                                                          'delegate',
                                                          officeId,
                                                          row.user_id,
                                                          row,
                                                          name(row),
                                                      ),
                                              ),
                                          ),
                                      ),
                                  ),
                              )
                            : node('p', {}, T('No delegates have been added.'));
                    },
                    {
                        state,
                        current: () => s.current(turn),
                        deny: () => s.deny(),
                        order: 'asc',
                        valid: (row) =>
                            delegation(row, officeId) &&
                            typeof row.first_name === 'string' &&
                            typeof row.last_name === 'string' &&
                            [...row.first_name, ...row.last_name].length <=
                                4000,
                        validPage: (data) =>
                            office(data.office) &&
                            data.office.id === officeId &&
                            date(data.today) &&
                            new Set(data.items.map((row) => row?.user_id))
                                .size === data.items.length,
                        accepted: () => {
                            add.disabled = false;
                        },
                    },
                );
            },
        );
    }
    function search(officeId, context) {
        return start(
            T('Choose a delegate'),
            T('OFFICE DELEGATION'),
            T('Back to office delegates'),
            () => delegates(officeId),
            (s) => {
                const turn = s.next();
                if (turn === null || !s.live()) return;
                let serial = 0,
                    failed = null;
                const input = node('input', {
                    type: 'search',
                    id: 'office-account-search',
                    class: 'form-control',
                    maxlength: 160,
                });
                const status = node(
                    'p',
                    {
                        role: 'status',
                        'aria-live': 'polite',
                        tabindex: '-1',
                        class: 'form-text text-break',
                    },
                    T(
                        'Enter at least two characters of a name or institutional ID.',
                    ),
                );
                const matches = node('div'),
                    retry = button(
                        s,
                        turn,
                        T('Retry account search'),
                        () => failed !== null && find(failed),
                    );
                retry.hidden = true;
                input.setAttribute(
                    'aria-describedby',
                    'office-account-search-status',
                );
                status.id = 'office-account-search-status';
                const form = node(
                    'form',
                    { class: 'record-form', novalidate: true },
                    node(
                        'label',
                        { for: input.id, class: 'form-label' },
                        T('Find an enabled account'),
                    ),
                    input,
                    node(
                        'button',
                        { type: 'submit', class: 'btn btn-primary' },
                        T('Search people'),
                    ),
                );
                s.root.replaceChildren(
                    s.status,
                    button(s, turn, T('Back to office delegates'), () =>
                        leave(s, () => delegates(officeId)),
                    ),
                    node('h3', { class: 'h5 text-break' }, context.name),
                    form,
                    status,
                    actions(retry),
                    matches,
                );
                async function find(raw) {
                    if (!s.current(turn)) return;
                    const query = trim(raw);
                    if (
                        [...raw].length > 80 ||
                        [...query].length < 2 ||
                        /[\x00-\x1f\x7f]/.test(raw)
                    ) {
                        input.setAttribute('aria-invalid', 'true');
                        status.textContent = T(
                            'Enter two to eighty search characters without control characters.',
                        );
                        status.setAttribute('role', 'alert');
                        status.focus();
                        return;
                    }
                    input.removeAttribute('aria-invalid');
                    const token = ++serial;
                    failed = null;
                    retry.hidden = true;
                    matches.inert = true;
                    status.textContent = T('Reading enabled account matches…');
                    try {
                        const result = await request(
                            '/sis/offices/accounts/',
                            'POST',
                            { search: query },
                        );
                        if (!s.current(turn) || token !== serial) return;
                        if (
                            !result ||
                            !Array.isArray(result.items) ||
                            result.items.length > 25 ||
                            !result.items.every(person) ||
                            new Set(result.items.map((row) => row.id)).size !==
                                result.items.length ||
                            new Set(
                                result.items.map((row) => row.owner_user_id),
                            ).size !== result.items.length
                        ) {
                            s.deny();
                            return;
                        }
                        matches.replaceChildren(
                            ...result.items.map((row) =>
                                button(
                                    s,
                                    turn,
                                    T('{name}{reference}', {
                                        name: `${row.given_name} ${row.family_name}`,
                                        reference: row.institutional_id
                                            ? ` · ${row.institutional_id}`
                                            : '',
                                    }),
                                    () => {
                                        if (token === serial)
                                            return edit(
                                                'delegate',
                                                officeId,
                                                row.owner_user_id,
                                                null,
                                                `${row.given_name} ${row.family_name}`,
                                            );
                                    },
                                ),
                            ),
                        );
                        status.setAttribute('role', 'status');
                        status.textContent = T(
                            'Matches: {count}. Up to 25 are shown; refine the search to find another account.',
                            { count: result.items.length },
                        );
                    } catch (error) {
                        if (!s.current(turn) || token !== serial) return;
                        if ([401, 403, 404].includes(error.status)) s.deny();
                        else {
                            failed = raw;
                            retry.hidden = false;
                            status.setAttribute('role', 'alert');
                            status.textContent = T(
                                'Accounts could not be read. Retry the same search; no delegation was saved.',
                            );
                            status.focus();
                        }
                    } finally {
                        if (s.current(turn) && token === serial)
                            matches.inert = false;
                    }
                }
                input.addEventListener('input', () => {
                    if (!s.current(turn) || !input.isConnected) return;
                    serial++;
                    failed = null;
                    retry.hidden = true;
                    matches.replaceChildren();
                    matches.inert = false;
                    status.setAttribute('role', 'status');
                    status.textContent = T(
                        'Search changed. Search people to read current matches.',
                    );
                });
                form.addEventListener('submit', (event) => {
                    event.preventDefault();
                    if (s.current(turn) && form.isConnected)
                        task(() => find(input.value));
                });
                input.focus({ preventScroll: true });
            },
        );
    }
    function edit(
        kind,
        officeId = null,
        user = null,
        seed = null,
        accountName = '',
    ) {
        const isOffice = kind === 'office',
            creating = isOffice && !officeId;
        const back = isOffice ? library : () => delegates(officeId),
            backLabel = isOffice
                ? T('Back to offices')
                : T('Back to office delegates');
        let draft = isOffice
            ? {
                  code: seed?.code || '',
                  name: seed?.name || '',
                  active: seed ? Boolean(Number(seed.active)) : true,
              }
            : {
                  starts_on: seed?.starts_on || '',
                  ends_on: seed?.ends_on || '',
                  active: seed ? Boolean(Number(seed.active)) : true,
              };
        let source = null,
            needsRead = false,
            ack = null,
            saving = false,
            touched = false;
        const from = (row) =>
            isOffice
                ? {
                      code: row.code,
                      name: row.name,
                      active: Boolean(Number(row.active)),
                  }
                : {
                      starts_on: row.starts_on,
                      ends_on: row.ends_on || '',
                      active: Boolean(Number(row.active)),
                  };
        const facts = () =>
            isOffice
                ? {
                      code: trim(draft.code).toUpperCase(),
                      name: trim(draft.name),
                      active: draft.active,
                  }
                : {
                      starts_on: draft.starts_on,
                      ends_on: draft.ends_on || null,
                      active: draft.active,
                  };
        const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
        const sourceFacts = (value) =>
            value.row
                ? isOffice
                    ? from(value.row)
                    : {
                          starts_on: value.row.starts_on,
                          ends_on: value.row.ends_on,
                          active: Boolean(Number(value.row.active)),
                      }
                : null;
        const sourceRevision = (value) =>
            value.row ? Number(value.row.revision) : -1;
        const description = (value) =>
            recordSummary(
                isOffice
                    ? [
                          [T('Office code'), value?.code || T('Not recorded')],
                          [T('Office name'), value?.name || T('Not recorded')],
                          [
                              T('Active office'),
                              value
                                  ? value.active
                                      ? T('Yes')
                                      : T('No')
                                  : T('Not recorded'),
                          ],
                      ]
                    : [
                          [
                              T('Delegation starts'),
                              value?.starts_on || T('Not recorded'),
                          ],
                          [
                              T('Delegation ends'),
                              value?.ends_on || T('Open-ended'),
                          ],
                          [
                              T('Enabled setting'),
                              value
                                  ? value.active
                                      ? T('Yes')
                                      : T('No')
                                  : T('Not recorded'),
                          ],
                      ],
            );
        const acknowledgement = () =>
            ack
                ? [
                      node(
                          'section',
                          {
                              'aria-label': T('Acknowledged configuration'),
                              class: 'border rounded bg-white p-3 my-3',
                          },
                          node(
                              'h3',
                              { class: 'h5' },
                              isOffice
                                  ? T('Office saved.')
                                  : T('Office delegation saved.'),
                          ),
                          description(ack.facts),
                          node(
                              'p',
                              { class: 'form-text' },
                              T(
                                  'This acknowledgement applies to the submitted save. Current access configuration is read separately.',
                              ),
                          ),
                      ),
                  ]
                : [];
        return start(
            isOffice
                ? creating
                    ? T('Add office')
                    : T('Edit office')
                : T('Save office delegation'),
            T('ACCESS CONFIGURATION'),
            backLabel,
            back,
            async (s) => {
                async function read(compare = false) {
                    if (compare) needsRead = true;
                    const turn = s.next();
                    if (turn === null || !s.live()) return;
                    const retry = button(
                        s,
                        turn,
                        T('Retry configuration read'),
                        () => read(compare),
                    );
                    retry.disabled = true;
                    s.root.replaceChildren(
                        s.status,
                        ...acknowledgement(),
                        actions(
                            retry,
                            ...(source
                                ? [
                                      button(
                                          s,
                                          turn,
                                          T('Resume configuration draft'),
                                          draw,
                                      ),
                                  ]
                                : []),
                            button(s, turn, backLabel, () => leave(s, back)),
                        ),
                    );
                    s.announce(T('Reading current access configuration…'));
                    s.status.focus({ preventScroll: true });
                    try {
                        let current;
                        if (isOffice) {
                            const result = await request(
                                '/sis/offices/',
                                'POST',
                                {},
                            );
                            if (!s.current(turn)) return;
                            if (!choices(result) || !result.can_administer) {
                                s.deny();
                                return;
                            }
                            if (!officeId) {
                                const operation = await request(
                                    '/sis/ui/operation-id/',
                                );
                                if (!s.current(turn)) return;
                                if (!id(operation?.id)) {
                                    s.deny();
                                    return;
                                }
                                officeId = operation.id;
                            }
                            current = {
                                row:
                                    result.items.find(
                                        (row) => row.id === officeId,
                                    ) || null,
                                today: result.today,
                            };
                            if (!creating && !current.row) {
                                s.deny();
                                return;
                            }
                        } else {
                            const result = await request(
                                `/sis/offices/${officeId}/delegates/${user}/`,
                                'POST',
                                {},
                            );
                            if (!s.current(turn)) return;
                            if (
                                !result ||
                                !office(result.office) ||
                                result.office.id !== officeId ||
                                result.user_id !== user ||
                                typeof result.user_enabled !== 'boolean' ||
                                !date(result.today) ||
                                !(
                                    result.delegation === null ||
                                    (delegation(result.delegation, officeId) &&
                                        result.delegation.user_id === user)
                                )
                            ) {
                                s.deny();
                                return;
                            }
                            current = {
                                row: result.delegation,
                                office: result.office,
                                user_enabled: result.user_enabled,
                                today: result.today,
                            };
                        }
                        if (
                            source &&
                            (sourceRevision(current) < sourceRevision(source) ||
                                (sourceRevision(current) ===
                                    sourceRevision(source) &&
                                    !same(
                                        sourceFacts(current),
                                        sourceFacts(source),
                                    )))
                        ) {
                            s.deny();
                            return;
                        }
                        if (ack) {
                            if (
                                same(ack.facts, sourceFacts(current)) &&
                                sourceRevision(current) === ack.revision + 1
                            ) {
                                selectedOffice = officeId;
                                return leave(s, back);
                            }
                            return comparison(current);
                        }
                        if (
                            compare ||
                            (seed &&
                                source === null &&
                                Number(seed.revision) !==
                                    sourceRevision(current))
                        )
                            return comparison(current);
                        if (!source && !touched) {
                            if (current.row) draft = from(current.row);
                            else if (!isOffice) draft.starts_on = current.today;
                        }
                        source = current;
                        needsRead = false;
                        draw();
                    } catch (error) {
                        if (!s.current(turn)) return;
                        if ([401, 403, 404].includes(error.status)) s.deny();
                        else
                            s.announce(
                                T(
                                    'Configuration could not be read. Retry this read; the draft and any acknowledgement are retained.',
                                ),
                                true,
                            );
                    } finally {
                        if (s.current(turn)) retry.disabled = false;
                    }
                }
                function comparison(current) {
                    const turn = s.next();
                    if (turn === null || !s.live()) return;
                    needsRead = true;
                    s.root.replaceChildren(
                        s.status,
                        ...acknowledgement(),
                        node(
                            'section',
                            {
                                'aria-label': T('Current access configuration'),
                                class: 'border rounded p-3 my-3',
                            },
                            node(
                                'h3',
                                { class: 'h5' },
                                T('Current access configuration'),
                            ),
                            description(sourceFacts(current)),
                        ),
                        node(
                            'section',
                            {
                                'aria-label': T('Your configuration proposal'),
                                class: 'border rounded p-3 my-3',
                            },
                            node(
                                'h3',
                                { class: 'h5' },
                                T('Your configuration proposal'),
                            ),
                            description(facts()),
                        ),
                        node(
                            'p',
                            { class: 'form-text' },
                            T(
                                'A current read does not identify which request changed this configuration. Matching values are not an original-save acknowledgement.',
                            ),
                        ),
                        actions(
                            button(
                                s,
                                turn,
                                T('Use current source and keep my draft'),
                                () => {
                                    source = current;
                                    needsRead = false;
                                    draw();
                                },
                            ),
                            ...(current.row
                                ? [
                                      button(
                                          s,
                                          turn,
                                          T('Use current configuration'),
                                          () => {
                                              source = current;
                                              draft = from(current.row);
                                              needsRead = false;
                                              ack = null;
                                              draw();
                                          },
                                      ),
                                  ]
                                : []),
                            button(
                                s,
                                turn,
                                T('Resume configuration draft'),
                                draw,
                            ),
                            button(s, turn, backLabel, () => leave(s, back)),
                        ),
                    );
                    s.announce(
                        T(
                            'Review current configuration before another save. No save was submitted by this comparison.',
                        ),
                        true,
                    );
                }
                function draw() {
                    const turn = s.next();
                    if (turn === null || !s.live()) return;
                    const form = node('form', {
                        class: 'record-form',
                        novalidate: true,
                    });
                    const fields = {};
                    const definitions = isOffice
                        ? [
                              ['code', T('Office code'), 'text', 44],
                              ['name', T('Office name'), 'text', 240],
                              ['active', T('Active office'), 'checkbox'],
                          ]
                        : [
                              ['starts_on', T('Delegation starts'), 'date'],
                              ['ends_on', T('Delegation ends'), 'date'],
                              [
                                  'active',
                                  T('Enable this delegation'),
                                  'checkbox',
                              ],
                          ];
                    for (const [key, label, type, max] of definitions) {
                        const input = node('input', {
                            id: `office-configuration-${key}`,
                            name: key,
                            type,
                            class:
                                type === 'checkbox'
                                    ? 'form-check-input'
                                    : 'form-control',
                            ...(type === 'checkbox'
                                ? { checked: draft[key] }
                                : { value: draft[key] }),
                            ...(max ? { maxlength: max } : {}),
                        });
                        fields[key] = input;
                        if (type === 'checkbox')
                            form.append(
                                node(
                                    'div',
                                    { class: 'form-check' },
                                    input,
                                    node(
                                        'label',
                                        {
                                            for: input.id,
                                            class: 'form-check-label',
                                        },
                                        label,
                                    ),
                                ),
                            );
                        else
                            form.append(
                                node(
                                    'label',
                                    { for: input.id, class: 'form-label' },
                                    label,
                                ),
                                input,
                            );
                        input.addEventListener('input', () => {
                            if (!s.current(turn) || !form.isConnected || saving)
                                return;
                            draft[key] =
                                type === 'checkbox'
                                    ? input.checked
                                    : input.value;
                            touched = true;
                            ack = null;
                            input.removeAttribute('aria-invalid');
                            error.textContent = '';
                            sync();
                        });
                    }
                    const error = node('p', {
                        id: 'office-configuration-errors',
                        role: 'status',
                        tabindex: '-1',
                        class: 'form-text text-break',
                    });
                    for (const input of Object.values(fields))
                        input.setAttribute('aria-describedby', error.id);
                    const save = node(
                        'button',
                        { type: 'submit', class: 'btn btn-primary' },
                        isOffice
                            ? source?.row
                                ? T('Save office')
                                : T('Create office')
                            : T('Save office delegation'),
                    );
                    const compare = button(
                            s,
                            turn,
                            T('Compare current configuration'),
                            () => read(true),
                        ),
                        backControl = button(s, turn, backLabel, () =>
                            leave(s, back),
                        );
                    function sync() {
                        save.disabled =
                            saving ||
                            !source ||
                            needsRead ||
                            (!isOffice && !source.user_enabled) ||
                            (source && same(facts(), sourceFacts(source)));
                        for (const input of Object.values(fields))
                            input.disabled = saving;
                        compare.disabled = backControl.disabled = saving;
                        if (fields.ends_on)
                            fields.ends_on.min = fields.starts_on.value;
                    }
                    function invalid(keys, message) {
                        for (const key of keys)
                            fields[key].setAttribute('aria-invalid', 'true');
                        error.setAttribute('role', 'alert');
                        error.textContent = message;
                        error.focus({ preventScroll: true });
                    }
                    form.addEventListener('submit', (event) => {
                        event.preventDefault();
                        if (
                            !s.current(turn) ||
                            !form.isConnected ||
                            save.disabled
                        )
                            return;
                        task(async () => {
                            if (
                                isOffice &&
                                (!text(draft.code, 22) ||
                                    !/^[A-Z0-9][A-Z0-9._/-]{0,21}$/.test(
                                        trim(draft.code).toUpperCase(),
                                    ))
                            ) {
                                invalid(
                                    ['code'],
                                    T(
                                        'Use a short office code of up to 22 characters.',
                                    ),
                                );
                                return;
                            }
                            if (isOffice && !text(draft.name, 120)) {
                                invalid(
                                    ['name'],
                                    T(
                                        'Enter an office name of up to 120 characters.',
                                    ),
                                );
                                return;
                            }
                            if (
                                !isOffice &&
                                (!date(draft.starts_on) ||
                                    (draft.ends_on !== '' &&
                                        (!date(draft.ends_on) ||
                                            draft.ends_on < draft.starts_on)))
                            ) {
                                invalid(
                                    ['starts_on', 'ends_on'],
                                    T(
                                        'Choose valid inclusive delegation dates; the end may be blank.',
                                    ),
                                );
                                return;
                            }
                            const submitted = structuredClone(facts()),
                                expected = sourceRevision(source),
                                command = isOffice
                                    ? {
                                          code: draft.code,
                                          name: draft.name,
                                          active: draft.active,
                                          revision: expected,
                                      }
                                    : {
                                          user_id: user,
                                          starts_on: draft.starts_on,
                                          ends_on: draft.ends_on || null,
                                          active: draft.active,
                                          revision: expected,
                                      };
                            saving = true;
                            sync();
                            s.announce(T('Saving access configuration…'));
                            let accepted = false;
                            await s.work(async () => {
                                try {
                                    const result = await request(
                                        isOffice
                                            ? `/sis/offices/${officeId}/save/`
                                            : `/sis/offices/${officeId}/delegates/save/`,
                                        'POST',
                                        command,
                                    );
                                    if (!s.current(turn)) return;
                                    if (result?.status !== 'saved') {
                                        s.deny();
                                        return;
                                    }
                                    ack = {
                                        facts: submitted,
                                        revision: expected,
                                    };
                                    needsRead = true;
                                    accepted = true;
                                } catch (error) {
                                    if (!s.current(turn)) return;
                                    if ([401, 403, 404].includes(error.status))
                                        s.deny();
                                    else {
                                        needsRead = true;
                                        s.announce(
                                            [400, 409, 410, 422].includes(
                                                error.status,
                                            )
                                                ? T(
                                                      'The configuration save was refused. Compare current configuration before saving again; your draft is retained.',
                                                  )
                                                : T(
                                                      'The configuration result is unknown. Compare current configuration before saving again; your draft is retained.',
                                                  ),
                                            true,
                                        );
                                    }
                                } finally {
                                    if (s.current(turn)) {
                                        saving = false;
                                        sync();
                                    }
                                }
                            });
                            if (s.current(turn) && accepted) return read(true);
                        });
                    });
                    form.append(error, actions(save, compare, backControl));
                    s.root.replaceChildren(
                        s.status,
                        ...acknowledgement(),
                        ...(!isOffice
                            ? [
                                  node(
                                      'p',
                                      { class: 'fw-semibold text-break' },
                                      T('{account} · {office}', {
                                          account:
                                              accountName ||
                                              T('Account …{reference}', {
                                                  reference: user.slice(-8),
                                              }),
                                          office:
                                              source?.office.name ||
                                              T(
                                                  'Current office is being checked',
                                              ),
                                      }),
                                  ),
                              ]
                            : []),
                        node(
                            'p',
                            { class: 'form-text' },
                            isOffice
                                ? T(
                                      'Retirement prevents delegated work and new holds. Existing holds keep their registration effects and remain available to authorized administrators. No records are deleted.',
                                  )
                                : T(
                                      'Both dates are inclusive and follow the institution calendar. Enabled is a saved setting; access still requires an active office, enabled account and separate hold permission. Delegation grants no roles or permissions.',
                                  ),
                        ),
                        ...(!isOffice && source && !source.user_enabled
                            ? [
                                  node(
                                      'p',
                                      {
                                          role: 'status',
                                          class: 'alert alert-warning',
                                      },
                                      T(
                                          'This account is unavailable for delegation changes. Current configuration remains inspectable.',
                                      ),
                                  ),
                              ]
                            : []),
                        form,
                    );
                    sync();
                    s.announce(
                        needsRead
                            ? T(
                                  'Compare current configuration before another save. Your draft is retained.',
                              )
                            : '',
                    );
                    (fields.code || fields.starts_on).focus({
                        preventScroll: true,
                    });
                }
                await read();
            },
        );
    }
    return {
        open(nextOrigin, back) {
            origin = nextOrigin;
            exit = back;
            return library();
        },
    };
};
