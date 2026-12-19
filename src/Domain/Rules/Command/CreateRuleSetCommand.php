<?php

declare(strict_types=1);

namespace Domain\Rules\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Save a named rule group under the identity the caller chose. */
final readonly class CreateRuleSetCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public string $name,
        public array $rules,
    ) {
    }
}
