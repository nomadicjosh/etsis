<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\InternalTransferService;

final readonly class InternalTransferCandidatesQueryHandler implements QueryHandler
{
    public function __construct(private InternalTransferService $service)
    {
    }

    public function handle(InternalTransferCandidatesQuery|Query $query): array
    {
        /** @var InternalTransferCandidatesQuery $query */
        return $this->service->candidates($query->student, $query->assignment, $query->after);
    }
}
