<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Delete one of the signed-in owner's waitlist registration updates. Deleting an absent notice succeeds. */
final readonly class DeleteRegistrationUpdateCommand implements Command
{
    public function __construct(
        public EntityId $notice,
        public int $revision,
    ) {
    }
}
