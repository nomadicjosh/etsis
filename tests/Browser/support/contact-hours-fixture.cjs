const {expect}=require('@playwright/test');
const {recordAction}=require('./workspace-actions.cjs');
const id=n=>String(n).padStart(26,'0');
const fallback={unit_minutes:50,rounding:'nearest',version:0,publication_id:null};
const snapshot=(minutes,policy=fallback)=>minutes===null?null:{weekly_instruction_minutes:minutes,weekly_contact_milli:
    policy.rounding==='down'?Math.floor(minutes*1000/policy.unit_minutes):policy.rounding==='up'?Math.ceil(minutes*1000/policy.unit_minutes):Math.floor((minutes*2000+policy.unit_minutes)/(policy.unit_minutes*2)),
    unit_minutes:policy.unit_minutes,rounding:policy.rounding,policy_version:policy.version,policy_publication_id:policy.publication_id};
async function fixture(page,options={}) {
    const calls=[],errors=[],faults=new Map(),gates=new Map(),damage=new Map();
    let state={weekly_minutes:150,version:1,section_code:'CONTACT.101.A',policy:structuredClone(fallback),selected_recorded:true,selected:snapshot(150)};
    if(options.openingStatus)faults.set('read',options.openingStatus);
    if(options.unknown)state={...state,weekly_minutes:null,version:0};
    const f={calls,errors,current:()=>({...structuredClone(state),calculation:snapshot(state.weekly_minutes,state.policy)}),
        fault:(phase,status)=>faults.set(phase,status),damage:(phase,change)=>damage.set(phase,change),
        change:(minutes,policy=state.policy)=>{state={...state,weekly_minutes:minutes,version:state.version+1,policy:structuredClone(policy)};},
        select:(minutes,policy=fallback)=>{state.selected=snapshot(minutes,policy);state.selected_recorded=true;},
        history:recorded=>{state.selected_recorded=recorded;state.selected=null;},
        gate:phase=>{let release,arrive;const waiting=new Promise(resolve=>{release=resolve;}),requested=new Promise(resolve=>{arrive=resolve;});gates.set(phase,{waiting,arrive});return{release,requested};}};
    page.on('pageerror',error=>errors.push(error.message));
    await page.route('**/sis/**',async route=>{
        const request=route.request(),path=new URL(request.url()).pathname,data=request.postData()?JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')):null;
        calls.push({path,data,csrf:request.headers()['x-csrf-token']});let result={items:[],next_after:null};
        if(path==='/sis/ui/metrics/')result={cards:[],intake:[],pipeline:[],queue:[]};
        else if(path.startsWith('/sis/ui/data/'))result={items:path.includes('/sections/')||path.includes('/teaching/')?[{id:id(1),code:state.section_code,course_id:id(2),course_code:'CONTACT.101',course_title:'Fictional contact-time course',term_code:'26/FA',capacity:20,active:1,web_registration:1}]:[],next_after:null};
        else if(path===`/sis/ui/context/roster/${id(1)}/`)result={items:[],next_after:null,can_grade:true};
        else if(path===`/sis/sections/${id(1)}/contact-hours/`){
            const phase=data?'save':'read',status=faults.get(phase);faults.delete(phase);
            if(data&&(!status||status===503))f.change(data.weekly_minutes);
            result=data?{status:'saved'}:f.current();const held=gates.get(phase);if(held){gates.delete(phase);held.arrive();await held.waiting;}
            if(status)return route.fulfill({status,json:{error:'Fictional private contact-time upstream trace.'}});
            const change=damage.get(phase);if(change){damage.delete(phase);result=change(result);}
        }else if(path.endsWith('/publication/page/'))result={items:[],next_cursor:null,through_version:0};
        else if(path.endsWith('/publication/setup/'))result={section:{id:id(1),code:state.section_code},term:{starts_on:'2026-08-01',ends_on:'2026-12-01'},course_definition:null,latest:null,selected_offering:null,has_student_records:false};
        if (path.includes('/context/roster/')) result.roster_scope = { section_id: path.split('/').at(-2),
            after: data?.after || null, search: data?.search || '', grade_status: data?.grade_status || 'all' };
        await route.fulfill({json:result,headers:{'Cache-Control':'private, no-store'}});
    });
    await page.goto(options.readOnly?'/admin/workspace/teaching/':'/admin/workspace/sections/');await page.getByRole('button',{name:state.section_code,exact:true}).click();
    if(options.readOnly)await recordAction(page,'Section contact hours');else await page.getByRole('button',{name:'Contact hours',exact:true}).click();
    return f;
}
module.exports={fixture,snapshot,fallback,id};
