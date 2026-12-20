<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\SettlementService;

final readonly class ProcessorSettlementAccountsQueryHandler implements QueryHandler
{
    public function __construct(
        private SettlementService $settlements,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(ProcessorSettlementAccountsQuery|Query $query): array
    {
        /** @var ProcessorSettlementAccountsQuery $query */
        return $this->settlements->accounts($query->currency, $query->kind, $query->after);
    }
}
