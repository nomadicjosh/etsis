const {expect}=require('@playwright/test');
const {recordAction}=require('./workspace-actions.cjs');
const {historyCheckResult}=require('./history-check-contract.cjs');
const id=n=>String(n).padStart(26,'0');
const receipt=(n,status='verified',events=2)=>({reference:id(n),status,events_checked:events,checked_at:'2026-08-10T17:00:00Z'});
async function fixture(page,options={}){
    const calls=[],errors=[],faults=new Map(),gates=new Map(),damage=new Map();let rows=[],serial=100,status='verified';
    if(options.openingStatus)faults.set('history',options.openingStatus);
    const f={calls,errors,rows:()=>structuredClone(rows),seed:value=>{rows=structuredClone(value);},status:value=>{status=value;},append:()=>{const row=receipt(serial++);rows.unshift(row);return row;},
        fault:(phase,code)=>faults.set(phase,code),damage:(phase,run)=>damage.set(phase,run),gate:phase=>{let release,arrive;const waiting=new Promise(r=>{release=r;}),requested=new Promise(r=>{arrive=r;});gates.set(phase,{waiting,arrive});return{release,requested};}};
    page.on('pageerror',error=>errors.push(error.message));
    await page.route('**/sis/**',async route=>{
        const request=route.request(),path=new URL(request.url()).pathname,data=request.postData()?JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')):null;
        calls.push({path,data,csrf:request.headers()['x-csrf-token']});let result={items:[],next_after:null},phase=null;
        if(path==='/sis/ui/metrics/')result={cards:[],intake:[],pipeline:[],queue:[]};
        else if(path==='/sis/ui/data/students/')result={items:[{id:id(1),person_id:id(2),given_name:'Alex',family_name:'Example',institutional_id:'S-FICTIONAL',active:true}],next_after:null};
        else if(path===`/sis/students/${id(1)}/record/`)result={id:id(1),person_id:id(2),given_name:'Alex',family_name:'Example',institutional_id:'S-FICTIONAL',active:true,primary_program:{id:id(4),code:'BS.CS',title:'Fictional computing'},entry_term:{id:id(5),code:'26/FA'},revision:'student'};
        else if(path===`/sis/students/${id(1)}/directory-privacy/`)result={
            student_id:id(1),name:'Alex Example',institutional_id:'S-FICTIONAL',status:'none_recorded',
            directory_sharing_restricted:false,as_of:'2026-08-10',timezone:'UTC',
        };
        else if(path.startsWith('/sis/history-checks/')){
            phase=path.endsWith('/run/')?'run':'history';const error=faults.get(phase);
            if(phase==='run'){
                if(!error||error>=500){const row=receipt(serial++,status,status==='limited'?200:2);rows.unshift(row);result=historyCheckResult(path,{result:{status,events_checked:row.events_checked,current_records:0,issues:[],position:0},receipt:row});}
            }else {const matching=rows.filter(row=>!data.after||row.reference<data.after);result={items:matching.slice(0,10),next_after:matching.length>10?matching[9].reference:null};}
        }
        if(phase){result=structuredClone(result);const gate=gates.get(phase);if(gate){gates.delete(phase);gate.arrive();await gate.waiting;}const status=faults.get(phase);faults.delete(phase);if(status)return route.fulfill({status,json:{error:'Fictional secret upstream response and protected history payload.'}});const change=damage.get(phase);damage.delete(phase);if(change)result=change(result);}
        await route.fulfill({json:result,headers:{'Cache-Control':'private, no-store'}});
    });
    await page.goto('/admin/workspace/students/');await page.locator('#directory-search').fill('Alex');await page.locator('#directory-search').press('Enter');await page.getByRole('button',{name:'Alex Example',exact:true}).click();await recordAction(page,'Check academic history');
    if(!options.openingStatus)await expect(page.getByRole('button',{name:'Run history check',exact:true})).toBeEnabled();return f;
}
module.exports={fixture,receipt,id};
