/* Shared applicant/staff rendering. Answers remain in memory; submission and authorization belong to callers. */
(() => {
    'use strict';
    let sequence = 0;
    window.applicationQuestionTypes = Object.freeze({ text: 'Short answer', textarea: 'Long answer',
        select: 'Dropdown choice', radio: 'Single choice', email: 'Email address', date: 'Date',
        number: 'Whole number', checkbox: 'Confirmation' });
    function node(tag, attributes = {}, ...children) {
        const element = document.createElement(tag);
        for (const [key, value] of Object.entries(attributes)) {
            if (value === undefined || value === null || value === false) continue;
            if (key.startsWith('on')) element.addEventListener(key.slice(2), value);
            else element.setAttribute(key, value === true ? '' : String(value));
        }
        for (const child of children.flat()) if (child !== undefined && child !== null)
            element.append(child instanceof Node ? child : document.createTextNode(String(child)));
        return element;
    }
    function matches(group, facts) {
        const results = group.rules.map(rule => {
            if (rule.condition) return matches(rule, facts);
            const actual = facts[rule.id];
            if (actual === undefined || actual === null || actual === '') return false;
            switch (rule.operator) {
                case 'equal': return actual === rule.value;
                case 'not_equal': return actual !== rule.value;
                case 'in': return rule.value.includes(actual);
                case 'not_in': return !rule.value.includes(actual);
                case 'less': return Number.isInteger(actual) && actual < rule.value;
                case 'greater': return Number.isInteger(actual) && actual > rule.value;
                default: return false;
            }
        });
        return group.condition === 'AND' ? results.every(Boolean) : results.some(Boolean);
    }

    function arrangeQuestions(root, questions, layout) {
        if (!layout.length) for (const question of questions.values()) root.appendChild(question);
        const sections = [];
        for (const container of layout) {
            const columns = container.columns.map(column => column.map(key => questions.get(key)).filter(Boolean));
            if (!columns.some(column => column.length)) continue;
            const section = node('fieldset', { class: 'application-container' },
                node('legend', { class: 'application-container-title' }, container.label));
            if (container.help) section.append(node('p', { class: 'form-text mt-0' }, container.help));
            section.append(node('div', { class: 'application-columns', 'data-columns': columns.length },
                columns.map(column => node('div', { class: 'application-column' }, column))));
            root.appendChild(section);
            sections.push({ element: section, label: container.label, keys: container.columns.flat() });
        }
        return sections;
    }

    // Display retained labels and recorded values without applying today's rules or validation.
    window.createApplicationAnswerReview = ({ fields, layout = [], answers }) => {
        const review = node('div', { class: 'application-fields application-answer-review' });
        const questions = new Map(fields.map(field => {
            const value = Object.hasOwn(answers, field.key) ? answers[field.key] : undefined;
            const unanswered = value === undefined || value === null || value === '';
            const text = unanswered ? 'No answer provided' : typeof value === 'boolean' ? (value ? 'Yes' : 'No') : String(value);
            return [field.key, node('dl', { class: 'application-answer', 'data-answer-key': field.key },
                node('dt', {}, field.label),
                node('dd', { class: `application-answer-value${unanswered ? ' application-answer-empty' : ''}` }, text))];
        }));
        arrangeQuestions(review, questions, layout);
        return review;
    };

    window.createApplicationForm = ({ fields, layout = [], preview = false }) => {
        const prefix = `application-${++sequence}`;
        const form = node('form', { class: 'application-fields', novalidate: true,
            'aria-label': preview ? 'Application form preview' : 'Application answers' });
        const summary = node('div', { class: 'application-errors alert alert-danger', role: 'alert', tabindex: '-1', hidden: true });
        const entries = new Map(), remote = new Map();
        let showValidation = false;
        form.appendChild(summary);
        fields.forEach((field, index) => {
            const id = `${prefix}-field-${index}`, settings = field.settings || {};
            const group = field.type === 'radio';
            const wrapper = node(group ? 'fieldset' : 'div', { class: 'application-question', 'data-answer-key': field.key });
            const label = node(group ? 'legend' : 'label', { class: group ? 'application-question-legend' : field.type === 'checkbox' ? 'form-check-label' : 'form-label', ...(group ? {} : { for: id }) },
                field.label || 'Untitled question', field.required ? node('span', { 'aria-hidden': 'true' }, '\u00a0*') : null);
            const common = { id, name: field.key, required: field.required };
            let controls;
            if (group) {
                wrapper.append(label);
                controls = (field.options || []).map((option, position) => {
                    const control = node('input', { ...common, class: 'form-check-input', type: 'radio', value: option, id: `${id}-${position}` });
                    wrapper.append(node('div', { class: 'form-check' }, control,
                        node('label', { class: 'form-check-label', for: control.id }, option)));
                    return control;
                });
            } else {
                let control;
                if (field.type === 'select') {
                    control = node('select', { ...common, class: 'form-select' }, node('option', { value: '' }, 'Choose…'),
                        (field.options || []).map(option => node('option', { value: option }, option)));
                } else if (field.type === 'textarea') control = node('textarea', { ...common, class: 'form-control', rows: 4 });
                else control = node('input', { ...common, class: field.type === 'checkbox' ? 'form-check-input' : 'form-control', type: field.type,
                    ...(field.type === 'number' ? { step: 1, min: settings.min_value ?? -999999999, max: settings.max_value ?? 999999999 } : {}),
                    ...(field.type === 'date' ? { min: settings.earliest_date, max: settings.latest_date } : {}) });
                if (settings.placeholder) control.setAttribute('placeholder', settings.placeholder);
                // Allow surrogate pairs; code-point limits are enforced below and again by the domain.
                if (['text', 'textarea', 'email'].includes(field.type)) control.maxLength = 2 * (settings.max_length ?? (field.type === 'textarea' ? 4000 : 191));
                if (field.type === 'checkbox') wrapper.append(node('div', { class: 'form-check' }, control, label));
                else wrapper.append(label, control);
                controls = [control];
            }
            const descriptions = [];
            if (field.help) {
                const help = node('p', { class: 'form-text mb-0', id: `${id}-help` }, field.help);
                wrapper.append(help); descriptions.push(help.id);
            }
            const guidance = [];
            if (settings.min_length !== undefined) guidance.push(`At least ${settings.min_length} characters`);
            if (settings.max_length !== undefined) guidance.push(`Up to ${settings.max_length} characters`);
            if (settings.min_value !== undefined) guidance.push(`Minimum ${settings.min_value}`);
            if (settings.max_value !== undefined) guidance.push(`Maximum ${settings.max_value}`);
            if (settings.earliest_date) guidance.push(`On or after ${settings.earliest_date}`);
            if (settings.latest_date) guidance.push(`On or before ${settings.latest_date}`);
            if (guidance.length) {
                const hint = node('p', { class: 'form-text mb-0', id: `${id}-limits` }, `${guidance.join(' · ')}.`);
                wrapper.append(hint); descriptions.push(hint.id);
            }
            const error = node('p', { class: 'invalid-feedback d-block mb-0', id: `${id}-error`, hidden: true });
            wrapper.append(error);
            entries.set(field.key, { field, wrapper, controls, error, descriptions, message: '' });
        });
        const sections = arrangeQuestions(form, new Map([...entries].map(([key, entry]) => [key, entry.wrapper])), layout);
        if (sections.length > 1) {
            const navigation = node('nav', { class: 'application-section-nav', 'aria-label': 'Application sections' },
                node('span', { class: 'form-text' }, 'Jump to a section'));
            const links = node('div', { class: 'application-section-links' });
            sections.forEach((section, index) => {
                section.element.id = `${prefix}-section-${index}`;
                section.element.tabIndex = -1;
                section.button = node('button', { type: 'button', class: 'btn btn-sm btn-outline-secondary',
                    'aria-controls': section.element.id, onclick: () => section.element.focus() }, section.label);
                links.append(section.button);
            });
            navigation.append(links); summary.after(navigation);
        }
        function value(entry) {
            if (entry.field.type === 'radio') return entry.controls.find(control => control.checked)?.value;
            const control = entry.controls[0];
            if (entry.field.type === 'checkbox') return control.checked;
            if (control.value === '') return undefined;
            return entry.field.type === 'number' ? Number(control.value) : control.value;
        }
        function validate(entry) {
            const control = entry.controls[0];
            if (!control) return '';
            for (const item of entry.controls) item.setCustomValidity('');
            const answer = value(entry), settings = entry.field.settings || {};
            let message = '';
            if (entry.field.required && (answer === undefined || (entry.field.type === 'checkbox' && !answer))) message = 'This field is required.';
            else if (answer !== undefined) {
                if (entry.field.type === 'number' && (!Number.isInteger(answer) || Math.abs(answer) > 999999999)) message = 'Enter a whole number within the supported range.';
                else if (entry.field.type === 'number' && answer < (settings.min_value ?? -999999999)) message = `Enter ${settings.min_value} or more.`;
                else if (entry.field.type === 'number' && answer > (settings.max_value ?? 999999999)) message = `Enter ${settings.max_value} or less.`;
                else if (['text', 'textarea', 'email'].includes(entry.field.type)) {
                    const count = Array.from(answer).length, max = settings.max_length ?? (entry.field.type === 'textarea' ? 4000 : 191);
                    if (count < (settings.min_length ?? 0)) message = `Use at least ${settings.min_length} characters.`;
                    else if (count > max) message = `Use no more than ${max} characters.`;
                }
                if (!message && entry.field.type === 'date' && settings.earliest_date && answer < settings.earliest_date) message = `Choose a date on or after ${settings.earliest_date}.`;
                if (!message && entry.field.type === 'date' && settings.latest_date && answer > settings.latest_date) message = `Choose a date on or before ${settings.latest_date}.`;
            }
            if (!message && !control.validity.valid) message = control.validity.badInput ? 'Enter a valid value for this field.' : control.validationMessage;
            message = remote.get(entry.field.key) || message;
            if (message) control.setCustomValidity(message);
            return message;
        }
        function update() {
            const facts = Object.create(null);
            for (const entry of entries.values()) {
                const visible = !entry.field.show_when || matches(entry.field.show_when, facts);
                entry.wrapper.hidden = !visible;
                for (const control of entry.controls) control.disabled = !visible;
                entry.message = visible ? validate(entry) : '';
                if (visible && !entry.message) {
                    const answer = value(entry);
                    if (answer !== undefined) facts[entry.field.key] = answer;
                }
                const invalid = showValidation && Boolean(entry.message);
                entry.error.hidden = !invalid;
                entry.error.textContent = invalid ? entry.message : '';
                for (const control of entry.controls) {
                    control.classList.toggle('is-invalid', invalid);
                    if (invalid) control.setAttribute('aria-invalid', 'true'); else control.removeAttribute('aria-invalid');
                    const described = [...entry.descriptions, ...(invalid ? [entry.error.id] : [])];
                    if (described.length) control.setAttribute('aria-describedby', described.join(' ')); else control.removeAttribute('aria-describedby');
                }
            }
            for (const section of sections) {
                section.element.hidden = section.keys.every(key => entries.get(key)?.wrapper.hidden !== false);
                if (section.button) section.button.hidden = section.element.hidden;
            }
            if (showValidation) {
                const errors = [...entries.values()].filter(entry => entry.message);
                summary.replaceChildren(); summary.hidden = !errors.length;
                if (errors.length) summary.append(node('strong', {}, 'Please review these questions.'),
                    node('ul', { class: 'mb-0 mt-2' }, errors.map(entry => node('li', {}, node('a', {
                        href: `#${entry.controls[0].id}`, onclick: event => { event.preventDefault(); entry.controls[0].focus(); },
                    }, `${entry.field.label || 'Untitled question'}: ${entry.message}`)))));
            }
            return facts;
        }
        const edit = event => { if (entries.has(event.target.name)) remote.delete(event.target.name); update(); };
        form.addEventListener('input', edit); form.addEventListener('change', edit);
        form.addEventListener('submit', event => event.preventDefault());
        update();
        const reportValidity = () => {
            showValidation = true; update();
            if (!summary.hidden) { summary.focus(); return false; }
            return true;
        };
        if (preview) form.appendChild(node('button', { type: 'button', class: 'btn btn-outline-primary application-preview-check', onclick: reportValidity }, 'Test answers'));
        return {
            form,
            answers: update,
            visibleFields: () => fields.filter(field => !entries.get(field.key).wrapper.hidden),
            reportValidity,
            showErrors: fields => {
                const relevant = (fields || []).filter(item => entries.has(item.field) && !entries.get(item.field).wrapper.hidden);
                if (!relevant.length) return false;
                for (const item of relevant) remote.set(item.field, item.message);
                showValidation = true; update(); summary.focus(); return true;
            },
            fill: answers => {
                for (const [key, entry] of entries) {
                    const value = answers[key];
                    for (const control of entry.controls) {
                        if (control.type === 'radio' || control.type === 'checkbox') control.checked = control.type === 'checkbox' ? value === true : value === control.value;
                        else control.value = value === null || value === undefined ? '' : String(value);
                    }
                }
                remote.clear(); showValidation = false; update();
            },
            reset: () => { HTMLFormElement.prototype.reset.call(form); remote.clear(); showValidation = false; summary.hidden = true; update(); },
        };
    };

    const referenceId = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    window.applicationFormMatches = (schema, program) => referenceId(program)
        && schema?.application_program_id === program && (!schema.program_id || schema.program_id === program)
        && referenceId(schema.id) && referenceId(schema.submission_id) && Array.isArray(schema.fields);
    const sameAssessment = (fee, program, term, reference) => fee?.required === true
        && referenceId(reference) && fee.fee_id === reference && fee.purpose === 'application'
        && fee.target?.program_id === program && fee.target?.term_id === term;
    window.appliedApplicationFeeMatches = (fee, program, term, reference) =>
        sameAssessment(fee, program, term, reference) && referenceId(fee.applied_to);
    window.applicationFeeMatches = (fee, program, term, reference) => fee?.required === false
        ? !reference && fee.fee_id === null && fee.cleared === true
        : sameAssessment(fee, program, term, reference) && fee.applied_to === null && typeof fee.cleared === 'boolean';

    window.applicationReceipts = (request, labels, person) => {
        async function read(reference, expected) {
            const receipt = await request('/sis/form-submissions/receipt/', 'POST', {
                submission_id: reference, person_id: person, expected,
            });
            if (!reference || receipt?.submission_id !== reference || !referenceId(receipt.id)
                || !receipt.program_code
                || !receipt.entry_term_code || !Number.isFinite(Date.parse(receipt.recorded_at))) {
                throw new Error(labels.unavailable);
            }
            return receipt;
        }
        function finder(buttonClass = 'btn campus-button-outline', openApplication = null) {
            const input = node('input', { type: 'text', class: 'form-control', required: true, autocomplete: 'off',
                maxlength: 26, pattern: '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}' });
            const submit = node('button', { type: 'submit', class: buttonClass }, labels.find);
            const result = node('div', { tabindex: '-1', role: 'status', class: 'text-break' });
            const form = node('form', {}, node('label', { class: 'form-label' }, labels.reference, input), submit, result);
            let generation = 0;
            input.addEventListener('input', () => {
                ++generation;
                result.replaceChildren();
                submit.disabled = false;
            });
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (submit.disabled || !form.isConnected) return;
                const reference = input.value.toUpperCase();
                const current = ++generation;
                const active = () => form.isConnected && details.open && generation === current && input.value.toUpperCase() === reference;
                submit.disabled = true;
                result.textContent = labels.checking;
                try {
                    const receipt = await read(reference);
                    if (!active()) return;
                    result.replaceChildren(node('h3', {}, labels.confirmed), node('p', {}, reference),
                        node('p', {}, labels.original + ' · ' + receipt.program_code + ' / ' + receipt.entry_term_code),
                        node('p', {}, labels.recorded + ' · ' + new Date(receipt.recorded_at).toLocaleString()));
                    if (openApplication) {
                        const open = node('button', { type: 'button', class: buttonClass, onclick: async () => {
                            if (!active() || open.disabled) return;
                            open.disabled = true;
                            try { await openApplication(receipt, active); }
                            finally { if (active()) open.disabled = false; }
                        } }, labels.open);
                        result.append(open);
                    }
                } catch (error) {
                    if (!active()) return;
                    if ([401, 403].includes(error.status)) {
                        input.value = '';
                        result.textContent = labels.denied;
                        submit.disabled = false;
                        result.focus();
                    } else result.textContent = labels.unavailable;
                } finally {
                    if (active()) { submit.disabled = false; result.focus(); }
                }
            });
            const details = node('details', {}, node('summary', { class: 'fw-semibold' }, labels.find), form);
            details.addEventListener('toggle', () => {
                if (details.open) return;
                ++generation;
                result.replaceChildren();
                input.value = '';
                submit.disabled = false;
            });
            return details;
        }
        return { finder, recovery: (reference, form, program, term) => ({
            labels, reference, check: answers => read(reference(), {
                form_id: form, program_id: program, entry_term_id: term, answers,
            }),
        }) };
    };

    // One transient review/submit flow for portal applicants and staff-assisted intake.
    window.createApplicationIntake = ({ fields, layout = [], submit, complete, run, recheckFee, recovery, onLockChange, onDenied,
        primaryClass = 'btn btn-primary', secondaryClass = 'btn btn-outline-secondary' }) => {
        const instance = window.createApplicationForm({ fields, layout });
        const root = node('div', { class: 'application-intake' });
        const editor = instance.form;
        const title = node('h3', { tabindex: '-1', class: 'application-review-title' }, 'Review your answers');
        const values = node('div');
        const stepAnswers = node('li', { 'aria-current': 'step' }, node('span', { 'aria-hidden': 'true' }, '1'), 'Your answers');
        const stepReview = node('li', {}, node('span', { 'aria-hidden': 'true' }, '2'), 'Review & submit');
        const steps = node('ol', { class: 'application-steps', 'aria-label': 'Application steps' }, stepAnswers, stepReview);
        const review = node('section', { hidden: true, class: 'application-review' }, title,
            node('p', { class: 'form-text' }, 'Check your answers before submitting. You can go back and edit them.'), values);
        let snapshot = null, pending = false, finished = false, mismatch = false;
        function edit(focus = true) {
            if (pending || finished) return;
            snapshot = null; values.replaceChildren(); review.hidden = true; editor.removeAttribute('hidden');
            stepReview.removeAttribute('aria-current'); stepAnswers.setAttribute('aria-current', 'step');
            if (focus) editor.querySelector('input:not(:disabled), select:not(:disabled), textarea:not(:disabled), button')?.focus();
        }
        const back = node('button', { type: 'button', class: secondaryClass, onclick: () => edit() }, 'Edit answers');
        const labels = recovery?.labels;
        const reference = node('p', { class: 'text-break' });
        const status = node('p', { class: 'form-text mb-0', role: 'status', tabindex: '-1' });
        const check = node('button', { type: 'button', class: secondaryClass, hidden: true,
            onclick: () => send(true) }, labels?.check);
        const confirm = node('button', { type: 'button', class: primaryClass,
            onclick: () => send(false) }, 'Submit application');
        function send(checking) {
            if (pending || finished || !snapshot || !root.isConnected || (mismatch && !checking)) return;
            const action = checking ? check : confirm;
            pending = true;
            root.setAttribute('data-private-confirmation-pending', '');
            onLockChange?.(true);
            confirm.disabled = check.disabled = back.disabled = true;
            action.setAttribute('aria-busy', 'true');
            status.textContent = checking ? labels.checking : 'Submitting your application…';
            run(async () => {
                let result;
                try {
                    result = checking ? await recovery.check(snapshot) : await submit(snapshot);
                    if (!root.isConnected) return;
                    if (!checking && recovery && (!referenceId(result?.id) || result.status !== 'submitted'
                        || result.submission_id !== recovery.reference())) throw new Error(labels.uncertain);
                    finished = true; snapshot = null; instance.reset(); root.replaceChildren();
                } catch (error) {
                    if (!root.isConnected) return;
                    if (recovery && [401, 403].includes(error.status)) {
                        finished = true; snapshot = null; instance.reset();
                        root.replaceChildren(status); status.textContent = labels.denied; status.focus();
                        onDenied?.();
                        return;
                    }
                    if (recovery && (checking || !error.status || error.status >= 500)) {
                        mismatch ||= checking && [409, 422].includes(error.status);
                        check.hidden = false;
                        confirm.hidden = mismatch;
                        confirm.textContent = labels.retry;
                        status.textContent = mismatch ? labels.different : checking ? labels.unavailable : labels.uncertain;
                        status.focus();
                        return;
                    }
                    if (error.status === 422 && check.hidden) {
                        pending = false; edit(false);
                        if (recheckFee && error.fields?.some(field => field.field === 'fee')) {
                            root.removeAttribute('data-private-confirmation-pending');
                            onLockChange?.(false, false);
                            await recheckFee();
                            return;
                        }
                        if (instance.showErrors(error.fields)) return;
                    }
                    status.textContent = '';
                    throw error;
                } finally {
                    pending = false; confirm.disabled = check.disabled = false; back.disabled = !check.hidden;
                    root.removeAttribute('data-private-confirmation-pending');
                    if (root.isConnected) onLockChange?.(!finished && !check.hidden, finished);
                    action.removeAttribute('aria-busy');
                    if (review.hidden) status.textContent = '';
                }
                await complete(result);
            });
        }
        review.append(reference, node('div', { class: 'application-review-actions' }, back, check, confirm), status);
        editor.appendChild(node('p', { class: 'form-text' },
            'Required questions are marked with an asterisk. Your answers stay in this page until you submit. Keep this page open while editing.'));
        editor.appendChild(node('button', { type: 'submit', class: primaryClass }, 'Review answers'));
        editor.addEventListener('submit', event => {
            event.preventDefault();
            if (pending || finished || review.hidden === false || !instance.reportValidity()) return;
            snapshot = instance.answers();
            if (recovery?.reference()) reference.textContent = labels.reference + ' · ' + recovery.reference() + '. ' + labels.hint;
            values.replaceChildren(window.createApplicationAnswerReview({ fields: instance.visibleFields(), layout, answers: snapshot }));
            editor.setAttribute('hidden', ''); review.hidden = false;
            stepAnswers.removeAttribute('aria-current'); stepReview.setAttribute('aria-current', 'step'); title.focus();
        });
        root.append(steps, editor, review);
        return root;
    };
})();
