<?php

declare(strict_types=1);

namespace Domain\Shared\EventSourcing;

final class CorruptHistoryException extends \RuntimeException
{
    public function __construct(
        public readonly HistoryFailureKind $kind = HistoryFailureKind::Integrity,
        public readonly ?HistoryChainCheck $chainCheck = null,
    ) {
        parent::__construct("Historical event integrity could not be verified.");
    }
}
