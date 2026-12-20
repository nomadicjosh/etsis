<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentStandingService;

final readonly class StandingProposalQueryHandler implements QueryHandler
{
    public function __construct(private StudentStandingService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StandingProposalQuery|Query $query): array
    {
        /** @var StandingProposalQuery $m */
        $m = $query;
        return $this->service->propose($m->student, $m->pursuit, $m->term, $m->load);
    }
}
