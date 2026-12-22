<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Start verifying a mobile number for text consent. */
final readonly class StartSmsVerificationCommand implements Command
{
    public function __construct(
        public EntityId $person,
        public int $version,
        #[\SensitiveParameter] public string $phone,
        public bool $requested,
    ) {
    }
}
