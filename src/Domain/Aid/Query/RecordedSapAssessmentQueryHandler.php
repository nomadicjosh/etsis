<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\SapAssessmentService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RecordedSapAssessmentQueryHandler implements QueryHandler
{
    public function __construct(private SapAssessmentService $assessments)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RecordedSapAssessmentQuery|Query $query): array
    {
        /** @var RecordedSapAssessmentQuery $query */
        return $this->assessments->confirmed(
            $query->id,
            $query->version,
            $query->student,
            $query->input,
            $query->reason,
            $query->operation,
            $query->token,
        );
    }
}
