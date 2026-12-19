<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionChangeRequestService;

final readonly class AdmissionChangeRequestThreadQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionChangeRequestService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionChangeRequestThreadQuery|Query $query): array
    {
        /** @var AdmissionChangeRequestThreadQuery $query */
        $q = $query;
        return $this->service->thread($q->application, $q->request, $q->mine);
    }
}
