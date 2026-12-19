<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionDeferralService;

final readonly class AdmissionEntryTermReviewQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionDeferralService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionEntryTermReviewQuery|Query $query): array
    {
        /** @var AdmissionEntryTermReviewQuery $query */
        $q = $query;
        return $this->service->review($q->application, $q->target, $q->kind, $q->reason);
    }
}
