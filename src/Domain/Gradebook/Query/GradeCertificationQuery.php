<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One recorded class certification. */
final readonly class GradeCertificationQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public EntityId $operation,
    ) {
    }
}
