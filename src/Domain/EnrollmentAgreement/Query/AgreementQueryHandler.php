<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\EnrollmentAgreement\Service\EnrollmentAgreementService;

final readonly class AgreementQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentAgreementService $agreements)
    {
    }

    public function handle(AgreementQuery|Query $query): array
    {
        /** @var AgreementQuery $query */
        return $this->agreements->show($query->agreement, $query->mode);
    }
}
