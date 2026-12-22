<?php

declare(strict_types=1);

namespace Domain\Reporting\Command;

use Codefy\CommandBus\Command;
use Domain\Reporting\ValueObject\ReportRequestChange;
use Domain\Shared\ValueObject\EntityId;

/** Records a report request action. */
final readonly class ChangeReportRequestCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $operation,
        public int $version,
        #[\SensitiveParameter] public ReportRequestChange $change,
    ) {
    }
}
