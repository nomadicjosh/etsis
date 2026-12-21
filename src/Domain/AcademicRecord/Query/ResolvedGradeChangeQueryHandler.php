<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\InstitutionalCreditLedger;

final readonly class ResolvedGradeChangeQueryHandler implements QueryHandler
{
    public function __construct(private InstitutionalCreditLedger $ledger)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ResolvedGradeChangeQuery|Query $query): array
    {
        /** @var ResolvedGradeChangeQuery $m */
        $m = $query;
        return $this->ledger->resolvedGradeChange($m->id, $m->token);
    }
}
