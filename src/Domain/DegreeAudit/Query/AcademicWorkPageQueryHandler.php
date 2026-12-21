<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\AcademicWorkService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class AcademicWorkPageQueryHandler implements QueryHandler
{
    public function __construct(private AcademicWorkService $work)
    {
    }

    public function handle(AcademicWorkPageQuery|Query $query): array
    {
        /** @var AcademicWorkPageQuery $query */
        return $this->work->page($query->student, $query->assignment, $query->after);
    }
}
