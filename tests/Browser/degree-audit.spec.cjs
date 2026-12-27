const {historyCheckResult}=require('./support/history-check-contract.cjs');
const { workspaceTool } = require('./support/workspace-actions.cjs');
const { test, expect } = require("@playwright/test");
const AxeBuilder = require("@axe-core/playwright").default;
const id = (n) => `01K000000000000000000000${String(n).padStart(2, "0")}`;
async function accessible(page) {
    const scan = await new AxeBuilder({ page })
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
        .analyze();
    expect(scan.violations.map((v) => ({ id: v.id, targets: v.nodes.map((n) => n.target) }))).toEqual([]);
}
async function fixture(page, options = {}) {
    const calls = [],
        errors = [],
        program = id(1),
        year = id(2),
        template = id(3),
        course = id(4),
        courseVersion = id(5),
        group = id(6),
        groupVersion = id(7);
    let sequence = 20,
        opened = Boolean(options.existing),
        degreeRevision = 0,
        degreePublished = Boolean(options.published);
    const scaleDecisions = new Map();
    const scaleData = new Map();
    const blankScale = {
        source: "default",
        program_id: null,
        version_id: null,
        maximum_milli: 4000,
        is_default: true,
        definition: { grades: [] },
    };
    if (options.programMaximum)
        scaleData.set(`/sis/programs/${program}/grading-scale/`, {
            source: "program",
            program_id: program,
            version_id: id(19),
            maximum_milli: options.programMaximum,
            is_default: false,
            definition: {
                grades: [
                    {
                        code: "A+",
                        min_score_milli: 97000,
                        max_score_milli: 100000,
                        points_milli: options.programMaximum,
                        passes: true,
                        counts_gpa: true,
                    },
                ],
            },
        });
    const courses = { [course]: { code: "MATH.101", title: "Algebra", credits_milli: 3000 } };
    const savedRules = new Map([1,2].map(revision=>[id(79+revision),{
        id:id(79+revision),rule_id:id(80),revision,code:"DA.MATH.UPPER",title:"Upper-level math <b>fictional</b>",created_at:"2026-11-13T12:00:00.000000Z",definition_hash:"a".repeat(64),
        definition:{tree:{condition:"AND",rules:[{id:"course_level_number",operator:"greater",value:revision===1?200:300}]},references:{}},
    }]));
    const baseGroup = {
        name: "General education",
        min_credits_milli: 3000,
        requirement_type: "credits",
        min_courses: 0,
        min_course_grade_points_milli: null,
        max_course_grade_points_milli: options.maximumPoints ?? 4000,
        grade_scale_program_id: null,
        courses: [{ course_id: course, version_id: courseVersion }],
        rules: [{ id: id(10), mode: "all", minimum_courses: 1, course_ids: [course] }],
    };
    if (options.secondCourse) {
        courses[id(18)] = { code: "PHYS.201", title: "Physics <b>fictional</b>", credits_milli: 3000 };
        baseGroup.min_credits_milli = 6000;
        baseGroup.courses.push({ course_id: id(18), version_id: id(19) });
        baseGroup.rules[0] = { id: id(10), mode: "pool", minimum_courses: 0, course_ids: [course, id(18)] };
    }
    if (options.ruleBacked) {
        baseGroup.courses=[];
        baseGroup.rules=[{id:id(10),mode:"credits",minimum_courses:0,minimum_credits_milli:3000,course_ids:[],eligibility:savedRules.get(id(80))}];
    }
    if (options.mixedRulePlacement) {
        baseGroup.min_credits_milli=7000;
        baseGroup.rules.push({...structuredClone(baseGroup.rules[0]), id:id(11), minimum_credits_milli:4000,
            eligibility:{...structuredClone(savedRules.get(id(80))),code:"DA.HUMANITIES"}});
    }
    if (options.legacyGroup) {
        delete baseGroup.requirement_type;
        delete baseGroup.min_courses;
        delete baseGroup.min_course_grade_points_milli;
        delete baseGroup.max_course_grade_points_milli;
        delete baseGroup.grade_scale_program_id;
        baseGroup.min_gpa_milli = 2000;
    }
    const scale = { maximum_milli: options.maximumPoints ?? 4000, is_default: options.maximumPoints == null };
    const groups = new Map([
        [
            group,
            {
                id: group,
                revision: 0,
                definition: structuredClone(baseGroup),
                versions: [{ version_id: groupVersion, version: 1, definition: structuredClone(baseGroup) }],
            },
        ],
    ]);
    const specialization = options.specialization ? { id: id(17), code: "DATA", title: "Data <b>fictional</b>", kind: "specialization" } : null;
    const context = {
        program_id: program,
        program_title: "Computing",
        program_code: "BSCS",
        academic_year_id: year,
        academic_year_code: "2027-2028",
    };
    let definition = {
        name: "B.S. Computing",
        length_months: null,
        min_credits_milli: 0,
        min_resident_milli: 0,
        min_cumulative_gpa_milli: null,
        min_overall_gpa_milli: null,
        groups: [],
        policies: {
            repeat_credit: null,
            repeat_gpa: null,
            repeat_attempt_order: "academic_period",
            transfer_overall_gpa: null,
            waiver: "waive_required_course_everywhere",
            group_reuse: "one_group",
        },
    };
    if (options.existing)
        definition = {
            ...definition,
            min_credits_milli: 120000,
            groups: [{ group_id: group, version_id: groupVersion }],
        };
    if (options.mixedRulePlacement) definition.policies.repeat_credit="all_eligible";
    if (options.legacy)
        definition = {
            ...definition,
            courses: baseGroup.courses,
            groups: [{ id: id(11), ...baseGroup, courses: undefined }],
        };
    if (options.legacy) {
        delete definition.policies.group_reuse;
        delete definition.policies.repeat_attempt_order;
    }
    if (options.unknownOrdering) delete definition.policies.repeat_attempt_order;
    const publishedDefinition = {...structuredClone(definition), name:"Published Computing <b>fictional</b>", min_credits_milli:3000};
    function resolvedCourseDetails(d) {
        const values=structuredClone(courses);
        for (const c of d.courses || []) {
            if (c.accepted_version_ids?.length) values[c.course_id].accepted_versions=c.accepted_version_ids.map(v=>({
                course_id:c.course_id,version_id:v,version:2,code:"MATH.101",title:"Advanced Algebra",credits_milli:4000,
            }));
        }
        return values;
    }
    function detail(g, v) {
        const entry = groups.get(g);
        return v
            ? { ...entry.versions.find((x) => x.version_id === v), group_id: g, course_details: resolvedCourseDetails(entry.versions.find(x=>x.version_id===v).definition) }
            : { ...entry, course_details: resolvedCourseDetails(entry.definition), grade_point_scale: scale };
    }
    function secondYearRow() {
        return { ...row(), id: id(300), academic_year_id: id(301),
            context: { ...context, academic_year_id: id(301), academic_year_code: "2026-2027" } };
    }
    function row() {
        return {
            id: template,
            specialization_id: specialization?.id || null,
            specialization,
            program_id: program,
            academic_year_id: year,
            revision: degreeRevision,
            definition,
            context,
            grade_scale:
                scaleData.get(`/sis/programs/${program}/grading-scale/`) ||
                scaleData.get("/sis/grading-scales/global/") ||
                blankScale,
            course_details: courses,
            group_details: Object.fromEntries(
                definition.groups
                    .filter((g) => g.group_id)
                    .map((g) => [g.group_id, detail(g.group_id, g.version_id)]),
            ),
            published_version_id: degreePublished ? id(15) : null,
        };
    }
    page.on("pageerror", (e) => errors.push(e.message));
    await page.route("**/sis/**", async (route) => {
        const req = route.request(),
            path = new URL(req.url()).pathname,
            raw = req.postData(),
            body = raw ? JSON.parse(new URLSearchParams(raw).get("_workspace_json")) : null;
        if (req.method() === 'GET' && ['/sis/imports/notices/', '/sis/moodle/grade-imports/notices/'].includes(path))
            return route.fulfill({ json: { items: [], next_after: null }, headers: { 'Cache-Control': 'private, no-store' } });
        calls.push({ path, body, csrf: req.headers()["x-csrf-token"] });
        let response;
        if (
            path === "/sis/grading-scales/global/" ||
            /^\/sis\/programs\/[^/]+\/grading-scale\/$/.test(path)
        ) {
            response = {
                program_id: path.includes("programs") ? program : null,
                revision: "a".repeat(64),
                scale: scaleData.get(path) || scaleData.get("/sis/grading-scales/global/") || blankScale,
                global_scale: scaleData.get("/sis/grading-scales/global/") || blankScale,
            };
            return route.fulfill({ json: response });
        }
        if (path.includes("/grading-scale/review/") || path === "/sis/grading-scales/global/review/") {
            if (options.rejectScaleOverlap && body.definition?.grades[1]?.max_score_milli === 65000)
                return route.fulfill({
                    status: 422,
                    json: {
                        error: "Please correct the highlighted fields.",
                        errors: [
                            {
                                field: "definition.grades.1.max_score_milli",
                                message:
                                    "Grades F and D both include 65%. Score ranges include both endpoints; adjust one boundary.",
                            },
                            {
                                field: "definition.grades.0.min_score_milli",
                                message: "Grade D shares that score range with F.",
                            },
                        ],
                    },
                });
            const token = `scale-review-${sequence++}`;
            const operation_id = id(sequence++);
            scaleDecisions.set(token, { base: path.replace("review/", ""), definition: body.definition, operation_id });
            return route.fulfill({ json: { ...body, review_token: token, operation_id, expected_version: 0,
                program_id: path.includes("programs") ? program : null } });
        }
        if (path.includes("/grading-scale/commit/") || path === "/sis/grading-scales/global/commit/") {
            const chosen = scaleDecisions.get(body.review_token);
            if (chosen.definition)
                scaleData.set(chosen.base, {
                    source: chosen.base.includes("programs") ? "program" : "global",
                    program_id: chosen.base.includes("programs") ? program : null,
                    version_id: chosen.operation_id,
                    maximum_milli: Math.max(...chosen.definition.grades.map((g) => g.points_milli)),
                    is_default: false,
                    definition: chosen.definition,
                });
            else scaleData.delete(chosen.base);
            return route.fulfill({ json: { operation_id: chosen.operation_id, first_version: 1, last_version: 1 } });
        }
        if (path === "/sis/academic-years/" && Object.hasOwn(body || {}, "search") && !body.search.trim())
            return route.fulfill({ status: 422, json: { message: "Invalid blank search." } });
        if (path === "/sis/ui/metrics/") response = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.startsWith("/sis/ui/data/"))
            response = {
                items: path.includes("/programs/")
                    ? [{ id: program, title: "Computing", code: "BSCS" }]
                    : path.includes("/courses/")
                      ? [{ id: course, ...courses[course] }]
                      : path.includes("/students/") ? [{id:id(90),given_name:"Fictional",family_name:"Learner <b>example</b>",institutional_id:"S-EXAMPLE"}] : [],
                next_after: null,
            };
        else if (path === "/sis/ui/operation-id/") response = { id: id(sequence++) };
        else if (path === "/sis/academic-years/")
            response = {
                items: [
                    { id: year, code: "2027-2028" },
                    { id: id(8), code: "2028-2029" },
                ],
                next_after: null,
            };
        else if (path === "/sis/course-rules/page/") response={items:[savedRules.get(id(81))],next_after:null};
        else if (path === `/sis/course-rules/${id(80)}/revisions/`) response={items:[savedRules.get(id(81)),savedRules.get(id(80))],next_before:null};
        else if (path === `/sis/course-rules/${id(80)}/` || path === `/sis/course-rules/${id(81)}/`) response=savedRules.get(path.split("/")[3]);
        else if (path === "/sis/course-groups/transfer-institutions/") response = {
            items: [{id:id(98),code:"EXT",name:"Fictional college <b>literal</b>"}],next_after:null,
        };
        else if (path === "/sis/course-groups/page/")
            response = {
                grade_point_scale: scale,
                items: [...groups.values()]
                    .filter((g) => !body.published_only || g.versions.length)
                    .map((g) => ({
                        id: g.id,
                        name: g.definition.name,
                        revision: g.revision,
                        published_name: g.versions.at(-1)?.definition.name,
                        published_version_id: g.versions.at(-1)?.version_id,
                    })),
                next_after: null,
            };
        else if (path === "/sis/course-groups/create/") {
            const g = { id: body.id, revision: 0, definition: body.definition, versions: [] };
            groups.set(g.id, g);
            response = { ...g, course_details: {}, grade_point_scale: scale };
        } else if (path.startsWith("/sis/course-groups/")) {
            const [, , , gid, action, version] = path.split("/");
            const g = groups.get(gid);
            if (!g) throw new Error(`Unexpected group ${gid}`);
            if (!action) response = { ...g, course_details: resolvedCourseDetails(g.definition), grade_point_scale: scale };
            else if (action === "assistance") {
                if (body && options.groupAiFailure) return route.fulfill({status:503,json:{error:"The assistance provider rejected authentication. Your draft is unchanged."}});
                if (body && options.groupAiEdit) await page.getByLabel("Course group name", {exact:true}).fill("My later group edit");
                response = body ? {task:"group_readiness",advice:{summary:"<script>window.groupAiExecuted=true</script> Verify saved quantities.",suggestions:["Review overlapping rules."],description:null}} : {
                    enabled: !options.groupAiDisabled, label:"Fictional provider", revision:"c".repeat(64), saved_revision:g.revision,
                    draft:{name:g.definition.name,requirement_type:g.definition.requirement_type,min_credits_milli:g.definition.min_credits_milli,min_courses:g.definition.min_courses,min_course_grade_points_milli:g.definition.min_course_grade_points_milli,max_course_grade_points_milli:g.definition.max_course_grade_points_milli,program_grading_context_selected:false,
                    courses:[{position:1,code:"MATH.101",title:"Algebra",credits_milli:3000}],rules:[{mode:"all",minimum_courses:1,course_positions:[1]}]},
                };
            }
            else if (action === "save") {
                g.definition = body.definition;
                g.revision++;
                response = { ...g, course_details: resolvedCourseDetails(g.definition), grade_point_scale: scale };
            } else if (action === "review")
                response = {
                    definition: g.definition,
                    course_details: resolvedCourseDetails(g.definition),
                    reason: body.reason,
                    review_token: `group-review-${gid}`,
                };
            else if (action === "publish") {
                if (options.expiredGroupReview && calls.filter((c) => c.path === path).length === 1)
                    return route.fulfill({
                        status: 409,
                        json: { error: "This group publication review expired. Prepare a fresh review." },
                    });
                const pub = {
                    version_id: id(sequence++),
                    version: g.versions.length + 1,
                    definition: structuredClone(g.definition),
                };
                g.versions.push(pub);
                response = { operation_id: pub.version_id, last_version: pub.version };
            } else if (action === "versions")
                response = version ? detail(gid, version) : { items: g.versions, next_cursor: null };
        } else if (path.endsWith("/publication/page/"))
            response = {
                items: [
                    { version_id: courseVersion, version: 1, definition: courses[course] },
                    ...(options.newCourseVersion
                        ? [
                              {
                                  version_id: id(16),
                                  version: 2,
                                  definition: {
                                      ...courses[course],
                                      title: "Advanced Algebra",
                                      credits_milli: 4000,
                                  },
                              },
                          ]
                        : []),
                ],
                next_cursor: null,
            };
        else if (path === `/sis/programs/${program}/details/`) response = { id: program, revision: "fictional", definition: {
            code: "BSCS", title: "Computing", description: null, classifications: {department:null,academic_level:null,award:null},
        } };
        else if (path === `/sis/programs/${program}/specializations/page/`) response = {
            program:{id:program,code:"BSCS",title:"Computing"}, items:[{...(options.combinedTrials ? {id:id(209),code:"DATA",title:"Data <b>fictional</b>",kind:"specialization"}:specialization),active:true,revision:1}],next_after:null,
        };
        else if (options.combinedTrials && path === `/sis/programs/${program}/specializations/${id(209)}/degree-audits/page/`)
            response = {items:[{id:id(210),academic_year_id:year}],next_after:null};
        else if (path.endsWith("/degree-audits/page/"))
            response = {
                items: opened ? [{ ...row(), academic_year_code: context.academic_year_code },
                    ...(options.secondYear ? [{ ...secondYearRow(), academic_year_code: "2026-2027" }] : [])] : [],
                specialization,
                next_after: null,
            };
        else if (options.secondYear && path === `/sis/degree-audits/${id(300)}/`) response = secondYearRow();
        else if (options.trialReport && /^\/sis\/degree-audits\/[^/]+\/test\/pdf\/$/.test(path))
            return route.fulfill({ status: 200, body: "%PDF-1.7 fictional test", headers: {
                "Content-Type": "application/pdf", "Cache-Control": "private, no-store",
                "Content-Disposition": 'attachment; filename="test-degree-audit.pdf"' } });
        else if (path.endsWith("/degree-audits/open/")) {
            opened = true;
            response = row();
        } else if (path === `/sis/degree-audits/${template}/`) response = row();
        else if (path === `/sis/degree-audits/${template}/assistance/`) {
            if (!body && options.aiReviewLimit) return route.fulfill({status:503,json:{error:"This draft exceeds the optional assistance review limit. Continue editing normally; no partial draft was sent."}});
            if (body && options.aiFailure) {
                await route.fulfill({ status: 503, json: { error: 'Optional assistance is unavailable.' } });
                return;
            }
            response = body ? { advice: { summary: '<script>window.degreeAiExecuted = true</script> Review policies.', suggestions: ['Verify group contents separately.'], description: null } } :
                { enabled: !options.aiDisabled, label: 'Fictional provider', saved_revision: degreeRevision, revision: 'a'.repeat(64), draft: { name: definition.name, min_credits_milli: definition.min_credits_milli, policies: definition.policies, groups: definition.groups.map((g, index) => {
                    const value = { position: index + 1, published_version_selected: g.version_id !== null };
                    if (g.version_id) {
                        const selected = groups.get(g.group_id).versions.find(v => v.version_id === g.version_id).definition;
                        value.requirements = { name: selected.name, requirement_type: selected.requirement_type, min_credits_milli: selected.min_credits_milli,
                            courses: [{ position:1, code:"MATH.101", title:"Algebra", credits_milli:3000, degree_course_position:1 }],
                            rules:[{mode:"all",minimum_courses:1,course_positions:[1]}] };
                    }
                    return value;
                }) } };
        }
        else if (path === `/sis/students/${id(90)}/programs/`) response = {student_id:id(90),after:body.after ?? null,
            items:[{id:id(91),program_id:options.crossProgram ? id(95) : program,program_title:options.crossProgram ? "Fictional History" : "Computing",term_code:"27/FA",status:"active"}],next_after:null};
        else if (path === `/sis/students/${id(90)}/directory-privacy/`) response = {
            student_id: id(90), name: "Fictional Learner <b>example</b>", institutional_id: "S-EXAMPLE",
            directory_sharing_restricted: true, status: "restricted", as_of: "2026-08-10", timezone: "UTC",
        };
        else if (options.combinedTrials && path === `/sis/degree-audits/${id(210)}/versions/`)
            response = {items:[{version_id:id(211),version:2}],next_cursor:null};
        else if (path === `/sis/degree-audits/${template}/test/` || (options.secondYear && path === `/sis/degree-audits/${id(300)}/test/`)) {
            const testedYear = path.includes(id(300)) ? "2026-2027" : context.academic_year_code;
            if (options.trialGate) await options.trialGate();
            if (options.trialFailure) return route.fulfill({status:503,json:{error:"The temporary test could not be completed. No changes were saved."}});
            const selected = body.source === "publication" ? publishedDefinition : body.definition;
            response = {status:"review",mode:"runtime_test",input_status:"verified",current_record_count:0,
                context:{specialization,mode:"runtime_test",source:body.source,program_code:"BSCS",program_title:"Computing",name:selected.name,academic_year_code:context.academic_year_code,version:body.source === "publication" ? 1:null,cohort_changed:false,group_reuse:"one_group"},
                sources:selected.groups.map(g=>({name:"General education",source:body.use_group_drafts || !g.version_id ? "draft":"publication",revision:1})),
                minimums:[{key:"min_credits_milli",required_milli:selected.min_credits_milli,actual_minimum_milli:0,actual_maximum_milli:0,status:"below_minimum",adjusted:false}],
                gpa:{cumulative:{ready:false},overall:{ready:false}},
                work_summary:{awaiting_grade_count:0,awaiting_grade_milli:0,placement_established:false,unused_completed_count:0},
                records:[],issues:[],allocation:{outcome:options.rulePlacement ? "feasible" : options.ruleBacked ? "needs_review":"infeasible",groups:[],records:[],issues:options.ruleBacked ? ["rule_facts_unknown"]:[],competition:null},
                policy:{repeat_credit:"highest_earned",repeat_gpa:"all_eligible",transfer_overall_gpa:"exclude",attempt_order:"academic_period"},
            };
            if (options.calculationBlockers) response.issues = [{component:"overall",code:"policy_unknown"}];
            if (options.competitionLimited)
                response.allocation.competition = {conflicts: [], more_conflicts: false, analysis_limited: true};
            if (options.rulePlacement) {
                response.current_record_count=1;
                response.work_summary.placement_established=true;
                response.allocation.issues=[];
                response.allocation.groups=[{
                    id:group,name:"General education",version_id:groupVersion,requirement_type:"credits",required_credits_milli:3000,required_courses:0,minimum_grade_points_milli:null,
                    rules:baseGroup.rules.map(r=>({...r,course_ids:[course]})),courses:{[course]:{code:"MATH.201",title:"Retained course",credits_milli:3000}},waived_courses:[],gaps:null,
                    placements:[{course_id:course,course_code:"MATH.201",course_title:"Retained course",target_course_id:course,target_code:"MATH.201",target_title:"Retained course",via_substitution:false,credits_milli:3000,work_options:[[id(100)]],rule_credits_milli:{[id(10)]:3000}}],
                }];
            }
            if (options.mixedRulePlacement) {
                const g=response.allocation.groups[0];
                g.required_credits_milli=7000;
                g.placements[0].credits_milli=7000;
                g.placements[0].work_options=[[id(100),id(101)]];
                g.placements[0].rule_credits_milli={[id(10)]:3000,[id(11)]:4000};
                response.current_record_count=2;
                response.policy.repeat_credit="all_eligible";
            }
            if (options.ruleBacked) response.rule_eligibility=Array.from({length:options.rulePlacement ? 1:21},(_,i)=>({work_id:id(100+i),group_id:group,group_name:"General education",requirement_id:id(10),course_code:`MATH.${201+i}`,course_title:"Retained course <b>fictional</b>",rule_code:"DA.MATH.UPPER",rule_title:"Upper-level math",rule_revision:1,outcome:i===20 ? "unknown":"matches"}));
            if (body.companions?.length) {
                const sharing = body.include_exceptions ? "multiple_components" : body.sharing;
                const outcome = sharing === "one_component" ? "infeasible" : "feasible";
                const components = [null,...body.companions].map((choice,index)=>{
                    const progress=structuredClone(response);
                    progress.mode="combined_component";
                    progress.context={...progress.context,mode:"combined_component",kind:index?"specialization":"degree",
                        name:index?"Data <b>fictional</b> requirements":progress.context.name,
                        specialization:index?{code:"DATA",title:"Data <b>fictional</b>",kind:"specialization"}:null,
                        test_source:choice?.source || body.source,version:choice?.source === "publication"?2:null};
                    progress.sources=[{name:"General education",source:choice?.source || body.source,revision:1}];
                    progress.allocation.outcome=outcome;
                    if(outcome === "infeasible") {
                        for(const group of progress.allocation.groups) {group.placements=[];group.coverage=null;}
                        progress.work_summary.placement_established=false;
                    }
                    return {kind:index?"specialization":"degree",progress};
                });
                response={status:"review",mode:"runtime_combined_test",outcome,sharing,input_status:"verified",
                    current_record_count:1,exceptions_applied:false,components,competition:{conflicts:[],more_conflicts:false}};
                if(options.combinedStatus) response={status:options.combinedStatus,mode:"runtime_combined_test"};
            }
            if (body.include_exceptions) {
                response.exceptions_applied = response.status === 'review';
                response.exception_mode = 'assigned_publications';
                if (response.components) {
                    response.sharing_source = 'published_program';
                    for (const component of response.components) component.progress.context.exceptions_applied = true;
                } else if (response.context) response.context.exceptions_applied = true;
            }
            if (response.context) response.context.academic_year_code = testedYear;
            if (options.trialReport && response.status === "review") {
                const marker = (ctx) => ({ source: ctx.test_source || ctx.source || body.source, academic_year_code: testedYear,
                    version: (ctx.test_source || ctx.source || body.source) === "publication" ? ctx.version : null,
                    exceptions_applied: !!ctx.exceptions_applied });
                const sample = (ctx) => ({ ...structuredClone(require("./support/degree-audit-report-sample.cjs")),
                    program: { name: ctx.name, academic_year_code: testedYear, version: ctx.version, kind: "degree" }, test: marker(ctx) });
                if (response.components) for (const part of response.components) part.progress.report = sample(part.progress.context);
                else response.report = sample(response.context);
            }
            response.trial_scope = { template_id: path.includes(id(300)) ? id(300) : template, student_id: body.student_id,
                assignment_id: options.foreignTrial ? id(92) : body.assignment_id, source: body.source,
                version_id: body.version_id ?? null, include_exceptions: !!body.include_exceptions };

        }
        else if (path === `/sis/degree-audits/${template}/save/`) {
            definition = body.definition;
            degreeRevision++;
            response = row();
        } else if (path === `/sis/degree-audits/${template}/reuse-groups/`) {
            const gid = id(sequence++);
            groups.set(gid, { id: gid, definition: structuredClone(baseGroup), revision: 0, versions: [] });
            delete definition.courses;
            definition.policies.group_reuse = "one_group";
            definition.groups = [{ group_id: gid, version_id: null }];
            degreeRevision++;
            response = row();
        } else if (path === `/sis/degree-audits/${template}/review/`) {
            if (
                definition.policies.repeat_gpa === "latest_eligible" &&
                !["academic_period", "completion_date"].includes(definition.policies.repeat_attempt_order)
            )
                return route.fulfill({
                    status: 422,
                    json: {
                        error: "Please correct the highlighted fields.",
                        errors: [
                            {
                                field: "repeat_attempt_order",
                                message:
                                    "Choose how to order repeated attempts before publishing latest-attempt GPA.",
                            },
                        ],
                    },
                });
            if (!definition.groups.length || Object.values(definition.policies).includes(null))
                return route.fulfill({
                    status: 422,
                    json: { error: "Choose published groups and institutional policies before publication." },
                });
            response = {
                ...row(),
                reason: body.reason,
                review_token: "fictional-degree-review",
                program_publication: options.linkedProgram
                    ? {
                          version_id: id(18),
                          catalog_revision: 1,
                          academic_year_code: "2027-2028",
                          definition: {
                              code: "BSCS",
                              title: "Published Computer Science",
                              description: null,
                              classifications: { department: null, academic_level: null, award: null },
                          },
                      }
                    : null,
            };
        } else if (path === `/sis/degree-audits/${template}/publish/`) {
            if (options.expiredReview && calls.filter((c) => c.path === path).length === 1)
                return route.fulfill({
                    status: 409,
                    json: { error: "This publication review expired. Prepare a fresh review." },
                });
            degreePublished = true;
            response = { operation_id: id(15), last_version: 1 };
        } else if (path === `/sis/degree-audits/${template}/versions/`)
            response = {
                items: degreePublished ? [{ version_id: options.publicationPaging && !body.cursor ? id(16) : id(15), version: options.publicationPaging && !body.cursor ? 2:1, definition: options.published ? publishedDefinition : definition, context, specialization_id: specialization?.id || null }] : [],
                next_cursor: options.publicationPaging && !body.cursor ? "fictional-older-page" : null,
            };
        else if (path === `/sis/degree-audits/${template}/versions/${id(15)}/`) response = row();
        else if (path.endsWith("/clone/"))
            response = {
                ...row(),
                id: id(9),
                academic_year_id: id(8),
                context: { ...context, academic_year_code: "2028-2029" },
                published_version_id: null,
                revision: 0,
            };
        else if (path === '/sis/imports/notices/') response = { items: [], next_after: null };
        else if (path.includes("/sis/ui/operations/")) response = { items: [], next_after: null };
        if (response === undefined) throw new Error(`Unexpected fixture request ${path}`);
        await route.fulfill({ json: response, headers: { "Cache-Control": "private, no-store" } });
    });
    await page.goto("/admin/");
    await page.locator('.workspace-nav-link[data-workspace="courses"]').click();
    return { calls, errors, program, template, course, courseVersion, group, groupVersion, groups, specialization };
}
async function openDegree(page, existing = false) {
    await page.getByRole("link", { name: "Programs", exact: true }).click();
    await page.getByRole("button", { name: "Computing", exact: true }).click();
    await page.getByRole("button", { name: "Degree audit requirements", exact: true }).click();
    if (existing)
        await page.getByRole("button", { name: "Edit 2027-2028 requirements", exact: true }).click();
}
async function attachGroup(page) {
    await page.locator(".audit-source-card > summary").filter({ hasText: "General education" }).click();
    await page.getByRole("checkbox", { name: /Version 1 · General education/ }).check();
    await page.getByRole("button", { name: "Add checked blocks", exact: true }).click();
}

for (const kind of ['group', 'curriculum']) test(`curriculum support ${kind} closes the builder and restores its publication page`, async ({ page }) => {
    const f = await fixture(page, { existing: true, published: true });
    const calls = [];
    const supportReceipts = [];
    await page.route('**/sis/history-checks/**', async route => {
        const path = new URL(route.request().url()).pathname;
        calls.push(path);
        const payload = historyCheckResult(path, path.endsWith('/history/') ? { items: supportReceipts, next_after: null } : {
            result: { status: 'verified', events_checked: 1, records_checked: 1, issues: [], records_changed: false },
            receipt: { reference: id(50), status: 'verified', events_checked: 1, checked_at: '2026-11-25T12:00:00Z' },
        });
        if (payload.receipt) supportReceipts.unshift(payload.receipt);
        await route.fulfill({ json: payload });
    });
    if (kind === 'group') {
        await workspaceTool(page, 'Course group library');
        await page.getByRole('button', { name: 'Version history', exact: true }).first().click();
    } else {
        await openDegree(page, true);
        await page.getByRole('button', { name: 'Back to requirement drafts', exact: true }).click();
        await page.getByRole('button', { name: 'Published requirements', exact: true }).click();
    }
    const label = kind === 'group' ? 'Check course group publication history' : 'Check requirements publication history';
    const trigger = page.getByRole('button', { name: label, exact: true });
    await expect(trigger.locator('.bi')).toHaveCount(1);
    await trigger.click();
    await expect(page.locator('.degree-audit-studio')).toHaveCount(0);
    await page.setViewportSize({ width: 320, height: 850 });
    await page.addStyleTag({ content: 'html { font-size: 32px; }' });
    await page.getByRole('button', { name: 'Run history check', exact: true }).focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('region', { name: 'Current check result' })).toContainText('Retained publications checked: 1');
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    expect((await new AxeBuilder({ page }).include('#record-drawer').analyze()).violations).toEqual([]);
    if (kind === 'curriculum') await page.screenshot({ path: '/tmp/etsis-curriculum-history-phone.png' });
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Published requirement versions', exact: true })).toBeVisible();
    await expect(trigger).toBeFocused();
    expect(calls.some(path => path.includes(`/history-checks/${kind}/`) && path.endsWith('/run/'))).toBe(true);
    expect(f.calls.some(call => /\/(save|publish|review|assign)\/$/.test(call.path))).toBe(false);
    expect(f.errors).toEqual([]);
});
test("independent course group uses cards, checkboxes, requirement types and reviewed publication", async ({
    page,
}) => {
    const f = await fixture(page);
    await workspaceTool(page, "Course group library");
    await page.getByRole("button", { name: "Create course group", exact: true }).click();
    await page.getByLabel("Course group name", { exact: true }).fill("Shared core <b>fictional</b>");
    await page.getByRole("button", { name: "Create group draft", exact: true }).click();
    await page.getByLabel("Group required credits", { exact: true }).fill("3");
    await page.getByRole("button", { name: "Add requirement", exact: true }).click();
    await page.locator(".audit-source-card > summary").filter({ hasText: "MATH.101" }).click();
    await page.getByRole("checkbox", { name: /Version 1 · MATH.101/ }).check();
    await page.getByRole("button", { name: "Add checked courses", exact: true }).click();
    await expect(page.locator(".audit-canvas")).toContainText("MATH.101 · Algebra");
    await page.getByRole("button", { name: "Choose a number", exact: true }).click();
    await page.getByLabel("Requirement 1 number of courses", { exact: true }).fill("1");
    await page.getByRole("button", { name: "Eligible courses", exact: true }).click();
    await expect(page.getByRole("button", { name: "Eligible courses", exact: true })).toHaveAttribute(
        "aria-pressed",
        "true",
    );
    await page.getByRole("button", { name: "Add requirement", exact: true }).click();
    const move = page.getByRole("button", { name: "Move requirement 2 up", exact: true });
    await move.focus();
    await page.keyboard.press("Enter");
    await expect(move).toBeFocused();
    await page.getByRole("button", { name: "Remove requirement 1", exact: true }).click();
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole("button", { name: "Save & review publication", exact: true }).click();
    await page.getByLabel("Reason for publication", { exact: true }).fill("Fictional shared block approval");
    await page.getByRole("button", { name: "Prepare publication", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("Eligible courses");
    await expect(page.getByRole("dialog")).toContainText("Shared core <b>fictional</b>");
    expect(f.calls.some((c) => c.path.endsWith("/publish/"))).toBe(false);
    await accessible(page);
    await page.getByRole("button", { name: "Publish reviewed version", exact: true }).click();
    await page.getByRole("button", { name: "Inspect version 1", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("MATH.101 · Algebra");
    const create = f.calls.find((c) => c.path === "/sis/course-groups/create/");
    expect(create.body.definition).not.toHaveProperty("program_id");
    const save = f.calls.find((c) => c.path.includes("/course-groups/") && c.path.endsWith("/save/"));
    expect(save).toMatchObject({
        body: {
            definition: {
                min_credits_milli: 3000,
                courses: [{ course_id: f.course, version_id: f.courseVersion }],
                rules: [{ mode: "pool", minimum_courses: 0 }],
            },
        },
        csrf: "fictional-test-token",
    });
    expect(f.errors).toEqual([]);
});
test("credit-list cards retain fractional thresholds through save, reopen and publication", async ({
    page,
}) => {
    const f = await fixture(page);
    await workspaceTool(page, "Course group library");
    await page.getByRole("button", { name: "Build General education", exact: true }).click();
    await page.getByRole("button", { name: "Take credits", exact: true }).click();
    await page.getByLabel("Requirement 1 credits from this list", { exact: true }).fill("3.125");
    await page.getByRole("button", { name: "Save group draft", exact: true }).click();
    await expect(page.locator(".audit-status")).toContainText("Course group draft saved.");
    const save = f.calls.find((c) => c.path.includes("/course-groups/") && c.path.endsWith("/save/"));
    expect(save.body.definition.rules[0]).toMatchObject({
        mode: "credits",
        minimum_courses: 0,
        minimum_credits_milli: 3125,
    });
    await page.getByRole("button", { name: "Close builder", exact: true }).click();
    await workspaceTool(page, "Course group library");
    await page.getByRole("button", { name: "Build General education", exact: true }).click();
    await expect(page.getByLabel("Requirement 1 credits from this list", { exact: true })).toHaveValue(
        "3.125",
    );
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole("button", { name: "Save & review publication", exact: true }).click();
    await page
        .getByLabel("Reason for publication", { exact: true })
        .fill("Fictional credit-list requirement approval");
    await page.getByRole("button", { name: "Prepare publication", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("Take 3.125 credits from this list");
    await page.getByRole("button", { name: "Publish reviewed version", exact: true }).click();
    await page.getByRole("button", { name: "Inspect version 2", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("Take 3.125 credits from this list");
    expect(f.errors).toEqual([]);
});
test("degree composer selects pinned blocks, keeps unsaved fields while editing the library and publishes", async ({
    page,
}, testInfo) => {
    const f = await fixture(page, { linkedProgram: true });
    await openDegree(page);
    await page.getByRole("button", { name: "Set up an academic year", exact: true }).click();
    // The academic-year read starts after the click returns; wait for the request rather than its timing.
    const yearReads = () => f.calls.filter((c) => c.path === "/sis/academic-years/");
    await expect.poll(() => yearReads()[0]?.body).toEqual({});
    await page.getByLabel("Academic year search", { exact: true }).fill("  2027  ");
    await page.getByRole("dialog").getByRole("button", { name: "Search", exact: true }).click();
    await expect.poll(() => yearReads().at(-1)?.body).toEqual({ search: "2027" });
    await page.getByLabel("Academic year search", { exact: true }).fill("  ");
    await page.getByRole("dialog").getByRole("button", { name: "Search", exact: true }).click();
    await page.getByRole("button", { name: "Use 2027-2028", exact: true }).click();
    await page
        .getByLabel("Requirement title", { exact: true })
        .fill("B.S. Computing <script>fictional()</script>");
    await page.getByLabel("Total earned credits required", { exact: true }).fill("120");
    await page.getByLabel("Institutional resident credits required", { exact: true }).fill("30");
    await page.getByLabel("Final credits that must be institutional (optional)", { exact: true }).fill("24");
    await page.getByLabel("Highest earned award per course", { exact: true }).check();
    await page.getByLabel("All eligible graded attempts", { exact: true }).check();
    await page.getByLabel("Exclude transfer awards", { exact: true }).check();
    await attachGroup(page);
    await page.getByRole("button", { name: "Edit block 1 in library", exact: true }).click();
    await page.getByLabel("Course group name", { exact: true }).fill("Changed working group");
    await page.getByRole("button", { name: "Save group draft", exact: true }).click();
    await expect(page.locator(".audit-status")).toContainText("Course group draft saved.");
    await page.getByRole("button", { name: "Return to degree draft", exact: true }).click();
    await expect(page.getByLabel("Requirement title", { exact: true })).toHaveValue(
        "B.S. Computing <script>fictional()</script>",
    );
    await expect(page.locator(".audit-canvas")).toContainText("General education");
    await expect(page.locator(".audit-canvas")).not.toContainText("Changed working group");
    await page.screenshot({ path: testInfo.outputPath("degree-builder.png") });
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole("button", { name: "Save & review publication", exact: true }).click();
    await page.getByLabel("Reason for publication", { exact: true }).fill("Fictional degree approval");
    await page.getByRole("button", { name: "Prepare publication", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("120 total credits");
    await expect(page.getByRole("dialog")).toContainText("final 24 credits earned here");
    await expect(page.getByRole("dialog")).toContainText("Linked program: BSCS — Published Computer Science");
    await expect(page.getByRole("dialog")).toContainText("General education");
    await accessible(page);
    await page.getByRole("button", { name: "Publish reviewed version", exact: true }).click();
    await page.getByRole("button", { name: "Inspect version 1", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("MATH.101 · Algebra");
    const save = f.calls.find((c) => c.path === `/sis/degree-audits/${f.template}/save/`);
    expect(save).toMatchObject({
        body: {
            definition: {
                groups: [{ group_id: f.group, version_id: f.groupVersion }],
                min_credits_milli: 120000,
                min_final_resident_milli: 24000,
            },
        },
        csrf: "fictional-test-token",
    });
    expect(save.body.definition).not.toHaveProperty("courses");
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    await page.keyboard.press("Escape");
    await expect(page.getByRole("dialog")).toHaveCount(0);
    expect(
        await page.evaluate(
            () =>
                document.activeElement !== document.body &&
                document.activeElement.getClientRects().length > 0,
        ),
    ).toBe(true);
});
test("dragging published blocks and courses has the same result as keyboard selection", async ({ page }) => {
    // Keep both native drag endpoints visible; the expanded rule editor exceeds a short viewport.
    await page.setViewportSize({ width: 1440, height: 2200 });
    const f = await fixture(page, { existing: true });
    await openDegree(page, true);
    await page.getByRole("button", { name: "Remove block 1", exact: true }).click();
    await page.locator(".audit-source-card > summary").click();
    await page.locator(".audit-version-card").dragTo(page.locator(".audit-panel").nth(1));
    await expect(page.locator(".audit-canvas")).toContainText("General education");
    await page.getByRole("button", { name: "Edit block 1 in library", exact: true }).click();
    await page.getByRole("button", { name: "Add requirement", exact: true }).click();
    await page.locator(".audit-source-card > summary").click();
    // Use the visible card header; the entire card can extend beyond the dialog viewport.
    await page.locator(".audit-version-card").dragTo(page.getByRole("button", { name: "Select requirement 2", exact: true }),
        { sourcePosition: { x: 8, y: 8 }, targetPosition: { x: 8, y: 8 } });
    await expect(page.locator(".audit-rule-card").nth(1)).toContainText("MATH.101 · Algebra");
    await expect(page.locator(".audit-rule-card").nth(1)).not.toContainText("null");
    await page.getByRole("button", { name: "Save group draft", exact: true }).click();
    expect(f.calls.filter((c) => c.path.endsWith("/save/")).at(-1).body.definition.rules).toHaveLength(2);
    expect(f.errors).toEqual([]);
});
test("legacy inline draft conversion is explicit and publication errors stay in the builder", async ({
    page,
}) => {
    const f = await fixture(page, { existing: true, legacy: true });
    await openDegree(page, true);
    await expect(page.getByRole("dialog")).toContainText("this step publishes nothing");
    await expect(page.getByRole("dialog")).toContainText(
        "Completed courses across requirement groups: Not recorded",
    );
    await expect(page.getByRole("group", { name: "Group planning summary", exact: true })).toContainText(
        "1 distinct course · 3 catalog credits",
    );
    expect(f.calls.some((c) => c.path.endsWith("/reuse-groups/"))).toBe(false);
    await page.getByRole("button", { name: "Move draft groups into the library", exact: true }).click();
    await expect(page.locator(".audit-canvas")).toContainText("Working group draft");
    await page.getByRole("button", { name: "Save & review publication", exact: true }).click();
    await page.getByLabel("Reason for publication", { exact: true }).fill("Fictional test");
    await page.getByRole("button", { name: "Prepare publication", exact: true }).click();
    await expect(page.getByRole("dialog").getByRole("alert")).toContainText(
        "Choose published groups and institutional policies",
    );
    await expect(page.getByLabel("Reason for publication", { exact: true })).toHaveValue("Fictional test");
    expect(f.calls.some((c) => c.path.endsWith("/publish/"))).toBe(false);
    expect(f.errors).toEqual([]);
});

test("selected published requirements clone to another year with the same block references", async ({
    page,
}) => {
    const f = await fixture(page, { existing: true });
    await openDegree(page, true);
    await page.getByLabel("Highest earned award per course", { exact: true }).check();
    await page.getByLabel("All eligible graded attempts", { exact: true }).check();
    await page.getByLabel("Exclude transfer awards", { exact: true }).check();
    await page.getByRole("button", { name: "Save & review publication", exact: true }).click();
    await page.getByLabel("Reason for publication", { exact: true }).fill("Fictional clone source");
    await page.getByRole("button", { name: "Prepare publication", exact: true }).click();
    await page.getByRole("button", { name: "Publish reviewed version", exact: true }).click();
    await page.getByRole("button", { name: "Clone version 1 to another academic year", exact: true }).click();
    expect(f.calls.filter((c) => c.path === "/sis/academic-years/").at(-1).body).toEqual({});
    await page.getByRole("button", { name: "Use 2028-2029", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("2028-2029 · Computing");
    await expect(page.locator(".audit-canvas")).toContainText("Pinned version 1");
    expect(f.calls.find((c) => c.path.endsWith("/clone/"))).toMatchObject({
        body: { version_id: id(15), program_id: f.program, academic_year_id: id(8) },
        csrf: "fictional-test-token",
    });
    expect(f.calls.filter((c) => c.path.endsWith("/publish/"))).toHaveLength(1);
    expect(f.errors).toEqual([]);
    await accessible(page);
});

test("course version replacement is reviewed across the working group without changing publications", async ({
    page,
}) => {
    const f = await fixture(page, { newCourseVersion: true });
    await workspaceTool(page, "Course group library");
    await page.getByRole("button", { name: "Build General education", exact: true }).click();
    const planning = page.getByRole("group", { name: "Group planning summary", exact: true });
    await expect(planning).toContainText("3 catalog credits");
    await page.getByLabel("Course group name", { exact: true }).fill("Unsaved new name");
    await page.locator(".audit-source-card > summary").click();
    await page.getByRole("checkbox", { name: /Version 2 · MATH.101/ }).check();
    await page.getByRole("button", { name: "Add checked courses", exact: true }).click();
    await expect(
        page.getByRole("group", { name: "Review course version changes", exact: true }),
    ).toContainText("3 → 4 credits. Used in requirements 1.");
    expect(f.calls.some((c) => c.path.endsWith("/save/") || c.path.endsWith("/publish/"))).toBe(false);
    await expect(planning).toContainText("3 catalog credits");
    await accessible(page);
    await page.getByRole("button", { name: "Adopt selected course versions", exact: true }).click();
    await expect(planning).toContainText("4 catalog credits");
    await expect(page.locator(".audit-canvas")).toContainText("MATH.101 · Advanced Algebra");
    await expect(page.getByLabel("Course group name", { exact: true })).toHaveValue("Unsaved new name");
    await page.getByRole("button", { name: "Save group draft", exact: true }).click();
    expect(f.calls.find((c) => c.path.endsWith("/save/"))).toMatchObject({
        body: { definition: { courses: [{ course_id: f.course, version_id: id(16) }] } },
    });
    expect(f.groups.get(f.group).versions[0].definition.courses[0].version_id).toBe(f.courseVersion);
    expect(f.errors).toEqual([]);
    await accessible(page);
});

test("group quantity switches between credits and course count with an individual grade-point floor", async ({
    page,
}) => {
    const f = await fixture(page);
    await workspaceTool(page, "Course group library");
    await page.getByRole("button", { name: "Build General education", exact: true }).click();
    await page.getByRole("button", { name: "Require courses", exact: true }).click();
    await page.getByLabel("Number of courses required", { exact: true }).fill("1");
    await page.getByLabel("Minimum grade points for each course (optional)", { exact: true }).fill("2");
    await expect(page.getByLabel("Group required credits", { exact: true })).toBeHidden();
    await expect(page.getByLabel("Group minimum GPA (optional)", { exact: true })).toHaveCount(0);
    await page.getByRole("button", { name: "Save group draft", exact: true }).click();
    const save = f.calls.find((c) => c.path.includes("/course-groups/") && c.path.endsWith("/save/"));
    expect(save.body.definition).toMatchObject({
        requirement_type: "courses",
        min_courses: 1,
        min_credits_milli: 0,
        min_course_grade_points_milli: 2000,
    });
    expect(save.body.definition).not.toHaveProperty("min_gpa_milli");
    await page.getByRole("button", { name: "Requirements preview", exact: true }).click();
    await expect(page.locator("dialog.degree-audit-studio")).toContainText("1 course");
    await expect(page.locator("dialog.degree-audit-studio")).toContainText(
        "at least 2 out of 4.0 grade points",
    );
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test("a group GPA minimum is a separate optional rule bounded by the grading scale", async ({ page }) => {
    const f = await fixture(page);
    await workspaceTool(page, "Course group library");
    await page.getByRole("button", { name: "Build General education", exact: true }).click();
    const average = page.getByLabel("Minimum average GPA for courses applied to this group (optional)", { exact: true });
    await expect(average).toHaveValue("");
    await expect(average).toHaveAttribute("max", "4");
    await average.fill("4.5");
    await page.getByRole("button", { name: "Save group draft", exact: true }).click();
    await expect(page.locator("dialog [role=alert]")).toContainText("no higher than the grading scale maximum");
    expect(f.calls.some((c) => c.path.endsWith("/save/"))).toBe(false);
    await average.fill("2.5");
    await page.getByRole("button", { name: "Save group draft", exact: true }).click();
    const definition = f.calls.find((c) => c.path.endsWith("/save/")).body.definition;
    expect(definition.min_gpa_milli).toBe(2500);
    expect(definition.min_course_grade_points_milli).toBeNull();
    await page.getByRole("button", { name: "Requirements preview", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText(
        "The courses applied to this group must average at least 2.500 out of 4.0 GPA, weighted by attempted credits.",
    );
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test("credit limits and required course sequences are optional group rules saved only when set", async ({ page }) => {
    const f = await fixture(page, { secondCourse: true });
    await workspaceTool(page, "Course group library");
    await page.getByRole("button", { name: "Build General education", exact: true }).click();
    const passFail = page.getByLabel("Most pass/fail credits that count (optional)", { exact: true });
    const transfer = page.getByLabel("Most transfer credits that count (optional)", { exact: true });
    await expect(passFail).toHaveValue("");
    await expect(page.getByText("No required course sequences.", { exact: true })).toBeVisible();
    await passFail.fill("3");
    await transfer.fill("0");
    // Keyboard only: choose both courses, allow the same term, and add the sequence.
    await page.getByLabel("Complete first", { exact: true }).focus();
    await page.getByLabel("Complete first", { exact: true }).selectOption({ label: "MATH.101 · Algebra" });
    await page.getByLabel("Before this course counts", { exact: true }).selectOption({ label: "PHYS.201 · Physics <b>fictional</b>" });
    await page.getByLabel("Also allow both in the same term", { exact: true }).focus();
    await page.keyboard.press("Space");
    const add = page.getByRole("button", { name: "Add course sequence", exact: true });
    await add.focus();
    await page.keyboard.press("Enter");
    const listed = page.getByText("MATH.101 · Algebra before PHYS.201 · Physics <b>fictional</b>, or in the same term.");
    await expect(listed).toBeVisible();
    await add.click();
    await expect(page.locator("dialog [role=alert]")).toContainText("That course sequence is already listed.");
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole("button", { name: "Save group draft", exact: true }).click();
    let definition = f.calls.filter((c) => c.path.endsWith("/save/")).at(-1).body.definition;
    expect(definition).toMatchObject({
        max_pass_fail_credits_milli: 3000,
        max_transfer_credits_milli: 0,
        sequences: [{ first_course_id: f.course, then_course_id: id(18), same_term: true }],
    });
    expect(definition.sequences[0].id).toMatch(/^[0-9A-Z]{26}$/);
    await page.getByRole("button", { name: "Requirements preview", exact: true }).click();
    await expect(page.locator("dialog.degree-audit-studio")).toContainText("At most 3 pass/fail credits count toward this group.");
    await expect(page.locator("dialog.degree-audit-studio")).toContainText("Required order: MATH.101 · Algebra before PHYS.201");
    await page.getByRole("button", { name: "Back to builder", exact: true }).click();
    await page.getByRole("button", { name: "Remove sequence MATH.101 · Algebra before PHYS.201 · Physics <b>fictional</b>", exact: true }).click();
    await expect(page.getByLabel("Complete first", { exact: true })).toBeFocused();
    await passFail.fill("");
    await transfer.fill("");
    await page.getByRole("button", { name: "Save group draft", exact: true }).click();
    definition = f.calls.filter((c) => c.path.endsWith("/save/")).at(-1).body.definition;
    for (const key of ["max_pass_fail_credits_milli", "max_transfer_credits_milli", "sequences"]) {
        expect(definition).not.toHaveProperty(key);
    }
    // A course-count group has no credit limits to set.
    await page.getByRole("button", { name: "Require courses", exact: true }).click();
    await expect(passFail).toBeHidden();
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test("automatic grade scale uses configured maximum and leaves the minimum to the institution", async ({
    page,
}) => {
    const f = await fixture(page, { maximumPoints: 5000 });
    await workspaceTool(page, "Course group library");
    await page.getByRole("button", { name: "Build General education", exact: true }).click();
    await expect(page.getByLabel("Maximum grade points", { exact: true })).toContainText(
        "Out of 5.0 grade points · From grade definitions",
    );
    const minimum = page.getByLabel("Minimum grade points for each course (optional)", { exact: true });
    await expect(minimum).toHaveValue("");
    await expect(minimum).toHaveAttribute("max", "5");
    await minimum.fill("5.1");
    await page.getByRole("button", { name: "Save group draft", exact: true }).click();
    await expect(page.locator("dialog [role=alert]")).toContainText("cannot exceed");
    expect(f.calls.some((c) => c.path.endsWith("/save/"))).toBe(false);
    await minimum.fill("3.5");
    await page.getByRole("button", { name: "Save group draft", exact: true }).click();
    expect(f.calls.find((c) => c.path.endsWith("/save/")).body.definition).toMatchObject({
        min_course_grade_points_milli: 3500,
        max_course_grade_points_milli: 5000,
    });
    await page.getByRole("button", { name: "Requirements preview", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("at least 3.5 out of 5.0 grade points");
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test("earlier average group GPA is never copied into a per-course grade-point threshold", async ({
    page,
}) => {
    const f = await fixture(page, { legacyGroup: true });
    await workspaceTool(page, "Course group library");
    await page.getByRole("button", { name: "Build General education", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("Earlier average group GPA: 2");
    await page.getByRole("button", { name: "Use credit/course settings", exact: true }).click();
    await expect(
        page.getByLabel("Minimum grade points for each course (optional)", { exact: true }),
    ).toHaveValue("");
    await expect(page.getByLabel("Maximum grade points", { exact: true })).toContainText(
        "Out of 4.0 grade points · Default until grade definitions are configured",
    );
    await page.getByRole("button", { name: "Save group draft", exact: true }).click();
    const definition = f.calls.find((c) => c.path.endsWith("/save/")).body.definition;
    expect(definition).toMatchObject({
        requirement_type: "credits",
        min_course_grade_points_milli: null,
        max_course_grade_points_milli: 4000,
    });
    expect(definition).not.toHaveProperty("min_gpa_milli");
    expect(f.groups.get(f.group).versions[0].definition.min_gpa_milli).toBe(2000);
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test("global scale editor distinguishes score percentages from GPA points and explicitly approves", async ({
    page,
}) => {
    const f = await fixture(page);
    await workspaceTool(page, "Grading scales");
    await page.getByRole("button", { name: "Add grade", exact: true }).click();
    await page.getByLabel("Grade", { exact: true }).fill("A+");
    await page.getByLabel("Minimum score (%)", { exact: true }).fill("97");
    await page.getByLabel("Maximum score (%)", { exact: true }).fill("100");
    await page.getByLabel("Grade points", { exact: true }).fill("4");
    await page.getByLabel("Earns course credit", { exact: true }).check();
    await page.getByLabel("Count in GPA", { exact: true }).check();
    await page
        .getByLabel("Reason for grading scale change", { exact: true })
        .fill("Fictional institutional scale");
    await page.getByRole("button", { name: "Review grading scale", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("A+: 97–100% · 4 grade points");
    expect(f.calls.some((c) => c.path.endsWith("grading-scales/global/commit/"))).toBe(false);
    await page.getByRole("button", { name: "Change scale review", exact: true }).click();
    await expect(page.getByLabel("Minimum score (%)", { exact: true })).toHaveValue("97");
    await expect(page.getByLabel("Reason for grading scale change", { exact: true })).toHaveValue(
        "Fictional institutional scale",
    );
    await page.setViewportSize({ width: 390, height: 844 });
    await accessible(page);
    await page.getByRole("button", { name: "Review grading scale", exact: true }).click();
    await page.getByRole("button", { name: "Approve reviewed grading scale", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("Draft maximum: 4.0 grade points.");
    expect(
        f.calls.find((c) => c.path.endsWith("grading-scales/global/review/")).body.definition.grades[0],
    ).toEqual({
        code: "A+",
        min_score_milli: 97000,
        max_score_milli: 100000,
        points_milli: 4000,
        passes: true,
        counts_gpa: true,
    });
    expect(f.calls.filter((c) => c.path.endsWith("grading-scales/global/commit/"))).toHaveLength(1);
    expect(f.errors).toEqual([]);
    await accessible(page);
});

test("program scale explicitly switches from global inheritance to an independent override", async ({
    page,
}) => {
    const f = await fixture(page, { existing: true });
    await openDegree(page, true);
    await page.getByRole("button", { name: "Program grading scale", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("Using the institution’s global scale.");
    await page.getByRole("button", { name: "Create program override", exact: true }).click();
    await page.getByRole("button", { name: "Add grade", exact: true }).click();
    await page.getByLabel("Grade", { exact: true }).fill("A+");
    await page.getByLabel("Minimum score (%)", { exact: true }).fill("97");
    await page.getByLabel("Maximum score (%)", { exact: true }).fill("100");
    await page.getByLabel("Grade points", { exact: true }).fill("5");
    await page.getByLabel("Earns course credit", { exact: true }).check();
    await page
        .getByLabel("Reason for grading scale change", { exact: true })
        .fill("Fictional graduate policy");
    await page.getByRole("button", { name: "Review grading scale", exact: true }).click();
    await page.getByRole("button", { name: "Approve reviewed grading scale", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("Draft maximum: 5.0 grade points.");
    expect(f.calls.filter((c) => c.path.endsWith("grading-scales/global/commit/"))).toHaveLength(0);
    await page.getByRole("button", { name: "Use global scale", exact: true }).click();
    await page
        .getByLabel("Reason for grading scale change", { exact: true })
        .fill("Fictional restore global policy");
    await page.getByRole("button", { name: "Review grading scale", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("Restore this program’s use of the global scale.");
    await page.getByRole("button", { name: "Approve reviewed grading scale", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("Using the institution’s global scale.");
    expect(
        f.calls.filter((c) => c.path.endsWith(`/programs/${f.program}/grading-scale/commit/`)),
    ).toHaveLength(2);
    expect(f.errors).toEqual([]);
    await accessible(page);
});

test("a reusable group can use a program grading context without becoming program-owned", async ({
    page,
}) => {
    const f = await fixture(page, { programMaximum: 5000 });
    await workspaceTool(page, "Course group library");
    await page.getByRole("button", { name: "Build General education", exact: true }).click();
    await page.getByRole("button", { name: "Choose grading context", exact: true }).click();
    await page.getByRole("button", { name: "Use BSCS grading context", exact: true }).click();
    await expect(page.getByLabel("Maximum grade points", { exact: true })).toContainText(
        "Out of 5.0 grade points · Program grading scale",
    );
    await page.getByLabel("Minimum grade points for each course (optional)", { exact: true }).fill("4.5");
    await page.getByRole("button", { name: "Save group draft", exact: true }).click();
    expect(f.calls.find((c) => c.path.endsWith("/save/")).body.definition).toMatchObject({
        grade_scale_program_id: f.program,
        max_course_grade_points_milli: 5000,
        min_course_grade_points_milli: 4500,
    });
    expect(f.calls.find((c) => c.path.endsWith("/save/")).body).not.toHaveProperty("program_id");
    expect(f.errors).toEqual([]);
    await accessible(page);
});

test("degree preview exposes the resolved program scale with its separate score range and GPA points", async ({
    page,
}) => {
    const f = await fixture(page, { existing: true, programMaximum: 5000 });
    await openDegree(page, true);
    await page.getByRole("button", { name: "Requirements preview", exact: true }).click();
    await page.getByText("Program grading scale · Maximum 5.0 grade points", { exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("A+: 97–100% · 5 grade points · Counts in GPA");
    expect(f.calls.some((c) => c.path.endsWith("/publish/"))).toBe(false);
    expect(f.errors).toEqual([]);
    await accessible(page);
});

test("expired degree publication can be refreshed with its reason and exact definition intact", async ({
    page,
}) => {
    const f = await fixture(page, { existing: true, expiredReview: true });
    await openDegree(page, true);
    await page.getByLabel("Highest earned award per course", { exact: true }).check();
    await page.getByLabel("All eligible graded attempts", { exact: true }).check();
    await page.getByLabel("Exclude transfer awards", { exact: true }).check();
    await page.getByRole("button", { name: "Save & review publication", exact: true }).click();
    await page.getByLabel("Reason for publication", { exact: true }).fill("Fictional renewed approval");
    await page.getByRole("button", { name: "Prepare publication", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("Confirm within 20 minutes");
    await page.getByRole("button", { name: "Publish reviewed version", exact: true }).click();
    const alert = page.getByRole("dialog").getByRole("alert");
    await expect(alert).toContainText("publication review expired");
    await expect(alert).toBeFocused();
    await page.getByRole("button", { name: "Refresh publication review", exact: true }).click();
    await expect(
        page.getByRole("heading", { name: "Confirm reviewed publication", exact: true }),
    ).toBeVisible();
    await expect(page.getByRole("dialog")).toContainText("Fictional renewed approval");
    await expect(page.getByRole("dialog")).toContainText("General education");
    const reviews = f.calls.filter((c) => c.path.endsWith(`/degree-audits/${f.template}/review/`));
    expect(reviews).toHaveLength(2);
    expect(reviews.map((c) => c.body)).toEqual([
        { reason: "Fictional renewed approval" },
        { reason: "Fictional renewed approval" },
    ]);
    expect(f.calls.filter((c) => c.path.endsWith(`/degree-audits/${f.template}/save/`))).toHaveLength(1);
    await accessible(page);
    await page.getByRole("button", { name: "Publish reviewed version", exact: true }).click();
    await expect(
        page.getByRole("heading", { name: "Published requirement versions", exact: true }),
    ).toBeVisible();
    expect(f.errors).toEqual([]);
});

test("expired course group review refreshes without saving or publishing until confirmed", async ({
    page,
}) => {
    const f = await fixture(page, { expiredGroupReview: true });
    await workspaceTool(page, "Course group library");
    await page.getByRole("button", { name: "Build General education", exact: true }).click();
    await page.getByRole("button", { name: "Save & review publication", exact: true }).click();
    await page.getByLabel("Reason for publication", { exact: true }).fill("Fictional renewed group approval");
    await page.getByRole("button", { name: "Prepare publication", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("Confirm within 20 minutes");
    await page.getByRole("button", { name: "Publish reviewed version", exact: true }).click();
    const alert = page.getByRole("dialog").getByRole("alert");
    await expect(alert).toContainText("group publication review expired");
    await expect(alert).toBeFocused();
    f.groups.get(f.group).definition.name = "Fictional shared core after staff review";
    await page.getByRole("button", { name: "Refresh publication review", exact: true }).click();
    await expect(
        page.getByRole("heading", { name: "Confirm reviewed publication", exact: true }),
    ).toBeVisible();
    await expect(page.getByRole("dialog")).toContainText("Fictional renewed group approval");
    await expect(page.getByRole("dialog")).toContainText("Fictional shared core after staff review");
    await expect(page.getByRole("dialog")).toContainText("MATH.101 · Algebra");
    const reviews = f.calls.filter((c) => c.path === `/sis/course-groups/${f.group}/review/`);
    expect(reviews).toHaveLength(2);
    expect(reviews.map((c) => c.body)).toEqual([
        { reason: "Fictional renewed group approval" },
        { reason: "Fictional renewed group approval" },
    ]);
    expect(f.calls.filter((c) => c.path === `/sis/course-groups/${f.group}/save/`)).toHaveLength(1);
    expect(f.groups.get(f.group).versions).toHaveLength(1);
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole("button", { name: "Publish reviewed version", exact: true }).click();
    await expect(
        page.getByRole("heading", { name: "Published requirement versions", exact: true }),
    ).toBeVisible();
    expect(f.groups.get(f.group).versions).toHaveLength(2);
    expect(f.errors).toEqual([]);
});

test("group planning updates quantities and counts a shared course once without background writes", async ({
    page,
}) => {
    const f = await fixture(page);
    await workspaceTool(page, "Course group library");
    await page.getByRole("button", { name: "Build General education", exact: true }).click();
    const plan = page.getByRole("group", { name: "Group planning summary", exact: true });
    await expect(plan).toContainText("1 distinct course · 3 catalog credits · 1 requirement card");
    const credits = page.getByLabel("Group required credits", { exact: true });
    await credits.fill("4.5");
    await expect(plan).toContainText("required credits exceed the catalog credits");
    await expect(credits).toBeFocused();
    await credits.fill("");
    await expect(plan).toContainText("Enter a valid required total");
    await credits.fill("3");
    await expect(plan).not.toContainText("required credits exceed");
    await page.getByRole("button", { name: "Require courses", exact: true }).click();
    await page.getByLabel("Number of courses required", { exact: true }).fill("2");
    await expect(plan).toContainText("required course count exceeds");
    await page.getByLabel("Number of courses required", { exact: true }).fill("1");
    await expect(plan).not.toContainText("required course count exceeds");
    await page.getByRole("button", { name: "Add requirement", exact: true }).click();
    await page.locator(".audit-source-card > summary").click();
    await page.getByRole("checkbox", { name: /Version 1 · MATH.101/ }).check();
    await page.getByRole("button", { name: "Add checked courses", exact: true }).click();
    await expect(plan).toContainText("1 distinct course · 3 catalog credits · 2 requirement cards");
    await page.getByRole("button", { name: "Remove MATH.101 from requirement 1", exact: true }).click();
    await expect(plan).toContainText("1 distinct course · 3 catalog credits");
    await page.getByRole("button", { name: "Remove MATH.101 from requirement 2", exact: true }).click();
    await expect(plan).toContainText("0 distinct courses · 0 catalog credits");
    await expect(plan).toContainText("Add published courses to plan this group");
    expect(f.calls.some((call) => /\/(save|review|publish)\/$/.test(call.path))).toBe(false);
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(f.errors).toEqual([]);
});

test("course sharing defaults to one group and its chosen publication policy remains visible", async ({
    page,
}) => {
    const f = await fixture(page, { existing: true });
    await openDegree(page, true);
    await expect(page.getByLabel("Apply a completed course to one group", { exact: true })).toBeChecked();
    await page.getByLabel("Allow a completed course in multiple groups", { exact: true }).check();
    await page.getByLabel("Highest earned award per course", { exact: true }).check();
    await page.getByLabel("All eligible graded attempts", { exact: true }).check();
    await page.getByLabel("Exclude transfer awards", { exact: true }).check();
    await page.getByRole("button", { name: "Save & review publication", exact: true }).click();
    await page
        .getByLabel("Reason for publication", { exact: true })
        .fill("Fictional shared-course policy approval");
    await page.getByRole("button", { name: "Prepare publication", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText(
        "Completed courses across requirement groups: Allow a completed course in multiple groups",
    );
    await accessible(page);
    await page.getByRole("button", { name: "Publish reviewed version", exact: true }).click();
    await page.getByRole("button", { name: "Inspect version 1", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText(
        "Completed courses across requirement groups: Allow a completed course in multiple groups",
    );
    const saved = f.calls.find((call) => call.path === `/sis/degree-audits/${f.template}/save/`);
    expect(saved.body.definition.policies.group_reuse).toBe("multiple_groups");
    expect(saved.csrf).toBe("fictional-test-token");
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(f.errors).toEqual([]);
});

test("grading range conflicts open and describe the affected boundary without losing the scale", async ({
    page,
}) => {
    const f = await fixture(page, { rejectScaleOverlap: true });
    await workspaceTool(page, "Grading scales");
    await page.getByRole("button", { name: "Add grade", exact: true }).click();
    await page.getByLabel("Grade", { exact: true }).fill("D");
    await page.getByLabel("Minimum score (%)", { exact: true }).fill("65");
    await page.getByLabel("Maximum score (%)", { exact: true }).fill("66");
    await page.getByLabel("Grade points", { exact: true }).fill("1");
    await page.getByLabel("Earns course credit", { exact: true }).check();
    await page.getByRole("button", { name: "Add grade", exact: true }).click();
    await page.getByLabel("Grade", { exact: true }).fill("F");
    await page.getByLabel("Minimum score (%)", { exact: true }).fill("0");
    await page.getByLabel("Maximum score (%)", { exact: true }).fill("65");
    await page.getByLabel("Grade points", { exact: true }).fill("0");
    await page.getByLabel("Reason for grading scale change", { exact: true }).fill("Fictional initial scale");
    await page.getByRole("button", { name: "Edit grade D", exact: true }).click();
    await page.getByRole("button", { name: "Review grading scale", exact: true }).click();
    const alert = page.getByRole("dialog").getByRole("alert");
    await expect(alert).toContainText("F and D both include 65%");
    await expect(alert).toBeFocused();
    await expect(page.getByLabel("Grade", { exact: true })).toHaveValue("F");
    await expect(page.getByLabel("Maximum score (%)", { exact: true })).toHaveAttribute(
        "aria-invalid",
        "true",
    );
    await expect(page.getByLabel("Maximum score (%)", { exact: true })).toHaveAccessibleDescription(
        /both include 65%/,
    );
    await expect(page.getByLabel("Reason for grading scale change", { exact: true })).toHaveValue(
        "Fictional initial scale",
    );
    await page.getByRole("button", { name: "Edit grade D", exact: true }).click();
    await expect(page.getByLabel("Minimum score (%)", { exact: true })).toHaveAttribute(
        "aria-invalid",
        "true",
    );
    await expect(page.getByLabel("Minimum score (%)", { exact: true })).toHaveAccessibleDescription(
        /Grade D shares/,
    );
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    await page.getByRole("button", { name: "Edit grade F", exact: true }).click();
    await page.getByLabel("Maximum score (%)", { exact: true }).fill("64.999");
    await expect(page.getByLabel("Maximum score (%)", { exact: true })).not.toHaveAttribute(
        "aria-invalid",
        "true",
    );
    expect(f.calls.some((c) => c.path.endsWith("grading-scales/global/commit/"))).toBe(false);
    await page.getByRole("button", { name: "Review grading scale", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("F: 0–64.999%");
    await expect(page.getByRole("dialog")).toContainText("D: 65–66%");
    await page.getByRole("button", { name: "Approve reviewed grading scale", exact: true }).click();
    const reviews = f.calls.filter((c) => c.path.endsWith("grading-scales/global/review/"));
    expect(reviews).toHaveLength(2);
    expect(reviews[1].body.definition.grades).toEqual([
        {
            code: "D",
            min_score_milli: 65000,
            max_score_milli: 66000,
            points_milli: 1000,
            passes: true,
            counts_gpa: true,
        },
        {
            code: "F",
            min_score_milli: 0,
            max_score_milli: 64999,
            points_milli: 0,
            passes: false,
            counts_gpa: true,
        },
    ]);
    expect(reviews.every((c) => c.csrf === "fictional-test-token")).toBe(true);
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test("grading policy reason is visibly required and announced before sending a review", async ({ page }) => {
    const f = await fixture(page);
    await workspaceTool(page, "Grading scales");
    await expect(page.getByLabel("Reason for grading scale change", { exact: true })).toHaveAttribute(
        "required",
        "",
    );
    await page.getByRole("button", { name: "Review grading scale", exact: true }).click();
    await expect(page.getByRole("alert")).toContainText("Enter a reason");
    await expect(page.getByLabel("Reason for grading scale change", { exact: true })).toHaveAttribute(
        "aria-invalid",
        "true",
    );
    await expect(
        page.getByLabel("Reason for grading scale change", { exact: true }),
    ).toHaveAccessibleDescription(/Required.*Enter a reason/);
    expect(f.calls.some((c) => c.path.endsWith("grading-scales/global/review/"))).toBe(false);
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test("latest-attempt ordering is revealed only when needed and survives publication review", async ({
    page,
}) => {
    const f = await fixture(page, { existing: true });
    await openDegree(page, true);
    const ordering = page.getByRole("group", { name: "How latest attempts are ordered", exact: true });
    await expect(ordering).not.toBeVisible();
    await page.getByLabel("Latest eligible attempt per course", { exact: true }).check();
    await expect(ordering).toBeVisible();
    await expect(page.getByLabel("Academic term / instructional period", { exact: true })).toBeChecked();
    await page.getByLabel("Actual completion date", { exact: true }).check();
    await page.getByLabel("Highest eligible grade per course", { exact: true }).check();
    await expect(ordering).not.toBeVisible();
    await page.getByLabel("Latest eligible attempt per course", { exact: true }).check();
    await expect(page.getByLabel("Actual completion date", { exact: true })).toBeChecked();
    await page.getByLabel("Highest earned award per course", { exact: true }).check();
    await page.getByLabel("Exclude transfer awards", { exact: true }).check();
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    await page.getByRole("button", { name: "Save & review publication", exact: true }).click();
    await page
        .getByLabel("Reason for publication", { exact: true })
        .fill("Fictional repeat-order policy approval");
    await page.getByRole("button", { name: "Prepare publication", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText(
        "How latest attempts are ordered: Actual completion date",
    );
    await page.getByRole("button", { name: "Publish reviewed version", exact: true }).click();
    await page.getByRole("button", { name: "Inspect version 1", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText(
        "How latest attempts are ordered: Actual completion date",
    );
    const saved = f.calls.find((c) => c.path === `/sis/degree-audits/${f.template}/save/`);
    expect(saved.body.definition.policies.repeat_attempt_order).toBe("completion_date");
    expect(saved.csrf).toBe("fictional-test-token");
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test("opening an earlier draft never invents an ordering choice", async ({ page }) => {
    const f = await fixture(page, { existing: true, unknownOrdering: true });
    await openDegree(page, true);
    await page.getByLabel("Latest eligible attempt per course", { exact: true }).check();
    await expect(page.getByLabel("Academic term / instructional period", { exact: true })).not.toBeChecked();
    await expect(page.getByLabel("Actual completion date", { exact: true })).not.toBeChecked();
    await page.getByRole("button", { name: "Requirements preview", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("How latest attempts are ordered: Not recorded");
    expect(f.calls.some((c) => c.path.endsWith("/save/"))).toBe(false);
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test("a missing latest-attempt choice receives useful guidance instead of Invalid request", async ({
    page,
}) => {
    const f = await fixture(page, { existing: true, unknownOrdering: true });
    await openDegree(page, true);
    await page.getByLabel("Latest eligible attempt per course", { exact: true }).check();
    await page.getByLabel("Highest earned award per course", { exact: true }).check();
    await page.getByLabel("Exclude transfer awards", { exact: true }).check();
    await page.getByRole("button", { name: "Save & review publication", exact: true }).click();
    await page.getByLabel("Reason for publication", { exact: true }).fill("Fictional policy review");
    await page.getByRole("button", { name: "Prepare publication", exact: true }).click();
    await expect(page.getByRole("alert")).toContainText("Choose how to order repeated attempts");
    await expect(page.getByRole("alert")).not.toContainText("Invalid request");
    await expect(page.getByLabel("Reason for publication", { exact: true })).toHaveValue(
        "Fictional policy review",
    );
    expect(f.calls.some((c) => c.path.endsWith("/publish/"))).toBe(false);
    await accessible(page);
    expect(f.errors).toEqual([]);
});


test('degree assistance requires saved setup and fresh consent without changing requirements', async ({ page }) => {
    const f = await fixture(page, { existing: true });
    await openDegree(page, true);
    await page.getByRole('button', { name: 'Optional degree AI help', exact: true }).click();
    await page.getByText('Inspect saved degree facts to be sent', { exact: true }).click();
    await expect(page.locator('[data-degree-assistance] pre')).not.toContainText(f.groupVersion);
    await expect(page.locator('[data-degree-assistance] pre')).toContainText("degree_course_position");
    await expect(page.locator('[data-degree-assistance] pre')).toContainText("General education");
    await expect(page.locator('[data-degree-assistance] pre')).not.toContainText(f.course);
    await expect(page.locator('[data-degree-assistance]')).toContainText("exact selected group/course publications");
    const send = page.getByRole('button', { name: 'Suggest saved degree checks', exact: true });
    await send.click();
    expect(f.calls.filter(c => c.path.endsWith('/assistance/') && c.body)).toHaveLength(0);
    const consent = page.getByRole('checkbox', { name: /I agree to send the displayed saved degree setup/ });
    await consent.check();
    await send.click();
    await expect(page.getByText('Suggestions to review', { exact: true })).toBeVisible();
    await expect(consent).not.toBeChecked();
    expect(f.calls.filter(c => c.path.endsWith('/assistance/') && c.body)[0]).toMatchObject({ body: { consent: true, revision: 'a'.repeat(64) } });
    expect(f.calls.some(c => c.path.endsWith('/save/') || c.path.endsWith('/publish/'))).toBe(false);
    expect(await page.evaluate(() => window.degreeAiExecuted)).toBeUndefined();
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('unsaved degree edits cannot be submitted for assistance and failures preserve editing', async ({ page }) => {
    const f = await fixture(page, { existing: true, aiFailure: true });
    await openDegree(page, true);
    await page.getByLabel('Requirement title').fill('Unsaved title');
    await page.getByRole('button', { name: 'Optional degree AI help', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Suggest saved degree checks', exact: true })).toHaveCount(0);
    await page.getByLabel('Requirement title').fill('B.S. Computing');
    await page.getByRole('button', { name: 'Optional degree AI help', exact: true }).click();
    await page.getByRole('checkbox', { name: /I agree to send the displayed saved degree setup/ }).check();
    await page.getByRole('button', { name: 'Suggest saved degree checks', exact: true }).click();
    await expect(page.getByText('No suggestion was applied. Another request requires fresh consent.', { exact: true })).toBeVisible();
    await page.getByLabel('Requirement title').fill('Staff-edited title');
    expect(f.calls.some(c => c.path.endsWith('/save/') || c.path.endsWith('/publish/'))).toBe(false);
    expect(f.errors).toEqual([]);
});


test("group assistance shares consent workflow, exposes only selected facts and never saves or publishes", async ({ page }) => {
    const f = await fixture(page);
    await workspaceTool(page, "Course group library");
    await page.getByRole("button", {name:"Build General education",exact:true}).click();
    await page.getByRole("button", {name:"Optional group AI help",exact:true}).click();
    await expect(page.getByRole("heading",{name:"Saved group setup readiness",exact:true})).toBeFocused();
    await page.getByText("Inspect saved group facts to be sent",{exact:true}).click();
    await expect(page.locator("[data-group-assistance] pre")).toContainText("course_positions");
    await expect(page.locator("[data-group-assistance] pre")).not.toContainText(f.courseVersion);
    await page.getByRole("button",{name:"Suggest saved group checks",exact:true}).click();
    expect(f.calls.filter(c=>c.path.endsWith("/assistance/") && c.body)).toHaveLength(0);
    await page.getByRole("checkbox",{name:/I agree to send the displayed saved group setup/}).check();
    await page.getByRole("button",{name:"Suggest saved group checks",exact:true}).click();
    await expect(page.locator("[data-group-assistance]")).toContainText("Suggestions received.");
    await expect(page.getByRole("checkbox",{name:/I agree to send/})).not.toBeChecked();
    expect(f.calls.filter(c=>c.path.endsWith("/assistance/") && c.body)[0]).toMatchObject({csrf:"fictional-test-token",body:{consent:true,revision:"c".repeat(64)}});
    expect(f.calls.some(c=>c.path.endsWith("/save/") || c.path.endsWith("/publish/"))).toBe(false);
    expect(await page.evaluate(()=>window.groupAiExecuted)).toBeUndefined();
    expect(await page.locator("[data-group-assistance] script").count()).toBe(0);
    await page.setViewportSize({width:375,height:812}); await accessible(page);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test("group assistance blocks unsaved input and discards results after later edits", async ({ page }) => {
    const f = await fixture(page,{groupAiEdit:true});
    await workspaceTool(page, "Course group library");
    await page.getByRole("button",{name:"Build General education",exact:true}).click();
    await page.getByLabel("Course group name",{exact:true}).fill("Unsaved group edit");
    await page.getByRole("button",{name:"Optional group AI help",exact:true}).click();
    expect(f.calls.filter(c=>c.path.endsWith("/assistance/"))).toHaveLength(0);
    await page.getByLabel("Course group name",{exact:true}).fill("General education");
    await page.getByRole("button",{name:"Optional group AI help",exact:true}).click();
    await page.getByRole("checkbox",{name:/I agree to send/}).check();
    await page.getByRole("button",{name:"Suggest saved group checks",exact:true}).click();
    await expect(page.locator("[data-group-assistance]")).toContainText("Suggestions were discarded");
    await expect(page.getByLabel("Course group name",{exact:true})).toHaveValue("My later group edit");
    expect(f.calls.some(c=>c.path.endsWith("/save/") || c.path.endsWith("/publish/"))).toBe(false);
    expect(f.errors).toEqual([]);
});

test("disabled or failed group assistance leaves normal editing available", async ({ page }) => {
    for(const options of [{groupAiDisabled:true},{groupAiFailure:true}]) {
        const f = await fixture(page,options);
        await workspaceTool(page, "Course group library");
        await page.getByRole("button",{name:"Build General education",exact:true}).click();
        await page.getByRole("button",{name:"Optional group AI help",exact:true}).click();
        if(options.groupAiFailure) {
            await page.getByRole("checkbox",{name:/I agree to send/}).check();
            await page.getByRole("button",{name:"Suggest saved group checks",exact:true}).click();
            await expect(page.locator("[data-group-assistance]")).toContainText("No suggestion was applied");
            await expect(page.getByRole("checkbox",{name:/I agree to send/})).not.toBeChecked();
        } else await expect(page.locator("[data-group-assistance]")).toContainText("Optional assistance is disabled");
        await page.getByLabel("Course group name",{exact:true}).fill("Staff can continue editing");
        expect(f.calls.some(c=>c.path.endsWith("/save/") || c.path.endsWith("/publish/"))).toBe(false);
        expect(f.errors).toEqual([]);
    }
});


test("degree review limits leave editing available without consent or a provider request", async ({page}) => {
    const f = await fixture(page,{existing:true,aiReviewLimit:true});
    await openDegree(page,true);
    await page.getByRole("button",{name:"Optional degree AI help",exact:true}).click();
    await expect(page.getByRole("alert").filter({hasText:"optional assistance review limit"})).toBeVisible();
    await page.getByLabel("Requirement title",{exact:true}).fill("Staff can continue reviewing");
    expect(f.calls.filter(c=>c.path.endsWith("/assistance/") && c.body)).toHaveLength(0);
    expect(f.calls.some(c=>c.path.endsWith("/save/") || c.path.endsWith("/publish/"))).toBe(false);
    expect(f.errors).toEqual([]);
});

test("temporary audit workspace tests unsaved degree settings and working groups without publication", async ({page}) => {
    const f = await fixture(page, {existing:true,calculationBlockers:true,competitionLimited:true});
    await openDegree(page, true);
    await page.getByLabel("Requirement title", {exact:true}).fill("Unpublished trial <b>fictional</b>");
    await page.getByLabel("Total earned credits required", {exact:true}).fill("6");
    await page.locator(".audit-source-card > summary").filter({hasText:"General education"}).click();
    await page.getByRole("button",{name:"Use working draft for testing",exact:true}).click();
    await page.getByRole("button",{name:"Test with a student",exact:true}).click();
    await expect(page.getByRole("heading",{name:"Test a degree audit",exact:true})).toBeVisible();
    expect(f.calls.some(c=>c.path==="/sis/ui/data/students/")).toBe(false);
    await page.getByLabel("Find a student by name or assigned ID",{exact:true}).fill("Example");
    await page.getByLabel("Find a student by name or assigned ID",{exact:true}).press("Enter");
    await page.getByRole("button",{name:"Fictional Learner <b>example</b> · S-EXAMPLE",exact:true}).click();
    expect(f.calls.some(c=>c.path.endsWith("/directory-privacy/"))).toBe(false);
    await page.getByRole("button",{name:"Computing · 27/FA · active",exact:true}).click();
    await expect(page.getByRole("region", {name:"Student directory privacy",exact:true})).toContainText("S-EXAMPLE");
    await page.getByRole("checkbox",{name:"Use current working drafts for all course groups",exact:true}).check();
    await page.getByRole("button",{name:"Run temporary audit",exact:true}).click();
    await expect(page.getByRole("heading",{name:"Temporary degree audit result",exact:true})).toBeVisible();
    const dialog=page.getByRole("dialog");
    await expect(dialog).toContainText("Working draft revision 1");
    await expect(dialog).toContainText("Unpublished trial");
    await expect(dialog).toContainText("No result is saved");
    await expect(dialog.getByRole("region", {name:"Shared coursework review",exact:true})).toContainText("limit of 512 comparisons");
    await expect(dialog.getByRole("heading",{name:"Overall GPA: Calculation policy not retained"})).toBeVisible();
    await expect(dialog).toContainText("no individual coursework is identified here");
    await expect(dialog).toContainText("Fictional Learner <b>example</b>");
    await expect(dialog.getByRole("region", {name:"Student directory privacy",exact:true})).toContainText("S-EXAMPLE");
    await expect(dialog.locator("b")).toHaveCount(0);
    const trial=f.calls.find(c=>c.path.endsWith("/test/"));
    expect(trial).toMatchObject({csrf:"fictional-test-token",body:{student_id:id(90),assignment_id:id(91),use_group_drafts:true,definition:{name:"Unpublished trial <b>fictional</b>",min_credits_milli:6000,groups:[{group_id:f.group,version_id:null}]}}});
    await page.setViewportSize({width:375,height:812});
    await accessible(page);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    await page.getByRole("button",{name:"Inspect course-group placement",exact:true}).click();
    await expect(dialog).toContainText("TEMPORARY AUDIT TEST");
    await expect(dialog.getByRole("region", {name:"Student directory privacy",exact:true})).toContainText("S-EXAMPLE");
    await expect(page.getByRole("button",{name:"Refresh course placement",exact:true})).toHaveCount(0);
    await page.getByRole("button",{name:"Back to degree progress",exact:true}).click();
    await page.getByRole("button",{name:"Back to test setup",exact:true}).click();
    await page.getByRole("button",{name:"Return to degree builder",exact:true}).click();
    await expect(dialog.getByRole("region", {name:"Student directory privacy",exact:true})).toHaveCount(0);
    await expect(page.getByLabel("Requirement title",{exact:true})).toHaveValue("Unpublished trial <b>fictional</b>");
    await expect(page.getByLabel("Total earned credits required",{exact:true})).toHaveValue("6");
    expect(f.calls.some(c=>/\/(save|publish|review|assign)\/$/.test(c.path))).toBe(false);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test("a temporary audit for a different pursuit clears the selected student's directory notice", async ({ page }) => {
    const f = await fixture(page, { existing: true, foreignTrial: true });
    await openDegree(page, true);
    await page.getByRole("button", { name: "Test with a student", exact: true }).click();
    const lookup = page.getByLabel("Find a student by name or assigned ID", { exact: true });
    await lookup.fill("Example");
    await lookup.press("Enter");
    await page.getByRole("button", { name: "Fictional Learner <b>example</b> · S-EXAMPLE", exact: true }).click();
    await page.getByRole("button", { name: "Computing · 27/FA · active", exact: true }).click();
    await expect(page.getByRole("region", { name: "Student directory privacy", exact: true })).toContainText("S-EXAMPLE");
    await page.getByRole("button", { name: "Run temporary audit", exact: true }).click();
    await expect(page.getByRole("alert").filter({ hasText: "Private workflow details have been cleared" })).toBeFocused();
    await expect(page.getByRole("region", { name: "Student directory privacy", exact: true })).toHaveCount(0);
    expect(f.calls.some(call => /\/(save|publish|assign)\/$/.test(call.path))).toBe(false);
});

test("failed temporary audit keeps draft settings available for return", async ({page}) => {
    const f = await fixture(page,{existing:true,trialFailure:true});
    await openDegree(page,true);
    await page.getByRole("button",{name:"Test with a student",exact:true}).click();
    await page.getByLabel("Find a student by name or assigned ID",{exact:true}).fill("Example");
    await page.getByLabel("Find a student by name or assigned ID",{exact:true}).press("Enter");
    await page.getByRole("button",{name:"Fictional Learner <b>example</b> · S-EXAMPLE",exact:true}).click();
    await page.getByRole("button",{name:"Computing · 27/FA · active",exact:true}).click();
    await page.getByRole("button",{name:"Run temporary audit",exact:true}).click();
    await expect(page.getByRole("alert")).toContainText("No changes were saved");
    await page.getByRole("button",{name:"Return to degree builder",exact:true}).click();
    await expect(page.getByLabel("Total earned credits required",{exact:true})).toHaveValue("120");
    expect(f.calls.some(c=>/\/(save|publish|review|assign)\/$/.test(c.path))).toBe(false);
    expect(f.errors).toEqual([]);
});

test("a trial response is discarded when group source choices change while it is running", async ({page}) => {
    let release;
    const gate = new Promise(resolve => release = resolve);
    const f = await fixture(page, {existing:true,trialGate:()=>gate});
    await openDegree(page,true);
    await page.getByRole("button",{name:"Test with a student",exact:true}).click();
    await page.getByLabel("Find a student by name or assigned ID",{exact:true}).fill("Example");
    await page.getByLabel("Find a student by name or assigned ID",{exact:true}).press("Enter");
    await page.getByRole("button",{name:"Fictional Learner <b>example</b> · S-EXAMPLE",exact:true}).click();
    await page.getByRole("button",{name:"Computing · 27/FA · active",exact:true}).click();
    await page.getByRole("button",{name:"Run temporary audit",exact:true}).click();
    await expect.poll(()=>f.calls.filter(c=>c.path.endsWith("/test/")).length).toBe(1);
    await page.getByRole("checkbox",{name:"Use current working drafts for all course groups",exact:true}).check();
    const response = page.waitForResponse(r=>r.url().endsWith("/test/"));
    release();
    await response;
    await expect(page.getByRole("button",{name:"Run temporary audit",exact:true})).toBeEnabled();
    await expect(page.getByRole("heading",{name:"Test a degree audit",exact:true})).toBeVisible();
    await expect(page.getByRole("heading",{name:"Temporary degree audit result",exact:true})).toHaveCount(0);
    expect(f.calls.some(c=>/\/(save|publish|review|assign)\/$/.test(c.path))).toBe(false);
    expect(f.errors).toEqual([]);
});

test("runtime testing selects an exact published audit for a student in another program", async ({page}) => {
    const f = await fixture(page,{existing:true,published:true,publicationPaging:true,crossProgram:true});
    await openDegree(page,true);
    await page.getByLabel("Requirement title",{exact:true}).fill("Unsaved working requirements");
    await page.getByLabel("Total earned credits required",{exact:true}).fill("6");
    await page.getByRole("button",{name:"Test with a student",exact:true}).click();
    await page.getByRole("button",{name:"Choose published audit version",exact:true}).click();
    await expect(page.getByRole("button",{name:/Test published version 2/})).toBeVisible();
    await page.getByRole("button",{name:"Next page",exact:true}).click();
    await page.getByRole("button",{name:/Test published version 1/}).click();
    await expect(page.getByRole("dialog")).toContainText("Published audit version 1");
    await expect(page.getByRole("checkbox",{name:"Use current working drafts for all course groups",exact:true})).toHaveCount(0);
    await page.getByLabel("Find a student by name or assigned ID",{exact:true}).fill("Example");
    await page.getByLabel("Find a student by name or assigned ID",{exact:true}).press("Enter");
    await page.getByRole("button",{name:"Fictional Learner <b>example</b> · S-EXAMPLE",exact:true}).click();
    await page.getByRole("button",{name:"Fictional History · 27/FA · active",exact:true}).click();
    await page.getByRole("button",{name:"Run temporary audit",exact:true}).click();
    await expect(page.getByRole("heading",{name:"Temporary degree audit result",exact:true})).toBeVisible();
    await expect(page.getByRole("dialog")).toContainText("Published audit version 1 · Temporary test");
    await expect(page.getByRole("dialog")).not.toContainText("Unpublished trial");
    const call = f.calls.find(c=>c.path.endsWith("/test/"));
    expect(call).toMatchObject({csrf:"fictional-test-token",body:{source:"publication",version_id:id(15),student_id:id(90),assignment_id:id(91)}});
    expect(call.body).not.toHaveProperty("definition");
    expect(call.body).not.toHaveProperty("use_group_drafts");
    await page.setViewportSize({width:375,height:812});
    await accessible(page);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    await page.getByRole("button",{name:"Back to test setup",exact:true}).click();
    await page.getByRole("button",{name:"Use working degree draft",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("Unsaved working requirements");
    await page.getByRole("button",{name:"Return to degree builder",exact:true}).click();
    await expect(page.getByLabel("Total earned credits required",{exact:true})).toHaveValue("6");
    expect(f.calls.some(c=>/\/(save|publish|review|assign)\/$/.test(c.path))).toBe(false);
    expect(f.errors).toEqual([]);
});

test("publication history opens a runtime test without loading the working degree draft", async ({page}) => {
    const f = await fixture(page,{existing:true,published:true});
    await openDegree(page,true);
    await page.getByRole("button",{name:"Back to requirement drafts",exact:true}).click();
    await page.getByRole("button",{name:"Published requirements",exact:true}).click();
    const reads = f.calls.filter(c=>c.path===`/sis/degree-audits/${f.template}/`).length;
    await page.getByRole("button",{name:"Test version 1 with a student",exact:true}).click();
    await expect(page.getByRole("heading",{name:"Test a degree audit",exact:true})).toBeVisible();
    await expect(page.getByRole("dialog")).toContainText("Published audit version 1");
    expect(f.calls.filter(c=>c.path===`/sis/degree-audits/${f.template}/`)).toHaveLength(reads);
    expect(f.calls.some(c=>c.path.endsWith("/test/"))).toBe(false);
    await page.getByRole("button",{name:"Return to audit versions",exact:true}).click();
    await expect(page.getByRole("heading",{name:"Published requirement versions",exact:true})).toBeVisible();
    expect(f.errors).toEqual([]);
});

test("group requirement pins an explicit saved-rule revision through preview and publication", async ({page}) => {
    const f = await fixture(page);
    await workspaceTool(page, "Course group library");
    await page.getByRole("button",{name:"Build General education",exact:true}).click();
    await page.getByRole("button",{name:"Choose saved rule for requirement 1",exact:true}).click();
    await page.getByRole("button",{name:"Browse DA.MATH.UPPER revisions",exact:true}).click();
    await page.getByRole("button",{name:"Use DA.MATH.UPPER revision 1 — Upper-level math <b>fictional</b>",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("Numeric course level is greater than 200");
    await expect(page.getByRole("dialog").locator("b")).toHaveCount(0);
    await page.getByLabel("Requirement 1 credits matching this rule",{exact:true}).fill("6");
    await page.getByLabel("Group required credits",{exact:true}).fill("6");
    await page.getByRole("button",{name:"Save group draft",exact:true}).click();
    const saved=f.calls.find(c=>c.path===`/sis/course-groups/${f.group}/save/`).body.definition;
    expect(saved.courses).toEqual([]);
    expect(saved.rules[0]).toMatchObject({mode:"credits",minimum_credits_milli:6000,course_ids:[],eligibility:{id:id(80),revision:1,definition:{tree:{rules:[{id:"course_level_number",operator:"greater",value:200}]}}}});
    await page.getByRole("button",{name:"Requirements preview",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("Take 6 credits matching this rule");
    await expect(page.getByRole("dialog")).toContainText("Revision 1");
    await page.setViewportSize({width:375,height:812});
    await accessible(page);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    await page.getByRole("button",{name:"Back to builder",exact:true}).click();
    await page.getByRole("button",{name:"Save & review publication",exact:true}).click();
    await page.getByLabel("Reason for publication",{exact:true}).fill("Fictional saved-rule approval");
    await page.getByRole("button",{name:"Prepare publication",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("Numeric course level is greater than 200");
    await page.getByRole("button",{name:"Publish reviewed version",exact:true}).click();
    await page.getByRole("button",{name:"Inspect version 2",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("Numeric course level is greater than 200");
    await expect(page.getByRole("dialog")).not.toContainText(id(80));
    expect(f.errors).toEqual([]);
});

test("runtime audit pages saved-rule eligibility locally without claiming completed placement", async ({page}) => {
    const f = await fixture(page,{existing:true,ruleBacked:true});
    await openDegree(page,true);
    await page.getByRole("button",{name:"Test with a student",exact:true}).click();
    await page.getByLabel("Find a student by name or assigned ID",{exact:true}).fill("Example");
    await page.getByLabel("Find a student by name or assigned ID",{exact:true}).press("Enter");
    await page.getByRole("button",{name:"Fictional Learner <b>example</b> · S-EXAMPLE",exact:true}).click();
    await page.getByRole("button",{name:"Computing · 27/FA · active",exact:true}).click();
    await page.getByRole("button",{name:"Run temporary audit",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("No complete placement is shown");
    await page.getByRole("button",{name:"Inspect saved-rule eligibility",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("Showing 1–20 of 21");
    await expect(page.getByRole("dialog")).toContainText("Matches course rule");
    await page.getByRole("button",{name:"Next eligibility checks",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("Unknown: required retained course facts are missing");
    await expect(page.getByRole("dialog")).toContainText("Showing 21–21 of 21");
    await expect(page.getByRole("dialog").locator("b")).toHaveCount(0);
    await page.setViewportSize({width:375,height:812});
    await accessible(page);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    expect(f.calls.filter(c=>c.path.endsWith("/test/"))).toHaveLength(1);
    expect(f.calls.some(c=>/\/(save|publish|review|assign)\/$/.test(c.path))).toBe(false);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test("runtime review applies a known saved-rule award to group placement without saving a result", async ({page}) => {
    const f=await fixture(page,{existing:true,ruleBacked:true,rulePlacement:true});
    await openDegree(page,true);
    await page.getByRole("button",{name:"Test with a student",exact:true}).click();
    await page.getByLabel("Find a student by name or assigned ID",{exact:true}).fill("Example");
    await page.getByLabel("Find a student by name or assigned ID",{exact:true}).press("Enter");
    await page.getByRole("button",{name:"Fictional Learner <b>example</b> · S-EXAMPLE",exact:true}).click();
    await page.getByRole("button",{name:"Computing · 27/FA · active",exact:true}).click();
    await page.getByRole("button",{name:"Run temporary audit",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("A complete course-group placement was found");
    await expect(page.getByRole("dialog")).not.toContainText("not yet calculated");
    await page.getByRole("button",{name:"Inspect course-group placement",exact:true}).click();
    await page.getByRole("button",{name:"Inspect group General education",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("MATH.201");
    await expect(page.getByRole("dialog")).toContainText("3 actual earned credits");
    await page.setViewportSize({width:375,height:812});
    await accessible(page);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    expect(f.calls.filter(c=>c.path.endsWith("/test/"))).toHaveLength(1);
    expect(f.calls.some(c=>/\/(save|publish|review|assign)\/$/.test(c.path))).toBe(false);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test("mixed repeat memberships show each card's own credits without counting another course", async ({page}) => {
    const f=await fixture(page,{existing:true,ruleBacked:true,rulePlacement:true,mixedRulePlacement:true});
    await openDegree(page,true);
    await page.getByRole("button",{name:"Test with a student",exact:true}).click();
    await page.getByLabel("Find a student by name or assigned ID",{exact:true}).fill("Example");
    await page.getByLabel("Find a student by name or assigned ID",{exact:true}).press("Enter");
    await page.getByRole("button",{name:"Fictional Learner <b>example</b> · S-EXAMPLE",exact:true}).click();
    await page.getByRole("button",{name:"Computing · 27/FA · active",exact:true}).click();
    await page.getByRole("button",{name:"Run temporary audit",exact:true}).click();
    await page.getByRole("button",{name:"Inspect course-group placement",exact:true}).click();
    await page.getByRole("button",{name:"Inspect group General education",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("7 actual earned credits · One distinct course");
    await expect(page.getByRole("dialog")).toContainText("2 eligible awards support this placement");
    await page.getByText("Requirement contributions",{exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("DA.MATH.UPPER · Revision 1: 3 eligible credits · One distinct course");
    await expect(page.getByRole("dialog")).toContainText("DA.HUMANITIES · Revision 1: 4 eligible credits · One distinct course");
    await expect(page.getByRole("dialog").locator("b")).toHaveCount(0);
    await page.setViewportSize({width:375,height:812});
    await accessible(page);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    expect(f.calls.filter(c=>c.path.endsWith("/test/"))).toHaveLength(1);
    expect(f.calls.some(c=>/\/(save|publish|review|assign)\/$/.test(c.path))).toBe(false);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test("curriculum authors explicitly accept additional publications without replacing the required version", async ({page}) => {
    const f=await fixture(page,{newCourseVersion:true});
    await workspaceTool(page, "Course group library");
    await page.getByRole("button",{name:"Build General education",exact:true}).click();
    await page.getByRole("button",{name:"Manage accepted publications for MATH.101",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("Required publication: MATH.101 · Algebra");
    await page.getByRole("checkbox",{name:"Accept version 2 · MATH.101 · Advanced Algebra · 4 credits",exact:true}).check();
    await page.getByRole("button",{name:"Apply accepted publications to draft",exact:true}).click();
    expect(f.calls.some(c=>c.path.includes("/course-groups/") && c.path.endsWith("/save/"))).toBe(false);
    await page.getByRole("button",{name:"Save group draft",exact:true}).click();
    const saved=f.calls.find(c=>c.path.includes("/course-groups/") && c.path.endsWith("/save/"));
    expect(saved.body.definition.courses).toEqual([{course_id:f.course,version_id:f.courseVersion,accepted_version_ids:[id(16)]}]);
    await page.getByRole("button",{name:"Requirements preview",exact:true}).click();
    await page.getByText("Also accepted publications (1)",{exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("Version 2 · MATH.101 · Advanced Algebra · 4 credits");
    await page.setViewportSize({width:375,height:812});await accessible(page);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});


test("specialization requirements reuse the audit builder, preserve scope and test without changing a student", async ({page}) => {
    const f = await fixture(page, {specialization:true,existing:true,linkedProgram:true});
    await page.getByRole("link", { name: "Programs", exact: true }).click();
    await page.getByRole("button",{name:"Computing",exact:true}).click();
    await page.getByRole("button",{name:"Program details & publications",exact:true}).click();
    await page.getByRole("button",{name:"Majors, minors & specializations",exact:true}).click();
    await page.getByRole("button",{name:"Requirements for DATA",exact:true}).click();
    await expect(page.getByRole("heading",{name:"Specialization audit builder",exact:true})).toBeVisible();
    await expect(page.locator("dialog.degree-audit-studio")).toContainText("Data <b>fictional</b>");
    await page.getByRole("button",{name:"Edit 2027-2028 requirements",exact:true}).click();
    await page.getByLabel("Requirement title",{exact:true}).fill("Data pathway requirements");
    await page.getByLabel("Highest earned award per course", {exact:true}).check();
    await page.getByLabel("All eligible graded attempts", {exact:true}).check();
    await page.getByLabel("Exclude transfer awards", {exact:true}).check();
    await page.getByRole("button",{name:"Requirements preview",exact:true}).click();
    await expect(page.locator("dialog.degree-audit-studio")).toContainText("Specialization requirements · DATA");
    await page.getByRole("button",{name:"Back to builder",exact:true}).click();
    await page.getByRole("button",{name:"Test with a student",exact:true}).click();
    await expect(page.getByRole("heading",{name:"Test a specialization audit",exact:true})).toBeVisible();
    await page.getByLabel("Find a student by name or assigned ID",{exact:true}).fill("Example");
    await page.getByLabel("Find a student by name or assigned ID",{exact:true}).press("Enter");
    await page.getByRole("button",{name:"Fictional Learner <b>example</b> · S-EXAMPLE",exact:true}).click();
    await page.getByRole("button",{name:"Computing · 27/FA · active",exact:true}).click();
    await page.getByRole("button",{name:"Run temporary audit",exact:true}).click();
    await expect(page.getByRole("heading",{name:"Temporary specialization audit result",exact:true})).toBeVisible();
    await expect(page.locator("dialog.degree-audit-studio")).toContainText("Specialization only · DATA");
    expect(f.calls.some(c=>/\/(save|publish|review|assign)\/$/.test(c.path))).toBe(false);
    await page.getByRole("button",{name:"Back to test setup",exact:true}).click();
    await page.getByRole("button",{name:"Return to specialization builder",exact:true}).click();
    await expect(page.getByLabel("Requirement title",{exact:true})).toHaveValue("Data pathway requirements");
    await page.setViewportSize({width:390,height:844});
    await accessible(page);
    await page.getByRole("button",{name:"Save & review publication",exact:true}).click();
    await page.getByLabel("Reason for publication",{exact:true}).fill("Fictional specialization approval.");
    await page.getByRole("button",{name:"Prepare publication",exact:true}).click();
    await expect(page.locator("dialog.degree-audit-studio")).toContainText("Specialization requirements · DATA");
    await page.getByRole("button",{name:"Publish reviewed version",exact:true}).click();
    await page.getByRole("button",{name:"Clone version 1 to another academic year",exact:true}).click();
    await page.getByRole("button",{name:"Use 2028-2029",exact:true}).click();
    expect(f.calls.find(c=>c.path.endsWith("/clone/")).body.specialization_id).toBe(f.specialization.id);
    await expect(page.getByRole("heading",{name:"Specialization audit builder",exact:true})).toBeVisible();
    expect(f.calls.some(c=>c.path===`/sis/programs/${f.program}/specializations/${f.specialization.id}/degree-audits/page/`)).toBe(true);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});


test("temporary combined audit selects specialization sources and reuses captured component detail", async ({
    page,
}) => {
    const f = await fixture(page, { existing: true, combinedTrials: true, rulePlacement: true });
    await openDegree(page, true);
    await page.getByLabel("Requirement title", { exact: true }).fill("Unsaved combined trial");
    await page.getByRole("button", { name: "Test with a student", exact: true }).click();
    expect(f.calls.some((c) => c.path.endsWith("/specializations/page/"))).toBe(false);
    await page.getByRole("button", { name: "Browse specialization audits", exact: true }).click();
    await page.getByRole("button", { name: "Choose specialization DATA", exact: true }).click();
    await page.getByRole("button", { name: "Use saved draft · DATA", exact: true }).click();
    await page
        .getByRole("checkbox", { name: "Use working course groups · DATA · Data <b>fictional</b>", exact: true })
        .check();
    await page.getByLabel("Find a student by name or assigned ID", { exact: true }).fill("Example");
    await page.getByLabel("Find a student by name or assigned ID", { exact: true }).press("Enter");
    await page.getByRole("button", { name: "Fictional Learner <b>example</b> · S-EXAMPLE", exact: true }).click();
    await page.getByRole("button", { name: "Computing · 27/FA · active", exact: true }).click();
    await page.getByRole("button", { name: "Run temporary audit", exact: true }).click();
    const dialog = page.getByRole("dialog");
    await expect(dialog.getByRole("heading", { name: "Temporary combined audit result", exact: true })).toBeVisible();
    await expect(dialog).toContainText("explicit test assumption");
    await expect(dialog).not.toContainText("Publication null");
    const call = f.calls.find((c) => c.path.endsWith("/test/"));
    expect(call.body).toMatchObject({
        sharing: "one_component",
        companions: [{ template_id: id(210), source: "draft", use_group_drafts: true }],
        definition: { name: "Unsaved combined trial" },
    });
    expect(call.csrf).toBe("fictional-test-token");
    await page.setViewportSize({ width: 390, height: 844 });
    await accessible(page);
    await dialog.getByRole("button", { name: "Inspect specialization data component", exact: true }).click();
    await expect(dialog).toContainText("explicit test sharing assumption");
    await expect(dialog).toContainText("Working draft revision 1");
    await expect(dialog).not.toContainText("Version null");
    await dialog.getByRole("button", { name: "Inspect course-group placement", exact: true }).click();
    await expect(dialog.getByRole("button", { name: "Refresh course placement", exact: true })).toHaveCount(0);
    await dialog.getByRole("button", { name: "Back to component progress", exact: true }).click();
    await dialog.getByRole("button", { name: "Back to combined progress", exact: true }).click();
    expect(f.calls.filter((c) => c.path.endsWith("/test/"))).toHaveLength(1);
    await dialog.getByRole("button", { name: "Back to test setup", exact: true }).click();
    await page
        .getByRole("checkbox", {
            name: "Allow a completed course in more than one component for this temporary test",
            exact: true,
        })
        .check();
    await page.getByRole("button", { name: "Browse specialization audits", exact: true }).click();
    await page.getByRole("button", { name: "Choose specialization DATA", exact: true }).click();
    await page.getByRole("button", { name: "Choose publication · DATA", exact: true }).click();
    await page.getByRole("button", { name: "Use DATA publication 2", exact: true }).click();
    await page.getByRole("button", { name: "Run temporary audit", exact: true }).click();
    expect(f.calls.filter((c) => c.path.endsWith("/test/"))[1].body).toMatchObject({
        sharing: "multiple_components",
        companions: [{ template_id: id(210), source: "publication", version_id: id(211) }],
    });
    await expect(dialog).toContainText("Publication 2");
    await dialog.getByRole("button", { name: "Back to test setup", exact: true }).click();
    await page.getByRole("button", { name: "Remove DATA · Data <b>fictional</b> from test", exact: true }).click();
    await expect(dialog).toContainText("No specialization added");
    await page.getByRole("button", { name: "Return to degree builder", exact: true }).click();
    await expect(page.getByLabel("Requirement title", { exact: true })).toHaveValue("Unsaved combined trial");
    expect(f.calls.some((c) => /\/(save|publish|assign)\/$/.test(c.path))).toBe(false);
    expect(await page.evaluate(() => [localStorage.length, sessionStorage.length])).toEqual([0, 0]);
    expect(f.errors).toEqual([]);
});

test("changing a combined test sharing assumption discards an outstanding result", async ({ page }) => {
    let release, requested;
    const gate = new Promise((resolve) => {
        release = resolve;
    });
    const seen = new Promise((resolve) => {
        requested = resolve;
    });
    const f = await fixture(page, {
        existing: true,
        combinedTrials: true,
        rulePlacement: true,
        trialGate: async () => {
            requested();
            await gate;
        },
    });
    await openDegree(page, true);
    await page.getByRole("button", { name: "Test with a student", exact: true }).click();
    await page.getByRole("button", { name: "Browse specialization audits", exact: true }).click();
    await page.getByRole("button", { name: "Choose specialization DATA", exact: true }).click();
    await page.getByRole("button", { name: "Use saved draft · DATA", exact: true }).click();
    await page.getByLabel("Find a student by name or assigned ID", { exact: true }).fill("Example");
    await page.getByLabel("Find a student by name or assigned ID", { exact: true }).press("Enter");
    await page.getByRole("button", { name: "Fictional Learner <b>example</b> · S-EXAMPLE", exact: true }).click();
    await page.getByRole("button", { name: "Computing · 27/FA · active", exact: true }).click();
    await page.getByRole("button", { name: "Run temporary audit", exact: true }).click();
    await seen;
    await page
        .getByRole("checkbox", {
            name: "Allow a completed course in more than one component for this temporary test",
            exact: true,
        })
        .check();
    release();
    await expect(page.getByRole("button", { name: "Run temporary audit", exact: true })).toBeEnabled();
    await expect(page.getByRole("heading", { name: "Test a degree audit", exact: true })).toBeVisible();
    await expect(page.getByRole("heading", { name: "Temporary combined audit result", exact: true })).toHaveCount(0);
    expect(f.calls.filter((c) => c.path.endsWith("/test/"))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});


for (const status of ["limited", "inconsistent"])
    test(`combined runtime ${status} keeps source setup recoverable without partial components`, async ({ page }) => {
        const f = await fixture(page, { existing: true, combinedTrials: true, combinedStatus: status });
        await openDegree(page, true);
        await page.getByRole("button", { name: "Test with a student", exact: true }).click();
        await page.getByRole("button", { name: "Browse specialization audits", exact: true }).click();
        await page.getByRole("button", { name: "Choose specialization DATA", exact: true }).click();
        await page.getByRole("button", { name: "Use saved draft · DATA", exact: true }).click();
        await page.getByLabel("Find a student by name or assigned ID", { exact: true }).fill("Example");
        await page.getByLabel("Find a student by name or assigned ID", { exact: true }).press("Enter");
        await page.getByRole("button", { name: "Fictional Learner <b>example</b> · S-EXAMPLE", exact: true }).click();
        await page.getByRole("button", { name: "Computing · 27/FA · active", exact: true }).click();
        await page.getByRole("button", { name: "Run temporary audit", exact: true }).click();
        await expect(page.getByRole("dialog")).toContainText(
            status === "limited" ? "reached its work limit" : "could not be verified",
        );
        await expect(page.getByRole("button", { name: "Inspect degree component", exact: true })).toHaveCount(0);
        await page.getByRole("button", { name: "Back to test setup", exact: true }).click();
        await expect(
            page.getByRole("button", { name: "Remove DATA · Data <b>fictional</b> from test", exact: true }),
        ).toBeVisible();
        expect(f.errors).toEqual([]);
    });

test("assigned-publication trials include exceptions deliberately and keep published sharing separate from test overrides", async ({ page }) => {
    const f = await fixture(page, { existing: true, published: true, combinedTrials: true });
    await openDegree(page, true);
    await page.getByRole('button', { name: 'Test with a student', exact: true }).click();
    await expect(page.getByRole('checkbox', { name: 'Include approved exceptions for exact assigned publications', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Choose published audit version', exact: true }).click();
    await page.getByRole('button', { name: /Test published version 1/ }).click();
    const include = page.getByRole('checkbox', { name: 'Include approved exceptions for exact assigned publications', exact: true });
    await expect(include).not.toBeChecked();
    await include.check();
    await expect(include).toBeChecked();
    await expect(page.getByRole('checkbox', { name: 'Allow a completed course in more than one component for this temporary test', exact: true })).toHaveCount(0);
    await expect(page.getByRole('dialog')).toContainText("Sharing comes from the student's retained program publication");
    await page.getByRole('button', { name: 'Browse specialization audits', exact: true }).click();
    await page.getByRole('button', { name: 'Choose specialization DATA', exact: true }).click();
    await page.getByRole('button', { name: 'Choose publication · DATA', exact: true }).click();
    await page.getByRole('button', { name: 'Use DATA publication 2', exact: true }).click();
    await page.getByLabel('Find a student by name or assigned ID', { exact: true }).fill('Example');
    await page.getByLabel('Find a student by name or assigned ID', { exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Fictional Learner <b>example</b> · S-EXAMPLE', exact: true }).click();
    await page.getByRole('button', { name: 'Computing · 27/FA · active', exact: true }).click();
    await page.getByRole('button', { name: 'Run temporary audit', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('including approved exceptions and course routes');
    await expect(dialog).toContainText('Published sharing policy');
    await expect(dialog).not.toContainText('Test assumption:');
    const call = f.calls.find(c => c.path.endsWith('/test/'));
    expect(call.body).toMatchObject({ source: 'publication', include_exceptions: true,
        companions: [{ template_id: id(210), source: 'publication', version_id: id(211) }] });
    expect(call.body).not.toHaveProperty('sharing');
    expect(call.body).not.toHaveProperty('definition');
    expect(call.csrf).toBe('fictional-test-token');
    await dialog.getByRole('button', { name: 'Inspect specialization data component', exact: true }).click();
    await expect(dialog).toContainText('published component-sharing policy');
    await expect(dialog).toContainText('with approved exceptions');
    await expect(dialog).not.toContainText('no individual exceptions apply');
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    await expect(dialog.locator('b,script')).toHaveCount(0);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await dialog.getByRole('button', { name: 'Back to combined progress', exact: true }).click();
    await dialog.getByRole('button', { name: 'Back to test setup', exact: true }).click();
    await expect(include).toBeChecked();
    await page.getByRole('button', { name: 'Use working degree draft', exact: true }).click();
    await expect(include).toHaveCount(0);
    expect(f.calls.some(c => /\/(save|publish|assign|commit|review)\/$/.test(c.path))).toBe(false);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test("changing exception mode discards a pending baseline and labels the fresh independent placement correctly", async ({ page }) => {
    let release, notice, reads = 0;
    const gate = new Promise(resolve => release = resolve), seen = new Promise(resolve => notice = resolve);
    const f = await fixture(page, { existing: true, published: true, trialGate: async () => {
        if (++reads === 1) { notice(); await gate; }
    } });
    await openDegree(page, true);
    await page.getByRole('button', { name: 'Test with a student', exact: true }).click();
    await page.getByRole('button', { name: 'Choose published audit version', exact: true }).click();
    await page.getByRole('button', { name: /Test published version 1/ }).click();
    await page.getByLabel('Find a student by name or assigned ID', { exact: true }).fill('Example');
    await page.getByLabel('Find a student by name or assigned ID', { exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Fictional Learner <b>example</b> · S-EXAMPLE', exact: true }).click();
    await page.getByRole('button', { name: 'Computing · 27/FA · active', exact: true }).click();
    await page.getByRole('button', { name: 'Run temporary audit', exact: true }).click();
    await seen;
    await page.getByRole('checkbox', { name: 'Include approved exceptions for exact assigned publications', exact: true }).check();
    const finished = page.waitForResponse(r => r.url().endsWith('/test/'));
    release();
    await finished;
    await expect(page.getByRole('heading', { name: 'Temporary degree audit result', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Run temporary audit', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('Temporary test of this exact assigned publication with approved exceptions.');
    await page.getByRole('button', { name: 'Inspect course-group placement', exact: true }).click();
    await expect(dialog).toContainText('Temporary placement against this exact assigned publication with approved exceptions.');
    await expect(dialog).not.toContainText('exceptions are not applied');
    expect(f.calls.filter(c => c.path.endsWith('/test/'))[0].body).not.toHaveProperty('include_exceptions');
    expect(f.calls.filter(c => c.path.endsWith('/test/'))[1].body.include_exceptions).toBe(true);
    expect(f.calls.some(c => /\/(save|publish|assign|commit|review)\/$/.test(c.path))).toBe(false);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test("group coursework eligibility defaults allow both origins and retain explicit source/date rules", async ({ page }) => {
    const f = await fixture(page);
    await workspaceTool(page, "Course group library");
    await page.getByRole("button", { name: "Build General education", exact: true }).click();
    await expect(page.getByLabel("Count coursework from", { exact: true })).toHaveValue("any");
    await page.getByLabel("Count coursework from", { exact: true }).selectOption("institutional");
    await page.getByLabel("Completed on or after (optional)", { exact: true }).fill("2020-01-01");
    await page.getByLabel("Completed on or before (optional)", { exact: true }).fill("2026-08-10");
    await page.getByRole("button", { name: "Save group draft", exact: true }).click();
    await expect(page.locator(".audit-status")).toContainText("Course group draft saved.");
    const saved = f.calls.find(call => call.path.endsWith("/save/"));
    expect(saved.body.definition.work_eligibility).toEqual({ credit_origin: "institutional", completed_from: "2020-01-01", completed_through: "2026-08-10" });
    await page.getByRole("button", { name: "Requirements preview", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("Institutional work only. Actual completion on or after 2020-01-01 and on or before 2026-08-10");
    await page.getByRole("button", { name: "Back to builder", exact: true }).click();
    await expect(page.getByLabel("Count coursework from", { exact: true })).toHaveValue("institutional");
    await expect(page.getByLabel("Completed on or after (optional)", { exact: true })).toHaveValue("2020-01-01");
    await page.setViewportSize({ width: 320, height: 1000 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(f.errors).toEqual([]);
});

test("group coursework eligibility rejects an inverted window without losing the draft", async ({ page }) => {
    const f = await fixture(page);
    await workspaceTool(page, "Course group library");
    await page.getByRole("button", { name: "Build General education", exact: true }).click();
    await page.getByLabel("Count coursework from", { exact: true }).selectOption("transfer");
    await page.getByLabel("Completed on or after (optional)", { exact: true }).fill("2026-08-11");
    await page.getByLabel("Completed on or before (optional)", { exact: true }).fill("2026-08-10");
    await page.getByRole("button", { name: "Save group draft", exact: true }).click();
    await expect(page.locator("dialog [role=alert]")).toContainText("earliest completion date must be on or before");
    expect(f.calls.some(call => call.path.endsWith("/save/"))).toBe(false);
    await expect(page.getByLabel("Count coursework from", { exact: true })).toHaveValue("transfer");
    await page.getByLabel("Completed on or after (optional)", { exact: true }).fill("");
    await page.getByRole("button", { name: "Save group draft", exact: true }).click();
    await expect(page.locator(".audit-status")).toContainText("Course group draft saved.");
    expect(f.calls.find(call => call.path.endsWith("/save/")).body.definition.work_eligibility).toEqual({ credit_origin: "transfer", completed_from: null, completed_through: "2026-08-10" });
    expect(f.errors).toEqual([]);
});


test('pursuit completion survives preview, a rejected save and retained publication inspection', async ({ page }) => {
    const f = await fixture(page);
    await workspaceTool(page, 'Course group library');
    await page.getByRole('button', { name: 'Build General education', exact: true }).click();
    const choice = page.getByLabel('Require completion on or after pursuit start', { exact: true });
    await expect(choice).not.toBeChecked();
    await choice.focus(); await page.keyboard.press('Space');
    await page.getByRole('button', { name: 'Requirements preview', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('Actual completion must be on or after the recorded pursuit start.');
    await page.getByRole('button', { name: 'Back to builder', exact: true }).click();
    await expect(choice).toBeChecked();
    let reject = true;
    await page.route(`**/sis/course-groups/${f.group}/save/`, async route => {
        if (reject) { reject = false; return route.fulfill({ status: 409, json: { error: 'Fictional changed group. Review your draft.' } }); }
        return route.fallback();
    });
    await page.getByRole('button', { name: 'Save group draft', exact: true }).click();
    await expect(page.getByRole('dialog').getByRole('alert')).toContainText('Fictional changed group.');
    await expect(choice).toBeChecked();
    await page.getByRole('button', { name: 'Save & review publication', exact: true }).click();
    await page.getByLabel('Reason for publication', { exact: true }).fill('Fictional pursuit completion policy.');
    await page.getByRole('button', { name: 'Prepare publication', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('Actual completion must be on or after the recorded pursuit start.');
    await page.getByRole('button', { name: 'Publish reviewed version', exact: true }).click();
    await page.getByRole('button', { name: 'Inspect version 2', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('Actual completion must be on or after the recorded pursuit start.');
    expect(f.groups.get(f.group).versions[0].definition.work_eligibility?.completed_since_pursuit_start).not.toBe(true);
    expect(f.groups.get(f.group).versions[1].definition.work_eligibility.completed_since_pursuit_start).toBe(true);
    expect(f.errors).toEqual([]);
});

test('pursuit completion can be explicitly disabled with keyboard and enlarged narrow-screen controls', async ({ page }) => {
    const f = await fixture(page);
    await workspaceTool(page, 'Course group library');
    await page.getByRole('button', { name: 'Build General education', exact: true }).click();
    const choice = page.getByLabel('Require completion on or after pursuit start', { exact: true });
    await page.setViewportSize({ width: 320, height: 1000 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    await choice.focus(); await page.keyboard.press('Space'); await expect(choice).toBeChecked();
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await choice.scrollIntoViewIfNeeded();
    await page.screenshot({ path: '/tmp/etsis-pursuit-completion-phone.png' });
    await page.keyboard.press('Space');
    await page.getByRole('button', { name: 'Save group draft', exact: true }).click();
    expect(f.calls.find(c => c.path.endsWith('/save/')).body.definition.work_eligibility.completed_since_pursuit_start).toBe(false);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test("course-age limit survives preview and rejects invalid months without losing the draft", async ({ page }) => {
    const f = await fixture(page);
    await workspaceTool(page, "Course group library");
    await page.getByRole("button", { name: "Build General education", exact: true }).click();
    const age = page.getByLabel("Maximum age before pursuit start (months, optional)", { exact: true });
    await expect(age).toHaveValue("");
    await age.fill("60");
    await page.getByRole("button", { name: "Requirements preview", exact: true }).click();
    await expect(page.getByRole("dialog")).toContainText("Maximum age: 60 calendar months before the recorded pursuit start");
    await page.getByRole("button", { name: "Back to builder", exact: true }).click();
    await expect(age).toHaveValue("60");
    await age.fill("0");
    await page.getByRole("button", { name: "Save group draft", exact: true }).click();
    await expect(page.locator("dialog [role=alert]")).toContainText("course-age limit of 1–1,200 whole months");
    expect(f.calls.some(call => call.path.endsWith("/save/"))).toBe(false);
    await expect(age).toHaveValue("0");
    await age.fill("60");
    await page.getByRole("button", { name: "Save group draft", exact: true }).click();
    expect(f.calls.find(call => call.path.endsWith("/save/")).body.definition.work_eligibility.max_age_months_at_pursuit_start).toBe(60);
    await page.setViewportSize({ width: 320, height: 1000 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});


test("sending-institution selection is lazy retained and accessible in the group builder", async ({page}) => {
    const f = await fixture(page);
    await workspaceTool(page, "Course group library");
    await page.getByRole("button", {name:"Build General education",exact:true}).click();
    expect(f.calls.some(c=>c.path.endsWith("/transfer-institutions/"))).toBe(false);
    await page.getByLabel("Find sending institutions (optional)", {exact:true}).fill("EXT");
    await page.getByRole("button", {name:"Find sending institutions",exact:true}).click();
    await page.getByRole("button", {name:"Use institution EXT",exact:true}).click();
    await expect(page.getByRole("button", {name:"Remove institution EXT",exact:true})).toBeVisible();
    await page.getByRole("button", {name:"Requirements preview",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("Transfer work must come from: EXT — Fictional college <b>literal</b>");
    await page.getByRole("button", {name:"Back to builder",exact:true}).click();
    await page.getByLabel("Count coursework from",{exact:true}).selectOption("institutional");
    await page.getByRole("button",{name:"Save group draft",exact:true}).click();
    await expect(page.locator("dialog [role=alert]")).toContainText("sending-institution list");
    expect(f.calls.some(c=>c.path.endsWith("/save/"))).toBe(false);
    await page.getByLabel("Count coursework from",{exact:true}).selectOption("any");
    await page.setViewportSize({width:320,height:1000});
    await accessible(page);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    await page.getByRole("button",{name:"Save group draft",exact:true}).click();
    expect(f.calls.find(c=>c.path.endsWith("/save/")).body.definition.work_eligibility.transfer_institutions)
        .toEqual([{id:id(98),code:"EXT",name:"Fictional college <b>literal</b>"}]);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});


test("review-date expiration preserves the builder draft through preview and validation", async ({page}) => {
    const f = await fixture(page);
    await workspaceTool(page, "Course group library");
    await page.getByRole("button",{name:"Build General education",exact:true}).click();
    const field=page.getByLabel("Maximum age at review (months, optional)",{exact:true});
    await expect(field).toHaveValue("");
    await field.fill("12");
    await page.getByRole("button",{name:"Requirements preview",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("Maximum age at review: 12 calendar months");
    await page.getByRole("button",{name:"Back to builder",exact:true}).click();
    await expect(field).toHaveValue("12");
    await field.fill("0");
    await page.getByRole("button",{name:"Save group draft",exact:true}).click();
    await expect(page.locator("dialog [role=alert]")).toContainText("review-date age limit of 1–1,200");
    expect(f.calls.some(c=>c.path.endsWith("/save/"))).toBe(false);
    await expect(field).toHaveValue("0");
    await field.fill("12");
    await page.setViewportSize({width:320,height:1000});
    await accessible(page);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    await page.getByRole("button",{name:"Save group draft",exact:true}).click();
    expect(f.calls.find(c=>c.path.endsWith("/save/")).body.definition.work_eligibility.max_age_months_at_evaluation).toBe(12);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});


test("requirement card origins survive preview save and publication", async ({page}) => {
    const f=await fixture(page);
    await workspaceTool(page,"Course group library");
    await page.getByRole("button",{name:"Build General education",exact:true}).click();
    const origin=page.getByLabel("Requirement 1 coursework origin",{exact:true});
    await expect(origin).toHaveValue("any");
    await origin.selectOption("institutional");
    await page.getByRole("group",{name:"Requirement 1 type",exact:true}).getByRole("button",{name:"Take credits",exact:true}).click();
    await page.getByLabel("Requirement 1 credits from this list",{exact:true}).fill("3");
    await page.getByRole("button",{name:"Requirements preview",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("Requirement 1: Institutional work only.");
    await page.getByRole("button",{name:"Back to builder",exact:true}).click();
    await expect(origin).toHaveValue("institutional");
    await expect(page.getByLabel("Count coursework from",{exact:true})).toHaveValue("any");
    await page.setViewportSize({width:320,height:1000});await accessible(page);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    await page.getByRole("button",{name:"Save group draft",exact:true}).click();
    await expect(page.locator(".audit-status")).toContainText("Course group draft saved.");
    expect(f.calls.find(c=>c.path.endsWith("/save/")).body.definition.rules[0].credit_origin).toBe("institutional");
    await page.getByRole("button",{name:"Save & review publication",exact:true}).click();
    await page.getByLabel("Reason for publication",{exact:true}).fill("Fictional institutional card approval.");
    await page.getByRole("button",{name:"Prepare publication",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("Requirement 1: Institutional work only.");
    await page.getByRole("button",{name:"Publish reviewed version",exact:true}).click();
    await page.getByRole("button",{name:"Inspect version 2",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("Requirement 1: Institutional work only.");
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});


test("requirement card grade floors survive preview save and publication", async ({page}) => {
    const f=await fixture(page);
    await workspaceTool(page,"Course group library");
    await page.getByRole("button",{name:"Build General education",exact:true}).click();
    const floor=page.getByLabel("Requirement 1 minimum grade points (optional)",{exact:true});
    await expect(floor).toHaveValue("");
    await floor.fill("2.675");
    await page.getByRole("button",{name:"Requirements preview",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("Requirement 1: Per-course minimum 2.675 grade points.");
    await page.getByRole("button",{name:"Back to builder",exact:true}).click();
    await expect(floor).toHaveValue("2.675");
    await floor.fill("4.001");
    await page.getByRole("button",{name:"Save group draft",exact:true}).click();
    expect(await floor.evaluate(input=>input.validity.rangeOverflow)).toBe(true);
    await expect(page.locator("dialog [role=alert]")).toContainText("A card grade minimum must stay within the selected grading maximum.");
    expect(f.calls.some(c=>c.path.endsWith("/save/"))).toBe(false);
    await floor.fill("2.675");
    await page.setViewportSize({width:320,height:1000});await accessible(page);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    await page.getByRole("button",{name:"Save group draft",exact:true}).click();
    await expect(page.locator(".audit-status")).toContainText("Course group draft saved.");
    expect(f.calls.find(c=>c.path.endsWith("/save/")).body.definition.rules[0].min_course_grade_points_milli).toBe(2675);
    await page.getByRole("button",{name:"Save & review publication",exact:true}).click();
    await page.getByLabel("Reason for publication",{exact:true}).fill("Fictional higher-grade card approval.");
    await page.getByRole("button",{name:"Prepare publication",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("Requirement 1: Per-course minimum 2.675 grade points.");
    await page.getByRole("button",{name:"Publish reviewed version",exact:true}).click();
    await page.getByRole("button",{name:"Inspect version 2",exact:true}).click();
    await expect(page.getByRole("dialog")).toContainText("Requirement 1: Per-course minimum 2.675 grade points.");
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

for (const stage of ['library', 'program', 'academic year', 'group editor']) {
    test(`late ${stage} reader cannot reopen the closed degree builder`, async ({ page }) => {
        const f = await fixture(page, { existing: true });
        let endpoint, begin;
        if (stage === 'library') {
            endpoint = '/sis/course-groups/page/'; begin = () => workspaceTool(page, 'Course group library');
        } else if (stage === 'group editor') {
            await workspaceTool(page, 'Course group library');
            endpoint = `/sis/course-groups/${f.group}/`; begin = () => page.getByRole('button', { name: 'Build General education', exact: true }).click();
        } else if (stage === 'academic year') {
            await openDegree(page); endpoint = '/sis/academic-years/'; begin = () => page.getByRole('button', { name: 'Set up an academic year', exact: true }).click();
        } else {
            await page.getByRole('link', { name: 'Programs', exact: true }).click(); await page.getByRole('button', { name: 'Computing', exact: true }).click();
            endpoint = `/sis/programs/${f.program}/degree-audits/page/`; begin = () => page.getByRole('button', { name: 'Degree audit requirements', exact: true }).click();
        }
        let release, start; const pending = new Promise(resolve => { start = resolve; }); const held = new Promise(resolve => { release = resolve; });
        await page.route(`**${endpoint}`, async route => { start(); await held; await route.fulfill({ json: { items: [], next_after: null } }); });
        await begin(); await pending; await page.getByRole('button', { name: 'Close builder', exact: true }).click(); await expect(page.getByRole('dialog')).toHaveCount(0);
        const finished = page.waitForResponse(response => new URL(response.url()).pathname === endpoint); release(); await finished;
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        await expect(page.getByRole('dialog')).toHaveCount(0); expect(f.errors).toEqual([]);
    });
}

test('program scale lookup checks the exact program and reference without changing the draft', async ({ page }) => {
    const f = await fixture(page, { existing: true });
    await openDegree(page, true);
    const button = name => page.getByRole('button', { name, exact: true });
    await button('Program grading scale').click();
    const reference = page.getByLabel('Grading approval reference', { exact: true });
    const reason = page.getByLabel('Reason for grading scale change', { exact: true });
    await reason.fill('Fictional unsubmitted change');
    const lookup = button('Find saved grading approval');
    const dialog = page.getByRole('dialog');
    let reads = 0;
    const operation = id(70);
    await page.route('**/grading-scale/receipt/', async route => {
        const body = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        expect(body).toEqual({ operation_id: operation });
        reads++;
        if (reads === 1) return route.fulfill({ status: 404, json: {} });
        if (reads === 5) return route.fulfill({ status: 403, json: {} });
        return route.fulfill({ json: { operation_id: reads === 2 ? id(72) : operation,
            version: 5, grade_count: 0, program_id: reads === 3 ? id(71) : f.program,
            inherits_global: true, recorded_at: '2026-08-01T12:00:00+00:00' } });
    });
    await reference.fill('wrong');
    await lookup.press('Enter');
    await expect(reference).toBeFocused();
    await expect(reference).toHaveAttribute('aria-invalid', 'true');
    await reference.fill(operation);
    for (let i = 1; i <= 3; i++) {
        await lookup.press('Enter');
        await expect.poll(() => reads).toBe(i);
        await expect(dialog.getByRole('alert')).toHaveText('The approval could not be verified. Check its reference and try again.');
        await expect(reason).toHaveValue('Fictional unsubmitted change');
        await expect(dialog).not.toContainText('Approved a return to the global scale.');
    }
    await lookup.press('Enter');
    await expect(dialog).toContainText('Approved a return to the global scale.');
    await expect(dialog).toContainText('Saved grading approval ' + operation + ' · version 5');
    await expect(reason).toHaveValue('Fictional unsubmitted change');
    await lookup.press('Enter');
    await expect(reference).toHaveCount(0);
    await expect(reason).toHaveCount(0);
    await expect(dialog).not.toContainText(operation);
    expect(f.calls.filter(item => item.path.endsWith('grading-scale/commit/'))).toHaveLength(0);
    expect(f.errors).toEqual([]);
});

test("program degree audit tests for two academic years show the readable report marked as a test", async ({ page }) => {
    const f = await fixture(page, { existing: true, secondYear: true, trialReport: true });
    const shots = process.env.ETSIS_DEGREE_AUDIT_SHOTS || null;
    await openDegree(page);
    for (const year of ["2026-2027", "2027-2028"]) {
        await page.setViewportSize({ width: 1280, height: 900 });
        await page.getByRole("button", { name: `Test ${year} audit`, exact: true }).click();
        await expect(page.getByRole("heading", { name: "Test a degree audit", exact: true })).toBeVisible();
        const lookup = page.getByLabel("Find a student by name or assigned ID", { exact: true });
        await lookup.fill("Example");
        await lookup.press("Enter");
        await page.getByRole("button", { name: "Fictional Learner <b>example</b> · S-EXAMPLE", exact: true }).click();
        await page.getByRole("button", { name: "Computing · 27/FA · active", exact: true }).click();
        await page.getByRole("button", { name: "Run temporary audit", exact: true }).click();
        const audit = page.getByRole("region", { name: "Test degree audit", exact: true });
        await expect(audit).toBeVisible();
        await expect(audit.locator("[data-degree-audit-test]")).toContainText("Test audit — not a student record");
        await expect(audit.locator("[data-degree-audit-test]")).toContainText("Student-specific exceptions are not applied.");
        await expect(audit).toContainText(`${year} working draft`);
        await expect(audit).not.toContainText("Unofficial degree audit. It does not confirm");
        await expect(audit.getByRole("heading", { name: "What the student would still need", exact: true })).toBeVisible();
        await expect(audit.locator(".degree-audit-badge--in_progress").first()).toBeVisible();
        await expect(audit.locator("b")).toHaveCount(0);
        await audit.getByRole("button", { name: "Not completed", exact: true }).click();
        await expect(audit.getByRole("button", { name: "Not completed", exact: true })).toHaveAttribute("aria-pressed", "true");
        await audit.getByRole("button", { name: "All", exact: true }).click();
        const download = page.waitForEvent("download");
        await audit.getByRole("button", { name: "Download PDF", exact: true }).click();
        expect((await download).suggestedFilename()).toBe("test-degree-audit.pdf");
        const pdf = f.calls.filter(c => c.path.endsWith("/test/pdf/")).at(-1);
        expect(pdf).toMatchObject({ csrf: "fictional-test-token", body: { source: "draft", student_id: id(90), assignment_id: id(91) } });
        expect(pdf.path).toBe(`/sis/degree-audits/${year === "2026-2027" ? id(300) : id(3)}/test/pdf/`);
        await accessible(page);
        if (shots) await page.screenshot({ path: `${shots}/trial-${year}-desktop.png`, fullPage: true });
        await page.setViewportSize({ width: 375, height: 812 });
        await accessible(page);
        if (shots) await page.screenshot({ path: `${shots}/trial-${year}-narrow.png`, fullPage: true });
        await page.setViewportSize({ width: 1280, height: 900 });
        await page.getByRole("button", { name: "Back to test setup", exact: true }).click();
        await page.getByRole("button", { name: "Choose another degree audit", exact: true }).click();
    }
    expect(f.calls.some(c => /\/(save|publish|review|assign)\/$/.test(c.path))).toBe(false);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});
