<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\InstitutionalCreditLedger;

final readonly class GradeChangePolicyQueryHandler implements QueryHandler
{
    public function __construct(private InstitutionalCreditLedger $ledger)
    {
    }

    /** @return array<string, mixed> */
    public function handle(GradeChangePolicyQuery|Query $query): array
    {
        /** @var GradeChangePolicyQuery $m */
        $m = $query;
        return $this->ledger->gradeChangePolicy();
    }
}
