const {test,expect} = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => `01K${String(n).padStart(23,'0')}`;
const student=id(41), program=id(42), pursuit=id(43);
const noticePaths = ['admissions','academic','transcript','standing','graduation','registration','advising','enrollment']
    .map(kind=>`/portal/api/${kind}-updates/`).concat(['/portal/api/announcements/','/portal/api/registration-open/']);
async function fixture(page,options={}) {
    const calls=[], errors=[];
    let releaseFirst, markFirst;
    const waitFirst = new Promise(resolve => { releaseFirst = resolve; });
    const firstRequested = new Promise(resolve => { markFirst = resolve; });
    page.on('pageerror',error=>errors.push(error.message));
    await page.route('**/portal/api/**',async route=>{
        const request=route.request(),path=new URL(request.url()).pathname;
        const body=request.method()==='POST'?JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')):null;
        calls.push({path,body,csrf:request.headers()['x-csrf-token']});
        let data;
        if(path==='/portal/api/student-links/') data={students:options.noStudent?[]:[{id:student}]};
        else if(path.endsWith('/degree-programs/')) data={student_id:student,after:body.after,items:[{id:body.after?id(44):pursuit,program_code:body.after?'DUAL':'BSCS',program_title:'Computing <script>fictional</script>',term_code:'26/FA',status:'active',catalog_year:'2026-2027'}],next_after:options.morePrograms&&!body.after?pursuit:null};
        else if(path==='/portal/api/notification-preferences/') data={desktop:false,sound:false,sound_file:'',volume:50};
        else if (noticePaths.includes(path)) data={items:[],next_after:null};
        else if(path.endsWith('/standing/')) data={items:options.standing || [],as_of:'2026-08-10'};
        else if(path.endsWith('/advisors/')) data={items:options.advisors || [],pursuit_status:'active',as_of:'2026-08-10'};
        else if(path.endsWith('/degree-progress/')) {
            if (options.delayFirst && path.includes(`/programs/${pursuit}/`)) { markFirst(); await waitFirst; }
            if(options.deny) return route.fulfill({status:403,json:{error:'Access denied.'}});
            if(options.limit) data={status:'limited'};
            else if(options.needsSelection) data={status:'needs_selection'};
            else if(options.missingTransferGrade) data={status:'needs_review',mode:'combined_curriculum',
                issues:['component_inputs_need_review']};
            else data={status:'review',input_status:'history_gaps',current_record_count:21,
                context:{name:'B.S. Computing <script>fictional</script>',academic_year_code:'2026-2027',version:1,cohort_changed:true},
                minimums:[{key:'min_credits_milli',required_milli:120000,actual_minimum_milli:3000,actual_maximum_milli:3000,status:'below_minimum'},
                    {key:'min_cumulative_gpa_milli',required_milli:2000,actual_minimum_milli:4000,actual_maximum_milli:4000,status:'satisfied'},
                    {key:'min_overall_gpa_milli',required_milli:3000,actual_minimum_milli:null,actual_maximum_milli:null,status:'unknown'}],
                gpa:{cumulative:{ready:true,milli:4000,credits_milli:3000},overall:{ready:false,milli:null,credits_milli:null}},
                work_summary:{placement_established:true,unused_completed_count:1,awaiting_grade_count:1,awaiting_grade_milli:3000},
                allocation:{outcome:'feasible',groups:[{name:'General education <b>fictional</b>',requirement_type:'credits',required_credits_milli:12000,minimum_grade_points_milli:2000,placements:[{course_code:'MATH.101',course_title:'Retained Algebra',credits_milli:3000,via_substitution:false}]}]},
                records:Array.from({length:21},(_,index)=>({course_code:index===20?'LAST.101':'MATH.101',course_title:'Retained work <b>fictional</b>',term_code:'26/FA',term_label_retained:true,academic_state:index===0?'awaiting_grade':'completed',placement:'not_used',credit:'included',cumulative_gpa:'included',overall_gpa:'undetermined'})),
            };
        } else throw new Error(`Unexpected private request ${path}`);
        if (options.contributions && data.allocation) {
            data.gpa.cumulative.quality_points_milli = 12000;
            data.gpa.overall = { ready: true, milli: null, credits_milli: 0, quality_points_milli: 0 };
            data.records.forEach((row, index) => {
                row.credit = index === 0 ? 'in_progress' : index === 20 ? 'included' : 'repeat_not_selected';
                row.cumulative_gpa = index === 0 ? 'in_progress' : [1, 2].includes(index)
                    ? 'equivalent_gpa_alternative' : 'repeat_not_selected';
            });
        }
        if (options.residency && data.allocation) {
            data.minimums.push({ key: 'min_resident_milli', required_milli: 3000,
                actual_minimum_milli: 0, actual_maximum_milli: 3000, status: 'unknown' });
            Object.assign(data.records[0], { attempted_milli: 1500, placement: 'unplaced' });
            Object.assign(data.records[1], { credit_type: 'institutional', placement: 'proposed' });
            data.records[2].credit_type = 'transfer';
            for (const index of [1, 2]) data.records[index].credit = 'undetermined';
        }
        if (options.requirementGradeFloors && data.allocation) data.allocation.groups[0].requirement_grade_floors=options.requirementGradeFloors;
        if (options.finalResidency && data.minimums) data.minimums.push({ key: 'min_final_resident_milli',
            required_milli: 30000, published_milli: 30000, adjusted: false, ...options.finalResidency });
        if (options.groupAverage && data.allocation) {
            data.allocation.outcome = options.groupAverage.status === 'below_minimum' ? 'infeasible'
                : options.groupAverage.status === 'satisfied' ? 'feasible' : 'needs_review';
            if (data.allocation.outcome !== 'feasible') data.allocation.groups[0].placements = [];
            data.allocation.groups[0].average_gpa = { required_milli: 2500, published_milli: 2500, adjusted: false,
                reason: null, gpa_milli: null, credits_milli: null, quality_points_milli: null,
                best_possible_milli: null, ...options.groupAverage };
        }
        if (options.groupLimits && data.allocation) Object.assign(data.allocation.groups[0], options.groupLimits);
        if (options.requirementOrigins && data.allocation) data.allocation.groups[0].requirement_origins=options.requirementOrigins;
        if (options.groupEligibility && data.allocation) data.allocation.groups[0].work_eligibility = options.groupEligibility;
        if (options.evaluationContext && data.allocation) data.allocation.groups[0].work_evaluation_context = options.evaluationContext;
        if (options.evaluationUnknown && data.allocation) data.allocation.eligibility_issues = ['evaluation_date_unknown'];
        if (options.recencyContext && data.allocation) data.allocation.groups[0].work_eligibility_context = options.recencyContext;
        if (options.sourceUnknown && data.allocation) data.allocation.eligibility_issues = ['transfer_institution_unknown'];
        if (options.completionUnknown && data.allocation) data.allocation.eligibility_issues = ['completion_date_unknown'];
        if (options.recencyUnknown && data.allocation) data.allocation.eligibility_issues = ['pursuit_start_unknown'];
        if (options.evidence && data.allocation) {
            data.records.forEach((record,i)=>Object.assign(record,{
                credit_type:i===1?'transfer':'institutional',grade_state:'retained',recorded_earned_milli:3000,
                grading_republication_verified:!!options.identicalGrading && i===0,
                retained_grade:{code:i===1?'B <b>fictional</b>':'A',points_milli:i===1?3000:4000,grading_publication_retained:i!==1},
                completed_on:i===0?'2026-12-15':null,academic_state:'completed',
                term_code:i===1?'CURRENT.UNRETAINED':'26/FA',term_label_retained:i!==1,
            }));
            data.allocation.groups[0].placements[0].evidence_options=options.evidence==='pool'
                ? [data.records.map((_,i)=>i)] : [[0],[1]];
        }
        if (options.coverage && data.allocation) {
            const group = data.allocation.groups[0];
            group.required_credits_milli = 3000;
            group.coverage = {
                applied_credits_milli: 3000,
                applied_courses: 1,
                rules: Array.from({ length: 21 }, (_, i) => ({
                    mode: i === 0 ? "all" : "credits",
                    applied_credits_milli: i === 0 ? 0 : 3000,
                    applied_courses: i === 0 ? 0 : 1,
                    required_credits_milli: i === 0 ? null : 3000,
                    required_courses: i === 0 ? 0 : null,
                    covered_courses: i === 0 ? 0 : 1,
                    waived_courses: i === 0 ? 1 : 0,
                })),
            };
        }
        if (options.courseRuleChecks && data.allocation) {
            data.allocation.groups[0].course_rule_checks = data.records.map((_, index) => ({
                requirement: index === 1 ? 3 : 2,
                record_index: index,
                outcome: ['matches', 'does_not_match', 'unknown'][index % 3],
            }));
        }
        if (options.namedCourseReview && data.allocation) {
            data.allocation.outcome = 'needs_review';
            data.allocation.groups[0].placements = [];
            data.allocation.groups[0].course_review = Array.from({length:21}, (_,i)=>({
                course_code:`REQ.${i}`,course_title:'Retained requirement <b>fictional</b>',required:i!==1,waived:i===2,
                placement:'not_established',attempts:i!==0?[]:Array.from({length:12},(_,n)=>({
                    record_index:n,status:n===1?'in_progress':n===2?'insufficient_grade':n===3?'course_version_unknown':'candidate',
                    selected:null,via_substitution:n===0,
                })),
            }));
            data.records[1].grade_state='awaiting_grade';data.records[1].retained_grade=null;data.records[1].recorded_earned_milli=0;
            if (options.internalTransfer) {
                const attempts = data.allocation.groups[0].course_review[0].attempts;
                for (const index of [4, 5]) {
                    attempts[index].status = 'transfer_institution_excluded';
                    data.records[index].credit_type = 'transfer';
                }
                data.records[4].transfer_source = 'same_institution';
            }
            data.records[2].retained_grade={code:'D',points_milli:1000,grading_publication_retained:true};
        }
        if (path.includes(`/programs/${id(44)}/`) && data.context) data.context.name = 'Second selected program';
        if (options.groupSupport && data.allocation) {
            const group = data.allocation.groups[0];
            const unknown = options.groupSupport === "unknown", count = options.groupSupport === "count";
            data.allocation.outcome = unknown ? "needs_review" : "infeasible";
            group.placements = [];
            group.coverage = null;
            group.requirement_type = count ? "courses" : "credits";
            group.required_courses = count ? 4 : 0;
            group.required_credits_milli = count ? 0 : 6000;
            group.gaps = unknown ? null : {
                has_shortfall: true, credit_upper_bound_milli: count ? 0 : 1500,
                credit_shortfall_milli: count ? 0 : 4500, course_upper_bound: 1, course_shortfall: count ? 3 : 0,
                rules: Array.from({length:21}, (_,i)=>({
                    mode: ["all", "choose", "credits", "pool"][i % 4], required_courses: i%4 < 2 ? 2 : 0,
                    course_upper_bound: 1, eligible_count: 1, shortfall_courses: i%4 < 2 ? 1 : 0,
                    ...(i%4 === 2 ? {required_credits_milli:6000,credit_upper_bound_milli:1500,credit_shortfall_milli:4500}:{}),
                })),
            };
            data.work_summary.placement_established = false;
            data.work_summary.unused_completed_count = null;
        }
        if (options.programOwners && data.status === 'review') data.context.program_ownership = {
            department: { code: 'ENG', title: 'Retained program English', school: { code: 'ARTS', title: 'Retained program Arts college' } },
            additional_departments: [{ code: 'LING', title: 'Retained program Linguistics <department>', school: { code: 'LANG', title: 'Retained program Languages <college>' } }],
        };
        if (options.combined && data.status === "review") {
            const degree = structuredClone(data), specialization = structuredClone(data);
            const extraGroups = options.combinedSubgroup ? ["Humanities shared core", "Research methods", "Writing"] : [];
            for (const name of extraGroups) degree.allocation.groups.push({...structuredClone(degree.allocation.groups[0]), name});
            const demand = 2 + extraGroups.length;
            specialization.context.name = "Data <b>fictional</b> requirements";
            if (options.reports) {
                degree.report = structuredClone(require('./support/degree-audit-report-sample.cjs'));
                specialization.report = structuredClone(require('./support/degree-audit-report-sample.cjs'));
            }
            specialization.context.kind = "specialization";
            if (options.combinedShortage) {
                for (const progress of [degree, specialization]) {
                    progress.allocation.outcome = "infeasible";
                    for (const group of progress.allocation.groups) { group.placements = []; group.coverage = null; }
                    progress.work_summary.placement_established = false;
                    progress.work_summary.unused_completed_count = null;
                }
            }
            data = { status: "review", mode: "combined_curriculum", outcome: options.combinedShortage ? "infeasible" : "feasible", sharing: "multiple_components", current_record_count: 21,
                competition: { conflicts: options.combinedShortage && !options.competitionLimitOnly ? [{
                    groups: [{ component: 0, group: 0 }, { component: 1, group: 0 },
                        ...extraGroups.map((_, index) => ({component: 0, group: index + 1}))],
                    required_credits_milli: demand * 3000,
                    credit_upper_bound_milli: (demand - 1) * 3000, credit_shortfall_milli: 3000,
                    required_courses: demand,
                    course_upper_bound: demand - 1, course_shortfall: 1,
                }] : [], more_conflicts: false,
                    ...(options.competitionLimited ? {analysis_limited:true} : {}) },
                components: [{ kind: "degree", label: "Degree", progress: degree },
                    { kind: "specialization", label: options.typed ? "Major DATA" : "Specialization DATA", ...(options.typed ? { department: { code: "ENG", title: "Fictional English <department>", school: { code: "ARTS", title: "Fictional Arts <college>" } } } : {}), progress: specialization },
                    ...(options.typed ? [{ kind: "specialization", label: options.linked ? "Concentration ART" : "Minor ART", parent_major: options.linked ? { code: "DATA", title: "Original <b>major</b>" } : null, progress: specialization }] : [])] };
        }
        if (options.jointOwners && data.mode === 'combined_curriculum') data.components[1].additional_departments = [
            { code: 'LING', title: 'Retained Linguistics <department>', school: { code: 'LANG', title: 'Retained Languages <college>' } },
            { code: 'HIST', title: 'Retained History', school: null },
        ];
        if (options.completionOrdering && data.records) {
            data.policy = { attempt_order: 'completion_date', repeat_gpa: 'latest_eligible' };
            Object.assign(data.records[1], { completed_on: '2026-05-16', ordering_on: '2026-05-16', overall_gpa: 'repeat_not_selected' });
            Object.assign(data.records[2], { completed_on: '2026-06-17', ordering_on: '2026-06-17', overall_gpa: 'included' });
        }
        if (options.calculationBlockers && data.records) {
            data.issues = [{component:'overall',code:'chronology_unknown'}];
            data.policy = {attempt_order:'academic_period', repeat_gpa:'latest_eligible'};
            data.records.forEach((record, index) => {
                    record.overall_gpa = 'chronology_unknown';
                    record.ordering_on = index === 0 ? '2026-01-12' : null;
                    record.completed_on = '2026-05-16';
                });
        }
        const selected = path.split('/')[6];
        if (path.endsWith('/degree-progress/')) {
            data.review_scope = require('node:crypto').createHash('sha256').update(`degree-progress:${student}:${selected}`).digest('hex');
        } else if (path.endsWith('/standing/') || path.endsWith('/advisors/')) {
            Object.assign(data, { student_id: student, pursuit_id: selected, pursuit_status: 'active' });
        }
        await route.fulfill({json:data,headers:{'Cache-Control':'private, no-store'}});
    });
    await page.goto('/portal/student/progress/');
    return {calls,errors,releaseFirst,firstRequested};
}
async function accessible(page) {
    const scan=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze();
    expect(scan.violations.map(v=>({id:v.id,targets:v.nodes.map(n=>n.target)}))).toEqual([]);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
}

test('student sees recorded advisors beside their selected pursuit without staff reasons', async ({page}) => {
    const f = await fixture(page, { needsSelection:true, advisors:[{id:id(70),advisor_person_id:id(71),
        role:'primary',starts_on:'2026-08-01',ends_on:null,name:'Fictional <b>Advisor</b>'}] });
    await page.getByRole('button',{name:'Review progress · BSCS · 26/FA',exact:true}).click();
    await expect(page.getByRole('region',{name:'Academic advisors',exact:true})).toContainText('Fictional <b>Advisor</b>');
    await expect(page.getByRole('region',{name:'Academic advisors',exact:true})).toContainText('Primary advisor');
    await expect(page.locator('#campus-service-content b')).toHaveCount(0);
    await page.setViewportSize({width:375,height:812});
    await accessible(page);
    expect(f.errors).toEqual([]);
});
test('student sees retained dated standing beside degree progress without staff policy narratives', async ({page}) => {
    const f = await fixture(page, { needsSelection:true, standing:[{code:'GOOD', title:'Fictional <b>Standing</b>',
        starts_on:'2026-08-01', ends_on:null}, {code:'REVIEW', title:'Earlier review', starts_on:'2026-01-01', ends_on:'2026-07-31'}] });
    expect(f.calls.some(call => call.path.endsWith('/standing/'))).toBe(false);
    await page.getByRole('button',{name:'Review progress · BSCS · 26/FA',exact:true}).click();
    const standing = page.getByRole('region',{name:'Academic standing',exact:true});
    await expect(standing).toContainText('Fictional <b>Standing</b>');
    await expect(standing.getByText('Earlier review', {exact:true})).toBeHidden();
    await standing.getByText('Other recorded periods', {exact:true}).click();
    await expect(standing.getByText('Earlier review', {exact:true})).toBeVisible();
    await expect(standing.locator('b')).toHaveCount(0);
    await page.setViewportSize({width:375,height:812});
    await accessible(page);
    expect(f.calls.filter(call => call.body).every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});
test('portal reviews only the selected pursuit on demand and shares local accessible guidance',async({page})=>{
    const f=await fixture(page,{morePrograms:true});
    await expect(page.getByRole('heading',{name:'Degree progress',exact:true})).toBeVisible();
    await expect(page.getByRole('button',{name:'Review progress · BSCS · 26/FA',exact:true})).toBeVisible();
    expect(f.calls.some(c=>c.path.endsWith('/degree-progress/'))).toBe(false);
    await page.getByRole('button',{name:'More program pursuits',exact:true}).click();
    await expect(page.getByRole('button',{name:'Review progress · DUAL · 26/FA',exact:true})).toBeVisible();
    expect(f.calls.some(c=>c.path.endsWith('/degree-progress/'))).toBe(false);
    await page.getByRole('button',{name:'Review progress · BSCS · 26/FA',exact:true}).click();
    await expect(page.getByRole('heading',{name:'B.S. Computing <script>fictional</script> · 2026-2027 · Version 1',exact:true})).toBeFocused();
    await expect(page.locator('#campus-service-content')).toContainText('Minimum met');
    await expect(page.locator('#campus-service-content')).toContainText('Needs review');
    await expect(page.locator('#campus-service-content')).toContainText('Earlier history is unknown');
    await page.getByRole('button',{name:'Open degree progress guide',exact:true}).click();
    const guide=page.getByRole('complementary',{name:'Degree progress guide',exact:true});
    await guide.getByRole('button',{name:'Understand credits and GPA',exact:true}).click();
    await expect(guide).toContainText('must not be treated as zero');
    await guide.getByRole('button',{name:'Open credit and GPA detail',exact:true}).click();
    await expect(page.getByRole('heading',{name:'Recorded work in this review',exact:true})).toBeFocused();
    await expect(page.locator('#campus-service-content')).toContainText('Showing 1–20 of 21 records');
    await page.getByRole('button',{name:'More progress records',exact:true}).click();
    await expect(page.locator('#campus-service-content')).toContainText('LAST.101');
    await guide.getByRole('button',{name:'Understand course placement',exact:true}).click();
    await guide.getByRole('button',{name:'Open course-group detail',exact:true}).click();
    await expect(page.getByRole('heading',{name:'Your selected course groups',exact:true})).toBeFocused();
    await expect(page.locator('#campus-service-content')).toContainText('Retained Algebra');
    await guide.getByRole('button',{name:'Move guide left',exact:true}).click();
    await accessible(page);
    await page.setViewportSize({width:375,height:812}); await accessible(page);
    expect(await page.locator('#campus-service-content script, #campus-service-content b').count()).toBe(0);
    expect(f.calls.filter(c=>c.path.endsWith('/degree-progress/'))).toEqual([{path:`/portal/api/students/${student}/programs/${pursuit}/degree-progress/`,body:{},csrf:'fictional-test-token'}]);
    expect(f.calls.filter(c=>c.body).every(c=>c.csrf==='fictional-test-token')).toBe(true);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});
test('missing selection and review limits do not become partial progress or student decisions',async({page})=>{
    for(const options of [{limit:true},{needsSelection:true}]) {
        const f=await fixture(page,options);
        await page.getByRole('button',{name:'Review progress · BSCS · 26/FA',exact:true}).click();
        await expect(page.locator('#campus-service-content')).toContainText(options.limit?'No partial totals or placements':'select published degree requirements');
        await expect(page.locator('.portal-progress-value')).toHaveCount(0);
        await page.getByRole('button',{name:'Open degree progress guide',exact:true}).click();
        await expect(page.getByRole('button',{name:'Understand credits and GPA',exact:true})).toHaveCount(0);
        await page.getByRole('button',{name:'Refresh degree progress',exact:true}).click();
        await expect(page.getByRole('complementary',{name:'Degree progress guide',exact:true})).toHaveCount(0);
        expect(f.calls.filter(c=>c.path.endsWith('/degree-progress/'))).toHaveLength(2);
        expect(f.errors).toEqual([]);
    }
});

test('unresolved transfer evidence keeps owner combined progress unavailable without partial numbers',async({page})=>{
    const f=await fixture(page,{missingTransferGrade:true});
    await page.getByRole('button',{name:'Review progress · BSCS · 26/FA',exact:true}).click();
    const content=page.locator('#campus-service-content');
    await expect(content).toContainText('needs registrar review');
    await expect(content).toContainText('No partial placements are shown');
    await expect(page.locator('.portal-progress-value')).toHaveCount(0);
    await expect(content).not.toContainText('Awaiting a final grade');
    await page.setViewportSize({width:320,height:900});
    await accessible(page);
    expect(f.calls.filter(call=>call.path.endsWith('/degree-progress/'))).toHaveLength(1);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});
test('no student and denied owner reads leave no academic result or browser storage',async({page})=>{
    let f=await fixture(page,{noStudent:true});
    await expect(page.locator('#campus-service-content')).toContainText('once you have a student record');
    expect(f.calls.filter(call=>!noticePaths.includes(call.path) && call.path!=='/portal/api/notification-preferences/')
        .map(call=>call.path)).toEqual(['/portal/api/student-links/']);
    await page.unroute('**/portal/api/**');
    f=await fixture(page,{deny:true});
    await page.getByRole('button',{name:'Review progress · BSCS · 26/FA',exact:true}).click();
    await expect(page.getByRole('alert').filter({hasText:'pursuit choices and selected private details have been cleared'})).toBeVisible();
    await expect(page.locator('.portal-progress-value')).toHaveCount(0);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});


test('a slower earlier pursuit response cannot replace the latest selected program',async({page})=>{
    const f=await fixture(page,{morePrograms:true,delayFirst:true});
    await page.getByRole('button',{name:'More program pursuits',exact:true}).click();
    const first=page.getByRole('button',{name:'Review progress · BSCS · 26/FA',exact:true});
    await first.click(); await f.firstRequested;
    await page.getByRole('button',{name:'Review progress · DUAL · 26/FA',exact:true}).click();
    const selected=page.getByRole('heading',{name:'Second selected program · 2026-2027 · Version 1',exact:true});
    await expect(selected).toBeVisible();
    f.releaseFirst(); await expect(first).toBeEnabled();
    await expect(selected).toBeVisible();
    await expect(page.getByRole('heading',{name:'B.S. Computing <script>fictional</script> · 2026-2027 · Version 1',exact:true})).toHaveCount(0);
    expect(f.calls.filter(c=>c.path.endsWith('/degree-progress/'))).toHaveLength(2);
    expect(f.errors).toEqual([]);
});


test('saved course rule checks page locally and keep keyboard focus', async ({ page }) => {
    const f = await fixture(page, {
        courseRuleChecks: true,
        requirementGradeFloors: [{ requirement: 2, minimum_points_milli: 2675 }],
        requirementOrigins: [{ requirement: 2, credit_origin: 'institutional' }],
    });
    await page.getByRole('button', { name: 'Review progress · BSCS · 26/FA', exact: true }).click();
    await page.getByText('Course-group details', { exact: true }).press('Enter');
    const toggle = page.getByText('Saved course rule checks', { exact: true });
    const checks = toggle.locator('..');
    await expect(checks.getByRole('list')).toHaveCount(0);
    await toggle.press('Enter');
    await expect(checks.getByRole('listitem')).toHaveCount(20);
    await expect(checks).toContainText('Checks 1–20 of 21');
    await expect(checks).toContainText('Retained work <b>fictional</b>');
    await expect(checks.locator('b')).toHaveCount(0);
    await expect(checks).toContainText('Does not match the saved course conditions.');
    await checks.getByRole('button', { name: 'More course rule checks', exact: true }).press('Enter');
    await expect(checks.getByRole('status')).toBeFocused();
    await expect(checks.getByRole('status')).toHaveText('Checks 21–21 of 21');
    await expect(checks.getByRole('listitem')).toHaveCount(1);
    await expect(checks).toContainText('LAST.101');
    await expect(checks).toContainText('Ask the registrar to verify the missing course information.');
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    await checks.getByRole('button', { name: 'Previous course rule checks', exact: true }).press('Enter');
    await expect(checks.getByRole('status')).toBeFocused();
    await expect(checks.getByRole('status')).toHaveText('Checks 1–20 of 21');
    const card = checks.getByRole('combobox', { name: 'Filter checks by requirement' });
    const result = checks.getByRole('combobox', { name: 'Filter checks by course match' });
    await result.selectOption('unknown');
    await expect(checks.getByRole('listitem')).toHaveCount(7);
    await expect(checks).toContainText('LAST.101');
    await expect(checks).toContainText('Required credit origin is institutional · Minimum grade points: 2.675');
    await card.selectOption('3');
    await expect(checks.getByRole('status')).toHaveText('No checks match these filters.');
    await expect(checks.getByRole('listitem')).toHaveCount(0);
    await result.selectOption('does_not_match');
    await expect(checks.getByRole('listitem')).toHaveCount(1);
    await expect(checks).not.toContainText('Minimum grade points: 2.675');
    await checks.getByRole('button', { name: 'Clear course check filters' }).press('Enter');
    await expect(card).toBeFocused();
    await expect(checks.getByRole('status')).toHaveText('Checks 1–20 of 21');
    expect(f.calls.filter(call => call.path.endsWith('/degree-progress/'))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test("student requirement checklist is private, lazy, locally paged and keyboard accessible", async ({
    page,
}) => {
    const f = await fixture(page, { coverage: true });
    await page.getByRole("button", { name: "Review progress · BSCS · 26/FA", exact: true }).click();
    await page.locator("summary").filter({ hasText: "Course-group details" }).click();
    const group = page.getByRole("region", {
        name: "Applied requirement checklist for General education <b>fictional</b>",
        exact: true,
    });
    await expect(group).toContainText(
        "Group quantity met in this proposed plan: 3 applied credits · 1 distinct course",
    );
    await expect(group.getByRole("heading", { name: "Requirement 1", exact: true })).toHaveCount(0);
    await group.locator("summary").filter({ hasText: "Requirement checklist" }).focus();
    await page.keyboard.press("Enter");
    await expect(group).toContainText(
        "0 of 0 required courses covered. 1 course requirement waived. No credit created",
    );
    await expect(group).toContainText("3 of 3 required credits applied");
    await expect(group.getByRole("article")).toHaveCount(20);
    await expect(group.getByRole("heading", { name: "Requirement 21", exact: true })).toHaveCount(0);
    await group.getByRole("button", { name: "More checklist requirements", exact: true }).click();
    await expect(
        group.getByRole("heading", { name: "Requirements in this proposed plan", exact: true }),
    ).toBeFocused();
    await expect(group.getByRole("article")).toHaveCount(1);
    await expect(group.getByRole("heading", { name: "Requirement 21", exact: true })).toBeVisible();
    await group.getByRole("button", { name: "Previous checklist requirements", exact: true }).click();
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(f.calls.filter((c) => c.path.endsWith("/degree-progress/"))).toHaveLength(1);
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});


for (const mode of ["ties", "pool"])
    test(`portal inspects ${mode} supporting evidence from one private captured review`, async ({ page }) => {
        const f = await fixture(page, { evidence: mode });
        await page.getByRole("button", { name: "Review progress · BSCS · 26/FA", exact: true }).click();
        await page.locator("summary").filter({ hasText: "Course-group details" }).click();
        const detail = page
            .locator("details")
            .filter({ has: page.locator("summary").filter({ hasText: "Supporting coursework" }) })
            .last();
        await expect(detail.getByRole("table")).toHaveCount(0);
        await detail.locator("summary").filter({ hasText: "Supporting coursework" }).focus();
        await page.keyboard.press("Enter");
        const table = detail.getByRole("table", {
            name: "Retained course records supporting this proposed placement",
            exact: true,
        });
        await expect(table).toContainText("Recorded grade: A · 4 grade points");
        if (mode === "ties") {
            await detail.getByRole("button", { name: "Next evidence alternative", exact: true }).click();
            await expect(detail.getByRole("status")).toBeFocused();
            await expect(table).toContainText("Recorded grade: B <b>fictional</b> · 3 grade points");
            await expect(table).toContainText("Grading publication not retained");
            await expect(table).toContainText("Posting term label not retained");
            await expect(table).not.toContainText("CURRENT.UNRETAINED");
            await expect(detail).toContainText("No overall GPA or residency winner is selected");
        } else {
            await expect(table.locator("tbody tr")).toHaveCount(20);
            await detail.getByRole("button", { name: "More supporting records", exact: true }).click();
            await expect(table.locator("tbody tr")).toHaveCount(1);
            await expect(table).toContainText("LAST.101");
        }
        await page.setViewportSize({ width: 375, height: 812 });
        await accessible(page);
        await expect(page.locator("#campus-service-content b, #campus-service-content script")).toHaveCount(
            0,
        );
        expect(f.calls.filter((c) => c.path.endsWith("/degree-progress/"))).toHaveLength(1);
        expect(f.errors).toEqual([]);
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    });

test("portal explains verified unchanged grading without relabeling its accepted evidence", async ({
    page,
}) => {
    const f = await fixture(page, { evidence: "ties", identicalGrading: true });
    await page.getByRole("button", { name: "Review progress · BSCS · 26/FA", exact: true }).click();
    await page.locator("summary").filter({ hasText: "Course-group details" }).click();
    await page.locator("summary").filter({ hasText: "Supporting coursework" }).click();
    const table = page.getByRole("table", {
        name: "Retained course records supporting this proposed placement",
        exact: true,
    });
    await expect(table).toContainText(
        "Recorded grade: A · 4 grade points · Unchanged grading re-publication verified",
    );
    await page.getByRole("button", { name: "Next evidence alternative", exact: true }).click();
    await expect(table).toContainText("Recorded grade: B <b>fictional</b> · 3 grade points");
    await expect(table).not.toContainText("Unchanged grading re-publication verified");
    expect(f.calls.filter((c) => c.path.endsWith("/degree-progress/"))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test("portal named-course review explains unmet work without a partial placement or another request", async ({
    page,
}) => {
    const f = await fixture(page, {
        evidence: 'ties', namedCourseReview: true,
        groupEligibility: { credit_origin: 'any', max_age_months_at_pursuit_start: 60 },
        recencyContext: { pursuit_started_on: '2026-08-31', earliest_completion_on: '2021-08-31' },
    });
    await page.getByRole("button", { name: "Review progress · BSCS · 26/FA", exact: true }).click();
    await page.locator("summary").filter({ hasText: "Course-group details" }).click();
    const summary = page.locator("summary").filter({ hasText: "Named-course review" }),
        named = summary.locator("..");
    await expect(named.getByRole("table")).toHaveCount(0);
    await summary.focus();
    await page.keyboard.press("Enter");
    await expect(named.getByRole("rowheader")).toHaveCount(20);
    await expect(named).toContainText("Course option");
    await expect(named).toContainText("Course requirement waived. No earned credit is created");
    await named.locator("summary").filter({ hasText: "12 matching attempts" }).click();
    await expect(named).toContainText('Earliest completion at pursuit start is 2021-08-31');
    await expect(named).toContainText("Recorded grade: A · 4 grade points");
    await expect(named).toContainText("Awaiting a final grade");
    await expect(named).toContainText("Recorded grade: D · 1 grade points");
    await expect(named).toContainText("The accepted course publication was not retained.");
    await expect(named).not.toContainText("Supports this proposed placement");
    await named.getByRole("button", { name: "More matching attempts", exact: true }).click();
    await expect(named.getByText("Matching attempts 11–12 of 12", { exact: true })).toBeFocused();
    await named.getByRole("button", { name: "Previous matching attempts", exact: true }).click();
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await named.getByRole("button", { name: "More named courses", exact: true }).click();
    await expect(named).toContainText("REQ.20");
    await expect(named.getByText("Named courses 21–21 of 21", { exact: true })).toBeFocused();
    expect(await named.locator("b,script").count()).toBe(0);
    expect(f.calls.filter((c) => c.path.endsWith("/degree-progress/"))).toHaveLength(1);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test("student combined progress keeps component drilldowns in the captured joint review", async ({
    page,
}) => {
    const f = await fixture(page, { combined: true });
    await page.getByRole("button", { name: "Review progress · BSCS · 26/FA", exact: true }).click();
    await expect(
        page.getByRole("heading", { name: "Your degree and specializations", exact: true }),
    ).toBeVisible();
    await page.getByRole("button", { name: "Review Specialization DATA", exact: true }).click();
    await expect(page.getByRole("heading", { name: /Data <b>fictional<\/b> requirements/ })).toBeVisible();
    await expect(
        page.getByRole("heading", { name: "General specialization minimums", exact: true }),
    ).toBeVisible();
    await page.setViewportSize({ width: 375, height: 812 });
    const scan = await new AxeBuilder({ page })
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
        .analyze();
    expect(scan.violations.map((v) => v.id)).toEqual([]);
    await page.getByRole("button", { name: "Back to degree and specializations", exact: true }).click();
    expect(f.calls.filter((c) => c.path.endsWith("/degree-progress/"))).toHaveLength(1);
    await page.getByRole("button", { name: "Refresh progress", exact: true }).click();
    await expect.poll(() => f.calls.filter((c) => c.path.endsWith("/degree-progress/")).length).toBe(2);
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => [localStorage.length, sessionStorage.length])).toEqual([0, 0]);
});


test("student shared-course shortages open captured group detail without a second private request", async ({
    page,
}) => {
    const f = await fixture(page, { combined: true, combinedShortage: true, combinedSubgroup: true });
    await page.getByRole("button", { name: "Review progress · BSCS · 26/FA", exact: true }).click();
    const shortage = page.getByRole("region", { name: "Shared-course shortages", exact: true });
    await expect(shortage.getByRole("button", {name: /^Inspect /})).toHaveCount(5);
    await expect(shortage).toContainText("At least 3 credit contributions more are needed");
    await expect(shortage).toContainText("not a recommended number of new courses");
    await expect(shortage.getByRole("button", {name: "Inspect Degree · Humanities shared core", exact: true})).toBeVisible();
    await page.setViewportSize({ width: 390, height: 844 });
    await accessible(page);
    await shortage
        .getByRole("button", { name: "Inspect Specialization DATA · General education <b>fictional</b>", exact: true })
        .focus();
    await page.keyboard.press("Enter");
    await expect(page.getByRole("heading", { name: "General education <b>fictional</b>", exact: true })).toBeFocused();
    await expect(
        page
            .locator("details")
            .filter({ has: page.locator("[data-progress-group-index='0']") })
            .first(),
    ).toHaveAttribute("open", "");
    await expect(page.locator("[data-progress-group-index='0'] b, [data-progress-group-index='0'] script")).toHaveCount(
        0,
    );
    await accessible(page);
    await page.getByRole("button", { name: "Back to degree and specializations", exact: true }).click();
    await expect(shortage).toBeVisible();
    expect(f.calls.filter((c) => c.path.endsWith("/degree-progress/"))).toHaveLength(1);
    await page.getByRole("button", { name: "Refresh progress", exact: true }).click();
    await expect.poll(() => f.calls.filter((c) => c.path.endsWith("/degree-progress/")).length).toBe(2);
    expect(await page.evaluate(() => [localStorage.length, sessionStorage.length])).toEqual([0, 0]);
    expect(f.errors).toEqual([]);
});

test("student shared-course shortages disclose unchecked combinations with accessible zoomed review", async ({ page }) => {
    const f = await fixture(page, { combined: true, combinedShortage: true, competitionLimited: true });
    await page.getByRole("button", { name: "Review progress · BSCS · 26/FA", exact: true }).click();
    const review = page.getByRole("region", { name: "Shared-course shortages", exact: true });
    await expect(review).toContainText("limit of 512 comparisons");
    await expect(review).toContainText("Unchecked combinations");
    await page.setViewportSize({width: 640, height: 1000});
    await page.evaluate(() => { document.documentElement.style.zoom = "2"; });
    await accessible(page);
    await page.screenshot({path: "/tmp/etsis-student-shared-course-limit.png", fullPage: true});
    expect(f.calls.filter(call => call.path.endsWith("/degree-progress/"))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test("student limit-only review preserves infeasibility without inventing numeric shortages", async ({page}) => {
    const f = await fixture(page, {
        combined: true, combinedShortage: true, competitionLimited: true, competitionLimitOnly: true,
    });
    await page.getByRole("button", {name: "Review progress · BSCS · 26/FA", exact: true}).click();
    const review = page.getByRole("region", {name: "Shared coursework review", exact: true});
    await expect(review).toContainText("No numeric shared-course shortage was identified");
    await expect(review).toContainText("A complete placement is still unavailable");
    await expect(review).toContainText("limit of 512 comparisons");
    await expect(review.getByRole("article")).toHaveCount(0);
    await expect(review).not.toContainText("These are minimum shortages");
    expect(f.calls.filter(call => call.path.endsWith("/degree-progress/"))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});


test("student specialization shortages show captured card bounds with lazy paging and no added private request", async ({
    page,
}) => {
    const f = await fixture(page, { combined: true, groupSupport: "credits", combinedShortage: true });
    await page.getByRole("button", { name: "Review progress · BSCS · 26/FA", exact: true }).click();
    await page.getByRole("button", { name: "Review Specialization DATA", exact: true }).click();
    await page.getByText("Course-group details", { exact: true }).click();
    const support = page.locator("[data-group-support]");
    await expect(support).toContainText("At most 1.5 credits toward the 6-credit minimum");
    await expect(support).toContainText("At least 4.5 more eligible credits are needed");
    await expect(support.locator("article")).toHaveCount(0);
    await support.getByText("Requirement availability", { exact: true }).click();
    await expect(support.locator("article")).toHaveCount(20);
    await expect(support).toContainText("At most 1.5 eligible credits toward this list's 6-credit minimum");
    await expect(support).toContainText("Course waivers remove named obligations only");
    await expect(support).toContainText("Eligible pool · No separate minimum");
    await support.getByRole("button", { name: "More availability requirements", exact: true }).focus();
    await page.keyboard.press("Enter");
    await expect(support.getByText("Requirements 21–21 of 21", { exact: true })).toBeFocused();
    await expect(support.locator("article")).toHaveCount(1);
    await support.getByRole("button", { name: "Previous availability requirements", exact: true }).click();
    await expect(support.getByText("Requirements 1–20 of 21", { exact: true })).toBeFocused();
    await page.setViewportSize({ width: 390, height: 844 });
    await accessible(page);
    await expect(support.locator("b, script")).toHaveCount(0);
    expect(f.calls.filter((c) => c.path.endsWith("/degree-progress/"))).toHaveLength(1);
    expect(await page.evaluate(() => [localStorage.length, sessionStorage.length])).toEqual([0, 0]);
    expect(f.errors).toEqual([]);
});

for (const kind of ["count", "unknown"])
    test(`student group support keeps ${kind} separate from applied work`, async ({ page }) => {
        const f = await fixture(page, { groupSupport: kind });
        await page.getByRole("button", { name: "Review progress · BSCS · 26/FA", exact: true }).click();
        await page.getByText("Course-group details", { exact: true }).click();
        const support = page.locator("[data-group-support]");
        if (kind === "count") {
            await expect(support).toContainText("At most 1 distinct course contributions toward the 4-course minimum");
            await expect(support).toContainText("At least 3 more eligible course contributions are needed");
            await expect(support).not.toContainText("credits toward the");
            await support.getByText("Requirement availability", { exact: true }).click();
            await expect(support).toContainText("Required courses with eligible evidence: 1");
            await expect(support).toContainText("Listed options with eligible evidence: 1");
        } else {
            await expect(support).toContainText("Shortfalls cannot be assessed");
            await expect(support).not.toContainText("At most");
            await expect(support.getByText("Requirement availability", { exact: true })).toHaveCount(0);
        }
        await page.setViewportSize({ width: 390, height: 844 });
        await accessible(page);
        expect(f.calls.filter((c) => c.path.endsWith("/degree-progress/"))).toHaveLength(1);
        expect(f.errors).toEqual([]);
    });


test("student calculation blockers expose captured coursework with accessible local pages", async ({ page }) => {
    const f = await fixture(page, { calculationBlockers: true });
    await page.getByRole('button', {name:'Review progress · BSCS · 26/FA',exact:true}).click();
    await expect(page.getByRole('heading',{name:'Why calculations need review'})).toBeVisible();
    await expect(page.getByRole('heading',{name:'Overall GPA: Repeat dates need review'})).toBeVisible();
    await page.getByText('Affected coursework (21)',{exact:true}).click();
    const evidence = page.getByText('Completion date: 2026-05-16', { exact: true }).locator('..');
    await expect(evidence.first()).toContainText('Period start for repeat GPA: 2026-01-12');
    await expect(evidence.nth(1)).toContainText('Period start for repeat GPA is missing.');
    await page.getByRole('button',{name:'More affected records'}).click();
    await expect(page.getByRole('status').filter({hasText:'Showing affected records 21–21'})).toBeFocused();
    await expect(page.getByRole('heading',{name:'LAST.101 · Retained work <b>fictional</b>'})).toBeVisible();
    await page.setViewportSize({width:320,height:812});
    await accessible(page);
    expect(f.calls.filter(c=>c.path.endsWith('/degree-progress/'))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});


test("owner combined progress names the major and minor and keeps drilldowns in the captured review", async ({ page }) => {
    const f = await fixture(page, { combined: true, typed: true });
    await page.getByRole("button", { name: "Review progress · BSCS · 26/FA", exact: true }).click();
    await expect(page.getByRole("button", { name: "Review Major DATA", exact: true })).toBeVisible();
    await expect(page.getByRole("button", { name: "Review Minor ART", exact: true })).toBeVisible();
    await expect(page.locator('body')).toContainText('Responsible department: ENG — Fictional English <department>');
    await expect(page.locator('body')).toContainText('Fictional Arts <college>');
    await expect(page.locator('body')).toContainText('Responsible department: not recorded in this publication');
    await page.getByRole("button", { name: "Review Minor ART", exact: true }).click();
    await expect(page.getByRole("heading", { name: /Data <b>fictional<\/b> requirements/ })).toBeVisible();
    expect(f.calls.filter(c => c.path.endsWith("/degree-progress/"))).toHaveLength(1);
    await page.setViewportSize({ width: 320, height: 812 });
    const scan = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"]).analyze();
    expect(scan.violations.map(v => v.id)).toEqual([]);
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});


test('owner combined progress retains joint departments and their colleges with no extra request or browser storage', async ({ page }) => {
    const f = await fixture(page, { combined: true, typed: true, jointOwners: true });
    await page.getByRole('button', { name: 'Review progress · BSCS · 26/FA', exact: true }).click();
    await expect(page.locator('body')).toContainText('Additional responsible departments: LING — Retained Linguistics <department> (School/college: LANG — Retained Languages <college>); HIST — Retained History');
    await expect(page.locator('body')).toContainText('Additional responsible departments: not recorded in this publication');
    await expect(page.locator('body department, body college')).toHaveCount(0);
    await page.getByRole('button', { name: 'Review Major DATA', exact: true }).click();
    await expect(page.getByRole('heading', { name: /Data <b>fictional<\/b> requirements/ })).toBeVisible();
    expect(f.calls.filter(c => c.path.endsWith('/degree-progress/'))).toHaveLength(1);
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('owner combined progress shows a retained required-major label without another request', async ({ page }) => {
    const f = await fixture(page, { combined: true, typed: true, linked: true });
    await page.getByRole('button', { name: 'Review progress · BSCS · 26/FA', exact: true }).click();
    await expect(page.locator('body')).toContainText('Requires major: DATA — Original <b>major</b>');
    await page.getByRole('button', { name: 'Review Concentration ART', exact: true }).click();
    await expect(page.getByRole('heading', { name: /Data <b>fictional<\/b> requirements/ })).toBeVisible();
    expect(f.calls.filter(c => c.path.endsWith('/degree-progress/'))).toHaveLength(1);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('portal coursework eligibility explains the retained group window while allowing transfer work', async ({page}) => {
    const f = await fixture(page, {groupEligibility:{credit_origin:'any',completed_from:'2020-01-01',completed_through:null}});
    await page.getByRole('button',{name:'Review progress · BSCS · 26/FA',exact:true}).click();
    const content = page.locator('#campus-service-content');
    await expect(content).toContainText('Institutional or transfer work. Actual completion on or after 2020-01-01');
    await expect(content).toContainText('Missing completion dates require review');
    await page.setViewportSize({width:320,height:1000});
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test('portal recorded progress reopens an earlier summary without enabling academic writes', async ({page}) => {
    const f = await fixture(page);
    const records=await require('./support/recorded-progress-fixture.cjs').recordedFixture(page,'**/degree-progress-records/**');
    await page.getByRole('button',{name:'Recorded reviews · BSCS · 26/FA',exact:true}).click();
    await page.getByRole('button',{name:/^Open review/}).click();
    const result=page.getByRole('region',{name:'Recorded progress summary'});
    await expect(result).toContainText('Review date: 2026-08-10');
    await expect(result).toContainText('not certify graduation');
    await expect(page.getByRole('button',{name:'Record a new progress review',exact:true})).toHaveCount(0);
    expect(records.calls.some(c=>c.path.endsWith('/review/')||c.path.endsWith('/confirm/'))).toBe(false);
    await page.setViewportSize({width:320,height:1000});await accessible(page);
    expect(f.errors).toEqual([]);
});


for (const mismatch of ['pursuit', 'cursor', 'student']) {
    test(`recorded progress clears private details on a mismatched ${mismatch}`, async ({ page }) => {
        const f = await fixture(page);
        await require('./support/recorded-progress-fixture.cjs').recordedFixture(page, '**/degree-progress-records/**', {
            alter(path, response) {
                const listing = path.endsWith('/page/');
                if (listing && mismatch === 'pursuit') return { ...response, pursuit_id: id(99) };
                if (listing && mismatch === 'cursor') return { ...response, after: id(61) };
                if (!listing && mismatch === 'student') return { ...response, student_id: id(99) };
                return response;
            },
        });
        await page.getByRole('button', { name: 'Recorded reviews · BSCS · 26/FA', exact: true }).click();
        const open = page.getByRole('button', { name: /^Open review/ });
        if (mismatch === 'student') await open.click();
        await expect(page.getByText('These recorded progress details are not available to you.', { exact: true })).toBeFocused();
        await expect(open).toHaveCount(0);
        await expect(page.getByRole('region', { name: 'Recorded progress summary' })).toHaveCount(0);
        expect(f.errors).toEqual([]);
    });
}

for (const unknown of [false, true]) test(`student pursuit completion explains ${unknown ? 'unknown recorded dates' : 'the inclusive recorded start'}`, async ({page}) => {
    const f = await fixture(page, {
        groupEligibility: { credit_origin: 'any', completed_from: null, completed_through: null,
            completed_since_pursuit_start: true },
        recencyContext: { pursuit_started_on: unknown ? null : '2026-08-10',
            earliest_completion_on: unknown ? null : '2026-08-10' },
        recencyUnknown: unknown,
    });
    await page.getByRole('button', { name: 'Review progress · BSCS · 26/FA', exact: true }).click();
    const content = page.locator('#campus-service-content');
    await expect(content).toContainText('Actual completion must be on or after the recorded pursuit start.');
    await expect(content).toContainText(unknown
        ? 'The recorded pursuit start is unavailable; registrar review is required.'
        : 'Recorded pursuit start: 2026-08-10 (inclusive).');
    await expect(content).not.toContainText('No completion-date restriction.');
    if (unknown) {
        await page.getByRole('button', { name: 'Open degree progress guide', exact: true }).click();
        await expect(page.getByRole('complementary', { name: 'Degree progress guide', exact: true })).toContainText('Review the recorded pursuit start');
    }
    await page.setViewportSize({ width: 320, height: 1000 }); await accessible(page);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

for (const unknown of [false, true]) test(`student course-age explanation uses ${unknown ? 'an explicit unknown pursuit start' : 'the retained pursuit start and inclusive boundary'}`, async ({page}) => {
    const f = await fixture(page, {
        groupEligibility: { credit_origin: 'any', completed_from: null, completed_through: null, max_age_months_at_pursuit_start: 60 },
        recencyContext: { pursuit_started_on: unknown ? null : '2026-08-10', earliest_completion_on: unknown ? null : '2021-08-10' },
        recencyUnknown: unknown,
    });
    await page.getByRole('button', {name:'Review progress · BSCS · 26/FA',exact:true}).click();
    await expect(page.locator('#campus-service-content')).toContainText('Maximum age: 60 calendar months before the recorded pursuit start');
    await expect(page.locator('#campus-service-content')).toContainText(unknown
        ? 'The recorded pursuit start is unavailable; review is required.'
        : 'Pursuit began 2026-08-10; actual completion must be on or after 2021-08-10, inclusive.');
    if (unknown) {
        await page.getByRole('button', {name:'Open degree progress guide',exact:true}).click();
        await expect(page.getByRole('complementary', {name:'Degree progress guide',exact:true})).toContainText('Review the recorded pursuit start');
    }
    await page.setViewportSize({width:320,height:812});
    await accessible(page);
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
});


test('student progress explains how to resolve missing completion evidence', async ({ page }) => {
    const fixtureState = await fixture(page, {
        completionUnknown: true,
        groupEligibility: {
            credit_origin: 'institutional',
            completed_from: '2026-08-08',
            completed_through: '2026-08-10',
        },
    });
    await page.getByRole('button', { name: 'Review progress · BSCS · 26/FA', exact: true }).click();
    await page.getByRole('button', { name: 'Open degree progress guide', exact: true }).click();
    const guide = page.getByRole('complementary', { name: 'Degree progress guide', exact: true });
    await expect(guide).toContainText('Review actual completion dates');
    await expect(guide).toContainText('Ask the registrar to verify actual completion dates');
    await page.setViewportSize({ width: 320, height: 1000 });
    await accessible(page);
    expect(fixtureState.errors).toEqual([]);
});

test('student sending-institution rule explains exclusions and missing retained evidence', async ({page}) => {
    const f = await fixture(page, {sourceUnknown:true, groupEligibility:{credit_origin:'any',
        completed_from:null,completed_through:null,
        transfer_institutions:[{code:'EXT',name:'Fictional sending college'}]}});
    await page.getByRole('button',{name:'Review progress · BSCS · 26/FA',exact:true}).click();
    await expect(page.locator('#campus-service-content')).toContainText('Transfer work must come from: EXT — Fictional sending college');
    await page.getByRole('button',{name:'Open degree progress guide',exact:true}).click();
    await expect(page.getByRole('complementary',{name:'Degree progress guide',exact:true})).toContainText('Review retained transfer-source evidence');
    await page.setViewportSize({width:320,height:1000});
    await accessible(page);
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
});


for (const unknown of [false, true]) test(`student review-date expiration explains ${unknown ? 'a missing review date' : 'the inclusive retained date'}`, async ({page}) => {
    const f = await fixture(page, {groupEligibility:{credit_origin:'any', completed_from:null,
        completed_through:null,max_age_months_at_evaluation:12}, evaluationUnknown:unknown,
        evaluationContext:{evaluated_on:unknown?null:'2026-08-10', earliest_completion_on:unknown?null:'2025-08-10'}});
    await page.getByRole('button',{name:'Review progress · BSCS · 26/FA',exact:true}).click();
    const content=page.locator('#campus-service-content');
    await expect(content).toContainText('Maximum age at review: 12 calendar months');
    await expect(content).toContainText(unknown?'The review date is unavailable; review is required.'
        :'Reviewed on 2026-08-10; actual completion must be on or after 2025-08-10, inclusive.');
    if (unknown) {
        await page.getByRole('button',{name:'Open degree progress guide',exact:true}).click();
        await expect(page.getByRole('complementary',{name:'Degree progress guide',exact:true})).toContainText('Refresh the dated progress review');
    }
    await page.setViewportSize({width:320,height:1000});
    await accessible(page);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});


test('student progress explains mixed requirement card origins without rejecting all transfer work', async ({page}) => {
    const f=await fixture(page,{requirementOrigins:[{requirement:1,credit_origin:'institutional'},
        {requirement:2,credit_origin:'any'}]});
    await page.getByRole('button',{name:'Review progress · BSCS · 26/FA',exact:true}).click();
    const content=page.locator('#campus-service-content');
    await expect(content).toContainText('Requirement 1: Institutional work only.');
    await expect(content).toContainText('Requirement 2: Institutional or transfer work.');
    await page.setViewportSize({width:320,height:1000});await accessible(page);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});


for (const [name, check, expected] of [
    ['short', { status: 'below_minimum', actual_minimum_milli: 24000, actual_maximum_milli: 24000 },
        '6 more institutional credits are needed after the most recent transfer credit.'],
    ['same-day range', { status: 'unknown', actual_minimum_milli: 27000, actual_maximum_milli: 30000 },
        'Between 27 and 30 credits'],
    ['missing date', { status: 'unknown', actual_minimum_milli: null, actual_maximum_milli: null },
        'A completion date needed to order your most recent credits is missing.'],
]) {
    test(`student progress explains a ${name} final institutional credits check`, async ({page}) => {
        const f=await fixture(page,{finalResidency:check});
        await page.getByRole('button',{name:'Review progress · BSCS · 26/FA',exact:true}).click();
        const card=page.locator('#campus-service-content article').filter({ has: page.getByRole('heading', { name: 'Final credits earned here', exact: true }) });
        await expect(card).toContainText('Required: 30');
        await expect(card).toContainText('Counts institutional credits completed after your most recent transfer credit');
        await expect(card).toContainText(expected);
        await page.setViewportSize({width:320,height:1000});await accessible(page);
        expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
        expect(f.errors).toEqual([]);
    });
}

for (const [name, average, expected] of [
    ['met', { status: 'satisfied', gpa_milli: 3333, credits_milli: 6000, quality_points_milli: 20000, best_possible_milli: 4000 },
        'The applied courses average 3.333 (20 quality points over 6 GPA credits), which meets the minimum.'],
    ['below', { status: 'below_minimum', gpa_milli: 2499, credits_milli: 6000, quality_points_milli: 14994, best_possible_milli: 2499 },
        'The applied courses average 2.499, below the minimum. The highest eligible grade for this group is 2.499, so current coursework cannot reach 2.500.'],
    ['placement dependent', { status: 'unknown', reason: 'placement_dependent', gpa_milli: 2000, best_possible_milli: 4000 },
        'The proposed placement averages 2.000, below the minimum, but a different arrangement of eligible courses might meet it.'],
    ['different scale', { status: 'unknown', reason: 'scale_unknown' },
        'graded on a different or unverified grading scale'],
]) {
    test(`student progress explains a ${name} group GPA minimum without rounding up`, async ({page}) => {
        const f=await fixture(page,{groupAverage:average});
        await page.getByRole('button',{name:'Review progress · BSCS · 26/FA',exact:true}).click();
        const content=page.locator('#campus-service-content');
        await expect(content).toContainText('Minimum average GPA of the courses applied to this group: 2.500.');
        await expect(content).toContainText(expected);
        await expect(content).toContainText('A waiver adds no grade points');
        await expect(content.locator('[data-group-average]')).toHaveAttribute('data-group-average', average.status);
        await page.setViewportSize({width:320,height:1000});await accessible(page);
        expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
        expect(f.errors).toEqual([]);
    });
}

test('student progress explains credit limits and required course order with retained labels only', async ({page}) => {
    const f=await fixture(page,{groupLimits:{
        credit_limits:{status:'surplus_not_counted',placed_credits_milli:9000,counted_credits_milli:6000,
            pass_fail:{limit_milli:3000,published_milli:0,adjusted:true,eligible_milli:6000,placed_milli:6000,counted_milli:3000}},
        sequences:[{first_code:'FICT.101',first_title:'Fictional <b>one</b>',then_code:'FICT.201',
            then_title:'Fictional two',same_term:false,status:'not_followed'}],
    }});
    await page.getByRole('button',{name:'Review progress · BSCS · 26/FA',exact:true}).click();
    const content=page.locator('#campus-service-content');
    await expect(content).toContainText('At most 3 pass/fail credits count toward this group.');
    await expect(content).toContainText('Raised for you from 0 by an approved exception.');
    await expect(content).toContainText('3 of the 6 pass/fail credits placed here count.');
    await expect(content).toContainText('The other 3 credits stay earned and can count elsewhere');
    await expect(content).toContainText('Take FICT.101 · Fictional <b>one</b> before FICT.201 · Fictional two.');
    await expect(content).toContainText('was not completed first');
    await expect(content.locator('[data-course-sequence]')).toHaveAttribute('data-course-sequence','not_followed');
    expect(await content.locator('b').count()).toBe(0);
    await page.setViewportSize({width:375,height:1000});await accessible(page);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('student progress explains independent card grade floors with accessible point units', async ({page}) => {
    const f=await fixture(page,{requirementGradeFloors:[{requirement:1,minimum_points_milli:2675},
        {requirement:2,minimum_points_milli:null}]});
    await page.getByRole('button',{name:'Review progress · BSCS · 26/FA',exact:true}).click();
    const content=page.locator('#campus-service-content');
    await expect(content).toContainText('Requirement 1: Per-course minimum 2.675 grade points.');
    await expect(content).toContainText('Requirement 2: No additional per-course grade minimum. A passing grade is still required.');
    await page.setViewportSize({width:320,height:1000});await accessible(page);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});


test('owner program responsibility stays visible in degree cards and their captured drilldown', async ({ page }) => {
    const f = await fixture(page, { combined: true, typed: true, programOwners: true });
    await page.getByRole('button', { name: 'Review progress · BSCS · 26/FA', exact: true }).click();
    await expect(page.locator('body')).toContainText('Retained program Languages <college>');
    await expect(page.locator('body')).toContainText('Responsible department: ENG — Fictional English <department>');
    await page.getByRole('button', { name: 'Review Degree', exact: true }).click();
    await expect(page.locator('body')).toContainText('Retained program Arts college');
    await expect(page.locator('body')).toContainText('Retained program Languages <college>');
    await expect(page.locator('body department, body college')).toHaveCount(0);
    expect(f.calls.filter(c => c.path.endsWith('/degree-progress/'))).toHaveLength(1);
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('repeat GPA identifies completion dates only on attempts compared for the latest grade', async ({ page }) => {
    const f = await fixture(page, { completionOrdering: true });
    await page.getByRole('button', { name: 'Review progress · BSCS · 26/FA', exact: true }).click();
    await page.getByText('Credit/GPA treatment and pending work', { exact: true }).click();
    const rows = page.getByRole('row').filter({ hasText: 'Completion date for repeat GPA' });
    await expect(rows).toHaveCount(2);
    await expect(rows.first()).toContainText('Completion date for repeat GPA: 2026-05-16');
    await expect(rows.first()).toContainText('Another eligible repeat supplies the contribution');
    await expect(rows.last()).toContainText('Completion date for repeat GPA: 2026-06-17');
    expect(f.errors).toEqual([]);
});

test('a sending-institution restriction distinguishes an internal award from an unlisted outside institution', async ({ page }) => {
    const f = await fixture(page, { evidence: 'ties', namedCourseReview: true, internalTransfer: true });
    await page.getByRole('button', { name: 'Review progress · BSCS · 26/FA', exact: true }).click();
    await page.locator('summary').filter({ hasText: 'Course-group details' }).click();
    const summary = page.locator('summary').filter({ hasText: 'Named-course review' });
    await summary.click();
    const named = summary.locator('..');
    await named.locator('summary').filter({ hasText: '12 matching attempts' }).click();
    await expect(named.getByText(/^Transfer from another program at this institution/)).toHaveCount(1);
    await expect(named.getByText(/This group requires a listed sending institution/)).toHaveCount(1);
    await expect(named.getByText('The retained sending institution is not listed for this group.', { exact: true })).toHaveCount(1);
    expect(f.errors).toEqual([]);
});

test('residency review keeps uncertain credit origins and ranges visible across pages', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const f = await fixture(page, { residency: true });
    await page.getByRole('button', { name: 'Review progress · BSCS · 26/FA', exact: true }).click();
    const review = page.getByRole('button', { name: 'Review coursework for residency' });
    await expect(review).toBeVisible();
    const before = f.calls.length;
    await expect(page.getByText(/institutional credit range crosses/).first()).toBeVisible();
    await review.press('Enter');
    await expect(page.getByRole('heading', { name: 'Recorded work in this review' })).toBeFocused();
    await expect(page.getByRole('cell', { name: 'Institutional work', exact: true })).toBeVisible();
    await expect(page.getByRole('cell', { name: /Transfer credit supplies no/ })).toBeVisible();
    await expect(page.getByRole('cell', { name: 'Credit origin needs review' })).toHaveCount(18);
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole('button', { name: 'More progress records' }).press('Enter');
    await page.getByRole('button', { name: 'Return to the residency minimum' }).press('Enter');
    await expect(review).toBeFocused();
    await review.press('Space');
    await expect(page.getByRole('cell', { name: /LAST.101/ })).toBeVisible();
    expect(f.calls).toHaveLength(before);
    expect(f.errors).toEqual([]);
});

test('earned credit gaps and filters use only the current review and preserve the chosen evidence', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const f = await fixture(page, { residency: true });
    await page.getByRole('button', { name: 'Review progress · BSCS · 26/FA', exact: true }).click();
    await expect(page.getByText('Remaining earned credits needed for this minimum: 117.', { exact: false })).toBeVisible();
    const before = f.calls.length;
    const review = page.getByRole('button', { name: 'Review coursework for residency' });
    await review.press('Enter');
    const filter = page.getByRole('combobox', { name: 'Filter recorded work' });
    await page.getByRole('button', { name: 'More progress records' }).press('Enter');
    await filter.focus();
    await filter.selectOption('pending');
    await expect(filter).toBeFocused();
    await expect(page.getByText('Showing 1–1 of 1 records', { exact: true })).toBeVisible();
    await expect(page.getByRole('cell', { name: '1.5', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Previous progress records' })).toHaveCount(0);
    await filter.selectOption('placed');
    await expect(page.getByRole('cell', { name: 'In the proposed plan', exact: true })).toBeVisible();
    await filter.selectOption('transfer');
    await expect(page.getByRole('cell', { name: /Transfer credit supplies no/ })).toBeVisible();
    await page.getByRole('button', { name: 'Return to the residency minimum' }).press('Enter');
    await review.press('Enter');
    await expect(filter).toHaveValue('transfer');
    await filter.selectOption('unused');
    await expect(page.getByRole('cell', { name: 'Unused in the proposed plan' })).toHaveCount(19);
    await accessible(page);
    expect(f.calls).toHaveLength(before);
    expect(f.errors).toEqual([]);
});

test('minimums open separate contributing attempts and tied alternatives then restore the work page', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const f = await fixture(page, { contributions: true });
    const control = name => page.getByRole('button', { name, exact: true });
    await control('Review progress · BSCS · 26/FA').click();
    const earned = control('Review earned credit contributions');
    await expect(earned).toBeVisible();
    await expect(page.getByText(/Cumulative GPA uses institutional work only. 3 GPA credits · 12 quality points/)).toBeVisible();
    await expect(page.getByText(/No eligible GPA credits were recorded. A GPA has not been established/)).toBeVisible();
    const reads = f.calls.length;
    await expect(control('Review overall GPA contributions')).toHaveCount(0);
    await earned.press('Enter');
    const filter = page.getByRole('combobox', { name: 'Filter recorded work' });
    await expect(filter).toHaveValue('credit');
    await expect(page.getByText('Showing 1–1 of 1 records')).toBeFocused();
    await expect(page.getByRole('cell', { name: /LAST.101/ })).toBeVisible();
    await control('Return to earned credits and restore the previous work list').press('Enter');
    await expect(earned).toBeFocused();
    await control('More progress records').press('Enter');
    const gpa = control('Review cumulative GPA contributions');
    await gpa.press('Enter');
    await expect(filter).toHaveValue('cumulative_gpa');
    await expect(page.getByText('Showing 1–2 of 2 records')).toBeFocused();
    await expect(page.getByRole('cell', { name: /Equivalent repeat alternative/ })).toHaveCount(2);
    await expect(page.getByText(/Each tied set contributes once/)).toBeVisible();
    await control('Return to cumulative GPA and restore the previous work list').press('Enter');
    await expect(gpa).toBeFocused();
    await expect(filter).toHaveValue('all');
    await expect(page.getByText('Showing 21–21 of 21 records')).toBeVisible();
    expect(f.calls).toHaveLength(reads);
    expect(f.errors).toEqual([]);
    await accessible(page);
});

test('owner combined progress offers one combined PDF of every component from the same private route', async ({ page }) => {
    const f = await fixture(page, { combined: true, reports: true });
    await page.getByRole('button', { name: 'Review progress · BSCS · 26/FA', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Your degree and specializations', exact: true })).toBeVisible();
    const link = page.getByRole('link', { name: 'Download combined PDF', exact: true });
    await expect(link).toHaveAttribute('href', `/portal/api/students/${student}/programs/${pursuit}/degree-audit/pdf/`);
    await expect(link).toHaveAccessibleDescription(
        'Saves an unofficial copy of the degree and every selected specialization as one PDF file.');
    await link.focus();
    await expect(link).toBeFocused();
    await page.setViewportSize({ width: 320, height: 800 });
    await accessible(page);
    // A component drilldown keeps its own readable audit with the same whole-pursuit PDF.
    await page.getByRole('button', { name: 'Review Specialization DATA', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Degree audit', exact: true }).getByRole('link', { name: 'Download PDF', exact: true }))
        .toHaveAttribute('href', `/portal/api/students/${student}/programs/${pursuit}/degree-audit/pdf/`);
    expect(f.calls.filter(c => c.path.endsWith('/pdf/'))).toEqual([]);
    expect(f.errors).toEqual([]);
});
