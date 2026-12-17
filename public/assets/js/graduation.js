window.graduationEvidence = (() => {
    'use strict';
    const integer = value => Number.isSafeInteger(value) && value >= 0;
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const label = (value, maximum, empty = false) => typeof value === 'string' && (empty || value.length > 0)
        && value.length <= maximum * 2 && Array.from(value).length <= maximum;
    const date = value => typeof value === 'string' && /^\d{4}-\d\d-\d\d$/.test(value)
        && Number.isFinite(Date.parse(value + 'T00:00:00Z')) && new Date(value + 'T00:00:00Z').toISOString().slice(0,10) === value;
    const proposal = value => value && label(value.title,200) && label(value.honors,200,true)
        && date(value.awarded_on) && id(value.term_id);
    const validCredential = value => value && id(value.id) && proposal(value.proposal)
        && id(value.program?.id) && label(value.program.code,100) && label(value.program.title,300)
        && value.term?.id === value.proposal.term_id && label(value.term.code,100)
        && Array.isArray(value.components) && value.components.length <= 25
        && value.components.every(item => item && ['degree','specialization'].includes(item.kind)
            && label(item.code,100) && label(item.title,300));
    const validEligibility = value => typeof value?.eligible === 'boolean'
        && proposal(value.proposal) && date(value.as_of_date);
    function matchesNotice(data, item) {
        if (data.version !== item.revision || data.status !== item.status || data.recorded_at !== item.recorded_at
            || !id(data.student_id) || !id(data.pursuit_id) || !label(data.program_code, 100) || !label(data.program_title, 300)
            || typeof data.ever_awarded !== 'boolean') return false;
        if (data.status === 'eligibility') return data.credential === null && validEligibility(data.eligibility)
            && data.evaluation_version === undefined;
        if (!data.ever_awarded || data.eligibility !== null || !integer(data.evaluation_version)
            || data.evaluation_version < 1 || data.evaluation_version >= data.version) return false;
        if (data.status === 'revoke') return data.credential === null;
        return ['confer', 'correct'].includes(data.status) && validCredential(data.credential);
    }
    return { integer, id, label, date, proposal, validCredential, validEligibility, matchesNotice };
})();

/* Reviewed graduation and bounded group conferral. Private drafts stay in this page's memory. */
window.createGraduation = function (ui) {
    'use strict';
    const { node, request, task, labels: t } = ui;
    const icons = new Map([[t.queue, 'people'], [t.confer, 'award'], [t.review_eligibility, 'clipboard-check'],
        [t.correct, 'pencil-square'], [t.revoke, 'slash-circle'], [t.history, 'clock-history'],
        [t.review_group, 'list-check'], [t.confirm_group, 'award']]);
    const btn = (label, run, primary = false) => {
        const control = node('button', { type: 'button',
            class: ui.buttonClass || `btn ${primary ? 'btn-primary' : 'btn-outline-primary'}`,
            onclick: () => { if (control.isConnected && !control.disabled && active(control)) return task(async () => run()); } },
        icons.has(label) ? node('i', { class: `bi bi-${icons.get(label)}`, 'aria-hidden': 'true' }) : null,
        node('span', {}, label));
        return control;
    };
    const card = (...children) => node('section', { class: 'record-section bg-white border rounded p-3 mb-3 text-break' }, ...children);
    const text = value => node('p', { class: 'mb-2 text-break' }, value);
    const base = (student, pursuit) => `/sis/students/${student}/programs/${pursuit}/graduation/`;
    const credential = (c, heading = 'h3') => card(node(heading, { class: 'h5' }, c.proposal.title),
        text(`${t.awarded_on}: ${c.proposal.awarded_on} · ${t.term}: ${c.term.code}`),
        text(`${t.program}: ${c.program.code} · ${c.program.title}`),
        c.proposal.honors ? text(`${t.honors}: ${c.proposal.honors}`) : null,
        node('ul', { class: 'mb-0' }, ...c.components.map(item => node('li', {}, `${item.code} · ${item.title}`))));
    const status = data => data.credential ? credential(data.credential) : card(
        node('h3', { class: 'h6' }, data.ever_awarded ? t.no_current_credential
            : data.eligibility?.eligible ? t.eligible : data.eligibility ? t.deferred : t.current),
        text(data.ever_awarded ? t.former_credential : t.empty), data.eligibility ? text(t.last_eligibility
            .replace('{title}',data.eligibility.proposal.title).replace('{date}',data.eligibility.proposal.awarded_on)) : null);

    function denied(error, scope, anchor) {
        if (![401, 403, 404].includes(error.status) || !window.privateWorkflowActive(scope) || !scope.contains(anchor)) return false;
        const notice = node('p', { role: 'alert', tabindex: -1 }, t.evaluation_denied);
        scope.replaceChildren(notice);
        ui.invalidate?.(scope);
        notice.focus();
        return true;
    }

    const active = host => window.privateWorkflowActive(host);
    const { integer, id, label, date, proposal, validCredential, validEligibility } = window.graduationEvidence;
    const bound = (data, path) => {
        const match = path.match(/^\/(sis|portal\/api)\/students\/([^/]+)\/programs\/([^/]+)\/graduation\/$/);
        return match && data?.student_id === match[2] && data?.pursuit_id === match[3]
            && data.channel === (match[1] === 'sis' ? 'staff' : 'owner');
    };
    const validCurrent = (data, path) => bound(data,path) && integer(data.version) && data.version <= 2000
        && label(data.identity?.name,500) && label(data.identity?.institutional_id,200)
        && typeof data.ever_awarded === 'boolean' && typeof data.can_review === 'boolean' && typeof data.can_confer === 'boolean'
        && (data.channel !== 'owner' || !data.can_review && !data.can_confer)
        && (data.credential === null || data.ever_awarded && validCredential(data.credential))
        && (data.eligibility === null || validEligibility(data.eligibility));
    const invalid = () => { throw Object.assign(new Error(), { status: 403 }); };
    const format = (key, values) => t[key].replace(/\{([a-z_]+)\}/g, (_, key) => String(values[key] ?? ''));
    function focusRead(target) {
        const apply = () => { if (target.isConnected && active(target)) target.focus({ preventScroll: true }); };
        const surface = target.closest('.offcanvas');
        if (surface?.matches('.showing')) surface.addEventListener('shown.bs.offcanvas',apply,{ once:true });
        else apply();
    }
    function lifecycle(root, scope, clear) {
        let retired = false;
        const stop = () => {
            if (retired) return;
            retired = true; clear(); root.replaceChildren(); observer.disconnect(); window.removeEventListener('pagehide',stop);
        };
        const live = () => !retired && active(scope) && scope.contains(root) && !root.closest('[hidden]');
        const observer = new MutationObserver(() => { if (!root.isConnected || !scope.isConnected) stop(); });
        observer.observe(document.body,{ childList:true,subtree:true }); window.addEventListener('pagehide',stop);
        return { live, stop };
    }
    const staffViews = new WeakMap();
    function controls(host) {
        if (!staffViews.has(host)) staffViews.set(host, window.createPrivateDecisionControls({ node, task, root: host,
            status: node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' }),
            onDenied: () => { host.removeAttribute('data-private-confirmation-pending'); ui.invalidate?.(host); },
        }));
        return staffViews.get(host);
    }
    async function currentRecord(host, student, pursuit) {
        const path = base(student,pursuit);
        return controls(host).guard(async () => {
            const data = await request(path,'GET');
            if (active(host) && !validCurrent(data,path)) invalid();
            return data;
        });
    }
    async function currentView(scope, path, read, render, observed = null) {
        const root = node('div', { 'data-graduation-current': '' }); scope.append(root);
        const notice = node('p', { role:'status',tabindex:'-1','aria-live':'polite',class:'form-text' });
        let busy = false, generation = 0;
        const life = lifecycle(root,scope,() => { generation++; observed = null; });
        function local(label, action) {
            const ticket = generation;
            const control = btn(label,() => life.live() && ticket === generation && !busy && action());
            control.disabled = busy; return control;
        }
        async function load(initial = null) {
            if (!life.live() || busy) return;
            busy = true; generation++; notice.setAttribute('role','status'); notice.textContent = t.loading;
            root.replaceChildren(notice); root.setAttribute('aria-busy','true');
            try {
                const data = initial ?? await read();
                if (!life.live()) return;
                if (!validCurrent(data,path)) invalid();
                busy = false; notice.textContent = '';
                root.replaceChildren(notice,local(t.refresh_current,() => load()));
                const ticket = generation;
                render(data,root,() => life.live() && !busy && ticket === generation);
            } catch (error) {
                if (!life.live() || denied(error,scope,root)) return;
                busy = false; notice.textContent = t.current_failed; notice.setAttribute('role','alert');
                root.replaceChildren(notice,local(t.retry_current,() => load())); focusRead(notice);
            } finally { busy = false; if (life.live()) root.setAttribute('aria-busy','false'); }
        }
        await load(observed); observed = null;
    }
    function confirmation(host, path, reviewed, content, options) {
        const recovery = controls(host), payload = JSON.stringify(reviewed);
        const change = btn(t.revise, () => options.revise(host));
        const inspect = btn(t.check_current, () => options.inspect(host));
        recovery.protect();
        host.append(change, ...content, inspect);
        recovery.mount(host, {
            label: options.label || t.confirm, revise: [change, inspect],
            ...(options.checkSaved ? { checkSaved: {
                ...options.checkSaved,
            } } : {}),
            commit: () => recovery.guard(async () => {
                host.setAttribute('data-private-confirmation-pending', '');
                try {
                    await request(path, 'POST', JSON.parse(payload));
                    if (!active(host)) return null;
                    try { return await options.verify(host); }
                    catch (error) { if (![401, 403, 404].includes(error.status)) error.status = 503; throw error; }
                } catch (error) {
                    if ([400, 401, 403, 404, 409, 410, 422].includes(error.status)) host.removeAttribute('data-private-confirmation-pending');
                    throw error;
                }
            }),
            saved: async current => {
                host.removeAttribute('data-private-confirmation-pending');
                if (active(host)) await options.saved(current);
            },
        });
    }

    function validEvaluation(data, path, version) {
        const summary = data?.summary;
        return bound(data,path) && data.version === version && typeof data.eligible === 'boolean' && proposal(data.proposal)
            && date(summary?.as_of_date) && integer(summary.current_record_count)
            && Array.isArray(summary.components) && summary.components.length >= 1 && summary.components.length <= 25
            && (!data.eligible || summary.outcome === 'feasible')
            && typeof data.recorded_at === 'string' && /^\d{4}-\d\d-\d\dT/.test(data.recorded_at)
            && Number.isFinite(Date.parse(data.recorded_at))
            && (data.progress_reference === undefined || path.startsWith('/sis/') && id(data.progress_reference))
            && (!path.startsWith('/portal/') || data.institutional_review === undefined);
    }

    async function readEvaluationReference(path, reference) {
        if (!id(reference)) invalid();
        const data = await request(path + `evaluation-receipts/${reference}/`);
        if (!validEvaluation(data, path, data?.version) || !integer(data.version) || data.version < 1
            || data.version > 2000 || data.evaluation_reference !== reference) invalid();
        return data;
    }

    async function readCredentialDecision(path, reference, expectedAction = null, compare = false) {
        if (!id(reference)) invalid();
        const data = await request(path + `credential-receipts/${reference}/${compare ? "?compare=1" : ""}`);
        if (!bound(data,path) || data.operation_id !== reference
            || !['confer','correct','revoke'].includes(data.action) || expectedAction && data.action !== expectedAction
            || !integer(data.version) || data.version < 1 || data.version > 2000
            || typeof data.recorded_at !== 'string' || !Number.isFinite(Date.parse(data.recorded_at))
            || (data.action === 'revoke' ? data.credential !== null : !validCredential(data.credential))) invalid();
        return data;
    }

    function credentialDecisionCard(data, headingTag = 'h4', path = null, scope = null) {
        const names = { confer:t.conferred, correct:t.corrected, revoke:t.revoked };
        const heading = node(headingTag,{ class:'h5',tabindex:'-1' },t.saved_credential_decision);
        const result = card(heading,text(names[data.action]),text(`${t.recorded}: ${data.recorded_at}`),
            text(format('credential_decision_reference',{reference:data.operation_id})),
            text(t.saved_credential_help),
            data.credential ? credential(data.credential,'h5') : null);
        if (path && scope) {
            const output = node('div', { class: 'mt-3' });
            const compare = btn(t.compare_credential_decision, async () => {
                compare.disabled = true;
                const notice = node('p', { role: 'status', tabindex: '-1' }, t.loading_credential_receipt);
                output.replaceChildren(notice);
                try {
                    const response = await readCredentialDecision(path, data.operation_id, data.action, true);
                    if (!active(result) || !scope.contains(result)) return;
                    const current = response.current;
                    const equalCredential = (a, b) => JSON.stringify(a) === JSON.stringify(b);
                    if (response.version !== data.version || response.recorded_at !== data.recorded_at
                        || !equalCredential(response.credential, data.credential) || !bound(current, path)
                        || !integer(current.version) || current.version < data.version || current.version > 2000
                        || (current.credential !== null && !validCredential(current.credential))
                        || (current.version === data.version && !equalCredential(current.credential, data.credential))) invalid();
                    notice.textContent = t.credential_comparison_ready;
                    output.append(node('section', { 'aria-label': t.current_credential_comparison },
                        node('h5', { class: 'h6' }, t.current_credential_comparison),
                        current.credential ? credential(current.credential,'h6') : text(t.no_current_credential)));
                    focusRead(notice);
                } catch (error) {
                    if (!active(result) || !scope.contains(result) || denied(error, scope, result)) return;
                    notice.setAttribute('role', 'alert');
                    notice.textContent = t.credential_comparison_failed;
                    focusRead(notice);
                } finally {
                    if (active(result) && result.contains(compare)) compare.disabled = false;
                }
            });
            result.append(compare, output);
        }
        return {result,heading};
    }

    function evaluationCard(data, headingTag = 'h4') {
        const heading = node(headingTag, { class: 'h5', tabindex: -1 }, t.recorded_evaluation);
        const result = card(heading, text(`${t.recorded}: ${data.recorded_at}`),
            text(format('evaluation_version', { version: data.version })),
            data.evaluation_reference ? text(format('evaluation_reference', { reference: data.evaluation_reference })) : null,
            data.progress_reference ? text(format('progress_reference', { reference: data.progress_reference })) : null,
            text(`${t.credential_title}: ${data.proposal.title}`), text(`${t.awarded_on}: ${data.proposal.awarded_on}`),
            text(data.eligible ? t.eligible : t.deferred));
        if (data.institutional_review) result.append(
            text(`${t.attested}: ${data.institutional_review.attested ? t.confirmed : t.unconfirmed}`),
            text(`${t.history_acknowledged}: ${data.institutional_review.history_acknowledged ? t.confirmed : t.unconfirmed}`));
        result.append(window.renderRecordedDegreeProgress({ node, labels: t.evaluation_summary }, data.summary));
        return { result, heading };
    }

    function addEvaluationVerification(result, data, path, scope) {
        const verification = node('p', { role: 'status', tabindex: -1 });
        const verify = btn(t.verify_evaluation, async () => {
            const live = () => active(scope) && scope.contains(result);
            if (!live() || verify.disabled) return;
            verify.disabled = true;
            verification.textContent = t.verifying_evaluation;
            try {
                const checked = await request(path + 'verify-evaluation/', 'POST', { version: data.version });
                if (!live()) return;
                if (!bound(checked, path) || checked.version !== data.version
                    || checked.recorded_at !== data.recorded_at || typeof checked.verified !== 'boolean') invalid();
                verification.textContent = checked.verified ? t.evaluation_verified : t.evaluation_mismatch;
            } catch (error) {
                if (!live() || denied(error, scope, result)) return;
                verification.textContent = t.evaluation_verification_failed;
            } finally {
                if (live()) {
                    verify.disabled = false;
                    verification.focus();
                }
            }
        });
        result.append(verify, verification);
    }

    function evaluation(item, path, scope) {
        const panel = node('div');
        const label = { confer: t.view_conferral_evaluation, correct: t.view_correction_evaluation,
            revoke: t.view_revocation_evaluation, eligibility: t.view_evaluation }[item.action];
        const launch = btn(label, () => {
            if (launch.getAttribute('aria-expanded') === 'true') close();
            else return load();
        });
        panel.id = `graduation-evaluation-${++window.graduationEvaluationSequence}`;
        launch.setAttribute('aria-controls', panel.id);
        launch.setAttribute('aria-expanded', 'false');
        let generation = 0;
        function close() {
            ++generation;
            panel.replaceChildren();
            launch.setAttribute('aria-expanded', 'false');
            launch.focus();
        }
        async function load() {
            if (!active(scope) || !scope.contains(panel) || !launch.isConnected) return;
            const current = ++generation;
            const notice = node('p', { role: 'status', 'aria-live': 'polite', tabindex: -1 }, t.loading_evaluation);
            const dismiss = btn(t.close_evaluation, close);
            panel.replaceChildren(notice, dismiss);
            launch.setAttribute('aria-expanded', 'true');
            const valid = () => current === generation && active(scope) && scope.contains(panel) && panel.contains(notice);
            try {
                const data = await request(path + 'evaluation/', 'POST', { version: item.evaluation_version });
                if (!valid()) return;
                if (!validEvaluation(data,path,item.evaluation_version)
                    || (item.action === 'eligibility' && data.eligible !== item.eligible)
                    || (item.action !== 'eligibility' && !data.eligible)) invalid();
                const {result,heading} = evaluationCard(data);
                if (path.startsWith('/sis/')) addEvaluationVerification(result, data, path, scope);
                panel.replaceChildren(result, dismiss);
                heading.focus();
            } catch (error) {
                if (!valid() || denied(error, scope, panel)) return;
                notice.textContent = t.evaluation_failed;
                panel.append(btn(t.retry_evaluation, load));
                notice.focus();
            }
        }
        return node('div', {}, launch, panel);
    }

    async function ownerEvaluation(scope, path, version) {
        scope.replaceChildren();
        const root = node('section', {'aria-label':t.recorded_evaluation});
        const notice = node('p', {role:'status',tabindex:'-1','aria-live':'polite'});
        scope.append(root);
        const life = lifecycle(root,scope,() => {});
        let busy = false;
        const load = async () => {
            if (!life.live() || busy) return;
            busy = true;
            notice.setAttribute('role','status');
            notice.textContent = t.loading_evaluation;
            root.replaceChildren(notice);
            root.setAttribute('aria-busy','true');
            try {
                const data = await request(path + 'evaluation/','POST',{version});
                if (!life.live()) return;
                if (!validEvaluation(data,path,version)) invalid();
                const {result,heading} = evaluationCard(data,'h2');
                root.replaceChildren(text(t.historical_evaluation_help),result);
                focusRead(heading);
            } catch (error) {
                if (!life.live() || denied(error,scope,root)) return;
                notice.setAttribute('role','alert');
                notice.textContent = t.direct_evaluation_failed;
                root.append(btn(t.retry_evaluation,load));
                focusRead(notice);
            } finally {
                busy = false;
                if (life.live()) root.setAttribute('aria-busy','false');
            }
        };
        await load();
    }

    function history(host, path, scope, onClose, lookupAllowed, credentialLookupAllowed) {
        const root = node('section', { 'data-graduation-history': '' }); host.replaceChildren(root);
        const notice = node('p', { role:'status',tabindex:'-1','aria-live':'polite',class:'form-text' });
        const navigation = node('nav', { class:'inline-actions mb-3','aria-label':t.history_pages }), content = node('div');
        root.append(notice,navigation,content);
        let accepted = null, failed = null, busy = false, generation = 0;
        const life = lifecycle(root,scope,() => { accepted = null; failed = null; generation++; });
        const fresh = () => ({ cursor:null,after:0,through:null,stack:[] });
        function valid(page, query) {
            if (!bound(page,path) || page.cursor !== query.cursor || !integer(page.current_version) || page.current_version > 2000
                || !integer(page.through_version) || page.through_version > page.current_version
                || !Array.isArray(page.items) || page.items.length > 10
                || !(page.next_cursor === null || label(page.next_cursor,4096))
                || query.cursor !== null && page.through_version !== query.through
                || page.next_cursor !== null && (page.items.length !== 10 || page.next_cursor === query.cursor
                    || query.stack.some(prior => prior.query.cursor === page.next_cursor))) return false;
            for (const [index,item] of page.items.entries()) {
                if (!item || item.position !== query.after + index + 1 || !['eligibility','confer','correct','revoke'].includes(item.action)
                    || typeof item.recorded_at !== 'string' || !/^\d{4}-\d\d-\d\dT/.test(item.recorded_at)
                    || !Number.isFinite(Date.parse(item.recorded_at))) return false;
                if (item.action === 'eligibility') {
                    if (typeof item.eligible !== 'boolean' || item.credential !== null
                        || !(item.evaluation_version === null || item.evaluation_version === item.position)) return false;
                } else if (item.eligible !== null || (item.evaluation_version !== null
                    && !(integer(item.evaluation_version)
                        && item.evaluation_version > 0 && item.evaluation_version < item.position))
                    || (item.action === 'revoke' ? item.credential !== null : !validCredential(item.credential))) return false;
            }
            const end = query.after + page.items.length;
            return page.next_cursor === null ? end === page.through_version : end < page.through_version;
        }
        function local(label, action, canClose = false) {
            const ticket = generation;
            const control = btn(label,() => life.live() && ticket === generation && (!busy || canClose) && action());
            control.disabled = busy && !canClose; return control;
        }
        function close() { life.stop(); root.remove(); onClose(); }
        function lookup(query, kind) {
            if (!life.live() || busy) return;
            const ticket = ++generation, staff = path.startsWith('/sis/'), credentialLookup = kind === 'credential';
            const title = credentialLookup ? t.find_credential_decision : t.find_evaluation;
            const fieldId = `graduation-evaluation-search-${++window.graduationEvaluationSequence}`;
            const field = node('input',{ id:fieldId, class:'form-control', type:'text', maxlength:26,
                autocomplete:'off', spellcheck:'false', required:true });
            const submit = node('button',{ type:'submit',class:'btn btn-primary mt-2' },title);
            const form = node('form',{ class:'record-section' },
                node('label',{ for:fieldId,class:'form-label' },credentialLookup ? t.credential_lookup_label
                    : staff ? t.evaluation_lookup_staff : t.evaluation_lookup_owner),
                field,submit);
            const back = () => load(query,true,kind);
            navigation.replaceChildren(local(t.close_history,close,true),local(t.back_evaluation_lookup,back));
            content.replaceChildren(form);
            notice.textContent = '';
            notice.setAttribute('role','status');
            field.focus();
            form.addEventListener('submit', event => {
                event.preventDefault();
                const live = () => life.live() && generation === ticket && form.isConnected;
                if (!live() || submit.disabled) return;
                const input = field.value.trim().toUpperCase();
                const version = !credentialLookup && /^[1-9][0-9]{0,3}$/.test(input) && Number(input) <= 2000 ? Number(input) : null;
                if (version === null && (!staff || !id(input))) {
                    notice.textContent = credentialLookup ? t.credential_reference_invalid
                        : staff ? t.evaluation_invalid_staff : t.evaluation_invalid_owner;
                    notice.setAttribute('role','alert'); focusRead(notice); return;
                }
                field.value = input; field.disabled = submit.disabled = true;
                notice.textContent = credentialLookup ? t.loading_credential_receipt : t.loading_evaluation;
                notice.setAttribute('role','status');
                void task(async () => {
                    try {
                        const data = credentialLookup ? await readCredentialDecision(path,input)
                            : version === null ? await readEvaluationReference(path,input)
                                : await request(path + 'evaluation/','POST',{version});
                        if (!live()) return;
                        if (version !== null && !validEvaluation(data,path,version)) invalid();
                        const {result,heading} = credentialLookup ? credentialDecisionCard(data, 'h4', path, scope) : evaluationCard(data);
                        if (staff && !credentialLookup) addEvaluationVerification(result, data, path, scope);
                        content.replaceChildren(result);
                        notice.textContent = '';
                        focusRead(heading);
                    } catch (error) {
                        if (!live()) return;
                        if (error.status !== 404 && denied(error,scope,root)) return;
                        notice.textContent = credentialLookup
                            ? error.status === 404 ? t.credential_receipt_missing : t.credential_receipt_failed
                            : error.status === 404 ? t.evaluation_not_found : t.evaluation_lookup_failed;
                        notice.setAttribute('role','alert'); focusRead(notice);
                    } finally { field.disabled = submit.disabled = false; }
                });
            });
        }
        function paint(message, alert = false, focus = false, focusLookup = null) {
            generation++; notice.textContent = message; notice.setAttribute('role',alert ? 'alert' : 'status');
            root.setAttribute('aria-busy',String(busy)); navigation.replaceChildren(); content.replaceChildren();
            navigation.append(local(t.close_history,close,true));
            if (failed) navigation.append(local(t.retry_history,() => load(failed,true)));
            const finders = {};
            if (accepted) {
                const { query,data } = accepted;
                if (lookupAllowed) {
                    finders.evaluation = local(t.find_evaluation,() => lookup(query,'evaluation'));
                    navigation.append(finders.evaluation);
                }
                if (credentialLookupAllowed) {
                    finders.credential = local(t.find_credential_decision,() => lookup(query,'credential'));
                    navigation.append(finders.credential);
                }
                navigation.append(local(t.refresh_history,() => load(query,true)));
                if (query.stack.length) navigation.append(local(t.previous_history,() => {
                    accepted = query.stack.at(-1); failed = null; paint(format('history_ready',{count:accepted.data.items.length}),false,true);
                }));
                if (data.next_cursor && query.stack.length < 199) navigation.append(local(t.more,() => load({
                    cursor:data.next_cursor,after:query.after + data.items.length,through:data.through_version,
                    stack:[...query.stack,{query,data}],
                },true)));
                if (data.next_cursor && query.stack.length >= 199) navigation.append(text(t.history_limit));
                const names = { eligibility:t.eligibility,confer:t.conferred,correct:t.corrected,revoke:t.revoked };
                const list = node('section',{'aria-label':t.history},node('h3', {class:'h5'},t.history),text(t.history_note),
                    text(format('history_position',{page:query.stack.length + 1,through:data.through_version,current:data.current_version})),text(t.history_cutoff));
                if (!data.items.length) list.append(text(t.history_empty));
                data.items.forEach(item => {
                    const entry = card(node('h4',{class:'h6'},names[item.action]),text(`${t.recorded}: ${item.recorded_at}`));
                    if (item.credential) entry.append(...credential(item.credential,'h5').childNodes);
                    if (item.eligible !== null) entry.append(text(item.eligible ? t.eligible : t.deferred));
                    if (item.evaluation_version) entry.append(evaluation(item,path,scope));
                    list.append(entry);
                });
                content.append(list);
            }
            navigation.append(local(t.fresh_history,() => load(fresh(),true)));
            if (focus) focusRead(finders[focusLookup] || notice);
        }
        async function load(query, focus = false, focusLookup = null) {
            if (!life.live() || busy) return;
            busy = true; failed = null; paint(t.history_loading);
            try {
                const read = async () => {
                    const data = await request(path + 'history/','POST',{cursor:query.cursor});
                    if (life.live() && !valid(data,query)) invalid();
                    return data;
                };
                const data = path.startsWith('/sis/') ? await controls(scope).guard(read) : await read();
                if (!life.live()) return;
                accepted = {query,data}; busy = false; paint(format('history_ready',{count:data.items.length}),false,focus,focusLookup);
            } catch (error) {
                if (!life.live() || denied(error,scope,root)) return;
                busy = false; failed = query; paint(accepted ? t.history_retained : t.history_failed,true,true);
            }
        }
        void load(fresh()); return { close };
    }

    function historyAction(host,path,scope,isCurrent,initial = false, lookupAllowed = true, credentialLookupAllowed = false) {
        let view = null;
        const toggle = () => {
            if (!isCurrent()) return;
            if (view) view.close();
            else { launch.setAttribute('aria-expanded','true'); view = history(host,path,scope,() => {
                view = null; launch.setAttribute('aria-expanded','false'); if (launch.isConnected) launch.focus();
            },lookupAllowed,credentialLookupAllowed); }
        };
        const launch = btn(t.history,toggle);
        launch.setAttribute('aria-expanded','false');
        if (initial) queueMicrotask(toggle);
        return launch;
    }

    async function owner(host, path, { direct = false } = {}) {
        host.replaceChildren();
        let initiallyOpen = direct;
        await currentView(host,path,() => request(path,'GET'),(data,root,isCurrent) => {
            const historyHost = node('div');
            if (direct && (!label(data.pursuit_program?.code,100) || !label(data.pursuit_program?.title,300))) invalid();
            root.append(node('h2',{class:'h4'},t.title),
                ...(direct ? [text(`${t.current_pursuit_program} · ${data.pursuit_program.code} · ${data.pursuit_program.title}`)] : []),
                status(data),historyAction(historyHost,path,host,isCurrent,initiallyOpen),historyHost);
            initiallyOpen = false;
        });
    }

    async function open(student, pursuit, back, returnLabel = t.back, observed = null, progressSource = null) {
        const body = ui.openDrawer(t.title,t.details,{ record:null,studentId:student,pendingPrivacy:true });
        const returnControl = btn(returnLabel,() => active(body)
            && returnControl.closest('.offcanvas') === body.closest('.offcanvas') && back()); body.append(returnControl);
        await currentView(body,base(student,pursuit),() => currentRecord(body,student,pursuit),(data,root,isCurrent) => {
            const guarded = action => () => isCurrent() && action();
            ui.bindPrivacy?.(body,student);
            root.append(card(node('h3',{class:'h5'},data.identity.name),text(data.identity.institutional_id)),text(t.help),status(data));
            const actions = node('div',{class:'inline-actions mb-3'});
            if (data.can_review && !data.credential) {
                const preset = progressSource ? {
                    ...data.eligibility?.proposal,
                    awarded_on: progressSource.summary.as_of_date,
                    progress_reference: progressSource.id,
                } : null;
                actions.append(btn(t.review_eligibility, guarded(() =>
                    edit(student, pursuit, data, 'eligibility', back, preset, returnLabel, progressSource))));
            }
            if (data.can_confer) {
                if (data.eligibility?.eligible) actions.append(btn(t.confer,guarded(() => edit(student,pursuit,data,'confer',back,null,returnLabel)),true));
                if (data.credential) actions.append(btn(t.correct,guarded(() => edit(student,pursuit,data,'correct',back,null,returnLabel))),
                    btn(t.revoke,guarded(() => edit(student,pursuit,data,'revoke',back,null,returnLabel))));
                actions.append(btn(t.queue,guarded(() => queue(() => open(student,pursuit,back,returnLabel)))));
            }
            const historyHost = node('div'); actions.append(historyAction(historyHost,base(student,pursuit),body,isCurrent,false,data.can_review || data.can_confer,data.can_confer));
            root.append(actions,historyHost);
        },observed);
    }

    function summary(review) {
        const s = review.summary;
        return card(s.identity ? text(`${s.identity.name} · ${s.identity.institutional_id}`) : null,
            node('h3', { class: 'h5' }, s.proposal?.title || t.title),
            s.proposal ? text(`${t.awarded_on}: ${s.proposal.awarded_on}`) : null,
            s.term ? text(`${t.term}: ${s.term.code}`) : null,
            s.proposal?.honors ? text(`${t.honors}: ${s.proposal.honors}`) : null,
            s.eligible === null ? null : text(s.eligible ? t.eligible_summary : t.deferred_summary),
            review.request?.progress_reference
                ? text(format('progress_reference', { reference: review.request.progress_reference })) : null,
            s.progress ? node('ul', {}, ...s.progress.components.map(c => node('li', {},
                c.context.name))) : null,
            s.closes_pursuit ? text(t.close_help) : null,
            review.action === 'revoke' ? text(t.revoke_help) : null);
    }

    async function edit(student, pursuit, data, action, back, preset = null, returnLabel = t.back, progressSource = null) {
        const names = { eligibility: t.review_eligibility, confer: t.confer, correct: t.correct, revoke: t.revoke };
        const body = ui.openDrawer(names[action], t.title, { studentId: student });
        const reopen = () => open(student, pursuit, back, returnLabel, null, progressSource);
        body.append(btn(t.back, reopen), text(t.academic_help));
        const existing = data.credential?.proposal || data.eligibility?.proposal || {};
        const fields = action === 'eligibility' ? [
            ['title', t.credential_title], ['awarded_on', t.awarded_on, 'date'], ['term_id', t.term, 'lookup', 'terms'],
            ['honors', t.honors, 'text', '', false], ['attested', t.attested, 'checkbox'],
            ['history_acknowledged', t.history_acknowledged, 'checkbox'],
            ['progress_reference', t.progress_reference_label, 'text', '', false],
        ] : action === 'correct' ? [['title', t.credential_title], ['honors', t.honors, 'text', '', false]] : [];
        fields.push(['reason', t.reason, 'textarea']);
        const form = await ui.buildForm(fields, preset || { ...existing, awarded_on: existing.awarded_on || new Date().toLocaleDateString('en-CA') });
        if (!active(body)) return;
        form.elements.reason.maxLength = 1000;
        for (const key of ['title', 'honors']) if (form.elements[key]) form.elements[key].maxLength = 200;
        if (form.elements.awarded_on) form.elements.awarded_on.max = new Date().toLocaleDateString('en-CA');
        if (form.elements.progress_reference) form.elements.progress_reference.maxLength = 26;
        const content = card(action === 'eligibility' ? text(t.date_help) : null,
            action === 'correct' ? text(t.correct_help) : null, action === 'revoke' ? text(t.revoke_help) : null);
        while (form.firstChild) content.append(form.firstChild);
        const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, t.review);
        form.append(content, submit);
        let busy = false, revision = 0;
        form.addEventListener('input', () => { revision++; });
        form.addEventListener('change', () => { revision++; });
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (!active(body) || busy || !form.reportValidity()) return;
            busy = submit.disabled = true;
            task(async () => {
                try {
                    const values = Object.fromEntries(new FormData(form));
                    for (const key of ['attested', 'history_acknowledged']) values[key] = Boolean(form.elements[key]?.checked);
                    const command = action === 'eligibility' ? { proposal: { title: values.title.trim(),
                        awarded_on: values.awarded_on, term_id: values.term_id, honors: values.honors.trim() },
                        attested: values.attested, history_acknowledged: values.history_acknowledged }
                        : action === 'correct' ? { title: values.title.trim(), honors: values.honors.trim() } : {};
                    if (action === 'eligibility' && values.progress_reference.trim()) {
                        command.progress_reference = values.progress_reference.trim().toUpperCase();
                    }
                    const ticket = ++revision;
                    const reviewed = await controls(body).guard(async () => {
                        const result = await request(base(student, pursuit) + 'review/', 'POST', { action, request: command, reason: values.reason });
                        if (result.student_id !== student || result.pursuit_id !== pursuit
                            || result.request?.progress_reference !== command.progress_reference)
                            throw Object.assign(new Error(controls(body).labels.denied), { status: 403 });
                        return result;
                    });
                    if (!active(body) || !form.isConnected || ticket !== revision) return;
                    const confirm = ui.openDrawer(t.review, t.title, { studentId: student });
                    const inspect = async host => {
                        const fresh = await currentRecord(host, student, pursuit);
                        if (active(host)) return open(student, pursuit, back, returnLabel, fresh, progressSource);
                    };
                    confirmation(confirm, base(student, pursuit) + 'confirm/', reviewed,
                        [summary(reviewed), text(reviewed.reason), ...(action === 'eligibility' ? [
                            text(format('evaluation_reference', { reference: reviewed.operation_id })), text(t.evaluation_keep_reference),
                        ] : [
                            text(format('credential_decision_reference',{reference:reviewed.operation_id})),
                            text(t.credential_keep_reference),
                        ])], {
                            revise: async host => {
                                const fresh = await controls(host).guard(async () => {
                                    const current = await currentRecord(host, student, pursuit);
                                    if (current && !(action === 'eligibility' ? current.can_review : current.can_confer))
                                        throw Object.assign(new Error(controls(host).labels.denied), { status: 403 });
                                    return current;
                                });
                                if (active(host))
                                    return edit(student, pursuit, fresh, action, back, values, returnLabel, progressSource);
                            }, inspect,
                            verify: host => currentRecord(host, student, pursuit),
                            checkSaved: action === 'eligibility' ? {
                                label: t.check_saved_evaluation, failed: t.check_saved_evaluation_failed,
                                read: async () => {
                                    const evaluation = await readEvaluationReference(base(student, pursuit), reviewed.operation_id);
                                    if (evaluation.progress_reference !== reviewed.request.progress_reference) invalid();
                                    return { evaluation };
                                },
                            } : {
                                label: t.check_saved_credential_decision, failed: t.check_saved_credential_failed,
                                read: async () => ({decision:await readCredentialDecision(base(student,pursuit),reviewed.operation_id,action)}),
                            },
                            saved: fresh => {
                                if (!fresh?.evaluation && !fresh?.decision) return open(student, pursuit, back, returnLabel, fresh);
                                const {result,heading} = fresh.evaluation ? evaluationCard(fresh.evaluation,'h3')
                                    : credentialDecisionCard(fresh.decision,'h3',base(student,pursuit),body);
                                confirm.replaceChildren(fresh.evaluation ? text(t.historical_evaluation_help) : null,
                                    result,btn(t.back_current_graduation,
                                    () => open(student,pursuit,back,returnLabel)));
                                focusRead(heading);
                            },
                        });
                } catch (error) {
                    if (active(body) && !denied(error, body, form)) throw error;
                } finally { busy = submit.disabled = false; }
            });
        });
        body.append(form);
    }

    const validCandidate = item => item && id(item.student_id) && id(item.pursuit_id)
        && label(item.name,500) && label(item.student_number,200) && proposal(item.proposal);
    function validCandidatePage(page, after) {
        if (page?.after !== after || !Array.isArray(page.items) || page.items.length > 10
            || !(page.next_after === null || id(page.next_after))) return false;
        let previous = after;
        for (const item of page.items) {
            if (!validCandidate(item) || previous && item.pursuit_id <= previous) return false;
            previous = item.pursuit_id;
        }
        return page.next_after === null || page.items.length === 10 && page.next_after === previous;
    }
    async function candidatePage(host, after) {
        return controls(host).guard(async () => {
            const page = await request('/sis/graduation-conferral/page/','POST',{after});
            if (active(host) && !validCandidatePage(page,after)) invalid();
            return page;
        });
    }
    async function readGroupReceipt(reference, expected = null) {
        if (!id(reference)) invalid();
        const data = await request(`/sis/graduation-conferral/receipts/${reference}/`);
        if (data?.group_id !== reference || !Array.isArray(data.items) || data.items.length < 1 || data.items.length > 10
            || data.items.some(row => !id(row?.student_id) || !id(row?.pursuit_id) || !id(row?.operation_id)
                || !validCredential(row?.credential))
            || new Set(data.items.map(row => row.pursuit_id)).size !== data.items.length
            || new Set(data.items.map(row => row.operation_id)).size !== data.items.length
            || expected && (expected.length !== data.items.length || expected.some((row, index) =>
                ['student_id','pursuit_id','operation_id'].some(key => row[key] !== data.items[index][key])))) invalid();
        return data;
    }

    function showGroupReceipt(host, result, back) {
        const heading = node('h3',{tabindex:'-1'},t.saved_group);
        const privacy = window.createStudentPrivacyChecks(ui, host, active);
        host.replaceChildren(heading,text(format('group_reference',{reference:result.group_id})),text(t.saved_group_help),
            ...(privacy ? [privacy.panel] : []),
            ...result.items.map(item => card(credential(item.credential,'h4'),
                text(format('credential_decision_reference',{reference:item.operation_id})),
                privacy?.button(item.student_id, `${item.credential.proposal.title} · ${item.operation_id}`))),
            btn(t.queue,back));
        focusRead(heading);
    }

    function findGroupReceipt(back) {
        const host = ui.openDrawer(t.find_saved_group,t.queue,{skipPrivacy:true,record:null});
        const form = node('form',{class:'record-form'});
        const reference = node('input',{id:'graduation-group-reference',class:'form-control',
            type:'text',required:true,maxlength:26,pattern:'[0-7][0-9A-HJKMNP-TV-Z]{25}',autocomplete:'off',spellcheck:'false'});
        const notice = node('p',{role:'status',tabindex:'-1'});
        const submit = node('button',{type:'submit',class:'btn btn-primary mt-3'},t.check_saved_group);
        form.append(node('label',{for:reference.id,class:'form-label'},t.group_reference_label),reference,submit,notice);
        host.append(form,btn(t.queue,back));
        focusRead(reference);
        let busy = false;
        form.addEventListener('submit',event => {
            event.preventDefault();
            if (busy || !active(host) || !form.reportValidity()) return;
            busy = true; submit.disabled = true; reference.readOnly = true;
            notice.setAttribute('role','status'); notice.textContent = t.loading;
            task(async () => {
                try {
                    const result = await readGroupReceipt(reference.value);
                    if (active(host) && host.contains(form)) showGroupReceipt(host,result,back);
                } catch (error) {
                    if (!active(host) || !host.contains(form) || error.status !== 404 && denied(error,host,form)) return;
                    notice.setAttribute('role','alert'); notice.textContent = t.group_receipt_failed; focusRead(notice);
                } finally { busy = false; submit.disabled = false; reference.readOnly = false; }
            });
        });
    }

    async function queue(back, seed = null, observed = null) {
        const saved = seed || {after:null,trail:[],selected:[],reason:'',focus:null};
        const body = ui.openDrawer(t.queue,t.title,{skipPrivacy:true,record:null});
        const root = node('section',{'data-conferral-queue':''}); body.append(root);
        let selected = new Map(), accepted = null, failed = null, busy = false, reviewing = false, generation = 0, revision = 0;
        let transferring = false, returning = saved.focus, finder = null;
        const reason = node('textarea',{id:'graduation-group-reason',class:'form-control',rows:3,required:true,maxlength:1000});
        const status = node('p',{role:'status',tabindex:'-1','aria-live':'polite',class:'form-text'});
        const navigation = node('nav',{class:'inline-actions mb-3','aria-label':t.queue_pages}), candidates = node('div');
        const chosen = node('section',{'aria-label':t.selected}), form = node('form',{class:'record-form'});
        const submit = node('button',{type:'submit',class:'btn btn-primary mt-3'},t.review_group);
        const life = lifecycle(root,body,() => {selected.clear(); accepted = null; failed = null; reason.value = ''; generation++; cleanup();});
        function dirty() {return selected.size > 0 || reason.value.length > 0;}
        function leave() {return transferring || !life.live() || !dirty() || window.confirm(t.queue_leave);}
        const drawer = body.closest('.offcanvas');
        const hiding = event => {if (life.live() && !leave()) event.preventDefault();};
        const navigating = event => {
            if (life.live() && event.target.closest?.('a[href]') && !leave()) {event.preventDefault();event.stopImmediatePropagation();}
        };
        const unloading = event => {if (life.live() && dirty()) {event.preventDefault();event.returnValue = '';}};
        function cleanup() {
            drawer?.removeEventListener('hide.bs.offcanvas',hiding); document.removeEventListener('click',navigating,true);
            window.removeEventListener('beforeunload',unloading);
        }
        drawer?.addEventListener('hide.bs.offcanvas',hiding); document.addEventListener('click',navigating,true);
        window.addEventListener('beforeunload',unloading);
        if (!(saved.after === null || id(saved.after)) || !Array.isArray(saved.trail) || saved.trail.length > 49
            || saved.trail.some(cursor => cursor !== null && !id(cursor)) || !Array.isArray(saved.selected)
            || saved.selected.length > 10 || saved.selected.some(item => !validCandidate(item))
            || new Set(saved.selected.map(item => item.pursuit_id)).size !== saved.selected.length
            || !label(saved.reason,1000,true) || !(saved.focus === null || id(saved.focus))) {
            await controls(body).guard(() => invalid()).catch(() => {}); return;
        }
        selected = new Map(saved.selected.map(item => [item.pursuit_id,item])); reason.value = saved.reason;
        const privacy = window.createStudentPrivacyChecks(ui, root, () => life.live() && !busy && !reviewing);
        root.append(text(t.queue_help),text(t.queue_draft_help),status,navigation,
            ...(privacy ? [privacy.panel] : []),candidates,chosen,form);
        form.append(card(node('label',{for:reason.id,class:'form-label'},t.reason),reason),submit);
        reason.addEventListener('input',() => {
            if (!life.live()) return;
            revision++; if (finder) finder.disabled = dirty() || busy || reviewing;
        });
        const capture = (focus = null) => ({after:accepted ? accepted.query.after : saved.after,
            trail:[...(accepted?.query.trail || saved.trail)],selected:[...selected.values()].map(item => ({...item,proposal:{...item.proposal}})),
            reason:reason.value,focus});
        function local(label, run, allowBusy = false) {
            const ticket = generation;
            const control = btn(label,() => life.live() && ticket === generation && (allowBusy || !busy && !reviewing) && run());
            control.disabled = !allowBusy && (busy || reviewing); return control;
        }
        function message(value, alert = false, focus = false) {
            status.textContent = value; status.setAttribute('role',alert ? 'alert' : 'status'); if (focus) focusRead(status);
        }
        function selection() {
            privacy?.clear();
            chosen.replaceChildren(node('h3',{class:'h6'},format('queue_selected',{count:selected.size})));
            for (const item of selected.values()) {
                const remove = local(format('queue_remove',{name:item.name}),() => {
                    selected.delete(item.pursuit_id); revision++; paint(format('queue_selected',{count:selected.size}),false,true);
                });
                chosen.append(node('div',{class:'record-section mb-2'},text(`${item.name} · ${item.student_number}`),remove,
                    busy || reviewing ? null : privacy?.button(item.student_id, `${item.name} · ${item.student_number}`)));
            }
            submit.disabled = busy || reviewing || !selected.size;
            if (finder) finder.disabled = dirty() || busy || reviewing;
        }
        function paint(value, alert = false, focus = false) {
            generation++; navigation.replaceChildren(); candidates.replaceChildren();
            root.setAttribute('aria-busy',String(busy || reviewing)); message(value,alert);
            navigation.append(local(t.back,() => {if (leave()) {transferring = true;return back();}},true));
            finder = local(t.find_saved_group,() => {
                if (dirty()) return;
                const retained = capture(); transferring = true;
                return findGroupReceipt(() => queue(back,retained));
            });
            navigation.append(finder);
            if (failed) navigation.append(local(t.queue_retry,() => load(failed,true)));
            if (accepted) {
                const {query,data} = accepted;
                navigation.append(local(t.queue_refresh,() => load(query,true)));
                if (query.trail.length) navigation.append(local(t.previous,() => load({after:query.trail.at(-1),trail:query.trail.slice(0,-1)},true)));
                if (data.next_after && query.trail.length < 49) navigation.append(local(t.next,() => load({after:data.next_after,trail:[...query.trail,query.after]},true)));
                if (data.next_after && query.trail.length >= 49) navigation.append(text(t.queue_bound));
                candidates.append(text(format('queue_position',{page:query.trail.length + 1})));
                if (!data.items.length) candidates.append(text(t.queue_empty));
                for (const item of data.items) {
                    const check = node('input',{type:'checkbox',id:`conferral-${item.pursuit_id}`,class:'form-check-input',
                        checked:selected.has(item.pursuit_id),disabled:busy,'data-conferral-candidate':item.pursuit_id});
                    const ticket = generation;
                    check.addEventListener('change',() => {
                        if (!life.live() || busy || ticket !== generation) return;
                        if (check.checked && selected.size >= 10) {check.checked = false;message(t.queue_limit,true,true);return;}
                        if (check.checked) selected.set(item.pursuit_id,item); else selected.delete(item.pursuit_id);
                        revision++; selection();
                    });
                    const details = local(t.details,() => {
                        const state = capture(item.pursuit_id); transferring = true;
                        return open(item.student_id,item.pursuit_id,() => queue(back,state),t.back_queue);
                    });
                    details.dataset.conferralDetails = item.pursuit_id;
                    candidates.append(card(node('div',{class:'form-check'},check,node('label',{class:'form-check-label fw-semibold',for:check.id},
                        `${item.name} · ${item.student_number}`)),text(`${item.proposal.title} · ${item.proposal.awarded_on}`), details,
                        busy || reviewing ? null : privacy?.button(item.student_id, item.name)));
                }
            }
            navigation.append(local(t.queue_first,() => load({after:null,trail:[]},true)));
            selection();
            if (focus) {
                const target = returning ? candidates.querySelector(`[data-conferral-details="${returning}"]`) : null;
                focusRead(target || status);
            }
        }
        async function load(query, focus = false, initial = null) {
            if (!life.live() || busy || reviewing || query.trail.length > 49) return;
            busy = true; failed = null; paint(t.queue_loading);
            try {
                const page = initial ?? await candidatePage(body,query.after);
                if (!life.live()) return;
                if (!validCandidatePage(page,query.after)) {await controls(body).guard(() => invalid());return;}
                for (const item of page.items) if (selected.has(item.pursuit_id)) {
                    if (selected.get(item.pursuit_id).student_id !== item.student_id) {await controls(body).guard(() => invalid());return;}
                    selected.set(item.pursuit_id,item);
                }
                accepted = {query:{after:query.after,trail:[...query.trail]},data:page}; busy = false;
                const moved = returning && !page.items.some(item => item.pursuit_id === returning);
                paint(moved ? t.queue_moved : format('queue_count',{count:page.items.length}),false,focus);
                returning = null;
            } catch (error) {
                if (!life.live() || denied(error,body,root)) return;
                busy = false; failed = {after:query.after,trail:[...query.trail]}; paint(accepted ? t.queue_retained : t.queue_failed,true,true);
            }
        }
        form.addEventListener('submit',event => {
            event.preventDefault();
            if (!life.live() || busy || reviewing || !form.reportValidity()) return;
            if (!selected.size) {message(t.choose,true,true);return;}
            const retained = capture(), selectionIds = [...selected.values()].map(item => ({student_id:item.student_id,pursuit_id:item.pursuit_id}));
            const ticket = ++revision; reviewing = true; paint(t.loading);
            task(async () => {
                try {
                    const reviewed = await controls(body).guard(async () => {
                        const result = await request('/sis/graduation-conferral/review/','POST',{candidates:selectionIds,reason:retained.reason});
                        if (!id(result?.group_id) || !Array.isArray(result.reviews) || result.reviews.length !== selectionIds.length
                            || new Set(result.reviews.map(row => `${row.student_id}/${row.pursuit_id}`)).size !== selectionIds.length
                            || result.reviews.some((row,index) => !id(row.operation_id) || row.action !== 'confer'
                                || !label(row.summary?.identity?.name,500) || !label(row.summary.identity.institutional_id,200)
                                || selectionIds[index].student_id !== row.student_id
                                || selectionIds[index].pursuit_id !== row.pursuit_id)) invalid();
                        return result;
                    });
                    if (!life.live() || ticket !== revision) return;
                    transferring = true;
                    const confirm = ui.openDrawer(t.confirm_group,t.queue,{skipPrivacy:true,record:null});
                    const read = host => candidatePage(host,retained.after);
                    const cleared = {...retained,selected:[],reason:'',focus:null};
                    const privacy = window.createStudentPrivacyChecks(ui, confirm, active);
                    const summaries = reviewed.reviews.map(review => {
                        const section = summary(review);
                        if (privacy) section.append(privacy.button(review.student_id, review.summary.identity.name));
                        return section;
                    });
                    confirmation(confirm,'/sis/graduation-conferral/confirm/',{reviews:reviewed.reviews},
                        [text(t.queue_help), ...summaries, ...(privacy ? [privacy.panel] : []), text(reviewed.reviews[0].reason),
                            text(format('group_reference',{reference:reviewed.group_id})),text(t.group_keep_reference)],{
                            revise:async host => {const current = await read(host);if (active(host)) return queue(back,retained,current);},
                            inspect:async host => {const current = await read(host);if (active(host)) return queue(back,{...retained,selected:[],reason:'',focus:null},current);},
                            verify:read,
                            checkSaved:{ label:t.check_saved_group, failed:t.group_receipt_failed,
                                read:async () => ({group:await readGroupReceipt(reviewed.group_id,reviewed.reviews)}) },
                            saved:async current => {
                                if (current?.group) return showGroupReceipt(confirm,current.group,() => queue(back,cleared));
                                await queue(back,cleared,current);ui.notify?.(t.group_saved);
                            },
                            label:t.confirm_group,
                        });
                } catch (error) {
                    if (life.live() && !denied(error,body,root)) message(t.review_stale,true,true);
                } finally {
                    reviewing = false;
                    if (life.live()) paint(status.textContent,status.getAttribute('role') === 'alert');
                }
            });
        });
        await load({after:saved.after,trail:[...saved.trail]},Boolean(saved.focus),observed);
    }
    function fromRecordedProgress(student, pursuit, source, back) {
        if (!id(source?.id) || !date(source?.summary?.as_of_date)) invalid();
        return open(student, pursuit, back, t.back_recorded_progress, null, source);
    }
    return { open, queue, owner, ownerEvaluation, fromRecordedProgress };
};
window.graduationEvaluationSequence = 0;
