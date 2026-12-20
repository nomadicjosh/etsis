<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seal a review of a refund policy assignment; nothing is recorded. */
final readonly class RefundAssignmentReviewQuery implements Query
{
    public function __construct(
        public string $scope,
        public EntityId $scopeId,
        public string $mode,
        public ?EntityId $policy,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
