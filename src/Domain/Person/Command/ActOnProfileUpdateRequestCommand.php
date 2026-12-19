<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** The owner responds to, or staff close or cancel, a profile update request at the reviewed version. */
final readonly class ActOnProfileUpdateRequestCommand implements Command
{
    public function __construct(
        public ?EntityId $person,
        public EntityId $requestId,
        public bool $staff,
        public string $action,
        public int $version,
        #[\SensitiveParameter] public string $message,
    ) {
    }
}
