<?php

declare(strict_types=1);

namespace Domain\Reporting\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Shares a report with a colleague. */
final readonly class ShareStudentReportCommand implements Command
{
    public function __construct(
        public EntityId $report,
        public EntityId $user,
    ) {
    }
}
