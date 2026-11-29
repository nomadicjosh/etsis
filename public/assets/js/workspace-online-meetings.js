/* Private provider setup and reviewed section policies. Credentials remain in this form's memory only. */
window.createOnlineMeetings = ({ node, request, task, openDrawer, icon, can, labels: t }) => {
    const base = '/sis/online-meetings/';
    let serial = 0;
    const card = (...children) => node('section', { class: 'bg-white border rounded-3 p-3 p-lg-4 mb-3' }, ...children);
    const button = (text, run, glyph = 'arrow-right') => node('button', {
        type: 'button', class: 'btn btn-outline-primary d-inline-flex align-items-center gap-2',
        onclick: event => task(run, event.currentTarget),
    }, icon(glyph), node('span', {}, text));
    function field(form, name, label, attributes = {}, help = '') {
        const input = node('input', { id: `online-${++serial}`, name, class: 'form-control', ...attributes });
        const block = node('div', { class: 'mb-3' }, node('label', { class: 'form-label', for: input.id }, label), input);
        if (help) {
            const id = `${input.id}-help`;
            input.setAttribute('aria-describedby', id);
            block.append(node('p', { id, class: 'form-text' }, help));
        }
        form.append(block);
        return input;
    }
    function select(form, name, label, choices, value) {
        const input = node('select', { id: `online-${++serial}`, name, class: 'form-select', required: true },
            ...choices.map(([id, text]) => node('option', { value: id }, text)));
        input.value = value;
        form.append(node('div', { class: 'mb-3' }, node('label', { class: 'form-label', for: input.id }, label), input));
        return input;
    }
    function check(form, name, label, checked = false) {
        const input = node('input', { id: `online-${++serial}`, name, type: 'checkbox', class: 'form-check-input', checked });
        form.append(node('div', { class: 'form-check mb-3' }, input,
            node('label', { class: 'form-check-label', for: input.id }, label)));
        return input;
    }
    function submit(form, text, run) {
        const save = node('button', { type: 'submit', class: 'btn btn-primary d-inline-flex align-items-center gap-2' }, icon('check2'), text);
        form.append(save);
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (form.reportValidity()) task(run, save);
        });
    }
    async function connections(back = null) {
        const result = await request(`${base}connections/`);
        const body = openDrawer(t.connections, t.title, { record: null });
        if (back) body.append(button(t.back, back, 'arrow-left'));
        body.append(card(node('h2', { class: 'h5' }, t.connections), node('p', {}, t.connection_intro),
            node('p', { class: 'form-text mb-0' }, t.credential_help)));
        for (const c of result.items) body.append(card(node('h3', { class: 'h6' }, c.label),
            node('p', {}, `${t[c.provider]} · ${t[c.enabled ? 'enabled' : 'disabled']}`),
            button(t.edit, () => edit(c, () => connections(back)), 'pencil-square')));
        if (!result.items.length) body.append(node('p', { class: 'text-secondary' }, t.no_connections));
        if (result.items.length < 8) body.append(button(t.add, () => edit(null, () => connections(back)), 'plus-circle'));
    }
    async function edit(c, back) {
        const latest = await request(`${base}connections/`);
        const body = openDrawer(c ? t.edit : t.add, t.connections, { record: null });
        body.append(button(t.back_connections, back, 'arrow-left'));
        const form = node('form', { autocomplete: 'off' });
        const fields = card(node('h2', { class: 'h5' }, c ? c.label : t.add));
        form.append(fields);
        const label = field(fields, 'label', t.label, { required: true, maxlength: 80, value: c?.label || '' });
        const provider = select(fields, 'provider', t.provider, [['zoom', t.zoom], ['google', t.google], ['bbb', t.bbb]], c?.provider || 'zoom');
        provider.disabled = !!c;
        const enabled = check(fields, 'enabled', t.enable, c?.enabled || false);
        const before = field(fields, 'join_before_minutes', t.join_before, { type: 'number', required: true, min: 0, max: 120, step: 1, value: c?.join_before_minutes ?? 15 });
        const secrets = node('div'); fields.append(secrets);
        const inputs = {};
        function credentials() {
            secrets.replaceChildren(node('p', { class: 'form-text' }, t.credential_help));
            Object.keys(inputs).forEach(key => delete inputs[key]);
            if (provider.value === 'zoom') {
                secrets.append(node('p', {}, t.zoom_help));
                for (const key of ['account_id', 'client_id', 'client_secret']) inputs[key] = field(secrets, key, t[key],
                    { type: 'password', autocomplete: 'new-password', maxlength: key === 'client_secret' ? 512 : 128, required: !c, spellcheck: false });
            } else if (provider.value === 'bbb') {
                secrets.append(node('p', {}, t.bbb_help));
                inputs.server_url = field(secrets, 'server_url', t.server_url,
                    { type: 'url', required: true, maxlength: 240, value: c?.server_url || '', autocomplete: 'off' });
                inputs.server_address = field(secrets, 'server_address', t.server_address,
                    { required: true, maxlength: 45, value: c?.server_address || '', autocomplete: 'off' }, t.server_address_help);
                inputs.shared_secret = field(secrets, 'shared_secret', t.shared_secret,
                    { type: 'password', required: !c, maxlength: 512, autocomplete: 'new-password' });
                inputs.prepare_before_minutes = field(secrets, 'prepare_before_minutes', t.prepare_before,
                    { type: 'number', required: true, min: Math.max(15, Number(before.value)), max: 1440, step: 1,
                        value: c?.prepare_before_minutes ?? 60 }, t.prepare_help);
            } else {
                secrets.append(node('p', {}, t.google_help));
                inputs.workspace_domain = field(secrets, 'workspace_domain', t.workspace_domain,
                    { required: true, maxlength: 191, value: c?.workspace_domain || '', autocomplete: 'off', autocapitalize: 'none' });
                inputs.service_account = field(secrets, 'service_account', t.service_account,
                    { type: 'file', accept: '.json,application/json', required: !c }, t.file_help);
            }
        }
        provider.addEventListener('change', credentials); credentials();
        before.addEventListener('input', () => { if (inputs.prepare_before_minutes) inputs.prepare_before_minutes.min = Math.max(15, Number(before.value)); });
        const reason = field(fields, 'reason', t.reason, { required: true, maxlength: 500 });
        submit(form, t.save, async () => {
            const input = {};
            for (const [key, control] of Object.entries(inputs)) {
                if (key !== 'service_account') input[key] = control.value;
                else if (control.files[0]) {
                    if (control.files[0].size > 16384) throw new Error(t.file_help);
                    input.service_account_json = await control.files[0].text();
                }
            }
            await request(`${base}connections/`, 'POST', { id: c?.id || null, version: c?.version || 0,
                operation_id: latest.operation_id, provider: provider.value, label: label.value, enabled: enabled.checked,
                join_before_minutes: before.value, reason: reason.value, ...input });
            Object.values(inputs).forEach(control => { control.value = ''; });
            if (form.isConnected) await back();
        });
        body.append(form);
    }
    async function hosts(person, back, selected = '') {
        const path = `/sis/people/${encodeURIComponent(person)}/online-meeting-hosts/`;
        const [context, available] = await Promise.all([request(path), request(`${base}connections/`)]);
        const body = openDrawer(t.host_links, context.name, { record: null });
        if (back) body.append(button(t.back_record, back, 'arrow-left'));
        body.append(card(node('h2', { class: 'h5' }, context.name), node('p', {}, t.hosts_intro)));
        if (!context.linked_account) { body.append(node('p', { class: 'alert alert-info' }, t.no_person_account)); return; }
        const editable = available.items.filter(c => c.provider !== 'bbb');
        if (available.items.some(c => c.provider === 'bbb')) body.append(card(node('p', { class: 'mb-0' }, t.bbb_identity)));
        if (!editable.length) return;
        const form = node('form'), fields = card(node('h3', { class: 'h6' }, t.host_links)); form.append(fields);
        const connection = select(fields, 'connection_id', t.connection,
            [['', t.choose], ...editable.map(c => [c.id, `${c.label} · ${t[c.provider]}`])], selected);
        const host = field(fields, 'host', t.host, { required: true, maxlength: 191, autocomplete: 'off', spellcheck: false }, t.host_help);
        const enabled = check(fields, 'enabled', t.host_enabled);
        const reason = field(fields, 'reason', t.reason, { required: true, maxlength: 500 });
        let version = 0, revision = 0;
        const captured = node('div');
        const update = () => {
            const link = context.items.find(item => item.connection_id === connection.value);
            version = link?.version || 0; host.value = link?.host || ''; enabled.checked = link?.enabled || false;
        };
        connection.addEventListener('change', update); update();
        form.addEventListener('input', () => { revision++; captured.replaceChildren(); });
        form.addEventListener('change', () => { revision++; captured.replaceChildren(); });
        submit(form, t.review, async () => {
            const generation = revision;
            const review = await request(`${path}review/`, 'POST', { version, connection_id: connection.value,
                host: host.value, enabled: enabled.checked, reason: reason.value });
            if (!form.isConnected || revision !== generation) return;
            captured.replaceChildren(card(node('h3', { class: 'h6' }, t.reviewed),
                node('p', {}, `${review.connection} · ${review.host}`), node('p', {}, review.reason),
                button(t.confirm, async () => {
                    await request(`${path}confirm/`, 'POST', { review_token: review.review_token });
                    if (form.isConnected) await hosts(person, back, connection.value);
                }, 'check2')));
        });
        body.append(form, captured);
    }
    async function section(id, back, after = null, pages = [], selected = null) {
        const [result, available] = await Promise.all([request(`${base}sections/${encodeURIComponent(id)}/${after ? `?after=${encodeURIComponent(after)}` : ''}`), request(`${base}connections/`)]);
        const body = openDrawer(t.title, result.section.section_code, { record: null });
        if (back) body.append(button(t.back_record, back, 'arrow-left'));
        body.append(card(node('h2', { class: 'h5' }, result.section.section_code),
            node('p', {}, `${t.faculty}: ${result.faculty_name || t.unavailable}`), node('p', {}, t.section_help),
            button(t.connections, () => connections(() => section(id, back)), 'gear')));
        const form = node('form'), fields = card(node('h3', { class: 'h6' }, t.policy)); form.append(fields);
        const p = result.policy;
        const enabled = check(fields, 'enabled', t.automatic, p?.enabled || false);
        const connection = select(fields, 'connection_id', t.connection,
            [['', t.choose], ...available.items.map(c => [c.id, `${c.label} · ${t[c.provider]} · ${t[c.enabled ? 'enabled' : 'disabled']}`])], selected || p?.connection_id || '');
        const host = node('p', { class: 'form-text text-break', role: 'status' });
        fields.append(node('h4', { class: 'h6' }, t.faculty_host), host);
        const updateHost = () => {
            const link = result.faculty_hosts?.items.find(item => item.connection_id === connection.value);
            host.textContent = link ? `${link.host_label} · ${link.mode === 'sis' ? t.bbb_identity_short : link.host}` : t.no_host_link;
        };
        connection.addEventListener('change', updateHost); updateHost();
        if (can?.('sis:person:manage') && result.faculty_hosts?.person_id)
            fields.append(button(t.manage_hosts, () => hosts(result.faculty_hosts.person_id, () => section(id, back, after, pages, connection.value)), 'person-badge'));

        const reason = field(fields, 'reason', t.reason, { required: true, maxlength: 500 });
        const captured = node('div');
        let revision = 0;
        form.addEventListener('input', () => { revision++; captured.replaceChildren(); });
        form.addEventListener('change', () => { revision++; captured.replaceChildren(); });
        submit(form, t.review, async () => {
            const generation = revision;
            const review = await request(`${base}sections/${id}/review/`, 'POST', { version: result.version,
                enabled: enabled.checked, connection_id: connection.value, reason: reason.value });
            if (!form.isConnected || revision !== generation) return;
            captured.replaceChildren(card(node('h3', { class: 'h6' }, t.reviewed), node('p', {}, `${review.connection} · ${review.host}`),
                node('p', {}, review.reason), button(t.confirm, async () => {
                    await request(`${base}sections/${id}/confirm/`, 'POST', { review_token: review.review_token });
                    if (form.isConnected) await section(id, back);
                }, 'check2')));
        });
        body.append(form, captured, node('div', { class: 'd-flex flex-wrap gap-2 justify-content-between align-items-center mt-4 mb-3' },
            node('h3', { class: 'h5 mb-0' }, t.meetings),
            button(t.refresh, () => section(id, back, after, pages), 'arrow-clockwise')));
        if (!result.items.length) body.append(node('p', { class: 'text-secondary' }, t.empty));
        for (const job of result.items) {
            const c = available.items.find(c => c.id === job.connection_id);
            const connectionLabel = c ? `${c.label} · ${t[c.provider]}` : t.unavailable;
            const item = card(node('h4', { class: 'h6' }, new Date(job.starts_at).toLocaleString()),
                node('p', { class: 'small text-secondary' }, `${connectionLabel} · ${job.host_label || t.unavailable}`),
                node('p', { role: 'status' }, t[`state_${job.state}`] || t.unavailable));
            if (job.failure) item.append(node('p', { class: 'small' }, t.failure_help));
            if (job.can_retry || job.can_resolve) item.append(button(t.reconcile, () => reconcile({ ...job, connection_label: connectionLabel }, () => section(id, back, after, pages)), 'arrow-repeat'));
            body.append(item);
        }
        const nav = node('nav', { class: 'd-flex flex-wrap gap-2', 'aria-label': t.pages });
        if (pages.length) nav.append(button(t.previous, () => section(id, back, pages.at(-1), pages.slice(0, -1)), 'arrow-left'));
        if (result.next_after) nav.append(button(t.next, () => section(id, back, result.next_after, [...pages, after]), 'arrow-right'));
        body.append(nav);
    }
    function reconcile(job, back) {
        const body = openDrawer(t.reconcile, t.title, { record: null });
        body.append(button(t.back_meetings, back, 'arrow-left'), card(node('h2', { class: 'h5' }, t.reconcile),
            node('p', {}, t.reconcile_help),
            node('p', { class: 'text-break' }, `${job.connection_label} · ${job.host_label || t.unavailable}`),
            node('p', { class: 'text-break' }, job.topic),
            node('p', { class: 'text-break' }, job.reference || job.expected_reference || t.no_reference)));
        const form = node('form'), fields = card(); form.append(fields);
        const choices = [];
        if (job.can_resolve) choices.push(['adopt', t.adopt]);
        if (job.can_retry) choices.push(['retry', t.retry]);
        if (job.state === 'uncertain') choices.push(['absent', t.absent]);
        const action = select(fields, 'action', t.action, choices, choices[0]?.[0]);
        const reference = field(fields, 'reference', t.reference, { maxlength: 1250, value: job.reference || job.expected_reference || '', autocomplete: 'off' });
        const attest = check(fields, 'attest', t.attest);
        const reason = field(fields, 'reason', t.reason, { required: true, maxlength: 500 });
        const captured = node('div');
        let revision = 0;
        form.addEventListener('input', () => { revision++; captured.replaceChildren(); });
        form.addEventListener('change', () => { revision++; captured.replaceChildren(); });
        submit(form, t.review, async () => {
            const generation = revision;
            const review = await request(`${base}jobs/${job.id}/review/`, 'POST', { version: job.version, action: action.value,
                reference: reference.value, attest: attest.checked, reason: reason.value });
            if (!form.isConnected || revision !== generation) return;
            captured.replaceChildren(card(node('h3', { class: 'h6' }, t.reviewed), node('p', {}, t[review.action]),
                node('p', {}, review.reason), button(t.confirm, async () => {
                    await request(`${base}jobs/${job.id}/confirm/`, 'POST', { review_token: review.review_token });
                    if (form.isConnected) await back();
                }, 'check2')));
        });
        body.append(form, captured);
    }
    return { connections, section, hosts };
};
