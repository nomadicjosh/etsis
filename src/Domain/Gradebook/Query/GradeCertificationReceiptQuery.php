<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The audited receipt of a saved class certification. */
final readonly class GradeCertificationReceiptQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public EntityId $operation,
    ) {
    }
}
