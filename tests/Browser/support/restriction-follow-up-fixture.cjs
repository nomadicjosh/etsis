const {expect}=require('@playwright/test');
const id=n=>String(n).padStart(26,'0');
const colleague={id:id(4),name:'Jamie <img src=x onerror=alert(1)> Example'};
async function fixture(page,options={}){
    let work={id:id(1),office_id:id(3),assigned_user_id:null,assignee_name:null,follow_up_on:null,work_revision:0,assignee_eligible:true,can_assign_self:true,self_user_id:id(5),today:'2026-08-10',...options.work};
    const hold=()=>({id:id(1),person_id:id(2),person_name:'Fictional Student',code:'LIBRARY.HOLD',severity:99,starts_on:'2026-08-01',ends_on:null,blocks_staff:true,state:'active',revision:'a'.repeat(64),today:work.today,timezone:'UTC',office_id:id(3),office_name:'Library',follow_up:{...work}});
    let rows=[{...colleague,delegation:id(80)},{id:id(5),name:'Fictional Office Staff',delegation:id(81)}];
    const calls=[],errors=[],faults=new Map(),gates=new Map(),damage=new Map();if(options.openingStatus)faults.set('read',options.openingStatus);
    const f={calls,errors,current:()=>structuredClone(work),change:patch=>{work={...work,...patch,work_revision:Number(work.work_revision)+1};},rows:items=>{rows=items;},fault:(phase,status)=>faults.set(phase,status),damage:(phase,run)=>damage.set(phase,run),gate:phase=>{let release,arrive;const waiting=new Promise(r=>{release=r;}),requested=new Promise(r=>{arrive=r;});gates.set(phase,{waiting,arrive});return{release,requested};}};
    page.on('pageerror',error=>errors.push(error.message));await page.route('**/sis/**',async route=>{
        const request=route.request(),path=new URL(request.url()).pathname,data=request.postData()?JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')):null;calls.push({path,data,csrf:request.headers()['x-csrf-token']});let result={items:[],next_after:null},phase=null;
        if(path==='/sis/ui/metrics/')result={cards:[],intake:[],pipeline:[],queue:[]};
        else if(path==='/sis/restrictions/queue/')result={items:[{...hold(),assigned_user_id:work.assigned_user_id,assignee_name:work.assignee_name||'',follow_up_on:work.follow_up_on,person_name:'Fictional Student',institutional_id:'S-FICTIONAL'}],next_after:null};
        else if(path===`/sis/restrictions/${id(1)}/`)result=hold();
        else if(path.endsWith('/follow-up/')){phase='read';result=structuredClone(work);}
        else if(path.endsWith('/follow-up/save/')){phase='save';const status=faults.get(phase);if((!status||status>=500)&&data.work_revision===Number(work.work_revision))f.change({assigned_user_id:data.assigned_user_id,assignee_name:rows.find(row=>row.id===data.assigned_user_id)?.name||null,follow_up_on:data.follow_up_on});else if(!status)faults.set(phase,409);result={status:'saved'};}
        else if(path.endsWith('/follow-up/people/')){phase='people';const matches=rows.filter(row=>(!data.after||row.delegation>data.after)&&(!data.search||row.name.toLowerCase().includes(data.search.toLowerCase()))).sort((a,b)=>a.delegation.localeCompare(b.delegation));result={items:matches.slice(0,25).filter(row=>row.eligible!==false).map(({id,name})=>({id,name})),next_after:matches.length>25?matches[24].delegation:null};}
        if(phase){result=structuredClone(result);const gate=gates.get(phase);if(gate){gates.delete(phase);gate.arrive();await gate.waiting;}const status=faults.get(phase);faults.delete(phase);if(status)return route.fulfill({status,json:{error:'Fictional private office follow-up upstream payload.'}});const run=damage.get(phase);damage.delete(phase);if(run)result=run(result);}
        await route.fulfill({json:result,headers:{'Cache-Control':'private, no-store'}});
    });await page.goto('/admin/hold-office-fixture/');await page.locator('.workspace-nav-link[data-workspace="holds"]').click();await page.getByRole('button',{name:'Review hold',exact:true}).click();await page.getByRole('button',{name:'Follow-up & assignment',exact:true}).click();if(!options.openingStatus){await expect(page.getByLabel('Follow-up date',{exact:true})).toBeVisible();await expect(page.getByRole('button',{name:`Choose ${colleague.name}`,exact:true})).toBeVisible();}return f;
}
module.exports={fixture,id,colleague};
