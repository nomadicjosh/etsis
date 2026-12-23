<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\HrLibraryService;

final readonly class HrDefinitionsQueryHandler implements QueryHandler
{
    public function __construct(
        private HrLibraryService $service,
    ) {
    }

    public function handle(HrDefinitionsQuery|Query $query): array
    {
        /** @var HrDefinitionsQuery $query */
        return $this->service->page($query->kind, $query->search, $query->after);
    }
}
