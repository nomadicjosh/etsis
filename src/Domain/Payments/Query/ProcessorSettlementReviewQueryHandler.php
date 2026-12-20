<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\SettlementService;

final readonly class ProcessorSettlementReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private SettlementService $settlements,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(ProcessorSettlementReviewQuery|Query $query): array
    {
        /** @var ProcessorSettlementReviewQuery $query */
        return $query->journal === null
        ? $this->settlements->review($query->sourceToken, $query->input, $query->reason)
        : $this->settlements->reviewAssociation($query->sourceToken, $query->input, $query->reason, $query->journal);
    }
}
