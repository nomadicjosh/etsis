<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seal a review of a tuition schedule assignment; nothing is recorded. */
final readonly class TuitionAssignmentReviewQuery implements Query
{
    public function __construct(
        public string $scope,
        public EntityId $scopeId,
        public ?EntityId $schedule,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
