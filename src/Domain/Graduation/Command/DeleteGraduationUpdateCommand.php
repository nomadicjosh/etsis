<?php

declare(strict_types=1);

namespace Domain\Graduation\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Delete one of the signed-in owner's graduation notifications. Deleting an absent notice succeeds. */
final readonly class DeleteGraduationUpdateCommand implements Command
{
    public function __construct(
        public EntityId $notice,
        public int $revision,
    ) {
    }
}
