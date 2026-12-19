<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionWithdrawalService;

final readonly class AdmissionWithdrawalReceiptQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionWithdrawalService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionWithdrawalReceiptQuery|Query $query): array
    {
        /** @var AdmissionWithdrawalReceiptQuery $query */
        $q = $query;
        return $this->service->receipt($q->application, $q->request, $q->operation, $q->mine, $q->compare);
    }
}
