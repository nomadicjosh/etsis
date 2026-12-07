<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'Complete all' => trans('Complete all'),
    'Complete any one' => trans('Complete any one'),
    'Complete at least {count}' => trans('Complete at least {count}'),
    'Requirement {number}' => trans('Requirement {number}'),
    'Arrange prerequisite rule' => trans('Arrange prerequisite rule'),
    'EDIT DRAFT' => trans('EDIT DRAFT'),
    'Complete a chosen number' => trans('Complete a chosen number'),
    'Branches needed' => trans('Branches needed'),
    (
        'Enter a count from one through the number of branches.'
    ) => trans(
        'Enter a count from one through the number of branches.'
    ),
    'Rule branch {number}' => trans('Rule branch {number}'),
    'Branch {number}' => trans('Branch {number}'),
    'Overall rule' => trans('Overall rule'),
    'Nested branch {number}.{position}' => trans('Nested branch {number}.{position}'),
    (
        'Select items within the same branch to group them.'
    ) => trans(
        'Select items within the same branch to group them.'
    ),
    '{name} moved.' => trans('{name} moved.'),
    'Move {name} up' => trans('Move {name} up'),
    'Move {name} down' => trans('Move {name} down'),
    'Group selected' => trans('Group selected'),
    'Select at least two items within this branch.' => trans('Select at least two items within this branch.'),
    (
        'Use no more than five rule levels and 199 rule items.'
    ) => trans(
        'Use no more than five rule levels and 199 rule items.'
    ),
    (
        'Items grouped. Choose whether all or some items are needed in the new branch.'
    ) => trans(
        'Items grouped. Choose whether all or some items are needed in the new branch.'
    ),
    'Ungroup' => trans('Ungroup'),
    (
        'Branch ungrouped. Review the overall rule before saving.'
    ) => trans(
        'Branch ungrouped. Review the overall rule before saving.'
    ),
    'Ungroup branch {number}' => trans('Ungroup branch {number}'),
    (
        'Select neighboring requirements and group them to build routes such as A and either B or'
        . ' C. Each requirement appears once. Course counts and grade minima stay in the '
        . 'requirement cards.'
    ) => trans(
        'Select neighboring requirements and group them to build routes such as A and either B or'
        . ' C. Each requirement appears once. Course counts and grade minima stay in the '
        . 'requirement cards.'
    ),
    'Back to requirements' => trans('Back to requirements'),
    (
        'Nested rule updated in the draft. Save before reviewing publication.'
    ) => trans(
        'Nested rule updated in the draft. Save before reviewing publication.'
    ),
    (
        'The prerequisite save is still in progress. Keep this draft open until its reply '
        . 'arrives.'
    ) => trans(
        'The prerequisite save is still in progress. Keep this draft open until its reply '
        . 'arrives.'
    ),
    'Course prerequisites' => trans('Course prerequisites'),
    'ACADEMIC CATALOG' => trans('ACADEMIC CATALOG'),
    (
        'The save result is unknown. Compare current requirements before saving again.'
    ) => trans(
        'The save result is unknown. Compare current requirements before saving again.'
    ),
    (
        'Compare current requirements before saving again. Your unfinished draft has been kept.'
    ) => trans(
        'Compare current requirements before saving again. Your unfinished draft has been kept.'
    ),
    'Return to prerequisite draft' => trans('Return to prerequisite draft'),
    'Loading current prerequisite requirements…' => trans('Loading current prerequisite requirements…'),
    'Retry prerequisite read' => trans('Retry prerequisite read'),
    (
        'Requirements could not be read. Your unfinished draft is still here.'
    ) => trans(
        'Requirements could not be read. Your unfinished draft is still here.'
    ),
    'No prerequisite courses are required.' => trans('No prerequisite courses are required.'),
    'Requirement {number}: {courses}' => trans('Requirement {number}: {courses}'),
    'Course label unavailable' => trans('Course label unavailable'),
    (
        'Courses required: {count}; minimum grade points: {points}; maximum age: {age}.'
    ) => trans(
        'Courses required: {count}; minimum grade points: {points}; maximum age: {age}.'
    ),
    'Co-requisites: {courses}' => trans('Co-requisites: {courses}'),
    'None' => trans('None'),
    'Requirements needed: {count}' => trans('Requirements needed: {count}'),
    'Compare prerequisite requirements' => trans('Compare prerequisite requirements'),
    (
        'The unfinished prerequisite draft was replaced with current requirements.'
    ) => trans(
        'The unfinished prerequisite draft was replaced with current requirements.'
    ),
    (
        'Current source selected. Check your unfinished draft before saving or reviewing '
        . 'publication.'
    ) => trans(
        'Current source selected. Check your unfinished draft before saving or reviewing '
        . 'publication.'
    ),
    (
        'Current requirements show what is saved now. They do not confirm whether an interrupted '
        . 'save was accepted.'
    ) => trans(
        'Current requirements show what is saved now. They do not confirm whether an interrupted '
        . 'save was accepted.'
    ),
    'Current saved requirements' => trans('Current saved requirements'),
    'Your unfinished prerequisite draft' => trans('Your unfinished prerequisite draft'),
    (
        'Use current source and keep my prerequisite draft'
    ) => trans(
        'Use current source and keep my prerequisite draft'
    ),
    (
        'Replace prerequisite draft with current requirements'
    ) => trans(
        'Replace prerequisite draft with current requirements'
    ),
    'Requirement {number} · {count} of: ' => trans('Requirement {number} · {count} of: '),
    'EDIT DRAFT → REVIEW PUBLICATION' => trans('EDIT DRAFT → REVIEW PUBLICATION'),
    'Save requirements' => trans('Save requirements'),
    (
        'Requirements saved. Later unfinished edits have been kept.'
    ) => trans(
        'Requirements saved. Later unfinished edits have been kept.'
    ),
    'Entry requirements saved.' => trans('Entry requirements saved.'),
    'Review course publication' => trans('Review course publication'),
    'Back to prerequisites' => trans('Back to prerequisites'),
    'Add requirement' => trans('Add requirement'),
    'Requirements needed' => trans('Requirements needed'),
    (
        'Follow the nested rule below. Each numbered requirement keeps its course count and grade'
        . ' minimum; co-requisites stay separate.'
    ) => trans(
        'Follow the nested rule below. Each numbered requirement keeps its course count and grade'
        . ' minimum; co-requisites stay separate.'
    ),
    (
        'Meet every prerequisite requirement below. Co-requisites are always checked separately.'
    ) => trans(
        'Meet every prerequisite requirement below. Co-requisites are always checked separately.'
    ),
    (
        'Meet at least {count} of {total} requirements. Each requirement keeps its own course '
        . 'count and grade minimum. Co-requisites remain required.'
    ) => trans(
        'Meet at least {count} of {total} requirements. Each requirement keeps its own course '
        . 'count and grade minimum. Co-requisites remain required.'
    ),
    'the chosen number' => trans('the chosen number'),
    'Saving prerequisite requirements…' => trans('Saving prerequisite requirements…'),
    (
        'Check the overall requirement count, each course count and optional grade-point minimum '
        . 'before saving.'
    ) => trans(
        'Check the overall requirement count, each course count and optional grade-point minimum '
        . 'before saving.'
    ),
    'Save your choices before reviewing publication.' => trans('Save your choices before reviewing publication.'),
    'Saved choices are ready for publication review.' => trans('Saved choices are ready for publication review.'),
    (
        'Use Simple rule before removing a requirement from a nested rule.'
    ) => trans(
        'Use Simple rule before removing a requirement from a nested rule.'
    ),
    'Remove' => trans('Remove'),
    'Remove {course} from requirement {number}' => trans('Remove {course} from requirement {number}'),
    'course' => trans('course'),
    (
        'Complete at least {count} of these {total} distinct courses.'
    ) => trans(
        'Complete at least {count} of these {total} distinct courses.'
    ),
    'Complete any one of these courses.' => trans('Complete any one of these courses.'),
    'Complete this course.' => trans('Complete this course.'),
    'Courses required' => trans('Courses required'),
    'Minimum grade points' => trans('Minimum grade points'),
    (
        'Optional. Leave blank for any passing grade. Use grade points from the grading '
        . 'definitions, not a percentage or GPA total. Applies to each course counted in this '
        . 'requirement.'
    ) => trans(
        'Optional. Leave blank for any passing grade. Use grade points from the grading '
        . 'definitions, not a percentage or GPA total. Applies to each course counted in this '
        . 'requirement.'
    ),
    'Add course' => trans('Add course'),
    'Remove requirement' => trans('Remove requirement'),
    'Remove requirement {number}' => trans('Remove requirement {number}'),
    'Co-requisites' => trans('Co-requisites'),
    (
        'Require all courses listed here. Students may register for them together in the same '
        . 'term. Institutional registration policy controls whether qualifying prior completion '
        . 'also counts. Previously completed courses are not registered or charged again.'
    ) => trans(
        'Require all courses listed here. Students may register for them together in the same '
        . 'term. Institutional registration policy controls whether qualifying prior completion '
        . 'also counts. Previously completed courses are not registered or charged again.'
    ),
    'Remove co-requisite {course}' => trans('Remove co-requisite {course}'),
    'Add co-requisite' => trans('Add co-requisite'),
    'No co-requisites are required.' => trans('No co-requisites are required.'),
    (
        'Choose the required courses within each requirement, then decide whether all '
        . 'requirements or alternative routes qualify. A completed course can satisfy more than one'
        . ' requirement.'
    ) => trans(
        'Choose the required courses within each requirement, then decide whether all '
        . 'requirements or alternative routes qualify. A completed course can satisfy more than one'
        . ' requirement.'
    ),
    (
        'For example: MATH.101 or MATH.110, plus ENG.101. Only verified passing coursework '
        . 'allowed for the student\'s program pursuit can satisfy these choices. '
    ) => trans(
        'For example: MATH.101 or MATH.110, plus ENG.101. Only verified passing coursework '
        . 'allowed for the student\'s program pursuit can satisfy these choices. '
    ),
    (
        'Draft edits leave earlier publications and student records unchanged.'
    ) => trans(
        'Draft edits leave earlier publications and student records unchanged.'
    ),
    'Overall prerequisite rule' => trans('Overall prerequisite rule'),
    'Allow alternative requirements' => trans('Allow alternative requirements'),
    'Arrange rule' => trans('Arrange rule'),
    'Add a prerequisite requirement first.' => trans('Add a prerequisite requirement first.'),
    'Simple rule' => trans('Simple rule'),
    (
        'The draft now requires every listed requirement. Review before saving.'
    ) => trans(
        'The draft now requires every listed requirement. Review before saving.'
    ),
    'Compare current requirements' => trans('Compare current requirements'),
    'Choose a co-requisite' => trans('Choose a co-requisite'),
    'Choose a prerequisite course' => trans('Choose a prerequisite course'),
    'COURSE CHOICES' => trans('COURSE CHOICES'),
    'Search courses' => trans('Search courses'),
    'Find a course' => trans('Find a course'),
    (
        'Each course appears once within this requirement. Courses used by other requirements '
        . 'remain available. Your unsaved choices are kept while searching.'
    ) => trans(
        'Each course appears once within this requirement. Courses used by other requirements '
        . 'remain available. Your unsaved choices are kept while searching.'
    ),
    'Loading prerequisite course choices…' => trans('Loading prerequisite course choices…'),
    (
        'No available courses on this page. Try another search or page.'
    ) => trans(
        'No available courses on this page. Try another search or page.'
    ),
    'Choose {code}' => trans('Choose {code}'),
    (
        'Use up to 100 distinct courses and 500 total choices.'
    ) => trans(
        'Use up to 100 distinct courses and 500 total choices.'
    ),
    'Previous courses' => trans('Previous courses'),
    'More courses' => trans('More courses'),
    (
        'Narrow the course search before continuing beyond fifty pages.'
    ) => trans(
        'Narrow the course search before continuing beyond fifty pages.'
    ),
    'Retry course choices' => trans('Retry course choices'),
    (
        'Course choices could not be read. Your unfinished requirements have been kept.'
    ) => trans(
        'Course choices could not be read. Your unfinished requirements have been kept.'
    ),
    'Nested prerequisite rule' => trans('Nested prerequisite rule'),
    (
        'Meet {count} of {total} prerequisite requirements'
    ) => trans(
        'Meet {count} of {total} prerequisite requirements'
    ),
    '{count} co-requisite courses' => trans('{count} co-requisite courses'),
    'Meet the course counts in {count} requirements' => trans('Meet the course counts in {count} requirements'),
    (
        'Complete one course from each of {count} requirements'
    ) => trans(
        'Complete one course from each of {count} requirements'
    ),
    (
        'Current catalog labels; this publication retains the course identities and choice '
        . 'groups.'
    ) => trans(
        'Current catalog labels; this publication retains the course identities and choice '
        . 'groups.'
    ),
    'At least {count} of: ' => trans('At least {count} of: '),
    ' OR ' => trans(' OR '),
    (
        ' · Minimum {points} grade points per counted course'
    ) => trans(
        ' · Minimum {points} grade points per counted course'
    ),
    'Co-requisites — all required' => trans('Co-requisites — all required'),
];
