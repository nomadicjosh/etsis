<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

return [
    'title' => trans_html('Course registration'),
    'loading_context' => trans_html('Loading your current registration access…'),
    'failed_context' => trans_html('Your registration access could not be read. Retry the current overview.'),
    'find_enrollment' => trans_html('Find a registered section by enrollment reference'),
    'enrollment_reference' => trans_html('Enrollment reference'),
    'enrollment_invalid' => trans_html('Enter a 26-character enrollment reference.'),
    'enrollment_submit' => trans_html('Find registered section'),
    'enrollment_found' => trans_html('Showing the selected enrollment. Your planned schedule is unchanged.'),
    'older_sections' => trans_html('Older registered sections'),
    'newer_sections' => trans_html('Newer registered sections'),
    'latest_sections' => trans_html('Return to latest registered sections'),
    'sections_page' => trans_html('Registered sections, page {page}. Your planned schedule is unchanged.'),
    'sections_changed' => trans_html('The list changed. Refresh registered sections to start again.'),
    'refresh_sections' => trans_html('Refresh registered sections'),
    'refreshing_sections' => trans_html('Checking your registered sections…'),
    'sections_updated' => trans_html('Registered sections updated. Your planned schedule is unchanged.'),
    'sections_failed' => trans_html('Could not update your sections. The previous list is still shown. Try again.'),
    'retry_context' => trans_html('Retry registration overview'),
    'denied' => trans_html(
        'Private registration details and your schedule draft have been cleared because current access '
        . 'could not be verified. Reload this page to check your current access.'
    ),
    'catalog_title' => trans_html('Find your next course'),
    'term' => trans_html('Academic term'),
    'search_terms' => trans_html('Search all academic terms'),
    'term_code' => trans_html('Full or partial term code'),
    'find_terms' => trans_html('Find terms'),
    'more_terms' => trans_html('Next matching terms'),
    'loading_terms' => trans_html('Looking for matching terms…'),
    'failed_terms' => trans_html('Could not load matching terms. Your selection is unchanged. Try again.'),
    'empty_terms' => trans_html('No matching terms. Try another code.'),
    'choose_term' => trans_html('Choose a matching term to update the selection below.'),
    'use_term' => trans_html('Choose {code}'),
    'all_terms' => trans_html('All terms'),
    'query' => trans_html('Course code or title'),
    'placeholder' => trans_html('Find a course'),
    'find' => trans_html('Find sections'),
    'filters_help' => trans_html(
        'Results use your last submitted filters. Submit changed filters to start a new search.'
    ),
    'focused_course' => trans_html(
        'Showing only the selected course. Choose a program pursuit separately before reviewing registration.',
    ),
    'invalid_term_filter' => trans_html(
        'The linked term is unavailable. Choose a term or All terms, then select Find sections.'
    ),
    'invalid_catalog_term_filter' => trans_html(
        'The linked term is unavailable. Choose a term or All terms, then select Find courses.'
    ),
    'invalid_section_filter' => trans_html('This section link is invalid. Clear it to search all sections.'),
    'invalid_course_filter' => trans_html('This course link is invalid. Clear it to search all courses.'),
    'focused_empty_help' => trans_html('Try another term or clear the course selection to see other courses.'),
    'more' => trans_html('Show more sections'),
    'loading' => trans_html('Loading the selected course search…'),
    'failed' => trans_html('This course search could not be read. Retry the same search or submit new filters.'),
    'retry' => trans_html('Retry course search'),
    'count' => trans_html('{count} sections shown.'),
    'count_one' => trans_html('1 section shown.'),
    'empty' => trans_html('No matching sections just yet.'),
    'empty_help' => trans_html('Try another term or a different course code.'),
    'invalid' => trans_html('Course results could not be verified. Submit a new search or contact the registrar.'),
    'limit' => trans_html('The course search limit was reached. Narrow the term or course search to continue.'),
    'pursuit_retry' => trans_html('Retry program choices'),
    'pursuit_failed' => trans_html(
        'Program choices could not be read. Retry these choices; your selected sections are retained.'
    ),
    'pursuit_limit' => trans_html(
        'The program-choice limit was reached. Contact the registrar for the required pursuit.'
    ),
    'draft_count' => trans_html('{count} of 10 sections selected.'),
    'draft_title' => trans_html('Plan your schedule'),
    'draft_help' => trans_html(
        'Add sections from your search results, then review eligibility, meetings and actual charges together.'
    ),
    'student' => trans_html('Student record'),
    'selected' => trans_html('Your selected course sections'),
    'section' => trans_html('Course section'),
    'action' => trans_html('Action'),
    'remove' => trans_html('Remove section'),
    'inspect_section' => trans_html('Inspect in catalog'),
    'inspect_named' => trans_html('Inspect {section} in catalog'),
    'planned_section_note' => trans_html(
        'Showing current catalog details for one planned section. Your schedule is unchanged.',
    ),
    'planned_section_failed' => trans_html(
        'The planned section could not be read. Retry the section or return to your schedule.',
    ),
    'planned_section_missing' => trans_html('This planned section is no longer listed.'),
    'planned_section_missing_help' => trans_html(
        'Return to your schedule to keep or remove it. No selection was changed.',
    ),
    'back_to_plan' => trans_html('Back to planned schedule'),
    'review' => trans_html('Review schedule'),
    'duplicate' => trans_html('This section is already selected.'),
    'maximum' => trans_html('Select at most ten sections.'),
];
