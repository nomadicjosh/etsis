<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\AidService;

final readonly class ConfirmedAidReviewQueryHandler implements QueryHandler
{
    public function __construct(private AidService $service)
    {
    }

    public function handle(ConfirmedAidReviewQuery|Query $query): array
    {
        /** @var ConfirmedAidReviewQuery $q */
        $q = $query;
        return $this->service->confirmed($q->token, $q->mode);
    }
}
