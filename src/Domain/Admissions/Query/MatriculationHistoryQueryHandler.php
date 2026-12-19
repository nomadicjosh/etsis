<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\MatriculationService;

final readonly class MatriculationHistoryQueryHandler implements QueryHandler
{
    public function __construct(private MatriculationService $matriculation)
    {
    }

    /** @return array<string,mixed> */
    public function handle(MatriculationHistoryQuery|Query $query): array
    {
        /** @var MatriculationHistoryQuery $query */
        return $this->matriculation->history($query->application);
    }
}
