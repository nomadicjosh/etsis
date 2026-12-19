<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionRetentionService;

final readonly class AdmissionRetentionPoliciesQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionRetentionService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdmissionRetentionPoliciesQuery|Query $query): array
    {
        /** @var AdmissionRetentionPoliciesQuery $m */
        $m = $query;
        return $this->service->policies($m->before);
    }
}
