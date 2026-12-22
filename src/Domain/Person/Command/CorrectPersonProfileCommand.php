<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Records an attributed, reasoned profile correction. */
final readonly class CorrectPersonProfileCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public string $givenName,
        public string $familyName,
        public bool $restricted,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), ['reason' => '[redacted]']);
    }
}
