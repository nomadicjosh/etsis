<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;

/** Saves the institution-wide component limits at the expected revision. */
final readonly class SaveInstitutionSpecializationPolicyCommand implements Command
{
    public function __construct(
        public int $revision,
        public int $maximum,
        public int $default,
    ) {
    }
}
