<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionWithdrawalService;

final readonly class AdmissionWithdrawalConfirmationQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionWithdrawalService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionWithdrawalConfirmationQuery|Query $query): array
    {
        /** @var AdmissionWithdrawalConfirmationQuery $query */
        $q = $query;
        return $this->service->confirmation($q->application, $q->reviewToken, $q->mine);
    }
}
