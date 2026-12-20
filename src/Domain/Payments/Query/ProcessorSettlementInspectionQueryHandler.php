<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\SettlementService;

final readonly class ProcessorSettlementInspectionQueryHandler implements QueryHandler
{
    public function __construct(
        private SettlementService $settlements,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(ProcessorSettlementInspectionQuery|Query $query): array
    {
        /** @var ProcessorSettlementInspectionQuery $query */
        return $this->settlements->inspect($query->connection, $query->kind, $query->reference);
    }
}
