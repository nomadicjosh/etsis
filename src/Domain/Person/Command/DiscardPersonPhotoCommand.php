<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Discard the actor's own staged photo draft. */
final readonly class DiscardPersonPhotoCommand implements Command
{
    public function __construct(
        public ?EntityId $person,
        public bool $staff,
        public EntityId $draft,
    ) {
    }
}
