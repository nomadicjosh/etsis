<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Registration\ValueObject\RegistrationBatchSelection;
use Domain\Shared\ValueObject\EntityId;

/** Confirm a reviewed registration of one or more students in a section. */
final readonly class ConfirmRegistrationCommand implements Command
{
    public function __construct(
        public EntityId $operation,
        public RegistrationBatchSelection $selection,
        public string $revision,
        #[\SensitiveParameter] public string $reviewToken,
        public bool $byStaff = true,
    ) {
    }
}
