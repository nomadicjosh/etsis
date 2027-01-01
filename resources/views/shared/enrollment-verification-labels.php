<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

/* Sentences use {name} placeholders the portal fills with plain text from the letter. */
return [
    'title' => trans('Enrollment verification letter'),
    'intro' => trans(
        'Print a letter confirming your registered credits and enrollment status for a term, for example for an '
        . 'insurer, employer or landlord.'
    ),
    'loading' => trans('Checking whether letters are available…'),
    'loading_terms' => trans('Loading terms…'),
    'no_terms' => trans('No terms are available to choose.'),
    'disabled' => trans('Enrollment verification letters are not offered online. Contact the registrar for a verification.'),
    'failed' => trans('We couldn’t prepare that right now. Try again in a moment.'),
    'student' => trans('Student program'),
    'term' => trans('Term'),
    'term_help' => trans('The letter counts the registrations still active in this term when you create it.'),
    'term_option' => trans('{code} ({starts} – {ends})'),
    'older_terms' => trans('Show older terms'),
    'choose_term' => trans('Choose a term for the letter.'),
    'create' => trans('Create letter'),
    'creating' => trans('Creating your letter…'),
    'created' => trans('Your letter is ready. Use Print letter to print it or save it as a PDF.'),
    'print' => trans('Print letter'),
    'institution_unset' => trans('Office of the Registrar'),
    'letter_title' => trans('Enrollment verification'),
    'statement_current' => trans('This letter confirms that {name} is registered in {count} course(s) for term {term}.'),
    'statement_future' => trans(
        'This letter confirms that {name} is registered in {count} course(s) for the upcoming term {term}.'
    ),
    'statement_past' => trans(
        'This letter confirms that {name} has {count} registration(s) on record for term {term}.'
    ),
    'student_name' => trans('Student'),
    'institutional_id' => trans('Student ID'),
    'program' => trans('Program'),
    'term_label' => trans('Term'),
    'credits' => trans('Registered credits'),
    'status' => trans('Enrollment status'),
    'no_band' => trans('Not classified by the institution'),
    'checked' => trans('Registrations checked {time}.'),
    'basis' => trans(
        'Enrollment status follows the institution’s published credit bands for the student’s program. '
        . 'Later registration changes are not reflected in this letter.'
    ),
];
