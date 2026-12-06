'use strict';
const path = require('node:path');
const labels = require('./admission-labels.cjs');
const { expect } = require('@playwright/test');
async function fixture(page, stage = 'confirm', dialog = false) {
    await page.route('**/self-booking-fixture/',route => route.fulfill({contentType:'text/html',body:`<!doctype html><html lang="en"><head><title>Fictional self booking</title></head><body><main class="container py-4"><h1>Fictional student appointments</h1><button id="other">Another pursuit</button>${dialog ? '<dialog aria-label="Fictional booking dialog" open>' : ''}<div id="booking"></div>${dialog ? '</dialog>' : ''}</main></body></html>`}));
    await page.goto('/self-booking-fixture/');
    for (const file of ['vendor/bootstrap.min.css','css/application-form.css']) await page.addStyleTag({path:path.resolve('public/assets',file)});
    await labels(page,'advising-availability-labels'); await page.addScriptTag({path:path.resolve('public/assets/js/private-workflow-actions.js')});
    await page.addScriptTag({path:path.resolve('public/assets/js/advising-availability.js')});
    const errors=[]; page.on('pageerror',e => errors.push(e.message));
    await page.evaluate(holdInitial => {
        const node=(tag,attrs={},...children) => {const e=document.createElement(tag);for(const [key,value] of Object.entries(attrs)){
            if(key.startsWith('on'))e.addEventListener(key.slice(2),value);else if(['value','hidden','disabled','required'].includes(key))e[key]=value;else e.setAttribute(key,value);
        }e.append(...children.flat(Infinity).filter(v=>v!==undefined&&v!==null));return e;};
        const time=(start='13:00',end='13:30')=>({start:`2026-12-06T${start}`,end:`2026-12-06T${end}`,timezone:'America/Los_Angeles'});
        const s=window.bookingState={calls:[],faults:{},gates:{},release:{},receipts:{},lost:false,blocked:false,capacity:false,noHosts:false,mismatch:false,sequence:1,switched:false,returned:false,currentStatus:'scheduled'};
        s.pause=stage=>{s.gates[stage]=new Promise(resolve=>{s.release[stage]=()=>{delete s.gates[stage];resolve();};});};
        document.getElementById('other').onclick=()=>{s.switched=true;};
        const request=async(url,method,body)=>{
            const stage=url.endsWith('/book/')?'write':url.endsWith('/list/')?'current':!Object.keys(body).length?'initial':body.window_id?'slots':'windows';
            s.calls.push({stage,url,body:structuredClone(body)});if(s.gates[stage])await s.gates[stage];if(s.faults[stage])throw Object.assign(new Error('Fictional private upstream diagnostic.'),{status:s.faults[stage]});
            if(stage==='write'){const key=JSON.stringify(body);s.receipts[key]||={id:body.appointment_id};if(s.lost){s.lost=false;throw Object.assign(new Error('Fictional accepted reply lost.'),{status:503});}return s.receipts[key];}
            if(stage==='current')return{items:[{id:s.mismatch?'another-appointment':body.appointment_id,status:s.currentStatus,time:time(),message:'Fictional current appointment details.',host_name:'Fictional advisor'}]};
            const window={id:s.mismatch?'another-window':'window-original',version:0,time:time('13:00','15:00'),message:'Fictional private offered instructions.'};
            const packet={hosts:s.noHosts?[]:[{id:'host-original',name:'Fictional advisor'}],today:'2026-12-05',timezone:'America/Los_Angeles',new_id:`appointment-${s.sequence++}`,windows:[],slots:[],capacity_reached:s.capacity};
            if(stage==='windows')packet.windows=[window];
            if(stage==='slots'){packet.window=window;packet.slots=[...(!s.blocked?[time()]:[]),time('13:30','14:00')];}
            return packet;
        };
        if(holdInitial)s.pause('initial');
        window.bookingEditor=window.createAdvisingAvailability({node,request,labels:JSON.parse(document.getElementById('advising-availability-labels').textContent)}).book(document.getElementById('booking'),'/fictional/appointments/',{back:()=>{s.returned=true;}});
    },stage==='waiting');
    if(stage==='waiting')return{errors};
    await expect(page.getByRole('button',{name:'Find availability',exact:true})).toBeEnabled();
    if(stage==='initial')return{errors};
    await page.getByLabel('Availability date',{exact:true}).fill('2026-12-06');await page.getByRole('button',{name:'Find availability',exact:true}).click();
    if(stage==='windows')return{errors};
    await page.getByRole('button',{name:'View available times',exact:true}).click();if(stage==='slots')return{errors};
    await page.getByRole('button',{name:'Choose this time · 13:00 – 13:30',exact:true}).click();return{errors};
}
module.exports={fixture};
