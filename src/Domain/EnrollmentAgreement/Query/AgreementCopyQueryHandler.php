<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\EnrollmentAgreement\Service\EnrollmentAgreementService;

final readonly class AgreementCopyQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentAgreementService $agreements)
    {
    }

    public function handle(AgreementCopyQuery|Query $query): string
    {
        /** @var AgreementCopyQuery $query */
        return $this->agreements->copy($query->agreement, $query->kind, $query->mode);
    }
}
