<?php

declare(strict_types=1);

namespace Domain\Support\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;
use Domain\Support\Enum\HistoryCheckSubject;

/** Reads back the signed-in checker's history check receipt; records nothing. */
final readonly class RecordedHistoryCheckQuery implements Query
{
    public function __construct(
        public HistoryCheckSubject $kind,
        public EntityId $id,
        public EntityId $receipt,
    ) {
    }
}
