const {expect}=require('@playwright/test');
const {recordAction}=require('./workspace-actions.cjs');
const id=n=>String(n).padStart(26,'0');
const offices=[{id:id(1),name:'Registrar',active:true},{id:id(2),name:'Library <b>office</b>',active:true},{id:id(9),name:'Bursar',active:true}];
const facts={id:id(3),person_id:id(4),code:'LIBRARY.HOLD',severity:99,starts_on:'2026-08-01',ends_on:null,blocks_staff:true};
async function fixture(page,options={}){
    const calls=[],errors=[],faults=new Map(),gates=new Map(),damage=new Map(),receipts=new Map();let owner=id(1),version=0,choices=structuredClone(offices),counter=100;
    let work={assigned_user_id:id(5),assignee_name:'Fictional source colleague',follow_up_on:'2026-08-12',work_revision:1},notes=1;
    const current=()=>({...facts,office_id:owner,office_name:choices.find(row=>row.id===owner)?.name||'Current office',revision:version.toString(16).padStart(64,'0'),state:'active',today:'2026-08-10',timezone:'UTC',follow_up:structuredClone(work)});
    const f={calls,errors,current,change:patch=>{owner=patch.office||owner;work=patch.work?{...work,...patch.work,work_revision:work.work_revision+1}:work;notes=patch.notes??notes;version++;},offices:rows=>{choices=rows;},fault:(phase,status)=>faults.set(phase,status),damage:(phase,run)=>damage.set(phase,run),gate:phase=>{let release,arrive;const waiting=new Promise(r=>{release=r;}),requested=new Promise(r=>{arrive=r;});gates.set(phase,{waiting,arrive});return{release,requested};}};
    page.on('pageerror',error=>errors.push(error.message));await page.route('**/sis/**',async route=>{
        const request=route.request(),path=new URL(request.url()).pathname,data=request.postData()?JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')):null;calls.push({path,data,csrf:request.headers()['x-csrf-token']});let result={items:[],next_after:null},phase=null;
        if(path==='/sis/ui/metrics/')result={cards:[],intake:[],pipeline:[],queue:[]};
        else if(path==='/sis/restrictions/queue/')result={items:[{...current(),assigned_user_id:work.assigned_user_id,assignee_name:work.assignee_name||'',follow_up_on:work.follow_up_on,person_name:'Fictional Student',institutional_id:'S-FICTIONAL'}],next_after:null};
        else if(path===`/sis/restrictions/${id(3)}/`){phase='source';result=current();}
        else if(path==='/sis/offices/'){phase='offices';result={items:choices,can_administer:false,today:'2026-08-10'};}
        else if(path.endsWith('/handoff/review/')){phase='review';const reference=id(++counter);result={operation_id:reference,review_token:`fictional-handoff-${reference}`,from_office:current().office_name,to_office:choices.find(row=>row.id===data.to_office_id).name,hold:facts,person:{id:id(4),name:'Fictional Student',institutional_id:'S-FICTIONAL'},notes_count:notes,review_minutes:20,follow_up:work};receipts.set(result.review_token,{version,operation_id:reference,from:owner,to:data.to_office_id});}
        else if(path.endsWith('/handoff/confirm/')){phase='confirm';const plan=receipts.get(data.review_token),status=faults.get(phase);if(!plan||!plan.accepted&&plan.version!==version){if(!status)faults.set(phase,409);}else if(!status||status>=500){if(!plan.accepted){owner=plan.to;version++;notes++;work={assigned_user_id:null,assignee_name:null,follow_up_on:null,work_revision:0};plan.accepted=true;}result={id:id(3),operation_id:plan.operation_id,from_office_id:plan.from,to_office_id:plan.to};}}
        else if (path.endsWith('/handoff/receipt/')) {
            phase = 'receipt';
            const plan = receipts.get(data.review_token);
            if (!plan?.accepted) return route.fulfill({ status: 404, json: {} });
            result = { id: id(3), operation_id: plan.operation_id, from_office_id: plan.from, to_office_id: plan.to };
        }
        if(phase){result=structuredClone(result);const gate=gates.get(phase);if(gate){gates.delete(phase);gate.arrive();await gate.waiting;}const status=faults.get(phase);faults.delete(phase);if(status)return route.fulfill({status,json:{error:'Fictional private handoff upstream payload.'}});const run=damage.get(phase);damage.delete(phase);if(run)result=run(result);}
        await route.fulfill({json:result,headers:{'Cache-Control':'private, no-store'}});
    });
    await page.goto('/admin/hold-handoff-fixture/');
    await page.locator('.workspace-nav-link[data-workspace="holds"]').click();
    await page.getByRole('button', { name: 'Review hold', exact: true }).click();
    await expect(page.locator('#drawer-title')).toHaveText('LIBRARY.HOLD');
    if (options.openingStatus) faults.set('source',options.openingStatus);
    await recordAction(page,'Hand off to another office');
    if (!options.openingStatus) await expect(page.getByLabel('Receiving office',{exact:true})).toBeVisible();
    return f;
}
module.exports={fixture,id,offices,facts};
