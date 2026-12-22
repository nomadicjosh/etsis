<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Reporting\ValueObject\ReportRequestBrief;
use Domain\Shared\ValueObject\EntityId;

/** Reads back the request a submission accepted; records nothing. */
final readonly class CreatedReportRequestQuery implements Query
{
    public function __construct(
        public EntityId $id,
        #[\SensitiveParameter] public ReportRequestBrief $brief,
    ) {
    }
}
