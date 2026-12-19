<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\CourseAssistanceService;

final readonly class CourseAssistanceSuggestionQueryHandler implements QueryHandler
{
    public function __construct(
        private CourseAssistanceService $assistance,
    ) {
    }

    public function handle(CourseAssistanceSuggestionQuery|Query $query): array
    {
        /** @var CourseAssistanceSuggestionQuery $query */
        return $this->assistance->suggest($query->course, $query->task, $query->consent, $query->revision);
    }
}
