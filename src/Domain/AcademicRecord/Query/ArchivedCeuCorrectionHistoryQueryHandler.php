<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\ArchivedCeuCorrectionService;

final readonly class ArchivedCeuCorrectionHistoryQueryHandler implements QueryHandler
{
    public function __construct(private ArchivedCeuCorrectionService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(ArchivedCeuCorrectionHistoryQuery|Query $query): array
    {
        /** @var ArchivedCeuCorrectionHistoryQuery $query */
        $m = $query;
        return $this->service->history($m->student, $m->section, $m->enrollment, $m->award, $m->cursor);
    }
}
