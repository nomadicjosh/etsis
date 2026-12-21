<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\InstitutionalCreditLedger;

final readonly class GradeChangeRequestsQueryHandler implements QueryHandler
{
    public function __construct(private InstitutionalCreditLedger $ledger)
    {
    }

    /** @return array<string, mixed> */
    public function handle(GradeChangeRequestsQuery|Query $query): array
    {
        /** @var GradeChangeRequestsQuery $m */
        $m = $query;
        return $this->ledger->gradeChangePage($m->after);
    }
}
