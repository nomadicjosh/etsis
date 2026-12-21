<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\EarnedCeuService;

final readonly class EarnedCeuReceiptQueryHandler implements QueryHandler
{
    public function __construct(private EarnedCeuService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(EarnedCeuReceiptQuery|Query $query): array
    {
        /** @var EarnedCeuReceiptQuery $query */
        $m = $query;
        return $this->service->receipt($m->student, $m->section, $m->enrollment, $m->operation, compare: $m->compare);
    }
}
