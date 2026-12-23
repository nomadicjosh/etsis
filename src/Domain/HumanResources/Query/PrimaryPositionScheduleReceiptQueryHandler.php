<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\PrimaryPositionSchedulingService;

final readonly class PrimaryPositionScheduleReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private PrimaryPositionSchedulingService $service,
    ) {
    }

    public function handle(PrimaryPositionScheduleReceiptQuery|Query $query): array
    {
        /** @var PrimaryPositionScheduleReceiptQuery $query */
        return $this->service->confirmed(
            $query->employee,
            $query->operation,
            $query->version,
            $query->action,
            $query->position,
            $query->positionVersion,
            $query->effectiveOn,
            $query->reason,
            $query->token
        );
    }
}
