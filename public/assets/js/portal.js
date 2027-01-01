/* Campus portal: private data lives only in this page's memory. */
(() => {
    'use strict';
    const one = (selector, root = document) => root.querySelector(selector);
    const all = (selector, root = document) => [
        ...root.querySelectorAll(selector),
    ];
    const config = one('#campus-config')
        ? JSON.parse(one('#campus-config').textContent)
        : {};
    const ceuLabels = one('#campus-ceu-config') ? JSON.parse(one('#campus-ceu-config').textContent) : {};
    const withdrawalLabels = one('#campus-withdrawal-credit-config')
        ? JSON.parse(one('#campus-withdrawal-credit-config').textContent) : {};
    const ceuText = value => window.continuingEducationText(value, ceuLabels);
    const earnedCeuText = value => window.earnedCeuText(value, ceuLabels);
    const photoLabels = one('#campus-photo-config') ? JSON.parse(one('#campus-photo-config').textContent) : {};
    const notificationLabels = one('#campus-notification-config')
        ? JSON.parse(one('#campus-notification-config').textContent) : {};
    const notifications = one('#campus-notifications-open') ? window.createWorkspaceNotifications({
        node: el, stack: one('#campus-notice'), trigger: one('#campus-notifications-open'),
        bootstrap: window.bootstrap, labels: notificationLabels,
        request: (path, method, data) => request(path, method, data, undefined, true),
    }) : null;
    void notifications?.loadPreferences();
    const feedbackText = (key, fallback) => notificationLabels[key] || fallback;
    const accountPayments = window.createAccountPayments({ node: el, request, task, labels: config.payment_sharing_labels,
        open: title => { const body = el('div'); dialog(title, body); return body; } });
    const paymentActivity = window.createPaymentActivity({ node: el, request, task, labels: config.payment_activity_labels, receiptLabels: config.payment_sharing_labels,
        openFeePayment: (fee, version, currency, back) => {
            const body = el('div');
            dialog(config.service_fee_labels.payment_link, body);
            if (body.isConnected) serviceFees.ownerPayment(body, fee, version, currency, back, config.payment_activity_labels.return_activity);
        },
        prefix: "/portal/api", open: title => { const body = el("div"); dialog(title, body); return body; } });
    const serviceFees = window.createServiceFees({ activity: (kind, id, back = null) => {
        const previous = [...one('#campus-dialog-body').childNodes], heading = one('#campus-dialog-title').textContent;
        const wasOpen = one('#campus-dialog').classList.contains('show');
        return paymentActivity.open(kind, id, back || (wasOpen ? (() => dialog(heading, ...previous))
            : (() => bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide())));
    }, node: el, request, task, labels: config.service_fee_labels });
    let me = null;
    let addToRegistrationPlan = null;
    let dialogOpener = null;
    let portalDialogGeneration = 0;
    let pageLeaving = false;
    let registrationParentActive = () => !pageLeaving;
    let registrationDenied = null;
    const registrationLabels = one('#registration-discovery-labels') ? JSON.parse(one('#registration-discovery-labels').textContent) : {};
    let controlSequence = 0;
    const applicationProgress = Object.freeze({
        submitted: Object.freeze({ label: 'Submitted', positive: false,
            next: 'Admissions has your application. Check here for a decision or contact admissions with questions.' }),
        accepted: Object.freeze({ label: 'Accepted', positive: true,
            next: 'Your application was accepted. Open Admission offer to check your offer and your next steps.' }),
        withdrawn: Object.freeze({ label: 'Withdrawn', positive: false,
            next: 'This application was withdrawn. Contact admissions if you would like it considered again.' }),
        rejected: Object.freeze({ label: 'Not accepted', positive: false,
            next: 'Contact admissions if you have questions about the decision.' }),
        matriculated: Object.freeze({ label: 'Student record linked', positive: true,
            next: 'This application is linked to your student record. Open My campus to review your services.', href: '/portal/student/' }),
    });
    const unknownApplicationProgress = Object.freeze({ label: 'Status unavailable', positive: false,
        next: 'Contact admissions to check the status of this application.' });
    // Read-only guidance; it grants no student access, registration eligibility or admissions action.
    window.campusApplicationProgress = status => typeof status === 'string' && Object.hasOwn(applicationProgress, status)
        ? applicationProgress[status] : unknownApplicationProgress;
    const icon = (name) =>
        el('i', { class: `bi bi-${name}`, 'aria-hidden': 'true' });
    const amount = (minor, currency) => {
        const formatter = new Intl.NumberFormat(undefined, {
            style: 'currency',
            currency,
        });
        return formatter.format(
            Number(minor) /
                10 ** formatter.resolvedOptions().maximumFractionDigits,
        );
    };

    function el(tag, attributes = {}, ...children) {
        const element = document.createElement(tag);
        for (const [key, value] of Object.entries(attributes)) {
            if (value === null || value === undefined || value === false)
                continue;
            if (key.startsWith('on'))
                element.addEventListener(key.slice(2), value);
            else if (key === 'class') element.className = value;
            else if (key === 'value') element.value = value;
            else if (key === 'checked') element.checked = value;
            else element.setAttribute(key, value === true ? '' : String(value));
        }
        for (const child of children.flat())
            if (child !== null && child !== undefined)
                element.append(
                    child instanceof Node
                        ? child
                        : document.createTextNode(String(child)),
                );
        return element;
    }

    async function request(path, method = 'GET', data, signal, notificationSource = false, profilePerson = null) {
        const multipart = typeof FormData !== 'undefined' && data instanceof FormData;
        const token = one('#campus-csrf input')?.value;
        const response = await fetch(path, {
            signal,
            method,
            credentials: 'same-origin',
            cache: 'no-store',
            redirect: 'error',
            headers: {
                Accept: 'application/json',
                ...(profilePerson ? { 'X-Profile-Person': profilePerson } : {}),
                ...(method === 'GET'
                    ? {}
                    : {
                          ...(!multipart ? { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' } : {}),
                          'X-CSRF-Token': token || '',
                      }),
            },
            body:
                method === 'GET'
                    ? undefined
                    : multipart ? data : new URLSearchParams({
                          _workspace_json: JSON.stringify(data || {}),
                      }).toString(),
        });
        if (response.status === 401 || (response.status === 403 && notificationSource !== true)) notifications?.clear();
        if (response.status === 401) {
            if (!pageLeaving) {
                pageLeaving = true;
                window.location.assign(config.loginUrl || '/login/');
            }
            throw new Error('Sign in again to continue.');
        }
        let result;
        try {
            result = await response.json();
        } catch {
            throw new Error(
                'The server sent an unreadable response. Check whether your change was saved before trying again.',
            );
        }
        if (!response.ok) {
            const error = new Error(
                result.error ||
                    'We could not complete that request. Please try again.',
            );
            error.fields = result.errors || [];
            error.status = response.status;
            if (response.status === 403)
                error.message =
                    'This service needs a valid sign-in or additional access. Please sign in again if your session has expired.';
            throw error;
        }
        return result;
    }

    function showError(error) {
        let box = one('#campus-error');
        if (one('#campus-dialog')?.classList.contains('show')) {
            box = one('#campus-dialog-error');
            if (!box) {
                box = el('div', {
                    id: 'campus-dialog-error',
                    class: 'alert alert-danger',
                    role: 'alert',
                    tabindex: '-1',
                });
                one('#campus-dialog-body').prepend(box);
            }
        }
        if (!box) {
            box = el('div', {
                id: 'campus-error',
                class: 'alert alert-danger campus-container',
                role: 'alert',
                tabindex: '-1',
            });
            one('#campus-main').prepend(box);
        }
        box.replaceChildren(
            el('strong', {}, error.message || 'Please reload and try again.'),
        );
        if (error.fields?.length) {
            const list = el('ul', { class: 'mb-0 mt-2' });
            for (const item of error.fields) {
                const field = all(`[name="${CSS.escape(item.field)}"]`).find(
                    (control) => control.getClientRects().length,
                );
                const label =
                    field?.labels?.[0]?.textContent
                        .replace(/\s*\*$/, '')
                        .trim() || item.field;
                list.append(el('li', {}, `${label}: ${item.message}`));
                field?.setAttribute('aria-invalid', 'true');
            }
            box.append(list);
        }
        box.hidden = false;
        box.focus();
    }

    function notice(message) {
        if (!pageLeaving) notifications?.notify(message);
    }

    async function task(callback, button) {
        if (button) {
            const modal = one('#campus-dialog');
            if (
                modal &&
                !modal.classList.contains('show') &&
                !modal.contains(button)
            )
                dialogOpener = button;
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
        }
        if (one('#campus-error')) one('#campus-error').hidden = true;
        try {
            return await callback();
        } catch (error) {
            showError(error);
        } finally {
            if (button) {
                button.disabled = false;
                button.removeAttribute('aria-busy');
            }
        }
    }

    function button(label, callback, primary = false) {
        return el(
            'button',
            {
                class: `btn ${primary ? 'campus-button' : 'campus-button-outline'}`,
                type: 'button',
                onclick: (event) => task(callback, event.currentTarget),
            },
            label,
        );
    }

    function empty(title, description) {
        return el(
            'div',
            { class: 'campus-empty' },
            icon('compass'),
            el('h2', {}, title),
            el('p', {}, description),
        );
    }

    function surface(title, ...children) {
        return el(
            'section',
            { class: 'campus-surface' },
            el('h2', { class: 'mb-4' }, title),
            ...children,
        );
    }

    function table(headers, rows, caption) {
        return el(
            'div',
            {
                class: 'table-responsive',
                tabindex: '0',
                role: 'region',
                'aria-label': caption,
            },
            el(
                'table',
                { class: 'campus-table' },
                el('caption', { class: 'visually-hidden' }, caption),
                el(
                    'thead',
                    {},
                    el(
                        'tr',
                        {},
                        headers.map((header) =>
                            el('th', { scope: 'col' }, header),
                        ),
                    ),
                ),
                el(
                    'tbody',
                    {},
                    rows.map((row) =>
                        el(
                            'tr',
                            {},
                            row.map((value) =>
                                el('td', {}, value == null ? '—' : value),
                            ),
                        ),
                    ),
                ),
            ),
        );
    }

    function chip(value) {
        const good = [
            'active',
            'accepted',
            'matriculated',
            'fulfilled',
            'ready',
            'registered',
        ].includes(String(value).toLowerCase());
        return el(
            'span',
            { class: `campus-chip${good ? ' success' : ''}` },
            String(value).replaceAll('_', ' '),
        );
    }

    function dialog(title, ...children) {
        if (pageLeaving) return;
        const pending = [...document.querySelectorAll('[data-private-confirmation-pending]')].find(window.privateWorkflowActive);
        if (pending) { pending.querySelector('[role="alert"], [role="status"]')?.focus(); return; }
        portalDialogGeneration++;
        if (!dialogOpener?.isConnected) dialogOpener = document.activeElement;
        one('#campus-dialog-title').textContent = title;
        one('#campus-dialog-body').replaceChildren(...children);
        bootstrap.Modal.getOrCreateInstance(one('#campus-dialog')).show();
    }

    // A fast schedule response can arrive before Bootstrap finishes moving focus into the dialog.
    one('#campus-dialog')?.addEventListener('shown.bs.modal', event => {
        if (document.activeElement === event.currentTarget) {
            event.currentTarget.querySelector('[data-registration-alert]')?.focus();
        }
    });

    one('#campus-dialog')?.addEventListener('hidden.bs.modal', () => {
        portalDialogGeneration++;
        one('#campus-dialog-body [data-section-waitlist]')?.remove();
        const destination = dialogOpener?.isConnected
            ? dialogOpener
            : one('#campus-main');
        destination?.focus();
        dialogOpener = null;
    });

    function control(form, key, label, type = 'text', options = {}) {
        const id = `portal-${key}-${++controlSequence}`;
        const input = el(
            type === 'textarea'
                ? 'textarea'
                : type === 'select'
                  ? 'select'
                  : 'input',
            {
                class:
                    type === 'checkbox'
                        ? 'form-check-input'
                        : type === 'select'
                          ? 'form-select'
                          : 'form-control',
                id,
                name: key,
                ...(type === 'textarea'
                    ? { rows: 4 }
                    : type === 'select'
                      ? {}
                      : { type }),
                ...options,
            },
        );
        const labelElement = el(
            'label',
            {
                class: type === 'checkbox' ? 'form-check-label' : 'form-label',
                for: id,
            },
            label,
        );
        const wrapper =
            type === 'checkbox'
                ? el('div', { class: 'form-check mb-4' }, input, labelElement)
                : el('div', { class: 'mb-4' }, labelElement, input);
        form.append(wrapper);
        input.addEventListener('input', () =>
            input.removeAttribute('aria-invalid'),
        );
        return input;
    }

    function selectOptions(select, options, placeholder = 'Choose…') {
        select.replaceChildren(el('option', { value: '' }, placeholder));
        options.forEach((option) =>
            select.append(el('option', { value: option.id }, option.label)),
        );
    }

    function termName(id) {
        return (
            config.terms?.find((term) => term.id === id)?.code ||
            'Academic term'
        );
    }
    function programName(id) {
        return (
            config.programs?.find((program) => program.id === id)?.title ||
            'Academic program'
        );
    }

    function courseCard(course, registration = false, inspectOnly = false) {
        const seats = Math.max(
            0,
            Number(course.capacity) - Number(course.enrolled),
        );
        const card = el(
            'article',
            { class: 'campus-course-card' },
            el(
                'div',
                {
                    class: 'd-flex justify-content-between align-items-center gap-2',
                },
                el(
                    'strong',
                    { class: 'campus-program-code' },
                    course.course_code,
                ),
                chip(course.term_code),
            ),
            el('h3', {}, course.title),
            el(
                'p',
                {},
                `Section ${course.section_code} · ${course.student_selectable_credits
                    ? `${course.credit_policy.minimum_milli / 1000}–${course.credit_policy.maximum_milli / 1000}`
                    : Number(course.credits_milli) / 1000} credits`,
            ),
            el('p', {}, `${ceuLabels.section_title || 'Offered CEUs'}: ${ceuText(course.continuing_education)}`),
            course.course_number ? el('p', {}, `Course number ${course.course_number}`) : null,
            el('p', {}, course.delivery_label || 'Delivery to be confirmed'),
            course.instructor ? el('p', {}, `Instructor: ${course.instructor}`) : null,
            el('p', {}, `${seats} of ${course.capacity} seats available`),
            el(
                'p',
                {},
                `Section fee: ${amount(course.fee_minor, course.currency)}`,
            ),
        );
        if (course.subject_title) card.append(el('p', {}, `${course.subject_code} · ${course.subject_title}`));
        if (course.description) {
            card.append(el('details', {}, el('summary', {}, 'Course description'),
                el('p', { class: 'campus-course-description' }, course.description)));
        }
        if (inspectOnly) return card;
        if (
            registration &&
            me?.students.length &&
            Number(course.web_registration) &&
            seats > 0
        ) {
            card.append(
                button(
                    'Review & register',
                    () => confirmRegistration(course),
                    true,
                ),
                addToRegistrationPlan ? button('Add to schedule', () => addToRegistrationPlan(course)) : null,
            );
        } else if (registration && me?.students.length && !seats && Number(course.web_registration)) {
            card.append(button('Waitlist options', () => waitlistOptions(course)));
        } else if (!Number(course.web_registration))
            card.append(
                el(
                    'p',
                    { class: 'campus-muted' },
                    'Contact the registrar to register for this section.',
                ),
            );
        else
            card.append(
                el(
                    'a',
                    {
                        class: 'btn campus-button-outline',
                        href: `/portal/student/registration/?section=${encodeURIComponent(course.id)}&term=${encodeURIComponent(course.term_id)}`,
                    },
                    seats ? 'View registration options' : 'Section full',
                ),
            );
        return card;
    }

    async function refreshMe() {
        const result = await request('/portal/api/me/');
        if (pageLeaving) throw new Error('This page is closing.');
        me = result;
        return me;
    }

    async function readApplicationContext(owner = null, after = null, selected = null) {
        const suffix = selected ? '?application=' + encodeURIComponent(selected.id)
            : after ? '?after=' + encodeURIComponent(after) : '';
        const result = await profileRequest(owner)('/portal/api/applications/' + suffix);
        if ((owner && result?.person_id !== owner)
            || (Array.isArray(result?.items) && result.items.some(item => item?.person_id !== result.person_id))) {
            throw Object.assign(new Error(window.profileRequestLabels.application_denied), { status: 403 });
        }
        if (!result || typeof result.person_id !== 'string' || !result.person_id || !Array.isArray(result.items))
            throw new Error('Application status is unavailable. Please reload and try again.');
        if (selected && (result.items.length !== 1 || result.next_after != null
            || result.items[0].id !== selected.id
            || (selected.submission_id && result.items[0].submission_id !== selected.submission_id))) {
            throw Object.assign(new Error(window.profileRequestLabels.application_denied), { status: 403 });
        }
        const ids = result.items.map(row => row.id);
        if (ids.length > 50 || new Set(ids).size !== ids.length
            || ids.some(id => typeof id !== 'string' || !id || (after && id >= after))
            || (result.next_after != null && (ids.length !== 50 || result.next_after !== ids.at(-1)))) {
            throw new Error(window.profileRequestLabels.page_invalid);
        }
        return result;
    }

    function overview(container) {
        const firstName = me.contact.preferred_name || me.person.given_name;
        one('#campus-service-title').textContent =
            `Welcome back, ${firstName}.`;
        one('#campus-service-intro').textContent =
            'Your next steps, your important details, and a little breathing room.';
        container.append(nextSteps());
        container.append(
            surface(
                'Your campus identity',
                el(
                    'dl',
                    { class: 'campus-detail-list' },
                    el(
                        'div',
                        {},
                        el('dt', {}, 'Name'),
                        el(
                            'dd',
                            {},
                            `${me.person.given_name} ${me.person.family_name}`,
                        ),
                    ),
                    el(
                        'div',
                        {},
                        el('dt', {}, 'Institutional ID'),
                        el('dd', {}, me.person.institutional_id),
                    ),
                ),
            ),
        );
        const links = [
            [
                'applications',
                'Your next chapter',
                'See application progress or apply to another program.',
                'send',
            ],
            [
                'registration',
                'Build your semester',
                'Find available course sections and manage your registration.',
                'calendar2-plus',
            ],
            [
                'grades',
                'See how you’re doing',
                'Grades, academic progress, and your current enrollment.',
                'mortarboard',
            ],
            [
                'accounts',
                'Keep things in balance',
                'Your statements, payments, and account history.',
                'wallet2',
            ],
        ];
        if (me.students.length) {
            const labels = config.agreement_labels;
            links.push(['agreements', labels.title, labels.intro, 'pen']);
        }
        container.append(
            el(
                'div',
                { class: 'campus-service-grid' },
                links.map(([path, title, detail, name]) =>
                    el(
                        'a',
                        {
                            class: 'campus-service-card',
                            href: `/portal/student/${path}/`,
                        },
                        icon(name),
                        el('h2', {}, title),
                        el('p', {}, detail),
                    ),
                ),
            ),
        );
        const latest = el('div');
        container.append(latest);
        updates(latest, true);
    }

    // Read-only summary of existing owner screens; each item links to the page that resolves it.
    function nextSteps() {
        const t = config.next_steps_labels;
        const areas = ['applications', 'holds', 'waitlists', 'registration', 'accounts', 'aid', 'fees', 'agreements', 'transcripts',
            'advising', 'profile'];
        // Links stay on the signed-in person's own portal pages; a fee link may name that fee to open. Email verification
        // is the owner's own page too.
        const ownLink = /^(\/portal\/(student\/[a-z]+\/|apply\/)(\?fee=[0-7][0-9A-HJKMNP-TV-Z]{25})?|\/portal\/verify-email\/)$/;
        const priorities = ['deadline', 'action', 'info'];
        const fill = (template, values) => template.replace(/\{([a-z_]+)\}/g, (match, key) =>
            Object.hasOwn(values, key) ? String(values[key]) : match);
        const status = el('p', { role: 'status', 'aria-live': 'polite', class: 'form-text mb-2' });
        const list = el('div');
        const refresh = el('button', { type: 'button', class: 'btn campus-button-outline btn-sm' }, icon('arrow-clockwise'), ' ', t.refresh);
        const heading = el('h2', { class: 'mb-1', id: 'campus-next-steps-title', tabindex: '-1' }, t.title);
        const section = el('section', { class: 'campus-surface campus-next-steps', 'aria-labelledby': 'campus-next-steps-title' },
            el('div', { class: 'd-flex flex-wrap justify-content-between align-items-start gap-2' },
                el('div', {}, heading, el('p', { class: 'campus-muted mb-2' }, t.intro)), refresh),
            status, list);
        const valid = data => data && data.person_id === me.person.id && Array.isArray(data.items) && data.items.length <= 10
            && Number.isSafeInteger(data.more) && data.more >= 0 && typeof data.timezone === 'string' && typeof data.students === 'boolean'
            && data.items.every(item => item && areas.includes(item.area) && priorities.includes(item.priority)
                && typeof item.code === 'string' && Object.hasOwn(t, item.code)
                && typeof item.link === 'string' && ownLink.test(item.link)
                && item.params && typeof item.params === 'object' && !Object.hasOwn(item.params, 'reason')
                && (item.due === null || (item.due && (typeof item.due.at === 'string' || typeof item.due.on === 'string'))));
        const clock = window.campusTime;
        const when = (due, timezone) => typeof due.on === 'string'
            ? el('time', { datetime: due.on }, clock.day(due.on))
            : el('time', { datetime: due.at }, clock.instant(due.at, timezone));
        const sentence = item => {
            if (item.code === 'unavailable') return fill(t.unavailable, { area: t[`area_${item.area}`] });
            const values = { ...item.params };
            if (Number.isSafeInteger(item.params.amount_minor)) values.amount = amount(item.params.amount_minor, item.params.currency);
            // A profile request names its area in the reader's language; an unknown area stays unnamed.
            if (item.code === 'profile_request') values.area = t[`profile_area_${item.params.area}`] ?? t.area_profile;
            return fill(t[item.code], values);
        };
        // Midnight in the institution's zone ends the previous day there, said with the zone; the student's own time
        // is added when the device is set to another zone (campus-time.js).
        const endOfDay = (at, timezone) => clock.endOfDay(at, timezone, t.midnight_of);
        const yourTime = (at, timezone) => {
            const local = clock.yourTime(at, timezone, t.your_time);
            return local === null ? null : el('span', { class: 'campus-next-step-local' }, ` ${local}`);
        };
        // Starts and draws are moments, not deadlines: they never read as the end of a day.
        const moments = { registration_opens: 'opens_on', waitlist_lottery: 'drawn_on', advising_appointment: 'starts_on' };
        const dueLabel = (item, ended) => Object.hasOwn(moments, item.code) ? t[moments[item.code]]
            : item.code === 'payment_plan_overdue' ? t.was_due
            : item.code === 'registration_open' ? (ended ? t.closes_end_of : t.closes_on)
                : (typeof item.due.on === 'string' ? t.due_on : (ended ? t.due_end_of : t.due_by));
        let rows = 0;
        const row = (item, timezone) => {
            const ended = item.due && typeof item.due.at === 'string' && !Object.hasOwn(moments, item.code)
                ? endOfDay(item.due.at, timezone) : null;
            const parts = item.due ? fill(dueLabel(item, ended), { date: '\u0000' }).split('\u0000') : [];
            const sentenceId = `campus-next-step-${++rows}`;
            return el('li', { class: `campus-next-step campus-next-step-${item.priority}` },
                el('p', { class: 'campus-next-step-priority mb-1' }, t[`priority_${item.priority}`]),
                el('p', { class: 'mb-1 fw-semibold', id: sentenceId }, sentence(item)),
                item.code === 'unavailable' ? el('p', { class: 'form-text mb-1' }, t.unavailable_help) : null,
                item.due ? el('p', { class: 'mb-1' }, parts[0], ended
                    ? el('time', { datetime: item.due.at }, ended)
                    : when(item.due, timezone), parts[1] ?? '',
                typeof item.due.at === 'string' ? yourTime(item.due.at, timezone) : null) : null,
                item.code === 'unavailable' ? null : el('a', { href: item.link, 'aria-describedby': sentenceId },
                    item.link.startsWith('/portal/apply/') ? t.go_apply
                        : item.link === '/portal/verify-email/' ? t.go_verify_email
                            : item.area === 'aid' && item.link === '/portal/student/progress/' ? t.go_aid_progress
                                : t[`go_${item.area}`]));
        };
        const empty = data => el('div', {},
            el('p', { class: 'fw-semibold mb-1' }, t.empty),
            el('p', { class: 'mb-1' }, t.empty_help),
            el('ul', { class: 'campus-next-steps-links' },
                [['applications', t.link_applications],
                    ...(data.students ? [['registration', t.link_registration], ['progress', t.link_progress], ['advising', t.link_advising],
                        ['accounts', t.link_accounts], ['transcripts', t.link_transcripts]] : [])]
                    .map(([path, label]) => el('li', {}, el('a', { href: `/portal/student/${path}/` }, label)))));
        let controller = null;
        const load = async (announce = false) => {
            controller?.abort();
            controller = new AbortController();
            const signal = controller.signal;
            section.setAttribute('aria-busy', 'true');
            status.textContent = t.loading;
            try {
                const data = await request('/portal/api/next-steps/', 'GET', undefined, signal);
                if (signal.aborted) return;
                if (!valid(data)) throw new Error(t.failed);
                list.replaceChildren(data.items.length === 0 ? empty(data)
                    : el('ol', { class: 'campus-next-steps-list list-unstyled mb-0' }, data.items.map(item => row(item, data.timezone))),
                    ...(data.more > 0 ? [el('p', { class: 'form-text mt-2 mb-0' }, fill(t.more, { count: data.more }))] : []));
                status.textContent = announce ? t.loaded : '';
            } catch (error) {
                if (signal.aborted) return;
                list.replaceChildren();
                status.textContent = t.failed;
            } finally {
                if (!signal.aborted) {
                    section.removeAttribute('aria-busy');
                }
            }
        };
        refresh.addEventListener('click', () => load(true));
        load();
        return section;
    }

    function profileRequest(owner) {
        return (path, method, data, signal) => request(path, method, data, signal, false, owner);
    }

    async function readOwnerContact(owner, read = request) {
        const result = await read(`/portal/api/contact/${encodeURIComponent(owner)}/`);
        const contact = result?.contact;
        if (result?.person_id !== owner || !Number.isSafeInteger(contact?.version) || contact.version < 0
            || typeof contact.mailing_managed !== 'boolean'
            || !['preferred_name', 'phone', 'address'].every(key => typeof contact[key] === 'string' && contact[key].length <= 2000)) {
            throw Object.assign(new Error(), { status: 403 });
        }
        return { person: { id: owner }, contact };
    }

    function contactEditors(container, record, afterContact = null, onDenied = null) {
        const form = el('form');
        control(
            form,
            'preferred_name',
            'What would you like us to call you?',
            'text',
            {
                maxlength: 80,
                value: record.contact.preferred_name,
                autocomplete: 'given-name',
            },
        );
        control(form, 'phone', 'Phone number', 'tel', {
            maxlength: 40,
            value: record.contact.phone,
            autocomplete: 'tel',
        });
        const address = control(
            form,
            'address',
            'Mailing address',
            'textarea',
            { maxlength: 500, autocomplete: 'street-address' },
        );
        address.value = record.contact.address;
        address.readOnly = !!record.contact.mailing_managed;
        const addressHelp = el('p', { class: 'campus-muted', hidden: !record.contact.mailing_managed },
            'This mailing address comes from dated addresses. Use Manage addresses to change it.');
        form.append(addressHelp);
        const saveContact = el('button', { class: 'btn campus-button', type: 'submit' }, 'Save personal information');
        const compare = el('section', { class: 'mt-3 text-break', hidden: true });
        const contactLabels = config.contact_recovery_labels;
        const contactNotice = el('p');
        const contactFields = ['preferred_name', 'phone', 'address'];
        const owner = record.person.id;
        const contactRequest = async (path, method = 'GET', data) => {
            try {
                const body = method === 'POST' ? { ...data, person_id: owner } : data;
                return await request(path, method, body, undefined, false, owner);
            } catch (error) {
                if ([401, 403, 404].includes(error.status)) onDenied?.();
                throw error;
            }
        };
        let conflict = false, comparing = false;
        const contactActive = () => !pageLeaving && form.isConnected;
        form.append(saveContact, contactNotice, compare);
        function contactLayout(current) {
            address.readOnly = !!current.mailing_managed;
            addressHelp.hidden = !current.mailing_managed;
        }
        function showContactConflict() {
            conflict = true; saveContact.disabled = true; compare.hidden = false;
            const feedback = el('p', { role: 'status', tabindex: '-1' }, contactLabels.compare_help);
            const refresh = el('button', { class: 'btn campus-button-outline text-wrap', type: 'button',
                onclick: async () => {
                    if (!contactActive() || comparing || !conflict) return;
                    comparing = true; refresh.disabled = true;
                    const fields = contactFields.map(key => form.elements[key]);
                    fields.forEach(field => { field.readOnly = true; });
                    feedback.setAttribute('role', 'status'); feedback.textContent = contactLabels.loading; feedback.focus();
                    try {
                        const { contact: current } = await readOwnerContact(owner, contactRequest);
                        if (!contactActive()) return;
                        if (current.version < record.contact.version) {
                            throw Object.assign(new Error(), { status: 403 });
                        }
                        const baseline = record.contact;
                        const draft = Object.fromEntries(contactFields.map(key => [key, form.elements[key].value]));
                        const adopt = keep => {
                            if (!contactActive() || !conflict || comparing) return;
                            for (const key of contactFields) {
                                const edited = keep && draft[key] !== baseline[key] && !(key === 'address' && current.mailing_managed);
                                form.elements[key].value = edited ? draft[key] : current[key];
                            }
                            record.contact = current;
                            contactWriter.refreshRevision();
                            fields.forEach(field => { field.readOnly = false; });
                            contactLayout(current);
                            conflict = false; saveContact.disabled = false;
                            compare.replaceChildren(); compare.hidden = true;
                            contactNotice.textContent = ''; contactNotice.setAttribute('role', 'status');
                            saveContact.focus();
                        };
                        const values = el('dl', { class: 'record-summary record-summary-paired' },
                            ...contactFields.map(key => el('div', {}, el('dt', {}, contactLabels[key]),
                                el('dd', {}, current[key] || contactLabels.empty))));
                        const apply = (label, keep) => el('button', { type: 'button',
                            class: 'btn campus-button-outline text-wrap', onclick: () => adopt(keep) }, label);
                        feedback.textContent = contactLabels.ready;
                        compare.replaceChildren(feedback, values,
                            ...(current.mailing_managed ? [el('p', {}, contactLabels.managed)] : []),
                            el('div', { class: 'd-flex flex-wrap gap-2' },
                                apply(contactLabels.keep, true), apply(contactLabels.use_current, false)));
                        feedback.focus();
                    } catch (error) {
                        if (!contactActive()) return;
                        if ([401, 403, 404].includes(error.status)) {
                            feedback.setAttribute('role', 'alert'); feedback.textContent = contactLabels.denied;
                            form.replaceChildren(feedback);
                        } else {
                            fields.forEach(field => { field.readOnly = false; });
                            contactLayout(record.contact);
                            refresh.disabled = false;
                            feedback.setAttribute('role', 'alert'); feedback.textContent = contactLabels.failed;
                        }
                        feedback.focus();
                    } finally { comparing = false; }
                },
            }, contactLabels.refresh);
            compare.replaceChildren(feedback, refresh);
        }
        const receipts = { node: el, person: owner, staff: false };
        const contactWriter = window.createPrivateProfileAction({
            root: form, request: contactRequest, task, status: contactNotice, onConflict: showContactConflict,
        });
        contactWriter.attachReceipts(receipts, 'contact', () => record.contact.version);
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (conflict || !form.reportValidity()) return;
            contactWriter.submit({ ...Object.fromEntries(new FormData(form)), version: record.contact.version },
                saveContact, async (original, checking) => {
                    if (!checking) await contactRequest('/portal/api/contact/', 'POST', original);
                    try {
                        const saved = await readOwnerContact(owner, contactRequest);
                        if (saved?.person?.id !== owner || !Number.isSafeInteger(saved.contact?.version)
                            || saved.contact.version < original.version + (checking ? 1 : 0)) {
                            throw Object.assign(new Error(), { status: 403 });
                        }
                        return { submitted: original, saved };
                    } catch (error) {
                        if (![401, 403, 404].includes(error.status)) throw Object.assign(new Error(), { status: 503 });
                        throw error;
                    }
                }, ({ submitted, saved }) => {
                    if (pageLeaving || !form.isConnected) return;
                    record.contact = saved.contact;
                    for (const key of ['preferred_name', 'phone', 'address']) {
                        if (form.elements[key].value === submitted[key]) form.elements[key].value = record.contact[key];
                    }
                    contactLayout(record.contact);
                    notice(feedbackText('contact_saved', 'Your contact information is up to date.'));
                });
        });
        container.append(surface('Stay connected', form));
        afterContact?.();
        const addresses = el('div');
        addresses.append(el('button', { type: 'button', class: 'btn campus-button', onclick: event => task(() =>
            window.createPersonAddresses({ node: el, request: contactRequest, task, notify: notice, receipts, labels: config.address_recovery_labels })
                .open(addresses, '/portal/api/addresses/', saved => {
                    if (conflict) return;
                    const revision = saved.contact_revision;
                    if (revision && revision.preferred_name === record.contact.preferred_name && revision.phone === record.contact.phone) {
                        record.contact.version = revision.version;
                        contactWriter.refreshRevision();
                    }
                    if (saved.mailing_managed) {
                        record.contact.address = saved.mailing_address;
                        record.contact.mailing_managed = true;
                        address.value = saved.mailing_address;
                        address.readOnly = true;
                        addressHelp.hidden = false;
                    }
                }), event.currentTarget) }, 'Manage addresses'));
        container.append(surface('Dated addresses', addresses));
        const emergency = el('div');
        emergency.append(el('button', { type: 'button', class: 'btn campus-button', onclick: event => task(() =>
            window.createPersonEmergencyContacts({ node: el, request: contactRequest, task, notify: notice, receipts,
                labels: config.emergency_contact_recovery_labels })
                .open(emergency, '/portal/api/emergency-contacts/'), event.currentTarget) }, 'Manage emergency contacts'));
        container.append(surface('Emergency contacts', emergency));
        return area => {
            if (area === 'contact') form.elements.preferred_name?.focus();
            else {
                const host = area === 'addresses' ? addresses : emergency;
                const editor = host.querySelector('form');
                if (editor) (editor.querySelector('input:enabled, textarea:enabled, select:enabled, button:enabled')
                    || editor.querySelector('[role="status"]'))?.focus();
                else host.querySelector('button')?.click();
            }
        };
    }

    function profile(container) {
        container.append(
            surface(
                'Your institutional record',
                el(
                    'dl',
                    { class: 'campus-detail-list' },
                    el(
                        'div',
                        {},
                        el('dt', {}, 'Legal name'),
                        el(
                            'dd',
                            {},
                            `${me.person.given_name} ${me.person.family_name}`,
                        ),
                    ),
                    el(
                        'div',
                        {},
                        el('dt', {}, 'Institutional ID'),
                        el('dd', {}, me.person.institutional_id),
                    ),
                ),
                el(
                    'p',
                    { class: 'campus-muted mt-4 mb-0' },
                    'Contact the registrar for changes to your legal name or assigned institutional ID.',
                ),
            ),
        );
        const openContact = contactEditors(container, me, () => {
            if (me.students.length) {
                const privacy = el('section', { 'aria-label': config.directory_privacy_labels.owner_title });
                container.append(surface(config.directory_privacy_labels.owner_title, privacy));
                requestAnimationFrame(() => {
                    if (pageLeaving || !privacy.isConnected) return;
                    window.createOwnerDirectoryPrivacy({ node: el, request, active: () => !pageLeaving, labels: config.directory_privacy_labels })
                        .mount(privacy, me.person.id, me.students.map(student => student.id));
                });
            }

            const verificationLabels = config.email_verification_labels;
            container.append(surface(verificationLabels.title, el('p', {}, verificationLabels.help),
                el('a', { class: 'btn campus-button-outline', href: '/portal/verify-email/', target: '_blank', rel: 'noopener' },
                    icon('envelope-check'), verificationLabels.open)));
            container.append(
                el(
                    'p',
                    { class: 'campus-muted' },
                    'Your contact information is encrypted and stays attached to your person record.',
                ),
            );
        });
        const education = el('div');
        const educationEditor = window.createPersonEducation({ node: el, request: profileRequest(me?.person?.id),
            task, notify: notice, labels: config.education_recovery_labels })
            .mount(education, '/portal/api/education/', { personId: me?.person?.id });
        const profileRequests = el('section', { 'aria-label': 'Profile update requests' });
        container.append(surface('Requested updates', profileRequests));
        window.createPersonProfileRequests({ node: el, request: profileRequest(me?.person?.id), task, notify: notice }).mount(
            profileRequests, '/portal/api/profile-update-requests/', { personId: me?.person?.id, openEditor: area => {
                if (area === 'photo') return photoEditor.focus();
                if (area === 'education') return educationEditor.open();
                return openContact(area);
            } },
        );
        container.append(surface('Educational background', education));
        const photo = el('div'); container.append(photo);
        const photoEditor = window.createPersonPhotos({ node: el, request: profileRequest(me.person.id), labels: photoLabels })
            .mount(photo, '/portal/api/person/photo/', { owner: me.person.id });
        const notificationPreferences = el('div');
        container.append(surface(notificationLabels.preferences, notificationPreferences));
        void window.createPersonNotificationPreferences({ node: el, request: profileRequest(me.person.id), labels: notificationLabels,
            player: notifications }).mount(notificationPreferences, '/portal/api/notification-preferences/',
            { person: me.person.id, ownerOnly: true, expanded: false });
    }

    function submittedApplications(applications, documentGuards, denyAccess, refreshTarget) {
        const identity = `submitted-answers-${++controlSequence}`;
        const guidance = new Map();
        const detail = el('section', { id: identity, class: 'campus-application-answers mt-4', hidden: true,
            'aria-labelledby': `${identity}-title` });
        let serial = 0, opener = null, returnTo = null, loading = false, revisionEditor = null;
        const programLabel = application => application.program_title
            ? [application.program_code, application.program_title].filter(Boolean).join(' · ')
            : programName(application.program_id);
        const termLabel = application => application.term_code || termName(application.entry_term_id);
        function close() {
            if (revisionEditor && !revisionEditor.beforeLeave()) return false;
            revisionEditor = null; serial++; loading = false;
            detail.replaceChildren(); detail.hidden = true;
            opener?.setAttribute('aria-expanded', 'false'); opener?.removeAttribute('aria-busy');
            if (returnTo?.isConnected) returnTo.focus();
            else if (opener?.isConnected) opener.focus();
            opener = returnTo = null; return true;
        }
        const historyArea = el('div');
        const history = window.createApplicantApplicationHistory({ node: el, request, task }).mount(historyArea, { beforeOpen: close });
        async function view(application, trigger, retry = false, shortcut = null) {
            if (opener === trigger && shortcut && !retry) {
                returnTo = shortcut;
                detail.querySelector('h3').focus();
                return;
            }
            if (opener === trigger && !retry) { close(); return; }
            if (opener === trigger && loading) return;
            if (revisionEditor && !revisionEditor.beforeLeave()) return;
            history.close({ focus: false });
            revisionEditor = null;
            const ticket = ++serial;
            opener?.setAttribute('aria-expanded', 'false'); opener?.removeAttribute('aria-busy');
            opener = trigger; returnTo = shortcut; loading = true;
            trigger.setAttribute('aria-expanded', 'true'); trigger.setAttribute('aria-busy', 'true');
            const title = el('h3', { id: `${identity}-title`, tabindex: '-1', class: 'application-review-title' }, 'Submitted answers');
            const status = el('p', { class: 'campus-muted', role: 'status' }, 'Loading your answers…');
            const content = el('div');
            detail.replaceChildren(
                el('div', { class: 'campus-application-answer-heading' }, title,
                    el('button', { class: 'btn campus-button-outline btn-sm', type: 'button', onclick: close }, 'Close answers')),
                el('p', { class: 'campus-muted' }, `${programLabel(application)} · ${termLabel(application)}`), status, content,
            );
            detail.hidden = false; title.focus();
            try {
                const ownerRead = profileRequest(application.person_id);
                const record = await ownerRead(`/portal/api/applications/${application.id}/answers/`);
                if (ticket !== serial || pageLeaving || !detail.isConnected) return;
                if (record.application_id !== application.id || record.submission_id !== application.submission_id) {
                    return denyAccess();
                }
                title.textContent = record.form.name;
                content.replaceChildren();
                revisionEditor = window.createApplicationRevisions({ node: el, request: ownerRead, task, notify: notice })
                    .mount(content, application.id, { initiallyOpen: true, initialRecord: record, onReadDenied: denyAccess,
                        onSubmitted: () => guidance.get(application.id)?.refreshNextSteps() });
                status.className = 'visually-hidden'; status.textContent = 'Your submitted answers are ready.';
            } catch (failure) {
                if (ticket !== serial || pageLeaving || !detail.isConnected) return;
                if ([401, 403, 404].includes(failure.status)) return denyAccess();
                const error = el('p', { class: 'alert alert-danger', role: 'alert', tabindex: '-1' },
                    'We couldn’t load these answers. Try again, or contact admissions.');
                status.textContent = '';
                content.replaceChildren(error, el('button', { class: 'btn campus-button-outline', type: 'button',
                    onclick: () => view(application, trigger, true, returnTo) }, 'Try again'));
                error.focus();
            } finally {
                if (ticket === serial) { loading = false; trigger.removeAttribute('aria-busy'); }
            }
        }
        documentGuards?.push({ beforeLeave: checking => revisionEditor?.beforeLeave(checking) ?? true });
        const documentArea = el('div');
        const rows = applications.map(application => {
            const answers = application.submission_id ? el('button', { class: 'btn campus-button-outline btn-sm', type: 'button',
                'aria-label': `View answers for ${programLabel(application)} · ${termLabel(application)}`,
                'aria-expanded': 'false', 'aria-controls': identity,
                onclick: event => view(application, event.currentTarget) }, 'View answers')
                : el('span', { class: 'campus-muted' }, 'No form answers');
            const next = el('div', { class: 'campus-application-progress' });
            const showProgress = status => {
                const progress = window.campusApplicationProgress(status);
                const children = [el('span', { class: `campus-chip${progress.positive ? ' success' : ''}` }, progress.label),
                    el('p', { class: 'campus-muted mb-0' }, progress.next)];
                if (progress.href) children.push(el('a', { href: progress.href }, 'My campus'));
                next.replaceChildren(...children);
            };
            showProgress(application.status);
            const steps = el('div');
            const guard = window.createAdmissionCasework({ node: el, request, task, notify: notice,
                uploadLabels: config.document_upload_recovery_labels })
                .applicant(steps, application, `${programLabel(application)} · ${termLabel(application)}`, documentArea, result => {
                    application.status = result.application_status; showProgress(application.status);
                }, application.submission_id ? shortcut => view(application, answers, false, shortcut) : null,
                current => refreshTarget(application, current));
            documentGuards?.push(guard);
            guidance.set(application.id, guard);
            const records = el('div', { class: 'd-flex flex-wrap gap-2' }, answers,
                history.trigger(application.id, `${programLabel(application)} · ${termLabel(application)}`, () => guard.openNextSteps()));
            return [programLabel(application), termLabel(application), next, steps, records];
        });
        return surface('Your applications', table(['Program', 'Entry term', 'Progress', 'Next steps', window.applicationHistoryLabels.records], rows,
            'Your admissions applications'), documentArea, detail, historyArea);
    }

    function takeFeeReference() {
        const url = new URL(location.href);
        const feeReference = url.searchParams.get('fee');
        if (feeReference !== null) {
            url.searchParams.delete('fee');
            history.replaceState(history.state, '', url.pathname + url.search + url.hash);
        }
        return feeReference;
    }

    function applicantContactRequests(container, owner) {
        const labels = window.profileRequestLabels;
        const panels = el('div');
        const editors = el('div');
        const status = el('p', { role: 'status', tabindex: '-1' });
        let navigate = null, loading = false, revoked = false;
        const denied = () => {
            revoked = true;
            panels.replaceChildren();
            editors.replaceChildren();
            navigate = null;
            status.textContent = config.contact_recovery_labels.denied;
            status.focus();
        };
        const live = () => !revoked && !pageLeaving && editors.isConnected && me?.person?.id === owner;
        const openEditor = async area => {
            if (!live() || loading) return;
            if (navigate) return navigate(area);
            loading = true;
            status.textContent = config.contact_recovery_labels.loading;
            try {
                const record = await readOwnerContact(owner);
                if (!live()) return;
                navigate = contactEditors(editors, record, null, denied);
                status.textContent = '';
                navigate(area);
            } catch (error) {
                if (!live()) return;
                if ([401, 403, 404].includes(error.status)) return denied();
                status.textContent = labels.contact_failed;
                status.focus();
            } finally { loading = false; }
        };
        for (const [area, name] of Object.entries(labels.contact_requests)) {
            const panel = el('section', { 'aria-label': name, class: 'mb-3' });
            panel.append(el('button', { type: 'button', class: 'btn campus-button-outline', onclick: () => {
                if (!live()) return;
                panel.replaceChildren();
                window.createPersonProfileRequests({ node: el, request: profileRequest(me?.person?.id), task, notify: notice }).mount(
                    panel, '/portal/api/profile-update-requests/', { personId: me?.person?.id, area, openEditor, showHeading: false, onDenied: denied },
                );
            } }, name));
            panels.append(panel);
        }
        container.append(surface(labels.contact_title, panels, status, editors));
    }

    function applications(container) {
        if (config.signedIn && config.email_verification_required) {
            const verification = el('div'); container.append(verification);
            window.createEmailVerification({ request, labels: config.email_verification_labels })
                .mount(verification, { inline: true, loginUrl: config.loginUrl });
        }
        const saved = el('div'); let documentGuards = [];
        let identityUpdates = null;
        let boundaries = [];
        const refreshApplications = (selected = false) => {
            documentGuards = [];
            saved.replaceChildren(...(me?.applications.length ? [submittedApplications(
                me.applications, documentGuards, denyAccess, (application, current) => reloadApplications([], {
                    id: application.id, submission_id: application.submission_id, fromGuidance: true,
                }, current),
            )] : []));
            if (selected) {
                saved.append(button(config.application_receipt_labels.latest, () => reloadApplications([])));
                return;
            }
            if (!boundaries.length && !me?.nextAfter) return;
            const labels = window.profileRequestLabels;
            const pages = el('nav', { class: 'd-flex flex-wrap gap-2 mb-3', 'aria-label': labels.application_pages });
            if (boundaries.length) pages.append(button(labels.newer, () => reloadApplications(boundaries.slice(0, -1))));
            if (me.nextAfter) pages.append(button(labels.older, () => reloadApplications([...boundaries, me.nextAfter])));
            saved.append(pages);
        };
        refreshApplications(!!me?.selectedApplication); container.append(saved);
        const receipts = me?.person?.id && window.applicationReceipts(request, config.application_receipt_labels, me.person.id);
        if (receipts) container.append(surface(config.application_receipt_labels.reference,
            receipts.finder(undefined, (receipt, active) => reloadApplications([], receipt, active))));
        if (config.signedIn) {
            const labels = window.profileRequestLabels;
            if (me?.person?.id) applicantContactRequests(container, me.person.id);
            const identity = el('section', { 'aria-label': labels.identity_requests });
            identity.append(el('p', { class: 'campus-muted' }, labels.application_help),
                el('button', { type: 'button', class: 'btn campus-button-outline', onclick: () => {
                    identity.replaceChildren();
                    identityUpdates = window.createPersonProfileRequests({ node: el, request: profileRequest(me?.person?.id), task, notify: notice })
                        .mount(identity, '/portal/api/profile-update-requests/', { personId: me?.person?.id, area: 'identity', showHeading: false });
                } }, labels.identity_requests));
            container.append(surface(labels.identity_requests, identity));
            const photoRequests = el('section', { 'aria-label': labels.photo_requests });
            const photo = el('div');
            let photoEditor = null;
            photoRequests.append(el('button', { type: 'button', class: 'btn campus-button-outline', onclick: () => {
                photoRequests.replaceChildren();
                window.createPersonProfileRequests({ node: el, request: profileRequest(me?.person?.id), task, notify: notice }).mount(
                    photoRequests, '/portal/api/profile-update-requests/', { personId: me?.person?.id,
                        area: 'photo', showHeading: false,
                        onDenied: () => { photoEditor?.dispose(); photoEditor = null; photo.replaceChildren(); },
                        openEditor: () => {
                            photoEditor ??= window.createPersonPhotos({ node: el, request: profileRequest(me.person.id), labels: photoLabels })
                                .mount(photo, '/portal/api/person/photo/', { owner: me.person.id });
                            photoEditor.focus();
                        },
                    },
                );
            } }, labels.photo_requests));
            container.append(surface(labels.photo_requests, photoRequests, photo));
            const education = el('div');
            const editor = window.createPersonEducation({ node: el, request: profileRequest(me?.person?.id),
                task, notify: notice, labels: config.education_recovery_labels })
                .mount(education, '/portal/api/education/', { personId: me?.person?.id });
            const updates = el('section', { 'aria-label': 'Education update requests' });
            const open = el('button', { type: 'button', class: 'btn campus-button-outline', onclick: () => {
                updates.replaceChildren();
                window.createPersonProfileRequests({ node: el, request: profileRequest(me?.person?.id), task, notify: notice }).mount(
                    updates, '/portal/api/profile-update-requests/', { personId: me?.person?.id,
                        area: 'education', openEditor: () => editor.open(),
                    },
                );
            } }, 'Education update requests');
            updates.append(open);
            container.append(surface('Educational background',
                el('p', { class: 'campus-muted' }, 'Keep institutions attended in one place for your applications. Open the list to check admissions feedback or requested changes.'),
                education, updates));
        }
        let statusRequest = 0;
        const status = el('p', { class: 'campus-muted mb-0', role: 'status', 'aria-atomic': 'true' });
        function denyAccess() {
            if (!container.isConnected || pageLeaving) return;
            statusRequest++;
            applicationRequest++;
            me = null;
            notifications?.clear();
            const denied = el('p', { role: 'alert', tabindex: '-1' }, window.profileRequestLabels.application_denied);
            container.replaceChildren(denied);
            denied.focus();
        }
        async function reloadApplications(target = null, selected = null, active = () => true) {
            if (identityUpdates && !identityUpdates.beforeLeave()) return;
            if (documentGuards.some(guard => !guard.beforeLeave(true))) return;
            const ticket = ++statusRequest;
            status.textContent = 'Checking your application status…';
            try {
                const result = await readApplicationContext(me.person.id, target?.at(-1), selected);
                if (ticket !== statusRequest || pageLeaving || !saved.isConnected || !me) return;
                if (!active()) { status.textContent = ''; return; }
                if ((identityUpdates && !identityUpdates.beforeLeave()) || documentGuards.some(guard => !guard.beforeLeave())) {
                    status.textContent = window.profileRequestLabels.page_retained;
                    return;
                }
                me.applications = result.items;
                me.nextAfter = result.next_after;
                me.selectedApplication = selected ? {
                    id: selected.id, submission_id: selected.submission_id, fromFee: selected.fromFee,
                    fromGuidance: selected.fromGuidance,
                } : null;
                boundaries = target || [];
                refreshApplications(!!selected);
                if (target) {
                    const heading = saved.querySelector('h2') || saved.querySelector('button');
                    if (heading) { if (heading.tagName === 'H2') heading.tabIndex = -1; heading.focus(); }
                    status.textContent = selected ? (selected.fromFee ? config.service_fee_labels.application_selected
                        : selected.fromGuidance ? config.application_receipt_labels.refreshed : config.application_receipt_labels.selected)
                        : window.profileRequestLabels.page_loaded + ' ' + (boundaries.length + 1);
                    return;
                }
                status.textContent = result.items.length ? 'Your application status is up to date.' : 'No applications found.';
            } catch (error) {
                if (ticket !== statusRequest || pageLeaving || !saved.isConnected) return;
                if (!active()) { status.textContent = ''; return; }
                if ([401, 403, 404].includes(error.status)) {
                    return denyAccess();
                }
                status.textContent = 'Status could not be refreshed. Your application list is unchanged. Please try again.';
            }
        }
        if (config.signedIn) {
            container.insertBefore(el('div', { class: 'd-flex flex-wrap gap-3 align-items-center mb-3' },
                button('Refresh status', () => {
                    const selected = me?.selectedApplication;
                    return reloadApplications(selected || boundaries.length ? boundaries : null, selected);
                }),
                el('a', { class: 'btn campus-button-outline', href: '/portal/admissions-updates/' }, 'Admissions updates'),
                status), saved);
        }
        const form = el('form');
        const program = control(
            form,
            'program_id',
            'Choose your academic program',
            'select',
            { required: true },
        );
        selectOptions(
            program,
            config.programs.map((item) => ({
                id: item.id,
                label: `${item.title}${item.form_id ? '' : config.application_receipt_labels.program_closed}`,
            })),
        );
        const requested = new URLSearchParams(location.search).get('program');
        if (requested) program.value = requested;
        const term = control(
            form,
            'entry_term_id',
            'When would you like to begin?',
            'select',
            { required: true },
        );
        selectOptions(
            term,
            config.terms.map((item) => ({ id: item.id, label: item.code })),
        );
        const requestedTerm = new URLSearchParams(location.search).get('term');
        if (requestedTerm) term.value = requestedTerm;
        form.append(
            el(
                'button',
                { class: 'btn campus-button', type: 'submit' },
                config.signedIn
                    ? 'Continue to your application'
                    : 'See your next step',
                icon('arrow-right'),
            ),
        );
        let applicationRequest = 0, locked = false, draft = null, selectedFee = null, resumeRequest = 0;
        function openAppliedApplication(id, current) {
            if (!locked && current()) return reloadApplications([], { id, fromFee: true }, () => !locked && current());
        }
        function changeTarget(programId, termId) {
            if (!draft || (draft.program === programId && draft.term === termId)) return true;
            if (locked || (draft.edited && !window.confirm(config.application_receipt_labels.change_intake))) {
                program.value = draft.program;
                term.value = draft.term;
                return false;
            }
            draft = null;
            return true;
        }
        if (config.signedIn) {
            const feeReference = takeFeeReference();
            const fees = el('section', { class: 'mt-3', 'aria-label': config.service_fee_labels.title });
            container.append(fees);
            requestAnimationFrame(() => { if (!fees.isConnected) return; void task(() => serviceFees.ownerList(fees, 'application', async (fee, currentRow) => {
                if (locked) return;
                if (draft && draft.program === fee.target.program_id && draft.term === fee.target.term_id) {
                    next.focus();
                    return;
                }
                const ticket = applicationRequest, resume = ++resumeRequest;
                let selected = config.programs.find(item => item.id === fee.target.program_id);
                if (!selected) {
                    const result = await request(`/portal/api/programs/?${new URLSearchParams({ q: fee.target.program_id })}`);
                    if (!currentRow() || locked || ticket !== applicationRequest || resume !== resumeRequest) return;
                    selected = result.items.find(item => item.id === fee.target.program_id);
                    if (!selected) throw new Error(config.service_fee_labels.contact);
                    config.programs.push(selected);
                }
                if (![...program.options].some(option => option.value === selected.id)) {
                    program.append(el('option', { value: selected.id }, selected.title));
                }
                if (![...term.options].some(option => option.value === fee.target.term_id)) {
                    config.terms.push({ id: fee.target.term_id, code: fee.labels.term });
                    term.append(el('option', { value: fee.target.term_id }, fee.labels.term));
                }
                if (!changeTarget(fee.target.program_id, fee.target.term_id)) return;
                selectedFee = fee.fee_id;
                program.value = fee.target.program_id; term.value = fee.target.term_id;
                form.requestSubmit();
            }, me.person.id, openAppliedApplication, feeReference)); });
        }
        const next = el('div', { class: 'mt-4' });
        const finder = programFinder(program, () => applicationRequest);
        const termFinder = window.createTermFinder({ node: el, request, labels: registrationLabels,
            select: term, terms: config.terms, active: () => !locked && !pageLeaving });
        function onLockChange(value) {
            locked = value;
            termFinder.inert = finder.inert = value;
            program.disabled = term.disabled = one('[type="submit"]', form).disabled = value;
        }
        const selectionChanged = () => {
            if (!changeTarget(program.value, term.value) || draft) return;
            applicationRequest++;
            selectedFee = null;
            next.replaceChildren();
        };
        program.addEventListener('change', selectionChanged);
        term.addEventListener('change', selectionChanged);
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            task(
                async () => {
                    if (locked || !form.reportValidity() || !changeTarget(program.value, term.value)) return;
                    if (draft) {
                        next.focus();
                        return;
                    }
                    const selected = config.programs.find(
                        (item) => item.id === program.value,
                    );
                    next.replaceChildren();
                    if (!selected?.form_id) {
                        next.append(
                            empty(
                                'This application isn’t open just yet.',
                                'Please contact admissions for the next application opportunity for this program.',
                            ),
                        );
                        return;
                    }
                    if (!config.signedIn) {
                        next.append(
                            surface(
                                'A small first step. A world of possibility.',
                                el(
                                    'p',
                                    {},
                                    'Create a secure account or sign in to complete your program’s application. Your answers stay private.',
                                ),
                                el(
                                    'div',
                                    { class: 'campus-actions' },
                                    el(
                                        'a',
                                        {
                                            class: 'btn campus-button',
                                            href: `/register/?${new URLSearchParams({ program: program.value, term: term.value })}`,
                                        },
                                        config.application_auth_labels.apply,
                                    ),
                                    el(
                                        'a',
                                        {
                                            class: 'btn campus-button-outline',
                                            href: `${config.loginUrl || '/login/'}?${new URLSearchParams({ continue: 'apply', program: program.value, term: term.value })}`,
                                        },
                                        config.application_auth_labels.login,
                                    ),
                                ),
                            ),
                        );
                        return;
                    }
                    const programId = program.value, termId = term.value, serial = ++applicationRequest;
                    const schema = await request(
                        `/sis/forms/programs/${programId}/active/`,
                    );
                    if (serial !== applicationRequest || programId !== program.value || termId !== term.value) return;
                    const active = () => serial === applicationRequest && !pageLeaving && next.isConnected
                        && programId === program.value && termId === term.value;
                    if (!active()) return;
                    if (!window.applicationFormMatches(schema, programId)) {
                        throw new Error(config.application_receipt_labels.unavailable_application);
                    }
                    const prepare = () => request('/portal/api/service-fees/prepare/', 'POST', {
                        purpose: 'application', person_id: me.person.id, program_id: programId, term_id: termId,
                    });
                    const labels = config.service_fee_labels;
                    let fee;
                    try {
                        fee = selectedFee ? await request(`/portal/api/service-fees/${selectedFee}/`) : await prepare();
                    } catch (error) {
                        if (!active()) return;
                        if (![401, 403].includes(error.status)) throw error;
                        const denial = el('p', { role: 'alert', tabindex: '-1' }, labels.owner_denied);
                        container.replaceChildren(denial);
                        notifications?.clear();
                        me = null;
                        denial.focus();
                        return;
                    }
                    if (!active()) return;
                    let reference = selectedFee || fee?.fee_id;
                    const matches = data => window.applicationFeeMatches(data, programId, termId, reference);
                    if (selectedFee && fee?.fee_id === selectedFee && fee.applied_to && fee.purpose === 'application'
                        && fee.target?.program_id === programId && fee.target?.term_id === termId) {
                        const message = el('p', { role: 'status', tabindex: '-1' }, labels.application_used);
                        next.replaceChildren(message, button(labels.open_application,
                            () => openAppliedApplication(fee.applied_to, () => active() && message.isConnected)));
                        message.focus();
                        return;
                    }
                    if (matches(fee)) selectedFee = reference;
                    const mount = async currentFee => {
                        if (!active()) return;
                        next.replaceChildren();
                        async function recheckFee() {
                            if (!active()) return;
                            const feedback = el('p', { role: 'status', tabindex: '-1' }, labels.application_checking);
                            const changed = el('p', { class: 'alert alert-info' }, labels.application_changed);
                            const gate = el('div', { tabindex: '-1' });
                            next.replaceChildren(changed, feedback, gate);
                            feedback.focus();
                            try {
                                if (!reference) {
                                    await readApplicationContext(me.person.id);
                                    if (!active() || !gate.isConnected) return;
                                }
                                const fresh = reference
                                    ? await request(`/portal/api/service-fees/${reference}/`) : await prepare();
                                if (!active() || !gate.isConnected) return;
                                if (!reference) reference = fresh.fee_id;
                                if (matches(fresh)) selectedFee = reference;
                                feedback.remove();
                                await serviceFees.ownerGate(gate, fresh, async checked => {
                                    if (!active() || !gate.isConnected) return;
                                    currentFee = checked;
                                    next.replaceChildren(el('p', { role: 'status' }, labels.application_resumed), editor);
                                    editor.querySelector('input:not(:disabled), select:not(:disabled), textarea:not(:disabled), button')?.focus();
                                }, checked => {
                                    if (matches(checked)) return true;
                                    draft = null;
                                    changed.remove();
                                    return false;
                                });
                                if (gate.isConnected && gate.getAttribute('role') === 'region') gate.focus();
                            } catch (error) {
                                if (!active() || !gate.isConnected) return;
                                if ([401, 403, 404].includes(error.status)) {
                                    const denial = el('p', { role: 'alert', tabindex: '-1' }, labels.owner_denied);
                                    draft = null;
                                    next.replaceChildren(denial);
                                    denial.focus();
                                    return;
                                }
                                const retry = el('button', { type: 'button', class: 'btn campus-button-outline',
                                    onclick: event => task(recheckFee, event.currentTarget) }, labels.application_recheck);
                                gate.replaceChildren(el('p', { role: 'alert' }, labels.application_unavailable), retry);
                                feedback.remove();
                                retry.focus();
                            }
                        }
                        const intake = window.createApplicationIntake({
                            fields: schema.fields, layout: schema.layout || [], run: task,
                            primaryClass: 'btn campus-button', secondaryClass: 'btn campus-button-outline',
                            recheckFee,
                            onLockChange: (value, finished) => {
                                if (active() && finished) draft = null;
                                onLockChange(value);
                            },
                            recovery: receipts.recovery(() => currentFee.required ? currentFee.fee_id : schema.submission_id,
                                schema.id, programId, termId),
                            submit: answers => request(`/sis/forms/${schema.id}/submissions/`, 'POST', {
                                submission_id: currentFee.required ? currentFee.fee_id : schema.submission_id, person_id: me.person.id,
                                program_id: programId, entry_term_id: termId, answers,
                            }),
                            complete: async () => {
                                selectedFee = null;
                                next.replaceChildren(
                                    empty(
                                        'You’re one step closer.',
                                        `Your application to ${programName(programId)} has been submitted. Admissions will review your next steps.`,
                                    ),
                                );
                                const confirmation = el('p', { class: 'text-break', tabindex: '-1', role: 'status' },
                                    config.application_receipt_labels.reference + ' · ' + (currentFee.required ? currentFee.fee_id : schema.submission_id));
                                next.append(confirmation);
                                confirmation.focus();
                                await reloadApplications();
                                if (pageLeaving || !saved.isConnected) return;
                                notice(
                                    feedbackText('application_submitted', 'Application submitted. Here’s to your next chapter.'),
                                );
                            },
                        });
                        const editor = surface(
                            schema.name,
                            el('p', { class: 'campus-muted' }, `${programName(programId)} · ${termName(termId)}`),
                            intake,
                        );
                        const currentDraft = { program: programId, term: termId, edited: false };
                        draft = currentDraft;
                        const markEdited = () => { currentDraft.edited = true; };
                        intake.addEventListener('input', markEdited);
                        intake.addEventListener('change', markEdited);
                        next.append(editor);
                        next.tabIndex = -1;
                        next.focus();
                    };
                    const gate = el('div');
                    next.replaceChildren(gate);
                    await serviceFees.ownerGate(gate, fee, mount, matches);
                },
                one('[type="submit"]', form),
            );
        });
        container.append(
            surface(
                'Make this path your own',
                el(
                    'ol',
                    { class: 'campus-step-list mb-4' },
                    el('li', {}, 'Choose a program and entry term.'),
                    el('li', {}, 'Complete the questions for your program.'),
                    el('li', {}, 'Submit, then follow your progress here.'),
                ),
                finder,
                termFinder,
                form,
                next,
            ),
        );
    }

    function programFinder(program, generation) {
        const labels = config.application_receipt_labels;
        const details = el('details', { class: 'mb-4' },
            el('summary', { class: 'campus-text-link mb-3' }, labels.program_search));
        const form = el('form');
        const search = control(form, 'program_search', labels.program_query, 'search', { maxlength: 80 });
        const status = el('p', { class: 'campus-muted mt-3', role: 'status', tabindex: '-1', 'aria-atomic': 'true' });
        const retry = el('button', { type: 'button', class: 'btn campus-button-outline', hidden: true }, labels.program_retry);
        const more = el('button', { type: 'button', class: 'btn campus-button-outline', hidden: true }, labels.program_more);
        const identifier = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
        const live = () => !pageLeaving && details.isConnected && !details.inert && !program.disabled;
        let serial = 0, failed = null, busy = false, accepted = '';
        let after = config.programs[99]?.id || '';
        let matches = new Set(config.programs.slice(0, 100).map(item => item.id));
        function update() {
            more.hidden = busy || !!failed || !after || search.value.trim() !== accepted;
            retry.hidden = !failed;
        }
        function announce(message, alert = false) {
            status.setAttribute('role', alert ? 'alert' : 'status');
            status.textContent = message;
        }
        function cancel() {
            serial++;
            busy = false;
            failed = null;
            announce('');
            update();
        }
        function valid(data, query) {
            let last = query.after;
            return Array.isArray(data?.items) && data.items.length <= 100 && data.items.every(item => {
                if (!identifier(item?.id) || item.id <= last || (query.after && matches.has(item.id))
                    || typeof item.title !== 'string' || !item.title.trim()
                    || typeof item.code !== 'string' || !item.code.trim()
                    || !(item.form_id === null || identifier(item.form_id))) return false;
                last = item.id;
                return true;
            }) && (data.next_after === null || data.items.length === 100 && data.next_after === last);
        }
        async function load(query) {
            if (!live()) return;
            const ticket = generation(), operation = ++serial;
            const current = () => operation === serial && live() && ticket === generation();
            if ([retry, more].includes(document.activeElement)) status.focus();
            failed = null;
            busy = true;
            update();
            announce(labels.program_loading);
            try {
                const params = new URLSearchParams({ q: query.q });
                if (query.after) params.set('after', query.after);
                const result = await request('/portal/api/programs/?' + params);
                if (!current()) return;
                if (!valid(result, query)) throw new Error();
                if (query.link && !result.items.some(item => item.id === query.link)) {
                    announce(labels.program_missing, true);
                    return;
                }
                const known = new Map(config.programs.map(item => [item.id, item]));
                const selected = query.link || program.value;
                const choices = new Set(query.after ? matches : []);
                for (const item of result.items) {
                    known.set(item.id, item);
                    choices.add(item.id);
                }
                const ids = [...choices];
                if (selected && !choices.has(selected)) ids.unshift(selected);
                const options = ids.map(value => {
                    const item = known.get(value);
                    return el('option', { value }, item.title + (item.form_id ? '' : labels.program_closed));
                });
                program.replaceChildren(el('option', { value: '' }, labels.program_choose), ...options);
                program.value = selected;
                config.programs = [...known.values()];
                matches = choices;
                accepted = query.q;
                after = result.next_after || '';
                announce(labels.program_loaded.replace('{count}', String(matches.size)));
            } catch {
                if (!current()) return;
                failed = query;
                announce(labels.program_failed, true);
                if (details.open) status.focus();
            } finally {
                if (operation === serial) {
                    busy = false;
                    if (ticket !== generation()) announce('');
                    update();
                }
            }
        }
        form.append(el('button', { class: 'btn campus-button-outline', type: 'submit' }, labels.program_find));
        form.addEventListener('submit', event => {
            event.preventDefault();
            void load({ q: search.value.trim(), after: '' });
        });
        search.addEventListener('input', cancel);
        program.addEventListener('change', cancel);
        retry.addEventListener('click', () => { if (failed && !busy) void load(failed); });
        more.addEventListener('click', () => {
            if (!more.hidden && !busy && after && accepted === search.value.trim()) void load({ q: accepted, after });
        });
        details.append(form, status, retry, more);
        update();
        const requested = new URLSearchParams(location.search).get('program');
        if (requested && !program.value) {
            details.open = true;
            if (identifier(requested)) {
                search.value = requested;
                const initial = serial;
                requestAnimationFrame(() => {
                    if (serial === initial && !program.value) void load({ q: requested, after: '', link: requested });
                });
            } else announce(labels.program_missing, true);
        }
        return details;
    }

    function advisingAction(container, key, title, mount) {
        const host = el('div');
        function show() {
            if (!container.isConnected) return;
            if (!container[key]) {
                open.remove();
                container[key] = mount(host);
            }
            return host;
        }
        const open = button(title, show, true);
        container.append(open, host);
        return show;
    }

    function appointmentAction(container, student, pursuit, advisor = false, onDenied = null) {
        const labels = JSON.parse(document.getElementById('advising-appointment-labels').textContent);
        return advisingAction(container, 'appointmentEditor', labels.title, host =>
            window.createAdvisingAppointments({ node: el, request, labels }).mount(host,
                `/portal/api/${advisor ? 'advising/' : ''}students/${student}/programs/${pursuit}/appointments/`,
                { student, pursuit, owner: !advisor, portal: true, onDenied }));
    }

    function checkInAction(container, student, pursuit, advisor = false, onDenied = null) {
        const labels = JSON.parse(document.getElementById('advising-checkin-labels').textContent);
        return advisingAction(container, 'checkInEditor', labels.title, host =>
            window.createAdvisingCheckIns({ node: el, request }).mount(host,
                `/portal/api/${advisor ? 'advising/' : ''}students/${student}/programs/${pursuit}/checkins/`,
                { student, pursuit, owner: !advisor, portal: true, onDenied }));
    }

    const graduateRegistration = window.createGraduateRegistration?.({ node: el, request, task,
        labels: config.graduate_registration_labels, prefix: '/portal/api',
        openDrawer: title => { const body = el('div'); dialog(title, body); return body; } });

    async function readStudentLinks(owner = null) {
        const context = await profileRequest(owner)('/portal/api/student-links/');
        const students = context?.students;
        if (!Array.isArray(students) || students.length > 20
            || students.some(item => typeof item?.id !== 'string' || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(item.id))
            || new Set(students.map(item => item.id)).size !== students.length) {
            throw Object.assign(new Error(), { status: 403 });
        }
        return students;
    }

    function withStudentLinks(container, mount) {
        const labels = JSON.parse(document.getElementById('workflow-recovery-labels').textContent);
        const message = el('p', { role: 'status', tabindex: '-1' }, labels.student_links_loading);
        const retry = button(labels.student_links_retry, load);
        retry.hidden = true;
        container.append(message, retry);
        const active = () => !pageLeaving && message.isConnected && container.contains(message);
        async function load() {
            if (!active()) return;
            const returning = !retry.hidden;
            retry.hidden = true;
            message.setAttribute('role', 'status');
            message.textContent = labels.student_links_loading;
            let students;
            try {
                students = await readStudentLinks();
            } catch (error) {
                if (!active()) return;
                const denied = [401, 403, 404].includes(error.status);
                message.textContent = denied ? labels.denied : labels.student_links_failed;
                message.setAttribute('role', 'alert');
                retry.hidden = denied;
                message.focus();
                return;
            }
            if (!active()) return;
            container.replaceChildren();
            mount(container, students);
            if (returning) {
                container.tabIndex = -1;
                container.focus();
            }
        }
        requestAnimationFrame(() => void load());
    }

    function advising(container, students) {
        const labels = JSON.parse(document.getElementById('advising-workspace-labels').textContent);
        const availabilityLabels = JSON.parse(document.getElementById('advising-availability-labels').textContent);
        let closePrivacy = null;
        function privacyCheck(item, current) {
            const privacyLabels = config.directory_privacy_labels;
            const noticeHost = el('div');
            const disclosure = el('details', { class: 'mt-2 mb-3', 'data-advisee-privacy': '' },
                el('summary', { 'aria-label': privacyLabels.privacy_check.replace('{name}', () => item.name) },
                    privacyLabels.check), noticeHost);
            const notice = window.createStudentDirectoryPrivacyNotice({ node: el, labels: privacyLabels,
                active: () => current() && disclosure.open,
                request: async () => {
                    const data = await request(`/portal/api/advising/students/${item.student_id}/programs/${item.pursuit_id}/directory-privacy/`);
                    if (data?.pursuit_id !== item.pursuit_id) throw Object.assign(new Error(), { status: 403 });
                    return data;
                },
            });
            function close() {
                disclosure.open = false;
                notice.clear();
                if (closePrivacy === close) closePrivacy = null;
            }
            disclosure.addEventListener('toggle', () => {
                if (!current() || !disclosure.open) { close(); return; }
                if (closePrivacy && closePrivacy !== close) closePrivacy();
                closePrivacy = close;
                notice.mount(noticeHost, item.student_id);
            });
            return disclosure;
        }
        return window.createAdvisingWorkspace({ node: el, request, labels, active: () => !pageLeaving,
            renderProgress: renderPortalProgress, renderStanding, privacyCheck,
            actions: (host, item, guard) => {
                host.append(privacyCheck(item, guard.active));
                checkInAction(host, item.student_id, item.pursuit_id, true, guard.denied);
                appointmentAction(host, item.student_id, item.pursuit_id, true, guard.denied);
            },
            afterProgress: (host, item, guard) => {
                window.createEnrollmentLoadReview({ node: el, request, isCurrent: guard.active, onDenied: guard.denied,
                    task: run => run().catch(() => { if (guard.active()) guard.failed?.(); })
                })(host, `/portal/api/advising/students/${item.student_id}/programs/${item.pursuit_id}/load/`, { canFindDetermination: true });
                if (graduateRegistration) host.append(button(config.graduate_registration_labels.open_approvals, () => {
                    if (!guard.active()) return;
                    return graduateRegistration.choose(item.student_id, item.pursuit_id, async () => {
                        window.bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide(); guard.refresh();
                    });
                }));
            },
            mountAvailability: host => window.createAdvisingAvailability({ node: el, request, labels: availabilityLabels })
                .manage(host, '/portal/api/advising-availability/', { portal: true }),
        }).mount(container, { studentLink: students.length > 0 });
    }
    function renderStanding(container, data, owner = null) {
        container.replaceChildren(el("h2", {}, "Academic standing"));
        if (!data || !Array.isArray(data.items)) {
            container.append(el("p", {}, "Standing information is unavailable. Contact the registrar.")); return;
        }
        const historical = data.pursuit_status === "closed";
        if (historical) container.append(el("p", { class: "campus-muted" }, "Standing retained for this closed program pursuit."));
        const current = historical ? data.items : data.items.filter(row => row.starts_on <= data.as_of && (!row.ends_on || row.ends_on >= data.as_of));
        const card = row => el("article", { class: "portal-progress-card" }, el("h3", {}, row.title),
            el("p", { class: "campus-muted" }, `${row.code} · ${row.starts_on} through ${row.ends_on || "open"}`));
        if (!current.length) container.append(el("p", {}, "No academic standing is recorded for this date."));
        current.forEach(row => container.append(card(row)));
        const other = data.items.filter(row => !current.includes(row));
        if (other.length) container.append(el("details", { class: "mt-3" }, el("summary", {}, "Other recorded periods"), ...other.map(card)));
        container.append(el("p", { class: "campus-muted" }, "Standing is the institution's recorded determination. It does not certify graduation or describe registration holds."));
        if (owner?.student === data.student_id && owner?.pursuit === data.pursuit_id
            && window.standingPresentation.valid(data)) {
            container.append(el('a', {
                href: `/portal/student/${data.student_id}/programs/${data.pursuit_id}/standing/`,
                class: 'btn campus-button-outline',
            }, notificationLabels.standing_open_history));
        }

    }
    function renderAdvisors(container, data) {
        container.replaceChildren(el("h2", {}, "Academic advisors"));
        if (!data || !Array.isArray(data.items)) {
            container.append(el("p", {}, "Advisor information is unavailable. Contact the registrar.")); return;
        }
        const rows = data.pursuit_status === "closed" ? data.items : data.items.filter(row =>
            row.starts_on <= data.as_of && (!row.ends_on || row.ends_on >= data.as_of));
        if (data.pursuit_status === "closed") container.append(el("p", { class: "campus-muted" }, "Advisor assignments retained for this closed pursuit."));
        if (!rows.length) container.append(el("p", {}, "No current advisor is recorded for this pursuit. Contact the registrar for help."));
        for (const row of rows) container.append(el("article", { class: "portal-progress-card" },
            el("h3", {}, row.name), el("p", {}, row.role === "primary" ? "Primary advisor" : "Additional advisor"),
            el("p", { class: "campus-muted" }, `${row.starts_on} through ${row.ends_on || "open"}`)));
    }
    function progress(container, students) {
        const labels = JSON.parse(document.getElementById('student-progress-labels').textContent);
        const scopedRequest = (guard, message, localRecovery = false, missingIsLocal = false) => async (...args) => {
            if (!guard.active()) throw Object.assign(new Error(message), { status: 409 });
            try { return await request(...args); }
            catch (error) {
                if (guard.active()) {
                    if ([401, 403].includes(error.status) || error.status === 404 && !missingIsLocal) guard.denied();
                    else if (!localRecovery) guard.failed?.();
                }
                throw Object.assign(new Error(message), { status: error.status });
            }
        };
        return window.createStudentProgressWorkspace({ node: el, request, labels, active: () => !pageLeaving,
            renderProgress: renderPortalProgress, renderAdvisors, renderStanding,
            graduationLabel: config.graduation_labels.title,
            actions: (host, student, pursuit, guard) => ({
                checkins: checkInAction(host, student, pursuit, false, guard.denied),
                appointments: appointmentAction(host, student, pursuit, false, guard.denied),
            }),
            afterProgress: (host, student, pursuit, guard) => {
                window.createEnrollmentLoadReview({ node: el, request, isCurrent: guard.active, onDenied: guard.denied,
                    task: run => run().catch(() => { if (guard.active()) guard.failed(); })
                })(host, `/portal/api/students/${student}/programs/${pursuit}/load/`, { canFindDetermination: true });
            },
            views: {
                graduation: (host, student, pursuit, guard) => window.createGraduation({ node: el,
                    request: scopedRequest(guard, labels.view_failed, true, true), labels: config.graduation_labels,
                    invalidate: guard.denied, task: run => run().catch(() => { if (guard.active()) guard.failed(); }), buttonClass: 'btn campus-button-outline' })
                    .owner(host, `/portal/api/students/${student}/programs/${pursuit}/graduation/`),
                records: (host, student, pursuit, guard) => {
                    const records = window.createRecordedDegreeProgress({ node: el, student, pursuit, request: scopedRequest(guard, labels.view_failed, true, true),
                        exceptions: config.graduation_labels.evaluation_summary?.exceptions,
                        currentProgressPath: `/portal/api/students/${student}/programs/${pursuit}/degree-progress/`,
                        readLabels: config.recorded_progress_read_labels, buttonClass: 'campus-button-outline' },
                        `/portal/api/students/${student}/programs/${pursuit}/degree-progress-records/`);
                    host.replaceChildren(records.element); return records.start();
                },
            },
            otherActions: (host, student) => {
                host.append(button(config.eligibility_labels.title, () => window.createAidEligibility({ node: el, request, task,
                    staff: false, pell: config.pell_enabled === true, labels: config.eligibility_labels,
                    open: title => { const body = el('div'); dialog(title, body); return body; }
                }).list(student.id, () => bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide())));
                host.append(button(config.sap_labels.title, () => window.createSapAssessments({ node: el, request, task,
                    staff: false, labels: config.sap_labels,
                    open: title => { const body = el('div'); dialog(title, body); return body; }
                }).list(student.id, () => bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide())));
            },
        }).mount(container, students);
    }

    function portalCourseRuleChecks(group, records) {
        const checks = group.course_rule_checks;
        if (!checks?.length) return null;
        const labels = window.degreeEligibilityLabels;
        const summary = el('summary', {}, labels.course_rule_checks);
        const content = el('div', { class: 'mt-2' });
        const details = el('details', { class: 'mt-3' }, summary,
            el('p', { class: 'form-text' }, labels.course_rule_help), content);
        const pageSize = 20;
        const outcomes = {
            matches: labels.course_rule_matches,
            does_not_match: labels.course_rule_does_not_match,
            unknown: labels.course_rule_unknown,
        };
        const cardName = number => labels.named_card_number.replace('{number}', () => number);
        const cards = [...new Set(checks.map(check => check.requirement))].sort((a, b) => a - b);
        const choice = (value, text) => el('option', { value }, text);
        const requirement = el('select', { class: 'form-select', onchange: filter },
            choice('', labels.course_rule_all_cards), ...cards.map(number => choice(number, cardName(number))));
        const outcome = el('select', { class: 'form-select', onchange: filter },
            choice('', labels.course_rule_all_results),
            ...Object.keys(outcomes).map(key => choice(key, labels['course_rule_filter_' + key])));
        const filters = el('div', { class: 'row g-2 mb-3' },
            el('label', { class: 'col-12 col-md-6' }, labels.course_rule_requirement, requirement),
            el('label', { class: 'col-12 col-md-6' }, labels.course_rule_result, outcome),
            el('div', { class: 'col-12' }, button(labels.course_rule_clear, () => {
                requirement.value = outcome.value = '';
                filter();
                requirement.focus();
            })));
        const count = el('p', { role: 'status', tabindex: '-1' });
        const results = el('div');
        let filtered = checks;
        function filter() {
            filtered = checks.filter(check => (!requirement.value || Number(requirement.value) === check.requirement)
                && (!outcome.value || outcome.value === check.outcome));
            show(0);
        }
        function show(offset, focus = false) {
            count.textContent = filtered.length ? labels.course_rule_page
                .replace('{first}', () => offset + 1)
                .replace('{last}', () => Math.min(offset + pageSize, filtered.length))
                .replace('{total}', () => filtered.length) : labels.course_rule_empty;
            const list = el('ul', { class: 'text-break' }, ...filtered.slice(offset, offset + pageSize).map(check => {
                const record = records[check.record_index];
                const origin = group.requirement_origins?.find(rule => rule.requirement === check.requirement)?.credit_origin;
                const minimum = group.requirement_grade_floors?.find(rule => rule.requirement === check.requirement)?.minimum_points_milli;
                const points = record.retained_grade?.points_milli;
                const work = [
                    record.course_code, record.course_title, record.term_label_retained ? record.term_code : null,
                    record.retained_grade?.code ? labels.course_rule_grade.replace('{grade}', () => record.retained_grade.code) : null,
                    Number.isSafeInteger(points) ? labels.course_rule_points.replace('{points}', () => points / 1000) : null,
                    ['institutional', 'transfer'].includes(record.credit_type)
                        ? labels.course_rule_origin.replace('{origin}', () => labels['named_card_origin_' + record.credit_type]) : null,
                ];
                const card = [
                    cardName(check.requirement),
                    origin ? labels.course_rule_required_origin.replace('{origin}', () => labels['named_card_origin_' + origin]) : null,
                    Number.isSafeInteger(minimum) ? labels.named_card_points.replace('{points}', () => minimum / 1000) : null,
                ];
                return el('li', { class: 'mb-2' },
                    el('strong', {}, work.filter(Boolean).join(' · ')),
                    el('div', {}, window.degreeCompletionEvidence(record, group)),
                    el('div', {}, card.filter(Boolean).join(' · ')),
                    el('div', {}, outcomes[check.outcome]));
            }));
            results.replaceChildren();
            if (filtered.length) results.append(list, el('div', { class: 'd-flex flex-wrap gap-2' },
                offset > 0 ? button(labels.course_rule_previous, () => show(offset - pageSize, true)) : null,
                offset + pageSize < filtered.length
                    ? button(labels.course_rule_more, () => show(offset + pageSize, true)) : null));
            if (focus) count.focus();
        }
        details.addEventListener('toggle', () => {
            if (details.open && !content.firstChild) {
                content.append(filters, count, results);
                show(0);
            }
        });
        return details;
    }

    function renderPortalProgress(container, data, refresh, selectedGroup = null) {
        if (data.mode === "combined_curriculum" && data.status === "review") {
            const title = el("h2", { tabindex: "-1" }, "Your degree and specializations"),
                cards = el("div", { class: "row g-3" });
            container.replaceChildren(
                title,
                el(
                    "p",
                    {},
                    data.outcome === "feasible"
                        ? "A combined course placement was found. Review each component's minimums and remaining requirements; this is not a graduation decision."
                        : "The available work does not satisfy every component together. Partial placements are not shown as completed requirements.",
                ),
                el(
                    "p",
                    {},
                    "Each component uses its assigned requirements and approved exceptions. Course routing and the published sharing policy are included. Earned credits and GPA are not added across components.",
                ),
                cards,
            );
            const inspect = (componentIndex, groupIndex = null) => {
                renderPortalProgress(container, data.components[componentIndex].progress, refresh, groupIndex);
                container.prepend(
                    button("Back to degree and specializations", () => renderPortalProgress(container, data, refresh)),
                );
            };
            const competition = window.createCurriculumCompetition({ node: el, button }, data, inspect);
            if (competition) container.insertBefore(competition, cards);
            for (const [index, component] of data.components.entries()) {
                const card = el(
                    "article",
                    { class: "col-12 col-md-6" },
                    el("h3", {}, component.label),
                    el("p", {}, component.progress.context.name),
                    component.kind === 'degree' && component.progress.context.program_ownership
                        ? el('p', {}, window.curriculumOrganizationText(component.progress.context.program_ownership)) : null,
                    component.kind === "specialization" ? el("p", {}, window.curriculumOrganizationText(component)) : null,
                    component.kind === "specialization" ? el("p", {}, window.curriculumMajorText(component)) : null,
                    button(`Review ${component.label}`, () => inspect(index)),
                );
                cards.append(card);
            }
            // The owner or advisor PDF of the same read covers the degree and every component in one file.
            if (data.report_pdf_url && window.createCombinedDegreeAuditPdfLink)
                container.append(window.createCombinedDegreeAuditPdfLink(data.report_pdf_url));
            container.append(button("Refresh progress", refresh));
            title.focus();
            return;
        }
        const heading = el(
            "h2",
            { tabindex: "-1" },
            data.status === "review"
                ? `${data.context.name} · ${data.context.academic_year_code} · Version ${data.context.version}`
                : "Your progress review",
        );
        const layout = el("div", { class: "progress-guide-layout" });
        const body = el("div", { class: "progress-guide-review" });
        layout.append(body);
        container.replaceChildren(heading, layout);
        // Degree audit report (degree-audit-report.js): readable summary first, calculation details after it.
        if (data.status === 'review' && data.report && window.createDegreeAuditReport) {
            body.append(
                window.createDegreeAuditReport({ report: data.report, pdfUrl: data.report_pdf_url ?? null, level: 3 }),
                window.createDegreeAuditDetailsHeading(3),
            );
        }
        if (data.status === 'review' && data.context.program_ownership) {
            body.append(el('p', {}, window.curriculumOrganizationText(data.context.program_ownership)));
        }
        const state = { open: false, side: "right", topic: "steps" };
        const steps = window.createDegreeProgressNextSteps(el, data);
        const slot = el("div", { class: "progress-guide-inline" }, steps);
        const groups = el("details", { class: "portal-progress-detail" }, el("summary", {}, "Course-group details"));
        const groupHeading = el("h3", { tabindex: "-1" }, "Your selected course groups");
        const records = el(
            "details",
            { class: "portal-progress-detail" },
            el("summary", {}, "Credit/GPA treatment and pending work"),
        );
        const recordHeading = el("h3", { tabindex: "-1" }, "Recorded work in this review");
        const minimumHeading = el(
            "h3",
            { tabindex: "-1", "data-progress-minimums": "" },
            data.context?.kind === "specialization" ? "General specialization minimums" : "General degree minimums",
        );
        const actions = (...children) => el("div", { class: "d-flex flex-wrap gap-2 mb-3" }, ...children);
        const openRecords = () => {
            records.open = true;
            recordHeading.focus();
        };
        const guide = window.createDegreeProgressGuide(
            { node: el, button, actions },
            layout,
            steps,
            slot,
            data,
            state,
            {
                minimums: () => minimumHeading.focus(),
                contributions: openRecords,
                groups: () => {
                    groups.open = true;
                    groupHeading.focus();
                },
            },
        );
        body.append(actions(guide, button("Refresh degree progress", refresh)), slot);
        if (data.status !== "review") {
            body.append(
                el(
                    "p",
                    { class: "alert alert-info", role: "status" },
                    data.status === "needs_selection"
                        ? "The registrar needs to select published degree requirements for this program. Contact your registrar or advisor."
                        : data.status === "needs_review"
                          ? "Your assigned curriculum or an approved course route needs registrar review. No partial placements are shown. Contact your registrar or advisor."
                          : data.status === "inconsistent"
                            ? "Your recorded inputs could not be verified. Contact the registrar for a record review."
                            : "The review reached its work limit. No partial totals or placements are shown. Ask the registrar to arrange a controlled review.",
                ),
            );
            heading.focus();
            return;
        }
        body.append(
            el(
                "p",
                {},
                `${data.current_record_count} current academic records checked. Earlier historical completeness and final award requirements still need institutional review.`,
            ),
        );
        if (data.input_status === "history_gaps")
            body.append(
                el(
                    "p",
                    { class: "alert alert-info" },
                    "Earlier history is unknown for some records. These checks use known current facts.",
                ),
            );
        if (data.context.cohort_changed)
            body.append(
                el(
                    "p",
                    { class: "alert alert-info" },
                    "Your matriculation context changed. Ask the registrar to review your retained requirements selection.",
                ),
            );
        const milli = (value) => (value == null ? "Unavailable" : String(value / 1000));
        const labels = {
            min_credits_milli: "Earned credits",
            min_resident_milli: "Institutional residency credits",
            min_cumulative_gpa_milli: "Cumulative GPA",
            min_overall_gpa_milli: "Overall GPA",
            min_final_resident_milli: "Final credits earned here",
        };
        const statuses = {
            satisfied: "Minimum met",
            below_minimum: "Below minimum",
            unknown: "Needs review",
            not_required: "No minimum required",
        };
        const cards = el("div", { class: "portal-progress-cards" });
        const eligibility = window.degreeEligibilityLabels;
        const componentKeys = {
            min_credits_milli: 'credit',
            min_cumulative_gpa_milli: 'cumulative_gpa',
            min_overall_gpa_milli: 'overall_gpa',
        };
        const contributions = {};
        const returnArea = el('div');
        let previousWork = null, workOffset = 0;
        function contributionLink(check) {
            const component = componentKeys[check.key];
            if (!component || !Number.isSafeInteger(check.actual_minimum_milli)
                || check.actual_minimum_milli !== check.actual_maximum_milli) return null;
            const tie = component === 'credit' ? 'equivalent_credit_alternative' : 'equivalent_gpa_alternative';
            const included = row => row[component] === 'included' || row[component] === tie;
            if (!data.records.some(included)) return null;
            contributions[component] = included;
            const link = button(eligibility.review_contributions[component], () => {
                previousWork ??= { filter: filter.value, offset: workOffset };
                filter.value = component;
                records.open = true;
                returnArea.replaceChildren(button(
                    eligibility.return_contributions[component],
                    () => {
                        filter.value = previousWork.filter;
                        page(previousWork.offset);
                        previousWork = null;
                        returnArea.replaceChildren();
                        link.focus();
                    },
                ));
                page(0, true);
            });
            return link;
        }
        let residencyLink;
        data.minimums.forEach((check) => {
            const gpa =
                check.key === "min_cumulative_gpa_milli"
                    ? data.gpa.cumulative
                    : check.key === "min_overall_gpa_milli"
                      ? data.gpa.overall
                      : null;
            const residency = window.degreeResidencyNote(el, check, milli);
            if (residency && check.required_milli != null && data.records.length) {
                residencyLink = button(eligibility.review_residency, openRecords);
            }
            cards.append(
                el(
                    "article",
                    { class: "portal-progress-card" },
                    el("h4", {}, labels[check.key]),
                    el(
                        "p",
                        {},
                        gpa?.ready && gpa.credits_milli === 0 && check.status === "unknown"
                            ? "GPA not yet established"
                            : statuses[check.status],
                    ),
                    el(
                        "p",
                        { class: "portal-progress-value" },
                        check.actual_minimum_milli === check.actual_maximum_milli
                            ? milli(check.actual_minimum_milli)
                            : `${milli(check.actual_minimum_milli)}–${milli(check.actual_maximum_milli)}`,
                    ),
                    el(
                        "p",
                        {},
                        check.required_milli == null
                            ? "No published minimum"
                            : `Required: ${milli(check.required_milli)}`,
                    ),
                    ...(check.adjusted
                        ? [
                              el(
                                  "p",
                                  {},
                                  `Approved minimum reduction · Published minimum: ${milli(check.published_milli)}`,
                              ),
                          ]
                        : []),
                    window.degreeEarnedCreditGap(el, check, milli, data.work_summary),
                    window.degreeGpaInputs(el, check, data.gpa, milli),
                    contributionLink(check),
                    ...(residency ? [residency] : []),
                    ...(residency && residencyLink ? [residencyLink] : []),
                    ...[window.degreeFinalResidencyNote(el, check, milli)].filter(Boolean),
                ),
            );
        });
        body.append(
            minimumHeading,
            cards,
            el(
                "p",
                { class: "campus-muted" },
                "These comparisons use the retained program policies. Meeting them does not confirm graduation eligibility. No GPA is rounded upward to meet a minimum.",
            ),
        );
        const blockers = window.createDegreeProgressBlockers({ node: el, button, milli }, data, 3);
        if (blockers) body.append(blockers);
        const outcomes = {
            feasible: "A complete course-group placement was found",
            infeasible: "No complete course-group placement found",
            undetermined: "The search reached its limit",
            needs_review: "Course-group inputs need review",
            unsupported: "Some retained group rules need registrar review",
        };
        groups.append(
            groupHeading,
            el("p", { role: "status" }, outcomes[data.allocation.outcome] || "Placement needs review"),
            el(
                "p",
                {},
                "This is a proposed arrangement for supported rules. Equally valid attempts or another plan may differ.",
            ),
        );
        function groupCoverage(group) {
            if (data.allocation.outcome !== "feasible" || !group.coverage) return null;
            const coverage = group.coverage;
            const box = el("section", { "aria-label": `Applied requirement checklist for ${group.name}` });
            box.append(
                el(
                    "p",
                    {},
                    `Group quantity met in this proposed plan: ${milli(coverage.applied_credits_milli)} applied credits · ${coverage.applied_courses} distinct course${coverage.applied_courses === 1 ? "" : "s"}. Group sharing does not create additional earned credit or GPA.`,
                ),
            );
            const checklist = window.createDegreeRequirementChecklist(el, coverage.rules);
            if (checklist) box.append(checklist);
            return box;
        }
        data.allocation.groups.forEach((group, index) =>
            groups.append(
                el(
                    "section",
                    { class: "portal-progress-card mb-3", "data-progress-group-index": index },
                    el("h4", { tabindex: "-1" }, group.name),
                    ...window.degreeGroupReductionNotes(el, group, config.graduation_labels?.evaluation_summary?.exceptions),
                    el("p", {}, [window.degreeGroupEligibilityText(group.work_eligibility, group.work_eligibility_context, group.work_evaluation_context), window.degreeRequirementPoliciesText(group)].filter(Boolean).join(" ")),
                    ...[window.degreeGroupAverageNote(el, group, milli)].filter(Boolean),
                    ...window.degreeGroupLimitNotes(el, group, milli),
                    el(
                        "p",
                        {},
                        group.requirement_type === "courses"
                            ? `Required courses: ${group.required_courses}`
                            : `Required credits: ${milli(group.required_credits_milli)}`,
                    ),
                    ...(group.minimum_grade_points_milli == null
                        ? []
                        : [
                              el(
                                  "p",
                                  {},
                                  `Minimum recorded grade points for each course: ${milli(group.minimum_grade_points_milli)}`,
                              ),
                          ]),
                    window.createDegreeGroupSupport({ node: el, button, milli }, group, data.allocation.outcome, {
                        heading: "h5",
                    }),
                    groupCoverage(group),
                    portalCourseRuleChecks(group, data.records),
                    window.createDegreeNamedCourseReview(
                        { node: el, button, milli, catalogLinks: true },
                        group,
                        (attempt) => data.records[attempt.record_index],
                    ),
                    ...(group.placements.length
                        ? [
                              el(
                                  "ul",
                                  {},
                                  ...group.placements.map((placement) =>
                                      el(
                                          "li",
                                          {},
                                          `${placement.course_code} · ${placement.course_title} · ${milli(placement.credits_milli)} credits`,
                                          placement.via_course_publication_acceptance
                                              ? el("p", {}, config.degree_eligibility_labels.accepted_course_publication
                                                  .replace("{course}", () => placement.target_code))
                                              : placement.via_substitution ? ` · Approved alternative for ${placement.target_code}` : "",
                                          window.createDegreeProgressEvidence(
                                              { node: el, button, milli },
                                              placement.evidence_options,
                                              (index) => data.records[index],
                                          ),
                                      ),
                                  ),
                              ),
                          ]
                        : [el("p", {}, "No complete proposed placement is shown for this group.")]),
                ),
            ),
        );
        records.append(
            recordHeading,
            ...(residencyLink ? [
                el('p', {}, eligibility.residency_treatment),
                button(eligibility.return_residency, () => residencyLink.focus()),
            ] : []),
            el(
                "p",
                {},
                "Pending attempts do not predict earned credits or GPA. Unused completed work may still count toward totals; another complete plan may use it.",
            ),
        );
        const recordsPage = el("div");
        const filters = {
            all: () => true,
            ...contributions,
            pending: row => row.academic_state === 'awaiting_grade',
            unused: row => row.academic_state === 'completed' && row.placement === 'not_used',
            placed: row => ['proposed', 'alternative'].includes(row.placement),
            other: row => !['completed', 'awaiting_grade'].includes(row.academic_state),
            institutional: row => row.credit_type === 'institutional',
            transfer: row => row.credit_type === 'transfer',
            unknown: row => !['institutional', 'transfer'].includes(row.credit_type),
        };
        const filter = el('select', { class: 'form-select', 'aria-label': eligibility.work_filter });
        for (const [key, matches] of Object.entries(filters)) {
            const count = data.records.filter(matches).length;
            if (count) filter.append(el('option', { value: key }, eligibility.work_filters[key] + ' (' + count + ')'));
        }
        if (filter.options.length > 1) {
            records.append(el('label', { class: 'd-block mb-3' }, eligibility.work_filter, filter));
            filter.addEventListener('change', () => page());
        }
        const recordStatus = el('p', { role: 'status', tabindex: '-1', 'aria-atomic': 'true' });
        const contributionHelp = el('p', { class: 'form-text' }, eligibility.contribution_help);
        records.append(returnArea, recordStatus, contributionHelp, recordsPage);
        const workStates = {
            awaiting_grade: "Awaiting a final grade",
            completed: "Completed passing work",
            grade_unknown: "Grade evidence needs review",
            not_passing: "Not passing",
            no_earned_credit: "No earned credit",
            voided: "Voided award",
            late_drop: "Late drop",
        };
        const disposition = (value) => window.degreeProgressCalculationReasons[value] || "Needs review";
        function page(offset = 0, focus = false) {
            workOffset = offset;
            contributionHelp.hidden = !Object.hasOwn(contributions, filter.value);
            const matching = data.records.filter(filters[filter.value || 'all']);
            const items = matching.slice(offset, offset + 20);
            recordStatus.textContent = matching.length ? eligibility.work_showing
                .replace('{first}', offset + 1).replace('{last}', offset + items.length).replace('{count}', matching.length)
                : eligibility.work_empty;
            recordsPage.replaceChildren(
                table(
                    [
                        "Course",
                        "Posting term",
                        eligibility.work_origin,
                        "Academic status",
                        "Recorded grade",
                        eligibility.work_attempted,
                        "Recorded earned credits",
                        eligibility.work_placement,
                        "Credit treatment",
                        "Cumulative GPA",
                        "Overall GPA",
                    ],
                    items.map((record) => [
                        `${record.course_code} · ${record.course_title}`,
                        [record.term_label_retained ? record.term_code : "Earlier term label not retained",
                            window.degreeProgressRepeatDate(record, data.policy)].filter(Boolean).join(' · '),
                        window.degreeProgressWorkOrigin(record),
                        workStates[record.academic_state] || "Needs review",
                        window.degreeProgressGradeText(record, milli),
                        milli(record.attempted_milli),
                        record.recorded_earned_milli == null ? "Unavailable" : milli(record.recorded_earned_milli),
                        eligibility.work_placements[record.placement] ?? eligibility.work_placements.not_established,
                        disposition(record.credit),
                        disposition(record.cumulative_gpa),
                        disposition(record.overall_gpa),
                    ]),
                    "Your current academic work and retained policy treatment",
                ),
                actions(
                    ...(offset ? [button("Previous progress records", () => page(offset - 20, true))] : []),
                    ...(offset + 20 < matching.length
                        ? [button("More progress records", () => page(offset + 20, true))]
                        : []),
                ),
            );
            if (focus) recordStatus.focus();
        }
        page();
        body.append(groups, records);
        if (Number.isInteger(selectedGroup)) {
            groups.open = true;
            container.querySelector(`[data-progress-group-index="${selectedGroup}"] h4`)?.focus();
        } else heading.focus();
    }

    function grades(container) {
        const labels = JSON.parse(document.getElementById('student-grades-labels').textContent);
        return window.createStudentGradesWorkspace({ node: el, request, labels, table, active: () => !pageLeaving,
            calculation: window.createGradebookCalculation({ node: el, labels: config.coursework_category_labels }),
            describe: student => ({ title: programName(student.primary_program_id), term: termName(student.entry_term_id) }),
            openDialog: (title, body) => dialog(title, body),
            neutralDialog: title => { one('#campus-dialog-title').textContent = title; },
            refreshContext: owner => profileRequest(owner)('/portal/api/grade-context/'),
        }).mount(container);
    }

    async function changeSection(student, from, enrollment) {
        let generation = portalDialogGeneration;
        const parentActive = registrationParentActive;
        const change = window.createSectionChange({
            node: el,
            request,
            money: amount,
            button, task, onDenied: () => registrationDenied?.(),
            open: (title) => {
                const body = el('div');
                dialog(title, body);
                generation = portalDialogGeneration;
                return body;
            },
            isCurrent: () => parentActive() && generation === portalDialogGeneration,
        });
        await change({
            student,
            from,
            enrollment,
            baseUrl: '/portal/api/section-changes/',
            readReceipt: id => request(`/portal/api/students/${student}/section-change-receipts/${id}/`),
            onComplete: async receipt => {
                bootstrap.Modal.getInstance(one('#campus-dialog')).hide();
                await renderService(null, null, sectionChangeOutcome(receipt));
            },
        });
    }

    const registrationChangeLabels = JSON.parse(one('#registration-change-labels').textContent);
    const enrollmentReference = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    function singleRegistrationOutcome(result, section = null) {
        const item = result.registrations[0], labels = registrationChangeLabels;
        return {
            student: item.student_id, reference: result.batch_id, referenceLabel: labels.registration_reference,
            message: item.created ? labels.registration_receipt_created : labels.registration_receipt_existing,
            creditSummary: window.registeredQuantityText(item, labels),
            entries: [{ enrollment: item.enrollment_id, action: section === null ? labels.registration_receipt_status
                : notificationLabels.enrollment_row_status.replace('{section}', section) }],
        };
    }
    function savedScheduleOutcome(result, sectionLabels = null) {
        const labels = registrationChangeLabels;
        return {
            student: result.student_id, reference: result.plan_id, referenceLabel: labels.schedule_reference,
            message: notificationLabels.sections_registered.replace('{count}', result.created),
            entries: result.registrations.map((row, index) => ({
                enrollment: row.enrollment_id, creditSummary: window.registeredQuantityText(row, labels),
                action: sectionLabels ? notificationLabels.enrollment_row_status.replace('{section}', sectionLabels.get(row.section_id))
                    : labels.schedule_receipt_status.replace('{number}', index + 1),
            })),
        };
    }
    function sectionChangeOutcome(receipt) {
        return {
            student: receipt.student_id, reference: receipt.change_id, message: notificationLabels.section_changed,
            creditSummary: window.describeSavedSectionChangeCredits(receipt, registrationChangeLabels),
            breakdown: window.describeSavedSectionChangeCharges(receipt.financial, registrationChangeLabels, amount),
            entries: [
                { enrollment: receipt.removed_enrollment_id, action: notificationLabels.removed_enrollment_status },
                { enrollment: receipt.enrollment_id, action: notificationLabels.replacement_enrollment_status },
            ],
        };
    }
    const originalDropCharge = receipt => window.describeRegistrationDropCharge(receipt, registrationChangeLabels, amount);
    const ownerDropOutcome = receipt => ({
        student: receipt.student_id, reference: receipt.operation_id, referenceLabel: registrationChangeLabels.drop_reference,
        message: (receipt.academic_records_removed ? notificationLabels.course_removed
            : receipt.basis === 'audit' ? registrationChangeLabels.audit_withdrawn
            : notificationLabels.course_withdrawn.replace('{grade}', receipt.grade_code)) + ' ' + originalDropCharge(receipt),
        withdrawal: receipt.tuition_refund?.status === 'pending' ? receipt : null,
        entries: [{ enrollment: receipt.enrollment_id, action: notificationLabels.drop_enrollment_status }],
    });

    function withdrawalDecision(receipt, active, denied) {
        const labels = registrationChangeLabels, proposal = receipt.tuition_refund;
        const result = el('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' });
        const host = el('div', { class: 'mt-2' });
        const current = () => active() && host.isConnected && !host.closest('details:not([open]), [hidden], [inert]');
        const check = button(labels.drop_credit_check, async () => {
            if (!current()) return;
            result.setAttribute('role', 'status');
            result.textContent = labels.drop_credit_loading;
            try {
                const data = await request(`/portal/api/tuition/withdrawals/${receipt.operation_id}/`);
                if (!current()) return;
                if (data?.id !== proposal.id || data.operation_id !== receipt.operation_id
                    || data.enrollment_id !== receipt.enrollment_id || data.early !== receipt.academic_records_removed
                    || data.effective_on !== receipt.effective_on || data.currency !== proposal.currency
                    || data.minor !== proposal.minor || !['approved', 'pending', 'declined'].includes(data.status)
                    || (data.status === 'approved' ? !Number.isSafeInteger(data.decision_minor)
                        || data.decision_minor < 0 || data.decision_minor > proposal.minor
                        : data.decision_minor !== (data.status === 'declined' ? 0 : null))) return denied();
                result.textContent = data.status === 'approved'
                    ? labels.drop_credit_approved.replace('{amount}', amount(data.decision_minor, data.currency))
                    : data.status === 'pending' ? labels.drop_credit_pending : labels.drop_credit_declined;
                check.textContent = labels.drop_credit_check;
            } catch (error) {
                if (!current()) return;
                if ([401, 403, 404].includes(error.status)) return denied();
                result.setAttribute('role', 'alert');
                result.textContent = labels.drop_credit_failed;
                check.textContent = labels.drop_credit_retry;
            }
            if (document.activeElement === check || document.activeElement === document.body) result.focus();
        });
        host.append(check, result);
        return host;
    }
    const dropPlanLabels = JSON.parse(one('#registration-drop-labels').textContent);
    const dropPlans = window.createRegistrationDrops({ node: el, request, task, labels: dropPlanLabels, refundLabels: config.tuition_refund_labels, ceuLabels,
        creditLabels: withdrawalLabels, money: amount,
        prefix: '/portal/api/drop-plan/', recoverByReference: true,
        readDrop: operation => request(`/portal/api/drop-receipts/${operation}/`), enrollmentOutcome,
        dropChargeEvidence: receipt => el('section', { class: 'mt-3' },
            el('h3', { class: 'h6' }, notificationLabels.drop_original_charge),
            el('p', {}, originalDropCharge(receipt)),
            receipt.tuition_refund?.status === 'pending'
                ? withdrawalDecision(receipt, registrationParentActive, registrationDenied) : null),
        context: () => registrationParentActive, onDenied: () => registrationDenied?.(),
        close: () => bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide(),
        open: title => { const body = el('div'); dialog(title, body); return body; } });
    const individualDrops = window.createRegistrationDrop({ node: el, request, task, money: amount,
        refundLabels: config.tuition_refund_labels, ceuLabels, creditLabels: withdrawalLabels,
        context: () => registrationParentActive, onDenied: () => registrationDenied?.(),
        open: title => { const body = el('div'); dialog(title, body); return body; },
        close: () => bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide(),
        confirmLabel: registrationChangeLabels.owner_drop_confirm, lookupByReference: true,
        reviewPath: () => '/portal/api/drop-review/', commitPath: '/portal/api/drop/',
        receiptPath: operation => `/portal/api/drop-receipts/${operation}/`,
        authorized: async student => (await readStudentLinks(me.person.id)).some(row => row.id === student),
        linked: (...args) => dropPlans.start(...args),
        done: async (receipt, back) => {
            bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide();
            await back(ownerDropOutcome(receipt));
        },
    });
    function registration(container, { refreshedStudent, olderPage, exactEnrollment }, enrollmentReceipt = null) {
        let disposed = false;
        const current = () => !disposed && !pageLeaving && window.privateWorkflowActive(container) && !container.closest('[hidden], [inert]');
        const registrationButton = (label, run, primary = false) => button(label, (...args) => { if (current()) return run(...args); }, primary);
        const changed = async () => { if (current()) await renderService(); };
        const gradeLabels = JSON.parse(one('#student-grades-labels').textContent);
        function openRegistrationRead(title, mount) {
            const host = el('div');
            dialog(title, host);
            if (!host.isConnected) return;
            const surface = one('#campus-dialog'), serial = portalDialogGeneration;
            let retired = false;
            const active = () => !retired && current() && serial === portalDialogGeneration && host.isConnected;
            const close = event => queueMicrotask(() => {
                if (event.defaultPrevented) return;
                retired = true; host.replaceChildren();
                surface.removeEventListener('shown.bs.modal', show);
                surface.removeEventListener('hide.bs.modal', close);
            });
            const show = () => {
                if (!active()) return;
                return mount(host, active);
            };
            surface.addEventListener('hide.bs.modal', close);
            if (surface.classList.contains('show')) return show();
            surface.addEventListener('shown.bs.modal', show, { once: true });
        }
        const openCoursework = (section, enrollment) => openRegistrationRead(gradeLabels.scores_neutral,
            (host, active) => window.mountStudentSectionCoursework({ node: el, request, table, active, labels: gradeLabels,
                calculation: window.createGradebookCalculation({ node: el, labels: config.coursework_category_labels }),
            }, host, section, { navigation: false, focus: true, enrollment }));
        const openOutcome = (student, enrollment) => openRegistrationRead(notificationLabels.enrollment_dialog,
            (host, active) => enrollmentOutcome(host, { student_id: student, enrollment_id: enrollment },
                { navigation: false, focus: true, active }));
        let returnHint = /^#enrollment-([0-7][0-9A-HJKMNP-TV-Z]{25})$/.exec(location.hash);
        const waitlistHint = /^#waitlist-([0-7][0-9A-HJKMNP-TV-Z]{25})-([0-7][0-9A-HJKMNP-TV-Z]{25})$/.exec(location.hash);
        const returnTargets = [];
        let requestHistory = null;
        const hasStatusAction = item => ['A', 'N', 'W'].includes(item.status) && window.standingPresentation.id(item.id);
        function courseCell(item) {
            const label = item.basis === 'audit' ? `${item.course_code} · ${config.course_auditing_labels.auditor}` : item.course_code;
            if (!returnHint || returnHint[1] !== item.id || hasStatusAction(item)) return label;
            const destination = el('span', { tabindex: '-1' }, label);
            returnTargets.push(destination);
            return destination;
        }
        function statusAction(student, item, rowButton) {
            if (!hasStatusAction(item)) return null;
            const control = rowButton(notificationLabels.enrollment_row_status.replace('{section}', item.section_code),
                () => openOutcome(student, item.id));
            if (returnHint?.[1] === item.id) returnTargets.push(control);
            return control;
        }
        function restoreRegistrationPosition() {
            const hint = returnHint || waitlistHint;
            if (!hint) return;
            let destination = waitlistHint ? requestHistory : returnTargets.length === 1 ? returnTargets[0] : null;
            returnHint = null;
            returnTargets.length = 0;
            if (!destination) {
                destination = el('p', { class: 'alert alert-info', role: 'status', tabindex: '-1' },
                    waitlistHint ? config.waitlist_labels.return_not_listed : notificationLabels.enrollment_return_missing);
                container.prepend(destination);
            }
            queueMicrotask(() => {
                const previousFocus = document.activeElement;
                requestAnimationFrame(() => {
                    if (!current() || location.hash !== hint[0] || !destination.isConnected) return;
                    history.replaceState(history.state, '', location.pathname + location.search);
                    if (document.activeElement !== previousFocus && document.activeElement !== document.body) return;
                    if (destination === requestHistory) destination.click();
                    else destination.focus();
                });
            });
        }
        registrationParentActive = current;
        let immediateReceipt = null;
        function receiptPanel(receipt) {
            const actions = receipt.entries.map(entry => {
                const action = registrationButton(entry.action, () => openOutcome(receipt.student, entry.enrollment));
                return entry.creditSummary ? el('div', {}, action, el('p', {}, entry.creditSummary)) : action;
            });
            return el('div', { class: 'alert alert-info', 'data-enrollment-receipt': '' },
                el('p', { role: 'status', tabindex: '-1', class: 'mb-2' }, receipt.message),
                receipt.reference ? el('p', { class: 'text-break' }, (receipt.referenceLabel || registrationChangeLabels.change_reference) + ' ',
                    el('code', {}, receipt.reference)) : null,
                receipt.creditSummary ? el('p', {}, receipt.creditSummary) : null,
                receipt.withdrawal ? withdrawalDecision(receipt.withdrawal, current, denyRegistration) : null,
                ...(receipt.breakdown ? [el('section', { 'aria-label': registrationChangeLabels.saved_change_charges },
                    el('h2', { class: 'h6' }, registrationChangeLabels.saved_change_charges),
                    el('ul', {}, ...receipt.breakdown.map(line => el('li', {}, line))))] : []),
                el('div', { class: 'd-flex flex-wrap gap-2' }, ...actions));
        }
        function findRegistrationReceipt(student, kind) {
            const labels = registrationChangeLabels;
            const types = {
                registration: {
                    title: labels.owner_registration_find, reference: labels.registration_reference,
                    check: labels.registration_check, loading: labels.registration_lookup_loading,
                    missing: labels.registration_lookup_missing, failed: labels.registration_lookup_failed,
                    path: id => `/portal/api/students/${student}/registration-receipts/${id}/`,
                    matches: (saved, id) => window.validSingleRegistrationReceipt(saved, student, id),
                    outcome: singleRegistrationOutcome,
                },
                schedule: {
                    title: labels.owner_schedule_find, reference: labels.schedule_reference, check: labels.schedule_check,
                    loading: labels.schedule_lookup_loading, missing: labels.schedule_lookup_missing, failed: labels.schedule_lookup_failed,
                    path: id => `/portal/api/students/${student}/schedule-receipts/${id}/`,
                    matches: (saved, id) => window.validRegistrationPlanReceipt(saved, student, id),
                    outcome: savedScheduleOutcome,
                },
                drop: {
                    title: labels.owner_drop_find, reference: labels.drop_reference, check: labels.owner_drop_lookup,
                    loading: labels.checking, missing: labels.owner_drop_not_found, failed: labels.owner_drop_read_failed,
                    path: id => `/portal/api/drop-receipts/${id}/`,
                    matches: (saved, id) => saved?.student_id === student && enrollmentReference(saved.enrollment_id)
                        && saved.operation_id === id && window.validRegistrationDropCharge(saved)
                        && (saved.academic_records_removed || typeof saved.grade_code === 'string'
                            && saved.grade_code.length > 0 && saved.grade_code.length <= 100),
                    outcome: ownerDropOutcome,
                },
                'section-change': {
                    title: labels.owner_change_find, reference: labels.change_reference, check: labels.change_check,
                    loading: labels.owner_change_loading, missing: labels.owner_change_not_found, failed: labels.owner_change_read_failed,
                    path: id => `/portal/api/students/${student}/section-change-receipts/${id}/`,
                    matches: (saved, id) => saved?.student_id === student && enrollmentReference(saved.enrollment_id)
                        && saved.change_id === id && saved.cash_refund_issued === false
                        && enrollmentReference(saved.removed_enrollment_id) && saved.removed_enrollment_id !== saved.enrollment_id
                        && window.validSavedSectionChangeCredits(saved) && window.validSavedSectionChangeCharges(saved.financial),
                    outcome: sectionChangeOutcome,
                },
            };
            const type = types[kind];
            const field = el('input', { id: `${kind}-reference-${student}`, class: 'form-control',
                maxlength: 26, required: true, autocomplete: 'off', spellcheck: 'false' });
            const check = el('button', { type: 'submit', class: 'btn campus-button-outline mt-2' }, type.check);
            const form = el('form', { class: 'my-2' },
                el('label', { for: field.id, class: 'form-label' }, type.reference), field, check);
            const summary = el('summary', {}, type.title);
            const status = el('p', { role: 'status', tabindex: '-1' });
            const result = el('div');
            const lookup = el('details', { class: 'my-2' }, summary, form, status, result);
            const live = () => current() && lookup.isConnected && lookup.open;
            function say(text, failed = false) {
                status.setAttribute('role', failed ? 'alert' : 'status');
                status.textContent = text;
                if (failed) status.focus();
            }
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (!live() || check.disabled) return;
                result.replaceChildren();
                const id = field.value.trim().toUpperCase();
                if (!enrollmentReference(id)) { say(labels.receipt_invalid_reference, true); return; }
                field.value = id;
                check.disabled = field.disabled = true;
                say(type.loading);
                try {
                    const saved = await request(type.path(id));
                    if (!live()) return;
                    if (!type.matches(saved, id)) {
                        form.remove(); say(type.missing, true); return;
                    }
                    say('');
                    if (enrollmentReceipt?.student === student && enrollmentReceipt.reference === id) immediateReceipt?.remove();
                    result.replaceChildren(receiptPanel(type.outcome(saved)));
                    result.querySelector('[role="status"]').focus();
                } catch (error) {
                    if (!live()) return;
                    if ([401, 403].includes(error.status)) form.remove();
                    say([401, 403, 404].includes(error.status) ? type.missing : type.failed, true);
                } finally {
                    check.disabled = field.disabled = false;
                    if (!lookup.open && current()) say('');
                }
            });
            return lookup;
        }
        if (enrollmentReceipt && me.students.some(student => student.id === enrollmentReceipt.student)
            && enrollmentReceipt.entries.every(entry => enrollmentReference(entry.enrollment))) {
            immediateReceipt = receiptPanel(enrollmentReceipt);
            container.append(immediateReceipt);
        }
        if (!me.students.length) {
            container.append(
                empty(
                    'One step at a time.',
                    'Online course registration becomes available after admissions creates your student record.',
                ),
            );
            restoreRegistrationPosition();
            return;
        }
        function sectionRows(student, rowButton) {
            return student.enrollments.length
                ? table(
                      ['Course', 'Section', ceuLabels.accepted_title || 'Accepted offered CEUs', ceuLabels.earned_title || 'Earned CEUs', 'Status', 'Actions'],
                      student.enrollments.map((item) => [
                          courseCell(item),
                          item.section_code,
                          el('span', {}, ceuText(item.continuing_education)),
                          el('span', {}, earnedCeuText(item.earned_ceus)),
                          chip(
                              {
                                  A: 'Registered',
                                  N: 'Registered',
                                  D: 'Dropped',
                                  W: 'Withdrawn',
                                  C: 'Cancelled',
                              }[item.status] || item.status,
                          ),
                          el('div', { class: 'd-flex flex-wrap gap-2' },
                              statusAction(student.id, item, rowButton),
                              ...(['A', 'N'].includes(item.status) ? [
                                  rowButton(gradeLabels.scores_button.replace('{course}', item.course_code)
                                    .replace('{section}', item.section_code), () => openCoursework(item.section_id, item.id)),
                                  item.basis === 'audit' ? null : rowButton('Change section', () => changeSection(student.id, item.section_id, item.id)),
                                  rowButton('Drop / withdraw', () => individualDrops.start(
                                      student.id, item.section_id, item.id,
                                      receipt => current() ? renderService(null, null, receipt) : undefined)),
                              ] : [])),
                      ]),
                      'Your course registrations',
                  )
                : empty(
                      'Let’s build your semester.',
                      'Find an available section below and review its registration details.',
                  );
        }
        const sectionLists = new Map();
        const reference = el('input', { type: 'text', id: 'registered-enrollment', class: 'form-control',
            autocomplete: 'off', spellcheck: 'false', maxlength: 26 });
        const findNotice = el('p', { tabindex: '-1', role: 'status', id: 'registered-enrollment-result', class: 'form-text' });
        const find = el('button', { type: 'submit', class: 'btn campus-button-outline' }, registrationLabels.enrollment_submit);
        const lookup = el('details', { class: 'mb-3' }, el('summary', {}, registrationLabels.find_enrollment),
            el('form', { onsubmit: event => { event.preventDefault(); if (!find.disabled) void locateSection(); } },
                el('label', { for: reference.id, class: 'form-label' }, registrationLabels.enrollment_reference),
                reference, findNotice, find));
        container.append(lookup);
        let lookupTurn = 0;
        function clearLookup() {
            lookupTurn++;
            find.disabled = false;
            reference.removeAttribute('aria-invalid');
            reference.removeAttribute('aria-describedby');
            findNotice.textContent = '';
            findNotice.setAttribute('role', 'status');
        }
        reference.addEventListener('input', clearLookup);
        async function locateSection() {
            if (!current() || !container.contains(lookup)) return;
            clearLookup();
            const id = reference.value.trim().toUpperCase();
            if (!/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(id)) {
                reference.setAttribute('aria-invalid', 'true');
                reference.setAttribute('aria-describedby', findNotice.id);
                findNotice.setAttribute('role', 'alert');
                findNotice.textContent = registrationLabels.enrollment_invalid;
                reference.focus();
                return;
            }
            const turn = lookupTurn;
            const active = () => turn === lookupTurn && current() && container.contains(lookup);
            find.disabled = true;
            findNotice.textContent = registrationLabels.refreshing_sections;
            findNotice.focus();
            try {
                const selected = await exactEnrollment(id);
                if (!active()) return;
                if (!selected) {
                    findNotice.textContent = notificationLabels.enrollment_return_missing;
                    return;
                }
                returnHint = ['#enrollment-' + id, id];
                sectionLists.get(selected.id)({ ...selected, selected_enrollment_id: id });
                returnHint = null;
                const target = returnTargets.shift();
                if (!target || returnTargets.length) return denyRegistration();
                findNotice.textContent = registrationLabels.enrollment_found;
                if (document.activeElement === findNotice) target.focus();
            } catch (error) {
                if (!active()) return;
                if ([401, 403, 404].includes(error.status)) return denyRegistration();
                findNotice.setAttribute('role', 'alert');
                findNotice.textContent = registrationLabels.sections_failed;
            } finally {
                if (active()) find.disabled = false;
            }
        }
        function followEnrollment() {
            if (!current()) return;
            const hint = /^#enrollment-([0-7][0-9A-HJKMNP-TV-Z]{25})$/.exec(location.hash);
            if (!hint) return;
            history.replaceState(history.state, '', location.pathname + location.search);
            lookup.open = true;
            reference.value = hint[1];
            void locateSection();
        }
        function registeredSections(student) {
            const owner = me.person.id;
            const rows = el('div');
            let revision = 0;
            const draw = data => {
                const version = revision + 1;
                const content = sectionRows(data, (label, run) => registrationButton(label, () => {
                    if (revision === version && !rows.inert && container.contains(rows)) return run();
                }));
                revision = version;
                rows.replaceChildren(content);
            };
            draw(student);
            const status = el('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite', class: 'form-text' });
            const refresh = el('button', { type: 'button', class: 'btn campus-button-outline' }, registrationLabels.refresh_sections);
            const navigation = el('div', { class: 'd-flex gap-2 flex-wrap mb-2' });
            const host = el('div', { class: 'mt-3' }, refresh, status, navigation, rows);
            const active = () => current() && container.contains(host) && host.contains(refresh);
            function controls(data, stack) {
                navigation.replaceChildren();
                const add = (label, target) => {
                    const action = el('button', { type: 'button', class: 'btn campus-button-outline' }, label);
                    action.addEventListener('click', () => {
                        if (navigation.contains(action)) void load(target);
                    });
                    navigation.append(action);
                };
                if (data.selected_enrollment_id || stack.length) add(registrationLabels.latest_sections, []);
                if (stack.length > 1) add(registrationLabels.newer_sections, stack.slice(0, -1));
                if (data.next_after) add(registrationLabels.older_sections, [...stack, data.next_after]);
            }
            function show(data, stack = []) {
                draw(data);
                controls(data, stack);
                student.enrollments = data.enrollments;
                student.next_after = data.next_after;
                delete student.selected_enrollment_id;
                status.textContent = '';
                refresh.disabled = rows.inert = navigation.inert = false;
            }
            sectionLists.set(student.id, show);
            async function load(stack) {
                if (!active() || refresh.disabled) return;
                clearLookup();
                const version = revision;
                refresh.disabled = true;
                rows.inert = navigation.inert = true;
                status.setAttribute('role', 'status');
                status.textContent = registrationLabels.refreshing_sections;
                status.focus();
                try {
                    const after = stack.at(-1);
                    const updated = after ? await olderPage(student, after)
                        : refreshedStudent(await profileRequest(owner)('/portal/api/registration-context/'), student);
                    if (!active() || version !== revision) return;
                    if (!updated) return denyRegistration();
                    show(updated, stack);
                    status.textContent = stack.length
                        ? registrationLabels.sections_page.replace('{page}', String(stack.length + 1))
                        : registrationLabels.sections_updated;
                } catch (error) {
                    if (!active() || version !== revision) return;
                    if ([401, 403, 404].includes(error.status)) return denyRegistration();
                    status.setAttribute('role', 'alert');
                    status.textContent = error.status === 409 ? registrationLabels.sections_changed : registrationLabels.sections_failed;
                } finally {
                    if (version === revision) refresh.disabled = rows.inert = navigation.inert = false;
                }
            }
            controls(student, []);
            refresh.addEventListener('click', () => void load([]));
            return host;
        }
        for (const student of me.students) {
            let requestedEntry = waitlistHint?.[1] === student.id ? waitlistHint[2] : null;
            const waitlistHistory = registrationButton('Your waitlist requests', () => {
                const locate = requestedEntry;
                requestedEntry = null;
                return waitlistUi().mine(student.id, changed, locate);
            });
            if (requestedEntry) requestHistory = waitlistHistory;
            container.append(
                surface(
                    'Your registered sections',
                    el('p', { class: 'campus-muted' }, ceuLabels.offered_help || 'Offered CEUs are not earned units.'),
                    registrationButton('Drop selected courses', () => dropPlans.start(student.id, changed)),
                    registrationButton(dropPlanLabels.saved_find,
                        () => dropPlans.recover(student.id, changed)),
                    waitlistHistory, registrationButton(config.waitlist_labels.find_saved_change,
                        () => waitlistUi().recover(student.id, changed)),
                    findRegistrationReceipt(student.id, 'registration'), findRegistrationReceipt(student.id, 'schedule'),
                    findRegistrationReceipt(student.id, 'drop'), findRegistrationReceipt(student.id, 'section-change'),
                    registeredSections(student),
                ),
            );
        }
        restoreRegistrationPosition();
        const selected = new Map();
        let creditDraft = null;
        const cart = el(
            'section',
            { class: 'campus-surface p-4 my-4', 'aria-label': 'Your planned schedule' },
            el('h2', { class: 'h4' }, registrationLabels.draft_title),
            el(
                'p',
                {},
                registrationLabels.draft_help,
            ),
        );
        const studentChoice = control(cart, 'plan_student', registrationLabels.student, 'select', { required: true });
        selectOptions(
            studentChoice,
            me.students.map((item) => ({ id: item.id, label: programName(item.primary_program_id) })),
        );
        if (me.students.length === 1) studentChoice.value = me.students[0].id;
        const planLabels = window.degreeEligibilityLabels;
        const pursuitChoice = control(cart, 'plan_pursuit', planLabels.plan_pursuit, 'select',
            { required: true, disabled: true });
        const pursuitStatus = el('p', { role: 'status', tabindex: '-1', class: 'form-text' });
        const pursuitMore = el('button', { type: 'button', class: 'btn campus-button-outline' }, planLabels.pursuit_more);
        pursuitMore.hidden = true;
        cart.append(el('p', { class: 'form-text' }, planLabels.plan_pursuit_help), pursuitStatus, pursuitMore);
        const pursuitChoices = window.createRegistrationPursuitChoices({ node: el, request, labels: registrationLabels,
            eligibility: planLabels, select: pursuitChoice, status: pursuitStatus, more: pursuitMore,
            student: () => studentChoice.value, active: current, changed: () => drawSelection(), denied: () => denyRegistration(),
        });
        const selectedList = el('div', { 'aria-live': 'polite' });
        let discovery = null;
        function drawSelection() {
            selectedList.replaceChildren(
                el('p', { role: 'status' }, registrationLabels.draft_count.replace('{count}', selected.size)),
            );
            if (selected.size)
                selectedList.append(
                    table(
                        [registrationLabels.section, registrationLabels.action],
                        [...selected].map(([id, item]) => [
                            `${item.course_code} · ${item.section_code}`,
                            el('div', { class: 'd-flex flex-wrap gap-2' },
                                el('button', { type: 'button', class: 'btn campus-button-outline text-wrap',
                                    'data-planned-section': id,
                                    'aria-label': registrationLabels.inspect_named.replace('{section}', item.section_code),
                                    onclick: () => {
                                        if (!current() || !selected.has(id)) return;
                                        discovery?.inspect(item, () => {
                                            const control = selectedList.querySelector(`[data-planned-section="${id}"]`);
                                            (control || studentChoice).focus();
                                        });
                                    },
                                }, registrationLabels.inspect_section),
                                registrationButton(registrationLabels.remove, () => {
                                    selected.delete(id);
                                    delete creditDraft?.creditChoices[id];
                                    delete creditDraft?.unfinished[id];
                                    drawSelection();
                                })),
                        ]),
                        registrationLabels.selected,
                    ),
                );
            reviewScheduleButton.disabled = !selected.size || !studentChoice.value || !pursuitChoice.value
                || !pursuitChoices.ready();
        }
        studentChoice.addEventListener('change', () => {
            creditDraft = null;
            if (current()) pursuitChoices.load();
        });
        pursuitChoice.addEventListener('change', () => { creditDraft = null; });
        let generation = 0;
        let planContext = null;
        const samePlan = () => current() && pursuitChoices.ready() && cart.isConnected
            && planContext?.student === studentChoice.value && planContext?.assignment === pursuitChoice.value
            && !pursuitChoice.disabled && planContext.sections === JSON.stringify([...selected.keys()]);
        const reviewSchedule = window.createRegistrationPlanReview({
            node: el,
            request, task,
            money: amount,
            button: registrationButton,
            open: (title) => {
                const body = el('div');
                dialog(title, body);
                generation = portalDialogGeneration;
                return body;
            },
            isCurrent: () => samePlan() && generation === portalDialogGeneration,
            approvals: graduateRegistration && {
                label: config.graduate_registration_labels.plan_approvals,
                open: (row, back) => graduateRegistration.open(row.student.id, row.section.id,
                    () => { if (samePlan()) return back(); }, row.student.assignment_id, null,
                    config.graduate_registration_labels.back_schedule),
            },
        });
        const reviewScheduleButton = registrationButton(
            registrationLabels.review,
            () => {
                if (!current() || !selected.size || !pursuitChoices.ready()) throw new Error(planLabels.pursuit_review);
                planContext = { student: studentChoice.value, assignment: pursuitChoice.value,
                    sections: JSON.stringify([...selected.keys()]) };
                return reviewSchedule({
                    ...(creditDraft?.pursuit === pursuitChoice.value ? creditDraft : {}),
                    student: studentChoice.value,
                    assignment: pursuitChoice.value,
                    assignmentLabel: pursuitChoice.selectedOptions[0].textContent,
                    onDenied: () => denyRegistration(),
                    sections: [...selected.keys()],
                    reviewUrl: '/portal/api/registration-plan/review/',
                    commitUrl: '/portal/api/registration-plan/commit/',
                    waitlist: {
                        label: config.waitlist_labels.plan_options,
                        open: (row, credits, back) => {
                            const entry = row.student.waitlist?.entry_id;
                            return waitlistUi(true).place(row.student.id, row.section,
                                () => { if (samePlan()) return back(); }, true, credits,
                                enrollmentReference(entry) ? entry : null, config.waitlist_labels.back_schedule);
                        },
                    },
                    recoveryOptions: {
                        labels: registrationChangeLabels,
                        path: id => `/portal/api/students/${planContext.student}/schedule-receipts/${id}/`,
                    },
                    onRevise: draft => {
                        creditDraft = { ...draft, pursuit: pursuitChoice.value };
                        bootstrap.Modal.getInstance(one('#campus-dialog')).hide();
                    },
                    onComplete: async (result, sectionLabels) => {
                        if (!current()) return;
                        selected.clear();
                        bootstrap.Modal.getInstance(one('#campus-dialog')).hide();
                        await renderService(null, null, savedScheduleOutcome(result, sectionLabels));
                    },
                });
            },
            true,
        );
        const addToPlan = (course) => {
            if (!current()) return;
            if (selected.has(course.id)) throw new Error(registrationLabels.duplicate);
            if (selected.size >= 10) throw new Error(registrationLabels.maximum);
            selected.set(course.id, course);
            drawSelection();
        };
        addToRegistrationPlan = addToPlan;
        cart.append(selectedList, reviewScheduleButton);
        drawSelection();
        container.append(cart);
        discovery = window.createRegistrationDiscovery({ node: el, request, labels: registrationLabels,
            eligibility: planLabels, terms: config.terms, control, selectOptions,
            card: (course, inspectOnly) => courseCard(course, true, inspectOnly), active: current, denied: () => denyRegistration(),
        }).mount(container);
        function stop(denied = false) {
            if (disposed) return;
            const ownsDialog = dialogOpener && container.contains(dialogOpener);
            window.removeEventListener('hashchange', followEnrollment);
            disposed = true; observer.disconnect(); selected.clear(); pursuitChoices.dispose();
            if (denied) me = null;
            if (addToRegistrationPlan === addToPlan) addToRegistrationPlan = null;
            container.replaceChildren();
            if (denied) container.append(el('p', { role: 'alert', tabindex: '-1', class: 'campus-notice' }, registrationLabels.denied));
            if (ownsDialog) {
                one('#campus-dialog-title').textContent = registrationLabels.title;
                one('#campus-dialog-body').replaceChildren();
                if (denied && one('#campus-dialog').classList.contains('show')) {
                    const notice = el('p', { role: 'alert', tabindex: '-1', class: 'campus-notice', 'data-registration-alert': '' }, registrationLabels.denied);
                    one('#campus-dialog-body').append(notice); notice.focus();
                }
            }
            if (denied && (!ownsDialog || !one('#campus-dialog').classList.contains('show'))) container.querySelector('[role="alert"]')?.focus();
            window.removeEventListener('pagehide', leaving);
        }
        function denyRegistration() { if (current()) stop(true); }
        window.addEventListener('hashchange', followEnrollment);
        registrationDenied = denyRegistration;
        const observer = new MutationObserver(() => { if (!current()) stop(); });
        const leaving = () => { one('#campus-dialog-title').textContent = registrationLabels.title; stop(); };
        window.addEventListener('pagehide', leaving);
        requestAnimationFrame(() => { if (!current()) stop(); else observer.observe(document.body, {
            subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'hidden', 'inert'],
        }); });
    }

    function waitlistUi(returnToSchedule = false, resumeRegistration = null) {
        return window.createSectionWaitlist({ node: el, request, table, button, task, enrollmentOutcome, portal: true,
            context: () => registrationParentActive, onDenied: () => registrationDenied?.(),
            close: returnToSchedule || resumeRegistration ? null : () => bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide(),
            register: resumeRegistration ?? (returnToSchedule ? null
                : (student, section, back, entry) => confirmRegistration({ id: section }, student, 'standard', entry)),
            open: title => { const body = el('div', { 'data-section-waitlist': '' }); dialog(title, body); return body; } });
    }
    function waitlistOptions(course) {
        const body = el('div');
        const form = el('form');
        const student = control(form, 'student_id', 'Student program', 'select', { required: true });
        selectOptions(student, me.students.map(item => ({ id: item.id, label: programName(item.primary_program_id) })));
        if (me.students.length === 1) student.value = me.students[0].id;
        const submit = el('button', { type: 'submit', class: 'btn campus-button' }, 'View waitlist options');
        form.append(submit);
        form.addEventListener('submit', event => { event.preventDefault(); if (form.reportValidity()) task(() => waitlistUi().place(student.value, { id: course.id }, renderService, true), submit); });
        body.append(form); dialog('Choose your student program', body);
    }
    function confirmRegistration(course, presetStudent = null, selectedBasis = 'standard', waitlistEntry = null, draft = null) {
        const form = el('form');
        const parentActive = registrationParentActive, parentDenied = registrationDenied;
        const currentForm = () => parentActive() && form.isConnected && !pageLeaving && dialogGeneration === portalDialogGeneration;
        const student = control(
            form,
            'student_id',
            'Student program',
            'select',
            { required: true },
        );
        selectOptions(
            student,
            me.students.map((item) => ({
                id: item.id,
                label: programName(item.primary_program_id),
            })),
        );
        if (presetStudent && me.students.some(item => item.id === presetStudent)) student.value = presetStudent;
        else if (me.students.length === 1) student.value = me.students[0].id;
        if (waitlistEntry !== null) student.disabled = true;
        const pursuitLabels = window.degreeEligibilityLabels;
        const pursuit = control(form, 'assignment_id', pursuitLabels.pursuit, 'select', { required: true, disabled: true });
        const pursuitNote = el('p', { role: 'status', tabindex: '-1', class: 'form-text' });
        const pursuitMore = el('button', { type: 'button', class: 'btn campus-button-outline' }, pursuitLabels.pursuit_more);
        pursuitMore.hidden = true;
        form.append(pursuitNote, pursuitMore);
        const schedulePanel = el('div');
        const confirmLabel = notificationLabels.registration_confirm;
        const confirmation = el('button', { class: 'btn campus-button', type: 'submit', disabled: true }, confirmLabel);
        const checkSaved = el('button', { type: 'button', class: 'btn campus-button-outline', hidden: true },
            registrationChangeLabels.registration_check);
        const recovery = el('p', { role: 'status', tabindex: '-1', class: 'form-text' });
        const protection = window.createPrivateDecisionControls({ node: el, task, root: form, status: recovery });
        let original = null, locked = [], saving = false;
        let serial = 0, reviewedStudent = '', reviewedPursuit = '', reviewed = null, dialogGeneration = 0;
        const presenter = window.createRegistrationSchedule({ node: el });
        const auditLabels = config.course_auditing_labels || {};
        const basis = el('select', { id: 'portal-registration-basis', class: 'form-select' },
            el('option', { value: 'standard' }, auditLabels.standard),
            ...(course.auditing?.self_service ? [el('option', { value: 'audit' }, auditLabels.audit)] : []));
        basis.value = course.auditing?.self_service && selectedBasis === 'audit' ? 'audit' : 'standard';
        if (course.auditing?.self_service) form.append(
            el('label', { for: basis.id, class: 'form-label' }, auditLabels.basis), basis);
        let creditControl = null, creditsMilli = draft?.credits ?? null, restoreChecks = false;
        function invalidateReview() {
            serial++; reviewed = null; confirmation.disabled = true;
            schedulePanel.querySelector('[data-registration-reference]')?.remove();
            schedulePanel.querySelector('[data-registration-waitlist]')?.remove();
            schedulePanel.querySelector('[data-registration-approvals]')?.remove();
        }
        const pursuitChoices = window.createRegistrationPursuitChoices({ node: el, request, labels: registrationLabels,
            eligibility: pursuitLabels, select: pursuit, status: pursuitNote, more: pursuitMore,
            student: () => student.value, preferred: draft?.pursuit, active: currentForm,
            changed: () => { if (currentForm() && !original) { invalidateReview(); task(checkSchedule); } },
            denied: () => {
                confirmation.disabled = true; reviewed = null; schedulePanel.replaceChildren();
                if (parentDenied) parentDenied();
                else { form.replaceChildren(el('p', { role: 'alert', tabindex: '-1' }, registrationLabels.denied)); form.querySelector('[role="alert"]').focus(); }
            },
        });
        function denyReview() {
            pursuitChoices.dispose();
            if (parentDenied) parentDenied();
            else {
                form.replaceChildren(el('p', { role: 'alert', tabindex: '-1' }, registrationLabels.denied));
                form.querySelector('[role="alert"]').focus();
            }
        }
        async function checkSchedule(refresh = false) {
            if (original || !currentForm() || !window.privateWorkflowActive(form)) return;
            recovery.textContent = ''; recovery.setAttribute('role', 'status');
            if (!pursuitChoices.ready()) {
                serial++; reviewed = null; confirmation.disabled = true; schedulePanel.replaceChildren(); return;
            }
            if (creditControl) creditsMilli = creditControl.read();
            const previousChecks = schedulePanel.querySelector('details[data-checks-attention]');
            restoreChecks = refresh && (previousChecks?.open ?? restoreChecks);
            const turn = ++serial, selected = student.value, selectedPursuit = pursuit.value;
            reviewedStudent = '';
            reviewedPursuit = '';
            reviewed = null;
            confirmation.disabled = true;
            schedulePanel.replaceChildren(el('p', { role: 'status' }, 'Reviewing eligibility, timetable and fees…'));
            if (!selected || !selectedPursuit) {
                schedulePanel.replaceChildren(el('p', { role: 'status' }, pursuitLabels.pursuit_choose));
                return;
            }
            const current = () => form.isConnected && turn === serial && student.value === selected
                && pursuit.value === selectedPursuit && pursuitChoices.ready() && currentForm() && window.privateWorkflowActive(form);
            let result;
            try {
                result = await request('/portal/api/registration/review/', 'POST', { student_id: selected, assignment_id: selectedPursuit, section_id: course.id, credits_milli: creditsMilli, basis: basis.value });
            } catch (error) {
                if (!current()) return;
                if ([401, 403, 404].includes(error.status)) return denyReview();
                schedulePanel.replaceChildren(...(refresh && creditControl ? [creditControl.card] : []));
                recovery.textContent = notificationLabels.registration_review_unavailable;
                recovery.setAttribute('role', 'alert');
                recovery.focus();
                return;
            }
            if (!current()) return;
            if (result?.section?.id !== course.id || result.students?.length !== 1 || result.students[0]?.id !== selected
                || result.students[0].assignment_id !== selectedPursuit || (result.basis ?? 'standard') !== basis.value
                || !window.matchesRegistrationCredits(result.section, result.students[0], creditsMilli)) return denyReview();
            if (waitlistEntry !== null && (selected !== presetStudent || result.students[0].waitlist?.entry_id !== waitlistEntry)) {
                const alert = el('p', { role: 'alert', tabindex: '-1' }, config.waitlist_labels.request_changed);
                schedulePanel.replaceChildren(alert);
                alert.focus();
                return;
            }
            reviewedStudent = selected;
            reviewedPursuit = selectedPursuit;
            reviewed = result;
            creditControl = result.students[0]?.enrollment_id ? null : window.createRegistrationCreditInput({ node: el }, result.section,
                creditsMilli ?? result.students[0]?.credits_milli, invalidateReview, '', result.students[0].waitlist);
            schedulePanel.replaceChildren(...[creditControl?.card, presenter.registration(result, amount)].filter(Boolean));
            const checks = schedulePanel.querySelector('details[data-checks-attention]');
            if (restoreChecks && checks) checks.open = true;
            const candidate = result.students[0];
            const queue = candidate.waitlist;
            const currentEntry = enrollmentReference(queue?.entry_id) ? queue.entry_id : null;
            if (basis.value === 'standard' && presenter.canReviewWaitlist(result.section, candidate)) {
                const reviewWaitlist = button(config.waitlist_labels.options, () => {
                    if (!current() || reviewed !== result || original) return;
                    const draft = { pursuit: selectedPursuit, credits: creditsMilli };
                    const resume = entry => confirmRegistration(course, selected, 'standard', entry, draft);
                    waitlistUi(false, (student, section, back, entry) => resume(entry)).place(selected, course,
                        () => resume(waitlistEntry), true, candidate.credits_milli ?? null, currentEntry, config.waitlist_labels.back_registration);
                });
                reviewWaitlist.dataset.registrationWaitlist = '';
                schedulePanel.append(reviewWaitlist);
            }
            if (graduateRegistration && candidate.readiness?.some(check => check.code.startsWith('graduate_'))) {
                const approvals = button(config.graduate_registration_labels.open_approvals, () => {
                    if (!current() || reviewed !== result || original) return;
                    const draft = { pursuit: selectedPursuit, credits: creditsMilli };
                    const reviewedBasis = basis.value;
                    return graduateRegistration.open(selected, course.id,
                        () => confirmRegistration(course, selected, reviewedBasis, waitlistEntry, draft),
                        selectedPursuit, null, config.graduate_registration_labels.back_registration);
                });
                approvals.dataset.registrationApprovals = '';
                schedulePanel.append(approvals);
            }
            confirmation.disabled = !presenter.canConfirm(result) || !enrollmentReference(result.operation_id);
            if (refresh) recovery.textContent = confirmation.disabled
                ? notificationLabels.registration_review_blocked : notificationLabels.registration_review_ready;
            if (!confirmation.disabled) {
                const labels = registrationChangeLabels;
                schedulePanel.append(el('section', { 'aria-label': labels.registration_reference, 'data-registration-reference': '' },
                    el('h3', { class: 'h6' }, labels.registration_reference),
                    el('p', { class: 'text-break' }, el('code', {}, result.operation_id)),
                    el('p', {}, labels.receipt_reference_help)));
            }
        }
        basis.addEventListener('change', () => {
            if (!currentForm() || original) return;
            invalidateReview(); creditControl = null; creditsMilli = null; task(checkSchedule);
        });
        student.addEventListener('change', () => {
            if (currentForm() && !original) { invalidateReview(); pursuitChoices.load(); }
        });
        form.append(
            schedulePanel,
            el('button', { type: 'button', class: 'btn btn-outline-secondary',
                onclick: event => task(() => checkSchedule(true), event.currentTarget) }, notificationLabels.registration_refresh_review),
            confirmation, checkSaved,
            recovery,
        );
        function unlock() {
            original = null;
            checkSaved.hidden = true;
            form.removeAttribute('data-private-confirmation-pending');
            for (const [field, disabled] of locked) field.disabled = disabled;
            locked = [];
        }
        function announce(message, alert = false) {
            recovery.textContent = message;
            recovery.setAttribute('role', alert ? 'alert' : 'status');
            if (alert) recovery.focus();
        }
        function uncertain(message = notificationLabels.registration_uncertain) {
            confirmation.textContent = protection.labels.retry;
            confirmation.disabled = false;
            checkSaved.hidden = false;
            checkSaved.disabled = false;
            announce(message, true);
        }
        function denyRegistrationReceipt() {
            unlock(); pursuitChoices.dispose();
            if (parentDenied) parentDenied();
            else { form.replaceChildren(recovery); announce(registrationLabels.denied, true); }
        }
        function matches(result) {
            return original && window.validSingleRegistrationReceipt(result, original.student_id, original.operation_id, original.credits_milli)
                && result.section_id === original.section_id
                && (result.registrations[0].basis ?? 'standard') === original.basis;
        }
        async function finish(result) {
            const section = reviewed.section.code;
            unlock();
            bootstrap.Modal.getInstance(one('#campus-dialog')).hide();
            const outcome = singleRegistrationOutcome(result, section);
            if (result.registrations[0].created) outcome.message = notificationLabels.registered;
            await renderService(null, null, outcome);
        }
        checkSaved.addEventListener('click', () => {
            if (saving || !original || !currentForm() || !window.privateWorkflowActive(form)) return;
            void task(async () => {
                if (saving || !original || !currentForm()) return;
                saving = true; confirmation.disabled = checkSaved.disabled = true;
                announce(registrationChangeLabels.registration_lookup_loading);
                let result;
                try {
                    result = await request(`/portal/api/students/${original.student_id}/registration-receipts/${original.operation_id}/`);
                } catch (error) {
                    if (!currentForm()) return;
                    if ([401, 403].includes(error.status)) { denyRegistrationReceipt(); return; }
                    if (error.status === 404) {
                        try {
                            const students = await readStudentLinks(me.person.id);
                            if (!currentForm()) return;
                            if (!students.some(row => row.id === original.student_id)) {
                                denyRegistrationReceipt(); return;
                            }
                        } catch (denial) {
                            if (!currentForm()) return;
                            if ([401, 403, 404].includes(denial.status)) { denyRegistrationReceipt(); return; }
                        }
                    }
                    uncertain(registrationChangeLabels.registration_check_uncertain);
                    return;
                } finally { saving = false; }
                if (!currentForm()) return;
                if (!matches(result)) { denyRegistrationReceipt(); return; }
                await finish(result);
            });
        });
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            if (saving || confirmation.disabled || !currentForm() || !window.privateWorkflowActive(form)) return;
            void task(async () => {
                if (!original) {
                    if (!pursuitChoices.ready() || !form.reportValidity()) return;
                    if (reviewedStudent !== student.value || reviewedPursuit !== pursuit.value || !reviewed || !presenter.canConfirm(reviewed)) throw new Error(pursuitLabels.pursuit_review);
                    original = {
                        student_id: student.value,
                        assignment_id: pursuit.value,
                        section_id: course.id,
                        credits_milli: creditsMilli,
                        basis: basis.value,
                        operation_id: reviewed.operation_id,
                        revision: reviewed.revision,
                        review_token: reviewed.review_token,
                    };
                    locked = [...form.querySelectorAll('input, select, textarea, button')].filter(field => field !== confirmation && field !== checkSaved)
                        .map(field => [field, field.disabled]);
                    for (const [field] of locked) field.disabled = true;
                    form.setAttribute('data-private-confirmation-pending', '');
                }
                saving = true; confirmation.disabled = checkSaved.disabled = true;
                announce(protection.labels.confirmation_saving);
                let result;
                try {
                    result = await request('/portal/api/register/', 'POST', original);
                } catch (error) {
                    if (!currentForm()) return;
                    if ([401, 403, 404].includes(error.status)) {
                        denyRegistrationReceipt();
                    } else if ([400, 409, 410, 422].includes(error.status)) {
                        const refused = error.status === 422 ? { ...original } : null;
                        unlock(); invalidateReview();
                        confirmation.textContent = confirmLabel;
                        announce(protection.labels.review_changed, true);
                        if (refused) void showRegistrationDenial(form, refused);
                    } else uncertain();
                    return;
                } finally { saving = false; }
                if (!currentForm()) return;
                if (!matches(result)) { uncertain(); return; }
                await finish(result);
            });
        });
        dialog('A new possibility, on your schedule.', form);
        dialogGeneration = portalDialogGeneration;
        if (draft) student.focus();
        protection.protect(() => !original);
        one('#campus-dialog').addEventListener('shown.bs.modal', () => {
            if (form.isConnected && !pageLeaving && dialogGeneration === portalDialogGeneration
                && pursuitNote.getAttribute('role') === 'alert') pursuitNote.focus();
        }, { once: true });
    }

    /** Shows the recorded reason for a refused confirmation without moving focus. */
    async function showRegistrationDenial(form, refused) {
        let response;
        try {
            response = await request(`/portal/api/students/${encodeURIComponent(refused.student_id)}/sections/${encodeURIComponent(refused.section_id)}/registration-denials/`);
        } catch (error) { return; }
        const latest = (response?.denials || []).find(row => row.operation_id === refused.operation_id);
        if (!form.isConnected || typeof latest?.reason !== 'string') return;
        form.querySelector('[data-registration-denial]')?.remove();
        form.append(el('p', { class: 'small text-body-secondary mt-2 mb-0', role: 'status', 'data-registration-denial': '' }, latest.reason));
    }

    const transcriptCopies = window.createTranscriptCopies({ node: el, request, labels: config.transcript_design_labels });

    function transcripts(container, retainedDraft = null) {
        const labels = config.owner_transcript_labels;
        if (!window.validOwnerTranscriptContext(me)) {
            me = null;
            const recovery = JSON.parse(document.getElementById('workflow-recovery-labels').textContent);
            const message = el('p', { role: 'alert', tabindex: '-1' }, recovery.denied);
            container.replaceChildren(message);
            message.focus();
            return;
        }
        let ownerActions;
        if (!me.students.length) {
            container.append(
                empty(
                    'Your record will grow with you.',
                    'Transcript services become available once you have a student record.',
                ),
            );
            return;
        }
        const copyLabels = config.transcript_design_labels;
        const owner = me;
        const earnedTotal = items => items.length
            ? items.reduce((sum, item) => sum + item.earned_ceus.earned_milli, 0) : null;
        const verifiedRows = (response, student, ceu) => {
            const text = value => typeof value === 'string' && value.trim() !== '';
            const valid = item => {
                if (!text(item?.course_code) || !text(item.course_title)) return false;
                if (ceu) {
                    const units = item.earned_ceus, day = units?.completed_on;
                    return text(item.term_code) && typeof item.term_label_retained === 'boolean'
                        && !('completed_milli' in item) && !('grade_code' in item)
                        && Number.isSafeInteger(units?.earned_milli) && units.earned_milli >= 0 && units.earned_milli <= 999999
                        && text(day) && /^\d{4}-\d{2}-\d{2}$/.test(day) && Number.isFinite(Date.parse(day))
                        && new Date(day).toISOString().slice(0, 10) === day;
                }
                return item.student_id === student.id && window.academicRecordPresentation.id(item.id)
                    && ['transfer', 'institutional'].includes(item.credit_type) && !('earned_ceus' in item)
                    && (item.term_code === null || text(item.term_code))
                    && (item.completed_milli === null || Number.isSafeInteger(item.completed_milli) && item.completed_milli >= 0)
                    && (item.grade_code === null || text(item.grade_code));
            };
            const items = response?.items;
            if (response?.student_id !== student.id || response.purpose !== (ceu ? 'continuing_education' : 'academic')
                || !Array.isArray(items) || !items.every(valid)
                || (ceu ? response.award_count !== items.length || response.earned_ceu_milli !== earnedTotal(items)
                    : new Set(items.map(row => row.id)).size !== items.length)) {
                throw Object.assign(new Error(), { status: 403 });
            }
            return items;
        };
        const recordTerm = item => !item.term_code ? copyLabels.record_unknown
            : [1, '1', true].includes(item.term_label_retained) ? item.term_code
                : item.term_code + ' · ' + copyLabels.record_current_label;
        const academicRow = item => {
            const term = recordTerm(item);
            const type = item.credit_type === 'transfer' ? copyLabels.record_transfer
                : item.basis === 'audit' ? copyLabels.record_audit : copyLabels.record_institutional;
            return [term, item.course_code, item.course_title, type,
                item.completed_milli === null ? copyLabels.record_unknown : item.completed_milli / 1000,
                item.status === 'V' ? copyLabels.record_voided : item.grade_code || copyLabels.record_ungraded];
        };
        const openRecord = (student, ceu = false) => {
            if (pageLeaving || !container.isConnected || me !== owner) return;
            const identity = `${me.person.given_name} ${me.person.family_name} · ${me.person.institutional_id}`;
            let turn;
            const viewer = window.createPrivateTranscriptRecord({ node: el, request, labels: copyLabels,
                active: () => !pageLeaving && container.isConnected && turn === portalDialogGeneration });
            const record = viewer({ path: `/portal/api/students/${encodeURIComponent(student.id)}/transcript/`
                + (ceu ? '?purpose=continuing_education' : ''),
                rows: response => verifiedRows(response, student, ceu),
                render: (items, root, denied) => {
                    if (ceu) root.append(
                        table([ceuLabels.record_term, ceuLabels.record_course, ceuLabels.record_title,
                            ceuLabels.earned_completion, ceuLabels.earned_title],
                        items.map(item => [recordTerm(item), item.course_code, item.course_title,
                            item.earned_ceus.completed_on, earnedCeuText(item.earned_ceus)]), ceuLabels.ceu_transcript),
                        items.length ? el('p', { class: 'fw-semibold' }, ceuLabels.earned_total + ' · ',
                            earnedCeuText({ earned_milli: earnedTotal(items) })) : el('p', { role: 'status' }, ceuLabels.ceu_empty),
                        transcriptCopies(student.id, true, '/portal/api', denied),
                        el('p', { class: 'campus-muted mt-3' }, ceuLabels.ceu_record_help));
                    else root.append(el('p', {}, identity),
                        table([copyLabels.record_term, copyLabels.record_course, copyLabels.record_title, copyLabels.record_type,
                            copyLabels.record_credits, copyLabels.record_grade], items.map(academicRow), copyLabels.record_table),
                        ...(items.length ? [] : [el('p', { role: 'status' }, copyLabels.record_empty)]),
                        el('p', { class: 'campus-muted mt-3' }, copyLabels.record_reference),
                        transcriptCopies(student.id, false, '/portal/api', denied));
                },
            });
            dialog(ceu ? ceuLabels.ceu_unofficial : copyLabels.record_academic, record.root);
            turn = portalDialogGeneration;
            return record.load();
        };
        container.append(surface(copyLabels.record_heading,
            el('p', { class: 'campus-muted' }, copyLabels.record_intro),
            me.students.map(student => button(ceuLabels.ceu_record, () => openRecord(student, true))),
            me.students.map(student => button(`${copyLabels.record_open} · ${programName(student.primary_program_id)}`,
                () => openRecord(student)))));
        const form = el('form');
        const student = control(
            form,
            'student_id',
            'Student program',
            'select',
            { required: true },
        );
        selectOptions(
            student,
            me.students.map((item) => ({
                id: item.id,
                label: programName(item.primary_program_id),
            })),
        );
        if (me.students.length === 1) student.value = me.students[0].id;
        const delivery = control(form, 'delivery', labels.delivery, 'select', { required: true });
        selectOptions(delivery, [
            { id: 'pickup', label: labels.delivery_pickup },
            { id: 'mail', label: labels.delivery_mail },
        ]);
        delivery.value = 'pickup';
        form.append(el('p', { class: 'campus-muted' }, labels.delivery_help));
        /* The mailing address is one value to the request workflow: its fields as the JSON object the server checks. */
        const addressHelp = `portal-address-help-${++controlSequence}`;
        const recipient = el('fieldset', { class: 'mb-4', hidden: true, disabled: true, 'aria-describedby': addressHelp },
            el('legend', { class: 'form-label fw-semibold' }, labels.address),
            el('p', { class: 'form-text', id: addressHelp }, labels.address_help));
        form.append(recipient);
        const addressFields = Object.fromEntries([
            ['name', 120, 'name'], ['organization', 120, 'organization'], ['line1', 120, 'address-line1'],
            ['line2', 120, 'address-line2'], ['city', 80, 'address-level2'], ['region', 80, 'address-level1'],
            ['postal_code', 20, 'postal-code'], ['country', 60, 'country-name'],
        ].map(([key, maxlength, autocomplete]) => [key,
            control(recipient, `address_${key}`, labels[`address_${key}`], 'text', { maxlength, autocomplete })]));
        const requiredAddress = ['name', 'line1', 'city', 'country'];
        Object.defineProperty(recipient, 'value', {
            get: () => recipient.disabled ? '' : JSON.stringify(Object.fromEntries(
                Object.entries(addressFields).map(([key, field]) => [key, field.value.trim()]))),
            set: value => {
                let saved = {};
                try { saved = value ? JSON.parse(value) : {}; } catch { saved = {}; }
                for (const [key, field] of Object.entries(addressFields)) {
                    field.value = typeof saved?.[key] === 'string' ? saved[key] : '';
                }
            },
        });
        const showAddress = () => {
            const mail = delivery.value === 'mail';
            recipient.hidden = !mail;
            recipient.disabled = !mail;
            for (const key of requiredAddress) addressFields[key].required = mail;
        };
        delivery.addEventListener('change', showAddress);
        form.append(
            el(
                'p',
                { class: 'campus-muted' },
                config.service_fee_labels.transcript_help,
            ),
            el(
                'button',
                { class: 'btn campus-button', type: 'submit' },
                labels.request,
            ),
        );
        const feeHost = el('section', { class: 'mt-3', 'aria-live': 'polite' });
        form.append(feeHost);
        container.append(surface('Request an official transcript', form));
        const feeHistory = el('section', { class: 'mt-4' }); container.append(feeHistory);
        const feeReference = takeFeeReference();
        requestAnimationFrame(() => {
            if (feeHistory.isConnected) void task(() =>
                serviceFees.ownerList(feeHistory, 'transcript', null, owner.person.id, null, feeReference));
        });
        const list = el('div');
        const listPage = (items, recent) => table(
            ['Requested', 'Delivery', 'Status', 'Actions'],
            items.map(item => {
                const href = `/portal/student/transcripts/requests/${encodeURIComponent(item.id)}/`;
                const action = recent && item.status === 'pending'
                    ? el('button', { type: 'button', class: 'btn campus-button-outline', 'data-transcript-cancel': '',
                        onclick: event => ownerActions.cancel(item, event.currentTarget) }, labels.cancel)
                    : el('a', { href }, labels.open);
                return [
                    el('a', { href, class: 'text-break' }, item.requested_at.slice(0, 10), el('br'),
                        labels.reference + ' · ' + item.id),
                    labels[`list_${item.delivery}`] ?? item.delivery,
                    item.on_hold?.length ? el('span', {}, chip(item.status), ' ',
                        el('span', { class: 'badge text-bg-warning' }, labels.on_hold)) : chip(item.status), action,
                ];
            }),
            'Your transcript requests',
        );
        if (me.transcript_requests.length) {
            list.append(listPage(me.transcript_requests, true));
            container.append(surface('Your requests', list));
        }
        if (window.createEnrollmentVerification) {
            const verification = window.createEnrollmentVerification({ node: el, request, labels: config.enrollment_verification_labels,
                students: me.students.map(item => ({ id: item.id, label: programName(item.primary_program_id) })) });
            container.append(verification.element);
            verification.start();
        }
        if (retainedDraft && me.students.some(item => item.id === retainedDraft.student_id)) {
            student.value = retainedDraft.student_id;
            delivery.value = ['pickup', 'mail'].includes(retainedDraft.delivery) ? retainedDraft.delivery : 'pickup';
            showAddress(); recipient.value = delivery.value === 'mail' ? retainedDraft.recipient : '';
        }
        ownerActions = window.createOwnerTranscriptRequests({ node: el, root: container, form, student, delivery, recipient, feeHost,
            submit: one('[type="submit"]', form), request: profileRequest(me.person.id), labels, person: me.person.id,
            requestId: me.request_id,
            list, listPage, students: me.students, next: me.transcript_next_after,
            active: () => !pageLeaving, ownerGate: serviceFees.ownerGate,
            render: (snapshot, draft = null) => renderService(snapshot, draft),
            denied: () => {
                if (me !== owner) return;
                me = null;
                portalDialogGeneration++;
                const modal = one('#campus-dialog');
                one('#campus-dialog-body')?.replaceChildren();
                if (modal) bootstrap.Modal.getInstance(modal)?.hide();
            },
            saved: (kind, status) => {
                if (kind === 'request' && status === 'pending') notice(feedbackText('transcript_requested', 'Your request is with the registrar. Follow its progress below.'));
                if (kind === 'cancel' && status === 'cancelled') notice(feedbackText('transcript_cancelled', 'Transcript request cancelled.'));
            },
        });
    }

    function accounts(container) {
        const labels = JSON.parse(one('#student-accounts-labels').textContent);
        const snapshot = value => ({ students: value?.students, payment_id: value?.payment_id,
            accounts: Array.isArray(value?.accounts) ? value.accounts.map(account => account
                && ({ ...account, term_label: termName(account.term_id) })) : value?.accounts });
        const close = () => bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide();
        const changed = async () => { close(); await renderService(); };
        function renderStatement(statement, selectedPayment) {
            const host = el('div'), overview = el('div');
            const detail = el('section', { hidden: true, 'aria-label': labels.payment_source_title });
            host.append(overview, detail);
            const entries = new Map();
            for (const entry of statement.entries) {
                if (typeof entry.operation_id === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(entry.operation_id)) {
                    entries.set(entry.operation_id, entries.has(entry.operation_id) ? null : entry);
                }
            }
            const selected = entries.get(selectedPayment);
            if (selectedPayment && selected?.type !== 'payment') {
                overview.append(el('p', { tabindex: '-1', role: 'status', 'data-statement-payment': '' },
                    labels.statement_payment_missing));
            }
            const status = entry => entry.reversed ? labels.reversed : labels.posted;
            const paymentSource = (refund, link) => {
                const payment = entries.get(link.payment_operation_id);
                const reference = labels.payment_link.replace('{payment}', link.payment_operation_id.slice(-8))
                    .replace('{amount}', amount(link.amount_minor, refund.currency));
                if (payment?.type !== 'payment' || link.amount_minor > payment.minor) {
                    return el('small', { class: 'd-block text-secondary' }, reference, ' ', labels.payment_source_unavailable);
                }
                const open = el('button', { type: 'button', class: 'btn btn-link text-start text-wrap p-0 d-block',
                    onclick: () => {
                        if (overview.hidden || !window.privateWorkflowActive(host)) return;
                        const heading = el('h3', { class: 'h5', tabindex: '-1' }, labels.payment_source_title);
                        const facts = el('dl', { class: 'record-summary record-summary-paired text-break' });
                        for (const [label, value] of [
                            [labels.payment_source_amount, amount(payment.minor, payment.currency)],
                            [labels.payment_source_status, status(payment)],
                            [labels.payment_refund_total, amount(refund.minor, refund.currency)],
                            [labels.payment_refund_status, status(refund)],
                            [labels.payment_refund_share, amount(link.amount_minor, refund.currency)],
                            ...(payment.linked_refund_minor == null ? [] : [
                                [labels.payment_linked_refunds, amount(payment.linked_refund_minor, payment.currency)],
                            ]),
                        ]) facts.append(el('div', {}, el('dt', {}, label), el('dd', {}, value)));
                        const back = el('button', { type: 'button', class: 'btn campus-button-outline text-wrap',
                            onclick: () => {
                                if (detail.hidden || !window.privateWorkflowActive(host)) return;
                                detail.hidden = true; detail.replaceChildren(); overview.hidden = false; open.focus();
                            },
                        }, labels.payment_source_back);
                        detail.replaceChildren(heading, el('p', {}, reference), facts,
                            el('p', { class: 'form-text' }, labels.payment_source_help), back);
                        overview.hidden = true; detail.hidden = false; heading.focus();
                    },
                }, reference);
                return open;
            };
            overview.append(el('p', { class: 'campus-amount' }, amount(statement.balance_minor, statement.currency)),
                ...(statement.balance_minor < 0 ? [el('p', { class: 'campus-muted' }, config.student_account_labels.credit_review)] : []),
                table([labels.entry, labels.amount, labels.status], statement.entries.map(entry => [
                    entry.balance_forward === true ? el('span', {}, labels.entry_balance_forward)
                    : entry.registration_price ? el('span', {}, entry.registration_price.name,
                        el('small', { class: 'd-block text-secondary' }, labels.price
                            .replace('{credits}', entry.registration_price.credits_milli / 1000)
                            .replace('{rate}', amount(entry.registration_price.rate_minor, entry.currency))),
                        el('small', { class: 'd-block text-secondary' }, entry.charge_source_label || labels.source_unknown))
                        : entry.type === 'refund' ? el('span', {}, labels.entry_refund,
                            ...(entry.refund_allocations?.length
                                ? entry.refund_allocations.map(link => paymentSource(entry, link))
                                : [el('small', { class: 'd-block text-secondary' }, labels.refund_source_unknown)]))
                        : el('span', {}, entry === selected && entry.type === 'payment'
                            ? el('span', { tabindex: '-1', 'data-statement-payment': '' }, labels.entry_payment)
                            : labels[`entry_${entry.type}`], ...(['charge', 'charge_credit'].includes(entry.type)
                            ? [el('small', { class: 'd-block text-secondary' }, entry.charge_source_label || labels.source_unknown)] : []),
                            entry.type === 'payment' && entry.linked_refund_minor > 0
                                ? el('small', { class: 'd-block text-secondary' }, labels.payment_linked_refunds, ' · ',
                                    amount(entry.linked_refund_minor, entry.currency))
                                : null),
                    amount(entry.type === 'charge_credit' ? -entry.minor : entry.minor, entry.currency),
                    status(entry),
                ]), labels.entries));
            return host;
        }
        return window.createStudentAccountsWorkspace({ node: el, request, labels, active: () => !pageLeaving,
            refreshContext: async () => snapshot(await request('/portal/api/accounts/context/')),
            openDialog: (title, body) => dialog(title, body),
            neutralDialog: title => { one('#campus-dialog-title').textContent = title; },
            closeDialog: () => { close(); one('#campus-dialog-body').replaceChildren(); one('#campus-dialog-title').textContent = labels.neutral; },
            pay: (account, status, payment) => accountPayments.ownerPay(account, payment, account.term_label,
                close, status.pending, status.available_minor, status.methods),
            renderStatement,
            renderAccounts: (body, context, workspace) => {
                const invoices = el('section', { class: 'mb-4', 'aria-label': config.tuition_labels.title });
                body.append(invoices);
                requestAnimationFrame(() => { if (!pageLeaving && invoices.isConnected) void window.createTuitionInvoices({
                    node: el, request, task, labels: config.tuition_labels, refundLabels: config.tuition_refund_labels, planLabels: config.payment_plan_labels,
                    close, active: body => !pageLeaving && body.isConnected && one('#campus-dialog').classList.contains('show'),
                    statementFor: (id, currency) => {
                        const account = context.accounts.find(row => row.id === id && row.currency === currency);
                        return account && workspace.action(account, (back, host, leave) => {
                            leave();
                            workspace.statement(account, back, host, config.tuition_labels.back_invoice);
                        });
                    },
                    open: title => { const body = el('div'); dialog(title, body); return body; }
                }).mount(invoices); });
                for (const student of context.students) {
                    const tax = config.tax_form_request_labels;
                    if (context.students.length > 1) body.append(el('p', { class: 'text-break' }, tax.student, ' ', student.id));
                    window.createTaxFormRequests({ node: el, request, labels: tax, student: student.id,
                        active: () => !pageLeaving && body.isConnected }).mount(body);
                }
                if (!context.accounts.length) { body.append(empty(labels.no_accounts, labels.no_accounts_help)); return; }
                for (const account of context.accounts) {
                    const balance = account.balance_minor;
                    const action = (label, run, primary = false) => button(label, workspace.action(account, run), primary);
                    body.append(surface(account.term_label,
                        el('p', { class: 'campus-muted mb-1' }, balance > 0 ? config.student_account_labels.amount_due
                            : balance < 0 ? config.student_account_labels.credit_balance : config.student_account_labels.current_balance),
                        el('p', { class: 'campus-amount' }, amount(Math.abs(balance), account.currency)),
                        balance < 0 ? el('p', { class: 'campus-muted' }, config.student_account_labels.credit_review) : null,
                        el('div', { class: 'campus-actions mt-3' },
                            action(config.payment_activity_labels.title, () => paymentActivity.open('account', account.id, changed,
                                null, null, null, (back, payment = null) =>
                                    workspace.statement(account, back, null, labels.back_payment_activity, payment))),
                            action(config.attendance_cost_labels.title, () => window.createAttendanceBudgets({ node: el, request, task,
                                staff: false, account, labels: config.attendance_cost_labels,
                                open: title => { const body = el('div'); dialog(title, body); return body; }
                            }).list(account.id, changed)),
                            action(config.aid_labels.title, () => window.createInstitutionalAid({ node: el, request, task,
                                staff: false, account, labels: config.aid_labels,
                                open: title => { const body = el('div'); dialog(title, body); return body; }
                            }).list(account.id, changed)),
                            action(config.payment_sharing_labels.share, () => accountPayments.link(account, close)),
                            action(labels.statement, () => workspace.statement(account)),
                            balance > 0 ? action(labels.pay, () => workspace.payment(account), true) : null)));
                }
                body.append(el('p', { class: 'campus-muted' }, labels.balances_help));
                const returned = new URLSearchParams(location.search).get('checkout');
                if (['returned', 'cancelled'].includes(returned)) body.prepend(el('p', { class: 'alert alert-info' }, labels[`checkout_${returned}`]));
            },
        }).mount(container);
    }

    function updates(container, preview = false) {
        const labels = JSON.parse(document.getElementById('workflow-recovery-labels').textContent);
        const t = labels.updates;
        const status = el('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' }, t.loading);
        const list = el('div');
        const more = button(t.older, load);
        more.hidden = true;
        container.append(list, status, more);
        const active = () => !pageLeaving && list.isConnected && container.contains(list);
        const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
        const base = '/portal/api/campus-news/';
        let person = preview ? me.person.id : null, after = null, busy = false;
        function say(text, alert = false) {
            status.setAttribute('role', alert ? 'alert' : 'status');
            status.textContent = text;
            if (alert) status.focus();
        }
        function deny() {
            container.replaceChildren(status);
            one('#campus-dialog-body')?.replaceChildren();
            say(labels.denied, true);
        }
        function validPage(page) {
            if (!id(page?.person_id) || (person && page.person_id !== person)
                || !Array.isArray(page.items) || page.items.length > 24) return false;
            return page.items.every((row, index) => id(row?.id)
                && (index ? row.id < page.items[index - 1].id : !after || row.id < after)
                && typeof row.code === 'string' && /^[a-z0-9][a-z0-9-]{0,79}$/.test(row.code)
                && typeof row.title === 'string' && typeof row.excerpt === 'string')
                && (page.next_after === null || (page.items.length === 24 && page.next_after === page.items.at(-1).id));
        }
        function card(post) {
            const open = button(preview ? post.title : t.open, async () => {
                if (!active() || busy || !list.contains(entry)) return;
                busy = true;
                const turn = portalDialogGeneration;
                say(t.opening);
                try {
                    const detail = await profileRequest(person)(base + encodeURIComponent(post.code) + '/');
                    if (!active()) return;
                    if (detail?.person_id !== person || detail.id !== post.id || detail.code !== post.code
                        || typeof detail.title !== 'string' || !['html', 'plain'].includes(detail.content_format)
                        || typeof detail[detail.content_format === 'html' ? 'content_html' : 'content'] !== 'string') {
                        return deny();
                    }
                    say('');
                    if (turn !== portalDialogGeneration) return;
                    const body = window.CampusRichText.article(detail, el);
                    dialog(detail.title, body);
                    one('#campus-dialog').addEventListener('hidden.bs.modal', () => body.remove(), { once: true });
                } catch (error) {
                    if (!active()) return;
                    if ([401, 403].includes(error.status)) return deny();
                    if (error.status === 404) {
                        entry.remove();
                        say(t.unavailable, true);
                    } else say(t.failed, true);
                } finally { busy = false; }
            });
            const entry = preview ? open : surface(post.title, el('p', {}, post.excerpt), open);
            return entry;
        }
        async function load() {
            if (!active() || busy) return;
            busy = true;
            say(t.loading);
            try {
                const page = await profileRequest(person)(base + (after ? '?after=' + encodeURIComponent(after) : ''));
                if (!active()) return;
                if (!validPage(page)) return deny();
                const focus = !more.hidden;
                person = page.person_id;
                const cards = (preview ? page.items.slice(0, 3) : page.items).map(card);
                if (preview) {
                    if (cards.length) list.append(surface(t.latest, ...cards));
                } else {
                    if (!after && !cards.length) cards.push(empty(t.empty, t.help));
                    list.append(...cards);
                }
                after = preview ? null : page.next_after;
                more.hidden = !after;
                more.textContent = t.older;
                say('');
                if (focus) {
                    const heading = cards[0]?.querySelector('h2') ?? status;
                    heading.tabIndex = -1;
                    heading.focus();
                }
            } catch (error) {
                if (!active()) return;
                if ([401, 403, 404].includes(error.status)) return deny();
                more.hidden = false;
                more.textContent = t.retry_page;
                say(t.failed, true);
            } finally { busy = false; }
        }
        requestAnimationFrame(() => void load());
    }

    async function enrollmentOutcome(container, target = config.enrollment_outcome_target, options = {}) {
        const { navigation = true, focus = false, active: show = () => true, originalDecision = null,
            fromWaitlist = false } = options;
        const t = key => notificationLabels[key];
        const root = el('div'), status = el('p', { role: 'status', tabindex: '-1' });
        const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
        const text = (value, max) => typeof value === 'string' && value.trim() !== '' && Array.from(value).length <= max;
        const active = () => show() && !pageLeaving && root.isConnected && container.contains(root);
        let busy = false;
        const registrationUrl = '/portal/student/registration/';
        const returnLink = navigation ? el('a', { href: registrationUrl }, t('enrollment_go_registration')) : null;
        container.replaceChildren(...(returnLink ? [el('p', {}, returnLink)] : []), root);
        function closureCharge(data, api) {
            const summary = el('summary', {}, t('enrollment_closure_charge'));
            const result = el('div', { class: 'mt-2' });
            const section = el('details', { class: 'mt-3 mb-2' }, summary, result);
            const attached = () => active() && section.isConnected;
            let started = false;
            async function readCharge(focus = false) {
                if (!attached()) return;
                const notice = el('p', { role: 'status', tabindex: '-1' }, t('enrollment_closure_loading'));
                result.replaceChildren(notice);
                if (focus) notice.focus();
                try {
                    const receipt = await request(api + 'closure-charge/');
                    if (!attached()) return;
                    const proposed = receipt?.proposed_tuition_credit;
                    if (receipt?.student_id !== data.student_id || receipt.enrollment_id !== data.enrollment_id
                        || !window.validRegistrationDropCharge(receipt)
                        || proposed != null && (!Number.isSafeInteger(proposed.minor) || proposed.minor < 1
                            || proposed.minor > 2000000000 || !/^[A-Z]{3}$/.test(proposed.currency ?? ''))) {
                        throw Object.assign(new Error(), { status: 403 });
                    }
                    if (receipt.effective_at !== data.effective_at || receipt.academic_records_removed !== (data.status === 'dropped')) {
                        throw Object.assign(new Error(), { status: 409 });
                    }
                    notice.textContent = window.describeRegistrationDropCharge(receipt, registrationChangeLabels, amount);
                    if (proposed) {
                        result.append(el('p', {}, t('enrollment_closure_proposed')
                            .replace('{amount}', () => amount(proposed.minor, proposed.currency))));
                    }
                    result.append(el('p', { class: 'form-text' }, t('enrollment_closure_scope')));
                } catch (error) {
                    if (!attached()) return;
                    if ([401, 403].includes(error.status)) {
                        if (returnLink) returnLink.href = registrationUrl;
                        status.setAttribute('role', 'alert');
                        status.textContent = t('enrollment_denied_status');
                        root.replaceChildren(status);
                        status.focus();
                        return;
                    }
                    notice.setAttribute('role', 'alert');
                    notice.textContent = t(error.status === 404 ? 'enrollment_closure_missing'
                        : error.status === 409 ? 'enrollment_closure_changed' : 'enrollment_closure_retry');
                    if (![404, 409].includes(error.status)) {
                        result.append(button(t('enrollment_closure_retry_button'), () => readCharge(true)));
                    }
                    if (focus) notice.focus();
                }
            }
            section.addEventListener('toggle', () => {
                if (section.open && !started) {
                    started = true;
                    void readCharge();
                }
            });
            return section;
        }
        async function load(focus = false) {
            if (busy || !active()) return;
            busy = true;
            if (returnLink) returnLink.href = registrationUrl;
            const refresh = el('button', { type: 'button', class: 'btn campus-button-outline', onclick: () => void load(true) },
                t('enrollment_refresh_status'));
            status.setAttribute('role', 'status');
            status.textContent = t('enrollment_loading_status');
            root.replaceChildren(status);
            if (focus) status.focus();
            const deny = () => { throw Object.assign(new Error(), { status: 403 }); };
            try {
                if (!id(target?.student_id) || !id(target?.enrollment_id)) deny();
                const api = `/portal/api/students/${target.student_id}/enrollment-outcomes/${target.enrollment_id}/`;
                const data = await request(api);
                if (!active()) return;
                if (data?.student_id !== target.student_id || data.enrollment_id !== target.enrollment_id
                    || !['registered', 'dropped', 'withdrawn', 'reinstated'].includes(data.status)
                    || !['accepted', 'current_course', 'observed'].includes(data.label_source)
                    || data.waitlist_entry_id !== undefined && !id(data.waitlist_entry_id)
                    || data.new_registration_section_id !== undefined && (data.status !== 'dropped' || !id(data.new_registration_section_id))
                    || !text(data.course_code, 100) || !text(data.course_title, 300) || !text(data.section_code, 100) || !text(data.term_code, 100)
                    || typeof data.effective_at !== 'string' || !/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/.test(data.effective_at)
                    || !Number.isFinite(Date.parse(data.effective_at))) deny();
                if (returnLink) returnLink.href = `${registrationUrl}#enrollment-${data.enrollment_id}`;
                const title = el('h2', { class: 'h5 text-break', tabindex: '-1' },
                    `${data.course_code} · ${data.course_title} · ${data.section_code} · ${data.term_code}`);
                const restoreFocus = focus && document.activeElement === status;
                root.replaceChildren(title, el('p', {}, t('enrollment_current_help')),
                    el('p', { class: 'form-text' }, t('enrollment_labels_' + data.label_source)),
                    el('dl', { class: 'record-summary record-summary-paired' },
                        el('div', {}, el('dt', {}, t('enrollment_current_status')), el('dd', {}, t(`enrollment_${data.status}`))),
                        el('div', {}, el('dt', {}, t('enrollment_effective')), el('dd', {},
                            ...window.campusTime.record(el, data.effective_at)))), ...(originalDecision ? [originalDecision()] : []),
                    ...(!originalDecision && data.label_source !== 'observed' && ['dropped', 'withdrawn'].includes(data.status)
                        ? [closureCharge(data, api)] : []),
                    ...(!fromWaitlist && data.waitlist_entry_id ? [el('p', {}, el('a', {
                        class: 'btn campus-button-outline',
                        href: `/portal/student/${data.student_id}/waitlists/${data.waitlist_entry_id}/`,
                        ...(!navigation ? { target: '_blank', rel: 'noopener noreferrer' } : {}),
                    }, t(navigation ? 'enrollment_original_waitlist' : 'enrollment_original_waitlist_tab')))] : []),
                    ...(data.new_registration_section_id ? [el('section', { class: 'mt-3' },
                        el('p', {}, t('enrollment_new_registration_help')),
                        el('a', { class: 'btn campus-button-outline mb-2',
                            href: registrationUrl + '?' + new URLSearchParams({ section: data.new_registration_section_id }) },
                        t('enrollment_new_registration')))] : []), refresh);
                if (restoreFocus) title.focus();
            } catch (error) {
                if (!active()) return;
                const denied = [401, 403, 404].includes(error.status);
                status.setAttribute('role', 'alert');
                status.textContent = t(denied ? 'enrollment_denied_status' : 'enrollment_failed_status');
                if (!denied) root.append(refresh);
                status.focus();
            } finally { busy = false; }
        }
        await load(focus);
    }

    async function gradeRecord(container) {
        const { id, valid, facts } = window.academicRecordPresentation;
        const t = key => notificationLabels[key];
        const target = config.grade_credit_target;
        const root = el('div');
        const status = el('p', { role: 'status', tabindex: '-1' });
        const gradesUrl = '/portal/student/grades/';
        const openGrades = el('a', { href: gradesUrl }, t('academic_open_grades'));
        container.replaceChildren(el('p', {}, openGrades), root);
        const current = () => !pageLeaving && root.isConnected && container.contains(root);
        let busy = false;
        const load = async (focus = false) => {
            if (busy || !current()) return;
            busy = true;
            openGrades.href = gradesUrl;
            const retry = el('button', { type: 'button', class: 'btn campus-button-outline', onclick: () => void load(true) },
                t('academic_refresh_record'));
            status.setAttribute('role', 'status');
            status.textContent = t('academic_reading_record');
            root.replaceChildren(status);
            if (focus) status.focus();
            const deny = () => { throw Object.assign(new Error(), { status: 403 }); };
            try {
                if (!id(target)) deny();
                const record = await request(`/portal/api/academic-records/${target}/`);
                if (!current()) return;
                if (!valid(record) || record.credit_id !== target) deny();
                openGrades.href = `${gradesUrl}#credit-${record.credit_id}`;
                const title = el('h2', { class: 'h5 text-break', tabindex: '-1' }, `${record.course_code} · ${record.course_title}`);
                root.replaceChildren(title, el('p', { class: 'form-text' }, t('academic_current_help')),
                    ...(record.status === 'W' ? [el('p', {}, t('academic_record_withdrawn'))] : []),
                    facts(el, t, record), retry);
                if (focus) title.focus();
            } catch (error) {
                if (!current()) return;
                const denied = [401, 403, 404].includes(error.status);
                status.setAttribute('role', 'alert');
                status.textContent = t(denied ? 'academic_record_unavailable' : 'academic_record_retry');
                if (!denied) root.append(retry);
                status.focus();
            } finally {
                busy = false;
            }
        };
        await load();
    }

    async function standingHistory(container) {
        const { id, valid, validPeriods, periods } = window.standingPresentation;
        const t = key => notificationLabels[key];
        const target = config.standing_target;
        const root = el('div');
        const status = el('p', { role: 'status', tabindex: '-1' });
        const progressUrl = '/portal/student/progress/';
        const progressLink = el('a', { href: progressUrl }, t('standing_open_progress'));
        container.replaceChildren(el('p', {}, progressLink),
            el('p', { class: 'form-text' }, t('standing_not_eligibility')), root);
        const current = () => !pageLeaving && root.isConnected && container.contains(root);
        const section = (label, rows, empty) => el('section', {},
            el('h2', { class: 'h5' }, label), rows.length ? periods(el, t, rows) : el('p', {}, empty));
        const api = `/portal/api/students/${target?.student_id}/programs/${target?.pursuit_id}/standing/`;
        function findDecision() {
            if (!current()) return;
            const input = el('input', { id: 'standing-decision-reference', type: 'text', class: 'form-control',
                maxlength: 26, autocomplete: 'off', spellcheck: 'false', required: true });
            const submit = el('button', { type: 'submit', class: 'btn campus-button mt-2' }, t('standing_saved_check'));
            const back = () => button(t('standing_saved_back'), () => load(true));
            const form = el('form', { class: 'surface p-3 mb-3' },
                el('label', { for: input.id, class: 'form-label' }, t('standing_saved_reference')), input, submit);
            status.setAttribute('role', 'status');
            status.textContent = '';
            root.replaceChildren(el('h2', { class: 'h5' }, t('standing_saved_find')),
                el('p', {}, t('standing_saved_help')), status, form, back());
            input.focus();
            form.addEventListener('submit', event => {
                event.preventDefault();
                const active = () => current() && form.isConnected;
                if (!active() || submit.disabled) return;
                const reference = input.value.trim().toUpperCase();
                if (!id(reference)) {
                    status.setAttribute('role', 'alert');
                    status.textContent = t('standing_saved_invalid');
                    input.focus();
                    return;
                }
                input.value = reference;
                input.disabled = true;
                submit.disabled = true;
                status.setAttribute('role', 'status');
                status.textContent = t('standing_reading_periods');
                void (async () => {
                    try {
                        const data = await request(api + 'decisions/' + reference + '/');
                        if (!active()) return;
                        if (data?.operation_id !== reference || data.student_id !== target.student_id
                            || data.pursuit_id !== target.pursuit_id || !validPeriods(data.items)
                            || data.recorded_at !== undefined && (typeof data.recorded_at !== 'string'
                                || data.recorded_at.length > 40 || !Number.isFinite(Date.parse(data.recorded_at)))) {
                            throw Object.assign(new Error(), { status: 403 });
                        }
                        const title = el('h2', { class: 'h5', tabindex: '-1' }, t('standing_saved_title'));
                        root.replaceChildren(el('section', { 'aria-label': t('standing_saved_title') }, title,
                            el('p', { class: 'text-break' }, t('standing_saved_number').replace('{reference}', () => reference)),
                            data.recorded_at ? el('p', {}, ...(() => {
                                const [before, after = ''] = t('standing_saved_recorded_at').split('{date}');
                                return [before, ...window.campusTime.record(el, data.recorded_at), after];
                            })()) : null,
                            el('p', {}, t('standing_saved_context')),
                            data.items.length ? periods(el, t, data.items) : el('p', {}, t('standing_no_periods'))),
                            back());
                        title.focus();
                    } catch (error) {
                        if (!active()) return;
                        const denied = [401, 403].includes(error.status);
                        status.setAttribute('role', 'alert');
                        status.textContent = denied ? t('standing_periods_unavailable')
                            : t(error.status === 404 ? 'standing_saved_missing' : 'standing_saved_retry');
                        if (denied) {
                            root.replaceChildren(status);
                            progressLink.href = progressUrl;
                        }
                        status.focus();
                    } finally {
                        input.disabled = false;
                        submit.disabled = false;
                    }
                })();
            });
        }
        let busy = false;
        const load = async (focus = false) => {
            if (busy || !current()) return;
            busy = true;
            progressLink.href = progressUrl;
            const retry = el('button', { type: 'button', class: 'btn campus-button-outline', onclick: () => void load(true) },
                t('standing_refresh_periods'));
            status.setAttribute('role', 'status');
            status.textContent = t('standing_reading_periods');
            root.replaceChildren(status);
            if (focus) status.focus();
            const deny = () => { throw Object.assign(new Error(), { status: 403 }); };
            try {
                if (!id(target?.student_id) || !id(target?.pursuit_id)) deny();
                const data = await request(api, 'POST', {});
                if (!current()) return;
                if (!valid(data) || target.student_id !== data.student_id || target.pursuit_id !== data.pursuit_id) deny();
                progressLink.href = `${progressUrl}#pursuit-${data.student_id}-${data.pursuit_id}`;
                const program = el('p', { class: 'fw-semibold text-break', tabindex: '-1' },
                    `${data.program_code} · ${data.program_title}`);
                const groups = [];
                if (data.pursuit_status === 'closed') {
                    groups.push(el('p', { class: 'alert alert-info' }, t('standing_closed')),
                        section(t('standing_periods_historical'), data.items, t('standing_no_periods')));
                } else {
                    const earlier = data.items.filter(row => row.ends_on !== null && row.ends_on < data.as_of);
                    const upcoming = data.items.filter(row => row.starts_on > data.as_of);
                    const effective = data.items.filter(row => row.starts_on <= data.as_of
                        && (row.ends_on === null || row.ends_on >= data.as_of));
                    groups.push(section(t('standing_periods_in_effect').replace('{date}', data.as_of),
                        effective, t('standing_period_not_in_effect')));
                    if (earlier.length) groups.push(section(t('standing_periods_past'), earlier));
                    if (upcoming.length) groups.push(section(t('standing_periods_future'), upcoming));
                }
                root.replaceChildren(program, ...groups,
                    el('div', { class: 'd-flex flex-wrap gap-2' }, retry, button(t('standing_saved_find'), findDecision)));
                if (focus) program.focus();
            } catch (error) {
                if (!current()) return;
                const denied = [401, 403, 404].includes(error.status);
                status.setAttribute('role', 'alert');
                status.textContent = t(denied ? 'standing_periods_unavailable' : 'standing_periods_retry');
                if (!denied) root.append(retry);
                status.focus();
            } finally {
                busy = false;
            }
        };
        await load();
    }

    async function transcriptRequestStatus(container) {
        const target = config.transcript_request_target;
        const t = notificationLabels, labels = config.owner_transcript_labels;
        const content = el('section', { 'aria-label': t.transcript_status });
        const status = el('p', { role: 'status', tabindex: '-1' });
        container.replaceChildren(el('p', {}, el('a', { href: '/portal/student/transcripts/' }, t.transcript_requests)),
            el('p', { class: 'form-text' }, t.transcript_privacy), content);
        const valid = () => !pageLeaving && content.isConnected && container.contains(content);
        let busy = false, previous = null;
        const load = async (focus = false, cancellation = null) => {
            if (!valid() || busy) return;
            busy = true;
            const action = el('button', { type: 'button', class: 'btn campus-button-outline',
                onclick: () => void load(true) }, t.transcript_check_status);
            status.setAttribute('role', 'status');
            status.textContent = cancellation ? labels.cancelling : t.transcript_status_loading;
            content.replaceChildren(status);
            if (focus) status.focus();
            try {
                if (typeof target !== 'string' || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(target)) {
                    throw Object.assign(new Error(), { status: 403 });
                }
                if (cancellation) {
                    try {
                        await request(`/portal/api/transcripts/${target}/status/`, 'POST', {
                            status: 'cancelled', version: cancellation.version,
                        });
                    } catch (error) {
                        if ([401, 403, 404].includes(error.status)) throw error;
                        // An interrupted or stale cancellation always returns to a read before another decision.
                    }
                    if (!valid()) return;
                }
                const record = await request(`/portal/api/transcripts/${target}/owner-status/`);
                if (!valid()) return;
                const hasPreparationTime = record != null && Object.hasOwn(record, 'prepared_at');
                const hasDeliveryTime = record != null && Object.hasOwn(record, 'delivered_at');
                if (!window.validOwnerTranscriptStatus(record, target, previous)
                    || (Object.hasOwn(record, 'fee_id') && (!validTranscriptReference(record.fee_id)
                        || previous?.fee_id && previous.fee_id !== record.fee_id))
                    || (Object.hasOwn(record, 'fee_unverified')
                        && (record.fee_unverified !== true || Object.hasOwn(record, 'fee_id')))
                ) {
                    throw Object.assign(new Error(), { status: 403 });
                }
                previous = { delivery: record.delivery, requested_at: record.requested_at,
                    version: record.version, status: record.status, fee_id: record.fee_id ?? previous?.fee_id,
                    prepared_at: record.prepared_at ?? (record.version === previous?.version ? previous.prepared_at : undefined),
                    delivered_at: record.delivered_at ?? (record.version === previous?.version ? previous.delivered_at : undefined) };
                const fields = [['requested_on', record.requested_at.slice(0, 10)], ['delivery', t[`transcript_${record.delivery}`]],
                    ['status', record.status === 'cancelled' ? t.transcript_status_cancelled
                        : record.status === 'fulfilled' && !hasDeliveryTime ? t.transcript_status_closed : t[`transcript_${record.status}`]]];
                if (record.mailed_to) {
                    const place = record.mailed_to;
                    fields.push(['mailed_to', el('span', { class: 'text-break' }, [place.name, place.organization,
                        [place.city, place.country].join(', ')].filter(Boolean).join(' · '))]);
                }
                for (const field of ['prepared_at', 'delivered_at']) {
                    if (!Object.hasOwn(record, field)) continue;
                    const value = record[field];
                    const key = field === 'delivered_at' && record.delivery === 'mail' ? 'mailed_at' : field;
                    fields.push([key, el('span', {}, ...window.campusTime.record(el, value))]);
                }
                const facts = el('dl', { class: 'record-summary record-summary-paired', tabindex: '-1' },
                    ...fields.map(([key, value]) => el('div', {}, el('dt', {}, t[`transcript_${key}`]), el('dd', {}, value))));
                facts.prepend(el('div', {}, el('dt', {}, labels.reference), el('dd', { class: 'text-break' }, target)));
                const nextStep = record.status === 'ready' ? `ready_${record.delivery}`
                    : record.status === 'fulfilled' && !hasDeliveryTime ? 'unverified_delivery' : record.status;
                content.replaceChildren(facts, ...[window.ownerTranscriptHoldNotice(el, labels, record.on_hold)].filter(Boolean),
                    el('p', { class: 'form-text' }, t[`transcript_next_${nextStep}`]), action);
                if (hasPreparationTime && hasDeliveryTime && record.delivered_at < record.prepared_at) {
                    action.before(el('p', { class: 'alert alert-warning', role: 'status' }, t.transcript_time_order));
                }
                if (record.fee_id) {
                    content.append(el('p', { class: 'mt-3' }, el('a', {
                        href: '/portal/student/transcripts/?fee=' + encodeURIComponent(record.fee_id),
                    }, labels.open_fee)));
                } else if (record.fee_unverified) {
                    content.append(el('p', { class: 'form-text' }, labels.fee_unverified));
                }
                if (record.status === 'pending') {
                    const cancel = el('button', { type: 'button', class: 'btn campus-button-outline' }, labels.cancel);
                    cancel.addEventListener('click', () => {
                        if (!valid() || busy || cancel.hidden || !content.contains(cancel)) return;
                        window.reviewOwnerTranscriptCancellation({
                            node: el, labels, opener: cancel, requestId: target,
                            active: () => valid() && !busy && content.contains(cancel),
                            confirm: () => load(true, record),
                        });
                    });
                    content.append(cancel);
                    if (cancellation) content.append(el('p', { role: 'alert' }, labels.still_pending));
                }
                if (focus) facts.focus();
            } catch (error) {
                if (!valid()) return;
                const denied = [401, 403, 404].includes(error.status);
                status.setAttribute('role', 'alert');
                status.textContent = denied ? t.transcript_status_unavailable : t.transcript_status_retry;
                content.replaceChildren(status);
                if (!denied) content.append(action);
                status.focus();
            } finally {
                busy = false;
            }
        };
        await load();
    }

    async function renderService(observed = null, transcriptDraft = null, enrollmentReceipt = null) {
        const container = one('#campus-service-content');
        if (!container || pageLeaving) return;
        const fromUpdate = config.section === 'applications' && location.hash.startsWith('#application-');
        const selected = fromUpdate ? /^#application-([0-7][0-9A-HJKMNP-TV-Z]{25})$/.exec(location.hash)?.[1] : null;
        if (fromUpdate) history.replaceState(history.state, '', location.pathname + location.search);
        if (!config.signedIn) {
            container.replaceChildren();
            applications(container);
            return;
        }
        if (config.section === 'coursework') {
            await window.mountStudentSectionCoursework({ node: el, request, table, active: () => !pageLeaving,
                labels: JSON.parse(one('#student-grades-labels').textContent),
                calculation: window.createGradebookCalculation({ node: el, labels: config.coursework_category_labels }),
            }, container, config.coursework_target);
            return;
        }
        if (config.section === 'enrollmentoutcome') {
            await enrollmentOutcome(container);
            return;
        }
        if (config.section === 'waitlistoutcome') {
            await window.createWaitlistRequests({ node: el, request, enrollmentOutcome, active: () => !pageLeaving })
                .outcome(container, config.waitlist_outcome_target);
            return;
        }
        if (config.section === 'graderecord') {
            await gradeRecord(container);
            return;
        }
        if (config.section === 'standinghistory') {
            await standingHistory(container);
            return;
        }
        if (config.section === 'transcriptstatus') {
            await transcriptRequestStatus(container);
            return;
        }
        if (config.section === 'graduation') {
            const target = config.graduation_target;
            const labels = config.graduation_labels;
            const validId = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
            const version = target?.evaluation_version;
            if (!validId(target?.student_id) || !validId(target?.pursuit_id) ||
                (version !== null && (!Number.isInteger(version) || version < 1 || version > 2000))) {
                container.replaceChildren(el('p', { role: 'alert' }, labels.evaluation_denied));
                return;
            }
            const context = `${target.student_id}/programs/${target.pursuit_id}/graduation/`;
            const content = el('div');
            container.replaceChildren(el('p', {}, el('a', {
                href: version === null ? '/portal/student/progress/' : `/portal/student/${context}`,
            }, version === null ? labels.open_degree_progress : labels.evaluation_history_link)), content);
            const studio = window.createGraduation({ node: el, request, task, labels, buttonClass: 'btn campus-button-outline' });
            const api = `/portal/api/students/${context}`;
            if (version === null) await studio.owner(content, api, { direct: true });
            else await studio.ownerEvaluation(content, api, version);
            return;
        }
        if (config.section === 'bookings') {
            const content = el('div');
            container.replaceChildren(content);
            await window.mountBookingUpdates({
                node: el, request, task, active: () => !pageLeaving, labels: config.booking_update_labels,
            }, content);
            return;
        }
        if (config.section === 'agreements') {
            const content = el('div');
            container.replaceChildren(content);
            const modal = one('#campus-dialog');
            await window.createEnrollmentAgreements({
                node: el, request, task, staff: false, labels: config.agreement_labels, notify: notice,
                open: title => { const detail = el('div'); dialog(title, detail); return detail; },
                close: () => bootstrap.Modal.getInstance(modal)?.hide(),
                onDetailClosed: callback => modal.addEventListener('hidden.bs.modal', () => {
                    if (!pageLeaving) void task(callback);
                }, { once: true }),
            }).home(content);
            return;
        }
        if (config.section === 'applications') {
            let context;
            try {
                if (fromUpdate && !selected) throw new Error();
                context = await readApplicationContext(null, null, selected ? { id: selected } : null);
            } catch (error) {
                if (!fromUpdate) throw error;
                if (pageLeaving) return;
                const labels = config.application_receipt_labels;
                const message = el('p', { role: 'alert', tabindex: '-1' }, labels.unavailable_application);
                container.replaceChildren(message,
                    el('a', { href: '/portal/apply/', class: 'btn campus-button-outline' }, labels.latest));
                message.focus();
                return;
            }
            if (pageLeaving) return;
            me = { person: { id: context.person_id }, applications: context.items, nextAfter: context.next_after,
                selectedApplication: selected ? { id: selected } : null };
        } else if (config.section === 'profile') {
            const context = await request('/portal/api/profile-context/');
            if (pageLeaving) return;
            me = context;
        } else if (config.section === 'transcripts') {
            const context = observed ?? await request('/portal/api/transcript-context/');
            if (pageLeaving) return;
            me = context;
        } else if (!['timetable', 'admissionsupdates', 'accounts', 'registration', 'grades', 'progress', 'advising', 'updates'].includes(config.section)) {
            if (observed !== null) me = observed; else await refreshMe();
        }
        const restoreFocus = container.contains(document.activeElement);
        const content = el('div');
        const actions = {
            overview,
            profile,
            applications,
            grades,
            progress: content => withStudentLinks(content, progress),
            advising: content => withStudentLinks(content, advising),
            registration: content => window.createStudentRegistrationContext({ node: el,
                request: profileRequest(me?.person?.id), person: me?.person?.id, labels: registrationLabels,
                active: () => !pageLeaving, retain: data => { me = data; }, release: data => { if (data && me === data) me = null; },
                render: (body, reads) => registration(body, reads, enrollmentReceipt),
            }).mount(content),
            transcripts: content => transcripts(content, transcriptDraft),
            accounts,
            updates,
            admissionsupdates: content => window.createAdmissionCasework({ node: el, request, task, notify: notice,
                labels: notificationLabels, changed: () => notifications?.refreshCounts?.() }).updates(content),
            timetable: content => {
                const labels = JSON.parse(document.getElementById('advising-appointment-labels').textContent);
                const academic = el('section', {}, el('p', { role: 'status' }, labels.class_loading));
                const appointments = el('section', {}, el('p', { role: 'status' }, labels.calendar_loading));
                content.append(academic, appointments);
                const endpoint = '/portal/api/advising-appointments/calendar/';
                function classes() {
                    if (pageLeaving || !academic.isConnected) return;
                    academic.replaceChildren();
                    window.createAcademicTimetable({ node: el, request, task, table, active: () => !pageLeaving, courseworkLinks: true,
                        labels: config.timetable_export_labels }).mount(academic);
                }
                async function calendar() {
                    let initial = null, initialError = null;
                    try { initial = await request(endpoint, 'POST', {}); }
                    catch (error) { initialError = error; }
                    if (pageLeaving || !appointments.isConnected) return;
                    appointments.replaceChildren();
                    window.createAdvisingAppointmentCalendar({ node: el, request, labels }).mount(appointments, endpoint, {
                        owner: true, portal: true, initial, initialError,
                        exportEndpoint: '/portal/api/advising-appointments/export/',
                    });
                }
                requestAnimationFrame(() => {
                    if (pageLeaving || !content.isConnected) return;
                    void classes(); void calendar();
                });
            },
        };
        await actions[config.section](content);
        if (pageLeaving) return;
        container.replaceChildren(content);
        if (selected) {
            const title = content.querySelector('h2');
            if (title) { title.tabIndex = -1; title.focus(); }
        } else if (restoreFocus) {
            container.tabIndex = -1;
            container.focus();
        }
    }

    window.addEventListener('pagehide', () => {
        pageLeaving = true;
        me = null;
        if (!one('#campus-service-content')) return;
        one('#campus-service-content').replaceChildren(
            el(
                'p',
                { class: 'campus-muted' },
                'Sign in to view your current records.',
            ),
        );
        one('#campus-service-title').textContent = 'My campus';
        one('#campus-dialog-body').replaceChildren();
        dialogOpener = null;
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) location.reload();
    });

    const catalogForm = one('#campus-course-search');
    if (catalogForm) {
        window.createRegistrationDiscovery({
            node: el, request, labels: registrationLabels, eligibility: window.degreeEligibilityLabels,
            terms: Array.from(catalogForm.elements.term.options).filter(option => option.value)
                .map(option => ({ id: option.value, code: option.textContent })),
            card: course => courseCard(course), active: () => !pageLeaving,
        }).mount(catalogForm.closest('.campus-catalog'), catalogForm);
    }
    if (one('#campus-service-content')) task(() => renderService());
})();
