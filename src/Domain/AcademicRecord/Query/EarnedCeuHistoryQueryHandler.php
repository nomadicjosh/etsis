<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\EarnedCeuService;

final readonly class EarnedCeuHistoryQueryHandler implements QueryHandler
{
    public function __construct(private EarnedCeuService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(EarnedCeuHistoryQuery|Query $query): array
    {
        /** @var EarnedCeuHistoryQuery $query */
        $m = $query;
        return $this->service->history($m->student, $m->section, $m->enrollment, $m->cursor, $m->removed, $m->decision);
    }
}
