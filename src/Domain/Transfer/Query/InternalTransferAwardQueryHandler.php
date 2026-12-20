<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\InternalTransferService;

final readonly class InternalTransferAwardQueryHandler implements QueryHandler
{
    public function __construct(private InternalTransferService $service)
    {
    }

    public function handle(InternalTransferAwardQuery|Query $query): array
    {
        /** @var InternalTransferAwardQuery $query */
        return $this->service->view($query->student, $query->assignment, $query->award);
    }
}
