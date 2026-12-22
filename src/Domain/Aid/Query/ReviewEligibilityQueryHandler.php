<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\EligibilityService;

final readonly class ReviewEligibilityQueryHandler implements QueryHandler
{
    public function __construct(private EligibilityService $service)
    {
    }

    public function handle(ReviewEligibilityQuery|Query $query): array
    {
        /** @var ReviewEligibilityQuery $q */
        $q = $query;
        return $this->service->review($q->id, $q->version, $q->student, $q->input, $q->reason);
    }
}
