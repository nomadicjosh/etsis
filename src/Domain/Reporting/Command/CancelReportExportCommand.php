<?php

declare(strict_types=1);

namespace Domain\Reporting\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Cancels an export. */
final readonly class CancelReportExportCommand implements Command
{
    public function __construct(
        public EntityId $report,
        public EntityId $export,
    ) {
    }
}
