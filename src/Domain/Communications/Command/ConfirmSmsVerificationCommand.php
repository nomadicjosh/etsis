<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Confirm a mobile verification code and record consent. */
final readonly class ConfirmSmsVerificationCommand implements Command
{
    public function __construct(
        public EntityId $person,
        public int $version,
        #[\SensitiveParameter] public string $code,
        public bool $consent,
    ) {
    }
}
