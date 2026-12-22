<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\AidService;

final readonly class ReviewAidFundQueryHandler implements QueryHandler
{
    public function __construct(private AidService $service)
    {
    }

    public function handle(ReviewAidFundQuery|Query $query): array
    {
        /** @var ReviewAidFundQuery $q */
        $q = $query;
        return $this->service->reviewFund($q->id, $q->version, $q->input, $q->reason);
    }
}
