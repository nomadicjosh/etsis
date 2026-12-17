const {expect}=require('@playwright/test');
const {fixture:workspace,id}=require('./registration-eligibility-fixture.cjs');
const levels=[{id:id(21),code:'UG',title:'Fictional undergraduate <b>level</b>',active:true},{id:id(22),code:'GR',title:'Fictional graduate level',active:true}];
const defaults={enabled:false,undergraduate_level_id:null,graduate_level_id:null,minimum_gpa_milli:2000,minimum_graduate_grade_milli:null};
async function fixture(page,options={}){
    const shared=await workspace(page),calls=[],faults=new Map(),gates=new Map(),damage=new Map(),receipts=new Map();
    let source={policy_reference:'01K00000000000000000000G31',publication_id:null,version:0,rules:{...defaults}},choices=[...levels],counter=100;
    if(options.openingStatus)faults.set('read',options.openingStatus);
    const current=()=>({...structuredClone(source),levels:choices.filter(row=>[source.rules.undergraduate_level_id,source.rules.graduate_level_id].includes(row.id))});
    const f={calls,errors:shared.errors,current,levels:rows=>{choices=rows;},change:rules=>{source={...source,version:source.version+1,publication_id:id(++counter),rules:{...source.rules,...rules}};},fault:(phase,status)=>faults.set(phase,status),damage:(phase,change)=>damage.set(phase,change),gate:phase=>{let release,arrive;const waiting=new Promise(r=>{release=r;}),requested=new Promise(r=>{arrive=r;});gates.set(phase,{waiting,arrive});return{release,requested};}};
    await page.route('**/sis/graduate-registration-policy/**',async route=>{
        const request=route.request(),path=new URL(request.url()).pathname,data=request.postData()?JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')):null;
        const phase=path.endsWith('/levels/')?'levels':path.endsWith('/review/')?'review':path.endsWith('/publish/')?'publish':'read';
        calls.push({phase,data,csrf:request.headers()['x-csrf-token']});let result=current(),status=faults.get(phase);faults.delete(phase);
        if(phase==='levels'){const matches=choices.filter(row=>(!data.after||row.id>data.after)&&(!data.search||`${row.code} ${row.title}`.includes(data.search))).sort((a,b)=>a.id.localeCompare(b.id));result={search:data.search,after:data.after??null,items:matches.slice(0,20),next_after:matches.length>20?matches[19].id:null};}
        if(phase==='review'){
            if(data.version!==source.version&&!status)status=409;
            result={...structuredClone(data),reason:data.reason.replace(/^[ \t\n\r\0\v]+|[ \t\n\r\0\v]+$/g,''),publication_id:id(++counter),review_token:`fictional-policy-proof-${counter}`};
        }
        if(phase==='publish'){
            if(receipts.has(data.publication_id))result=receipts.get(data.publication_id);
            else if((!status||status>=500)&&data.version===source.version){source={...source,version:data.version+1,publication_id:data.publication_id,rules:structuredClone(data.rules)};result={status:'published',version:source.version,publication_id:data.publication_id};receipts.set(data.publication_id,result);}
            else status ||=409;
        }
        result=structuredClone(result);const gate=gates.get(phase);if(gate){gates.delete(phase);gate.arrive();await gate.waiting;}
        if(status)return route.fulfill({status,json:{error:'Fictional private graduate policy upstream payload.'}});
        const change=damage.get(phase);damage.delete(phase);if(change)result=change(result);
        await route.fulfill({json:result,headers:{'Cache-Control':'private, no-store'}});
    });
    await page.goto('/admin/workspace/registration/');await page.getByRole('button',{name:'Undergraduate access to graduate courses',exact:true}).click();
    if(!options.openingStatus)await expect(page.getByLabel('Minimum current undergraduate pursuit GPA',{exact:true})).toBeVisible();
    return f;
}
module.exports={fixture,id,levels,defaults};
