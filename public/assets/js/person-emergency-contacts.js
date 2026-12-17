/* Shared person-contact editor. Private values stay in the current form only. */
(() => {
    'use strict';
    let sequence = 0;
    const openings = new WeakMap();
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const keys = { name: 191, relationship: 80, phone: 60, email: 191 };
    const validList = (record, minimum = 0) => Number.isSafeInteger(record?.version) && record.version >= minimum
        && Array.isArray(record.contacts) && record.contacts.length <= 5 && record.contacts.every(contact =>
            contact && Object.entries(keys).every(([key, max]) => typeof contact[key] === 'string'
                && Array.from(contact[key]).length <= max) && contact.name.trim() && contact.phone.trim());
    window.createPersonEmergencyContacts = ({ node, request, task, notify, labels: L, receipts }) => ({
        async open(container, endpoint) {
            if (!window.privateWorkflowActive(container)) return;
            const ticket = {};
            openings.set(container, ticket);
            const live = () => openings.get(container) === ticket && window.privateWorkflowActive(container);
            const verify = (record, minimum = 0) => {
                if (!id(receipts?.person) || record?.person_id !== receipts.person || !validList(record, minimum)) {
                    throw Object.assign(new Error(), { status: 403 });
                }
                return record;
            };
            const readStatus = node('p', { role: 'status', tabindex: '-1' }, L.loading);
            container.replaceChildren(readStatus);
            readStatus.focus();
            const control = (label, run) => node('button', { type: 'button', class: 'btn btn-outline-primary text-wrap',
                onclick: event => { if (live() && event.currentTarget.isConnected) return run(); },
            }, label);
            let record;
            try {
                record = verify(await request(endpoint));
                if (!live()) return;
            } catch (error) {
                if (!live()) return;
                const denied = [401, 403, 404].includes(error.status);
                readStatus.setAttribute('role', 'alert'); readStatus.textContent = denied ? L.denied : L.load_failed;
                if (!denied) container.append(control(L.retry, () => this.open(container, endpoint)));
                readStatus.focus();
                return;
            }
            let contacts = record.contacts.map(contact => ({ ...contact }));
            const form = node('form', { class: 'record-form' });
            const list = node('div', { 'data-emergency-list': '' });
            const status = node('p', { class: 'form-text', role: 'status', 'aria-live': 'polite' });
            const add = node('button', { type: 'button', class: 'btn btn-outline-primary' }, 'Add emergency contact');
            const save = node('button', { type: 'submit', class: 'btn btn-primary' }, 'Save emergency contacts');
            const comparison = node('section', { class: 'mt-3 text-break', hidden: true });
            let conflict = false, comparing = false;
            const writer = window.createPrivateProfileAction({
                root: form, request, task, status,
                onConflict: () => showConflict(),
            });
            const read = () => [...list.querySelectorAll('fieldset')].map(card => Object.fromEntries(
                ['name', 'relationship', 'phone', 'email'].map(key => [key, card.querySelector(`[data-field="${key}"]`).value]),
            ));
            const draw = (focus = null) => {
                list.replaceChildren();
                contacts.forEach((contact, index) => {
                    const card = node('fieldset', { class: 'border rounded p-3 mb-3' },
                        node('legend', { class: 'h6' }, `Contact ${index + 1}`));
                    for (const [key, label, type, maximum, required] of [
                        ['name', 'Name', 'text', 191, true],
                        ['relationship', 'Relationship', 'text', 80, false],
                        ['phone', 'Phone number', 'tel', 60, true],
                        ['email', 'Email address', 'email', 191, false],
                    ]) {
                        const id = `emergency-field-${++sequence}`;
                        const input = node('input', { id, type, class: 'form-control', required, maxlength: maximum,
                            autocomplete: 'off', name: `contacts.${index}.${key}`, 'data-field': key, value: contact[key] || '' });
                        card.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input));
                    }
                    const actions = node('div', { class: 'd-flex flex-wrap gap-2' });
                    for (const [label, offset] of [['Move earlier', -1], ['Move later', 1]]) {
                        actions.append(node('button', { type: 'button', class: 'btn btn-sm btn-outline-secondary',
                            disabled: index + offset < 0 || index + offset >= contacts.length,
                            'aria-label': `${label}: contact ${index + 1}`, onclick: () => {
                                contacts = read();
                                [contacts[index], contacts[index + offset]] = [contacts[index + offset], contacts[index]];
                                draw(index + offset);
                            } }, label));
                    }
                    actions.append(node('button', { type: 'button', class: 'btn btn-sm btn-outline-danger',
                        'aria-label': `Remove contact ${index + 1}`, onclick: () => {
                            contacts = read(); contacts.splice(index, 1); draw(Math.min(index, contacts.length - 1));
                        } }, 'Remove'));
                    card.append(actions); list.append(card);
                });
                if (!contacts.length) list.append(node('p', { class: 'form-text' }, 'No emergency contacts provided.'));
                add.disabled = contacts.length >= 5;
                if (!conflict) {
                    status.setAttribute('role', 'status');
                    status.textContent = `${contacts.length} of 5 emergency contacts`;
                }
                if (focus !== null) {
                    const input = list.querySelectorAll('fieldset')[focus]?.querySelector('input');
                    (input || add).focus();
                }
            };
            function showConflict() {
                conflict = true; save.disabled = true; comparison.hidden = false;
                const feedback = node('p', { role: 'status', tabindex: '-1' }, L.compare_help);
                const refresh = control(L.compare, async () => {
                    if (comparing || !conflict) return;
                    comparing = true; refresh.disabled = true;
                    const locked = new Map([...form.querySelectorAll('input, button')].map(field => [field, field.disabled]));
                    for (const field of locked.keys()) field.disabled = true;
                    const unlock = () => { for (const [field, disabled] of locked) field.disabled = disabled; };
                    feedback.setAttribute('role', 'status'); feedback.textContent = L.loading; feedback.focus();
                    try {
                        const current = await request(endpoint);
                        if (!live() || !form.contains(feedback)) return;
                        verify(current, record.version);
                        const keep = draft => {
                            if (!conflict || comparing || !form.contains(feedback)) return;
                            contacts = draft ? read() : current.contacts.map(contact => ({ ...contact }));
                            record = current;
                            unlock(); conflict = false; save.disabled = false;
                            comparison.replaceChildren(); comparison.hidden = true;
                            draw(); save.focus();
                        };
                        const saved = current.contacts.length ? node('ol', { 'aria-label': L.saved_list },
                            ...current.contacts.map(contact => node('li', {},
                                node('span', { class: 'fw-semibold' }, contact.name),
                                node('span', { class: 'd-block' },
                                    [contact.phone, contact.relationship, contact.email].filter(Boolean).join(' · ')),
                            ))) : node('p', {}, L.saved_empty);
                        feedback.textContent = L.compare_ready;
                        comparison.replaceChildren(feedback, saved, node('div', { class: 'd-flex flex-wrap gap-2' },
                            control(L.keep, () => keep(true)), control(L.use_saved, () => keep(false))));
                        feedback.focus();
                    } catch (error) {
                        if (!live() || !form.contains(feedback)) return;
                        feedback.setAttribute('role', 'alert');
                        if ([401, 403, 404].includes(error.status)) {
                            feedback.textContent = L.denied; container.replaceChildren(feedback);
                        } else {
                            unlock(); refresh.disabled = false; feedback.textContent = L.compare_failed;
                        }
                        feedback.focus();
                    } finally { comparing = false; }
                });
                comparison.replaceChildren(feedback, refresh);
            }
            add.addEventListener('click', () => {
                contacts = read();
                if (contacts.length >= 5) return;
                contacts.push({ name: '', relationship: '', phone: '', email: '' });
                draw(contacts.length - 1);
            });
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (conflict || !form.reportValidity()) return;
                writer.submit({ contacts: read(), version: record.version }, save, async (original, checking) => {
                    if (!checking) await request(endpoint, 'POST', original);
                    try {
                        return verify(await request(endpoint), original.version + (checking ? 1 : 0));
                    } catch (error) {
                        if (![401, 403, 404].includes(error.status)) throw Object.assign(new Error(), { status: 503 });
                        throw error;
                    }
                }, saved => {
                    if (!window.privateWorkflowActive(form)) return;
                    record = saved;
                    contacts = record.contacts.map(contact => ({ ...contact })); draw();
                    notify('Emergency contacts saved.');
                });
            });
            form.append(node('p', { class: 'form-text' },
                'Add up to five people your institution may contact in an emergency. Name and phone are required; relationship and email are optional. Put your first contact at the top.'),
                list, status, node('div', { class: 'd-flex flex-wrap gap-2' }, add, save), comparison);
            if (receipts) writer.attachReceipts(receipts, 'emergency', () => record.version);
            container.replaceChildren(form); draw();
            (list.querySelector('input') || add).focus();
        },
    });
})();
