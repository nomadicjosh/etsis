<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\SapAssessmentService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ReviewSapAssessmentQueryHandler implements QueryHandler
{
    public function __construct(private SapAssessmentService $assessments)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ReviewSapAssessmentQuery|Query $query): array
    {
        /** @var ReviewSapAssessmentQuery $query */
        return $this->assessments->review($query->id, $query->version, $query->student, $query->input, $query->reason);
    }
}
