<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellPaidAllocationService;

final readonly class PellPaidAllocationContextQueryHandler implements QueryHandler
{
    public function __construct(private PellPaidAllocationService $service)
    {
    }

    public function handle(PellPaidAllocationContextQuery|Query $query): array
    {
        /** @var PellPaidAllocationContextQuery $q */
        $q = $query;
        return $this->service->context($q->student, $q->year);
    }
}
