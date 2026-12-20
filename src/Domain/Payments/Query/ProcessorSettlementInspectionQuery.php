<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads a provider item and seals its source; records nothing. */
final readonly class ProcessorSettlementInspectionQuery implements Query
{
    public function __construct(
        public EntityId $connection,
        public string $kind,
        public string $reference,
    ) {
    }
}
