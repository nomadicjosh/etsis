<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\ServiceFee\Service\ServiceFeeService;

final readonly class SavedServiceFeePolicyQueryHandler implements QueryHandler
{
    public function __construct(
        private ServiceFeeService $service,
    ) {
    }

    public function handle(SavedServiceFeePolicyQuery|Query $query): array
    {
        /** @var SavedServiceFeePolicyQuery $query */
        return $this->service->savedPolicy($query->purpose, $query->revision);
    }
}
