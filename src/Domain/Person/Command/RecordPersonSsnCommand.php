<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Person\ValueObject\SocialSecurityNumber;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed SSN correction under its review operation. */
final readonly class RecordPersonSsnCommand implements Command
{
    public function __construct(
        public EntityId $person,
        public EntityId $operation,
        public int $version,
        #[\SensitiveParameter] public ?SocialSecurityNumber $number,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
