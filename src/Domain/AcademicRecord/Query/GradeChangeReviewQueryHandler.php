<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\InstitutionalCreditLedger;

final readonly class GradeChangeReviewQueryHandler implements QueryHandler
{
    public function __construct(private InstitutionalCreditLedger $ledger)
    {
    }

    /** @return array<string, mixed> */
    public function handle(GradeChangeReviewQuery|Query $query): array
    {
        /** @var GradeChangeReviewQuery $m */
        $m = $query;
        return $this->ledger->reviewGradeChange($m->id, $m->outcome, $m->reason);
    }
}
