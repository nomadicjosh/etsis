<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisorService;

final readonly class AdvisorAssignmentReviewQueryHandler implements QueryHandler
{
    public function __construct(private AdvisorService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdvisorAssignmentReviewQuery|Query $query): array
    {
        /** @var AdvisorAssignmentReviewQuery $query */
        $q = $query;
        return $this->service->review($q->student, $q->pursuit, $q->rows, $q->revision, $q->reason);
    }
}
