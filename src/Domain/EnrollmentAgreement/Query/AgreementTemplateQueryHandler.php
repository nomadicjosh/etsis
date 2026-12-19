<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\EnrollmentAgreement\Service\EnrollmentAgreementService;

final readonly class AgreementTemplateQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentAgreementService $agreements)
    {
    }

    public function handle(AgreementTemplateQuery|Query $query): array
    {
        /** @var AgreementTemplateQuery $query */
        return $this->agreements->template($query->template);
    }
}
