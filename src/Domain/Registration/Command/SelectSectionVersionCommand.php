<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Select the reviewed offering version for a section. */
final readonly class SelectSectionVersionCommand implements Command
{
    public function __construct(
        public EntityId $section,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
