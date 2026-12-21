<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\ArchivedCeuCorrectionService;

final readonly class ArchivedCeuCorrectionQueryHandler implements QueryHandler
{
    public function __construct(private ArchivedCeuCorrectionService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(ArchivedCeuCorrectionQuery|Query $query): array
    {
        /** @var ArchivedCeuCorrectionQuery $query */
        $m = $query;
        return $this->service->confirmed(
            $m->student,
            $m->section,
            $m->enrollment,
            $m->award,
            $m->operation,
            $m->version,
            $m->earnedMilli,
            $m->completedOn,
            $m->reason,
            $m->token,
        );
    }
}
