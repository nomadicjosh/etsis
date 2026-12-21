<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\ArchivedCeuCorrectionService;

final readonly class ArchivedCeuAwardQueryHandler implements QueryHandler
{
    public function __construct(private ArchivedCeuCorrectionService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(ArchivedCeuAwardQuery|Query $query): array
    {
        /** @var ArchivedCeuAwardQuery $query */
        $m = $query;
        return $this->service->view($m->student, $m->section, $m->enrollment, $m->award);
    }
}
