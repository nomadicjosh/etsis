<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\SapAssessmentService;

/** The service authorizes, locks, verifies and audits. */
final readonly class SapAssessmentsQueryHandler implements QueryHandler
{
    public function __construct(private SapAssessmentService $assessments)
    {
    }

    /** @return array<string, mixed> */
    public function handle(SapAssessmentsQuery|Query $query): array
    {
        /** @var SapAssessmentsQuery $query */
        return $this->assessments->index($query->student, $query->after, $query->mode);
    }
}
