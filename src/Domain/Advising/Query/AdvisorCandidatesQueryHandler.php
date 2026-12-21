<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisorService;

final readonly class AdvisorCandidatesQueryHandler implements QueryHandler
{
    public function __construct(private AdvisorService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdvisorCandidatesQuery|Query $query): array
    {
        /** @var AdvisorCandidatesQuery $query */
        $q = $query;
        return $this->service->candidates($q->search, $q->after);
    }
}
