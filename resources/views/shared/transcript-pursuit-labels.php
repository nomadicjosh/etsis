<?php

use function Codefy\Framework\Helpers\trans;

return [
    'scope' => trans('Academic work to include'),
    'all' => trans('All academic work'),
    'help' => trans(
        'A selected pursuit includes only work with that recorded original attribution. '
        . 'Degree-audit reuse approvals do not add work to this copy. Changing the choice starts a fresh review.'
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
];
