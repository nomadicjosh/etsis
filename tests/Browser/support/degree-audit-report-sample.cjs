/* Fictional server-derived degree audit report used by mock browser specs. */
const row = (course_code, course_title, status, extra = {}) => ({
    course_code, course_title, term_code: '26/FA', grade: 'A', credits_milli: 3000, transfer: false, status, ...extra,
});
module.exports = {
    program: { name: 'B.S. Computing <b>fictional</b>', academic_year_code: '2026-2027', version: 1, kind: 'degree' },
    outcome: 'infeasible',
    placement_established: false,
    history_gaps: false,
    progress: {
        groups_total: 3, groups_completed: 1, requirements_total: 5, requirements_met: 3, requirements_percent: 60,
        credits_required_milli: 120000, credits_earned_milli: 45000, credits_in_progress_milli: 6000, credits_percent: 37,
    },
    minimums: [
        { key: 'min_credits_milli', status: 'below_minimum', required_milli: 120000, actual_milli: 45000 },
        { key: 'min_cumulative_gpa_milli', status: 'satisfied', required_milli: 2000, actual_milli: 3500 },
        { key: 'min_overall_gpa_milli', status: 'not_required', required_milli: null, actual_milli: 3500 },
    ],
    still_needed: [
        { kind: 'group', group: 'Major core <b>fictional</b>', status: 'in_progress', requirement_type: 'credits',
            credit_shortfall_milli: 6000, course_shortfall: 0, required_credits_milli: 12000, required_courses: 0,
            competing: false, courses: [{ course_code: 'CS.301', course_title: 'Fictional Systems' }], more_courses: 0 },
        { kind: 'group', group: 'Electives', status: 'not_started', requirement_type: 'courses',
            credit_shortfall_milli: 0, course_shortfall: 2, required_credits_milli: 0, required_courses: 2,
            competing: false, courses: [], more_courses: 0 },
        { kind: 'minimum', key: 'min_credits_milli', required_milli: 120000, actual_milli: 45000, shortfall_milli: 75000 },
    ],
    groups: [
        { name: 'General education', status: 'completed', requirement_type: 'credits', required_credits_milli: 6000,
            required_courses: 0, applied_credits_milli: 6000, applied_courses: 2, available_credits_milli: null,
            available_courses: null, minimum_grade_points_milli: 2000, minimum_average_gpa_milli: null, adjusted: true,
            rows: [
                row('ENG.101', 'Fictional Writing', 'completed'),
                row('HIS.110', 'Fictional History', 'completed', { fulfills: 'HIS.101', transfer: true, grade: 'B' }),
            ] },
        { name: 'Major core <b>fictional</b>', status: 'in_progress', requirement_type: 'credits',
            required_credits_milli: 12000, required_courses: 0, applied_credits_milli: null, applied_courses: null,
            available_credits_milli: 6000, available_courses: 2, minimum_grade_points_milli: null,
            minimum_average_gpa_milli: null, adjusted: false,
            rows: [
                row('CS.101', 'Fictional Programming', 'eligible'),
                row('CS.201', 'Fictional Data Structures', 'in_progress', { grade: 'IP', term_code: '27/SP' }),
                row('CS.150', 'Fictional Discrete Math', 'not_counted', { grade: 'D', match_status: 'insufficient_grade' }),
                row('CS.301', 'Fictional Systems', 'needed', { term_code: null, grade: null, credits_milli: null }),
            ] },
        { name: 'Electives', status: 'not_started', requirement_type: 'courses', required_credits_milli: 0,
            required_courses: 2, applied_credits_milli: null, applied_courses: null, available_credits_milli: 0,
            available_courses: 0, minimum_grade_points_milli: null, minimum_average_gpa_milli: null, adjusted: false,
            rows: [] },
    ],
    unused: [],
    adjustments: [
        { kind: 'substitution', group: 'General education', required_course: 'HIS.101', required_title: 'Fictional Survey',
            used_course: 'HIS.110', used_title: 'Fictional History' },
        { kind: 'waiver', group: 'General education', required_course: 'MATH.090', required_title: 'Fictional Prep' },
    ],
    truncated: false,
};
