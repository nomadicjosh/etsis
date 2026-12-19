<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionDeferralService;

final readonly class AdmissionEntryTermChoicesQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionDeferralService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionEntryTermChoicesQuery|Query $query): array
    {
        /** @var AdmissionEntryTermChoicesQuery $query */
        $q = $query;
        return $this->service->choices($q->application, $q->search, $q->after);
    }
}
