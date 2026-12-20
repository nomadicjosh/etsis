<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The tuition schedule assigned to a scope. */
final readonly class TuitionAssignmentQuery implements Query
{
    public function __construct(
        public string $scope,
        public EntityId $scopeId,
    ) {
    }
}
