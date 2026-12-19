<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class SectionCourseworkQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(SectionCourseworkQuery|Query $query): array
    {
        /** @var SectionCourseworkQuery $query */
        return $this->campus->sectionCoursework($query->section, $query->enrollment);
    }
}
