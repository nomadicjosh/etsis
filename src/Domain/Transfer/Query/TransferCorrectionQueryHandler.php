<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\TransferAwardService;

final readonly class TransferCorrectionQueryHandler implements QueryHandler
{
    public function __construct(private TransferAwardService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(TransferCorrectionQuery|Query $query): array
    {
        /** @var TransferCorrectionQuery $query */
        return $this->service->correction($query->student, $query->award, $query->operation);
    }
}
