<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionRetentionService;

final readonly class AdmissionRetentionPolicyReviewQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionRetentionService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdmissionRetentionPolicyReviewQuery|Query $query): array
    {
        /** @var AdmissionRetentionPolicyReviewQuery $m */
        $m = $query;
        return $this->service->reviewPolicy($m->definition, $m->revision, $m->reason);
    }
}
