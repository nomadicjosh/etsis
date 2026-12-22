<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\FederalExchangeService;

final readonly class ReviewFederalResponseQueryHandler implements QueryHandler
{
    public function __construct(private FederalExchangeService $service)
    {
    }

    public function handle(ReviewFederalResponseQuery|Query $query): array
    {
        /** @var ReviewFederalResponseQuery $q */
        $q = $query;
        return $this->service->stagedResponse($q->file, $q->version, $q->facts, $q->reason, $q->web, $q->response);
    }
}
