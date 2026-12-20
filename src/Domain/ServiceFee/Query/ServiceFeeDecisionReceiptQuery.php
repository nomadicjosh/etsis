<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The audited receipt of a reviewed fee decision. */
final readonly class ServiceFeeDecisionReceiptQuery implements Query
{
    public function __construct(
        public EntityId $fee,
        public EntityId $operation,
        public string $action,
        public array $details,
        #[\SensitiveParameter] public string $reason,
        public string $revision,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
