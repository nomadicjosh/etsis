<?php

declare(strict_types=1);

namespace Domain\Support\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;
use Domain\Support\Enum\HistoryCheckSubject;

/** Checks a selected record's history and records a receipt under a caller-supplied id. */
final readonly class RunHistoryCheckCommand implements Command
{
    public function __construct(
        public HistoryCheckSubject $kind,
        public EntityId $id,
        public EntityId $receipt,
    ) {
    }
}
