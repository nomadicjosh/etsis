/* Private administrative draft state lives only in this page. */
(() => {
    'use strict';
    window.createInstitutionalSsoSettings = function (options) {
        const { node, request, root, labels: l, can } = options;
        if (!root) return { load: async () => {}, leave() {} };
        const status = root.querySelector('#institutional-sso-status');
        const content = root.querySelector('#institutional-sso-content');
        let generation = 0, active = false;
        const cleanups = new Set();
        const permitted = () => can('admin:sso:configure');
        const clear = () => { for (const cleanup of cleanups) cleanup(); cleanups.clear(); content.replaceChildren(); };
        const current = version => active && version === generation && root.isConnected;
        function announce(message, focus = false) {
            status.textContent = message;
            if (focus && !root.hidden) status.focus();
        }
        function denied() { clear(); announce(l.denied, true); }
        function toolbar() {
            return node('button', { type: 'button', class: 'btn btn-outline-primary mb-3', onclick: () => load() }, l.refresh);
        }
        function checkSummary(summary, row, expectedVersion) {
            if (!row || typeof row.id !== 'string' || !/^[0-9A-HJKMNP-TV-Z]{26}$/.test(row.id)
                || !Number.isInteger(expectedVersion) || expectedVersion < 0
                || !summary || summary.provider !== row.provider || summary.id !== row.id || summary.version !== expectedVersion
                || typeof summary.enabled !== 'boolean' || typeof summary.students_enabled !== 'boolean'
                || typeof summary.secret_configured !== 'boolean' || typeof summary.client_id !== 'string'
                || typeof summary.authority !== 'string' || !Array.isArray(summary.email_domains)
                || summary.email_domains.some(domain => typeof domain !== 'string')) throw new Error('Invalid settings response.');
        }
        function card(row, version) {
            const providerName = l[row.provider], prefix = `institutional-sso-${row.provider}`;
            const article = node('article', { class: 'surface p-3 p-lg-4 mb-4', 'aria-labelledby': `${prefix}-heading` });
            article.append(node('h2', { id: `${prefix}-heading`, class: 'h4' }, providerName));
            const form = node('form', {}), fields = {}, fieldset = node('fieldset', {});
            fieldset.append(node('legend', { class: 'visually-hidden' }, providerName));
            function input(name, label, type = 'text', help = '') {
                const id = `${prefix}-${name}`, control = node('input', { id, type, name,
                    class: type === 'checkbox' ? 'form-check-input me-2' : 'form-control',
                    autocomplete: type === 'password' ? 'new-password' : 'off' });
                if (type === 'checkbox') control.checked = row[name] === true;
                else { control.value = Array.isArray(row[name]) ? row[name].join(', ') : (row[name] || '');
                    control.maxLength = name === 'client_secret' ? 512 : name === 'email_domains' ? 4000 : 191; }
                if (help) control.setAttribute('aria-describedby', `${id}-help`);
                const wrapper = node('div', { class: 'mb-3' });
                wrapper.append(node('label', { class: type === 'checkbox' ? 'form-check-label' : 'form-label', for: id }, label));
                if (type === 'checkbox') wrapper.prepend(control); else wrapper.append(control);
                if (help) wrapper.append(node('p', { id: `${id}-help`, class: 'form-text' }, help));
                fieldset.append(wrapper); fields[name] = control;
            }
            input('client_id', l.client_id); input('client_secret', l.client_secret, 'password', l.secret_help);
            input('authority', l[`${row.provider}_authority`]); input('email_domains', l.domains, 'text', l.domain_help);
            input('enabled', l.enabled, 'checkbox'); input('students_enabled', l.students, 'checkbox', l.provider_help);
            input('reason', l.reason); fields.reason.maxLength = 500; fields.reason.required = true;
            const reviewButton = node('button', { type: 'submit', class: 'btn btn-primary' }, l.review);
            fieldset.append(reviewButton);
            if (row.secret_configured) fieldset.append(node('button', { type: 'button', class: 'btn btn-outline-danger ms-2',
                onclick: () => prepare(true) }, l.remove));
            form.append(fieldset);
            const reviewBox = node('section', { hidden: true, 'aria-label': l.review_title });
            article.append(node('p', {}, row.secret_configured ? l.configured : l.unconfigured),
                node('p', { class: 'text-break' }, `${l.callback}: ${row.callback_url}`), form, reviewBox);
            let pending = null, busy = false;
            cleanups.add(() => { pending = null; fields.client_secret.value = ''; fields.reason.value = ''; });
            function body(removing) {
                return { version: row.version, reason: fields.reason.value.trim(), settings: {
                    enabled: removing ? false : fields.enabled.checked,
                    students_enabled: removing ? false : fields.students_enabled.checked,
                    remove_credentials: removing, client_id: removing ? '' : fields.client_id.value.trim(),
                    client_secret: removing ? '' : fields.client_secret.value,
                    authority: removing ? '' : fields.authority.value.trim(),
                    email_domains: removing ? [] : fields.email_domains.value.split(/[\s,;]+/).filter(Boolean),
                } };
            }
            async function prepare(removing) {
                if (busy || !current(version) || !form.reportValidity()) return;
                busy = true; fieldset.disabled = true;
                const draft = body(removing);
                try {
                    const review = await request(`/sis/ui/sso/${row.provider}/review/`, 'POST', draft);
                    if (!current(version)) return;
                    checkSummary(review.settings, row, row.version);
                    if (typeof review.operation_id !== 'string' || typeof review.review_token !== 'string') throw new Error('Invalid review.');
                    pending = { ...draft, operation_id: review.operation_id, review_token: review.review_token };
                    fields.client_secret.value = ''; form.hidden = true; reviewBox.hidden = false;
                    const heading = node('h3', { class: 'h5', tabindex: '-1' }, l.review_title);
                    const summary = review.settings;
                    const list = node('dl', { class: 'text-break' });
                    for (const [label, value] of [[l.client_id, summary.client_id], [l[`${row.provider}_authority`], summary.authority],
                        [l.domains, summary.email_domains.join(', ')], [l.enabled, summary.enabled ? l.yes : l.no],
                        [l.students, summary.students_enabled ? l.yes : l.no], [l.reason, draft.reason]]) {
                        list.append(node('dt', {}, label), node('dd', {}, value));
                    }
                    const confirm = node('button', { type: 'button', class: 'btn btn-primary', onclick: () => commit(confirm) }, l.confirm);
                    const revise = node('button', { type: 'button', class: 'btn btn-outline-secondary ms-2', onclick: () => {
                        if (busy) return; pending = null; reviewBox.replaceChildren(); reviewBox.hidden = true;
                        form.hidden = false; fieldset.disabled = false; announce(l.secret_cleared); reviewButton.focus();
                    } }, l.revise);
                    reviewBox.replaceChildren(heading, list, node('p', {}, review.removing ? l.remove_review
                        : review.replacing_secret ? l.replace_secret : l.keep_secret), confirm, revise);
                    heading.focus(); announce('');
                } catch (error) {
                    if (!current(version)) return;
                    fields.client_secret.value = '';
                    if ([401, 403].includes(error.status)) denied();
                    else announce([409, 422].includes(error.status) ? l.stale : l.failed, true);
                } finally { busy = false; if (!form.hidden) fieldset.disabled = false; }
            }
            async function commit(button) {
                if (busy || !pending || !current(version)) return;
                busy = true; button.disabled = true;
                const command = pending;
                try {
                    const accepted = await request(`/sis/ui/sso/${row.provider}/confirm/`, 'POST', command);
                    if (!current(version)) return;
                    checkSummary(accepted.settings, row, row.version + 1);
                    if (accepted.operation_id !== command.operation_id) throw new Error('Invalid receipt.');
                    pending = null; fields.client_secret.value = ''; fields.reason.value = '';
                    article.replaceChildren(
                        node('h2', { id: `${prefix}-heading`, class: 'h4' }, providerName),
                        node('p', {}, l.saved)
                    );
                    announce(l.saved, true);
                } catch (error) {
                    if (!current(version)) return;
                    if ([401, 403].includes(error.status)) denied();
                    else if ([409, 422].includes(error.status)) {
                        pending = null; reviewBox.replaceChildren(); reviewBox.hidden = true; form.remove(); announce(l.stale, true);
                    } else { button.textContent = l.retry; announce(l.uncertain, true); }
                } finally { busy = false; button.disabled = false; }
            }
            form.addEventListener('submit', event => { event.preventDefault(); prepare(false); });
            return article;
        }
        async function load() {
            active = true; const version = ++generation;
            clear(); content.append(toolbar()); announce(l.loading);
            if (!permitted()) { denied(); return; }
            try {
                const result = await request('/sis/ui/sso/settings/');
                if (!current(version)) return;
                if (!Array.isArray(result.items) || result.items.length !== 2
                    || new Set(result.items.map(row => row.provider)).size !== 2) throw new Error('Invalid provider list.');
                for (const row of result.items) {
                    if (!['google', 'microsoft'].includes(row.provider) || typeof row.callback_url !== 'string') throw new Error('Invalid provider.');
                    checkSummary(row, row, row.version);
                }
                content.replaceChildren(toolbar(), node('p', {}, l.intro), node('p', {}, l.readiness), node('p', {}, l.audience),
                    ...result.items.map(row => card(row, version)));
                announce('');
            } catch (error) {
                if (!current(version)) return;
                if ([401, 403].includes(error.status)) denied(); else announce(l.failed, true);
            }
        }
        return { load, leave() { active = false; ++generation; clear(); announce(''); } };
    };
})();
