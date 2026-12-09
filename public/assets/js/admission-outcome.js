/* First outcomes and corrections share private review, evidence and original-proof recovery. */
window.createAdmissionOutcome = function (ui) {
    'use strict';
    const { node, request, task, notify, openDrawer, buildForm, formData, labels: L, onReturn, onComplete } = ui;
    const active = window.privateWorkflowActive;
    const text = (key, values = {}) => L[key].replace(/\{([a-z_]+)\}/g, (_, name) => String(values[name] ?? ''));
    const button = (label, run) => {
        const control = node('button', { type: 'button', class: 'btn btn-outline-secondary' }, label);
        control.addEventListener('click', () => task(run)); return control;
    };
    function protect(body, leave) {
        const drawer = body.closest('.offcanvas');
        const detach = () => drawer?.removeEventListener('hide.bs.offcanvas', leaving);
        const leaving = event => {
            if (!body.isConnected) { detach(); return; }
            if (!leave()) event.preventDefault();
        };
        drawer?.addEventListener('hide.bs.offcanvas', leaving);
    }
    async function open(application, accept, preset = {}, previous = null) {
        const correction = previous !== null;
        const base = `/sis/applications/${application}/decision/${correction ? 'correction/' : ''}`;
        const body = openDrawer(text(correction ? 'correction_title' : accept ? 'accept_title' : 'reject_title'),
            text(correction ? 'correction_context' : 'decision_context'));
        const content = node('div'), status = node('p', { role: 'status', 'aria-live': 'polite' });
        let form = null, evidence = null, busy = true;
        const decisions = window.createPrivateDecisionControls({ node, task, root: content, status,
            onDenied: () => { form = null; evidence = null; busy = false; } });
        const leave = () => !busy && (evidence?.beforeLeave() ?? true)
            && (!form || (!form.elements.reason.value.trim() && !evidence.hasSelection())
            || window.confirm(text('leave')));
        body.append(button(text('back'), () => leave() && onReturn()), content);
        content.append(status, node('p', {}, correction ? text('correction_help', {
            previous, target: accept ? 'accepted' : 'rejected',
        }) : text('decision_help')));
        protect(body, leave);
        const fields = [['reason', text(correction ? 'correction_reason' : 'decision_reason'), 'textarea']];
        try {
            const loaded = await decisions.guard(() => buildForm(fields, preset, { layout: 'decision_reason' }));
            if (!active(content)) return;
            form = loaded;
            form.elements.reason.required = true; form.elements.reason.maxLength = 10000;
            const evidenceHost = node('section', { class: 'record-section' });
            const documents = window.createAdmissionDocuments({ node, request: (...args) => decisions.guard(() => request(...args)),
                task, notify, evidenceLabels: ui.evidenceLabels });
            evidence = documents.evidence(evidenceHost, application, preset.documents || []);
            const review = node('button', { type: 'submit', class: 'btn btn-primary' }, text(correction ? 'correction_review' : 'decision_review'));
            const controls = node('fieldset', {}, node('legend', { class: 'visually-hidden' }, text('details')));
            controls.append(...form.childNodes, evidenceHost, review); form.append(controls); content.append(form);
            form.addEventListener('submit', event => {
                event.preventDefault();
                task(async () => {
                    if (busy || controls.disabled || !active(form) || !form.reportValidity()) return;
                    const selected = evidence.selection();
                    if (selected === null) return;
                    const data = { ...formData(form, fields), documents: selected };
                    const submitted = form; busy = true; controls.disabled = true;
                    try {
                        const preview = await decisions.guard(() => request(base + 'review/', 'POST', {
                            ...data, decision: accept ? 'accept' : 'reject',
                        }));
                        if (!active(submitted)) return;
                        confirm(application, accept, data, previous, base, preview, documents);
                    } finally { busy = false; if (active(submitted)) controls.disabled = false; }
                }, review);
            });
        } finally { busy = false; }
    }
    function confirm(application, accept, data, previous, base, preview, documents) {
        const correction = previous !== null;
        const label = text(correction ? 'correction_confirm' : accept ? 'accept_confirm' : 'reject_confirm');
        const body = openDrawer(correction ? text('correction_confirm_title') : label,
            text(correction ? 'correction_reviewed' : 'decision_reviewed'));
        const content = node('div'), status = node('p', { role: 'status', 'aria-live': 'polite' });
        let denied = false;
        const decisions = window.createPrivateDecisionControls({ node, task, root: content, status,
            onDenied: () => { denied = true; data = null; } });
        const leave = () => !decisions.pending && (denied || window.confirm(text('leave')));
        body.append(button(text('back'), () => leave() && onReturn()), content);
        protect(body, leave);
        const revise = button(text(correction ? 'correction_revise' : 'decision_revise'), () =>
            !decisions.pending && !denied && open(application, accept, data, previous));
        const heading = node('h3', { tabindex: '-1' }, correction ? `${preview.before.status} → ${preview.status}`
            : `${preview.person.given_name} ${preview.person.family_name} · ${preview.status}`);
        content.append(status, revise, heading,
            node('p', {}, correction ? `${preview.person.given_name} ${preview.person.family_name} · ${preview.person.institutional_id}`
                : text('institutional_id', { id: preview.person.institutional_id })),
            node('p', { class: 'text-break' }, `${preview.source.program_code} · ${preview.source.program_title} · ${preview.source.entry_term_code}`));
        if (correction) content.append(node('p', {}, text(preview.before.history_recorded ? 'recorded' : 'unknown')));
        else content.append(node('p', {}, preview.source.submission ? text('form', {
            name: preview.source.submission.form_name, version: preview.source.submission.form_version,
        }) : text('direct')));
        content.append(node('p', {}, text('effective', { date: preview.effective_on })),
            node('p', {}, text(accept ? 'accept_effect' : 'reject_effect')),
            node('p', { class: 'private-text text-break', style: 'white-space: pre-wrap' }, data.reason));
        if (preview.answers_review) {
            const retained = preview.answers_review;
            content.append(node('section', { class: 'record-section' }, node('h4', { class: 'h6' }, text('answers')),
                node('p', { class: 'form-text' }, text('resubmitted', { date: retained.submitted_at })),
                window.createApplicationAnswerReview({ fields: retained.form.fields, layout: retained.form.layout || [], answers: retained.answers })));
        }
        if (preview.checklist) content.append(window.createAdmissionReadiness({ node }).staff(preview.checklist));
        documents.summary(content, preview.evidence ?? null);
        decisions.mount(content, { label, revise: [revise],
            commit: async () => {
                await request(base + 'commit/', 'POST', { review_token: preview.review_token });
                if (!active(content)) return null;
                return request(`/sis/applications/${application}/review/`);
            }, saved: async observed => {
                if (!active(content)) return;
                data = null; notify(text(correction ? 'correction_saved' : 'decision_saved')); await onComplete(observed);
            },
        });
        heading.focus();
    }
    return { open };
};
