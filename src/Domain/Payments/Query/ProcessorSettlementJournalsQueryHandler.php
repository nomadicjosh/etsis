<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\SettlementService;

final readonly class ProcessorSettlementJournalsQueryHandler implements QueryHandler
{
    public function __construct(
        private SettlementService $settlements,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(ProcessorSettlementJournalsQuery|Query $query): array
    {
        /** @var ProcessorSettlementJournalsQuery $query */
        return $this->settlements->journalChoices($query->currency, $query->after);
    }
}
