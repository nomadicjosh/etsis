<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\HiatusService;

/** The service authorizes, locks, verifies and audits. */
final readonly class StudentHiatusesQueryHandler implements QueryHandler
{
    public function __construct(private HiatusService $hiatuses)
    {
    }

    public function handle(StudentHiatusesQuery|Query $query): array
    {
        /** @var StudentHiatusesQuery $query */
        return $this->hiatuses->page($query->student, $query->after);
    }
}
