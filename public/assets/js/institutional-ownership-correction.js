(() => {
    'use strict';
    window.createInstitutionalOwnershipCorrection = function (ui) {
        const { node, request, openDrawer, active, labels: l } = ui;
        const validId = value => typeof value === 'string' && /^[0-9A-HJKMNP-TV-Z]{26}$/.test(value);
        let generation = 0, cleanup = null;
        function leave() { ++generation; cleanup?.(); cleanup = null; }
        document.addEventListener('etsis:workspace-navigation', leave);
        document.addEventListener('hidden.bs.offcanvas', event => { if (event.target.id === 'record-drawer') leave(); });
        async function open(person, back) {
            leave(); const ticket = generation;
            const host = openDrawer(l.title, '', { skipPrivacy: true });
            const current = () => ticket === generation && active(host);
            const status = node('p', { role: 'status', tabindex: '-1', class: 'text-break' });
            const content = node('div', { class: 'text-break' });
            const refresh = node('button', { type: 'button', class: 'btn btn-outline-secondary mb-3', onclick: () => load() }, l.refresh);
            const backButton = node('button', { type: 'button', class: 'btn btn-outline-secondary mb-3 ms-2', onclick: () => { leave(); back(); } }, l.back);
            host.append(node('p', {}, l.help), node('p', {}, l.effect), refresh, backButton, status, content);
            let busy = false, pending = null, draft = null;
            cleanup = () => { pending = null; draft = null; content.replaceChildren(); };
            const path = `/sis/ui/people/${encodeURIComponent(person)}/institutional-identities/recovery/`;
            function announce(text, focus = true) { status.textContent = text; if (focus && current()) status.focus(); }
            function personCard(title, value) {
                const article = node('article', { class: 'surface p-3 mb-3', 'aria-label': title });
                article.append(node('h3', { class: 'h6' }, title), node('p', {}, value.name),
                    node('p', {}, value.institutional_id), node('p', {}, value.email));
                if (!value.sign_in_enabled) article.append(node('p', {}, l.disabled));
                return article;
            }
            function validPerson(value, id) {
                return value?.person_id === id && ['name', 'email', 'institutional_id'].every(key => typeof value[key] === 'string')
                    && typeof value.sign_in_enabled === 'boolean';
            }
            function error(e, uncertain = false) {
                if ([401, 403, 404].includes(e.status)) {
                    pending = null; draft = null; content.replaceChildren(); announce(l.denied);
                } else if ([409, 422].includes(e.status)) {
                    pending = null; draft?.restore(); announce(l.stale);
                } else announce(uncertain ? l.uncertain : l.failed);
            }
            function form(context) {
                const form = node('form');
                const fields = node('fieldset');
                fields.append(node('legend', { class: 'visually-hidden' }, l.title));
                function field(name, label, type = 'text', help = '') {
                    const id = `ownership-${ticket}-${name}`;
                    const control = node(type === 'textarea' ? 'textarea' : 'input', { id, name, required: true,
                        class: type === 'checkbox' ? 'form-check-input me-2' : 'form-control' });
                    if (type !== 'textarea') control.type = type;
                    if (type !== 'checkbox') { control.maxLength = name === 'reason' ? 500 : 255; control.autocomplete = 'off'; }
                    const wrap = node('div', { class: 'mb-3' });
                    const labelNode = node('label', { for: id, class: type === 'checkbox' ? 'form-check-label' : 'form-label' }, label);
                    if (type === 'checkbox') wrap.append(control, labelNode); else wrap.append(labelNode, control);
                    if (help) { control.setAttribute('aria-describedby', `${id}-help`); wrap.append(node('p', { id: `${id}-help`, class: 'form-text' }, help)); }
                    fields.append(wrap); return control;
                }
                const provider = node('select', { id: `ownership-${ticket}-provider`, class: 'form-select mb-3', required: true });
                provider.append(...context.providers.map(row => node('option', { value: row.provider }, l[row.provider])));
                fields.append(node('label', { class: 'form-label', for: provider.id }, l.provider), provider, node('p', {}, l.recorded));
                const issuer = field('issuer', l.issuer), subject = field('subject', l.subject, 'text', l.subject_help);
                const updateProvider = () => { const row = context.providers.find(row => row.provider === provider.value);
                    issuer.value = row.issuer; subject.value = row.subject; };
                provider.addEventListener('change', updateProvider); updateProvider();
                const search = field('search', l.search, 'search'); search.required = false; search.maxLength = 80;
                const find = node('button', { type: 'button', class: 'btn btn-outline-secondary mb-3', onclick: () => findPeople(false) }, l.find);
                const more = node('button', { type: 'button', class: 'btn btn-link mb-3', hidden: true, onclick: () => findPeople(true) }, l.more);
                const choicesStatus = node('p', { role: 'status' });
                const target = node('select', { id: `ownership-${ticket}-target`, class: 'form-select mb-3', required: true });
                target.append(node('option', { value: '' }, l.choose));
                fields.append(find, more, choicesStatus, node('label', { for: target.id, class: 'form-label' }, l.target), target);
                let after = null, query = '';
                search.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); find.click(); } });
                async function findPeople(append) {
                    if (busy || !current()) return;
                    const term = append ? query : search.value.trim();
                    busy = true; fields.disabled = true; refresh.disabled = true;
                    try {
                        const result = await request('/sis/ui/data/people/', 'POST', { search: term, after: append ? after : '' });
                        if (!current()) return;
                        if (!Array.isArray(result.items) || result.items.length > 50
                            || (result.next_after !== null && !validId(result.next_after))
                            || result.items.some(row => !validId(row.id) || ['given_name', 'family_name', 'institutional_id'].some(key => typeof row[key] !== 'string'))) throw new Error('Invalid existing-person page.');
                        if (!append) { target.replaceChildren(node('option', { value: '' }, l.choose)); query = term; }
                        for (const row of result.items) if (row.id !== person && ![...target.options].some(option => option.value === row.id)) {
                            target.append(node('option', { value: row.id }, `${row.given_name} ${row.family_name} · ${row.institutional_id}`));
                        }
                        after = result.next_after; more.hidden = !after;
                        choicesStatus.textContent = target.options.length > 1 ? l.choices : l.no_choices;
                    } catch (e) {
                        if (current()) { target.replaceChildren(node('option', { value: '' }, l.choose)); after = null; more.hidden = true; error(e); }
                    } finally { busy = false; fields.disabled = false; refresh.disabled = false; }
                }
                const evidence = field('evidence', l.evidence), reason = field('reason', l.reason, 'textarea');
                const verified = field('verified', l.verified, 'checkbox'), impact = field('impact', l.impact, 'checkbox');
                const review = node('button', { type: 'submit', class: 'btn btn-primary' }, l.review);
                fields.append(review); form.append(fields);
                const reviewArea = node('div', { class: 'mt-3' });
                function restore() {
                    form.hidden = false; fields.disabled = false; reviewArea.replaceChildren();
                    verified.checked = false; impact.checked = false;
                }
                draft = { restore };
                form.addEventListener('submit', async e => {
                    e.preventDefault();
                    if (busy || !current() || !form.reportValidity()) return;
                    const command = { identity: { provider: provider.value, issuer: issuer.value.trim(),
                        subject: provider.value === 'microsoft' ? subject.value.trim().toLowerCase() : subject.value.trim(),
                        target_person_id: target.value, evidence_reference: evidence.value.trim(),
                        verified_identity: verified.checked, reviewed_impact: impact.checked }, reason: reason.value.trim() };
                    busy = true; fields.disabled = true; refresh.disabled = true;
                    try {
                        const r = await request(path + 'review/', 'POST', command);
                        if (!current()) return;
                        if (!validPerson(r.source, person) || !validPerson(r.target, command.identity.target_person_id)
                            || !validId(r.operation_id) || typeof r.review_token !== 'string' || !r.review_token
                            || !Number.isInteger(r.version) || r.version < 2
                            || typeof r.will_unlink !== 'boolean' || typeof r.target_has_link !== 'boolean'
                            || r.reason !== command.reason || !r.input || Object.keys(command.identity).some(key => r.input[key] !== command.identity[key])
                            || ['provider', 'issuer', 'subject'].some(key => r.identity?.[key] !== command.identity[key])) throw new Error('Invalid ownership review.');
                        pending = { command: { ...command, operation_id: r.operation_id, review_token: r.review_token },
                            version: r.version, removed: r.will_unlink };
                        form.hidden = true;
                        const title = node('h2', { class: 'h5', tabindex: '-1' }, l.reviewed);
                        const confirm = node('button', { type: 'button', class: 'btn btn-primary', onclick: () => commit(confirm) }, l.confirm);
                        const revise = node('button', { type: 'button', class: 'btn btn-outline-secondary ms-2', onclick: () => {
                            if (busy || !current()) return; pending = null; restore(); review.focus();
                        } }, l.revise);
                        reviewArea.replaceChildren(title, personCard(l.source, r.source), personCard(l.target, r.target),
                            node('p', {}, l[r.identity.provider]), node('p', {}, r.identity.issuer), node('p', {}, r.identity.subject),
                            node('p', {}, command.identity.evidence_reference), node('p', {}, command.reason),
                            node('p', {}, r.will_unlink ? l.will_unlink : l.no_unlink));
                        if (r.target_has_link) reviewArea.append(node('p', {}, l.target_link));
                        reviewArea.append(node('p', {}, l.effect), confirm, revise); title.focus(); announce('', false);
                    } catch (e) { if (current()) error(e); }
                    finally { busy = false; if (!form.hidden) fields.disabled = false; refresh.disabled = false; }
                });
                content.append(personCard(l.source, context.source), form, reviewArea);
            }
            async function commit(button) {
                if (busy || !current() || !pending) return;
                const frozen = pending;
                busy = true; button.disabled = true; refresh.disabled = true;
                try {
                    const r = await request(path + 'confirm/', 'POST', frozen.command);
                    if (!current()) return;
                    if (r.source_person_id !== person || r.target_person_id !== frozen.command.identity.target_person_id
                        || r.operation_id !== frozen.command.operation_id || r.provider !== frozen.command.identity.provider
                        || r.action !== 'ownership_corrected' || r.version !== frozen.version
                        || r.old_link_removed !== frozen.removed) throw new Error('Invalid ownership receipt.');
                    pending = null; draft = null; content.replaceChildren(); announce(l.saved);
                } catch (e) {
                    if (!current()) return;
                    error(e, true);
                    if (![401, 403, 404, 409, 422].includes(e.status)) button.textContent = l.retry;
                } finally { busy = false; button.disabled = false; refresh.disabled = false; }
            }
            async function load() {
                if (busy || !current()) return;
                pending = null; draft = null; busy = true; refresh.disabled = true; content.replaceChildren(); announce(l.loading, false);
                try {
                    const context = await request(path);
                    if (!current()) return;
                    if (!validPerson(context.source, person) || !Array.isArray(context.providers) || context.providers.length !== 2
                        || new Set(context.providers.map(row => row.provider)).size !== 2
                        || context.providers.some(row => !['google', 'microsoft'].includes(row.provider)
                            || typeof row.issuer !== 'string' || typeof row.subject !== 'string')) throw new Error('Invalid recovery context.');
                    form(context); announce('', false);
                } catch (e) { if (current()) error(e); }
                finally { busy = false; refresh.disabled = false; }
            }
            await load();
        }
        return { open, leave };
    };
})();
