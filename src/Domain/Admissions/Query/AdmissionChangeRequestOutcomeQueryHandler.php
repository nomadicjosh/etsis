<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionChangeRequestService;

final readonly class AdmissionChangeRequestOutcomeQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionChangeRequestService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionChangeRequestOutcomeQuery|Query $query): array
    {
        /** @var AdmissionChangeRequestOutcomeQuery $query */
        $q = $query;
        return $this->service->outcome(
            $q->application,
            $q->request,
            $q->mine,
            $q->action,
            $q->version,
            $q->revision,
            $q->message,
            $q->area,
        );
    }
}
