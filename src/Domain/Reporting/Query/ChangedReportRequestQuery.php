<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Reporting\ValueObject\ReportRequestChange;
use Domain\Shared\ValueObject\EntityId;

/** Reads back the result a request action accepted; records nothing. */
final readonly class ChangedReportRequestQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $operation,
        public int $version,
        #[\SensitiveParameter] public ReportRequestChange $change,
    ) {
    }
}
