<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionRetentionService;

final readonly class PublishedAdmissionRetentionPolicyQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionRetentionService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(PublishedAdmissionRetentionPolicyQuery|Query $query): array
    {
        /** @var PublishedAdmissionRetentionPolicyQuery $m */
        $m = $query;
        return $this->service->publishedPolicy($m->operation, $m->definition, $m->revision, $m->reason, $m->token);
    }
}
