<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\CoursePublicationService;

final readonly class CoursePublicationVersionsQueryHandler implements QueryHandler
{
    public function __construct(
        private CoursePublicationService $publications,
    ) {
    }

    public function handle(CoursePublicationVersionsQuery|Query $query): array
    {
        /** @var CoursePublicationVersionsQuery $query */
        return $this->publications->versions($query->course, $query->cursor);
    }
}
