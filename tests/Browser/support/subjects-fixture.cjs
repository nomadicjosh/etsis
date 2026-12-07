const {expect}=require('@playwright/test');
const {workspaceTool}=require('./workspace-actions.cjs');
const id=n=>String(n).padStart(26,'0'),hash=n=>String(n).padStart(64,'0');
const subject=(n,code,title,active=true)=>({id:id(n),code,title,active,revision:hash(n)});
async function fixture(page,options={}) {
    let rows=[subject(2,'MATH','Fictional mathematics'),subject(3,'HIST','Fictional history')],assigned=options.empty?null:rows[0],serial=10;
    const calls=[],errors=[],faults=new Map(),damage=new Map(),gates=new Map();
    if(options.openingStatus)faults.set(options.library?'page':'read',options.openingStatus);
    const f={calls,errors,library:value=>{rows=structuredClone(value);},rows:()=>structuredClone(rows),assigned:()=>structuredClone(assigned),
        change:row=>{row={...row,revision:hash(serial++)};rows=rows.map(r=>r.id===row.id?structuredClone(row):r);if(assigned?.id===row.id)assigned=row;},assign:row=>{assigned=row;},
        fault:(phase,status)=>faults.set(phase,status),damage:(phase,run)=>damage.set(phase,run),
        gate:phase=>{let release,arrive;const waiting=new Promise(r=>{release=r;}),requested=new Promise(r=>{arrive=r;});gates.set(phase,{waiting,arrive});return{release,requested};}};
    page.on('pageerror',error=>errors.push(error.message));
    await page.route('**/sis/**',async route=>{
        const request=route.request(),path=new URL(request.url()).pathname,data=request.postData()?JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')):null;
        calls.push({path,data,csrf:request.headers()['x-csrf-token']});let result={items:[],next_after:null},phase=null;
        if(path==='/sis/ui/metrics/')result={cards:[],intake:[],pipeline:[],queue:[]};
        else if(path==='/sis/ui/data/courses/')result={items:[{id:id(1),code:'MATH.101',title:'Fictional algebra',credits_milli:3000,active:true}],next_after:null};
        else if(path==='/sis/catalog/subjects/') {phase='page';const matching=rows.filter(r=>(!data.after||r.id>data.after)&&(!data.search||[r.code,r.title].some(v=>v.toLowerCase().includes(data.search.toLowerCase()))));result={items:matching.slice(0,50),next_after:matching.length>50?matching[49].id:null};}
        else if(path==='/sis/catalog/subjects/current/') {phase='current';result={subject:rows.find(r=>data.id?r.id===data.id:r.code===data.code)||null};}
        else if(path==='/sis/catalog/subjects/save/') {
            phase='save';const status=faults.get(phase);
            if(!status||status===503){const row={...data,id:data.id||id(serial++),revision:hash(serial++),code:data.code.trim().toUpperCase(),title:data.title.trim()};rows=rows.filter(r=>r.id!==row.id);rows.push(row);rows.sort((a,b)=>a.id.localeCompare(b.id));if(assigned?.id===row.id)assigned=row;result=row;}
        }else if(path===`/sis/courses/${id(1)}/subject/`) {
            phase=data?'assign':'read';const status=faults.get(phase);
            if(data&&(!status||status===503))assigned=rows.find(r=>r.id===data.subject_id)||null;
            result=data?{status:'saved'}:{course:{id:id(1),code:'MATH.101',title:'Fictional algebra'},subject:assigned?{id:assigned.id,code:assigned.code,title:assigned.title}:null,revision:assigned?assigned.revision:hash(0)};
        }else if(path.endsWith('/publication/page/'))result={items:[],next_cursor:null};
        if(phase){result=structuredClone(result);const gate=gates.get(phase);if(gate){gates.delete(phase);gate.arrive();await gate.waiting;}
            const status=faults.get(phase);faults.delete(phase);if(status)return route.fulfill({status,json:{error:'Fictional private subject upstream analysis.'}});
            const change=damage.get(phase);damage.delete(phase);if(change)result=change(result);}
        await route.fulfill({json:result,headers:{'Cache-Control':'private, no-store'}});
    });
    await page.goto('/admin/workspace/courses/');
    if(options.library)await workspaceTool(page,'Subjects');else {await page.getByRole('button',{name:'Fictional algebra',exact:true}).click();await page.getByRole('button',{name:'Course subject',exact:true}).click();}
    if(!options.openingStatus)await expect(page.getByRole('button',{name:options.library?'Edit MATH':'Choose subject',exact:true})).toBeVisible();
    return f;
}
module.exports={fixture,id,hash,subject};
