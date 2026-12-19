<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\CourseCloneService;

final readonly class CourseCloneQueryHandler implements QueryHandler
{
    public function __construct(
        private CourseCloneService $clones,
    ) {
    }

    public function handle(CourseCloneQuery|Query $query): array
    {
        /** @var CourseCloneQuery $query */
        return $this->clones->saved($query->operation);
    }
}
