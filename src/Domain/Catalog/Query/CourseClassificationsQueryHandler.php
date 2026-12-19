<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\ClassificationService;

final readonly class CourseClassificationsQueryHandler implements QueryHandler
{
    public function __construct(private ClassificationService $classifications)
    {
    }

    /** @return array<string, mixed> */
    public function handle(CourseClassificationsQuery|Query $query): array
    {
        /** @var CourseClassificationsQuery $query */
        return $this->classifications->course($query->course);
    }
}
