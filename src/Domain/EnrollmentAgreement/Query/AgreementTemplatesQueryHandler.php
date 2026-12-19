<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\EnrollmentAgreement\Service\EnrollmentAgreementService;

final readonly class AgreementTemplatesQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentAgreementService $agreements)
    {
    }

    public function handle(AgreementTemplatesQuery|Query $query): array
    {
        /** @var AgreementTemplatesQuery $query */
        return $this->agreements->templates($query->after);
    }
}
