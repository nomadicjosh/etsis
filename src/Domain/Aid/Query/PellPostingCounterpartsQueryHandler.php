<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellPostingService;

final readonly class PellPostingCounterpartsQueryHandler implements QueryHandler
{
    public function __construct(private PellPostingService $service)
    {
    }

    public function handle(PellPostingCounterpartsQuery|Query $query): array
    {
        /** @var PellPostingCounterpartsQuery $q */
        $q = $query;
        return $this->service->counterparts($q->student, $q->after);
    }
}
