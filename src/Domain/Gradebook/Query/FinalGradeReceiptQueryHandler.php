<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradebookService;

final readonly class FinalGradeReceiptQueryHandler implements QueryHandler
{
    public function __construct(private GradebookService $gradebook)
    {
    }

    /** @return array<string, mixed> */
    public function handle(FinalGradeReceiptQuery|Query $query): array
    {
        /** @var FinalGradeReceiptQuery $query */
        $q = $query;
        return $this->gradebook->finalGradeReceipt($q->student, $q->section, $q->enrollment, $q->operation);
    }
}
