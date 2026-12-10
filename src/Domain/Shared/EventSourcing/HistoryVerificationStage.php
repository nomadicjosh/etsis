<?php

declare(strict_types=1);

namespace Domain\Shared\EventSourcing;

/** The check that failed, not a determination of which bytes or key caused the failure. */
enum HistoryVerificationStage: string
{
    case StreamChain = 'stream_chain';
    case EventInventory = 'event_inventory';
    case OperationReceipt = 'operation_receipt';
}
