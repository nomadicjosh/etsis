<?php

declare(strict_types=1);

namespace Domain\Graduation\Repository;

use Domain\Shared\ValueObject\EntityId;

interface GraduationReportReconciliation
{
    public function run(?EntityId $pursuit, ?EntityId $after, bool $apply, int $eventLimit = 500): array;
}
