<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class GradeContextQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(GradeContextQuery|Query $query): array
    {
        /** @var GradeContextQuery $query */
        return $this->campus->gradeContext($query->expectedPerson);
    }
}
