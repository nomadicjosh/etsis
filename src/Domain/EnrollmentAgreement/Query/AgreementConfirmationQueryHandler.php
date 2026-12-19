<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\EnrollmentAgreement\Service\EnrollmentAgreementService;

final readonly class AgreementConfirmationQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentAgreementService $agreements)
    {
    }

    public function handle(AgreementConfirmationQuery|Query $query): array
    {
        /** @var AgreementConfirmationQuery $query */
        return $this->agreements->confirmation($query->instruction, $query->mode);
    }
}
