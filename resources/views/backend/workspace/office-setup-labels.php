<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'Account …{reference}' => trans('Account …{reference}'),
    'Back to holds' => trans('Back to holds'),
    'Offices & delegation' => trans('Offices & delegation'),
    'WORK SCOPE' => trans('WORK SCOPE'),
    'Retry office list' => trans('Retry office list'),
    'Reading current offices…' => trans('Reading current offices…'),
    'Refresh offices' => trans('Refresh offices'),
    'Institution offices' => trans('Institution offices'),
    'Manage delegates' => trans('Manage delegates'),
    'Office actions' => trans('Office actions'),
    'Edit office' => trans('Edit office'),
    'Office actions for {name}' => trans('Office actions for {name}'),
    'Active' => trans('Active'),
    'Retired' => trans('Retired'),
    'Add office' => trans('Add office'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Office delegation narrows access. Staff also need the separate hold-management permission through Roles & access. It does not grant registration, grades, finance or general student-record access.' => trans('Office delegation narrows access. Staff also need the separate hold-management permission through Roles & access. It does not grant registration, grades, finance or general student-record access.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'No offices have been added. Add an office before configuring delegation.' => trans('No offices have been added. Add an office before configuring delegation.'),
    'Offices: {count}.' => trans('Offices: {count}.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Offices could not be read. Retry this read; no configuration was saved.' => trans('Offices could not be read. Retry this read; no configuration was saved.'),
    'Office delegates' => trans('Office delegates'),
    'DATED ACCESS' => trans('DATED ACCESS'),
    'Back to offices' => trans('Back to offices'),
    'Add delegate' => trans('Add delegate'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Delegation limits which office holds a staff member may work with. It adds no roles or permissions. Enabled delegates still need hold-management permission and an eligible date range.' => trans('Delegation limits which office holds a staff member may work with. It adds no roles or permissions. Enabled delegates still need hold-management permission and an eligible date range.'),
    '{code} · {state}' => trans('{code} · {state}'),
    'Active office' => trans('Active office'),
    'Retired office' => trans('Retired office'),
    'Enabled' => trans('Enabled'),
    'Disabled' => trans('Disabled'),
    'Starts' => trans('Starts'),
    'Ends (inclusive)' => trans('Ends (inclusive)'),
    'Open-ended' => trans('Open-ended'),
    'Edit delegation' => trans('Edit delegation'),
    'No delegates have been added.' => trans('No delegates have been added.'),
    'Choose a delegate' => trans('Choose a delegate'),
    'OFFICE DELEGATION' => trans('OFFICE DELEGATION'),
    'Back to office delegates' => trans('Back to office delegates'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Enter at least two characters of a name or institutional ID.' => trans('Enter at least two characters of a name or institutional ID.'),
    'Retry account search' => trans('Retry account search'),
    'Find an enabled account' => trans('Find an enabled account'),
    'Search people' => trans('Search people'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Enter two to eighty search characters without control characters.' => trans('Enter two to eighty search characters without control characters.'),
    'Reading enabled account matches…' => trans('Reading enabled account matches…'),
    '{name}{reference}' => trans('{name}{reference}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Matches: {count}. Up to 25 are shown; refine the search to find another account.' => trans('Matches: {count}. Up to 25 are shown; refine the search to find another account.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Accounts could not be read. Retry the same search; no delegation was saved.' => trans('Accounts could not be read. Retry the same search; no delegation was saved.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Search changed. Search people to read current matches.' => trans('Search changed. Search people to read current matches.'),
    'Office code' => trans('Office code'),
    'Not recorded' => trans('Not recorded'),
    'Office name' => trans('Office name'),
    'Yes' => trans('Yes'),
    'No' => trans('No'),
    'Delegation starts' => trans('Delegation starts'),
    'Delegation ends' => trans('Delegation ends'),
    'Enabled setting' => trans('Enabled setting'),
    'Acknowledged configuration' => trans('Acknowledged configuration'),
    'Office saved.' => trans('Office saved.'),
    'Office delegation saved.' => trans('Office delegation saved.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This acknowledgement applies to the submitted save. Current access configuration is read separately.' => trans('This acknowledgement applies to the submitted save. Current access configuration is read separately.'),
    'Save office delegation' => trans('Save office delegation'),
    'ACCESS CONFIGURATION' => trans('ACCESS CONFIGURATION'),
    'Retry configuration read' => trans('Retry configuration read'),
    'Resume configuration draft' => trans('Resume configuration draft'),
    'Reading current access configuration…' => trans('Reading current access configuration…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Configuration could not be read. Retry this read; the draft and any acknowledgement are retained.' => trans('Configuration could not be read. Retry this read; the draft and any acknowledgement are retained.'),
    'Current access configuration' => trans('Current access configuration'),
    'Your configuration proposal' => trans('Your configuration proposal'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'A current read does not identify which request changed this configuration. Matching values are not an original-save acknowledgement.' => trans('A current read does not identify which request changed this configuration. Matching values are not an original-save acknowledgement.'),
    'Use current source and keep my draft' => trans('Use current source and keep my draft'),
    'Use current configuration' => trans('Use current configuration'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Review current configuration before another save. No save was submitted by this comparison.' => trans('Review current configuration before another save. No save was submitted by this comparison.'),
    'Enable this delegation' => trans('Enable this delegation'),
    'Save office' => trans('Save office'),
    'Create office' => trans('Create office'),
    'Compare current configuration' => trans('Compare current configuration'),
    'Use a short office code of up to 22 characters.' => trans('Use a short office code of up to 22 characters.'),
    'Enter an office name of up to 120 characters.' => trans('Enter an office name of up to 120 characters.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Choose valid inclusive delegation dates; the end may be blank.' => trans('Choose valid inclusive delegation dates; the end may be blank.'),
    'Saving access configuration…' => trans('Saving access configuration…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The configuration save was refused. Compare current configuration before saving again; your draft is retained.' => trans('The configuration save was refused. Compare current configuration before saving again; your draft is retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The configuration result is unknown. Compare current configuration before saving again; your draft is retained.' => trans('The configuration result is unknown. Compare current configuration before saving again; your draft is retained.'),
    '{account} · {office}' => trans('{account} · {office}'),
    'Current office is being checked' => trans('Current office is being checked'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Retirement prevents delegated work and new holds. Existing holds keep their registration effects and remain available to authorized administrators. No records are deleted.' => trans('Retirement prevents delegated work and new holds. Existing holds keep their registration effects and remain available to authorized administrators. No records are deleted.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Both dates are inclusive and follow the institution calendar. Enabled is a saved setting; access still requires an active office, enabled account and separate hold permission. Delegation grants no roles or permissions.' => trans('Both dates are inclusive and follow the institution calendar. Enabled is a saved setting; access still requires an active office, enabled account and separate hold permission. Delegation grants no roles or permissions.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This account is unavailable for delegation changes. Current configuration remains inspectable.' => trans('This account is unavailable for delegation changes. Current configuration remains inspectable.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Compare current configuration before another save. Your draft is retained.' => trans('Compare current configuration before another save. Your draft is retained.'),
];
