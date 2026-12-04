<?php

use function Codefy\Framework\Helpers\trans;

return [
    'scope' => trans('Academic work to include'),
    'all' => trans('All academic work'),
    'group' => trans('Selected program pursuits'),
    'add' => trans('Add pursuit to this copy'),
    'additional' => trans('Additional program pursuit'),
    'remove' => trans('Remove pursuit from this copy'),
    'choose' => trans('Choose a pursuit'),
    'maximum' => trans('Choose at most twenty pursuits.'),
    'group_included' => trans('This copy contains only academic work attributed to the selected program pursuits.'),
    'catalog' => trans('Catalog year'),
    'unknown_catalog' => trans('Catalog needs review'),
    'evidence_unknown' => trans('Observed current program labels; earlier labels were not recorded.'),
    'work_pursuit' => trans('Original program pursuit'),
    'help' => trans(
        'Selected pursuits include only work with that recorded original attribution. '
        . 'Degree-audit reuse approvals do not add work to this copy. Changing the selection starts a fresh review. '
        . 'Choose All academic work for an unfiltered copy.'
    ),
    'current_choices' => trans(
        'Pursuit choices use current program and entry-term labels; closed pursuits remain available.'
    ),
    'active' => trans('Active'),
    'closed_status' => trans('Closed'),
    'program' => trans('Selected program pursuit at preparation'),
    'closed' => trans('The selected program pursuit was closed at preparation.'),
    'standing' => trans('Standing under the selected program pursuit, with recorded periods starting on or before'),
    'included' => trans('This copy contains only academic work attributed to the selected program pursuit.'),
    'entry' => trans('Pursuit entry term'),
    'current_term' => trans('Current term label; historical label not recorded'),
    'empty' => trans('No academic work is recorded for this pursuit.'),
    'empty_group' => trans('No academic work is recorded for the selected pursuits.'),
];
