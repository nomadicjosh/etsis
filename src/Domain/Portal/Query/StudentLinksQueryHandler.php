<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class StudentLinksQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(StudentLinksQuery|Query $query): array
    {
        /** @var StudentLinksQuery $query */
        return $this->campus->studentLinks($query->expectedPerson);
    }
}
