<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Institution settings'),
    'name_heading' => trans('Institution name'),
    'intro' => trans(
        'Name the institution for account emails and the campus portal. Saving sends no message and '
        . 'does not change documents that were already issued.'
    ),
    'name' => trans('Institution name'),
    'help' => trans(
        'Use the name students and staff know, on one line, up to 120 characters. Leave it empty to use '
        . 'general wording such as "campus account".'
    ),
    'save' => trans('Save institution name'),
    'refresh' => trans('Refresh'),
    'loading' => trans('Loading the institution name.'),
    'saved' => trans('The institution name was saved.'),
    'cleared' => trans('The institution name was cleared. Messages use general wording.'),
    'unset' => trans('No institution name is saved. Messages use general wording.'),
    'current' => trans('Saved name: {name}'),
    'updated' => trans('Last saved {time}.'),
    'invalid' => trans('Use a single-line institution name of up to 120 characters.'),
    'stale' => trans('These settings changed in another window. Review the current settings and try again.'),
    'denied' => trans('You do not have access to the institution settings.'),
    'failed' => trans('The institution settings could not be loaded or saved. Try again.'),
    'uncertain' => trans('We could not confirm whether the change was saved. Refresh before trying again.'),
    'notices_heading' => trans('Security notices'),
    'notices_intro' => trans(
        'While live mail is on, account owners are always told when their sign-in email or password changes. '
        . 'Choose whether these notices are sent as well.'
    ),
    'notify_browser' => trans('Tell owners about sign-ins from a new browser'),
    'notify_browser_help' => trans(
        'Sent when an account signs in from a browser it has not used in the last 180 days. The first sign-in on an '
        . 'account is not reported.'
    ),
    'notify_access' => trans('Tell owners when staff change how they can sign in'),
    'notify_access_help' => trans(
        'Sent when staff turn sign-in off or back on, or add or remove a Google or Microsoft sign-in link.'
    ),
    'notices_save' => trans('Save security notices'),
    'notices_saved' => trans('The security notice settings were saved.'),
    'moodle_heading' => trans('Moodle privacy'),
    'moodle_intro' => trans(
        'Students who restrict their directory information still appear by name in their own Moodle courses, because '
        . 'classmates and instructors need to know who is in the class.'
    ),
    'moodle_hide' => trans('Hide contact details of people with a directory restriction'),
    'moodle_hide_help' => trans(
        'Their email is hidden from other participants, and their phone numbers and profile picture are removed '
        . 'from their Moodle account. This happens in the background, usually within an hour. Lifting a restriction '
        . 'does not restore removed details; the person can add them again in Moodle.'
    ),
    'moodle_save' => trans('Save Moodle privacy'),
    'moodle_saved' => trans('The Moodle privacy setting was saved.'),
    'verification_heading' => trans('Enrollment verification letters'),
    'verification_intro' => trans(
        'Students can print a letter confirming their registered credits and enrollment status for a term, for an '
        . 'insurer, employer or landlord. It uses the same registrations and load bands as their enrollment load review.'
    ),
    'verification_enabled' => trans('Let students print enrollment verification letters'),
    'verification_enabled_help' => trans(
        'When this is off, students are told to contact the registrar for a verification instead.'
    ),
    'verification_note' => trans('Note printed on each letter (optional)'),
    'verification_note_help' => trans(
        'For example, how a third party can confirm the letter with the registrar. Plain text, up to 500 characters.'
    ),
    'verification_invalid' => trans('Use a single paragraph of plain text of up to 500 characters for the letter note.'),
    'verification_save' => trans('Save enrollment verification'),
    'verification_saved' => trans('The enrollment verification setting was saved.'),
];
