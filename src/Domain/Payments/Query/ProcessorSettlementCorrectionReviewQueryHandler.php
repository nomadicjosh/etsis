<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\SettlementService;

final readonly class ProcessorSettlementCorrectionReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private SettlementService $settlements,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(ProcessorSettlementCorrectionReviewQuery|Query $query): array
    {
        /** @var ProcessorSettlementCorrectionReviewQuery $query */
        return $this->settlements->reviewCorrection($query->id, $query->version, $query->postedOn, $query->reason);
    }
}
