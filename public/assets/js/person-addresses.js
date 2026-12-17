/* One owner/staff address editor. Private values stay in the current form. */
(() => {
    'use strict';
    let sequence = 0;
    const openings = new WeakMap();
    const keys = ['purpose', 'lines', 'locality', 'region', 'postal_code', 'country_code', 'valid_from', 'valid_until'];
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const validBook = (record, version = 0) => Number.isSafeInteger(record?.version) && record.version >= version
        && Array.isArray(record.addresses) && record.addresses.length <= 10
        && record.addresses.every(row => id(row?.id) && keys.every(key =>
            key === 'valid_until' && row[key] === null || typeof row[key] === 'string' && row[key].length <= 1000)
            && Object.hasOwn(record.purposes ?? {}, row.purpose) && Object.hasOwn(record.countries ?? {}, row.country_code))
        && Array.isArray(record.new_ids) && record.new_ids.length <= 10 && record.new_ids.every(id)
        && new Set([...record.addresses.map(row => row.id), ...record.new_ids]).size === record.addresses.length + record.new_ids.length
        && record.purposes && record.countries && typeof record.today === 'string'
        && typeof record.mailing_managed === 'boolean' && typeof record.earlier_mailing_address === 'string'
        && typeof record.mailing_address === 'string';
    const same = (a, b) => !a || !b ? a === b : keys.every(key => (a[key] ?? '') === (b[key] ?? ''));
    function reconcile(before, draft, saved) {
        const ids = new Set([...saved, ...draft, ...before].map(row => row.id));
        const addresses = [], conflicts = [];
        for (const id of ids) {
            const old = before.find(row => row.id === id);
            const local = draft.find(row => row.id === id);
            const server = saved.find(row => row.id === id);
            if (same(local, old) || same(local, server)) {
                if (server) addresses.push(server);
            } else if (same(server, old)) {
                if (local) addresses.push(local);
            } else {
                conflicts.push({ local, server, old });
                if (server) addresses.push(server);
            }
        }
        return { addresses, conflicts };
    }
    window.createPersonAddresses = ({ node, request, task, notify, labels: L, receipts }) => ({
        async open(container, endpoint, afterSave = () => {}) {
            if (!window.privateWorkflowActive(container)) return;
            const ticket = {};
            openings.set(container, ticket);
            const live = () => openings.get(container) === ticket && window.privateWorkflowActive(container);
            const verify = (record, minimum = 0) => {
                if (!id(receipts?.person) || record?.person_id !== receipts.person || !validBook(record, minimum)) {
                    throw Object.assign(new Error(), { status: 403 });
                }
                return record;
            };
            const control = (label, run) => node('button', { type: 'button', class: 'btn btn-outline-primary text-wrap',
                onclick: event => { if (live() && event.currentTarget.isConnected) return run(); },
            }, label);
            const feedback = node('p', { role: 'status', tabindex: '-1' }, L.loading);
            container.replaceChildren(feedback); feedback.focus();
            let record;
            try {
                record = verify(await request(endpoint));
                if (!live()) return;
            } catch (error) {
                if (!live()) return;
                const denied = [401, 403, 404].includes(error.status);
                feedback.setAttribute('role', 'alert'); feedback.textContent = denied ? L.denied : L.read_failed;
                if (!denied) container.append(control(L.retry, () => this.open(container, endpoint, afterSave)));
                feedback.focus(); return;
            }
            let addresses = record.addresses.map(address => ({ ...address }));
            let available = [...record.new_ids];
            const form = node('form', { class: 'record-form' });
            const list = node('div', { 'data-address-list': '' });
            const status = node('p', { class: 'form-text', role: 'status' });
            const add = node('button', { type: 'button', class: 'btn btn-outline-primary' }, 'Add address');
            const save = node('button', { type: 'submit', class: 'btn btn-primary' }, 'Save addresses');
            const comparison = node('section', { class: 'mt-3 text-break', hidden: true });
            let conflict = false, comparing = false;
            const writer = window.createPrivateProfileAction({ root: form, request, task, status, onConflict: showConflict });
            const read = () => [...list.querySelectorAll('fieldset')].map(card => ({ id: card.dataset.addressId,
                ...Object.fromEntries(keys.map(key => [key, card.querySelector(`[data-field="${key}"]`).value])) }));
            const earlier = node('div', { class: 'alert alert-info', hidden: !record.earlier_mailing_address });
            const earlierText = node('p', { class: 'private-text mb-1' }, record.earlier_mailing_address);
            earlier.append(node('strong', {}, 'Earlier mailing text'),
                earlierText,
                node('p', { class: 'mb-0' }, 'Adding your first dated mailing address stops using this text. Include an entry covering today if it should still apply. Dates are not inferred from earlier text.'));
            const draw = (focus = null) => {
                list.replaceChildren();
                addresses.forEach((address, index) => {
                    const card = node('fieldset', { class: 'border rounded p-3 mb-3', 'data-address-id': address.id },
                        node('legend', { class: 'h6' }, `Address ${index + 1}`));
                    for (const [key, label, type, maximum, required] of [
                        ['purpose', 'Purpose', 'select', 0, true],
                        ['lines', 'Street or postal address', 'textarea', 500, true],
                        ['locality', 'City or locality', 'text', 120, false],
                        ['region', 'State, province or region', 'text', 120, false],
                        ['postal_code', 'Postal code', 'text', 32, false],
                        ['country_code', 'Country', 'select', 0, true],
                        ['valid_from', 'From date', 'date', 0, true],
                        ['valid_until', 'Through date', 'date', 0, false],
                    ]) {
                        const id = `address-field-${++sequence}`;
                        const input = node(type === 'select' ? 'select' : type === 'textarea' ? 'textarea' : 'input',
                            { id, type: type === 'select' || type === 'textarea' ? null : type,
                                class: type === 'select' ? 'form-select' : 'form-control', required,
                                name: `addresses.${index}.${key}`, 'data-field': key, autocomplete: 'off' });
                        if (maximum) input.maxLength = maximum;
                        if (type === 'select') {
                            input.append(node('option', { value: '' }, 'Choose…'));
                            for (const [value, text] of Object.entries(key === 'purpose' ? record.purposes : record.countries)) {
                                input.append(node('option', { value }, text));
                            }
                        }
                        input.value = address[key] || '';
                        card.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input));
                        if (key === 'valid_until') {
                            const help = node('p', { id: `${id}-help`, class: 'form-text' },
                                'The through date is the last day this address applies. Leave it blank for no scheduled end. Dates for the same purpose cannot overlap.');
                            input.setAttribute('aria-describedby', help.id); card.append(help);
                        }
                    }
                    if (record.earlier_mailing_address && !record.mailing_managed) {
                        card.append(node('button', { type: 'button', class: 'btn btn-sm btn-link', onclick: () => {
                            card.querySelector('[data-field="lines"]').value = record.earlier_mailing_address;
                            card.querySelector('[data-field="lines"]').focus();
                        } }, 'Use earlier mailing text'));
                    }
                    card.append(node('button', { type: 'button', class: 'btn btn-sm btn-outline-danger',
                        'aria-label': `Remove address ${index + 1}`, onclick: () => {
                            addresses = read(); addresses.splice(index, 1); draw(Math.min(index, addresses.length - 1));
                        } }, 'Remove'));
                    list.append(card);
                });
                if (!addresses.length) list.append(node('p', { class: 'form-text' }, 'No dated addresses provided.'));
                add.disabled = addresses.length >= 10 || !available.length;
                if (!conflict) {
                    status.setAttribute('role', 'status');
                    status.textContent = `${addresses.length} of 10 dated addresses`;
                }
                if (focus !== null) (list.querySelectorAll('fieldset')[focus]?.querySelector('select') || add).focus();
            };
            function adoptRecord(current, entries = current.addresses) {
                record = current;
                addresses = entries.map(row => ({ ...row }));
                const occupied = new Set([...record.addresses, ...addresses].map(row => row.id));
                available = current.new_ids.filter(value => !occupied.has(value));
                earlier.hidden = !current.earlier_mailing_address;
                earlierText.textContent = current.earlier_mailing_address;
            }
            function showConflict() {
                conflict = true; save.disabled = true; comparison.hidden = false;
                const message = node('p', { role: 'status', tabindex: '-1' }, L.compare_help);
                const refresh = control(L.compare, async () => {
                    if (!conflict || comparing) return;
                    comparing = true;
                    const locked = new Map([...form.elements].map(field => [field, field.disabled]));
                    for (const field of locked.keys()) field.disabled = true;
                    const unlock = () => { for (const [field, disabled] of locked) field.disabled = disabled; };
                    message.setAttribute('role', 'status'); message.textContent = L.loading; message.focus();
                    try {
                        const current = await request(endpoint);
                        if (!live() || !form.contains(message)) return;
                        verify(current, record.version);
                        const reviewed = reconcile(record.addresses, read(), current.addresses);
                        const describe = row => row ? node('div', { class: 'mb-2' },
                            node('span', { class: 'fw-semibold' }, current.purposes[row.purpose] || row.purpose),
                            node('span', { class: 'd-block' }, [row.lines, row.locality, row.region,
                                row.postal_code, current.countries[row.country_code] || row.country_code].filter(Boolean).join(' · ')),
                            node('span', { class: 'd-block' }, `${row.valid_from} – ${row.valid_until || L.open_ended}`))
                            : node('p', {}, L.removed);
                        const adopt = async entries => {
                            if (!conflict || comparing || !form.contains(message)) return;
                            unlock(); adoptRecord(current, entries);
                            conflict = false; save.disabled = false;
                            comparison.replaceChildren(); comparison.hidden = true; draw(); save.focus();
                            await afterSave(current);
                        };
                        const editAgain = () => { unlock(); showConflict(); (list.querySelector('select') || add).focus(); };
                        const summary = current.addresses.length ? node('ul', { 'aria-label': L.saved },
                            ...current.addresses.map(row => node('li', {}, describe(row)))) : node('p', {}, L.empty);
                        const clashes = reviewed.conflicts.map(({ local, server, old }) => node('li', {},
                            node('p', { class: 'fw-semibold' }, current.purposes[(old || local || server).purpose]),
                            node('p', {}, L.draft), describe(local), node('p', {}, L.saved_entry), describe(server)));
                        message.textContent = reviewed.conflicts.length ? L.overlap : L.ready;
                        comparison.replaceChildren(message, summary,
                            ...(clashes.length ? [node('ul', { 'aria-label': L.conflicts }, ...clashes)] : []),
                            ...(reviewed.addresses.length > 10 ? [node('p', {}, L.limit)] : []),
                            node('div', { class: 'd-flex flex-wrap gap-2' },
                                ...(reviewed.addresses.length <= 10 ? [
                                    control(reviewed.conflicts.length ? L.keep_nonconflicting : L.keep, () => adopt(reviewed.addresses)),
                                ] : []),
                                control(L.use_saved, () => adopt(current.addresses)), control(L.edit_draft, editAgain)));
                        message.focus();
                    } catch (error) {
                        if (!live() || !form.contains(message)) return;
                        message.setAttribute('role', 'alert');
                        if ([401, 403, 404].includes(error.status)) {
                            message.textContent = L.denied; container.replaceChildren(message);
                        } else {
                            unlock(); message.textContent = L.compare_failed;
                        }
                        message.focus();
                    } finally { comparing = false; }
                });
                comparison.replaceChildren(message, refresh);
            }
            add.addEventListener('click', () => {
                addresses = read();
                if (addresses.length >= 10 || !available.length) return;
                addresses.push({ id: available.shift(), purpose: 'mailing', lines: '', locality: '', region: '',
                    postal_code: '', country_code: '', valid_from: record.today, valid_until: '' });
                draw(addresses.length - 1);
            });
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (conflict || !form.reportValidity()) return;
                const submitted = read();
                writer.submit({ addresses: submitted, version: record.version }, save, async (original, checking) => {
                    if (!checking) await request(endpoint, 'POST', original);
                    try {
                        return verify(await request(endpoint), original.version + (checking ? 1 : 0));
                    } catch (error) {
                        if (![401, 403, 404].includes(error.status)) throw Object.assign(new Error(), { status: 503 });
                        throw error;
                    }
                }, async saved => {
                    if (!window.privateWorkflowActive(form)) return;
                    adoptRecord(saved); draw();
                    await afterSave(saved);
                    notify('Addresses saved.');
                });
            });
            form.append(node('p', { class: 'form-text' },
                'Removing an entry removes it from this address book. Earlier recorded facts remain in protected history.'),
                earlier, list, status, node('div', { class: 'd-flex flex-wrap gap-2' }, add, save), comparison);
            if (receipts) writer.attachReceipts(receipts, 'addresses', () => record.version);
            container.replaceChildren(form); draw();
            (list.querySelector('select') || add).focus();
        },
    });
})();
