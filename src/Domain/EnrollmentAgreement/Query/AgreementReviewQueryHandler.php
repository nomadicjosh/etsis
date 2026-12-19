<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\EnrollmentAgreement\Service\EnrollmentAgreementService;

final readonly class AgreementReviewQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentAgreementService $agreements)
    {
    }

    public function handle(AgreementReviewQuery|Query $query): array
    {
        /** @var AgreementReviewQuery $query */
        return $this->agreements->review(
            $query->action,
            $query->agreement,
            $query->version,
            $query->input,
            $query->reason,
            $query->mode,
        );
    }
}
