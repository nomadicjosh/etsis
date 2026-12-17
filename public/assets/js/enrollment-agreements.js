/* Versioned private enrollment agreements. Drafts and review grants remain in page memory. */
window.createEnrollmentAgreements = function (ui) {
    'use strict';
    const {node,request,task,labels:L} = ui, staff = Boolean(ui.staff), views = new WeakMap();
    const base = staff ? '/sis' : '/portal/api', endpoint = base + '/agreements/';
    const active = root => window.privateWorkflowActive(root);
    const key = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const text = value => node('p',{class:'text-break',style:'white-space:pre-wrap'},value);
    const card = (...items) => node('section',{class:'record-section bg-white border rounded p-2 p-sm-3 mb-3 text-break'},...items);
    let serial = 0, subject = null;
    const page = r => Array.isArray(r?.items) && r.items.length <= 20
        && (r.next_after === null || key(r.next_after));
    const recordPage = (result, after) => page(result) && result.after === after
        && result.items.every((row, index) => key(row?.id)
            && (index > 0 ? row.id > result.items[index - 1].id : after === null || row.id > after))
        && (result.next_after === null || result.items.length === 20 && result.next_after === result.items.at(-1).id);
    const statusValid = status => ['pending','signed','declined','withdrawn'].includes(status);
    const actionValid = (action,status,deadline) => status === 'pending'
        ? action === 'decide' || action === 'deadline_passed' && typeof deadline === 'string'
        : status === 'signed' ? action === 'signed_copy'
            : status === 'withdrawn' ? ['signed_copy','review_record'].includes(action) : action === 'review_record';
    const deadlineValid = value => value === null || typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value);
    const published = r => key(r?.id) && Number.isSafeInteger(r.version) && r.version > 0
        && typeof r.definition?.title === 'string' && typeof r.definition.body === 'string'
        && typeof r.definition.consent === 'string' && typeof r.definition.paper_instructions === 'string'
        && typeof r.definition.active === 'boolean';
    function controls(body) {
        if (!views.has(body)) views.set(body,window.createPrivateDecisionControls({node,task,root:body,
            status:node('p',{role:'status',tabindex:'-1','aria-live':'polite'}),
            onDenied:() => {body.removeAttribute('data-private-confirmation-pending');ui.invalidate?.(body);},
        }));
        return views.get(body);
    }
    function button(body,label,run) {
        const control = node('button',{type:'button',class:'btn btn-outline-primary me-2 mb-2'},label);
        control.addEventListener('click',() => {
            if (active(body) && !control.disabled && (body.contains(control) || body.closest('.offcanvas')?.contains(control))
                && !body.hasAttribute('data-private-confirmation-pending')) return task(run,control);
        });
        return control;
    }
    async function ready(body) {
        const surface = body.closest('.modal, .offcanvas');
        const kind = surface?.classList.contains('modal') ? 'modal' : 'offcanvas';
        if (surface && (surface.classList.contains('showing') || kind === 'modal' && !surface.classList.contains('show')))
            await new Promise(resolve => {
                const ready = () => {surface.removeEventListener('shown.bs.' + kind,ready);surface.removeEventListener('hide.bs.' + kind,ready);resolve();};
                surface.addEventListener('shown.bs.' + kind,ready);surface.addEventListener('hide.bs.' + kind,ready);
            });
    }
    async function call(body,path,method = 'GET',data,verify = () => true,invalidStatus = 403) {
        await ready(body);
        return controls(body).guard(async () => {
            try {
                const result = await request(path,method,data);
                if (!active(body)) return null;
                if (!verify(result)) throw Object.assign(new Error(),{status:invalidStatus});
                return result;
            } catch (error) {throw Object.assign(new Error(L.failed),{status:error.status});}
        });
    }
    function validHistory(record) {
        const entries = record.history;
        if (!Array.isArray(entries) || entries.length < 1 || entries.length > 3 || entries.length !== record.version) return false;
        let status = null, signed = false;
        for (const [index, entry] of entries.entries()) {
            if (entry?.version !== index + 1 || typeof entry.recorded_at !== 'string'
                || !Number.isFinite(Date.parse(entry.recorded_at))) return false;
            if (status === null && entry.action === 'assign') status = 'pending';
            else if (status === 'pending' && entry.action === 'sign') { status = 'signed'; signed = true; }
            else if (status === 'pending' && entry.action === 'decline') status = 'declined';
            else if (['pending', 'signed', 'declined'].includes(status) && entry.action === 'withdraw') status = 'withdrawn';
            else return false;
        }
        const signature = record.definition.signature;
        return record.definition.status === status && (signed ? typeof signature?.name === 'string'
            && signature.name.trim().length > 0 && typeof signature.recorded_at === 'string'
            && Number.isFinite(Date.parse(signature.recorded_at)) : signature === null);
    }
    const current = (body,id,minimumVersion = 1,priorTerm = null,successorOf = null, saved = null) => call(body,endpoint + id + '/', 'GET',undefined,
        r => r?.id === id && r.channel === (staff ? 'staff' : 'owner') && Number.isSafeInteger(r.version)
            && r.version >= minimumVersion && r.definition?.student_id === subject && published(r.definition.template)
            && typeof r.definition.recipient === 'string' && typeof r.definition.term_label === 'string'
            && statusValid(r.definition.status) && key(r.definition.term_id) && validHistory(r)
            && (r.definition.replaces_id == null || key(r.definition.replaces_id) && r.definition.replaces_id !== id)
            && (priorTerm === null || r.definition.term_id === priorTerm && r.definition.status === 'withdrawn')
            && (r.replacement_id == null || key(r.replacement_id) && r.replacement_id !== id
                && r.definition.status === 'withdrawn')
            && (successorOf === null || r.definition.replaces_id === successorOf.id
                && r.definition.term_id === successorOf.term)
            && (saved === null || r.definition.term_id === saved.term_id
                && r.definition.template.definition.title === saved.title && r.definition.template.version === saved.template_version
                && Array.isArray(r.history) && r.history[saved.version - 1]?.action === saved.action
                && r.history[saved.version - 1]?.recorded_at === saved.recorded_at)
            && (staff || deadlineValid(r.definition.deadline)
                && actionValid(r.next_action,r.definition.status,r.definition.deadline)));
    const template = (body,id,minimumVersion = 1) => call(body,endpoint + 'templates/' + id + '/', 'GET',undefined,
        r => r?.id === id && published(r) && r.version >= minimumVersion);
    async function reader(body,read,render,moveFocus = false) {
        const host = node('div'), status = node('p',{role:'status',tabindex:'-1','aria-live':'polite'}); body.append(host);
        let busy = false;
        const retry = button(body,L.retry,() => load(true));
        async function load(focus = false) {
            if (!active(body) || !body.contains(host) || busy) return;
            busy = true; status.textContent = L.loading; host.replaceChildren(status);
            try {
                const result = await read(); if (!active(body) || !body.contains(host)) return;
                host.replaceChildren(); const selected = await render(result,host);
                if (focus) {
                    host.tabIndex = -1;
                    (selected || host).focus();
                }
            } catch (error) {
                if (!active(body) || !body.contains(host) || [401,403,404].includes(error.status)) return;
                status.textContent = L.failed;status.setAttribute('role','alert');host.replaceChildren(status,retry);status.focus();
            } finally {busy = false;}
        }
        await ready(body);await load(moveFocus);
    }
    function terms(d) {
        const definition = d.template?.definition || d;
        return card(node('h3',{class:'h5'},definition.title),text(definition.body),
            ...(Number.isSafeInteger(d.template?.version) ? [text(publicationVersion(d.template))] : []),
            node('h4',{class:'h6'},L.consent),text(definition.consent),text(definition.paper_instructions));
    }
    const publicationVersion = record => L.publication_version.replace('{version}', record.version);
    const availability = enabled => enabled ? L.publication_available : L.publication_retired;
    function field(form,name,label,type = 'text',value = '',required = true,maximum = 2000) {
        const id = 'agreement-field-' + ++serial;
        const input = node(type === 'textarea' ? 'textarea' : 'input',{id,name,class:'form-control',required,
            ...(type === 'textarea' ? {rows:5,maxLength:maximum} : {type,maxLength:maximum})}); input.value = value;
        form.append(node('div',{class:'mb-3'},node('label',{for:id,class:'form-label'},label),input)); return input;
    }
    function check(form,name,label,checked = false) {
        const id = 'agreement-check-' + ++serial, input = node('input',{id,name,type:'checkbox',class:'form-check-input',checked,required:true});
        form.append(node('div',{class:'form-check mb-3'},input,node('label',{for:id,class:'form-check-label'},label))); return input;
    }
    async function receipt(body, operation, publication, review = null) {
        const student = subject, command = review?.command;
        const path = publication ? endpoint + 'templates/receipt/' : base + '/students/' + student + '/agreements/receipt/';
        const data = { operation_id: operation };
        if (review) {
            if (!/^[a-f0-9]{64}$/.test(review.request_hash)) throw new Error(L.receipt_missing);
            data.request_hash = review.request_hash;
        }
        const result = await call(body, path, 'POST', data, response => {
            const saved = response?.receipt;
            if (saved === null) return true;
            if (!key(saved?.id) || saved.operation_id !== operation || typeof saved.title !== 'string' || !saved.title
                || !Number.isSafeInteger(saved.version) || saved.version < 1 || !Number.isFinite(Date.parse(saved.recorded_at))
                || (command && (saved.id !== command.id || saved.action !== command.action || saved.version !== command.version + 1))) return false;
            if (publication) return staff && saved.action === 'publish' && typeof saved.active === 'boolean'
                && (!command || saved.active === command.input.active && saved.title === command.input.title);
            return student === subject && saved.student_id === student && key(saved.term_id)
                && typeof saved.term_label === 'string' && Number.isSafeInteger(saved.template_version) && saved.template_version > 0
                && (staff ? ['assign', 'withdraw'] : ['sign', 'decline']).includes(saved.action)
                && (!command || saved.term_id === (command.action === 'assign' ? command.input.term_id : review.comparison.term_id));
        });
        if (!result?.receipt) throw new Error(L.receipt_missing);
        return result.receipt;
    }
    async function showReceipt(saved, back) {
        const body = ui.open(L.receipt_title, saved.action === 'publish');
        const heading = node('h3', { class: 'h5', tabindex: '-1' }, {
            publish: L.receipt_published, assign: L.assigned, withdraw: L.withdrawn, sign: L.signed, decline: L.declined,
        }[saved.action]);
        body.append(heading, text(saved.title), text(L.receipt_reference + ' · ' + saved.operation_id),
            text(new Date(saved.recorded_at).toLocaleString()));
        if (saved.action === 'publish') body.append(text(publicationVersion(saved)), text(availability(saved.active)));
        else body.append(text(saved.term_label), text(publicationVersion({ version: saved.template_version })),
            text(L.receipt_history), button(body, L.receipt_current, () => show(saved.id, back, null, null, true, null, saved)));
        body.append(button(body, L.back, back));
        await ready(body);
        if (active(body)) heading.focus();
    }
    const finder = (body, publication, back) => window.privateReceiptFinder({
        node, task, body, labels: L, read: operation => receipt(body, operation, publication),
        show: saved => showReceipt(saved, back),
    });
    function reviewInstruction(body, intent, record = null) {
        const student = subject;
        return call(body, endpoint + 'review/', 'POST', intent, result => {
            const command = result?.command, comparison = result?.comparison;
            if (!key(command?.id) || !key(command.operation) || command.action !== intent.action
                || command.version !== intent.version || (intent.id !== null && command.id !== intent.id)
                || typeof command.proof !== 'string' || !command.proof || !/^[a-f0-9]{64}$/.test(command.source)
                || !/^[a-f0-9]{64}$/.test(result.request_hash) || !comparison || !command.input
                || (command.reason ?? '').trim() !== (intent.reason ?? '').trim()
                || Object.keys(command.input).length !== Object.keys(intent.input).length
                || !Object.entries(intent.input).every(([name, value]) => command.input[name] === value)) return false;
            if (intent.action === 'publish') return staff && Object.entries(intent.input).every(([name, value]) => comparison[name] === value);
            if (subject !== student) return false;
            if (intent.action === 'assign') return staff && command.input.student_id === student;
            const original = record?.definition;
            return comparison.student_id === student && comparison.term_id === original?.term_id
                && comparison.template?.id === original?.template.id && comparison.template.version === original.template.version
                && comparison.status === original.status && comparison.recipient === original.recipient
                && Object.entries(original.template.definition).every(([name, value]) => comparison.template.definition?.[name] === value);
        });
    }
    function reviewed(body,form,send,refresh,done,readCurrent,refreshOnReviewConflict = false) {
        window.mountPrivateReviewForm({node,task,button:(label,run) => button(body,label,run),root:body,form,
            controls:controls(body),labels:L,capture:() => null,refresh,refreshOnReviewConflict,
            readRecovery:{label:L.retry, message:L.recorded_read_failed},protectNavigation:true,
            send:async () => {
                const result = await send(); return {...result,review_token:result.command};
            },
            comparison:r => [node('h3',{class:'h6'},L.review_title),terms(r.comparison),
                r.command.action === 'publish' ? text(availability(r.command.input.active)) : null,
                text(({publish:L.new,assign:L.assign,sign:L.sign,decline:L.decline,withdraw:L.withdraw})[r.command.action]),r.command.input.name ? text(r.command.input.name) : null,
                r.command.reason ? text(r.command.reason) : null,
                node('p', { class: 'text-break' }, L.receipt_reference + ' · ', node('code', { class: 'text-body' }, r.command.operation)),
                text(r.command.action === 'publish' ? L.receipt_template_help : L.receipt_help)].filter(Boolean),
            checkSaved: {
                label: L.receipt_check, failed: L.receipt_missing,
                read: review => receipt(body, review.command.operation, review.command.action === 'publish', review),
            },
            commit:command => call(body,endpoint + 'confirm/','POST',{command},r => r?.id === command.id
                && r.operation_id === command.operation && r.action === command.action
                && r.version === command.version + 1,503),
            current:readCurrent,saved:async record => {ui.notify?.(L.saved);await done(record);},
        });
    }
    async function home(container,after = null,trail = [],returnTo = null,moveFocus = false) {
        if (!active(container)) return;
        const body = node('section',{'aria-label':L.title},text(L.intro));
        container.replaceChildren(body);
        const refresh = button(body,L.refresh_list,() => home(container,null,[],null,true));
        body.append(refresh);
        const expected = after === null ? null : subject;
        await reader(body,() => call(body,endpoint + (after ? '?after=' + encodeURIComponent(after) : ''),'GET',
            undefined,r => recordPage(r, after) && (expected === null || r.student_id === expected)
                && (key(r.student_id) || r.student_id === null && r.items.length === 0 && r.next_after === null)
                && r.items.every(row => typeof row.title === 'string' && typeof row.term_label === 'string'
                    && statusValid(row.status) && deadlineValid(row.deadline)
                    && actionValid(row.next_action,row.status,row.deadline))),
            (r,host) => {
                subject = r.student_id;
                if (subject) host.append(finder(body, false, ui.close));
                if (!r.items.length) host.append(text(subject === null ? L.no_student : L.empty));
                let selected = null;
                for (const row of r.items) {
                    const label = row.next_action === 'deadline_passed' ? L.review_record : L[row.next_action];
                    const open = button(body,label,() => {
                        ui.onDetailClosed(() => home(container,after,trail,row.id,true));
                        return show(row.id,ui.close);
                    });
                    if (row.id === returnTo) selected = open;
                    const headingId = 'agreement-list-row-' + ++serial;
                    const actionId = headingId + '-action';
                    const termId = headingId + '-term';
                    open.id = actionId;
                    open.setAttribute('aria-labelledby',[actionId,headingId,termId].join(' '));
                    host.append(card(node('h2',{id:headingId,class:'h5'},row.title),node('p',{id:termId},row.term_label),
                        text(row.next_action === 'deadline_passed' ? L.deadline_passed : L[row.status]),
                        row.status === 'pending' && row.deadline
                            ? node('p',{},L.sign_by + ' · ',node('time',{datetime:row.deadline},row.deadline)) : null,open));
                }
                if (trail.length) host.append(button(body,L.previous,() => home(container,trail.at(-1),trail.slice(0,-1),null,true)));
                if (r.next_after && trail.length < 49) host.append(button(body,L.next,() => home(container,r.next_after,[...trail,after],null,true)));
                else if (r.next_after) host.append(text(L.bound));
                return selected;
            },moveFocus);
    }
    async function list(student,back,after = null,trail = []) {
        if (!key(student)) return;subject = student;
        const body = ui.open(L.title);body.append(button(body,L.back,back),text(L.intro));
        if (staff && ui.can('sis:agreements:manage')) body.append(button(body,L.assign,() => assign(student,() => list(student,back,after,trail))));
        if (staff && ui.can('sis:agreements:publish')) body.append(button(body,L.templates,() => templates(() => list(student,back,after,trail))));
        await reader(body,() => call(body,`${base}/students/${student}/agreements/${after ? '?after=' + after : ''}`,
            'GET',undefined,r => recordPage(r, after) && r.student_id === student
                && r.items.every(row => typeof row.title === 'string' && typeof row.term_label === 'string'
                    && statusValid(row.status))),
        async (r,host) => {
            if (staff && ui.can('sis:agreements:manage')) host.append(finder(body, false, () => list(student, back, after, trail)));
            if (!r.items.length) host.append(text(L.empty));
            for (const row of r.items) host.append(card(node('h3',{class:'h6'},row.title),text(row.term_label),text(L[row.status]),
                button(body,L.view,() => show(row.id,() => list(student,back,after,trail)))));
            if (trail.length) host.append(button(body,L.previous,() => list(student,back,trail.at(-1),trail.slice(0,-1))));
            if (r.next_after && trail.length < 49) host.append(button(body,L.next,() => list(student,back,r.next_after,[...trail,after])));
            else if (r.next_after) host.append(text(L.bound));
        });
    }
    async function templates(back,after = null,trail = []) {
        const body = ui.open(L.templates, true),again = () => templates(back,after,trail);
        body.append(button(body,L.back,back),button(body,L.new,() => publish(null,again)));
        await reader(body,() => call(body,endpoint + 'templates/' + (after ? '?after=' + after : ''),'GET',undefined,
            r => recordPage(r, after) && r.items.every(published)),
        async (r,host) => {
            host.append(finder(body, true, again));
            if (!r.items.length) host.append(text(L.empty_templates));
            for (const row of r.items) host.append(card(node('h3',{class:'h6'},row.definition.title),
                text(publicationVersion(row)),
                text(availability(row.definition.active)),
                button(body,L.edit,() => publish(row,again))));
            if (trail.length) host.append(button(body,L.previous,() => templates(back,trail.at(-1),trail.slice(0,-1))));
            if (r.next_after && trail.length < 49) host.append(button(body,L.next,() => templates(back,r.next_after,[...trail,after])));
            else if (r.next_after) host.append(text(L.bound));
        });
    }
    async function publish(saved,back) {
        const body = ui.open(L.templates, true), form = node('form');body.append(button(body,L.back,back),text(L.publication_help));
        const values = {};
        for (const [name,maximum] of [['title',191],['body',30000],['consent',4000],['paper_instructions',4000]]) {
            values[name] = field(form,name,L[{title:'publication_title',paper_instructions:'paper'}[name] || name],
                name === 'title' ? 'text' : 'textarea',saved?.definition[name] || '',true,maximum);
        }
        const available = check(form,'active',L.active,saved?.definition.active ?? true);available.required = false;
        const reason = field(form,'reason',L.reason,'textarea');
        reviewed(body,form,() => reviewInstruction(body, {action:'publish',id:saved?.id || null,version:saved?.version || 0,
            input:{...Object.fromEntries(Object.entries(values).map(([k,input]) => [k,input.value])),active:available.checked},reason:reason.value}),
            async () => {if (saved) saved = await template(body,saved.id);else await call(body,endpoint + 'templates/');},back,
            result => template(body,result.id,result.version));
    }
    async function choices(body,host,select,path,fieldLabel,label,filter,validateRow) {
        let after = null, pages = 0, failed = false, busy = false;
        const cursors = new Set(), accepted = new Set();
        const feedback = node('p',{role:'status',tabindex:'-1','aria-live':'polite'});
        const more = button(body,L.more_named_choices.replace('{field}',fieldLabel),() => load(true));
        const retry = button(body,L.retry_named_choices.replace('{field}',fieldLabel),() => load(true));
        more.hidden = retry.hidden = true;
        host.append(feedback,more,retry);
        async function load(focus = false) {
            if (busy || !active(body) || !host.isConnected || pages >= 50) return;
            const review = focus ? select.form?.querySelector('button[type="submit"]') : null;
            if (review?.disabled) return;
            if (review) {
                select.dispatchEvent(new Event('change',{bubbles:true}));
                review.disabled = true;
            }
            const cursor = after;
            busy = true; more.hidden = retry.hidden = true;
            feedback.setAttribute('role','status');feedback.textContent = L.loading;
            if (focus) feedback.focus();
            try {
                const r = await call(body,path + (cursor ? '?after=' + cursor : ''),'GET',undefined,
                    r => page(r) && r.items.length <= 20
                        && r.after === cursor
                        && new Set(r.items.map(row => row?.id)).size === r.items.length
                        && r.items.every(row => validateRow(row) && !accepted.has(row.id))
                        && (r.next_after === null || r.items.length > 0 && r.next_after !== cursor && !cursors.has(r.next_after)));
                if (!active(body)) return;
                for (const row of r.items) {
                    accepted.add(row.id);
                    if (filter(row)) select.append(node('option',{value:row.id},label(row)));
                }
                cursors.add(cursor); after = r.next_after; pages++; failed = false;
                more.hidden = !after || pages >= 50;
                feedback.textContent = after && pages >= 50 ? L.bound
                    : !after && select.options.length === 1 && select.name === 'template_id' ? L.no_available_publications : '';
                if (focus && document.activeElement === feedback) select.focus();
            } catch (error) {
                if (!active(body) || [401,403,404].includes(error.status)) return;
                failed = true; feedback.setAttribute('role','alert');feedback.textContent = L.failed;
            } finally {
                busy = false;
                if (active(body)) {
                    retry.hidden = !failed;
                    if (review?.isConnected) review.disabled = false;
                }
            }
        }
        await load();
    }
    async function assign(student,back,replacement = null,returnFromOriginal = null) {
        const body = ui.open(L.assign),form = node('form');body.append(button(body,L.back,back));
        if (replacement) body.append(text(L.replace_help));
        const selects = {};
        const readers = [];
        body.append(form);
        for (const [name,label,path,describe,filter,validateRow] of [
            ['template_id',L.template,endpoint + 'templates/',r => `${r.definition.title} · ${publicationVersion(r)}`,
                r => r.definition.active,published],
            ['term_id',L.term,endpoint + 'terms/',r => r.code,() => true,r => key(r?.id) && typeof r.code === 'string']]) {
            if (replacement && name === 'term_id') {
                form.append(text(L.replacement_term.replace('{term}',replacement.definition.term_label)));
                continue;
            }
            const id = 'agreement-choice-' + ++serial, select = node('select',{id,name,class:'form-select',required:true},node('option',{value:''},L.choose));
            const host = node('div',{class:'mb-3'},node('label',{for:id,class:'form-label'},label),select);form.append(host);selects[name] = select;
            readers.push(choices(body,host,select,path,label,describe,filter,validateRow));
        }
        await Promise.all(readers);
        if (!active(body)) return;
        const deadline = field(form,'deadline',L.deadline,'date','',false);const reason = field(form,'reason',L.reason,'textarea');
        const input = () => ({student_id:student,term_id:replacement?.definition.term_id ?? selects.term_id.value,template_id:selects.template_id.value,
            deadline:deadline.value || null,replaces_id:replacement?.id || null});
        reviewed(body,form,() => reviewInstruction(body, {action:'assign',id:null,version:0,input:input(),reason:reason.value}),
            async () => {
                if (replacement) {
                    const original = await current(body,replacement.id,replacement.version,replacement.definition.term_id);
                    if (!original || !active(body)) return false;
                    if (original.replacement_id) {
                        await openRecordedReplacement(original,returnFromOriginal.back,returnFromOriginal.previous);
                        return false;
                    }
                } else await call(body,`${base}/students/${student}/agreements/`);
                if (selects.template_id.value) await template(body,selects.template_id.value);
            },
            r => show(r.id,back,r),r => current(body,r.id,r.version),Boolean(replacement));
    }
    function openRecordedReplacement(original,back,previous = null) {
        const {id,definition:d,replacement_id:next} = original;
        return show(next,() => show(id,back,null,null,true,previous),null,null,true,{id,term:d.term_id});
    }
    async function show(id,back,observed = null,priorTerm = null,moveFocus = false,successorOf = null,saved = null) {
        const body = ui.open(L.title);
        const backButton = button(body,priorTerm ? L.back_replacement : successorOf ? L.back_withdrawn : L.back,back);
        body.append(backButton);
        await reader(body,() => observed || current(body,id,saved?.version ?? 1,priorTerm,successorOf,saved),async (r,host) => {
            observed = null;const d = r.definition;
            host.append(text(d.recipient + ' · ' + d.term_label),
                text(!staff && r.next_action === 'deadline_passed' ? L.deadline_passed : L[d.status]),terms(d));
            if (d.deadline) host.append(text(L.deadline + ': ' + d.deadline),text(L.deadline_help));
            if (d.signature) host.append(card(node('h3',{class:'h6'},L.retained_signature),text(d.signature.name),text(d.signature.recorded_at)));
            else host.append(text(L.unsigned));
            const history = node('section',{'aria-label':L.history},node('h3',{class:'h6'},L.history));
            for (const entry of r.history || []) history.append(text((entry.action === 'assign' ? L.assigned
                : entry.action === 'sign' ? L.signed : entry.action === 'decline' ? L.declined : L.withdrawn) + ' · ' + entry.recorded_at));
            host.append(history);
            const copies = node('div',{class:'d-flex flex-wrap gap-2 mb-3'});
            for (const kind of ['html','pdf']) copies.append(node('a',{class:'btn btn-outline-primary',href:endpoint + id + '/copy/' + kind + '/',target:'_blank',rel:'noopener'},L[kind]));
            host.append(copies);
            if (priorTerm) return;
            const predecessor = d.replaces_id ? button(body,L.view_original_agreement,() => show(d.replaces_id,
                () => show(id,back,null,null,true,successorOf),null,d.term_id,true)) : null;
            if (predecessor) host.append(predecessor);
            const successor = r.replacement_id
                ? button(body,L.view_recorded_replacement,() => openRecordedReplacement(r,back,successorOf)) : null;
            if (successor) host.append(successor);
            const again = fresh => show(id,back,fresh,null,false,successorOf);
            if (!staff && r.next_action === 'decide') host.append(button(body,L.sign,() => decision(r,'sign',again)),button(body,L.decline,() => decision(r,'decline',again)));
            if (staff && ui.can('sis:agreements:manage')) {
                if (d.status !== 'withdrawn') host.append(button(body,L.withdraw,() => decision(r,'withdraw',again)));
                else if (!successor) host.append(button(body,L.replace,() => assign(d.student_id,() => show(id,back,null,null,false,successorOf),r,
                    {back,previous:successorOf})));
            }
            return successor || (successorOf ? backButton : predecessor);
        },moveFocus);
    }
    async function decision(record,action,back) {
        const body = ui.open(L.title),form = node('form');body.append(button(body,L.back,() => back()),text(L[action]),terms(record.definition));
        const fields = {};
        if (action === 'sign') {
            fields.name = field(form,'name',L.name,'text','',true,200);
            for (const key of ['consented','intended','copy_acknowledged']) fields[key] = check(form,key,L[key]);
        } else if (action === 'decline') {body.append(text(L.decline_help));check(form,'decline_confirm',L.decline_confirm);}
        else {body.append(text(L.withdraw_help));fields.reason = field(form,'reason',L.reason,'textarea');}
        const input = () => Object.fromEntries(Object.entries(fields).filter(([key]) => key !== 'reason')
            .map(([key,input]) => [key,input.type === 'checkbox' ? input.checked : input.value]));
        reviewed(body,form,() => reviewInstruction(body, {action,id:record.id,version:record.version,input:input(),reason:fields.reason?.value || null}, record),
            async () => {record = await current(body,record.id);},back,r => current(body,r.id,r.version));
    }
    return {home,list,templates};
};
