<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seal a review of a tuition schedule change; nothing is recorded. */
final readonly class TuitionScheduleReviewQuery implements Query
{
    public function __construct(
        public ?EntityId $id,
        public int $version,
        public string $name,
        public string $currency,
        public EntityId $income,
        public array $brackets,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
