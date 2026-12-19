<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionReviewStateService;

final readonly class AdmissionReviewStateReviewQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionReviewStateService $states)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionReviewStateReviewQuery|Query $query): array
    {
        /** @var AdmissionReviewStateReviewQuery $query */
        return $this->states->review($query->application, $query->withdraw, $query->reason);
    }
}
