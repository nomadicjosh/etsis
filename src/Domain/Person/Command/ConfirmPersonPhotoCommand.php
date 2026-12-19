<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a staged photo draft, proven by its review token. */
final readonly class ConfirmPersonPhotoCommand implements Command
{
    public function __construct(
        public ?EntityId $person,
        public bool $staff,
        public EntityId $draft,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
