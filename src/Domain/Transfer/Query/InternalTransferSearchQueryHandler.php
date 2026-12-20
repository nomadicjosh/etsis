<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\InternalTransferService;

final readonly class InternalTransferSearchQueryHandler implements QueryHandler
{
    public function __construct(private InternalTransferService $service)
    {
    }

    public function handle(InternalTransferSearchQuery|Query $query): array
    {
        /** @var InternalTransferSearchQuery $query */
        return $this->service->search($query->student, $query->assignment, $query->search, $query->after);
    }
}
