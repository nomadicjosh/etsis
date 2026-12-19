<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\EnrollmentReinstatementService;

final readonly class EnrollmentReinstatementReviewQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentReinstatementService $reinstatements)
    {
    }

    /** @return array<string, mixed> */
    public function handle(EnrollmentReinstatementReviewQuery|Query $query): array
    {
        /** @var EnrollmentReinstatementReviewQuery $query */
        $m = $query;
        return $this->reinstatements->review($m->student, $m->section, $m->enrollment, $m->reason);
    }
}
