<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\ServiceFee\Service\ServiceFeeService;

final readonly class ApplicationFeeClearanceQueryHandler implements QueryHandler
{
    public function __construct(
        private ServiceFeeService $service,
    ) {
    }

    public function handle(ApplicationFeeClearanceQuery|Query $query): array
    {
        /** @var ApplicationFeeClearanceQuery $query */
        return $this->service->applicationClearance($query->person, $query->fee, $query->program, $query->term);
    }
}
