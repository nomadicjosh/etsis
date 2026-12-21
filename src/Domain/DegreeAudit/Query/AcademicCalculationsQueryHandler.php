<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\AcademicCalculationService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class AcademicCalculationsQueryHandler implements QueryHandler
{
    public function __construct(private AcademicCalculationService $calculations)
    {
    }

    public function handle(AcademicCalculationsQuery|Query $query): array
    {
        /** @var AcademicCalculationsQuery $query */
        return $this->calculations->preview($query->student, $query->assignment);
    }
}
