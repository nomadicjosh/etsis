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
    const withdrawalNotice = summary => summary && el('p', { class: 'alert alert-info' }, summary.minor > 0
        ? (withdrawalLabels.review || 'Scheduled account credit: {amount}. This reduces registration charges; it does not issue a cash refund.')
            .replace('{amount}', amount(summary.minor, summary.currency))
        : (withdrawalLabels.none || 'No additional registration-charge credit is due under this schedule.'));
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

    function courseCard(course, registration = false) {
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
        form.append(
            el(
                'button',
                { class: 'btn campus-button', type: 'submit' },
                'Save personal information',
            ),
        );
        const contactWriter = window.createPrivateProfileAction({ root: form, request, task });
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (!form.reportValidity()) return;
            contactWriter.submit({ ...Object.fromEntries(new FormData(form)), version: me.contact.version },
                one('[type="submit"]', form), async original => {
                    await request('/portal/api/contact/', 'POST', original);
                    return { submitted: original, saved: await request('/portal/api/me/') };
                }, ({ submitted, saved }) => {
                    if (pageLeaving || !form.isConnected) return;
                    me = saved;
                    for (const key of ['preferred_name', 'phone', 'address']) {
                        if (form.elements[key].value === submitted[key]) form.elements[key].value = me.contact[key];
                    }
                    address.readOnly = !!me.contact.mailing_managed;
                    addressHelp.hidden = !me.contact.mailing_managed;
                    notice(feedbackText('contact_saved', 'Your contact information is up to date.'));
                });
        });
        container.append(surface('Stay connected', form));
        if (me.students.length) {
            const privacy = el('section', { 'aria-label': config.directory_privacy_labels.owner_title });
            container.append(surface(config.directory_privacy_labels.owner_title, privacy));
            requestAnimationFrame(() => {
                if (pageLeaving || !privacy.isConnected) return;
                window.createOwnerDirectoryPrivacy({ node: el, request, labels: config.directory_privacy_labels })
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
            window.createPersonAddresses({ node: el, request, task, notify: notice })
                .open(addresses, '/portal/api/addresses/', saved => {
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
            window.createPersonEmergencyContacts({ node: el, request, task, notify: notice })
                .open(emergency, '/portal/api/emergency-contacts/'), event.currentTarget) }, 'Manage emergency contacts'));
        container.append(surface('Emergency contacts', emergency));
        const education = el('div');
        const educationEditor = window.createPersonEducation({ node: el, request, task, notify: notice })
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
            const guard = window.createAdmissionCasework({ node: el, request, task, notify: notice })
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
            const editor = window.createPersonEducation({ node: el, request, task, notify: notice })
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
            })); });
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

    function appointmentAction(container, student, pursuit, advisor = false) {
        const labels = JSON.parse(document.getElementById('advising-appointment-labels').textContent);
        const host = el('div');
        const open = button(labels.title, () => {
            if (!container.isConnected) return;
            open.remove();
            window.createAdvisingAppointments({ node: el, request, labels }).mount(host,
                `/portal/api/${advisor ? 'advising/' : ''}students/${student}/programs/${pursuit}/appointments/`,
                { owner: !advisor, portal: true });
        }, true);
        container.append(open, host);
    }

    function checkInAction(container, student, pursuit, advisor = false) {
        const host = el("div");
        const open = button("Advising check-ins", () => {
            if (!container.isConnected) return;
            open.remove();
            window.createAdvisingCheckIns({ node: el, request }).mount(host,
                `/portal/api/${advisor ? "advising/" : ""}students/${student}/programs/${pursuit}/checkins/`, { owner: !advisor, portal: true });
        }, true);
        container.append(open, host);
    }

    function enrollmentLoadAction(container, student, pursuit, advisor = false) {
        const host = el("div");
        container.append(host);
        window.createEnrollmentLoadReview({ node: el, request, task: run => run().catch(error => {
            if (!pageLeaving && host.isConnected) host.replaceChildren(el("p", { role: "status" }, error.message || "The review is unavailable. Contact the registrar."));
        }) })(host, `/portal/api/${advisor ? "advising/" : ""}students/${student}/programs/${pursuit}/load/`);
    }

    const graduateRegistration = window.createGraduateRegistration?.({ node: el, request, task,
        labels: config.graduate_registration_labels, prefix: '/portal/api',
        openDrawer: title => { const body = el('div'); dialog(title, body); return body; } });

    async function advising(container) {
        const availabilityLabels = JSON.parse(document.getElementById('advising-availability-labels').textContent);
        const availabilityHost = el('section', { class: 'mb-4' });
        const capability = await request('/portal/api/advising-availability/context/', 'POST', {}).catch(() => ({ can_manage: false }));
        if (pageLeaving) return;
        if (capability.can_manage) {
            const openAvailability = button(availabilityLabels.mine, () => {
                if (!availabilityHost.isConnected) return;
                openAvailability.remove();
                window.createAdvisingAvailability({ node: el, request, labels: availabilityLabels })
                    .manage(availabilityHost, '/portal/api/advising-availability/', { portal: true });
            }, true);
            container.append(openAvailability, availabilityHost);
        }

        if (me.students.length) container.append(el("p", {}, "Your academic advisors are shown with each program's degree progress."),
            el("a", { href: "/portal/student/progress/", class: "campus-button secondary" }, "My program and advisors"));
        container.append(el("h2", {}, "My advisees"), el("p", { class: "campus-muted" },
            "Current dated assignments provide access to program and degree progress. Advisors with check-in permission can record follow-up. Academic changes belong with the registrar."));
        const input = el("input", { id: "advisee-search", type: "search", maxlength: "80", class: "form-control" });
        const search = el("form", { class: "mb-3" }, el("label", { for: input.id }, "Find an advisee by name, ID or program"), input,
            el("button", { type: "submit", class: "campus-button mt-2" }, "Search"));
        const list = el("div", { class: "portal-progress-cards" }), result = el("div", { "aria-live": "polite" });
        const standing = el("section", { class: "mb-4", "aria-label": "Academic standing" });
        const checkins = el("section");
        container.append(search, list, standing, checkins, result);
        let generation = 0;
        async function show(student, pursuit) {
            const current = ++generation;
            standing.replaceChildren();
            checkins.replaceChildren();
            checkInAction(checkins, student, pursuit, true);
            appointmentAction(checkins, student, pursuit, true);
            result.replaceChildren(el("p", { role: "status" }, "Reviewing recorded degree progress…"));
            try {
                const responses = await Promise.allSettled([
                    request(`/portal/api/advising/students/${student}/programs/${pursuit}/progress/`, "POST", {}),
                    request(`/portal/api/advising/students/${student}/programs/${pursuit}/standing/`, "POST", {}),
                ]);
                if (pageLeaving || !result.isConnected || current !== generation) return;
                renderStanding(standing, responses[1].status === "fulfilled" ? responses[1].value : null);
                if (responses[0].status === "rejected") throw responses[0].reason;
                renderPortalProgress(result, responses[0].value, () => show(student, pursuit));
                enrollmentLoadAction(result, student, pursuit, true);
                if (graduateRegistration) result.append(button(config.graduate_registration_labels.open_approvals,
                    () => graduateRegistration.choose(student, pursuit, async () => {
                        window.bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide(); await show(student, pursuit); })));
            } catch (error) {
                if (!result.isConnected || current !== generation) return;
                standing.replaceChildren();
                result.replaceChildren(el("p", { class: "alert alert-info", role: "status" },
                    "This advising review is unavailable. Check your current assignment or contact the registrar."));
                throw error;
            }
        }
        async function load(after = null, append = false) {
            const serial = ++generation;
            const wasConnected = list.isConnected;
            const data = await request("/portal/api/advising/", "POST", { search: input.value, ...(after ? { after } : {}) });
            if (pageLeaving || (wasConnected && !list.isConnected) || serial !== generation) return;
            if (!append) { list.replaceChildren(); result.replaceChildren(); standing.replaceChildren(); }
            list.querySelector("[data-more-advisees]")?.remove();
            for (const item of data.items) list.append(el("article", { class: "portal-progress-card" },
                el("h3", {}, item.name), el("p", { class: "campus-muted" }, `${item.institutional_id} · ${item.program.code} · ${item.program.title} · ${item.entry_term.code}`),
                button("Program and degree progress", () => show(item.student_id, item.pursuit_id), true)));
            if (!data.items.length && !append) list.append(el("p", { role: "status" }, "No current advisees match this search."));
            if (data.next_after) {
                const more = button("More advisees", () => load(data.next_after, true));
                more.dataset.moreAdvisees = "true"; list.append(more);
            }
        }
        search.addEventListener("submit", event => { event.preventDefault(); task(() => load()); });
        await load();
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
    async function progress(container) {
        if (!me.students.length) {
            container.append(
                empty(
                    "Your academic journey is taking shape.",
                    "Degree progress becomes available once you have a student record and a program pursuit.",
                ),
            );
            return;
        }
        container.append(
            el(
                "p",
                { class: "campus-muted" },
                "Choose a program to review its retained requirements. A progress review does not certify graduation eligibility.",
            ),
        );
        const choices = el("div", { class: "portal-progress-cards", "aria-label": "Your program pursuits" });
        const result = el("div", { "aria-live": "polite" }), advisors = el("section", { class: "mb-4", "aria-label": "Academic advisors" });
        const standing = el("section", { class: "mb-4", "aria-label": "Academic standing" });
        const checkins = el("section");
        container.append(choices, advisors, standing, checkins, result);
        let generation = 0;
        async function review(student, pursuit) {
            const current = ++generation;
            checkins.replaceChildren();
            checkInAction(checkins, student, pursuit);
            appointmentAction(checkins, student, pursuit);
            advisors.replaceChildren(); standing.replaceChildren();
            result.replaceChildren(el("p", { role: "status" }, "Reviewing your recorded work…"));
            try {
                const responses = await Promise.allSettled([
                    request(`/portal/api/students/${student}/programs/${pursuit}/degree-progress/`, "POST", {}),
                    request(`/portal/api/students/${student}/programs/${pursuit}/advisors/`, "POST", {}),
                    request(`/portal/api/students/${student}/programs/${pursuit}/standing/`, "POST", {}),
                ]);
                if (pageLeaving || current !== generation || !result.isConnected) return;
                renderStanding(standing, responses[2].status === "fulfilled" ? responses[2].value : null);
                if (responses[1].status === "fulfilled") renderAdvisors(advisors, responses[1].value);
                else advisors.replaceChildren(el("p", {}, "Advisor information is unavailable. Contact the registrar."));
                if (responses[0].status === "rejected") throw responses[0].reason;
                renderPortalProgress(result, responses[0].value, () => review(student, pursuit));
                enrollmentLoadAction(result, student, pursuit);
            } catch (error) {
                if (pageLeaving || current !== generation || !result.isConnected) return;
                result.replaceChildren(
                    el("p", {}, "This review is unavailable. Try again or contact the registrar."),
                );
                throw error;
            }
        }
        for (const student of me.students) {
            const list = el(
                "section",
                { class: "portal-progress-card" },
                el("h2", {}, programName(student.primary_program_id)),
            );
            list.append(button(config.eligibility_labels.title, () => window.createAidEligibility({ node: el, request, task,
                staff: false, labels: config.eligibility_labels,
                open: title => { const body = el('div'); dialog(title, body); return body; }
            }).list(student.id, () => bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide())));
            list.append(button(config.sap_labels.title, () => window.createSapAssessments({ node: el, request, task,
                staff: false, labels: config.sap_labels,
                open: title => { const body = el('div'); dialog(title, body); return body; }
            }).list(student.id, () => bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide())));
            choices.append(list);
            let more = null;
            async function page(after = null) {
                const data = await request(`/portal/api/students/${student.id}/degree-programs/`, "POST", {
                    after,
                });
                more?.remove();
                data.items.forEach((pursuit) =>
                    list.append(
                        el(
                            "article",
                            { class: "mb-3" },
                            el("h3", {}, `${pursuit.program_code} · ${pursuit.program_title}`),
                            el(
                                "p",
                                { class: "campus-muted" },
                                `${pursuit.status === "closed" ? "Closed pursuit" : "Active pursuit"} · Entry term ${pursuit.term_code} · ${pursuit.catalog_year || "Catalog year not available"}`,
                            ),
                            button(
                                `Review progress · ${pursuit.program_code} · ${pursuit.term_code}`,
                                () => review(student.id, pursuit.id),
                                true,
                            ),
                            button(config.graduation_labels.title, () => {
                                ++generation;
                                window.createGraduation({ node: el, request, labels: config.graduation_labels,
                                    task: run => run().catch(error => notice(error.message)), buttonClass: "campus-button-outline" })
                                    .owner(result, `/portal/api/students/${student.id}/programs/${pursuit.id}/graduation/`)
                                    .catch(error => notice(error.message));
                            }),
                            button(`Recorded reviews · ${pursuit.program_code} · ${pursuit.term_code}`, () => {
                                ++generation;
                                const records = window.createRecordedDegreeProgress({ node: el, request, buttonClass: "campus-button-outline" }, `/portal/api/students/${student.id}/programs/${pursuit.id}/degree-progress-records/`);
                                result.replaceChildren(records.element);
                                records.start();
                            }),
                        ),
                    ),
                );
                if (!data.items.length && !after)
                    list.append(
                        el(
                            "p",
                            {},
                            "No program pursuit is available. Contact the registrar to confirm your program setup.",
                        ),
                    );
                more = data.next_after ? button("More program pursuits", () => page(data.next_after)) : null;
                if (more) list.append(more);
            }
            await page();
        }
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

    async function grades(container) {
        if (!me.students.length) {
            container.append(
                empty(
                    'Your academic story starts here.',
                    'Grades and academic status will appear after you have a student record.',
                ),
            );
            return;
        }
        for (const student of me.students) {
            const credits = await request(
                `/portal/api/students/${student.id}/transcript/`,
            );
            const holds = me.restrictions.filter(
                (item) =>
                    item.starts_on <= new Date().toISOString().slice(0, 10) &&
                    (!item.ends_on ||
                        item.ends_on >= new Date().toISOString().slice(0, 10)),
            );
            container.append(
                surface(
                    programName(student.primary_program_id),
                    el(
                        'div',
                        { class: 'd-flex flex-wrap gap-3 mb-4' },
                        chip(Number(student.active) ? 'Active' : 'Inactive'),
                        chip(`Entry term ${termName(student.entry_term_id)}`),
                    ),
                    el(
                        'p',
                        { class: 'campus-muted' },
                        'GPA depends on your program’s retained grading, repeat and transfer policies. ',
                        el('a', { href: '/portal/student/progress/' }, 'Review degree progress'),
                    ),
                    holds.length
                        ? el(
                              'div',
                              { class: 'alert alert-warning' },
                              'Your record has current restrictions. Contact the relevant campus office before registration.',
                              el(
                                  'ul',
                                  {},
                                  holds.map((item) => el('li', {}, item.code)),
                              ),
                          )
                        : el(
                              'p',
                              { class: 'campus-muted' },
                              'No current restrictions are listed on your record.',
                          ),
                    table(
                        [
                            'Course',
                            'Title',
                            'Attempted credits',
                            'Earned credits',
                            'Grade',
                        ],
                        credits.items.map((item) => [
                            item.course_code,
                            item.course_title,
                            Number(item.attempted_milli) / 1000,
                            Number(item.completed_milli) / 1000,
                            item.grade_code || 'Not yet graded',
                        ]),
                        'Your unofficial academic record',
                    ),
                ),
            );
            const enrolled = student.enrollments.filter((item) =>
                ['A', 'N'].includes(item.status),
            );
            if (enrolled.length)
                container.append(
                    surface(
                        'A closer look at your coursework',
                        enrolled.map((item) =>
                            button(
                                `${item.course_code} · ${item.section_code}: assignment scores`,
                                async () => {
                                    const generation = portalDialogGeneration;
                                    const scores = await request(
                                        `/portal/api/students/${student.id}/sections/${item.section_id}/scores/`,
                                    );
                                    if (
                                        pageLeaving ||
                                        !container.isConnected ||
                                        generation !== portalDialogGeneration
                                    ) return;
                                    dialog(
                                        `${item.course_code} — assignment scores`,
                                        window.createGradebookCalculation({ node: el, labels: config.coursework_category_labels }).panel(scores.summary, 3),
                                        scores.items.length
                                            ? table(
                                                  [
                                                      'Assignment',
                                                      'Earned',
                                                      'Possible',
                                                      'Calculation',
                                                  ],
                                                  scores.items.map((score) => [
                                                      score.title,
                                                      score.earned_hundredths ==
                                                      null
                                                          ? 'Not yet graded'
                                                          : Number(
                                                                score.earned_hundredths,
                                                            ) / 100,
                                                      score.possible_hundredths === 0 ? 'Bonus only' : Number(
                                                          score.possible_hundredths,
                                                      ) / 100,
                                                      window.createGradebookCalculation({ node: el, labels: config.coursework_category_labels }).assignmentLabel(score),
                                                  ]),
                                                  'Your assignment scores',
                                              )
                                            : empty(
                                                  'Nothing graded yet.',
                                                  'Assignment scores will appear when your instructor records them.',
                                              ),
                                    );
                                },
                            ),
                        ),
                    ),
                );
        }
    }

    async function changeSection(student, from) {
        let generation = portalDialogGeneration;
        const change = window.createSectionChange({
            node: el,
            request,
            money: amount,
            button,
            open: (title) => {
                const body = el('div');
                dialog(title, body);
                generation = portalDialogGeneration;
                return body;
            },
            isCurrent: () => !pageLeaving && generation === portalDialogGeneration,
        });
        await change({
            student,
            from,
            baseUrl: '/portal/api/section-changes/',
            onComplete: async () => {
                bootstrap.Modal.getInstance(one('#campus-dialog')).hide();
                notice(
                    feedbackText('section_changed', 'Your section was changed. The original course charges were reversed and replacement charges applied together.'),
                );
                await renderService();
            },
        });
    }

    const dropPlans = window.createRegistrationDrops({ node: el, request, task, refundLabels: config.tuition_refund_labels, ceuLabels,
        creditLabels: withdrawalLabels, money: amount,
        prefix: '/portal/api/drop-plan/',
        open: title => { const body = el('div'); dialog(title, body); return body; } });
    async function registration(container) {
        if (!me.students.length) {
            container.append(
                empty(
                    'One step at a time.',
                    'Online course registration becomes available after admissions creates your student record.',
                ),
            );
            return;
        }
        for (const student of me.students) {
            container.append(
                surface(
                    'Your registered sections',
                    el('p', { class: 'campus-muted' }, ceuLabels.offered_help || 'Offered CEUs are not earned units.'),
                    button('Drop selected courses', () => dropPlans.start(student.id, renderService)),
                    button('Your waitlist requests', () => waitlistUi().mine(student.id, renderService)),
                    student.enrollments.length
                        ? table(
                              ['Course', 'Section', ceuLabels.accepted_title || 'Accepted offered CEUs', ceuLabels.earned_title || 'Earned CEUs', 'Status', 'Actions'],
                              student.enrollments.map((item) => [
                                  item.basis === 'audit' ? `${item.course_code} · ${config.course_auditing_labels.auditor}` : item.course_code,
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
                                  ['A', 'N'].includes(item.status)
                                      ? el('div', { class: 'd-flex flex-wrap gap-2' },
                                        item.basis === 'audit' ? null : button('Change section', () => changeSection(student.id, item.section_id)), button('Drop / withdraw', async () => {
                                            const plan = await request('/portal/api/drop-review/', 'POST', { student_id: student.id, section_id: item.section_id });
                                            const command = Object.fromEntries(['student_id', 'section_id', 'enrollment_id', 'version', 'operation_id', 'revision', 'effective_on'].map(key => [key, plan[key]]));
                                            let finished = false;
                                            const finish = async receipt => {
                                                if (finished) return;
                                                finished = true;
                                                bootstrap.Modal.getInstance(one('#campus-dialog')).hide();
                                                notice((receipt.academic_records_removed
                                                    ? feedbackText('course_removed', 'Your course was removed. Its course charge was reversed if present. Any account credit is reviewed separately for a cash refund.')
                                                    : feedbackText('course_withdrawn', 'Your course stays on your record with grade {grade} and zero earned credits. Its course charge is retained.').replace('{grade}', receipt.grade_code)) +
                                                    (receipt.withdrawal_credit?.minor > 0 ? ' ' +
                                                        (withdrawalLabels.saved || 'Registration-charge account credit recorded: {amount}. No cash refund was issued.')
                                                            .replace('{amount}', amount(receipt.withdrawal_credit.minor, receipt.withdrawal_credit.currency)) : ''));
                                                await renderService();
                                            };
                                            dialog('Review your registration change',
                                                el('p', {}, `${item.course_code} · ${item.section_code}. Effective ${plan.effective_on}. Drop/add ends ${plan.outcome.grace_ends_on}.`),
                                                el('p', {}, plan.outcome.delete_records
                                                    ? 'Your enrollment and academic credit will be removed. The original course charge will be reversed if present. This may leave an account credit; cash refunds require a separate review. Other institutional fees are unchanged.'
                                                    : `Your course stays on your academic record with grade ${plan.outcome.grade_code} and zero earned credits. The original course charge stays payable. GPA treatment: ${plan.outcome.counts_gpa ? 'counts toward GPA under the catalog grade definition' : 'excluded from GPA'}.`),
                                                withdrawalNotice(plan.withdrawal_credit),
                                                window.tuitionRefundNotice(el, plan.tuition_refund, config.tuition_refund_labels, amount),
                                                plan.has_earned_ceus === true ? el('p', { class: 'alert alert-info' },
                                                    ceuLabels.withdrawal_preserves || 'This academic withdrawal preserves the independently recorded CEUs. Any CEU correction or revocation requires a separate reviewed decision.') : null,
                                                plan.corequisites?.warning ? el('div', { role: 'status', class: plan.corequisites.blocked ? 'alert alert-danger' : 'alert alert-warning' },
                                                    el('p', {}, plan.corequisites.blocked ? 'This drop leaves a required co-requisite unsupported. Review the linked courses together.' :
                                                        'This drop leaves a co-requisite unsupported. Institutional policy permits proceeding with this warning.'),
                                                    plan.corequisites.blocked ? button('Review linked drops', () => {
                                                        return dropPlans.start(student.id, renderService, [item.section_id, ...plan.corequisites.required_sections]);
                                                    }, true) : null) : null,
                                                plan.corequisites?.blocked ? null : button('Confirm drop / withdrawal', async () => finish(await request('/portal/api/drop/', 'POST', command)), true),
                                                button('Check saved drop', async () => finish(await request(`/portal/api/drop-receipts/${plan.operation_id}/`))),
                                                el('p', { class: 'form-text' }, 'If the connection is interrupted, check the saved drop or retry this same confirmation.'));
                                        }))
                                      : '—',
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
        const selected = new Map();
        const cart = el(
            'section',
            { class: 'campus-surface p-4 my-4', 'aria-label': 'Your planned schedule' },
            el('h2', { class: 'h4' }, 'Plan your schedule'),
            el(
                'p',
                {},
                'Add sections from your search results, then review eligibility, meetings and actual charges together.',
            ),
        );
        const studentChoice = control(cart, 'plan_student', 'Student record', 'select', { required: true });
        selectOptions(
            studentChoice,
            me.students.map((item) => ({ id: item.id, label: programName(item.primary_program_id) })),
        );
        if (me.students.length === 1) studentChoice.value = me.students[0].id;
        const planLabels = window.degreeEligibilityLabels;
        const pursuitChoice = control(cart, 'plan_pursuit', planLabels.plan_pursuit, 'select',
            { required: true, disabled: true });
        const pursuitStatus = el('p', { role: 'status', tabindex: '-1', class: 'form-text' });
        const pursuitMore = button(planLabels.pursuit_more, () => loadPlanPursuits(true));
        pursuitMore.hidden = true;
        cart.append(el('p', { class: 'form-text' }, planLabels.plan_pursuit_help), pursuitStatus, pursuitMore);
        let pursuitTurn = 0, pursuitAfter = null, pursuitRows = [];
        async function loadPlanPursuits(append = false) {
            const turn = ++pursuitTurn, student = studentChoice.value, previous = append ? pursuitChoice.value : '';
            pursuitChoice.disabled = true; pursuitMore.disabled = true;
            if (!append) { pursuitRows = []; pursuitAfter = null; selectOptions(pursuitChoice, []); pursuitMore.hidden = true; }
            drawSelection();
            pursuitStatus.textContent = planLabels.pursuit_loading;
            pursuitStatus.setAttribute('role', 'status');
            const current = () => cart.isConnected && !pageLeaving && turn === pursuitTurn
                && studentChoice.value === student;
            if (!student) { pursuitStatus.textContent = planLabels.pursuit_choose; return; }
            try {
                const result = await request(`/portal/api/students/${encodeURIComponent(student)}/degree-programs/`,
                    'POST', { after: pursuitAfter });
                if (!current()) return;
                if (!Array.isArray(result.items) || result.items.length > 20
                    || (result.next_after && result.next_after === pursuitAfter)) throw new Error(planLabels.pursuit_review);
                pursuitRows.push(...result.items.filter(item => item.status === 'active'));
                pursuitAfter = result.next_after || null;
                selectOptions(pursuitChoice, pursuitRows.map(item => ({ id: item.id,
                    label: `${item.program_code} · ${item.program_title} · ${item.term_code}` })));
                if (pursuitRows.some(item => item.id === previous)) pursuitChoice.value = previous;
                else if (pursuitRows.length === 1 && !pursuitAfter) pursuitChoice.value = pursuitRows[0].id;
                pursuitChoice.disabled = !pursuitRows.length;
                pursuitMore.hidden = !pursuitAfter; pursuitMore.disabled = false;
                pursuitStatus.textContent = pursuitRows.length || pursuitAfter ? planLabels.pursuit_choose : planLabels.pursuit_empty;
            } catch (error) {
                if (!current()) return;
                selectOptions(pursuitChoice, []); pursuitRows = []; pursuitChoice.disabled = true; pursuitMore.hidden = true;
                pursuitStatus.setAttribute('role', 'alert'); pursuitStatus.textContent = planLabels.pursuit_failed;
                pursuitStatus.focus();
            }
            drawSelection();
        }
        const selectedList = el('div', { 'aria-live': 'polite' });
        function drawSelection() {
            selectedList.replaceChildren(
                el('p', { role: 'status' }, `${selected.size} of 10 sections selected.`),
            );
            if (selected.size)
                selectedList.append(
                    table(
                        ['Course section', 'Action'],
                        [...selected].map(([id, item]) => [
                            `${item.course_code} · ${item.section_code}`,
                            button('Remove section', () => {
                                selected.delete(id);
                                drawSelection();
                            }),
                        ]),
                        'Your selected course sections',
                    ),
                );
            reviewScheduleButton.disabled = !selected.size || !studentChoice.value || !pursuitChoice.value
                || pursuitChoice.disabled;
        }
        studentChoice.addEventListener('change', () => task(() => loadPlanPursuits()));
        pursuitChoice.addEventListener('change', drawSelection);
        let generation = 0;
        let planContext = null;
        const reviewSchedule = window.createRegistrationPlanReview({
            node: el,
            request,
            money: amount,
            button,
            open: (title) => {
                const body = el('div');
                dialog(title, body);
                generation = portalDialogGeneration;
                return body;
            },
            isCurrent: () => !pageLeaving && cart.isConnected && generation === portalDialogGeneration
                && planContext?.student === studentChoice.value && planContext?.assignment === pursuitChoice.value
                && !pursuitChoice.disabled && planContext.sections === JSON.stringify([...selected.keys()]),
        });
        const reviewScheduleButton = button(
            'Review schedule',
            () => {
                if (!selected.size || pursuitChoice.disabled || !pursuitChoice.value) throw new Error(planLabels.pursuit_review);
                planContext = { student: studentChoice.value, assignment: pursuitChoice.value,
                    sections: JSON.stringify([...selected.keys()]) };
                return reviewSchedule({
                    student: studentChoice.value,
                    assignment: pursuitChoice.value,
                    assignmentLabel: pursuitChoice.selectedOptions[0].textContent,
                    onDenied: () => {
                        selectOptions(pursuitChoice, []); pursuitRows = []; pursuitChoice.disabled = true;
                        pursuitMore.hidden = true; pursuitStatus.setAttribute('role', 'alert');
                        pursuitStatus.textContent = planLabels.plan_denied; drawSelection();
                    },
                    sections: [...selected.keys()],
                    reviewUrl: '/portal/api/registration-plan/review/',
                    commitUrl: '/portal/api/registration-plan/commit/',
                    onRevise: () => {
                        bootstrap.Modal.getInstance(one('#campus-dialog')).hide();
                    },
                    onComplete: async (result) => {
                        selected.clear();
                        bootstrap.Modal.getInstance(one('#campus-dialog')).hide();
                        notice(feedbackText('sections_registered', '{count} course sections registered together.').replace('{count}', result.created));
                        await renderService();
                    },
                });
            },
            true,
        );
        addToRegistrationPlan = (course) => {
            if (selected.has(course.id)) throw new Error('This section is already selected.');
            if (selected.size >= 10) throw new Error('Select at most ten sections.');
            selected.set(course.id, course);
            drawSelection();
        };
        cart.append(selectedList, reviewScheduleButton);
        drawSelection();
        container.append(cart);
        const form = el('form', { class: 'campus-catalog-filters' });
        const term = control(form, 'term', 'Academic term', 'select');
        selectOptions(
            term,
            config.terms.map((item) => ({ id: item.id, label: item.code })),
            'All terms',
        );
        const requestedRegistrationTerm = new URLSearchParams(location.search).get('term');
        if (config.terms.some(item => item.id === requestedRegistrationTerm)) term.value = requestedRegistrationTerm;
        let requestedSection = new URLSearchParams(location.search).get('section') || '';
        const selectionNotice = el('p', { class: 'form-text' }, window.degreeEligibilityLabels.selected_section);
        const clearSection = button(window.degreeEligibilityLabels.all_sections, () => {
            requestedSection = ''; selectionNotice.hidden = clearSection.hidden = true; return load();
        });
        selectionNotice.hidden = clearSection.hidden = !requestedSection;
        const query = control(form, 'q', 'Course code or title', 'search', {
            maxlength: 80,
            placeholder: 'Find a course',
        });
        form.append(
            el(
                'button',
                { class: 'btn campus-button', type: 'submit' },
                'Find sections',
            ),
        );
        const grid = el('div', { class: 'campus-course-grid' });
        const more = button('Show more sections', () => load(true));
        more.hidden = true;
        let after = '';
        let total = 0;
        const load = async (append = false) => {
            const result = await request(
                `/portal/api/courses/?${new URLSearchParams({ term: term.value, q: query.value, section: requestedSection, after: append ? after : '' })}`,
            );
            if (!append) {
                grid.replaceChildren();
                total = 0;
            }
            result.items.forEach((item) => grid.append(courseCard(item, true)));
            total += result.items.length;
            after = result.next_after || '';
            more.hidden = !after;
            if (!total)
                grid.append(
                    empty(
                        'No matching sections just yet.',
                        'Try another term or a different course code.',
                    ),
                );
        };
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            task(() => load(), one('[type="submit"]', form));
        });
        container.append(
            el('h2', { class: 'mt-5 mb-4' }, 'Find your next course'),
            form,
            selectionNotice,
            clearSection,
            grid,
            more,
        );
        await load();
        requestAnimationFrame(() => {
            if (cart.isConnected && !pageLeaving) task(() => loadPlanPursuits());
        });
    }

    function waitlistUi() {
        return window.createSectionWaitlist({ node: el, request, table, button, task, portal: true,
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
        const pursuitMore = button(pursuitLabels.pursuit_more, () => loadPursuits(true));
        pursuitMore.hidden = true;
        form.append(pursuitNote, pursuitMore);
        let pursuitSerial = 0, pursuitAfter = null, pursuitRows = [];
        const schedulePanel = el('div');
        const confirmation = el('button', { class: 'btn campus-button', type: 'submit', disabled: true }, 'Confirm registration');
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
        async function loadPursuits(append = false) {
            const turn = ++pursuitSerial, selected = student.value, previous = append ? pursuit.value : '';
            ++serial; reviewed = null; confirmation.disabled = true;
            pursuit.disabled = true; pursuitMore.disabled = true;
            schedulePanel.replaceChildren();
            if (!append) { pursuitRows = []; pursuitAfter = null; selectOptions(pursuit, []); pursuitMore.hidden = true; }
            pursuitNote.textContent = pursuitLabels.pursuit_loading;
            pursuitNote.setAttribute('role', 'status');
            const current = () => form.isConnected && !pageLeaving && dialogGeneration === portalDialogGeneration
                && turn === pursuitSerial && student.value === selected;
            if (!selected) { pursuitNote.textContent = pursuitLabels.pursuit_choose; return; }
            try {
                const result = await request(`/portal/api/students/${encodeURIComponent(selected)}/degree-programs/`, 'POST', { after: pursuitAfter });
                if (!current()) return;
                if (!Array.isArray(result.items) || result.items.length > 20
                    || (result.next_after && result.next_after === pursuitAfter)) throw new Error(pursuitLabels.pursuit_review);
                pursuitRows.push(...result.items.filter(item => item.status === 'active'));
                pursuitAfter = result.next_after || null;
                selectOptions(pursuit, pursuitRows.map(item => ({ id: item.id,
                    label: `${item.program_code} · ${item.program_title} · ${item.term_code}` })));
                if (pursuitRows.some(item => item.id === previous)) pursuit.value = previous;
                else if (pursuitRows.length === 1 && !pursuitAfter) pursuit.value = pursuitRows[0].id;
                pursuit.disabled = !pursuitRows.length;
                pursuitMore.hidden = !pursuitAfter;
                pursuitMore.disabled = false;
                pursuitNote.textContent = pursuitRows.length || pursuitAfter ? pursuitLabels.pursuit_choose : pursuitLabels.pursuit_empty;
            } catch (error) {
                if (!current()) return;
                selectOptions(pursuit, []); pursuitRows = []; pursuit.disabled = true; pursuitMore.hidden = true;
                pursuitNote.setAttribute('role', 'alert');
                pursuitNote.textContent = pursuitLabels.pursuit_failed; pursuitNote.focus();
                return;
            }
            if (current() && pursuit.value) await checkSchedule();
        }
        async function checkSchedule() {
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
                && pursuit.value === selectedPursuit && !pageLeaving && dialogGeneration === portalDialogGeneration;
            let result;
            try {
                result = await request('/portal/api/registration/review/', 'POST', { student_id: selected, assignment_id: selectedPursuit, section_id: course.id, credits_milli: creditsMilli, basis: basis.value });
            } catch (error) {
                if (!current()) return;
                if ([401, 403, 404].includes(error.status)) {
                    selectOptions(pursuit, []); pursuitRows = []; pursuit.disabled = true; pursuitMore.hidden = true;
                    schedulePanel.replaceChildren(); pursuitNote.setAttribute('role', 'alert');
                    pursuitNote.textContent = pursuitLabels.pursuit_failed; pursuitNote.focus();
                    return;
                }
                throw error;
            }
            if (!current()) return;
            if (result.students?.length !== 1 || result.students[0].id !== selected
                || result.students[0].assignment_id !== selectedPursuit) throw new Error(pursuitLabels.pursuit_review);
            reviewedStudent = selected;
            reviewedPursuit = selectedPursuit;
            reviewed = result;
            creditControl = result.students[0]?.enrollment_id ? null : window.createRegistrationCreditInput({ node: el }, result.section,
                creditsMilli ?? result.students[0]?.credits_milli, () => {
                    ++serial; reviewed = null; confirmation.disabled = true;
                });
            schedulePanel.replaceChildren(...[creditControl?.card, presenter.registration(result, amount)].filter(Boolean));
            if (graduateRegistration && result.students[0]?.readiness?.some(check => check.code.startsWith('graduate_')))
                schedulePanel.append(button(config.graduate_registration_labels.open_approvals,
                    () => graduateRegistration.open(selected, course.id, () => confirmRegistration(course, selected, basis.value), result.students[0].assignment_id)));
            confirmation.disabled = !presenter.canConfirm(result);
        }
        basis.addEventListener('change', () => { creditControl = null; creditsMilli = null; task(checkSchedule); });
        student.addEventListener('change', () => task(() => loadPursuits()));
        pursuit.addEventListener('change', () => task(checkSchedule));
        form.append(
            schedulePanel,
            el('button', { type: 'button', class: 'btn btn-outline-secondary', onclick: (event) => task(checkSchedule, event.currentTarget) }, 'Refresh review'),
            confirmation,
        );
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            task(
                async () => {
                    if (!form.reportValidity()) return;
                    if (reviewedStudent !== student.value || reviewedPursuit !== pursuit.value || !reviewed || !presenter.canConfirm(reviewed)) throw new Error(pursuitLabels.pursuit_review);
                    await request('/portal/api/register/', 'POST', {
                        student_id: student.value,
                        assignment_id: pursuit.value,
                        section_id: course.id,
                        credits_milli: creditsMilli,
                        basis: basis.value,
                        operation_id: reviewed.operation_id,
                        revision: reviewed.revision,
                        review_token: reviewed.review_token,
                    });
                    if (!form.isConnected || pageLeaving || dialogGeneration !== portalDialogGeneration) return;
                    bootstrap.Modal.getInstance(one('#campus-dialog')).hide();
                    notice(feedbackText('registered', 'You’re registered. Your semester is taking shape.'));
                    await renderService();
                },
                one('[type="submit"]', form),
            );
        });
        dialog('A new possibility, on your schedule.', form);
        dialogGeneration = portalDialogGeneration;
        one('#campus-dialog').addEventListener('shown.bs.modal', () => {
            if (form.isConnected && !pageLeaving && dialogGeneration === portalDialogGeneration
                && pursuitNote.getAttribute('role') === 'alert') pursuitNote.focus();
        }, { once: true });
        task(() => loadPursuits());
    }

    const transcriptCopies = window.createTranscriptCopies({ node: el, request, labels: config.transcript_design_labels });

    function transcripts(container) {
        if (!me.students.length) {
            container.append(
                empty(
                    'Your record will grow with you.',
                    'Transcript services become available once you have a student record.',
                ),
            );
            return;
        }
        container.append(
            surface(
                'Your academic record',
                el(
                    'p',
                    { class: 'campus-muted' },
                    'View an unofficial record here, or request an official transcript for registrar review.',
                ),
                me.students.map(student => button(ceuLabels.ceu_record || 'View CEU record', async () => {
                    const result = await request(`/portal/api/students/${student.id}/transcript/?purpose=continuing_education`);
                    dialog(ceuLabels.ceu_unofficial || 'Unofficial continuing education record',
                        table([ceuLabels.record_course || 'Course', ceuLabels.record_title || 'Title', ceuLabels.earned_completion || 'Verified actual completion',
                            ceuLabels.earned_title || 'Earned CEUs'], result.items.map(item => [item.course_code,
                            item.course_title, item.earned_ceus.completed_on, earnedCeuText(item.earned_ceus)]),
                        ceuLabels.ceu_transcript || 'Continuing education transcript'),
                        ...(result.items.length ? [] : [el('p', { role: 'status' }, ceuLabels.ceu_empty
                            || 'No earned CEU awards are recorded for this transcript.')]),
                        transcriptCopies(student.id, true),
                        el('p', { class: 'campus-muted mt-3' }, ceuLabels.ceu_record_help
                            || 'For personal reference. Request an official CEU transcript from the records office.'));
                })),
                me.students.map((student) =>
                    button(
                        `View unofficial record · ${programName(student.primary_program_id)}`,
                        async () => {
                            const result = await request(
                                `/portal/api/students/${student.id}/transcript/`,
                            );
                            dialog(
                                'Unofficial academic record',
                                el(
                                    'p',
                                    {},
                                    `${me.person.given_name} ${me.person.family_name} · ${me.person.institutional_id}`,
                                ),
                                table(
                                    [
                                        'Course',
                                        'Title',
                                        'Credits earned',
                                        'Grade',
                                    ],
                                    result.items.map((item) => [
                                        item.course_code,
                                        item.course_title,
                                        Number(item.completed_milli) / 1000,
                                        item.grade_code || 'Not yet graded',
                                    ]),
                                    'Unofficial transcript',
                                ),
                                el(
                                    'p',
                                    { class: 'campus-muted mt-3' },
                                    'For personal reference. Official transcripts are issued by the registrar.',
                                ),
                                transcriptCopies(student.id),
                            );
                        },
                    ),
                ),
            ),
        );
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
                'Request official transcript',
            ),
        );
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            task(
                async () => {
                    if (!form.reportValidity()) return;
                    const selectedStudent = student.value;
                    const fee = await request('/portal/api/service-fees/prepare/', 'POST', { purpose: 'transcript', student_id: selectedStudent });
                    if (student.value !== selectedStudent || !form.isConnected) return;
                    const send = async currentFee => {
                    if (student.value !== selectedStudent || !form.isConnected) return;
                    await request('/portal/api/transcripts/', 'POST', {
                        request_id: currentFee.required ? currentFee.fee_id : me.request_id,
                        student_id: student.value,
                        delivery: delivery.value,
                        recipient: recipient.disabled ? '' : recipient.value,
                    });
                    notice(
                        feedbackText('transcript_requested', 'Your request is with the registrar. Follow its progress below.'),
                    );
                    await renderService();
                    };
                    await serviceFees.ownerGate(feeHost, fee, send);
                },
                one('[type="submit"]', form),
            );
        });
        const feeHost = el('section', { class: 'mt-3', 'aria-live': 'polite' });
        student.addEventListener('change', () => feeHost.replaceChildren());
        form.append(feeHost);
        container.append(surface('Request an official transcript', form));
        const feeHistory = el('section', { class: 'mt-4' }); container.append(feeHistory);
        requestAnimationFrame(() => { if (feeHistory.isConnected) void task(() => serviceFees.ownerList(feeHistory, 'transcript')); });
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
                                ? button('Cancel request', async () => {
                                      await request(
                                          `/portal/api/transcripts/${item.id}/status/`,
                                          'POST',
                                          {
                                              status: 'cancelled',
                                              version: Number(item.version),
                                          },
                                      );
                                      notice(feedbackText('transcript_cancelled', 'Transcript request cancelled.'));
                                      await renderService();
                                  })
                                : '—',
                        ]),
                        'Your transcript requests',
                    ),
                ),
            );
    }

    function accounts(container) {
        const invoices = el('section', { class: 'mb-4', 'aria-label': config.tuition_labels.title });
        container.append(invoices);
        // Mount after the service container has joined the document; never retain private data between pages.
        requestAnimationFrame(() => { if (!pageLeaving && invoices.isConnected) void window.createTuitionInvoices({
            node: el, request, task, labels: config.tuition_labels, refundLabels: config.tuition_refund_labels, planLabels: config.payment_plan_labels,
            close: () => bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide(),
            active: body => !pageLeaving && body.isConnected && one('#campus-dialog').classList.contains('show'),
            open: title => { const body = el('div'); dialog(title, body); return body; }
        }).mount(invoices); });
        if (!me.accounts.length) {
            container.append(
                empty(
                    'A clear starting point.',
                    'Student account statements will appear when the institution opens an account for you.',
                ),
            );
            return;
        }
        for (const account of me.accounts) {
            const balance = Number(account.balance_minor);
            container.append(
                surface(
                    termName(account.term_id),
                    el(
                        'p',
                        { class: 'campus-muted mb-1' },
                        balance > 0
                            ? config.student_account_labels.amount_due
                            : balance < 0
                              ? config.student_account_labels.credit_balance
                              : config.student_account_labels.current_balance,
                    ),
                    el(
                        'p',
                        { class: 'campus-amount' },
                        amount(Math.abs(balance), account.currency),
                    ),
                    balance < 0
                        ? el('p', { class: 'campus-muted' }, config.student_account_labels.credit_review)
                        : null,
                    el(
                        'div',
                        { class: 'campus-actions mt-3' },
                        button(config.payment_activity_labels.title, () => paymentActivity.open('account', account.id, async () => { bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide(); await renderService(); })),
                        button(config.attendance_cost_labels.title, () => window.createAttendanceBudgets({ node: el, request, task,
                            staff: false, labels: config.attendance_cost_labels,
                            open: title => { const body = el('div'); dialog(title, body); return body; }
                        }).list(account.id, async () => { bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide(); await renderService(); })),
                        button(config.aid_labels.title, () => window.createInstitutionalAid({ node: el, request, task,
                            staff: false, labels: config.aid_labels,
                            open: title => { const body = el('div'); dialog(title, body); return body; }
                        }).list(account.id, async () => { bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide(); await renderService(); })),
                        button(config.payment_sharing_labels.share, () => accountPayments.link(account, () => bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide())),
                        button('View statement', async () => {
                            const statement = await request(
                                `/portal/api/accounts/${account.id}/`,
                            );
                            dialog(
                                `${termName(account.term_id)} — account statement`,
                                el(
                                    'p',
                                    { class: 'campus-amount' },
                                    amount(
                                        statement.balance_minor,
                                        statement.currency,
                                    ),
                                ),
                                Number(statement.balance_minor) < 0
                                    ? el('p', { class: 'campus-muted' }, config.student_account_labels.credit_review)
                                    : null,
                                table(
                                    ['Entry', 'Amount', 'Status'],
                                    statement.entries.map((entry) => [
                                        entry.registration_price
                                            ? el('span', {}, entry.registration_price.name, el('small', { class: 'd-block text-secondary' },
                                                `${entry.registration_price.credits_milli / 1000} credits × ${amount(entry.registration_price.rate_minor, entry.currency)} per credit`),
                                                el('small', { class: 'd-block text-secondary' },
                                                    entry.charge_source_label || 'Detailed charge source not recorded'))
                                            : entry.refund_allocations?.length
                                            ? el('span', {}, 'refund', ...entry.refund_allocations.map(p =>
                                                el('small', { class: 'd-block text-secondary' },
                                                    `For payment ${p.payment_operation_id.slice(-8)} · ${amount(p.amount_minor, entry.currency)}`)))
                                            : el('span', {}, entry.type.replaceAll('_', ' '),
                                                ...(['charge', 'charge_credit'].includes(entry.type)
                                                    ? [el('small', { class: 'd-block text-secondary' },
                                                        entry.charge_source_label || 'Detailed charge source not recorded')]
                                                    : [])),
                                        amount(entry.type === 'charge_credit' ? -entry.minor : entry.minor, entry.currency),
                                        entry.reversed ? 'Reversed' : 'Posted',
                                    ]),
                                    'Your student account entries',
                                ),
                            );
                        }),
                        balance > 0
                            ? button(
                                  'Pay bill',
                                  async () => {
                                      const status = await request(
                                          `/portal/api/payments/status/?account_id=${encodeURIComponent(account.id)}`,
                                      );
                                      if (!status.enabled) {
                                          dialog(
                                              'Paying your student bill',
                                              el(
                                                  'p',
                                                  {},
                                                  'Online payment setup is not yet available. Contact student accounts for the institution’s current payment options.',
                                              ),
                                              el(
                                                  'p',
                                                  { class: 'campus-muted' },
                                                  'Your balance and payment history remain available in your statement.',
                                              ),
                                          );
                                          return;
                                      }
                                      await accountPayments.ownerPay(account, me.payment_id, termName(account.term_id),
                                          () => bootstrap.Modal.getInstance(one('#campus-dialog'))?.hide(), status.pending, status.available_minor, status.methods);
                                  },
                                  true,
                              )
                            : null,
                    ),
                ),
            );
        }
        container.append(
            el(
                'p',
                { class: 'campus-muted' },
                'Balances are shown separately by account and currency. A payment appears after it has been verified by the provider.',
            ),
        );
        const returned = new URLSearchParams(location.search).get('checkout');
        if (returned === 'returned')
            container.prepend(
                el(
                    'p',
                    { class: 'alert alert-info' },
                    'Welcome back. Returning from checkout does not confirm payment; your statement updates after verification.',
                ),
            );
        if (returned === 'cancelled')
            container.prepend(
                el(
                    'p',
                    { class: 'alert alert-info' },
                    'Checkout was cancelled. You can review your statement or start again when you’re ready.',
                ),
            );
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

    async function bookingUpdates(container) {
        const showRead = el('input', { type: 'checkbox', id: 'booking-updates-show-read', class: 'form-check-input' });
        const scope = el('div', { class: 'd-flex flex-wrap align-items-center gap-3 mb-4' },
            el('div', { class: 'form-check' }, showRead,
                el('label', { class: 'form-check-label', for: showRead.id }, 'Include read updates')));
        const status = el('p', { role: 'status', class: 'campus-muted' });
        const list = el('section', { 'aria-label': 'Your booking updates' });
        const detail = el('section', { hidden: true, 'aria-label': 'Booking update details' });
        const wrapper = el('div', {}, scope, status, list, detail);
        const refresh = button('Refresh booking updates', () => load(null));
        scope.append(refresh);
        container.append(el('p', { class: 'campus-muted' },
            'See the latest approval, rescheduling or cancellation for each of your requests. Class timetables remain in My timetable.'), wrapper);
        let generation = 0, cursors = [], unreadCount = 0, timezone = '';
        async function load(cursor, previous = []) {
            const serial = ++generation;
            const result = await request('/portal/api/booking-updates/page/', 'POST', {
                unread_only: !showRead.checked, after_at: cursor?.at || null, after_id: cursor?.id || null,
            });
            if (pageLeaving || serial !== generation) return;
            cursors = previous;
            detail.hidden = true;
            list.hidden = false;
            unreadCount = result.unread_count;
            timezone = result.timezone;
            status.textContent = `${unreadCount} unread booking updates · ${timezone}`;
            list.replaceChildren(...result.items.map(item => surface(item.label,
                el('h3', { class: 'h5 private-text' }, item.title),
                el('p', { class: 'campus-muted' }, `${item.updated_local} · ${item.unread ? 'Unread' : 'Read'}`),
                button('Read update', () => open(item.id, cursor)))));
            if (!result.items.length) list.append(empty('You’re all caught up', showRead.checked
                ? 'No booking updates are available yet.' : 'There are no unread booking updates.'));
            const controls = el('nav', { class: 'd-flex flex-wrap gap-2 mt-4', 'aria-label': 'Booking update pages' });
            if (cursors.length) controls.append(button('Previous updates', () => {
                const stack = [...cursors]; return load(stack.pop(), stack);
            }));
            if (result.next) controls.append(button('Next updates', () => load(result.next, [...cursors, cursor])));
            list.append(controls);
        }
        function meetings(packet, title) {
            const holder = surface(title, el('p', {}, `${packet.location}${packet.room_code ? ` · ${packet.room_code}` : ''}`),
                el('p', { class: 'campus-muted' }, `${packet.timezone} · ${packet.status}`));
            let page = 0;
            const dates = el('div');
            function draw() {
                dates.replaceChildren(...packet.meetings.slice(page * 20, (page + 1) * 20).map(meeting =>
                    el('p', {}, `${meeting.local_start} to ${meeting.local_end}${meeting.cancelled ? ' · Cancelled' : ''}`)));
                if (page) dates.append(button('Previous meeting dates', () => { page--; draw(); }));
                if ((page + 1) * 20 < packet.meetings.length)
                    dates.append(button('More meeting dates', () => { page++; draw(); }));
            }
            draw(); holder.append(dates); return holder;
        }
        async function open(id, cursor) {
            const serial = ++generation;
            const data = await request(`/portal/api/booking-updates/${id}/`);
            if (pageLeaving || serial !== generation) return;
            const heading = el('h2', { class: 'h4', tabindex: '-1' }, data.label);
            detail.replaceChildren(button('Back to booking updates', () => load(cursor, cursors)), heading,
                el('h3', { class: 'h5 private-text' }, data.title), el('p', { class: 'campus-muted' }, data.updated_local),
                meetings(data.booking, data.replacement ? 'Previous meeting' : 'Meeting details'));
            if (data.replacement) detail.append(meetings(data.replacement, 'Replacement meeting'));
            const readStatus = el('p', { role: 'status', class: 'campus-muted' }, data.unread ? 'Unread update' : 'Read update');
            const mark = button('Mark update as read', async () => {
                await request(`/portal/api/booking-updates/${id}/read/`, 'POST', { version: data.version });
                if (pageLeaving || serial !== generation) return;
                readStatus.textContent = 'Marked as read. Newer changes will appear as unread updates.';
                unreadCount = Math.max(0, unreadCount - 1);
                status.textContent = `${unreadCount} unread booking updates · ${timezone}`;
                mark.hidden = true;
            }, true);
            mark.hidden = !data.unread;
            detail.append(readStatus, mark, button('Refresh this booking update', () => open(id, cursor)));
            list.hidden = true; detail.hidden = false; heading.focus();
        }
        showRead.addEventListener('change', () => task(() => load(null), refresh));
        await load(null);
    }

    async function renderService() {
        const container = one('#campus-service-content');
        if (!container || pageLeaving) return;
        if (!config.signedIn) {
            container.replaceChildren();
            applications(container);
            return;
        }
        if (config.section === 'applications') {
            const context = await readApplicationContext();
            if (pageLeaving) return;
            me = { person: { id: context.person_id }, applications: context.items };
        } else if (!['timetable', 'bookings', 'admissionsupdates'].includes(config.section)) await refreshMe();
        const restoreFocus = container.contains(document.activeElement);
        const content = el('div');
        const actions = {
            overview,
            profile,
            applications,
            grades,
            progress,
            advising,
            registration,
            transcripts,
            accounts,
            updates,
            bookings: bookingUpdates,
            admissionsupdates: content => window.createAdmissionCasework({ node: el, request, task, notify: notice,
                labels: notificationLabels, changed: () => notifications?.refreshCounts?.() }).updates(content),
            timetable: content => {
                const labels = JSON.parse(document.getElementById('advising-appointment-labels').textContent);
                const academic = el('section', {}, el('p', { role: 'status' }, labels.class_loading));
                const appointments = el('section', {}, el('p', { role: 'status' }, labels.calendar_loading));
                content.append(academic, appointments);
                const endpoint = '/portal/api/advising-appointments/calendar/';
                async function classes() {
                    try {
                        const context = await request('/portal/api/timetable/context/');
                        const selected = context.recommended_term || context.terms[0];
                        const initial = selected ? await request('/portal/api/timetable/view/', 'POST', { term_id: selected.id }) : null;
                        if (pageLeaving || !academic.isConnected) return;
                        academic.replaceChildren();
                        window.createAcademicTimetable({ node: el, request, task, table,
                            labels: config.timetable_export_labels }).mount(academic, context, initial);
                    } catch (error) {
                        if (!pageLeaving && academic.isConnected) academic.replaceChildren(el('p', { role: 'status' }, labels.class_failure));
                    }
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
