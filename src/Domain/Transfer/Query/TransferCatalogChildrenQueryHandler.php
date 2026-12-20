<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\TransferCatalogService;

final readonly class TransferCatalogChildrenQueryHandler implements QueryHandler
{
    public function __construct(private TransferCatalogService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(TransferCatalogChildrenQuery|Query $query): array
    {
        /** @var TransferCatalogChildrenQuery $query */
        return $this->service->children($query->kind, $query->id, $query->after);
    }
}
