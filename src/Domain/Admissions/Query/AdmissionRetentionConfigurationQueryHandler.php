<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionRetentionService;

final readonly class AdmissionRetentionConfigurationQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionRetentionService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdmissionRetentionConfigurationQuery|Query $query): array
    {
        /** @var AdmissionRetentionConfigurationQuery $m */
        $m = $query;
        return $this->service->configuration();
    }
}
