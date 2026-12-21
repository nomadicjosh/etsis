<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\HiatusService;

/** The service authorizes, locks, verifies and audits. */
final readonly class StudentHiatusHistoryQueryHandler implements QueryHandler
{
    public function __construct(private HiatusService $hiatuses)
    {
    }

    public function handle(StudentHiatusHistoryQuery|Query $query): array
    {
        /** @var StudentHiatusHistoryQuery $query */
        return $this->hiatuses->history($query->student, $query->id, $query->after);
    }
}
