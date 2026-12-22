<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\AidService;

final readonly class AidPackagesQueryHandler implements QueryHandler
{
    public function __construct(private AidService $service)
    {
    }

    public function handle(AidPackagesQuery|Query $query): array
    {
        /** @var AidPackagesQuery $q */
        $q = $query;
        return $this->service->packages($q->account, $q->mode, $q->after);
    }
}
