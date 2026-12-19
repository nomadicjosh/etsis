<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Mark the signed-in owner’s registration-open notice for a term as read. */
final readonly class MarkRegistrationOpenNoticeReadCommand implements Command
{
    public function __construct(
        public EntityId $term,
        public int $revision,
    ) {
    }
}
