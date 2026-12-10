<?php

declare(strict_types=1);

namespace Infrastructure\Operations;

use Domain\Reporting\Exception\ReportProjectionIssue;
use Domain\Shared\EventSourcing\HistoryChainCheck;
use Domain\Shared\EventSourcing\HistoryFailureKind;
use Throwable;

enum ProtectedWorkerIncident: string
{
    case Payment = 'etsis.payment_history_failure';
    case ReportExport = 'etsis.report_export_history_failure';
    case ReportProjection = 'etsis.report_export_projection_failure';

    public function record(HistoryFailureKind|ReportProjectionIssue $kind, ?HistoryChainCheck $check = null): ?string
    {
        $reference = null;
        try {
            $reference = bin2hex(random_bytes(16));
            $field = $kind instanceof ReportProjectionIssue ? ' projection=' : ' failure_kind=';
            @error_log($this->value . ' incident=' . $reference . $field . $kind->value
                . ($check === null ? '' : ' chain_check=' . $check->value));
        } catch (Throwable) {
            // The operator still receives a safe terminal result when the sink is unavailable.
        }

        return $reference;
    }
}
