<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\CoursePublicationService;

final readonly class PublishedCourseDefinitionQueryHandler implements QueryHandler
{
    public function __construct(
        private CoursePublicationService $publications,
    ) {
    }

    public function handle(PublishedCourseDefinitionQuery|Query $query): array
    {
        /** @var PublishedCourseDefinitionQuery $query */
        return $this->publications->published($query->course, $query->token);
    }
}
