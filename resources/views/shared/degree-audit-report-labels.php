<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Degree audit'),
    'eyebrow' => trans('Your requirements at a glance'),
    'program_version' => trans('{year} catalog · Version {version}'),
    'as_of' => trans('As of {date}'),
    'unofficial' => trans('Unofficial degree audit. It does not confirm graduation eligibility or an awarded degree.'),
    'saved_eyebrow' => trans('Saved review · as it was then'),
    'saved_notice' => trans('Saved degree audit. These explanations were kept when this review was saved; later '
        . 'grades, courses and catalog changes do not change them.'),
    'in_progress_not_listed_one' => trans('1 in-progress course at this review is not listed individually.'),
    'in_progress_not_listed' => trans('{count} in-progress courses at this review are not listed individually.'),
    'test_title' => trans('Test degree audit'),
    'test_eyebrow' => trans('Runtime test · not saved'),
    'test_notice' => trans('Test audit — not a student record. It saves nothing and does not change the student\'s '
        . 'requirements, credits, grades or approvals.'),
    'test_source_draft' => trans('{year} working draft'),
    'test_source_publication' => trans('{year} published version {version}'),
    'test_still_needed_heading' => trans('What the student would still need'),
    'test_exceptions' => trans('Approved exceptions for the assigned publication are applied.'),
    'test_no_exceptions' => trans('Student-specific exceptions are not applied.'),
    'download_preparing' => trans('Preparing the PDF…'),
    'download_ready' => trans('The PDF download has started.'),
    'download_failed' => trans('The PDF could not be prepared. Try again.'),
    'test_download_pdf_help' => trans('Saves a copy of this test result as a PDF file marked as a test.'),
    'history_gaps' => trans('Earlier history is unknown for some records. This audit uses known current facts.'),
    'print' => trans('Print'),
    'download_pdf' => trans('Download PDF'),
    'download_pdf_help' => trans('Saves an unofficial copy of this audit as a PDF file.'),
    'progress_heading' => trans('Overall progress'),
    'requirements_progress' => trans('Requirements'),
    'requirements_progress_value' => trans('{met} of {total} requirements met ({percent}%)'),
    'credits_progress' => trans('Credits'),
    'credits_progress_value' => trans('{earned} of {required} credits earned ({percent}%)'),
    'credits_in_progress' => trans('{credits} more credits in progress'),
    'credits_unavailable' => trans('Credit total needs review'),
    'still_needed_heading' => trans('What you still need'),
    'still_needed_none' => trans('Every requirement in this audit is met.'),
    'still_needed_group_credits' => trans('{group}: {credits} more credits'),
    'still_needed_group_courses' => trans('{group}: {courses} more courses'),
    'still_needed_group_competing' => trans(
        '{group}: your courses can meet this group, but they are also needed by another group. '
        . 'Ask your advisor how they will be applied.'
    ),
    'still_needed_group_review' => trans('{group}: the registrar needs to review this group.'),
    'still_needed_group_open' => trans('{group}: not yet complete'),
    'still_needed_courses' => trans('Required courses still needed: {courses}'),
    'still_needed_more_courses' => trans('and {count} more'),
    'still_needed_minimum' => trans('{label}: {actual} of {required} required'),
    'still_needed_minimum_review' => trans('{label}: the registrar needs to review this minimum.'),
    'still_needed_placement_review' => trans(
        'Course groups could not be fully checked. Contact your registrar or advisor.'
    ),
    'minimums' => [
        'min_credits_milli' => trans('Earned credits'),
        'min_resident_milli' => trans('Institutional residency credits'),
        'min_cumulative_gpa_milli' => trans('Cumulative GPA'),
        'min_overall_gpa_milli' => trans('Overall GPA'),
        'min_final_resident_milli' => trans('Final credits earned here'),
    ],
    'minimums_heading' => trans('Degree minimums'),
    'minimum_statuses' => [
        'satisfied' => trans('Met'),
        'below_minimum' => trans('Not met'),
        'unknown' => trans('Needs review'),
        'not_required' => trans('Not required'),
    ],
    'legend_heading' => trans('Legend'),
    'statuses' => [
        'completed' => trans('Completed'),
        'in_progress' => trans('In progress'),
        'not_started' => trans('Not started'),
        'review' => trans('Needs review'),
    ],
    'row_statuses' => [
        'completed' => trans('{credits} credits completed'),
        'completed_plain' => trans('Completed'),
        'in_progress' => trans('In progress'),
        'eligible' => trans('Completed · counts toward this group'),
        'applied_elsewhere' => trans('Applied to {group}'),
        'waived' => trans('Waived'),
        'needed' => trans('Still needed'),
        'not_counted' => trans('Does not count'),
        'not_needed' => trans('Not needed'),
        'not_applied' => trans('Not applied'),
    ],
    // Why each course counts or does not; one plain sentence per explanation code.
    'explanations' => [
        'applied' => trans('Counts toward this group ({credits} credits).'),
        'applied_plain' => trans('Counts toward this group.'),
        'substituted' => trans('Counts in place of {course} through an approved substitution.'),
        'publication_acceptance' => trans('Counts as {course} through an accepted course version.'),
        'waived' => trans('This requirement is waived for this program. A waiver earns no credit.'),
        'in_progress' => trans('Not graded yet. It counts here if you complete it with the required grade.'),
        'eligible' => trans('Can count toward this group. How courses are shared between groups is not settled yet.'),
        'used_elsewhere' => trans('Counts toward {group} instead.'),
        'not_needed' => trans('Not needed here: other courses already meet this group.'),
        'needed' => trans('Required for this group and not completed yet.'),
        'grade_below_minimum' => trans(
            'Grade {grade} ({earned} grade points) is below the {required} grade points this requirement needs.'
        ),
        'grade_below_minimum_plain' => trans('The grade is below the minimum this requirement needs.'),
        'not_passing' => trans('Grade {grade} is not a passing grade.'),
        'not_passing_plain' => trans('The recorded grade is not a passing grade.'),
        'no_credit' => trans('No credit was earned for this course.'),
        'audited' => trans('Audited courses do not count toward requirements.'),
        'dropped' => trans('Dropped courses do not count toward requirements.'),
        'voided' => trans('This credit was voided and cannot count.'),
        'source_rule' => trans(
            'This group accepts credit only from certain sources, and this course does not qualify.'
        ),
        'time_rule' => trans('Completed outside the time limit this group allows.'),
        'reserved_elsewhere' => trans('An approved plan reserves this course for another requirement.'),
        'sequence_rule' => trans(
            'This group requires another course to be completed in an earlier term first, and it was not.'
        ),
        'needs_review' => trans('The registrar needs to review this course before it can count here.'),
        'not_on_any_list' => trans(
            'Not on the list for any course group. It may still count toward total credits and GPA.'
        ),
        'in_group' => trans('{group}: {text}'),
    ],
    // More specific wording for a few match details; others use the general sentence for their code.
    'explanation_details' => [
        'origin_excluded' => trans('This group requires credit from a different source (for example, institutional '
            . 'or transfer credit).'),
        'requirement_origin_excluded' => trans('No requirement in this group accepts credit from this course\'s '
            . 'source.'),
        'transfer_institution_excluded' => trans('This group accepts transfer credit only from listed institutions.'),
        'completed_before_window' => trans('Completed before the period this group accepts.'),
        'completed_after_window' => trans('Completed after the period this group accepts.'),
        'completed_before_pursuit_start' => trans(
            'Completed before this program started. This group accepts only later work.'
        ),
        'completion_expired' => trans('Too old: this course is past the age limit this group allows.'),
        'completion_too_old' => trans('Too old: this course was past the age limit when this program started.'),
        'course_version_differs' => trans(
            'Taken under a different version of the course. The registrar needs to review it.'
        ),
        'scale_differs' => trans(
            'Graded under a different grading scale. The registrar needs to compare it; no conversion is assumed.'
        ),
        'approval_conflict' => trans('Course approvals conflict. The registrar needs to review it.'),
    ],
    'group_still_needed' => [
        'credits' => trans('Still needed: {credits} more credits.'),
        'courses' => trans('Still needed: {courses} more courses.'),
        'competing' => trans('Your courses can meet this group, but another group needs them too. Ask your advisor '
            . 'how they will be applied.'),
        'review' => trans('Still needed: the registrar needs to review this group.'),
        'open' => trans('Still needed: this group is not complete yet.'),
    ],
    'transfer' => trans('Transfer'),
    'transfer_marker' => trans('T'),
    'fulfills' => trans('Fulfills {course}'),
    'filter_label' => trans('Show courses'),
    'filters' => [
        'all' => trans('All'),
        'completed' => trans('Completed'),
        'not_completed' => trans('Not completed'),
    ],
    'filter_status' => trans('Showing {filter} courses.'),
    'group_requirement_credits' => trans('{applied} of {required} credits applied'),
    'group_requirement_courses' => trans('{applied} of {required} courses applied'),
    'group_required_credits' => trans('{required} credits required'),
    'group_required_courses' => trans('{required} courses required'),
    'group_grade_floor' => trans('Minimum course grade points: {points}'),
    'group_average' => trans('Minimum group GPA: {gpa}'),
    'group_average_met' => trans('Group GPA {gpa} meets the minimum of {required}'),
    'group_average_below' => trans('Group GPA {gpa} is below the minimum of {required}; best eligible grade {best}'),
    'group_average_review' => trans('Minimum group GPA {required}: needs review'),
    'group_average_pending' => trans('Minimum group GPA {required}: checked after courses are placed'),
    'group_limit_pass_fail' => trans('At most {limit} pass/fail credits count'),
    'group_limit_transfer' => trans('At most {limit} transfer credits count'),
    'group_limit_counted' => trans('{counted} of {placed} placed here count'),
    'group_sequence' => trans('{first} before {then}'),
    'group_sequence_same_term' => trans('{first} before or with {then}'),
    'group_sequence_status' => [
        'met' => trans('met'),
        'not_followed' => trans('not followed'),
        'needs_review' => trans('needs review'),
        'not_applicable' => trans('applies once {then} is completed'),
        'waived' => trans('waived by an approved exception'),
    ],
    'group_adjusted' => trans('Exception applied'),
    'group_toggle_show' => trans('Show courses for {group}'),
    'group_toggle_hide' => trans('Hide courses for {group}'),
    'group_empty' => trans('No courses apply to this group yet.'),
    'group_filtered_empty' => trans('No courses match this filter.'),
    'table_caption' => trans('Courses for {group}'),
    'columns' => [
        'course' => trans('Course'),
        'title' => trans('Title'),
        'term' => trans('Term'),
        'grade' => trans('Grade'),
        'credits' => trans('Credits'),
        'status' => trans('Status'),
        'requirement' => trans('Requirement'),
    ],
    'not_recorded' => trans('—'),
    'groups_heading' => trans('Course groups'),
    'unused_heading' => trans('Courses not applied anywhere'),
    'unused_help' => trans('These completed courses are not applied to a course group. Each row says why. They may '
        . 'still count toward your total credits and GPA.'),
    'unused_caption' => trans('Completed courses not applied to a course group'),
    'adjustments_heading' => trans('Substitutions, waivers and exceptions'),
    'adjustments_caption' => trans('Approved substitutions, waivers and exceptions'),
    'adjustment_columns' => [
        'group' => trans('Applies to'),
        'kind' => trans('Type'),
        'required' => trans('Required course or minimum'),
        'used' => trans('Used instead'),
    ],
    'adjustment_kinds' => [
        'substitution' => trans('Substitution'),
        'publication_acceptance' => trans('Accepted course version'),
        'waiver' => trans('Waiver'),
        'reduction' => trans('Reduced minimum'),
    ],
    'reduction_detail' => trans('{published} reduced to {required}'),
    'reduction_keys' => [
        'min_credits_milli' => trans('Required credits'),
        'min_gpa_milli' => trans('Minimum group GPA'),
        'min_courses' => trans('Required courses'),
        'min_course_grade_points_milli' => trans('Minimum course grade points'),
    ],
    'truncated' => trans('This audit is long. Some course rows are not shown; ask your registrar for a full review.'),
    'student' => trans('Student'),
    'student_id' => trans('Student ID'),
    'institution_unconfigured' => trans('Institution'),
    'program' => trans('Program'),
    'catalog' => trans('Catalog'),
    'details_heading' => trans('How this review was calculated'),
    'combined_title' => trans('Combined degree audit'),
    'specialization_title' => trans('Specialization audit'),
    'parent_program' => trans('Parent program'),
    'summary_heading' => trans('Summary by component'),
    'summary_caption' => trans('Overall status of each curriculum component'),
    'summary_columns' => [
        'component' => trans('Component'),
        'requirements' => trans('Requirements met'),
        'status' => trans('Overall status'),
    ],
    'summary_requirements' => trans('{met} of {total}'),
    'summary_note' => trans(
        'Each component keeps its own requirements. Earned credits and GPA are not added across components.'
    ),
    'generated_at' => trans('Generated {time}'),
    'unofficial_mark' => trans('Unofficial'),
    'download_combined_pdf' => trans('Download combined PDF'),
    'download_combined_pdf_help' => trans(
        'Saves an unofficial copy of the degree and every selected specialization as one PDF file.'
    ),
];
