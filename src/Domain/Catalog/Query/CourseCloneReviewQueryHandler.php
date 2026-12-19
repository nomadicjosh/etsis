<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\CourseCloneService;

final readonly class CourseCloneReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private CourseCloneService $clones,
    ) {
    }

    public function handle(CourseCloneReviewQuery|Query $query): array
    {
        /** @var CourseCloneReviewQuery $query */
        return $this->clones->review($query->source);
    }
}
