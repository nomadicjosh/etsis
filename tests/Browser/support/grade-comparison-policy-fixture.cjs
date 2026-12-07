const {expect}=require('@playwright/test');
const {workspaceTool}=require('./workspace-actions.cjs');
const exact={rounding:'none',decimal_places:null,cap_at_hundred:false};
const payload=request=>request.postData()?JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')):null;
async function fixture(page) {
    const calls=[],errors=[],faults=new Map(),gates=new Map(),damage=new Map(),receipts=new Map();
    let source={rules:structuredClone(exact),version:0,publication_id:null},sequence=0;
    const next=()=>String(++sequence).padStart(26,'0');
    const f={calls,errors,receipts,source:()=>structuredClone(source),
        fault:(path,status)=>faults.set(path,status),damage:(path,change)=>damage.set(path,change),
        publish:(rules=exact)=>{source={version:source.version+1,rules:structuredClone(rules),publication_id:next()};return f.source();},
        gate:path=>{let release,arrive;const waiting=new Promise(resolve=>{release=resolve;}),arrived=new Promise(resolve=>{arrive=resolve;});gates.set(path,{waiting,arrive});return {release,arrived};}};
    page.on('pageerror',error=>errors.push(error.message));
    await page.route('**/sis/**',async route=>{
        const request=route.request(),path=new URL(request.url()).pathname,body=payload(request);
        calls.push({path,body,csrf:request.headers()['x-csrf-token']});
        let data={items:[],next_after:null};
        if(path==='/sis/ui/metrics/')data={cards:[],intake:[],pipeline:[],queue:[]};
        const phase=path==='/sis/grade-comparison-policy/'?'source':path.endsWith('/grade-comparison-policy/review/')?'review':path.endsWith('/grade-comparison-policy/publish/')?'publish':null;
        if(phase==='source')data=f.source();
        if(phase==='review')data={...body,publication_id:next(),review_token:'fictional-proof-'+sequence};
        const status=faults.get(phase);if(status)faults.delete(phase);
        if(phase==='publish'&&(!status||status===503)) {
            if(!receipts.has(body.publication_id)) {
                source={rules:structuredClone(body.rules),version:body.version+1,publication_id:body.publication_id};
                receipts.set(body.publication_id,{status:'published',version:source.version,publication_id:body.publication_id});
            }
            data=structuredClone(receipts.get(body.publication_id));
        }
        const gate=gates.get(phase);if(gate){gates.delete(phase);gate.arrive();await gate.waiting;}
        if(status) {return route.fulfill({status,json:{error:'Fictional private upstream secret',fields:[{message:'Fictional private upstream secret'}]}});}
        const change=damage.get(phase);if(change){damage.delete(phase);data=change(data);}
        await route.fulfill({json:data,headers:{'Cache-Control':'private, no-store'}});
    });
    await page.goto('/admin/workspace/students/');await workspaceTool(page,'Publish institutional grade comparison policy');
    return f;
}
async function fill(page,reason='  Fictional publication <img src=x onerror=alert(1)>  ') {
    await page.getByLabel('Rounding rule',{exact:true}).selectOption('half_even');
    await page.getByLabel('Decimal places',{exact:true}).selectOption('0');
    await page.getByLabel('Reason for policy publication',{exact:true}).fill(reason);
}
async function review(page){await page.getByRole('button',{name:'Review institutional policy',exact:true}).click();await expect(page.getByRole('button',{name:'Publish comparison policy',exact:true})).toBeEnabled();}
module.exports={fixture,fill,review,exact,workspaceTool,payload};
