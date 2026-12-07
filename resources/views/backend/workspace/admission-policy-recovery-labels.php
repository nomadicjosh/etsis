<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'Acceptance checklist' => trans('Acceptance checklist'),
    'Require checklist completion before acceptance' => trans('Require checklist completion before acceptance'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Needed items must be Complete or Not needed. If no items are needed, save casework as Done to record that review. Earlier admissions decisions remain unchanged.' => trans('Needed items must be Complete or Not needed. If no items are needed, save casework as Done to record that review. Earlier admissions decisions remain unchanged.'),
    'Save checklist policy' => trans('Save checklist policy'),
    'Application revisions' => trans('Application revisions'),
    'When applicants may revise answers' => trans('When applicants may revise answers'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Each resubmission retains earlier answers and uses the original form. Accepted, rejected, withdrawn and matriculated applications cannot be edited.' => trans('Each resubmission retains earlier answers and uses the original form. Accepted, rejected, withdrawn and matriculated applications cannot be edited.'),
    'Save revision policy' => trans('Save revision policy'),
    'Only after staff request corrections' => trans('Only after staff request corrections'),
    'Anytime before an admissions decision' => trans('Anytime before an admissions decision'),
    'Offer acceptance' => trans('Offer acceptance'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Require applicant acceptance before matriculation' => trans('Require applicant acceptance before matriculation'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'New offers retain this policy. Issued letters and completed matriculations stay unchanged.' => trans('New offers retain this policy. Issued letters and completed matriculations stay unchanged.'),
    'Save offer policy' => trans('Save offer policy'),
    'Applicant withdrawal' => trans('Applicant withdrawal'),
    'How applicants may withdraw' => trans('How applicants may withdraw'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Applies before matriculation. Pending requests pause matriculation and offer responses. Applicants may cancel an existing request even if the policy changes.' => trans('Applies before matriculation. Pending requests pause matriculation and offer responses. Applicants may cancel an existing request even if the policy changes.'),
    'Save withdrawal policy' => trans('Save withdrawal policy'),
    'Request staff approval' => trans('Request staff approval'),
    'Withdraw immediately' => trans('Withdraw immediately'),
    'Staff only' => trans('Staff only'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Admissions policies are no longer available with your current access.' => trans('Admissions policies are no longer available with your current access.'),
    'Admissions policy' => trans('Admissions policy'),
    'Leave the unsaved policy changes?' => trans('Leave the unsaved policy changes?'),
    'Required' => trans('Required'),
    'Not required' => trans('Not required'),
    'Retry loading admissions policies' => trans('Retry loading admissions policies'),
    'Loading admissions policies…' => trans('Loading admissions policies…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Admissions policies could not be read. Retry this read to continue.' => trans('Admissions policies could not be read. Retry this read to continue.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Set the institution’s rules for checklist completion, applicant answers, offer acceptance and withdrawal. Save each policy separately. Earlier decisions and issued offers keep their recorded policy.' => trans('Set the institution’s rules for checklist completion, applicant answers, offer acceptance and withdrawal. Save each policy separately. Earlier decisions and issued offers keep their recorded policy.'),
    'Current policy comparison' => trans('Current policy comparison'),
    'Compare current policy' => trans('Compare current policy'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Compare and adopt the current source before saving this retained choice.' => trans('Compare and adopt the current source before saving this retained choice.'),
    'The choice matches the last checked source.' => trans('The choice matches the last checked source.'),
    'Unsaved changes.' => trans('Unsaved changes.'),
    'Saving policy…' => trans('Saving policy…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Policy saved. Your newer changes are still unsaved.' => trans('Policy saved. Your newer changes are still unsaved.'),
    '{policy} policy saved.' => trans('{policy} policy saved.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The save was refused. Compare current policy before saving again; your choice is retained.' => trans('The save was refused. Compare current policy before saving again; your choice is retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The save result is unknown. Compare current policy before saving again; your choice is retained.' => trans('The save result is unknown. Compare current policy before saving again; your choice is retained.'),
    'Return to my policy choice' => trans('Return to my policy choice'),
    'Reading current policy…' => trans('Reading current policy…'),
    'Use current source and keep my choice' => trans('Use current source and keep my choice'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Current source adopted. Your choice is retained; no save was sent.' => trans('Current source adopted. Your choice is retained; no save was sent.'),
    'Use current policy choice' => trans('Use current policy choice'),
    'Current policy choice loaded. No save was sent.' => trans('Current policy choice loaded. No save was sent.'),
    'Current institutional choice' => trans('Current institutional choice'),
    'Your unsaved choice' => trans('Your unsaved choice'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This read cannot identify which request changed the policy. Adopting a source or choice does not save a policy.' => trans('This read cannot identify which request changed the policy. Adopting a source or choice does not save a policy.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Compare the current policy with your choice before adopting this source.' => trans('Compare the current policy with your choice before adopting this source.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Current policy could not be read. Retry comparison; every policy draft is retained.' => trans('Current policy could not be read. Retry comparison; every policy draft is retained.'),
];
