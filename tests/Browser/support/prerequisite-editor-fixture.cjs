const {expect}=require('@playwright/test');
const {prerequisiteCurrent}=require('./prerequisite-current-contract.cjs');
const id=n=>String(n).padStart(26,'0');
const target={id:id(1),code:'PRE.201',title:'Fictional prerequisite target',active:true,credits_milli:3000};
const courses=['A','B','C','D','E'].map((code,i)=>({id:id(i+2),code:`PRE.${code}`,title:`Fictional ${code} <b>course</b>`,active:true}));
async function fixture(page,options={}){
    let version=1,state={groups:[[id(2),id(3)],[id(4)]],minimums:[1,1],grade_points_milli:[null,2675],corequisites:[id(5)],minimum_requirements:null,rule:null,credit_origin:'institutional',requirement_credit_origins:[null,'transfer'],completion_windows:[{from:null,max_age_months:60,through:null},null],equivalents:{[id(2)]:[id(5)]}},choices=[target,...courses];
    const calls=[],errors=[],faults=new Map(),gates=new Map(),damage=new Map();
    if(options.openingStatus)faults.set('read',options.openingStatus);
    const current=()=>prerequisiteCurrent('/prerequisite-groups/',{...structuredClone(state),course:target,courses:structuredClone(courses),revision:String(version).padStart(64,'0')});
    const f={calls,errors,current,change:change=>{state={...state,...structuredClone(change)};version++;},choices:rows=>{choices=rows;},fault:(phase,status)=>faults.set(phase,status),damage:(phase,run)=>damage.set(phase,run),gate:phase=>{let release,arrive;const waiting=new Promise(r=>{release=r;}),requested=new Promise(r=>{arrive=r;});gates.set(phase,{waiting,arrive});return{release,requested};}};
    page.on('pageerror',error=>errors.push(error.message));
    await page.route('**/sis/**',async route=>{
        const request=route.request(),path=new URL(request.url()).pathname,data=request.postData()?JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')):null;
        calls.push({path,data,csrf:request.headers()['x-csrf-token']});let result={items:[],next_after:null},phase=null;
        if(path==='/sis/ui/metrics/')result={cards:[],intake:[],pipeline:[],queue:[]};
        else if(path==='/sis/ui/data/courses/'){
            if(!data?.search&&!data?.after&&!options.directoryAll&&!page.url().includes('courses'))result={items:[target],next_after:null};
            else {const matches=choices.filter(row=>(!data?.after||row.id<data.after)&&(!data?.search||[row.code,row.title].some(value=>value.toLowerCase().includes(data.search.trim().toLowerCase()))));matches.sort((a,b)=>b.id.localeCompare(a.id));result={items:matches.slice(0,50),next_after:matches.length>50?matches[49].id:null};}
            if(data?.search!==undefined)phase='choices';
        }else if(path.endsWith('/prerequisite-groups/')){
            phase=data?'save':'read';const status=faults.get(phase);
            if(data&&(!status||status>=500)){const {revision,...policy}=data;state=structuredClone(policy);version++;}
            result=current();
        }else if(path.endsWith('/publication/page/'))result={items:[],next_cursor:null};
        if(phase){result=structuredClone(result);const gate=gates.get(phase);if(gate){gates.delete(phase);gate.arrive();await gate.waiting;}const status=faults.get(phase);faults.delete(phase);if(status)return route.fulfill({status,json:{error:'Fictional private prerequisite upstream payload.'}});const change=damage.get(phase);damage.delete(phase);if(change)result=change(result);}
        await route.fulfill({json:result,headers:{'Cache-Control':'private, no-store'}});
    });
    await page.goto('/admin/workspace/courses/');await page.getByRole('button',{name:target.title,exact:true}).click();await page.getByRole('button',{name:'Edit prerequisites',exact:true}).click();
    if(!options.openingStatus)await expect(page.getByRole('region',{name:'Requirement 1',exact:true})).toBeVisible();return f;
}
module.exports={fixture,id,target,courses};
