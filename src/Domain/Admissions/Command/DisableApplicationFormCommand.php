<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Remove the named form as a program or level default. */
final readonly class DisableApplicationFormCommand implements Command
{
    public function __construct(
        public EntityId $target,
        public EntityId $form,
        public bool $academicLevel = false,
    ) {
    }
}
