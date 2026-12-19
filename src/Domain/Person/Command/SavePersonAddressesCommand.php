<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Replace a person's address book against the reviewed version. */
final readonly class SavePersonAddressesCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public array $addresses,
        public int $version,
        public ?EntityId $staffPerson = null,
        public ?EntityId $expectedOwner = null,
    ) {
    }
}
