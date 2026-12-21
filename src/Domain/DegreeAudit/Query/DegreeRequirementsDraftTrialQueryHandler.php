<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\DegreeAuditTrialService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class DegreeRequirementsDraftTrialQueryHandler implements QueryHandler
{
    public function __construct(private DegreeAuditTrialService $trials)
    {
    }

    public function handle(DegreeRequirementsDraftTrialQuery|Query $query): array
    {
        /** @var DegreeRequirementsDraftTrialQuery $query */
        return $this->trials->test(
            $query->template,
            $query->student,
            $query->assignment,
            $query->definition,
            $query->useGroupDrafts,
            companions: $query->companions,
            sharing: $query->sharing,
        );
    }
}
