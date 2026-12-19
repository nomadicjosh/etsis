<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionDeferralService;

final readonly class AdmissionEntryTermQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionDeferralService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionEntryTermQuery|Query $query): array
    {
        /** @var AdmissionEntryTermQuery $query */
        $q = $query;
        return $this->service->current($q->application);
    }
}
