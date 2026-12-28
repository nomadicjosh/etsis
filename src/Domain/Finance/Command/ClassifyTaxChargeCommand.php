<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Mark a manual charge as qualified tuition or a fee for 1098-T figures, or not. */
final readonly class ClassifyTaxChargeCommand implements Command
{
    public function __construct(
        public EntityId $account,
        public EntityId $operation,
        public int $sequence,
        public bool $qualified,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
