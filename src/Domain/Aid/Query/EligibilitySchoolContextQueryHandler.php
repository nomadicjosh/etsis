<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\EligibilityService;

final readonly class EligibilitySchoolContextQueryHandler implements QueryHandler
{
    public function __construct(private EligibilityService $service)
    {
    }

    public function handle(EligibilitySchoolContextQuery|Query $query): array
    {
        /** @var EligibilitySchoolContextQuery $q */
        $q = $query;
        return $this->service->schoolContext($q->id);
    }
}
