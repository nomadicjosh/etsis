const {expect}=require('@playwright/test');
const {workspaceTool}=require('./workspace-actions.cjs');
const initial={checklist:{required:false,revision:0},answers:{mode:'request',revision:0},offers:{require_acceptance:true,revision:0},withdrawals:{mode:'request',revision:0}};
async function fixture(page,options={}){
    let policies=structuredClone(initial);const calls=[],errors=[],faults=new Map(),gates=new Map(),damage=new Map();
    if(options.openingStatus)faults.set('read',options.openingStatus);
    const f={calls,errors,current:()=>structuredClone(policies),change:(area,value)=>{const key=area==='checklist'?'required':area==='offers'?'require_acceptance':'mode';policies[area]={[key]:value,revision:policies[area].revision+1};},fault:(phase,status)=>faults.set(phase,status),damage:(phase,run)=>damage.set(phase,run),gate:phase=>{let release,arrive;const waiting=new Promise(r=>{release=r;}),requested=new Promise(r=>{arrive=r;});gates.set(phase,{waiting,arrive});return{release,requested};}};
    page.on('pageerror',error=>errors.push(error.message));await page.route('**/sis/**',async route=>{const request=route.request(),path=new URL(request.url()).pathname,data=request.postData()?JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')):null;let result={items:[],next_after:null};
        if(path==='/sis/ui/metrics/')result={cards:[],intake:[],pipeline:[],queue:[]};
        if(path==='/sis/admission-policy/'){
            const phase=data?'save':'read';calls.push({phase,data,csrf:request.headers()['x-csrf-token']});let status=faults.get(phase);faults.delete(phase);
            if(data){if((!status||status>=500)&&data.revision===policies[data.area].revision){f.change(data.area,data[data.area==='checklist'?'required':data.area==='offers'?'require_acceptance':'mode']);}else status ||=409;result=policies[data.area];}else result=policies;
            result=structuredClone(result);const gate=gates.get(phase);if(gate){gates.delete(phase);gate.arrive();await gate.waiting;}if(status)return route.fulfill({status,json:{error:'Fictional private admission policy upstream payload.'}});const run=damage.get(phase);damage.delete(phase);if(run)result=run(result);
        }
        await route.fulfill({json:result,headers:{'Cache-Control':'private, no-store'}});
    });await page.goto('/admin/workspace/applications/');if(!options.openingStatus)await page.evaluate(()=>{window.fictionalPolicyShown=new Promise(resolve=>document.getElementById('record-drawer').addEventListener('shown.bs.offcanvas',()=>resolve(true),{once:true}));});await workspaceTool(page,'Configure admissions policies');if(!options.openingStatus)await page.evaluate(async()=>{await window.fictionalPolicyShown;delete window.fictionalPolicyShown;});if(!options.openingStatus){await expect(page.getByRole('group',{name:'Offer acceptance',exact:true})).toBeVisible();await expect(page.locator('#record-drawer')).not.toHaveClass(/showing|hiding/);}return f;
}
module.exports={fixture,initial};
