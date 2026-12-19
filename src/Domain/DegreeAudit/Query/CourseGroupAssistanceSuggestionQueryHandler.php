<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\CourseGroupAssistanceService;

/** Enforces role policy and explicit consent; only metadata is audited and the provider is configured without training. */
final readonly class CourseGroupAssistanceSuggestionQueryHandler implements QueryHandler
{
    public function __construct(
        private CourseGroupAssistanceService $assistance,
    ) {
    }

    public function handle(CourseGroupAssistanceSuggestionQuery|Query $query): array
    {
        /** @var CourseGroupAssistanceSuggestionQuery $query */
        return $this->assistance->suggest($query->group, $query->consent, $query->revision);
    }
}
