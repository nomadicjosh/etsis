<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\CoursePrerequisiteService;

final readonly class CoursePrerequisitesQueryHandler implements QueryHandler
{
    public function __construct(
        private CoursePrerequisiteService $prerequisites,
    ) {
    }

    public function handle(CoursePrerequisitesQuery|Query $query): array
    {
        /** @var CoursePrerequisitesQuery $query */
        return $this->prerequisites->current($query->course);
    }
}
