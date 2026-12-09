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
    let catalogAfter = '';
    let catalogCount = 0;
    const applicationProgress = Object.freeze({
        submitted: Object.freeze({ label: 'Submitted', positive: false,
            next: 'Admissions has your application. Check here for a decision or contact admissions with questions.' }),
        accepted: Object.freeze({ label: 'Accepted', positive: true,
            next: 'Your application was accepted. Open Admission offer to review and respond, or contact admissions about your next steps.' }),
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

    async function request(path, method = 'GET', data, signal, notificationSource = false) {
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
                        href: `/portal/student/registration/?section=${encodeURIComponent(course.id)}`,
                    },
                    seats ? 'View registration options' : 'Section full',
                ),
            );
        return card;
    }

    async function loadPublicCatalog(append = false) {
        const form = one('#campus-course-search');
        const query = new URLSearchParams(new FormData(form));
        const selectedCourse = new URLSearchParams(location.search).get('course');
        if (selectedCourse) query.set('course', selectedCourse);
        if (append && catalogAfter) query.set('after', catalogAfter);
        const result = await request(`/portal/api/courses/?${query}`);
        const container = one('#campus-course-results');
        if (!append) {
            container.replaceChildren();
            catalogCount = 0;
        }
        catalogAfter = result.next_after || '';
        catalogCount += result.items.length;
        result.items.forEach((course) => container.append(courseCard(course)));
        if (!catalogCount)
            container.append(
                empty(
                    'A little room for possibility.',
                    selectedCourse ? window.degreeEligibilityLabels.sections_none
                        : 'No course sections match these filters. Try another term or search.',
                ),
            );
        one('#campus-course-count').textContent =
            `${catalogCount} course ${catalogCount === 1 ? 'section' : 'sections'} shown${catalogAfter ? '. More are available.' : '.'}`;
        one('#campus-course-more').hidden = !catalogAfter;
    }

    async function refreshMe() {
        const result = await request('/portal/api/me/');
        if (pageLeaving) throw new Error('This page is closing.');
        me = result;
        return me;
    }

    async function readApplicationContext() {
        const result = await request('/portal/api/applications/');
        if (!result || typeof result.person_id !== 'string' || !result.person_id || !Array.isArray(result.items))
            throw new Error('Application status is unavailable. Please reload and try again.');
        return result;
    }

    function overview(container) {
        const firstName = me.contact.preferred_name || me.person.given_name;
        one('#campus-service-title').textContent =
            `Welcome back, ${firstName}.`;
        one('#campus-service-intro').textContent =
            'Your next steps, your important details, and a little breathing room.';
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
        const updates = me.news.slice(0, 3);
        if (updates.length)
            container.append(
                surface(
                    'Your campus is talking.',
                    updates.map((post) =>
                        button(post.title, () =>
                            dialog(
                                post.title,
                                window.CampusRichText.article(post, el),
                            ),
                        ),
                    ),
                ),
            );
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
        const form = el('form');
        control(
            form,
            'preferred_name',
            'What would you like us to call you?',
            'text',
            {
                maxlength: 80,
                value: me.contact.preferred_name,
                autocomplete: 'given-name',
            },
        );
        control(form, 'phone', 'Phone number', 'tel', {
            maxlength: 40,
            value: me.contact.phone,
            autocomplete: 'tel',
        });
        const address = control(
            form,
            'address',
            'Mailing address',
            'textarea',
            { maxlength: 500, autocomplete: 'street-address' },
        );
        address.value = me.contact.address;
        address.readOnly = !!me.contact.mailing_managed;
        const addressHelp = el('p', { class: 'campus-muted', hidden: !me.contact.mailing_managed },
            'This mailing address comes from dated addresses. Use Manage addresses to change it.');
        form.append(addressHelp);
        const saveContact = el('button', { class: 'btn campus-button', type: 'submit' }, 'Save personal information');
        const compare = el('section', { class: 'mt-3 text-break', hidden: true });
        const contactLabels = config.contact_recovery_labels;
        const contactNotice = el('p');
        const contactFields = ['preferred_name', 'phone', 'address'];
        const owner = me.person.id;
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
                        const result = await request(`/portal/api/contact/${encodeURIComponent(owner)}/`);
                        if (!contactActive()) return;
                        const current = result?.contact;
                        if (result?.person_id !== owner || !Number.isSafeInteger(current?.version)
                            || current.version < me.contact.version || typeof current.mailing_managed !== 'boolean'
                            || !contactFields.every(key => typeof current[key] === 'string' && current[key].length <= 2000)) {
                            throw Object.assign(new Error(), { status: 403 });
                        }
                        const baseline = me.contact;
                        const draft = Object.fromEntries(contactFields.map(key => [key, form.elements[key].value]));
                        const adopt = keep => {
                            if (!contactActive() || !conflict || comparing) return;
                            for (const key of contactFields) {
                                const edited = keep && draft[key] !== baseline[key] && !(key === 'address' && current.mailing_managed);
                                form.elements[key].value = edited ? draft[key] : current[key];
                            }
                            me.contact = current;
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
                            contactLayout(me.contact);
                            refresh.disabled = false;
                            feedback.setAttribute('role', 'alert'); feedback.textContent = contactLabels.failed;
                        }
                        feedback.focus();
                    } finally { comparing = false; }
                },
            }, contactLabels.refresh);
            compare.replaceChildren(feedback, refresh);
        }
        const contactWriter = window.createPrivateProfileAction({
            root: form, request, task, status: contactNotice, onConflict: showContactConflict,
        });
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (conflict || !form.reportValidity()) return;
            contactWriter.submit({ ...Object.fromEntries(new FormData(form)), version: me.contact.version },
                saveContact, async original => {
                    await request('/portal/api/contact/', 'POST', original);
                    try { return { submitted: original, saved: await request('/portal/api/me/') }; }
                    catch (error) {
                        if (![401, 403, 404].includes(error.status)) throw Object.assign(new Error(), { status: 503 });
                        throw error;
                    }
                }, ({ submitted, saved }) => {
                    if (pageLeaving || !form.isConnected) return;
                    me = saved;
                    for (const key of ['preferred_name', 'phone', 'address']) {
                        if (form.elements[key].value === submitted[key]) form.elements[key].value = me.contact[key];
                    }
                    contactLayout(me.contact);
                    notice(feedbackText('contact_saved', 'Your contact information is up to date.'));
                });
        });
        container.append(surface('Stay connected', form));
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
        const addresses = el('div');
        addresses.append(el('button', { type: 'button', class: 'btn campus-button', onclick: event => task(() =>
            window.createPersonAddresses({ node: el, request, task, notify: notice, labels: config.address_recovery_labels })
                .open(addresses, '/portal/api/addresses/', saved => {
                    if (conflict) return;
                    const revision = saved.contact_revision;
                    if (revision && revision.preferred_name === me.contact.preferred_name && revision.phone === me.contact.phone) {
                        me.contact.version = revision.version;
                    }
                    if (saved.mailing_managed) {
                        me.contact.address = saved.mailing_address;
                        me.contact.mailing_managed = true;
                        address.value = saved.mailing_address;
                        address.readOnly = true;
                        addressHelp.hidden = false;
                    }
                }), event.currentTarget) }, 'Manage addresses'));
        container.append(surface('Dated addresses', addresses));
        const emergency = el('div');
        emergency.append(el('button', { type: 'button', class: 'btn campus-button', onclick: event => task(() =>
            window.createPersonEmergencyContacts({ node: el, request, task, notify: notice,
                labels: config.emergency_contact_recovery_labels })
                .open(emergency, '/portal/api/emergency-contacts/'), event.currentTarget) }, 'Manage emergency contacts'));
        container.append(surface('Emergency contacts', emergency));
        const education = el('div');
        const educationEditor = window.createPersonEducation({ node: el, request, task, notify: notice, labels: config.education_recovery_labels })
            .mount(education, '/portal/api/education/');
        const profileRequests = el('section', { 'aria-label': 'Profile update requests' });
        container.append(surface('Requested updates', profileRequests));
        window.createPersonProfileRequests({ node: el, request, task, notify: notice }).mount(
            profileRequests, '/portal/api/profile-update-requests/', { openEditor: area => {
                if (area === 'education') return educationEditor.open();
                if (area === 'contact') form.elements.preferred_name.focus();
                else {
                    const host = area === 'addresses' ? addresses : emergency;
                    const editor = host.querySelector('form');
                    if (editor) (editor.querySelector('input:enabled, textarea:enabled, select:enabled, button:enabled')
                        || editor.querySelector('[role="status"]'))?.focus();
                    else host.querySelector('button')?.click();
                }
            } },
        );
        container.append(surface('Educational background', education));
        const photo = el('div'); container.append(photo);
        window.createPersonPhotos({ node: el, request, labels: photoLabels }).mount(photo, '/portal/api/person/photo/');
        const notificationPreferences = el('div');
        container.append(surface(notificationLabels.preferences, notificationPreferences));
        void window.createPersonNotificationPreferences({ node: el, request, labels: notificationLabels,
            player: notifications }).mount(notificationPreferences, '/portal/api/notification-preferences/', { expanded: false });
    }

    function submittedApplications(applications, documentGuards = null) {
        const identity = `submitted-answers-${++controlSequence}`;
        const detail = el('section', { id: identity, class: 'campus-application-answers mt-4', hidden: true,
            'aria-labelledby': `${identity}-title` });
        let serial = 0, opener = null, loading = false, revisionEditor = null;
        const programLabel = application => application.program_title
            ? [application.program_code, application.program_title].filter(Boolean).join(' · ')
            : programName(application.program_id);
        const termLabel = application => application.term_code || termName(application.entry_term_id);
        function close() {
            if (revisionEditor && !revisionEditor.beforeLeave()) return false;
            revisionEditor = null; serial++; loading = false;
            detail.replaceChildren(); detail.hidden = true;
            opener?.setAttribute('aria-expanded', 'false'); opener?.removeAttribute('aria-busy');
            if (opener?.isConnected) opener.focus();
            opener = null; return true;
        }
        const historyArea = el('div');
        const history = window.createApplicantApplicationHistory({ node: el, request, task }).mount(historyArea, { beforeOpen: close });
        async function view(application, trigger, retry = false) {
            if (opener === trigger && !retry) { close(); return; }
            if (opener === trigger && loading) return;
            if (revisionEditor && !revisionEditor.beforeLeave()) return;
            history.close({ focus: false });
            revisionEditor = null;
            const ticket = ++serial;
            opener?.setAttribute('aria-expanded', 'false'); opener?.removeAttribute('aria-busy');
            opener = trigger; loading = true;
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
                const record = await request(`/sis/form-submissions/${application.submission_id}/`);
                if (ticket !== serial || pageLeaving || !detail.isConnected) return;
                if (record.application_id !== application.id) throw new Error('Application reference mismatch.');
                title.textContent = record.form.name;
                content.replaceChildren();
                revisionEditor = window.createApplicationRevisions({ node: el, request, task, notify: notice })
                    .mount(content, application.id, { initiallyOpen: true });
                status.className = 'visually-hidden'; status.textContent = 'Your submitted answers are ready.';
            } catch {
                if (ticket !== serial || pageLeaving || !detail.isConnected) return;
                const error = el('p', { class: 'alert alert-danger', role: 'alert', tabindex: '-1' },
                    'We couldn’t load these answers. Try again, or contact admissions.');
                status.textContent = '';
                content.replaceChildren(error, el('button', { class: 'btn campus-button-outline', type: 'button',
                    onclick: () => view(application, trigger, true) }, 'Try again'));
                error.focus();
            } finally {
                if (ticket === serial) { loading = false; trigger.removeAttribute('aria-busy'); }
            }
        }
        documentGuards?.push({ beforeLeave: () => revisionEditor?.beforeLeave() ?? true });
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
                .applicant(steps, application.id, `${programLabel(application)} · ${termLabel(application)}`, documentArea, result => {
                    application.status = result.application_status; showProgress(application.status);
                });
            documentGuards?.push(guard);
            const records = el('div', { class: 'd-flex flex-wrap gap-2' }, answers,
                history.trigger(application.id, `${programLabel(application)} · ${termLabel(application)}`, () => guard.openNextSteps()));
            return [programLabel(application), termLabel(application), next, steps, records];
        });
        return surface('Your applications', applications.length === 50
            ? el('p', { class: 'campus-muted' }, 'Showing up to 50 applications.') : null,
            table(['Program', 'Entry term', 'Progress', 'Next steps', window.applicationHistoryLabels.records], rows,
            'Your admissions applications'), documentArea, detail, historyArea);
    }

    function applications(container) {
        if (config.signedIn && config.email_verification_required) {
            const verification = el('div'); container.append(verification);
            window.createEmailVerification({ request, labels: config.email_verification_labels })
                .mount(verification, { inline: true, loginUrl: config.loginUrl });
        }
        const saved = el('div'); let documentGuards = [];
        let identityUpdates = null;
        const refreshApplications = () => {
            documentGuards = [];
            saved.replaceChildren(...(me?.applications.length ? [submittedApplications(me.applications, documentGuards)] : []));
        };
        refreshApplications(); container.append(saved);
        if (config.signedIn) {
            const labels = window.profileRequestLabels;
            const identity = el('section', { 'aria-label': labels.identity_requests });
            identity.append(el('p', { class: 'campus-muted' }, labels.application_help),
                el('button', { type: 'button', class: 'btn campus-button-outline', onclick: () => {
                    identity.replaceChildren();
                    identityUpdates = window.createPersonProfileRequests({ node: el, request, task, notify: notice })
                        .mount(identity, '/portal/api/profile-update-requests/', { area: 'identity', showHeading: false });
                } }, labels.identity_requests));
            container.append(surface(labels.identity_requests, identity));
            const education = el('div');
            const editor = window.createPersonEducation({ node: el, request, task, notify: notice, labels: config.education_recovery_labels })
                .mount(education, '/portal/api/education/');
            const updates = el('section', { 'aria-label': 'Education update requests' });
            const open = el('button', { type: 'button', class: 'btn campus-button-outline', onclick: () => {
                updates.replaceChildren();
                window.createPersonProfileRequests({ node: el, request, task, notify: notice }).mount(
                    updates, '/portal/api/profile-update-requests/', {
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
        async function reloadApplications() {
            if (identityUpdates && !identityUpdates.beforeLeave()) return;
            if (documentGuards.some(guard => !guard.beforeLeave())) return;
            const ticket = ++statusRequest;
            status.textContent = 'Checking your application status…';
            try {
                const result = await readApplicationContext();
                if (ticket !== statusRequest || pageLeaving || !saved.isConnected || !me) return;
                if (identityUpdates && !identityUpdates.beforeLeave()) return;
                if (documentGuards.some(guard => !guard.beforeLeave())) { status.textContent = 'Upload or clear selected documents before refreshing status.'; return; }
                if (result.person_id !== me.person.id) throw new Error('Application ownership changed.');
                me.applications = result.items;
                refreshApplications();
                status.textContent = result.items.length ? 'Your application status is up to date.' : 'No applications found.';
            } catch {
                if (ticket !== statusRequest || pageLeaving || !saved.isConnected) return;
                status.textContent = 'Status could not be refreshed. Your application list is unchanged. Please try again.';
            }
        }
        if (config.signedIn) {
            container.insertBefore(el('div', { class: 'd-flex flex-wrap gap-3 align-items-center mb-3' },
                button('Refresh status', reloadApplications),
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
                label: `${item.title}${item.form_id ? '' : ' — application not yet available'}`,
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
        if (config.signedIn) {
            const fees = el('section', { class: 'mt-3', 'aria-label': config.service_fee_labels.title });
            container.append(fees);
            requestAnimationFrame(() => { if (!fees.isConnected) return; void task(() => serviceFees.ownerList(fees, 'application', async fee => {
                let selected = config.programs.find(item => item.id === fee.target.program_id);
                if (!selected) {
                    const result = await request(`/portal/api/programs/?${new URLSearchParams({ q: fee.target.program_id })}`);
                    if (!fees.isConnected) return;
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
                program.value = fee.target.program_id; term.value = fee.target.term_id;
                form.requestSubmit();
            }, me.person.id)); });
        }
        const next = el('div', { class: 'mt-4' });
        const finder = programFinder(program, next);
        let applicationRequest = 0;
        const selectionChanged = () => { applicationRequest++; next.replaceChildren(); };
        program.addEventListener('change', selectionChanged);
        term.addEventListener('change', selectionChanged);
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            task(
                async () => {
                    if (!form.reportValidity()) return;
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
                    const fee = await request('/portal/api/service-fees/prepare/', 'POST', {
                        purpose: 'application', program_id: programId, term_id: termId,
                    });
                    if (serial !== applicationRequest || programId !== program.value || termId !== term.value) return;
                    const mount = async currentFee => {
                    if (serial !== applicationRequest || !next.isConnected) return;
                    next.replaceChildren();
                    const intake = window.createApplicationIntake({
                        fields: schema.fields, layout: schema.layout || [], run: task,
                        primaryClass: 'btn campus-button', secondaryClass: 'btn campus-button-outline',
                        submit: answers => request(`/sis/forms/${schema.id}/submissions/`, 'POST', {
                            submission_id: currentFee.required ? currentFee.fee_id : schema.submission_id, person_id: me.person.id,
                            program_id: programId, entry_term_id: termId, answers,
                        }),
                        complete: async () => {
                            next.replaceChildren(
                                empty(
                                    'You’re one step closer.',
                                    `Your application to ${programName(programId)} has been submitted. Admissions will review your next steps.`,
                                ),
                            );
                            await reloadApplications();
                            if (pageLeaving || !saved.isConnected) return;
                            notice(
                                feedbackText('application_submitted', 'Application submitted. Here’s to your next chapter.'),
                            );
                        },
                    });
                    next.append(
                        surface(
                            schema.name,
                            el(
                                'p',
                                { class: 'campus-muted' },
                                `${programName(programId)} · ${termName(termId)}`,
                            ),
                            intake,
                        ),
                    );
                    next.tabIndex = -1;
                    next.focus();
                    };
                    await serviceFees.ownerGate(next, fee, mount);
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
                form,
                next,
            ),
        );
    }

    function programFinder(program, next) {
        const details = el(
            'details',
            { class: 'mb-4' },
            el(
                'summary',
                { class: 'campus-text-link mb-3' },
                'Search all academic programs',
            ),
        );
        const form = el('form');
        const search = control(
            form,
            'program_search',
            'Program code or title',
            'search',
            { maxlength: 80 },
        );
        const status = el('p', { class: 'campus-muted mt-3', role: 'status' });
        let after = '';
        const more = button('Show more programs', () => load(true));
        more.hidden = config.programs.length < 100;
        if (!more.hidden)
            after = config.programs[config.programs.length - 1].id;
        const load = async (append = false) => {
            const params = new URLSearchParams({ q: search.value });
            if (append && after) params.set('after', after);
            const result = await request(`/portal/api/programs/?${params}`);
            const known = new Map(
                config.programs.map((item) => [item.id, item]),
            );
            result.items.forEach((item) => known.set(item.id, item));
            config.programs = [...known.values()];
            if (!append)
                program.replaceChildren(el('option', { value: '' }, 'Choose…'));
            const shown = new Set(
                [...program.options].map((option) => option.value),
            );
            result.items.forEach((item) => {
                if (!shown.has(item.id))
                    program.append(
                        el(
                            'option',
                            { value: item.id },
                            `${item.title}${item.form_id ? '' : ' — application not yet available'}`,
                        ),
                    );
            });
            after = result.next_after || '';
            more.hidden = !after;
            next.replaceChildren();
            status.textContent = `${program.options.length - 1} matching programs loaded. Choose one below.`;
        };
        form.append(
            el(
                'button',
                { class: 'btn campus-button-outline', type: 'submit' },
                'Find programs',
            ),
        );
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            task(() => load(), one('[type="submit"]', form));
        });
        details.append(form, status, more);
        const requested = new URLSearchParams(location.search).get('program');
        if (
            requested &&
            ![...program.options].some((option) => option.value === requested)
        ) {
            search.value = requested;
            task(async () => {
                await load();
                program.value = requested;
            });
        }
        return details;
    }

    function appointmentAction(container, student, pursuit, advisor = false, onDenied = null) {
        const labels = JSON.parse(document.getElementById('advising-appointment-labels').textContent);
        const host = el('div');
        const open = button(labels.title, () => {
            if (!container.isConnected) return;
            open.remove();
            container.appointmentEditor = window.createAdvisingAppointments({ node: el, request, labels }).mount(host,
                `/portal/api/${advisor ? 'advising/' : ''}students/${student}/programs/${pursuit}/appointments/`,
                { owner: !advisor, portal: true, onDenied });
        }, true);
        container.append(open, host);
    }

    function checkInAction(container, student, pursuit, advisor = false, onDenied = null) {
        const labels = JSON.parse(document.getElementById('advising-checkin-labels').textContent);
        const host = el("div");
        const open = button(labels.title, () => {
            if (!container.isConnected) return;
            open.remove();
            container.checkInEditor = window.createAdvisingCheckIns({ node: el, request }).mount(host,
                `/portal/api/${advisor ? "advising/" : ""}students/${student}/programs/${pursuit}/checkins/`, { owner: !advisor, portal: true, onDenied });
        }, true);
        container.append(open, host);
    }

    const graduateRegistration = window.createGraduateRegistration?.({ node: el, request, task,
        labels: config.graduate_registration_labels, prefix: '/portal/api',
        openDrawer: title => { const body = el('div'); dialog(title, body); return body; } });

    function advising(container) {
        const labels = JSON.parse(document.getElementById('advising-workspace-labels').textContent);
        const availabilityLabels = JSON.parse(document.getElementById('advising-availability-labels').textContent);
        return window.createAdvisingWorkspace({ node: el, request, labels, active: () => !pageLeaving,
            renderProgress: renderPortalProgress, renderStanding,
            actions: (host, item, guard) => {
                checkInAction(host, item.student_id, item.pursuit_id, true, guard.denied);
                appointmentAction(host, item.student_id, item.pursuit_id, true, guard.denied);
            },
            afterProgress: (host, item, guard) => {
                window.createEnrollmentLoadReview({ node: el, request, isCurrent: guard.active, onDenied: guard.denied,
                    task: run => run().catch(() => { if (guard.active()) guard.failed?.(); })
                })(host, `/portal/api/advising/students/${item.student_id}/programs/${item.pursuit_id}/load/`);
                if (graduateRegistration) host.append(button(config.graduate_registration_labels.open_approvals, () => {
                    if (!guard.active()) return;
                    return graduateRegistration.choose(item.student_id, item.pursuit_id, async () => {
                        window.bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide(); guard.refresh();
                    });
                }));
            },
            mountAvailability: host => window.createAdvisingAvailability({ node: el, request, labels: availabilityLabels })
                .manage(host, '/portal/api/advising-availability/', { portal: true }),
        }).mount(container, { studentLink: me.students.length > 0 });
    }
    function renderStanding(container, data) {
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
    function progress(container) {
        const labels = JSON.parse(document.getElementById('student-progress-labels').textContent);
        const scopedRequest = (guard, message, localRecovery = false) => async (...args) => {
            if (!guard.active()) throw Object.assign(new Error(message), { status: 409 });
            try { return await request(...args); }
            catch (error) {
                if (guard.active()) {
                    if ([401, 403, 404].includes(error.status)) guard.denied();
                    else if (!localRecovery) guard.failed?.();
                }
                throw Object.assign(new Error(message), { status: error.status });
            }
        };
        return window.createStudentProgressWorkspace({ node: el, request, labels, active: () => !pageLeaving,
            renderProgress: renderPortalProgress, renderAdvisors, renderStanding,
            graduationLabel: config.graduation_labels.title,
            actions: (host, student, pursuit, guard) => {
                checkInAction(host, student, pursuit, false, guard.denied);
                appointmentAction(host, student, pursuit, false, guard.denied);
            },
            afterProgress: (host, student, pursuit, guard) => {
                window.createEnrollmentLoadReview({ node: el, request, isCurrent: guard.active, onDenied: guard.denied,
                    task: run => run().catch(() => { if (guard.active()) guard.failed(); })
                })(host, `/portal/api/students/${student}/programs/${pursuit}/load/`);
            },
            views: {
                graduation: (host, student, pursuit, guard) => window.createGraduation({ node: el,
                    request: scopedRequest(guard, labels.view_failed, true), labels: config.graduation_labels,
                    invalidate: guard.denied, task: run => run().catch(() => { if (guard.active()) guard.failed(); }), buttonClass: 'btn campus-button-outline' })
                    .owner(host, `/portal/api/students/${student}/programs/${pursuit}/graduation/`),
                records: (host, student, pursuit, guard) => {
                    const records = window.createRecordedDegreeProgress({ node: el, request: scopedRequest(guard, labels.view_failed, true),
                        readLabels: config.recorded_progress_read_labels, buttonClass: 'campus-button-outline' },
                        `/portal/api/students/${student}/programs/${pursuit}/degree-progress-records/`);
                    host.replaceChildren(records.element); return records.start();
                },
            },
            otherActions: (host, student) => {
                host.append(button(config.eligibility_labels.title, () => window.createAidEligibility({ node: el, request, task,
                    staff: false, labels: config.eligibility_labels,
                    open: title => { const body = el('div'); dialog(title, body); return body; }
                }).list(student.id, () => bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide())));
                host.append(button(config.sap_labels.title, () => window.createSapAssessments({ node: el, request, task,
                    staff: false, labels: config.sap_labels,
                    open: title => { const body = el('div'); dialog(title, body); return body; }
                }).list(student.id, () => bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide())));
            },
        }).mount(container, me.students);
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
        const guide = window.createDegreeProgressGuide(
            { node: el, button, actions },
            layout,
            steps,
            slot,
            data,
            state,
            {
                minimums: () => minimumHeading.focus(),
                contributions: () => {
                    records.open = true;
                    recordHeading.focus();
                },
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
        };
        const statuses = {
            satisfied: "Minimum met",
            below_minimum: "Below minimum",
            unknown: "Needs review",
            not_required: "No minimum required",
        };
        const cards = el("div", { class: "portal-progress-cards" });
        data.minimums.forEach((check) => {
            const gpa =
                check.key === "min_cumulative_gpa_milli"
                    ? data.gpa.cumulative
                    : check.key === "min_overall_gpa_milli"
                      ? data.gpa.overall
                      : null;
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
            const detail = el("details", {}, el("summary", {}, "Requirement checklist"));
            box.append(detail);
            let loaded = false;
            detail.addEventListener("toggle", () => {
                if (!detail.open || loaded) return;
                loaded = true;
                const list = el("div");
                detail.append(list);
                function show(offset = 0, focus = false) {
                    list.replaceChildren();
                    const heading = el("h5", { tabindex: "-1" }, "Requirements in this proposed plan");
                    list.append(heading);
                    coverage.rules.slice(offset, offset + 20).forEach((rule, i) => {
                        const label =
                            rule.mode === "credits"
                                ? `Met in proposed plan · ${milli(rule.applied_credits_milli)} of ${milli(rule.required_credits_milli)} required credits applied.`
                                : rule.mode === "pool"
                                  ? `Eligible pool · No separate minimum on this card.`
                                  : `Met in proposed plan · ${rule.covered_courses} of ${rule.required_courses} required courses covered.${rule.waived_courses ? ` ${rule.waived_courses} course requirement${rule.waived_courses === 1 ? "" : "s"} waived; no credit created.` : ""}`;
                        list.append(
                            el(
                                "article",
                                {},
                                el("h6", {}, `Requirement ${offset + i + 1}`),
                                el("p", {}, label),
                                el(
                                    "p",
                                    {},
                                    `${milli(rule.applied_credits_milli)} applied credits · ${rule.applied_courses} distinct course${rule.applied_courses === 1 ? "" : "s"}. Overlapping cards do not create additional group credit.`,
                                ),
                            ),
                        );
                    });
                    const controls = el("div", { class: "d-flex flex-wrap gap-2" });
                    const pageButton = (label, target) => {
                        const control = el("button", { type: "button", class: "btn btn-outline-primary" }, label);
                        control.addEventListener("click", () => show(target, true));
                        controls.append(control);
                    };
                    if (offset > 0) pageButton("Previous checklist requirements", offset - 20);
                    if (offset + 20 < coverage.rules.length) pageButton("More checklist requirements", offset + 20);
                    list.append(controls);
                    if (focus) heading.focus();
                }
                show();
            });
            return box;
        }
        data.allocation.groups.forEach((group, index) =>
            groups.append(
                el(
                    "section",
                    { class: "portal-progress-card mb-3", "data-progress-group-index": index },
                    el("h4", { tabindex: "-1" }, group.name),
                    el("p", {}, [window.degreeGroupEligibilityText(group.work_eligibility, group.work_eligibility_context, group.work_evaluation_context), window.degreeRequirementPoliciesText(group)].filter(Boolean).join(" ")),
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
                    window.createDegreeNamedCourseReview(
                        { node: el, button, milli, catalogLinks: true },
                        group.course_review,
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
                                          `${placement.course_code} · ${placement.course_title} · ${milli(placement.credits_milli)} credits${placement.via_substitution ? ` · Approved alternative for ${placement.target_code}` : ""}`,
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
            el(
                "p",
                {},
                "Pending attempts do not predict earned credits or GPA. Unused completed work may still count toward totals; another complete plan may use it.",
            ),
        );
        const recordsPage = el("div");
        records.append(recordsPage);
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
            const items = data.records.slice(offset, offset + 20);
            recordsPage.replaceChildren(
                el(
                    "p",
                    { role: "status", tabindex: "-1" },
                    data.records.length
                        ? `Showing ${offset + 1}–${offset + items.length} of ${data.records.length} records`
                        : "No current academic work is recorded.",
                ),
                table(
                    [
                        "Course",
                        "Posting term",
                        "Academic status",
                        "Recorded grade",
                        "Recorded earned credits",
                        "Credit treatment",
                        "Cumulative GPA",
                        "Overall GPA",
                    ],
                    items.map((record) => [
                        `${record.course_code} · ${record.course_title}`,
                        record.term_label_retained ? record.term_code : "Earlier term label not retained",
                        workStates[record.academic_state] || "Needs review",
                        window.degreeProgressGradeText(record, milli),
                        record.recorded_earned_milli == null ? "Unavailable" : milli(record.recorded_earned_milli),
                        disposition(record.credit),
                        disposition(record.cumulative_gpa),
                        disposition(record.overall_gpa),
                    ]),
                    "Your current academic work and retained policy treatment",
                ),
                actions(
                    ...(offset ? [button("Previous progress records", () => page(offset - 20, true))] : []),
                    ...(offset + 20 < data.records.length
                        ? [button("More progress records", () => page(offset + 20, true))]
                        : []),
                ),
            );
            if (focus) recordsPage.querySelector('[role="status"]').focus();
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
            refreshContext: async () => { await refreshMe(); return { students: me.students, restrictions: me.restrictions }; },
        }).mount(container, { students: me.students, restrictions: me.restrictions });
    }

    async function changeSection(student, from) {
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
    function validSingleRegistrationReceipt(result, student, operation) {
        const item = result?.registrations?.[0];
        return result?.batch_id === operation && enrollmentReference(result.section_id)
            && Array.isArray(result.registrations) && result.registrations.length === 1
            && item?.student_id === student && typeof item.created === 'boolean'
            && result.created === Number(item.created) && result.existing === Number(!item.created)
            && enrollmentReference(item.enrollment_id) && ['standard', 'audit'].includes(item.basis ?? 'standard')
            && ['A', 'N'].includes(item.status);
    }
    function singleRegistrationOutcome(result, section = null) {
        const item = result.registrations[0], labels = registrationChangeLabels;
        return {
            student: item.student_id, reference: result.batch_id, referenceLabel: labels.registration_reference,
            message: item.created ? labels.registration_receipt_created : labels.registration_receipt_existing,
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
                enrollment: row.enrollment_id,
                action: sectionLabels ? notificationLabels.enrollment_row_status.replace('{section}', sectionLabels.get(row.section_id))
                    : labels.schedule_receipt_status.replace('{number}', index + 1),
            })),
        };
    }
    function validScheduleReceipt(result, student, operation) {
        return result?.plan_id === operation && result.student_id === student
            && Array.isArray(result.registrations) && result.registrations.length > 0
            && result.registrations.length <= 10 && result.created === result.registrations.length
            && new Set(result.registrations.map(row => row?.section_id)).size === result.created
            && new Set(result.registrations.map(row => row?.enrollment_id)).size === result.created
            && result.registrations.every(row => row && enrollmentReference(row.section_id)
                && enrollmentReference(row.enrollment_id) && ['A', 'N'].includes(row.status));
    }
    function sectionChangeOutcome(receipt) {
        return {
            student: receipt.student_id, reference: receipt.change_id, message: notificationLabels.section_changed,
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
            : notificationLabels.course_withdrawn.replace('{grade}', receipt.grade_code)) + ' ' + originalDropCharge(receipt),
        entries: [{ enrollment: receipt.enrollment_id, action: notificationLabels.drop_enrollment_status }],
    });

    const dropPlanLabels = JSON.parse(one('#registration-drop-labels').textContent);
    const dropPlans = window.createRegistrationDrops({ node: el, request, task, labels: dropPlanLabels, refundLabels: config.tuition_refund_labels, ceuLabels,
        creditLabels: withdrawalLabels, money: amount,
        prefix: '/portal/api/drop-plan/', recoverByReference: true,
        readDrop: operation => request(`/portal/api/drop-receipts/${operation}/`), enrollmentOutcome,
        dropChargeEvidence: receipt => el('section', { class: 'mt-3' },
            el('h3', { class: 'h6' }, notificationLabels.drop_original_charge),
            el('p', {}, originalDropCharge(receipt))),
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
        authorized: async student => (await request('/portal/api/me/'))?.students?.some(row => row.id === student) === true,
        linked: (...args) => dropPlans.start(...args),
        done: async (receipt, back) => {
            bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide();
            await back(ownerDropOutcome(receipt));
        },
    });
    function registration(container, enrollmentReceipt = null) {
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
        const openCoursework = section => openRegistrationRead(gradeLabels.scores_neutral,
            (host, active) => window.mountStudentSectionCoursework({ node: el, request, table, active, labels: gradeLabels,
                calculation: window.createGradebookCalculation({ node: el, labels: config.coursework_category_labels }),
            }, host, section, { navigation: false, focus: true }));
        const openOutcome = (student, enrollment) => openRegistrationRead(notificationLabels.enrollment_dialog,
            (host, active) => enrollmentOutcome(host, { student_id: student, enrollment_id: enrollment },
                { navigation: false, focus: true, active }));
        const returnHint = /^#enrollment-([0-7][0-9A-HJKMNP-TV-Z]{25})$/.exec(location.hash);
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
        function statusAction(student, item) {
            if (!hasStatusAction(item)) return null;
            const control = registrationButton(notificationLabels.enrollment_row_status.replace('{section}', item.section_code),
                () => openOutcome(student, item.id));
            if (returnHint?.[1] === item.id) returnTargets.push(control);
            return control;
        }
        function restoreRegistrationPosition() {
            const hint = returnHint || waitlistHint;
            if (!hint) return;
            let destination = waitlistHint ? requestHistory : returnTargets.length === 1 ? returnTargets[0] : null;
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
            const actions = receipt.entries.map(entry => registrationButton(entry.action,
                () => openOutcome(receipt.student, entry.enrollment)));
            return el('div', { class: 'alert alert-info', 'data-enrollment-receipt': '' },
                el('p', { role: 'status', tabindex: '-1', class: 'mb-2' }, receipt.message),
                receipt.reference ? el('p', { class: 'text-break' }, (receipt.referenceLabel || registrationChangeLabels.change_reference) + ' ',
                    el('code', {}, receipt.reference)) : null,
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
                    matches: (saved, id) => validSingleRegistrationReceipt(saved, student, id),
                    outcome: singleRegistrationOutcome,
                },
                schedule: {
                    title: labels.owner_schedule_find, reference: labels.schedule_reference, check: labels.schedule_check,
                    loading: labels.schedule_lookup_loading, missing: labels.schedule_lookup_missing, failed: labels.schedule_lookup_failed,
                    path: id => `/portal/api/students/${student}/schedule-receipts/${id}/`,
                    matches: (saved, id) => validScheduleReceipt(saved, student, id),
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
                        && window.validSavedSectionChangeCharges(saved.financial),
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
                    waitlistHistory, findRegistrationReceipt(student.id, 'registration'), findRegistrationReceipt(student.id, 'schedule'),
                    findRegistrationReceipt(student.id, 'drop'), findRegistrationReceipt(student.id, 'section-change'),
                    student.enrollments.length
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
                                      statusAction(student.id, item),
                                      ...(['A', 'N'].includes(item.status) ? [
                                          registrationButton(gradeLabels.scores_button.replace('{course}', item.course_code)
                                            .replace('{section}', item.section_code), () => openCoursework(item.section_id)),
                                          item.basis === 'audit' ? null : registrationButton('Change section', () => changeSection(student.id, item.section_id)),
                                          registrationButton('Drop / withdraw', () => individualDrops.start(
                                              student.id, item.section_id,
                                              receipt => current() ? renderService(null, null, receipt) : undefined)),
                                      ] : [])),
                              ]),
                              'Your course registrations',
                          )
                        : empty(
                              'Let’s build your semester.',
                              'Find an available section below and review its registration details.',
                          ),
                ),
            );
        }
        restoreRegistrationPosition();
        const selected = new Map();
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
                                    drawSelection();
                                })),
                        ]),
                        registrationLabels.selected,
                    ),
                );
            reviewScheduleButton.disabled = !selected.size || !studentChoice.value || !pursuitChoice.value
                || !pursuitChoices.ready();
        }
        studentChoice.addEventListener('change', () => { if (current()) pursuitChoices.load(); });
        let generation = 0;
        let planContext = null;
        const reviewSchedule = window.createRegistrationPlanReview({
            node: el,
            request,
            money: amount,
            button: registrationButton,
            open: (title) => {
                const body = el('div');
                dialog(title, body);
                generation = portalDialogGeneration;
                return body;
            },
            isCurrent: () => current() && pursuitChoices.ready() && cart.isConnected && generation === portalDialogGeneration
                && planContext?.student === studentChoice.value && planContext?.assignment === pursuitChoice.value
                && !pursuitChoice.disabled && planContext.sections === JSON.stringify([...selected.keys()]),
        });
        const reviewScheduleButton = registrationButton(
            registrationLabels.review,
            () => {
                if (!current() || !selected.size || !pursuitChoices.ready()) throw new Error(planLabels.pursuit_review);
                planContext = { student: studentChoice.value, assignment: pursuitChoice.value,
                    sections: JSON.stringify([...selected.keys()]) };
                return reviewSchedule({
                    student: studentChoice.value,
                    assignment: pursuitChoice.value,
                    assignmentLabel: pursuitChoice.selectedOptions[0].textContent,
                    onDenied: () => denyRegistration(),
                    sections: [...selected.keys()],
                    reviewUrl: '/portal/api/registration-plan/review/',
                    commitUrl: '/portal/api/registration-plan/commit/',
                    recoveryOptions: {
                        labels: registrationChangeLabels,
                        path: id => `/portal/api/students/${planContext.student}/schedule-receipts/${id}/`,
                    },
                    onRevise: () => {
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
            disposed = true; observer.disconnect(); selected.clear(); pursuitChoices.dispose();
            if (denied) me = null;
            if (addToRegistrationPlan === addToPlan) addToRegistrationPlan = null;
            container.replaceChildren();
            if (denied) container.append(el('p', { role: 'alert', tabindex: '-1', class: 'campus-notice' }, registrationLabels.denied));
            if (ownsDialog) {
                one('#campus-dialog-title').textContent = registrationLabels.title;
                one('#campus-dialog-body').replaceChildren();
                if (denied && one('#campus-dialog').classList.contains('show')) {
                    const notice = el('p', { role: 'alert', tabindex: '-1', class: 'campus-notice' }, registrationLabels.denied);
                    one('#campus-dialog-body').append(notice); notice.focus();
                }
            }
            if (denied && !ownsDialog) container.querySelector('[role="alert"]')?.focus();
            window.removeEventListener('pagehide', leaving);
        }
        function denyRegistration() { if (current()) stop(true); }
        registrationDenied = denyRegistration;
        const observer = new MutationObserver(() => { if (!current()) stop(); });
        const leaving = () => { one('#campus-dialog-title').textContent = registrationLabels.title; stop(); };
        window.addEventListener('pagehide', leaving);
        requestAnimationFrame(() => { if (!current()) stop(); else observer.observe(document.body, {
            subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'hidden', 'inert'],
        }); });
    }

    function waitlistUi() {
        return window.createSectionWaitlist({ node: el, request, table, button, task, enrollmentOutcome, portal: true,
            context: () => registrationParentActive, onDenied: () => registrationDenied?.(),
            close: () => bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide(),
            register: (student, section) => confirmRegistration({ id: section }, student),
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
    function confirmRegistration(course, presetStudent = null, selectedBasis = 'standard') {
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
        let creditControl = null, creditsMilli = null;
        function invalidateReview() {
            serial++; reviewed = null; confirmation.disabled = true;
            schedulePanel.querySelector('[data-registration-reference]')?.remove();
        }
        const pursuitChoices = window.createRegistrationPursuitChoices({ node: el, request, labels: registrationLabels,
            eligibility: pursuitLabels, select: pursuit, status: pursuitNote, more: pursuitMore,
            student: () => student.value, active: currentForm, changed: () => { if (currentForm() && !original) { invalidateReview(); task(checkSchedule); } },
            denied: () => {
                confirmation.disabled = true; reviewed = null; schedulePanel.replaceChildren();
                if (parentDenied) parentDenied();
                else { form.replaceChildren(el('p', { role: 'alert', tabindex: '-1' }, registrationLabels.denied)); form.querySelector('[role="alert"]').focus(); }
            },
        });
        async function checkSchedule() {
            if (original || !currentForm() || !window.privateWorkflowActive(form)) return;
            recovery.textContent = ''; recovery.setAttribute('role', 'status');
            if (!pursuitChoices.ready()) {
                serial++; reviewed = null; confirmation.disabled = true; schedulePanel.replaceChildren(); return;
            }
            if (creditControl) creditsMilli = creditControl.read();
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
                if ([401, 403, 404].includes(error.status)) {
                    if (parentDenied) parentDenied();
                    else { pursuitChoices.dispose(); form.replaceChildren(el('p', { role: 'alert', tabindex: '-1' }, registrationLabels.denied)); form.querySelector('[role="alert"]').focus(); }
                    return;
                }
                throw error;
            }
            if (!current()) return;
            if (result.section?.id !== course.id || result.students?.length !== 1 || result.students[0].id !== selected
                || result.students[0].assignment_id !== selectedPursuit) throw new Error(pursuitLabels.pursuit_review);
            reviewedStudent = selected;
            reviewedPursuit = selectedPursuit;
            reviewed = result;
            creditControl = result.students[0]?.enrollment_id ? null : window.createRegistrationCreditInput({ node: el }, result.section,
                creditsMilli ?? result.students[0]?.credits_milli, invalidateReview);
            schedulePanel.replaceChildren(...[creditControl?.card, presenter.registration(result, amount)].filter(Boolean));
            if (graduateRegistration && result.students[0]?.readiness?.some(check => check.code.startsWith('graduate_')))
                schedulePanel.append(button(config.graduate_registration_labels.open_approvals,
                    () => graduateRegistration.open(selected, course.id, () => confirmRegistration(course, selected, basis.value), result.students[0].assignment_id)));
            confirmation.disabled = !presenter.canConfirm(result) || !enrollmentReference(result.operation_id);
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
            el('button', { type: 'button', class: 'btn btn-outline-secondary', onclick: (event) => task(checkSchedule, event.currentTarget) }, 'Refresh review'),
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
            return original && validSingleRegistrationReceipt(result, original.student_id, original.operation_id)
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
                            const current = await request('/portal/api/me/');
                            if (!currentForm()) return;
                            if (!current?.students?.some(row => row.id === original.student_id)) {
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
                        unlock(); invalidateReview();
                        confirmation.textContent = confirmLabel;
                        announce(protection.labels.review_changed, true);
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
        protection.protect(() => !original);
        one('#campus-dialog').addEventListener('shown.bs.modal', () => {
            if (form.isConnected && !pageLeaving && dialogGeneration === portalDialogGeneration
                && pursuitNote.getAttribute('role') === 'alert') pursuitNote.focus();
        }, { once: true });
    }

    const transcriptCopies = window.createTranscriptCopies({ node: el, request, labels: config.transcript_design_labels });

    function transcripts(container, retainedDraft = null) {
        const labels = config.owner_transcript_labels;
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
        const openRecord = (student, ceu = false) => {
            const identity = `${me.person.given_name} ${me.person.family_name} · ${me.person.institutional_id}`;
            let turn;
            const viewer = window.createPrivateTranscriptRecord({ node: el, request, labels: copyLabels,
                active: () => !pageLeaving && container.isConnected && turn === portalDialogGeneration });
            const record = viewer({ path: `/portal/api/students/${encodeURIComponent(student.id)}/transcript/`
                + (ceu ? '?purpose=continuing_education' : ''),
                rows: response => response.items,
                render: (items, root, denied) => {
                    if (ceu) root.append(
                        table([ceuLabels.record_course, ceuLabels.record_title, ceuLabels.earned_completion, ceuLabels.earned_title],
                            items.map(item => [item.course_code, item.course_title, item.earned_ceus.completed_on,
                                earnedCeuText(item.earned_ceus)]), ceuLabels.ceu_transcript),
                        ...(items.length ? [] : [el('p', { role: 'status' }, ceuLabels.ceu_empty)]),
                        transcriptCopies(student.id, true, '/portal/api', denied),
                        el('p', { class: 'campus-muted mt-3' }, ceuLabels.ceu_record_help));
                    else root.append(el('p', {}, identity),
                        table([copyLabels.record_course, copyLabels.record_title, copyLabels.record_credits, copyLabels.record_grade],
                            items.map(item => [item.course_code, item.course_title, Number(item.completed_milli) / 1000,
                                item.grade_code || copyLabels.record_ungraded]), copyLabels.record_table),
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
        const delivery = control(
            form,
            'delivery',
            'Delivery preference',
            'select',
            { required: true },
        );
        selectOptions(delivery, [
            { id: 'pickup', label: 'Collect from the registrar' },
            {
                id: 'electronic',
                label: 'Electronic delivery — registrar review',
            },
        ]);
        delivery.value = 'pickup';
        const recipient = control(
            form,
            'recipient',
            'Recipient email address',
            'email',
            { maxlength: 191 },
        );
        recipient.closest('.mb-4').hidden = true;
        recipient.disabled = true;
        delivery.addEventListener('change', () => {
            const electronic = delivery.value === 'electronic';
            recipient.closest('.mb-4').hidden = !electronic;
            recipient.disabled = !electronic;
            recipient.required = electronic;
        });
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
        requestAnimationFrame(() => { if (feeHistory.isConnected) void task(() => serviceFees.ownerList(feeHistory, 'transcript', null, me.person.id)); });
        if (me.transcript_requests.length)
            container.append(
                surface(
                    'Your requests',
                    table(
                        ['Requested', 'Delivery', 'Status', 'Actions'],
                        me.transcript_requests.map((item) => [
                            item.requested_at.slice(0, 10),
                            item.delivery === 'pickup'
                                ? 'Registrar pickup'
                                : 'Electronic',
                            chip(item.status),
                            item.status === 'pending'
                                ? (() => {
                                    const cancel = el('button', { type: 'button', class: 'btn campus-button-outline', 'data-transcript-cancel': '',
                                        onclick: () => ownerActions.cancel(item, cancel) }, labels.cancel);
                                    return cancel;
                                })()
                                : '—',
                        ]),
                        'Your transcript requests',
                    ),
                ),
            );
        if (retainedDraft && me.students.some(item => item.id === retainedDraft.student_id)) {
            student.value = retainedDraft.student_id; delivery.value = retainedDraft.delivery;
            recipient.value = retainedDraft.recipient; const electronic = delivery.value === 'electronic';
            recipient.closest('.mb-4').hidden = !electronic; recipient.disabled = !electronic; recipient.required = electronic;
        }
        ownerActions = window.createOwnerTranscriptRequests({ node: el, root: container, form, student, delivery, recipient, feeHost,
            submit: one('[type="submit"]', form), request, labels, person: me.person.id, requestId: me.request_id,
            active: () => !pageLeaving, ownerGate: (host, fee, accept) => serviceFees.ownerGate(host, fee, accept),
            render: (snapshot, draft = null) => renderService(snapshot, draft),
            denied: () => { portalDialogGeneration++; },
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
        function renderStatement(statement) {
            const host = el('div'), overview = el('div');
            const detail = el('section', { hidden: true, 'aria-label': labels.payment_source_title });
            host.append(overview, detail);
            const entries = new Map();
            for (const entry of statement.entries) {
                if (typeof entry.operation_id === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(entry.operation_id)) {
                    entries.set(entry.operation_id, entries.has(entry.operation_id) ? null : entry);
                }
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
                    entry.registration_price ? el('span', {}, entry.registration_price.name,
                        el('small', { class: 'd-block text-secondary' }, labels.price
                            .replace('{credits}', entry.registration_price.credits_milli / 1000)
                            .replace('{rate}', amount(entry.registration_price.rate_minor, entry.currency))),
                        el('small', { class: 'd-block text-secondary' }, entry.charge_source_label || labels.source_unknown))
                        : entry.type === 'refund' && entry.refund_allocations?.length ? el('span', {}, labels.entry_refund,
                            ...entry.refund_allocations.map(link => paymentSource(entry, link)))
                        : el('span', {}, labels[`entry_${entry.type}`], ...(['charge', 'charge_credit'].includes(entry.type)
                            ? [el('small', { class: 'd-block text-secondary' }, entry.charge_source_label || labels.source_unknown)] : [])),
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
                    open: title => { const body = el('div'); dialog(title, body); return body; }
                }).mount(invoices); });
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
                            action(config.payment_activity_labels.title, () => paymentActivity.open('account', account.id, changed)),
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

    function updates(container) {
        if (!me.news.length) {
            container.append(
                empty(
                    'Keep a little space for good news.',
                    'Published campus updates will appear here.',
                ),
            );
            return;
        }
        const card = post => surface(post.title,
            el('p', {}, (post.excerpt ?? post.content).slice(0, 180)),
            button('Read update', () => dialog(post.title, window.CampusRichText.article(post, el))));
        me.news.forEach(post => container.append(card(post)));
        let after = me.news.length === 24 ? me.news[23].id : '';
        const more = button('Older campus updates', async () => {
            const result = await request(
                `/portal/api/campus-news/?after=${encodeURIComponent(after)}`,
            );
            result.items.forEach(post => more.before(card(post)));
            after = result.next_after || '';
            more.hidden = !after;
        });
        more.hidden = !after;
        container.append(more);
    }

    async function enrollmentOutcome(container, target = config.enrollment_outcome_target, options = {}) {
        const { navigation = true, focus = false, active: show = () => true, originalDecision = null } = options;
        const t = key => notificationLabels[key];
        const root = el('div'), status = el('p', { role: 'status', tabindex: '-1' });
        const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
        const text = (value, max) => typeof value === 'string' && value.trim() !== '' && Array.from(value).length <= max;
        const active = () => show() && !pageLeaving && root.isConnected && container.contains(root);
        let busy = false;
        const registrationUrl = '/portal/student/registration/';
        const returnLink = navigation ? el('a', { href: registrationUrl }, t('enrollment_go_registration')) : null;
        container.replaceChildren(...(returnLink ? [el('p', {}, returnLink)] : []), root);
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
                const data = await request(`/portal/api/students/${target.student_id}/enrollment-outcomes/${target.enrollment_id}/`);
                if (!active()) return;
                if (data?.student_id !== target.student_id || data.enrollment_id !== target.enrollment_id
                    || !['registered', 'dropped', 'withdrawn', 'reinstated'].includes(data.status)
                    || !text(data.course_code, 100) || !text(data.course_title, 300) || !text(data.section_code, 100) || !text(data.term_code, 100)
                    || typeof data.effective_at !== 'string' || !/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/.test(data.effective_at)
                    || !Number.isFinite(Date.parse(data.effective_at))) deny();
                if (returnLink) returnLink.href = `${registrationUrl}#enrollment-${data.enrollment_id}`;
                const title = el('h2', { class: 'h5 text-break', tabindex: '-1' },
                    `${data.course_code} · ${data.course_title} · ${data.section_code} · ${data.term_code}`);
                const restoreFocus = focus && document.activeElement === status;
                root.replaceChildren(title, el('p', {}, t('enrollment_current_help')),
                    el('dl', { class: 'record-summary record-summary-paired' },
                        el('div', {}, el('dt', {}, t('enrollment_current_status')), el('dd', {}, t(`enrollment_${data.status}`))),
                        el('div', {}, el('dt', {}, t('enrollment_effective')), el('dd', {}, el('time', { datetime: data.effective_at },
                            new Date(data.effective_at).toLocaleString(undefined, {
                                year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZoneName: 'short',
                            }))))), ...(originalDecision ? [originalDecision()] : []), refresh);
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
        const { id, valid, periods } = window.standingPresentation;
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
                const data = await request(`/portal/api/students/${target.student_id}/programs/${target.pursuit_id}/standing/`, 'POST', {});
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
                root.replaceChildren(program, ...groups, retry);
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
        const t = notificationLabels;
        const content = el('section', { 'aria-label': t.transcript_status });
        const status = el('p', { role: 'status', tabindex: '-1' });
        container.replaceChildren(el('p', {}, el('a', { href: '/portal/student/transcripts/' }, t.transcript_requests)),
            el('p', { class: 'form-text' }, t.transcript_privacy), content);
        const valid = () => !pageLeaving && content.isConnected && container.contains(content);
        let busy = false;
        const load = async (focus = false) => {
            if (!valid() || busy) return;
            busy = true;
            const action = el('button', { type: 'button', class: 'btn campus-button-outline',
                onclick: () => void load(true) }, t.transcript_check_status);
            status.setAttribute('role', 'status');
            status.textContent = t.transcript_status_loading;
            content.replaceChildren(status);
            if (focus) status.focus();
            try {
                if (typeof target !== 'string' || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(target)) {
                    throw Object.assign(new Error(), { status: 403 });
                }
                const record = await request(`/portal/api/transcripts/${target}/owner-status/`);
                if (!valid()) return;
                if (record?.request_id !== target || !['pending', 'ready', 'fulfilled', 'cancelled'].includes(record.status)
                    || !['pickup', 'electronic'].includes(record.delivery)
                    || typeof record.requested_at !== 'string' || !/^\d{4}-\d{2}-\d{2}T/.test(record.requested_at)
                    || !Number.isFinite(Date.parse(record.requested_at))) throw Object.assign(new Error(), { status: 403 });
                const fields = [['requested_on', record.requested_at.slice(0, 10)], ['delivery', t[`transcript_${record.delivery}`]],
                    ['status', record.status === 'cancelled' ? t.transcript_status_cancelled : t[`transcript_${record.status}`]]];
                const facts = el('dl', { class: 'record-summary record-summary-paired', tabindex: '-1' },
                    ...fields.map(([key, value]) => el('div', {}, el('dt', {}, t[`transcript_${key}`]), el('dd', {}, value))));
                content.replaceChildren(facts, action);
                if (focus) facts.focus();
            } catch (error) {
                if (!valid()) return;
                const denied = [401, 403, 404].includes(error.status);
                status.setAttribute('role', 'alert');
                status.textContent = denied ? t.transcript_status_unavailable : t.transcript_status_retry;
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
            await window.createWaitlistRequests({ node: el, request, active: () => !pageLeaving })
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
            const context = await readApplicationContext();
            if (pageLeaving) return;
            me = { person: { id: context.person_id }, applications: context.items };
        } else if (!['timetable', 'admissionsupdates', 'accounts', 'registration'].includes(config.section)) {
            if (observed !== null) me = observed; else await refreshMe();
        }
        const restoreFocus = container.contains(document.activeElement);
        const content = el('div');
        const actions = {
            overview,
            profile,
            applications,
            grades,
            progress,
            advising,
            registration: content => window.createStudentRegistrationContext({ node: el, request, labels: registrationLabels,
                active: () => !pageLeaving, retain: data => { me = data; }, release: data => { if (data && me === data) me = null; },
                render: body => registration(body, enrollmentReceipt),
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
        if (restoreFocus) {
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

    if (one('#campus-course-search')) {
        const term = new URLSearchParams(location.search).get('term');
        if (term) one('#campus-term').value = term;
        if (new URLSearchParams(location.search).has('course')) one('#campus-course-search').after(
            el('p', { class: 'form-text' }, window.degreeEligibilityLabels.selected_course),
            el('a', { href: '/portal/courses/', class: 'btn campus-button-outline mb-3' }, window.degreeEligibilityLabels.all_courses),
        );
        one('#campus-course-search').addEventListener('submit', (event) => {
            event.preventDefault();
            task(
                () => loadPublicCatalog(),
                one('[type="submit"]', event.currentTarget),
            );
        });
        one('#campus-course-more').addEventListener('click', (event) =>
            task(() => loadPublicCatalog(true), event.currentTarget),
        );
        task(() => loadPublicCatalog());
    }
    if (one('#campus-service-content')) task(() => renderService());
})();
