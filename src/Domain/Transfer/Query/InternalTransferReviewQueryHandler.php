<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\InternalTransferService;

final readonly class InternalTransferReviewQueryHandler implements QueryHandler
{
    public function __construct(private InternalTransferService $service)
    {
    }

    public function handle(InternalTransferReviewQuery|Query $query): array
    {
        /** @var InternalTransferReviewQuery $query */
        return $this->service->review(
            $query->student,
            $query->assignment,
            $query->action,
            $query->request,
            $query->reason,
        );
    }
}
