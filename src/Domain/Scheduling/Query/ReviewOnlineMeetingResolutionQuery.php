<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seal a meeting reconciliation for confirmation; records nothing. */
final readonly class ReviewOnlineMeetingResolutionQuery implements Query
{
    public function __construct(
        public EntityId $occurrence,
        public int $version,
        public string $action,
        public string $reference,
        public bool $attest,
        public string $reason,
    ) {
    }
}
