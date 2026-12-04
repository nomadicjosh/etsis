<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'accept_title' => trans('Accept application'),
    'reject_title' => trans('Reject application'),
    'decision_context' => trans('ADMISSIONS DECISION'),
    'correction_title' => trans('Correct admissions decision'),
    'correction_context' => trans('PRE-MATRICULATION CORRECTION'),
    'back' => trans('Back to application'),
    'decision_help' => trans(
        'Review the submitted answers in the application, then enter the reason for this decision. '
        . 'Confirmation retains the application’s program, term and submitted form revision.'
    ),
    'correction_help' => trans(
        'Change {previous} to {target}. The earlier decision stays in history. '
        . 'This action does not reverse matriculation or change student records.'
    ),
    'decision_reason' => trans('Reason for admissions decision'),
    'correction_reason' => trans('Reason for admissions correction'),
    'decision_review' => trans('Review admissions decision'),
    'correction_review' => trans('Review admissions correction'),
    'details' => trans('Admissions decision details'),
    'accept_confirm' => trans('Confirm acceptance'),
    'reject_confirm' => trans('Confirm rejection'),
    'correction_confirm' => trans('Confirm admissions correction'),
    'correction_confirm_title' => trans('Confirm correction'),
    'decision_reviewed' => trans('REVIEWED DECISION'),
    'correction_reviewed' => trans('REVIEWED CORRECTION'),
    'decision_revise' => trans('Revise admissions decision'),
    'correction_revise' => trans('Revise admissions correction'),
    'institutional_id' => trans('Institutional ID: {id}'),
    'recorded' => trans(
        'The previous recorded outcome remains in history. This correction takes effect on confirmation.'
    ),
    'unknown' => trans(
        'The earlier decision was not recorded. Its current status will be observed before this correction; '
        . 'no earlier decision date will be invented.'
    ),
    'form' => trans('{name} · submitted form revision {version}'),
    'direct' => trans('This application was entered directly; no application-form submission is attached.'),
    'effective' => trans('Effective on confirmation: {date}'),
    'accept_effect' => trans('Matriculation remains a separate reviewed action.'),
    'reject_effect' => trans('This records a rejection; it does not create a student record.'),
    'answers' => trans('Current revised answers'),
    'resubmitted' => trans('Resubmitted: {date}. Review these answers before confirming.'),
    'decision_saved' => trans('Admissions decision recorded.'),
    'correction_saved' => trans('Admissions correction recorded.'),
    'leave' => trans('Leave the unfinished admissions decision?'),
];
