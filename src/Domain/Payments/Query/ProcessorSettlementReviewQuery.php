<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a settlement review, optionally against an existing journal; records nothing. */
final readonly class ProcessorSettlementReviewQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $sourceToken,
        public array $input,
        #[\SensitiveParameter] public string $reason,
        public ?EntityId $journal = null,
    ) {
    }
}
