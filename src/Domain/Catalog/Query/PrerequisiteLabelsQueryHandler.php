<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\CoursePrerequisiteService;

final readonly class PrerequisiteLabelsQueryHandler implements QueryHandler
{
    public function __construct(
        private CoursePrerequisiteService $prerequisites,
    ) {
    }

    public function handle(PrerequisiteLabelsQuery|Query $query): array
    {
        /** @var PrerequisiteLabelsQuery $query */
        return $this->prerequisites->labels($query->ids);
    }
}
