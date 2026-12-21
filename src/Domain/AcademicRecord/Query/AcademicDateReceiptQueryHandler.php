<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\AcademicDetailsService;

final readonly class AcademicDateReceiptQueryHandler implements QueryHandler
{
    public function __construct(private AcademicDetailsService $dates)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AcademicDateReceiptQuery|Query $query): array
    {
        /** @var AcademicDateReceiptQuery $query */
        $q = $query;
        return $this->dates->decisionReceipt($q->student, $q->section, $q->enrollment, $q->reference);
    }
}
