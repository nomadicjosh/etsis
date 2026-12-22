<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\FederalExchangeService;

final readonly class ReviewFederalFileActionQueryHandler implements QueryHandler
{
    public function __construct(private FederalExchangeService $service)
    {
    }

    public function handle(ReviewFederalFileActionQuery|Query $query): array
    {
        /** @var ReviewFederalFileActionQuery $q */
        $q = $query;
        return $this->service->review($q->file, $q->version, $q->input, $q->reason);
    }
}
