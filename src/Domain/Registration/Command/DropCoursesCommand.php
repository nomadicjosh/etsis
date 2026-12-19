<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Registration\ValueObject\RegistrationPlanSelection;
use Domain\Shared\ValueObject\EntityId;

/** Drop the reviewed courses together under the reviewed proof. */
final readonly class DropCoursesCommand implements Command
{
    public function __construct(
        public RegistrationPlanSelection $selection,
        public EntityId $operation,
        public string $revision,
        #[\SensitiveParameter] public string $token,
        public bool $byStaff,
    ) {
    }
}
