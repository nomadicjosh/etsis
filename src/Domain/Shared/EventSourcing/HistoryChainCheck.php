<?php

declare(strict_types=1);

namespace Domain\Shared\EventSourcing;

/** The part of a stream-chain check that failed, not a diagnosis of the underlying cause. */
enum HistoryChainCheck: string
{
    case StreamHead = 'stream_head';
    case RecordedEvent = 'recorded_event';
    case ChainContinuity = 'chain_continuity';
}
