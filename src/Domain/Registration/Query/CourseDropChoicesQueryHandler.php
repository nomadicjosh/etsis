<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\CourseDropService;

final readonly class CourseDropChoicesQueryHandler implements QueryHandler
{
    public function __construct(private CourseDropService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(CourseDropChoicesQuery|Query $query): array
    {
        /** @var CourseDropChoicesQuery $q */
        $q = $query;
        return $this->service->planChoices($q->student, $q->byStaff, $q->search, $q->after);
    }
}
