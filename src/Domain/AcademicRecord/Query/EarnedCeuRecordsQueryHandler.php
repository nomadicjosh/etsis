<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\EarnedCeuService;

final readonly class EarnedCeuRecordsQueryHandler implements QueryHandler
{
    public function __construct(private EarnedCeuService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(EarnedCeuRecordsQuery|Query $query): array
    {
        /** @var EarnedCeuRecordsQuery $query */
        $m = $query;
        return $this->service->records($m->student, $m->after, $m->removed, $m->enrollment);
    }
}
