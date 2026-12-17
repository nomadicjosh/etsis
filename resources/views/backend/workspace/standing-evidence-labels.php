<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Academic standing'),
    'program_context' => trans('Student program'),
    'edit_context' => trans('Edit → review → confirm'),
    'pending' => trans('Resolve the original standing confirmation before changing or leaving this workflow.'),
    'loading' => trans('Loading protected standing evidence…'),
    'saved_reference' => trans('Standing decision reference'),
    'saved_title' => trans('Saved standing decision'),
    'saved_find' => trans('Find saved standing decision'),
    'saved_check' => trans('Check saved standing decision'),
    'saved_failed' => trans('Could not read a saved standing decision. Check the reference and try again.'),
    'saved_version' => trans('Recorded standing version {version}'),
    'saved_recorded_at' => trans('Decision recorded {date}'),
    'saved_help' => trans(
        'These are the original accepted periods. Later changes appear in current academic standing.',
    ),
    'saved_current' => trans('Read current academic standing'),
    'saved_compare' => trans('Compare with current academic standing'),
    'saved_comparison' => trans('Current standing periods'),
    'current_version' => trans('Current standing version {version}'),
    'compare_failed' => trans('Current standing periods could not be read. Try the comparison again.'),
    'retry_standing' => trans('Retry academic standing read'),
    'retry_evidence' => trans('Retry standing evidence read'),
    'retry_history' => trans('Retry standing history read'),
    'read_failed' => trans('Standing evidence could not be loaded. Retry this query and page or return.'),
    'denied' => trans('Private workflow details have been cleared. Reopen academic standing to check current access.'),
    'fresh' => trans(
        'Standing evidence changed or is incomplete. Check the selected evidence and recalculate before reviewing.'
    ),
    'page_limit' => trans('The standing evidence page limit was reached. Narrow the search or reopen standing.'),
    'refresh_loads' => trans('Refresh these determinations'),
    'calculating' => trans('Calculating a standing proposal from the selected evidence…'),
    'calculation_failed' => trans(
        'The standing calculation could not be read. Retry the same calculation or choose other evidence.'
    ),
    'retry_calculation' => trans('Retry standing calculation'),
    'review_failed' => trans('The standing comparison could not be read. Review again or return to your draft.'),
    'changed' => trans('Your standing draft changed while the comparison was loading. Review the current draft again.'),
    'history_title' => trans('Standing history'),
    'history_context' => trans('Retained decisions'),
    'back_standing' => trans('Back to academic standing'),
    'history_item' => trans('{kind} {version} · {date}'),
    'historical' => trans('Historical correction'),
    'decision' => trans('Decision'),
    'no_history' => trans('No standing decisions are recorded.'),
    'previous_history' => trans('Previous history'),
    'more_history' => trans('More history'),
    'refresh_history' => trans('Refresh this standing history page'),
    'period' => trans('{code} · {title} · {start} through {end}'),
    'open' => trans('open'),
    'review' => trans('Review changes'),
    'start' => trans('Effective from'),
    'end' => trans('Effective through'),
    'reference' => trans('Policy reference (optional)'),
    'change' => trans('Change standing'),
    'remove' => trans('Remove period'),
    'empty' => trans('No academic standing has been recorded for this pursuit.'),
    'reason' => trans('Reason for change'),
    'evidence' => trans('I verified institutional evidence for this historical correction'),
    'add' => trans('Add period'),
    'progress' => trans('Degree progress'),
    'definitions' => trans('Definitions'),
    'programs' => trans('Back to programs'),
    'instructions' => trans(
        "Record the institution's determination and inclusive dates. Standing periods cannot overlap. "
        . 'This does not change registration, GPA, holds or graduation.'
    ),
    'correction' => trans(
        'Correct only the standing recorded under this closed pursuit. Confirm institutional evidence and review '
        . 'the full change. This does not reopen the pursuit or change current-program standing.'
    ),
    'retention' => trans(
        'Keep earlier periods when recording the next standing. Removing a period records a correction; '
        . 'earlier decisions remain in protected history.'
    ),
    'historical_pursuit' => trans(
        'This is a historical pursuit. Its standing remains retained; '
        . 'new decisions belong to the current primary pursuit.'
    ),
    'no_periods' => trans('No recorded standing periods.'),
];
