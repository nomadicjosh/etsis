<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Assess the signed-in owner's fee, or rejoin the active assessment; a named person must be the owner. */
final readonly class PrepareOwnServiceFeeCommand implements Command
{
    public function __construct(
        public string $purpose,
        public array $target,
        public ?EntityId $person = null,
    ) {
    }
}
