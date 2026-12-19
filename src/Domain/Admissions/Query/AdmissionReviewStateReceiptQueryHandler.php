<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionReviewStateService;

final readonly class AdmissionReviewStateReceiptQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionReviewStateService $states)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionReviewStateReceiptQuery|Query $query): array
    {
        /** @var AdmissionReviewStateReceiptQuery $query */
        return $this->states->receipt($query->application, $query->reviewToken);
    }
}
