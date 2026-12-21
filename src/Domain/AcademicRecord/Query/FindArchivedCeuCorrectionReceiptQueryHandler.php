<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\ArchivedCeuCorrectionService;

final readonly class FindArchivedCeuCorrectionReceiptQueryHandler implements QueryHandler
{
    public function __construct(private ArchivedCeuCorrectionService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(FindArchivedCeuCorrectionReceiptQuery|Query $query): array
    {
        /** @var FindArchivedCeuCorrectionReceiptQuery $query */
        $m = $query;
        return $this->service->findReceipt($m->student, $m->operation);
    }
}
