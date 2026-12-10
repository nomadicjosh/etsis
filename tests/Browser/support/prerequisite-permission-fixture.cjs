const {expect}=require('@playwright/test');
const {recordAction}=require('./workspace-actions.cjs');
const id=n=>String(n).padStart(26,'0'),hash=n=>String(n).padStart(64,'0');
const scope={student_id:id(1),pursuit_id:id(3),section_id:id(6)};
const section={id:id(6),code:'MATH.201.01',course_code:'MATH.201',course_title:'Fictional <b>Calculus</b>',term_code:'26/FA'};
const approval=expires=>({term_id:id(5),course_version_id:id(9),expires_at:expires});
const base=`/sis/students/${id(1)}/programs/${id(3)}/prerequisite-exceptions/`,path=base+id(6)+'/';
async function fixture(page,options={}){
    let state=null,serial=20,rows=[section],history=[],readOnly=false,inactive=false;
    const calls=[],errors=[],faults=new Map(),gates=new Map(),damage=new Map(),receipts=new Map(),savedDecisions=new Map();
    if(options.openingStatus)faults.set('sections',options.openingStatus);
    const current=()=>({section,stream_id:state?.id??null,state,source:{section_id:section.id,term_id:id(5),course_version_id:id(9)},revision:hash(state?.position??0),editable:!readOnly,active:!!state?.approval&&!inactive});
    const advance=(value,reason='Fictional later exception decision.')=>{state={id:id(10),position:(state?.position??0)+1,operation_id:id(serial++),scope,approval:value};history.push({version:state.position,approval:value,effective_at:'2026-08-10T17:00:00Z',reason});};
    const f={calls,errors,current:()=>structuredClone(current()),change:advance,readonly:()=>{readOnly=true;},inactive:()=>{inactive=true;},rows:value=>{rows=value;},history:value=>{history=value;},
        fault:(phase,status)=>faults.set(phase,status),damage:(phase,run)=>damage.set(phase,run),
        gate:phase=>{let release,arrive;const waiting=new Promise(r=>{release=r;}),requested=new Promise(r=>{arrive=r;});gates.set(phase,{waiting,arrive});return{release,requested};}};
    page.on('pageerror',error=>errors.push(error.message));
    await page.route('**/sis/**',async route=>{
        const request=route.request(),url=new URL(request.url()),routePath=url.pathname,data=request.postData()?JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')):null;
        calls.push({path:routePath,data,csrf:request.headers()['x-csrf-token']});let result={items:[],next_after:null},phase=null;
        if(routePath==='/sis/ui/metrics/')result={cards:[],intake:[],pipeline:[],queue:[]};
        else if(routePath==='/sis/ui/data/students/')result={items:[{id:id(1),person_id:id(2),given_name:'Alex',family_name:'Example',institutional_id:'S-FICTIONAL',active:true}],next_after:null};
        else if((routePath===`/sis/students/${id(1)}/` || routePath===`/sis/students/${id(1)}/record/`))result={id:id(1),person_id:id(2),given_name:'Alex',family_name:'Example',institutional_id:'S-FICTIONAL',active:true,primary_program:{id:id(4),code:'BS.CS',title:'Fictional computing'},entry_term:{id:id(5),code:'26/FA'},revision:'student'};
        else if(routePath.endsWith('/programs/'))result={items:[{id:id(3),program_id:id(4),program_code:'BS.CS',program_title:'Fictional computing',term_code:'26/FA',status:'active',is_primary:true}],next_after:null};
        else if(routePath.startsWith(base)){
            phase=routePath.includes('/receipts/')?'receipt':routePath.split('/').at(-2);
            if(phase==='receipt'){
                result=savedDecisions.get(routePath.split('/').at(-2));
                if(!result)return route.fulfill({status:404,json:{error:'Fictional unavailable receipt.'}});
            }
            if(phase==='sections'){const matching=rows.filter(row=>(!data.after||row.id>data.after)&&(!data.search||[row.code,row.course_title,row.term_code].some(t=>t.toLowerCase().includes(data.search.trim().toLowerCase()))));result={items:matching.slice(0,20),next_after:matching.length>20?matching[19].id:null};}
            if(phase==='view')result=current();
            if(phase==='review'){const value=data.expires_at?approval(new Date(data.expires_at).toISOString().replace('.000Z','Z')):null;result={stream_id:id(10),operation_id:id(serial++),approval:value,revision:data.revision,reason:data.reason.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g,''),before:state?.approval??null,after:value,section,review_token:'fictional-exception-proof'};}
            if(phase==='commit'){
                const status=faults.get(phase),original=receipts.get(data.operation_id);
                if(original)result=original;
                else if(!status||status===503){advance(data.approval,data.reason);state.operation_id=data.operation_id;result={operation_id:data.operation_id,version:state.position,status:data.approval?'approved':'revoked'};receipts.set(data.operation_id,result);savedDecisions.set(data.operation_id,{...result,...scope,stream_id:state.id,approval:data.approval,recorded_at:history.at(-1).effective_at});}
            }
            if(phase==='history'){const offset=data.cursor?Number(data.cursor.split('-')[1]):0;result={items:history.slice(offset,offset+20),next_cursor:history.length>offset+20?`history-${offset+20}`:null};}
        }
        if(phase){result=structuredClone(result);const gate=gates.get(phase);if(gate){gates.delete(phase);gate.arrive();await gate.waiting;}
            const status=faults.get(phase);faults.delete(phase);if(status)return route.fulfill({status,json:{error:'Fictional private exception analysis response.'}});
            const change=damage.get(phase);damage.delete(phase);if(change)result=change(result);}
        await route.fulfill({json:result,headers:{'Cache-Control':'private, no-store'}});
    });
    await page.goto('/admin/workspace/students/');await page.locator('#directory-search').fill('Alex');await page.locator('#directory-search').press('Enter');await page.getByRole('button',{name:'Alex Example',exact:true}).click();await recordAction(page,'Prerequisite exceptions');
    if(!options.openingStatus)await expect(page.getByRole('button',{name:`${section.code} · ${section.course_title} · ${section.term_code}`,exact:true})).toBeVisible();
    return f;
}
async function select(page){await page.getByRole('button',{name:`${section.code} · ${section.course_title} · ${section.term_code}`,exact:true}).click();await expect(page.getByLabel('Reason',{exact:true})).toBeVisible();}
module.exports={fixture,select,id,hash,scope,section,approval,base,path};
