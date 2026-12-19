<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionChangeService;

final readonly class SectionChangeChoicesQueryHandler implements QueryHandler
{
    public function __construct(private SectionChangeService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionChangeChoicesQuery|Query $query): array
    {
        /** @var SectionChangeChoicesQuery $q */
        $q = $query;
        return $this->service->choices($q->student, $q->from, $q->enrollment, $q->byStaff, $q->search, $q->after);
    }
}
