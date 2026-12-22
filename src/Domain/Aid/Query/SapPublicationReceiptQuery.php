<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The audited receipt of the caller’s own SAP policy or schedule publication. */
final readonly class SapPublicationReceiptQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $operation,
    ) {
    }
}
