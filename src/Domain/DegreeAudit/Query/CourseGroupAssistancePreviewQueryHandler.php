<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\CourseGroupAssistanceService;

/** The preview sends nothing to the provider. */
final readonly class CourseGroupAssistancePreviewQueryHandler implements QueryHandler
{
    public function __construct(
        private CourseGroupAssistanceService $assistance,
    ) {
    }

    public function handle(CourseGroupAssistancePreviewQuery|Query $query): array
    {
        /** @var CourseGroupAssistancePreviewQuery $query */
        return $this->assistance->preview($query->group);
    }
}
