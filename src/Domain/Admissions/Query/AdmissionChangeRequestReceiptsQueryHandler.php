<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionChangeRequestService;

final readonly class AdmissionChangeRequestReceiptsQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionChangeRequestService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionChangeRequestReceiptsQuery|Query $query): array
    {
        /** @var AdmissionChangeRequestReceiptsQuery $query */
        $q = $query;
        return $this->service->receipts($q->application, $q->request, $q->mine, $q->expected);
    }
}
