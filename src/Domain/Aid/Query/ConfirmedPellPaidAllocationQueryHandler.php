<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellPaidAllocationService;

final readonly class ConfirmedPellPaidAllocationQueryHandler implements QueryHandler
{
    public function __construct(private PellPaidAllocationService $service)
    {
    }

    public function handle(ConfirmedPellPaidAllocationQuery|Query $query): array
    {
        /** @var ConfirmedPellPaidAllocationQuery $q */
        $q = $query;
        return $this->service->confirmed(
            $q->student,
            $q->year,
            $q->version,
            $q->input,
            $q->reason,
            $q->operation,
            $q->token,
        );
    }
}
