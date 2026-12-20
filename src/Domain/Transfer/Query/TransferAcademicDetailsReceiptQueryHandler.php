<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\TransferAcademicDetailsService;

final readonly class TransferAcademicDetailsReceiptQueryHandler implements QueryHandler
{
    public function __construct(private TransferAcademicDetailsService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(TransferAcademicDetailsReceiptQuery|Query $query): array
    {
        /** @var TransferAcademicDetailsReceiptQuery $query */
        return $this->service->committed($query->student, $query->award, $query->token);
    }
}
