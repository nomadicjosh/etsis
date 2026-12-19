<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Delete one of the signed-in owner's admission updates at its current revision. Deleting an absent notice succeeds. */
final readonly class DeleteAdmissionUpdateCommand implements Command
{
    public function __construct(
        public EntityId $notice,
        public EntityId $application,
        public int $revision,
    ) {
    }
}
