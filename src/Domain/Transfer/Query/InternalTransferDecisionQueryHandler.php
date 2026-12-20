<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\InternalTransferService;

final readonly class InternalTransferDecisionQueryHandler implements QueryHandler
{
    public function __construct(private InternalTransferService $service)
    {
    }

    public function handle(InternalTransferDecisionQuery|Query $query): array
    {
        /** @var InternalTransferDecisionQuery $query */
        return $this->service->decision($query->student, $query->assignment, $query->award, $query->operation);
    }
}
