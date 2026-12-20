<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\TransferService;

final readonly class StudentTransferCreditsQueryHandler implements QueryHandler
{
    public function __construct(private TransferService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(StudentTransferCreditsQuery|Query $query): array
    {
        /** @var StudentTransferCreditsQuery $query */
        return $this->service->transcript($query->student, staffOnly: true);
    }
}
