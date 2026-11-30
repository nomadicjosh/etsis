<?php

declare(strict_types=1);

namespace Domain\Finance\Enum;

enum AccountingControlIssue: string
{
    case MissingPeriod = 'missing_period';
    case ClosedPeriod = 'closed_period';
    case OpeningPosition = 'opening_position';
    case ConversionPending = 'conversion_pending';
    case OpeningTotals = 'opening_totals';
    case ManualReceivable = 'manual_receivable';
}
