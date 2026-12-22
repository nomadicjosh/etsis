<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\AidService;

final readonly class AidFundQueryHandler implements QueryHandler
{
    public function __construct(private AidService $service)
    {
    }

    public function handle(AidFundQuery|Query $query): array
    {
        /** @var AidFundQuery $q */
        $q = $query;
        return $this->service->fund($q->id);
    }
}
