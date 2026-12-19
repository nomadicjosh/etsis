<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\CoursePublicationService;

final readonly class CoursePublicationReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private CoursePublicationService $publications,
    ) {
    }

    public function handle(CoursePublicationReviewQuery|Query $query): array
    {
        /** @var CoursePublicationReviewQuery $query */
        return $this->publications->review($query->course, $query->reason);
    }
}
