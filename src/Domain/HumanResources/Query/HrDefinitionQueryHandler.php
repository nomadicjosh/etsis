<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\HrLibraryService;

final readonly class HrDefinitionQueryHandler implements QueryHandler
{
    public function __construct(
        private HrLibraryService $service,
    ) {
    }

    public function handle(HrDefinitionQuery|Query $query): array
    {
        /** @var HrDefinitionQuery $query */
        return $this->service->get($query->kind, $query->id);
    }
}
