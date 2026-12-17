'use strict';
const path = require('node:path');
const labels = require('./admission-labels.cjs');
const { expect } = require('@playwright/test');
async function fixture(page, action = 'create', portal = false) {
    await page.route('**/dated-availability-fixture/', route => route.fulfill({contentType:'text/html',body:`<!doctype html><html lang="en"><head><title>Fictional dated availability</title></head><body><main class="container py-4"><h1>Fictional advising office</h1><button id="other">Another advisor</button>${!portal ? '<aside id="record-drawer" class="record-drawer offcanvas offcanvas-end" tabindex="-1" aria-labelledby="record-title"><h2 id="record-title">Fictional advisor availability</h2><button class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close record"></button>' : ''}<div id="availability" class="offcanvas-body"></div>${!portal ? '</aside>' : ''}</main></body></html>`}));
    await page.goto('/dated-availability-fixture/');
    for(const file of ['vendor/bootstrap.min.css','css/application-form.css',...(!portal ? ['css/workspace.css'] : [])])await page.addStyleTag({path:path.resolve('public/assets',file)});
    await page.addScriptTag({path:path.resolve('public/assets/vendor/bootstrap.bundle.min.js')});
    await labels(page,'advising-availability-labels');
    for(const file of ['private-workflow-actions.js','advising-availability.js'])await page.addScriptTag({path:path.resolve('public/assets/js',file)});
    const errors=[];page.on('pageerror',e=>errors.push(e.message));
    await page.evaluate(({action,portal})=>{
        const node=(tag,attrs={},...children)=>{const e=document.createElement(tag);for(const[key,value]of Object.entries(attrs)){
            if(key.startsWith('on'))e.addEventListener(key.slice(2),value);else if(['value','hidden','disabled','required','open'].includes(key))e[key]=value;else e.setAttribute(key,value);
        }e.append(...children.flat(Infinity).filter(v=>v!==null&&v!==undefined));return e;};
        const row={id:'original',status:'open',version:0,time:{start:'2026-12-06T13:00',end:'2026-12-06T15:00',timezone:'America/Los_Angeles'},slot_minutes:30,message:'Fictional original offered instructions.',close_reason:null,expired:false};
        const s=window.availabilityState={calls:[],faults:{},gates:{},release:{},receipts:{},lost:false,canCreate:true,newId:'new-window',items:action==='create'?[]:[row],older:[{...structuredClone(row),id:'older'}],returned:false,switched:false};
        s.pause=stage=>{s.gates[stage]=new Promise(resolve=>{s.release[stage]=()=>{delete s.gates[stage];resolve();};});};
        document.getElementById('other').onclick=()=>{s.switched=true;};
        if(!portal)bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('record-drawer')).show();
        window.availabilityEditor=window.createAdvisingAvailability({node,labels:JSON.parse(document.getElementById('advising-availability-labels').textContent),request:async(url,method,body)=>{
            const stage=url.endsWith('/list/')?'list':'write';s.calls.push({stage,url,body:structuredClone(body)});if(s.gates[stage])await s.gates[stage];if(s.faults[stage])throw Object.assign(new Error('Fictional private upstream diagnostic.'),{status:s.faults[stage]});
            if(stage==='write'){
                const intent=JSON.stringify({url,body});if(!s.receipts[intent]){
                    if(url.endsWith('/create/'))s.items.unshift({...structuredClone(row),id:body.window_id,time:{start:body.start,end:body.end,timezone:body.timezone},slot_minutes:body.slot_minutes,message:body.message});
                    else{const item=[...s.items,...s.older].find(item=>item.id===body.window_id);item.status='closed';item.version++;item.close_reason=body.message;}
                    s.receipts[intent]={id:body.window_id};
                }
                if(s.lost){s.lost=false;throw Object.assign(new Error('Fictional accepted reply lost.'),{status:503});}return s.receipts[intent];
            }
            const items=(body.after?s.older:s.items).filter(item=>(item.status==='closed')===body.finished);
            return {items:s.malformed?[{...row,time:null}]:structuredClone(items),next_after:body.after?null:'older',new_id:s.newId,host_name:'Fictional original advisor',can_create:s.canCreate,timezone:'America/Los_Angeles',
                host_person_id:'01K00000000000000000000011',finished:body.finished,after:s.mismatchedPage?'substituted page':body.after};
        }}).manage(document.getElementById('availability'),'/fictional/availability/',{portal,back:()=>{s.returned=true;}});
    },{action,portal});
    await expect(page.getByRole('button',{name:'Refresh availability',exact:true})).toBeEnabled();
    if(action==='create'){
        await page.getByRole('button',{name:'Add availability',exact:true}).click();await page.getByLabel('Availability starts at',{exact:true}).fill('2026-12-07T11:00');await page.getByLabel('Availability ends at',{exact:true}).fill('2026-12-07T12:00');
        await page.getByLabel('Minutes per appointment',{exact:true}).fill('20');await page.getByLabel('Meeting instructions visible to students',{exact:true}).fill('Fictional retained new offer instructions.');
    }else{await page.getByText('Close availability',{exact:true}).click();await page.getByLabel('Reason for closing availability',{exact:true}).fill('Fictional retained closure reason.');}
    return {errors};
}
module.exports={fixture};
