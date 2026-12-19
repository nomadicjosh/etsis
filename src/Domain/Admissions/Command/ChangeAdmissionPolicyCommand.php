<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;

/** Change one admissions policy against its reviewed revision. */
final readonly class ChangeAdmissionPolicyCommand implements Command
{
    public function __construct(
        public string $area,
        public bool|string $value,
        public int $revision,
    ) {
    }
}
