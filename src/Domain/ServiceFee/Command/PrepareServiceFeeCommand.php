<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Assess a person's fee for staff, or rejoin the active assessment. */
final readonly class PrepareServiceFeeCommand implements Command
{
    public function __construct(
        public EntityId $person,
        public string $purpose,
        public array $target,
    ) {
    }
}
