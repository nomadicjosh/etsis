<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\TransferCatalogService;

final readonly class TransferEquivalencyAwardsQueryHandler implements QueryHandler
{
    public function __construct(private TransferCatalogService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(TransferEquivalencyAwardsQuery|Query $query): array
    {
        /** @var TransferEquivalencyAwardsQuery $query */
        return $this->service->awards($query->id, $query->after);
    }
}
