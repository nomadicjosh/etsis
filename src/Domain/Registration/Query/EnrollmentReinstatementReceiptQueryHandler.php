<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\EnrollmentReinstatementService;

final readonly class EnrollmentReinstatementReceiptQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentReinstatementService $reinstatements)
    {
    }

    /** @return array<string, mixed> */
    public function handle(EnrollmentReinstatementReceiptQuery|Query $query): array
    {
        /** @var EnrollmentReinstatementReceiptQuery $query */
        $m = $query;
        return $this->reinstatements->receipt($m->student, $m->section, $m->enrollment, $m->operation);
    }
}
