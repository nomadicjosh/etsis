<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\EnrollmentAgreement\Service\EnrollmentAgreementService;

final readonly class AgreementReceiptQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentAgreementService $agreements)
    {
    }

    public function handle(AgreementReceiptQuery|Query $query): ?array
    {
        /** @var AgreementReceiptQuery $query */
        return $this->agreements->findReceipt($query->operation, $query->mode, $query->student, $query->requestHash);
    }
}
