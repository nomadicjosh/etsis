<?php

declare(strict_types=1);

namespace Domain\Support\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;
use Domain\Support\Enum\HistoryCheckSubject;

/** A page of a selected record's history check receipts; audited. */
final readonly class HistoryCheckReceiptsQuery implements Query
{
    public function __construct(
        public HistoryCheckSubject $kind,
        public EntityId $id,
        public ?EntityId $after = null,
    ) {
    }
}
