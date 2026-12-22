<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads one eligibility review. */
final readonly class EligibilityReviewQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public string $mode,
        public ?int $version,
        public int $before,
    ) {
    }
}
