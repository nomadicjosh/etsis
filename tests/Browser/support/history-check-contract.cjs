/* Fictional verifier responses retain the actual route/scope/reference contract. */
const routes={person:['person_profile','person_reference'],ssn:['person_ssn','person_reference'],student:['student_academic_inputs','student_reference'],credit:['academic_credit','credit_reference'],account:['financial_account','account_reference'],application:['admissions_application','application_reference'],standing:['student_standing','pursuit_reference'],load:['enrollment_load_determination','determination_reference'],advisors:['student_advisors','pursuit_reference'],requirements:['student_degree_requirements','pursuit_reference'],progress:['recorded_degree_progress','progress_record_reference'],waitlist:['waitlist_entry','waitlist_reference'],course:['course_publication','course_reference'],section:['section_publication','section_reference'],program:['program_publication','program_reference'],group:['group_publication','group_reference'],curriculum:['curriculum_publication','curriculum_reference'],meetingplan:['section_meeting_plan','section_reference'],gradpolicy:['graduate_registration_policy','policy_reference'],graduate:['graduate_course_approvals','pursuit_reference'],primary:['employment_primary_position','primary_position_reference'],position:['employment_position','position_reference'],time:['timesheet_decision','time_entry_reference']};
function historyCheckResult(path,payload){
    const match=/^\/sis\/history-checks\/([^/]+)\/([^/]+)\/run\/$/.exec(path);
    if(!match||!payload?.result||!routes[match[1]])return payload;
    const [scope,key]=routes[match[1]];
    return{event_limit:200,...payload,result:{scope,[key]:match[2],records_changed:false,...payload.result}};
}
module.exports={historyCheckResult,routes};
