<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class AcademicTermSearchQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(AcademicTermSearchQuery|Query $query): array
    {
        /** @var AcademicTermSearchQuery $query */
        return $this->campus->searchTerms($query->code, $query->after);
    }
}
