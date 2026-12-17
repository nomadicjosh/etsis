'use strict';
const path=require('node:path');
const labels=require('./admission-labels.cjs');
const {expect}=require('@playwright/test');
async function fixture(page,phase='confirmation'){
    await page.route('**/booking-policy-fixture/',route=>route.fulfill({contentType:'text/html',body:'<!doctype html><html lang="en"><head><title>Fictional booking policy</title></head><body><main class="container py-4"><h1>Fictional advising office</h1><button id="other">Another workflow</button><aside id="record-drawer" class="record-drawer offcanvas offcanvas-end" tabindex="-1" aria-labelledby="record-title"><h2 id="record-title">Fictional policy</h2><button class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close record"></button><div id="policy" class="offcanvas-body"></div></aside></main></body></html>'}));
    await page.goto('/booking-policy-fixture/');for(const file of ['vendor/bootstrap.min.css','css/workspace.css','css/application-form.css'])await page.addStyleTag({path:path.resolve('public/assets',file)});
    await page.addScriptTag({path:path.resolve('public/assets/vendor/bootstrap.bundle.min.js')});await labels(page,'advising-booking-policy-labels','/admin/');
    for(const file of ['private-workflow-actions.js','advising-booking-policy.js'])await page.addScriptTag({path:path.resolve('public/assets/js',file)});
    const errors=[];page.on('pageerror',e=>errors.push(e.message));
    await page.evaluate(()=>{
        const node=(tag,attrs={},...children)=>{const e=document.createElement(tag);for(const[key,value]of Object.entries(attrs)){
            if(key.startsWith('on'))e.addEventListener(key.slice(2),value);else if(['value','hidden','disabled','required'].includes(key))e[key]=value;else e.setAttribute(key,value);
        }e.append(...children.flat(Infinity).filter(v=>v!==null&&v!==undefined));return e;};
        const defaults={maximum_active:20,notice_minutes:0,horizon_days:366};
        const s=window.policyState={calls:[],faults:{},gates:{},release:{},receipts:{},lost:false,revision:0,publication:null,rules:structuredClone(defaults),sequence:1,switched:false,history:[]};
        s.pause=stage=>{s.gates[stage]=new Promise(resolve=>{s.release[stage]=()=>{delete s.gates[stage];resolve();};});};document.getElementById('other').onclick=()=>{s.switched=true;};
        const snapshot=()=>({publication_id:s.publication,revision:s.revision,rules:structuredClone(s.rules)});
        const rules=body=>Object.fromEntries(['maximum_active','notice_minutes','horizon_days','student_class_mode','advisor_teaching_mode'].map(key=>[key,body[key]]));
        const request=async(url,method,body)=>{
            const stage=url.endsWith('/view/')?'view':url.endsWith('/review/')?'review':url.endsWith('/history/')?'history':url.endsWith('/receipt/')?'receipt':'write';s.calls.push({stage,url,body:structuredClone(body)});
            if(s.gates[stage])await s.gates[stage];if(s.faults[stage])throw Object.assign(new Error('Fictional private upstream diagnostic.'),{status:s.faults[stage]});
            if(stage==='view')return{current:s.malformed?{...snapshot(),rules:{maximum_active:'bad'}}:snapshot(),defaults};
            if(stage==='history'){const rows=s.history.filter(row=>body.before===null||row.revision<body.before);return{before:body.before,items:structuredClone(rows.slice(0,10)),next_before:rows.length>10?rows[9].revision:null};}
            if(stage==='receipt'){
                const record=s.history.find(row=>row.id===body.id);
                if(!record)throw Object.assign(new Error('Fictional missing change.'),{status:404});
                return{publication_id:record.id,revision:record.revision,rules:structuredClone(record.rules),at:record.at,current:snapshot()};
            }
            if(stage==='review')return{id:String(s.sequence).padStart(26,'0'),version:body.version,before:snapshot(),rules:rules(body),reason:s.mismatch?'Fictional altered review reason.':body.reason.replace(/^[ \t\r\n]+|[ \t\r\n]+$/g,''),review_token:`fictional-proof-${s.sequence++}`};
            const key=JSON.stringify(body);if(!s.receipts[key]){s.revision++;s.publication=body.id;s.rules=rules(body);s.history.unshift({id:body.id,revision:s.revision,rules:s.rules,reason:body.reason,at:'2026-12-05T10:00:00Z'});s.receipts[key]={id:body.id,revision:s.revision};}
            if(s.lost){s.lost=false;throw Object.assign(new Error('Fictional accepted reply lost.'),{status:503});}return s.receipts[key];
        };
        window.policyEditor=window.createAdvisingBookingPolicy({node,request,labels:JSON.parse(document.getElementById('advising-booking-policy-labels').textContent),openDrawer:()=>{
            const body=document.getElementById('policy');body.replaceChildren();bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('record-drawer')).show();return body;
        }});policyEditor.open();
    });
    await expect(page.getByLabel('Maximum active appointments per program pursuit',{exact:true})).toBeVisible();if(phase==='initial')return{errors};
    await page.getByLabel('Maximum active appointments per program pursuit',{exact:true}).fill('3');await page.getByLabel('Minimum advance notice in minutes',{exact:true}).fill('60');await page.getByLabel('Booking horizon in calendar days',{exact:true}).fill('30');
    await page.getByLabel('Published student class overlaps',{exact:true}).selectOption('block');await page.getByLabel('Published advisor teaching overlaps',{exact:true}).selectOption('block');await page.getByLabel('Reason for this policy change',{exact:true}).fill('Fictional retained private policy reason.');
    if(phase==='draft')return{errors};await page.getByRole('button',{name:'Review booking policy',exact:true}).click();await expect(page.getByRole('button',{name:'Confirm policy change',exact:true})).toBeEnabled();return{errors};
}
module.exports={fixture};
