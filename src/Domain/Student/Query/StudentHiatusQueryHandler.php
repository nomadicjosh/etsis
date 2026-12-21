<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\HiatusService;

/** The service authorizes, locks, verifies and audits. */
final readonly class StudentHiatusQueryHandler implements QueryHandler
{
    public function __construct(private HiatusService $hiatuses)
    {
    }

    public function handle(StudentHiatusQuery|Query $query): array
    {
        /** @var StudentHiatusQuery $query */
        return $this->hiatuses->view($query->student, $query->id);
    }
}
