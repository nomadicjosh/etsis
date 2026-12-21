<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Records a reviewed provider identity ownership correction under its operation. */
final readonly class CorrectInstitutionalOwnershipCommand implements Command
{
    public function __construct(
        public EntityId $source,
        #[\SensitiveParameter] public array $input,
        #[\SensitiveParameter] public string $reason,
        public EntityId $operation,
        #[\SensitiveParameter] public string $token,
    ) {
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['redacted' => 'institutional sign-in input'];
    }
}
