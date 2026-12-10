<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Operations console'),
    'intro' => trans(
        'Run one reviewed server operation at a time. Only current super administrators can use '
        . 'this optional console.'
    ),
    'maintenance' => trans('Maintenance'),
    'up' => trans('Off'),
    'down' => trans('On'),
    'unavailable' => trans('Unavailable'),
    'runner_missing' => trans(
        'The server CLI interpreter is not configured. Ask the deployment operator to finish '
        . 'console setup.'
    ),
    'web_log_title' => trans('Web PHP log probe'),
    'web_log_help' => trans('Send a test marker without running a background job or changing records.'),
    'web_log_send' => trans('Send web log probe'),
    'web_log_submitted' => trans(
        'Marker submitted. Check the web PHP log for this reference. Delivery is not confirmed.'
    ),
    'web_log_unavailable' => trans('Submission could not be verified. Check the web PHP logging configuration.'),
    'web_log_reference' => trans('Probe reference'),
    'action' => trans('Operation'),
    'reason' => trans('Reason for this operation'),
    'retry' => trans('Retry interval in seconds'),
    'maintenance_down' => trans('Enable maintenance'),
    'maintenance_up' => trans('Reopen normal access'),
    'history_verify' => trans('Check protected history'),
    'documents_verify' => trans('Check document backup readiness'),
    'bounds' => trans(
        'History checks examine one stream and up to 100 rows per batch. Document checks use a '
        . 'three-second, 64 MiB, 1,000-receipt budget.'
    ),
    'review' => trans('Review operation'),
    'reviewed' => trans('Reviewed operation'),
    'confirm' => trans('Run reviewed operation'),
    'attest' => trans('I reviewed this operation and its effect.'),
    'running' => trans('Running on the server. The result will be saved even if this screen closes.'),
    'refresh' => trans('Refresh status'),
    'recent' => trans('Your recent operations'),
    'empty' => trans('You have no saved operations.'),
    'open' => trans('View result'),
    'back' => trans('Back to operations'),
    'next' => trans('Older operations'),
    'previous' => trans('Newer operations'),
    'continue' => trans('Review next history batch'),
    'continuation' => trans('This check continues your earlier saved batch.'),
    'status' => trans('Outcome'),
    'prepared' => trans('Accepted; awaiting execution'),
    'completed' => trans('Completed'),
    'failed' => trans('Did not complete'),
    'uncertain' => trans('Outcome needs operator review'),
    'running_state' => trans('Execution started; refresh to check the saved result'),
    'complete' => trans('Available inventory checked'),
    'limited' => trans('Batch limit reached; more remains'),
    'ready' => trans('Encrypted document copies are ready within this check'),
    'not_verified' => trans('Not verified. Inspect current state before reviewing another operation.'),
    'empty_result' => trans('No final result has been recorded. Do not repeat an uncertain operation.'),
    'scope' => trans(
        'Maintenance pauses general access. Coordinate active workers and administrator changes before taking a backup.'
    ),
    'created' => trans('Requested'),
    'streams_completed' => trans('Streams completed'),
    'events_checked' => trans('Events checked'),
    'inventory_rows_checked' => trans('Inventory rows checked'),
    'receipts_checked' => trans('Receipts checked'),
    'receipt_events_checked' => trans('Receipt events checked'),
    'review_required' => trans('Review the operation again after changing its details.'),
    'result_title' => trans('Operation result'),
    'reason_help' => trans(
        'Record the maintenance purpose without student details, credentials or private file '
        . 'paths.'
    ),
];
