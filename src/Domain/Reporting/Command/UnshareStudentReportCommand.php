<?php

declare(strict_types=1);

namespace Domain\Reporting\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Revokes a colleague's access to a report. */
final readonly class UnshareStudentReportCommand implements Command
{
    public function __construct(
        public EntityId $report,
        public EntityId $user,
    ) {
    }
}
