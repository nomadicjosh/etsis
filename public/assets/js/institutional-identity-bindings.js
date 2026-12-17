(() => {
    'use strict';
    window.createInstitutionalIdentityBindings = function (ui) {
        const { node, request, openDrawer, labels: l } = ui;
        let generation = 0, cleanup = null;
        function leave() { ++generation; cleanup?.(); cleanup = null; }
        document.addEventListener('etsis:workspace-navigation', leave);
        document.addEventListener('hidden.bs.offcanvas', event => { if (event.target.id === 'record-drawer') leave(); });
        async function open(person, back) {
            leave(); const ticket = generation;
            const host = openDrawer(l.title, undefined, { skipPrivacy: true });
            const current = () => {
                const drawer = host.closest('.offcanvas');
                return ticket === generation && host.isConnected
                    && (!drawer || (drawer.matches('.show, .showing') && !drawer.classList.contains('hiding')));
            };
            const status = node('p', { role: 'status', tabindex: '-1', class: 'text-break' });
            const content = node('div', { class: 'text-break' });
            const refresh = node('button', { type: 'button', class: 'btn btn-outline-secondary mb-3', onclick: () => load() }, l.refresh);
            const backButton = node('button', { type: 'button', class: 'btn btn-outline-secondary mb-3 ms-2', onclick: () => { if (current() && !locked) { leave(); back(); } } }, l.back);
            host.append(node('p', {}, l.help), node('p', {}, l.readiness), refresh, backButton, status, content);
            let pending = null, busy = false, locked = false;
            function lockConfirmation(value) {
                locked = value;
                host.toggleAttribute('data-private-confirmation-pending', value);
                refresh.disabled = backButton.disabled = value;
                content.querySelectorAll('button[data-binding-revise], button[data-binding-recover]').forEach(control => {
                    control.disabled = value;
                });
            }
            cleanup = () => { pending = null; content.querySelectorAll('input, textarea').forEach(el => { el.value = ''; }); content.replaceChildren(); };
            const path = `/sis/ui/people/${encodeURIComponent(person)}/institutional-identities/`;
            function announce(message, focus = true) { status.textContent = message; if (focus && current()) status.focus(); }
            function error(error, uncertain = false) {
                if ([400, 401, 403, 404, 409, 410, 422].includes(error.status)) ui.clearPrivacy(host);
                if ([401, 403, 404].includes(error.status)) { pending = null; content.replaceChildren(); announce(l.denied); }
                else if ([400, 409, 410, 422].includes(error.status)) { pending = null; content.replaceChildren(); announce(l.stale); }
                else announce(uncertain ? l.uncertain : l.failed);
            }
            function field(form, name, label, type = 'text', help = '') {
                const id = `institutional-binding-${ticket}-${form.dataset.provider}-${name}`;
                const control = node(name === 'reason' ? 'textarea' : 'input', { id, name,
                    class: type === 'checkbox' ? 'form-check-input me-2' : 'form-control', required: true });
                if (name !== 'reason') control.type = type;
                if (type !== 'checkbox') { control.maxLength = name === 'reason' ? 500 : 255; control.autocomplete = 'off'; }
                const wrapper = node('div', { class: 'mb-3' });
                const labelNode = node('label', { class: type === 'checkbox' ? 'form-check-label' : 'form-label', for: id }, label);
                if (type === 'checkbox') wrapper.append(control, labelNode); else wrapper.append(labelNode, control);
                if (help) { control.setAttribute('aria-describedby', `${id}-help`); wrapper.append(node('p', { id: `${id}-help`, class: 'form-text' }, help)); }
                form.append(wrapper); return control;
            }
            function providerCard(context, row) {
                const article = node('article', { class: 'surface p-3 mb-3', 'aria-label': l[row.provider] });
                article.append(node('h3', { class: 'h5' }, l[row.provider]), node('p', {}, row.linked ? l.linked : l.unlinked));
                if (row.linked) article.append(node('p', {}, `${l[`${row.provider}_subject`]}: ${row.subject}`),
                    node('p', {}, `${l.provider_email}: ${row.provider_email}`));
                if (row.linked && !row.connection_matches) article.append(node('p', {}, l.mismatch));
                if (row.linked && !row.email_matches) article.append(node('p', {}, l.email_mismatch));
                if (!row.eligible) article.append(node('p', {}, l.ineligible));
                if (!row.provider_enabled) article.append(node('p', {}, l.off));
                if (!row.linked && (!row.configured || !row.eligible)) return article;
                const form = node('form', { 'data-provider': row.provider });
                const fields = node('fieldset', { 'data-provider': row.provider });
                fields.append(node('legend', { class: 'visually-hidden' }, l[row.provider]));
                let subject, email;
                if (!row.linked) { subject = field(fields, 'subject', l[`${row.provider}_subject`], 'text', l.subject_help);
                    email = field(fields, 'email', l.provider_email, 'email'); }
                const evidence = field(fields, 'evidence', l.evidence), reason = field(fields, 'reason', l.reason);
                const verified = field(fields, 'verified', l.verified, 'checkbox');
                const reviewButton = node('button', { type: 'submit', class: 'btn btn-primary' }, row.linked ? l.unlink : l.link);
                fields.append(reviewButton); form.append(fields); article.append(form);
                const reviewArea = node('div', { class: 'mt-3' }); article.append(reviewArea);
                form.addEventListener('submit', async event => {
                    event.preventDefault();
                    if (busy || !current() || pending || !content.contains(form) || !form.reportValidity()) return;
                    const command = { version: context.version, reason: reason.value.trim(), identity: {
                        provider: row.provider, action: row.linked ? 'unlinked' : 'linked',
                        subject: row.linked ? null : row.provider === 'microsoft' ? subject.value.trim().toLowerCase() : subject.value.trim(),
                        provider_email: row.linked ? null : email.value.trim().toLowerCase(),
                        evidence_reference: evidence.value.trim(), verified_identity: verified.checked,
                    } };
                    busy = true; fields.disabled = true; refresh.disabled = true;
                    try {
                        const reviewed = await request(path + 'review/', 'POST', command);
                        if (!current()) return;
                        if (reviewed.person_id !== person || reviewed.provider !== row.provider || reviewed.action !== command.identity.action
                            || typeof reviewed.review_token !== 'string' || typeof reviewed.operation_id !== 'string'
                            || reviewed.subject !== (row.linked ? row.subject : command.identity.subject)
                            || reviewed.provider_email !== (row.linked ? row.provider_email : command.identity.provider_email)) throw new Error('Invalid identity review.');
                        pending = { ...command, operation_id: reviewed.operation_id, review_token: reviewed.review_token };
                        content.querySelectorAll('form fieldset').forEach(element => { element.disabled = true; });
                        form.hidden = true;
                        const title = node('h4', { class: 'h6', tabindex: '-1' }, l.reviewed);
                        const confirm = node('button', { type: 'button', class: 'btn btn-primary', onclick: () => commit(confirm) }, l.confirm);
                        const revise = node('button', { type: 'button', 'data-binding-revise': '', class: 'btn btn-outline-secondary ms-2', onclick: () => {
                            if (busy || locked || !current() || !content.contains(reviewArea)) return; pending = null; reviewArea.replaceChildren(); form.hidden = false;
                            content.querySelectorAll('form fieldset').forEach(element => { element.disabled = false; });
                            verified.checked = false; reviewButton.focus();
                        } }, l.revise);
                        reviewArea.replaceChildren(title, node('p', {}, reviewed.name), node('p', {}, l[row.provider]),
                            node('p', {}, reviewed.subject), node('p', {}, reviewed.provider_email),
                            node('p', {}, command.identity.evidence_reference), node('p', {}, command.reason),
                            node('p', {}, row.linked ? l.unlink : l.link), confirm, revise);
                        title.focus(); announce('', false);
                    } catch (e) { if (current()) error(e); }
                    finally { busy = false; refresh.disabled = false; if (!form.hidden) fields.disabled = false; }
                });
                return article;
            }
            async function commit(button) {
                if (busy || !current() || !pending || !content.contains(button)) return;
                busy = true; button.disabled = true; lockConfirmation(true);
                const command = pending;
                try {
                    const result = await request(path + 'confirm/', 'POST', command);
                    if (!current()) return;
                    if (result.person_id !== person || result.operation_id !== command.operation_id
                        || result.provider !== command.identity.provider || result.action !== command.identity.action
                        || result.version !== command.version + 1) throw new Error('Invalid identity receipt.');
                    pending = null; content.replaceChildren(); announce(l.saved);
                } catch (e) {
                    if (!current()) return;
                    error(e, true);
                    if (pending) button.textContent = l.retry;
                } finally {
                    busy = false;
                    if (current()) {
                        lockConfirmation(pending !== null);
                        button.disabled = false;
                        if (pending) button.focus();
                    }
                }
            }
            async function load() {
                if (busy || locked || !current()) return;
                ui.clearPrivacy(host);
                pending = null; busy = true; refresh.disabled = true; content.replaceChildren(); announce(l.loading, false);
                try {
                    const context = await request(path);
                    if (!current()) return;
                    if (context.person_id !== person || typeof context.name !== 'string' || typeof context.email !== 'string'
                        || typeof context.institutional_id !== 'string' || !Number.isInteger(context.version)
                        || !Array.isArray(context.providers) || context.providers.length !== 2
                        || new Set(context.providers.map(row => row.provider)).size !== 2
                        || context.providers.some(row => !['google', 'microsoft'].includes(row.provider))) throw new Error('Invalid identity context.');
                    ui.bindPrivacy(host, person);
                    if (!context.sign_in_enabled) content.append(node('p', {}, l.disabled));
                    content.append(node('h2', { class: 'h5' }, context.name), node('p', {}, context.institutional_id),
                        node('p', {}, `${l.sis_email}: ${context.email}`), ...context.providers.map(row => providerCard(context, row)));
                    if (context.can_recover === true) content.append(node('button', {
                        type: 'button', 'data-binding-recover': '', class: 'btn btn-outline-secondary', onclick: () => {
                            if (busy || locked || !current()) return; leave(); ui.recover(person);
                        },
                    }, l.recover));
                    announce('', false);
                } catch (e) { if (current()) error(e); }
                finally { busy = false; refresh.disabled = false; }
            }
            await load();
        }
        return { open, leave };
    };
})();
