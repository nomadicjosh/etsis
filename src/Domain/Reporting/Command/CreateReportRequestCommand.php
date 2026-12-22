<?php

declare(strict_types=1);

namespace Domain\Reporting\Command;

use Codefy\CommandBus\Command;
use Domain\Reporting\ValueObject\ReportRequestBrief;
use Domain\Shared\ValueObject\EntityId;

/** Submits a report request under the caller's id. */
final readonly class CreateReportRequestCommand implements Command
{
    public function __construct(
        public EntityId $id,
        #[\SensitiveParameter] public ReportRequestBrief $brief,
    ) {
    }
}
