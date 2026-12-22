<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\SapAssessmentService;

/** The service authorizes, locks, verifies and audits. */
final readonly class SapLoadChoicesQueryHandler implements QueryHandler
{
    public function __construct(private SapAssessmentService $assessments)
    {
    }

    /** @return array<string, mixed> */
    public function handle(SapLoadChoicesQuery|Query $query): array
    {
        /** @var SapLoadChoicesQuery $query */
        return $this->assessments->loadChoices($query->student, $query->pursuit, $query->term, $query->after);
    }
}
