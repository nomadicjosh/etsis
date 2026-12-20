<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\InternalTransferService;

final readonly class InternalTransferTimelineQueryHandler implements QueryHandler
{
    public function __construct(private InternalTransferService $service)
    {
    }

    public function handle(InternalTransferTimelineQuery|Query $query): array
    {
        /** @var InternalTransferTimelineQuery $query */
        return $this->service->timeline($query->student, $query->assignment, $query->award, $query->cursor);
    }
}
