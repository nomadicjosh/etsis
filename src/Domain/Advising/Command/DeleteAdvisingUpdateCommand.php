<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Delete one of the signed-in owner's advising updates. Deleting an absent notice succeeds. */
final readonly class DeleteAdvisingUpdateCommand implements Command
{
    public function __construct(
        public EntityId $notice,
        public int $revision,
    ) {
    }
}
