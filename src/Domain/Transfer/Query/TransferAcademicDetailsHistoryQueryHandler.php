<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\TransferAcademicDetailsService;

final readonly class TransferAcademicDetailsHistoryQueryHandler implements QueryHandler
{
    public function __construct(private TransferAcademicDetailsService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(TransferAcademicDetailsHistoryQuery|Query $query): array
    {
        /** @var TransferAcademicDetailsHistoryQuery $query */
        return $this->service->history($query->student, $query->award, $query->cursor);
    }
}
