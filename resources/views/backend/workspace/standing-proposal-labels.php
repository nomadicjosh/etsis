<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'load_rules' => trans('Recorded enrollment-load requirement'),
    'load_required' => trans('Require a selected load determination'),
    'load_min' => trans('Minimum registered credits (inclusive)'),
    'load_max' => trans('Maximum registered credits (optional, inclusive)'),
    'load_code' => trans('Required load classification code (optional)'),
    'load_policy_help' => trans(
        'Use a verified determination for the same pursuit. Bounds are inclusive; blank maximum is unrestricted. '
        . 'Classification matches the exact code retained by that determination. This does not infer a census.'
    ),
    'load_yes' => trans('Required'),
    'load_no_max' => trans('No maximum'),
    'load_any_classification' => trans('Any recorded classification, including unclassified'),
    'load_evidence' => trans('Recorded enrollment-load evidence'),
    'load_reference' => trans('Determination reference'),
    'load_restricted' => trans('Enrollment-load duty is required to view the retained load details.'),
    'load_term' => trans('Load determination term'),
    'load_date' => trans('Determination date'),
    'load_credits' => trans('Recorded registered credits'),
    'load_classification' => trans('Retained load classification'),
    'load_unclassified' => trans('No recorded classification'),
    'load_choose' => trans('Choose recorded load determination'),
    'load_use' => trans('Use this determination'),
    'load_clear' => trans('Clear load determination'),
    'load_pick_help' => trans(
        'Choose only when the applicable standing policy requires recorded load. Select a term, then a dated '
        . 'determination. Term GPA requires the same term. Later registration does not recalculate this evidence.'
    ),
    'load_empty' => trans('No recorded load determinations exist for this pursuit and term.'),
    'load_more' => trans('More determinations'),
    'load_previous' => trans('Previous determinations'),
    'load_changed' => trans('The selected load evidence changed. Calculate a fresh standing proposal.'),
    'load_denied' => trans('Standing or enrollment-load access changed. Reopen the record before continuing.'),
    'load_reopen' => trans('Reopen academic standing'),
    'policy' => trans('Standing proposal policy'),
    'setup' => trans('Institution setup'),
    'intro' => trans(
        'Publish GPA floors for proposed standing. The highest floor met by the current pursuit ' .
        'institutional GPA applies. Staff must review and confirm each period; this does not ' .
        'change registration or student activity.'
    ),
    'enabled' => trans('Enable default institutional GPA proposals'),
    'minimum_credits' => trans('Minimum institutional GPA credits'),
    'minimum_help' => trans(
        'Count GPA credits after retained repeat rules under the selected basis. Undefined GPA never ' .
        'means zero GPA. This uses current recorded work and does not reconstruct an earlier assessment.'
    ),
    'floor' => trans('GPA floor'),
    'band' => trans('GPA band'),
    'choose' => trans('Choose standing definition'),
    'choose_help' => trans(
        'Choose an active institutional definition. Published labels remain retained; later label ' .
        'changes require policy review.'
    ),
    'add' => trans('Add GPA band'),
    'remove' => trans('Remove GPA band'),
    'empty' => trans('No GPA bands configured. Add a zero floor before enabling proposals.'),
    'review' => trans('Review proposal policy'),
    'review_title' => trans('Review standing proposal policy'),
    'publish' => trans('Publish proposal policy'),
    'published' => trans('Standing proposal policy published.'),
    'reason' => trans('Reason for policy publication'),
    'back' => trans('Back to record'),
    'edit' => trans('Keep editing'),
    'current_version' => trans('Published policy version'),
    'off' => trans('Proposals disabled'),
    'on' => trans('Proposals enabled'),
    'find' => trans('Find a standing definition'),
    'search' => trans('Search definitions'),
    'more' => trans('More definitions'),
    'previous' => trans('Previous definitions'),
    'none' => trans('No active standing definitions match.'),
    'error' => trans('The request could not be completed. Your draft remains available.'),
    'denied' => trans('Standing policy access is no longer available to this account.'),
    'calculate' => trans('Propose from current GPA'),
    'calculated' => trans('Current institutional GPA proposal'),
    'gpa' => trans('Institutional GPA'),
    'credits' => trans('GPA credits'),
    'as_of' => trans('Calculated using current records on'),
    'effective_from' => trans('Standing effective from'),
    'earlier_effective_date' => trans(
        'This standing period starts before the GPA calculation. '
        . 'The GPA uses records available on the calculation date.'
    ),
    'proposal_help' => trans(
        'Complete the effective dates and review the new period. Grades, requirements or policy ' .
        'changes require a fresh proposal. Current GPA does not reconstruct standing eligibility ' .
        'on an earlier date.'
    ),
    'manual' => trans('This period now uses manual standing review; its GPA proposal evidence was removed.'),
    'clear' => trans('Use manual review instead'),
    'history' => trans('Accepted GPA proposal evidence'),
    'unconfigured' => trans('No standing proposal policy has been published. Proposals are unavailable.'),
    'refresh' => trans('Refresh policy version'),
    'refresh_help' => trans(
        'Refresh preserves your draft. Review the latest published rules before confirming a ' .
        'replacement.'
    ),
    'before' => trans('Currently published'),
    'after' => trans('Proposed policy'),
    'institution' => trans('Institutional default'),
    'program' => trans('Program policy'),
    'academic_level' => trans('Academic-level policy'),
    'overrides' => trans('Program and academic-level overrides'),
    'precedence' => trans(
        'Program policy applies first, then the assigned published cohort academic level, then the institutional ' .
        'default. A disabled applicable override stops proposals for that scope; it does not fall through.'
    ),
    'override_help' => trans(
        'Each override has its own GPA bands, minimum GPA credits and enabled choice. Overrides can enable ' .
        'specific programs or levels while the institutional default is disabled. Dates and staff ' .
        'confirmation remain required.'
    ),
    'override_enabled' => trans('Enable GPA proposals for this override'),
    'edit_override' => trans('Edit standing policy override'),
    'remove_override' => trans('Remove policy override'),
    'add_program' => trans('Add program policy'),
    'add_level' => trans('Add academic-level policy'),
    'choose_program' => trans('Choose a program for standing policy'),
    'choose_level' => trans('Choose an academic level for standing policy'),
    'choose_target' => trans('Re-select policy target'),
    'duplicate_target' => trans(
        'This target already has an override. Edit that override or choose a different target.'
    ),
    'find_target' => trans('Find a program or academic level'),
    'use_target' => trans('Use this policy target'),
    'back_policy' => trans('Back to proposal policy'),
    'applied_scope' => trans('Applied standing policy'),
    'scope_unknown' => trans('Policy scope was not recorded in this earlier decision.'),
    'values_error' => trans('Complete the GPA values in the default and each override before reviewing.'),
    'target_none' => trans('No active policy targets match on this page.'),
    'more_targets' => trans('More policy targets'),
    'previous_targets' => trans('Previous policy targets'),
    'search_targets' => trans('Search policy targets'),
    'term_context' => trans('Academic standing review'),
    'search_terms' => trans('Search posting terms'),
    'term_changed' => trans('The proposal term changed. Calculate a fresh GPA proposal.'),
    'basis_cumulative' => trans('Cumulative GPA'),
    'basis_term' => trans('Term GPA'),
    'gpa_basis' => trans('GPA basis'),
    'cumulative' => trans('Current cumulative institutional GPA'),
    'term' => trans('Current institutional GPA in a selected posting term'),
    'basis_help' => trans(
        'Term GPA uses only verified institutional work posted to the selected term. Retained ' .
        'repeat rules apply within that term. This does not reconstruct GPA at an earlier date.'
    ),
    'choose_term' => trans('Choose proposal term'),
    'clear_term' => trans('Clear proposal term'),
    'term_none' => trans('No proposal term selected'),
    'term_help' => trans(
        'Choose a term when the applicable published policy uses term GPA. Cumulative policies ' .
        'require no term. Calendar labels shown here are current references; qualifying work is ' .
        'verified separately.'
    ),
    'find_term' => trans('Find a posting term'),
    'use_term' => trans('Use this posting term'),
    'no_terms' => trans('No posting terms match this search.'),
    'more_terms' => trans('More posting terms'),
    'previous_terms' => trans('Previous posting terms'),
    'back_standing' => trans('Back to academic standing'),
    'review_standing' => trans('Review academic standing'),
    'confirm_context' => trans('CONFIRM'),
    'before' => trans('Before'),
    'after' => trans('After'),
    'keep_editing' => trans('Keep editing'),
    'confirm_changes' => trans('Confirm changes'),
    'historical_confirmation' => trans(
        'Historical correction: institutional evidence confirmed. The pursuit remains closed '
        . 'and earlier decisions stay retained.'
    ),
    'confirmation_privacy' => trans(
        'Students and current assigned advisors see the accepted label and dates. '
        . 'Staff reasons and policy references remain private.'
    ),
];
