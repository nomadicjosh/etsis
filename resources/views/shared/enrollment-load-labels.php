<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;
use function Codefy\Framework\Helpers\trans;

return [
    'policy' => trans_html('Policy for this determination'),
    'current' => trans_html('Use the current effective policy'),
    'current_help' => trans_html('The institution policy applies unless this program has a current override.'),
    'select' => trans_html('Choose a published policy'),
    'selection_help' => trans_html(
        'Select a publication only when the institution authorizes its use for this determination. '
        . 'The reason must explain the choice. Registration quantities are verified as of today; '
        . 'this selection does not reconstruct an earlier census or set a default for this pursuit.',
    ),
    'source' => trans_html('Publication scope'),
    'global' => trans_html('Institution'),
    'program' => trans_html('This program'),
    'publication' => trans_html('Publication {version} · {date}'),
    'threshold' => trans_html('{label}: from {credits} credits'),
    'pick' => trans_html('Use publication {version}'),
    'cleared' => trans_html('No credit bands in this publication. It cannot be selected.'),
    'empty' => trans_html('No policy publications are available in this scope.'),
    'more' => trans_html('More publications'),
    'previous' => trans_html('Previous publications'),
    'close' => trans_html('Back to determination'),
    'retry' => trans_html('Retry publication list'),
    'loading' => trans_html('Loading verified policy publications…'),
    'failed' => trans_html('Policy publications could not be loaded. Retry or return to the determination.'),
    'selected' => trans_html('Explicitly selected publication for this determination'),
    'effective' => trans_html('Current effective policy at determination'),
    'unrecorded' => trans_html('The selection basis and publication date were not separately recorded.'),
    'record_help' => trans_html(
        'Record the current term using verified registered credits and the reviewed policy. '
        . 'This action does not backdate a census, replace an earlier determination '
        . 'or change registrations or charges.',
    ),
    'record_region' => trans_html('Confirm enrollment load determination'),
    'record_heading' => trans_html('Review this retained determination'),
    'record_summary' => trans_html('{term} · {date} · {credits} registered credits · {classification}'),
    'record_source' => trans_html('Policy: {scope} · {count} active registrations'),
    'record_details' => trans_html('Reviewed policy and registrations'),
    'record_item' => trans_html('{code} · {title} · {credits} credits'),
    'not_registered' => trans_html('Not registered'),
    'record_revise' => trans_html('Back to determination editing'),
    'record_confirm' => trans_html('Confirm load determination'),
    'credit_region' => trans('Registered-credit correction'),
    'credit_loading' => trans('Loading registered-credit evidence…'),
    'credit_back' => trans('Back to enrollment load'),
    'credit_unknown' => trans('Not recorded'),
    'credit_title' => trans('Correct registered credits'),
    'credit_course' => trans('{code} · {title} · Registration term (current label) {term}'),
    'credit_quantities' => trans(
        'Original registered credits: {original}. Current accepted registered credits: {current}.'
    ),
    'credit_awards' => trans('Awarded attempted credits: {attempted}; completed credits: {completed}.'),
    'credit_warning' => trans(
        'Correct the registered quantity using institutional evidence. Awarded attempted/completed credits, '
        . 'grades, GPA and original charges stay separate. Arrange any required academic or financial correction '
        . 'through its own review. This is not variable-credit registration or a backdated census.'
    ),
    'credit_blocked' => trans(
        'This attempt needs separate registrar resolution. Only verified active registrations without a pending '
        . 'grade correction can be changed here.'
    ),
    'credit_history' => trans('Registered-credit history'),
    'credit_review' => trans('Review registered-credit correction'),
    'credit_amount' => trans('Corrected registered credits'),
    'credit_reason' => trans('Reason and institutional evidence'),
    'credit_acknowledge' => trans(
        'I verified the institutional registration evidence and understand that awards and charges '
        . 'need separate review.'
    ),
    'credit_reload' => trans('Reload registered-credit evidence'),
    'credit_invalid' => trans('Use zero to 999.999 credits with at most three decimals.'),
    'credit_changed' => trans('Your draft changed while reviewing. Review it again.'),
    'credit_comparison' => trans('{code} · {before} → {after} registered credits'),
    'credit_history_comparison' => trans('{before} → {after} registered credits'),
    'credit_effect' => trans(
        'This correction takes effect when confirmed. The review expires after twenty minutes. '
        . 'Earlier load determinations remain unchanged.'
    ),
    'credit_confirm' => trans('Confirm registered-credit correction'),
    'credit_revise' => trans('Revise correction'),
    'credit_saved' => trans(
        'Registered credits corrected. Earlier registration, award and charge facts remain retained.'
    ),
    'credit_refresh' => trans('Refresh enrollment load'),
    'credit_current' => trans('Review current registered credits'),
    'credit_history_help' => trans(
        'Current corrections retain the original quantity. Staff reasons and raw history are excluded here.'
    ),
    'credit_recorded' => trans('Recorded {date}'),
    'credit_empty' => trans('No registered-credit corrections on this history page.'),
    'credit_previous' => trans('Previous credit history page'),
    'credit_more' => trans('More credit history'),
    'credit_back_correction' => trans('Back to correction'),
    'credit_retry_read' => trans('Retry registered-credit read'),
    'credit_retry_review' => trans('Retry registered-credit review'),
    'credit_read_failed' => trans('Registered-credit evidence could not be loaded. Retry or return.'),
    'credit_read_fresh' => trans('This registered-credit page is no longer available. Return and reload the evidence.'),
    'credit_review_failed' => trans('The correction review could not be loaded. Retry or return to your draft.'),
    'credit_history_loading' => trans('Loading retained registered-credit history…'),
    'credit_page_limit' => trans('Return to enrollment load and reopen history to continue with a new bounded read.'),
    'credit_effective' => trans('Effective {date}'),
    'credit_receipt_help' => trans(
        'This result confirms the original correction. Later changes may already exist. '
        . 'Review current registered credits or refresh enrollment load to see current evidence.'
    ),
];
