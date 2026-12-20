<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seal a review of a refund policy change; nothing is recorded. */
final readonly class RefundPolicyReviewQuery implements Query
{
    public function __construct(
        public ?EntityId $id,
        public int $version,
        public array $definition,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
