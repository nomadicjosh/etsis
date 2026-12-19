<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionChangeRequestService;

final readonly class AdmissionChangeRequestsQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionChangeRequestService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionChangeRequestsQuery|Query $query): array
    {
        /** @var AdmissionChangeRequestsQuery $query */
        $q = $query;
        return $this->service->listing($q->application, $q->mine, $q->finished, $q->after, $q->repliesOnly);
    }
}
