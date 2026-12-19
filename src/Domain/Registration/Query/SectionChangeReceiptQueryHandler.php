<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionChangeService;

final readonly class SectionChangeReceiptQueryHandler implements QueryHandler
{
    public function __construct(private SectionChangeService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionChangeReceiptQuery|Query $query): array
    {
        /** @var SectionChangeReceiptQuery $q */
        $q = $query;
        return $this->service->receipt($q->student, $q->operation, $q->byStaff);
    }
}
