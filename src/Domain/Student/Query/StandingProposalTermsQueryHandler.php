<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentStandingService;

final readonly class StandingProposalTermsQueryHandler implements QueryHandler
{
    public function __construct(private StudentStandingService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StandingProposalTermsQuery|Query $query): array
    {
        /** @var StandingProposalTermsQuery $m */
        $m = $query;
        return $this->service->proposalTerms($m->student, $m->pursuit, $m->search, $m->after);
    }
}
