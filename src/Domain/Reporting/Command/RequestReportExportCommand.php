<?php

declare(strict_types=1);

namespace Domain\Reporting\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Queues one export of a report. */
final readonly class RequestReportExportCommand implements Command
{
    public function __construct(
        public EntityId $report,
        public EntityId $operation,
        public int $version,
    ) {
    }
}
