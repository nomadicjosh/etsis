<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class CourseworkChoicesQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(CourseworkChoicesQuery|Query $query): array
    {
        /** @var CourseworkChoicesQuery $query */
        return $this->campus->courseworkChoices($query->person, $query->student, $query->after);
    }
}
