<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class CourseworkOverviewQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(CourseworkOverviewQuery|Query $query): array
    {
        /** @var CourseworkOverviewQuery $query */
        return $this->campus->gradebookOverview($query->student, $query->section, $query->enrollment);
    }
}
