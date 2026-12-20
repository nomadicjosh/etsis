<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record the reviewed fee payment, waiver, refund or reassessment. */
final readonly class RecordServiceFeeDecisionCommand implements Command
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
