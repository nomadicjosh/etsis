const {expect}=require('@playwright/test');
const id=n=>String(n).padStart(26,'0');
async function fixture(page,options={}){
    const calls=[],errors=[],faults=new Map(),damage=new Map(),gates=new Map(),receipts=new Map();let counter=100,version=0;
    let record={id:id(3),person_id:id(4),code:'FICTIONAL.HOLD',severity:99,starts_on:'2026-08-01',ends_on:'2026-08-20',blocks_staff:true,office_id:id(1),office_name:'Registrar <b>office</b>',today:'2026-08-10',timezone:'UTC'};
    const current=()=>({...record,follow_up:null,revision:version.toString(16).padStart(64,'0'),state:record.today<record.starts_on?'scheduled':record.ends_on!==null&&record.ends_on<record.today?'ended':'active'});
    const notes=[{id:id(3),actor_id:id(5),actor_name:'Fictional Staff',content:'Fictional initial evidence.',created_at:'2026-08-10T12:00:00Z'}];
    const f={calls,errors,current,notes,change:patch=>{record={...record,...patch};version++;},fault:(phase,status)=>faults.set(phase,status),damage:(phase,run)=>damage.set(phase,run),gate:phase=>{let release,arrive;const waiting=new Promise(r=>{release=r;}),requested=new Promise(r=>{arrive=r;});gates.set(phase,{waiting,arrive});return{release,requested};}};
    page.on('pageerror',error=>errors.push(error.message));await page.route('**/sis/**',async route=>{
        const request=route.request(),path=new URL(request.url()).pathname,data=request.postData()?JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')):null;calls.push({path,data,csrf:request.headers()['x-csrf-token']});let result={items:[],next_after:null},phase=null;
        if(path==='/sis/ui/metrics/')result={cards:[],intake:[],pipeline:[],queue:[]};
        else if(path==='/sis/restrictions/queue/')result={items:[{...current(),assigned_user_id:null,assignee_name:'',follow_up_on:null,person_name:'Fictional Student',institutional_id:'S-FICTIONAL'}],next_after:null};
        else if(path===`/sis/restrictions/${id(3)}/`){phase='source';result=current();}
        else if(path==='/sis/ui/operation-id/'){phase='operation';result={id:id(++counter)};}
        else if(path.endsWith('/notes/'))result={items:[...notes].sort((a,b)=>b.id.localeCompare(a.id)),next_after:null};
        else if (path.endsWith('/receipt/')) {
            phase = 'receipt';
            const original = receipts.get(data.operation_id);
            if (!original || JSON.stringify(original) !== JSON.stringify(data)) faults.set(phase, 404);
            result = { status: 'saved', id: record.id, operation_id: data.operation_id,
                action: path.endsWith('/end/receipt/') ? 'end' : 'note' };
        }
        else if(path.endsWith('/notes/append/')||path.endsWith('/end/')){
            phase='save';const ending=path.endsWith('/end/'),original=receipts.get(data.operation_id),status=faults.get(phase);
            if(original&&JSON.stringify(original)!==JSON.stringify(data)||!original&&ending&&data.revision!==current().revision){if(!status)faults.set(phase,409);}
            else if(!status||status>=500){if(!original){receipts.set(data.operation_id,structuredClone(data));if(ending){record.ends_on=data.ends_on;version++;}notes.push({id:data.operation_id,actor_id:id(5),actor_name:'Fictional Staff',content:ending?data.reason:data.note,created_at:'2026-08-10T13:00:00Z'});}result={status:'saved',id:record.id,operation_id:data.operation_id,action:ending?'end':'note'};}
        }
        if(phase){result=structuredClone(result);const gate=gates.get(phase);if(gate){gates.delete(phase);gate.arrive();await gate.waiting;}const status=faults.get(phase);faults.delete(phase);if(status)return route.fulfill({status,json:{error:'Fictional private upstream response.'}});const run=damage.get(phase);damage.delete(phase);if(run)result=run(result);}
        await route.fulfill({json:result,headers:{'Cache-Control':'private, no-store'}});
    });await page.goto('/admin/hold-handoff-fixture/');await page.locator('.workspace-nav-link[data-workspace="holds"]').click();await page.getByRole('button',{name:'Review hold',exact:true}).click();
    await expect(page.locator('#drawer-title')).toHaveText(record.code);
    if(options.openingStatus)faults.set('source',options.openingStatus);if(options.openingDamage)damage.set('source',options.openingDamage);await page.getByRole('button',{name:options.kind==='end'?'Set or shorten end date':'Add staff note',exact:true}).click();if(!options.openingStatus&&!options.openingDamage)await expect(page.getByLabel(options.kind==='end'?'Reason for ending the hold':'Staff note',{exact:true})).toBeVisible();return f;
}
module.exports={fixture,id};
