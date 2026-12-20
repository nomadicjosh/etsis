<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a review of a settlement correction; records nothing. */
final readonly class ProcessorSettlementCorrectionReviewQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public int $version,
        public string $postedOn,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
