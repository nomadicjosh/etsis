<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\EligibilityService;

final readonly class EligibilityReviewQueryHandler implements QueryHandler
{
    public function __construct(private EligibilityService $service)
    {
    }

    public function handle(EligibilityReviewQuery|Query $query): array
    {
        /** @var EligibilityReviewQuery $q */
        $q = $query;
        return $this->service->show($q->id, $q->mode, $q->version, $q->before);
    }
}
