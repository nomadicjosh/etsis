<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\CourseAssistanceService;

final readonly class CourseAssistancePreviewQueryHandler implements QueryHandler
{
    public function __construct(
        private CourseAssistanceService $assistance,
    ) {
    }

    public function handle(CourseAssistancePreviewQuery|Query $query): array
    {
        /** @var CourseAssistancePreviewQuery $query */
        return $this->assistance->preview($query->course);
    }
}
