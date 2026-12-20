<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\SettlementService;

final readonly class ConfirmedProcessorSettlementQueryHandler implements QueryHandler
{
    public function __construct(
        private SettlementService $settlements,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(ConfirmedProcessorSettlementQuery|Query $query): array
    {
        /** @var ConfirmedProcessorSettlementQuery $query */
        return $this->settlements->confirmed($query->token);
    }
}
