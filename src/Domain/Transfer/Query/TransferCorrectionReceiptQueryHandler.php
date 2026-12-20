<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\TransferAwardService;

final readonly class TransferCorrectionReceiptQueryHandler implements QueryHandler
{
    public function __construct(private TransferAwardService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(TransferCorrectionReceiptQuery|Query $query): array
    {
        /** @var TransferCorrectionReceiptQuery $query */
        return $this->service->receipt($query->student, $query->award, $query->operation);
    }
}
