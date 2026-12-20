<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An audited read of a processor statement certification. */
final readonly class StatementCertificationQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public int $offset,
        public ?int $revision,
    ) {
    }
}
