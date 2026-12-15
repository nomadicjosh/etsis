const {expect}=require('@playwright/test');
const id=n=>String(n).padStart(26,'0');
const offices=[{id:id(1),name:'Registrar <b>office</b>',active:true},{id:id(2),name:'Library',active:true}];
async function fixture(page,options={}){
    const calls=[],errors=[],faults=new Map(),damage=new Map(),gates=new Map();let original=null,counter=100,owner=null,version=0,choices=structuredClone(offices),admin=true,uncommitted=false,notes=[],history=0;
    const current=()=>({id:id(3),person_id:id(4),code:'FICTIONAL.EARLIER',severity:99,starts_on:'2026-08-01',ends_on:null,blocks_staff:true,office_id:owner,office_name:owner?choices.find(row=>row.id===owner)?.name||'Fictional later office':null,revision:version.toString(16).padStart(64,'0'),today:'2026-08-10',timezone:'UTC',state:'active',follow_up:null});
    const f={calls,errors,current,state:()=>structuredClone({current:current(),notes,history}),change:office=>{owner=office;history++;notes.push('Fictional later handoff.');},offices:rows=>{choices=rows;},admin:value=>{admin=value;},uncommittedUnknown:()=>{uncommitted=true;},fault:(phase,status)=>faults.set(phase,status),damage:(phase,run)=>damage.set(phase,run),gate:phase=>{let release,arrive;const waiting=new Promise(r=>{release=r;}),requested=new Promise(r=>{arrive=r;});gates.set(phase,{waiting,arrive});return{release,requested};}};
    page.on('pageerror',error=>errors.push(error.message));await page.route('**/sis/**',async route=>{
        const request=route.request(),path=new URL(request.url()).pathname,data=request.postData()?JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')):null;calls.push({path,data,csrf:request.headers()['x-csrf-token']});let result={items:[],next_after:null},phase=null;
        if(path==='/sis/ui/metrics/')result={cards:[],intake:[],pipeline:[],queue:[]};
        else if(path==='/sis/restrictions/queue/')result={items:[{...current(),assigned_user_id:null,assignee_name:'',follow_up_on:null,person_name:'Fictional Student',institutional_id:'P-FICTIONAL'}],next_after:null};
        else if(path===`/sis/restrictions/${id(3)}/`){phase='source';result=current();}
        else if(path==='/sis/offices/'){phase='offices';result={items:choices,can_administer:admin,today:'2026-08-10'};}
        else if(path==='/sis/ui/operation-id/'){phase='operation';result={id:id(++counter)};}
        else if (path.endsWith('/office/receipt/')) {
            phase = 'receipt';
            if (!original || JSON.stringify(original) !== JSON.stringify(data)) faults.set(phase, 404);
            result = { status: 'saved', id: id(3), operation_id: data.operation_id, office_id: data.office_id };
        }
        else if(path.endsWith('/office/')){phase='save';const status=faults.get(phase);if(owner!==null&&!status)faults.set(phase,409);else if(!status||status>=500&&!uncommitted){owner=data.office_id;notes.push(data.reason.trim());original=structuredClone(data);result={status:'saved',id:id(3),operation_id:data.operation_id,office_id:owner};}uncommitted=false;}
        if(phase){result=structuredClone(result);const gate=gates.get(phase);if(gate){gates.delete(phase);gate.arrive();await gate.waiting;}const status=faults.get(phase);faults.delete(phase);if(status)return route.fulfill({status,json:{error:'Fictional private upstream routing payload.'}});const run=damage.get(phase);damage.delete(phase);if(run)result=run(result);}
        await route.fulfill({json:result,headers:{'Cache-Control':'private, no-store'}});
    });
    await page.goto('/admin/office-admin-fixture/');
    await page.locator('.workspace-nav-link[data-workspace="holds"]').click();
    await page.getByRole('button', { name: 'Review hold', exact: true }).click();
    await expect(page.locator('#drawer-title')).toHaveText('FICTIONAL.EARLIER');
    if (options.openingStatus) faults.set(options.phase||'source',options.openingStatus);
    await page.getByRole('button',{name:'Set owning office',exact:true}).click();
    if (!options.openingStatus) await expect(page.getByLabel('Routing reason',{exact:true})).toBeVisible();
    return f;
}
module.exports={fixture,id,offices};
