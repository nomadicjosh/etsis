<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\AidService;

final readonly class AidPackageQueryHandler implements QueryHandler
{
    public function __construct(private AidService $service)
    {
    }

    public function handle(AidPackageQuery|Query $query): array
    {
        /** @var AidPackageQuery $q */
        $q = $query;
        return $this->service->show($q->id, $q->mode);
    }
}
