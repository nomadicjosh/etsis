<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a reviewed payment plan template; nothing is recorded. */
final readonly class PaymentPlanTemplateReviewQuery implements Query
{
    public function __construct(
        public ?EntityId $id,
        public int $version,
        public array $definition,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
