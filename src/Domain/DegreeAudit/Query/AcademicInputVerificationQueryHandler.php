<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\AcademicInputService;
use Domain\DegreeAudit\ValueObject\AcademicInputSet;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class AcademicInputVerificationQueryHandler implements QueryHandler
{
    public function __construct(private AcademicInputService $inputs)
    {
    }

    public function handle(AcademicInputVerificationQuery|Query $query): AcademicInputSet
    {
        /** @var AcademicInputVerificationQuery $query */
        return $this->inputs->collect($query->student, $query->assignment);
    }
}
