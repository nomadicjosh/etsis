<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Save the profile owner's preferred name, phone and address at the expected version. */
final readonly class SaveContactDetailsCommand implements Command
{
    public function __construct(
        public string $preferredName,
        public string $phone,
        public string $address,
        public int $version,
        public ?EntityId $expectedPerson = null,
    ) {
    }
}
