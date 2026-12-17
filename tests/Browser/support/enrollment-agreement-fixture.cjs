const id = n => String(n).padStart(26,'0');
async function fixture(page,{owner = false,configure = () => {}} = {}) {
    const publication = {id:id(2),version:1,definition:{title:'Fictional enrollment terms',body:'Fictional private original terms.',
        consent:'Fictional consent and browser requirements.',paper_instructions:'Contact the fictional registrar for paper or alternative signing.',active:true}};
    const record = {id:id(3),version:1,channel:owner ? 'owner' : 'staff',definition:{student_id:id(1),person_id:id(8),term_id:id(4),term_label:'Fictional August',
        recipient:'Fictional Student',template:structuredClone(publication),deadline:null,replaces_id:null,status:'pending',signature:null},
        history:[{action:'assign',version:1,recorded_at:'2026-08-10T16:00:00+00:00'}]};
    const state = {calls:[],errors:[],faults:{},gates:{},alter:{},accepted:new Map(),record,publication};
    page.on('pageerror',e => state.errors.push(e.message)); configure(state);
    await page.route('**/sis/**',async route => {
        if (new URL(route.request().url()).pathname.startsWith('/sis/agreements/') || new URL(route.request().url()).pathname.includes('/agreements/')) return route.fallback();
        await route.fulfill({json:{items:[],next_after:null,cards:[],intake:[],pipeline:[],queue:[]}});
    });
    const base = owner ? '/portal/api' : '/sis';
    await page.route(/\/(sis|portal\/api)\/(agreements|students\/[^/]+\/agreements)\//,async route => {
        const request = route.request(), url = new URL(request.url()), path = url.pathname;
        const data = request.postData() ? JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')) : {};
        const stage = path.endsWith('/confirm/') ? 'commit' : path.endsWith('/review/') ? 'review'
            : path.includes('/templates/') ? path.endsWith('/templates/') ? 'templates' : 'publication'
            : path.includes('/terms/') ? 'terms' : path.includes('/students/') ? 'list' : 'record';
        state.calls.push({path,data,stage,csrf:request.headers()['x-csrf-token']});
        if (state.gates[stage]) await state.gates[stage];
        if (state.faults[stage]) return route.fulfill({status:state.faults[stage],json:{error:'Fictional private upstream agreement source.'}});
        let result;
        if (stage === 'list') result = {student_id:id(1),after:null,items:[{id:state.record.id,title:state.record.definition.template.definition.title,
            term_label:'Fictional August',status:state.record.definition.status}],next_after:null};
        else if (stage === 'templates') result = {after:null,items:[state.publication],next_after:null};
        else if (stage === 'terms') result = {after:url.searchParams.get('after') || null,items:[{id:id(4),code:'Fictional August'}],next_after:null};
        else if (stage === 'publication') result = state.publication;
        else if (stage === 'record') result = {...state.record,next_action:state.record.definition.status === 'pending'
            ? 'decide' : state.record.definition.status === 'signed' ? 'signed_copy' : 'review_record'};
        else if (stage === 'review') result = {request_hash:'b'.repeat(64),command:{...data,id:data.id || (data.action === 'publish' ? id(2) : id(5)),
            operation:id(100 + state.calls.length),proof:'fictional-bound-proof',source:'a'.repeat(64)},
            comparison:data.action === 'publish' ? data.input : data.action === 'assign' ? state.publication.definition : state.record.definition};
        else {
            const command = data.command;
            if (state.accepted.has(command.operation)) result = state.accepted.get(command.operation);
            else {
                if (command.action === 'publish') {state.publication.definition = command.input;state.publication.version++;}
                else {
                    const at = '2026-08-10T17:00:00+00:00';
                    if (command.action === 'assign') {
                        state.record.id = command.id;
                        state.record.version = 1;
                        state.record.definition.status = 'pending';
                        state.record.definition.signature = null;
                        state.record.history = [];
                    } else {
                        state.record.definition.status = {sign:'signed',decline:'declined',withdraw:'withdrawn'}[command.action];
                        state.record.version++;
                        if (command.action === 'sign') state.record.definition.signature = { name: command.input.name, recorded_at: at };
                    }
                    state.record.history.push({ action: command.action, version: state.record.version, recorded_at: at });
                }
                result = {id:command.id,operation_id:command.operation,action:command.action,version:command.version + 1,status:state.record.definition.status};
                state.accepted.set(command.operation,result);state.afterCommit?.();
            }
        }
        if (state.alter[stage]) result = state.alter[stage](result);
        await route.fulfill({json:result,headers:{'Cache-Control':'private, no-store'}});
    });
    await page.goto('/admin/workspace/students/');
    await page.evaluate(({owner,student}) => {
        const node = (tag,attrs = {},...children) => {
            const el = document.createElement(tag);for (const [key,value] of Object.entries(attrs)) {
                if (key.startsWith('on')) el.addEventListener(key.slice(2),value); else if (key in el) el[key] = value;else el.setAttribute(key,String(value));
            }
            for (const child of children.flat()) if (child != null) el.append(child instanceof Node ? child : document.createTextNode(String(child)));return el;
        };
        const surface = owner ? node('div',{class:'modal fade',id:'agreement-test-modal',tabIndex:-1,'aria-labelledby':'agreement-test-title'},
            node('div',{class:'modal-dialog modal-dialog-scrollable'},node('div',{class:'modal-content'},
                node('div',{class:'modal-header'},node('h2',{id:'agreement-test-title',class:'modal-title h5'},'Fictional agreement'),
                    node('button',{type:'button',class:'btn-close','data-bs-dismiss':'modal','aria-label':'Close agreement'})),node('div',{id:'agreement-test-body',class:'modal-body'}))))
            : document.getElementById('record-drawer');
        if (owner) document.body.append(surface);
        const ui = window.createEnrollmentAgreements({node,staff:!owner,can:() => true,labels:JSON.parse(document.getElementById('workspace-config').textContent).agreement_labels,
            task:fn => Promise.resolve().then(fn).catch(() => {}),
            request:async (path,method = 'GET',data) => {
                const response = await fetch(path,{method,headers:{'X-CSRF-Token':'fictional-test-token','Content-Type':'application/x-www-form-urlencoded'},
                    ...(method === 'GET' ? {} : {body:new URLSearchParams({_workspace_json:JSON.stringify(data)})})});
                const result = await response.json();if (!response.ok) throw Object.assign(new Error(),{status:response.status});return result;
            },
            open:title => {
                const old = document.getElementById(owner ? 'agreement-test-body' : 'drawer-body'), body = node('div',{id:old.id,class:old.className});old.replaceWith(body);
                if (owner) {document.getElementById('agreement-test-title').textContent = title;bootstrap.Modal.getOrCreateInstance(surface).show();}
                else {document.getElementById('drawer-title').textContent = title;bootstrap.Offcanvas.getOrCreateInstance(surface).show();}
                return body;
            },
        });
        window.agreementFixture = ui;return ui.list(student,() => {});
    },{owner,student:id(1)});
    return state;
}
module.exports = {fixture,id};
