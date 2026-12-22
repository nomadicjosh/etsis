<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Staff save of a person's contact details at an expected version. */
final readonly class SaveStaffContactCommand implements Command
{
    public function __construct(
        public EntityId $person,
        #[\SensitiveParameter] public string $preferredName,
        #[\SensitiveParameter] public string $phone,
        #[\SensitiveParameter] public string $address,
        public int $version,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(
            get_object_vars($this),
            ['preferredName' => '[redacted]', 'phone' => '[redacted]', 'address' => '[redacted]'],
        );
    }
}
