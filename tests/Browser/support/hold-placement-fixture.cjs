const {expect}=require('@playwright/test');
const id=n=>String(n).padStart(26,'0');
const person={id:id(4),given_name:'Fictional',family_name:'Student',institutional_id:'P-FICTIONAL'};
const offices=[{id:id(1),name:'Registrar <b>office</b>',active:true},{id:id(2),name:'Library',active:true}];
async function fixture(page,options={}){
    const calls=[],errors=[],faults=new Map(),damage=new Map(),gates=new Map(),receipts=new Map();let counter=100,record=null,version=0,events=0,notes=[],choices=structuredClone(offices),people=[person];
    const current=()=>record?{...record,follow_up:null,revision:version.toString(16).padStart(64,'0'),office_name:choices.find(row=>row.id===record.office_id)?.name||'Fictional later office',today:'2026-08-10',timezone:'UTC',state:record.starts_on>'2026-08-10'?'scheduled':record.ends_on!==null&&record.ends_on<'2026-08-10'?'ended':'active'}:null;
    const state=()=>structuredClone({record:current(),notes,events});
    const f={calls,errors,current,state,offices:rows=>{choices=rows;},people:rows=>{people=rows;},change:patch=>{record={...record,...patch};version++;events++;notes.push('Fictional later decision.');},fault:(phase,status)=>faults.set(phase,status),damage:(phase,run)=>damage.set(phase,run),gate:phase=>{let release,arrive;const waiting=new Promise(r=>{release=r;}),requested=new Promise(r=>{arrive=r;});gates.set(phase,{waiting,arrive});return{release,requested};}};
    page.on('pageerror',error=>errors.push(error.message));await page.route('**/sis/**',async route=>{
        const request=route.request(),path=new URL(request.url()).pathname,data=request.postData()?JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')):null;calls.push({path,data,csrf:request.headers()['x-csrf-token']});let result={items:[],next_after:null},phase=null;
        if(path==='/sis/ui/metrics/')result={cards:[],intake:[],pipeline:[],queue:[]};
        else if(path==='/sis/restrictions/queue/')result={items:record?[{...current(),assigned_user_id:null,assignee_name:'',follow_up_on:null,person_name:'Fictional Student',institutional_id:person.institutional_id}]:[],next_after:null};
        else if(path==='/sis/offices/people/'){phase='people';result={items:people};}
        else if(path==='/sis/offices/'){phase='offices';result={items:choices,can_administer:false,today:'2026-08-10'};}
        else if(path==='/sis/ui/operation-id/'){phase='operation';result={id:id(++counter)};}
        else if (path === '/sis/restrictions/placement/receipt/') {
            phase = 'receipt';
            const original = receipts.get(data.operation_id);
            if (!original || JSON.stringify(original) !== JSON.stringify(data)) faults.set(phase, 404);
            result = { id: data.operation_id };
        }
        else if(path==='/sis/restrictions/'){
            phase='save';const original=receipts.get(data.operation_id),status=faults.get(phase);
            if(original&&JSON.stringify(original)!==JSON.stringify(data)){if(!status)faults.set(phase,409);}
            else if(!status||status>=500){if(!original){receipts.set(data.operation_id,structuredClone(data));const {operation_id,note,...facts}=data;record={id:operation_id,...facts};notes.push(note.trim());events++;}result={id:data.operation_id};}
        }else if(/^\/sis\/restrictions\/[^/]+\/$/.test(path)){phase='current';result=current();}
        else if(path.endsWith('/notes/'))result={items:[],next_after:null};
        if(phase){result=structuredClone(result);const gate=gates.get(phase);if(gate){gates.delete(phase);gate.arrive();await gate.waiting;}const status=faults.get(phase);faults.delete(phase);if(status)return route.fulfill({status,json:{error:'Fictional private upstream placement response.'}});const run=damage.get(phase);damage.delete(phase);if(run)result=run(result);}
        await route.fulfill({json:result,headers:{'Cache-Control':'private, no-store'}});
    });await page.goto('/admin/hold-office-fixture/');await page.locator('.workspace-nav-link[data-workspace="holds"]').click();await page.getByRole('button',{name:'Place a hold',exact:true}).click();if(options.lookup)return f;await page.getByRole('searchbox',{name:'Find a person for a hold',exact:true}).fill('Fictional');await page.getByRole('button',{name:'Search people',exact:true}).click();if(options.openingStatus)faults.set(options.openingPhase||'offices',options.openingStatus);await page.getByRole('button',{name:'Fictional Student · P-FICTIONAL',exact:true}).click();if(!options.openingStatus)await expect(page.getByLabel('Restriction code',{exact:true})).toBeVisible();return f;
}
module.exports={fixture,id,person,offices};
