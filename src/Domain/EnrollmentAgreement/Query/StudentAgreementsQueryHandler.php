<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\EnrollmentAgreement\Service\EnrollmentAgreementService;

final readonly class StudentAgreementsQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentAgreementService $agreements)
    {
    }

    public function handle(StudentAgreementsQuery|Query $query): array
    {
        /** @var StudentAgreementsQuery $query */
        return $this->agreements->listing($query->student, $query->mode, $query->after);
    }
}
