<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\TransferAwardService;

final readonly class TransferAwardHistoryQueryHandler implements QueryHandler
{
    public function __construct(private TransferAwardService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(TransferAwardHistoryQuery|Query $query): array
    {
        /** @var TransferAwardHistoryQuery $query */
        return $this->service->history($query->student, $query->award, $query->after);
    }
}
