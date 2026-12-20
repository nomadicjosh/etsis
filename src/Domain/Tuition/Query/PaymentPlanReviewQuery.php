<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a reviewed bill payment plan; nothing is recorded. */
final readonly class PaymentPlanReviewQuery implements Query
{
    public function __construct(
        public EntityId $bill,
        public int $version,
        public string $selection,
        public ?EntityId $template,
        public array $installments,
        #[\SensitiveParameter] public string $reason,
        public ?EntityId $request = null,
    ) {
    }
}
