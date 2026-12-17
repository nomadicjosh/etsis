const { recordAction } = require('./workspace-actions.cjs');
const {expect}=require('@playwright/test');
const {fixture:workspace,id}=require('./registration-eligibility-fixture.cjs');
const section={id:id(1),section_code:'SCI.501.A',course_code:'SCI.501',title:'Fictional research',term_code:'26/FA'};
async function fixture(page,options={}){
    const shared=await workspace(page),calls=[],faults=new Map(),gates=new Map(),damage=new Map(),receipts=new Map();let count=100;
    let current={pursuit_id:id(31),version:0,required:true,can_advisor:true,can_registrar:false,advisor_recorded:false,registrar_recorded:false,
        checks:[{code:'graduate_academic',label:'Graduate-course academic eligibility',status:'met',message:'Fictional current pursuit meets academic policy.'},{code:'graduate_advisor',label:'Advisor approval',status:'blocked',message:'Fictional assigned advisor consent required.'}],...options.source},sections=[section];
    if(options.openingStatus)faults.set('current',options.openingStatus);
    const f={calls,errors:shared.errors,current:()=>structuredClone(current),change:patch=>{current={...current,...patch,version:current.version+1};},sections:rows=>{sections=rows;},fault:(phase,status)=>faults.set(phase,status),damage:(phase,run)=>damage.set(phase,run),gate:phase=>{let release,arrive;const waiting=new Promise(r=>{release=r;}),requested=new Promise(r=>{arrive=r;});gates.set(phase,{waiting,arrive});return{release,requested};}};
    const handler=async route=>{
        const request=route.request(),path=new URL(request.url()).pathname,phase=path.endsWith('/current/')?'current':path.endsWith('/review/')?'review':'confirm';
        const data=JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));calls.push({phase,data,csrf:request.headers()['x-csrf-token']});let result=structuredClone(current),status=faults.get(phase);faults.delete(phase);
        if(phase==='review'){if(data.version!==current.version&&!status)status=409;result={...data,reason:data.reason.trim(),operation_id:id(++count),revision:'a'.repeat(64),effective_at:'2026-12-07T17:00:00.000000Z',review_token:`fictional-approval-${count}`};}
        if(phase==='confirm'){
            if(receipts.has(data.operation_id))result=receipts.get(data.operation_id);
            else if((!status||status>=500)&&data.version===current.version){current.version++;if(data.action.startsWith('advisor_'))current.advisor_recorded=data.action==='advisor_approve';else current.registrar_recorded=data.action==='registrar_override';result={status:'recorded',operation_id:data.operation_id,version:current.version};receipts.set(data.operation_id,result);}else status ||=409;
        }
        result = { student_id: path.split('/')[3], section_id: path.split('/')[5],
            ...(phase === 'confirm' ? { pursuit_id: data.pursuit_id, action: data.action, effective_at: data.effective_at } : {}),
            ...structuredClone(result) };
        const gate=gates.get(phase);if(gate){gates.delete(phase);gate.arrive();await gate.waiting;}if(status)return route.fulfill({status,json:{error:'Fictional private graduate approval upstream payload.'}});const change=damage.get(phase);damage.delete(phase);if(change)result=change(result);await route.fulfill({json:result,headers:{'Cache-Control':'private, no-store'}});
    };
    await page.route('**/sis/students/*/graduate-courses/**',handler);
    await page.route('**/portal/api/courses/**',async route=>{
        const url=new URL(route.request().url()),search=url.searchParams.get('q')||'',after=url.searchParams.get('after'),phase='sections';calls.push({phase,search,after});
        let result=(()=>{const matches=sections.filter(row=>(!after||row.id<after)&&(!search||`${row.title} ${row.course_code}`.includes(search))).sort((a,b)=>b.id.localeCompare(a.id));return{items:matches.slice(0,24),next_after:matches.length>24?matches[23].id:null};})();const gate=gates.get(phase);if(gate){gates.delete(phase);gate.arrive();await gate.waiting;}const status=faults.get(phase);faults.delete(phase);if(status)return route.fulfill({status,json:{error:'Fictional private section upstream payload.'}});const change=damage.get(phase);damage.delete(phase);if(change)result=change(result);await route.fulfill({json:result});
    });
    await page.goto('/admin/workspace/students/');await page.getByRole('searchbox',{name:'Search this workspace',exact:true}).fill('Fictional');await page.getByRole('button',{name:'Search',exact:true}).click();await page.getByRole('button',{name:'Fictional Student',exact:true}).click();await recordAction(page, 'Review graduate-course approvals');
    if(options.chooser)await expect(page.getByRole('button',{name:'SCI.501 · SCI.501.A · 26/FA — Fictional research',exact:true})).toBeVisible();
    if(!options.chooser){await page.getByRole('button',{name:'SCI.501 · SCI.501.A · 26/FA — Fictional research',exact:true}).click();if(!options.openingStatus)await expect(page.getByRole('region',{name:'Current graduate-course eligibility',exact:true})).toBeVisible();}
    return f;
}
module.exports={fixture,id,section};
