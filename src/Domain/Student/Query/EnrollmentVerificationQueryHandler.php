<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\EnrollmentVerificationService;

final readonly class EnrollmentVerificationQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentVerificationService $verifications)
    {
    }

    /** @return array<string, mixed> */
    public function handle(EnrollmentVerificationQuery|Query $query): array
    {
        /** @var EnrollmentVerificationQuery $query */
        return $this->verifications->letter($query->student, $query->term);
    }
}
