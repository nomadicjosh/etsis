<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\TuitionService;

final readonly class TuitionAssignmentReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private TuitionService $service,
    ) {
    }

    public function handle(TuitionAssignmentReviewQuery|Query $query): array
    {
        /** @var TuitionAssignmentReviewQuery $query */
        return $this->service->reviewAssignment(
            $query->scope,
            $query->scopeId,
            $query->schedule,
            $query->version,
            $query->reason,
        );
    }
}
