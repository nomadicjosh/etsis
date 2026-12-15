/* Curated private hold reads retain accepted cursors, never raw history or a second source of truth. */
window.createHoldReadRecovery = function (ui) {
    'use strict';
    const { node, request, task, openDrawer } = ui;
    const labels = JSON.parse(
        document.getElementById('hold-read-labels').textContent,
    );
    const T = (message, values = {}) =>
        (labels[message] || message).replace(/\{([a-z_]+)\}/g, (_, key) =>
            String(values[key] ?? ''),
        );
    const id = (value) =>
        typeof value === 'string' &&
        /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = (value, max = 2000) =>
        typeof value === 'string' &&
        value.trim() !== '' &&
        [...value].length <= max;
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
    const facts = (value) =>
        value &&
        id(value.id) &&
        id(value.person_id) &&
        text(value.code, 22) &&
        !/[\x00-\x1f\x7f]/.test(value.code) &&
        Number.isSafeInteger(value.severity) &&
        value.severity >= 0 &&
        value.severity <= 1000 &&
        typeof value.blocks_staff === 'boolean' &&
        date(value.starts_on) &&
        (value.ends_on === null ||
            (date(value.ends_on) && value.ends_on >= value.starts_on));
    const work = (value) =>
        value &&
        (value.assigned_user_id === null || id(value.assigned_user_id)) &&
        (value.assignee_name === null || text(value.assignee_name)) &&
        (value.assigned_user_id !== null || value.assignee_name === null) &&
        (value.follow_up_on === null || date(value.follow_up_on));
    const summary = (value, hold, person) =>
        facts(value) &&
        value.id === hold &&
        (!person || value.person_id === person) &&
        /^[a-f0-9]{64}$/.test(value.revision) &&
        date(value.today) &&
        text(value.timezone) &&
        value.state ===
            (value.today < value.starts_on
                ? 'scheduled'
                : value.ends_on !== null && value.ends_on < value.today
                  ? 'ended'
                  : 'active') &&
        ((value.office_id === null && value.office_name === null) ||
            (id(value.office_id) && text(value.office_name)));
    const record = (value, hold, person) =>
        summary(value, hold, person) &&
        (value.student_id === undefined || id(value.student_id)) &&
        (value.follow_up === null || work(value.follow_up));
    const collectionRow = (value, person = null) =>
        summary(value, value?.id, person);
    const queueRow = (value) =>
        collectionRow(value) &&
        (value.student_id === undefined || id(value.student_id)) &&
        typeof value.person_name === 'string' &&
        [...value.person_name].length <= 2000 &&
        (value.institutional_id === null ||
            (typeof value.institutional_id === 'string' &&
                [...value.institutional_id].length <= 2000)) &&
        (value.assigned_user_id === null || id(value.assigned_user_id)) &&
        typeof value.assignee_name === 'string' &&
        [...value.assignee_name].length <= 2000 &&
        (value.assigned_user_id !== null || value.assignee_name === '') &&
        (value.follow_up_on === null || date(value.follow_up_on));
    const note = (value) =>
        value &&
        id(value.id) &&
        id(value.actor_id) &&
        (value.actor_name === null ||
            (typeof value.actor_name === 'string' &&
                [...value.actor_name].length <= 2000)) &&
        typeof value.content === 'string' &&
        [...value.content].length <= 10000 &&
        instant(value.created_at);
    const history = (value, hold, person) =>
        value &&
        ['observed', 'placed', 'ended', 'office_changed'].includes(
            value.action,
        ) &&
        instant(value.recorded_at) &&
        (value.effective_on === null || date(value.effective_on)) &&
        (value.action === 'office_changed'
            ? value.facts === null &&
              text(value.from_office) &&
              text(value.to_office)
            : facts(value.facts) &&
              value.facts.id === hold &&
              value.facts.person_id === person &&
              (value.office_name === null || text(value.office_name)));
    const cursor = (value, kind) =>
        value === '' ||
        (kind === 'history'
            ? typeof value === 'string' &&
              value.length > 0 &&
              value.length <= 2000 &&
              !/[\x00-\x1f\x7f]/.test(value)
            : id(value));
    const actions = (...controls) =>
        node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    let session = null,
        context = null;
    function clearContext() {
        if (context) {
            context.note = context.history = null;
        }
        context = null;
    }
    document
        .getElementById('record-drawer')
        .addEventListener('hidden.bs.offcanvas', clearContext);
    window.addEventListener('pagehide', clearContext);
    function open(
        hold,
        person,
        back,
        render,
        mode = 'detail',
        backToStudent = false,
        expectedStudent = null,
    ) {
        if (
            !id(hold) ||
            (person && !id(person)) ||
            (session && !session.beforeLeave())
        )
            return;
        session?.dispose();
        const mismatched =
            context?.hold === hold &&
            context.person &&
            person &&
            context.person !== person;
        if (
            !context ||
            context.hold !== hold ||
            (person && context.person && context.person !== person)
        ) {
            clearContext();
            context = {
                hold,
                person: person || null,
                note: null,
                history: null,
            };
        }
        const state = context,
            title = mode === 'history' ? T('Hold history') : T('Hold details');
        const exitLabel =
            mode === 'history'
                ? T('Back to restriction')
                : backToStudent
                  ? T('Back to student')
                  : T('Back to holds');
        let value = null;
        session = window.createRegistrationChangeSession(
            {
                node,
                request,
                task: (run) => task(run),
                open: () =>
                    openDrawer(
                        title,
                        mode === 'history'
                            ? T('RETAINED DECISIONS')
                            : T('RESTRICTION & STAFF NOTES'),
                    ),
                clear: () => {
                    value = null;
                },
                onDenied: () => {
                    clearContext();
                    ui.invalidate?.(session.root, { retiredTitle: title });
                    document.getElementById('drawer-title').textContent = title;
                    const exit = node(
                        'button',
                        { type: 'button', class: 'btn btn-outline-primary' },
                        exitLabel,
                    );
                    exit.addEventListener('click', () => {
                        if (
                            exit.isConnected &&
                            window.privateWorkflowActive(exit)
                        )
                            task(back);
                    });
                    session.root.append(exit);
                },
            },
            title,
        );
        const s = session;
        async function read() {
            const turn = s.next();
            if (turn === null || !s.live()) return;
            value = null;
            document.getElementById('drawer-title').textContent = title;
            const retry = s.button(T('Retry hold details'), () => {
                if (s.current(turn)) return read();
            });
            retry.disabled = true;
            s.root.replaceChildren(
                s.status,
                actions(
                    retry,
                    s.button(exitLabel, () => {
                        if (s.current(turn)) {
                            s.dispose();
                            return back();
                        }
                    }),
                ),
            );
            s.announce(T('Reading current hold details…'));
            try {
                const data = await request(`/sis/restrictions/${hold}/`);
                if (!s.current(turn)) return;
                if (!record(data, hold, state.person || person)
                    || expectedStudent && data.student_id !== expectedStudent) {
                    s.deny();
                    return;
                }
                state.person ??= data.person_id;
                if (data.student_id) ui.setStudentPrivacy?.(s.root, data.student_id);
                value = data;
                if (mode === 'detail')
                    document.getElementById('drawer-title').textContent =
                        data.code;
                const guard = {
                    current: () => s.current(turn),
                    deny: () => {
                        if (s.current(turn)) s.deny();
                    },
                    refresh: read,
                    button(
                        label,
                        run,
                        style = 'btn-outline-primary',
                        name = label,
                    ) {
                        const control = node(
                            'button',
                            {
                                type: 'button',
                                class: `btn ${style}`,
                                'aria-label': name,
                            },
                            label,
                        );
                        control.addEventListener('click', () => {
                            if (
                                !s.current(turn) ||
                                !control.isConnected ||
                                control.disabled ||
                                control.closest('[hidden], [inert]')
                            )
                                return;
                            task(async () => {
                                if (s.current(turn) && control.isConnected)
                                    return run();
                            }, control);
                        });
                        return control;
                    },
                };
                await render(s.root, value, guard, state);
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else {
                    s.root.replaceChildren(
                        s.status,
                        actions(
                            retry,
                            s.button(exitLabel, () => {
                                s.dispose();
                                return back();
                            }),
                        ),
                    );
                    s.announce(
                        T(
                            'Hold details could not be read. Retry this read; no hold decision was submitted.',
                        ),
                        true,
                    );
                }
            } finally {
                if (s.current(turn) && retry.isConnected)
                    retry.disabled = false;
            }
        }
        s.begin(() => (mismatched ? s.deny() : read()));
    }
    async function page(container, kind, fetch, render, options) {
        const limit = kind === 'history' ? 20 : 50,
            state = options.state;
        let accepted = state[kind] || { after: '', trail: [] },
            next = null,
            failed = null,
            serial = 0,
            renderVersion = 0,
            disposed = false,
            busy = false,
            hasPage = false;
        const live = () =>
            !disposed &&
            container.isConnected &&
            window.privateWorkflowActive(container) &&
            !container.closest('[hidden], [inert]') &&
            options.current();
        const status = node('p', {
            role: 'status',
            'aria-live': 'polite',
            tabindex: '-1',
            class: 'form-text text-break',
        });
        const content = node('div');
        const names =
            kind === 'history'
                ? {
                      previous: T('Previous history page'),
                      next: T('Next history page'),
                      refresh: T('Refresh history page'),
                      retry: T('Retry history page'),
                      first: T('First history page'),
                      nav: T('History pages'),
                  }
                : kind === 'delegate'
                  ? {
                        previous: T('Previous delegate page'),
                        next: T('Next delegate page'),
                        refresh: T('Refresh delegate page'),
                        retry: T('Retry delegate page'),
                        first: T('First delegate page'),
                        nav: T('Delegate pages'),
                    }
                  : kind === 'hold'
                    ? {
                          previous: T('Previous hold page'),
                          next: T('Next hold page'),
                          refresh: T('Refresh hold page'),
                          retry: T('Retry hold page'),
                          first: T('First hold page'),
                          nav: T('Hold pages'),
                      }
                    : kind === 'restriction'
                      ? {
                            previous: T('Previous restriction page'),
                            next: T('Next restriction page'),
                            refresh: T('Refresh restriction page'),
                            retry: T('Retry restriction page'),
                            first: T('First restriction page'),
                            nav: T('Restriction pages'),
                        }
                      : {
                            previous: T('Previous note page'),
                            next: T('Next note page'),
                            refresh: T('Refresh note page'),
                            retry: T('Retry note page'),
                            first: T('First note page'),
                            nav: T('Note pages'),
                        };
        const button = (label, run) => {
            const control = node(
                'button',
                {
                    type: 'button',
                    class: 'btn btn-outline-primary mw-100 text-wrap',
                },
                label,
            );
            control.addEventListener('click', () => {
                if (
                    live() &&
                    control.isConnected &&
                    !control.disabled &&
                    !control.hidden &&
                    !control.closest('[hidden], [inert]') &&
                    !busy
                )
                    task(async () => {
                        if (live() && control.isConnected) return run();
                    });
            });
            return control;
        };
        const previous = button(names.previous, () =>
            load(
                accepted.trail.at(-1) || '',
                accepted.trail.slice(0, -1),
                true,
            ),
        );
        const following = button(names.next, () =>
            load(next, [...accepted.trail, accepted.after], true),
        );
        const refresh = button(names.refresh, () =>
            load(accepted.after, accepted.trail, true),
        );
        const retry = button(
            names.retry,
            () => failed && load(failed.after, failed.trail, true),
        );
        retry.hidden = true;
        const first = button(names.first, () => load('', [], true));
        container.append(
            status,
            node(
                'nav',
                {
                    class: 'd-flex flex-wrap gap-2 my-3',
                    'aria-label': names.nav,
                },
                previous,
                following,
                refresh,
                retry,
                first,
            ),
            content,
        );
        const announce = (message, alert = false, focus = false) => {
            status.textContent = message;
            status.setAttribute('role', alert ? 'alert' : 'status');
            if (focus && live()) status.focus({ preventScroll: true });
        };
        function sync() {
            previous.disabled = busy || !accepted.trail.length;
            following.disabled = busy || !next || accepted.trail.length >= 49;
            refresh.disabled = retry.disabled = busy;
            first.disabled = busy || (!accepted.after && !failed?.after);
            content.inert = busy;
            content.setAttribute('aria-busy', String(busy));
        }
        function dispose(clear = true) {
            if (disposed) return;
            disposed = true;
            serial++;
            accepted = failed = next = null;
            content.replaceChildren();
            observer.disconnect();
            if (clear) container.replaceChildren();
        }
        function deny() {
            if (!live()) return;
            state[kind] = null;
            if (['note', 'history'].includes(kind))
                state.note = state.history = null;
            dispose();
            options.deny();
        }
        function valid(data, after, trail) {
            const continuation =
                kind === 'history' ? data?.next_cursor : data?.next_after;
            if (
                !data ||
                !Array.isArray(data.items) ||
                data.items.length > limit ||
                !(
                    continuation === null ||
                    (continuation !== '' && cursor(continuation, kind))
                ) ||
                (continuation !== null &&
                    (continuation === after || trail.includes(continuation)))
            )
                return false;
            if (options.validPage && !options.validPage(data)) return false;
            if (kind === 'history')
                return data.items.every((row) =>
                    history(row, state.hold, state.person),
                );
            if (
                !data.items.every(options.valid || note) ||
                new Set(data.items.map((row) => row.id)).size !==
                    data.items.length
            )
                return false;
            let prior = after;
            for (const row of data.items) {
                if (
                    prior &&
                    (options.order === 'asc'
                        ? row.id <= prior
                        : row.id >= prior)
                )
                    return false;
                prior = row.id;
            }
            return (
                continuation === null ||
                (data.items.length > 0 && continuation === data.items.at(-1).id)
            );
        }
        async function load(after = '', trail = [], focus = false) {
            if (!live() || busy) return;
            if (!cursor(after, kind) || trail.length > 49) {
                deny();
                return;
            }
            const turn = ++serial;
            let acceptedRead = false;
            busy = true;
            failed = null;
            retry.hidden = true;
            sync();
            announce(T('Reading this private page…'));
            try {
                const data = await fetch(after);
                if (!live() || turn !== serial) return;
                if (!valid(data, after, trail)) {
                    deny();
                    return;
                }
                const version = ++renderVersion;
                const display = render(
                    data.items,
                    {
                        button(label, run) {
                            const control = button(label, () => {
                                if (
                                    version === renderVersion &&
                                    content.contains(control)
                                )
                                    return run();
                            });
                            return control;
                        },
                    },
                    data,
                );
                content.replaceChildren(display);
                accepted = { after, trail: [...trail] };
                state[kind] = { after, trail: [...trail] };
                next = kind === 'history' ? data.next_cursor : data.next_after;
                hasPage = acceptedRead = true;
                announce(
                    T('Records on this page: {count}.{more}', {
                        count: data.items.length,
                        more: next ? T(' More are available.') : '',
                    }) +
                        (next && trail.length >= 49
                            ? T(
                                  ' This browse reached fifty pages. Start from the first page or contact the records office.',
                              )
                            : ''),
                    false,
                    focus,
                );
            } catch (error) {
                if (!live() || turn !== serial) return;
                if ([401, 403, 404].includes(error.status)) {
                    deny();
                    return;
                }
                failed = { after, trail: [...trail] };
                retry.hidden = false;
                announce(
                    [400, 409, 410, 422].includes(error.status)
                        ? T(
                              'This page or cursor is unavailable. Retry it or start from the first page for current discovery.',
                          )
                        : hasPage
                          ? T(
                                'This page could not be read. The accepted page remains displayed. Retry the same requested page.',
                            )
                          : T(
                                'This private page could not be read. Retry the same page; no record was changed.',
                            ),
                    true,
                    true,
                );
            } finally {
                if (live() && turn === serial) {
                    busy = false;
                    sync();
                    if (acceptedRead) options.accepted?.(content);
                }
            }
        }
        const observer = new MutationObserver(() => {
            if (!live()) dispose();
        });
        observer.observe(document.body, {
            subtree: true,
            childList: true,
            attributes: true,
            attributeFilter: ['class', 'hidden', 'inert', 'open'],
        });
        options.attach?.({ dispose });
        sync();
        await load(accepted.after, accepted.trail);
        return { dispose };
    }
    return { T, open, page, collectionRow, queueRow };
};
