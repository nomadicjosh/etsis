<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\TransferCatalogService;

final readonly class TransferCatalogRecordQueryHandler implements QueryHandler
{
    public function __construct(private TransferCatalogService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(TransferCatalogRecordQuery|Query $query): array
    {
        /** @var TransferCatalogRecordQuery $query */
        return $this->service->view($query->kind, $query->id);
    }
}
