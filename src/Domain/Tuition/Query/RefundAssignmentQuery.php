<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The refund policy assigned to a scope. */
final readonly class RefundAssignmentQuery implements Query
{
    public function __construct(
        public string $scope,
        public EntityId $scopeId,
    ) {
    }
}
