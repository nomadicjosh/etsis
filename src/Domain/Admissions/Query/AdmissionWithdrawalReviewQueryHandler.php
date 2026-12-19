<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionWithdrawalService;

final readonly class AdmissionWithdrawalReviewQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionWithdrawalService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionWithdrawalReviewQuery|Query $query): array
    {
        /** @var AdmissionWithdrawalReviewQuery $query */
        $q = $query;
        return $this->service->review($q->application, $q->action, $q->request, $q->reason, $q->mine);
    }
}
