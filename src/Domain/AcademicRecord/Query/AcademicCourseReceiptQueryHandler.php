<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\AcademicCourseService;

final readonly class AcademicCourseReceiptQueryHandler implements QueryHandler
{
    public function __construct(private AcademicCourseService $courses)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AcademicCourseReceiptQuery|Query $query): array
    {
        /** @var AcademicCourseReceiptQuery $query */
        $q = $query;
        return $this->courses->decisionReceipt($q->student, $q->section, $q->enrollment, $q->reference);
    }
}
