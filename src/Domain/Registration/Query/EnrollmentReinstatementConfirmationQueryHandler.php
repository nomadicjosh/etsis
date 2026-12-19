<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\EnrollmentReinstatementService;

final readonly class EnrollmentReinstatementConfirmationQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentReinstatementService $reinstatements)
    {
    }

    /** @return array<string, mixed> */
    public function handle(EnrollmentReinstatementConfirmationQuery|Query $query): array
    {
        /** @var EnrollmentReinstatementConfirmationQuery $query */
        $m = $query;
        return $this->reinstatements->confirmation(
            $m->student,
            $m->section,
            $m->enrollment,
            $m->operation,
            $m->revision,
            $m->reason,
            $m->token,
        );
    }
}
