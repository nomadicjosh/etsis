<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A transfer catalog record with its revision. */
final readonly class TransferCatalogRecordQuery implements Query
{
    public function __construct(
        public string $kind,
        public EntityId $id,
    ) {
    }
}
