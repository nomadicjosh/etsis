<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\EnrollmentAgreement\Service\EnrollmentAgreementService;

final readonly class OwnerAgreementHomeQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentAgreementService $agreements)
    {
    }

    public function handle(OwnerAgreementHomeQuery|Query $query): array
    {
        /** @var OwnerAgreementHomeQuery $query */
        return $this->agreements->ownerHome($query->after);
    }
}
