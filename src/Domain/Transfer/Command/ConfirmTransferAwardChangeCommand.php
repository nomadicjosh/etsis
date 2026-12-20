<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\ValueObject\AwardChange;

/** Confirm a reviewed correction to a transfer award. */
final readonly class ConfirmTransferAwardChangeCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $award,
        public EntityId $operation,
        #[\SensitiveParameter] public AwardChange $change,
        public string $revision,
        #[\SensitiveParameter] public ?string $reviewToken = null,
    ) {
    }
}
