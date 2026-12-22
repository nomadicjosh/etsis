<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads a report's result settings. */
final readonly class ReportSettingsQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
