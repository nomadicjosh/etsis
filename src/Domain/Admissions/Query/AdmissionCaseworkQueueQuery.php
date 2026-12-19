<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The casework queue page. */
final readonly class AdmissionCaseworkQueueQuery implements Query
{
    public function __construct(
        public string $scope,
        public bool $dueOnly,
        public ?EntityId $after = null,
    ) {
    }
}
