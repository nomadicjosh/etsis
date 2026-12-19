<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionWithdrawalService;

final readonly class AdmissionWithdrawalQueueQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionWithdrawalService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionWithdrawalQueueQuery|Query $query): array
    {
        /** @var AdmissionWithdrawalQueueQuery $query */
        $q = $query;
        return $this->service->queue($q->after);
    }
}
