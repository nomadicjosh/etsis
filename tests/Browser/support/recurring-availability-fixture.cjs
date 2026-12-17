'use strict';
const path=require('node:path');
const labels=require('./admission-labels.cjs');
const {expect}=require('@playwright/test');
async function fixture(page,action='create',portal=false,failInitialList=false){
    await page.route('**/recurring-availability-fixture/',route=>route.fulfill({contentType:'text/html',body:`<!doctype html><html lang="en"><head><title>Fictional recurring availability</title></head><body><main class="container py-4"><h1>Fictional advising office</h1><button id="other">Another advisor</button>${!portal?'<aside id="record-drawer" class="record-drawer offcanvas offcanvas-end" tabindex="-1" aria-labelledby="record-title"><h2 id="record-title">Fictional availability</h2><button class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close record"></button>':''}<div id="availability" class="offcanvas-body"></div>${!portal?'</aside>':''}</main></body></html>`}));
    await page.goto('/recurring-availability-fixture/');for(const file of ['vendor/bootstrap.min.css','css/application-form.css',...(!portal?['css/workspace.css']:[])])await page.addStyleTag({path:path.resolve('public/assets',file)});
    await page.addScriptTag({path:path.resolve('public/assets/vendor/bootstrap.bundle.min.js')});await labels(page,'advising-availability-labels');
    for(const file of ['private-workflow-actions.js','advising-recurring-availability.js','advising-availability.js'])await page.addScriptTag({path:path.resolve('public/assets/js',file)});
    const errors=[];page.on('pageerror',e=>errors.push(e.message));
    await page.evaluate(({action,portal,failInitialList})=>{
        const node=(tag,attrs={},...children)=>{const e=document.createElement(tag);for(const[key,value]of Object.entries(attrs)){
            if(key.startsWith('on'))e.addEventListener(key.slice(2),value);else if(['value','hidden','disabled','required','open','checked'].includes(key))e[key]=value;else e.setAttribute(key,value);
        }e.append(...children.flat(Infinity).filter(v=>v!==null&&v!==undefined));return e;};
        const pattern={from:'2026-12-07',through:'2026-12-21',start_time:'10:00',end_time:'12:00',weekdays:[1],interval_weeks:1,excluded_dates:['2026-12-14'],timezone:'America/Los_Angeles'};
        const windows=['2026-12-07','2026-12-21'].map((date,i)=>({id:`member-${i}`,time:{start:`${date}T10:00`,end:`${date}T12:00`,timezone:pattern.timezone},status:'open',close_reason:null}));
        const original={id:'original-series',pattern,windows,message:'Fictional original recurring instructions.',slot_minutes:30,status:'open',version:0};
        const s=window.recurringState={calls:[],faults:failInitialList?{list:503}:{},gates:{},release:{},receipts:{},lost:false,sequence:1,canCreate:true,switched:false,returned:false,items:action==='create'?[]:[original],older:[{...structuredClone(original),id:'older-series'}]};
        s.pause=stage=>{s.gates[stage]=new Promise(resolve=>{s.release[stage]=()=>{delete s.gates[stage];resolve();};});};document.getElementById('other').onclick=()=>{s.switched=true;};
        if(!portal)bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('record-drawer')).show();
        window.recurringParent=window.createAdvisingAvailability({node,labels:JSON.parse(document.getElementById('advising-availability-labels').textContent),request:async(url,method,body)=>{
            const stage=url.endsWith('/series-list/')?'list':url.endsWith('/series-view/')?'detail':url.includes('/review-series')?'review':url.endsWith('/create-series/')||url.endsWith('/close-series/')?'write':'dated';
            s.calls.push({stage,url,body:structuredClone(body)});if(s.gates[stage])await s.gates[stage];if(s.faults[stage])throw Object.assign(new Error('Fictional private upstream diagnostic.'),{status:s.faults[stage]});
            if(stage==='dated')return{items:[],next_after:null,new_id:'dated',host_name:'Fictional advisor',can_create:true,timezone:pattern.timezone,
                host_person_id:'01K00000000000000000000011',finished:body.finished,after:body.after};
            if(stage==='list')return{items:(body.after?s.older:s.items).map(item=>({id:item.id,from:item.pattern.from,through:item.pattern.through,status:item.status,count:item.windows.length})),next_after:body.after?null:'older',can_create:s.canCreate,
                host_person_id:'01K00000000000000000000011',after:s.wrongPage?'other':body.after};
            const item=[...s.items,...s.older].find(item=>item.id===body.series_id);
            if(stage==='detail')return{series:{...structuredClone(item),...(s.mismatch?{id:'another-series'}:{})},windows:structuredClone(item.windows),remaining_ids:item.status==='open'?item.windows.filter(w=>w.status==='open').map(w=>w.id):[]};
            if(stage==='review'){
                const proof={revision:`revision-${s.sequence}`,review_token:`fictional-proof-${s.sequence++}`};
                if(url.endsWith('/review-series-close/'))return{...proof,series_id:s.mismatch?'another-series':item.id,version:item.version,window_ids:item.windows.filter(w=>w.status==='open').map(w=>w.id),windows:structuredClone(item.windows.filter(w=>w.status==='open')),reason:body.message};
                const proposed=Object.fromEntries(Object.keys(pattern).map(key=>[key,body[key]]));const selected=windows.filter(w=>!body.excluded_dates.includes(w.time.start.slice(0,10)));
                return{...proof,series_id:`new-series-${s.sequence}`,pattern:proposed,slot_minutes:body.slot_minutes,message:s.mismatch?'Fictional altered review wording.':body.message,window_ids:selected.map(w=>w.id),windows:structuredClone(selected)};
            }
            const key=JSON.stringify({url,body});if(!s.receipts[key]){
                if(url.endsWith('/create-series/'))s.items.push({...structuredClone(original),id:body.series_id,pattern:Object.fromEntries(Object.keys(pattern).map(key=>[key,body[key]])),slot_minutes:body.slot_minutes,message:body.message,windows:windows.filter(w=>body.window_ids.includes(w.id)).map(w=>structuredClone(w))});
                else{item.version++;item.status='closed';for(const w of item.windows.filter(w=>body.window_ids.includes(w.id))){w.status='closed';w.close_reason=body.message;}}
                s.receipts[key]={id:body.series_id};
            }
            if(s.lost){s.lost=false;throw Object.assign(new Error('Fictional accepted reply lost.'),{status:503});}return s.receipts[key];
        }}).manage(document.getElementById('availability'),'/fictional/availability/',{portal,back:()=>{s.returned=true;}});
    },{action,portal,failInitialList});
    await page.getByRole('button',{name:'Recurring availability',exact:true}).click();
    if(action==='list')return{errors};
    if(action==='create'){
        await page.getByRole('button',{name:'Add recurring availability',exact:true}).click();await page.getByLabel('First pattern date',{exact:true}).fill('2026-12-07');await page.getByLabel('Last pattern date',{exact:true}).fill('2026-12-21');await page.getByLabel('Monday',{exact:true}).check();
        await page.getByLabel('Skipped availability dates',{exact:true}).fill('2026-12-14');await page.getByLabel('Meeting instructions visible to students',{exact:true}).fill('Fictional retained recurring proposal.');await page.getByRole('button',{name:'Review dated windows',exact:true}).click();
    }else{await page.getByRole('button',{name:'View recurring offer',exact:true}).click();await page.getByLabel('Reason for closing availability',{exact:true}).fill('Fictional retained recurring closure reason.');await page.getByRole('button',{name:'Review remaining-window closure',exact:true}).click();}
    await expect(page.getByRole('button',{name:action==='create'?'Confirm recurring offer':'Close listed windows',exact:true})).toBeEnabled();return{errors};
}
module.exports={fixture};
