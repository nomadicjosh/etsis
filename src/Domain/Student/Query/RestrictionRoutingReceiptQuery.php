<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Confirms a hold office assignment was accepted with these details. */
final readonly class RestrictionRoutingReceiptQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $office,
        public EntityId $operation,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
