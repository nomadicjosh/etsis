<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a reviewed schedule assignment; nothing is recorded. */
final readonly class PaymentPlanAssignmentReviewQuery implements Query
{
    public function __construct(
        public EntityId $schedule,
        public ?EntityId $template,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
