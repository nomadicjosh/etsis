<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\AcademicWorkMatchService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class RequirementMatchesQueryHandler implements QueryHandler
{
    public function __construct(private AcademicWorkMatchService $matches)
    {
    }

    public function handle(RequirementMatchesQuery|Query $query): array
    {
        /** @var RequirementMatchesQuery $query */
        return $this->matches->page($query->student, $query->assignment, $query->after);
    }
}
