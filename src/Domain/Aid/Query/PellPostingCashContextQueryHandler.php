<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellPostingService;

final readonly class PellPostingCashContextQueryHandler implements QueryHandler
{
    public function __construct(private PellPostingService $service)
    {
    }

    public function handle(PellPostingCashContextQuery|Query $query): array
    {
        /** @var PellPostingCashContextQuery $q */
        $q = $query;
        return $this->service->cashContext($q->student, $q->year, $q->source);
    }
}
