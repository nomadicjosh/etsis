<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionWithdrawalService;

final readonly class AdmissionWithdrawalsQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionWithdrawalService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionWithdrawalsQuery|Query $query): array
    {
        /** @var AdmissionWithdrawalsQuery $query */
        $q = $query;
        return $this->service->current($q->application, $q->mine, $q->after);
    }
}
