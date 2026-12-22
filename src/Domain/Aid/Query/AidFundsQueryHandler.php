<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\AidService;

final readonly class AidFundsQueryHandler implements QueryHandler
{
    public function __construct(private AidService $service)
    {
    }

    public function handle(AidFundsQuery|Query $query): array
    {
        /** @var AidFundsQuery $q */
        $q = $query;
        return $this->service->funds($q->after);
    }
}
