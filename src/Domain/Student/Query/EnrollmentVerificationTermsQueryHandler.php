<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\EnrollmentVerificationService;

final readonly class EnrollmentVerificationTermsQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentVerificationService $verifications)
    {
    }

    /** @return array<string, mixed> */
    public function handle(EnrollmentVerificationTermsQuery|Query $query): array
    {
        /** @var EnrollmentVerificationTermsQuery $query */
        return $this->verifications->terms($query->student, $query->search, $query->after);
    }
}
